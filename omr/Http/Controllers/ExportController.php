<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Models\Exam;
use Omr\Services\Scorer;
use Illuminate\Support\Str;

class ExportController extends Controller
{
    private const SUMMARY = ['Rank', 'File name', 'Candidate name', 'Roll number', 'OT code', 'Series', 'Status',
        'Correct', 'Wrong', 'Multiple', 'Unattempted', 'Score', 'Max marks', 'Percentage'];

    public function summary(Exam $exam)
    {
        return $this->stream($exam, false);
    }

    public function full(Exam $exam)
    {
        return $this->stream($exam, true);
    }

    private function stream(Exam $exam, bool $withAnswers)
    {
        $sheets = Scorer::ranked($exam->sheets()->get())->sortBy(fn ($s) => $s->rank ?? PHP_INT_MAX);
        $file = Str::slug($exam->name).($withAnswers ? '-all-data' : '-results').'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($exam, $sheets, $withAnswers) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly
            // Marks (component scale) and Pass / Fail: hidden for now (config omr.show_marks_and_result).
            $showResult = (bool) config('omr.show_marks_and_result');
            $head = array_merge(self::SUMMARY, $showResult ? ['Marks (component scale)', 'Max marks (component)', 'Passing marks', 'Result'] : [],
                ['Course', 'Examination drive', 'Subject', 'Component', 'Topic']);
            $fixed = count($head);
            if ($withAnswers) {
                for ($q = 1; $q <= $exam->total_questions; $q++) {
                    $head[] = 'Q'.$q;
                }
            }
            fputcsv($out, $head);

            if ($withAnswers) {
                foreach (array_merge(['default'], $exam->seriesList()) as $series) {
                    $label = $series === 'default' ? 'ANSWER KEY' : 'ANSWER KEY '.$series;
                    if (empty($exam->answer_key[$series])) {
                        continue;
                    }
                    $row = array_pad(['', $label, '', '', '', $series === 'default' ? '' : $series], $fixed, '');
                    foreach ($exam->answer_key[$series] as $a) {
                        $row[] = $a;
                    }
                    fputcsv($out, $row);
                }
            }

            foreach ($sheets as $s) {
                $max = $s->max_questions * $exam->marks_correct;
                $row = [
                    $s->rank ?? '', $s->upload_name, $s->candidate_name, $this->text($s->roll_number), $this->text($s->ot_code), $s->series,
                    $s->statusLabel(), $s->correct, $s->wrong, $s->multiple, $s->blank,
                    $s->score, $max, $s->percentage,
                    ...($showResult ? [$exam->scaledMarks($s), $exam->max_marks, $exam->passingLabel(), $exam->resultFor($s)] : []),
                    $exam->course, $exam->examination_drive_id, $exam->subject_name, $exam->component_name, $exam->topic(),
                ];
                if ($withAnswers) {
                    for ($q = 1; $q <= $exam->total_questions; $q++) {
                        $a = $s->answer($q);
                        $row[] = strlen($a) > 1 ? 'MULTI('.$a.')' : $a;
                    }
                }
                fputcsv($out, $row);
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Keeps leading zeros of roll numbers when the CSV is opened in Excel. */
    private function text(?string $v): string
    {
        return $v === null || $v === '' ? '' : '="'.$v.'"';
    }
}
