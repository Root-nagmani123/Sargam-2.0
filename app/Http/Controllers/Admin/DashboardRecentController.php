<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Clears the login's own "Recently used" history (user_recent_menus, written by RecordRecentMenu).
 */
class DashboardRecentController extends Controller
{
    public function destroy(): JsonResponse
    {
        DB::table('user_recent_menus')->where('user_id', (int) Auth::id())->delete();
        // Start afresh: the next page under the last menu is written again.
        session()->forget('recent_menu');

        return response()->json(['message' => 'Recently used cleared.']);
    }
}
