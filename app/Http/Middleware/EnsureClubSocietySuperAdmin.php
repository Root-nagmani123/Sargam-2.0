<?php

namespace App\Http\Middleware;

use App\Support\LogSafe;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Club/ Society Election actions that only the Super Admin may take: Election
 * Rules, draws, publishing, editing office bearers, corrigenda and copying to the
 * next course.
 *
 * BRD BR-01: "Permissions are enforced on the server, not only by hiding buttons.
 * A user without the Super Admin role who calls an edit or copy endpoint must
 * receive an authorisation error, and the attempt must be logged."
 *
 * Stacked after EnsureMenuPermission on the write routes. The menu permission lets
 * other roles OPEN a screen read-only; it never lets them write, so holding it is
 * not enough here. Super Admin is decided by isSidebarPrivilegedUser(), the same
 * test the sidebar and EnsureMenuPermission use.
 */
class EnsureClubSocietySuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (function_exists('isSidebarPrivilegedUser') && isSidebarPrivilegedUser()) {
            return $next($request);
        }

        Log::warning('club_society.denied', LogSafe::context([
            'actor'  => Auth::id(),
            'ip'     => $request->ip(),
            'method' => $request->method(),
            'route'  => optional($request->route())->getName(),
        ]));

        abort(403, 'Only the Super Admin can make this change.');
    }
}
