<?php

namespace Omr\Services;

use Omr\Models\Exam;
use Omr\Models\Sheet;
use Illuminate\Support\Collection;

class Scorer
{
    public function score(Sheet $sheet, ?Exam $exam = null): Sheet
    {
        $exam ??= $sheet->exam;
        $key = $exam->keyFor($sheet->series);
        $c = $w = $m = $b = $max = 0;

        foreach ($key as $q => $k) {
            if ($k === '') {
                continue; // question not in key: left out of all counts
            }
            $max++;
            $a = $sheet->answer($q);
            if ($a === '') {
                $b++;
            } elseif (strlen($a) > 1) {
                $m++;
            } elseif ($a === $k) {
                $c++;
            } else {
                $w++;
            }
        }

        $penalised = $w + (config('omr.multiple_counts_as_wrong') ? $m : 0);
        $score = $c * $exam->marks_correct - $penalised * $exam->marks_wrong;
        $full = $max * $exam->marks_correct;

        $sheet->forceFill([
            'correct' => $c,
            'wrong' => $w,
            'multiple' => $m,
            'blank' => $b,
            'max_questions' => $max,
            'score' => round($score, 2),
            'percentage' => $full > 0 ? round($score / $full * 100, 2) : 0,
        ])->save();

        return $sheet;
    }

    public function rescoreExam(Exam $exam): int
    {
        $n = 0;
        $exam->sheets()->whereNotIn('status', ['pending', 'processing', 'failed'])
            ->chunkById(200, function ($sheets) use ($exam, &$n) {
                foreach ($sheets as $s) {
                    $this->score($s, $exam);
                    $n++;
                }
            });

        return $n;
    }

    /** Adds a competition rank (1, 2, 2, 4 …) to scored sheets, highest score first. */
    public static function ranked(Collection $sheets): Collection
    {
        $scored = $sheets->filter(fn ($s) => in_array($s->status, ['processed', 'review', 'verified']))
            ->sortByDesc('score')->values();
        $rank = 0;
        $prev = null;
        foreach ($scored as $i => $s) {
            if ($prev === null || $s->score < $prev) {
                $rank = $i + 1;
                $prev = $s->score;
            }
            $s->rank = $rank;
        }

        return $sheets;
    }
}
