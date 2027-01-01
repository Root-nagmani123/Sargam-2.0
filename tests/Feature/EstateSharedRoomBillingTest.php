<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\EstateController;
use App\Models\User;
use App\Services\Estate\EstateSharedRoomService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Estate: split bill for shared rooms (Others chain) and billing history after a room change.
 * See docs/estate-split-bill-and-billing-history.md. Runs against the app database, rolled back.
 *
 * estate_house_master.max_occupants is a DBA column that may not exist yet, so the shared-room
 * tests swap in a service that reports a capacity for one room — the code path is the same.
 */
class EstateSharedRoomBillingTest extends TestCase
{
    // The trait's setUp() opens the rolled-back transaction. A class setUp() overrides a trait method, so
    // it must be aliased and called — parent::setUp() alone skips it and every write here gets committed.
    use RollsBackAgainstAppDatabase {
        setUp as rollsBackSetUp;
    }

    protected function setUp(): void
    {
        $this->rollsBackSetUp();
        // Return House also writes a JSON file, which no transaction rolls back.
        Storage::fake('local');
        // Bill lists are cached; a cached payload from before the change would hide what we test.
        foreach (['ESTATE_UPDATE_METER_READING_CACHE_ENABLED', 'ESTATE_LIST_METER_READING_CACHE_ENABLED', 'ESTATE_BILL_REPORT_GRID_CACHE_ENABLED'] as $k) {
            putenv("{$k}=false");
            $_ENV[$k] = $_SERVER[$k] = 'false';
        }
    }

    private function actAsEstateAdmin(): User
    {
        $admin = $this->userWithRole('Estate Admin');
        $roles = $admin->roles()->pluck('name')->all();
        $this->actingAs($admin)->withSession(['user_roles' => $roles]);
        session(['user_roles' => $roles]);

        return $admin;
    }

    /** Requesters (estate_other_req) with no active possession. */
    private function freeRequesters(int $n): array
    {
        $pks = DB::table('estate_other_req as r')
            ->whereNotExists(function ($q) {
                $q->from('estate_possession_other as p')
                    ->whereColumn('p.estate_other_req_pk', 'r.pk')
                    ->where(fn ($q2) => $q2->whereNull('p.return_home_status')->orWhere('p.return_home_status', 0));
            })
            ->orderBy('r.pk')
            ->limit($n)
            ->pluck('r.pk')
            ->all();
        $pks = array_map('intval', $pks);
        // Not enough on this copy: make the rest inside the rolled-back transaction.
        for ($i = count($pks); $i < $n; $i++) {
            $pks[] = (int) DB::table('estate_other_req')->insertGetId([
                'emp_name' => 'Shared Room Test '.($i + 1),
                'section' => 'Test',
                'status' => 0,
                'request_no_oth' => 'oth-req-test-'.($i + 1),
            ]);
        }

        return $pks;
    }

    /** A vacant room nobody occupies in either chain, with one meter and a licence fee. */
    private function vacantRoom(): object
    {
        $house = DB::table('estate_house_master as h')
            ->where('h.vacant_renovation_status', 1)
            ->where('h.used_home_status', 0)
            ->where('h.meter_one', '>', 0)
            // One meter: a shared room with two needs both readings, which only the two-meter test posts.
            ->where(fn ($q) => $q->whereNull('h.meter_two')->orWhere('h.meter_two', 0))
            ->where('h.licence_fee', '>', 0)
            ->where('h.water_charge', '>', 0)
            // Start from a room that is not shared; a test that needs sharing sets it with shareRoom().
            ->when(Schema::hasColumn('estate_house_master', EstateSharedRoomService::CAPACITY_COLUMN),
                fn ($q) => $q->where('h.'.EstateSharedRoomService::CAPACITY_COLUMN, '<=', 1))
            ->whereNotExists(fn ($q) => $q->from('estate_possession_other as p')->whereColumn('p.estate_house_master_pk', 'h.pk')->where('p.return_home_status', 0))
            ->whereNotExists(fn ($q) => $q->from('estate_possession_details as d')->whereColumn('d.estate_house_master_pk', 'h.pk')->where('d.return_home_status', 0))
            ->orderBy('h.pk')
            ->first();
        if (! $house) {
            $this->markTestSkipped('needs a vacant estate_house_master row with meter and charges');
        }

        return $house;
    }

    private function shareRoom(int $housePk, int $capacity): void
    {
        // Column present (migration run): set it on the row, inside the rolled-back transaction.
        if (Schema::hasColumn('estate_house_master', EstateSharedRoomService::CAPACITY_COLUMN)) {
            DB::table('estate_house_master')->where('pk', $housePk)->update([EstateSharedRoomService::CAPACITY_COLUMN => $capacity]);
            $this->app->forgetInstance(EstateSharedRoomService::class);

            return;
        }

        $this->app->instance(EstateSharedRoomService::class, new class($housePk, $capacity) extends EstateSharedRoomService
        {
            public function __construct(private int $sharedHousePk, private int $sharedCapacity) {}

            public function capacitySupported(): bool
            {
                return true;
            }

            public function shareCountSupported(): bool
            {
                return false;
            }

            public function capacities(array $housePks): array
            {
                $out = [];
                foreach ($housePks as $pk) {
                    $out[(int) $pk] = (int) $pk === $this->sharedHousePk ? $this->sharedCapacity : 1;
                }

                return $out;
            }
        });
    }

    private function allot(int $requesterPk, object $house, string $date, int $reading): TestResponse
    {
        return $this->post(route('admin.estate.possession-view.store'), [
            'estate_other_req_pk' => $requesterPk,
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $date,
            'allotment_date' => $date,
            'meter_reading_oth' => $reading,
        ]);
    }

    private function activePossession(int $requesterPk): object
    {
        return DB::table('estate_possession_other')
            ->where('estate_other_req_pk', $requesterPk)
            ->where('return_home_status', 0)
            ->orderByDesc('pk')
            ->first();
    }

