<?php

namespace App\Services\GoogleCalendar;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * CalendarEventPayloads → an iCalendar (RFC 5545) document for a subscription
 * feed. Timed events are written in UTC, so no VTIMEZONE block is needed; each
 * event's UID is stable per timetable row, so a calendar app updates a changed
 * session in place, and a session missing from the next fetch disappears.
 */
class IcsCalendarWriter
{
    public function __construct(
        private readonly string $uidDomain,
        private readonly string $prodId = '-//Sargam//My Timetable//EN',
    ) {
    }

    /**
     * @param  iterable<CalendarEventPayload>  $events
     */
    public function render(string $calendarName, string $timezone, iterable $events, ?CarbonInterface $now = null): string
    {
        $stamp = $this->utc($now ?? CarbonImmutable::now());

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:'.$this->prodId,
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.$this->text($calendarName),
            'X-WR-TIMEZONE:'.$timezone,
            // Hints only: Google Calendar refreshes on its own schedule.
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ];

        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:timetable-'.$event->timetablePk.'@'.$this->uidDomain;
            $lines[] = 'DTSTAMP:'.$stamp;

            if ($event->allDay) {
                $lines[] = 'DTSTART;VALUE=DATE:'.$event->start->format('Ymd');
                // iCalendar's all-day end, like Google's, is exclusive.
                $lines[] = 'DTEND;VALUE=DATE:'.$event->end->addDay()->format('Ymd');
            } else {
                $lines[] = 'DTSTART:'.$this->utc($event->start);
                $lines[] = 'DTEND:'.$this->utc($event->end);
            }

            $lines[] = 'SUMMARY:'.$this->text($event->summary);
            if ($event->location !== null) {
                $lines[] = 'LOCATION:'.$this->text($event->location);
            }
            if ($event->description !== null) {
                $lines[] = 'DESCRIPTION:'.$this->text($event->description);
            }
            $lines[] = 'STATUS:CONFIRMED';
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([$this, 'fold'], $lines))."\r\n";
    }

    private function utc(CarbonInterface $time): string
    {
        return CarbonImmutable::instance($time)->utc()->format('Ymd\THis\Z');
    }

    /** RFC 5545 TEXT escaping. */
    private function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /**
     * Lines longer than 75 octets continue on the next line after one space,
     * never splitting a UTF-8 character.
     */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $current = '';
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out .= $current."\r\n ";
                $current = '';
                $limit = 74; // the leading space counts
            }
            $current .= $char;
        }

        return $out.$current;
    }
}
