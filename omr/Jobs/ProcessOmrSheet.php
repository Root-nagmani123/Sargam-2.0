<?php

namespace Omr\Jobs;

use Omr\Models\Sheet;
use Omr\Services\Scorer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Reads one uploaded scan. Runs on config omr.queue_connection: sync = read during the upload. */
class ProcessOmrSheet implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 180;

    public function __construct(public int $sheetId)
    {
        $this->onConnection(config('omr.queue_connection'));
    }

    public function handle(Scorer $scorer): void
    {
        $sheet = Sheet::with('exam')->find($this->sheetId);
        if (! $sheet) {
            return;
        }
        $wasVerified = $sheet->status === 'verified';
        if (! $wasVerified) {
            $sheet->update(['status' => 'processing', 'error' => null]);
        }

        try {
            $disk = Storage::disk(config('omr.disk'));

            if (strtolower(pathinfo($sheet->path, PATHINFO_EXTENSION)) === 'pdf') {
                $this->splitPdf($sheet);
                $sheet->refresh();
            }

            $result = $sheet->exam->readScan($disk->path($sheet->path));

            // picture of the handwritten name box, shown in the lists and on the review page
            $nameImage = $sheet->name_image;
            if (! empty($result['name_crop'])) {
                $nameImage = 'omr-names/'.$sheet->exam_id.'/'.$sheet->id.'.png';
                $disk->put($nameImage, $result['name_crop']);
            }
            $nameRead = ($result['name'] ?? '') !== '' ? mb_substr($result['name'], 0, 60) : null;

            if ($wasVerified) {
                // a person has already checked this sheet: only add the name picture and details
                $sheet->forceFill([
                    'name_image' => $nameImage,
                    'name_read' => $nameRead,
                    'roll_detail' => $sheet->roll_detail ?: ($result['roll_detail'] ?? null),
                ])->save();

                return;
            }

            if ($result['fit'] < \Omr\Models\Exam::MIN_FIT) {
                // no known layout lines up: better to stop than to give wrong answers and scores.
                // Name the exam whose sheet it lines up with (the sheet page offers its design).
                $other = $sheet->exam->otherExamLayout($disk->path($sheet->path));
                $why = 'This scan does not match the layout saved for this exam (score '.$result['fit'].'). ';
                if ($other && $other['exam_id']) {
                    $why .= 'It lines up with the OMR sheet of the exam “'.$other['name'].'” (exam #'.$other['exam_id'].'): '
                        .'it was most likely printed from that exam. Upload it to that exam, or use that exam’s sheet design for this exam.';
                } elseif ($other) {
                    $why .= 'It lines up with the standard LBSNAA sheet: it was most likely printed as a standard sheet. '
                        .'Use the standard sheet for this exam, or print and use this exam’s own sheets.';
                } else {
                    $why .= 'Was the sheet printed from a different design, or the design changed after printing? '
                        .'Set the OMR sheet design back to the printed one, save, and press “Retry failed”.';
                }
                $sheet->forceFill([
                    'status' => 'failed',
                    'name_image' => null,
                    'error' => $why,
                    'correct' => 0, 'wrong' => 0, 'multiple' => 0, 'blank' => 0, 'score' => 0, 'percentage' => 0,
                ])->save();

                return;
            }

            // a custom sheet must be the current print of the exam's design (its version mark)
            if ($problem = $sheet->exam->sheetVersionProblem($result)) {
                $sheet->forceFill([
                    'status' => 'failed',
                    'name_image' => null,
                    'error' => $problem,
                    'correct' => 0, 'wrong' => 0, 'multiple' => 0, 'blank' => 0, 'score' => 0, 'percentage' => 0,
                ])->save();

                return;
            }

            $answers = [];
            for ($q = 1; $q <= $sheet->exam->total_questions; $q++) {
                $answers[$q] = $result['answers'][$q] ?? '';
            }

            $review = $result['review'];
            $roll = $result['roll'];
            $ot = $result['codes']['ot']['value'] ?? null;
            $otProblem = $ot !== null && preg_match('/[?#]/', $ot);
            $rollProblem = $roll !== '' && preg_match('/[?#]/', $roll);
            $exam = $sheet->exam;

            // name: what an admin typed is kept; otherwise candidate list (by roll) > name grid on the sheet > file name
            $listName = $exam->rosterName($roll);
            $hasList = $exam->candidates()->exists();
            $notInList = $hasList && ! $rollProblem && $roll !== '' && $listName === null;
            $name = $sheet->candidate_name;
            $source = $sheet->name_source;
            if ($source !== 'manual') {
                if ($listName !== null) {
                    [$name, $source] = [$listName, 'list'];
                } elseif ($nameRead !== null && ! str_contains($nameRead, '?')) {
                    [$name, $source] = [mb_convert_case($nameRead, MB_CASE_TITLE, 'UTF-8'), 'sheet'];
                } else {
                    $fileName = Sheet::nameFromFile($sheet->upload_name);
                    [$name, $source] = $fileName !== '' ? [$fileName, 'file'] : [null, null];
                }
            }

            $notes = [];
            if ($rollProblem) {
                $notes[] = 'Roll number not read cleanly — check it against the scan.';
            }
            if ($otProblem) {
                $notes[] = 'OT code not read cleanly — check it against the scan.';
            }
            if ($notInList) {
                $notes[] = "Roll number {$roll} is not in this exam’s candidate list.";
            }
            if ($nameRead !== null && str_contains($nameRead, '?') && $listName === null) {
                $notes[] = 'Some name letters have more than one bubble marked.';
            }
            $bubbled = $result['series'] ?: null;
            if (! $sheet->upload_series) {
                $fills = $result['series_fills'] ?? [];
                $seen = implode(', ', array_map(fn ($k, $v) => "{$k} {$v}%", array_keys($fills), $fills));
                if (! $fills) {
                    if ($exam->answer_key && empty($exam->answer_key['default'])) {
                        $notes[] = 'This sheet design has no booklet series bubbles. Tick “Booklet series” in the sheet designer.';
                    }
                } elseif (! $bubbled && empty($exam->answer_key['default'])) {
                    $notes[] = "Booklet series could not be read (darkness: {$seen}). Select it on this sheet, otherwise the score stays 0.";
                } elseif ($bubbled && ($result['series_note'] ?? null) === 'faint') {
                    $notes[] = "Series {$bubbled} is marked lightly (darkness: {$seen}). Check it against the scan.";
                }
            }
            if ($sheet->upload_series && $bubbled && $bubbled !== $sheet->upload_series) {
                $notes[] = "Uploaded as series {$sheet->upload_series}, but series {$bubbled} is marked on the sheet. Check which is right.";
            }
            if ($result['fit'] < 0.30) {
                $notes[] = 'The printed bubbles line up only roughly ('.($result['layout'] ?? 'layout').'). Check the answers against the scan.';
            } elseif (($result['layout'] ?? '') !== '' && str_starts_with($result['layout'], 'earlier')) {
                $notes[] = 'Read with the '.$result['layout'].' of this exam (the sheet was printed before the design was changed).';
            }

            $sheet->fill([
                'answers' => $answers,
                'fills' => $result['fills'],
                'review' => $review,
                'roll_number' => $roll,
                'roll_detail' => $result['roll_detail'] ?? null,
                'ot_code' => $ot,
                'ot_detail' => $result['codes']['ot']['detail'] ?? null,
                'candidate_name' => $name,
                'name_source' => $source,
                'name_image' => $nameImage,
                'name_read' => $nameRead,
                // a series chosen at upload wins over the bubble on the sheet
                'series' => $sheet->upload_series ?: ($result['series'] ?: null),
                'status' => ($review || $notes) ? 'review' : 'processed',
                'error' => $notes ? implode(' ', $notes) : null,
            ])->save();

            $scorer->score($sheet);
        } catch (Throwable $e) {
            if (! $wasVerified) {
                $sheet->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500)]);
            }
        }
    }

    /** Converts a PDF scan into one JPG per page; extra pages become new sheets. */
    private function splitPdf(Sheet $sheet): void
    {
        if (! extension_loaded('imagick')) {
            throw new \RuntimeException('PDF scans need the PHP Imagick extension (with Ghostscript). Install it, or scan as JPG.');
        }
        $disk = Storage::disk(config('omr.disk'));
        $dpi = (int) config('omr.pdf_dpi', 150);

        $pdf = new \Imagick();
        $pdf->setResolution($dpi, $dpi);
        $pdf->readImage($disk->path($sheet->path));
        $dir = dirname($sheet->path);
        $base = pathinfo($sheet->path, PATHINFO_FILENAME);
        $pdfPath = $sheet->path;

        foreach ($pdf as $i => $page) {
            $page->setImageBackgroundColor('white');
            $flat = $page->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $flat->setImageFormat('jpeg');
            $flat->setImageCompressionQuality(92);
            $rel = $dir.'/'.$base.'_p'.($i + 1).'.jpg';
            $flat->writeImage($disk->path($rel));
            $flat->clear();

            if ($i === 0) {
                $sheet->update(['path' => $rel, 'page' => 1]);
            } else {
                $new = $sheet->replicate(['answers', 'fills', 'review']);
                $new->fill(['path' => $rel, 'page' => $i + 1, 'status' => 'pending',
                    'candidate_name' => $sheet->candidate_name.' (p'.($i + 1).')'])->save();
                self::dispatch($new->id);
            }
        }
        $pdf->clear();
        $disk->delete($pdfPath);
    }
}
