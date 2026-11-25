<?php

/*
|--------------------------------------------------------------------------
| Moodle web service (REST) configuration
|--------------------------------------------------------------------------
|
| This is the OUTBOUND integration: Sargam calls Moodle's web service API
| server-side and proxies a filtered response to the browser.
|
| Not to be confused with config/services.php 'moodle', which holds the
| shared AES key/IV for the INBOUND Moodle -> Sargam SSO token. Different
| direction, different credential, different trust model. Keep them apart.
|
| Read through config() and never env() outside this file: once
| `php artisan config:cache` has run, env() returns null everywhere else.
|
*/

return [

    // rtrim so a trailing slash in .env cannot produce a double slash
    // in the endpoint path.
    'url' => rtrim(env('MOODLE_URL', ''), '/'),

    // Bearer credential. Whoever holds this token IS that Moodle user.
    // Must never reach the browser, a log line, or a JSON response.
    'token' => env('MOODLE_TOKEN'),

    // Whole-request cap, for when Moodle is up but slow.
    'timeout' => (int) env('MOODLE_TIMEOUT', 15),

    // Connection-establishment cap, for when Moodle is down. Fail fast so a
    // dead Moodle cannot pin PHP-FPM workers and take the portal with it.
    'connect_timeout' => (int) env('MOODLE_CONNECT_TIMEOUT', 5),

];
