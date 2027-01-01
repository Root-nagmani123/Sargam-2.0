<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\SargamApp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Android app's long sign-in (App\Support\SargamApp).
 *
 * App logins are "remembered" (LoginController): when the 30-minute session ends,
 * Laravel signs the user back in from the remember cookie on a fresh session. That
 * session lacks what LoginController::authenticate() puts in at login, so here:
 *   - an employee made inactive since is signed out, as login would refuse them;
 *   - user_roles (incl. the OT pseudo-role Student-OT, read by hasRole()) is rebuilt.
 * Closed accounts are already signed out by LogoutClosedAccount, which runs first.
 *
 * On app requests the remember cookie is renewed, so the sign-in ends after
 * SargamApp::REMEMBER_MINUTES without use rather than at a fixed date.
 */
class AppRememberedLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard();

        if ($guard->check() && $guard->viaRemember() && ! $request->session()->has('user_roles')) {
            /** @var User $user */
            $user = $guard->user();

            // Only the app is remembered: a remember cookie copied into a browser would
            // otherwise start a fresh session that BindSessionToUserAgent binds to that
            // browser. Same bar as that check: a copied User-Agent still passes.
            $notApp = ! SargamApp::isApp($request);

            if ($notApp || $user->isInactiveEmployee()) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $message = $notApp
                    ? 'Your session could not be verified on this device. Please sign in again.'
                    : 'Your account is inactive. Please contact the administrator.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 401)
                    : redirect('/')->with('error', $message);
            }

            $request->session()->put('user_roles', $user->sessionRoles());
        }

        $response = $next($request);

        if (SargamApp::isApp($request)) {
            $this->renewRememberCookie($request, $guard->getRecallerName());
        }

        return $response;
    }

    private function renewRememberCookie(Request $request, string $name): void
    {
        // Just signed in (or out) on this request: the guard has queued the cookie.
        $queued = Cookie::queued($name);
        if ($queued) {
            if ($queued->getExpiresTime() > time()) { // not the logout's "forget"
                Cookie::queue(Cookie::make($name, $queued->getValue(), SargamApp::REMEMBER_MINUTES));
            }

            return;
        }

        $value = $request->cookies->get($name);
        if (is_string($value) && $value !== '' && Auth::check()) {
            Cookie::queue(Cookie::make($name, $value, SargamApp::REMEMBER_MINUTES));
        }
    }
}
