<?php

namespace App\Http\Middleware;

use App\Services\SidebarMenu\SidebarNavResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers which sidebar menu a login's page view belongs to, for the dashboard's "Recently used"
 * strip. The menu is the one the header already resolved for the page (SidebarNavResolver, memoised
 * per request), so a page reached by URL, bookmark or an Edit / Create link under a menu counts too.
 *
 * Only full pages count: a signed-in GET that rendered HTML with 200, not AJAX, JSON, the dashboard
 * itself or its embedded preview (?embed=1). Staying inside one menu writes once per few minutes,
 * not on every page. A failure here is logged and never breaks the page.
 */
class RecordRecentMenu
{
    /** Most rows kept per login; the dashboard shows the newest few. */
    public const KEEP = 20;

    /** Within this many seconds, more pages under the same menu are not written again. */
    private const REPEAT_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->counts($request, $response)) {
            try {
                $this->record($request);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $response;
    }

    private function counts(Request $request, Response $response): bool
    {
        return $request->isMethod('GET')
            && $request->user() !== null
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->ajax()
            && ! $request->expectsJson()
            && ! $request->has('embed')
            && ! $request->routeIs('admin.dashboard', 'admin.dashboard.*');
    }

    private function record(Request $request): void
    {
        $menuId = (int) (app(SidebarNavResolver::class)->resolve()['menu_id'] ?? 0);
        if ($menuId <= 0) {
            return;
        }

        // Session is still open here: this runs inside StartSession, before it saves.
        $last = $request->session()->get('recent_menu');
        if (is_array($last) && ($last['id'] ?? null) === $menuId && time() - (int) ($last['at'] ?? 0) < self::REPEAT_SECONDS) {
            return;
        }
        $request->session()->put('recent_menu', ['id' => $menuId, 'at' => time()]);

        $userId = (int) $request->user()->getAuthIdentifier();
        DB::table('user_recent_menus')->upsert(
            // With milliseconds (the column keeps them; a bare Carbon would be cut to seconds).
            ['user_id' => $userId, 'menu_id' => $menuId, 'used_at' => now()->format('Y-m-d H:i:s.v')],
            ['user_id', 'menu_id'],
            ['used_at']
        );

        $keep = DB::table('user_recent_menus')->where('user_id', $userId)
            ->orderByDesc('used_at')->orderByDesc('id')->limit(self::KEEP)->pluck('id');
        if ($keep->count() === self::KEEP) {
            DB::table('user_recent_menus')->where('user_id', $userId)->whereNotIn('id', $keep)->delete();
        }
    }
}
