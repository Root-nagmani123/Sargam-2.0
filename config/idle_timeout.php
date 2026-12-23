<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Screen inactivity time (per screen)
    |--------------------------------------------------------------------------
    |
    | A screen that includes partials.idle_timeout with one of these keys:
    |
    |  - stays signed in while it is open, up to that many minutes without a
    |    mouse, key, scroll or touch (any tab of the app counts as activity):
    |    it pings the server in the background, so the session's own idle
    |    limit (SESSION_LIFETIME, 30 minutes) does not end it first;
    |  - then signs the user out, after a warning with a countdown for the
    |    last `warn_seconds`.
    |
    | Minutes may be a fraction; 0 or a key not listed = nothing on that screen
    | (the session's own limit applies as on every other page).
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

];
