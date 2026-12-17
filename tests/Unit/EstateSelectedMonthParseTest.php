<?php

namespace Tests\Unit;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * PR #349 F-061: the meter-reading screens post the selected month as `Y-m`. Parsed with
 * createFromFormat('Y-m', ...), the day comes from today, so on the 29th-31st a shorter month overflows
 * into the next one and the reading is stored under the following month. The stores must parse with '!Y-m'.
 */
class EstateSelectedMonthParseTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_estate_controller_never_parses_a_month_without_fixing_the_day(): void
    {
        $source = file_get_contents(__DIR__.'/../../app/Http/Controllers/Admin/EstateController.php');

        preg_match_all('/createFromFormat\(\s*[\'"]Y-m[\'"]/', $source, $m);
        $this->assertSame([], $m[0], "createFromFormat('Y-m', ...) takes the day from today; use '!Y-m'");
    }

    /** @dataProvider monthEnds */
    public function test_the_selected_month_is_kept_at_month_end(string $today, string $selected, string $expected): void
    {
        Carbon::setTestNow($today.' 15:00:00');

        $this->assertSame($expected, Carbon::createFromFormat('!Y-m', $selected)->startOfMonth()->format('F Y'));
        // The day the stores' from_date takes.
        $this->assertSame($selected.'-01', Carbon::createFromFormat('!Y-m', $selected)->toDateString());
    }

    public static function monthEnds(): array
    {
        return [
            '31st, 30-day month' => ['2026-12-31', '2026-11', 'November 2026'],
            '30th, February' => ['2026-12-30', '2026-02', 'February 2026'],
            '29th, February (non-leap)' => ['2026-01-29', '2026-02', 'February 2026'],
        ];
    }
}
