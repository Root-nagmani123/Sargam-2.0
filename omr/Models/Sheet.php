<?php

namespace Omr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sheet extends Model
{
    protected $fillable = [
        'exam_id', 'upload_name', 'path', 'file_hash', 'page', 'candidate_name', 'name_source', 'name_image', 'name_read', 'roll_number', 'roll_detail', 'ot_code', 'ot_detail', 'series', 'upload_series',
        'answers', 'fills', 'review', 'status', 'error', 'correct', 'wrong', 'multiple', 'blank',
        'max_questions', 'score', 'percentage', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
            'answers' => 'array',
            'fills' => 'array',
            'review' => 'array',
            'roll_detail' => 'array',
            'ot_detail' => 'array',
            'score' => 'float',
            'percentage' => 'float',
            'reviewed_at' => 'datetime',
        ];

    public const STATUS_LABELS = [
        'pending' => 'Waiting',
        'processing' => 'Reading',
        'processed' => 'Read',
        'review' => 'Needs review',
        'verified' => 'Verified',
        'failed' => 'Failed',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function answer(int $q): string
    {
        return (string) (($this->answers ?? [])[$q] ?? ($this->answers ?? [])[(string) $q] ?? '');
    }

    /**
     * Name taken from the file name: "himanshu_page-0001.jpg" -> "Himanshu".
     * Scanner names made only of numbers (e.g. "20261118224134_00003.jpg") give no name.
     */
    public static function nameFromFile(string $file): string
    {
        $base = pathinfo($file, PATHINFO_FILENAME);
        $base = preg_replace('/[_\-\s]*(page|scan|img|image)[_\-\s]*\d+$/i', '', $base);
        $base = trim(preg_replace('/[_\-.]+/', ' ', $base));
        if (! preg_match('/\p{L}/u', $base)) {
            return '';
        }

        return mb_convert_case($base, MB_CASE_TITLE, 'UTF-8');
    }

    /** Plain-language problems with the roll number, e.g. ["Digit 2: 1 and 4 both marked"]. */
    public function rollProblems(): array
    {
        $out = [];
        $detail = (array) $this->roll_detail;
        if (! $detail && $this->roll_number) {
            // sheets read before digit details were stored: work it out from the roll number itself
            foreach (str_split((string) $this->roll_number) as $ch) {
                $detail[] = $ch === '?' ? '' : ($ch === '#' ? '##' : $ch);
            }
        }
        foreach ($detail as $i => $marked) {
            if (is_array($marked)) {
                // newer reads: list of what was marked in each position (course letters first, then digits)
                if (count($marked) === 0) {
                    $out[] = 'Position '.($i + 1).': nothing marked';
                } elseif (count($marked) > 1) {
                    $out[] = 'Position '.($i + 1).': '.implode(' and ', $marked).' marked';
                }

                continue;
            }
            $marked = (string) $marked;
            if ($marked === '') {
                $out[] = 'Digit '.($i + 1).': nothing marked';
            } elseif ($marked === '##') {
                $out[] = 'Digit '.($i + 1).': more than one marked';
            } elseif (strlen($marked) > 1) {
                $out[] = 'Digit '.($i + 1).': '.implode(' and ', str_split($marked)).' marked';
            }
        }

        return $out;
    }

    public function otHasProblem(): bool
    {
        return (bool) preg_match('/[?#]/', (string) $this->ot_code);
    }

    public function rollHasProblem(): bool
    {
        return (bool) preg_match('/[?#]/', (string) $this->roll_number);
    }

    /**
     * A failed sheet that lines up with another exam's sheet (named in its error by ProcessOmrSheet):
     * ['exam' => that Exam] or ['standard' => true]; null otherwise.
     */
    public function printedForOtherLayout(): ?array
    {
        if ($this->status !== 'failed' || ! $this->error) {
            return null;
        }
        if (preg_match('/\(exam #(\d+)\)/', $this->error, $m) && ($exam = Exam::find((int) $m[1])) && $exam->getKey() !== $this->exam_id) {
            return ['exam' => $exam];
        }

        return str_contains($this->error, 'the standard LBSNAA sheet') ? ['standard' => true] : null;
    }
}