    public function test_two_occupants_of_a_shared_room_each_pay_half_the_licence_and_share_electricity(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        $this->shareRoom((int) $house->pk, 3);
        [$a, $b] = $this->freeRequesters(2);
        $month = now()->subMonth()->startOfMonth();

        $this->allot($a, $house, $month->toDateString(), 5000)->assertSessionHas('success');
        $this->allot($b, $house, $month->copy()->addDays(9)->toDateString(), 5000)->assertSessionHas('success');

        $possA = $this->activePossession($a);
        $possB = $this->activePossession($b);
        $this->assertSame((int) $house->pk, (int) $possB->estate_house_master_pk, 'second occupant allotted into the same room');

        // Licence fee: once a second occupant moves in, each pays half of it (not divided, 2026-12-17).
        $half = round((float) $house->licence_fee / 2, 2);
        $rowA = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possA->pk)->first();
        $rowB = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possB->pk)->first();
        $this->assertEqualsWithDelta($half, (float) $rowA->licence_fees, 0.001);
        $this->assertEqualsWithDelta($half, (float) $rowB->licence_fees, 0.001);

        // One reading on the room's row bills both occupants.
        $this->post(route('admin.estate.update-meter-reading-of-other.store'), [
            'readings' => [['pk' => $rowA->pk, 'meter_slot' => 1, 'selected' => '1', 'curr_month_elec_red' => 5300]],
            'reading_bill_month' => $month->format('Y-m'),
            'reading_meter_reading_date' => $month->copy()->endOfMonth()->toDateString(),
        ])->assertSessionHasNoErrors();

        $rowA = DB::table('estate_month_reading_details_other')->where('pk', $rowA->pk)->first();
        $rowB = DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->first();
        $this->assertSame(5300, (int) $rowA->curr_month_elec_red);
        $this->assertSame(5300, (int) $rowB->curr_month_elec_red, 'room-mate row got the same reading');

        // Electricity: slab on the ROOM's 300 units, then halved.
        $service = app(EstateSharedRoomService::class);
        $unitType = (new \ReflectionMethod(EstateSharedRoomService::class, 'unitTypePkForPossession'))->invoke($service, (int) $possA->pk);
        $roomCharge = (new \ReflectionMethod(EstateController::class, 'calculateElectricChargeForUnits'))
            ->invoke(app(EstateController::class), $unitType, 300);
        $this->assertGreaterThan(0, $roomCharge, 'electric slabs are configured');
        $this->assertEqualsWithDelta($roomCharge, (float) $rowA->electricty_charges + (float) $rowB->electricty_charges, 0.001);
        $this->assertEqualsWithDelta((float) $rowA->electricty_charges, (float) $rowB->electricty_charges, 0.011);
        // Water is per occupant, not split: each bill carries Define House's full amount.
        $this->assertEqualsWithDelta((float) $house->water_charge, (float) $rowA->water_charges, 0.001);
        $this->assertEqualsWithDelta((float) $house->water_charge, (float) $rowB->water_charges, 0.001);

        if (Schema::hasColumn('estate_month_reading_details_other', EstateSharedRoomService::SHARE_COLUMN)) {
            $this->assertSame(2, (int) $rowA->sharing_count);
            $this->assertSame(2, (int) $rowB->sharing_count);
        }
    }

    public function test_a_full_shared_room_takes_no_more_occupants_and_an_unshared_room_takes_one(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        [$a, $b, $c] = $this->freeRequesters(3);
        $date = now()->subMonth()->startOfMonth()->toDateString();

        // Not shared: second allotment is refused exactly as before.
        $this->allot($a, $house, $date, 100)->assertSessionHas('success');
        $this->allot($b, $house, $date, 100)->assertSessionHas('error');

        $this->shareRoom((int) $house->pk, 2);
        $this->allot($b, $house, $date, 100)->assertSessionHas('success');
        $this->allot($c, $house, $date, 100)->assertSessionHas('error', 'Selected room is full (2 of 2 occupants). Please choose another room.');
    }

    public function test_room_change_keeps_the_previous_rooms_bills_on_the_old_possession(): void
    {
        $this->actAsEstateAdmin();
        $poss = DB::table('estate_possession_other as p')
            ->where('p.return_home_status', 0)
            ->whereRaw('(SELECT COUNT(*) FROM estate_month_reading_details_other r WHERE r.estate_possession_other_pk = p.pk) > 1')
            ->orderBy('p.pk')
            ->first();
        if (! $poss) {
            $this->markTestSkipped('needs an active Others possession with billing history');
        }
        $before = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $poss->pk)->orderBy('pk')->get(['pk', 'house_no', 'curr_month_elec_red', 'licence_fees']);
        $newRoom = $this->vacantRoom();

        $this->post(route('admin.estate.possession-view.store'), [
            'id' => $poss->pk,
            'estate_other_req_pk' => $poss->estate_other_req_pk,
            'estate_campus_master_pk' => $newRoom->estate_campus_master_pk,
            'estate_block_master_pk' => $newRoom->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $newRoom->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $newRoom->pk,
            'possession_date_oth' => now()->toDateString(),
            'allotment_date' => now()->toDateString(),
            'meter_reading_oth' => 10,
        ])->assertSessionHas('success');

        $old = DB::table('estate_possession_other')->where('pk', $poss->pk)->first();
        $this->assertSame(1, (int) $old->return_home_status, 'old possession closed');
        $this->assertSame((int) $poss->estate_house_master_pk, (int) $old->estate_house_master_pk, 'old possession still points at the old room');

        $after = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $poss->pk)->orderBy('pk')->get(['pk', 'house_no', 'curr_month_elec_red', 'licence_fees']);
        $this->assertEquals($before, $after, 'previous room bills untouched');

        $new = $this->activePossession((int) $poss->estate_other_req_pk);
        $this->assertNotSame((int) $poss->pk, (int) $new->pk);
        $this->assertSame((int) $newRoom->pk, (int) $new->estate_house_master_pk);
        $this->assertSame(1, DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $new->pk)->count());
    }

    public function test_possession_with_bills_cannot_be_deleted(): void
    {
        $this->actAsEstateAdmin();
        $poss = DB::table('estate_possession_other as p')
            ->whereRaw('(SELECT COUNT(*) FROM estate_month_reading_details_other r WHERE r.estate_possession_other_pk = p.pk) > 1')
            ->orderBy('p.pk')
            ->first();
        if (! $poss) {
            $this->markTestSkipped('needs an Others possession with billing history');
        }
        $bills = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $poss->pk)->count();

        $this->deleteJson(route('admin.estate.possession-delete', $poss->pk))->assertStatus(422);

        $this->assertTrue(DB::table('estate_possession_other')->where('pk', $poss->pk)->exists());
        $this->assertSame($bills, DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $poss->pk)->count());
    }

    public function test_bills_of_a_returned_possession_still_show_for_their_month(): void
    {
        $this->actAsEstateAdmin();
        $bill = DB::table('estate_month_reading_details_other as r')
            ->join('estate_possession_other as p', 'p.pk', '=', 'r.estate_possession_other_pk')
            ->where('p.return_home_status', 1)
            ->whereNotNull('p.estate_house_master_pk')
            ->whereIn('r.bill_month', ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'])
            ->orderByDesc('r.pk')
            ->first(['r.pk', 'r.bill_month', 'r.bill_year']);
        if (! $bill) {
            $this->markTestSkipped('needs a bill on a returned Others possession');
        }
        $ym = Carbon::parse('1 '.$bill->bill_month.' '.$bill->bill_year)->format('Y-m');

        $rows = $this->getJson(route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => $ym]))
            ->assertOk()
            ->json('data');

        $this->assertContains((int) $bill->pk, array_map(fn ($r) => (int) $r['pk'], $rows));
    }

    /** Two occupants of a shared room with this month's bill rows, A first. */
    private function sharedRoomWithTwoBills(int $capacity = 3): array
    {
        $house = $this->vacantRoom();
        $this->shareRoom((int) $house->pk, $capacity);
        [$a, $b] = $this->freeRequesters(2);
        $month = now()->subMonth()->startOfMonth();
        $this->allot($a, $house, $month->toDateString(), 5000)->assertSessionHas('success');
        $this->allot($b, $house, $month->toDateString(), 5000)->assertSessionHas('success');
        $rowA = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($a)->pk)->first();
        $rowB = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($b)->pk)->first();

        return [$house, $rowA, $rowB];
    }

    public function test_water_charge_set_on_one_shared_room_bill_goes_to_room_mates_and_define_house(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBills();

        $this->postJson(route('admin.estate.generate-estate-bill-for-other.water-charge'), ['pk' => $rowA->pk, 'water_charges' => 37.5])
            ->assertOk()
            ->assertJson(['status' => true, 'updated' => 2, 'locked' => []]);

        $this->assertEqualsWithDelta(37.5, (float) DB::table('estate_month_reading_details_other')->where('pk', $rowA->pk)->value('water_charges'), 0.001);
        $this->assertEqualsWithDelta(37.5, (float) DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->value('water_charges'), 0.001);
        $this->assertEqualsWithDelta(37.5, (float) DB::table('estate_house_master')->where('pk', $house->pk)->value('water_charge'), 0.001);

        // A later re-split (meter reading save) keeps the per-occupant water amount.
        $this->post(route('admin.estate.update-meter-reading-of-other.store'), [
            'readings' => [['pk' => $rowA->pk, 'meter_slot' => 1, 'selected' => '1', 'curr_month_elec_red' => 5200]],
            'reading_bill_month' => Carbon::parse('1 '.$rowA->bill_month.' '.$rowA->bill_year)->format('Y-m'),
            'reading_meter_reading_date' => Carbon::parse('1 '.$rowA->bill_month.' '.$rowA->bill_year)->endOfMonth()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(37.5, (float) DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->value('water_charges'), 0.001);

        // The listing offers the field on both rows.
        $ym = Carbon::parse('1 '.$rowA->bill_month.' '.$rowA->bill_year)->format('Y-m');
        $rows = collect($this->getJson(route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => $ym]))->assertOk()->json('data'))->keyBy('pk');
        $this->assertTrue($rows[$rowA->pk]['water_editable']);
        $this->assertTrue($rows[$rowB->pk]['water_editable']);
    }

    public function test_verified_room_mate_bill_keeps_its_water_charge(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
        DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->update(['notify_employee_status' => 1]);
        $before = (float) DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->value('water_charges');

        $this->postJson(route('admin.estate.generate-estate-bill-for-other.water-charge'), ['pk' => $rowA->pk, 'water_charges' => 12])
            ->assertOk()
            ->assertJson(['updated' => 1])
            ->assertJsonCount(1, 'locked');

        $this->assertEqualsWithDelta($before, (float) DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->value('water_charges'), 0.001);
        $this->assertEqualsWithDelta(12, (float) DB::table('estate_month_reading_details_other')->where('pk', $rowA->pk)->value('water_charges'), 0.001);

        // The verified bill itself cannot be edited.
        $this->postJson(route('admin.estate.generate-estate-bill-for-other.water-charge'), ['pk' => $rowB->pk, 'water_charges' => 5])
            ->assertStatus(422);
    }

    public function test_water_charge_of_a_room_that_is_not_shared_cannot_be_set_here(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        [$a] = $this->freeRequesters(1);
        $this->allot($a, $house, now()->subMonth()->startOfMonth()->toDateString(), 100)->assertSessionHas('success');
        $row = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($a)->pk)->first();

        $this->postJson(route('admin.estate.generate-estate-bill-for-other.water-charge'), ['pk' => $row->pk, 'water_charges' => 5])
            ->assertStatus(422);
        $this->assertEqualsWithDelta((float) $house->water_charge, (float) DB::table('estate_house_master')->where('pk', $house->pk)->value('water_charge'), 0.001);
    }

    private function allotMany(array $requesterPks, object $house, string $date, int $reading): TestResponse
    {
        return $this->post(route('admin.estate.possession-view.store'), [
            'estate_other_req_pks' => $requesterPks,
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $date,
            'allotment_date' => $date,
            'meter_reading_oth' => $reading,
        ]);
    }

    private function hasActivePossession(int $requesterPk): bool
    {
        return DB::table('estate_possession_other')->where('estate_other_req_pk', $requesterPk)
            ->where(fn ($q) => $q->whereNull('return_home_status')->orWhere('return_home_status', 0))->exists();
    }

    private function activeInRoom(int $housePk): int
    {
        return DB::table('estate_possession_other')->where('estate_house_master_pk', $housePk)
            ->where(fn ($q) => $q->whereNull('return_home_status')->orWhere('return_home_status', 0))->count();
    }

    public function test_several_requesters_are_allotted_to_a_shared_room_in_one_save(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        $this->shareRoom((int) $house->pk, 3);
        [$a, $b, $c] = $this->freeRequesters(3);
        $date = now()->subMonth()->startOfMonth()->toDateString();

        $this->allotMany([$a, $b], $house, $date, 700)->assertSessionHas('success');

        $possA = $this->activePossession($a);
        $possB = $this->activePossession($b);
        $this->assertNotSame((int) $possA->pk, (int) $possB->pk, 'each requester gets their own possession');
        foreach ([$possA, $possB] as $p) {
            $this->assertSame((int) $house->pk, (int) $p->estate_house_master_pk);
            $this->assertSame(700, (int) $p->meter_reading_oth, 'room meter reading used for everyone');
            $this->assertSame(1, DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $p->pk)->count(), 'own initial bill row');
        }
        $rowA = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possA->pk)->first();
        $rowB = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possB->pk)->first();
        $half = round((float) $house->licence_fee / 2, 2);
        $this->assertEqualsWithDelta($half, (float) $rowA->licence_fees, 0.001, 'two occupants: each pays half the licence fee');
        $this->assertEqualsWithDelta($half, (float) $rowB->licence_fees, 0.001, 'two occupants: each pays half the licence fee');

        // The one-by-one flow still fills the last place later.
        $this->allot($c, $house, now()->toDateString(), 700)->assertSessionHas('success');
        $this->assertSame(3, $this->activeInRoom((int) $house->pk));
        $rowC = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($c)->pk)->first();
        $this->assertEqualsWithDelta($half, (float) $rowC->licence_fees, 0.001, 'a third occupant also pays half, not a third');
    }

    public function test_more_requesters_than_free_places_allots_nobody(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        $this->shareRoom((int) $house->pk, 2);
        [$a, $b, $c] = $this->freeRequesters(3);
        $date = now()->subMonth()->startOfMonth()->toDateString();
        $this->allot($a, $house, $date, 100)->assertSessionHas('success');

        $this->allotMany([$b, $c], $house, $date, 100)
            ->assertSessionHas('error', 'Selected room has 1 free place(s) (1 of 2 occupied), but 2 requesters were selected. Nobody was allotted.');

        $this->assertSame(1, $this->activeInRoom((int) $house->pk));
        $this->assertFalse($this->hasActivePossession($b));
        $this->assertFalse($this->hasActivePossession($c));
    }

    public function test_a_requester_with_an_active_possession_stops_the_whole_save(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        $this->shareRoom((int) $house->pk, 3);
        $busy = (int) DB::table('estate_possession_other')
            ->where(fn ($q) => $q->whereNull('return_home_status')->orWhere('return_home_status', 0))
            ->whereNotNull('estate_other_req_pk')
            ->value('estate_other_req_pk');
        if (! $busy) {
            $this->markTestSkipped('needs a requester with an active possession');
        }
        [$a] = $this->freeRequesters(1);

        $this->allotMany([$a, $busy], $house, now()->toDateString(), 100)->assertSessionHas('error');

        $this->assertSame(0, $this->activeInRoom((int) $house->pk), 'nobody allotted');
        $this->assertFalse($this->hasActivePossession($a));
    }

    public function test_several_requesters_cannot_go_into_a_room_that_is_not_shared(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        [$a, $b] = $this->freeRequesters(2);

        $this->allotMany([$a, $b], $house, now()->toDateString(), 100)
            ->assertSessionHas('error', 'Selected room is not a shared room. Only one requester can be allotted to it.');

        $this->assertSame(0, $this->activeInRoom((int) $house->pk));
    }

    // ---- PR #436 review: access, billing history, leaving month, verified bills, locking ----

    private function bill(int $pk): ?object
    {
        return DB::table('estate_month_reading_details_other')->where('pk', $pk)->first();
    }

    private function monthOf(object $row): Carbon
    {
        return Carbon::parse('1 '.$row->bill_month.' '.$row->bill_year);
    }

    private function saveReading(object $row, int $reading, ?Carbon $month = null, ?string $meterNo = null): TestResponse
    {
        $month ??= $this->monthOf($row);

        return $this->post(route('admin.estate.update-meter-reading-of-other.store'), [
            'readings' => [['pk' => $row->pk, 'meter_slot' => 1, 'selected' => '1', 'curr_month_elec_red' => $reading, 'new_meter_no' => $meterNo]],
            'reading_bill_month' => $month->format('Y-m'),
            'reading_meter_reading_date' => $month->copy()->endOfMonth()->toDateString(),
        ]);
    }

    /** Slab charge of the room for a number of units. */
    private function roomCharge(object $row, int $units): float
    {
        $unitType = (new \ReflectionMethod(EstateSharedRoomService::class, 'unitTypePkForPossession'))
            ->invoke(app(EstateSharedRoomService::class), (int) $row->estate_possession_other_pk);

        return (float) (new \ReflectionMethod(EstateController::class, 'calculateElectricChargeForUnits'))
            ->invoke(app(EstateController::class), $unitType, $units);
    }

    private function verify(object ...$rows): void
    {
        $this->postJson(route('admin.estate.generate-estate-bill-for-other.verify-selected'), ['pks' => array_map(fn ($r) => $r->pk, $rows)])->assertOk();
    }

    private function returnHouse(object $row, string $date): TestResponse
    {
        return $this->tryReturnHouse($row, $date)->assertSessionHas('success');
    }

    private function tryReturnHouse(object $row, string $date): TestResponse
    {
        return $this->post(route('admin.estate.possession-view.store'), $this->returnFields($row, Carbon::parse($date)));
    }

    private function returnFields(object $row, Carbon $date): array
    {
        $p = DB::table('estate_possession_other')->where('pk', $row->estate_possession_other_pk)->first();

        return [
            'redirect_to' => 'return-house',
            'id' => $p->pk,
            'estate_other_req_pk' => $p->estate_other_req_pk,
            'estate_campus_master_pk' => $p->estate_campus_master_pk,
            'estate_block_master_pk' => $p->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $p->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $p->estate_house_master_pk,
            'possession_date_oth' => $p->possession_date_oth,
            'returning_date' => $date->toDateString(),
        ];
    }

    private function changeRoom(object $row, object $newRoom, string $date): TestResponse
    {
        $p = DB::table('estate_possession_other')->where('pk', $row->estate_possession_other_pk)->first();

        return $this->post(route('admin.estate.possession-view.store'), [
            'id' => $p->pk,
            'estate_other_req_pk' => $p->estate_other_req_pk,
            'estate_campus_master_pk' => $newRoom->estate_campus_master_pk,
            'estate_block_master_pk' => $newRoom->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $newRoom->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $newRoom->pk,
            'possession_date_oth' => $date,
            'allotment_date' => $date,
            'meter_reading_oth' => 10,
        ]);
    }

    /** One occupant of an unshared room with a single saved, unverified reading (300 units). */
    private function firstUnverifiedBill(): object
    {
        $house = $this->vacantRoom();
        [$a] = $this->freeRequesters(1);
        $this->allot($a, $house, now()->subMonth()->startOfMonth()->toDateString(), 5000)->assertSessionHas('success');
        $row = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($a)->pk)->first();
        $this->saveReading($row, 5300)->assertSessionHasNoErrors();
        $row = $this->bill((int) $row->pk);
        $this->assertGreaterThan(0, (float) $row->electricty_charges);

        return $row;
    }

    public function test_only_estate_authority_can_allot_return_verify_or_draft(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA] = $this->sharedRoomWithTwoBills();
        [$c] = $this->freeRequesters(1);

        $outsider = User::query()->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'Estate Admin']))->firstOrFail();
        $this->actingAs($outsider)->withSession(['user_roles' => ['Student-OT']]);
        session(['user_roles' => ['Student-OT']]);

        $this->allot($c, $house, now()->toDateString(), 5000)->assertForbidden();
        $this->allotMany([$c], $house, now()->toDateString(), 5000)->assertForbidden();
        $this->postJson(route('admin.estate.return-house.mark-return', $rowA->estate_possession_other_pk))->assertForbidden();
        $this->postJson(route('admin.estate.generate-estate-bill-for-other.verify-selected'), ['pks' => [$rowA->pk]])->assertForbidden();
        $this->postJson(route('admin.estate.generate-estate-bill-for-other.save-as-draft'), ['pks' => [$rowA->pk]])->assertForbidden();

        $this->assertFalse($this->hasActivePossession($c));
        $this->assertSame(2, $this->activeInRoom((int) $house->pk));
        $this->assertEquals($rowA, $this->bill((int) $rowA->pk));

        $this->actAsEstateAdmin();
        $this->verify($rowA);
        $this->assertSame(1, (int) $this->bill((int) $rowA->pk)->notify_employee_status);
    }

    public function test_room_change_keeps_a_first_unverified_bill(): void
    {
        $this->actAsEstateAdmin();
        $row = $this->firstUnverifiedBill();

        $this->changeRoom($row, $this->vacantRoom(), now()->toDateString())->assertSessionHas('success');

        $this->assertEquals($row, $this->bill((int) $row->pk));
        $this->assertSame(1, (int) DB::table('estate_possession_other')->where('pk', $row->estate_possession_other_pk)->value('return_home_status'));
    }

    public function test_possession_with_a_first_unverified_bill_cannot_be_deleted(): void
    {
        $this->actAsEstateAdmin();
        $row = $this->firstUnverifiedBill();

        $this->deleteJson(route('admin.estate.possession-delete', $row->estate_possession_other_pk))->assertStatus(422);

        $this->assertEquals($row, $this->bill((int) $row->pk));
    }

    public function test_leaving_in_a_billed_month_keeps_equal_shares(): void
    {
        $this->actAsEstateAdmin();
        foreach (['return', 'mark', 'move'] as $way) {
            [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
            $lastDay = $this->monthOf($rowA)->endOfMonth()->toDateString();
            $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
            [$beforeA, $beforeB] = [$this->bill((int) $rowA->pk), $this->bill((int) $rowB->pk)];

            if ($way === 'return') {
                $this->returnHouse($rowB, $lastDay);
            } elseif ($way === 'move') {
                $this->changeRoom($rowB, $this->vacantRoom(), $lastDay)->assertSessionHas('success');
            } else {
                Carbon::setTestNow($lastDay);
                $this->postJson(route('admin.estate.return-house.mark-return', $rowB->estate_possession_other_pk))->assertOk();
                Carbon::setTestNow();
            }

            $this->assertEquals($beforeA, $this->bill((int) $rowA->pk), $way);
            $this->assertEquals($beforeB, $this->bill((int) $rowB->pk), $way);
            $this->assertEqualsWithDelta($this->roomCharge($rowA, 300), (float) $beforeA->electricty_charges + (float) $beforeB->electricty_charges, 0.001, $way);
            $this->assertEqualsWithDelta((float) $house->licence_fee / 2, (float) $beforeA->licence_fees, 0.011, $way);

            // From the next month the one who stayed pays in full.
            $this->saveReading($rowA, 5400, $this->monthOf($rowA)->addMonth())->assertSessionHasNoErrors();
            $next = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $rowA->estate_possession_other_pk)->orderByDesc('pk')->first();
            $this->assertEqualsWithDelta($this->roomCharge($rowA, 100), (float) $next->electricty_charges, 0.001, $way);
            $this->assertEqualsWithDelta((float) $house->licence_fee, (float) $next->licence_fees, 0.001, $way);
        }
    }

    public function test_verified_bills_do_not_change_when_a_room_mate_joins_leaves_or_is_edited(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
        $lastDay = $this->monthOf($rowA)->endOfMonth()->toDateString();
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowA, $rowB);
        [$beforeA, $beforeB] = [$this->bill((int) $rowA->pk), $this->bill((int) $rowB->pk)];

        [$c] = $this->freeRequesters(1);
        $this->allot($c, $house, $lastDay, 5300)->assertSessionHas('success');
        $rowC = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($c)->pk)->first();
        $this->assertEqualsWithDelta(0, (float) $rowC->electricty_charges, 0.001, 'the verified bills already carry the room');
        $this->assertEqualsWithDelta((float) $house->licence_fee / 2, (float) $rowC->licence_fees, 0.011);

        // Same-room edit of a verified occupant, then a reading on the verified row, then B leaves.
        $this->changeRoom($rowA, $house, $this->monthOf($rowA)->toDateString())->assertSessionHas('success');
        $this->saveReading($rowA, 5400)->assertSessionHasNoErrors();
        $this->returnHouse($rowB, $lastDay);

        $this->assertEquals($beforeA, $this->bill((int) $rowA->pk));
        $this->assertEquals($beforeB, $this->bill((int) $rowB->pk));
        // The later reading went to C, who carries what the verified bills do not.
        $rowC = $this->bill((int) $rowC->pk);
        $this->assertSame(5400, (int) $rowC->curr_month_elec_red);
        $this->assertEqualsWithDelta(
            $this->roomCharge($rowA, 400),
            (float) $beforeA->electricty_charges + (float) $beforeB->electricty_charges + (float) $rowC->electricty_charges,
            0.001
        );
    }

    public function test_reading_saved_after_one_verified_bill_is_charged_once(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowB);
        $beforeB = $this->bill((int) $rowB->pk);

        // A new meter cannot be recorded in a month with a verified bill; the prefilled current number is fine.
        $this->saveReading($rowA, 20, null, '99999')->assertSessionHasErrors('readings');
        $this->saveReading($rowA, 5400, null, (string) $rowA->meter_one)->assertSessionHas('success', fn ($m) => str_contains($m, 'already verified'));

        $this->assertEquals($beforeB, $this->bill((int) $rowB->pk));
        $this->assertEqualsWithDelta($this->roomCharge($rowA, 400), (float) $beforeB->electricty_charges + (float) $this->bill((int) $rowA->pk)->electricty_charges, 0.001);

        // Next month starts at 5400 for both, though B's verified bill ended at 5300.
        $this->saveReading($rowA, 5600, $this->monthOf($rowA)->addMonth())->assertSessionHasNoErrors();
        $next = DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', [$rowA->estate_possession_other_pk, $rowB->estate_possession_other_pk])
            ->where('bill_month', $this->monthOf($rowA)->addMonth()->format('F'))->get();
        $this->assertCount(2, $next);
        $this->assertSame([5400, 5400], $next->map(fn ($r) => (int) $r->last_month_elec_red)->all());
        $this->assertEqualsWithDelta($this->roomCharge($rowA, 200), $next->sum(fn ($r) => (float) $r->electricty_charges), 0.001);
        $this->assertEquals($beforeB, $this->bill((int) $rowB->pk));
    }

    public function test_a_reading_is_refused_when_every_bill_of_the_room_is_verified(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowA, $rowB);
        $before = [$this->bill((int) $rowA->pk), $this->bill((int) $rowB->pk)];

        $this->saveReading($rowA, 5400)->assertSessionHasErrors('readings');

        $this->assertEquals($before, [$this->bill((int) $rowA->pk), $this->bill((int) $rowB->pk)]);
    }

    public function test_deleting_a_wrongly_added_occupant_bills_the_room_in_full_again(): void
    {
        $this->actAsEstateAdmin();
        foreach (['single', 'bulk'] as $way) {
            $house = $this->vacantRoom();
            $this->shareRoom((int) $house->pk, 3);
            [$a, $b] = $this->freeRequesters(2);
            $month = now()->subMonth()->startOfMonth();
            $this->allot($a, $house, $month->toDateString(), 5000)->assertSessionHas('success');
            $rowA = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $this->activePossession($a)->pk)->first();
            $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
            $this->allot($b, $house, $month->copy()->endOfMonth()->toDateString(), 5300)->assertSessionHas('success');
            $possB = (int) $this->activePossession($b)->pk;
            $full = $this->roomCharge($rowA, 300);
            $this->assertEqualsWithDelta($full / 2, (float) $this->bill((int) $rowA->pk)->electricty_charges, 0.011);

            $way === 'single'
                ? $this->deleteJson(route('admin.estate.possession-delete', $possB))->assertOk()
                : $this->postJson(route('admin.estate.possession-bulk-delete'), ['ids' => [$possB]])->assertOk()->assertJson(['deleted' => 1]);

            $rowA = $this->bill((int) $rowA->pk);
            $this->assertEqualsWithDelta($full, (float) $rowA->electricty_charges, 0.001, $way);
            $this->assertEqualsWithDelta((float) $house->licence_fee, (float) $rowA->licence_fees, 0.001, $way);
        }
    }

    public function test_a_backdated_return_corrects_every_later_billed_month(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
        $first = $this->monthOf($rowA);
        $second = $first->copy()->addMonth();
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5400, $second)->assertSessionHasNoErrors();
        $firstBills = [$this->bill((int) $rowA->pk), $this->bill((int) $rowB->pk)];

        $this->returnHouse($rowB, $first->copy()->endOfMonth()->toDateString());

        $this->assertEquals($firstBills, [$this->bill((int) $rowA->pk), $this->bill((int) $rowB->pk)], 'leaving month stays shared');
        $later = DB::table('estate_month_reading_details_other')
            ->whereIn('estate_possession_other_pk', [$rowA->estate_possession_other_pk, $rowB->estate_possession_other_pk])
            ->where('bill_month', $second->format('F'))->where('bill_year', $second->format('Y'))->get();
        $this->assertSame([(int) $rowA->estate_possession_other_pk], $later->map(fn ($r) => (int) $r->estate_possession_other_pk)->all());
        $this->assertEqualsWithDelta($this->roomCharge($rowA, 100), (float) $later[0]->electricty_charges, 0.001);
        $this->assertEqualsWithDelta((float) $house->licence_fee, (float) $later[0]->licence_fees, 0.001);
    }

    public function test_allotment_waits_for_the_room_lock_before_writing_anything(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        [$a] = $this->freeRequesters(1);

        // A second session holds the room, as another admin's unfinished save would.
        config(['database.connections.estate_other_session' => config('database.connections.'.config('database.default'))]);
        $other = DB::connection('estate_other_session');
        $other->beginTransaction();
        try {
            $other->table('estate_house_master')->where('pk', $house->pk)->lockForUpdate()->first();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            $this->allot($a, $house, now()->toDateString(), 100)->assertStatus(500);
        } finally {
            $other->rollBack();
            DB::purge('estate_other_session');
        }

        $this->assertFalse($this->hasActivePossession($a), 'nothing is saved without the lock');
        $this->allot($a, $house, now()->toDateString(), 100)->assertSessionHas('success');
    }

    public function test_shared_bill_label_names_occupants_not_a_fraction(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA] = $this->sharedRoomWithTwoBills();
        $rows = collect($this->getJson(route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => $this->monthOf($rowA)->format('Y-m')]))->assertOk()->json('data'))->keyBy('pk');

        if (! Schema::hasColumn('estate_month_reading_details_other', EstateSharedRoomService::SHARE_COLUMN)) {
            $this->markTestSkipped('needs sharing_count');
        }
        $this->assertStringContainsString('(shared room, 2 occupants)', $rows[$rowA->pk]['house_no']);
    }

    // ---- PR #436 review, round 2: opening readings, missing bills, corrections, access ----

    /** @return array{0: object, 1: object, 2: Carbon, 3: int} house, A's bill row, first month, a free requester */
    private function sharedRoomWithOneOccupant(int $monthsBack, int $reading): array
    {
        $house = $this->vacantRoom();
        $this->shareRoom((int) $house->pk, 3);
        [$a, $c] = $this->freeRequesters(2);
        $month = now()->subMonthsNoOverflow($monthsBack)->startOfMonth();
        $this->allot($a, $house, $month->toDateString(), $reading)->assertSessionHas('success');

        return [$house, $this->billsOf((int) $this->activePossession($a)->pk)->first(), $month, $c];
    }

    private function billsOf(int $possessionPk): Collection
    {
        return DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possessionPk)->orderBy('pk')->get();
    }

    /** Every bill of the room for one month. */
    private function roomBills(object $house, Carbon $month): Collection
    {
        return DB::table('estate_month_reading_details_other as r')
            ->join('estate_possession_other as p', 'p.pk', '=', 'r.estate_possession_other_pk')
            ->where('p.estate_house_master_pk', $house->pk)
            ->where('r.bill_month', $month->format('F'))->where('r.bill_year', $month->format('Y'))
            ->orderBy('p.pk')->get(['r.*']);
    }

    /** The month's bills: one per occupant, electricity adding up to the slab charge on $units, same licence for all. */
    private function assertRoomMonth(object $house, Carbon $month, int $occupants, int $units, string $message = ''): void
    {
        $bills = $this->roomBills($house, $month);
        $this->assertCount($occupants, $bills, $message);
        $this->assertEqualsWithDelta($this->roomCharge($bills[0], $units), $bills->sum(fn ($b) => (float) $b->electricty_charges), 0.001, $message);
        $licence = round((float) $house->licence_fee / ($occupants > 1 ? 2 : 1), 2);
        foreach ($bills as $bill) {
            $this->assertEqualsWithDelta($licence, (float) $bill->licence_fees, 0.001, $message);
            if (Schema::hasColumn('estate_month_reading_details_other', EstateSharedRoomService::SHARE_COLUMN)) {
                $this->assertSame($occupants, (int) $bill->sharing_count, $message);
            }
        }
    }

    public function test_an_occupant_entered_after_the_reading_does_not_reopen_billed_units(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $first, $c] = $this->sharedRoomWithOneOccupant(2, 1000);
        $second = $first->copy()->addMonth();
        $this->saveReading($rowA, 1300)->assertSessionHasNoErrors();

        $this->allot($c, $house, $first->copy()->addDays(19)->toDateString(), 1200)->assertSessionHas('success');
        $this->saveReading($rowA, 1400, $second)->assertSessionHasNoErrors();

        $this->assertRoomMonth($house, $first, 2, 300);
        $this->assertRoomMonth($house, $second, 2, 100);
        $this->assertSame([1300, 1300], $this->roomBills($house, $second)->map(fn ($b) => (int) $b->last_month_elec_red)->all());
    }

    public function test_an_occupant_backdated_over_billed_months_gets_a_bill_for_each(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $first, $c] = $this->sharedRoomWithOneOccupant(3, 1000);
        $second = $first->copy()->addMonth();
        $third = $first->copy()->addMonths(2);
        $this->saveReading($rowA, 1300)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 1400, $second)->assertSessionHasNoErrors();

        $this->allot($c, $house, $first->copy()->addDays(19)->toDateString(), 1200)->assertSessionHas('success');
        $this->assertRoomMonth($house, $first, 2, 300, 'joining month');
        $this->assertRoomMonth($house, $second, 2, 100, 'month already billed');

        $this->saveReading($rowA, 1500, $third)->assertSessionHasNoErrors();
        $this->assertRoomMonth($house, $third, 2, 100, 'next month');
    }

    public function test_someone_who_leaves_before_the_reading_is_saved_is_still_billed(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        $first = $this->monthOf($rowA);
        $second = $first->copy()->addMonth();
        $third = $first->copy()->addMonths(2);
        $fourth = $first->copy()->addMonths(3);
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();

        // B lives there all of the second month and three days of the third; both readings come later.
        $this->returnHouse($rowB, $third->copy()->addDays(2)->toDateString());
        $this->saveReading($rowA, 5400, $second)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5500, $third)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5600, $fourth)->assertSessionHasNoErrors();

        $this->assertRoomMonth($house, $first, 2, 100);
        $this->assertRoomMonth($house, $second, 2, 300, 'full month');
        $this->assertRoomMonth($house, $third, 2, 100, 'part month');
        $this->assertRoomMonth($house, $fourth, 1, 100, 'after leaving');
    }

    public function test_units_paid_by_someone_who_left_are_not_charged_again(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(1);
        $first = $this->monthOf($rowA);
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowA);
        $this->saveReading($rowA, 5400)->assertSessionHasNoErrors(); // goes to B
        $this->returnHouse($rowB, $first->copy()->endOfMonth()->toDateString());

        $this->saveReading($rowA, 5600, $first->copy()->addMonth())->assertSessionHasNoErrors();

        $this->assertRoomMonth($house, $first->copy()->addMonth(), 1, 200);
    }

    /** {@see sharedRoomWithTwoBills()} with the first month this many months back. */
    private function sharedRoomWithTwoBillsStarting(int $monthsBack): array
    {
        [$house, $rowA, $month, $b] = $this->sharedRoomWithOneOccupant($monthsBack, 5000);
        $this->allot($b, $house, $month->toDateString(), 5000)->assertSessionHas('success');

        return [$house, $rowA, $this->billsOf((int) $this->activePossession($b)->pk)->first()];
    }

    public function test_correcting_a_verified_month_through_draft_keeps_its_opening_reading(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(2);
        $first = $this->monthOf($rowA);
        $second = $first->copy()->addMonth();
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowA, $rowB);
        $this->saveReading($rowA, 5400)->assertSessionHasErrors('readings');

        $this->postJson(route('admin.estate.generate-estate-bill-for-other.save-as-draft'), ['pks' => [$rowA->pk, $rowB->pk]])->assertOk();
        $this->saveReading($rowA, 5400)->assertSessionHasNoErrors();

        $this->assertRoomMonth($house, $first, 2, 400);
        $this->assertSame([5000, 5000], $this->roomBills($house, $first)->map(fn ($b) => (int) $b->last_month_elec_red)->all());

        // Correcting it again after the next month is billed moves that month's opening reading too.
        $this->saveReading($rowA, 5600, $second)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5450)->assertSessionHasNoErrors();
        $this->assertRoomMonth($house, $first, 2, 450);
        $this->assertRoomMonth($house, $second, 2, 150);
    }

    public function test_correcting_the_joining_reading_moves_the_opening_reading(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $month] = $this->sharedRoomWithOneOccupant(1, 100);
        $p = DB::table('estate_possession_other')->where('pk', $rowA->estate_possession_other_pk)->first();
        $this->post(route('admin.estate.possession-view.store'), [
            'id' => $p->pk,
            'estate_other_req_pk' => $p->estate_other_req_pk,
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $month->toDateString(),
            'allotment_date' => $month->toDateString(),
            'meter_reading_oth' => 5000,
        ])->assertSessionHas('success');

        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();

        $this->assertRoomMonth($house, $month, 1, 300);
    }

    public function test_a_bill_verified_during_a_resplit_is_not_overwritten(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBills();
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $verified = null;

        // The slab lookup runs between the read of the bills and their update.
        app(EstateSharedRoomService::class)->resplitMonth((int) $house->pk, $rowB->bill_month, $rowB->bill_year, function () use ($rowB, &$verified) {
            DB::table('estate_month_reading_details_other')->where('pk', $rowB->pk)->update(['notify_employee_status' => 1]);
            $verified ??= $this->bill((int) $rowB->pk);

            return 9999.0;
        });

        $this->assertEquals($verified, $this->bill((int) $rowB->pk));
    }

    public function test_bill_list_for_others_needs_estate_authority(): void
    {
        $this->actAsEstateAdmin();
        $url = route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => now()->subMonth()->format('Y-m')]);
        $this->getJson($url)->assertOk();
        $this->get(route('admin.estate.generate-estate-bill-for-other'))->assertOk();

        $outsider = User::query()->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'Estate Admin']))->firstOrFail();
        $this->actingAs($outsider)->withSession(['user_roles' => ['Student-OT']]);
        session(['user_roles' => ['Student-OT']]);
        $this->getJson($url)->assertForbidden();
        $this->get(route('admin.estate.generate-estate-bill-for-other'))->assertForbidden();
    }

    // ---- PR #436 review, round 3: editing a possession, two meters, amounts of earlier months ----

    /** Edit an active possession the way the form posts it: every field as stored, then the changes. */
    private function editPossession(object $row, array $changes = [], ?object $room = null): TestResponse
    {
        $p = DB::table('estate_possession_other')->where('pk', $row->estate_possession_other_pk)->first();
        $room ??= DB::table('estate_house_master')->where('pk', $p->estate_house_master_pk)->first();

        return $this->post(route('admin.estate.possession-view.store'), $changes + [
            'id' => $p->pk,
            'estate_other_req_pk' => $p->estate_other_req_pk,
            'estate_campus_master_pk' => $room->estate_campus_master_pk,
            'estate_block_master_pk' => $room->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $room->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $room->pk,
            'possession_date_oth' => Carbon::parse($p->possession_date_oth)->toDateString(),
            'allotment_date' => Carbon::parse($p->allotment_date)->toDateString(),
            'meter_reading_oth' => $p->meter_reading_oth,
            'meter_reading_oth1' => $p->meter_reading_oth1,
        ]);
    }

    private function setWater(object $row, float $amount): TestResponse
    {
        return $this->postJson(route('admin.estate.generate-estate-bill-for-other.water-charge'), ['pk' => $row->pk, 'water_charges' => $amount])->assertOk();
    }

    public function test_changing_only_the_room_deletes_no_bill(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        $first = $this->monthOf($rowA);
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $first->copy()->addMonth())->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5300, $first->copy()->addMonths(2))->assertSessionHasNoErrors();
        $bills = fn () => [$this->billsOf((int) $rowA->estate_possession_other_pk), $this->billsOf((int) $rowB->estate_possession_other_pk)];
        $before = $bills();
        $newRoom = $this->vacantRoom();

        // Date left as filled in, then a date before a month already billed: refused, and the months are named.
        $this->editPossession($rowB, [], $newRoom)->assertSessionHasErrors('possession_date_oth');
        $second = $first->copy()->addMonth();
        $this->editPossession($rowB, ['possession_date_oth' => $second->toDateString()], $newRoom)
            ->assertSessionHas('error', fn ($m) => str_contains($m, $first->copy()->addMonths(2)->format('F Y')));

        $this->assertEquals($before, $bills());
        $this->assertSame(2, $this->activeInRoom((int) $house->pk));

        // With the real date the move goes through and every earlier bill is still there.
        $this->editPossession($rowB, ['possession_date_oth' => $first->copy()->addMonths(2)->endOfMonth()->toDateString(), 'meter_reading_oth' => 10], $newRoom)
            ->assertSessionHas('success');
        $this->assertEquals($before, $bills());
    }

    public function test_return_house_names_the_bills_it_removes(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(2);
        $second = $this->monthOf($rowA)->addMonth();
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $second)->assertSessionHasNoErrors();

        $this->returnHouse($rowB, $this->monthOf($rowA)->endOfMonth()->toDateString())
            ->assertSessionHas('success', fn ($m) => str_contains($m, $second->format('F Y')));
    }

    public function test_moving_the_possession_date_to_a_later_month_clears_the_earlier_bills(): void
    {
        $this->actAsEstateAdmin();
        foreach (['read', 'not read'] as $way) {
            [$house, $rowA, $first, $c] = $this->sharedRoomWithOneOccupant(2, 5000);
            $second = $first->copy()->addMonth();
            $this->allot($c, $house, $first->copy()->addDays(9)->toDateString(), 5000)->assertSessionHas('success');
            $rowC = $this->billsOf((int) $this->activePossession($c)->pk)->first();
            if ($way === 'read') {
                $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
            }

            $this->editPossession($rowC, ['possession_date_oth' => $second->copy()->addDays(4)->toDateString(), 'confirm_remove_bills' => $first->format('F Y')])
                ->assertSessionHas('success', fn ($m) => str_contains($m, $first->format('F Y')));
            if ($way !== 'read') {
                $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
            }
            $this->assertRoomMonth($house, $first, 1, 300, $way);

            $this->saveReading($rowA, 5400, $second)->assertSessionHasNoErrors();
            $this->assertRoomMonth($house, $first, 1, 300, $way);
            $this->assertRoomMonth($house, $second, 2, 100, $way);
        }
    }

    public function test_the_possession_date_cannot_be_moved_past_a_verified_bill(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(2);
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowB);
        $before = $this->roomBills($house, $this->monthOf($rowA));

        $this->editPossession($rowB, ['possession_date_oth' => $this->monthOf($rowA)->addMonth()->toDateString()])->assertSessionHasErrors('possession_date_oth');

        $this->assertEquals($before, $this->roomBills($house, $this->monthOf($rowA)));
    }

    public function test_an_unchanged_save_keeps_bills_older_than_the_possession_date(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $first] = $this->sharedRoomWithOneOccupant(3, 5000);
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $first->copy()->addMonth())->assertSessionHasNoErrors();
        // Older data: the possession date is after the first bill.
        DB::table('estate_possession_other')->where('pk', $rowA->estate_possession_other_pk)->update(['possession_date_oth' => $first->copy()->addMonth()->toDateString()]);
        $before = $this->billsOf((int) $rowA->estate_possession_other_pk);

        $this->editPossession($rowA)->assertSessionHas('success');

        $this->assertEquals($before, $this->billsOf((int) $rowA->estate_possession_other_pk));
    }

    public function test_a_shared_room_with_two_meters_needs_both_readings(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        DB::table('estate_house_master')->where('pk', $house->pk)->update(['meter_two' => 778899]);
        $this->shareRoom((int) $house->pk, 3);
        [$a, $b] = $this->freeRequesters(2);
        $date = now()->subMonth()->startOfMonth();
        $form = [
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $date->toDateString(),
            'allotment_date' => $date->toDateString(),
        ];
        $url = route('admin.estate.possession-view.store');

        $this->post($url, $form + ['estate_other_req_pk' => $a, 'meter_reading_oth' => 5000, 'meter_reading_oth1' => 700])->assertSessionHas('success');
        $this->post($url, $form + ['estate_other_req_pk' => $b, 'meter_reading_oth' => 5000])->assertSessionHasErrors('meter_reading_oth1');
        $this->post($url, $form + ['estate_other_req_pks' => [$b], 'meter_reading_oth' => 5000])->assertSessionHasErrors('meter_reading_oth1');
        $this->post($url, $form + ['estate_other_req_pk' => $b, 'meter_reading_oth1' => 700])->assertSessionHasErrors('meter_reading_oth');
        $this->assertFalse($this->hasActivePossession($b));

        $this->post($url, $form + ['estate_other_req_pk' => $b, 'meter_reading_oth' => 5000, 'meter_reading_oth1' => 700])->assertSessionHas('success');
        $rowA = $this->billsOf((int) $this->activePossession($a)->pk)->first();
        $this->post(route('admin.estate.update-meter-reading-of-other.store'), [
            'readings' => [
                ['pk' => $rowA->pk, 'meter_slot' => 1, 'selected' => '1', 'curr_month_elec_red' => 5100],
                ['pk' => $rowA->pk, 'meter_slot' => 2, 'selected' => '1', 'curr_month_elec_red' => 800],
            ],
            'reading_bill_month' => $date->format('Y-m'),
            'reading_meter_reading_date' => $date->copy()->endOfMonth()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(2 * $this->roomCharge($rowA, 100), $this->roomBills($house, $date)->sum(fn ($r) => (float) $r->electricty_charges), 0.001);
    }

    public function test_saving_a_late_joiner_unchanged_changes_no_bill(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $first, $c] = $this->sharedRoomWithOneOccupant(3, 1000);
        $this->saveReading($rowA, 1300)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 1400, $first->copy()->addMonth())->assertSessionHasNoErrors();
        $this->allot($c, $house, $first->copy()->addDays(19)->toDateString(), 1200)->assertSessionHas('success');
        $possC = $this->activePossession($c);
        $rowC = $this->billsOf((int) $possC->pk)->first();
        $this->assertSame(1400, (int) $possC->meter_reading_oth, 'the form is filled with the latest reading');
        $all = fn () => [$this->billsOf((int) $rowA->estate_possession_other_pk), $this->billsOf((int) $possC->pk)];

        $before = $all();
        $this->editPossession($rowC)->assertSessionHas('success');
        $this->assertEquals($before, $all());

        // After a correction of the first month the stored reading is that month's; the latest bill still keeps its own.
        $this->saveReading($rowA, 1350)->assertSessionHasNoErrors();
        $before = $all();
        $this->editPossession($rowA)->assertSessionHas('success');
        $this->assertEquals($before, $all());
    }

    public function test_an_earlier_month_keeps_its_water_and_licence_when_it_is_split_again(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        [$c] = $this->freeRequesters(1);
        $first = $this->monthOf($rowA);
        $second = $first->copy()->addMonth();
        $water = fn (Carbon $m) => $this->roomBills($house, $m)->map(fn ($r) => (float) $r->water_charges)->unique()->values()->all();
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->setWater($rowA, 10);
        $this->saveReading($rowA, 5200, $second)->assertSessionHasNoErrors();
        $this->setWater($this->roomBills($house, $second)->first(), 25);
        DB::table('estate_house_master')->where('pk', $house->pk)->update(['licence_fee' => (float) $house->licence_fee + 100]);

        // Leave, late join and a corrected reading each split the first month again.
        $this->returnHouse($rowB, $first->copy()->endOfMonth()->toDateString());
        $this->assertSame([10.0], $water($first));
        $this->assertRoomMonth($house, $first, 2, 100, 'licence as it was that month');
        $this->allot($c, $house, $first->copy()->addDays(9)->toDateString(), 5050)->assertSessionHas('success');
        $this->assertSame([10.0], $water($first));
        $this->assertRoomMonth($house, $first, 3, 100, 'late joiner pays that month\'s amounts');
        $this->saveReading($rowA, 5150)->assertSessionHasNoErrors();
        $this->assertSame([10.0], $water($first));
        $this->assertRoomMonth($house, $first, 3, 150);
        $this->assertSame([25.0], $water($second));

        // Correcting the first month's water leaves the later month and Define House alone.
        $this->setWater($rowA, 12);
        $this->assertSame([12.0], $water($first));
        $this->assertEqualsWithDelta(25, (float) DB::table('estate_house_master')->where('pk', $house->pk)->value('water_charge'), 0.001);
        // The latest month follows Define House, as before.
        $this->saveReading($rowA, 5250, $second)->assertSessionHasNoErrors();
        $this->assertSame([25.0], $water($second));
        $this->assertEqualsWithDelta(((float) $house->licence_fee + 100) / 2, (float) $this->roomBills($house, $second)->first()->licence_fees, 0.011);
    }

    public function test_a_new_occupant_moved_to_an_unshared_room_takes_its_licence_at_once(): void
    {
        $this->actAsEstateAdmin();
        [, , $rowB] = $this->sharedRoomWithTwoBills();
        $newRoom = $this->vacantRoom();
        DB::table('estate_house_master')->where('pk', $newRoom->pk)->update(['licence_fee' => 661, 'water_charge' => 7]);

        $this->editPossession($rowB, ['meter_reading_oth' => 10], $newRoom)->assertSessionHas('success');

        $row = $this->bill((int) $rowB->pk);
        $this->assertEqualsWithDelta(661, (float) $row->licence_fees, 0.001);
        $this->assertEqualsWithDelta(7, (float) $row->water_charges, 0.001);
    }

    public function test_the_water_save_locks_the_room_before_its_bills(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA] = $this->sharedRoomWithTwoBills();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->setWater($rowA, 11);
        $locks = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'for update'))->values();
        DB::disableQueryLog();

        $this->assertStringContainsString('from `estate_house_master`', $locks[0]);
        $this->assertStringContainsString('from `estate_month_reading_details_other`', $locks[1]);
    }

    public function test_the_edit_form_knows_whether_billing_has_started(): void
    {
        $this->actAsEstateAdmin();
        $row = $this->firstUnverifiedBill();
        $this->get(route('admin.estate.possession-view', ['id' => $row->estate_possession_other_pk]))->assertOk()->assertSee('const hasBillHistory = true;', false);
        $this->get(route('admin.estate.possession-view'))->assertOk()->assertSee('const hasBillHistory = false;', false);
    }

    // ---- PR #436 review, round 4: no charge is lost or removed unasked ----

    /** Every column of every bill of these possessions, plus the possessions themselves. */
    private function snapshot(object ...$rows): array
    {
        return array_map(fn ($r) => [
            $this->billsOf((int) $r->estate_possession_other_pk),
            DB::table('estate_possession_other')->where('pk', $r->estate_possession_other_pk)->first(),
        ], $rows);
    }

    public function test_a_wrong_date_cannot_remove_the_bills_of_a_sole_occupant(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $first] = $this->sharedRoomWithOneOccupant(3, 5000);
        $second = $first->copy()->addMonth();
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $second)->assertSessionHasNoErrors();
        $before = $this->snapshot($rowA);
        $names = fn ($m) => str_contains($m, $first->format('F Y')) && str_contains($m, $second->format('F Y'));

        $date = $first->copy()->addMonths(2)->toDateString();
        $this->editPossession($rowA, ['possession_date_oth' => $date])->assertSessionHasErrors('possession_date_oth')->assertSessionHas('error', $names);
        // Ticking a confirmation does not help: nobody would carry the months.
        $this->editPossession($rowA, ['possession_date_oth' => $date, 'confirm_remove_bills' => $first->format('F Y').', '.$second->format('F Y')])
            ->assertSessionHasErrors('possession_date_oth');
        $this->tryReturnHouse($rowA, $first->copy()->endOfMonth()->toDateString())->assertSessionHasErrors('returning_date');

        $this->assertEquals($before, $this->snapshot($rowA));
    }

    public function test_a_date_that_removes_billed_months_needs_a_confirmation_naming_them(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        $first = $this->monthOf($rowA);
        $second = $first->copy()->addMonth();
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $second)->assertSessionHasNoErrors();
        $before = $this->snapshot($rowA, $rowB);
        $both = $first->format('F Y').', '.$second->format('F Y');
        $third = $first->copy()->addMonths(2)->toDateString();

        $this->editPossession($rowB, ['possession_date_oth' => $third])->assertSessionHasErrors('possession_date_oth')->assertSessionHas('confirm_remove_bills', $both);
        $this->get(route('admin.estate.possession-view', ['id' => $rowB->estate_possession_other_pk]))->assertOk()
            ->assertSee('name="confirm_remove_bills" value="'.$both.'"', false);
        // A confirmation given for another set of months does not count.
        $this->editPossession($rowB, ['possession_date_oth' => $third, 'confirm_remove_bills' => $first->format('F Y')])->assertSessionHasErrors('possession_date_oth');
        $this->assertEquals($before, $this->snapshot($rowA, $rowB));

        $this->editPossession($rowB, ['possession_date_oth' => $third, 'confirm_remove_bills' => $both])->assertSessionHas('success');
        $this->assertRoomMonth($house, $first, 1, 100);
        $this->assertRoomMonth($house, $second, 1, 100);
    }

    public function test_the_form_can_put_back_the_stored_date_after_a_refused_room_change(): void
    {
        $this->actAsEstateAdmin();
        [, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        $first = $this->monthOf($rowA);
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $first->copy()->addMonth())->assertSessionHasNoErrors();
        $moving = $first->copy()->addDays(5)->toDateString();
        $this->editPossession($rowB, ['possession_date_oth' => $moving], $this->vacantRoom())->assertSessionHasErrors('possession_date_oth');

        $this->get(route('admin.estate.possession-view', ['id' => $rowB->estate_possession_other_pk]))->assertOk()
            ->assertSee('value="'.$moving.'"', false)
            ->assertSee('? ["'.$first->toDateString().'","5200",""]', false);
    }

    public function test_a_share_is_not_dropped_when_the_room_mates_bill_is_verified(): void
    {
        $this->actAsEstateAdmin();
        foreach (['date', 'return'] as $way) {
            [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
            $first = $this->monthOf($rowA);
            $second = $first->copy()->addMonth();
            $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
            $this->saveReading($rowA, 5600, $second)->assertSessionHasNoErrors();
            $hit = $way === 'date' ? $first : $second;
            $billA = $this->billsOf((int) $rowA->estate_possession_other_pk)->firstWhere('bill_month', $hit->format('F'));
            $save = fn () => $way === 'date'
                ? $this->editPossession($rowB, ['possession_date_oth' => $second->toDateString(), 'confirm_remove_bills' => $first->format('F Y')])
                : $this->tryReturnHouse($rowB, $first->copy()->endOfMonth()->toDateString());
            $this->verify($billA);
            $before = $this->snapshot($rowA, $rowB);

            $save()->assertSessionHas('error', fn ($m) => str_contains($m, $hit->format('F Y')) && str_contains($m, 'draft'));
            $this->assertEquals($before, $this->snapshot($rowA, $rowB), $way);

            // Back to draft: the room-mate takes the month over in full.
            $this->postJson(route('admin.estate.generate-estate-bill-for-other.save-as-draft'), ['pks' => [$billA->pk]])->assertOk();
            $save()->assertSessionHas('success');
            $this->assertRoomMonth($house, $hit, 1, 300, $way);
        }
    }

    public function test_an_occupant_whose_share_a_verified_bill_cannot_take_back_is_not_deleted_or_moved(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $first, $c] = $this->sharedRoomWithOneOccupant(2, 5000);
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->allot($c, $house, $first->copy()->endOfMonth()->toDateString(), 5300)->assertSessionHas('success');
        $rowC = $this->billsOf((int) $this->activePossession($c)->pk)->first();
        $this->verify($rowA);
        $before = $this->snapshot($rowA, $rowC);

        $this->deleteJson(route('admin.estate.possession-delete', $rowC->estate_possession_other_pk))->assertStatus(422);
        $this->postJson(route('admin.estate.possession-bulk-delete'), ['ids' => [$rowC->estate_possession_other_pk]])->assertStatus(422);
        $this->editPossession($rowC, ['meter_reading_oth' => 10], $this->vacantRoom())->assertSessionHasErrors('estate_house_master_pk');
        $this->assertEquals($before, $this->snapshot($rowA, $rowC));

        // Nothing is lost when the verified bill already carries the whole room.
        [$house, $rowA, $first, $c] = $this->sharedRoomWithOneOccupant(2, 5000);
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->verify($rowA);
        $this->allot($c, $house, $first->copy()->endOfMonth()->toDateString(), 5300)->assertSessionHas('success');
        $this->deleteJson(route('admin.estate.possession-delete', $this->activePossession($c)->pk))->assertOk();
    }

    /** A room with a second meter where A was entered before it was shared, second reading blank. */
    private function occupantWithBlankSecondReading(): array
    {
        $house = $this->vacantRoom();
        DB::table('estate_house_master')->where('pk', $house->pk)->update(['meter_two' => 778899]);
        [$a, $b] = $this->freeRequesters(2);
        $month = now()->subMonths(2)->startOfMonth();
        $this->allot($a, $house, $month->toDateString(), 5000)->assertSessionHas('success');
        $rowA = $this->billsOf((int) $this->activePossession($a)->pk)->first();
        $this->shareRoom((int) $house->pk, 3);

        return [$house, $rowA, $month, $b];
    }

    private function saveBothReadings(object $row, int $one, int $two, Carbon $month): void
    {
        $this->post(route('admin.estate.update-meter-reading-of-other.store'), [
            'readings' => [
                ['pk' => $row->pk, 'meter_slot' => 1, 'selected' => '1', 'curr_month_elec_red' => $one],
                ['pk' => $row->pk, 'meter_slot' => 2, 'selected' => '1', 'curr_month_elec_red' => $two],
            ],
            'reading_bill_month' => $month->format('Y-m'),
            'reading_meter_reading_date' => $month->copy()->endOfMonth()->toDateString(),
        ])->assertSessionHasNoErrors();
    }

    public function test_the_first_second_meter_reading_is_where_that_meter_opens(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $month] = $this->occupantWithBlankSecondReading();
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $bill = fn () => $this->bill((int) $rowA->pk);
        $charge = $this->roomCharge($rowA, 100);
        $this->assertEqualsWithDelta($charge, (float) $bill()->electricty_charges, 0.001);

        // An edit of something else does not ask for it.
        $before = $bill();
        $this->editPossession($rowA, ['allotment_date' => $month->copy()->addDay()->toDateString()])->assertSessionHas('success');
        $this->assertEquals($before, $bill());

        $this->editPossession($rowA, ['meter_reading_oth1' => 700])->assertSessionHas('success');
        $this->assertEqualsWithDelta($charge, (float) $bill()->electricty_charges, 0.001);
        $this->assertSame([700, 700], [(int) $bill()->last_month_elec_red2, (int) $bill()->curr_month_elec_red2]);

        $this->saveBothReadings($rowA, 5200, 800, $month->copy()->addMonth());
        $this->assertEqualsWithDelta(2 * $charge, (float) $this->roomBills($house, $month->copy()->addMonth())->first()->electricty_charges, 0.001);
    }

    public function test_a_room_mates_first_second_meter_reading_opens_a_blank_one_too(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $month, $b] = $this->occupantWithBlankSecondReading();
        $this->post(route('admin.estate.possession-view.store'), [
            'estate_other_req_pk' => $b,
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $month->toDateString(),
            'allotment_date' => $month->toDateString(),
            'meter_reading_oth' => 5000,
            'meter_reading_oth1' => 700,
        ])->assertSessionHas('success');

        $this->saveBothReadings($rowA, 5100, 800, $month);
        $this->assertEqualsWithDelta(2 * $this->roomCharge($rowA, 100), $this->roomBills($house, $month)->sum(fn ($r) => (float) $r->electricty_charges), 0.001);
    }

    public function test_a_new_room_mates_first_entry_does_not_settle_the_month_before(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA] = $this->sharedRoomWithTwoBillsStarting(2);
        [$c] = $this->freeRequesters(1);
        $first = $this->monthOf($rowA);
        $this->allot($c, $house, $first->copy()->addMonth()->addDay()->toDateString(), 5000)->assertSessionHas('success');
        DB::table('estate_house_master')->where('pk', $house->pk)->update(['licence_fee' => (float) $house->licence_fee + 200, 'water_charge' => 99]);

        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();

        foreach ($this->roomBills($house, $first) as $bill) {
            $this->assertEqualsWithDelta(((float) $house->licence_fee + 200) / 2, (float) $bill->licence_fees, 0.011);
            $this->assertEqualsWithDelta(99, (float) $bill->water_charges, 0.001);
        }
    }

    public function test_a_water_charge_of_zero_stays_zero(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        [$c] = $this->freeRequesters(1);
        $first = $this->monthOf($rowA);
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5200, $first->copy()->addMonth())->assertSessionHasNoErrors();
        $this->setWater($rowA, 0);
        $this->assertGreaterThan(0, (float) DB::table('estate_house_master')->where('pk', $house->pk)->value('water_charge'));

        $this->saveReading($rowA, 5150)->assertSessionHasNoErrors();
        $this->allot($c, $house, $first->copy()->addDays(9)->toDateString(), 5050)->assertSessionHas('success');

        $bills = $this->roomBills($house, $first);
        $this->assertCount(3, $bills);
        $this->assertSame([0.0], $bills->map(fn ($r) => (float) $r->water_charges)->unique()->values()->all());
        $rows = collect($this->getJson(route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => $first->format('Y-m')]))->assertOk()->json('data'))->keyBy('pk');
        foreach ($bills as $bill) {
            $this->assertEqualsWithDelta(0, (float) $rows[$bill->pk]['water_charges'], 0.001);
        }

        // The bill report grid shows the same amount.
        $this->verify($rowA);
        $grid = $this->getJson(route('admin.estate.reports.bill-report-grid.data', ['bill_month' => $first->format('Y-m'), 'employee_type' => 'other']))->assertOk()->json('data');
        $mine = collect($grid)->where('house_no', $house->house_no)->where('curr_reading', '5150');
        $this->assertNotEmpty($mine);
        $this->assertSame([0.0], $mine->map(fn ($r) => (float) $r['water_charges'])->unique()->values()->all());

        // Still so if the room stops being shared: these bills were divided.
        $this->shareRoom((int) $house->pk, 1);
        $rows = collect($this->getJson(route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => $first->format('Y-m')]))->assertOk()->json('data'))->keyBy('pk');
        foreach ($bills as $bill) {
            $this->assertEqualsWithDelta(0, (float) $rows[$bill->pk]['water_charges'], 0.001);
        }
    }

    /**
     * Every way of changing who lives in the room, on draft and verified bills, alone and shared, with one and
     * two meters. Either the change is refused and nothing moves, or each billed month still carries the room's
     * electricity and the whole licence fee.
     *
     * @dataProvider roomChanges
     */
    public function test_a_change_is_refused_or_every_month_stays_fully_billed(string $change, string $who, bool $verified, bool $twoMeters): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        if ($twoMeters) {
            DB::table('estate_house_master')->where('pk', $house->pk)->update(['meter_two' => 778899]);
        }
        $this->shareRoom((int) $house->pk, 3);
        [$a, $b, $c] = $this->freeRequesters(3);
        $first = now()->subMonths(3)->startOfMonth();
        $second = $first->copy()->addMonth();
        $enter = fn (int $requester, Carbon $date, int $one, int $two) => $this->post(route('admin.estate.possession-view.store'), [
            'estate_other_req_pk' => $requester,
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $date->toDateString(),
            'allotment_date' => $date->toDateString(),
            'meter_reading_oth' => $one,
        ] + ($twoMeters ? ['meter_reading_oth1' => $two] : []));
        $enter($a, $first, 5000, 700)->assertSessionHas('success');
        if ($who === 'shared') {
            $enter($b, $first, 5000, 700)->assertSessionHas('success');
        }
        $rowA = $this->billsOf((int) $this->activePossession($a)->pk)->first();
        foreach ([[$first, 5300, 800], [$second, 5400, 1000]] as [$month, $one, $two]) {
            $twoMeters ? $this->saveBothReadings($rowA, $one, $two, $month) : $this->saveReading($rowA, $one, $month)->assertSessionHasNoErrors();
        }
        $target = $who === 'shared' ? $this->billsOf((int) $this->activePossession($b)->pk)->first() : $rowA;
        if ($verified) {
            $this->verify(...$this->billsOf((int) $rowA->estate_possession_other_pk)->all());
        }
        $all = fn () => [$this->roomBills($house, $first), $this->roomBills($house, $second)];
        $before = $all();

        $response = match ($change) {
            'join' => $enter($c, $first->copy()->addDays(9), 5100, 750),
            'leave' => $this->tryReturnHouse($target, $first->copy()->addDays(20)->toDateString()),
            'move' => $this->editPossession($target, ['possession_date_oth' => $first->copy()->addDays(20)->toDateString(), 'meter_reading_oth' => 10], $this->vacantRoom()),
            'date' => $this->editPossession($target, ['possession_date_oth' => $second->toDateString(), 'confirm_remove_bills' => $first->format('F Y')]),
            'delete' => $this->deleteJson(route('admin.estate.possession-delete', $target->estate_possession_other_pk)),
        };

        if (session()->has('error') || $response->status() === 422) {
            $this->assertEquals($before, $all(), 'refused: nothing changes');
        }
        foreach ([[$first, 300, 100], [$second, 100, 200]] as [$month, $one, $two]) {
            $bills = $this->roomBills($house, $month);
            $due = $this->roomCharge($rowA, $one) + ($twoMeters ? $this->roomCharge($rowA, $two) : 0);
            $this->assertEqualsWithDelta($due, $bills->sum(fn ($r) => (float) $r->electricty_charges), 0.001, $month->format('F Y'));
            $this->assertGreaterThanOrEqual((float) $house->licence_fee - 0.01, $bills->sum(fn ($r) => (float) $r->licence_fees), $month->format('F Y'));
        }
    }

    public function roomChanges(): array
    {
        $cases = [];
        foreach (['join', 'leave', 'move', 'date', 'delete'] as $change) {
            foreach (['alone', 'shared'] as $who) {
                foreach ([false, true] as $verified) {
                    foreach ([false, true] as $twoMeters) {
                        $cases[implode(', ', [$change, $who, $verified ? 'verified' : 'draft', $twoMeters ? 'two meters' : 'one meter'])] = [$change, $who, $verified, $twoMeters];
                    }
                }
            }
        }

        return $cases;
    }

    // ---- PR #436 review, round 5: never-read meters behind a verified bill, old water amounts, refused saves ----

    private function enterWithBothReadings(int $requester, object $house, Carbon $date, int $one, int $two): object
    {
        $this->post(route('admin.estate.possession-view.store'), [
            'estate_other_req_pk' => $requester,
            'estate_campus_master_pk' => $house->estate_campus_master_pk,
            'estate_block_master_pk' => $house->estate_block_master_pk,
            'estate_unit_sub_type_master_pk' => $house->estate_unit_sub_type_master_pk,
            'estate_house_master_pk' => $house->pk,
            'possession_date_oth' => $date->toDateString(),
            'allotment_date' => $date->toDateString(),
            'meter_reading_oth' => $one,
            'meter_reading_oth1' => $two,
        ])->assertSessionHas('success');

        return $this->billsOf((int) $this->activePossession($requester)->pk)->first();
    }

    /** Next month both meters go up by 100: the room owes two slab charges of 100 units, not 800 units from zero. */
    private function assertSecondMeterOpenedAt700(object $house, object $rowA, Carbon $next, string $case): void
    {
        foreach (['first save', 'saved again'] as $time) {
            $rows = $this->roomBills($house, $next);
            $this->saveBothReadings($time === 'first save' ? $rowA : $rows[0], 5200, 800, $next);
            $this->assertEqualsWithDelta(
                2 * $this->roomCharge($rowA, 100),
                $this->roomBills($house, $next)->sum(fn ($r) => (float) $r->electricty_charges),
                0.001,
                "{$case}, {$time}"
            );
        }
        $this->assertSame([700], $this->roomBills($house, $next)->map(fn ($r) => (int) $r->last_month_elec_red2)->unique()->values()->all(), $case);
    }

    /** @return array<string, array{0: string}> */
    public function earlierBillStates(): array
    {
        return ['verified' => ['verified'], 'unverified' => ['unverified'], 'verified after the entry' => ['later'], 'back to draft' => ['draft']];
    }

    /** @dataProvider earlierBillStates */
    public function test_a_blank_second_meter_is_not_billed_from_zero(string $state): void
    {
        $this->actAsEstateAdmin();
        foreach (['room-mate joins', 'own edit', 'corrected joining reading', 'room-mate joins and leaves'] as $way) {
            [$house, $rowA, $month, $b] = $this->occupantWithBlankSecondReading();
            $next = $month->copy()->addMonth();
            $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
            if (in_array($state, ['verified', 'draft'], true)) {
                $this->verify($rowA);
            }
            $october = $this->bill((int) $rowA->pk);

            if ($way === 'own edit') {
                $this->editPossession($rowA, ['meter_reading_oth1' => 700])->assertSessionHas('success');
            } else {
                $rowB = $this->enterWithBothReadings($b, $house, $next, 5100, $way === 'corrected joining reading' ? 70 : 700);
            }
            if ($way === 'room-mate joins and leaves') {
                $this->returnHouse($rowB, $next->copy()->addDays(9)->toDateString());
            }
            if ($state === 'later') {
                $this->verify($rowA);
                $october = $this->bill((int) $rowA->pk);
            }
            if ($way === 'corrected joining reading') {
                $this->editPossession($rowB, ['meter_reading_oth1' => 700])->assertSessionHas('success');
            }
            if (in_array($state, ['verified', 'later'], true)) {
                $this->assertEquals($october, $this->bill((int) $rowA->pk), $way);
            }
            if ($state === 'draft') {
                $this->postJson(route('admin.estate.generate-estate-bill-for-other.save-as-draft'), ['pks' => [$rowA->pk]])->assertOk();
            }

            $this->assertSecondMeterOpenedAt700($house, $rowA, $next, $way);
            $this->assertEqualsWithDelta((float) $october->electricty_charges, (float) $this->bill((int) $rowA->pk)->electricty_charges, 0.001, $way);
        }
    }

    public function test_a_second_meter_that_really_reads_zero_is_billed_from_zero(): void
    {
        $this->actAsEstateAdmin();
        [$house, $rowA, $month, $b] = $this->occupantWithBlankSecondReading();
        $this->editPossession($rowA, ['meter_reading_oth1' => 0])->assertSessionHas('success');
        $this->saveReading($rowA, 5100)->assertSessionHasNoErrors();
        $this->verify($rowA);
        $next = $month->copy()->addMonth();
        $this->enterWithBothReadings($b, $house, $next, 5100, 60);

        $this->saveBothReadings($rowA, 5200, 100, $next);

        $this->assertEqualsWithDelta(2 * $this->roomCharge($rowA, 100), $this->roomBills($house, $next)->sum(fn ($r) => (float) $r->electricty_charges), 0.001);
    }

    public function test_making_a_room_shared_does_not_change_the_water_on_its_old_bills(): void
    {
        $this->actAsEstateAdmin();
        foreach ([true, false] as $verified) {
            $house = $this->vacantRoom();
            [$a] = $this->freeRequesters(1);
            $month = now()->subMonths(2)->startOfMonth();
            $this->allot($a, $house, $month->toDateString(), 5000)->assertSessionHas('success');
            $row = $this->billsOf((int) $this->activePossession($a)->pk)->first();
            $this->saveReading($row, 5100)->assertSessionHasNoErrors();
            DB::table('estate_month_reading_details_other')->where('pk', $row->pk)->update(['water_charges' => 0]);
            if ($verified) {
                $this->verify($row);
            }
            $list = fn () => collect($this->getJson(route('admin.estate.generate-estate-bill-for-other.data', ['bill_month' => $month->format('Y-m')]))->assertOk()->json('data'))->firstWhere('pk', $row->pk);
            $grid = fn () => collect($this->getJson(route('admin.estate.reports.bill-report-grid.data', ['bill_month' => $month->format('Y-m'), 'employee_type' => 'other']))->assertOk()->json('data'))
                ->where('house_no', $house->house_no)->where('curr_reading', '5100')->values()->all();
            $shown = [$list()['water_charges'], $list()['grand_total'] ?? $list()['total_charge'] ?? null, $grid()];
            $this->assertEqualsWithDelta((float) $house->water_charge, (float) $shown[0], 0.001);

            $h = DB::table('estate_house_master')->where('pk', $house->pk)->first();
            $this->putJson(route('admin.estate.define-house.update', $house->pk), [
                'estate_campus_master_pk' => $h->estate_campus_master_pk,
                'estate_unit_type_master_pk' => DB::table('estate_unit_type_master')->min('pk'),
                'estate_block_master_pk' => $h->estate_block_master_pk,
                'estate_unit_sub_type_master_pk' => $h->estate_unit_sub_type_master_pk,
                'house_no' => [$h->house_no],
                'water_charge' => (float) $h->water_charge + 5,
                'electric_charge' => $h->electric_charge,
                'meter_one' => [(string) $h->meter_one],
                'meter_two' => [''],
                'licence_fee' => [$h->licence_fee],
                'vacant_renovation_status' => [1],
                'max_occupants' => 3,
            ])->assertOk();
            $this->assertSame(3, (int) DB::table('estate_house_master')->where('pk', $house->pk)->value('max_occupants'));

            $this->assertEquals($shown, [$list()['water_charges'], $list()['grand_total'] ?? $list()['total_charge'] ?? null, $grid()]);
        }
    }

    public function test_a_refused_save_logs_no_removed_bill_and_keeps_no_remark(): void
    {
        $this->actAsEstateAdmin();
        $removed = 0;
        Log::listen(function ($message) use (&$removed) {
            $removed += (int) (str_contains($message->message, 'removed'));
        });
        $file = 'estate/return-house-meta.json';
        // What the real commit of the save does; here the test's own transaction stays open around it.
        $commit = fn () => app('db.transactions')->commit(DB::connection()->getName());

        [, $rowA, $rowB] = $this->sharedRoomWithTwoBillsStarting(3);
        $first = $this->monthOf($rowA);
        $this->saveReading($rowA, 5300)->assertSessionHasNoErrors();
        $this->saveReading($rowA, 5600, $first->copy()->addMonth())->assertSessionHasNoErrors();
        $commit();
        $before = $this->snapshot($rowA, $rowB);
        $return = fn () => $this->post(route('admin.estate.possession-view.store'), ['remarks' => 'Left the room'] + $this->returnFields($rowB, $first->copy()->endOfMonth()));

        // Refused at the very end, after the bills were removed: the room's charges do not add up any more.
        $this->app->instance(EstateSharedRoomService::class, new class extends EstateSharedRoomService
        {
            public function monthsWithLostCharges(int $housePk, array $before): array
            {
                return ['October'];
            }
        });
        $return()->assertSessionHas('error');
        $commit();
        $this->assertEquals($before, $this->snapshot($rowA, $rowB));
        $this->assertSame(0, $removed);
        Storage::disk('local')->assertMissing($file);

        $this->app->forgetInstance(EstateSharedRoomService::class);
        $return()->assertSessionHas('success');
        $commit();
        $this->assertSame(1, $removed);
        $this->assertStringContainsString('Left the room', Storage::disk('local')->get($file));
    }

    public function test_a_shared_room_saved_as_occupied_still_takes_the_next_occupant(): void
    {
        $this->actAsEstateAdmin();
        $house = $this->vacantRoom();
        [$a, $b, $c] = $this->freeRequesters(3);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $this->allot($a, $house, $month, 5000)->assertSessionHas('success');
        $first = $this->activePossession($a);
        $status = fn (int $value) => DB::table('estate_house_master')->where('pk', $house->pk)->update(['vacant_renovation_status' => $value]);
        $offered = fn () => collect($this->getJson(route('admin.estate.possession.houses', [
            'for_other' => 1,
            'campus_id' => $house->estate_campus_master_pk,
            'block_id' => $house->estate_block_master_pk,
            'unit_sub_type_id' => $house->estate_unit_sub_type_master_pk,
        ]))->assertOk()->json('data'))->contains('pk', $house->pk);

        // Not shared: an occupied room is not offered, as before.
        $status(2);
        $this->assertFalse($offered());
        $this->allot($b, $house, $month, 5000)->assertSessionHas('error');

        // Shared: the next occupant gets a possession of their own and the first one is not touched.
        $this->shareRoom((int) $house->pk, 2);
        $this->assertTrue($offered());
        $this->allot($b, $house, $month, 5000)->assertSessionHas('success');
        $this->assertEquals($first, $this->activePossession($a));
        $this->assertNotSame((int) $first->pk, (int) $this->activePossession($b)->pk);
        $this->assertSame(2, $this->activeInRoom((int) $house->pk));

        // Full, or under renovation: refused.
        $this->assertFalse($offered());
        $this->allot($c, $house, $month, 5000)->assertSessionHas('error');
        $this->shareRoom((int) $house->pk, 3);
        $status(0);
        $this->assertFalse($offered());
        $this->allot($c, $house, $month, 5000)->assertSessionHas('error');
        $this->assertSame(2, $this->activeInRoom((int) $house->pk));
    }
}
