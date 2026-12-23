<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Screen inactivity time, per request (App\Http\Middleware\EnforceIdleLimit): the
 * Student Medical Exemption screen may be idle up to 8 hours, every other page keeps
 * SESSION_LIFETIME (30 minutes), and the screen's pings and polls never lengthen the
 * other pages' limit. Needs the database (a real Super Admin); the rules that do not are
 * in IdleTimeoutRulesTest. Runs against the real database (see phpunit.xml) inside a transaction
 * that is always rolled back, and skips when that database is unreachable.
 */
class IdleTimeoutTest extends TestCase
{
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('the idle-timeout request tests need the application database');
        }
        DB::beginTransaction();
        $this->inTransaction = true;

        config([
            'session.lifetime' => 30,
            'idle_timeout.screens.student_medical_exemption' => 480.0,
            // Probe routes stand in for "a page of the screen", "any other page" and "a poll".
            'idle_timeout.screen_routes.student_medical_exemption' => ['student.medical.exemption.*', 'idle-probe.screen'],
            'idle_timeout.background_routes' => ['admin.notifications.panels', 'idle-probe.poll'],
        ]);

        Route::middleware(['web', 'auth'])->group(function () {
            Route::get('/__idle-probe/screen', fn () => response('screen'))->name('idle-probe.screen');
            Route::get('/__idle-probe/other', fn () => response('other'))->name('idle-probe.other');
            Route::get('/__idle-probe/poll', fn () => response('poll'))->name('idle-probe.poll');
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
            $this->inTransaction = false;
        }

        parent::tearDown();
    }

    private function signIn(): void
    {
        $user = User::query()->whereIn('pk', fn ($q) => $q->select('model_id')->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Super Admin'))->first();
        if (! $user) {
            $this->markTestSkipped('No Super Admin user.');
        }
        $this->actingAs($user);
    }

    private function poll(string $fromRoute)
    {
        return $this->get('/__idle-probe/poll', ['Referer' => route($fromRoute)]);
    }

    public function test_other_pages_still_end_after_the_session_lifetime(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/other')->assertOk();

        $this->travel(29)->minutes();
        $this->get('/__idle-probe/other')->assertOk();

        $this->travel(31)->minutes();
        $this->get('/__idle-probe/other')->assertRedirect(route('login'))
            ->assertSessionHas('error', 'You were signed out after a period of inactivity. Please sign in again.');
        $this->assertGuest();
    }

    public function test_the_screen_may_be_idle_up_to_its_minutes(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/screen')->assertOk();

        $this->travel(7 * 60 + 59)->minutes();
        $this->get('/__idle-probe/screen')->assertOk();

        $this->travel(8 * 60 + 1)->minutes();
        $this->get('/__idle-probe/screen')->assertRedirect(route('login'))
            ->assertSessionHas('error', 'You were signed out after 8 hours of inactivity. Please sign in again.');
        $this->assertGuest();
    }

    public function test_an_idle_ping_keeps_the_screen_but_not_the_other_pages(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/screen')->assertOk();

        $this->travel(20)->minutes();
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption', 'active' => '0'])
            ->assertOk()->assertJson(['idle' => 20 * 60]);

        $this->travel(15)->minutes(); // 35 minutes since the last real request
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption', 'active' => '0'])
            ->assertOk(); // the screen itself is still within its 8 hours
        $this->get('/__idle-probe/other')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_ping_that_reports_activity_counts_everywhere(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/screen')->assertOk();

        $this->travel(20)->minutes();
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption', 'active' => '1'])
            ->assertOk()->assertJson(['idle' => 0]);

        $this->travel(15)->minutes();
        $this->get('/__idle-probe/other')->assertOk();
    }

    public function test_the_screens_own_poll_neither_signs_it_out_nor_keeps_other_pages(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/screen')->assertOk();

        $this->travel(2)->hours();
        $this->poll('idle-probe.screen')->assertOk();   // the screen's limit, not 30 minutes
        $this->get('/__idle-probe/other')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_another_pages_poll_keeps_that_page_as_before(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/other')->assertOk();

        $this->travel(20)->minutes();
        $this->poll('idle-probe.other')->assertOk();
        $this->travel(20)->minutes();
        $this->get('/__idle-probe/other')->assertOk();
    }

    public function test_activity_on_another_page_reaches_the_screens_ping(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/screen')->assertOk();

        $this->travel(3)->hours();
        $this->get('/__idle-probe/screen')->assertOk(); // stands in for any page request
        $this->travel(10)->minutes();
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption', 'active' => '0'])
            ->assertOk()->assertJson(['idle' => 10 * 60]);
    }

    /**
     * The screen's clock on the server starts at the page request; the browser's starts when it
     * began loading the page, a moment earlier, and a response to the warning is posted at once.
     * Replays that: the page, 95 idle pings 300 s apart (2 s load offset), then "Stay signed in"
     * 30 s before the browser's 8 hours. The user stays signed in, and is still idle-limited.
     */
    public function test_staying_signed_in_from_the_warning_is_accepted(): void
    {
        $this->signIn();
        $this->freezeSecond();
        $this->get('/__idle-probe/screen')->assertOk();
        $this->travel(2)->seconds();
        for ($k = 1; $k <= 95; $k++) {
            $this->travel(300)->seconds();
            $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption', 'active' => '0'])->assertOk();
        }
        $this->travel(8 * 3600 - 30 - 2 - 95 * 300)->seconds(); // 8 h - 30 s after the page request

        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption', 'active' => '1'])
            ->assertOk()->assertJson(['idle' => 0]);
        $this->assertAuthenticated();

        $this->travel(8 * 60 + 1)->minutes();
        $this->get('/__idle-probe/screen')->assertRedirect(route('login'));
    }

    /**
     * The race behind round-1 F-002: a request of the same browser that loaded the session just
     * before the sign-out (the header poll, another tab) writes it back afterwards, under the old
     * id and still signed in. Replayed at the session store: the old payload is written back after
     * the sign-out, then a request arrives with the old session cookie. It must be refused.
     */
    public function test_a_session_written_back_after_the_sign_out_is_refused(): void
    {
        $this->signInThroughTheSession();
        $this->get('/__idle-probe/other')->assertOk();
        $this->assertAuthenticated();

        $store = app('session')->driver();
        $oldId = $store->getId();
        $loadedByTheLateRequest = $store->getHandler()->read($oldId);
        $this->assertNotSame('', $loadedByTheLateRequest);

        // The browser sends its session cookie with the sign-out (fetch credentials: same-origin);
        // the test client sends cookies on a JSON request only withCredentials().
        $this->withCookie(config('session.cookie'), $oldId)->withCredentials()
            ->postJson(route('idle-timeout.sign-out'), ['screen' => 'student_medical_exemption'])->assertOk();
        $this->assertGuest();
        $this->assertNotSame($oldId, $store->getId()); // invalidate() moved the session to a new id

        $store->getHandler()->write($oldId, $loadedByTheLateRequest); // the late request finishes
        app('auth')->forgetGuards(); // a fresh request: the user comes only from the session

        $this->withCookie(config('session.cookie'), $oldId)
            ->get('/__idle-probe/other')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /** Signed in the way a real request is: the user id in the session, not actingAs(). */
    private function signInThroughTheSession(): void
    {
        $user = User::query()->whereIn('pk', fn ($q) => $q->select('model_id')->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Super Admin'))->first();
        if (! $user) {
            $this->markTestSkipped('No Super Admin user.');
        }
        $this->withSession([app('auth')->guard()->getName() => $user->getAuthIdentifier()]);
    }

    public function test_an_expired_json_request_is_401_with_the_sign_in_address(): void
    {
        $this->signIn();
        $this->get('/__idle-probe/other')->assertOk();

        $this->travel(31)->minutes();
        $this->getJson('/__idle-probe/other')->assertStatus(401)->assertJson(['redirect' => route('login')]);
        $this->assertGuest();
    }

    public function test_keep_alive_refuses_a_screen_without_a_time(): void
    {
        $this->signIn();
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'no_such_screen'])->assertStatus(422);
    }

    public function test_the_medical_exemption_pages_load_the_timer(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('medical_case_master')) {
            $this->markTestSkipped('medical_case_master is missing on this database.');
        }
        $this->signIn();

        foreach (['student.medical.exemption.index', 'student.medical.exemption.create'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('js/idle-timeout.js', false)
                ->assertSee('"screen":"student_medical_exemption"', false)
                ->assertSee('"minutes":480', false);
        }
    }

    public function test_sign_out_ends_the_session_with_a_message(): void
    {
        $this->signIn();

        $this->postJson(route('idle-timeout.sign-out'), ['screen' => 'student_medical_exemption'])
            ->assertOk()->assertJson(['redirect' => route('login')])
            ->assertSessionHas('error', 'You were signed out after 8 hours of inactivity. Please sign in again.');
        $this->assertGuest();
    }
}
