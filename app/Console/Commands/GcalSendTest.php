<?php

namespace App\Console\Commands;

use App\Services\GoogleCalendar\CalendarEventPayload;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\RecipientAllowlist;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Prove the Google side end to end without touching the timetable: puts ONE
 * test event on the Academy calendar with ONE guest, so Google sends that
 * address an invitation. Remove it afterwards with --delete=<event id>.
 *
 *   php artisan gcal:send-test you@gmail.com
 *   php artisan gcal:send-test --delete=abc123
 */
class GcalSendTest extends Command
{
    protected $signature = 'gcal:send-test
        {email? : The one address to invite}
        {--delete= : Delete this test event instead (Google tells the guest it is cancelled)}';

    protected $description = 'Send one test Google Calendar invitation to one address (touches no timetable data)';

    /** Not a real timetable row: the payload needs a positive one, and nothing reads it back. */
    private const TEST_PK = 999999999;

    public function handle(GoogleCalendarGateway $gateway): int
    {
        try {
            if ($eventId = $this->option('delete')) {
                $gateway->deleteEvent((string) $eventId);
                $this->info('Test event deleted. Google sends the guest a cancellation.');

                return self::SUCCESS;
            }

            $email = strtolower(trim((string) $this->argument('email')));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->error('Give one valid email address: php artisan gcal:send-test you@gmail.com');

                return self::INVALID;
            }
            if (! RecipientAllowlist::allows($email)) {
                $this->error('Test mode is on and '.$email.' is not in GCAL_ONLY_EMAILS. Nothing was sent.');

                return self::FAILURE;
            }

            $start = CarbonImmutable::now(config('gcal.timezone'))->addDay()->setTime(10, 0);
            $eventId = $gateway->insertEvent(new CalendarEventPayload(
                timetablePk: self::TEST_PK,
                summary: '[TEST] Sargam My Timetable – Google Calendar check',
                start: $start,
                end: $start->addMinutes(30),
                location: 'Test only',
                description: "A test invitation from Sargam, sent with php artisan gcal:send-test.\nNo real session. It can be deleted.",
                attendees: [$email],
            ));
        } catch (GoogleCalendarException $e) {
            $this->error('Google refused: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Invitation sent to '.$email.' for '.$start->format('d M Y, h:i A').'. It should arrive within a minute or two.');
        $this->line('Check Spam too. To remove it: php artisan gcal:send-test --delete='.$eventId);

        return self::SUCCESS;
    }
}
