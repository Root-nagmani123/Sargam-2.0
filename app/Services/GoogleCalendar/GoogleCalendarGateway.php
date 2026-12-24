<?php

namespace App\Services\GoogleCalendar;

/**
 * The only door to Google Calendar. Everything above it (sync service, jobs,
 * commands) talks to this interface, so tests run against
 * Tests\Support\FakeCalendarGateway and never reach Google.
 *
 * Every method throws GoogleCalendarException on failure.
 */
interface GoogleCalendarGateway
{
    /** Create the event and return Google's event id. */
    public function insertEvent(CalendarEventPayload $payload): string;

    /** Replace the event's details and guest list. */
    public function updateEvent(string $eventId, CalendarEventPayload $payload): void;

    /** Cancel the event for every guest. An event already gone is not an error. */
    public function deleteEvent(string $eventId): void;

    /**
     * Prove the credentials can reach the configured calendar.
     *
     * @return array{calendar_id: string, summary: ?string, time_zone: ?string}
     */
    public function checkConnection(): array;
}
