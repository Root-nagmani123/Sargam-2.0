<?php

namespace App\Support;

/**
 * Money rules for a shared room's bill (Others chain — Himachal Avas, Cozy Cot, ...).
 *
 * Agreed with the Estate section on 2026-11-28:
 *  - Electricity is divided EQUALLY among the occupants active in the room when the bill is
 *    generated. Water is not divided (2026-12-15). Licence fee: see licenceShares() (2026-12-17:
 *    one occupant pays it all, two or more pay half each).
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
     * Licence fee each occupant of a shared room pays (decided with the Estate section, 2026-12-17).
     * The fee is not divided among the occupants: one occupant pays the whole fee, and when there are
     * two or more, EACH pays half of it, however many there are. Licence 10000: 1 → [10000],
     * 2 → [5000, 5000], 3 → [5000, 5000, 5000], 4 → four × 5000.
     * Half of an odd paise amount rounds up (5880.125 → 5880.13).
     *
     * @return array<int, float> one amount per occupant, index 0..$occupants-1
     */
    public static function licenceShares(float $licenceFee, int $occupants): array
    {
        if ($occupants < 1) {
            return [];
        }
        if ($occupants === 1) {
            return [round($licenceFee, 2)];
        }

        return array_fill(0, $occupants, round($licenceFee / 2, 2));
    }

    /**
     * The whole licence fee behind the amount on a bill divided among $sharedBy occupants: the reverse of
     * licenceShares(). When the bill carries half of $masterLicence that exact amount is returned, so an
     * odd paisa lost in halving comes back.
     */
    public static function fullLicenceFee(float $onBill, int $sharedBy, float $masterLicence): float
    {
        if ($sharedBy <= 1) {
            return round($onBill, 2);
        }
        if ($masterLicence > 0 && abs(self::licenceShares($masterLicence, 2)[0] - $onBill) < 0.005) {
            return round($masterLicence, 2);
        }

        return round($onBill * 2, 2);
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
     * Units the room's meter recorded in a month, from every occupant's row of that month.
     *
     * Normally all rows end on the same reading and this is {@see roomUnits()}. When one row stopped
     * early — its occupant left, or its bill was verified before a later reading — no single row covers
     * the whole month, so the room's window runs from the lowest previous to the highest current
     * reading. Rows with no units are ignored; after a meter replacement readings are not comparable
     * and the largest row counts.
     *
     * $lastClosing is the reading the room was last billed up to. The window never starts below it: an
     * occupant entered late, or whose own bill stopped early, still carries an older reading, and
     * starting there would charge the room twice. A closing reading above this month's is another
     * meter's (or a data error) and is ignored.
     *
     * @param  array<int, array{previous: int, current: int, replaced: bool}>  $rows
     */
    public static function roomUnitsFromRows(array $rows, ?int $lastClosing = null): int
    {
        $units = [];
        $previous = [];
        $current = [];
        $anyReplaced = false;
        foreach ($rows as $row) {
            $n = self::rowUnits($row['previous'], $row['current'], $row['replaced']);
            $units[] = $n;
            $anyReplaced = $anyReplaced || $row['replaced'];
            if ($n > 0) {
                $previous[] = $row['previous'];
                $current[] = $row['current'];
            }
        }
        if ($units === [] || $previous === [] || $anyReplaced) {
            return self::roomUnits($units);
        }

        $start = min($previous);
        $end = max($current);
        if ($lastClosing !== null && $lastClosing <= $end) {
            $start = max($start, $lastClosing);
        }

        return $end - $start;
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
