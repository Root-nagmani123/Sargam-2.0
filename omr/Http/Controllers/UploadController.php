<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Jobs\ProcessOmrSheet;
use Omr\Models\Exam;
use Omr\Models\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function create(Exam $exam)
    {
        return view('omr::exams.upload', [
            'exam' => $exam,
            'chunkSize' => config('omr.chunk_size'),
            'maxMb' => config('omr.max_file_mb'),
            'extensions' => config('omr.allowed_extensions'),
            'seriesList' => $exam->seriesList(),
            'keyedSeries' => collect($exam->seriesList())->filter(fn ($s) => ! empty($exam->answer_key[$s] ?? null))->values(),
            'seriesCounts' => $exam->sheets()->selectRaw('series, count(*) c')->groupBy('series')->pluck('c', 'series'),
        ]);
    }

    /** Receives one chunk; when the last chunk arrives the file is assembled and queued for reading. */
    public function chunk(Request $request, Exam $exam)
    {
        $maxChunkKb = (int) ceil(config('omr.chunk_size') / 1024) + 64;
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{8,64}$/'],
            'index' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:1', 'max:5000'],
            'filename' => ['required', 'string', 'max:200'],
            'chunk' => ['required', 'file', 'max:'.$maxChunkKb],
            'series' => ['nullable', 'in:'.implode(',', $exam->seriesList())],
        ]);

        $ext = strtolower(pathinfo($data['filename'], PATHINFO_EXTENSION));
        if (! in_array($ext, config('omr.allowed_extensions'), true)) {
            return response()->json(['message' => 'Only JPG, PNG or PDF scans are accepted.'], 422);
        }
        if ($data['index'] >= $data['total']) {
            return response()->json(['message' => 'Bad chunk index.'], 422);
        }
        $maxChunks = (int) ceil(config('omr.max_file_mb') * 1024 * 1024 / config('omr.chunk_size'));
        if ($data['total'] > $maxChunks) {
            return response()->json(['message' => 'File is larger than '.config('omr.max_file_mb').' MB.'], 422);
        }

        $disk = Storage::disk(config('omr.disk'));
        $dir = config('omr.chunk_dir').'/'.$data['upload_id'];
        $disk->putFileAs($dir, $request->file('chunk'), sprintf('%05d.part', $data['index']));

        if (count($disk->files($dir)) < $data['total']) {
            return response()->json(['done' => false]);
        }

        // All chunks present: join them in order
        $rel = config('omr.sheet_dir').'/'.$exam->id.'/'.Str::uuid().'.'.($ext === 'jpeg' ? 'jpg' : $ext);
        $disk->makeDirectory(dirname($rel));
        $out = fopen($disk->path($rel), 'wb');
        for ($i = 0; $i < $data['total']; $i++) {
            $part = $disk->path($dir.'/'.sprintf('%05d.part', $i));
            $in = fopen($part, 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
        }
        fclose($out);
        $disk->deleteDirectory($dir);

        $mime = mime_content_type($disk->path($rel)) ?: '';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
            $disk->delete($rel);

            return response()->json(['message' => 'The file content is not a JPG, PNG or PDF.'], 422);
        }

        $hash = sha1_file($disk->path($rel));
        $dup = $exam->sheets()->where('file_hash', $hash)->first();
        if ($dup) {
            $disk->delete($rel);

            return response()->json(['message' => 'Already uploaded ('.($dup->candidate_name ?: $dup->upload_name).')'], 422);
        }

        $fileName = Sheet::nameFromFile($data['filename']);
        $sheet = Sheet::create([
            'exam_id' => $exam->id,
            'upload_name' => Str::limit(basename($data['filename']), 190, ''),
            'path' => $rel,
            'file_hash' => $hash,
            'upload_series' => $data['series'] ?? null,
            'candidate_name' => $fileName ?: null,
            'name_source' => $fileName !== '' ? 'file' : null,
            'status' => 'pending',
        ]);
        ProcessOmrSheet::dispatch($sheet->id);

        // Checked during the upload (an image scan): a scan whose bubbles do not line up with this
        // exam's sheet is refused, not kept, and the upload page says why on that file's row.
        if ($mime !== 'application/pdf' && config('omr.queue_connection') === 'sync') {
            $sheet->refresh();
            if ($sheet->status === 'failed' && str_starts_with((string) $sheet->error, 'This scan does not match the layout')) {
                $printed = $sheet->printedForOtherLayout();
                preg_match('/\(score ([0-9.\-]+)\)/', (string) $sheet->error, $m);
                $message = self::notThisExamMessage($printed, $m[1] ?? null);
                \Illuminate\Support\Facades\Log::info('OMR upload refused: not this exam\'s sheet', [
                    'exam_id' => $exam->id, 'file' => $sheet->upload_name, 'printed_for' => isset($printed['exam']) ? $printed['exam']->id : ($printed ? 'standard' : null),
                    'user_id' => $request->user()?->getKey(),
                ]);
                $disk->delete($sheet->path);
                $sheet->delete();

                return response()->json(['message' => $message], 422);
            }
            if ($sheet->status === 'failed' && str_starts_with((string) $sheet->error, Exam::OLD_PRINT)) {
                $message = (string) $sheet->error;
                \Illuminate\Support\Facades\Log::info('OMR upload refused: not the current print of the sheet', [
                    'exam_id' => $exam->id, 'file' => $sheet->upload_name, 'user_id' => $request->user()?->getKey(),
                ]);
                $disk->delete($sheet->path);
                $sheet->delete();

                return response()->json(['message' => $message], 422);
            }
        }

        return response()->json(['done' => true, 'sheet_id' => $sheet->id]);
    }

    /** Why an upload was refused: printed from another exam's sheet, the standard sheet, or neither. */
    private static function notThisExamMessage(?array $printed, ?string $score): string
    {
        if (isset($printed['exam'])) {
            return 'Not this exam’s OMR sheet: it was printed from the exam “'.$printed['exam']->name.'”. '
                .'Upload it to that exam, or change this exam’s OMR sheet design to that one first, then upload again.';
        }
        if ($printed) {
            return 'Not this exam’s OMR sheet: it is the standard LBSNAA sheet, but this exam uses its own sheet design. '
                .'Use this exam’s printed sheets, or switch this exam to the standard sheet first, then upload again.';
        }

        return 'Not this exam’s OMR sheet: its bubbles do not line up with this exam’s sheet layout'.($score !== null ? ' (score '.$score.')' : '').'. '
            .'Was it printed from another exam, or from an earlier design of this one? Upload it to the right exam, '
            .'or set this exam’s sheet design back to the printed one, then upload again.';
    }
}
