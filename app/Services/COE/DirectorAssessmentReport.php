<?php

namespace App\Services\COE;

use App\Models\ExaminationDrive;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * COE → Reports → Director's Assessment Marks: one Director Assessment drive, one row per
 * evaluated OT, every component's marks and their total.
 *
 * The marks are Result Compilation's (ResultMarksService::courseSheets()): approved, before
 * moderation, so the report equals its Evaluated Participants List. Listed: the OTs with every
 * mark of the drive approved, the Training Section's Director mark included. Re-exam drives are
 * left out (Re-examination Tabulation is their report).
 *
 * The OT Code is the trainee's own (student_master.generated_OT_code), never the Unique
 * Participant Code: beside a name and roll number that would undo the anonymity of evaluation.
 */
class DirectorAssessmentReport
{
    /** The Training Section's own row, as the Figma names it. */
    private const DIRECTOR_LABEL = "Director's Overall";

    /** Weight of B in the President of India Gold Medal (A + 3 × B), Foundation Course. */
    private const GOLD_MEDAL_WEIGHT = 3;

    public function __construct(private ResultMarksService $results, private ReportSignatures $signatures)
    {
    }

    /**
     * The page for the filters given. An unknown course / drive / service falls back to the
     * default: the newest drive with approved marks (Active before Closed), every service.
     *
     * @return array<string, mixed> courses, drives (of the course), services; coursePk, driveId, service; report (null: no drive)
     */
    public function page(?int $coursePk, ?int $driveId, ?string $service): array
    {
        $all = $this->drives();
        $courses = $all->mapWithKeys(fn ($d) => [(int) $d->course_master_pk => self::courseName($d)])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();

        $default = fn (Collection $drives) => $drives->firstWhere('approved_marks', '>', 0) ?? $drives->first();
        $ofCourse = isset($courses[$coursePk]) ? $all->where('course_master_pk', $coursePk) : null;
        $drive = ($ofCourse ?? $all)->firstWhere('id', $driveId) ?? $default($ofCourse ?? $all);
        if (! $drive) {
            return ['courses' => [], 'drives' => [], 'services' => [], 'coursePk' => null, 'driveId' => null, 'service' => null, 'report' => null];
        }
        $coursePk = (int) $drive->course_master_pk;

        $report = $this->report($drive);
        $services = collect($report['rows'])->pluck('service')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $service = in_array($service, $services, true) ? $service : null;
        if ($service !== null) {
            $report['rows'] = array_values(array_filter($report['rows'], fn ($r) => $r['service'] === $service));
        }
        $report['average'] = self::average($report['columns'], $report['rows']);
        $report['average_label'] = $service === null ? 'Course average' : 'Average ('.$service.')';

        return [
            'courses' => $courses,
            'drives' => $all->where('course_master_pk', $coursePk)
                ->mapWithKeys(fn ($d) => [(int) $d->id => self::driveName($d).' · '.$d->academic_session])->all(),
            'services' => $services,
            'coursePk' => $coursePk,
            'driveId' => (int) $drive->id,
            'service' => $service,
            'report' => $report,
        ];
    }

    /** Director Assessment drives with results to show: released and CC-approved, Active first, newest first. */
    private function drives(): Collection
    {
        return ReexamService::excludeFrom(ExaminationDrive::with(['course', 'examinationType'])
            ->selectRaw('examination_drives.*, (select count(*) from coe_evaluation_marks m where m.examination_drive_id = examination_drives.id and m.status = 2) as approved_marks')
            ->whereIn('status', [ExaminationDrive::STATUS_ACTIVE, ExaminationDrive::STATUS_CLOSED])
            ->where('cc_status', ExaminationDrive::CC_APPROVED)
            ->whereHas('componentMaps'))
            ->orderBy('status')->orderByDesc('id')
            ->get()
            ->filter(fn ($d) => ResultMarksService::isDirectorAssessment($d))
            ->values();
    }

