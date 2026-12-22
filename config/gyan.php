<?php

/*
|--------------------------------------------------------------------------
| Gyan (Moodle) marks integration — COE Examination Drive
|--------------------------------------------------------------------------
|
| driver: which App\Services\COE\Gyan\GyanClient answers the calls.
|   fake   — App\Services\COE\Gyan\FakeGyanClient: dummy data shaped exactly like
|            the Moodle web service responses, for building and testing the flow.
|   moodle — App\Services\COE\Gyan\MoodleGyanClient: real Gyan through
|            App\Services\MoodleService (config/moodle.php, MOODLE_URL / MOODLE_TOKEN),
|            switched over one API at a time; not-yet-live calls still use the dummy.
|
| Read through config(), never env(), outside this file.
|
*/

return [

    'driver' => env('GYAN_DRIVER', 'fake'),

    // A fetch still "running" after this many minutes is treated as dead, so a
    // crashed run cannot block the Fetch button for ever.
    'stale_run_minutes' => (int) env('GYAN_STALE_RUN_MINUTES', 10),

];
