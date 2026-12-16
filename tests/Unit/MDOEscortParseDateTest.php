<?php

namespace Tests\Unit;

use App\Imports\MDOEscrotExemptionImport;
use PHPUnit\Framework\TestCase;

/**
 * Pins the MDO/Escort bulk-upload date reading: day-first only, no strtotime() fallback.
 *
 * The "misread" cases are the ones the old parser saved on the wrong day without an
 * error (05/12/26 as 12 May, 31-11-2026 rolled over to 1 Dec, ...). They must now be
 * read day-first or rejected as a row error.
 */
class MDOEscortParseDateTest extends TestCase
{
    private function parse($value): ?string
    {
        $import = new MDOEscrotExemptionImport(1, 1);
        $method = new \ReflectionMethod($import, 'parseDate');
        $method->setAccessible(true);

        return $method->invoke($import, $value);
    }

    public static function dates(): array
    {
        return [
            // Template format and its separators.
            'dd-mm-yyyy' => ['15-12-2026', '2026-12-15'],
            'dd/mm/yyyy' => ['15/12/2026', '2026-12-15'],
            'dd.mm.yyyy' => ['15.12.2026', '2026-12-15'],
            'single-digit day and month' => ['5-6-2026', '2026-06-05'],
            'spaces round separator' => ['15 - 12 - 2026', '2026-12-15'],
            'trailing time' => ['15-12-2026 10:00', '2026-12-15'],
            'trailing time with seconds' => ['15/12/2026 10:00:00', '2026-12-15'],
            'nbsp and en dash' => ["\u{00A0}15\u{2013}12\u{2013}2026\u{00A0}", '2026-12-15'],

            // Silent misreads of the old parser: now day-first.
            '05/12/26 is 5 Dec' => ['05/12/26', '2026-12-05'],
            '07-12-26 is 7 Dec' => ['07-12-26', '2026-12-07'],
            '11.12.26 is 11 Dec' => ['11.12.26', '2026-12-11'],

            // Silent misreads of the old parser: now rejected.
            '31 Nov does not roll over' => ['31-11-2026', null],
            '29 Feb in a common year' => ['29-02-2025', null],
            'weekday prefix' => ['Mon 15-12-2026', null],

            // Ambiguous or mixed input is a row error, not a guess.
            'month-first' => ['12/15/2026', null],
            'mixed separators' => ['15/12-2026', null],
            'free text' => ['tomorrow', null],
            'empty' => ['', null],
            'null' => [null, null],

            // ISO and month names.
            'iso' => ['2026-12-15', '2026-12-15'],
            'dd-Mon-yyyy' => ['15-Dec-2026', '2026-12-15'],
            'dd Mon yy' => ['15 Dec 26', '2026-12-15'],
            'dd Month yyyy' => ['15 December 2026', '2026-12-15'],
            'Mon dd, yyyy' => ['Dec 15, 2026', '2026-12-15'],

            // A real Excel date cell arrives as a serial number.
            'excel serial int' => [46371, '2026-12-15'],
            'excel serial float' => [46371.0, '2026-12-15'],
            'excel serial string' => ['46371', '2026-12-15'],
        ];
    }

    /**
     * @dataProvider dates
     */
    public function test_date_cell_is_read_day_first_or_rejected($input, ?string $expected): void
    {
        $this->assertSame($expected, $this->parse($input));
    }

    public function test_datetime_object_is_accepted(): void
    {
        $this->assertSame('2026-12-15', $this->parse(new \DateTimeImmutable('2026-12-15 09:30:00')));
    }
}
