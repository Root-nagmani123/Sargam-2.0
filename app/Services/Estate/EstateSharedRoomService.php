<?php

namespace App\Services\Estate;

use App\Support\EstateBillCharges;
use App\Support\EstateSharedBillSplit;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    /** meter => [previous reading, current reading, charge] columns of estate_month_reading_details_other */
    private const METER_COLUMNS = [
        'm1' => ['last_month_elec_red', 'curr_month_elec_red', 'meter_one_elec_charge'],
        'm2' => ['last_month_elec_red2', 'curr_month_elec_red2', 'meter_two_elec_charge'],
    ];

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
     * Occupants who count for a bill month: everyone who lived in the room on any day of it — moved in
     * by its last day, and still there or returned on or after its first. Someone who leaves pays an
     * equal share for the leaving month, whether they leave before or after its reading is saved
     * (Estate, 2026-12-28). A returned possession with no return date counts only if it was billed for
     * the month. The same people are used for electricity, licence fee and sharing_count.
     * Lowest possession pk first.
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
            ->where(function ($q) use ($monthStartDate, $billMonth, $billYear) {
                $q->whereNull('epo.return_home_status')
                    ->orWhere('epo.return_home_status', 0)
                    ->orWhereDate('epo.current_meter_reading_date', '>=', $monthStartDate)
                    ->orWhere(function ($q2) use ($billMonth, $billYear) {
                        $q2->whereNull('epo.current_meter_reading_date')
                            ->whereExists(function ($bill) use ($billMonth, $billYear) {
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
     * A later month of the room has a saved reading, so this month's water and licence amounts are settled.
     * The row a new occupant starts with does not count: nothing has been billed for that month yet.
     */
    public function hasLaterReadMonth(int $housePk, string $billMonth, string $billYear): bool
    {
        $end = $this->monthEnd($billMonth, $billYear);
        if (! $end) {
            return false;
        }
        $rows = DB::table('estate_month_reading_details_other as emro')
            ->join('estate_possession_other as epo', 'emro.estate_possession_other_pk', '=', 'epo.pk')
            ->where('epo.estate_house_master_pk', $housePk)
            ->get(['emro.*']);

        return $this->readRows($rows)
            ->contains(fn ($row) => $this->monthEnd((string) $row->bill_month, (string) $row->bill_year)?->gt($end) ?? false);
    }

    /**
     * Water and full licence fee the room's bills of an EARLIER month carry, for a bill added to that
     * month later. Unverified bills first (the admin may have set their water after one was verified).
     * An amount is left out when no bill has it; empty for the room's latest month, which follows
     * Define House.
     *
     * @return array{water_charges?: float, licence_fees?: float}
     */
    public function settledMonthCharges(int $housePk, string $billMonth, string $billYear): array
    {
        if (! $this->isShared($housePk) || ! $this->hasLaterReadMonth($housePk, $billMonth, $billYear)) {
            return [];
        }

        return $this->chargesOnBills(
            $this->lockedRowsForMonth($housePk, $billMonth, $billYear),
            (float) DB::table('estate_house_master')->where('pk', $housePk)->value('licence_fee')
        );
    }

    /** @return array{water_charges?: float, licence_fees?: float} */
    private function chargesOnBills(Collection $rows, float $masterLicence): array
    {
        $charges = [];
        $ordered = $rows->sortBy(fn ($row) => [EstateBillCharges::isIssuedBill($row->notify_employee_status ?? 0) ? 1 : 0, (int) $row->pk]);
        foreach ($ordered as $row) {
            $onBill = EstateBillCharges::fromHouseMaster(null, $row->licence_fees ?? null);
            // 0 is an amount here: the admin can waive a month's water. Only null means "not set".
            if (($row->water_charges ?? null) !== null) {
                $onBill['water_charges'] = (float) $row->water_charges;
            }
            if (isset($onBill['licence_fees'])) {
                $onBill['licence_fees'] = EstateSharedBillSplit::fullLicenceFee($onBill['licence_fees'], (int) ($row->{self::SHARE_COLUMN} ?? 1), $masterLicence);
            }
            $charges += $onBill;
        }

        return $charges;
    }

    /**
     * What the room's bills carry per month, over everyone billed on it. Taken before and after a change
     * that removes a bill, it shows whether a charge was left with nobody ({@see monthsWithLostCharges()}).
     *
     * @return array<string, array{month: string, electricity: float, licence: float, due: float, verified: bool}> by Y-m
     */
    public function monthCharges(int $housePk): array
    {
        $masterLicence = (float) DB::table('estate_house_master')->where('pk', $housePk)->value('licence_fee');

        return DB::table('estate_month_reading_details_other as emro')
            ->join('estate_possession_other as epo', 'emro.estate_possession_other_pk', '=', 'epo.pk')
            ->where('epo.estate_house_master_pk', $housePk)
            ->get(['emro.*'])
            ->groupBy(fn ($row) => $this->monthEnd((string) $row->bill_month, (string) $row->bill_year)?->format('Y-m') ?? '')
            ->forget('')
            ->map(fn (Collection $rows) => [
                'month' => trim($rows->first()->bill_month.' '.$rows->first()->bill_year),
                'electricity' => (float) $rows->sum(fn ($row) => (float) ($row->electricty_charges ?? 0)),
                'licence' => (float) $rows->sum(fn ($row) => (float) ($row->licence_fees ?? 0)),
                'due' => (float) ($this->chargesOnBills($rows, $masterLicence)['licence_fees'] ?? 0),
                'verified' => $rows->contains(fn ($row) => EstateBillCharges::isIssuedBill($row->notify_employee_status ?? 0)),
            ])
            ->all();
    }

    /**
     * Months whose electricity, or licence fee up to the whole fee, is no longer billed in full.
     *
     * @param  array<string, array{month: string, electricity: float, licence: float, due: float, verified: bool}>  $before
     * @return array<int, string> e.g. "October 2026"
     */
    public function monthsWithLostCharges(int $housePk, array $before): array
    {
        $after = $this->monthCharges($housePk);
        $lost = [];
        foreach ($before as $ym => $was) {
            $electricity = $after[$ym]['electricity'] ?? 0.0;
            $licence = $after[$ym]['licence'] ?? 0.0;
            if ($was['electricity'] - $electricity > 0.01 || min($was['licence'], $was['due']) - $licence > 0.01) {
                $lost[] = $was['month'];
            }
        }

        return $lost;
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
        $housePk = (int) $house->pk;
        $capacity = $this->capacity($housePk);
        $status = (int) ($house->vacant_renovation_status ?? 1);
        // Editing an occupied room in Define House saves its status as 2 (Occupied). A shared room people
        // already live in still takes the next one, up to its capacity (checked below).
        $sharedAndLivedIn = $status === 2 && $capacity > 1 && $this->activeOtherPossessionPks($housePk) !== [];
        if ($status !== 1 && ! $sharedAndLivedIn) {
            return 'Selected house is Under Renovation in Define House. Only Vacant houses can be allotted.';
        }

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

    /** Lock rooms (pk order, so two saves cannot deadlock). Call first thing inside a transaction. */
    public function lockRooms(array $housePks): void
    {
        $housePks = array_values(array_unique(array_filter(array_map('intval', $housePks), fn ($pk) => $pk > 0)));
        if ($housePks === []) {
            return;
        }
        DB::table('estate_house_master')->whereIn('pk', $housePks)->orderBy('pk')->lockForUpdate()->get(['pk']);
    }

    /**
     * Re-price the unverified bill rows of a shared room for one bill month.
     *
     * Once the month's reading is saved, everyone who lived in the room that month has a bill: a missing
     * row (they left before the reading, or were entered after it) is created here.
     * Electricity: the room's units (per meter), counted from the reading it was last billed up to,
     * priced with $slabCharge. A verified bill is final — no column of it is written — so what verified
     * bills already carry is taken off, and the rest is split equally among the unverified bills
     * (Estate, 2026-12-28). With nothing verified this is a plain equal split. Shares therefore add up
     * to the room's charge.
     * Licence fee: {@see EstateSharedBillSplit::licenceShares()}. Water: NOT split, it is the per-occupant
     * amount. In the room's latest billed month both are today's Define House amounts. An earlier month
     * keeps the amounts already on its bills (2026-12-28); only whole / half licence follows the head count.
     * Rows are recomputed from their readings every time, so calling this twice gives the same result.
     *
     * The room and its rows for the month are locked, so a bill cannot be verified between the read and
     * the write.
     *
     * @param  callable(?int, int): float  $slabCharge  (unit type pk, units) → amount
     * @return int rows updated
     */
    public function resplitMonth(int $housePk, string $billMonth, string $billYear, callable $slabCharge): int
    {
        if (! $this->isShared($housePk)) {
            return 0;
        }

        return DB::transaction(function () use ($housePk, $billMonth, $billYear, $slabCharge) {
            $this->lockRooms([$housePk]);

            return $this->resplitLockedMonth($housePk, $billMonth, $billYear, $slabCharge);
        });
    }

    private function resplitLockedMonth(int $housePk, string $billMonth, string $billYear, callable $slabCharge): int
    {
        $occupants = $this->occupantPossessionPksForMonth($housePk, $billMonth, $billYear);
        $n = count($occupants);
        if ($n === 0) {
            return 0;
        }

        $house = DB::table('estate_house_master')->where('pk', $housePk)->first();
        $allRows = $this->lockedRowsForMonth($housePk, $billMonth, $billYear);
        $closing = [
            'm1' => $this->lastClosingReading($housePk, $house, $billMonth, $billYear, 'm1'),
            'm2' => $this->lastClosingReading($housePk, $house, $billMonth, $billYear, 'm2'),
        ];

        $missing = array_values(array_diff($occupants, $allRows->keys()->map(fn ($pk) => (int) $pk)->all()));
        if ($missing !== [] && $this->createMissingRows($missing, $allRows, $closing, $billMonth, $billYear)) {
            $allRows = $this->lockedRowsForMonth($housePk, $billMonth, $billYear);
        }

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

        $unitTypePk = $this->unitTypePkForPossession($occupants[0]);
        $counted = $allRows->only(array_merge($open, $issued->keys()->all()));
        $replaced = $this->meterReplacedMap(
            $counted->keys()->map(fn ($pk) => (int) $pk)->values()->all(),
            trim($billMonth.' '.$billYear)
        );

        $shares = [];
        $raised = [];
        foreach (self::METER_COLUMNS as $meter => [$previousColumn, $currentColumn, $chargeColumn]) {
            $readings = [];
            $anyReplaced = false;
            foreach ($counted as $possPk => $row) {
                $wasReplaced = $replaced[(int) $possPk][$meter] ?? false;
                $anyReplaced = $anyReplaced || $wasReplaced;
                $readings[] = [
                    'previous' => (int) ($row->{$previousColumn} ?? 0),
                    'current' => (int) ($row->{$currentColumn} ?? 0),
                    'replaced' => $wasReplaced,
                ];
            }
            $units = EstateSharedBillSplit::roomUnitsFromRows($readings, $closing[$meter]);
            $charge = $units > 0 ? (float) $slabCharge($unitTypePk, $units) : 0.0;
            $alreadyCharged = (float) $issued->sum(fn ($row) => (float) ($row->{$chargeColumn} ?? 0));
            $shares[$meter] = EstateSharedBillSplit::splitEqually(max(0.0, $charge - $alreadyCharged), count($open));

            // Show the reading the bill is really priced from, not an older one the row was copied from.
            foreach ($open as $possPk) {
                $row = $allRows->get($possPk);
                if (! $anyReplaced && $closing[$meter] !== null
                    && (int) ($row->{$previousColumn} ?? 0) < $closing[$meter]
                    && $closing[$meter] <= (int) ($row->{$currentColumn} ?? 0)) {
                    $raised[$possPk][$previousColumn] = $closing[$meter];
                }
            }
        }

        $masterLicence = (float) ($house->licence_fee ?? 0);
        $settled = $this->hasLaterReadMonth($housePk, $billMonth, $billYear);
        $settledCharges = $settled ? $this->chargesOnBills($allRows, $masterLicence) : [];
        $master = $house ? EstateBillCharges::fromHouseMaster($house->water_charge ?? null, $house->licence_fee ?? null) : [];
        // Water is NOT split: in a shared room Define House water_charge is the per-occupant amount, and
        // the Estate admin sets it from Generate Estate Bill for Other (updateSharedRoomWaterChargeForOther).
        // Licence fee is not divided: one occupant pays it all, two or more pay half each (2026-12-17).
        $charges = $settledCharges + $master;

        $updated = 0;
        foreach ($open as $i => $possPk) {
            $update = ($raised[$possPk] ?? []) + [
                'meter_one_elec_charge' => $shares['m1'][$i],
                'meter_two_elec_charge' => $shares['m2'][$i],
                'electricty_charges' => round($shares['m1'][$i] + $shares['m2'][$i], 2),
            ];
            // An earlier month's bill keeps its own amounts; one without them takes its room-mates'.
            $own = $settled ? $this->chargesOnBills(collect([$allRows->get($possPk)]), $masterLicence) : [];
            $own += $charges;
            if (isset($own['water_charges'])) {
                $update['water_charges'] = $own['water_charges'];
            }
            if (isset($own['licence_fees'])) {
                $update['licence_fees'] = EstateSharedBillSplit::licenceShares($own['licence_fees'], $n)[0];
            }
            if ($this->shareCountSupported()) {
                $update[self::SHARE_COLUMN] = $n;
            }

            // Checked again in the write itself: a verified bill is never overwritten.
            $updated += self::whereNotIssued(
                DB::table('estate_month_reading_details_other')->where('pk', (int) $allRows->get($possPk)->pk)
            )->update($update);
        }

        return $updated;
    }

    /** Limit a query on estate_month_reading_details_other to bills that are not verified. */
    public static function whereNotIssued(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('notify_employee_status')->orWhere('notify_employee_status', '<>', 1));
    }

    /**
     * Everyone billed on this room for the month, by possession pk, locked and read as currently
     * committed — the latest row if a month somehow has two, but a verified row always wins.
     */
    private function lockedRowsForMonth(int $housePk, string $billMonth, string $billYear): Collection
    {
        $pks = DB::table('estate_month_reading_details_other as emro')
            ->join('estate_possession_other as epo', 'emro.estate_possession_other_pk', '=', 'epo.pk')
            ->where('epo.estate_house_master_pk', $housePk)
            ->where('emro.bill_month', $billMonth)
            ->where('emro.bill_year', $billYear)
            ->pluck('emro.pk')
            ->all();
        if ($pks === []) {
            return collect();
        }

        return DB::table('estate_month_reading_details_other')
            ->whereIn('pk', $pks)
            ->orderBy('pk')
            ->lockForUpdate()
            ->get()
            ->sortBy(fn ($row) => [EstateBillCharges::isIssuedBill($row->notify_employee_status ?? 0) ? 1 : 0, (int) $row->pk])
            ->keyBy('estate_possession_other_pk');
    }

    /**
     * Rows that came from a meter-reading save, as opposed to the row a possession starts with (its
     * first row, holding only the joining reading).
     */
    private function readRows(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }
        $firstPks = DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', $rows->pluck('estate_possession_other_pk')->unique()->all())
            ->groupBy('estate_possession_other_pk')
            ->select(DB::raw('MIN(pk) as first_pk'))
            ->pluck('first_pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();

        return $rows->filter(fn ($row) => ! in_array((int) $row->pk, $firstPks, true)
            || (int) ($row->curr_month_elec_red ?? 0) !== (int) ($row->last_month_elec_red ?? 0)
            || (int) ($row->curr_month_elec_red2 ?? 0) !== (int) ($row->last_month_elec_red2 ?? 0));
    }

    /**
     * The reading the room was billed up to before this month: the highest closing reading of its latest
     * earlier month with a saved reading, over everyone billed then — people who have left included.
     */
    private function lastClosingReading(int $housePk, ?object $house, string $billMonth, string $billYear, string $meter): ?int
    {
        $monthEnd = $this->monthEnd($billMonth, $billYear);
        if (! $monthEnd) {
            return null;
        }
        $houseNo = trim((string) ($house->house_no ?? ''));
        $rows = DB::table('estate_month_reading_details_other as emro')
            ->join('estate_possession_other as epo', 'emro.estate_possession_other_pk', '=', 'epo.pk')
            ->where('epo.estate_house_master_pk', $housePk)
            // Possessions once moved in place carry an earlier room's rows; those readings are another meter's.
            ->when($houseNo !== '', fn ($q) => $q->where(fn ($q2) => $q2->whereNull('emro.house_no')
                ->orWhere('emro.house_no', '')->orWhere('emro.house_no', $houseNo)))
            ->get(['emro.*']);

        $byMonth = $this->readRows($rows)
            ->groupBy(fn ($row) => $this->monthEnd((string) $row->bill_month, (string) $row->bill_year)?->format('Y-m') ?? '')
            ->filter(fn ($group, $ym) => $ym !== '' && $ym < $monthEnd->format('Y-m'));
        if ($byMonth->isEmpty()) {
            return null;
        }
        $latest = $byMonth->sortKeys()->last();

        // A meter replaced in that month: only the new meter's readings carry on.
        $first = $latest->first();
        $replaced = $this->meterReplacedMap(
            $latest->pluck('estate_possession_other_pk')->map(fn ($pk) => (int) $pk)->all(),
            trim($first->bill_month.' '.$first->bill_year)
        );
        $onNewMeter = $latest->filter(fn ($row) => $replaced[(int) $row->estate_possession_other_pk][$meter] ?? false);
        $column = self::METER_COLUMNS[$meter][1];

        return (int) ($onNewMeter->isNotEmpty() ? $onNewMeter : $latest)->max($column);
    }

    /**
     * Where a meter that was never read for this occupant opens, for the month being saved; null when that is
     * not known or does not apply. An occupant entered before the room was shared may have left a reading
     * blank, and a blank is stored as 0 on their bill. It is not a reading of 0: the meter opens at the first
     * one recorded for it, their own if entered since, otherwise a room-mate's. Worked out when a reading is
     * saved and not copied onto bills, so a verified bill is left alone and a corrected joining reading counts.
     *
     * The caller applies it only to a bill that holds 0 for the meter.
     *
     * @return array<string, ?int> meter => reading
     */
    public function neverReadMeterOpenings(int $possessionPk, int $housePk, string $billMonth, string $billYear): array
    {
        $end = $this->monthEnd($billMonth, $billYear);
        $people = DB::table('estate_possession_other')->where('estate_house_master_pk', $housePk)->get()->keyBy('pk');
        $own = $people->get($possessionPk);
        if (! $end || ! $own) {
            return [];
        }
        $month = $end->format('Y-m');
        $bills = DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', $people->keys()->all())
            ->orderBy('pk')
            ->get()
            ->each(fn ($row) => $row->ym = $this->monthEnd((string) $row->bill_month, (string) $row->bill_year)?->format('Y-m') ?? '')
            ->sortBy(fn ($row) => [$row->ym, (int) $row->pk])
            ->groupBy('estate_possession_other_pk');
        // Lived in the room at the same time as this occupant.
        $roomMates = $people->except([$possessionPk])->filter(fn ($p) => (int) ($p->return_home_status ?? 0) === 0
            || ($p->current_meter_reading_date && (! $own->possession_date_oth || $p->current_meter_reading_date >= $own->possession_date_oth)));

        $openings = [];
        foreach (self::METER_COLUMNS as $meter => [$previousColumn, $currentColumn]) {
            $field = $meter === 'm2' ? 'meter_reading_oth1' : 'meter_reading_oth';
            $blank = fn ($p) => trim((string) ($p->{$field} ?? '')) === '';
            if (! $blank($own)) {
                // Entered on the possession after its latest bill was verified, so the bill still holds 0.
                $latest = $bills->get($possessionPk)?->last();
                $openings[$meter] = $latest && $latest->ym <= $month && (int) $own->{$field} > 0 ? (int) $own->{$field} : null;

                continue;
            }
            // Read from their bills: Return House can leave a leaver's possession without its readings.
            $openings[$meter] = $roomMates
                ->map(function ($p) use ($bills, $month, $previousColumn, $currentColumn, $field) {
                    $theirs = $bills->get($p->pk, collect());
                    $row = $theirs->last(fn ($r) => $r->ym <= $month);
                    if (! $row) {
                        return (int) ($theirs->first()->{$previousColumn} ?? 0);
                    }
                    $reading = (int) ($row->ym === $month ? $row->{$previousColumn} : $row->{$currentColumn});

                    return $reading > 0 || $row->pk !== $theirs->last()->pk || (int) $row->{$currentColumn} > 0
                        ? $reading
                        : (int) $p->{$field};
                })
                ->filter(fn ($reading) => $reading > 0)
                ->min();
        }

        return $openings;
    }

    /**
     * Give each of these occupants the bill row the month's reading save did not. Nothing is created
     * while the month has no saved reading. Charges are filled in by the re-split that follows.
     *
     * @param  array<int, int>  $possessionPks
     * @param  array<string, ?int>  $closing  meter => reading the room was last billed up to
     */
    private function createMissingRows(array $possessionPks, Collection $rows, array $closing, string $billMonth, string $billYear): bool
    {
        $read = $this->readRows($rows);
        if ($read->isEmpty()) {
            return false;
        }
        $template = $read->sortBy('pk')->last();
        $replaced = $this->meterReplacedMap(
            $rows->keys()->map(fn ($pk) => (int) $pk)->values()->all(),
            trim($billMonth.' '.$billYear)
        );

        $new = [
            'from_date' => $template->from_date,
            'to_date' => $template->to_date,
            'bill_month' => $billMonth,
            'bill_year' => $billYear,
            'house_no' => $template->house_no,
            'meter_one' => $template->meter_one,
            'meter_two' => $template->meter_two,
            // Not set yet (the column default 0 would read as "no water charge").
            'water_charges' => null,
            'notify_employee_status' => 0,
            'process_status' => 0,
            'created_date' => now(),
        ];
        foreach (self::METER_COLUMNS as $meter => [$previousColumn, $currentColumn]) {
            $onNewMeter = $read->filter(fn ($row) => $replaced[(int) $row->estate_possession_other_pk][$meter] ?? false);
            if ($onNewMeter->isNotEmpty()) {
                // A new meter starts from 0.
                $new[$previousColumn] = 0;
                $new[$currentColumn] = (int) $onNewMeter->max($currentColumn);

                continue;
            }
            $current = (int) $read->max($currentColumn);
            $previous = (int) $read->min($previousColumn);
            if ($closing[$meter] !== null && $closing[$meter] <= $current) {
                $previous = max($previous, $closing[$meter]);
            }
            $new[$previousColumn] = $previous;
            $new[$currentColumn] = $current;
        }

        foreach ($possessionPks as $possPk) {
            DB::table('estate_month_reading_details_other')->insert(['estate_possession_other_pk' => $possPk] + $new);
            // As a reading save does: the edit form is filled from this value. Only for the latest bill.
            if (! $this->hasLaterBill((int) $possPk, $billMonth, $billYear)) {
                DB::table('estate_possession_other')->where('pk', $possPk)->update([
                    'meter_reading_oth' => $new[self::METER_COLUMNS['m1'][1]],
                    'meter_reading_oth1' => $new[self::METER_COLUMNS['m2'][1]],
                ]);
            }
            DB::afterCommit(fn () => Log::info('Estate shared room: bill created for an occupant without one', [
                'possession_pk' => $possPk,
                'bill_month' => $billMonth,
                'bill_year' => $billYear,
            ]));
        }

        return true;
    }

    private function hasLaterBill(int $possessionPk, string $billMonth, string $billYear): bool
    {
        $end = $this->monthEnd($billMonth, $billYear);

        return DB::table('estate_month_reading_details_other')
            ->where('estate_possession_other_pk', $possessionPk)
            ->get(['bill_month', 'bill_year'])
            ->contains(fn ($row) => $this->monthEnd((string) $row->bill_month, (string) $row->bill_year)?->gt($end) ?? false);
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
