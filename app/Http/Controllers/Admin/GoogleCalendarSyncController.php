<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalEventLink;
use App\Models\GcalShareLog;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\OAuthTokenStore;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use App\Support\Timetable\SessionTiming;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Google Calendar sync, Phase 7: the admin's view of the sync.
 *
 *   Sessions  every timetable session the sync has touched, its state on
 *             Google and its last error, with Retry / Send again.
 *   Log       every share attempt (one row per guest address), filterable and
 *             downloadable as CSV: the record of successful and failed shares.
 *
 * Gated on the Calendar Creation screen's permission (routes/web.php): the
 * people who build the timetable see whether it reached Google.
 */
class GoogleCalendarSyncController extends Controller
{
    private const STATUSES = [
        GcalEventLink::STATUS_SYNCED,
        GcalEventLink::STATUS_FAILED,
        GcalEventLink::STATUS_SKIPPED,
        GcalEventLink::STATUS_CANCELLED,
        GcalEventLink::STATUS_PENDING,
    ];

    private const LOG_STATUSES = [GcalShareLog::STATUS_SUCCESS, GcalShareLog::STATUS_FAILED, GcalShareLog::STATUS_SKIPPED];

    private const LOG_ACTIONS = ['create', 'update', 'cancel', 'share', 'unshare'];

    private const TRIGGERS = ['edit', 'weekly', 'reconcile', 'manual', 'retry'];

    /** At most this many sessions are queued by one "Retry all failed" press. */
    private const RETRY_ALL_LIMIT = 1000;

    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'log' ? 'log' : 'sessions';

