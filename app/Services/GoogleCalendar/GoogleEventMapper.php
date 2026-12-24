<?php

namespace App\Services\GoogleCalendar;

use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventAttendee;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Calendar\EventExtendedProperties;
use Google\Service\Calendar\EventReminders;

/**
 * CalendarEventPayload → Google\Service\Calendar\Event. No network.
 */
class GoogleEventMapper
{
    /** Private extended property that ties a Google event back to its timetable row. */
    public const TIMETABLE_PK_PROPERTY = 'sargam_timetable_pk';

    /** @param  list<string>  $onlyEmails  test mode (GCAL_ONLY_EMAILS); empty: every guest */
    public function __construct(private readonly string $timezone, private readonly array $onlyEmails = [])
    {
    }

    public function toGoogleEvent(CalendarEventPayload $payload): Event
    {
        $event = new Event();
        $event->setSummary($payload->summary);
        $event->setLocation($payload->location);
        $event->setDescription($payload->description);
        $event->setStatus('confirmed');

        [$start, $end] = $this->times($payload);
        $event->setStart($start);
        $event->setEnd($end);

        // Last guard of test mode (GCAL_ONLY_EMAILS): nobody else reaches Google.
        $event->setAttendees(array_map(function (string $email) {
            $attendee = new EventAttendee();
            $attendee->setEmail($email);

            return $attendee;
        }, RecipientAllowlist::filter($payload->attendees, $this->onlyEmails)));

        // One session's guests are trainees of several groups and their faculty:
        // nobody should see everybody else's address, add people, or edit it.
        $event->setGuestsCanSeeOtherGuests(false);
        $event->setGuestsCanInviteOthers(false);
        $event->setGuestsCanModify(false);

        $reminders = new EventReminders();
        $reminders->setUseDefault(true);
        $event->setReminders($reminders);

        $properties = new EventExtendedProperties();
        $properties->setPrivate([self::TIMETABLE_PK_PROPERTY => (string) $payload->timetablePk]);
        $event->setExtendedProperties($properties);

        return $event;
    }

    /**
     * @return array{0: EventDateTime, 1: EventDateTime}
     */
    private function times(CalendarEventPayload $payload): array
    {
        $start = new EventDateTime();
        $end = new EventDateTime();

        if ($payload->allDay) {
            // Google's all-day end date is exclusive.
            $start->setDate($payload->start->toDateString());
            $end->setDate($payload->end->addDay()->toDateString());

            return [$start, $end];
        }

        $start->setDateTime($payload->start->setTimezone($this->timezone)->toRfc3339String());
        $start->setTimeZone($this->timezone);
        $end->setDateTime($payload->end->setTimezone($this->timezone)->toRfc3339String());
        $end->setTimeZone($this->timezone);

        return [$start, $end];
    }
}
