<?php

namespace Tests\Feature;

use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalEventLink;
use App\Models\GcalShareLog;
use App\Models\User;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\Support\FakeCalendarGateway;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 7: the admin status page, retry and share log.
 */
class GoogleCalendarSyncAdminTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }
    use GcalTimetableFixture;

    private User $admin;

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config(['gcal.enabled' => true, 'gcal.pilot_course_ids' => []]);
        $this->admin = $this->userWithRole('Super Admin');
    }

    private function asAdmin()
    {
        return $this->as($this->admin, ['Super Admin']);
    }

    private function link(int $pk, string $status, array $extra = []): GcalEventLink
    {
        return GcalEventLink::create($extra + [
            'timetable_pk' => $pk,
            'google_calendar_id' => 'primary',
            'google_event_id' => $status === 'synced' ? 'evt'.$pk : null,
            'payload_hash' => $status === 'synced' ? 'hash' : null,
            'attendee_emails' => ['a@example.com', 'b@example.com'],
            'status' => $status,
            'attempts' => $status === 'failed' ? 1 : 0,
            'last_error' => $status === 'failed' ? 'GCAL-TEST Google said no' : null,
        ]);
    }

    public function test_the_page_lists_sessions_and_the_share_log(): void
    {
        $f = $this->gcalFixture();
        $failed = $this->gcalSession($f, ['subject_topic' => 'GCAL failed session']);
        $synced = $this->gcalSession($f, ['subject_topic' => 'GCAL synced session']);
        $this->link($failed, 'failed');
        $this->link($synced, 'synced');
        GcalShareLog::create(['timetable_pk' => $failed, 'email' => 'gcal-log-test@example.com', 'action' => 'create', 'status' => 'failed', 'trigger' => 'weekly', 'error_message' => 'GCAL-TEST quota', 'http_status' => 403]);

        $this->asAdmin()->get(route('calendar.gcal-sync.index', ['q' => 'GCAL']))
            ->assertOk()
            ->assertSee('GCAL failed session')
            ->assertSee('GCAL synced session')
            ->assertSee('GCAL-TEST Google said no')
            ->assertSee('Send again')
            ->assertSee('15 Apr 2031, 09:45 AM');

        $this->asAdmin()->get(route('calendar.gcal-sync.index', ['q' => 'GCAL', 'status' => 'failed']))
            ->assertOk()
            ->assertSee('GCAL failed session')
            ->assertDontSee('GCAL synced session');

        $this->asAdmin()->get(route('calendar.gcal-sync.index', ['tab' => 'log', 'q' => 'gcal-log-test']))
            ->assertOk()
            ->assertSee('gcal-log-test@example.com')
            ->assertSee('GCAL-TEST quota')
            ->assertSee('HTTP 403');
    }

    public function test_calendar_creation_links_to_the_page_while_a_sync_is_on(): void
    {
        $this->asAdmin()->get(route('calendar.index'))->assertOk()->assertSee(route('calendar.gcal-sync.index'), false);

        config(['gcal.enabled' => false, 'gcal.feed.enabled' => false]);
        $this->asAdmin()->get(route('calendar.index'))->assertOk()->assertDontSee(route('calendar.gcal-sync.index'), false);
    }

    public function test_someone_without_the_timetable_permission_is_refused(): void
    {
        $ot = $this->officerTrainee();

        $this->as($ot, [])->get(route('calendar.gcal-sync.index'))->assertForbidden();
        $this->as($ot, [])->post(route('calendar.gcal-sync.retry-failed'))->assertForbidden();
    }

    public function test_retry_queues_the_session_and_send_again_forces_an_update(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $failed = $this->gcalSession($f);
        $synced = $this->gcalSession($f);
        $this->link($failed, 'failed');
        $link = $this->link($synced, 'synced');

        $this->asAdmin()->post(route('calendar.gcal-sync.retry', $failed))->assertRedirect()->assertSessionHas('success');
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $failed && $j->trigger === 'retry' && $j->userId === (int) $this->admin->getKey());
        $this->assertSame('hash', $link->fresh()->payload_hash, 'a plain retry leaves a synced session alone');

        $this->asAdmin()->post(route('calendar.gcal-sync.retry', $synced), ['force' => 1])->assertRedirect();
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $synced);
        $this->assertNull($link->fresh()->payload_hash, 'send again clears the unchanged shortcut');

        $this->asAdmin()->post(route('calendar.gcal-sync.retry', 999999999))->assertNotFound();
    }

    public function test_retry_all_failed_queues_only_failed_sessions(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $failedA = $this->gcalSession($f);
        $failedB = $this->gcalSession($f);
        $synced = $this->gcalSession($f);
        $this->link($failedA, 'failed');
        $this->link($failedB, 'failed');
        $this->link($synced, 'synced');

        $this->asAdmin()->post(route('calendar.gcal-sync.retry-failed'))->assertRedirect()->assertSessionHas('success');

        Queue::assertPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $failedA);
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $failedB);
        Queue::assertNotPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $synced);
    }

    public function test_sync_upcoming_queues_the_next_fourteen_days(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $today = CarbonImmutable::now(config('gcal.timezone'));
        $soon = $this->gcalSession($f, ['START_DATE' => $today->addDays(2)->toDateString(), 'END_DATE' => $today->addDays(2)->toDateString()]);
        $later = $this->gcalSession($f, ['START_DATE' => $today->addDays(20)->toDateString(), 'END_DATE' => $today->addDays(20)->toDateString()]);

        $this->asAdmin()->post(route('calendar.gcal-sync.sync-upcoming'))->assertRedirect()->assertSessionHas('success');

        Queue::assertPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $soon && $j->trigger === 'manual');
        Queue::assertNotPushed(SyncTimetableEventJob::class, fn ($j) => $j->timetablePk === $later);
    }

    public function test_nothing_is_queued_while_the_sync_is_off(): void
    {
        Queue::fake();
        config(['gcal.enabled' => false]);
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $this->link($pk, 'failed');

        $this->asAdmin()->post(route('calendar.gcal-sync.retry', $pk))->assertRedirect()->assertSessionHas('error');
        $this->asAdmin()->post(route('calendar.gcal-sync.retry-failed'))->assertSessionHas('error');
        $this->asAdmin()->get(route('calendar.gcal-sync.index'))->assertOk()->assertDontSee('>Retry</button>', false);
        Queue::assertNothingPushed();
    }

    public function test_check_connection_reports_what_google_says(): void
    {
        $this->app->instance(GoogleCalendarGateway::class, $fake = new FakeCalendarGateway());

        $this->asAdmin()->post(route('calendar.gcal-sync.check-connection'))->assertSessionHas('success');

        $fake->failNextWith(new GoogleCalendarException('Token has been revoked', 401, 'authError'));
        $this->asAdmin()->post(route('calendar.gcal-sync.check-connection'))
            ->assertSessionHas('error', 'Google could not be reached: Token has been revoked');
    }

    public function test_the_log_downloads_as_csv_with_its_filters(): void
    {
        GcalShareLog::create(['email' => '=gcal-csv@example.com', 'action' => 'share', 'status' => 'failed', 'trigger' => 'manual', 'error_message' => 'GCAL-CSV boom']);
        GcalShareLog::create(['email' => 'gcal-csv-ok@example.com', 'action' => 'share', 'status' => 'success', 'trigger' => 'manual']);

        $csv = $this->asAdmin()->get(route('calendar.gcal-sync.log.export', ['q' => 'gcal-csv', 'status' => 'failed']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('"Logged at","Session #"', $csv);
        $this->assertStringContainsString("'=gcal-csv@example.com", $csv, 'a formula-looking cell is kept as text');
        $this->assertStringContainsString('GCAL-CSV boom', $csv);
        $this->assertStringNotContainsString('gcal-csv-ok@example.com', $csv);
    }
}
