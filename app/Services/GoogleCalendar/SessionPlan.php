<?php

namespace App\Services\GoogleCalendar;

/**
 * What should happen to one timetable session on Google Calendar.
 *
 *   sync    the event should exist and look like $payload
 *   cancel  the event should not exist (row deleted, or inactive when
 *           GCAL_SKIP_INACTIVE is on)
 *   skip    leave Google alone and record why (outside the pilot, or the
 *           session's time cannot be read)
 */
final class SessionPlan
{
    public const SYNC = 'sync';
    public const CANCEL = 'cancel';
    public const SKIP = 'skip';

    private function __construct(
        public readonly int $timetablePk,
        public readonly string $action,
        public readonly ?CalendarEventPayload $payload = null,
        public readonly ?SessionAttendees $attendees = null,
        public readonly ?string $reason = null,
        // A skip that is expected and needs nobody's attention (outside the pilot):
        // not written to the status log.
        public readonly bool $quiet = false,
    ) {
    }

    public static function sync(CalendarEventPayload $payload, SessionAttendees $attendees): self
    {
        return new self($payload->timetablePk, self::SYNC, $payload, $attendees);
    }

    public static function cancel(int $timetablePk, string $reason): self
    {
        return new self($timetablePk, self::CANCEL, null, null, $reason);
    }

    public static function skip(int $timetablePk, string $reason, bool $quiet = false): self
    {
        return new self($timetablePk, self::SKIP, null, null, $reason, $quiet);
    }
}
