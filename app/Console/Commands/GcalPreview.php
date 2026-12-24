<?php

namespace App\Console\Commands;

use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\SessionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Show what the Google Calendar sync would do for a set of sessions, without
 * calling Google or writing anything. Prints guest counts, never addresses.
 */
class GcalPreview extends Command
{
    protected $signature = 'gcal:preview
        {--from= : First date (Y-m-d); default next Monday}
        {--to= : Last date (Y-m-d); default six days after --from}
        {--pk=* : Specific timetable pks instead of a date range}';

    protected $description = 'Preview the Google Calendar events for timetable sessions (read-only)';

    public function handle(SessionPayloadBuilder $builder): int
    {
        $tz = (string) config('gcal.timezone');
        $pks = array_map('intval', (array) $this->option('pk'));

        if (! $pks) {
            try {
                $from = $this->option('from')
                    ? CarbonImmutable::createFromFormat('Y-m-d', $this->option('from'), $tz)->startOfDay()
                    : CarbonImmutable::now($tz)->next(CarbonImmutable::MONDAY);
                $to = $this->option('to')
                    ? CarbonImmutable::createFromFormat('Y-m-d', $this->option('to'), $tz)->startOfDay()
                    : $from->addDays(6);
            } catch (\Throwable $e) {
                $this->error('Dates must be Y-m-d.');

                return self::FAILURE;
            }
            if ($to->lt($from) || $from->diffInDays($to) > 62) {
                $this->error('--to must be on or after --from, at most 62 days later.');

                return self::FAILURE;
            }

            $this->line("Sessions {$from->toDateString()} to {$to->toDateString()}");
            $pks = $builder->timetablePksBetween($from, $to);
        }

        if (! $pks) {
            $this->info('No sessions.');

            return self::SUCCESS;
        }

        $plans = $builder->plansFor($pks);
        $rows = [];
        $counts = [SessionPlan::SYNC => 0, SessionPlan::CANCEL => 0, SessionPlan::SKIP => 0];
        $guests = 0;

        foreach ($plans as $plan) {
            $counts[$plan->action]++;
            $p = $plan->payload;
            $guests += $p ? count($p->attendees) : 0;
            $rows[] = [
                $plan->timetablePk,
                $plan->action,
                $p ? ($p->allDay ? $p->start->toDateString().' (all day)' : $p->start->format('D d M Y H:i').'-'.$p->end->format('H:i')) : '',
                $p ? mb_strimwidth($p->summary, 0, 40, '...') : '',
                $p ? mb_strimwidth((string) $p->location, 0, 25, '...') : '',
                $plan->attendees ? count($plan->attendees->students) : '',
                $plan->attendees ? count($plan->attendees->faculty) : '',
                $p ? count($p->attendees) : '',
                $plan->attendees ? $plan->attendees->unreachableCount() : '',
                (string) $plan->reason,
            ];
        }

        $this->table(['pk', 'action', 'when', 'title', 'venue', 'OTs', 'faculty', 'guests', 'no email', 'reason'], $rows);
        $this->line(sprintf(
            'sync %d, cancel %d, skip %d; %d invitations in all.',
            $counts[SessionPlan::SYNC],
            $counts[SessionPlan::CANCEL],
            $counts[SessionPlan::SKIP],
            $guests
        ));

        return self::SUCCESS;
    }
}
