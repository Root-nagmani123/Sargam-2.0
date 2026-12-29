<?php

namespace Tests\Feature;

use App\DataTables\StudentAttendanceListDataTable;
use App\Http\Controllers\Admin\AttendanceController;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * The Marked / Not Marked status of a session on the attendance list.
 *
 * Every row is written inside a transaction that is rolled back.
 */
class AttendanceMarkedStatusTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    // Ids no real group / course / session / OT uses.
    private const GROUP = 2000000001;

    private const COURSE = 2000000002;

    private const SESSION = 2000000003;

    private const OT_A = 2000000011;

    private const OT_B = 2000000012;

    private const OT_LEFT = 2000000013;

    private const DAY = '2026-12-08';

    private function addMember(int $student, string $joined = '2026-12-01 10:00:00'): void
    {
        DB::table('student_course_group_map')->insert([
            'student_master_pk' => $student,
            'group_type_master_course_master_map_pk' => self::GROUP,
            'active_inactive' => 1,
            'created_date' => $joined,
        ]);
    }

    private function saveStatus(int $student, string $status): void
    {
        DB::table('course_student_attendance')->insert([
            'timetable_pk' => self::SESSION,
            'Student_master_pk' => $student,
            'group_type_master_course_master_map_pk' => self::GROUP,
            'course_master_pk' => self::COURSE,
            'status' => $status,
        ]);
    }

    private function isMarked(): bool
    {
        $method = new \ReflectionMethod(AttendanceController::class, 'allGroupMembersMarked');
        $method->setAccessible(true);

        return $method->invoke(app(AttendanceController::class), self::GROUP, self::COURSE, self::SESSION, self::DAY);
    }

    public function test_marked_when_an_ot_left_the_group_after_marking(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B);
        $this->saveStatus(self::OT_A, '1');
        $this->saveStatus(self::OT_B, '3');
        $this->saveStatus(self::OT_LEFT, '1');

        $this->assertTrue($this->isMarked());
    }

    public function test_row_of_an_ot_who_left_does_not_stand_in_for_an_unmarked_member(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B);
        $this->saveStatus(self::OT_A, '1');
        $this->saveStatus(self::OT_LEFT, '1');

        $this->assertFalse($this->isMarked());
    }

    public function test_member_saved_as_zero_is_not_marked(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B);
        $this->saveStatus(self::OT_A, '1');
        $this->saveStatus(self::OT_B, '0');

        $this->assertFalse($this->isMarked());
    }

    public function test_ot_who_joined_after_the_session_day_is_not_waited_for(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B, '2026-12-09 00:00:00');
        $this->assertFalse($this->isMarked());

        $this->saveStatus(self::OT_A, '1');
        $this->assertTrue($this->isMarked());
    }

    private function coverage(): string
    {
        $method = new \ReflectionMethod(AttendanceController::class, 'groupCoverage');
        $method->setAccessible(true);
        $coverage = $method->invoke(app(AttendanceController::class), self::GROUP, self::COURSE, self::SESSION, self::DAY);

        return ($coverage['marked'] ? 'Marked' : 'Not Marked') . ':' . $coverage['late_missing'];
    }

    public function test_marked_session_counts_later_ots_without_a_status(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B, '2026-12-10 09:00:00');
        $this->addMember(self::OT_LEFT, '2026-12-10 09:00:00');
        $this->saveStatus(self::OT_A, '1');
        $this->saveStatus(self::OT_LEFT, '0'); // Not Marked is not a status
        $this->assertSame('Marked:2', $this->coverage());

        $this->saveStatus(self::OT_B, '3');
        $this->assertSame('Marked:1', $this->coverage());
    }

    public function test_list_row_label_names_the_gap_only_when_there_is_one(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B, '2026-12-10 09:00:00');
        $this->saveStatus(self::OT_A, '1');

        $method = new \ReflectionMethod(AttendanceController::class, 'lateGapLabel');
        $method->setAccessible(true);
        $row = fn (int $session) => (object) [
            'group_pk' => self::GROUP, 'Programme_pk' => self::COURSE, 'timetable_pk' => $session,
            'timetable' => (object) ['START_DATE' => self::DAY],
        ];

        $this->assertSame('1 added later, no status', $method->invoke(app(AttendanceController::class), $row(self::SESSION)));
        // Nothing saved for this session: Not Marked already says so.
        $this->assertSame('', $method->invoke(app(AttendanceController::class), $row(self::SESSION + 50)));
    }

    public function test_ot_who_joined_on_the_session_day_is_waited_for(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B, '2026-12-08 23:59:59');
        $this->saveStatus(self::OT_A, '1');

        $this->assertFalse($this->isMarked());
    }

    public function test_every_member_counts_when_the_group_was_made_after_the_session(): void
    {
        $this->addMember(self::OT_A, '2026-12-14 10:00:00');
        $this->addMember(self::OT_B, '2026-12-14 10:00:00');
        $this->saveStatus(self::OT_A, '1');
        $this->assertFalse($this->isMarked());

        $this->saveStatus(self::OT_B, '1');
        $this->assertTrue($this->isMarked());
    }

    public function test_ot_saved_as_zero_opens_with_present_selected(): void
    {
        $this->addMember(self::OT_A);
        $this->addMember(self::OT_B);
        $this->saveStatus(self::OT_A, '0');
        $this->saveStatus(self::OT_B, '3');

        $table = new StudentAttendanceListDataTable(self::GROUP, self::COURSE, self::SESSION);
        $method = new \ReflectionMethod($table, 'statusRadioSelected');
        $method->setAccessible(true);

        $this->assertSame(1, $method->invoke($table, self::OT_A));
        $this->assertSame(3, $method->invoke($table, self::OT_B));
    }
}
