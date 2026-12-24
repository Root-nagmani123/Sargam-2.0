<?php

namespace App\Console\Commands;

use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\OAuthTokenStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only health check of the Google Calendar setup. Creates nothing on
 * Google; prints no secret.
 */
class GcalCheck extends Command
{
    protected $signature = 'gcal:check';

    protected $description = 'Check the Google Calendar timetable sync setup';

    public function handle(GoogleCalendarGateway $gateway, OAuthTokenStore $tokens): int
    {
        $mode = (string) config('gcal.auth_mode');
        $ok = true;

        $this->table(['Setting', 'Value'], [
            ['Sync enabled (GCAL_ENABLED)', config('gcal.enabled') ? 'yes' : 'no'],
            ['Auth mode', $mode],
            ['Calendar', (string) config('gcal.calendar_id')],
            ['Time zone', (string) config('gcal.timezone')],
            ['Send updates to guests', (string) config('gcal.send_updates')],
            ['Queue', config('gcal.queue.connection').' / '.config('gcal.queue.name')],
            ['Pilot courses', config('gcal.pilot_course_ids') ? implode(', ', config('gcal.pilot_course_ids')) : 'all'],
            ['Trainees invited (GCAL_INVITE_STUDENTS)', config('gcal.invite_students') ? 'yes' : 'no - they use the feed'],
            ['Trainee feed (GCAL_FEED_ENABLED)', config('gcal.feed.enabled') ? 'on' : 'off'],
            ['Test mode (GCAL_ONLY_EMAILS)', \App\Services\GoogleCalendar\RecipientAllowlist::active() ? 'ON - only: '.implode(', ', \App\Services\GoogleCalendar\RecipientAllowlist::addresses()) : 'off - every guest receives'],
        ]);

        if (config('gcal.feed.enabled') && ! str_starts_with((string) config('app.url'), 'https://')) {
            $this->warn('APP_URL is not https. Google Calendar can only subscribe to a public HTTPS address.');
        }

        if ($mode === 'oauth') {
            $this->line('OAuth token stored: '.($tokens->exists() ? 'yes' : 'no'));
        }

        if ($mode === 'service_account' && ! config('gcal.service_account.impersonate')) {
            $this->warn('No GCAL_IMPERSONATE: a service account cannot invite guests without domain-wide delegation.');
            $ok = false;
        }

        if (! in_array(config('gcal.send_updates'), ['all', 'externalOnly', 'none'], true)) {
            $this->error('GCAL_SEND_UPDATES must be all, externalOnly or none.');
            $ok = false;
        }

        foreach (['gcal_event_links', 'gcal_share_targets', 'gcal_share_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->error("Table {$table} is missing. Run: php artisan migrate");
                $ok = false;
            }
        }
        if (config('gcal.queue.connection') === 'database' && ! Schema::hasTable(config('queue.connections.database.table', 'jobs'))) {
            $this->error('The queue table is missing. Run: php artisan migrate');
            $ok = false;
        }

        try {
            $calendar = $gateway->checkConnection();
            $this->info(sprintf(
                'Google reachable. Calendar "%s" (time zone %s).',
                $calendar['summary'] ?? $calendar['calendar_id'],
                $calendar['time_zone'] ?? 'unknown'
            ));

            if ($calendar['time_zone'] && $calendar['time_zone'] !== config('gcal.timezone')) {
                $this->warn("The calendar's own time zone differs from GCAL_TIMEZONE. Events carry their zone explicitly, but check this is intended.");
            }
        } catch (GoogleCalendarException $e) {
            $this->error($e->getMessage());
            $ok = false;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
