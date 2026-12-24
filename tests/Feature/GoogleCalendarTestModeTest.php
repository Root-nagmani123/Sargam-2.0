<?php

namespace Tests\Feature;

use App\Models\GcalShareLog;
use App\Models\GcalShareTarget;
use App\Services\GoogleCalendar\AttendeeResolver;
use App\Services\GoogleCalendar\CalendarEventPayload;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleEventMapper;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\Support\FakeCalendarGateway;
use Tests\TestCase;

/**
 * GCAL_ONLY_EMAILS: on a database full of real people's addresses, only the
 * listed address may receive anything.
 */
class GoogleCalendarTestModeTest extends TestCase
{
    use RollsBackAgainstAppDatabase;
    use GcalTimetableFixture;

    private function sync(FakeCalendarGateway $google): TimetableSyncService
    {
        return new TimetableSyncService(
            new SessionPayloadBuilder(new AttendeeResolver(false), 'Asia/Kolkata'),
            $google,
            'academy-calendar',
            true
        );
    }

    public function test_only_the_listed_guest_reaches_google(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $keep = strtolower(trim(array_values($f['faculty'])[0]));
        config(['gcal.only_emails' => [' '.strtoupper($keep).' ']]);

        $google = new FakeCalendarGateway();
        $this->sync($google)->syncSessions([$pk], 'weekly');

        $this->assertCount(1, $google->events);
        $this->assertSame([$keep], array_values($google->events)[0]->attendees);
        $this->assertSame([$keep], GcalShareLog::where('timetable_pk', $pk)->where('status', 'success')->pluck('email')->all());
    }

    public function test_a_session_with_no_listed_guest_never_reaches_google(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        config(['gcal.only_emails' => ['gcal-nobody@example.com']]);

        $google = new FakeCalendarGateway();
        $counts = $this->sync($google)->syncSessions([$pk], 'weekly');

        $this->assertSame(1, $counts['skipped']);
        $this->assertSame([], $google->calls, 'no Google call at all');
    }

    public function test_the_mapper_drops_unlisted_guests_as_a_last_guard(): void
    {
        $start = CarbonImmutable::parse('2031-04-15 10:00', 'Asia/Kolkata');
        $payload = new CalendarEventPayload(1, 'S', $start, $start->addHour(), attendees: ['keep@example.com', 'real.person@example.com']);

        $event = (new GoogleEventMapper('Asia/Kolkata', ['Keep@Example.com']))->toGoogleEvent($payload);

        $this->assertSame(['keep@example.com'], array_map(fn ($a) => $a->getEmail(), $event->getAttendees()));
    }

    public function test_no_restriction_when_the_list_is_empty(): void
    {
        config(['gcal.only_emails' => []]);
        $start = CarbonImmutable::parse('2031-04-15 10:00', 'Asia/Kolkata');
        $payload = new CalendarEventPayload(1, 'S', $start, $start->addHour(), attendees: ['a@example.com', 'b@example.com']);

        $this->assertCount(2, (new GoogleEventMapper('Asia/Kolkata'))->toGoogleEvent($payload)->getAttendees());
    }

    public function test_a_trainee_share_to_an_unlisted_address_sends_no_email(): void
    {
        Mail::fake();
        config(['gcal.feed.enabled' => true, 'gcal.only_emails' => ['gcal-allowed@example.com']]);
        $ot = $this->officerTrainee();

        $this->as($ot, [])->postJson(route('calendar.gcal.share'), ['email' => 'gcal-other@example.com'])->assertOk();

        $target = GcalShareTarget::where('email', 'gcal-other@example.com')->firstOrFail();
        $this->assertTrue(GcalShareLog::where('share_target_id', $target->id)->where('status', 'skipped')->exists());
        $this->assertFalse(GcalShareLog::where('share_target_id', $target->id)->where('status', 'success')->exists());
        Mail::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_send_test_invites_one_listed_address_and_can_delete_it(): void
    {
        $this->app->instance(GoogleCalendarGateway::class, $google = new FakeCalendarGateway());
        config(['gcal.only_emails' => ['me@example.com']]);

        $this->artisan('gcal:send-test', ['email' => 'someone.else@example.com'])->assertExitCode(1);
        $this->assertSame([], $google->calls);

        $this->artisan('gcal:send-test', ['email' => 'Me@Example.com'])->assertExitCode(0);
        $this->assertCount(1, $google->events);
        $id = array_key_first($google->events);
        $this->assertSame(['me@example.com'], $google->events[$id]->attendees);

        $this->artisan('gcal:send-test', ['--delete' => $id])->assertExitCode(0);
        $this->assertSame([], $google->events);
    }
}
