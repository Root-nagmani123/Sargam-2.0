<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Gyan\GyanActivationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin view of Gyan activations (ldap_user_sync). Never shows passwords.
 */
class GyanActivationReportController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(hasRole('Super Admin'), 403);

            return $next($request);
        });
    }

    public function index(GyanActivationService $service)
    {
        $rows = collect();
        $counts = [];

        if (Schema::hasTable('ldap_user_sync')) {
            $rows = DB::table('ldap_user_sync')
                ->select(['user_name', 'status', 'ldap_dn', 'object_guid', 'error_code', 'error_category',
                    'error_message', 'attempts', 'last_attempt_at', 'activated_at',
                    DB::raw('password_enc IS NOT NULL AS password_stored')])
                ->orderByDesc('updated_at')
                ->limit(1000)
                ->get();
            $counts = DB::table('ldap_user_sync')->select('status', DB::raw('COUNT(*) AS n'))
                ->groupBy('status')->pluck('n', 'status')->all();
        }

        return view('admin.gyan.activations', [
            'rows' => $rows,
            'counts' => $counts,
            'enabled' => (bool) config('gyan.enabled'),
            'problems' => $service->configurationProblems(),
            'tableMissing' => ! Schema::hasTable('ldap_user_sync'),
        ]);
    }
}
