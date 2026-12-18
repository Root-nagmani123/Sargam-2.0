<?php

namespace App\Services\COE;

use App\Models\ExaminationDriveComponentMap;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An OT's attendance at an exam, read from the attendance module (decided 2026-12-17): the
 * attendance marked on a timetable session of the drive's course and the component's subject on
 * the exam day (`timetable` + `course_student_attendance`). Sargam never writes it here: whoever
 * marks attendance today marks it there, and Result Entry reads it on the next load.
 *
 *   exam day      the CC's slot (proposed_start_at), else the Tentative Exam Range's
 *                 (exam_start_at), else exam_date .. exam_end_date; none = no session
 *   sessions      active, not a break, course + subject, on an exam day; the one(s) overlapping
 *                 the exam time first (class_session "02:00 PM - 04:30 PM"), then the newest
 *   status        '3' Absent = absent; '1' Present, '2' Late, '4' MDO, '5' Escort, '6' Medical,
 *                 '7' Other Exempt = present; '0' / no row = not marked. The first session (in
 *                 that order) where the OT is marked decides.
 *
 * Not marked (or no session at all): the faculty's marks stay a draft until it is marked.
 */
class ExamAttendance
{
    public const PRESENT = 'present';

    public const ABSENT = 'absent';

    /** course_student_attendance.status (ENUM of strings) that counts as absent at the exam. */
    private const ABSENT_STATUS = '3';

    /**
     * @param  list<array<string, mixed>>  $columns  ResultMarksService::column() rows (map_id, course_pk, subject_pk, students)
     * @return array{status: array<string, array<int, string>>, sessions: array<string, bool>, day: array<string, ?string>}
     *         status: column key => student pk => present | absent (missing = not marked);
     *         sessions: column key => a timetable session exists for it; day: column key => Y-m-d of the exam
     */
    public function forColumns(array $columns): array
    {
        $out = ['status' => [], 'sessions' => [], 'day' => []];
        if ($columns === []) {
            return $out;
        }

        // Director rows are hidden by a global scope; Result Entry never has one, but read any.
        $maps = ExaminationDriveComponentMap::withoutGlobalScopes()
            ->whereIn('id', array_unique(array_map(fn ($c) => (int) $c['map_id'], $columns)))
            ->get()->keyBy('id');

        $windows = [];
        foreach ($columns as $col) {
            $map = $maps[(int) $col['map_id']] ?? null;
            $window = $map ? $this->window($map) : null;
            $out['sessions'][$col['key']] = false;
            $out['day'][$col['key']] = $window ? $window['from'] : null;
            if ($window) {
                $windows[$col['key']] = $window + ['course' => (int) $col['course_pk'], 'subject' => (int) $col['subject_pk']];
            }
        }
        if ($windows === []) {
            return $out;
        }

        $sessions = DB::table('timetable')
            ->whereIn('course_master_pk', array_unique(array_column($windows, 'course')))
            ->whereIn('subject_master_pk', array_unique(array_column($windows, 'subject')))
            ->where('active_inactive', 1)
            ->where(fn ($q) => $q->whereNull('is_break')->orWhere('is_break', 0))
            ->whereDate('START_DATE', '<=', max(array_column($windows, 'to')))
            ->whereRaw('DATE(COALESCE(END_DATE, START_DATE)) >= ?', [min(array_column($windows, 'from'))])
            ->orderByDesc('pk')
            ->get(['pk', 'course_master_pk', 'subject_master_pk', 'START_DATE', 'END_DATE', 'class_session']);

        // column key => its sessions, overlapping the exam time first, then newest first.
        $byColumn = [];
        foreach ($windows as $key => $w) {
            $mine = [];
            foreach ($sessions as $s) {
                $start = substr((string) $s->START_DATE, 0, 10);
                $end = substr((string) ($s->END_DATE ?: $s->START_DATE), 0, 10);
                if ((int) $s->course_master_pk !== $w['course'] || (int) $s->subject_master_pk !== $w['subject']
                    || $start > $w['to'] || $end < $w['from']) {
                    continue;
                }
                $mine[] = ['pk' => (int) $s->pk, 'overlaps' => $this->overlaps($s->class_session, $w)];
            }
            usort($mine, fn ($a, $b) => [$b['overlaps'], $b['pk']] <=> [$a['overlaps'], $a['pk']]);
            $byColumn[$key] = array_column($mine, 'pk');
            $out['sessions'][$key] = $mine !== [];
        }

        $sessionPks = array_values(array_unique(array_merge([], ...array_values($byColumn))));
        $students = array_values(array_unique(array_merge([], ...array_map(
            fn ($c) => array_map('intval', $c['students'] ?? []), array_filter($columns, fn ($c) => isset($byColumn[$c['key']]))
        ))));
        if ($sessionPks === [] || $students === []) {
            return $out;
        }

        // session pk => student pk => status, marked rows only.
        $marked = [];
        foreach (array_chunk($students, 1000) as $chunk) {
            DB::table('course_student_attendance')
                ->whereIn('timetable_pk', $sessionPks)
                ->whereIn('Student_master_pk', $chunk)
                ->whereNotNull('status')
                ->where('status', '!=', '0')
                ->orderBy('pk')
                ->get(['timetable_pk', 'Student_master_pk', 'status'])
                ->each(function ($r) use (&$marked) {
                    $marked[(int) $r->timetable_pk][(int) $r->Student_master_pk] = (string) $r->status;
                });
        }

        foreach ($columns as $col) {
            foreach ($byColumn[$col['key']] ?? [] as $sessionPk) {
                foreach ($col['students'] ?? [] as $student) {
                    $student = (int) $student;
                    if (isset($out['status'][$col['key']][$student]) || ! isset($marked[$sessionPk][$student])) {
                        continue;
                    }
                    $out['status'][$col['key']][$student] = $marked[$sessionPk][$student] === self::ABSENT_STATUS
                        ? self::ABSENT
                        : self::PRESENT;
                }
            }
        }

        return $out;
    }

    /**
     * The exam's day(s) and, with a slot, its time.
     *
     * @return array{from:string, to:string, start:?string, end:?string}|null  dates Y-m-d, times H:i
     */
    private function window(ExaminationDriveComponentMap $map): ?array
    {
        $start = $map->slotStart();
        if ($start !== null) {
            $end = $map->slotEnd();

            return [
                'from' => $start->format('Y-m-d'),
                'to' => ($end && $end->gt($start) ? $end : $start)->format('Y-m-d'),
                'start' => $start->format('H:i'),
                'end' => $end?->format('H:i'),
            ];
        }
        if ($map->exam_date === null) {
            return null;
        }
        $from = Carbon::parse($map->exam_date)->format('Y-m-d');
        $to = $map->exam_end_date ? Carbon::parse($map->exam_end_date)->format('Y-m-d') : $from;

        return ['from' => $from, 'to' => max($from, $to), 'start' => null, 'end' => null];
    }

    /** Does a session's "hh:mm AM - hh:mm PM" overlap the exam time? False when either is unknown. */
    private function overlaps(?string $classSession, array $window): bool
    {
        if ($window['start'] === null || ! preg_match(
            '/(\d{1,2}:\d{2}\s*[AP]M)\s*-\s*(\d{1,2}:\d{2}\s*[AP]M)/i', (string) $classSession, $m
        )) {
            return false;
        }
        try {
            $from = Carbon::parse($m[1])->format('H:i');
            $to = Carbon::parse($m[2])->format('H:i');
        } catch (\Throwable) {
            return false;
        }
        $examEnd = $window['end'] ?? $window['start'];

        return $from <= $examEnd && $to >= $window['start'];
    }
}
