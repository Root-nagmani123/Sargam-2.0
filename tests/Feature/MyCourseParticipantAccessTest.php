<?php

namespace Tests\Feature;

use App\Exports\CourseParticipantExport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The participant list and its export hold personal data. Rows added here are rolled back. */
class MyCourseParticipantAccessTest extends TestCase
{
    use DatabaseTransactions;

    private const SHORT_NAME = 'ZZSCOPE';

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get(route('my.course.participant', ['search_term' => 'a']))->assertRedirect(route('login'));
        $this->get(route('my.course.participant.export', ['format' => 'xlsx', 'search_term' => 'a']))->assertRedirect(route('login'));
        $this->getJson(route('my.course.participant', ['draw' => 1, 'search_term' => 'a']))->assertUnauthorized();
    }

    public function test_a_guest_cannot_reach_the_other_enrolment_lists_or_the_import(): void
    {
        $this->get(route('student.courses'))->assertRedirect(route('login'));
        $this->get(route('studentEnroll.report'))->assertRedirect(route('login'));
        $this->get(route('studentEnroll.report.export', ['format' => 'csv']))->assertRedirect(route('login'));
        $this->post(route('student.enrollment.import'))->assertRedirect(route('login'));
    }

    public function test_only_the_enrolment_menu_permissions_open_the_ot_list_its_export_and_the_import(): void
    {
        $user = $this->staffWithoutRoles();
        $this->actingAs($user)->withSession(['user_roles' => []]);
        $this->get(route('student.courses'))->assertForbidden();
        $this->get(route('studentEnroll.report.export', ['format' => 'csv']))->assertForbidden();
        $this->post(route('student.enrollment.import'))->assertForbidden();
        $this->get(route('my.course.participant'))->assertOk()->assertDontSee('data-bs-target="#importModal"', false);

        foreach (['new_course_enrollment', 'course_wise_ots_list'] as $permission) {
            $role = Role::create(['name' => 'zz-ots-'.uniqid(), 'guard_name' => 'web']);
            $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
            $user->syncRoles([$role]);
            $this->actingAs($user->fresh())->withSession(['user_roles' => []]);

            Excel::fake();
            $this->get(route('student.courses'))->assertOk();
            $this->get(route('studentEnroll.report.export', ['format' => 'csv']))->assertOk();
            // No file: validation answers, so the request got past the permission check
            $this->post(route('student.enrollment.import'))->assertSessionHasErrors('import_file');
            $this->get(route('my.course.participant'))->assertOk()->assertSee('data-bs-target="#importModal"', false);
        }
    }

    public function test_a_search_stays_inside_the_users_courses(): void
    {
        $role = Role::create(['name' => 'zz-scope-'.uniqid(), 'guard_name' => 'web']);
        $student = DB::table('student_master')->min('pk');
        // Two running courses share the short name; the role carries only the first.
        foreach ([$role->id, null] as $owner) {
            $course = DB::table('course_master')->insertGetId([
                'course_name' => 'Scope probe', 'couse_short_name' => self::SHORT_NAME, 'course_year' => now()->year,
                'start_year' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
                'active_inactive' => 1, 'user_role_master_pk' => $owner,
            ]);
            DB::table('student_master_course__map')->insert([
                'student_master_pk' => $student, 'course_master_pk' => $course, 'active_inactive' => 1,
            ]);
        }
        $user = $this->staffWithoutRoles();

        $this->assertParticipants(0, $user);
        DB::table('model_has_roles')->insert(['role_id' => $role->id, 'model_type' => User::class, 'model_id' => $user->pk]);
        $this->assertParticipants(1, $user);
    }

    public function test_a_search_sent_as_a_list_is_ignored(): void
    {
        $this->actingAs($this->staffWithoutRoles())->withSession(['user_roles' => []]);
        $this->getJson(route('my.course.participant', ['draw' => 1, 'search_term' => ['x']]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        Excel::fake();
        $this->get(route('my.course.participant.export', ['format' => 'xlsx', 'search_term' => ['x']]))->assertOk();
        Excel::assertDownloaded('course_participants.xlsx');
    }

    private function staffWithoutRoles(): User
    {
        return User::where('user_category', 'E')
            ->whereNotIn('pk', DB::table('model_has_roles')->select('model_id'))->orderBy('pk')->firstOrFail();
    }

    private function assertParticipants(int $expected, User $user): void
    {
        $this->actingAs($user)->withSession(['user_roles' => []]);
        // Yajra keeps the first request it sees; outside tests each request has its own app
        $this->app->forgetInstance('datatables.request');
        $this->getJson(route('my.course.participant', ['draw' => 1, 'search_term' => self::SHORT_NAME]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('recordsTotal', $expected);

        Excel::fake();
        $this->get(route('my.course.participant.export', ['format' => 'xlsx', 'search_term' => self::SHORT_NAME]))->assertOk();
        Excel::assertDownloaded('course_participants.xlsx', fn (CourseParticipantExport $export) => $export->collection()->count() === $expected);
    }
}
