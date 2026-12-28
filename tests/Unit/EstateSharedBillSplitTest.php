<?php

namespace Tests\Unit;

use App\Support\EstateSharedBillSplit;
use PHPUnit\Framework\TestCase;

class EstateSharedBillSplitTest extends TestCase
{
    public function test_equal_split_adds_back_to_the_amount_and_gives_leftover_paise_to_the_first_occupant(): void
    {
        $shares = EstateSharedBillSplit::splitEqually(100.00, 3);

        $this->assertSame([33.34, 33.33, 33.33], $shares);
        $this->assertSame(10000, (int) round(array_sum($shares) * 100));
    }

    public function test_even_amount_splits_evenly(): void
    {
        $this->assertSame([2700.0, 2700.0], EstateSharedBillSplit::splitEqually(5400, 2));
        $this->assertSame([10.0, 10.0], EstateSharedBillSplit::splitEqually(20.00, 2));
    }

    public function test_single_occupant_pays_the_whole_amount(): void
    {
        $this->assertSame([10800.0], EstateSharedBillSplit::splitEqually(10800, 1));
    }

    public function test_zero_amount_and_no_occupants(): void
    {
        $this->assertSame([0.0, 0.0, 0.0], EstateSharedBillSplit::splitEqually(0, 3));
        $this->assertSame([], EstateSharedBillSplit::splitEqually(500, 0));
    }

    public function test_paise_are_not_lost_on_odd_amounts(): void
    {
        foreach ([[0.01, 3], [733.50, 3], [1234.57, 2], [99.99, 3]] as [$amount, $n]) {
            $shares = EstateSharedBillSplit::splitEqually($amount, $n);
            $this->assertCount($n, $shares);
            $this->assertSame((int) round($amount * 100), (int) round(array_sum($shares) * 100), "split of {$amount} by {$n}");
            $this->assertLessThanOrEqual(0.01, max($shares) - min($shares), 'shares differ by at most one paisa');
        }
    }

    public function test_licence_fee_is_whole_for_one_occupant_and_half_each_for_two_or_more(): void
    {
        $this->assertSame([10000.0], EstateSharedBillSplit::licenceShares(10000, 1));
        $this->assertSame([5000.0, 5000.0], EstateSharedBillSplit::licenceShares(10000, 2));
        $this->assertSame([5000.0, 5000.0, 5000.0], EstateSharedBillSplit::licenceShares(10000, 3));
        $this->assertSame([5000.0, 5000.0, 5000.0, 5000.0], EstateSharedBillSplit::licenceShares(10000, 4));
        $this->assertSame([5880.13, 5880.13], EstateSharedBillSplit::licenceShares(11760.25, 2), 'half of odd paise rounds up');
        $this->assertSame([], EstateSharedBillSplit::licenceShares(10000, 0));
    }

    public function test_room_units_are_the_longest_window_among_occupant_rows(): void
    {
        // A was there all month (300 units); B moved in mid-month (120 units on the same meter).
        $this->assertSame(300, EstateSharedBillSplit::roomUnits([300, 120]));
        $this->assertSame(0, EstateSharedBillSplit::roomUnits([]));
    }

    public function test_row_units(): void
    {
        $this->assertSame(150, EstateSharedBillSplit::rowUnits(1000, 1150, false));
        $this->assertSame(0, EstateSharedBillSplit::rowUnits(1000, 900, false), 'lower reading without replacement is a data error');
        $this->assertSame(40, EstateSharedBillSplit::rowUnits(1000, 40, true), 'replaced meter starts from 0');
    }

    public function test_room_units_from_rows_cover_the_whole_month(): void
    {
        $row = fn (int $previous, int $current, bool $replaced = false) => compact('previous', 'current', 'replaced');

        $this->assertSame(300, EstateSharedBillSplit::roomUnitsFromRows([$row(5000, 5300), $row(5180, 5300)]), 'same as the longest window');
        $this->assertSame(400, EstateSharedBillSplit::roomUnitsFromRows([$row(5000, 5300), $row(5300, 5400)]), 'one row stopped early');
        $this->assertSame(300, EstateSharedBillSplit::roomUnitsFromRows([$row(5000, 5300), $row(100, 100)]), 'a row without units is ignored');
        $this->assertSame(40, EstateSharedBillSplit::roomUnitsFromRows([$row(5000, 40, true), $row(5000, 40, true)]), 'replaced meter');
        $this->assertSame(0, EstateSharedBillSplit::roomUnitsFromRows([]));
        $this->assertSame(100, EstateSharedBillSplit::roomUnitsFromRows([$row(1300, 1400), $row(1200, 1400)], 1300), 'never below the last billed reading');
        $this->assertSame(200, EstateSharedBillSplit::roomUnitsFromRows([$row(1200, 1400)], 1000), 'units used while the room was empty are not billed');
        $this->assertSame(40, EstateSharedBillSplit::roomUnitsFromRows([$row(10, 50)], 9000), 'an earlier meter is ignored');
    }

    public function test_full_licence_fee_is_the_reverse_of_the_share(): void
    {
        $this->assertSame(880.0, EstateSharedBillSplit::fullLicenceFee(880.0, 1, 990.0), 'one occupant carries it all');
        $this->assertSame(880.0, EstateSharedBillSplit::fullLicenceFee(440.0, 3, 990.0), 'half each, however many');
        $this->assertSame(11760.25, EstateSharedBillSplit::fullLicenceFee(5880.13, 2, 11760.25), 'odd paisa comes back');
    }
}
