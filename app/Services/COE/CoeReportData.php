<?php

namespace App\Services\COE;

use App\Models\ExaminationDrive;
use Illuminate\Support\Facades\DB;

/**
 * COE → Reports: live data of Subject-wise Breakup of Marks and Final Marks Tabulation.
 * Marks follow Merit & Ranking (approved only, ResultMarksService::resultMarks()). Re-exam drives
 * are left out: a re-exam has its own sheet and never changes the main marks.
 */
class CoeReportData
{
    public function __construct(private ResultMarksService $results)
    {
    }

    /** "90" or "172.50". */
    public static function number(float $v): string
    {
        return number_format($v, floor($v) === $v ? 0 : 2, '.', '');
    }

    /**
     * Course and Examination filters: Active and Closed main drives. A course or drive that is not
     * in the list (or a drive of another course) falls back to the newest one. $director false:
     * Director's Assessment drives are not offered (the breakup folds them into column B).
     *
     * @return array{courses:array<int,string>, drives:array<int,string>, course:?int, drive:?ExaminationDrive}
     */
    public function filters(?int $coursePk, ?int $drivePk, bool $director = true): array
    {
        $all = $this->drives()->filter(fn ($d) => $d->course !== null
            && ($director || ! ResultMarksService::isDirectorAssessment($d)));

        $courses = $all->unique('course_master_pk')->mapWithKeys(function ($d) {
            $name = CourseParticipants::plainName($d->course->course_name ?? '');
            $short = CourseParticipants::plainName($d->course->couse_short_name ?? '');

            return [(int) $d->course_master_pk => $short !== '' && $short !== $name ? $short.' · '.$name : $name];
        });
        $picked = $drivePk ? $all->firstWhere('id', $drivePk) : null;
        if ($coursePk === null || ! isset($courses[$coursePk])) {
            $coursePk = $coursePk === null && $picked ? (int) $picked->course_master_pk : $courses->keys()->first();
        }
        $drives = $all->where('course_master_pk', $coursePk);

        return [
            'courses' => $courses->sort(SORT_NATURAL | SORT_FLAG_CASE)->all(),
            'drives' => $drives->mapWithKeys(fn ($d) => [(int) $d->id => self::driveName($d)])->all(),
            'course' => $coursePk,
            'drive' => $picked && (int) $picked->course_master_pk === $coursePk ? $picked : $drives->first(),
        ];
    }

    public static function driveName(ExaminationDrive $drive): string
    {
        return CourseParticipants::plainName($drive->drive_name) ?: 'Examination Drive #'.$drive->id;
    }

    /** Active and Closed main drives with components, newest first. */
    private function drives(?int $coursePk = null)
    {
        return ReexamService::excludeFrom(ExaminationDrive::with('course', 'examinationType')
            ->whereIn('status', [ExaminationDrive::STATUS_ACTIVE, ExaminationDrive::STATUS_CLOSED])
            ->when($coursePk, fn ($q) => $q->where('course_master_pk', $coursePk))
            ->whereHas('componentMaps'))
            ->orderByDesc('id')->get();
    }

    /** One drive's Result Compilation sheet and Merit & Ranking rows (student pk => row, in merit order). */
    private function read(ExaminationDrive $drive): array
    {
        $scope = $drive->status === ExaminationDrive::STATUS_CLOSED ? 'archived' : 'active';
        $course = (int) $drive->course_master_pk;
        $merit = $this->results->merit($scope, $course, (int) $drive->id);

        return [
            $this->results->courseSheets($scope, $course, (int) $drive->id)[$course] ?? null,
            // With no exam of the drive over yet, merit() lists the course's other drives instead.
            isset($merit['drives'][(int) $drive->id]) ? array_column($merit['rows'], null, 'student') : [],
        ];
    }

    /** @return array<int, object{service:?string, ot_code:?string}> keyed by student pk */
    private function students(array $students): array
    {
        return DB::table('student_master as s')
            ->leftJoin('service_master as sv', 'sv.pk', '=', 's.service_master_pk')
            ->whereIn('s.pk', $students)
            ->selectRaw("s.pk, COALESCE(NULLIF(TRIM(sv.service_short_name), ''), TRIM(sv.service_name)) as service, TRIM(s.generated_OT_code) as ot_code")
            ->get()->keyBy('pk')->all();
    }

