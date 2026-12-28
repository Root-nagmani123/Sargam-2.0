<?php

namespace App\Services\COE;

use App\Models\COE\AttendanceRecord;
use App\Models\COE\EvaluationMark;
use App\Models\CourseMaster;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * An OT's attendance at an exam paper (drive + subject + component), marked by COE on
 * Attendance Records (decided 2026-12-18; replaces 2026-12-17's reading of the timetable
 * attendance module). Stored in coe_exam_attendance (AttendanceRecord): 1 Present, 2 Absent,
 * no row = not marked.
 *
 * Evaluation & Marks Entry reads it (forColumns): Absent = the mark is AB, Present = the faculty
 * enters marks, not marked = the faculty's marks stay a draft until COE marks it.
 *
 * Attendance Records (sheet / save): every paper of an open drive from its exam day on
 * (ResultMarksService::attendanceColumns); an OT whose marks the faculty approved is locked.
 */
class ExamAttendance
{
    public const PRESENT = 'present';

    public const ABSENT = 'absent';

    /** Value on the page / in a save => coe_exam_attendance.status */
    public const STATUSES = [self::PRESENT => AttendanceRecord::STATUS_PRESENT, self::ABSENT => AttendanceRecord::STATUS_ABSENT];

    private ResultMarksService $results;

    public function __construct(?ResultMarksService $results = null)
    {
        $this->results = $results ?? app(ResultMarksService::class);
    }

    /**
     * @param  list<array<string, mixed>>  $columns  ResultMarksService::column() rows (key, drive_id, map_id)
     * @return array{status: array<string, array<int, string>>, remarks: array<string, array<int, string>>, day: array<string, ?string>}
     *         status: column key => student pk => present | absent (missing = not marked);
     *         remarks: column key => student pk => COE's remarks; day: column key => Y-m-d of the exam;
     *         time: column key => the session's time ("10:00 – 11:30 AM"), null when the paper has no slot
     */
    public function forColumns(array $columns): array
    {
        $out = ['status' => [], 'remarks' => [], 'day' => [], 'time' => [], 'at' => []];
        if ($columns === []) {
            return $out;
        }

        $maps = ExaminationDriveComponentMap::withoutGlobalScopes()
            ->whereIn('id', array_unique(array_map(fn ($c) => (int) $c['map_id'], $columns)))
            ->get()->keyBy('id');
        $keys = [];
        foreach ($columns as $col) {
            $keys[$col['key']] = true;
            $map = $maps[(int) $col['map_id']] ?? null;
            $out['day'][$col['key']] = $map ? $this->examDay($map) : null;
            // The session's time (tester 2026-12-21): the CC's slot, else the Tentative Exam Range's.
            $out['time'][$col['key']] = $map ? self::sessionTime($map) : null;
            $out['at'][$col['key']] = $map?->slotStart()?->format('Y-m-d H:i');
        }

        AttendanceRecord::whereIn('examination_drive_id', array_unique(array_map(fn ($c) => (int) $c['drive_id'], $columns)))
            ->get(['examination_drive_id', 'subject_master_pk', 'component_master_pk', 'student_master_pk', 'status', 'remarks'])
            ->each(function (AttendanceRecord $r) use (&$out, $keys) {
                $key = $r->columnKey();
                if (! isset($keys[$key])) {
                    return;
                }
                $student = (int) $r->student_master_pk;
                $out['status'][$key][$student] = $r->isAbsent() ? self::ABSENT : self::PRESENT;
                if (trim((string) $r->remarks) !== '') {
                    $out['remarks'][$key][$student] = trim((string) $r->remarks);
                }
            });

        return $out;
    }

