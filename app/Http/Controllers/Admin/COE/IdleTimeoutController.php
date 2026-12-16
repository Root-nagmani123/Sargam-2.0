<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Support\COE\IdleTimeout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Inactivity screen-out: the page (CoeIdleTimeout) posts here once the user has been idle
 * for the screen's minutes. Signs the user out like Logout and leaves a message for the
 * sign-in page. The timer runs in the browser; this route only ends the session.
 */
class IdleTimeoutController extends Controller
{
    public function signOut(Request $request): JsonResponse
    {
        $screen = (string) $request->input('screen', '');
        $minutes = IdleTimeout::minutes($screen);
        $user = $request->user();

        Log::info('COE idle screen-out', [
            'user_id' => $user?->getAuthIdentifier(),
            'screen' => $minutes !== null ? $screen : null,
            'minutes' => $minutes,
            'ip' => $request->ip(),
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->session()->flash('error', $minutes !== null
            ? 'You were signed out after '.IdleTimeout::label($minutes).' of inactivity. Please sign in again.'
            : 'You were signed out after a period of inactivity. Please sign in again.');

        return response()->json(['redirect' => route('login')]);
    }
}