    private static function person(int $pk, array $r, array $students): array
    {
        return [
            'student' => $pk,
            'roll' => (string) ($r['roll'] ?? ''),
            // The OT's own code (A01), not the Unique Participant Code that hides them from evaluators.
            'code' => (string) ($students[$pk]->ot_code ?? ''),
            'name' => (string) $r['name'],
            'service' => (string) ($students[$pk]->service ?? ''),
        ];
    }

    /**
     * Subject-wise Breakup of Marks: every OT with a total per subject, Total (A), the course's
     * Director's Assessment (B), Grand Total (A + B), ICT / Hindi (never added up) and Pass / Fail.
     *
     * B is summed over the course's Director's Assessment drives, as the marksheet does, so the rank
     * here is on A + B while Merit & Ranking ranks each drive on its own marks. An OT is ranked once
     * every mark of both is approved; the others follow in OT-code order with rank, totals and result
     * null, and a subject still short of an approved mark null. Pass needs both parts passed.
     *
     * @return array{subjects:array<int, array{name:string, max:float}>, maxA:float, maxB:?float, max:float, qualifying:array<string,?float>, rows:list<array>}
     */
    public function breakup(ExaminationDrive $drive): array
    {
        [$sheet, $merit] = $this->read($drive);
        $papers = array_fill_keys(array_keys(ResultMarksService::QUALIFYING), null);
        if ($sheet === null) {
            return ['subjects' => [], 'maxA' => 0.0, 'maxB' => null, 'max' => 0.0, 'qualifying' => $papers, 'rows' => []];
        }

        // Subjects in Merit & Ranking's order and by its short names, then any other.
        $subjects = $paperOf = $place = [];
        foreach ($sheet['subjects'] as $spk => $s) {
            if ($paper = ResultMarksService::qualifyingPaper(['subject' => $s['name'], 'subject_code' => $s['code']])) {
                $papers[$paper] = ($papers[$paper] ?? 0.0) + $s['max'];
                $paperOf[$spk] = $paper;

                continue;
            }
            $subjects[$spk] = ['name' => $s['name'], 'max' => (float) $s['max']];
            $place[$spk] = PHP_INT_MAX;
            foreach (array_keys(ResultMarksService::MERIT_SUBJECTS) as $i => $label) {
                if (array_intersect([mb_strtolower(trim($s['name'])), mb_strtolower(trim($s['code']))], ResultMarksService::MERIT_SUBJECTS[$label][0])) {
                    $subjects[$spk]['name'] = $label;
                    $place[$spk] = $i;
                    break;
                }
            }
        }
        uksort($subjects, fn ($x, $y) => $place[$x] <=> $place[$y]);
        $maxA = (float) array_sum(array_column($subjects, 'max'));

        // Part B per OT; waiting = sits one that is not fully approved yet.
        $maxB = null;
        $director = $waiting = $directorFailed = [];
        foreach ($this->drives((int) $drive->course_master_pk) as $d) {
            if ($d->id === $drive->id || ! ResultMarksService::isDirectorAssessment($d)) {
                continue;
            }
            [$bSheet, $bMerit] = $this->read($d);
            $maxB = ($maxB ?? 0.0) + array_sum(array_column($bSheet['subjects'] ?? [], 'max'));
            foreach ($bSheet['rows'] ?? [] as $pk => $r) {
                if ($r['sits'] === []) {
                    continue;
                }
                if ($r['pending'] !== [] || ! isset($bMerit[$pk])) {
                    $waiting[$pk] = true;

                    continue;
                }
                $director[$pk] = round(($director[$pk] ?? 0.0) + (float) $bMerit[$pk]['director'], 2);
                if ($bMerit[$pk]['result'] !== 'Pass') {
                    $directorFailed[$pk] = true;
                }
            }
        }

        $marks = $this->results->marks([(int) $drive->id]);
        $students = $this->students(array_keys($sheet['rows']));
        $ranked = $unranked = [];
        foreach ($sheet['rows'] as $pk => $r) {
            if ($r['sits'] === []) {
                continue;   // sits nothing on this drive
            }
            $row = self::person($pk, $r, $students) + ['rank' => null, 'subjects' => [], 'total_a' => null,
                'director' => isset($waiting[$pk]) ? null : ($director[$pk] ?? null), 'grand' => null, 'qualifying' => $papers, 'result' => null];
            foreach ($sheet['subjects'] as $spk => $s) {
                $total = in_array($spk, $r['pending'], true) || ! in_array($spk, $r['sits'], true) ? null
                    : round(array_sum(array_map(fn ($key) => isset($marks[$key][$pk]) && ResultMarksService::isFinal($marks[$key][$pk])
                        ? ResultMarksService::resultMarks($marks[$key][$pk]) : 0.0, array_keys($s['columns']))), 2);
                if (isset($subjects[$spk])) {
                    $row['subjects'][$spk] = $total;
                }
            }
            foreach ($papers as $paper => $max) {
                // null = not marked yet, 'NA' = the drive holds no such paper.
                $row['qualifying'][$paper] = $max === null ? 'NA' : ($merit[$pk]['qualifying'][$paper] ?? null);
            }
            if ($r['pending'] !== [] || ! isset($merit[$pk]) || isset($waiting[$pk])) {
                $unranked[] = $row;

                continue;
            }
            $row['total_a'] = (float) $merit[$pk]['total_a'];
            $row['grand'] = round($row['total_a'] + ($row['director'] ?? 0.0), 2);
            $row['result'] = $merit[$pk]['result'] === 'Pass' && ! isset($directorFailed[$pk]) ? 'Pass' : 'Fail';
            $ranked[] = $row;
        }
        usort($ranked, fn ($x, $y) => $y['grand'] <=> $x['grand'] ?: ResultMarksService::compareOtCodes($x['code'], $y['code']));
        foreach ($ranked as $i => $row) {
            // Equal Grand Totals share a rank (1, 2, 2, 4), as on Merit & Ranking.
            $ranked[$i]['rank'] = $i > 0 && $ranked[$i - 1]['grand'] === $row['grand'] ? $ranked[$i - 1]['rank'] : $i + 1;
        }

        return ['subjects' => $subjects, 'maxA' => $maxA, 'maxB' => $maxB, 'max' => $maxA + ($maxB ?? 0.0),
            'qualifying' => $papers, 'rows' => array_merge($ranked, $unranked)];
    }

