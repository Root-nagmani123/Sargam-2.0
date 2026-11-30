<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Modules\Protocol\Services\ProtocolBillCalculator;
use PHPUnit\Framework\TestCase;

class ProtocolBillCalculatorTest extends TestCase
{
    public function test_vehicle_bill_calculates_distance_and_rounds_amount_to_cents(): void
    {
        $bill = (new ProtocolBillCalculator())->vehicle(1250.5, 1263.25, 12.5);

        $this->assertSame('12.75', $bill['total_km']);
        $this->assertSame('159.38', $bill['total_amount']);
    }

    public function test_guest_house_bill_counts_both_dates_and_calculates_daily_price(): void
    {
        $bill = (new ProtocolBillCalculator())->guestHouse(
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-03'),
            1400
        );

        $this->assertSame(3, $bill['billable_days']);
        $this->assertSame('4200.00', $bill['total_amount']);
    }
}
