<?php

namespace Tests\Unit;

use App\Services\GoogleCalendar\AttendeeResolver;
use App\Support\Timetable\SessionTiming;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Google Calendar sync, Phase 2: reading a session's time and the faculty pk
 * lists stored on a timetable row. Pure; no database.
 */
class SessionTimingAndIdListTest extends TestCase
{
    private function masters(): Collection
    {
        return collect([
            (object) ['pk' => 2, 'shift_time' => '09:00 to 10:25', 'start_time' => '09:30:00', 'end_time' => '10:25:00'],
            (object) ['pk' => 3, 'shift_time' => '10:35 to 11:30', 'start_time' => null, 'end_time' => null],
        ])->keyBy(fn ($m) => $m->shift_time);
    }

    private function row(array $fields): object
    {
        return (object) ($fields + ['START_DATE' => '2026-12-28', 'END_DATE' => '2026-12-28', 'full_day' => 0, 'session_type' => 2, 'class_session' => '']);
    }

    public function test_free_text_time_is_read_as_a_timed_session(): void
    {
        $t = SessionTiming::resolve($this->row(['class_session' => '09:45 AM - 10:45 AM']), $this->masters());

        $this->assertSame(['start' => '2026-12-28T09:45:00', 'end' => '2026-12-28T10:45:00', 'allDay' => false, 'source' => 'time'], $t);
    }

    public function test_a_shift_uses_its_masters_start_and_end_over_its_label(): void
    {
        $t = SessionTiming::resolve($this->row(['session_type' => 1, 'class_session' => '09:00 to 10:25']), $this->masters());

        $this->assertSame('2026-12-28T09:30:00', $t['start']);
        $this->assertSame('time', $t['source']);
    }

    public function test_a_shift_found_by_pk_works_too(): void
    {
        $t = SessionTiming::resolve($this->row(['session_type' => 1, 'class_session' => '2']), $this->masters());

        $this->assertSame('2026-12-28T10:25:00', $t['end']);
    }

    public function test_a_shift_without_master_times_falls_back_to_all_day_as_the_calendar_does(): void
    {
        // "10:35 to 11:30" has no dash, and its master has no start/end.
        $t = SessionTiming::resolve($this->row(['session_type' => 1, 'class_session' => '10:35 to 11:30']), $this->masters());

        $this->assertSame(['start' => '2026-12-28', 'end' => '2026-12-29', 'allDay' => true, 'source' => 'fallback'], $t);
    }

    public function test_full_day_wins(): void
    {
        $t = SessionTiming::resolve($this->row(['full_day' => 1, 'class_session' => '08:00 AM - 08:00 PM']), $this->masters());

        $this->assertTrue($t['allDay']);
        $this->assertSame('full_day', $t['source']);
    }

    public function test_a_session_ending_past_midnight_ends_the_next_day(): void
    {
        $t = SessionTiming::resolve($this->row(['class_session' => '10:00 PM - 01:00 AM']), $this->masters());

        $this->assertSame('2026-12-29T01:00:00', $t['end']);
    }

    /**
     * @dataProvider idLists
     */
    public function test_faculty_pk_lists_are_read_in_every_stored_shape(mixed $stored, array $expected): void
    {
        $this->assertSame($expected, AttendeeResolver::parseIdList($stored));
    }

    public static function idLists(): array
    {
        return [
            'json strings' => ['["84","92"]', [84, 92]],
            'json ints' => ['[84, 92]', [84, 92]],
            'bare pk string' => ['84', [84]],
            'bare pk int' => [84, [84]],
            'comma list' => ['84, 92,84', [84, 92]],
            'json quoted scalar' => ['"84"', [84]],
            'empty' => ['', []],
            'null' => [null, []],
            'empty json' => ['[]', []],
            'junk' => ['abc', []],
            'zero and junk inside json' => ['["0","x","7"]', [7]],
        ];
    }
}