    /** @return array<string, mixed> */
    private function report(ExaminationDrive $drive): array
    {
        $coursePk = (int) $drive->course_master_pk;
        $scope = $drive->status === ExaminationDrive::STATUS_CLOSED ? 'archived' : 'active';
        $sheet = $this->results->courseSheets($scope, $coursePk, (int) $drive->id)[$coursePk] ?? ['subjects' => [], 'rows' => []];

        // The components in setup order, the Training Section's Director mark last.
        $columns = collect($sheet['subjects'])->flatMap(fn ($s) => array_values($s['columns']))
            ->sortBy(fn ($c) => (int) $c['director'])
            ->mapWithKeys(fn ($c) => [$c['key'] => [
                'name' => (count($sheet['subjects']) > 1 ? $c['subject'].' — ' : '').($c['director'] ? self::DIRECTOR_LABEL : $c['component']),
                'topic' => $c['topic'],
                'max' => (float) $c['max'],
            ]])->all();

        $sitting = array_filter($sheet['rows'], fn ($r) => $r['sits'] !== []);
        $evaluated = array_filter($sitting, fn ($r) => $r['pending'] === []);
        $students = DB::table('student_master as s')
            ->leftJoin('service_master as sv', 'sv.pk', '=', 's.service_master_pk')
            ->whereIn('s.pk', array_keys($evaluated))
            ->selectRaw("s.pk, TRIM(s.generated_OT_code) as ot_code, COALESCE(NULLIF(TRIM(sv.service_short_name), ''), TRIM(sv.service_name)) as service")
            ->get()->keyBy('pk');

        $rows = [];
        foreach ($evaluated as $pk => $r) {
            $rows[] = [
                'roll' => (string) $r['roll'],
                'ot_code' => (string) ($students[$pk]->ot_code ?? ''),
                'name' => CourseParticipants::plainName($r['name']),
                'service' => CourseParticipants::plainName($students[$pk]->service ?? ''),
                'marks' => array_intersect_key($r['marks'], $columns),   // float | 'AB' | null (not on that subject)
                'total' => round(array_sum(array_filter($r['subjects'], fn ($v) => $v !== null)), 2),
            ];
        }
        usort($rows, fn ($a, $b) => ResultMarksService::compareOtCodes($a['ot_code'], $b['ot_code'])
            ?: ResultMarksService::compareOtCodes($a['roll'], $b['roll']));

        $course = self::courseName($drive);
        $max = (float) array_sum(array_column($columns, 'max'));

        return [
            'course' => $course,
            'examination' => self::driveName($drive),
            'sub' => $course.' ('.$drive->academic_session.' Batch) · '.self::driveName($drive),
            'date' => now()->format('d M Y'),
            'columns' => $columns,
            'max' => $max,
            'rows' => $rows,
            'pending' => count($sitting) - count($evaluated),
            'note' => $this->note($drive, $max),
            'signatures' => $this->signatures->directorAssessment($drive),
        ];
    }

    /**
     * The averages of the rows shown. An absent paper counts 0, as in the OT's total and in
     * Result Compilation, so the component averages add up to the total's.
     *
     * @return array{marks: array<string, ?float>, total: ?float}
     */
    private static function average(array $columns, array $rows): array
    {
        $marks = [];
        foreach (array_keys($columns) as $key) {
            $given = array_filter(array_map(fn ($r) => $r['marks'][$key] ?? null, $rows), fn ($m) => $m !== null);
            $marks[$key] = $given ? array_sum(array_map(fn ($m) => $m === 'AB' ? 0.0 : (float) $m, $given)) / count($given) : null;
        }

        return ['marks' => $marks, 'total' => $rows ? array_sum(array_column($rows, 'total')) / count($rows) : null];
    }

    /**
     * How B counts. Only where Sargam adds it to a subject drive's Total (A): the Foundation
     * Course and Phase-I marksheets (MarksheetService). Total (A)'s maximum is named when the
     * course has exactly one subject drive; the gold medal rule is the Foundation Course's.
     */
    private function note(ExaminationDrive $drive, float $max): ?string
    {
        $template = MarksheetService::templateFor((string) $drive->course?->course_name, (string) $drive->course?->couse_short_name);
        if (! in_array($template, ['fc', 'phase1'], true)) {
            return null;
        }
        $subject = ReexamService::excludeFrom(ExaminationDrive::with(ExaminationDrive::resultRelations())
            ->where('course_master_pk', $drive->course_master_pk)
            ->where('status', '<>', ExaminationDrive::STATUS_DRAFT)
            ->where('cc_status', ExaminationDrive::CC_APPROVED))->get()
            ->reject(fn ($d) => ResultMarksService::isDirectorAssessment($d));
        $maxA = 0.0;
        if ($subject->count() === 1) {
            foreach ($subject->first()->componentMaps as $map) {
                $col = $this->results->column($subject->first(), $map);
                $maxA += ResultMarksService::qualifyingPaper($col) === null ? $col['max'] : 0;
            }
        }
        $n = fn (float $v) => ResultMarksService::number($v);
        $note = $maxA > 0
            ? "Director's Assessment (B) /{$n($max)} is added to Total (A) /{$n($maxA)} to arrive at Grand Total /{$n($maxA + $max)}"
            : "Director's Assessment (B) /{$n($max)} is added to Total (A) to arrive at the Grand Total";
        if ($template === 'fc') {
            $w = self::GOLD_MEDAL_WEIGHT;
            $note .= ", and is weighted {$w}× for the President of India Gold Medal ({$w} × {$n($max)} = {$n($w * $max)})";
        }

        return $note.'.';
    }

    private static function courseName(ExaminationDrive $drive): string
    {
        return CourseParticipants::plainName($drive->course?->course_name);
    }

    private static function driveName(ExaminationDrive $drive): string
    {
        return CourseParticipants::plainName($drive->drive_name) ?: 'Examination Drive #'.$drive->id;
    }

    /** A cell of the sheet: two decimals, AB when absent, "—" when the OT is not on that paper. */
    public static function cell(float|string|null $mark): string
    {
        return $mark === null ? '—' : (is_string($mark) ? $mark : number_format($mark, 2));
    }

    /** "/172.50", "/40": a header's maximum, as the Figma writes it. */
    public static function max(float $max): string
    {
        return '/'.(floor($max) === $max ? number_format($max, 0, '.', '') : number_format($max, 2, '.', ''));
    }
}
