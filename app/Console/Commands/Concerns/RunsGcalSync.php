<?php

namespace App\Console\Commands\Concerns;

use App\Jobs\SyncTimetableEventJob;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\TimetableSyncService;

/**
 * Shared by the Google Calendar batch commands: queue one job per session
 * (the normal path, needs a queue worker), or with --now sync in this process,
 * for a first run or a check before the worker is set up.
 */
trait RunsGcalSync
{
    /**
     * @param  list<int>  $pks
     */
    protected function runGcalSync(array $pks, string $trigger): int
    {
        if (! config('gcal.enabled')) {
            $this->warn('Google Calendar sync is switched off (GCAL_ENABLED). Nothing sent.');

            return self::SUCCESS;
        }

        if (! $pks) {
            $this->info('No sessions to sync.');

            return self::SUCCESS;
        }

        if (! $this->option('now')) {
            $queued = SyncTimetableEventJob::dispatchFor($pks, $trigger);
            $this->info("Queued {$queued} session(s) on ".config('gcal.queue.connection').'/'.config('gcal.queue.name').'.');

            return self::SUCCESS;
        }

        $sync = app(TimetableSyncService::class);
        $totals = [];

        foreach (array_chunk($pks, 50) as $chunk) {
            try {
                foreach ($sync->syncSessions($chunk, $trigger) as $outcome => $n) {
                    $totals[$outcome] = ($totals[$outcome] ?? 0) + $n;
                }
            } catch (GoogleCalendarException $e) {
                // Retryable (rate limit, outage): stop rather than hammer Google;
                // the next run, or the queue, picks up where this left off.
                $this->error('Stopped: '.$e->getMessage());
                $this->printTotals($totals);

                return self::FAILURE;
            }
        }

        $this->printTotals($totals);

        return ($totals['failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function printTotals(array $totals): void
    {
        $this->line(collect($totals)->map(fn ($n, $k) => "{$k} {$n}")->implode(', ') ?: 'nothing done');
    }
}
