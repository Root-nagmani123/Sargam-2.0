<?php

namespace Tests\Feature;

use App\Models\GcalShareTarget;
use App\Services\GoogleCalendar\FeedTokenService;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 3: an Officer Trainee's subscription feed.
 */
class GoogleCalendarFeedTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }
    use GcalTimetableFixture;

    protected function setUp(): void
    {
        // The trait's setUp opens the transaction everything here rolls back in;
        // a plain parent::setUp() would skip it and leave the rows behind.
        $this->openRollbackTransaction();
        config(['gcal.feed.enabled' => true, 'gcal.pilot_course_ids' => [], 'gcal.feed.cache_minutes' => 1]);
        Cache::flush();
    }

    private function upcomingDay(): string
    {
        return CarbonImmutable::now('Asia/Kolkata')->addDays(3)->toDateString();
    }

    public function test_a_trainee_feed_lists_their_sessions(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f, ['START_DATE' => $this->upcomingDay(), 'END_DATE' => $this->upcomingDay()]);
        $token = app(FeedTokenService::class)->tokenFor(GcalShareTarget::PERSON_STUDENT, array_key_first($f['members']));

        $response = $this->get('/api/calendar-feed/'.$token.'.ics');

        $response->assertOk();
        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $body);
        $this->assertStringContainsString('UID:timetable-'.$pk.'@', $body);
        $this->assertStringContainsString('SUMMARY:GCAL test session', $body);
        // 09:45 IST is 04:15 UTC.
        $this->assertStringContainsString('DTSTART:'.str_replace('-', '', $this->upcomingDay()).'T041500Z', $body);
        $this->assertStringNotContainsString('@', explode('UID:', $body, 2)[0] ?? '', 'no address before the first event');
    }

    public function test_another_trainee_does_not_get_the_session(): void
    {
        $f = $this->gcalFixture();
        if (! $f['outsider']) {
            $this->markTestSkipped('needs a student outside the group');
        }
        $pk = $this->gcalSession($f, ['START_DATE' => $this->upcomingDay(), 'END_DATE' => $this->upcomingDay()]);
        $token = app(FeedTokenService::class)->tokenFor(GcalShareTarget::PERSON_STUDENT, $f['outsider']);

        $this->get('/api/calendar-feed/'.$token.'.ics')
            ->assertOk()
            ->assertDontSee('UID:timetable-'.$pk.'@', false);
    }

    public function test_unknown_revoked_and_faculty_tokens_all_get_the_same_404(): void
    {
        $tokens = app(FeedTokenService::class);
        $revoked = $tokens->tokenFor(GcalShareTarget::PERSON_STUDENT, 999999001);
        $fresh = $tokens->regenerate(GcalShareTarget::PERSON_STUDENT, 999999001);
        $faculty = $tokens->tokenFor(GcalShareTarget::PERSON_FACULTY, 999999002);

        $this->assertNotSame($revoked, $fresh);
        $this->get('/api/calendar-feed/'.$revoked.'.ics')->assertNotFound();
        $this->get('/api/calendar-feed/'.str_repeat('a', 40).'.ics')->assertNotFound();
        $this->get('/api/calendar-feed/'.$faculty.'.ics')->assertNotFound();
        $this->get('/api/calendar-feed/'.$fresh.'.ics')->assertOk();
    }

    public function test_the_link_is_stable_until_regenerated(): void
    {
        $tokens = app(FeedTokenService::class);

        $this->assertSame(
            $tokens->tokenFor(GcalShareTarget::PERSON_STUDENT, 999999003),
            $tokens->tokenFor(GcalShareTarget::PERSON_STUDENT, 999999003)
        );
    }

    public function test_the_feed_is_off_unless_enabled(): void
    {
        $token = app(FeedTokenService::class)->tokenFor(GcalShareTarget::PERSON_STUDENT, 999999004);
        config(['gcal.feed.enabled' => false]);

        $this->get('/api/calendar-feed/'.$token.'.ics')->assertNotFound();
    }

    public function test_a_token_is_rate_limited_per_minute(): void
    {
        config(['gcal.feed.rate_limit' => 2]);
        $token = app(FeedTokenService::class)->tokenFor(GcalShareTarget::PERSON_STUDENT, 999999005);

        $this->get('/api/calendar-feed/'.$token.'.ics')->assertOk();
        $this->get('/api/calendar-feed/'.$token.'.ics')->assertOk();
        $this->get('/api/calendar-feed/'.$token.'.ics')->assertStatus(429);
    }

    public function test_the_per_address_api_throttle_does_not_apply(): void
    {
        $route = Route::getRoutes()->getByName('gcal.feed');
        $middleware = app('router')->gatherRouteMiddleware($route);

        foreach ($middleware as $m) {
            $this->assertStringNotContainsString(ThrottleRequests::class, is_string($m) ? $m : get_class($m));
        }
    }
}
