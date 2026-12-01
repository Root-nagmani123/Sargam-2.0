<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Jobs\ProcessOmrSheet;
use Omr\Models\Sheet;
use Omr\Services\Scorer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SheetController extends Controller
{
    public function show(Sheet $sheet)
    {
        $exam = $sheet->exam;
        $key = $exam->keyFor($sheet->series);
        $siblings = $exam->sheets()->orderBy('id')->pluck('id')->all();
        $roster = $exam->candidates()->orderBy('roll_number')->get(['roll_number', 'name']);
        $pos = array_search($sheet->id, $siblings, true);
        $prev = $pos > 0 ? $siblings[$pos - 1] : null;
        $next = $pos !== false && $pos < count($siblings) - 1 ? $siblings[$pos + 1] : null;
        $nextReview = $exam->sheets()->where('status', 'review')->where('id', '!=', $sheet->id)->orderBy('id')->value('id');

        return view('omr::sheets.show', compact('sheet', 'exam', 'key', 'prev', 'next', 'nextReview', 'roster'));
    }

    public function image(Sheet $sheet)
    {
        $disk = Storage::disk(config('omr.disk'));
        abort_unless($disk->exists($sheet->path), 404);

        return response()->file($disk->path($sheet->path), ['Cache-Control' => 'private, max-age=3600']);
    }

    public function nameImage(Sheet $sheet)
    {
        $disk = Storage::disk(config('omr.disk'));
        abort_unless($sheet->name_image && $disk->exists($sheet->name_image), 404);

        return response()->file($disk->path($sheet->name_image), ['Cache-Control' => 'private, max-age=600']);
    }

    /** Reads every sheet again (sheets already verified keep their checked answers). */
    public function reprocessAll(\Omr\Models\Exam $exam)
    {
        $ids = $exam->sheets()->pluck('id');
        foreach ($ids as $id) {
            ProcessOmrSheet::dispatch($id);
        }
        $exam->sheets()->where('status', '!=', 'verified')->update(['status' => 'pending', 'error' => null]);

        return back()->with('ok', count($ids).' sheets queued to be read again. Verified sheets keep their checked answers.');
    }

    /** Human review: correct the read answers, name, roll and series. */
    public function update(Request $request, Sheet $sheet, Scorer $scorer)
    {
        $data = $request->validate([
            'candidate_name' => ['nullable', 'string', 'max:150'],
            'roll_number' => ['nullable', 'string', 'max:20'],
            'ot_code' => ['nullable', 'string', 'max:12'],
            'series' => ['nullable', 'in:'.implode(',', $sheet->exam->seriesList())],
            'answers' => ['array'],
            'answers.*' => ['nullable', 'in:A,B,C,D,M,-'],
        ]);

        $answers = $sheet->answers ?? [];
        foreach ($data['answers'] ?? [] as $q => $v) {
            $q = (int) $q;
            if ($q < 1 || $q > $sheet->exam->total_questions) {
                continue;
            }
            $old = (string) ($answers[$q] ?? $answers[(string) $q] ?? '');
            $answers[$q] = match ($v) {
                '-', null, '' => '',
                'M' => strlen($old) > 1 ? $old : 'MM',
                default => $v,
            };
        }

        $roll = strtoupper(trim((string) ($data['roll_number'] ?? $sheet->roll_number)));
        $ot = strtoupper(trim((string) ($data['ot_code'] ?? $sheet->ot_code)));
        if (preg_match('/[?#]/', $ot)) {
            return back()->withInput()->withErrors(['ot_code' => 'Correct the OT code from the scan before saving.']);
        }
        if (preg_match('/[?#]/', $roll)) {
            return back()->withInput()->withErrors(['roll_number' => 'Correct the roll number from the scan before saving (? = not marked, # = two digits marked). Leave it empty if the candidate gave none.']);
        }
        $typedName = trim((string) ($data['candidate_name'] ?? ''));
        $name = $typedName;
        $source = $typedName !== '' && $typedName !== (string) $sheet->candidate_name ? 'manual' : $sheet->name_source;
        // when the admin fixes the roll number, take the name from the candidate list
        if ($source !== 'manual' && ($listName = $sheet->exam->rosterName($roll))) {
            [$name, $source] = [$listName, 'list'];
        }

        $sheet->fill([
            'candidate_name' => $name !== '' ? $name : null,
            'name_source' => $name !== '' ? $source : null,
            'roll_number' => $roll,
            'ot_code' => $ot !== '' ? $ot : null,
            'error' => null,
            'series' => $data['series'] ?? null,
            'answers' => $answers,
            'review' => [],
            'status' => 'verified',
            'reviewed_by' => $request->user()->getKey(), // Sargam login: user_credentials.pk
            'reviewed_at' => now(),
        ])->save();
        $scorer->score($sheet);

        $go = $request->input('then') === 'next-review'
            ? $sheet->exam->sheets()->where('status', 'review')->orderBy('id')->value('id')
            : null;

        return $go
            ? redirect()->route('admin.coe.omr.sheets.show', $go)->with('ok', 'Saved. Showing the next sheet that needs review.')
            : redirect()->route('admin.coe.omr.sheets.show', $sheet)->with('ok', 'Sheet verified and rescored.');
    }

    public function reprocess(Sheet $sheet)
    {
        $sheet->update(['status' => 'pending', 'error' => null]);
        ProcessOmrSheet::dispatch($sheet->id);

        return back()->with('ok', 'Sheet queued for reading again.');
    }

    public function reprocessFailed(\Omr\Models\Exam $exam)
    {
        $ids = $exam->sheets()->where('status', 'failed')->pluck('id');
        foreach ($ids as $id) {
            Sheet::whereKey($id)->update(['status' => 'pending', 'error' => null]);
            ProcessOmrSheet::dispatch($id);
        }

        return back()->with('ok', count($ids).' failed sheets queued again.');
    }

    /** Use this (verified) sheet's marks as the answer key for its series. */
    public function useAsKey(Sheet $sheet, Scorer $scorer)
    {
        $exam = $sheet->exam;
        $list = [];
        for ($q = 1; $q <= $exam->total_questions; $q++) {
            $a = $sheet->answer($q);
            $list[] = strlen($a) === 1 ? $a : '';
        }
        $keys = $exam->answer_key ?? [];
        $keys[$sheet->series ?: 'default'] = $list;
        $exam->forceFill(['answer_key' => $keys])->save();

        $sheet->delete(); // the key sheet is not a candidate
        $n = $scorer->rescoreExam($exam->fresh());

        return redirect()->route('admin.coe.omr.exams.edit', $exam)->with('ok', "Key saved from sheet (series ".($sheet->series ?: 'default')."). {$n} sheets rescored. Check blank or double-marked questions in the key.");
    }

    public function destroy(Sheet $sheet)
    {
        $exam = $sheet->exam;
        Storage::disk(config('omr.disk'))->delete(array_filter([$sheet->path, $sheet->name_image]));
        $sheet->delete();

        return redirect()->route('admin.coe.omr.exams.show', $exam)->with('ok', 'Sheet deleted.');
    }

    /** Live status for the upload page. */
    public function status(\Omr\Models\Exam $exam)
    {
        return response()->json($exam->sheets()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'));
    }
}
