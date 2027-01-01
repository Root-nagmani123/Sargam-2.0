<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Runs twice daily; system cron should call `php artisan schedule:run` every minute.
        $schedule->command('send:stock_alert')->twiceDaily(12, 17);

        // File-cache entries retired by a FeedbackReportCache generation bump are never read
        // again, so FileStore never deletes them. Removes only already-expired files.
        $schedule->command('cache:prune-expired-files')->hourly()->withoutOverlapping();

        // Notices with a future display date are announced on that date.
        $schedule->command('notices:send-due-bells')->everyFifteenMinutes()->withoutOverlapping();

        // Club/ Society nominations: expire requests left pending at the close, and
        // remind nominees 12 hours before it (BRD BR-D7).
        $schedule->command('club-society:nomination-sweep')->everyFifteenMinutes()->withoutOverlapping();

        // Catches peer evaluations whose window opens on a date rather than on
        // an admin click — a form switched on before its event starts is not
        // fillable yet, so nothing is sent then. Early enough that the OTs hear
        // about it at the start of the day it opens. Idempotent: the notifier
        // skips anyone already told about that group.
        $schedule->command('peer:notify-open-evaluations')->dailyAt('07:00');
        // Society Activities: the daily digest of new activities, when club_society.activity_digest is on.
        $schedule->command('club-society:activity-digest')->dailyAt('18:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
