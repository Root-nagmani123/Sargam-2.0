<?php

namespace Tests\Feature;

use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalEventLink;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\Support\FakeCalendarGateway;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 4: the weekly share, the nightly reconcile and
 * their schedule.
 */
class GoogleCalendarCommandsTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }
    use GcalTimetableFixture;

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config([
            'gcal.enabled' => true,
            'gcal.pilot_course_ids' => [],
            'gcal.invite_students' => false,
            'gcal.calendar_id' => 'academy-calendar',
        ]);
    }

    private function on(CarbonImmutable $day, array $f, array $extra = []): int
    {
        return $this->gcalSession($f, $extra + ['START_DATE' => $day->toDateString(), 'END_DATE' => $day->toDateString()]);
    }

    /** @return list<int> timetable pks of the queued jobs */
    private function queuedPks(): array
    {
        return Queue::pushed(SyncTimetableEventJob::class)->map(fn ($job) => $job->timetablePk)->sort()->values()->all();
    }

    public function test_weekly_share_queues_next_weeks_sessions_only(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $nextMonday = CarbonImmutable::now('Asia/Kolkata')->next(CarbonImmutable::MONDAY);
        $monday = $this->on($nextMonday, $f);
        $sunday = $this->on($nextMonday->addDays(6), $f);
        $tooLate = $this->on($nextMonday->addDays(7), $f);
        $tooEarly = $this->on($nextMonday->subDay(), $f);

        $this->artisan('gcal:weekly-share')->assertExitCode(0);

        $queued = $this->queuedPks();
        $this->assertContains($monday, $queued);
        $this->assertContains($sunday, $queued);
        $this->assertNotContains($tooLate, $queued);
        $this->assertNotContains($tooEarly, $queued);
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($job) => $job->trigger === 'weekly');
    }

    public function test_weekly_share_now_syncs_in_process(): void
    {
        $google = new FakeCalendarGateway();
        $this->app->instance(GoogleCalendarGateway::class, $google);
        $f = $this->gcalFixture();
        $day = CarbonImmutable::parse('2031-04-15');
        $pk = $this->on($day, $f);

        $this->artisan('gcal:weekly-share', ['--from' => '2031-04-15', '--to' => '2031-04-15', '--now' => true])
            ->assertExitCode(0);

        $link = GcalEventLink::where('timetable_pk', $pk)->firstOrFail();
        $this->assertSame(GcalEventLink::STATUS_SYNCED, $link->status);
        $this->assertArrayHasKey($link->google_event_id, $google->events);
    }

    public function test_nothing_is_queued_while_switched_off(): void
    {
        Queue::fake();
        config(['gcal.enabled' => false]);
        $f = $this->gcalFixture();
        $this->on(CarbonImmutable::now('Asia/Kolkata')->next(CarbonImmutable::MONDAY), $f);

        $this->artisan('gcal:weekly-share')->assertExitCode(0);
        $this->artisan('gcal:reconcile')->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_reconcile_covers_the_window_moved_and_deleted_sessions_but_not_the_past(): void
    {
        Queue::fake();
        $f = $this->gcalFixture();
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        $tomorrow = $this->on($today->addDay(), $f);
        $farAheadOnGoogle = $this->on($today->addDays(40), $f);
        $farAheadNotOnGoogle = $this->on($today->addDays(41), $f);
        $pastOnGoogle = $this->on($today->subDays(3), $f);
        $deletedPk = (int) DB::table('timetable')->max('pk') + 5000;

        foreach ([$farAheadOnGoogle, $pastOnGoogle, $deletedPk] as $pk) {
            GcalEventLink::create([
                'timetable_pk' => $pk, 'google_calendar_id' => 'academy-calendar',
                'google_event_id' => 'ev'.$pk, 'status' => GcalEventLink::STATUS_SYNCED,
            ]);
        }
        GcalEventLink::create([
            'timetable_pk' => $deletedPk + 1, 'google_calendar_id' => 'academy-calendar',
            'google_event_id' => 'evx', 'status' => GcalEventLink::STATUS_CANCELLED,
        ]);

        $this->artisan('gcal:reconcile')->assertExitCode(0);

        $queued = $this->queuedPks();
        $this->assertContains($tomorrow, $queued);
        $this->assertContains($farAheadOnGoogle, $queued, 'moved far ahead: still updated');
        $this->assertContains($deletedPk, $queued, 'deleted row: cancelled');
        $this->assertNotContains($farAheadNotOnGoogle, $queued);
        $this->assertNotContains($pastOnGoogle, $queued);
        $this->assertNotContains($deletedPk + 1, $queued, 'already cancelled');
    }

    public function test_bad_dates_are_refused(): void
    {
        $this->artisan('gcal:weekly-share', ['--from' => '15-04-2031'])->assertExitCode(1);
        $this->artisan('gcal:weekly-share', ['--from' => '2031-04-15', '--to' => '2031-04-14'])->assertExitCode(1);
        $this->artisan('gcal:reconcile', ['--days' => 100])->assertExitCode(1);
    }

    public function test_the_schedule_runs_only_while_switched_on(): void
    {
        $events = collect(app(Schedule::class)->events());
        $find = fn (string $needle) => $events->first(fn ($e) => str_contains((string) $e->command, $needle));

        $weekly = $find('gcal:weekly-share');
        $reconcile = $find('gcal:reconcile');
        $worker = $find('--queue=gcal');
        $this->assertNotNull($weekly);
        $this->assertNotNull($reconcile);
        $this->assertNotNull($worker);
        $this->assertSame('0 18 * * 0', $weekly->expression);
        $this->assertSame('0 2 * * *', $reconcile->expression);

        config(['gcal.enabled' => false, 'gcal.queue.scheduler_worker' => true]);
        $this->assertFalse($weekly->filtersPass($this->app));
        $this->assertFalse($worker->filtersPass($this->app));

        config(['gcal.enabled' => true, 'gcal.queue.scheduler_worker' => false]);
        $this->assertTrue($weekly->filtersPass($this->app));
        $this->assertTrue($reconcile->filtersPass($this->app));
        $this->assertFalse($worker->filtersPass($this->app), 'the scheduler worker is opt-in');

        config(['gcal.queue.scheduler_worker' => true]);
        $this->assertTrue($worker->filtersPass($this->app));
    }
}
