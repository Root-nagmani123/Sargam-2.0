<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/** attendance:move-to-current-group. Every row is rolled back. */
class MoveAttendanceToCurrentGroupTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const OLD_GROUP = 2000000001;

    private const NEW_GROUP = 2000000002;

    private const COURSE = 2000000003;

    private const MEMBER = 2000000011;

    private const OUTSIDER = 2000000012;

    private const RESAVED = 2000000013;

    private function probeSession(): int
    {
        Storage::fake('local');

        $timetable = (int) DB::table('timetable')->insertGetId([
            'course_master_pk' => self::COURSE,
            'subject_master_pk' => 0,
            'subject_module_master_pk' => 0,
            'subject_topic' => 'Group move probe',
            'course_group_type_master' => 0,
            'group_name' => '[]',
            'venue_id' => 0,
            'class_session' => '09:00 AM - 10:00 AM',
            'START_DATE' => '2031-03-11',
            'END_DATE' => '2031-03-11',
            'active_inactive' => 1,
        ]);
        DB::table('course_group_timetable_mapping')->insert([
            'group_pk' => self::NEW_GROUP, 'Programme_pk' => self::COURSE, 'timetable_pk' => $timetable, 'course_group_type_master' => 0,
        ]);
        foreach ([self::MEMBER, self::RESAVED] as $student) {
            DB::table('student_course_group_map')->insert([
                'student_master_pk' => $student, 'group_type_master_course_master_map_pk' => self::NEW_GROUP, 'active_inactive' => 1,
            ]);
        }
        foreach ([[self::MEMBER, self::OLD_GROUP, '3'], [self::OUTSIDER, self::OLD_GROUP, '1'],
            [self::RESAVED, self::OLD_GROUP, '3'], [self::RESAVED, self::NEW_GROUP, '1']] as [$student, $group, $status]) {
            DB::table('course_student_attendance')->insert([
                'timetable_pk' => $timetable, 'Student_master_pk' => $student, 'course_master_pk' => self::COURSE,
                'group_type_master_course_master_map_pk' => $group, 'status' => $status,
            ]);
        }

        return $timetable;
    }

    /** @return array<int, string> "student:group:status", sorted */
    private function rows(int $timetable): array
    {
        return DB::table('course_student_attendance')->where('timetable_pk', $timetable)->get()
            ->map(fn ($r) => "{$r->Student_master_pk}:{$r->group_type_master_course_master_map_pk}:{$r->status}")
            ->sort()->values()->all();
    }

    public function test_reports_without_changing_anything_by_default(): void
    {
        $timetable = $this->probeSession();
        $before = $this->rows($timetable);

        $this->artisan('attendance:move-to-current-group', ['timetable' => [$timetable]])->assertExitCode(0);

        $this->assertSame($before, $this->rows($timetable));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_apply_moves_only_members_without_a_row_and_keeps_the_status(): void
    {
        $timetable = $this->probeSession();

        $this->artisan('attendance:move-to-current-group', ['timetable' => [$timetable], '--apply' => true])->assertExitCode(0);

        $this->assertSame([
            self::MEMBER . ':' . self::NEW_GROUP . ':3',
            self::OUTSIDER . ':' . self::OLD_GROUP . ':1',
            self::RESAVED . ':' . self::OLD_GROUP . ':3',
            self::RESAVED . ':' . self::NEW_GROUP . ':1',
        ], $this->rows($timetable));
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_not_marked_row_in_the_current_group_gives_way_to_the_real_status(): void
    {
        $timetable = $this->probeSession();
        DB::table('course_student_attendance')->insert([
            'timetable_pk' => $timetable, 'Student_master_pk' => self::MEMBER, 'course_master_pk' => self::COURSE,
            'group_type_master_course_master_map_pk' => self::NEW_GROUP, 'status' => '0',
        ]);
        $expected = [
            self::MEMBER . ':' . self::OLD_GROUP . ':0',
            self::MEMBER . ':' . self::NEW_GROUP . ':3',
            self::OUTSIDER . ':' . self::OLD_GROUP . ':1',
            self::RESAVED . ':' . self::OLD_GROUP . ':3',
            self::RESAVED . ':' . self::NEW_GROUP . ':1',
        ];

        $this->artisan('attendance:move-to-current-group', ['timetable' => [$timetable], '--apply' => true])->assertExitCode(0);
        $this->assertSame($expected, $this->rows($timetable));
        $files = Storage::disk('local')->allFiles();
        $this->assertCount(2, json_decode(Storage::disk('local')->get($files[0]), true));

        // A second run must not swap them back.
        $this->artisan('attendance:move-to-current-group', ['timetable' => [$timetable], '--apply' => true])->assertExitCode(0);
        $this->assertSame($expected, $this->rows($timetable));
    }

    public function test_skips_a_session_with_two_current_groups(): void
    {
        $timetable = $this->probeSession();
        DB::table('course_group_timetable_mapping')->insert([
            'group_pk' => self::OLD_GROUP, 'Programme_pk' => self::COURSE, 'timetable_pk' => $timetable, 'course_group_type_master' => 0,
        ]);
        $before = $this->rows($timetable);

        $this->artisan('attendance:move-to-current-group', ['timetable' => [$timetable], '--apply' => true])->assertExitCode(1);

        $this->assertSame($before, $this->rows($timetable));
    }
}
