<?php

namespace Tests\Feature;

use App\Models\LeaveApplication;
use App\Models\LeaveNatureMaster;
use App\Models\MDOEscotDutyMap;
use App\Services\Attendance\OtExemptionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Leave wins on the attendance sheet (PR #409, review F-003).
 *
 * An OT on an approved General Leave (Apply Leave on Behalf of OT) or PT Exemption
 * for a session is saved Absent, whatever the marker posts and even with a duty on
 * the same session (client's rule). The defaulter list, OT detail, My Counselee and
 * the dashboard read coveredSessions(), which must agree (F-001). The OT's own
 * Stationed Leave does not touch attendance.
 *
 * Every row is written inside a transaction that is rolled back.
 */
class AttendanceLeaveLockTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const DAY = '2031-03-11';

    private const TOPIC = 'PR409 leave lock probe';

    /** @return array{student: int, course: int, group: int} an OT in an active group on a course */
    private function member(): array
    {
        $row = DB::table('student_course_group_map as scgm')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'scgm.group_type_master_course_master_map_pk')
            ->join('course_master as cm', 'cm.pk', '=', 'g.course_name')
            ->where('scgm.active_inactive', 1)
            ->orderByDesc('scgm.pk')
            ->first(['scgm.student_master_pk as student', 'g.pk as grp', 'cm.pk as course']);

        if (! $row) {
            $this->markTestSkipped('no officer trainee mapped to a group on a course');
        }

        return ['student' => (int) $row->student, 'course' => (int) $row->course, 'group' => (int) $row->grp];
    }

    /** A session of the OT's group on DAY, not marked yet; returns the timetable pk. */
    private function probeSession(array $s, string $classSession): int
    {
        $timetable = DB::table('timetable')->insertGetId([
            'course_master_pk' => $s['course'],
            'subject_master_pk' => 0,
            'subject_module_master_pk' => 0,
            'subject_topic' => self::TOPIC,
            'course_group_type_master' => 0,
            'group_name' => '[]',
            'venue_id' => 0,
            'class_session' => $classSession,
            'START_DATE' => self::DAY,
            'END_DATE' => self::DAY,
            'active_inactive' => 1,
        ]);

        DB::table('course_group_timetable_mapping')->insert([
            'group_pk' => $s['group'],
            'Programme_pk' => $s['course'],
            'timetable_pk' => $timetable,
        ]);

        return (int) $timetable;
    }

    /** An approved, active leave of the OT on DAY. */
    private function leave(array $s, string $type, ?int $naturePk, ?string $from = null, ?string $to = null): void
    {
        DB::table('leave_application')->insert([
            'course_master_pk' => $s['course'],
            'student_master_pk' => $s['student'],
            'leave_type' => $type,
            'leave_nature_master_pk' => $naturePk,
            'from_date' => self::DAY . ' 00:00:00',
            'to_date' => self::DAY . ' 00:00:00',
            'time_from' => $from,
            'time_to' => $to,
            'total_days' => 1,
            'reason' => self::TOPIC,
            'status' => LeaveApplication::STATUS_APPROVED,
            'active_inactive' => 1,
            'submitted_at' => now(),
            'approved_at' => now(),
            'created_date' => now(),
        ]);
    }

    /** A nature of the given bucket (LEAVE = General Leave, STATIONED_LEAVE = the OT's own). */
    private function nature(string $bucket): int
    {
        $pk = DB::table('leave_nature_master')->where('leave_type', $bucket)->value('pk');
        if (! $pk) {
            $this->markTestSkipped("no leave nature in the {$bucket} bucket");
        }

        return (int) $pk;
    }

    /** An MDO duty of the OT on DAY, from–to. */
    private function mdoDuty(array $s, string $from, string $to): void
    {
        $mdo = MDOEscotDutyMap::getMdoDutyTypes()['mdo'] ?? null;
        if (! $mdo) {
            $this->markTestSkipped('no MDO duty type');
        }

        DB::table('mdo_escot_duty_map')->insert([
            'course_master_pk' => $s['course'],
            'mdo_duty_type_master_pk' => $mdo,
            'mdo_date' => self::DAY . ' 00:00:00',
            'Time_from' => $from,
            'Time_to' => $to,
            'selected_student_list' => $s['student'],
            'Remark' => self::TOPIC,
        ]);
    }

    /** The course's PT time, as the PT Exemption rule reads it. */
    private function ptTime(array $s, string $start, string $end): void
    {
        if (! Schema::hasColumns('course_master', ['pt_start_time', 'pt_end_time'])) {
            $this->markTestSkipped('course_master has no PT time columns');
        }

        DB::table('course_master')->where('pk', $s['course'])->update(['pt_start_time' => $start, 'pt_end_time' => $end]);
    }

    /** Save the sheet as the marker would, posting $status for the OT; returns the stored status. */
    private function save(array $s, int $timetable, string $status, array $extra = []): string
    {
        $marker = $this->staffWithRole('Super Admin');

        $this->as($marker, ['Super Admin'])->postJson(route('attendance.save'), array_merge([
            'group_pk' => $s['group'],
            'course_pk' => $s['course'],
            'timetable_pk' => $timetable,
            'student' => [$s['student'] => $status],
        ], $extra))->assertOk()->assertJson(['status' => 'success']);

        return (string) DB::table('course_student_attendance')
            ->where('timetable_pk', $timetable)->where('Student_master_pk', $s['student'])->value('status');
    }

    /** Whether the defaulter list / OT detail / My Counselee / dashboard count the session as covered. */
    private function covered(array $s, int $timetable): bool
    {
        return isset(OtExemptionResolver::coveredSessions([
            ['student' => $s['student'], 'course' => $s['course'], 'timetable' => $timetable],
        ])[OtExemptionResolver::sessionKey($s['student'], $s['course'], $timetable)]);
    }

    public function test_general_leave_saves_absent_over_the_posted_present(): void
    {
        $s = $this->member();
        $timetable = $this->probeSession($s, '14:00 to 15:00');
        $this->leave($s, LeaveApplication::TYPE_STATIONED_LEAVE, $this->nature(LeaveNatureMaster::TYPE_LEAVE));

        $this->assertSame('3', $this->save($s, $timetable, '1'));
    }

    public function test_leave_wins_over_a_duty_on_the_sheet_and_on_every_report(): void
    {
        $s = $this->member();
        $timetable = $this->probeSession($s, '14:00 to 15:00');
        $this->mdoDuty($s, '13:00:00', '16:00:00');
        $this->leave($s, LeaveApplication::TYPE_STATIONED_LEAVE, $this->nature(LeaveNatureMaster::TYPE_LEAVE));

        $this->assertSame('3', $this->save($s, $timetable, '1'), 'sheet: Absent, not the duty\'s Present');
        $this->assertFalse($this->covered($s, $timetable), 'reports: the Absent stands (F-001)');
    }

    /** Control: the duty alone still makes the session Present, on the sheet and the reports. */
    public function test_a_duty_without_leave_still_saves_present(): void
    {
        $s = $this->member();
        $timetable = $this->probeSession($s, '14:00 to 15:00');
        $this->mdoDuty($s, '13:00:00', '16:00:00');

        $this->assertSame('1', $this->save($s, $timetable, '3'));
        $this->assertTrue($this->covered($s, $timetable));
    }

    public function test_a_general_leave_with_times_locks_only_the_sessions_it_overlaps(): void
    {
        $s = $this->member();
        $inside = $this->probeSession($s, '14:00 to 15:00');
        $outside = $this->probeSession($s, '09:00 to 10:00');
        $this->leave($s, LeaveApplication::TYPE_STATIONED_LEAVE, $this->nature(LeaveNatureMaster::TYPE_LEAVE), '13:00:00', '18:00:00');

        $this->assertSame('3', $this->save($s, $inside, '1'));
        $this->assertSame('1', $this->save($s, $outside, '1'));
    }

    public function test_pt_exemption_locks_only_the_session_over_the_course_pt_time(): void
    {
        $s = $this->member();
        $this->ptTime($s, '06:00:00', '07:00:00');
        $pt = $this->probeSession($s, '06:00 to 07:00');
        $later = $this->probeSession($s, '10:00 to 11:00');
        $this->mdoDuty($s, '05:30:00', '07:30:00');
        $this->leave($s, LeaveApplication::TYPE_PT_EXEMPTION, null);

        $this->assertSame('3', $this->save($s, $pt, '1'), 'PT session: Absent, over the duty too');
        $this->assertFalse($this->covered($s, $pt));
        $this->assertSame('1', $this->save($s, $later, '1'), 'another session of the day: untouched');
    }

    public function test_the_ots_own_stationed_leave_does_not_touch_attendance(): void
    {
        $s = $this->member();
        $timetable = $this->probeSession($s, '14:00 to 15:00');
        $this->leave($s, LeaveApplication::TYPE_STATIONED_LEAVE, $this->nature(LeaveNatureMaster::TYPE_STATIONED_LEAVE));

        $this->assertSame('1', $this->save($s, $timetable, '1'));
    }

    /** An OT on leave is Absent by rule, so Save asks no Other Exemption reason for them. */
    public function test_an_ot_on_leave_needs_no_other_exemption_reason(): void
    {
        $s = $this->member();
        $timetable = $this->probeSession($s, '14:00 to 15:00');
        $this->leave($s, LeaveApplication::TYPE_STATIONED_LEAVE, $this->nature(LeaveNatureMaster::TYPE_LEAVE));

        $stored = $this->save($s, $timetable, '3', ['other_exemption' => [$s['student'] => 1]]);

        $this->assertSame('3', $stored);
        $this->assertNull(DB::table('course_student_attendance')
            ->where('timetable_pk', $timetable)->where('Student_master_pk', $s['student'])->value('other_exemption_comments'));
    }
}
