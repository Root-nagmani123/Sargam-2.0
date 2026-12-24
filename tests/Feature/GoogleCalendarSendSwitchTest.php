<?php

namespace Tests\Feature;

use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalEventLink;
use App\Services\GoogleCalendar\AttendeeResolver;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\SessionPlan;
use App\Services\GoogleCalendar\TimetableSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\Support\FakeCalendarGateway;
use Tests\TestCase;

/**
 * The "Send to Google Calendar" switch on the Add / Edit Event form: on by
 * default; off sends nothing for that session and takes an already-sent one
 * off Google (its guests get a cancellation).
 */
class GoogleCalendarSendSwitchTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }
    use GcalTimetableFixture;

    private const TOPIC = 'GCAL switch test session';

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config(['gcal.enabled' => true, 'gcal.pilot_course_ids' => [], 'gcal.only_emails' => []]);
    }

    private function builder(): SessionPayloadBuilder
    {
        return new SessionPayloadBuilder(new AttendeeResolver(false), 'Asia/Kolkata');
    }

    private function form(array $f, array $extra = []): array
    {
        [$teaching] = array_keys($f['faculty']);

        return $extra + [
            'Course_name' => $f['course'],
            'subject_name' => 0,
            'subject_module' => 0,
            'topic' => self::TOPIC,
            'group_type' => '0',
            'type_names' => [$f['group']],
            'faculty' => [$teaching],
            'vanue' => $f['venue'],
            'shift_type' => 2,
            'start_time' => '09:45',
            'end_time' => '10:45',
            'start_datetime' => '2031-04-15',
        ];
    }

    private function admin()
    {
        return $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
    }

    public function test_a_session_is_sent_unless_switched_off(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $this->assertTrue(GcalEventLink::sendsToGoogle($pk));
        GcalEventLink::setSendToGoogle($pk, true);
        $this->assertFalse(GcalEventLink::where('timetable_pk', $pk)->exists(), 'on is the default: no row written');
        $this->assertSame(SessionPlan::SYNC, $this->builder()->plansFor([$pk])[$pk]->action);

        GcalEventLink::setSendToGoogle($pk, false);
        $this->assertFalse(GcalEventLink::sendsToGoogle($pk));
        $plan = $this->builder()->plansFor([$pk])[$pk];
        $this->assertSame(SessionPlan::CANCEL, $plan->action);
        $this->assertStringContainsString('switched off', (string) $plan->reason);
    }

    public function test_switching_off_takes_a_sent_session_off_google_and_on_puts_it_back(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $google = new FakeCalendarGateway();
        $sync = new TimetableSyncService($this->builder(), $google, 'academy-calendar', true);

        $sync->syncSessions([$pk], 'edit');
        $first = GcalEventLink::where('timetable_pk', $pk)->value('google_event_id');
        $this->assertArrayHasKey($first, $google->events);

        GcalEventLink::setSendToGoogle($pk, false);
        $counts = $sync->syncSessions([$pk], 'edit');
        $this->assertSame(1, $counts['cancelled']);
        $this->assertArrayNotHasKey($first, $google->events, 'deleted on Google, which mails the guests a cancellation');
        $this->assertSame(GcalEventLink::STATUS_CANCELLED, GcalEventLink::where('timetable_pk', $pk)->value('status'));

        // Running again while off makes no further Google call.
        $calls = count($google->calls);
        $sync->syncSessions([$pk], 'reconcile');
        $this->assertCount($calls, $google->calls);

        GcalEventLink::setSendToGoogle($pk, true);
        $this->assertSame(1, $sync->syncSessions([$pk], 'edit')['created']);
        $this->assertSame(GcalEventLink::STATUS_SYNCED, GcalEventLink::where('timetable_pk', $pk)->value('status'));
    }

    public function test_a_session_switched_off_from_the_start_never_reaches_google(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        GcalEventLink::setSendToGoogle($pk, false);
        $google = new FakeCalendarGateway();

        (new TimetableSyncService($this->builder(), $google, 'academy-calendar', true))->syncSessions([$pk], 'weekly');

        $this->assertSame([], $google->calls);
    }

    public function test_the_add_event_form_stores_the_switch(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();

        // The switch shown and left on, then shown and turned off (an unticked box posts nothing).
        $this->admin()->post(route('calendar.event.store'), $this->form($f, ['topic' => self::TOPIC.' on', 'gcal_send_present' => 1, 'gcal_send' => 1]))->assertSessionHasNoErrors();
        $this->admin()->post(route('calendar.event.store'), $this->form($f, ['topic' => self::TOPIC.' off', 'gcal_send_present' => 1]))->assertSessionHasNoErrors();
        // A form without the switch (the legacy modal) keeps the default.
        $this->admin()->post(route('calendar.event.store'), $this->form($f, ['topic' => self::TOPIC.' modal']))->assertSessionHasNoErrors();

        $pk = fn (string $suffix) => (int) DB::table('timetable')->where('subject_topic', self::TOPIC.' '.$suffix)->value('pk');
        $this->assertTrue(GcalEventLink::sendsToGoogle($pk('on')));
        $this->assertFalse(GcalEventLink::sendsToGoogle($pk('off')));
        $this->assertTrue(GcalEventLink::sendsToGoogle($pk('modal')));
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $pk('off'));
    }

    public function test_the_edit_form_shows_and_changes_the_switch(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        GcalEventLink::setSendToGoogle($pk, false);

        $html = $this->admin()->get(route('calendar.event.edit.page', encrypt($pk)))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="gcal_send"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="gcal_send"[^>]*checked/', $html, 'shows as off');

        $this->admin()->post(route('calendar.event.update', encrypt($pk)), $this->form($f, ['gcal_send_present' => 1, 'gcal_send' => 1]))->assertSessionHasNoErrors();
        $this->assertTrue(GcalEventLink::sendsToGoogle($pk));
    }

    public function test_the_add_event_form_shows_the_switch_on_only_while_the_sync_is_on(): void
    {
        $html = $this->admin()->get(route('calendar.event.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="gcal_send"[^>]*checked/', $html, 'on by default');

        config(['gcal.enabled' => false]);
        $this->admin()->get(route('calendar.event.create'))->assertOk()->assertDontSee('id="gcal_send"', false);
    }
}