        return view('admin.google-calendar-sync.index', [
            'tab' => $tab,
            'setup' => $this->setup(),
            'counts' => $this->counts(),
            'filters' => $tab === 'log' ? $this->logFilters($request) : $this->sessionFilters($request),
            'rows' => $tab === 'log' ? $this->logRows($request) : $this->sessionRows($request),
            'statuses' => self::STATUSES,
            'logStatuses' => self::LOG_STATUSES,
            'logActions' => self::LOG_ACTIONS,
            'triggers' => self::TRIGGERS,
        ]);
    }

    /** Queue one session again. `force` re-sends it even when nothing changed. */
    public function retry(Request $request, int $timetable): RedirectResponse
    {
        if ($redirect = $this->refuseWhenOff()) {
            return $redirect;
        }

        $link = GcalEventLink::where('timetable_pk', $timetable)->first();
        if (! $link && ! DB::table('timetable')->where('pk', $timetable)->exists()) {
            abort(404);
        }

        if ($link && $request->boolean('force')) {
            // The unchanged-session shortcut compares this hash: clearing it
            // makes the next run update the event, which Google mails to guests.
            $link->forceFill(['payload_hash' => null])->save();
        }

        SyncTimetableEventJob::dispatchFor([$timetable], TimetableSyncService::TRIGGER_RETRY, $this->userId());

        return back()->with('success', 'Session #'.$timetable.' is queued. The page shows the result once the queue worker has run it.');
    }

    public function retryFailed(): RedirectResponse
    {
        if ($redirect = $this->refuseWhenOff()) {
            return $redirect;
        }

        $pks = GcalEventLink::where('status', GcalEventLink::STATUS_FAILED)
            ->orderBy('timetable_pk')
            ->limit(self::RETRY_ALL_LIMIT)
            ->pluck('timetable_pk');

        if ($pks->isEmpty()) {
            return back()->with('success', 'No failed session to retry.');
        }

        $queued = SyncTimetableEventJob::dispatchFor($pks, TimetableSyncService::TRIGGER_RETRY, $this->userId());

        return back()->with('success', $queued.' failed '.($queued === 1 ? 'session is' : 'sessions are').' queued again.');
    }

    /** Queue every session from today for the next 14 days (gcal:reconcile's window, by hand). */
    public function syncUpcoming(SessionPayloadBuilder $builder): RedirectResponse
    {
        if ($redirect = $this->refuseWhenOff()) {
            return $redirect;
        }

        $today = CarbonImmutable::now(config('gcal.timezone'))->startOfDay();
        $queued = SyncTimetableEventJob::dispatchFor(
            $builder->timetablePksBetween($today, $today->addDays(13)),
            TimetableSyncService::TRIGGER_MANUAL,
            $this->userId()
        );

        return back()->with('success', $queued.' '.($queued === 1 ? 'session' : 'sessions').' from the next 14 days queued. Sessions that have not changed cost nothing and send no email.');
    }

    /** Ask Google whether the configured calendar can be reached. Writes nothing. */
    public function checkConnection(GoogleCalendarGateway $gateway): RedirectResponse
    {
        try {
            $info = $gateway->checkConnection();
        } catch (GoogleCalendarException $e) {
            return back()->with('error', 'Google could not be reached: '.$e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Google could not be reached. The error is in the application log.');
        }

        return back()->with('success', sprintf(
            'Google is connected. Calendar "%s" (time zone %s).',
            $info['summary'] ?? $info['calendar_id'] ?? '?',
            $info['time_zone'] ?? '?'
        ));
    }

    /** The share log as CSV, with the filters the Log tab is showing. */
    public function exportLog(Request $request): StreamedResponse
    {
        $query = $this->logQuery($request)->orderByDesc('l.id');
        $name = 'google-calendar-share-log-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads it as UTF-8
            fputcsv($out, ['Logged at', 'Session #', 'Session date', 'Session', 'Email', 'Action', 'Status', 'Trigger', 'HTTP status', 'Error']);

            $query->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, array_map([self::class, 'csvCell'], [
                        $r->created_at,
                        $r->timetable_pk,
                        $r->session_date ? substr((string) $r->session_date, 0, 10) : '',
                        $r->session_title,
                        $r->email,
                        $r->action,
                        $r->status,
                        $r->trigger,
                        $r->http_status,
                        $r->error_message,
                    ]));
                }
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---------------------------------------------------------------------

    /** What the setup panel shows. Never a secret. */
    private function setup(): array
    {
        $mode = (string) config('gcal.auth_mode');
        $credentials = match ($mode) {
            'service_account' => is_file((string) config('gcal.service_account.credentials_path')),
            default => $this->tokenStored(),
        };

        $queue = (string) config('gcal.queue.name');
        $queued = $this->safeCount(fn () => DB::table('jobs')->where('queue', $queue)->count());

        $lastRun = fn (string $trigger) => GcalShareLog::where('trigger', $trigger)->max('created_at');

        return [
            'enabled' => (bool) config('gcal.enabled'),
            'feed_enabled' => (bool) config('gcal.feed.enabled'),
            'auth_mode' => $mode,
            'calendar_id' => (string) config('gcal.calendar_id'),
            'credentials' => $credentials,
            'https' => str_starts_with((string) config('app.url'), 'https://'),
            'queued' => $queued,
            'scheduler_worker' => (bool) config('gcal.queue.scheduler_worker'),
            'last_weekly' => $lastRun(TimetableSyncService::TRIGGER_WEEKLY),
            'last_reconcile' => $lastRun(TimetableSyncService::TRIGGER_RECONCILE),
            'pilot' => (array) config('gcal.pilot_course_ids'),
            'only_emails' => \App\Services\GoogleCalendar\RecipientAllowlist::addresses(),
        ];
    }

    private function tokenStored(): bool
    {
        try {
            return app(OAuthTokenStore::class)->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, int> status => sessions, plus failed log rows of the last 7 days */
    private function counts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach (GcalEventLink::select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status') as $status => $n) {
            $counts[$status] = (int) $n;
        }
        $counts['failed_log_7d'] = GcalShareLog::where('status', GcalShareLog::STATUS_FAILED)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        return $counts;
    }

    private function sessionFilters(Request $request): array
    {
        return [
            'status' => in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : '',
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
            'q' => mb_substr(trim((string) $request->query('q')), 0, 100),
        ];
    }

    private function sessionRows(Request $request)
    {
        $f = $this->sessionFilters($request);

        $query = DB::table('gcal_event_links as g')
            ->leftJoin('timetable as t', 't.pk', '=', 'g.timetable_pk')
            ->leftJoin('course_master as c', 'c.pk', '=', 't.course_master_pk')
            ->select(
                'g.timetable_pk', 'g.status', 'g.attempts', 'g.last_error', 'g.last_synced_at', 'g.updated_at',
                'g.attendee_emails', 'g.google_event_id',
                't.pk as row_pk', 't.subject_topic', 't.START_DATE', 't.END_DATE', 't.full_day',
                't.session_type', 't.class_session', 'c.course_name'
            );

        if ($f['status'] !== '') {
            $query->where('g.status', $f['status']);
        }
        if ($f['from']) {
            $query->whereDate('t.START_DATE', '>=', $f['from']);
        }
        if ($f['to']) {
            $query->whereDate('t.START_DATE', '<=', $f['to']);
        }
        if ($f['q'] !== '') {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $query->where(function ($q) use ($f, $like) {
                $q->where('t.subject_topic', 'like', $like)->orWhere('c.course_name', 'like', $like);
                if (ctype_digit($f['q'])) {
                    $q->orWhere('g.timetable_pk', (int) $f['q']);
                }
            });
        }

        $page = $query
            // Failures first, then the newest activity.
            ->orderByRaw("CASE WHEN g.status = 'failed' THEN 0 ELSE 1 END")
            ->orderByDesc('g.updated_at')
            ->paginate(25)
            ->withQueryString();

        $masters = SessionTiming::loadMasters();
        $page->getCollection()->transform(function ($r) use ($masters) {
            $r->guest_count = count((array) json_decode((string) $r->attendee_emails, true));
            $r->when = null;
            if ($r->row_pk !== null) {
                $t = SessionTiming::resolve($r, $masters);
                $start = CarbonImmutable::parse($t['start']);
                $r->when = $t['allDay']
                    ? $start->format('d M Y').' (all day)'
                    : $start->format('d M Y, h:i A').' – '.CarbonImmutable::parse($t['end'])->format('h:i A');
            }

            return $r;
        });

        return $page;
    }

    private function logFilters(Request $request): array
    {
        return [
            'status' => in_array($request->query('status'), self::LOG_STATUSES, true) ? $request->query('status') : '',
            'action' => in_array($request->query('action'), self::LOG_ACTIONS, true) ? $request->query('action') : '',
            'trigger' => in_array($request->query('trigger'), self::TRIGGERS, true) ? $request->query('trigger') : '',
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
            'q' => mb_substr(trim((string) $request->query('q')), 0, 100),
        ];
    }

    private function logQuery(Request $request)
    {
        $f = $this->logFilters($request);

        $query = DB::table('gcal_share_logs as l')
            ->leftJoin('timetable as t', 't.pk', '=', 'l.timetable_pk')
            ->select(
                'l.id', 'l.created_at', 'l.timetable_pk', 'l.email', 'l.action', 'l.status', 'l.trigger',
                'l.http_status', 'l.error_message', 't.subject_topic as session_title', 't.START_DATE as session_date'
            );

        foreach (['status', 'action', 'trigger'] as $col) {
            if ($f[$col] !== '') {
                $query->where('l.'.$col, $f[$col]);
            }
        }
        // Dates are the day the attempt was logged, in the application's time zone.
        if ($f['from']) {
            $query->where('l.created_at', '>=', $f['from'].' 00:00:00');
        }
        if ($f['to']) {
            $query->where('l.created_at', '<=', $f['to'].' 23:59:59');
        }
        if ($f['q'] !== '') {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $query->where(function ($q) use ($f, $like) {
                $q->where('l.email', 'like', $like)->orWhere('t.subject_topic', 'like', $like);
                if (ctype_digit($f['q'])) {
                    $q->orWhere('l.timetable_pk', (int) $f['q']);
                }
            });
        }

        return $query;
    }

    private function logRows(Request $request)
    {
        return $this->logQuery($request)->orderByDesc('l.id')->paginate(50)->withQueryString();
    }

    private function refuseWhenOff(): ?RedirectResponse
    {
        return config('gcal.enabled')
            ? null
            : back()->with('error', 'Google Calendar sync is switched off (GCAL_ENABLED). Nothing was queued.');
    }

    private function userId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
    }

    private function safeCount(callable $count): ?int
    {
        try {
            return (int) $count();
        } catch (Throwable) {
            return null; // the jobs table is missing
        }
    }

    /** A cell a spreadsheet would read as a formula is prefixed so it stays text. */
    private static function csvCell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
