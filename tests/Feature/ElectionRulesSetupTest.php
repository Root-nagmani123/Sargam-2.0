<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureClubSocietySuperAdmin;
use App\Models\User;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 0: Election Rules set-up (BRD v1.0 section 4,
 * CFG-01..03, BR-01; Figma R1).
 *
 * Runs on an in-memory SQLite database built from the module's own migrations,
 * so it needs no application database and never touches one (same pattern as
 * ClubSocietyElectionRulesTest). Route gating is covered by ClubSocietyRouteGateTest.
 */
class ElectionRulesSetupTest extends TestCase
{
    use \Tests\Feature\Concerns\SeedsDefaultClubMapping;

    private const FC = 101;       // course with 4 House Groups
    private const PHASE_I = 102;  // second course with 4 House Groups
    private const NO_HOUSES = 103;

    private ?string $previousConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests act on simulated dates days apart within one session; a real session
        // would have idled out between them, which is not what they test.
        $this->withoutMiddleware(\App\Http\Middleware\EnforceIdleLimit::class);

        config(['database.connections.election_probe' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('election_probe');

        Schema::create('course_master', function ($t) {
            $t->increments('pk');
            $t->string('course_name')->nullable();
            $t->string('couse_short_name')->nullable();
            $t->date('start_year')->nullable();
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('course_group_type_master', function ($t) {
            $t->increments('pk');
            $t->string('type_name');
        });
        Schema::create('group_type_master_course_master_map', function ($t) {
            $t->increments('pk');
            $t->integer('type_name');
            $t->string('group_name');
            $t->integer('course_name');
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('employee_master', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('emp_id')->nullable();
            $t->integer('status')->default(1);
            $t->integer('designation_master_pk')->nullable();
            $t->integer('department_master_pk')->nullable();
        });
        Schema::create('department_master', function ($t) {
            $t->increments('pk');
            $t->string('department_name')->nullable();
        });
        Schema::create('designation_master', function ($t) {
            $t->increments('pk');
            $t->string('designation_name')->nullable();
        });
        Schema::create('user_credentials', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });

        foreach ([
            '2026_09_07_000001_create_club_society_master_table.php',
            '2026_12_03_000015_create_election_setup_tables.php',
        ] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        $this->withoutMiddleware();
        // ShareErrorsFromSession is skipped with the middleware; the view needs $errors.
        view()->share('errors', new ViewErrorBag());
        $this->seedCourses();
    }

    protected function tearDown(): void
    {
        DB::purge('election_probe');
        DB::setDefaultConnection($this->previousConnection);

        parent::tearDown();
    }

    private function seedCourses(): void
    {
        DB::table('course_master')->insert([
            ['pk' => self::FC, 'course_name' => 'FC-101 2026', 'couse_short_name' => 'FC-101 2026', 'start_year' => '2026-08-20'],
            ['pk' => self::PHASE_I, 'course_name' => 'Phase I 2026', 'couse_short_name' => 'Phase I 2026', 'start_year' => '2026-12-10'],
            ['pk' => self::NO_HOUSES, 'course_name' => 'IST', 'couse_short_name' => 'IST', 'start_year' => '2026-07-01'],
        ]);
        DB::table('course_group_type_master')->insert([['pk' => 8, 'type_name' => 'Counsellor Group'], ['pk' => 20, 'type_name' => 'House Group']]);

        // Real data lists the Houses in this order, and spells one "Kangchendjunga".
        foreach ([self::FC, self::PHASE_I] as $course) {
            foreach (['Nanda Devi', 'Kangchendjunga', 'Namcha Barwa', 'Stok Kangri'] as $name) {
                DB::table('group_type_master_course_master_map')->insert(['type_name' => 20, 'group_name' => $name, 'course_name' => $course]);
            }
            // A counsellor group must never be read as a House.
            DB::table('group_type_master_course_master_map')->insert(['type_name' => 8, 'group_name' => 'IAS', 'course_name' => $course]);
        }

        DB::table('club_society_master')->insert(['pk' => 7, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1]);
        $this->seedDefaultClubMapping(self::FC);
        $this->seedDefaultClubMapping(self::PHASE_I);
        DB::table('employee_master')->insert([
            ['pk' => 501, 'first_name' => 'Radhika', 'last_name' => 'Menon', 'designation_master_pk' => null, 'department_master_pk' => 31],
            ['pk' => 502, 'first_name' => 'Alok', 'last_name' => 'Sinha', 'designation_master_pk' => 8, 'department_master_pk' => 32],
            ['pk' => 503, 'first_name' => 'Naveen', 'last_name' => 'Bisht', 'designation_master_pk' => 9, 'department_master_pk' => null],
        ]);
        DB::table('designation_master')->insert([['pk' => 8, 'designation_name' => 'TECHNICAL ADVISOR'], ['pk' => 9, 'designation_name' => 'TECHNICAL ASSISTANT']]);
        DB::table('department_master')->insert([['pk' => 31, 'department_name' => 'Computer Centre'], ['pk' => 32, 'department_name' => 'Estate Section']]);
    }

    /** The whole Election Rules form for a course as the screen would post it. */
    private function payload(int $coursePk, array $overrides = []): array
    {
        $posts = Setup::posts($coursePk)->values()->map(fn ($p) => [
            'pk' => $p->pk, 'title' => $p->title, 'seats_per_house' => $p->seats_per_house,
            'feeds' => $p->feeds_body_pk === null ? 'HOUSE' : (string) $p->feeds_body_pk,
            'gender_rule' => $p->gender_rule, 'delete' => 0,
        ])->all();

        // The screen posts the Houses' positions only; a society's come from Role Programme Mapping.
        $houses    = Setup::bodies($coursePk)->where('kind', 'HOUSE')->pluck('pk')->map(fn ($p) => (int) $p)->all();
        $positions = Setup::responsibilities($coursePk)->flatten(1)->where('person_type', 'OT')
            ->filter(fn ($r) => in_array((int) $r->election_body_pk, $houses, true))->values()->map(fn ($r) => [
            'pk' => $r->pk, 'body_pk' => $r->election_body_pk, 'title' => $r->title, 'seats' => $r->seats, 'delete' => 0,
        ])->all();

        return array_replace([
            'max_nominations_per_ot' => 2,
            'nomination_open_at' => '2026-08-25T09:00',
            'nomination_close_at' => '2026-08-27T22:30',
            'shortfall_mode' => 'DN_ADN',
            'gender_rule_enabled' => 1,
            'gender_min_divisor' => 3,
            'two_post_mode' => 'OT_CHOOSES',
            'draw_run_by_employee_pk' => 503,
            'dn_must_attend' => 1,
            'members_must_attend' => 1,
            'revised_order_on_change' => 1,
            'notify_on_change' => 1,
            'carry_forward_mode' => 'ASK',
            'posts' => $posts,
            'positions' => $positions,
        ], $overrides);
    }

    // ---- defaults (BRD section 4) -------------------------------------------

    public function test_defaults_create_the_100th_fc_structure_in_brd_order(): void
    {
        Setup::createDefaults(self::FC, 1);

        $this->assertSame(
            ['Stok Kangri', 'Nanda Devi', 'Namcha Barwa', 'Kangchendjunga',
             "Officers' Mess", 'Society for Social Service', 'House Journal Society', 'Alumni Association'],
            Setup::bodies(self::FC)->pluck('name')->all()
        );

        // "Totals for the default set-up: 64 OT office bearers and 23 staff = 87 entries in the order."
        $totals = Setup::totals(self::FC);
        $this->assertSame(64, $totals['ot']);
        $this->assertSame(23, $totals['staff']);
        $this->assertSame([], Setup::seatProblems(self::FC));

        $members = Setup::membersByBody(self::FC);
        $mess = Setup::bodies(self::FC)->firstWhere('name', "Officers' Mess");
        $this->assertSame(8, $members[$mess->pk]);
        $this->assertSame(7, (int) $mess->club_society_master_pk, 'a society found in the master is linked to it');

        $messRep = Setup::posts(self::FC)->firstWhere('title', 'Mess Representative');
        $this->assertSame((int) $mess->pk, (int) $messRep->feeds_body_pk);
        $this->assertSame('NONE', $messRep->gender_rule, 'no gender rule for the Mess by default (decision D-5)');

        // Staff rows come first in every body; the Mess has no clerk.
        $messStaff = Setup::responsibilities(self::FC)->get($mess->pk)->where('person_type', 'STAFF')->pluck('title')->all();
        $this->assertSame(["Director's Nominee", "Director's Associate Nominee"], array_values($messStaff));
    }

    public function test_defaults_are_refused_without_house_groups_and_write_nothing(): void
    {
        try {
            Setup::createDefaults(self::NO_HOUSES, 1);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('course', $e->errors());
        }

        $this->assertNull(Setup::rule(self::NO_HOUSES));
        $this->assertSame(0, DB::table('election_body')->count());
    }

    public function test_a_course_is_set_up_only_once(): void
    {
        Setup::createDefaults(self::FC, 1);

        $this->expectException(ValidationException::class);
        Setup::createDefaults(self::FC, 1);
    }

    // ---- save ------------------------------------------------------------------

    public function test_save_stores_the_rules_with_the_window_in_ist(): void
    {
        Setup::createDefaults(self::FC, 1);
        $this->travelTo(now()->setDate(2026, 8, 1));

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $this->payload(self::FC, [
            'max_nominations_per_ot' => 3,
            'two_post_mode' => 'HIGHER_RANK',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $rule = Setup::rule(self::FC);
        $this->assertSame(3, (int) $rule->max_nominations_per_ot);
        $this->assertSame('HIGHER_RANK', $rule->two_post_mode);
        $this->assertSame('2026-08-25 09:00:00', $rule->nomination_open_at);
        $this->assertSame('2026-08-27 22:30:00', $rule->nomination_close_at);
        $this->assertSame(503, (int) $rule->draw_run_by_employee_pk);
    }

    public function test_seats_that_do_not_add_up_are_refused_and_nothing_changes(): void
    {
        Setup::createDefaults(self::FC, 1);
        $this->travelTo(now()->setDate(2026, 8, 1));

        $payload = $this->payload(self::FC);
        foreach ($payload['posts'] as &$post) {
            if ($post['title'] === 'Steward') {
                $post['seats_per_house'] = 12; // Houses now have 12 members, positions still add up to 10
            }
        }
        unset($post);

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $payload)
            ->assertSessionHasErrors();

        $this->assertSame(10, (int) Setup::posts(self::FC)->firstWhere('title', 'Steward')->seats_per_house);
    }

    public function test_seats_can_change_when_the_positions_follow(): void
    {
        Setup::createDefaults(self::FC, 1);
        $this->travelTo(now()->setDate(2026, 8, 1));

        $payload = $this->payload(self::FC);
        foreach ($payload['posts'] as &$post) {
            if ($post['title'] === 'Steward') {
                $post['seats_per_house'] = 12;
            }
        }
        foreach ($payload['positions'] as &$position) {
            if ($position['title'] === 'Steward') {
                $position['seats'] = 11; // Chief Steward 1 + Steward 11 = 12 in every House
            }
        }
        unset($post, $position);

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(72, Setup::totals(self::FC)['ot']);
    }

    public function test_a_post_can_be_added_and_removed(): void
    {
        Setup::createDefaults(self::FC, 1);
        $this->travelTo(now()->setDate(2026, 8, 1));
        $alumni = Setup::bodies(self::FC)->firstWhere('name', 'Alumni Association');

        $payload = $this->payload(self::FC);
        // Remove the Alumni post and the Alumni positions, and drop the Alumni body's
        // members to zero: refused, because a society nobody feeds is a seat problem.
        foreach ($payload['posts'] as &$post) {
            if ($post['title'] === 'Alumni Association Representative') {
                $post['delete'] = 1;
            }
        }
        unset($post);

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $payload)
            ->assertSessionHasErrors("body.{$alumni->pk}");
        $this->assertCount(5, Setup::posts(self::FC));
        $this->flushSession();

        // A new post feeding a House is accepted once the House positions match.
        $payload = $this->payload(self::FC);
        $payload['posts'][] = ['title' => 'Sports Representative', 'seats_per_house' => 1, 'feeds' => 'HOUSE', 'gender_rule' => 'NONE', 'delete' => 0];
        foreach ($payload['positions'] as &$position) {
            if ($position['title'] === 'Steward') {
                $position['seats'] = 10;
            }
        }
        unset($position);

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $payload)
            ->assertSessionHasNoErrors();
        $this->assertCount(6, Setup::posts(self::FC));
    }

    public function test_once_nominations_open_only_card_7_is_saved(): void
    {
        Setup::createDefaults(self::FC, 1);
        DB::table('election_rule')->where('course_master_pk', self::FC)->update([
            'nomination_open_at' => '2026-08-25 09:00:00', 'nomination_close_at' => '2026-08-27 22:30:00',
        ]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-08-25 09:00:00'));

        $this->assertTrue(Setup::isLocked(Setup::rule(self::FC)));

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $this->payload(self::FC, [
            'max_nominations_per_ot' => 5,
            'carry_forward_mode' => 'COPY',
            'notify_on_change' => 0,
        ]))->assertSessionHasNoErrors();

        $rule = Setup::rule(self::FC);
        $this->assertSame(2, (int) $rule->max_nominations_per_ot, 'locked rules are not changed');
        $this->assertSame('COPY', $rule->carry_forward_mode);
        $this->assertSame(0, (int) $rule->notify_on_change);
    }

    public function test_the_lock_waits_for_the_opening_time(): void
    {
        Setup::createDefaults(self::FC, 1);
        DB::table('election_rule')->where('course_master_pk', self::FC)->update(['nomination_open_at' => '2026-08-25 09:00:00']);

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-08-25 08:59:00'));
        $this->assertFalse(Setup::isLocked(Setup::rule(self::FC)));
    }

    // ---- copy ---------------------------------------------------------------------

    public function test_copy_uses_the_target_houses_and_leaves_window_and_staff_behind(): void
    {
        Setup::createDefaults(self::FC, 1);
        DB::table('election_rule')->where('course_master_pk', self::FC)->update([
            'nomination_open_at' => '2026-08-25 09:00:00', 'max_nominations_per_ot' => 3,
        ]);
        $dn = Setup::responsibilities(self::FC)->flatten(1)->firstWhere('person_type', 'STAFF');
        Setup::saveStaff(self::FC, [$dn->pk => 501], 1);

        Setup::copyFrom(self::FC, self::PHASE_I, 1);

        $rule = Setup::rule(self::PHASE_I);
        $this->assertSame(3, (int) $rule->max_nominations_per_ot);
        $this->assertNull($rule->nomination_open_at);
        $this->assertSame(self::FC, (int) $rule->copied_from_course_pk);
        $this->assertSame(0, DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE_I)->count());

        $targetHouses = DB::table('group_type_master_course_master_map')->where('course_name', self::PHASE_I)->where('type_name', 20)->pluck('pk')->sort()->values()->all();
        $this->assertSame($targetHouses, Setup::bodies(self::PHASE_I)->where('kind', 'HOUSE')->pluck('house_group_pk')->map(fn ($p) => (int) $p)->sort()->values()->all());

        // Posts feed the TARGET course's societies, never the source's.
        $targetBodies = Setup::bodies(self::PHASE_I)->pluck('pk')->map(fn ($p) => (int) $p)->all();
        foreach (Setup::posts(self::PHASE_I)->whereNotNull('feeds_body_pk') as $post) {
            $this->assertContains((int) $post->feeds_body_pk, $targetBodies);
        }

        $this->assertSame(Setup::totals(self::FC), Setup::totals(self::PHASE_I));
    }

    public function test_copy_into_a_course_that_has_rules_is_refused(): void
    {
        Setup::createDefaults(self::FC, 1);
        Setup::createDefaults(self::PHASE_I, 1);

        $this->expectException(ValidationException::class);
        Setup::copyFrom(self::FC, self::PHASE_I, 1);
    }

    // ---- staff ---------------------------------------------------------------------

    public function test_staff_are_saved_as_draft_and_replaced_on_resave(): void
    {
        Setup::createDefaults(self::FC, 1);
        [$dn, $adn] = Setup::responsibilities(self::FC)->flatten(1)->where('person_type', 'STAFF')->values()->all();

        $this->post(route('master.election.rules.staff', ['course' => self::FC]), ['staff' => [$dn->pk => 501, $adn->pk => 502]])
            ->assertSessionHasNoErrors();
        $this->post(route('master.election.rules.staff', ['course' => self::FC]), ['staff' => [$dn->pk => 502, $adn->pk => '']])
            ->assertSessionHasNoErrors();

        $rows = DB::table('office_bearer_assignment')->where('course_master_pk', self::FC)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('DRAFT', $rows[0]->status);
        $this->assertSame('STAFF', $rows[0]->person_type);
        $this->assertSame(502, (int) $rows[0]->employee_pk);
    }

    public function test_staff_of_another_course_or_unknown_employee_is_refused(): void
    {
        Setup::createDefaults(self::FC, 1);
        Setup::createDefaults(self::PHASE_I, 1);
        $otherCourseDn = Setup::responsibilities(self::PHASE_I)->flatten(1)->firstWhere('person_type', 'STAFF');
        $dn = Setup::responsibilities(self::FC)->flatten(1)->firstWhere('person_type', 'STAFF');

        $this->post(route('master.election.rules.staff', ['course' => self::FC]), ['staff' => [$otherCourseDn->pk => 501]])
            ->assertSessionHasErrors('staff');
        $this->flushSession();
        $this->post(route('master.election.rules.staff', ['course' => self::FC]), ['staff' => [$dn->pk => 999]])
            ->assertSessionHasErrors("staff.{$dn->pk}");

        $this->assertSame(0, DB::table('office_bearer_assignment')->count());
    }

    public function test_staff_cannot_change_here_once_the_order_is_published(): void
    {
        Setup::createDefaults(self::FC, 1);
        $dn = Setup::responsibilities(self::FC)->flatten(1)->firstWhere('person_type', 'STAFF');
        DB::table('office_bearer_assignment')->insert([
            'course_master_pk' => self::FC, 'election_responsibility_pk' => $dn->pk, 'person_type' => 'STAFF',
            'employee_pk' => 501, 'appointed_via' => 'MANUAL', 'status' => 'ACTIVE', 'start_date' => '2026-08-30',
        ]);

        $this->expectException(ValidationException::class);
        Setup::saveStaff(self::FC, [$dn->pk => 502], 1);
    }

    // ---- screen ---------------------------------------------------------------------

    public function test_the_screen_renders_for_a_course_with_and_without_rules(): void
    {
        // The real admin layout builds the sidebar from tables this SQLite schema does not
        // have; a stub layout in front of it renders only this screen's own section.
        $dir = storage_path('framework/testing/election-rules-views');
        @mkdir("{$dir}/admin/layouts", 0777, true);
        file_put_contents("{$dir}/admin/layouts/master.blade.php", "@yield('setup_content') @stack('scripts')");
        view()->getFinder()->prependLocation($dir);
        view()->getFinder()->flush();

        $this->get(route('master.election.rules.index', ['course' => self::FC]))
            ->assertOk()->assertSee('has no Election Rules yet');

        Setup::createDefaults(self::FC, 1);

        $this->get(route('master.election.rules.index', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('64 OT office bearers')
            ->assertSee('23 staff')
            ->assertSee('Posts and seats per house');
    }

    // ---- BR-01: server-side Super Admin check -------------------------------------

    public function test_a_non_super_admin_is_refused_and_the_attempt_is_logged(): void
    {
        $user = new class extends User {
            public function hasRole($roles, ?string $guard = null): bool
            {
                return false;
            }
        };
        $user->pk = 42;
        Auth::setUser($user);
        Session::put('user_roles', ['Staff']);
        Log::spy();

        $request = Request::create('/master/election-rules/101/save', 'POST');

        try {
            (new EnsureClubSocietySuperAdmin())->handle($request, fn () => response('passed'));
            $this->fail('expected a 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'club_society.denied')->once();
    }

    public function test_the_super_admin_passes(): void
    {
        $user = new class extends User {
            public function hasRole($roles, ?string $guard = null): bool
            {
                return false;
            }
        };
        Auth::setUser($user);
        Session::put('user_roles', ['Super Admin']);

        $response = (new EnsureClubSocietySuperAdmin())->handle(Request::create('/x', 'POST'), fn () => response('passed'));

        $this->assertSame('passed', $response->getContent());
    }

    // ---- QA sheet 16-19: societies from the mappings, Applies to, Technical Assistant ---------

    /** A course with two Houses, and only the Mess and the Alumni Association mapped to it. */
    private function twoHouseCourse(): int
    {
        DB::table('course_master')->insert(['pk' => 104, 'course_name' => 'Phase III', 'couse_short_name' => 'Phase III', 'start_year' => '2026-06-01']);
        foreach (['Nanda Devi', 'Stok Kangri'] as $name) {
            DB::table('group_type_master_course_master_map')->insert(['type_name' => 20, 'group_name' => $name, 'course_name' => 104]);
        }
        $this->seedDefaultClubMapping(104, ["Officers' Mess", 'Alumni Association']);

        return 104;
    }

    public function test_societies_and_their_positions_come_from_the_mappings(): void
    {
        $course = $this->twoHouseCourse();

        Setup::createDefaults($course, 1);

        $this->assertSame(
            ['Stok Kangri', 'Nanda Devi', "Officers' Mess", 'Alumni Association'],
            Setup::bodies($course)->pluck('name')->all()
        );
        $mess = Setup::bodies($course)->firstWhere('name', "Officers' Mess");
        $this->assertSame(7, (int) $mess->club_society_master_pk);
        $this->assertSame(
            ['President (PMC)' => 1, 'Secretary' => 1, 'Treasurer' => 1, 'Member' => 5],
            collect(Setup::responsibilities($course)->get($mess->pk))->where('person_type', 'OT')->pluck('seats', 'title')->map(fn ($s) => (int) $s)->all()
        );

        // Two Houses: the Mess's 8 posts need 4 Mess Representatives from each (the preprod 2-House course).
        $this->assertSame(
            ['Steward' => 10, 'Mess Representative' => 4, 'Alumni Association Representative' => 2],
            Setup::posts($course)->pluck('seats_per_house', 'title')->map(fn ($s) => (int) $s)->all()
        );
        $this->assertSame([], Setup::seatProblems($course));
    }

    public function test_a_set_up_whose_seats_cannot_add_up_is_created_and_its_problem_shown(): void
    {
        $course = $this->twoHouseCourse();
        // 7 Mess posts cannot be split evenly between two Houses.
        DB::table('club_society_role_programme_mapping')->where('course_master_pk', $course)
            ->where('club_society_role_master_pk', DB::table('club_society_role_master')->where('club_society_role_name', 'Member')->value('pk'))
            ->where('club_society_master_pk', 7)->update(['number_of_post' => 4]);

        Setup::createDefaults($course, 1);

        $mess = Setup::bodies($course)->firstWhere('name', "Officers' Mess");
        $this->assertStringContainsString('Role Programme Mapping add up to 7 posts, but 6 members', Setup::seatProblems($course)["body.{$mess->pk}"]);
    }

    public function test_a_mapping_change_reaches_the_rules_until_nominations_open(): void
    {
        $course = $this->twoHouseCourse();
        Setup::createDefaults($course, 1);
        $alumni = Setup::bodies($course)->firstWhere('name', 'Alumni Association');

        // The Alumni Association is unmapped and the Society for Social Service mapped.
        DB::table('club_society_programme_mapping')->where('course_master_pk', $course)
            ->where('club_society_master_pk', $alumni->club_society_master_pk)->update(['active_inactive' => 0]);
        $this->seedDefaultClubMapping($course, ['Society for Social Service']);
        Setup::syncSocieties($course);

        $this->assertSame(['Stok Kangri', 'Nanda Devi', "Officers' Mess", 'Society for Social Service'], Setup::bodies($course)->pluck('name')->all());
        $this->assertNull(Setup::posts($course)->firstWhere('title', 'Alumni Association Representative'));
        $this->assertSame(4, (int) Setup::posts($course)->firstWhere('title', 'Society for Social Service Representative')->seats_per_house);
        $this->assertSame(0, DB::table('election_responsibility')->where('election_body_pk', $alumni->pk)->count());

        // Once nominations open the set-up stays as the nominations were made against.
        DB::table('election_rule')->where('course_master_pk', $course)->update(['nomination_open_at' => now()->subDay()]);
        DB::table('club_society_programme_mapping')->where('course_master_pk', $course)->update(['active_inactive' => 0]);
        Setup::syncSocieties($course);
        $this->assertCount(4, Setup::bodies($course));
    }

    public function test_a_societys_positions_are_not_edited_on_the_rules_screen(): void
    {
        Setup::createDefaults(self::FC, 1);
        $this->travelTo(now()->setDate(2026, 8, 1));
        $mess = Setup::bodies(self::FC)->firstWhere('name', "Officers' Mess");

        $payload = $this->payload(self::FC);
        $payload['positions'][] = ['body_pk' => $mess->pk, 'title' => 'Vice President', 'seats' => 1, 'delete' => 0];

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $payload)
            ->assertSessionHasErrors();
        $this->assertSame(0, DB::table('election_responsibility')->where('title', 'Vice President')->count());
    }

    public function test_the_draw_is_run_by_an_employee_of_the_computer_section(): void
    {
        Setup::createDefaults(self::FC, 1);
        $this->travelTo(now()->setDate(2026, 8, 1));

        // Radhika is in the Computer Centre, Naveen a Technical Assistant; Alok neither.
        $this->assertSame([503 => 'Naveen Bisht', 501 => 'Radhika Menon'], \App\Http\Controllers\Admin\Master\ElectionRulesController::technicalAssistants());

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $this->payload(self::FC, ['draw_run_by_employee_pk' => 502]))
            ->assertSessionHasErrors(['draw_run_by_employee_pk' => 'Choose an employee of the Computer section from the list.']);
        $this->flushSession();

        $this->post(route('master.election.rules.save', ['course' => self::FC]), $this->payload(self::FC, ['draw_run_by_employee_pk' => 501]))
            ->assertSessionHasNoErrors();
        $this->assertSame(501, (int) Setup::rule(self::FC)->draw_run_by_employee_pk);
        $this->post(route('master.election.rules.save', ['course' => self::FC]), $this->payload(self::FC, ['draw_run_by_employee_pk' => 503]))
            ->assertSessionHasNoErrors();
        $this->assertSame(503, (int) Setup::rule(self::FC)->draw_run_by_employee_pk);
    }

    public function test_the_screen_shows_applies_to_the_positions_summary_and_the_assistants(): void
    {
        $dir = storage_path('framework/testing/election-rules-views');
        @mkdir("{$dir}/admin/layouts", 0777, true);
        file_put_contents("{$dir}/admin/layouts/master.blade.php", "@yield('setup_content') @stack('scripts')");
        view()->getFinder()->prependLocation($dir);
        view()->getFinder()->flush();

        Setup::createDefaults(self::FC, 1);

        $this->get(route('master.election.rules.index', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('Applies to');

        $html = $this->get(route('master.election.rules.index', ['course' => self::FC]))->getContent();
        $this->assertStringContainsString('Applies to', $html);
        $this->assertStringContainsString('President (PMC) ×1, Secretary ×1, Treasurer ×1, Member ×5', $html);
        $this->assertStringContainsString('8 (2 per house)', $html);
        $this->assertStringContainsString('<option value="503"', $html);
        $this->assertStringNotContainsString('<option value="502"', $html);
        $this->assertStringNotContainsString('In Stage 2, across all Houses</option>', $html);
    }
}
