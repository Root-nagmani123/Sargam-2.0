<?php

namespace App\Services\Estate;

use App\Support\EstateBillCharges;
use App\Support\EstateSharedBillSplit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared rooms in the Others chain (estate_other_req → estate_possession_other →
 * estate_month_reading_details_other): a room that 2–3 employees occupy together, each with
 * their own possession row and their own monthly bill row.
 *
 * Whether a room may be shared comes from Define House: estate_house_master.max_occupants
 * (DBA-owned column). Until that column exists every room has capacity 1 and nothing here
 * changes behaviour — the screens work exactly as before.
 *
 * Money rules live in {@see EstateSharedBillSplit}; this class only gathers the rows they apply to.
 * See docs/estate-split-bill-and-billing-history.md.
 */
class EstateSharedRoomService
{
    /** estate_house_master: how many Others occupants the room takes (1 = not shared). */
    public const CAPACITY_COLUMN = 'max_occupants';

    /** estate_month_reading_details_other: how many occupants this bill row's charges were divided by. */
    public const SHARE_COLUMN = 'sharing_count';

    private ?bool $hasCapacityColumn = null;

    private ?bool $hasShareColumn = null;

    public function capacitySupported(): bool
    {
        return $this->hasCapacityColumn ??= Schema::hasColumn('estate_house_master', self::CAPACITY_COLUMN);
    }

    public function shareCountSupported(): bool
    {
        return $this->hasShareColumn ??= Schema::hasColumn('estate_month_reading_details_other', self::SHARE_COLUMN);
    }

    /** Occupant capacity of one room; 1 when the room is not shared or the column is absent. */
    public function capacity(int $housePk): int
    {
        return $this->capacities([$housePk])[$housePk] ?? 1;
    }

    /**
     * @param  array<int, int>  $housePks
     * @return array<int, int> house pk => capacity (>= 1)
     */
    public function capacities(array $housePks): array
    {
        $housePks = array_values(array_unique(array_filter(array_map('intval', $housePks), fn ($pk) => $pk > 0)));
        $out = array_fill_keys($housePks, 1);
        if ($housePks === [] || ! $this->capacitySupported()) {
            return $out;
        }

        $rows = DB::table('estate_house_master')
            ->whereIn('pk', $housePks)
            ->pluck(self::CAPACITY_COLUMN, 'pk');
        foreach ($rows as $pk => $cap) {
            $out[(int) $pk] = max(1, (int) $cap);
        }

        return $out;
    }

    public function isShared(int $housePk): bool
    {
        return $housePk > 0 && $this->capacity($housePk) > 1;
    }

