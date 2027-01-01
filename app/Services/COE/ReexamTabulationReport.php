<?php

namespace App\Services\COE;

use App\Models\COE\EvaluationMark;
use App\Models\COE\Reexam;
use App\Models\ExaminationDrive;
use App\Services\COE\DirectorAssessmentReport as Format;

/**
 * COE → Reports → Re-examination Tabulation: one re-exam drive, one row per OT whose re-exam
 * result is in.
 *
 *   Result            ReexamService::result(), as the re-exam marksheet (the re-exam subjects only)
 *   re-exam marks     the re-exam's approved marks (a re-exam has no moderation)
 *   main-exam marks   as Merit & Ranking counts them: moderated where saved, else approved
 *   Revised Total     the main drive's subjects with the re-exam marks in place of the re-sat ones;
 *                     ICT / Hindi are qualifying, never totalled. Another re-exam's marks are not
 *                     used, as on Merit & Ranking's Re-exam filter.
 *   Director's mark   no re-exam: the main drive's stays in the subject and the total
 */
class ReexamTabulationReport
{
    public function __construct(private ResultMarksService $results, private ReexamService $reexams, private ReportSignatures $signatures)
    {
    }

    /**
     * The page for the filters given; an unknown one falls back to the default: the newest
     * re-exam with approved marks (Active before Closed).
     *
     * @return array{courses: array<int, string>, drives: array<int, string>, coursePk: ?int, driveId: ?int, report: ?array}
     */
    public function page(?int $coursePk, ?int $driveId): array
    {
        $links = ! ReexamService::enabled() ? collect()
            : Reexam::with(['reexamDrive' => fn ($q) => $q->with(ExaminationDrive::resultRelations()), 'mainDrive' => fn ($q) => $q->with(ExaminationDrive::resultRelations())])->get()
                ->filter(fn ($l) => $l->mainDrive && $l->reexamDrive
                    && in_array($l->reexamDrive->status, [ExaminationDrive::STATUS_ACTIVE, ExaminationDrive::STATUS_CLOSED], true)
                    && $l->reexamDrive->cc_status === ExaminationDrive::CC_APPROVED)
                ->sortBy([fn ($a, $b) => $a->reexamDrive->status <=> $b->reexamDrive->status, fn ($a, $b) => $b->reexam_drive_id <=> $a->reexam_drive_id])
                ->values();
        $name = fn ($l) => CourseParticipants::plainName($l->reexamDrive->course?->course_name);
        $courses = $links->mapWithKeys(fn ($l) => [(int) $l->reexamDrive->course_master_pk => $name($l)])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();

        $of = isset($courses[$coursePk]) ? $links->filter(fn ($l) => (int) $l->reexamDrive->course_master_pk === $coursePk) : $links;
        $marked = EvaluationMark::whereIn('examination_drive_id', $of->pluck('reexam_drive_id'))
            ->where('status', EvaluationMark::STATUS_APPROVED)->distinct()->pluck('examination_drive_id')->all();
        $link = $of->firstWhere('reexam_drive_id', $driveId) ?? $of->first(fn ($l) => in_array($l->reexam_drive_id, $marked)) ?? $of->first();
        if (! $link) {
            return ['courses' => [], 'drives' => [], 'coursePk' => null, 'driveId' => null, 'report' => null];
        }
        $coursePk = (int) $link->reexamDrive->course_master_pk;

        return [
            'courses' => $courses,
            'drives' => $links->filter(fn ($l) => (int) $l->reexamDrive->course_master_pk === $coursePk)
                ->mapWithKeys(fn ($l) => [(int) $l->reexam_drive_id => self::driveName($l->reexamDrive).' · '.$l->reexamDrive->academic_session])->all(),
            'coursePk' => $coursePk,
            'driveId' => (int) $link->reexam_drive_id,
            'report' => $this->report($link->mainDrive, $link->reexamDrive),
        ];
    }

