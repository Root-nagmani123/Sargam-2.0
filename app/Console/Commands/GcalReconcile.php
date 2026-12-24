<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsGcalSync;
use App\Models\GcalEventLink;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The nightly safety net. Brings Google back in line with the timetable for
 * everything an edit hook could have missed: a trainee or faculty change made
 * straight in the database, a group membership change, a job that failed.
 *
 * Looks at:
 *   - every session from today to --days ahead (default 14);
 *   - every session that already has a Google event and is today or later,
 *     wherever it now sits (so one moved far ahead is updated too);
 *   - every session with a Google event whose timetable row has been deleted
 *     (so it is cancelled).
 * Unchanged sessions cost no Google call (TimetableSyncService compares hashes).
 */
class GcalReconcile extends Command
{
    use RunsGcalSync;

    protected $signature = 'gcal:reconcile
        {--days=14 : How many days ahead to check}
        {--now : Sync in this process instead of queueing}';

    protected $description = 'Bring Google Calendar events back in line with the timetable';

    public function handle(SessionPayloadBuilder $builder): int
    {
        $days = (int) $this->option('days');
        if ($days < 0 || $days > 62) {
            $this->error('--days must be between 0 and 62.');

            return self::FAILURE;
        }

        $today = CarbonImmutable::now((string) config('gcal.timezone'))->startOfDay();

        $window = $builder->timetablePksBetween($today, $today->addDays($days));

        $linked = DB::table('gcal_event_links as l')
            ->leftJoin('timetable as t', 't.pk', '=', 'l.timetable_pk')
            ->whereIn('l.status', [
                GcalEventLink::STATUS_SYNCED,
                GcalEventLink::STATUS_FAILED,
                GcalEventLink::STATUS_PENDING,
                GcalEventLink::STATUS_SKIPPED,
            ])
            ->where(function ($q) use ($today) {
                $q->whereNull('t.pk')
                    ->orWhereDate('t.START_DATE', '>=', $today->toDateString());
            })
            ->pluck('l.timetable_pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();

        $pks = array_values(array_unique(array_merge($window, $linked)));
        sort($pks);

        $this->line(sprintf('%d session(s): %d in the next %d day(s), %d already on Google.', count($pks), count($window), $days, count($linked)));

        return $this->runGcalSync($pks, TimetableSyncService::TRIGGER_RECONCILE);
    }
}
