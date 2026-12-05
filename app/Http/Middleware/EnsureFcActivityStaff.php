<?php

namespace App\Http\Middleware;

use App\Services\FC\FcPostArrivalAccessService;
use Closure;
use Illuminate\Http\Request;

/**
 * FC post-arrival activity screens: the screen's menu permission, or an explicit placement in
 * FC activities (fc_staff_activity_access row / fc_activity_department_user assignment).
 * Closes the service's "no row = full admin" default, which admitted every login, trainees included.
 *
 * Usage: ->middleware('fc.activity.staff:activities') or 'fc.activity.staff:department_setup,activity_master'
 */
class EnsureFcActivityStaff
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        if (hasMenuPermission(...$permissions) || app(FcPostArrivalAccessService::class)->hasExplicitActivityAccess()) {
            return $next($request);
        }

        abort(403, 'You do not have access to FC activities.');
    }
}
