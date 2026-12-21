<?php

namespace Tests\Feature\Concerns;

use App\Models\COE\AttendanceRecord;

/**
 * Result Entry reads each OT's attendance at the exam from Attendance Records, marked by COE
 * (App\Services\COE\ExamAttendance, table coe_exam_attendance). Tests mark it before entering
 * marks, as COE would.
 *
 * attendFor($marks) takes the payload Result Entry posts (column key => student pk => value) and
 * marks each OT Absent where the value is AB, else Present. Rows are written in the test's transaction.
 */
trait MarksExamAttendance
{
    /** @param  array<string, array<int|string, string>>  $marks */
    protected function attendFor(array $marks): void
    {
        foreach ($marks as $key => $cells) {
            foreach ($cells as $student => $value) {
                $this->attendOne((string) $key, (int) $student, strcasecmp(trim((string) $value), 'AB') === 0 ? '3' : '1');
            }
        }
    }

    /** Result Entry's save, after marking attendance from the payload as attendFor() does. */
    protected function postMarks(\Illuminate\Contracts\Auth\Authenticatable $user, array $payload)
    {
        $this->attendFor($payload['marks'] ?? []);

        return $this->actingAs($user)->postJson(route('admin.coe.faculty-result-entry.save'), $payload);
    }

    /** Marks one OT on a column: '1' Present, '3' Absent, '0' not marked (no row). */
    protected function attendOne(string $key, int $student, string $status): void
    {
        [$driveId, $subjectPk, $componentPk] = array_map('intval', explode(':', $key));
        $where = [
            'examination_drive_id' => $driveId,
            'subject_master_pk' => $subjectPk,
            'component_master_pk' => $componentPk,
            'student_master_pk' => $student,
        ];
        if ($status === '0') {
            AttendanceRecord::where($where)->delete();

            return;
        }
        AttendanceRecord::updateOrCreate($where, [
            'status' => $status === '3' ? AttendanceRecord::STATUS_ABSENT : AttendanceRecord::STATUS_PRESENT,
            'created_date' => now(),
        ]);
    }
}
