<?php

namespace App\Jobs;

use App\Models\GcalEventLink;
use App\Services\GoogleCalendar\TimetableSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bring one timetable session's Google Calendar event up to date.
 *
 * Runs on its own connection and queue (config gcal.queue), so it never changes
 * how the application's other queued jobs run. One job per session, and never
 * two at once for the same session: two overlapping first syncs would each
 * create an event.
 */
class SyncTimetableEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public function __construct(
        public int $timetablePk,
        public string $trigger = TimetableSyncService::TRIGGER_EDIT,
        public ?int $userId = null,
    ) {
        $this->onConnection(config('gcal.queue.connection'));
        $this->onQueue(config('gcal.queue.name'));
    }

    /**
     * Queue one job per session, when the sync is switched on.
     *
     * @param  iterable<int>  $timetablePks
     */
    public static function dispatchFor(iterable $timetablePks, string $trigger, ?int $userId = null): int
    {
        if (! config('gcal.enabled')) {
            return 0;
        }

        $count = 0;
        foreach ($timetablePks as $pk) {
            if ((int) $pk > 0) {
                // After commit: inside a transaction the worker could otherwise read
                // the session before it exists and cancel its event.
                static::dispatch((int) $pk, $trigger, $userId)->afterCommit();
                $count++;
            }
        }

        return $count;
    }

    /**
     * Called by the timetable screens after a session is created, edited or
     * deleted. Never lets a calendar problem (queue table missing, database
     * hiccup) fail the timetable save itself: it is logged, and the nightly
     * gcal:reconcile catches the session up.
     */
    public static function afterTimetableChange(int $timetablePk, ?bool $sendToGoogle = null): void
    {
        try {
            // The form's "Send to Google Calendar" switch; null when the form had none.
            if ($sendToGoogle !== null) {
                GcalEventLink::setSendToGoogle($timetablePk, $sendToGoogle);
            }
            $userId = auth()->id();
            static::dispatchFor([$timetablePk], TimetableSyncService::TRIGGER_EDIT, $userId !== null ? (int) $userId : null);
        } catch (Throwable $e) {
            Log::warning('Google Calendar sync could not be queued for timetable session '.$timetablePk.': '.$e->getMessage());
        }
    }

    /** Seconds between tries: Google's rate limits recover over minutes, not seconds. */
    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600];
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('gcal-timetable-'.$this->timetablePk))
                ->releaseAfter(30)
                ->expireAfter(300),
        ];
    }

    public function handle(TimetableSyncService $sync): void
    {
        $sync->syncSessions([$this->timetablePk], $this->trigger, $this->userId);
    }

    public function failed(Throwable $e): void
    {
        app(TimetableSyncService::class)->recordGaveUp(
            $this->timetablePk,
            'Gave up after '.$this->tries.' tries: '.mb_substr($e->getMessage(), 0, 1000),
            $this->trigger
        );
    }
}
