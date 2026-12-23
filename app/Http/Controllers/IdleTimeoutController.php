<?php

namespace App\Http\Controllers;

use App\Support\IdleTimeout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Screen inactivity time (public/js/idle-timeout.js). The timer runs in the browser:
 *  - keepAlive: pinged while the screen is open and not idle past its minutes, so the
 *    session's own idle limit (SESSION_LIFETIME) does not end it first;
 *  - signOut: posted once the user has been idle for the screen's minutes.
 */
class IdleTimeoutController extends Controller
{
    public function keepAlive(Request $request): Response
    {
        // The request itself renews the session; refuse a screen that has no inactivity time,
        // so the ping cannot keep a session open from anywhere else.
        if (IdleTimeout::minutes((string) $request->input('screen', '')) === null) {
            abort(422);
        }

        return response()->noContent();
    }

    public function signOut(Request $request): JsonResponse
    {
        $screen = (string) $request->input('screen', '');
        $minutes = IdleTimeout::minutes($screen);
        $user = $request->user();

        Log::info('Idle screen sign-out', [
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
