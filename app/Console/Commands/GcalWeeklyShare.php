<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsGcalSync;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * The weekly share: put next week's sessions (Monday to Sunday) on the faculty's
 * Google Calendars. Scheduled for Sunday evening (Console\Kernel).
 *
 * Officer Trainees need nothing here: their subscription feed always serves
 * the coming weeks.
 */
class GcalWeeklyShare extends Command
{
    use RunsGcalSync;

    protected $signature = 'gcal:weekly-share
        {--from= : First date (Y-m-d); default next Monday}
        {--to= : Last date (Y-m-d); default six days after --from}
        {--now : Sync in this process instead of queueing}';

    protected $description = "Share the coming week's timetable sessions to Google Calendar";

    public function handle(SessionPayloadBuilder $builder): int
    {
        $tz = (string) config('gcal.timezone');

        try {
            $from = $this->option('from')
                ? CarbonImmutable::createFromFormat('!Y-m-d', $this->option('from'), $tz)
                : CarbonImmutable::now($tz)->next(CarbonImmutable::MONDAY);
            $to = $this->option('to')
                ? CarbonImmutable::createFromFormat('!Y-m-d', $this->option('to'), $tz)
                : $from->addDays(6);
        } catch (\Throwable) {
            $this->error('Dates must be Y-m-d.');

            return self::FAILURE;
        }

        if (! $from || ! $to || $to->lt($from) || $from->diffInDays($to) > 62) {
            $this->error('--to must be on or after --from, at most 62 days later.');

            return self::FAILURE;
        }

        $pks = $builder->timetablePksBetween($from, $to);
        $this->line(sprintf('%d session(s) from %s to %s.', count($pks), $from->toDateString(), $to->toDateString()));

        return $this->runGcalSync($pks, TimetableSyncService::TRIGGER_WEEKLY);
    }
}
