<?php

namespace App\Services\GoogleCalendar;

use Google\Service\Calendar;
use Throwable;

/**
 * GoogleCalendarGateway over the real Google Calendar API.
 */
class GoogleApiCalendarGateway implements GoogleCalendarGateway
{
    private ?Calendar $service = null;

    public function __construct(
        private readonly GoogleClientFactory $clients,
        private readonly GoogleEventMapper $mapper,
        private readonly string $calendarId,
        private readonly string $sendUpdates = 'all',
    ) {
    }

    public function insertEvent(CalendarEventPayload $payload): string
    {
        $created = $this->call(fn (Calendar $calendar) => $calendar->events->insert(
            $this->calendarId,
            $this->mapper->toGoogleEvent($payload),
            ['sendUpdates' => $this->sendUpdates]
        ));

        $id = (string) $created->getId();
        if ($id === '') {
            throw new GoogleCalendarException("Google created timetable session {$payload->timetablePk} but returned no event id.");
        }

        return $id;
    }

    public function updateEvent(string $eventId, CalendarEventPayload $payload): void
    {
        // update(), not patch(): the event is ours and carries no field we do
        // not set, so a full replace leaves nothing stale behind.
        $this->call(fn (Calendar $calendar) => $calendar->events->update(
            $this->calendarId,
            $eventId,
            $this->mapper->toGoogleEvent($payload),
            ['sendUpdates' => $this->sendUpdates]
        ));
    }

    public function deleteEvent(string $eventId): void
    {
        try {
            $this->call(fn (Calendar $calendar) => $calendar->events->delete(
                $this->calendarId,
                $eventId,
                ['sendUpdates' => $this->sendUpdates]
            ));
        } catch (GoogleCalendarException $e) {
            if (! $e->isGone()) {
                throw $e;
            }
        }
    }

    public function checkConnection(): array
    {
        // events.list is within the calendar.events scope and its response
        // carries the calendar's own name and time zone.
        $events = $this->call(fn (Calendar $calendar) => $calendar->events->listEvents(
            $this->calendarId,
            ['maxResults' => 1]
        ));

        return [
            'calendar_id' => $this->calendarId,
            'summary' => $events->getSummary(),
            'time_zone' => $events->getTimeZone(),
        ];
    }

    /**
     * @template T
     *
     * @param  callable(Calendar): T  $fn
     * @return T
     */
    private function call(callable $fn)
    {
        try {
            $this->service ??= new Calendar($this->clients->make());

            return $fn($this->service);
        } catch (Throwable $e) {
            throw GoogleCalendarException::fromThrowable($e);
        }
    }
}
