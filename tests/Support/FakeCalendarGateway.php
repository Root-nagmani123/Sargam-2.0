<?php

namespace Tests\Support;

use App\Services\GoogleCalendar\CalendarEventPayload;
use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleCalendarGateway;

/**
 * In-memory Google Calendar for tests. Bind it with
 * $this->app->instance(GoogleCalendarGateway::class, $fake = new FakeCalendarGateway()).
 */
class FakeCalendarGateway implements GoogleCalendarGateway
{
    /** @var array<string, CalendarEventPayload> */
    public array $events = [];

    /** @var list<array{0: string, 1: string}> [method, event id] in call order */
    public array $calls = [];

    private ?GoogleCalendarException $nextFailure = null;

    private int $sequence = 0;

    public function failNextWith(GoogleCalendarException $e): void
    {
        $this->nextFailure = $e;
    }

    public function insertEvent(CalendarEventPayload $payload): string
    {
        $this->throwIfFailing();
        $id = 'fake'.(++$this->sequence);
        $this->events[$id] = $payload;
        $this->calls[] = ['insert', $id];

        return $id;
    }

    public function updateEvent(string $eventId, CalendarEventPayload $payload): void
    {
        $this->throwIfFailing();
        if (! isset($this->events[$eventId])) {
            throw new GoogleCalendarException('Not found', 404, 'notFound');
        }
        $this->events[$eventId] = $payload;
        $this->calls[] = ['update', $eventId];
    }

    public function deleteEvent(string $eventId): void
    {
        $this->throwIfFailing();
        unset($this->events[$eventId]);
        $this->calls[] = ['delete', $eventId];
    }

    public function checkConnection(): array
    {
        $this->throwIfFailing();

        return ['calendar_id' => 'fake', 'summary' => 'Fake calendar', 'time_zone' => 'Asia/Kolkata'];
    }

    private function throwIfFailing(): void
    {
        if ($this->nextFailure) {
            $e = $this->nextFailure;
            $this->nextFailure = null;
            throw $e;
        }
    }
}
