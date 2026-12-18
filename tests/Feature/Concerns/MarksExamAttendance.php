<?php

namespace Tests\Feature\Concerns;

use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use Illuminate\Support\Facades\DB;

/**
 * Result Entry reads each OT's attendance at the exam from the attendance module
 * (App\Services\COE\ExamAttendance: a timetable session of the course + subject on the exam day).
 * Tests mark it there before entering marks, as the attendance staff would.
 *
 * attendFor($marks) takes the payload Result Entry posts (column key => student pk => value) and
 * marks each OT Absent ('3') where the value is AB, else Present ('1'). A component with no exam
 * day gets its own (the drive's start date, plus one day per component already given one, at
 * most yesterday), so two components of a subject never share a session. Rows are written in the test's transaction.
 */
trait MarksExamAttendance
{
    /** @var array<int, string> component map id => the exam day given to it */
    private array $examDays = [];

    /** @var array<string, int> "course|subject|day" => timetable pk */
    private array $examSessions = [];

    /** @param  array<string, array<int|string, string>>  $marks */
    protected function attendFor(array $marks): void
    {
        foreach ($marks as $key => $cells) {
            [$driveId, $subjectPk, $componentPk] = array_map('intval', explode(':', (string) $key));
            $map = ExaminationDriveComponentMap::withoutGlobalScopes()
                ->where('examination_drive_id', $driveId)->where('subject_master_pk', $subjectPk)
                ->where('component_master_pk', $componentPk)->first();
            if (! $map) {
                continue;
            }
            $day = $this->examDayOf($map);
            $session = $this->examSession((int) ExaminationDrive::whereKey($driveId)->value('course_master_pk'), $subjectPk, $day);
            $coursePk = (int) ExaminationDrive::whereKey($driveId)->value('course_master_pk');
            foreach ($cells as $student => $value) {
                $this->markAttendance($session, $coursePk, (int) $student, strcasecmp(trim((string) $value), 'AB') === 0 ? '3' : '1');
            }
        }
    }

    /** Result Entry's save, after marking attendance from the payload as attendFor() does. */
    protected function postMarks(\Illuminate\Contracts\Auth\Authenticatable $user, array $payload)
    {
        $this->attendFor($payload['marks'] ?? []);

        return $this->actingAs($user)->postJson(route('admin.coe.faculty-result-entry.save'), $payload);
    }

    /** Marks one OT on the exam session of a column: '1' Present, '3' Absent, '0' Not Marked. */
    protected function attendOne(string $key, int $student, string $status): void
    {
        [$driveId, $subjectPk, $componentPk] = array_map('intval', explode(':', $key));
        $map = ExaminationDriveComponentMap::withoutGlobalScopes()
            ->where('examination_drive_id', $driveId)->where('subject_master_pk', $subjectPk)
            ->where('component_master_pk', $componentPk)->firstOrFail();
        $coursePk = (int) ExaminationDrive::whereKey($driveId)->value('course_master_pk');
        $this->markAttendance($this->examSession($coursePk, $subjectPk, $this->examDayOf($map)), $coursePk, $student, $status);
    }

    private function examDayOf(ExaminationDriveComponentMap $map): string
    {
        if (isset($this->examDays[$map->id])) {
            return $this->examDays[$map->id];
        }
        $start = $map->slotStart();
        if ($start !== null) {
            return $this->examDays[$map->id] = $start->format('Y-m-d');
        }
        if ($map->exam_date !== null) {
            return $this->examDays[$map->id] = $map->exam_date->format('Y-m-d');
        }
        // From the drive's start date on, one day per component, never after today (the exam is over).
        $start = ExaminationDrive::whereKey($map->examination_drive_id)->value('start_date');
        $day = \Carbon\Carbon::parse($start ?: now()->subDays(10))->addDays(count($this->examDays));
        $day = $day->min(now()->subDay())->format('Y-m-d');
        DB::table('examination_drive_component_maps')->where('id', $map->id)->update(['exam_date' => $day]);

        return $this->examDays[$map->id] = $day;
    }

    private function examSession(int $coursePk, int $subjectPk, string $day): int
    {
        return $this->examSessions["{$coursePk}|{$subjectPk}|{$day}"] ??= (int) DB::table('timetable')->insertGetId([
            'course_master_pk' => $coursePk,
            'subject_master_pk' => $subjectPk,
            'subject_module_master_pk' => 0,
            'subject_topic' => 'ZZ COE exam attendance test',
            'course_group_type_master' => 0,
            'group_name' => '[]',
            'venue_id' => 0,
            'START_DATE' => $day,
            'END_DATE' => $day,
            'active_inactive' => 1,
        ]);
    }

    private function markAttendance(int $session, int $coursePk, int $student, string $status): void
    {
        DB::table('course_student_attendance')->updateOrInsert(
            ['timetable_pk' => $session, 'Student_master_pk' => $student],
            ['course_master_pk' => $coursePk, 'group_type_master_course_master_map_pk' => 0, 'status' => $status],
        );
    }
}
