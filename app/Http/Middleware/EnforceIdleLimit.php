<?php

namespace App\Http\Middleware;

use App\Support\IdleTimeout;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Per-request inactivity limit for a signed-in user (config/idle_timeout.php).
 *
 * Two times live in the session:
 *  - seen_at:   the last request that counts for SESSION_LIFETIME (every page);
 *  - active_at: the last real user activity (a page request, or a screen's ping that
 *               reports mouse/key activity).
 *
 * A request on a listed screen (its routes, its keep-alive, a poll sent from it) may be up
 * to the screen's minutes after active_at. Any other request may be up to SESSION_LIFETIME
 * after seen_at. A screen's idle pings and polls move neither time, so they cannot keep
 * the other pages signed in: those still end SESSION_LIFETIME after the user's last real
 * request there.
 */
class EnforceIdleLimit
{
    public function handle(Request $request, Closure $next)
    {
        if (! Auth::check()) {
            return $next($request);
        }

        // A session id already ended by an idle sign-out, written back by a request that was
        // still running at the time (IdleTimeout::revoke): end it again.
        if (IdleTimeout::isRevoked($request->session()->getId())) {
            return $this->signOut($request, null, null);
        }

        $name = optional($request->route())->getName();
        if ($name === IdleTimeout::SIGN_OUT_ROUTE) {
            return $next($request); // ends the session itself, with its own message
        }

        $session = $request->session();
        $now = now()->getTimestamp();
        $seen = $session->get(IdleTimeout::SEEN_KEY);
        $active = $session->get(IdleTimeout::ACTIVE_KEY);
        $screen = IdleTimeout::screenForRequest($request);

        if ($screen !== null) {
            $minutes = IdleTimeout::minutes($screen);
            if (is_int($active) && $now - $active > (int) round($minutes * 60)) {
                return $this->signOut($request, $screen, $minutes);
            }
        } elseif (is_int($seen) && $now - $seen > IdleTimeout::sessionLimitSeconds()) {
            return $this->signOut($request, null, null);
        }

        $isKeepAlive = $name === IdleTimeout::KEEP_ALIVE_ROUTE;
        $isBackground = IdleTimeout::isBackground($name);

        if ($isKeepAlive) {
            $counts = $request->boolean('active');
        } elseif ($isBackground) {
            // Another page's poll keeps that page signed in, as it always has; a screen's
            // own poll is not the user and keeps nothing.
            if ($screen === null) {
                $session->put(IdleTimeout::SEEN_KEY, $now);
            }
            $counts = false;
        } else {
            $counts = true;
        }

        if ($counts) {
            $session->put(IdleTimeout::SEEN_KEY, $now);
            $session->put(IdleTimeout::ACTIVE_KEY, $now);
        } else {
            // First request of a session that predates this middleware (or just signed in).
            if (! is_int($session->get(IdleTimeout::SEEN_KEY))) {
                $session->put(IdleTimeout::SEEN_KEY, $now);
            }
            if (! is_int($active)) {
                $session->put(IdleTimeout::ACTIVE_KEY, $now);
            }
        }

        return $next($request);
    }

    private function signOut(Request $request, ?string $screen, ?float $minutes)
    {
        Log::info('Idle limit sign-out', [
            'user_id' => Auth::id(),
            'screen' => $screen,
            'route' => optional($request->route())->getName(),
        ]);

        IdleTimeout::revoke($request->session()->getId());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = $minutes !== null
            ? 'You were signed out after '.IdleTimeout::label($minutes).' of inactivity. Please sign in again.'
            : 'You were signed out after a period of inactivity. Please sign in again.';

        if ($request->expectsJson()) {
            $request->session()->flash('error', $message);

            return response()->json(['message' => $message, 'redirect' => route('login')], 401);
        }

        return redirect()->route('login')->with('error', $message);
    }
}
