<?php

namespace App\Services\GoogleCalendar;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * What one timetable session looks like on Google Calendar, independent of the
 * Google client library. Built from a timetable row (Phase 2) and turned into a
 * Google event by GoogleEventMapper.
 *
 * For an all-day session $start and $end are the first and the last day, both
 * included; the mapper converts that to Google's exclusive end date.
 */
final class CalendarEventPayload
{
    /** @var list<string> lower-cased, de-duplicated, valid addresses only */
    public readonly array $attendees;

    /**
     * @param  iterable<string|null>  $attendees
     */
    public function __construct(
        public readonly int $timetablePk,
        public readonly string $summary,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly bool $allDay = false,
        public readonly ?string $location = null,
        public readonly ?string $description = null,
        iterable $attendees = [],
    ) {
        if ($timetablePk <= 0) {
            throw new InvalidArgumentException('A calendar event needs the timetable row it came from.');
        }

        if ($allDay ? $end->startOfDay()->lt($start->startOfDay()) : $end->lte($start)) {
            throw new InvalidArgumentException(sprintf(
                'Timetable session %d ends (%s) before it starts (%s).',
                $timetablePk,
                $end->toIso8601String(),
                $start->toIso8601String()
            ));
        }

        $this->attendees = self::normaliseEmails($attendees);
    }

    /**
     * @param  iterable<string|null>  $emails
     * @return list<string>
     */
    public static function normaliseEmails(iterable $emails): array
    {
        $clean = [];
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $clean[$email] = true;
            }
        }

        $list = array_keys($clean);
        sort($list);

        return $list;
    }

    /**
     * A fingerprint of everything a guest can see, so an unchanged session is
     * not sent to Google again (and its guests are not emailed again).
     */
    public function contentHash(): string
    {
        return hash('sha256', json_encode([
            $this->summary,
            $this->allDay ? $this->start->toDateString() : $this->start->toIso8601String(),
            $this->allDay ? $this->end->toDateString() : $this->end->toIso8601String(),
            $this->allDay,
            $this->location,
            $this->description,
        ], JSON_UNESCAPED_UNICODE));
    }

    public function attendeesHash(): string
    {
        return hash('sha256', implode("\n", $this->attendees));
    }
}
