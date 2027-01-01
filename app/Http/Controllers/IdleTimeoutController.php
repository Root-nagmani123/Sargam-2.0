<?php

namespace App\Http\Controllers;

use App\Support\IdleTimeout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    /**
     * EnforceIdleLimit has already applied the screen's limit and, when the ping reports
     * activity (active=1), recorded it. Answers how long the user has been idle by the
     * server's clock, which includes requests from every other page of the app.
     */
    public function keepAlive(Request $request): JsonResponse
    {
        // Unknown keys are refused; any signed-in client may still post a known one.
        if (IdleTimeout::minutes((string) $request->input('screen', '')) === null) {
            abort(422);
        }

        $active = $request->session()->get(IdleTimeout::ACTIVE_KEY);

        return response()->json([
            'idle' => is_int($active) ? max(0, now()->getTimestamp() - $active) : 0,
        ]);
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

        IdleTimeout::revoke($request->session()->getId());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->session()->flash('error', $minutes !== null
            ? 'You were signed out after '.IdleTimeout::label($minutes).' of inactivity. Please sign in again.'
            : 'You were signed out after a period of inactivity. Please sign in again.');

        return response()->json(['redirect' => route('login')]);
    }
}
