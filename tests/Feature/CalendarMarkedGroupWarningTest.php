<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CalendarController;
use App\Models\CalendarEvent;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/** Which groups the Edit Event page warns about, and the same check when the event is saved. Every row is rolled back. */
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

    public function test_saving_without_a_marked_group_needs_confirmation(): void
    {
        [$course, $marked, $other] = [2000000001, 2000000003, 2000000004];
        $session = (int) DB::table('timetable')->insertGetId([
            'course_master_pk' => $course, 'subject_master_pk' => 0, 'subject_module_master_pk' => 0, 'subject_topic' => 'Group change probe',
            'course_group_type_master' => 0, 'group_name' => json_encode([(string) $marked]), 'venue_id' => 0,
            'class_session' => '09:00 AM - 10:00 AM', 'START_DATE' => '2031-03-11', 'END_DATE' => '2031-03-11', 'active_inactive' => 1,
        ]);
        DB::table('course_group_timetable_mapping')->insert([
            'group_pk' => $marked, 'Programme_pk' => $course, 'timetable_pk' => $session, 'course_group_type_master' => 0,
        ]);
        DB::table('course_student_attendance')->insert([
            'timetable_pk' => $session, 'Student_master_pk' => 11, 'course_master_pk' => $course,
            'group_type_master_course_master_map_pk' => $marked, 'status' => '1',
        ]);

        $user = $this->staffWithRole('Super Admin');
        $save = fn (array $groups, array $extra = []) => $this->as($user, ['Super Admin'])
            ->post(route('calendar.event.update', encrypt($session)), $extra + [
                'Course_name' => $course, 'subject_name' => 0, 'subject_module' => 0, 'topic' => 'Changed', 'group_type' => '0',
                'type_names' => $groups, 'faculty' => [0], 'vanue' => 0, 'shift_type' => 2, 'start_time' => '09:00', 'end_time' => '10:00',
                'start_datetime' => '2031-03-11',
            ]);
        $groups = fn () => DB::table('course_group_timetable_mapping')->where('timetable_pk', $session)->orderBy('group_pk')->pluck('group_pk')->map(fn ($g) => (int) $g)->all();

        $save([$other])->assertSessionHasErrors('type_names');
        $this->assertSame([$marked], $groups());
        $this->assertSame('Group change probe', DB::table('timetable')->where('pk', $session)->value('subject_topic'));

        // Keeping the marked group needs no confirmation.
        $save([$marked, $other])->assertSessionHasNoErrors()->assertRedirect(route('calendar.index'));
        $this->assertSame([$marked, $other], $groups());

        $save([$other], ['confirm_group_change' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('calendar.index'));
        $this->assertSame([$other], $groups());
    }
}
