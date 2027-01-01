<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The Sargam Android app (mobile/, docs/mobile-app.md).
 *
 * The app is a Capacitor WebView that loads /app from this server and appends
 * "SargamApp" to its User-Agent (mobile/capacitor.config.js). Requests carrying it
 * get the mobile shell, app chrome on existing pages, and a remembered sign-in.
 *
 * The marker only changes presentation and how long the user's own sign-in lasts;
 * a browser that sends it gains nothing it could not have by signing in itself.
 * It never grants access: every route keeps its own auth and permission checks.
 */
final class SargamApp
{
    public const USER_AGENT_MARKER = 'SargamApp';

    /** How long an idle app sign-in lasts; every app request renews it. Web sessions keep config('session.lifetime'). */
    public const REMEMBER_MINUTES = 7 * 24 * 60;

    public static function isApp(?Request $request = null): bool
    {
        $request ??= request();

        return str_contains((string) $request->userAgent(), self::USER_AGENT_MARKER);
    }
}
