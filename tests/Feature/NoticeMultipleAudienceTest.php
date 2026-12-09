<?php

namespace Tests\Feature;

use App\Models\NoticeNotification;
use App\Models\User;
use App\Services\NoticeBellNotifier;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Target Audience is a multi-select: one notice may go to Officer Trainees and
 * Staff/Faculty, each side with its own targeting. audience_mode then holds the
 * Officer Trainee scope, so the staff side must read "named staff" from its E rows.
 */
class NoticeMultipleAudienceTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private function admin()
    {
        return $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
    }

    private function store(array $audience): int
    {
        $title = 'Multi-audience probe '.random_int(100000, 999999);
        $this->admin()->post(route('admin.notice.store'), [
            'notice_title' => $title,
            'description' => 'multi-audience probe',
            'notice_type' => 'Office notice',
            'display_date' => now()->toDateString(),
            'expiry_date' => now()->addDays(10)->toDateString(),
            'target_audience' => ['Office trainee', 'Staff/Faculty'],
        ] + $audience)->assertSessionHasNoErrors();

        $pk = (int) DB::table('notices_notification')->where('notice_title', $title)->value('pk');
        $this->assertGreaterThan(0, $pk, 'notice was stored');
        DB::table('notices_notification')->where('pk', $pk)->update(['active_inactive' => 1]);

        return $pk;
    }

    /** [course, named trainee login, classmate login] */
    private function twoTrainees(): array
    {
        $enrolled = DB::table('student_master_course__map as c')
            ->join('user_credentials as u', function ($j) {
                $j->on('u.user_id', '=', 'c.student_master_pk')->where('u.user_category', 'S');
            })
            ->orderBy('c.course_master_pk')
            ->limit(2000)
            ->get(['c.course_master_pk as course', 'c.student_master_pk as student', 'u.pk as user_pk']);

        foreach ($enrolled->groupBy('course') as $course => $rows) {
            $first = $rows->first();
            $other = $rows->first(fn ($r) => (int) $r->student !== (int) $first->student);
            if ($other) {
                return [(int) $course, User::findOrFail($first->user_pk), User::findOrFail($other->user_pk)];
            }
        }

        $this->markTestSkipped('needs two category-S trainees enrolled in one course');
    }

    /** Two category-E logins, moved into one department for the test. */
    private function twoColleagues(): array
    {
        $rows = DB::table('user_credentials as u')
            ->join('employee_master as e', 'e.pk', '=', 'u.user_id')
            ->where('u.user_category', 'E')
            ->where('e.department_master_pk', '>', 0)
            ->orderBy('u.pk')
            ->limit(2)
            ->get(['u.pk', 'e.pk as employee_pk', 'e.department_master_pk as department']);

        if ($rows->count() < 2) {
            $this->markTestSkipped('needs two staff logins with a department');
        }

        $department = (int) $rows[0]->department;
        DB::table('employee_master')->where('pk', $rows[1]->employee_pk)->update(['department_master_pk' => $department]);

        return [$department, User::findOrFail($rows[0]->pk), User::findOrFail($rows[1]->pk)];
    }

    private function feedFor(User $user, array $roles = []): array
    {
        $this->actingAs($user);
        session(['user_roles' => $roles]);

        return notice_feed_query_by_role('live')->pluck('notices_notification.pk')->map(fn ($pk) => (int) $pk)->all();
    }

    private function rows(int $pk): array
    {
        return DB::table('notice_audience_map')->where('notices_notification_pk', $pk)
            ->orderBy('audience_type')->orderBy('reference_pk')
            ->get(['audience_type', 'reference_pk'])
            ->map(fn ($r) => $r->audience_type.':'.$r->reference_pk)->all();
    }

    public function test_named_trainee_and_every_staff_member(): void
    {
        [$course, $trainee, $classmate] = $this->twoTrainees();
        [, $staff] = $this->twoColleagues();

        $notice = $this->store([
            'course_master_pks' => [(string) $course], 'ot_scope' => 'individual', 'student_pks' => [(string) $trainee->user_id],
            'staff_scope' => 'all',
        ]);

        $stored = DB::table('notices_notification')->where('pk', $notice)->first();
        $this->assertSame('Office trainee, Staff/Faculty', $stored->target_audience);
        $this->assertSame('individual', $stored->audience_mode, 'audience_mode is the OT scope');
        $this->assertSame(["C:{$course}", "S:{$trainee->user_id}"], $this->rows($notice));

        // Before E rows decided the staff side, mode 'individual' hid this from every employee.
        $this->assertContains($notice, $this->feedFor($staff), 'every staff member sees it');
        $this->assertContains($notice, $this->feedFor($trainee, ['Student-OT']), 'the named trainee sees it');
        $this->assertNotContains($notice, $this->feedFor($classmate, ['Student-OT']), 'a classmate does not');

        $bell = app(NoticeBellNotifier::class)->receiverUserIds(NoticeNotification::findOrFail($notice));
        $this->assertContains((int) $staff->user_id, $bell);
        $this->assertContains((int) $trainee->user_id, $bell);
    }

    public function test_named_staff_member_and_every_trainee_of_a_course(): void
    {
        [$course, $trainee] = $this->twoTrainees();
        [$department, $named, $colleague] = $this->twoColleagues();

        $notice = $this->store([
            'course_master_pks' => [(string) $course], 'ot_scope' => 'all',
            'department_master_pks' => [(string) $department], 'staff_scope' => 'individual', 'employee_pks' => [(string) $named->user_id],
        ]);

        $this->assertSame('all', DB::table('notices_notification')->where('pk', $notice)->value('audience_mode'));
        $this->assertSame(["C:{$course}", "D:{$department}", "E:{$named->user_id}"], $this->rows($notice));

        $this->assertContains($notice, $this->feedFor($named), 'the named staff member sees it');
        $this->assertNotContains($notice, $this->feedFor($colleague), 'a colleague in the same department does not');
        $this->assertContains($notice, $this->feedFor($trainee, ['Student-OT']), 'a trainee of the course sees it');

        $bell = app(NoticeBellNotifier::class)->receiverUserIds(NoticeNotification::findOrFail($notice));
        $this->assertContains((int) $named->user_id, $bell);
        $this->assertContains((int) $trainee->user_id, $bell);
    }

    public function test_all_cannot_be_combined_with_another_audience(): void
    {
        $this->admin()->post(route('admin.notice.store'), ['target_audience' => ['All', 'Staff/Faculty']])
            ->assertSessionHasErrors(['target_audience' => '"All" already includes everyone; select it on its own.']);
    }
}
