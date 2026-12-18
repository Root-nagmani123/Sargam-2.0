<?php

namespace App\Services\Estate;

use App\Support\EstateBillCharges;
use App\Support\EstateSharedBillSplit;
use Carbon\Carbon;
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
     * still there or returned only after it. Lowest possession pk first.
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

        return DB::table('estate_possession_other')
            ->where('estate_house_master_pk', $housePk)
            ->where(function ($q) use ($monthEndDate) {
                $q->whereNull('possession_date_oth')
                    ->orWhereDate('possession_date_oth', '<=', $monthEndDate);
            })
            ->where(function ($q) use ($monthEndDate) {
                $q->whereNull('return_home_status')
                    ->orWhere('return_home_status', 0)
                    ->orWhere(function ($q2) use ($monthEndDate) {
                        $q2->whereNotNull('current_meter_reading_date')
                            ->whereDate('current_meter_reading_date', '>', $monthEndDate);
                    });
            })
            ->orderBy('pk')
            ->pluck('pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();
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
     * Re-price every occupant's bill row of a shared room for one bill month.
     *
     * Electricity: room units (largest per-row units, per meter) priced with $slabCharge, then split.
     * Licence fee: today's Define House amount split. Water: today's Define House amount, NOT split — it is
     * the per-occupant amount for a shared room. An issued (verified) row keeps
     * its amounts, the same rule {@see EstateBillCharges} applies to single-occupant bills.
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

        // One bill row per occupant for the month — the latest if a month somehow has two.
        $rows = DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', $occupants)
            ->where('bill_month', $billMonth)
            ->where('bill_year', $billYear)
            ->orderBy('pk')
            ->get()
            ->keyBy('estate_possession_other_pk');
        if ($rows->isEmpty()) {
            return 0;
        }

        $house = DB::table('estate_house_master')->where('pk', $housePk)->first();
        $unitTypePk = $this->unitTypePkForPossession($occupants[0]);
        $replaced = $this->meterReplacedMap($occupants, trim($billMonth.' '.$billYear));

        $units1 = [];
        $units2 = [];
        foreach ($rows as $possPk => $row) {
            $units1[] = EstateSharedBillSplit::rowUnits(
                (int) ($row->last_month_elec_red ?? 0),
                (int) ($row->curr_month_elec_red ?? 0),
                $replaced[(int) $possPk]['m1'] ?? false
            );
            $units2[] = EstateSharedBillSplit::rowUnits(
                (int) ($row->last_month_elec_red2 ?? 0),
                (int) ($row->curr_month_elec_red2 ?? 0),
                $replaced[(int) $possPk]['m2'] ?? false
            );
        }
        $room1 = EstateSharedBillSplit::roomUnits($units1);
        $room2 = EstateSharedBillSplit::roomUnits($units2);
        $elec1 = $room1 > 0 ? (float) $slabCharge($unitTypePk, $room1) : 0.0;
        $elec2 = $room2 > 0 ? (float) $slabCharge($unitTypePk, $room2) : 0.0;

        $shares1 = EstateSharedBillSplit::splitEqually($elec1, $n);
        $shares2 = EstateSharedBillSplit::splitEqually($elec2, $n);

        $master = $house ? EstateBillCharges::fromHouseMaster($house->water_charge ?? null, $house->licence_fee ?? null) : [];
        // Water is NOT split: in a shared room Define House water_charge is the per-occupant amount, and
        // the Estate admin sets it from Generate Estate Bill for Other (updateSharedRoomWaterChargeForOther).
        $waterEach = $master['water_charges'] ?? null;
        // Licence fee is not divided: one occupant pays it all, two or more pay half each (2026-12-17).
        $licenceShares = isset($master['licence_fees']) ? EstateSharedBillSplit::licenceShares((float) $master['licence_fees'], $n) : null;

        $updated = 0;
        foreach ($occupants as $i => $possPk) {
            $row = $rows->get($possPk);
            if (! $row) {
                continue; // this occupant's row for the month is created by the next meter-reading save
            }

            $update = [
                'meter_one_elec_charge' => $shares1[$i],
                'meter_two_elec_charge' => $shares2[$i],
                'electricty_charges' => round($shares1[$i] + $shares2[$i], 2),
            ];
            if (! EstateBillCharges::isIssuedBill($row->notify_employee_status ?? 0)) {
                if ($waterEach !== null) {
                    $update['water_charges'] = $waterEach;
                }
                if ($licenceShares !== null) {
                    $update['licence_fees'] = $licenceShares[$i];
                }
            }
            if ($this->shareCountSupported()) {
                $update[self::SHARE_COLUMN] = $n;
            }

            DB::table('estate_month_reading_details_other')->where('pk', (int) $row->pk)->update($update);
            $updated++;
        }

        return $updated;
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