    /**
     * Possessions currently in the room (not returned), lowest pk first.
     *
     * @return array<int, int>
     */
    public function activeOtherPossessionPks(int $housePk, ?int $exceptPossessionPk = null): array
    {
        if ($housePk <= 0) {
            return [];
        }

        return DB::table('estate_possession_other')
            ->where('estate_house_master_pk', $housePk)
            ->where(fn ($q) => $q->whereNull('return_home_status')->orWhere('return_home_status', 0))
            ->when($exceptPossessionPk, fn ($q) => $q->where('pk', '!=', $exceptPossessionPk))
            ->orderBy('pk')
            ->pluck('pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();
    }

    /**
     * @param  array<int, int>  $housePks
     * @return array<int, int> house pk => active Others occupants
     */
    public function activeOtherCounts(array $housePks): array
    {
        $housePks = array_values(array_unique(array_filter(array_map('intval', $housePks), fn ($pk) => $pk > 0)));
        if ($housePks === []) {
            return [];
        }

        return DB::table('estate_possession_other')
            ->whereIn('estate_house_master_pk', $housePks)
            ->where(fn ($q) => $q->whereNull('return_home_status')->orWhere('return_home_status', 0))
            ->groupBy('estate_house_master_pk')
            ->select('estate_house_master_pk', DB::raw('COUNT(*) as n'))
            ->pluck('n', 'estate_house_master_pk')
            ->mapWithKeys(fn ($n, $pk) => [(int) $pk => (int) $n])
            ->all();
    }

    /**
     * Occupants who count for a bill month: in the room by the last day of that month, and either
     * still there, or returned after it, or returned DURING it with a bill for that month — a leaver
     * pays an equal share for the leaving month (Estate, 2026-12-28). A leaver with no bill row for the
     * month is not billed for the part-month, so is not counted. Lowest possession pk first.
     *
     * @return array<int, int>
     */
    public function occupantPossessionPksForMonth(int $housePk, string $billMonth, string $billYear): array
    {
        $monthEnd = $this->monthEnd($billMonth, $billYear);
        if ($housePk <= 0 || ! $monthEnd) {
            return [];
        }
        $monthEndDate = $monthEnd->toDateString();
        $monthStartDate = $monthEnd->copy()->startOfMonth()->toDateString();

        return DB::table('estate_possession_other as epo')
            ->where('epo.estate_house_master_pk', $housePk)
            ->where(function ($q) use ($monthEndDate) {
                $q->whereNull('epo.possession_date_oth')
                    ->orWhereDate('epo.possession_date_oth', '<=', $monthEndDate);
            })
            ->where(function ($q) use ($monthStartDate, $monthEndDate, $billMonth, $billYear) {
                $q->whereNull('epo.return_home_status')
                    ->orWhere('epo.return_home_status', 0)
                    ->orWhereDate('epo.current_meter_reading_date', '>', $monthEndDate)
                    ->orWhere(function ($q2) use ($monthStartDate, $billMonth, $billYear) {
                        $q2->where(function ($q3) use ($monthStartDate) {
                            $q3->whereNull('epo.current_meter_reading_date')
                                ->orWhereDate('epo.current_meter_reading_date', '>=', $monthStartDate);
                        })->whereExists(function ($bill) use ($billMonth, $billYear) {
                            $bill->select(DB::raw(1))
                                ->from('estate_month_reading_details_other as emro')
                                ->whereColumn('emro.estate_possession_other_pk', 'epo.pk')
                                ->where('emro.bill_month', $billMonth)
                                ->where('emro.bill_year', $billYear);
                        });
                    });
            })
            ->orderBy('epo.pk')
            ->pluck('epo.pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();
    }

    /**
     * Bill months (from the month of $from onward) for which anyone in this room has a bill row,
     * oldest first. The month of $from itself is always included.
     *
     * @return array<int, array{0: string, 1: string}> [bill_month, bill_year]
     */
    public function billedMonthsFrom(int $housePk, Carbon $from): array
    {
        $start = $from->copy()->startOfMonth();
        $months = [$start->format('Y-m') => [$start->format('F'), $start->format('Y')]];

        $periods = DB::table('estate_month_reading_details_other as emro')
            ->join('estate_possession_other as epo', 'emro.estate_possession_other_pk', '=', 'epo.pk')
            ->where('epo.estate_house_master_pk', $housePk)
            ->distinct()
            ->get(['emro.bill_month', 'emro.bill_year']);
        foreach ($periods as $period) {
            $end = $this->monthEnd((string) $period->bill_month, (string) $period->bill_year);
            if ($end && $end->gte($start)) {
                $months[$end->format('Y-m')] = [(string) $period->bill_month, (string) $period->bill_year];
            }
        }
        ksort($months);

        return array_values($months);
    }

    /**
     * Possessions (of those given) whose bill for this month is verified, so nothing on it may change.
     *
     * @param  array<int, int>  $possessionPks
     * @return array<int, int>
     */
    public function possessionPksWithIssuedBill(array $possessionPks, string $billMonth, string $billYear): array
    {
        if ($possessionPks === []) {
            return [];
        }

        return DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', $possessionPks)
            ->where('bill_month', $billMonth)
            ->where('bill_year', $billYear)
            ->where('notify_employee_status', 1)
            ->pluck('estate_possession_other_pk')
            ->map(fn ($pk) => (int) $pk)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The room's closing reading for the month of a VERIFIED row, or null when it is the row's own.
     *
     * A verified row does not take a later reading of the same month, so it can end below the reading
     * its room-mates were billed up to. The next month must start from the room's reading, or those
     * units would be charged twice.
     *
     * @param  object  $row  estate_month_reading_details_other row
     * @param  string  $column  curr_month_elec_red | curr_month_elec_red2
     */
    public function laterRoomReading(object $row, string $column): ?int
    {
        if (! EstateBillCharges::isIssuedBill($row->notify_employee_status ?? 0)) {
            return null;
        }
        $mates = $this->sharedSiblingPossessionPks((int) $row->estate_possession_other_pk);
        if ($mates === []) {
            return null;
        }
        $reading = (int) DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', $mates)
            ->where('bill_month', $row->bill_month)
            ->where('bill_year', $row->bill_year)
            ->max($column);

        return $reading > (int) ($row->{$column} ?? 0) ? $reading : null;
    }

    /**
     * The Others chain has no LBSNAA occupant on this room — same "latest row decides" rule as
     * EstateController::refreshHouseUsedStatusFromPossession() uses for estate_possession_details.
     */
    public function hasActiveLbsnaaPossession(int $housePk): bool
    {
        $latest = DB::table('estate_possession_details')
            ->where('estate_house_master_pk', $housePk)
            ->orderByDesc('pk')
            ->first(['return_home_status']);

        return $latest && ($latest->return_home_status === null || (int) $latest->return_home_status === 0);
    }

    /**
     * Why this room cannot take one more Others occupant, or null when it can.
     *
     * A room with capacity 1 keeps the exact pre-existing rule (Define House used_home_status must be
     * 0), so non-shared rooms behave as they always did.
     *
     * @param  object  $house  estate_house_master row
     */
    public function allotmentError(object $house, ?int $exceptPossessionPk = null): ?string
    {
        if ((int) ($house->vacant_renovation_status ?? 1) !== 1) {
            return 'Selected house is Under Renovation in Define House. Only Vacant houses can be allotted.';
        }

        $housePk = (int) $house->pk;
        $capacity = $this->capacity($housePk);

        if ($capacity <= 1) {
            if ((int) ($house->used_home_status ?? 0) !== 0) {
                return 'Selected house is already occupied. Please choose a vacant house from the list.';
            }

            return null;
        }

        if ($this->hasActiveLbsnaaPossession($housePk)) {
            return 'Selected room is allotted to an LBSNAA employee and cannot be shared.';
        }

        $occupied = count($this->activeOtherPossessionPks($housePk, $exceptPossessionPk));
        if ($occupied >= $capacity) {
            return "Selected room is full ({$occupied} of {$capacity} occupants). Please choose another room.";
        }

        return null;
    }

    /**
     * Other active occupants of the same shared room. Empty when the room is not shared.
     *
     * @return array<int, int>
     */
    public function sharedSiblingPossessionPks(int $possessionPk): array
    {
        $housePk = (int) DB::table('estate_possession_other')->where('pk', $possessionPk)->value('estate_house_master_pk');
        if (! $this->isShared($housePk)) {
            return [];
        }

        return $this->activeOtherPossessionPks($housePk, $possessionPk);
    }

    /**
     * Re-price the unverified bill rows of a shared room for one bill month.
     *
     * Electricity: the room's units (per meter) priced with $slabCharge. A verified bill is final —
     * no column of it is written — so what verified bills already carry is taken off, and the rest is
     * split equally among the unverified bills (Estate, 2026-12-28). With nothing verified this is a
     * plain equal split. Shares therefore add up to the room's charge.
     * Licence fee: today's Define House amount, {@see EstateSharedBillSplit::licenceShares()}. Water:
     * today's Define House amount, NOT split — it is the per-occupant amount for a shared room.
     * Rows are recomputed from their readings every time, so calling this twice gives the same result.
     *
     * @param  callable(?int, int): float  $slabCharge  (unit type pk, units) → amount
     * @return int rows updated
     */
    public function resplitMonth(int $housePk, string $billMonth, string $billYear, callable $slabCharge): int
    {
        if (! $this->isShared($housePk)) {
            return 0;
        }

        $occupants = $this->occupantPossessionPksForMonth($housePk, $billMonth, $billYear);
        $n = count($occupants);
        if ($n === 0) {
            return 0;
        }

        // Everyone billed on this room for the month — the latest row if a month somehow has two, but a
        // verified row always wins. An occupant with no row yet gets one from the next reading save.
        $allRows = DB::table('estate_month_reading_details_other as emro')
            ->join('estate_possession_other as epo', 'emro.estate_possession_other_pk', '=', 'epo.pk')
            ->where('epo.estate_house_master_pk', $housePk)
            ->where('emro.bill_month', $billMonth)
            ->where('emro.bill_year', $billYear)
            ->orderBy('emro.notify_employee_status')
            ->orderBy('emro.pk')
            ->get(['emro.*'])
            ->keyBy('estate_possession_other_pk');

        // A verified bill counts even when its occupant has since been marked as gone before the month:
        // the money on it is already charged for this room.
        $issued = $allRows->filter(fn ($row) => EstateBillCharges::isIssuedBill($row->notify_employee_status ?? 0));
        $open = [];
        foreach ($occupants as $possPk) {
            if ($allRows->has($possPk) && ! $issued->has($possPk)) {
                $open[] = $possPk;
            }
        }
        if ($open === []) {
            return 0;
        }

        $house = DB::table('estate_house_master')->where('pk', $housePk)->first();
        $unitTypePk = $this->unitTypePkForPossession($occupants[0]);
        $counted = $allRows->only(array_merge($open, $issued->keys()->all()));
        $replaced = $this->meterReplacedMap(
            $counted->keys()->map(fn ($pk) => (int) $pk)->values()->all(),
            trim($billMonth.' '.$billYear)
        );

        $shares1 = $this->openShares($counted, $issued, count($open), $replaced, 'm1', 'last_month_elec_red', 'curr_month_elec_red', 'meter_one_elec_charge', $unitTypePk, $slabCharge);
        $shares2 = $this->openShares($counted, $issued, count($open), $replaced, 'm2', 'last_month_elec_red2', 'curr_month_elec_red2', 'meter_two_elec_charge', $unitTypePk, $slabCharge);

        $master = $house ? EstateBillCharges::fromHouseMaster($house->water_charge ?? null, $house->licence_fee ?? null) : [];
        // Water is NOT split: in a shared room Define House water_charge is the per-occupant amount, and
        // the Estate admin sets it from Generate Estate Bill for Other (updateSharedRoomWaterChargeForOther).
        $waterEach = $master['water_charges'] ?? null;
        // Licence fee is not divided: one occupant pays it all, two or more pay half each (2026-12-17).
        $licenceEach = isset($master['licence_fees']) ? EstateSharedBillSplit::licenceShares((float) $master['licence_fees'], $n)[0] : null;

        foreach ($open as $i => $possPk) {
            $update = [
                'meter_one_elec_charge' => $shares1[$i],
                'meter_two_elec_charge' => $shares2[$i],
                'electricty_charges' => round($shares1[$i] + $shares2[$i], 2),
            ];
            if ($waterEach !== null) {
                $update['water_charges'] = $waterEach;
            }
            if ($licenceEach !== null) {
                $update['licence_fees'] = $licenceEach;
            }
            if ($this->shareCountSupported()) {
                $update[self::SHARE_COLUMN] = $n;
            }

            DB::table('estate_month_reading_details_other')->where('pk', (int) $allRows->get($possPk)->pk)->update($update);
        }

        return count($open);
    }

    /**
     * One meter's charge for the room, less what verified bills already carry, split among the
     * unverified bills.
     *
     * @return array<int, float>
     */
    private function openShares(
        Collection $rows,
        Collection $issued,
        int $openCount,
        array $replaced,
        string $meter,
        string $previousColumn,
        string $currentColumn,
        string $chargeColumn,
        ?int $unitTypePk,
        callable $slabCharge
    ): array {
        $readings = [];
        foreach ($rows as $possPk => $row) {
            $readings[] = [
                'previous' => (int) ($row->{$previousColumn} ?? 0),
                'current' => (int) ($row->{$currentColumn} ?? 0),
                'replaced' => $replaced[(int) $possPk][$meter] ?? false,
            ];
        }
        $units = EstateSharedBillSplit::roomUnitsFromRows($readings);
        $charge = $units > 0 ? (float) $slabCharge($unitTypePk, $units) : 0.0;
        $alreadyCharged = (float) $issued->sum(fn ($row) => (float) ($row->{$chargeColumn} ?? 0));

        return EstateSharedBillSplit::splitEqually(max(0.0, $charge - $alreadyCharged), $openCount);
    }

    /** Same unit-type resolution the Others meter-reading save uses for slab pricing. */
    private function unitTypePkForPossession(int $possessionPk): ?int
    {
        $hasUnitTypeOnSubType = Schema::hasColumn('estate_unit_sub_type_master', 'estate_unit_type_master_pk');
        $q = DB::table('estate_possession_other as epo')
            ->leftJoin('estate_house_master as ehm', 'epo.estate_house_master_pk', '=', 'ehm.pk')
            ->where('epo.pk', $possessionPk);
        if ($hasUnitTypeOnSubType) {
            $q->leftJoin('estate_unit_sub_type_master as eust', 'ehm.estate_unit_sub_type_master_pk', '=', 'eust.pk');
        }
        $expr = $hasUnitTypeOnSubType ? 'eust.estate_unit_type_master_pk' : 'ehm.estate_unit_master_pk';
        $pk = (int) $q->value(DB::raw('COALESCE(epo.estate_unit_type_master_pk, '.$expr.')'));

        return $pk > 0 ? $pk : null;
    }

    /**
     * Meter replacements logged for these possessions in the bill month (estate_update_reading,
     * type 'o'), in the shape EstateController::buildEstateMeterChangeMonthMap() derives.
     *
     * @param  array<int, int>  $possessionPks
     * @return array<int, array{m1: bool, m2: bool}>
     */
    private function meterReplacedMap(array $possessionPks, string $meterChangeMonth): array
    {
        if ($possessionPks === [] || ! Schema::hasTable('estate_update_reading')) {
            return [];
        }

        $map = [];
        $rows = DB::table('estate_update_reading')
            ->where('type', 'o')
            ->whereIn('estate_possession_details_pk', $possessionPks)
            ->where('meter_change_month', $meterChangeMonth)
            ->get(['estate_possession_details_pk', 'old_meter_no_one', 'new_meter_no_one', 'old_meter_no_two', 'new_meter_no_two']);
        foreach ($rows as $r) {
            $pk = (int) $r->estate_possession_details_pk;
            $map[$pk] ??= ['m1' => false, 'm2' => false];
            if ($r->new_meter_no_one !== null && (string) $r->new_meter_no_one !== '' && (string) $r->new_meter_no_one !== (string) $r->old_meter_no_one) {
                $map[$pk]['m1'] = true;
            }
            if ($r->new_meter_no_two !== null && (string) $r->new_meter_no_two !== '' && (string) $r->new_meter_no_two !== (string) $r->old_meter_no_two) {
                $map[$pk]['m2'] = true;
            }
        }

        return $map;
    }

    private function monthEnd(string $billMonth, string $billYear): ?Carbon
    {
        try {
            return Carbon::parse('1 '.trim($billMonth).' '.trim($billYear))->endOfMonth();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
