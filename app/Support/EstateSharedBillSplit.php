<?php

namespace App\Support;

/**
 * Money rules for a shared room's bill (Others chain — Himachal Avas, Cozy Cot, ...).
 *
 * Agreed with the Estate section on 2026-11-28:
 *  - Each component (licence fee, water, electricity) is divided EQUALLY among the occupants
 *    active in the room when the bill is generated.
 *  - Electricity is priced on the ROOM's units (the meter belongs to the room), and only the
 *    resulting amount is divided. Slabs are progressive, so pricing each occupant's 1/n of the
 *    units would put everyone in a lower slab and under-recover the room's bill.
 *
 * Pure functions only, so the rules can be pinned by unit tests.
 */
class EstateSharedBillSplit
{
    /**
     * Divide an amount into $parts equal shares rounded to paise, so that the shares add back up to
     * the amount exactly. The paise left over by rounding go to the first share(s) — callers pass
     * occupants in a stable order (lowest possession pk first), so the same person absorbs the
     * remainder every month.
     *
     * @return array<int, float> $parts shares, index 0..$parts-1
     */
    public static function splitEqually(float $amount, int $parts): array
    {
        if ($parts < 1) {
            return [];
        }

        $totalPaise = (int) round($amount * 100);
        $basePaise = intdiv($totalPaise, $parts);
        $leftover = $totalPaise - ($basePaise * $parts);

        $shares = [];
        for ($i = 0; $i < $parts; $i++) {
            $paise = $basePaise + ($i < $leftover ? 1 : 0);
            $shares[] = round($paise / 100, 2); // float even when $paise divides by 100
        }

        return $shares;
    }

    /**
     * Units the room's meter recorded for the bill period.
     *
     * Every occupant's bill row carries the same meter's readings, but an occupant who moved in
     * during the period starts from the reading on their possession date, so their row shows fewer
     * units. The room consumed the longest window — the largest value.
     *
     * @param  array<int, int>  $unitsPerOccupantRow
     */
    public static function roomUnits(array $unitsPerOccupantRow): int
    {
        $max = 0;
        foreach ($unitsPerOccupantRow as $units) {
            $max = max($max, (int) $units);
        }

        return $max;
    }

    /**
     * Units on one bill row for one meter: current minus previous, or the current reading alone
     * when the meter was replaced in that bill month (a new meter starts from 0). A reading lower
     * than the previous one without a replacement is a data error and counts as 0 — the same rule
     * the meter-reading save already applies.
     */
    public static function rowUnits(int $previous, int $current, bool $meterReplaced): int
    {
        if ($meterReplaced) {
            return max(0, $current);
        }

        return $current >= $previous ? $current - $previous : 0;
    }
}
