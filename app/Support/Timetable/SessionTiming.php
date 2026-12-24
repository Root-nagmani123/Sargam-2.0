<?php

namespace App\Support\Timetable;

use App\Models\ClassSessionMaster;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * When a timetable session starts and ends, worked out the way the My Timetable
 * calendar shows it. Moved out of CalendarController (resolveFullCalendarEventTiming
 * and its helpers) so the Google Calendar sync places a session exactly where
 * the portal does.
 *
 * A row's time lives in class_session:
 *   session_type 1  a class_session_master shift, stored as its shift_time label
 *                   ("10:35 to 11:30") or its pk; the master's start_time/end_time
 *                   win over the label when both are set.
 *   session_type 2  free text, "09:45 AM - 10:45 AM".
 *   full_day = 1    an all-day session.
 * Anything unreadable falls back to all-day, as the calendar does; 'source'
 * says which of these happened so a caller can refuse the fallback.
 */
final class SessionTiming
{
    public const SOURCE_FULL_DAY = 'full_day';
    public const SOURCE_TIME = 'time';
    public const SOURCE_FALLBACK = 'fallback';

    /**
     * class_session_master rows keyed by trimmed shift_time, as resolve() expects.
     */
    public static function loadMasters(): Collection
    {
        return ClassSessionMaster::query()
            ->select('pk', 'shift_time', 'start_time', 'end_time')
            ->get()
            ->keyBy(fn ($row) => trim((string) $row->shift_time));
    }

    /**
     * FullCalendar's shape: timed sessions as 'Y-m-d\TH:i:s' local times; all-day
     * sessions as dates with an exclusive end.
     *
     * @param  object  $row  a timetable row (START_DATE, END_DATE, full_day, session_type, class_session)
     * @return array{start: string, end: string, allDay: bool, source: string}
     */
    public static function resolve(object $row, Collection $mastersByShiftTime): array
    {
        $dateStart = Carbon::parse($row->START_DATE)->toDateString();
        $dateEnd = Carbon::parse($row->END_DATE ?: $row->START_DATE)->toDateString();

        if (! empty($row->full_day) && (int) $row->full_day === 1) {
            return self::allDay($dateStart, $dateEnd, self::SOURCE_FULL_DAY);
        }

        $timeRangeStr = trim((string) ($row->class_session ?? ''));

        if ((int) ($row->session_type ?? 0) === 1 && $timeRangeStr !== '') {
            $master = $mastersByShiftTime->get($timeRangeStr)
                ?? $mastersByShiftTime->firstWhere('pk', $timeRangeStr);
            if ($master) {
                if (! empty($master->start_time) && ! empty($master->end_time)) {
                    $timeRangeStr = trim($master->start_time).' - '.trim($master->end_time);
                } elseif (! empty($master->shift_time)) {
                    $timeRangeStr = trim($master->shift_time);
                }
            }
        }

        $times = self::parseTimeRange($timeRangeStr);
        if ($times) {
            $startDateTime = $dateStart.'T'.$times['start'];
            $endDateTime = $dateEnd.'T'.$times['end'];

            if ($times['end'] <= $times['start'] && $dateStart === $dateEnd) {
                $endDateTime = Carbon::parse($dateEnd)->addDay()->format('Y-m-d').'T'.$times['end'];
            }

            return [
                'start' => $startDateTime,
                'end' => $endDateTime,
                'allDay' => false,
                'source' => self::SOURCE_TIME,
            ];
        }

        return self::allDay($dateStart, $dateEnd, self::SOURCE_FALLBACK);
    }

    /**
     * "09:45 AM - 10:45 AM" / "09:30:00 - 10:25:00" → 24h H:i:s pair.
     *
     * Only a hyphen or dash separates the two times. A shift label such as
     * "10:35 to 11:30" is therefore read only through its master row, as before.
     *
     * @return array{start: string, end: string}|null
     */
    public static function parseTimeRange(string $timeRangeStr): ?array
    {
        if ($timeRangeStr === '' || ! preg_match('/[-–—]/u', $timeRangeStr)) {
            return null;
        }

        $parts = preg_split('/\s*[-–—]\s*/u', $timeRangeStr, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $start = self::parseTimeTo24Hour(trim($parts[0]));
        $end = self::parseTimeTo24Hour(trim($parts[1]));

        if (! $start || ! $end) {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    private static function parseTimeTo24Hour(string $timeStr): ?string
    {
        try {
            return Carbon::parse($timeStr)->format('H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    /** @return array{start: string, end: string, allDay: bool, source: string} */
    private static function allDay(string $dateStart, string $dateEnd, string $source): array
    {
        return [
            'start' => $dateStart,
            'end' => Carbon::parse($dateEnd)->addDay()->format('Y-m-d'),
            'allDay' => true,
            'source' => $source,
        ];
    }
}
