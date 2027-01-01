<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Screen inactivity time (per screen)
    |--------------------------------------------------------------------------
    |
    | Every page signs the user out after SESSION_LIFETIME minutes (30) without
    | a request. A screen listed here gets its own, longer limit, and ONLY that
    | screen: App\Http\Middleware\EnforceIdleLimit measures the limit per
    | request, so the screen's background pings never lengthen the limit of the
    | other pages.
    |
    | A screen that includes partials.idle_timeout with one of these keys:
    |
    |  - stays signed in while it is open, up to that many minutes without a
    |    mouse, key, scroll or touch (on this screen, or a request from any
    |    other page of the app);
    |  - then signs the user out, after a warning with a countdown for the
    |    last `warn_seconds`.
    |
    | Minutes may be a fraction; 0 or a key not listed = nothing on that screen.
    | See App\Support\IdleTimeout and public/js/idle-timeout.js.
    |
    */

    'warn_seconds' => (int) env('IDLE_TIMEOUT_WARN_SECONDS', 60),

    // Time per screen, in MINUTES (8 * 60 = 8 hours, 60 = 1 hour, 0 = off).
    // The .env line IDLE_<SCREEN>_MINUTES, when set, replaces the number written here.
    'screens' => [
        // Student Medical Exemption (list, Add, Edit): 8 hours.
        'student_medical_exemption' => (float) env('IDLE_STUDENT_MEDICAL_EXEMPTION_MINUTES', 8 * 60),
    ],

    // The route names that belong to each screen (wildcards allowed). Only these
    // requests get the screen's limit; every other route keeps SESSION_LIFETIME.
    'screen_routes' => [
        'student_medical_exemption' => ['student.medical.exemption.*'],
    ],

    // Requests a page makes on its own, on a timer (no user behind them). They never
    // count as the user's activity on the screen. Their limit is that of the page that
    // sent them (read from the Referer), so a screen's own poll does not sign it out.
    'background_routes' => [
        'admin.notifications.panels', // header_new.blade.php, every 30 s while the tab is visible
    ],

];
