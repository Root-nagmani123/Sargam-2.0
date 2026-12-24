<?php

namespace Tests\Feature;

use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalEventLink;
use App\Models\GcalShareLog;
use App\Services\GoogleCalendar\AttendeeResolver;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\Support\FakeCalendarGateway;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 3: faculty invitations. Each session's event is
 * created, updated, left alone or cancelled to match the timetable, and every
 * outcome is logged. Google is the in-memory FakeCalendarGateway.
 */
class GoogleCalendarSyncServiceTest extends TestCase
{
    use RollsBackAgainstAppDatabase;
    use GcalTimetableFixture;

    private FakeCalendarGateway $google;

    private function sync(bool $enabled = true): TimetableSyncService
    {
        $this->google ??= new FakeCalendarGateway();

        return new TimetableSyncService(
            new SessionPayloadBuilder(new AttendeeResolver(false), 'Asia/Kolkata'),
            $this->google,
            'academy-calendar',
            $enabled
        );
    }

    private function facultyEmails(array $f): array
    {
        return collect($f['faculty'])->map(fn ($e) => strtolower(trim($e)))->sort()->values()->all();
    }

    public function test_first_sync_invites_the_faculty_and_logs_each_one(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $counts = $this->sync()->syncSessions([$pk], TimetableSyncService::TRIGGER_WEEKLY);

        $this->assertSame(1, $counts['created']);
        $link = GcalEventLink::where('timetable_pk', $pk)->firstOrFail();
        $this->assertSame(GcalEventLink::STATUS_SYNCED, $link->status);
        $this->assertSame($this->facultyEmails($f), $this->google->events[$link->google_event_id]->attendees, 'faculty only; trainees use the feed');
        $this->assertSame(
            $this->facultyEmails($f),
            GcalShareLog::where('timetable_pk', $pk)->where('action', 'create')->where('status', 'success')->orderBy('email')->pluck('email')->all()
        );
        $this->assertSame('2031-04-14', GcalShareLog::where('timetable_pk', $pk)->value('week_start')->toDateString());
    }

    public function test_an_unchanged_session_makes_no_google_call(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $this->sync()->syncSessions([$pk], 'weekly');
        $calls = count($this->google->calls);

        $counts = $this->sync()->syncSessions([$pk], 'reconcile');

        $this->assertSame(1, $counts['unchanged']);
        $this->assertCount($calls, $this->google->calls);
    }

    public function test_a_rescheduled_session_updates_the_same_event(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $this->sync()->syncSessions([$pk], 'weekly');
        $eventId = GcalEventLink::where('timetable_pk', $pk)->value('google_event_id');

        DB::table('timetable')->where('pk', $pk)->update(['class_session' => '02:00 PM - 03:00 PM']);
        $counts = $this->sync()->syncSessions([$pk], 'edit');

        $this->assertSame(1, $counts['updated']);
        $this->assertSame(['update', $eventId], end($this->google->calls));
        $this->assertSame('14:00', $this->google->events[$eventId]->start->format('H:i'));
    }

    public function test_a_deleted_session_is_cancelled_for_every_guest(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $this->sync()->syncSessions([$pk], 'weekly');
        $eventId = GcalEventLink::where('timetable_pk', $pk)->value('google_event_id');

        DB::table('course_group_timetable_mapping')->where('timetable_pk', $pk)->delete();
        DB::table('timetable')->where('pk', $pk)->delete();
        $counts = $this->sync()->syncSessions([$pk], 'edit');

        $this->assertSame(1, $counts['cancelled']);
        $this->assertArrayNotHasKey($eventId, $this->google->events);
        $this->assertSame(GcalEventLink::STATUS_CANCELLED, GcalEventLink::where('timetable_pk', $pk)->value('status'));
        $this->assertSame(
            $this->facultyEmails($f),
            GcalShareLog::where('timetable_pk', $pk)->where('action', 'cancel')->orderBy('email')->pluck('email')->all()
        );
    }

    public function test_an_event_deleted_on_google_by_hand_is_made_again(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $this->sync()->syncSessions([$pk], 'weekly');
        $old = GcalEventLink::where('timetable_pk', $pk)->value('google_event_id');
        unset($this->google->events[$old]);

        DB::table('timetable')->where('pk', $pk)->update(['subject_topic' => 'Renamed']);
        $counts = $this->sync()->syncSessions([$pk], 'edit');

        $this->assertSame(1, $counts['created']);
        $new = GcalEventLink::where('timetable_pk', $pk)->value('google_event_id');
        $this->assertNotSame($old, $new);
        $this->assertSame('Renamed', $this->google->events[$new]->summary);
    }

    public function test_a_permanent_google_error_is_recorded_and_the_batch_carries_on(): void
    {
        $f = $this->gcalFixture();
        $bad = $this->gcalSession($f);
        $good = $this->gcalSession($f, ['subject_topic' => 'Second']);
        $this->sync();
        $this->google->failNextWith(new GoogleCalendarException('Bad request', 400, 'invalid'));

        $counts = $this->sync()->syncSessions([$bad, $good], 'weekly');

        $this->assertSame(1, $counts['failed']);
        $this->assertSame(1, $counts['created']);
        $link = GcalEventLink::where('timetable_pk', $bad)->firstOrFail();
        $this->assertSame(GcalEventLink::STATUS_FAILED, $link->status);
        $this->assertSame(1, $link->attempts);
        $this->assertSame(2, GcalShareLog::where('timetable_pk', $bad)->where('status', 'failed')->where('http_status', 400)->count());
    }

    public function test_a_retryable_google_error_is_rethrown_for_the_queue(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $this->sync();
        $this->google->failNextWith(new GoogleCalendarException('Slow down', 429, null, true));

        try {
            $this->sync()->syncSessions([$pk], 'weekly');
            $this->fail('A rate limit must reach the queue job so it retries.');
        } catch (GoogleCalendarException $e) {
            $this->assertTrue($e->retryable);
        }

        $link = GcalEventLink::where('timetable_pk', $pk)->firstOrFail();
        $this->assertSame(1, $link->attempts);
        $this->assertSame(0, GcalShareLog::where('timetable_pk', $pk)->where('status', 'failed')->count(), 'not failed yet: it will be retried');
    }

    public function test_an_unreadable_session_is_logged_once_not_every_night(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f, ['class_session' => 'TBD']);

        $this->sync()->syncSessions([$pk], 'weekly');
        $this->sync()->syncSessions([$pk], 'reconcile');

        $this->assertSame(1, GcalShareLog::where('timetable_pk', $pk)->where('status', 'skipped')->count());
        $this->assertSame([], $this->google->calls);
    }

    public function test_nothing_happens_while_the_sync_is_switched_off(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $this->sync(enabled: false)->syncSessions([$pk], 'weekly');

        $this->assertSame([], $this->google->calls);
        $this->assertFalse(GcalEventLink::where('timetable_pk', $pk)->exists());
    }

    public function test_jobs_go_to_the_calendar_queue_only_when_switched_on(): void
    {
        Queue::fake();
        config(['gcal.enabled' => false, 'gcal.queue.connection' => 'database', 'gcal.queue.name' => 'gcal']);
        $this->assertSame(0, SyncTimetableEventJob::dispatchFor([1, 2], 'weekly'));

        config(['gcal.enabled' => true]);
        $this->assertSame(2, SyncTimetableEventJob::dispatchFor([1, 2, 0], 'weekly'));

        Queue::assertPushed(SyncTimetableEventJob::class, fn ($job) => $job->connection === 'database' && $job->queue === 'gcal');
        Queue::assertPushed(SyncTimetableEventJob::class, 2);
    }
}
