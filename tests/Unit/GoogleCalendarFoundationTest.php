<?php

namespace Tests\Unit;

use App\Services\GoogleCalendar\CalendarEventPayload;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleEventMapper;
use App\Services\GoogleCalendar\OAuthTokenStore;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Google Calendar sync, Phase 1: the payload, the Google event it maps to,
 * error classification and the encrypted token file. No application boot,
 * no database, no network.
 */
class GoogleCalendarFoundationTest extends TestCase
{
    private function payload(array $overrides = []): CalendarEventPayload
    {
        $args = $overrides + [
            'timetablePk' => 42,
            'summary' => 'Public Policy',
            'start' => CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Kolkata'),
            'end' => CarbonImmutable::parse('2026-12-28 11:00', 'Asia/Kolkata'),
            'allDay' => false,
            'location' => 'Sampoornanand Auditorium',
            'description' => 'Faculty: Dr. A',
            'attendees' => [],
        ];

        return new CalendarEventPayload(...$args);
    }

    public function test_attendees_are_trimmed_lower_cased_deduplicated_and_invalid_ones_dropped(): void
    {
        $payload = $this->payload(['attendees' => [
            ' OT.One@Gmail.com ', 'ot.one@gmail.com', 'faculty@nic.in', '', null, 'not-an-email', 'a@b',
        ]]);

        $this->assertSame(['faculty@nic.in', 'ot.one@gmail.com'], $payload->attendees);
    }

    public function test_a_timed_session_must_end_after_it_starts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->payload(['end' => CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Kolkata')]);
    }

    public function test_a_one_day_all_day_session_is_valid(): void
    {
        $day = CarbonImmutable::parse('2026-12-28', 'Asia/Kolkata');

        $payload = $this->payload(['start' => $day, 'end' => $day, 'allDay' => true]);

        $this->assertTrue($payload->allDay);
    }

    public function test_content_hash_ignores_guest_order_and_changes_with_what_guests_see(): void
    {
        $a = $this->payload(['attendees' => ['x@nic.in', 'y@nic.in']]);
        $b = $this->payload(['attendees' => ['y@nic.in', 'x@nic.in']]);
        $moved = $this->payload(['location' => 'Room 2']);

        $this->assertSame($a->contentHash(), $b->contentHash());
        $this->assertSame($a->attendeesHash(), $b->attendeesHash());
        $this->assertNotSame($a->contentHash(), $moved->contentHash());
    }

    public function test_mapper_hides_the_guest_list_and_tags_the_timetable_row(): void
    {
        $event = (new GoogleEventMapper('Asia/Kolkata'))
            ->toGoogleEvent($this->payload(['attendees' => ['ot@gmail.com']]));

        $this->assertFalse($event->getGuestsCanSeeOtherGuests());
        $this->assertFalse($event->getGuestsCanInviteOthers());
        $this->assertFalse($event->getGuestsCanModify());
        $this->assertSame(['sargam_timetable_pk' => '42'], $event->getExtendedProperties()->getPrivate());
        $this->assertSame('ot@gmail.com', $event->getAttendees()[0]->getEmail());
        $this->assertSame('2026-12-28T10:00:00+05:30', $event->getStart()->getDateTime());
        $this->assertSame('Asia/Kolkata', $event->getStart()->getTimeZone());
    }

    public function test_mapper_gives_all_day_sessions_googles_exclusive_end_date(): void
    {
        $event = (new GoogleEventMapper('Asia/Kolkata'))->toGoogleEvent($this->payload([
            'start' => CarbonImmutable::parse('2026-12-28', 'Asia/Kolkata'),
            'end' => CarbonImmutable::parse('2026-12-29', 'Asia/Kolkata'),
            'allDay' => true,
        ]));

        $this->assertSame('2026-12-28', $event->getStart()->getDate());
        $this->assertSame('2026-12-30', $event->getEnd()->getDate());
        $this->assertNull($event->getStart()->getDateTime());
    }

    /**
     * @dataProvider retryCases
     */
    public function test_retryable_errors_are_told_apart_from_permanent_ones(int $status, ?string $reason, bool $retryable): void
    {
        $this->assertSame($retryable, GoogleCalendarException::isRetryable($status, $reason));
    }

    public static function retryCases(): array
    {
        return [
            'too many requests' => [429, null, true],
            'google outage' => [503, null, true],
            'per-user rate limit' => [403, 'userRateLimitExceeded', true],
            'forbidden for real' => [403, 'forbidden', false],
            'bad credentials' => [401, 'authError', false],
            'bad request' => [400, 'invalid', false],
            'not found' => [404, 'notFound', false],
        ];
    }

    public function test_google_errors_are_classified_and_404_counts_as_gone(): void
    {
        $google = new \Google\Service\Exception(
            json_encode(['error' => ['message' => 'Not Found']]),
            404,
            null,
            [['reason' => 'notFound']]
        );

        $e = GoogleCalendarException::fromThrowable($google);

        $this->assertSame(404, $e->httpStatus);
        $this->assertSame('notFound', $e->reason);
        $this->assertFalse($e->retryable);
        $this->assertTrue($e->isGone());
        $this->assertStringContainsString('Not Found', $e->getMessage());
    }

    public function test_token_store_round_trips_and_keeps_the_file_unreadable_without_the_key(): void
    {
        $path = sys_get_temp_dir().'/gcal-test-'.bin2hex(random_bytes(4)).'/token.enc';
        $store = new OAuthTokenStore($path, new Encrypter(random_bytes(32), 'aes-256-cbc'));

        $this->assertNull($store->get());

        $store->put(['access_token' => 'a', 'refresh_token' => 'secret-refresh']);

        $this->assertSame('secret-refresh', $store->get()['refresh_token']);
        $this->assertStringNotContainsString('secret-refresh', file_get_contents($path));

        $other = new OAuthTokenStore($path, new Encrypter(random_bytes(32), 'aes-256-cbc'));
        try {
            $other->get();
            $this->fail('A token encrypted with another key must not be readable.');
        } catch (GoogleCalendarException $e) {
            $this->assertSame('notConfigured', $e->reason);
        } finally {
            $store->forget();
            @rmdir(dirname($path));
        }

        $this->assertFalse($store->exists());
    }
}
