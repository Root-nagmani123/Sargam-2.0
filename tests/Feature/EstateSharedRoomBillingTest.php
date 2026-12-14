<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\EstateController;
use App\Models\User;
use App\Services\Estate\EstateSharedRoomService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
    use RollsBackAgainstAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();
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
        if (count($pks) < $n) {
            $this->markTestSkipped("needs {$n} estate_other_req rows without an active possession");
        }

        return array_map('intval', $pks);
    }

    /** A vacant room nobody occupies in either chain, with a meter and a licence fee. */
    private function vacantRoom(): object
    {
        $house = DB::table('estate_house_master as h')
            ->where('h.vacant_renovation_status', 1)
            ->where('h.used_home_status', 0)
            ->where('h.meter_one', '>', 0)
            ->where('h.licence_fee', '>', 0)
            ->where('h.water_charge', '>', 0)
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

    public function test_two_occupants_of_a_shared_room_each_get_an_equal_share_of_every_charge(): void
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

        // Licence fee and water are split as soon as the second occupant moves in.
        $rowA = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possA->pk)->first();
        $rowB = DB::table('estate_month_reading_details_other')->where('estate_possession_other_pk', $possB->pk)->first();
        $this->assertEqualsWithDelta((float) $house->licence_fee, (float) $rowA->licence_fees + (float) $rowB->licence_fees, 0.001);
        $this->assertEqualsWithDelta((float) $rowA->licence_fees, (float) $rowB->licence_fees, 0.011);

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
        $this->assertEqualsWithDelta((float) $house->water_charge, (float) $rowA->water_charges + (float) $rowB->water_charges, 0.001);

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
}
