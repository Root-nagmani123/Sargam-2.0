<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Gate a route on the same Spatie permission the sidebar already gates its screen on.
 *
 * Deliberately NOT Laravel's `can:` middleware. This application registers no
 * Gate::before, so `can:` has no Super Admin bypass — gating with it denies every
 * user including Super Admin whenever the permission row happens not to exist, which
 * is how 16 routes were taken offline in PR #306. This mirrors EnsureFcRegAdmin
 * instead: Super Admin always passes, everyone else needs the named permission.
 *
 * The permission passed in is the `menus.permission_name` of the screen being
 * protected, so a user who can see a screen in the sidebar can also export it, and
 * the two can never drift apart:
 *
 *     Route::middleware([EnsureMenuPermission::class . ':users'])->group(...);
 *
 * Several may be listed; holding ANY one of them admits the request.
 *
 * Referenced BY CLASS in routes/web.php. A `menu.permission` alias also exists in
 * app/Http/Kernel.php, for convenience only: routes do not depend on it, so losing
 * it in a merge conflict cannot ungate a route (a string middleware name that does
 * not resolve throws rather than gates). Wired on the assign-role routes in routes/web.php (PR #309
 * review F-068 raised it as unwired; F-073 is the escalation those routes had).
 */
class EnsureMenuPermission
{
    /** Listed as a permission: also admit the permission_name of this page's sidebar menu row. */
    public const MENU_TOKEN = '@menu';

    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        // Super Admin is never gated — same rule the sidebar itself applies.
        if (function_exists('isSidebarPrivilegedUser') && isSidebarPrivilegedUser()) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $user) {
            abort(403, 'You do not have access to this resource.');
        }

        // A route wired as 'menu.permission' with no argument is a developer error.
        // Fail CLOSED. An earlier draft let it through as authenticated-only on the
        // grounds that nobody should be locked out by a wiring mistake — but that
        // trades a loud, first-test-run failure for a route that looks gated in the
        // route file and is not, which is the exact defect this middleware exists to
        // remove. Availability does not outrank correctness inside an authorisation
        // gate; Super Admin is already admitted above, so this cannot lock out the
        // person who would need to fix it.
        if (empty($permissions)) {
            abort(403, 'This route is gated by menu.permission but names no permission.');
        }

        // Delegated so `setup_activities.blade.php` can ask the SAME question before
        // drawing the Roles / User Permissions links. When this test lived only here,
        // that view answered it with role names instead and the two disagreed (PR #311
        // review F-017): a populated role was offered a screen that answered 403.
        // The rest of the sidebar decides with menuVisibleToUser() - see hasMenuPermission().
        // '@menu': also the permission the sidebar row for this page carries (menus.route =
        // this path). Menus are managed in the UI, so a row may name a permission other than
        // the one written on the route; the screen a user sees in the sidebar then opens.
        if (in_array(self::MENU_TOKEN, $permissions, true)) {
            $permissions = array_values(array_diff($permissions, [self::MENU_TOKEN]));
            array_push($permissions, ...$this->menuPermissionsFor($request));
        }

        if ($permissions !== [] && hasMenuPermission(...$permissions)) {
            return $next($request);
        }

        // Say in laravel.log what was asked for and what the user holds: a 403 on a screen the
        // sidebar shows is otherwise impossible to diagnose on a server we cannot reach.
        \Illuminate\Support\Facades\Log::warning('menu.permission refused', [
            'path' => $request->path(),
            'user_id' => $user->user_id ?? $user->getKey(),
            'needs_any_of' => $permissions,
            'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames()->all() : [],
        ]);

        abort(403, 'You do not have permission to open this screen.');
    }

    /**
     * permission_name of the active, not deleted menu rows whose route is this request's path.
     * Menus are typed in the UI, so the stored route is compared loosely: with or without
     * leading / trailing slashes, a query string, or a full URL (http://host/admin/coe/...),
     * case-insensitively.
     *
     * @return list<string>
     */
    private function menuPermissionsFor(Request $request): array
    {
        $path = strtolower(trim($request->path(), '/'));
        $normal = static function (?string $route): string {
            $route = trim((string) $route);
            $route = (string) (parse_url($route, PHP_URL_PATH) ?? $route);

            return strtolower(trim($route, '/'));
        };

        return \Illuminate\Support\Facades\DB::table('menus')
            ->where('route', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $path).'%')
            ->where('is_active', 1)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('menus', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->whereNotNull('permission_name')->where('permission_name', '!=', '')
            ->get(['route', 'permission_name'])
            // A sub-folder's install prefix (e.g. /sargam/public/admin/...) ends with the path too.
            ->filter(fn ($m) => ($r = $normal($m->route)) === $path || str_ends_with($r, '/'.$path))
            ->pluck('permission_name')->unique()->values()->all();
    }
}
