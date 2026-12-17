<?php

namespace Tests\Feature;

use Adldap\Laravel\Facades\Adldap;
use App\Models\Notification;
use App\Models\User;
use App\Support\DeviceSessionGuard;
use App\Support\SargamApp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * The Android app (docs/mobile-app.md): its own login page and shell, the data the shell
 * reads, and the remembered app sign-in (App\Http\Middleware\AppRememberedLogin).
 */
class MobileAppTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const APP_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP2A; wv) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36 SargamApp';

    private function anyUser(array $where = []): User
    {
        $user = User::query()->where($where)->orderBy('pk')->first();
        if (! $user) {
            $this->markTestSkipped('no matching user rows');
        }

        return $user;
    }

    private function asApp(): static
    {
        return $this->withHeader('User-Agent', self::APP_UA);
    }

    /** A remember cookie value for a device that signed in $minutesAgo minutes ago (DeviceSessionGuard). */
    private function rememberCookie(User $user, int $minutesAgo = 0): string
    {
        $token = Str::random(60);
        DB::table(DeviceSessionGuard::TABLE)->insert([
            'token' => DeviceSessionGuard::hashToken($token),
            'user_id' => $user->pk,
            'created_at' => now()->subMinutes($minutesAgo),
            'last_used_at' => now()->subMinutes($minutesAgo),
        ]);

        return $user->pk . '|' . $token . '|' . $user->getAuthPassword();
    }

    public function test_the_app_marker_is_read_from_the_user_agent(): void
    {
        $this->assertTrue(SargamApp::isApp(request()->duplicate(server: ['HTTP_USER_AGENT' => self::APP_UA])));
        $this->assertFalse(SargamApp::isApp(request()->duplicate(server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14; wv) Chrome/140']))); // the old WebView app
    }

    public function test_a_guest_opening_the_shell_is_sent_to_the_app_login(): void
    {
        $this->get('/app')->assertRedirect(route('app.login'));
        $this->getJson(route('app.api.modules'))->assertUnauthorized();
    }

    public function test_the_web_login_page_sends_the_app_to_its_own_login(): void
    {
        $this->asApp()->get('/')->assertRedirect(route('app.login'));
    }

    // A separate test: one session with two User-Agents is what BindSessionToUserAgent refuses.
    public function test_the_web_login_page_is_unchanged_for_browsers(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')->get('/')->assertOk()->assertViewIs('auth.login');
    }

    public function test_the_app_login_page_posts_to_the_web_sign_in_and_returns_to_home(): void
    {
        $this->asApp()->get(route('app.login'))
            ->assertOk()
            ->assertSee('action="' . route('post_login') . '"', false)
            ->assertSessionHas('url.intended', route('admin.dashboard'));
    }

    public function test_a_signed_in_user_opening_the_app_login_goes_home(): void
    {
        $this->actingAs($this->anyUser())->get(route('app.login'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_the_shell_and_its_data_answer_a_signed_in_user(): void
    {
        $user = $this->anyUser();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        $this->asApp()->get(route('app.home'))->assertOk()->assertSee('app-tabbar', false)
            // Home is the web dashboard: the shell sends an address without a tab there.
            ->assertSee(json_encode(route('admin.dashboard')), false);
        $this->getJson(route('app.api.modules'))->assertOk()->assertJsonStructure(['modules']);
        $this->getJson(route('app.api.notifications'))->assertOk()->assertJsonStructure(['unread', 'items']);
    }

    public function test_the_app_can_renew_a_pages_csrf_token(): void
    {
        // A page kept open while its session was replaced asks for the current token (app-native.js).
        $response = $this->asApp()->getJson(route('app.api.csrf'))->assertOk();

        $this->assertSame(session()->token(), $response->json('token'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'), 'no CORS: other sites cannot read it');
    }

    public function test_standalone_pages_get_the_app_bars_in_the_app_only(): void
    {
        $user = $this->anyUser(['user_category' => 'S']);
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        // FC layout and the joining documents page: no admin layout, so they add the bars themselves.
        foreach (['/registration/foundation-course', '/admin/fc/joining-documents/30'] as $url) {
            $app = $this->asApp()->get($url);
            if ($app->status() !== 200) {
                $this->markTestSkipped("$url answers {$app->status()} for this login");
            }
            $app->assertSee('class="app-topbar', false)->assertSee('app-tabbar', false)->assertSee('app-standalone', false);
        }

        // A browser keeps the web page as it was (its own session: the first is bound to the app).
        Auth::forgetGuards();
        $this->flushSession();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()])
            ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')
            ->get('/registration/foundation-course')->assertOk()
            ->assertDontSee('class="app-topbar', false)->assertDontSee('app-standalone', false);
    }

    public function test_the_hidden_web_sidebar_is_not_fetched_in_the_app_only(): void
    {
        $user = $this->anyUser();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        $this->asApp()->get(route('admin.dashboard'))->assertOk()->assertSee('var sidebarHiddenInApp = true;', false);

        // A browser has its own session (the first one is bound to the app's User-Agent).
        Auth::forgetGuards();
        $this->flushSession();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()])
            ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')
            ->get(route('admin.dashboard'))->assertOk()->assertSee('var sidebarHiddenInApp = false;', false);
    }

    public function test_notifications_are_only_the_users_own(): void
    {
        $user = $this->anyUser([['user_id', '!=', null]]);
        $mine = Notification::create(['receiver_user_id' => $user->user_id, 'title' => 'mine-' . Str::random(6), 'message' => 'x', 'type' => 'test', 'module_name' => 'Test', 'is_read' => 0, 'created_at' => now()]);
        $theirs = Notification::create(['receiver_user_id' => ((int) $user->user_id) + 987654, 'title' => 'theirs-' . Str::random(6), 'message' => 'x', 'type' => 'test', 'module_name' => 'Test', 'is_read' => 0, 'created_at' => now()]);

        $ids = collect($this->actingAs($user)->getJson(route('app.api.notifications'))->assertOk()->json('items'))->pluck('id');

        $this->assertContains($mine->pk, $ids);
        $this->assertNotContains($theirs->pk, $ids);
    }

    public function test_the_legacy_mark_read_endpoint_leaves_other_users_notifications_alone(): void
    {
        $user = $this->anyUser([['user_id', '!=', null]]);
        $theirs = Notification::create(['receiver_user_id' => ((int) $user->user_id) + 987654, 'title' => 'theirs', 'message' => 'x', 'type' => 'test', 'module_name' => 'Test', 'is_read' => 0, 'created_at' => now()]);

        $this->actingAs($user)->postJson(route('admin.notifications.mark-read', $theirs->pk))->assertJson(['success' => false]);
        $this->assertFalse((bool) $theirs->fresh()->is_read);
    }

    public function test_a_remembered_app_sign_in_restores_the_session_roles_and_renews_the_cookie(): void
    {
        $user = $this->anyUser();
        $recaller = Auth::guard()->getRecallerName();

        // A new app session (the 30-minute one ended): only the remember cookie is left.
        $response = $this->asApp()
            ->withCookie($recaller, $this->rememberCookie($user))
            ->get(route('app.home'));

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->sessionRoles(), session('user_roles'));

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $recaller);
        $this->assertNotNull($cookie, 'the remember cookie is renewed');
        $this->assertEqualsWithDelta(time() + SargamApp::REMEMBER_MINUTES * 60, $cookie->getExpiresTime(), 120);
    }

    public function test_signing_out_elsewhere_leaves_the_apps_remembered_sign_in(): void
    {
        $user = $this->anyUser();
        $recaller = Auth::guard()->getRecallerName();
        $app = $this->rememberCookie($user);
        $otherPhone = $this->rememberCookie($user);

        // A web sign-out, then a sign-out on another phone.
        $this->actingAs($user)->get(route('get.logout'));
        Auth::forgetGuards();
        $this->flushSession();
        $this->asApp()->withCookie($recaller, $otherPhone)->get(route('get.logout'));
        Auth::forgetGuards();
        $this->flushSession();

        $this->asApp()->withCookie($recaller, $otherPhone)->get(route('app.home'))->assertRedirect();
        $this->assertGuest();
        Auth::forgetGuards();
        $this->flushSession();

        $this->asApp()->withCookie($recaller, $app)->get(route('app.home'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    /** A student login whose password is $password (students check jbp_password, not LDAP). */
    private function studentWithPassword(string $password): User
    {
        $user = $this->anyUser(['user_category' => 'S']);
        DB::table('user_credentials')->where('pk', $user->pk)
            ->update(['jbp_password' => bcrypt($password), 'failed_login_attempts' => 0, 'locked_until' => null]);

        return $user;
    }

    public function test_an_app_sign_in_issues_one_hashed_token_and_its_sign_out_revokes_only_that_one(): void
    {
        $user = $this->studentWithPassword('App-sign-in-1!');
        $recaller = Auth::guard()->getRecallerName();
        $otherPhone = $this->rememberCookie($user);
        $before = DB::table(DeviceSessionGuard::TABLE)->where('user_id', $user->pk)->count();

        $response = $this->asApp()->post(route('post_login'), ['username' => $user->user_name, 'password' => 'App-sign-in-1!']);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $cookie = $response->getCookie($recaller);
        $this->assertNotNull($cookie, 'the app sign-in is remembered');
        $this->assertEqualsWithDelta(time() + SargamApp::REMEMBER_MINUTES * 60, $cookie->getExpiresTime(), 120);
        [, $token] = explode('|', $cookie->getValue(), 3);
        $this->assertTrue(DB::table(DeviceSessionGuard::TABLE)->where('token', DeviceSessionGuard::hashToken($token))->exists(), 'stored hashed');
        $this->assertFalse(DB::table(DeviceSessionGuard::TABLE)->where('token', $token)->exists(), 'never stored in plain text');
        $this->assertSame($before + 1, DB::table(DeviceSessionGuard::TABLE)->where('user_id', $user->pk)->count());

        // The 30-minute session ended: the cookie alone signs the app back in.
        Auth::forgetGuards();
        $this->flushSession();
        $this->asApp()->withCookie($recaller, $cookie->getValue())->get(route('app.home'))->assertOk();
        $this->assertAuthenticatedAs($user);

        $this->get(route('get.logout'));
        $this->assertFalse(DB::table(DeviceSessionGuard::TABLE)->where('token', DeviceSessionGuard::hashToken($token))->exists(), 'its own token is deleted');
        $this->assertSame($before, DB::table(DeviceSessionGuard::TABLE)->where('user_id', $user->pk)->count(), 'the other phone keeps its token');
        $this->assertNotEmpty($otherPhone);
    }

    public function test_changing_the_password_signs_the_other_phones_out_and_keeps_this_one(): void
    {
        $user = $this->anyUser(['user_category' => 'E']);
        $recaller = Auth::guard()->getRecallerName();
        $thisPhone = $this->rememberCookie($user);
        $otherPhone = $this->rememberCookie($user);

        // The password lives in LDAP: the directory accepts the old one and takes the new one.
        $ldapUser = \Mockery::mock();
        $ldapUser->shouldReceive('changePassword')->once()->with('Old-Pass-123!', 'New-Pass-123!')->andReturn(true);
        Adldap::shouldReceive('auth->attempt')->andReturn(true);
        Adldap::shouldReceive('search->users->find')->andReturn($ldapUser);

        $this->asApp()->withCookie($recaller, $thisPhone)
            ->post(route('admin.password.submit_change_password'), [
                'current_password' => 'Old-Pass-123!',
                'new_password' => 'New-Pass-123!',
                'new_password_confirmation' => 'New-Pass-123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('New-Pass-123!', (string) DB::table('user_credentials')->where('pk', $user->pk)->value('jbp_password')));

        Auth::forgetGuards();
        $this->flushSession();
        $this->asApp()->withCookie($recaller, $otherPhone)->get(route('app.home'))->assertRedirect();
        $this->assertGuest();

        Auth::forgetGuards();
        $this->flushSession();
        $this->asApp()->withCookie($recaller, $thisPhone)->get(route('app.home'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_changing_the_password_signs_the_other_browsers_out_and_keeps_this_one(): void
    {
        $user = $this->studentWithPassword('Old-Pass-123!');
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140');
        $signIn = fn () => $this->post(route('post_login'), ['username' => $user->user_name, 'password' => 'Old-Pass-123!'])->assertRedirect();

        // Another browser signs in first (its session is stamped on that request).
        $signIn();
        $this->assertAuthenticatedAs($user);
        $otherBrowser = session()->all();

        // This browser signs in and changes the password.
        Auth::forgetGuards();
        $this->flushSession();
        $signIn();
        $ldapUser = \Mockery::mock();
        $ldapUser->shouldReceive('changePassword')->once()->with('Old-Pass-123!', 'New-Pass-123!')->andReturn(true);
        Adldap::shouldReceive('auth->attempt')->andReturn(true);
        Adldap::shouldReceive('search->users->find')->andReturn($ldapUser);
        $this->post(route('admin.password.submit_change_password'), [
            'current_password' => 'Old-Pass-123!',
            'new_password' => 'New-Pass-123!',
            'new_password_confirmation' => 'New-Pass-123!',
        ])->assertSessionHas('success');

        Auth::forgetGuards();
        $this->get(route('admin.password.change_password'))->assertOk();
        $this->assertAuthenticatedAs($user);

        Auth::forgetGuards();
        $this->flushSession();
        $this->withSession($otherBrowser)->get(route('admin.password.change_password'))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Your password was changed. Please sign in again.');
        $this->assertGuest();
    }

    public function test_a_password_the_directory_refuses_changes_nothing(): void
    {
        $user = $this->studentWithPassword('Old-Pass-123!');
        $before = DB::table('user_credentials')->where('pk', $user->pk)->value('jbp_password');
        $recaller = Auth::guard()->getRecallerName();
        $otherPhone = $this->rememberCookie($user);

        $ldapUser = \Mockery::mock();
        $ldapUser->shouldReceive('changePassword')->once()->andThrow(new \Adldap\Models\UserPasswordPolicyException('Error: 0000052D. Your new password does not match the password policy.'));
        Adldap::shouldReceive('auth->attempt')->andReturn(true);
        Adldap::shouldReceive('search->users->find')->andReturn($ldapUser);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')
            ->post(route('post_login'), ['username' => $user->user_name, 'password' => 'Old-Pass-123!'])->assertRedirect();
        $this->post(route('admin.password.submit_change_password'), [
            'current_password' => 'Old-Pass-123!',
            'new_password' => 'New-Pass-123!',
            'new_password_confirmation' => 'New-Pass-123!',
        ])->assertSessionHasErrors('ldap_error');

        $this->assertSame($before, DB::table('user_credentials')->where('pk', $user->pk)->value('jbp_password'));
        Auth::forgetGuards();
        $this->flushSession();
        $this->asApp()->withCookie($recaller, $otherPhone)->get(route('app.home'))->assertOk();
    }

    public function test_a_browser_sign_in_is_not_remembered(): void
    {
        $user = $this->studentWithPassword('Web-sign-in-1!');
        $before = DB::table(DeviceSessionGuard::TABLE)->where('user_id', $user->pk)->count();

        $response = $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')
            ->post(route('post_login'), ['username' => $user->user_name, 'password' => 'Web-sign-in-1!']);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($response->getCookie(Auth::guard()->getRecallerName()), 'no remember cookie');
        $this->assertSame($before, DB::table(DeviceSessionGuard::TABLE)->where('user_id', $user->pk)->count(), 'no token row');
    }

    public function test_a_remember_token_unused_for_longer_than_the_app_sign_in_signs_nobody_in(): void
    {
        $user = $this->anyUser();

        $this->asApp()
            ->withCookie(Auth::guard()->getRecallerName(), $this->rememberCookie($user, SargamApp::REMEMBER_MINUTES + 1))
            ->get(route('app.home'))
            ->assertRedirect();
        $this->assertGuest();
    }

    public function test_a_webview_update_keeps_the_app_signed_in(): void
    {
        $user = $this->anyUser();
        $this->asApp()->withCookie(Auth::guard()->getRecallerName(), $this->rememberCookie($user))
            ->get(route('app.home'))->assertOk();
        Auth::forgetGuards();

        // Same session and cookie, but Chrome in the WebView moved on a version.
        $this->withHeader('User-Agent', str_replace('Chrome/140.0', 'Chrome/141.0', self::APP_UA))
            ->get(route('app.home'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_remember_cookie_replayed_from_a_browser_signs_nobody_in(): void
    {
        $user = $this->anyUser();

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0 Safari/537.36')
            ->withCookie(Auth::guard()->getRecallerName(), $this->rememberCookie($user))
            ->get(route('admin.dashboard'))
            ->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_a_user_with_no_role_gets_no_modules(): void
    {
        $user = User::query()->whereDoesntHave('roles')->orderBy('pk')->first();
        if (! $user) {
            $this->markTestSkipped('no user without a role');
        }

        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()])
            ->getJson(route('app.api.modules'))->assertOk()->assertExactJson(['modules' => []]);
    }

    public function test_a_remembered_sign_in_of_an_inactive_employee_is_ended(): void
    {
        $user = User::query()->where('user_category', 'E')
            ->whereIn('user_id', \DB::table('employee_master')->where('status', 2)->select('pk'))
            ->first();
        if (! $user) {
            $this->markTestSkipped('no inactive employee login');
        }

        $this->asApp()
            ->withCookie(Auth::guard()->getRecallerName(), $this->rememberCookie($user))
            ->get(route('app.home'))
            ->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_existing_pages_get_the_app_bars_and_page_layer_only_in_the_app(): void
    {
        $user = $this->anyUser();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        $this->asApp()->get(route('admin.password.change_password'))
            ->assertOk()
            ->assertSee('app-topbar', false)
            ->assertSee('app-tabbar', false)
            ->assertSee('css/app-pages.css', false)
            ->assertSee("window.DS_STACK_SELECTOR", false);
    }

    public function test_the_dashboard_is_the_apps_home_with_its_panels(): void
    {
        $user = $this->anyUser();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        $html = $this->asApp()->get(route('admin.dashboard'))->assertOk()->getContent();

        // The app's home bar (logo and search, no Back) and Home lit in the bottom bar.
        $this->assertStringContainsString('app-topbar__brand', $html);
        $this->assertStringContainsString('id="searchBtn"', $html);
        $this->assertStringNotContainsString('data-app-back aria-label="Back"', $html);
        $this->assertMatchesRegularExpression('/data-tab="home"[^>]*aria-current="page"/', $html);
        // The web dashboard's own content, not a copy: the card grid and its figures endpoint.
        $this->assertStringContainsString('id="dashboard-card-grid"', $html);
        $this->assertStringContainsString('id="appExitSheet"', $html);
    }

    public function test_browsers_get_the_dashboard_without_the_app_home(): void
    {
        $user = $this->anyUser();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('appExitSheet', false)
            ->assertDontSee('app-topbar', false);
    }

    public function test_browsers_get_existing_pages_without_the_app_layer(): void
    {
        $user = $this->anyUser();
        $this->actingAs($user)->withSession(['user_roles' => $user->sessionRoles()]);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/140 Mobile Safari/537.36')
            ->get(route('admin.password.change_password'))
            ->assertOk()
            ->assertDontSee('app-topbar', false)
            ->assertDontSee('css/app-pages.css', false);
    }

    public function test_error_pages_get_the_app_bars_only_in_the_app(): void
    {
        $this->asApp()->get('/__no-such-page-' . Str::random(8))
            ->assertNotFound()
            ->assertSee('app-topbar', false)
            ->assertSee('Page Not Found', false);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140')
            ->get('/__no-such-page-' . Str::random(8))
            ->assertNotFound()
            ->assertDontSee('app-topbar', false);
    }
}
