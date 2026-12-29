<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CalendarController;
use App\Models\CalendarEvent;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/** Which groups the Edit Event page warns about. Every row is rolled back. */
class CalendarMarkedGroupWarningTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    public function test_only_current_groups_with_marked_attendance_are_listed(): void
    {
        [$course, $session, $marked, $unmarked, $former] = [2000000001, 2000000002, 2000000003, 2000000004, 2000000005];

        foreach ([$marked, $unmarked] as $group) {
            DB::table('course_group_timetable_mapping')->insert([
                'group_pk' => $group, 'Programme_pk' => $course, 'timetable_pk' => $session, 'course_group_type_master' => 0,
            ]);
        }
        foreach ([[$marked, 11, '1'], [$marked, 12, '3'], [$marked, 13, '0'], [$unmarked, 14, '0'], [$former, 15, '1']] as [$group, $student, $status]) {
            DB::table('course_student_attendance')->insert([
                'timetable_pk' => $session, 'Student_master_pk' => $student, 'course_master_pk' => $course,
                'group_type_master_course_master_map_pk' => $group, 'status' => $status,
            ]);
        }

        $event = new CalendarEvent();
        $event->pk = $session;
        $event->course_master_pk = $course;

        $method = new \ReflectionMethod(CalendarController::class, 'groupsWithMarkedAttendance');
        $method->setAccessible(true);

        $this->assertSame([$marked => 2], $method->invoke(app(CalendarController::class), $event));
    }
}
