<?php

namespace Omr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    protected $fillable = ['name', 'course', 'course_master_pk', 'drive_component_map_id', 'examination_drive_id',
        'subject_master_pk', 'component_master_pk', 'subject_name', 'component_name', 'exam_mode', 'exam_type',
        'max_marks', 'passing_marks', 'exam_date', 'total_questions', 'marks_correct', 'marks_wrong', 'answer_key', 'notes'];

    protected $casts = [
            'exam_date' => 'date',
            'answer_key' => 'array',
            'sheet_design' => 'array',
            'sheet_template' => 'array',
            'sheet_design_history' => 'array',
            'marks_correct' => 'float',
            'marks_wrong' => 'float',
            'max_marks' => 'float',
            'passing_marks' => 'float',
        ];

    /** The Sargam drive component this exam is linked to (null for a mock test). */
    public function driveComponent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Master\DriveComponentMap::class, 'drive_component_map_id', 'id');
    }

    /** The component's topic, typed at drive setup; '' when none. */
    public function topic(): string
    {
        return $this->drive_component_map_id ? trim((string) $this->driveComponent?->topic) : '';
    }

    /** Bubble template for this exam: the custom design, or the standard LBSNAA sheet. */
    public function omrTemplate(): array
    {
        return $this->omrTemplates()[0];
    }

    /**
     * Every layout a scan of this exam may have been printed from.
     * Custom designs: the current layout first, then the earlier one (sheets printed before 19 Nov 2026).
     */
    public function omrTemplates(): array
    {
        if (! empty($this->sheet_design)) {
            $gen = new \Omr\Services\SheetDesign();
            $designs = array_merge([$this->sheet_design], array_reverse((array) $this->sheet_design_history));
            $out = [];
            foreach ($designs as $i => $design) {
                foreach ([false, true] as $legacy) {
                    $tpl = $gen->build($design, ['legacy' => $legacy])['template'];
                    $tpl['layout_label'] = ($i === 0 ? 'current layout' : 'earlier layout '.$i).($legacy ? ' (first print style)' : '');
                    // same design with 2–6 series bubbles: a sheet printed with another series count is still read
                    foreach (range(2, 6) as $n) {
                        $labels = array_slice(range('A', 'Z'), 0, $n);
                        $alt = $gen->build(array_merge($design, ['series_labels' => implode(',', $labels)]), ['legacy' => $legacy])['template'];
                        $tpl['series_variants'][] = ['labels' => $alt['series_labels'], 'points' => $alt['series']];
                    }
                    $out[md5(json_encode([$tpl['questions'], $tpl['codes'] ?? null, $tpl['roll'], $tpl['series']]))] = $tpl;
                }
            }

            return array_values($out);
        }

        return [json_decode((string) file_get_contents(config('omr.template')), true)];
    }

    /** Keeps the layout being replaced, so sheets already printed from it stay readable. */
    public function rememberLayout(array $newDesign): void
    {
        if (empty($this->sheet_design)) {
            return;
        }
        $gen = new \Omr\Services\SheetDesign();
        $old = $gen->build($this->sheet_design)['template'];
        $new = $gen->build($newDesign)['template'];
        $sig = fn ($t) => md5(json_encode([$t['questions'], $t['codes'] ?? null, $t['roll'], $t['series'], $t['name_grid'] ?? null]));
        if ($sig($old) === $sig($new)) {
            return; // only text or colour changed: same bubble positions
        }
        $history = array_values(array_filter((array) $this->sheet_design_history,
            fn ($d) => $sig($gen->build($d)['template']) !== $sig($old)));
        $history[] = $this->sheet_design;
        $this->sheet_design_history = array_slice($history, -10);
    }

    /** Below this a scan's bubbles do not line up with a layout: it is not read (ProcessOmrSheet). */
    public const MIN_FIT = 0.22;

    /** Same bubbles, same layout: the signature two templates are compared on. */
    private static function layoutSignature(array $tpl): string
    {
        return md5(json_encode([$tpl['questions'] ?? null, $tpl['codes'] ?? null, $tpl['roll'] ?? null, $tpl['series'] ?? null]));
    }

    /**
     * For a scan none of this exam's layouts reads: the sheet design of another exam (its current
     * design), or the standard LBSNAA sheet, that it lines up with best, if any reaches MIN_FIT.
     * The sheet was then most likely printed from that exam.
     *
     * @return array{exam_id: ?int, name: string, fit: float}|null  exam_id null = the standard sheet
     */
    public function otherExamLayout(string $path, int $maxLayouts = 15, float $budgetSeconds = 20.0): ?array
    {
        // Each try reads the whole scan (~1.5 s), so: the exam it matched last time first (a batch of
        // wrongly printed sheets then costs one try each), then the same course, then the newest; at most
        // $maxLayouts different layouts, within $budgetSeconds, stopping early on a clear match.
        $hintKey = 'omr:other-layout:'.$this->getKey();
        $hint = \Illuminate\Support\Facades\Cache::get($hintKey);
        $seen = array_map(fn ($t) => self::layoutSignature($t), $this->omrTemplates());
        $candidates = [];
        $standard = $this->hasCustomSheet()
            ? [null, 'the standard LBSNAA sheet', json_decode((string) file_get_contents(config('omr.template')), true)]
            : null;
        if ($standard && $hint === 'standard') {
            $candidates[] = $standard;
        }
        $others = static::whereKeyNot($this->getKey())->whereNotNull('sheet_design')
            ->orderByRaw('id = ? desc', [is_int($hint) ? $hint : 0])
            ->when($this->course_master_pk, fn ($q) => $q->orderByRaw('course_master_pk <=> ? desc', [$this->course_master_pk]))
            ->orderByDesc('id')->limit(60)->get();
        foreach ($others as $other) {
            foreach ($other->omrTemplates() as $tpl) {
                if (str_starts_with((string) ($tpl['layout_label'] ?? ''), 'current layout')) {
                    $candidates[] = [(int) $other->getKey(), (string) $other->name, $tpl];
                }
            }
        }
        if ($standard && $hint !== 'standard') {
            array_splice($candidates, is_int($hint) ? 2 : 0, 0, [$standard]);
        }

        $best = null;
        $tried = 0;
        $start = microtime(true);
        foreach ($candidates as [$id, $name, $tpl]) {
            $sig = self::layoutSignature($tpl);
            if (in_array($sig, $seen, true)) {
                continue;
            }
            if ($tried >= $maxLayouts || microtime(true) - $start > $budgetSeconds) {
                break;
            }
            $seen[] = $sig;
            $tried++;
            try {
                $fit = (new \Omr\Services\OmrEngine($tpl, config('omr.engine')))->process($path)['fit'];
            } catch (\Throwable) {
                continue;
            }
            if ($fit >= self::MIN_FIT && ($best === null || $fit > $best['fit'])) {
                $best = ['exam_id' => $id, 'name' => $name, 'fit' => $fit];
                if ($fit >= 0.5) {
                    break; // clearly this one
                }
            }
        }
        if ($best) {
            \Illuminate\Support\Facades\Cache::put($hintKey, $best['exam_id'] ?? 'standard', now()->addDay());
        }

        return $best;
    }

    /** Reads a scan with every possible layout and keeps the one whose bubbles line up best. */
    public function readScan(string $path): array
    {
        $best = null;
        $error = null;
        foreach ($this->omrTemplates() as $tpl) {
            try {
                $r = (new \Omr\Services\OmrEngine($tpl, config('omr.engine')))->process($path);
                $r['layout'] = $tpl['layout_label'] ?? 'standard sheet';
                if ($best === null || $r['fit'] > $best['fit']) {
                    $best = $r;
                }
            } catch (\Throwable $e) {
                $error = $e;
            }
        }
        if ($best === null) {
            throw $error ?? new \RuntimeException('The sheet could not be read.');
        }

        return $best;
    }

    public function hasCustomSheet(): bool
    {
        return ! empty($this->sheet_design);
    }

    /** Start of the error a scan gets when it is not the current print of this exam's custom sheet. */
    public const OLD_PRINT = 'Not the current print of this exam’s OMR sheet';

    /** Version mark printed on this exam's custom sheets now (SheetDesign::version()); null = standard sheet. */
    public function sheetVersion(): ?int
    {
        return $this->hasCustomSheet() ? \Omr\Services\SheetDesign::version($this->sheet_design, \Omr\Services\SheetDesign::logoData()) : null;
    }

    /**
     * Why a scan read by readScan() is not the current print of this exam's custom sheet: no version
     * mark (printed before marks were added, or from an earlier design) or another version (the
     * design or logo changed after it was printed). Null when it is, for the standard sheet, or with
     * config omr.sheet_version_check off.
     */
    public function sheetVersionProblem(array $result): ?string
    {
        if (! config('omr.sheet_version_check', true) || ! $this->hasCustomSheet()) {
            return null;
        }
        $mark = $result['version'] ?? null;
        if (! is_array($mark) || ! $mark['present']) {
            return self::OLD_PRINT.': it has no sheet version mark, so it was printed before the current design '
                .'(or before version marks were printed). Print this exam’s sheets again from “Print blank sheets” and use those.';
        }
        if ($mark['value'] !== $this->sheetVersion()) {
            return self::OLD_PRINT.': it was printed from an older version of the design (the header, logo, text or layout '
                .'was changed and saved after it was printed; sheet version '.$mark['value'].', current '.$this->sheetVersion().'). '
                .'Print this exam’s sheets again from “Print blank sheets” and use those.';
        }

        return null;
    }

    /** Marks on the LBSNAA scale (component max marks), from the sheet's percentage. */
    public function scaledMarks(Sheet $sheet): ?float
    {
        return $this->max_marks ? round($sheet->percentage / 100 * $this->max_marks, 2) : null;
    }

    /**
     * Pass / Fail against the component's passing marks. In the master data passing marks are sometimes
     * larger than the maximum; those are treated as a percentage.
     */
    public function resultFor(Sheet $sheet): ?string
    {
        if ($this->passing_marks === null || ! in_array($sheet->status, ['processed', 'review', 'verified'], true)) {
            return null;
        }
        if ($this->max_marks && $this->passing_marks <= $this->max_marks) {
            return $this->scaledMarks($sheet) >= $this->passing_marks ? 'Pass' : 'Fail';
        }

        return $sheet->percentage >= $this->passing_marks ? 'Pass' : 'Fail';
    }

    public function passingLabel(): ?string
    {
        if ($this->passing_marks === null) {
            return null;
        }
        $n = rtrim(rtrim(number_format($this->passing_marks, 2), '0'), '.');

        return ($this->max_marks && $this->passing_marks <= $this->max_marks) ? $n.' of '.rtrim(rtrim(number_format($this->max_marks, 2), '0'), '.') : $n.'%';
    }

    /** Booklet series used by this exam: from the custom sheet design, otherwise A–D. */
    public function seriesList(): array
    {
        $d = $this->sheet_design ?? [];
        if ($d && ! empty($d['series_labels'])) {
            return explode(',', $d['series_labels']);
        }

        return ['A', 'B', 'C', 'D'];
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    /** Name from the candidate list for a fully read roll number, or null. */
    public function rosterName(?string $roll): ?string
    {
        if ($roll === null || $roll === '' || preg_match('/[^A-Z0-9]/', $roll)) {
            return null;
        }

        return $this->candidates()->where('roll_number', $roll)->value('name');
    }

    public function sheets(): HasMany
    {
        return $this->hasMany(Sheet::class);
    }

    /** Key for a booklet series, falling back to the default key. Returns [1 => 'A', 2 => '', ...]. */
    public function keyFor(?string $series): array
    {
        $keys = $this->answer_key ?? [];
        $list = ($series && ! empty($keys[$series])) ? $keys[$series] : ($keys['default'] ?? []);
        $out = [];
        for ($q = 1; $q <= $this->total_questions; $q++) {
            $out[$q] = strtoupper((string) ($list[$q - 1] ?? ''));
        }

        return $out;
    }

    public function keyString(string $series = 'default'): string
    {
        $list = $this->answer_key[$series] ?? [];
        if (! $list) {
            return '';
        }
        $s = '';
        foreach ($list as $a) {
            $s .= $a === '' ? '-' : $a;
        }

        return implode(' ', str_split($s, 10));
    }

    public function keyedCount(): int
    {
        return count(array_filter($this->keyFor(null), fn ($a) => $a !== ''));
    }
}