    /**
     * The Attendance Records sheet: one row per OT × paper on the tab's courses (Active = running
     * courses, Archived = the rest), narrowed by course, subject and component (a column key).
     * A filter value not on the tab is ignored.
     *
     * @return array{courses:array<int,string>, coursePk:?int, subjects:array<int,string>, subjectPk:?int, components:array<string,string>, componentKey:?string, columns:list<array>, rows:list<array>}
     */
    public function sheet(string $scope, ?int $coursePk, ?int $subjectPk, ?string $componentKey, ?int $driveId = null): array
    {
        $active = CourseMaster::activeRunning()->pluck('pk')->map(fn ($pk) => (int) $pk)->flip();
        $all = array_values(array_filter(
            $this->results->attendanceColumns(null, false),
            fn ($c) => isset($active[$c['course_pk']]) === ($scope !== 'archived')
        ));

        $courses = collect($all)->mapWithKeys(fn ($c) => [$c['course_pk'] => $c['course']])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
        $coursePk = isset($courses[$coursePk]) ? $coursePk : null;
        $columns = $coursePk === null ? $all : array_values(array_filter($all, fn ($c) => $c['course_pk'] === $coursePk));

        // Examination Drive filter: the drives of the course picked (every course: "Drive · Course").
        $drives = collect($columns)->mapWithKeys(fn ($c) => [
            (int) $c['drive_id'] => $coursePk === null ? $c['drive'].' · '.$c['course_short'] : $c['drive'],
        ])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
        $driveId = isset($drives[$driveId]) ? $driveId : null;
        if ($driveId !== null) {
            $columns = array_values(array_filter($columns, fn ($c) => (int) $c['drive_id'] === $driveId));
        }

        $subjects = collect($columns)->mapWithKeys(fn ($c) => [$c['subject_pk'] => $c['subject']])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
        $subjectPk = isset($subjects[$subjectPk]) ? $subjectPk : null;
        if ($subjectPk !== null) {
            $columns = array_values(array_filter($columns, fn ($c) => $c['subject_pk'] === $subjectPk));
        }

        // Component filter: "Component · Drive" (with "Subject — " in front when no subject is picked).
        $components = [];
        foreach ($columns as $col) {
            $label = $col['component'].' · '.$col['drive'];
            $components[$col['key']] = $subjectPk ? $label : $col['subject'].' — '.$label;
        }
        $componentKey = isset($components[$componentKey]) ? $componentKey : null;
        if ($componentKey !== null) {
            $columns = array_values(array_filter($columns, fn ($c) => $c['key'] === $componentKey));
        }
        // OTs only for the papers left (every drive's OTs were built on each load and Save).
        $columns = $this->results->withAttendanceStudents($columns);

        return [
            'courses' => $courses,
            'coursePk' => $coursePk,
            'drives' => $drives,
            'driveId' => $driveId,
            'subjects' => $subjects,
            'subjectPk' => $subjectPk,
            'components' => $components,
            'componentKey' => $componentKey,
            'columns' => $columns,
            'rows' => $this->rows($columns),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return list<array{key:string, student:int, roll:string, name:string, ot_code:string, course:string, subject:string, component:string, drive:string, day:?string, status:?string, remarks:string, locked:bool}>
     */
    private function rows(array $columns): array
    {
        if ($columns === []) {
            return [];
        }
        $attendance = $this->forColumns($columns);
        $driveIds = array_values(array_unique(array_column($columns, 'drive_id')));
        $marks = $this->results->marks($driveIds);

        $participants = [];
        foreach (ExaminationDrive::whereIn('id', $driveIds)->get() as $drive) {
            $participants[(int) $drive->id] = $this->results->participants($drive);
        }
        $students = array_values(array_unique(array_merge([], ...array_column($columns, 'students'))));
        $otCodes = [];
        foreach (array_chunk($students, 1000) as $chunk) {
            $otCodes += DB::table('student_master')->whereIn('pk', $chunk)->pluck('generated_OT_code', 'pk')
                ->map(fn ($c) => trim((string) $c))->all();
        }

        $rows = [];
        foreach ($columns as $col) {
            foreach ($col['students'] as $pk) {
                $p = $participants[$col['drive_id']][$pk] ?? [];
                $rows[] = [
                    'key' => $col['key'],
                    'student' => (int) $pk,
                    'roll' => (string) ($p['roll'] ?? ''),
                    'name' => (string) ($p['name'] ?? ''),
                    'ot_code' => (string) ($otCodes[$pk] ?? ''),
                    'course' => $col['course_short'],
                    'subject' => $col['subject'],
                    'component' => $col['component'],
                    'topic' => $col['topic'],
                    'drive' => $col['drive'],
                    'day' => $attendance['day'][$col['key']] ?? null,
                    'time' => $attendance['time'][$col['key']] ?? null,
                    // Sorts the Exam Date & Time column: date, then the slot's start (24-hour).
                    'sort' => $attendance['at'][$col['key']] ?? ($attendance['day'][$col['key']] ?? ''),
                    'status' => $attendance['status'][$col['key']][$pk] ?? null,
                    'remarks' => $attendance['remarks'][$col['key']][$pk] ?? '',
                    'locked' => (bool) ($marks[$col['key']][$pk] ?? null)?->isLocked(),
                ];
            }
        }
        // Roll number order (FC-101-2 before FC-101-10), then the paper.
        usort($rows, fn ($a, $b) => ResultMarksService::compareOtCodes($a['roll'] ?: $a['ot_code'], $b['roll'] ?: $b['ot_code'])
            ?: [$a['subject'], $a['component'], $a['drive']] <=> [$b['subject'], $b['component'], $b['drive']]);

        return $rows;
    }

    /**
     * Saves COE's Present / Absent (and remarks) for cells of $columns. $status / $remarks:
     * column key => student pk => value; only the cells sent change, and each needs a status.
     * All or nothing: any error saves nothing. An OT whose marks the faculty approved is locked.
     *
     * @return array{saved:int, errors:array<string,string>}  errors keyed "key|student", or "_"
     */
    public function save(User $user, array $columns, array $status, array $remarks = []): array
    {
        $byKey = [];
        foreach ($columns as $col) {
            $byKey[$col['key']] = $col + ['in' => array_flip(array_map('intval', $col['students']))];
        }

        $cells = [];
        $errors = [];
        foreach (array_unique(array_merge(array_keys($status), array_keys($remarks))) as $key) {
            $col = $byKey[$key] ?? null;
            if ($col === null) {
                return ['saved' => 0, 'errors' => ['_' => 'Some of these papers are not open for attendance. Reload the page.']];
            }
            $students = array_unique(array_merge(array_keys((array) ($status[$key] ?? [])), array_keys((array) ($remarks[$key] ?? []))));
            foreach ($students as $student) {
                if (! isset($col['in'][(int) $student])) {
                    return ['saved' => 0, 'errors' => ['_' => 'Some of these OTs do not sit this paper. Reload the page.']];
                }
                $value = strtolower(trim((string) ($status[$key][$student] ?? '')));
                $note = trim((string) ($remarks[$key][$student] ?? ''));
                if (! isset(self::STATUSES[$value])) {
                    $errors[$key.'|'.$student] = 'Mark the OT Present or Absent.';

                    continue;
                }
                if (mb_strlen($note) > AttendanceRecord::REMARKS_MAX) {
                    $errors[$key.'|'.$student] = 'Remarks can be at most '.AttendanceRecord::REMARKS_MAX.' characters.';

                    continue;
                }
                $cells[] = ['col' => $col, 'student' => (int) $student, 'status' => self::STATUSES[$value], 'remarks' => $note === '' ? null : $note];
            }
        }
        if ($errors) {
            return ['saved' => 0, 'errors' => $errors];
        }
        if ($cells === []) {
            return ['saved' => 0, 'errors' => []];
        }

        $userId = $user->user_id ?? $user->getKey();
        $refused = [];
        try {
            $saved = DB::transaction(function () use ($cells, $userId, &$refused) {
                // Re-checked under lock: the faculty may have approved since the page loaded.
                $locked = [];
                foreach (array_unique(array_map(fn ($c) => $c['col']['key'], $cells)) as $key) {
                    [$drive, $subject, $component] = array_map('intval', explode(':', $key));
                    EvaluationMark::where(['examination_drive_id' => $drive, 'subject_master_pk' => $subject, 'component_master_pk' => $component])
                        ->lockForUpdate()->get()
                        ->each(function (EvaluationMark $m) use (&$locked, $key) {
                            if ($m->isLocked()) {
                                $locked[$key.'|'.$m->student_master_pk] = true;
                            }
                        });
                }

                $saved = 0;
                foreach ($cells as $c) {
                    $cell = $c['col']['key'].'|'.$c['student'];
                    $record = AttendanceRecord::where([
                        'examination_drive_id' => $c['col']['drive_id'],
                        'subject_master_pk' => $c['col']['subject_pk'],
                        'component_master_pk' => $c['col']['component_pk'],
                        'student_master_pk' => $c['student'],
                    ])->lockForUpdate()->first();
                    if ($record && $record->status === $c['status'] && (string) $record->remarks === (string) $c['remarks']) {
                        continue;
                    }
                    if (isset($locked[$cell])) {
                        $refused[$cell] = 'The faculty has approved this OT\'s marks, so the attendance cannot change.';

                        continue;
                    }
                    if ($record) {
                        $record->update(['status' => $c['status'], 'remarks' => $c['remarks'], 'modified_by' => $userId, 'modified_date' => now()]);
                    } else {
                        AttendanceRecord::create([
                            'examination_drive_id' => $c['col']['drive_id'],
                            'subject_master_pk' => $c['col']['subject_pk'],
                            'component_master_pk' => $c['col']['component_pk'],
                            'student_master_pk' => $c['student'],
                            'status' => $c['status'],
                            'remarks' => $c['remarks'],
                            'created_by' => $userId,
                            'created_date' => now(),
                        ]);
                    }
                    $saved++;
                }
                if ($refused) {
                    // Rolls the whole save back: all or nothing.
                    throw new \RuntimeException('locked');
                }

                return $saved;
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return ['saved' => 0, 'errors' => ['_' => 'Someone else saved this attendance just now. Reload the page and try again.']];
            }
            Log::error('COE attendance save failed', ['error' => $e->getMessage()]);

            return ['saved' => 0, 'errors' => ['_' => 'Could not save the attendance. Try again.']];
        } catch (\RuntimeException $e) {
            if ($refused === []) {
                throw $e;
            }

            return ['saved' => 0, 'errors' => $refused + ['_' => 'Nothing was saved: the faculty has already approved the marks of some of these OTs. Reload the page.']];
        }

        return ['saved' => $saved, 'errors' => []];
    }

    /** The exam's (first) day: the slot's start (CC, else Tentative Exam Range), else exam_date. */
    /** The slot's time, "10:00 – 11:30 AM" (as Venue Allocation shows it); null without a slot. */
    public static function sessionTime(ExaminationDriveComponentMap $map): ?string
    {
        $from = $map->slotStart();
        if ($from === null) {
            return null;
        }
        $to = $map->slotEnd();
        if ($to === null) {
            return $from->format('h:i A');
        }

        return ($from->format('A') === $to->format('A') ? $from->format('h:i') : $from->format('h:i A')).' – '.$to->format('h:i A');
    }

    private function examDay(ExaminationDriveComponentMap $map): ?string
    {
        $start = $map->slotStart() ?? $map->exam_date;

        return $start ? Carbon::parse($start)->format('Y-m-d') : null;
    }
}
