<?php

namespace Tests\Unit;

use App\Services\GoogleCalendar\CalendarEventPayload;
use App\Services\GoogleCalendar\IcsCalendarWriter;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * The subscription feed's iCalendar output. Pure; no application boot.
 */
class IcsCalendarWriterTest extends TestCase
{
    private function render(array $events): string
    {
        return (new IcsCalendarWriter('sargam.example'))->render(
            'My Timetable',
            'Asia/Kolkata',
            $events,
            CarbonImmutable::parse('2026-12-24 12:00:00', 'UTC')
        );
    }

    private function event(array $overrides = []): CalendarEventPayload
    {
        return new CalendarEventPayload(...($overrides + [
            'timetablePk' => 7,
            'summary' => 'Ethics; Law, and Order',
            'start' => CarbonImmutable::parse('2026-12-28 09:45', 'Asia/Kolkata'),
            'end' => CarbonImmutable::parse('2026-12-28 10:45', 'Asia/Kolkata'),
            'location' => 'Hall A',
            'description' => "Course: X\nFaculty: Dr. A\\B",
        ]));
    }

    public function test_timed_events_are_written_in_utc_with_a_stable_uid(): void
    {
        $ics = $this->render([$this->event()]);

        $this->assertStringContainsString("UID:timetable-7@sargam.example\r\n", $ics);
        $this->assertStringContainsString("DTSTART:20261228T041500Z\r\n", $ics);
        $this->assertStringContainsString("DTEND:20261228T051500Z\r\n", $ics);
        $this->assertStringContainsString("DTSTAMP:20261224T120000Z\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
    }

    public function test_text_is_escaped(): void
    {
        $ics = $this->render([$this->event()]);

        $this->assertStringContainsString('SUMMARY:Ethics\\; Law\\, and Order', $ics);
        $this->assertStringContainsString('DESCRIPTION:Course: X\\nFaculty: Dr. A\\\\B', $ics);
    }

    public function test_all_day_events_use_dates_with_an_exclusive_end(): void
    {
        $ics = $this->render([$this->event([
            'start' => CarbonImmutable::parse('2026-12-28', 'Asia/Kolkata'),
            'end' => CarbonImmutable::parse('2026-12-28', 'Asia/Kolkata'),
            'allDay' => true,
        ])]);

        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261228\r\n", $ics);
        $this->assertStringContainsString("DTEND;VALUE=DATE:20261229\r\n", $ics);
    }

    public function test_long_lines_are_folded_at_75_octets_without_breaking_characters(): void
    {
        $ics = $this->render([$this->event(['summary' => str_repeat('समय सारणी ', 20)])]);

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'), 'a fold must not split a character');
        }

        // Unfolding gives back the original text.
        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertStringContainsString('SUMMARY:'.str_repeat('समय सारणी ', 20), $unfolded);
    }

    public function test_an_empty_calendar_is_still_valid(): void
    {
        $ics = $this->render([]);

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
        $this->assertStringNotContainsString('BEGIN:VEVENT', $ics);
    }
}
