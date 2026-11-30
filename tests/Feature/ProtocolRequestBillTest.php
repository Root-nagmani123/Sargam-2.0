<?php

namespace Tests\Feature;

use App\Models\HostelBuildingMaster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\ProtocolRequestBatch;
use Modules\Protocol\Entities\VehiclePassRequest;
use Modules\Protocol\Services\ProtocolDirectory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\SeedsProtocolRequests;
use Tests\TestCase;

class ProtocolRequestBillTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as startDatabaseTransaction;
    }
    use SeedsProtocolRequests;

    public function beginDatabaseTransaction()
    {
        $this->skipUnlessProtocolDatabase();
        if (! Schema::hasTable('protocol_request_bills')) {
            $this->markTestSkipped('the Protocol request bill migration has not been run');
        }
        $this->startDatabaseTransaction();
    }

    public function test_protocol_staff_can_create_edit_and_requester_can_only_view_vehicle_bill(): void
    {
        $owner = $this->employeeLogin();
        $staff = $this->protocolStaff([$owner->pk]);
        $request = $this->approvedRequest($owner, 'vehicle', VehiclePassRequest::create([]));

        $this->assertStringNotContainsString('Generate Bill', $this->allRequestAction($staff, $request));
        $request->vehicleDriver()->create([
            'vehicle_no' => 'UK07AB1234',
            'vehicle_name' => 'Sedan',
            'driver_name' => 'Bill Test Driver',
            'driver_number' => '9876543210',
        ]);
        $this->assertStringContainsString(
            'Generate Bill',
            $this->allRequestAction($staff, $request)
        );

        $this->actingAs($owner)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'meter_start' => 1250.5,
                'meter_end' => 1263.25,
                'rate_per_km' => 12.5,
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'meter_start' => 1263.25,
                'meter_end' => 1250.5,
                'rate_per_km' => 12.5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('meter_end');

        $this->actingAs($staff)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'meter_start' => 1250.5,
                'meter_end' => 1263.25,
                'rate_per_km' => 12.5,
            ])
            ->assertOk();

        $bill = $request->bill()->firstOrFail();
        $this->assertSame('12.75', $bill->total_km);
        $this->assertSame('159.38', $bill->total_amount);
        $this->assertStringContainsString('Edit Bill', $this->allRequestAction($staff, $request));
        $this->assertStringContainsString('data-bill-pdf-url', $this->allRequestAction($staff, $request));

        $this->actingAs($staff)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'meter_start' => 1250.5,
                'meter_end' => 1270.5,
                'rate_per_km' => 10,
            ])
            ->assertOk();

        $this->assertSame(1, $request->bill()->count());
        $this->assertSame('200.00', $request->bill()->firstOrFail()->total_amount);

        $this->actingAs($owner)
            ->getJson(route('protocol.requests.bill.show', $request))
            ->assertOk()
            ->assertJsonPath('bill.total_km', '20.00')
            ->assertJsonPath('bill.total_amount', '200.00');

        $this->actingAs($staff)
            ->get(route('protocol.requests.bill.pdf', $request))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($owner)
            ->get(route('protocol.requests.bill.pdf', $request))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($owner)
            ->get(route('protocol.requests.show', $request))
            ->assertOk()
            ->assertSee('Download / Print PDF');

        $this->actingAs($owner)
            ->get(route('protocol.requests.show', ['protocolRequest' => $request, 'pdf' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($staff)
            ->get(route('protocol.approval.review', ['protocolRequest' => $request, 'pdf' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_guest_house_bill_uses_request_dates_and_is_read_only_in_the_bills_tab(): void
    {
        $owner = $this->employeeLogin();
        $staff = $this->protocolStaff([$owner->pk]);
        $guestHouse = GuestHouseRequest::create([
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'no_of_guests' => 2,
            'no_of_rooms' => 2,
        ]);
        $request = $this->approvedRequest($owner, 'guesthouse', $guestHouse);

        $this->assertStringNotContainsString('Generate Bill', $this->allRequestAction($staff, $request));
        $guestHouseId = HostelBuildingMaster::where('active_room', 1)->value('pk');
        if (! $guestHouseId) {
            $this->markTestSkipped('no active guest house is available for assignment');
        }
        $guestHouse->update(['assigned_guest_house' => $guestHouseId]);
        $this->assertStringContainsString('Generate Bill', $this->allRequestAction($staff, $request));
        $this->actingAs($staff)
            ->get(route('protocol.requests.all'))
            ->assertOk()
            ->assertSee('name="stay_date_from"', false)
            ->assertSee('name="stay_date_to"', false)
            ->assertSee('name="rate_per_day"', false);

        $owner->givePermissionTo(Permission::firstOrCreate([
            'name' => 'protocol.guest_house_booking',
            'guard_name' => 'web',
        ]));
        $this->assertStringNotContainsString('Generate Bill', $this->allRequestAction($owner, $request));

        $this->actingAs($staff)
            ->getJson(route('protocol.requests.bill.show', $request))
            ->assertOk()
            ->assertJsonPath('request.date_from', '2026-12-01')
            ->assertJsonPath('request.date_to', '2026-12-03');

        $this->actingAs($staff)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'stay_date_from' => '2026-12-05',
                'stay_date_to' => '2026-12-04',
                'rate_per_day' => 1400,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stay_date_to');

        $this->actingAs($staff)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'stay_date_from' => '2026-12-02',
                'stay_date_to' => '2026-12-05',
                'rate_per_day' => 1400,
            ])
            ->assertOk();

        $bill = $request->bill()->firstOrFail();
        $this->assertSame(4, $bill->billable_days);
        $this->assertSame('5600.00', $bill->total_amount);
        $this->assertSame('2026-12-02', $bill->stay_date_from->toDateString());
        $this->assertSame('2026-12-05', $bill->stay_date_to->toDateString());

        $this->actingAs($staff)
            ->postJson(route('protocol.requests.bill.save', $request), [
                'stay_date_from' => '2026-12-03',
                'stay_date_to' => '2026-12-04',
                'rate_per_day' => 1500,
            ])
            ->assertOk();
        $this->assertSame(2, $request->bill()->firstOrFail()->billable_days);
        $this->assertSame('3000.00', $request->bill()->firstOrFail()->total_amount);

        $this->actingAs($staff)
            ->get(route('protocol.requests.bill.pdf', $request))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($owner)
            ->get(route('protocol.requests.bill.pdf', $request))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($owner)
            ->get(route('protocol.requests.my'))
            ->assertOk()
            ->assertSee('Bills')
            ->assertSee('Daily booking price')
            ->assertSee('id="billStayDateFromDetail"', false)
            ->assertDontSee('Save Bill')
            ->assertDontSee('name="meter_start"', false)
            ->assertDontSee('name="stay_date_from"', false)
            ->assertDontSee('name="stay_date_to"', false)
            ->assertDontSee('name="rate_per_day"', false);

        $billList = $this->actingAs($owner)->get(route('protocol.requests.my', [
            'type' => 'bills',
            'length' => -1,
        ]), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $billList->assertOk();
        $row = collect($billList->json('data'))->firstWhere('request_id', $request->request_number);
        $this->assertNotNull($row);
        $this->assertStringContainsString('View Bill', $row['action']);
        $this->assertStringNotContainsString('Edit Bill', $row['action']);
        $this->assertStringContainsString('data-bill-pdf-url', $row['action']);
    }

    private function approvedRequest($owner, string $type, $requestable): ProtocolRequest
    {
        $batch = ProtocolRequestBatch::create([
            'user_id' => $owner->getKey(),
            'employee_id' => app(ProtocolDirectory::class)->employeePkFor($owner),
            'purpose' => 'Official',
            'escort_required' => false,
            'is_faculty' => false,
        ]);
        $batch->guests()->create([
            'guest_name' => 'Bill Test Guest',
            'sex' => 'Male',
            'mobile_no' => '9876543210',
            'is_main_guest' => true,
            'sort_order' => 0,
        ]);

        return ProtocolRequest::create([
            'request_number' => ProtocolRequest::generateRequestNumber(),
            'batch_id' => $batch->id,
            'request_type' => $type,
            'requestable_id' => $requestable->getKey(),
            'requestable_type' => get_class($requestable),
            'user_id' => $owner->getKey(),
            'employee_id' => app(ProtocolDirectory::class)->employeePkFor($owner),
            'status' => ProtocolRequest::STATUS_APPROVED,
            'current_stage' => 'Completed',
        ]);
    }

    private function protocolStaff(array $exceptPks = [])
    {
        $staff = $this->employeeLogin($exceptPks);
        $staff->assignRole(Role::firstOrCreate([
            'name' => config('protocol.roles.protocol_staff'),
            'guard_name' => 'web',
        ]));
        $staff->givePermissionTo(Permission::firstOrCreate([
            'name' => 'protocol.all_booking',
            'guard_name' => 'web',
        ]));

        return $staff;
    }

    private function allRequestAction($staff, ProtocolRequest $request): string
    {
        $response = $this->actingAs($staff)->get(route('protocol.requests.all', ['length' => -1]), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('request_id', $request->request_number);
        $this->assertNotNull($row);

        return $row['action'];
    }
}
