<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\VehicleLeg;
use Modules\Protocol\Entities\VehiclePassRequest;
use Tests\Feature\Concerns\SeedsProtocolRequests;
use Tests\TestCase;

/** Bill details per request type, and who may open or decide a request on the review screen. */
class ProtocolBillAndApproverAccessTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as startDatabaseTransaction;
    }
    use SeedsProtocolRequests;

    public function beginDatabaseTransaction()
    {
        $this->skipUnlessProtocolDatabase();
        $this->startDatabaseTransaction();
    }

    private function nonStaff(array $exceptPks = []): User
    {
        return $this->allow(
            $this->employeeLogin($exceptPks, false, fn (User $user) => ! $user->can('protocol.protocol_requests')),
            'protocol.my_requests'
        );
    }

    private function dailyBooking(User $owner, string $place, string $status): ProtocolRequest
    {
        $pass = VehiclePassRequest::create(['one_way_booking' => false, 'is_daily_booking' => true, 'payment_will_be_done_by' => 'Myself']);
        VehicleLeg::create([
            'vehicle_pass_id' => $pass->id, 'date_time_from' => now()->addDay(), 'no_of_persons' => 1, 'sort_order' => 0,
            'pickup_type' => 'location', 'pickup_value' => $place, 'drop_type' => 'location', 'drop_value' => $place,
        ]);

        return $this->seedRequest($owner, $status, null, [
            'request_type' => 'vehicle', 'requestable_id' => $pass->id, 'requestable_type' => VehiclePassRequest::class,
        ]);
    }

    public function test_guest_house_bill_details_load(): void
    {
        $owner = $this->nonStaff();
        $guestHouse = GuestHouseRequest::create([
            'date_from' => now()->addDay(), 'date_to' => now()->addDays(2), 'no_of_rooms' => 1, 'payment_done_by' => 'Myself',
        ]);
        $request = $this->seedRequest($owner, ProtocolRequest::STATUS_APPROVED, null, [
            'request_type' => 'guesthouse', 'requestable_id' => $guestHouse->id, 'requestable_type' => GuestHouseRequest::class,
        ]);

        $this->actingAs($owner)->getJson(route('protocol.requests.bill.show', $request))
            ->assertOk()->assertJsonPath('request.type', 'guesthouse');
    }

    public function test_daily_booking_bill_offers_the_fare_master_values(): void
    {
        $owner = $this->nonStaff();
        $place = 'Test place ' . uniqid();
        DB::table('protocol_academy_fare_masters')->insert(['place' => $place, 'distance' => 12.5, 'one_way_price' => 300]);
        $request = $this->dailyBooking($owner, $place, ProtocolRequest::STATUS_APPROVED);

        $this->actingAs($owner)->getJson(route('protocol.requests.bill.show', $request))
            ->assertOk()
            ->assertJsonPath('request.is_daily_booking', true)
            ->assertJsonPath('request.fare_distance', '12.50')
            ->assertJsonPath('request.fare_amount', '300.00');
    }

    public function test_a_saved_place_removed_from_the_fare_master_is_still_accepted_on_edit(): void
    {
        $owner = $this->nonStaff();
        $saved = 'Removed place ' . uniqid();
        $request = $this->dailyBooking($owner, $saved, ProtocolRequest::STATUS_PENDING);
        $url = route('protocol.requests.update', $request);

        $this->actingAs($owner)->put($url, ['vehicle' => ['legs' => [['academy_place' => $saved]]]])
            ->assertSessionDoesntHaveErrors('vehicle.legs.0.academy_place');
        $this->actingAs($owner)->put($url, ['vehicle' => ['legs' => [['academy_place' => 'Never existed ' . uniqid()]]]])
            ->assertSessionHasErrors('vehicle.legs.0.academy_place');
    }

    public function test_the_assigned_approver_can_open_the_review_screen_but_not_the_staff_list(): void
    {
        $owner = $this->nonStaff();
        $approver = $this->nonStaff([$owner->pk]);
        $request = $this->seedRequest($owner, ProtocolRequest::STATUS_RECOMMENDED, null, ['recommended_to_id' => $approver->pk]);

        $this->actingAs($approver)->get(route('protocol.approval.review', $request))->assertOk();
        $this->actingAs($approver)->get(route('protocol.requests.all'))->assertForbidden();
    }

    public function test_the_requester_cannot_review_or_decide_their_own_request(): void
    {
        $owner = $this->nonStaff();
        $request = $this->seedRequest($owner);

        $this->actingAs($owner)->get(route('protocol.approval.review', $request))->assertForbidden();
        $this->actingAs($owner)->post(route('protocol.approval.decide', $request), ['decision' => 'approve'])->assertForbidden();
        $this->assertSame(ProtocolRequest::STATUS_PENDING, $request->fresh()->status);
    }
}
