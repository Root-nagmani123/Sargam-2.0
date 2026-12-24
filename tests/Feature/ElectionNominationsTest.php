<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationBoard;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 1: OT nominations with peer nomination and consent
 * (BRD v1.0 Feature D). Each test is named after the BRD rule it proves.
 *
 * In-memory SQLite built from the module's own migrations; never touches an
 * application database. The NF-03 race (two accepts for the last slot) needs row
 * locks, which SQLite does not have, so it is not proven here.
 */
class ElectionNominationsTest extends TestCase
{
    use \Tests\Feature\Concerns\SeedsDefaultClubMapping;

    private const FC = 101;

    // Kangchendjunga House
    private const ROHAN = 1001;
    private const ADITI = 1002;
    private const VARUN = 1003;
    private const ISHITA = 1004;
    // Nanda Devi House
    private const MEERA = 1005;

    private ?string $previousConnection = null;
    private int $kj;
    private int $nd;
    /** @var array<string, int> post title => pk */
    private array $posts = [];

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
        // Most rules here are about OTs nominating each other; the off case has its own test.
        config(['club_society.ot_peer_nominations' => true]);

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
        Schema::create('student_master', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('generated_OT_code')->nullable();
            $t->string('photo_path')->nullable();
            $t->string('gender')->nullable();
            $t->string('email')->nullable();
        });
        Schema::create('student_course_group_map', function ($t) {
            $t->increments('pk');
            $t->integer('student_master_pk');
            $t->integer('group_type_master_course_master_map_pk');
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('employee_master', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('emp_id')->nullable();
            $t->integer('status')->default(1);
        });
        Schema::create('user_credentials', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        // Spatie role lookups (isOfficerTraineeUser) run for non-OT logins; empty tables answer "no role".
        Schema::create('roles', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function ($t) {
            $t->integer('role_id');
            $t->string('model_type');
            $t->integer('model_id');
        });
        Schema::create('permissions', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_permissions', function ($t) {
            $t->integer('permission_id');
            $t->string('model_type');
            $t->integer('model_id');
        });
        Schema::create('role_has_permissions', function ($t) {
            $t->integer('permission_id');
            $t->integer('role_id');
        });
        // The sidebar composer runs for every logged-in view; no categories means an empty sidebar.
        Schema::create('sidebar_categories', function ($t) {
            $t->increments('id');
            $t->string('icon')->nullable();
            $t->string('name');
            $t->string('slug');
            $t->integer('is_active')->default(1);
            $t->integer('order')->default(0);
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::create('notifications', function ($t) {
            $t->increments('pk');
            $t->integer('sender_user_id')->nullable();
            $t->integer('receiver_user_id');
            $t->string('type')->nullable();
            $t->string('module_name')->nullable();
            $t->integer('reference_pk')->nullable();
            $t->string('title')->nullable();
            $t->text('message')->nullable();
            $t->integer('is_read')->default(0);
            $t->timestamp('created_at')->nullable();
        });

        foreach ([
            '2026_09_07_000001_create_club_society_master_table.php',
            '2026_12_03_000015_create_election_setup_tables.php',
            '2026_12_04_000017_create_election_nomination_tables.php',
            '2026_12_04_000020_create_election_draw_tables.php',
            '2026_12_04_000022_create_appointment_order_tables.php',
        ] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        $this->withoutMiddleware();
        view()->share('errors', new ViewErrorBag());
        $this->stubLayout();
        $this->seedCourse();
    }

    protected function tearDown(): void
    {
        DB::purge('election_probe');
        DB::setDefaultConnection($this->previousConnection);

        parent::tearDown();
    }

    private function seedCourse(): void
    {
        DB::table('course_master')->insert(['pk' => self::FC, 'course_name' => '101st Foundation Course', 'couse_short_name' => '101st FC', 'start_year' => '2026-08-20']);
        DB::table('course_group_type_master')->insert([['pk' => 20, 'type_name' => 'House Group']]);
        $houses = [];
        foreach (['Nanda Devi', 'Kangchendjunga', 'Namcha Barwa', 'Stok Kangri'] as $name) {
            $houses[$name] = (int) DB::table('group_type_master_course_master_map')->insertGetId(['type_name' => 20, 'group_name' => $name, 'course_name' => self::FC]);
        }
        $this->kj = $houses['Kangchendjunga'];
        $this->nd = $houses['Nanda Devi'];

        DB::table('club_society_master')->insert(['pk' => 7, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1]);
        $this->seedDefaultClubMapping(self::FC);
        DB::table('employee_master')->insert([
            ['pk' => 501, 'first_name' => 'Radhika', 'last_name' => 'Menon'],
            ['pk' => 502, 'first_name' => 'Alok', 'last_name' => 'Sinha'],
            ['pk' => 503, 'first_name' => 'Mohan', 'last_name' => 'Lal'],
            ['pk' => 504, 'first_name' => 'Kavita', 'last_name' => 'Saran'],
        ]);

        foreach ([
            [self::ROHAN, 'Rohan', 'Mehta', 'A19', $this->kj],
            [self::ADITI, 'Aditi', 'Bhosale', 'A15', $this->kj],
            [self::VARUN, 'Varun', 'Ahuja', 'A08', $this->kj],
            [self::ISHITA, 'Ishita', 'Goel', 'B02', $this->kj],
            [self::MEERA, 'Meera', 'Nair', 'C11', $this->nd],
        ] as [$pk, $first, $last, $code, $house]) {
            DB::table('student_master')->insert(['pk' => $pk, 'first_name' => $first, 'last_name' => $last, 'generated_OT_code' => $code, 'email' => strtolower($first).'@example.test']);
            DB::table('student_course_group_map')->insert(['student_master_pk' => $pk, 'group_type_master_course_master_map_pk' => $house]);
        }

        Setup::createDefaults(self::FC, 1);
        DB::table('election_rule')->where('course_master_pk', self::FC)->update([
            'nomination_open_at'  => '2026-08-25 09:00:00',
            'nomination_close_at' => '2026-08-27 22:30:00',
            'max_nominations_per_ot' => 2,
        ]);
        $this->posts = Setup::posts(self::FC)->pluck('pk', 'title')->map(fn ($p) => (int) $p)->all();

        $this->atIst('2026-08-26 12:00');
    }

    private function atIst(string $ist): void
    {
        $this->travelTo(Carbon::parse($ist, 'Asia/Kolkata'));
    }

    private function postPk(string $title): int
    {
        return $this->posts[$title];
    }

    private function asOt(int $studentPk): self
    {
        $user = (new User())->forceFill(['pk' => 9000 + $studentPk, 'user_id' => $studentPk, 'user_category' => 'S']);
        Auth::setUser($user);
        $this->actingAs($user);

        return $this;
    }

    private function refused(callable $call, string $contains): void
    {
        try {
            $call();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($contains, implode(' ', $e->validator->errors()->all()));

            return;
        }
        $this->fail("Expected a refusal containing \"{$contains}\".");
    }

    private function request(int $from, int $to, string $post): int
    {
        return Nominations::sendRequest($from, self::FC, $this->postPk($post), $to, 'You would be great.');
    }

    // ---- BR-D1: window ------------------------------------------------------------

    public function test_BR_D1_nothing_can_be_done_outside_the_window(): void
    {
        $this->atIst('2026-08-25 08:59');
        $this->refused(fn () => Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward')), 'not opened yet');

        $this->atIst('2026-08-25 09:00');
        Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward'));
        $requestPk = $this->request(self::ROHAN, self::VARUN, 'Mess Representative');

        $this->atIst('2026-08-27 22:30');
        $this->refused(fn () => Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Steward')), 'closed');
        $this->refused(fn () => Nominations::accept(self::VARUN, $requestPk), 'closed');
        $this->assertSame(0, Nominations::liveCount(self::FC, self::VARUN));

        $this->asOt(self::ADITI)->get(route('club.society.nominations.index'))
            ->assertOk()->assertSee('Closed')->assertSee('This screen is read-only.')->assertDontSee('Nominate Myself</button>', false);
    }

    // ---- BR-D2: limit -------------------------------------------------------------

    public function test_BR_D2_self_and_accepted_count_towards_the_limit_and_pending_does_not(): void
    {
        Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward'));
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'House Journal Society Representative');
        $this->assertSame(1, Nominations::liveCount(self::FC, self::ADITI), 'a pending request does not count');

        Nominations::accept(self::ADITI, $requestPk);
        $this->assertSame(2, Nominations::liveCount(self::FC, self::ADITI));

        $this->refused(fn () => Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Mess Representative')), 'already have 2 of 2');
    }

    // ---- BR-D3: own House, House-level posts -----------------------------------------

    public function test_BR_D3_an_ot_can_nominate_only_ots_of_their_own_house(): void
    {
        $this->refused(fn () => $this->request(self::ROHAN, self::MEERA, 'Steward'), 'own House');

        $ids = collect(NominationBoard::candidates(self::ROHAN, Nominations::houseOf(self::ROHAN, self::FC), $this->postPk('Steward'), 2))->pluck('id')->all();
        sort($ids);
        $this->assertSame([self::ADITI, self::VARUN, self::ISHITA], $ids, 'only House-mates, not the nominator, not other Houses');

        $this->refused(fn () => Nominations::nominateSelf(self::ROHAN, self::FC, 99999), 'post of this course');
    }

    public function test_BR_D3_the_ot_is_taken_from_the_login_never_from_the_request(): void
    {
        // Rohan posts a self-nomination naming Aditi; it is Rohan's.
        $this->asOt(self::ROHAN)->post(route('club.society.nominations.self'), [
            'course' => self::FC, 'post' => $this->postPk('Steward'), 'consent' => 1, 'student' => self::ADITI, 'nominee_student_pk' => self::ADITI,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Nominations::liveCount(self::FC, self::ROHAN));
        $this->assertSame(0, Nominations::liveCount(self::FC, self::ADITI));

        // A login that is not an OT gets 403 on every OT route.
        $staff = (new User())->forceFill(['pk' => 77, 'user_id' => 501, 'user_category' => 'E']);
        $this->actingAs($staff);
        $this->get(route('club.society.nominations.index'))->assertForbidden();
        $this->post(route('club.society.nominations.self'), ['course' => self::FC, 'post' => $this->postPk('Mess Representative'), 'consent' => 1])->assertForbidden();
    }

    public function test_the_ot_routes_are_gated_on_the_ot_menu_permission(): void
    {
        $names = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'club.society.nominations.'));

        $this->assertCount(8, $names);
        foreach ($names as $route) {
            $this->assertContains(\App\Http\Middleware\EnsureMenuPermission::class.':ot_club_society_nominations', $route->gatherMiddleware(), $route->getName());
            $this->assertContains('auth', $route->gatherMiddleware(), $route->getName());
        }
    }

    // ---- BR-D4 --------------------------------------------------------------------

    public function test_BR_D4_nominating_others_does_not_use_the_nominators_limit(): void
    {
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Steward'));
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Mess Representative'));

        $this->request(self::ROHAN, self::ADITI, 'Steward');
        $this->request(self::ROHAN, self::VARUN, 'Steward');
        $this->request(self::ROHAN, self::ISHITA, 'Alumni Association Representative');

        $this->assertSame(3, DB::table('election_nomination_request')->where('nominator_student_pk', self::ROHAN)->count());
        $this->assertSame(2, Nominations::liveCount(self::FC, self::ROHAN));
    }

    // ---- BR-D5 --------------------------------------------------------------------

    public function test_BR_D5_ineligible_nominees_cannot_be_chosen_and_say_why(): void
    {
        // Varun is at the limit.
        Nominations::nominateSelf(self::VARUN, self::FC, $this->postPk('Steward'));
        Nominations::nominateSelf(self::VARUN, self::FC, $this->postPk('Mess Representative'));
        // Aditi already holds Steward.
        Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward'));
        // Ishita has a pending Steward request from Aditi.
        $this->request(self::ADITI, self::ISHITA, 'Steward');

        $this->refused(fn () => $this->request(self::ROHAN, self::VARUN, 'Alumni Association Representative'), 'Already has 2 of 2');
        $this->refused(fn () => $this->request(self::ROHAN, self::ADITI, 'Steward'), 'Already nominated for this post');
        $this->refused(fn () => $this->request(self::ROHAN, self::ISHITA, 'Steward'), 'pending');

        // Ishita declines Rohan for Alumni Rep: Rohan can't ask again for that post, but can for another.
        $req = $this->request(self::ROHAN, self::ISHITA, 'Alumni Association Representative');
        Nominations::decline(self::ISHITA, $req, null, null);
        $this->refused(fn () => $this->request(self::ROHAN, self::ISHITA, 'Alumni Association Representative'), 'Declined your nomination');
        $this->request(self::ROHAN, self::ISHITA, 'House Journal Society Representative');

        // The dialog list shows the same reasons.
        $this->asOt(self::ROHAN)->getJson(route('club.society.nominations.candidates', ['course' => self::FC, 'post' => $this->postPk('Steward')]))
            ->assertOk()
            ->assertJsonFragment(['id' => self::VARUN, 'reason' => 'Already nominated for this post'])
            ->assertJsonFragment(['id' => self::ADITI, 'reason' => 'Already nominated for this post'])
            ->assertJsonFragment(['id' => self::ISHITA, 'reason' => 'Already has a request pending for this post']);
        $this->getJson(route('club.society.nominations.candidates', ['course' => self::FC, 'post' => $this->postPk('House Journal Society Representative')]))
            ->assertOk()
            ->assertJsonFragment(['id' => self::VARUN, 'reason' => 'Already has 2 of 2 nominations'])
            ->assertJsonFragment(['id' => self::ADITI, 'reason' => null, 'has' => 1]);
    }

    public function test_an_ot_with_a_pending_request_for_a_post_accepts_it_instead_of_self_nominating(): void
    {
        $this->request(self::ROHAN, self::ADITI, 'Steward');

        $this->refused(fn () => Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward')), 'Accept that request');
    }

    // ---- BR-D6 --------------------------------------------------------------------

    public function test_BR_D6_accepting_over_the_limit_is_blocked_and_nothing_changes(): void
    {
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'Alumni Association Representative');
        Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward'));
        Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Mess Representative'));

        $this->asOt(self::ADITI)->post(route('club.society.nominations.accept', ['requestPk' => $requestPk]), ['consent' => 1])
            ->assertSessionHasErrors(['request' => 'You already have 2 of 2 nominations. Withdraw one nomination first, then accept this one.']);

        $this->assertSame('PENDING', DB::table('election_nomination_request')->where('pk', $requestPk)->value('status'));
        $this->assertSame(2, Nominations::liveCount(self::FC, self::ADITI));
    }

    public function test_accept_needs_the_willingness_checkbox_and_only_the_nominee_can_accept(): void
    {
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'Steward');

        $this->asOt(self::ADITI)->post(route('club.society.nominations.accept', ['requestPk' => $requestPk]), [])
            ->assertSessionHasErrors('consent');
        $this->refused(fn () => Nominations::accept(self::VARUN, $requestPk), 'not yours');

        $this->assertSame(0, DB::table('election_nomination')->count());
    }

    // ---- BR-D7 --------------------------------------------------------------------

    public function test_BR_D7_pending_requests_get_one_reminder_and_expire_at_the_close(): void
    {
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'Steward');

        $this->atIst('2026-08-27 08:00'); // 14.5 h before the close: too early
        $this->artisan('club-society:nomination-sweep')->expectsOutput('Expired 0 request(s); reminded 0.')->assertExitCode(0);

        $this->atIst('2026-08-27 11:00'); // 11.5 h before
        $this->artisan('club-society:nomination-sweep')->expectsOutput('Expired 0 request(s); reminded 1.')->assertExitCode(0);
        $this->artisan('club-society:nomination-sweep')->expectsOutput('Expired 0 request(s); reminded 0.')->assertExitCode(0);
        $this->assertSame(1, DB::table('notifications')->where('receiver_user_id', self::ADITI)->where('title', 'Respond to your nomination')->count());

        $this->atIst('2026-08-27 22:31');
        $this->artisan('club-society:nomination-sweep')->expectsOutput('Expired 1 request(s); reminded 0.')->assertExitCode(0);

        $this->assertSame('EXPIRED', DB::table('election_nomination_request')->where('pk', $requestPk)->value('status'));
        $this->assertNull(DB::table('election_nomination_request')->where('pk', $requestPk)->value('pending_key'));
        foreach ([self::ADITI, self::ROHAN] as $who) {
            $this->assertSame(1, DB::table('notifications')->where('receiver_user_id', $who)->where('title', 'Nomination expired')->count(), "both sides are told ({$who})");
        }
    }

    public function test_BR_D7_the_screen_never_shows_a_request_as_pending_after_the_close(): void
    {
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'Steward');
        $this->atIst('2026-08-28 10:00'); // the scheduler has not run

        $this->asOt(self::ROHAN)->get(route('club.society.nominations.index', ['tab' => 'by-me']))
            ->assertOk()->assertSee('Expired')->assertDontSee('Awaiting consent');

        $this->assertSame('EXPIRED', DB::table('election_nomination_request')->where('pk', $requestPk)->value('status'));
    }

    // ---- BR-D8 --------------------------------------------------------------------

    public function test_BR_D8_withdrawing_requests_and_nominations(): void
    {
        $pending = $this->request(self::ROHAN, self::ADITI, 'Steward');
        $this->refused(fn () => Nominations::withdrawRequest(self::VARUN, $pending), 'not yours');
        Nominations::withdrawRequest(self::ROHAN, $pending);
        $this->assertSame('WITHDRAWN', DB::table('election_nomination_request')->where('pk', $pending)->value('status'));
        $this->refused(fn () => Nominations::withdrawRequest(self::ROHAN, $pending), 'no longer pending');

        // The nominee withdraws a nomination they accepted; the nominator is told.
        $accepted = $this->request(self::ROHAN, self::ADITI, 'Mess Representative');
        $nominationPk = Nominations::accept(self::ADITI, $accepted);
        $this->refused(fn () => Nominations::withdrawNomination(self::ROHAN, $nominationPk), 'not yours');

        $this->asOt(self::ADITI)->post(route('club.society.nominations.withdraw', ['nominationPk' => $nominationPk]))->assertSessionHasNoErrors();
        $this->assertSame(0, Nominations::liveCount(self::FC, self::ADITI));
        $this->assertSame(1, DB::table('notifications')->where('receiver_user_id', self::ROHAN)->where('title', 'Nomination withdrawn')->count());

        // ...and can be nominated for it again; after the close nothing can be withdrawn.
        $again = Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Mess Representative'));
        $this->atIst('2026-08-28 09:00');
        $this->refused(fn () => Nominations::withdrawNomination(self::ADITI, $again), 'closed');
    }

    // ---- BR-D9 --------------------------------------------------------------------

    public function test_BR_D9_the_decline_reason_is_seen_by_the_nominee_and_super_admin_only(): void
    {
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'Society for Social Service Representative');

        $this->asOt(self::ADITI)->post(route('club.society.nominations.decline', ['requestPk' => $requestPk]), [
            'reason' => 'FOCUS', 'comment' => 'I want to focus on the Steward role.',
        ])->assertSessionHasNoErrors();

        $this->asOt(self::ROHAN)->get(route('club.society.nominations.index', ['tab' => 'by-me']))
            ->assertOk()->assertSee('Declined')
            ->assertDontSee('focus on the Steward role')->assertDontSee('Your reason (only you');

        $this->asOt(self::ADITI)->get(route('club.society.nominations.index', ['tab' => 'for-me']))
            ->assertOk()->assertSee('Declined by you')->assertSee('I want to focus on the Steward role.');

        $this->assertSame('I want to focus on the Steward role.', NominationBoard::forHouse(self::FC, $this->kj, true)->requests->first()->comment);
        $this->assertNull(NominationBoard::forHouse(self::FC, $this->kj, false)->requests->first()->comment);
        $this->assertNull(NominationBoard::forHouse(self::FC, $this->kj, false)->requests->first()->reason);

        $bell = DB::table('notifications')->where('receiver_user_id', self::ROHAN)->where('title', 'Nomination declined')->value('message');
        $this->assertStringNotContainsString('focus', $bell);
    }

    // ---- BR-D10 -------------------------------------------------------------------

    public function test_BR_D10_an_accepted_peer_nomination_is_submitted_with_its_source(): void
    {
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'House Journal Society Representative');

        $nominationPk = Nominations::accept(self::ADITI, $requestPk);

        $row = DB::table('election_nomination')->where('pk', $nominationPk)->first();
        $this->assertSame(['PEER', 'SUBMITTED', self::ROHAN, $requestPk],
            [$row->source, $row->status, (int) $row->nominated_by_student_pk, (int) $row->election_nomination_request_pk]);
        $this->assertNotNull($row->consent_at);

        $post = NominationBoard::forHouse(self::FC, $this->kj, false)->posts->firstWhere('title', 'House Journal Society Representative');
        $this->assertSame(1, $post->submitted);
        $this->assertSame('Nominated by OT Rohan Mehta (A19), accepted on 26/08/2026', $post->rows->first()->source);
    }

    // ---- notifications (BRD section 11) ---------------------------------------------

    public function test_the_other_party_gets_a_bell_for_each_change_and_sees_it_once_as_a_banner(): void
    {
        $this->asOt(self::ROHAN)->post(route('club.society.nominations.request'), [
            'course' => self::FC, 'post' => $this->postPk('House Journal Society Representative'), 'nominee' => self::ADITI,
            'message' => 'You ran the college magazine.',
        ])->assertSessionHasNoErrors();

        $bell = DB::table('notifications')->where('receiver_user_id', self::ADITI)->first();
        $this->assertSame('club_society', $bell->type);
        $this->assertSame('Rohan Mehta nominated you for House Journal Society Representative. Respond by 27/08/2026, 10:30 PM.', $bell->message);

        $this->asOt(self::ADITI)->get(route('club.society.nominations.index'))
            ->assertOk()->assertSee('Rohan Mehta nominated you for House Journal Society Representative')
            ->assertSee('You ran the college magazine.');
        $this->asOt(self::ADITI)->get(route('club.society.nominations.index'))->assertDontSee('Respond by 27/08/2026, 10:30 PM.</div>', false);

        $requestPk = (int) DB::table('election_nomination_request')->value('pk');
        $this->asOt(self::ADITI)->post(route('club.society.nominations.accept', ['requestPk' => $requestPk]), ['consent' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Aditi Bhosale accepted your nomination for House Journal Society Representative.',
            DB::table('notifications')->where('receiver_user_id', self::ROHAN)->value('message'));
    }

    // ---- DN/ADN nominations on shortfall ---------------------------------------------

    public function test_dn_adn_nominations_fill_a_shortfall_after_the_close_only(): void
    {
        $kjResps = Setup::responsibilities(self::FC)->flatten(1)->filter(fn ($r) => $r->person_type === 'STAFF'
            && Setup::bodies(self::FC)->firstWhere('pk', $r->election_body_pk)->house_group_pk == $this->kj);
        $dn    = $kjResps->firstWhere('title', "Director's Nominee");
        $clerk = $kjResps->firstWhere('title', 'Accountant-cum-clerk');
        Setup::saveStaff(self::FC, [$dn->pk => 501, $clerk->pk => 503], 1);

        $steward = $this->postPk('Steward');
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $steward, self::ADITI, 501, 1), 'after the nomination window closes');

        $this->atIst('2026-08-28 10:00');
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $steward, self::ADITI, 503, 1), 'DN or ADN');
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $steward, self::MEERA, 501, 1), 'OT of this House');

        $this->post(route('master.house.nominations.dn_adn.store', ['course' => self::FC]), [
            'house' => $this->kj, 'post' => $steward, 'student' => self::ADITI, 'employee' => 501,
        ])->assertSessionHasNoErrors();

        $row = DB::table('election_nomination')->where('nominee_student_pk', self::ADITI)->first();
        $this->assertSame(['DN_ADN', 501], [$row->source, (int) $row->nominated_by_employee_pk]);
        $this->assertSame('DN/ADN: Radhika Menon', NominationBoard::forHouse(self::FC, $this->kj, true)->posts->firstWhere('title', 'Steward')->rows->first()->source);

        // An OT cannot withdraw a DN/ADN nomination.
        $this->refused(fn () => Nominations::withdrawNomination(self::ADITI, (int) $row->pk), 'Super Admin');

        DB::table('election_rule')->update(['shortfall_mode' => 'VACANT']);
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $steward, self::VARUN, 501, 1), 'switched off');
    }

    public function test_dn_adn_nominations_stop_when_the_post_is_full(): void
    {
        DB::table('election_post')->where('pk', $this->postPk('Alumni Association Representative'))->update(['seats_per_house' => 1]);
        Nominations::nominateSelf(self::VARUN, self::FC, $this->postPk('Alumni Association Representative'));

        $kjBody = Setup::bodies(self::FC)->firstWhere('house_group_pk', $this->kj);
        $dn = collect(Setup::responsibilities(self::FC)->get($kjBody->pk))->firstWhere('title', "Director's Nominee");
        Setup::saveStaff(self::FC, [$dn->pk => 501], 1);

        $this->atIst('2026-08-28 10:00');
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $this->postPk('Alumni Association Representative'), self::ADITI, 501, 1), 'no shortfall');
    }

    // ---- screens --------------------------------------------------------------------

    public function test_the_ot_screen_renders_each_tab_and_an_ot_without_a_house_sees_why(): void
    {
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Steward'));
        $this->request(self::ROHAN, self::ADITI, 'House Journal Society Representative');

        $this->asOt(self::ROHAN)->get(route('club.society.nominations.index'))
            ->assertOk()
            ->assertSee('Self-nomination for Houses, Clubs &amp; Societies – 101st FC', false)
            ->assertSee('Kangchendjunga')
            ->assertSee('Open · closes in 1 day 10 hrs')
            ->assertSee('1 of 2')
            ->assertSee('Nominated · Self')
            ->assertSee('My Nominations (1)')
            ->assertSee('Nominated by Me (1)')
            ->assertSee('Awaiting consent')
            ->assertSee('25/08/2026, 09:00 AM');

        DB::table('student_master')->insert(['pk' => 2000, 'first_name' => 'No', 'last_name' => 'House']);
        $this->asOt(2000)->get(route('club.society.nominations.index'))->assertOk()->assertSee('No nominations for you right now');
    }

    public function test_other_nominations_lists_the_own_houses_submitted_nominations_by_post(): void
    {
        DB::table('student_master')->whereIn('pk', [self::ROHAN, self::VARUN])->update(['gender' => 'Male']);
        DB::table('student_master')->where('pk', self::ADITI)->update(['gender' => 'Female']);
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Steward'));
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Mess Representative'));
        Nominations::nominateSelf(self::VARUN, self::FC, $this->postPk('Steward'));
        Nominations::nominateSelf(self::MEERA, self::FC, $this->postPk('Steward')); // Nanda Devi
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'House Journal Society Representative');
        $url = route('club.society.other_nominations.index');

        // K-13: a request still waiting for consent is not a nomination; another House is not shown.
        $this->asOt(self::ISHITA)->get($url)->assertOk()
            ->assertSee('Other Nominations')->assertSee('Your house')->assertSee('Kangchendjunga House')
            ->assertSee('Post : Steward')->assertSee('Chief Steward is chosen later from the 10 selected Stewards')
            ->assertSee('Seats : 10')->assertSee('Nominations : 2')->assertSee('Women 0 · Men 2')
            ->assertSee('Rohan Mehta')->assertSee('Varun Ahuja')->assertSee('RM')
            ->assertSee('Mess Representative')->assertDontSee('Meera Nair')->assertDontSee('Aditi Bhosale');

        Nominations::accept(self::ADITI, $requestPk);
        $board = \App\Services\ClubSociety\OtherNominations::forHouse(self::FC, $this->kj);
        $journal = $board->groups->firstWhere('title', 'House Journal Society Representative');
        $this->assertSame(['Aditi Bhosale', 'By OT', 'A15', 'Female'], [$journal->rows[0]->name, $journal->rows[0]->sourceLabel, $journal->rows[0]->code, $journal->rows[0]->gender]);
        $this->assertSame('Mess Representative', $board->groups->firstWhere('title', 'Steward')->rows->firstWhere('name', 'Rohan Mehta')->also);
        $this->assertSame(4, $board->total);

        // K-12 filters: post, source, search.
        $this->asOt(self::ISHITA)->get($url . '?post=' . $this->postPk('Steward'))->assertOk()->assertSee('Post : Steward')->assertDontSee('Post : Mess Representative');
        $this->asOt(self::ISHITA)->get($url . '?source=PEER')->assertOk()->assertSee('Aditi Bhosale')->assertDontSee('Varun Ahuja');
        $this->asOt(self::ISHITA)->get($url . '?q=a08')->assertOk()->assertSee('Varun Ahuja')->assertDontSee('Aditi Bhosale');
        $this->asOt(self::ISHITA)->get($url . '?from=2026-08-27')->assertOk()->assertDontSee('Varun Ahuja');

        // Withdrawn drops off; an OT without a House sees why.
        Nominations::withdrawNomination(self::VARUN, (int) DB::table('election_nomination')->where('nominee_student_pk', self::VARUN)->value('pk'));
        $this->asOt(self::ISHITA)->get($url)->assertOk()->assertDontSee('Varun Ahuja');
        DB::table('student_master')->insert(['pk' => 2000, 'first_name' => 'No', 'last_name' => 'House']);
        $this->asOt(2000)->get($url)->assertOk()->assertSee('You are not in a House of a course with a Club/ Society election yet.');
    }

    public function test_the_admin_screen_lists_nominations_by_house_with_source(): void
    {
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Steward'));

        $this->get(route('master.house.nominations.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee('Rohan Mehta')
            ->assertSee('1 nominated · 10 seats · short by 9')
            ->assertSee('Peer nomination requests');
    }

    public function test_the_admin_screen_downloads_a_house_or_every_house_as_excel_and_pdf(): void
    {
        Nominations::nominateSelf(self::ROHAN, self::FC, $this->postPk('Steward'));
        Nominations::nominateSelf(self::MEERA, self::FC, $this->postPk('Steward'));
        $url  = fn ($f, $h = null) => route('master.house.nominations.export', ['course' => self::FC, 'format' => $f, 'house' => $h ?? $this->kj]);
        $read = fn ($response) => \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $who  = fn ($rows) => collect($rows)->skip(1)->map(fn ($r) => "{$r[0]} · {$r[1]} · {$r[3]}")->values()->all();

        $this->get(route('master.house.nominations.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertSee($url('xlsx'), false)->assertSee($url('pdf'), false)
            ->assertSee($url('xlsx', 'all'), false)->assertSee($url('pdf', 'all'), false);

        $rows = $read($this->get($url('xlsx'))->assertOk());
        $this->assertSame(['House', 'Post', 'S No.', 'Officer Trainee', 'OT Code', 'Gender', 'Also nominated for', 'Source', 'Submitted on', 'Status'], $rows[0]);
        $this->assertSame(['Kangchendjunga · Steward · Rohan Mehta'], $who($rows));
        $this->assertSame(['1', 'Self', 'Submitted'], [(string) $rows[1][2], $rows[1][7], $rows[1][9]]);

        // Every House in one file, in the order of the House tabs.
        $this->assertSame(['Nanda Devi · Steward · Meera Nair', 'Kangchendjunga · Steward · Rohan Mehta'], $who($read($this->get($url('xlsx', 'all'))->assertOk())));

        foreach ([null, 'all'] as $house) {
            $pdf = $this->get($url('pdf', $house))->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
            $this->assertStringStartsWith('attachment', $pdf->headers->get('content-disposition'));
            $this->assertStringStartsWith('inline', $this->get($url('print', $house))->assertOk()->headers->get('content-disposition'));
        }

        $this->get($url('csv'))->assertNotFound();
    }

    public function test_with_peer_nomination_off_an_ot_can_nominate_only_themselves(): void
    {
        config(['club_society.ot_peer_nominations' => false]);

        $html = $this->asOt(self::ROHAN)->get(route('club.society.nominations.index', ['tab' => 'by-me']))->assertOk()->getContent();
        $this->assertStringContainsString('Nominate Myself', $html);
        $this->assertStringContainsString('You can nominate yourself for up to 2 posts in your house.', $html);
        foreach (['Nominate an OT', 'Nominated by Me', 'Nominated by you', 'Requests for Me', 'peerModal', 'id="pane-by-me"'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, $gone);
        }

        $this->refused(fn () => $this->request(self::ROHAN, self::ADITI, 'Steward'), 'nominate only themselves');
        $this->post(route('club.society.nominations.request'), [
            'course' => self::FC, 'post' => $this->postPk('Steward'), 'nominee' => self::ADITI,
        ])->assertSessionHasErrors('nominee');
        $this->getJson(route('club.society.nominations.candidates', ['course' => self::FC, 'post' => $this->postPk('Steward')]))->assertNotFound();
        $this->assertSame(0, DB::table('election_nomination_request')->count());

        // A request sent while it was on can still be answered.
        config(['club_society.ot_peer_nominations' => true]);
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'Steward');
        config(['club_society.ot_peer_nominations' => false]);
        $this->asOt(self::ADITI)->get(route('club.society.nominations.index'))->assertOk()->assertSee('Requests for Me (1)')->assertDontSee('Nominate an OT');
        Nominations::accept(self::ADITI, $requestPk);
        $this->assertSame(1, Nominations::liveCount(self::FC, self::ADITI));
    }

    public function test_the_ot_dashboard_card_follows_the_election_flow(): void
    {
        $banner = fn () => \App\Services\ClubSociety\OtElectionBanner::forStudent(self::ADITI);

        // Without the OT menu permission there is no card.
        $this->asOt(self::ADITI);
        $this->assertNull($banner());

        $permission = DB::table('permissions')->insertGetId(['name' => 'ot_club_society_nominations', 'guard_name' => 'web']);
        DB::table('model_has_permissions')->insert(['permission_id' => $permission, 'model_type' => User::class, 'model_id' => 9000 + self::ADITI]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->asOt(self::ADITI);

        // Upcoming
        $this->atIst('2026-08-24 07:00');
        $card = $banner();
        $this->assertSame('UPCOMING', $card->state);
        $this->assertSame('Election Drive · Upcoming', $card->badge);
        $this->assertSame('Opens in 1 day', $card->note);
        $this->assertSame('101st Foundation Course', $card->courseName);
        $this->assertSame('Kangchendjunga', $card->houseName);

        // Open: nominate yourself, with the dates and the time left
        $this->atIst('2026-08-26 12:00');
        $card = $banner();
        $this->assertSame('OPEN', $card->state);
        $this->assertSame('Go to Nominations', $card->action);
        $this->assertSame('Closes in 1 day 10 hrs', $card->note);
        $html = view('admin.dashboard.partials.ot-election-banner', ['electionBanner' => $card])->render();
        foreach (['Election Drive · Open', 'Election for Houses, Clubs &amp; Societies', 'Nominations are open.', '25 Aug 2026', '09:00 AM', '27 Aug 2026', '10:30 PM', 'Your nominations: 0 of 2', 'Go to Nominations', 'Closes in 1 day 10 hrs'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // In the drive banner: one drive is a plain card, two or more become a slider
        $slide = fn (string $key, string $tab) => ['key' => $key, 'tab' => $tab, 'view' => 'admin.dashboard.partials.ot-election-banner', 'data' => ['electionBanner' => $card], 'labelledby' => 'otElectionBannerTitle'];
        $slider = fn (array $slides) => view('admin.dashboard.partials.ot-drive-banner-slider', ['driveSlides' => $slides])->render();
        $this->assertSame('', trim($slider([])));
        $one = $slider([$slide('election', 'Election Drive')]);
        $this->assertStringContainsString('Go to Nominations', $one);
        $this->assertStringNotContainsString('role="tablist"', $one);
        $ecm = (object) [
            'state' => 'OPEN', 'badge' => 'ECM Drive · Choices Open', 'text' => 'Choose your ECM list released by the Academy.',
            'limit' => 5, 'chosen' => 2, 'openAt' => \Carbon\Carbon::parse('2026-12-05 10:00'), 'closeAt' => \Carbon\Carbon::parse('2026-12-15 17:00'),
            'action' => 'Choose Activities', 'url' => '/ecm', 'note' => 'Closes in 8 days',
        ];
        $ecmSlide = ['key' => 'ecm', 'tab' => 'ECM Drive', 'view' => 'admin.dashboard.partials.ot-ecm-banner', 'data' => ['ecmBanner' => $ecm], 'labelledby' => 'otEcmBannerTitle'];
        $two = $slider([$slide('election', 'Election Drive'), $ecmSlide]);
        foreach (['ECM Drive · Choices Open', 'Max 5 activities per house', 'ECM – Choose Your Activities', '05 Dec 2026', '05:00 PM', 'Choose Activities', 'Your house: 2 of 5 chosen', 'Closes in 8 days'] as $text) {
            $this->assertStringContainsString($text, $two);
        }
        $this->assertSame(2, substr_count($two, 'class="is-on"'));
        foreach (['role="tablist"', 'aria-controls="otDriveSlide-ecm"', '1 / 2', 'Auto-slides every 5 s', 'aria-label="Next drive"'] as $text) {
            $this->assertStringContainsString($text, $two);
        }
        $this->assertMatchesRegularExpression('/id="otDriveSlide-ecm"[^>]*aria-hidden="true"[^>]*inert/', $two);

        // Open with a request waiting for her answer
        $requestPk = $this->request(self::ROHAN, self::ADITI, 'House Journal Society Representative');
        $card = $banner();
        $this->assertSame('Review Requests', $card->action);
        $this->assertStringContainsString('tab=for-me', $card->url);

        // Open with every nomination used
        Nominations::accept(self::ADITI, $requestPk);
        Nominations::nominateSelf(self::ADITI, self::FC, $this->postPk('Steward'));
        $card = $banner();
        $this->assertSame('My Nominations', $card->action);
        $this->assertStringContainsString('tab=mine', $card->url);

        // Closed: the draw is next
        $this->atIst('2026-08-28 10:00');
        $card = $banner();
        $this->assertSame('Election Drive · Closed', $card->badge);
        $this->assertNull($card->note);

        // Announced once the appointment order is published
        DB::table('appointment_order')->insert([
            'course_master_pk' => self::FC, 'order_no' => 'X/1', 'order_date' => '2026-09-01', 'signed_by_employee_pk' => 501,
            'signer_designation' => 'Director', 'intro' => '-', 'status' => 'PUBLISHED',
        ]);
        $this->assertSame('ANNOUNCED', $banner()->state);
        $this->assertSame('View Office Bearers', $banner()->action);

        // Gone a month after the close
        $this->atIst('2026-09-27 10:00');
        $this->assertNull($banner());

        // An OT of no house, and a course with no window, get nothing
        $this->atIst('2026-08-26 12:00');
        $this->assertNull(\App\Services\ClubSociety\OtElectionBanner::forStudent(2000));
        DB::table('election_rule')->where('course_master_pk', self::FC)->update(['nomination_open_at' => null, 'nomination_close_at' => null]);
        $this->assertNull($banner());
    }

    /** The real admin layout needs the sidebar tables; render only the screen. */
    private function stubLayout(): void
    {
        $dir = storage_path('framework/testing/election-nominations-views');
        @mkdir("{$dir}/admin/layouts", 0777, true);
        file_put_contents("{$dir}/admin/layouts/master.blade.php", "@yield('setup_content') @stack('scripts')");
        view()->getFinder()->prependLocation($dir);
        view()->getFinder()->flush();
    }
}
