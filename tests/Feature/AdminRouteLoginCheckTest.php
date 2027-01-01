<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRoleAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Who may open the admin screens. Changes made here are rolled back. */
class AdminRouteLoginCheckTest extends TestCase
{
    use DatabaseTransactions;

    /** permission => [URI pattern of its routes, how many there are at least, a page that opens for a holder] */
    private const SCREENS = [
        'landing_page_admin' => ['#^registration/frontpage$#', 2, '/registration/frontpage'],
        'path_page_admin' => ['#^(admin/path-page|fc/faqs/\{id\})$#', 3, '/admin/path-page'],
        'exemption_categories_master' => ['#^admin/(exemption-category$|exemption/)#', 6, '/admin/exemption-category'],
        'memo_notice_template' => ['#^admin/memo-notice(/|$)#', 9, '/admin/memo-notice'],
        'peer_evaluation_admin' => ['#^(admin/peer-evaluation$|admin/peer/|peer/group/|peer/download-template$)#', 20, '/peer/download-template'],
    ];

    /** Any signed-in account may use these. */
    private const LOGIN_ONLY = '#^(forms/inactive$|admin/fc/joining-documents/|peer-evaluation(/|$))#';

    /** @dataProvider screens */
    public function test_a_screen_opens_only_for_holders_of_its_permission(string $permission, string $pattern, int $atLeast, string $page): void
    {
        $requests = $this->requests($pattern, $atLeast);

        foreach ($requests as [$method, $uri]) {
            $this->assertGuestSentToLogin($method, $uri);
        }

        $this->signIn('dashboard');
        foreach ($requests as [$method, $uri]) {
            $this->assertSame(403, $this->call($method, $uri)->status(), "$method $uri");
        }

        $this->signIn($permission);
        $this->get($page)->assertOk();
    }

    public function screens(): array
    {
        return array_map(fn ($permission, $screen) => [$permission, ...$screen], array_keys(self::SCREENS), self::SCREENS);
    }

    public function test_the_signed_in_pages_send_a_guest_to_login(): void
    {
        foreach ($this->requests(self::LOGIN_ONLY, 5) as [$method, $uri]) {
            $this->assertGuestSentToLogin($method, $uri);
        }

        $this->signIn('dashboard');
        $this->get('/forms/inactive')->assertOk();
    }

    public function test_logs_and_cache_clearing_are_for_super_admin(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => preg_match('#^(view-logs|clear-cache|log-viewer)(/|$)#', $route->uri()));
        $this->assertGreaterThanOrEqual(9, $routes->count());
        // Read, not called: an ungated clear-cache would wipe the caches of whoever runs this
        foreach ($routes as $route) {
            foreach (['web', 'auth', EnsureRoleAdmin::class] as $middleware) {
                $this->assertContains($middleware, $route->gatherMiddleware(), $route->uri());
            }
        }

        $this->assertGuestSentToLogin('GET', '/view-logs');
        $this->assertGuestSentToLogin('GET', '/log-viewer');
        $this->signIn('dashboard');
        $this->get('/view-logs')->assertForbidden();
        $this->get('/log-viewer/logs')->assertForbidden();

        $admin = $this->staff();
        $admin->assignRole(Role::where('name', 'Super Admin')->where('guard_name', 'web')->firstOrFail());
        $this->actingAs($admin->fresh())->withSession(['user_roles' => ['Super Admin']]);
        $this->get('/view-logs?date=1990-01-01')->assertOk();
        $this->get('/log-viewer/logs')->assertOk();
    }

    public function test_the_public_fc_pages_stay_open_to_guests(): void
    {
        foreach (['/registration/foundation-course', '/fc/login', '/fc/forgot-password', '/registration/fc-auth', '/fc/all-faqs'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    /** Read from the router, so a route added to a screen later is checked too. */
    private function requests(string $pattern, int $atLeast): array
    {
        $requests = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => preg_match($pattern, $route->uri()))
            ->map(fn ($route) => [$route->methods()[0], '/'.preg_replace('/\{\w+\}/', '0', $route->uri())])->values()->all();
        $this->assertGreaterThanOrEqual($atLeast, count($requests));

        return $requests;
    }

    private function assertGuestSentToLogin(string $method, string $uri): void
    {
        $response = $this->call($method, $uri);
        $this->assertTrue($response->isRedirect(route('login')), "$method $uri answered {$response->status()} to a guest");
    }

    private function signIn(string $permission): void
    {
        $role = Role::create(['name' => 'zz-gate-'.uniqid(), 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $user = $this->staff();
        $user->syncRoles([$role]);
        $this->actingAs($user->fresh())->withSession(['user_roles' => []]);
    }

    private function staff(): User
    {
        return User::where('user_category', 'E')
            ->whereNotIn('pk', DB::table('model_has_roles')->select('model_id'))->orderBy('pk')->firstOrFail();
    }
}
