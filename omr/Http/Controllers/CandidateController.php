<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Models\Exam;
use Illuminate\Http\Request;

/** Candidate list per exam (roll number → name). Sheets are named from it by the bubbled roll number. */
class CandidateController extends Controller
{
    public function index(Exam $exam)
    {
        $candidates = $exam->candidates()->orderBy('roll_number')->get();
        $scanned = $exam->sheets()->whereNotNull('roll_number')->pluck('roll_number')->countBy();

        return view('omr::exams.candidates', compact('exam', 'candidates', 'scanned'));
    }

    public function import(Request $request, Exam $exam)
    {
        $request->validate([
            'list' => ['nullable', 'string', 'max:500000'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048'],
            'mode' => ['required', 'in:add,replace'],
        ]);
        $text = (string) $request->input('list', '');
        if ($request->hasFile('file')) {
            $text .= "\n".file_get_contents($request->file('file')->getRealPath());
        }
        $text = str_replace("\xEF\xBB\xBF", '', $text);

        $rows = [];
        $skipped = 0;
        foreach (preg_split('/\R/', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $sep = str_contains($line, "\t") ? "\t" : (substr_count($line, ';') > substr_count($line, ',') ? ';' : ',');
            $cols = str_getcsv($line, $sep, '"', '\\');
            $roll = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($cols[0] ?? '')));
            $name = trim((string) ($cols[1] ?? ''));
            if ($roll === '' || $name === '' || strlen($roll) > 20 || ! preg_match('/\d/', $roll)) {
                $skipped++; // header or incomplete line

                continue;
            }
            $rows[$roll] = mb_substr($name, 0, 150);
        }
        if (! $rows) {
            return back()->withErrors(['list' => 'No lines with a roll number and a name were found. Use one line per candidate: roll number, name.']);
        }

        if ($request->input('mode') === 'replace') {
            $exam->candidates()->delete();
        }
        foreach ($rows as $roll => $name) {
            $exam->candidates()->updateOrCreate(['roll_number' => (string) $roll], ['name' => $name]);
        }
        $named = $this->applyNames($exam);

        return redirect()->route('admin.coe.omr.exams.candidates', $exam)->with('ok', count($rows).' candidates saved'.($skipped ? ", {$skipped} lines skipped" : '').". {$named} scanned sheets named from the list.");
    }

    public function clear(Exam $exam)
    {
        $exam->candidates()->delete();

        return back()->with('ok', 'Candidate list cleared. Names already on sheets are kept.');
    }

    /** Names every scanned sheet whose roll number is in the list (manual names are left alone). */
    private function applyNames(Exam $exam): int
    {
        $names = $exam->candidates()->pluck('name', 'roll_number');
        $n = 0;
        foreach ($exam->sheets()->where(fn ($q) => $q->whereNull('name_source')->orWhere('name_source', '!=', 'manual'))->get() as $sheet) {
            $name = $names[(string) $sheet->roll_number] ?? null;
            if ($name !== null && $sheet->candidate_name !== $name) {
                $sheet->forceFill(['candidate_name' => $name, 'name_source' => 'list'])->save();
                $n++;
            }
        }

        return $n;
    }
}