    private function report(ExaminationDrive $main, ExaminationDrive $reexam): array
    {
        DirectorAssessmentService::ensureRows([$main, $reexam]);
        $result = $this->reexams->result($reexam);
        $marks = $this->results->marks([(int) $main->id, (int) $reexam->id]);
        $participants = $this->results->participants($reexam);
        $subjects = $this->results->groupBySubject($main->componentMaps->sortBy('id')->map(fn ($m) => $this->results->column($main, $m))->values()->all());
        $reMaps = $reexam->componentMaps->sortBy('id')->groupBy('subject_master_pk');

        $done = array_filter($result['ots'], fn ($ot) => $ot['result'] !== ReexamService::RESULT_PENDING);
        $resat = collect($done)->flatMap(fn ($ot) => array_column($ot['subjects'], 'pk'))->unique()->all();

        // The totalled subjects; a qualifying paper only when it was re-sat.
        $columns = [];
        foreach ($subjects as $pk => $s) {
            $qualifying = ResultMarksService::qualifyingPaper(['subject' => $s['name'], 'subject_code' => $s['code']]) !== null;
            if (! $qualifying || in_array($pk, $resat, true)) {
                $columns[$pk] = ['name' => $s['name'].($qualifying ? ' (Qualifying)' : ''), 'max' => (float) $s['max'], 'qualifying' => $qualifying, 'topics' => ResultMarksService::topicLines($s['columns'])];
            }
        }

        $rows = [];
        foreach ($done as $pk => $ot) {
            $sat = array_column($ot['subjects'], 'pk');
            $cells = $before = $dates = [];
            $total = 0.0;
            foreach ($columns as $subjectPk => $c) {
                $resits = in_array($subjectPk, $sat, true);
                $old = $new = [];
                foreach ($subjects[$subjectPk]['columns'] as $key => $col) {
                    // A Director paper is owed only by mapped OTs.
                    if ($col['mapped_only'] && ! isset($marks[$key][$pk]) && ! ResultMarksService::isMapped($participants[$pk] ?? [], $subjectPk)) {
                        continue;
                    }
                    $old[] = $this->value($marks[$key][$pk] ?? null, false);
                    $again = $resits && ($reMaps->get($subjectPk) ?? collect())->contains('component_master_pk', $col['component_pk']);
                    $new[] = $again ? $this->value($marks[$reexam->id.':'.$subjectPk.':'.$col['component_pk']][$pk] ?? null, true) : end($old);
                }
                if ($resits) {
                    $cells[$subjectPk] = self::sum($new);
                    $before[] = ['subject' => $c['name'], 'mark' => self::sum($old)];
                    foreach ($reMaps->get($subjectPk) ?? [] as $map) {
                        $day = $map->slotStart() ?? $map->exam_date;
                        $dates[] = $day?->format('Y-m-d');
                    }
                }
                if (! $c['qualifying']) {
                    // A main mark not final: no total rather than a wrong one.
                    $total = $total === null || in_array(null, $new, true) ? null : $total + array_sum(array_map('floatval', $new));
                }
            }
            $rows[] = [
                'roll' => $ot['roll'],
                'ot_code' => trim((string) $ot['ot_code']),
                'name' => CourseParticipants::plainName($ot['name']),
                'service' => CourseParticipants::plainName($ot['service']),
                'cells' => $cells,
                'main' => implode('; ', array_map(fn ($b) => $b['subject'].': '.Format::cell($b['mark']), $before)),
                'days' => array_values(array_unique(array_filter($dates))),
                'total' => $total === null ? null : round($total, 2),
                'result' => strtoupper($ot['result']),
                'absent' => $cells !== [] && array_filter($cells, fn ($m) => $m !== 'AB') === [],
            ];
        }
        usort($rows, fn ($a, $b) => ResultMarksService::compareOtCodes($a['ot_code'], $b['ot_code']) ?: ResultMarksService::compareOtCodes($a['roll'], $b['roll']));

        $days = collect($rows)->pluck('days')->flatten()->unique()->sort()->values();
        foreach ($rows as &$row) {
            $row['date'] = self::days($row['days']);
        }
        unset($row);
        $held = $days->isEmpty() ? '' : ' · Re-examination held on '.self::day($days->first()).($days->count() > 1 ? ' to '.self::day($days->last()) : '');
        $director = ResultMarksService::isDirectorAssessment($main);
        $absent = count(array_filter($rows, fn ($r) => $r['absent']));

        return [
            'sub' => CourseParticipants::plainName($reexam->course?->course_name).' ('.$reexam->academic_session.' Batch) · '.self::driveName($reexam).$held,
            'date' => now()->format('d M Y'),
            'columns' => $columns,
            'total_label' => 'Revised Total ('.($director ? 'B' : 'A').')',
            'max' => (float) array_sum(array_column(array_filter($columns, fn ($c) => ! $c['qualifying']), 'max')),
            'rows' => $rows,
            'pending' => count($result['ots']) - count($rows),
            'counts' => [
                'Appeared' => count($rows) - $absent,
                'Absent' => $absent,
                'Passed' => count(array_filter($rows, fn ($r) => $r['result'] === 'PASS')),
                'Failed' => count(array_filter($rows, fn ($r) => $r['result'] === 'FAIL')),
            ],
            'note' => 'Only re-examination subjects are filled; all other subjects retain main-examination marks. '
                .($director ? 'The Director\'s Assessment has no re-examination: its main-examination mark is included. ' : '').'Eligibility: absent, or below the passing marks in a component ('
                .ResultMarksService::number(ResultMarksService::PASSING_PERCENT).'%; Royal Bhutan services '.ResultMarksService::number(ResultMarksService::BHUTAN_PASSING_PERCENT).'%).',
            'signatures' => $this->signatures->results($reexam),
        ];
    }

    /** A final mark's value, 'AB', or null when it is not final. */
    private function value(?EvaluationMark $m, bool $reexam): float|string|null
    {
        return ! ReexamService::markIsFinal($m, $reexam) ? null : ($m->is_absent ? 'AB' : ReexamService::markValue($m, $reexam));
    }

    /** A subject's cell: AB when absent in every component, "30.00 (AB)" when in some; null while a mark is missing. */
    private static function sum(array $values): float|string|null
    {
        if ($values === [] || in_array(null, $values, true)) {
            return null;
        }
        $given = array_filter($values, fn ($v) => $v !== 'AB');
        $sum = round(array_sum($given), 2);

        return $given === [] ? 'AB' : (count($given) < count($values) ? number_format($sum, 2).' (AB)' : $sum);
    }

    private static function day(string $day): string
    {
        return date('d M Y', strtotime($day));
    }

    private static function days(array $days): string
    {
        sort($days);

        return $days ? implode(', ', array_map([self::class, 'day'], $days)) : '—';
    }

    private static function driveName(ExaminationDrive $drive): string
    {
        return CourseParticipants::plainName(ReexamService::driveName($drive));
    }
}
