<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserController;
use App\Models\NoticeNotification;
use App\Models\User;
use App\Services\NoticeBellNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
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
        $this->assertNotContains((int) $classmate->user_id, $bell, 'the bell skips an unnamed classmate');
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
        $this->assertNotContains((int) $colleague->user_id, $bell, 'the bell skips an unnamed colleague');

        // The admin list describes each side: trainees by course, staff by name.
        $this->admin()->get(route('admin.notice.index'))->assertOk()->assertSee('Staff: Individual · 1 selected');
    }

    public function test_dashboard_audience_filter_lists_a_combined_notice_under_each_audience(): void
    {
        [$course, $trainee] = $this->twoTrainees();
        [, $staff] = $this->twoColleagues();

        $notice = $this->store(['course_master_pks' => [(string) $course], 'ot_scope' => 'all', 'staff_scope' => 'all']);
        $title = DB::table('notices_notification')->where('pk', $notice)->value('notice_title');

        $feed = function (User $user, array $roles, string $audience) use ($title) {
            $this->actingAs($user);
            session(['user_roles' => $roles]);
            $build = new \ReflectionMethod(UserController::class, 'buildNoticeFeed');
            $build->setAccessible(true);

            return $build->invoke(app(UserController::class), Request::create('/', 'GET', ['notice_audience' => $audience, 'q' => $title]));
        };
        $pks = fn ($notices) => collect($notices->items())->pluck('pk')->map(fn ($pk) => (int) $pk)->all();

        [$notices, $options] = $feed($staff, [], 'Staff/Faculty');
        $this->assertContains($notice, $pks($notices), 'staff filtering Staff/Faculty see it');
        $this->assertNotContains('Office trainee, Staff/Faculty', $options['audiences']->all(), 'the joined string is not an option');

        [$notices] = $feed($trainee, ['Student-OT'], 'Office trainee');
        $this->assertContains($notice, $pks($notices), 'a trainee filtering Office trainee sees it');
    }

    public function test_dashboard_audience_options_list_each_audience_once_whatever_its_case(): void
    {
        [$course, $trainee] = $this->twoTrainees();

        // A combined notice ("Office trainee, ...") and a legacy one spelled "Office Trainee", same course.
        $this->store(['course_master_pks' => [(string) $course], 'ot_scope' => 'all', 'staff_scope' => 'all']);
        $row = (array) DB::table('notices_notification')->orderByDesc('pk')->first();
        unset($row['pk']);
        $legacy = (int) DB::table('notices_notification')->insertGetId(array_merge($row, [
            'notice_title' => 'Legacy spelling probe', 'target_audience' => 'Office Trainee',
        ]));
        DB::table('notice_audience_map')->insert(['notices_notification_pk' => $legacy, 'audience_type' => 'C', 'reference_pk' => $course]);

        $this->actingAs($trainee);
        session(['user_roles' => ['Student-OT']]);
        $build = new \ReflectionMethod(UserController::class, 'buildNoticeFeed');
        $build->setAccessible(true);
        [$notices, $options] = $build->invoke(app(UserController::class), Request::create('/', 'GET', ['notice_audience' => 'Office trainee', 'q' => 'Legacy spelling probe']));

        $this->assertContains($legacy, collect($notices->items())->pluck('pk')->map(fn ($pk) => (int) $pk)->all(), 'the trainee sees the legacy notice');
        $ot = $options['audiences']->filter(fn ($a) => strtolower($a) === 'office trainee');
        $this->assertCount(1, $ot, 'one Officer Trainee option, not one per spelling: '.$options['audiences']->implode(' | '));
    }

    public function test_a_courseless_legacy_ot_notice_cannot_also_go_to_staff(): void
    {
        $row = (array) DB::table('notices_notification')->orderByDesc('pk')->first();
        unset($row['pk']);
        $legacy = (int) DB::table('notices_notification')->insertGetId(array_merge($row, [
            'notice_title' => 'Legacy probe', 'target_audience' => 'Office trainee', 'audience_mode' => null,
            'course_master_pk' => null, 'group_type_map_pk' => null, 'department_master_pk' => null,
        ]));

        $this->admin()->put(route('admin.notice.update', Crypt::encrypt($legacy)), [
            'notice_title' => 'Legacy probe renamed',
            'description' => 'legacy probe',
            'notice_type' => 'Office notice',
            'display_date' => now()->toDateString(),
            'expiry_date' => now()->addDays(10)->toDateString(),
            'target_audience' => ['Office trainee', 'Staff/Faculty'],
            'staff_scope' => 'all',
        ])->assertSessionHasErrors('course_master_pks');

        $stored = DB::table('notices_notification')->where('pk', $legacy)->first();
        $this->assertSame('Legacy probe', $stored->notice_title, 'nothing was saved');
        $this->assertSame('Office trainee', $stored->target_audience);
        $this->assertNull($stored->audience_mode);
    }

    public function test_all_cannot_be_combined_with_another_audience(): void
    {
        $this->admin()->post(route('admin.notice.store'), ['target_audience' => ['All', 'Staff/Faculty']])
            ->assertSessionHasErrors(['target_audience' => '"All" already includes everyone; select it on its own.']);
    }
}
