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

        // Society Activities: the daily digest of new activities, when club_society.activity_digest is on.
        $schedule->command('club-society:activity-digest')->dailyAt('18:00')->withoutOverlapping();

        // My Timetable → Google Calendar (config/gcal.php), only while GCAL_ENABLED is on.
        // Sunday evening: next week's sessions go to the faculty's calendars.
        $schedule->command('gcal:weekly-share')
            ->weeklyOn(0, (string) config('gcal.schedule.weekly_at', '18:00'))
            ->when(fn () => (bool) config('gcal.enabled'))
            ->withoutOverlapping();
        // Nightly: catch whatever the edit hooks missed, and retry failures.
        $schedule->command('gcal:reconcile')
            ->dailyAt((string) config('gcal.schedule.reconcile_at', '02:00'))
            ->when(fn () => (bool) config('gcal.enabled'))
            ->withoutOverlapping();
        // A worker for the calendar queue, for a server with no supervisor or
        // Windows service running `queue:work`. Off unless GCAL_SCHEDULER_WORKER is on.
        $schedule->command('queue:work', [
            (string) config('gcal.queue.connection', 'database'),
            '--queue='.config('gcal.queue.name', 'gcal'),
            '--stop-when-empty',
            '--max-time=55',
            '--tries=6',
        ])
            ->everyMinute()
            ->when(fn () => (bool) config('gcal.enabled') && (bool) config('gcal.queue.scheduler_worker'))
            ->withoutOverlapping(5)
            ->runInBackground();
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
