<?php

namespace Tests\Feature;

use App\Jobs\SyncTimetableEventJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 5: creating, editing or deleting a session on the
 * timetable screens queues that session's calendar sync, and a calendar
 * problem never fails the timetable save.
 */
class GoogleCalendarTimetableHooksTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }
    use GcalTimetableFixture;

    private const TOPIC = 'GCAL hook test session';

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config(['gcal.enabled' => true, 'gcal.queue.connection' => 'database', 'gcal.queue.name' => 'gcal']);
    }

    private function form(array $f): array
    {
        [$teaching] = array_keys($f['faculty']);

        return [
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

    public function test_creating_a_session_queues_its_sync_with_the_new_pk(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();

        $this->admin()->post(route('calendar.event.store'), $this->form($f))->assertSessionHasNoErrors();

        $pk = (int) DB::table('timetable')->where('subject_topic', self::TOPIC)->value('pk');
        $this->assertGreaterThan(0, $pk, 'the session was saved');
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($job) => $job->timetablePk === $pk && $job->trigger === 'edit');
    }

    public function test_editing_a_session_queues_its_sync(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $this->admin()
            ->post(route('calendar.event.update', encrypt($pk)), ['topic' => 'Moved'] + $this->form($f))
            ->assertSessionHasNoErrors();

        $this->assertSame('Moved', DB::table('timetable')->where('pk', $pk)->value('subject_topic'));
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($job) => $job->timetablePk === $pk);
    }

    public function test_deleting_a_session_queues_its_sync_so_the_event_is_cancelled(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $this->admin()->delete(route('calendar.event.delete', $pk))->assertOk()->assertJson(['status' => 'success']);

        $this->assertFalse(DB::table('timetable')->where('pk', $pk)->exists());
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($job) => $job->timetablePk === $pk);
    }

    public function test_nothing_is_queued_while_the_sync_is_switched_off(): void
    {
        Queue::fake();
        config(['gcal.enabled' => false]);
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $this->admin()->delete(route('calendar.event.delete', $pk))->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_a_broken_calendar_queue_does_not_fail_the_timetable_save(): void
    {
        config(['gcal.queue.connection' => 'not-configured']);
        Log::spy();
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $this->admin()->delete(route('calendar.event.delete', $pk))->assertOk()->assertJson(['status' => 'success']);

        $this->assertFalse(DB::table('timetable')->where('pk', $pk)->exists(), 'the delete still happened');
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'timetable session '.$pk));
    }
}
