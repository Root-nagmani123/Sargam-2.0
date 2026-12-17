<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Registration\FcExemptionMasterController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Closure evidence for the PR #416 merge conditions: each test fails against the pre-fix
 * head 3569cd811 and passes once the fix is in.
 *
 * Condition 1 (F-001): the full Exemption Data PDF renders under a 512M limit.
 * Condition 2 (F-002): no enrolment route answers without a session or to a login without the
 * New Course Enrollment permission (a trainee included); per_page is capped.
 * Condition 3 (F-003): an issue whose reported_by is shared by two logins carries no OT code.
 */
class Pr416MergeConditionsTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    public function test_enrolment_routes_refuse_an_anonymous_request(): void
    {
        $student = (int) DB::table('student_master')->min('pk');

        $requests = [
            ['GET', '/enrollment/create'],
            ['POST', '/enrollment/store'],
            ['POST', '/enrollment/filter-students'],
            ['GET', '/enrollment/enrolled-students?per_page=100000'],
            ['GET', '/enrollment/export-enrolled?type=excel'],
            ['GET', "/enrollment/{$student}/edit"],
            ['POST', "/enrollment/{$student}"],
        ];

        // As JSON, the login wall answers 401; a request that reached the controller answers
        // anything else (200 data, 422 validation, 500) - a redirect would hide the difference.
        foreach ($requests as [$method, $uri]) {
            $this->json($method, $uri)->assertStatus(401);
        }
    }

    public function test_the_enrolled_students_feed_caps_per_page_for_a_signed_in_user(): void
    {
        $staff = $this->staffWithRole('Super Admin');

        $response = $this->as($staff, ['Super Admin'])
            ->getJson('/enrollment/enrolled-students?per_page=100000')
            ->assertOk();

        if ((int) $response->json('total') <= 100) {
            $this->markTestSkipped('needs more than 100 enrolled students to show the cap');
        }
        $this->assertCount(100, $response->json('data'));
    }

    public function test_a_trainee_login_is_refused_on_every_enrolment_route(): void
    {
        $trainee = $this->officerTrainee();
        $victim = DB::table('student_master')->whereNotNull('generated_OT_code')
            ->where('generated_OT_code', '!=', '')->orderBy('pk')->first();
        if (! $victim) {
            $this->markTestSkipped('needs a coded student');
        }

        foreach ($this->enrolmentRequests((int) $victim->pk) as [$method, $uri]) {
            app('auth')->forgetGuards();
            $this->as($trainee, ['Officer Trainee'])->json($method, $uri)->assertForbidden();
        }

        // The write the gate exists for: before it, this changed another trainee's OT code.
        app('auth')->forgetGuards();
        $this->as($trainee, ['Officer Trainee'])->post("/enrollment/{$victim->pk}", [
            'first_name' => 'X', 'last_name' => 'Y', 'email' => 'pr416-'.$victim->pk.'@example.invalid',
            'contact_no' => '9000000000', 'service_master_pk' => (int) DB::table('service_master')->min('pk'),
            'user_id' => (string) $victim->user_id, 'generated_OT_code' => 'ZZ416',
        ])->assertForbidden();
        $this->assertSame($victim->generated_OT_code, DB::table('student_master')->where('pk', $victim->pk)->value('generated_OT_code'));
    }

    public function test_a_new_course_enrollment_holder_reaches_the_enrolment_routes(): void
    {
        $staff = $this->staffHolding('new_course_enrollment');
        $student = (int) DB::table('student_master')->min('pk');

        $this->as($staff, [])->getJson('/enrollment/enrolled-students?per_page=5')->assertOk();
        app('auth')->forgetGuards();
        $this->as($staff, [])->get("/enrollment/{$student}/edit")->assertOk();
    }

    public function test_a_course_wise_ots_list_holder_keeps_only_the_edit_screen(): void
    {
        $staff = $this->staffHolding('course_wise_ots_list', 'new_course_enrollment');
        $student = (int) DB::table('student_master')->min('pk');

        // Course wise OTs List links each row to the edit screen.
        $this->as($staff, [])->get("/enrollment/{$student}/edit")->assertOk();
        app('auth')->forgetGuards();
        $this->as($staff, [])->getJson('/enrollment/enrolled-students?per_page=5')->assertForbidden();
    }

    public function test_editing_a_missing_student_returns_each_holder_to_a_screen_they_can_open(): void
    {
        $missing = (int) DB::table('student_master')->max('pk') + 1000;

        // Before the fix both went to enrollment.create, which answers 403 to this holder.
        $courseWise = $this->staffHolding('course_wise_ots_list', 'new_course_enrollment');
        $this->as($courseWise, [])->get("/enrollment/{$missing}/edit")
            ->assertRedirect(route('student.courses'))->assertSessionHas('error', 'Student not found.');

        app('auth')->forgetGuards();
        $enroller = $this->staffHolding('new_course_enrollment');
        $this->as($enroller, [])->get("/enrollment/{$missing}/edit")
            ->assertRedirect(route('enrollment.create'))->assertSessionHas('error', 'Student not found.');
    }

    /** @return list<array{0: string, 1: string}> */
    private function enrolmentRequests(int $student): array
    {
        return [
            ['GET', '/enrollment/create'],
            ['POST', '/enrollment/store'],
            ['POST', '/enrollment/filter-students'],
            ['GET', '/enrollment/students-data'],
            ['GET', '/enrollment/students-all-pks'],
            ['GET', '/enrollment/enrolled-students?per_page=100'],
            ['GET', '/enrollment/export-enrolled?type=excel'],
            ['GET', "/enrollment/{$student}/edit"],
            ['POST', "/enrollment/{$student}"],
        ];
    }

    /**
     * A fresh staff login given an existing role that grants $permission (and, when named,
     * not $without), so the test never depends on a real account's other roles.
     */
    private function staffHolding(string $permission, ?string $without = null): User
    {
        $roles = DB::table('roles as r')
            ->join('role_has_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', $permission)->where('r.name', '!=', 'Super Admin')
            ->pluck('r.name', 'r.id');
        $role = $roles->first(function ($name, $id) use ($without) {
            return $without === null || ! DB::table('role_has_permissions as rp')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.role_id', $id)->where('p.name', $without)->exists();
        });
        if ($role === null) {
            $this->markTestSkipped("no role grants {$permission}".($without ? " without {$without}" : ''));
        }

        $user = User::findOrFail(DB::table('user_credentials')->insertGetId([
            'user_name' => 'pr416-staff-'.bin2hex(random_bytes(4)),
            'user_category' => 'E',
            'user_id' => 0,
            'first_name' => 'PR416',
            'last_name' => 'Staff',
        ]));
        $user->assignRole($role);

        return $user;
    }

    public function test_an_issue_whose_reporter_id_is_shared_by_two_logins_carries_no_ot_code(): void
    {
        $admin = $this->staffWithRole('Super Admin');

        // Two logins share one user_id: a trainee login and a staff login.
        $shared = $this->student('Z416');
        $this->login('S', $shared, 'Shared', 'Trainee');
        $this->login('E', $shared, 'Other', 'Person');
        $ambiguous = $this->issue($shared);

        // Control: a trainee whose user_id belongs to that login alone.
        $single = $this->student('Z417');
        $this->login('S', $single, 'Single', 'Trainee');
        $clear = $this->issue($single);

        $reporter = fn (int $id) => $this->as($admin, ['Super Admin'])
            ->getJson("/issue-reports/{$id}")->assertOk()->json('issue.reporter');

        $this->assertStringNotContainsString('Z416', $reporter($ambiguous));
        $this->assertStringContainsString('Z417', $reporter($clear));

        $csv = $this->as($admin, ['Super Admin'])->get('/issue-reports/export')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Z416', $csv);
        $this->assertStringContainsString('(Z417)', $csv);
    }

    public function test_the_full_exemption_pdf_renders_under_a_512m_limit(): void
    {
        if (DB::table('fc_registration_master')->whereIn('application_type', [1, 2])->count() < 500) {
            $this->markTestSkipped('needs a full exemption list (500+ rows) to reach the memory ceiling');
        }
        $staff = $this->staffWithRole('Super Admin');

        $previous = ini_get('memory_limit');
        try {
            // Before the fix this request exhausted 512M inside DomPDF (a fatal, so the run dies).
            ini_set('memory_limit', '512M');
            $response = $this->as($staff, ['Super Admin'])
                ->get('/registration/admin/exemption-data/export?format=pdf');
        } finally {
            ini_set('memory_limit', $previous);
        }

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /**
     * Review F-011: the Exemption Data list and its export carry every registrant's mobile number
     * and web authentication code, so they need the screen's menu permission, not only a login.
     */
    public function test_the_exemption_data_list_and_export_refuse_a_login_without_the_permission(): void
    {
        $noRole = User::findOrFail(DB::table('user_credentials')->insertGetId([
            'user_name' => 'pr416-norole-'.bin2hex(random_bytes(4)),
            'user_category' => 'E',
            'user_id' => 0,
            'first_name' => 'PR416',
            'last_name' => 'NoRole',
        ]));
        $denied = ['trainee' => [$this->officerTrainee(), ['Officer Trainee']], 'staff without the permission' => [$noRole, []]];
        $uris = [
            '/registration/exemptions_data',
            '/registration/admin/exemption-data/export?format=csv',
            '/registration/admin/exemption-data/export?format=xlsx',
            '/registration/admin/exemption-data/export?format=pdf',
        ];

        foreach ($denied as $who => [$user, $roles]) {
            foreach ($uris as $uri) {
                app('auth')->forgetGuards();
                $this->assertSame(403, $this->as($user, $roles)->get($uri)->baseResponse->getStatusCode(), "{$who}: {$uri}");
            }
        }

        // A holder of the permission who is not Super Admin (Super Admin passes the gate by bypass).
        $holder = $this->staffHolding('applications_registration_exemption');
        app('auth')->forgetGuards();
        $this->as($holder, [])->get('/registration/exemptions_data')->assertOk();
        app('auth')->forgetGuards();
        $this->assertSame(200, $this->as($holder, [])->get('/registration/admin/exemption-data/export?format=csv')->baseResponse->getStatusCode());

        app('auth')->forgetGuards();
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])->get('/registration/exemptions_data')->assertOk();
    }

    public function test_the_exemption_dashboard_counts_skip_the_ot_code_join(): void
    {
        $controller = app(FcExemptionMasterController::class);

        // Two registrants whose code the list must show (review F-012): one through the login
        // name on their roster row, one with no login name, through their phone + e-mail pair.
        $phone = '9000000418';
        $email = 'pr416-'.bin2hex(random_bytes(4)).'@example.invalid';
        $student = $this->student('Z418');
        DB::table('student_master')->where('pk', $student)->update(['contact_no' => $phone, 'email' => $email]);
        $byLogin = $this->registrant($this->login('S', $student, 'Roster', 'Login')->user_name, null, null);
        $byContact = $this->registrant(null, $phone, $email);

        foreach ([1, 2] as $type) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $count = $controller->dashboardApplicationCount($type);
            $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");
            DB::disableQueryLog();

            // Review F-010: the count discards ot_code, so it must not build the student_master join.
            $this->assertStringNotContainsString('otfb', $sql, "dashboard count, application_type {$type}");

            // ...and it still counts the rows the list page shows.
            app('auth')->forgetGuards();
            $rows = $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])
                ->get(route('exemptions.datalist', ['application_type' => $type]))
                ->assertOk()
                ->viewData('submissions');
            $this->assertCount($count, $rows, "list rows, application_type {$type}");
        }

        // The list keeps the code VALUES, not just an ot_code key: a NULL in either row fails here.
        app('auth')->forgetGuards();
        $rows = $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])
            ->get(route('exemptions.datalist', ['application_type' => 1]))
            ->viewData('submissions');
        $codes = collect($rows)->pluck('ot_code', 'pk');
        $this->assertSame('Z418', $codes->get($byLogin), 'code through the roster login name');
        $this->assertSame('Z418', $codes->get($byContact), 'code through the phone + e-mail pair');
    }

    /** An application_type 1 (Registration) roster row; returns its pk. */
    private function registrant(?string $loginName, ?string $phone, ?string $email): int
    {
        return (int) DB::table('fc_registration_master')->insertGetId([
            'user_id' => $loginName,
            'contact_no' => $phone,
            'email' => $email,
            'first_name' => 'PR416',
            'last_name' => 'Registrant',
            'application_type' => 1,
            'created_date' => now(),
        ]);
    }

    private function student(string $code): int
    {
        return (int) DB::table('student_master')->insertGetId([
            'user_id' => 'pr416-'.bin2hex(random_bytes(6)), // UNIQUE, defaults to ''
            'display_name' => 'PR416 Probe',
            'generated_OT_code' => $code,
            'service_master_pk' => (int) DB::table('service_master')->min('pk'),
        ]);
    }

    private function login(string $category, int $studentPk, string $first, string $last): User
    {
        return User::findOrFail(DB::table('user_credentials')->insertGetId([
            'user_name' => 'pr416-'.strtolower($category).'-'.bin2hex(random_bytes(4)),
            'user_category' => $category,
            'user_id' => $studentPk,
            'first_name' => $first,
            'last_name' => $last,
        ]));
    }

    private function issue(int $reportedBy): int
    {
        return (int) DB::table('issue_reports')->insertGetId([
            'reported_by' => $reportedBy,
            'module_name' => 'PR416 probe',
            'description' => 'PR416 merge-condition test (rolled back)',
            'status' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
