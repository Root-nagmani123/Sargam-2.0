<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Pending Feedback – Students for a faculty whose roles map no course
 * (get_Role_by_course() = [-1], which used to show them nothing): they see exactly
 * their OT / Participants roster, never another OT; ?student_pk= narrows to one OT;
 * and the OT/ Participants List's per-OT count is the number that page shows.
 */
class PendingFeedbackFacultyRosterTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** A Faculty-only login mapped to a group on a running course, with its roster. */
    private function facultyWithRoster(): array
    {
        $pks = DB::table('group_type_master_course_master_map as g')
            ->join('course_master as c', 'c.pk', '=', 'g.course_name')
            ->where('g.active_inactive', 1)->where('c.active_inactive', 1)
            ->whereDate('c.end_date', '>=', now()->toDateString())
            ->whereNotNull('g.facility_id')->distinct()->pluck('g.facility_id');
        foreach ($pks as $pk) {
            $emp = DB::table('faculty_master')->where('pk', $pk)->value('employee_master_pk');
            $user = $emp ? User::where('user_id', $emp)->first() : null;
            if (! $user || $user->roles->pluck('name')->sort()->values()->all() !== ['Faculty']) {
                continue;
            }
            $this->actingAs($user);
            if (get_Role_by_course() !== [-1]) {
                continue;
            }
            $roster = array_keys(app(\App\Http\Controllers\Admin\UserController::class)->otParticipantRosterStudentPks() ?? []);
            if ($roster !== []) {
                return [$user, $roster];
            }
        }
        $this->markTestSkipped('no Faculty-only login with a roster on a running course');
    }

    private function grouped(User $user, array $query): array
    {
        return $this->as($user, ['Faculty'])
            ->getJson(route('admin.feedback.pending.grouped', $query + ['per_page' => 1000]))
            ->assertOk()->json();
    }

    public function test_a_faculty_sees_only_their_roster_and_one_ot_on_request(): void
    {
        [$user, $roster] = $this->facultyWithRoster();

        $listed = collect($this->grouped($user, ['course_type' => 'active'])['students'] ?? [])->pluck('ot_code')->filter()->unique();
        $rosterCodes = DB::table('student_master')->whereIn('pk', $roster)->pluck('generated_OT_code')->filter()->unique();
        $this->assertTrue($listed->isNotEmpty() || $rosterCodes->isEmpty(), 'the roster is listed');
        $this->assertSame([], $listed->diff($rosterCodes)->values()->all(), 'nobody outside the roster');

        // Someone enrolled on a course but not on this roster: refused even when asked for.
        $outsider = DB::table('student_master_course__map')->where('active_inactive', 1)
            ->whereNotIn('student_master_pk', $roster)->value('student_master_pk');
        if ($outsider) {
            $this->assertSame(0, $this->grouped($user, ['course_type' => 'active', 'student_pk' => $outsider])['total']);
            foreach (['active', 'archive'] as $tab) {
                $this->assertSame(0, $this->grouped($user, ['course_type' => $tab, 'student_pk' => $outsider])['total']);
            }
        }

        // One OT from the roster with pending feedback: the OT list's count is the page's.
        $one = $this->grouped($user, ['course_type' => 'active'])['students'][0] ?? null;
        if ($one === null) {
            $this->markTestIncomplete('no pending feedback on the roster to compare');
        }
        $pk = (int) DB::table('student_master')->whereIn('pk', $roster)->where('generated_OT_code', $one['ot_code'])->value('pk');
        $this->actingAs($user);
        $counts = app(\App\Http\Controllers\Admin\FeedbackController::class)
            ->pendingFeedbackNotGivenCounts([$pk], ['course_type' => 'active']);
        $page = $this->grouped($user, ['course_type' => 'active', 'student_pk' => $pk]);
        $this->assertSame(1, $page['total']);
        $this->assertSame($page['students'][0]['feedback_not_given'], $counts[$pk] ?? 0);
    }
    /** A login holding no role at all keeps seeing nothing, even with a faculty record and a roster (PR #435 F-001). */
    public function test_a_login_holding_no_role_sees_nothing(): void
    {
        $user = null;
        $pks = DB::table('group_type_master_course_master_map')->where('active_inactive', 1)
            ->whereNotNull('facility_id')->distinct()->pluck('facility_id')
            ->merge(DB::table('course_coordinator_master')->pluck('Coordinator_name'))->filter()->unique();
        foreach ($pks as $pk) {
            $emp = DB::table('faculty_master')->where('pk', $pk)->value('employee_master_pk');
            foreach ($emp ? User::where('user_id', $emp)->get() : [] as $candidate) {
                if ($candidate->roles->isNotEmpty()) {
                    continue;
                }
                $this->actingAs($candidate);
                if (array_keys(app(\App\Http\Controllers\Admin\UserController::class)->otParticipantRosterStudentPks() ?? []) !== []) {
                    $user = $candidate;
                    break 2;
                }
            }
        }
        if (! $user) {
            $this->markTestSkipped('no role-less login with a faculty record and a roster');
        }

        foreach (['active', 'archive'] as $tab) {
            $this->assertSame(0, $this->as($user, [])
                ->getJson(route('admin.feedback.pending.grouped', ['course_type' => $tab, 'per_page' => 1000]))
                ->assertOk()->json('total'), "grouped feed, {$tab} tab");
        }
    }
}
