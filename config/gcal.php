<?php

/*
|--------------------------------------------------------------------------
| My Timetable → Google Calendar
|--------------------------------------------------------------------------
|
| Every timetable session becomes one event on the Academy's own Google
| calendar, with the session's Officer Trainees and faculty as guests. Google
| sends the invitations; an edit or a cancellation here is pushed to the same
| event, so it reaches every guest's calendar.
|
| Two ways to authenticate, chosen by GCAL_AUTH_MODE:
|
|   oauth            One dedicated Google account (Gmail or Workspace) signs in
|                    once with `php artisan gcal:authorize`; its refresh token is
|                    stored encrypted under storage/app/gcal. The OAuth client
|                    must be of type "Desktop app", and the consent screen must
|                    be published ("In production"): a client left in "Testing"
|                    has its refresh tokens expire after seven days.
|
|   service_account  Google Workspace only. A service account with domain-wide
|                    delegation acts as GCAL_IMPERSONATE. Without impersonation a
|                    service account can write events but Google will not let it
|                    invite guests, so impersonation is required here.
|
| Check the setup with `php artisan gcal:check`.
|
*/

return [

    // Master switch. Nothing is sent to Google while this is false.
    'enabled' => (bool) env('GCAL_ENABLED', false),

    'auth_mode' => env('GCAL_AUTH_MODE', 'oauth'),

    // The calendar the events live on. "primary" is the signed-in account's own.
    'calendar_id' => env('GCAL_CALENDAR_ID', 'primary'),

    'timezone' => env('GCAL_TIMEZONE', 'Asia/Kolkata'),

    'application_name' => env('GCAL_APP_NAME', 'Sargam Timetable'),

    // Who Google emails when an event changes: all | externalOnly | none.
    'send_updates' => env('GCAL_SEND_UPDATES', 'all'),

    'oauth' => [
        'client_id' => env('GCAL_OAUTH_CLIENT_ID'),
        'client_secret' => env('GCAL_OAUTH_CLIENT_SECRET'),
        // Loopback redirect for a Desktop-app client; the browser lands on a
        // page that does not load, and the operator pastes its address back.
        'redirect_uri' => env('GCAL_OAUTH_REDIRECT_URI', 'http://127.0.0.1:8765'),
        // Encrypted with APP_KEY. Rotating APP_KEY means running gcal:authorize again.
        'token_path' => storage_path('app/gcal/oauth-token.enc'),
    ],

    'service_account' => [
        // Absolute path to the JSON key, kept outside the web root and the repository.
        'credentials_path' => env('GCAL_SERVICE_ACCOUNT_JSON'),
        'impersonate' => env('GCAL_IMPERSONATE'),
    ],

    // Calendar jobs use their own connection and queue so turning this feature
    // on does not change how the application's other queued jobs run.
    // Worker: php artisan queue:work database --queue=gcal
    'queue' => [
        'connection' => env('GCAL_QUEUE_CONNECTION', 'database'),
        'name' => env('GCAL_QUEUE', 'gcal'),
        // On: `schedule:run` starts a short-lived worker for this queue every
        // minute. For a server with no supervisor/Windows service for queue:work.
        'scheduler_worker' => (bool) env('GCAL_SCHEDULER_WORKER', false),
    ],

    // Console\Kernel. Times are in the application time zone (config/app.php).
    'schedule' => [
        // Sunday at this time: next week's sessions are shared.
        'weekly_at' => env('GCAL_WEEKLY_AT', '18:00'),
        // Every night at this time: gcal:reconcile.
        'reconcile_at' => env('GCAL_RECONCILE_AT', '02:00'),
    ],

    // Who is a guest on the Google event. Faculty always (one to five per
    // session). Officer Trainees are off by default: one week of sessions comes
    // to over ten thousand trainee invitations, past Google's sending limits.
    // Trainees subscribe to their own feed instead (see 'feed').
    'invite_students' => (bool) env('GCAL_INVITE_STUDENTS', false),

    // Test mode. Comma-separated addresses: when set, ONLY these receive
    // anything from the sync (Google invitations, shared-link emails); every
    // other guest is dropped. Set it whenever the database holds real people's
    // addresses and you are not live, e.g. GCAL_ONLY_EMAILS=you@gmail.com
    'only_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('GCAL_ONLY_EMAILS', ''))))),

    // Officer Trainees' subscription feed: /api/calendar-feed/{token}.ics
    // Google Calendar fetches it from Google's servers, so APP_URL must be a
    // public HTTPS address. Google refreshes a subscribed calendar on its own
    // schedule (typically every few hours); that delay cannot be shortened.
    'feed' => [
        'enabled' => (bool) env('GCAL_FEED_ENABLED', false),
        'calendar_name' => env('GCAL_FEED_NAME', 'My Timetable (Sargam)'),
        'past_days' => (int) env('GCAL_FEED_PAST_DAYS', 14),
        'future_days' => (int) env('GCAL_FEED_FUTURE_DAYS', 90),
        'cache_minutes' => (int) env('GCAL_FEED_CACHE_MINUTES', 10),
        // Requests per token per minute.
        'rate_limit' => (int) env('GCAL_FEED_RATE_LIMIT', 20),
    ],

    // timetable.active_inactive is 1 for almost every row, and the My Timetable
    // calendar shows a session whatever its value. Off (default): Google mirrors
    // the portal. On: a session whose value is not 1 is cancelled on Google.
    'skip_inactive' => (bool) env('GCAL_SKIP_INACTIVE', false),

    // Empty: every course. Otherwise only these course_master pks are synced.
    'pilot_course_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('GCAL_PILOT_COURSE_IDS', ''))
    ))),

];