    /**
     * Final Marks Tabulation: every OT of the drive with their approved mark per component (null =
     * not approved yet, or not sat; 'AB' = absent). Ranked OTs first, in Merit & Ranking's order, the
     * others in OT-code order. locked = OTs with every mark they owe approved.
     *
     * @return array{groups:list<array{name:string, columns:array<string,string>}>, rows:list<array>, services:list<string>, service:?string, locked:int, total:int}
     */
    public function tabulation(ExaminationDrive $drive, ?string $service): array
    {
        [$sheet, $merit] = $this->read($drive);
        if ($sheet === null) {
            return ['groups' => [], 'rows' => [], 'services' => [], 'service' => null, 'locked' => 0, 'total' => 0];
        }
        $marks = $this->results->marks([(int) $drive->id]);
        $order = array_flip(array_keys($merit));
        $students = $this->students(array_keys($sheet['rows']));

        $groups = [];
        foreach ($sheet['subjects'] as $s) {
            $groups[] = [
                'name' => $s['name'].' ('.self::number($s['max']).')',
                'columns' => array_map(fn ($c) => $c['component'].($c['topic'] !== '' ? ': '.$c['topic'] : '').' ('.self::number($c['max']).')', $s['columns']),
            ];
        }

        $rows = [];
        foreach ($sheet['rows'] as $pk => $r) {
            if ($r['sits'] === []) {
                continue;
            }
            $cells = [];
            foreach ($r['marks'] as $key => $shown) {
                $cells[$key] = $shown === null || $shown === 'AB' ? $shown : ResultMarksService::resultMarks($marks[$key][$pk]);
            }
            $rows[] = self::person($pk, $r, $students) + ['marks' => $cells, 'locked' => $r['pending'] === []];
        }
        // Stable sort: the unranked keep the OT-code order they came in.
        usort($rows, fn ($x, $y) => ($order[$x['student']] ?? PHP_INT_MAX) <=> ($order[$y['student']] ?? PHP_INT_MAX));

        $services = array_values(array_unique(array_filter(array_column($rows, 'service'))));
        sort($services, SORT_NATURAL | SORT_FLAG_CASE);
        $service = in_array($service, $services, true) ? $service : null;
        if ($service !== null) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['service'] === $service));
        }

        return [
            'groups' => $groups, 'rows' => $rows, 'services' => $services, 'service' => $service,
            'locked' => count(array_filter($rows, fn ($r) => $r['locked'])), 'total' => count($rows),
        ];
    }
}
