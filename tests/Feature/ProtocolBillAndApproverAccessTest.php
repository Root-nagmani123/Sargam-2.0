<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolCaretakerMaster;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\VehicleLeg;
use Modules\Protocol\Entities\VehiclePassRequest;
use Modules\Protocol\Http\Requests\AssignProtocolRequest;
use Modules\Protocol\Services\ProtocolDirectory;
use Modules\Protocol\Services\RequestService;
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

    private function addLeg(VehiclePassRequest $pass, string $place, int $sortOrder): void
    {
        VehicleLeg::create([
            'vehicle_pass_id' => $pass->id, 'date_time_from' => now()->addDay(), 'no_of_persons' => 1, 'sort_order' => $sortOrder,
            'pickup_type' => 'location', 'pickup_value' => $place, 'drop_type' => 'location', 'drop_value' => $place,
        ]);
    }

    private function dailyBooking(User $owner, string $place, string $status): ProtocolRequest
    {
        $pass = VehiclePassRequest::create(['one_way_booking' => false, 'is_daily_booking' => true, 'payment_will_be_done_by' => 'Myself']);
        $this->addLeg($pass, $place, 0);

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

    public function test_daily_booking_bill_adds_up_the_fare_of_every_place(): void
    {
        $owner = $this->nonStaff();
        [$first, $second] = ['Test place A ' . uniqid(), 'Test place B ' . uniqid()];
        DB::table('protocol_academy_fare_masters')->insert([
            ['place' => $first, 'distance' => 12.5, 'one_way_price' => 300],
            ['place' => $second, 'distance' => 7.25, 'one_way_price' => 150.5],
        ]);
        $request = $this->dailyBooking($owner, $first, ProtocolRequest::STATUS_APPROVED);
        foreach ([$second, $second] as $index => $place) {
            $this->addLeg($request->requestable, $place, $index + 1);
        }
        $url = route('protocol.requests.bill.show', $request);

        $this->actingAs($owner)->getJson($url)->assertOk()
            ->assertJsonPath('request.fare_distance', '27.00')
            ->assertJsonPath('request.fare_amount', '601.00');

        // One place without a fare: no partial total is offered
        DB::table('protocol_academy_fare_masters')->where('place', $second)->delete();
        $this->actingAs($owner)->getJson($url)->assertOk()
            ->assertJsonPath('request.fare_distance', null)
            ->assertJsonPath('request.fare_amount', null);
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

    public function test_my_requests_hides_only_daily_bookings_from_daily_booking_staff(): void
    {
        $staff = $this->allow($this->nonStaff(), 'protocol.daily_vehicle_booking');
        $this->actingAs($staff);
        $count = fn (string $type) => collect(app(RequestService::class)->pageData()['tabs'])->firstWhere('type', $type)['count'];
        $before = [$count('ticket'), $count('all')];

        $this->seedRequest($staff);
        $this->dailyBooking($staff, 'Test place ' . uniqid(), ProtocolRequest::STATUS_PENDING);

        $this->assertSame([$before[0] + 1, $before[1] + 1], [$count('ticket'), $count('all')]);
    }

    public function test_daily_bookings_are_logged_under_the_staff_member_who_acted(): void
    {
        $employee = $this->employeeLogin([], false, fn (User $user) => DB::table('employee_master')
            ->where('pk', $user->user_id)->where('status', 1)->exists());
        $staff = $this->allow($this->nonStaff([$employee->pk]), 'protocol.daily_vehicle_booking');
        $directory = app(ProtocolDirectory::class);
        [$staffPk, $employeePk] = [(int) $directory->employeePkFor($staff), (int) $directory->employeePkFor($employee)];
        $this->assertNotSame($staffPk, $employeePk);
        $place = 'Test place ' . uniqid();
        DB::table('protocol_academy_fare_masters')->insert(['place' => $place, 'distance' => 5, 'one_way_price' => 100]);

        $payload = [
            'selected_employee_id' => $employeePk,
            'purpose' => 'Official',
            'escort_required' => 'no',
            'guests' => [['salutation' => 'Mr', 'guest_name' => 'Test Guest', 'sex' => 'Male', 'mobile_no' => '9876543210', 'is_main_guest' => 1]],
            'vehicle' => [
                'vehicle_type' => DB::table('vehicle_types')->insertGetId(['name' => 'Test type ' . uniqid(), 'status' => 1]),
                'payment_will_be_done_by' => 'Myself',
                'legs' => [['academy_place' => $place, 'date_time_from' => now()->addDay()->format('Y-m-d\TH:i'), 'date_time_to' => now()->addDays(2)->format('Y-m-d\TH:i'), 'no_of_persons' => 1]],
            ],
        ];

        $this->actingAs($staff)->post(route('protocol.daily-vehicle-booking.store'), $payload)->assertSessionHasNoErrors();
        $request = ProtocolRequest::where('user_id', $staff->getKey())->orderByDesc('id')->firstOrFail();
        $this->assertSame($employeePk, (int) $request->employee_id);
        $this->assertLoggedBy($request, 'raised', $staffPk, 'Protocol Staff');

        $this->actingAs($staff)->put(route('protocol.requests.update', $request), $payload)->assertSessionHasNoErrors();
        $this->assertLoggedBy($request, 'updated', $staffPk, 'Protocol Staff');
    }

    public function test_an_approver_returns_to_all_requests_after_approving_rejecting_or_recommending(): void
    {
        $owner = $this->nonStaff();
        $approver = $this->allow($this->nonStaff([$owner->pk]), 'protocol.recommended_booking');
        $next = $this->nonStaff([$owner->pk, $approver->pk]);
        $this->partialMock(ProtocolDirectory::class, fn ($mock) => $mock->shouldReceive('approverLoginPks')->andReturn([(int) $next->pk]));

        foreach ([
            ['protocol.manager.decide', ['decision' => 'approve']],
            ['protocol.manager.decide', ['decision' => 'reject', 'remarks' => 'No']],
            ['protocol.approval.decide', ['decision' => 'recommend', 'recommended_to_id' => $next->pk]],
        ] as [$route, $payload]) {
            $request = $this->seedRequest($owner, ProtocolRequest::STATUS_RECOMMENDED, null, ['recommended_to_id' => $approver->pk]);

            foreach (['protocol.approval.review', 'protocol.manager.review'] as $screen) {
                $this->actingAs($approver)->get(route($screen, $request))->assertOk()
                    ->assertSee('href="' . route('protocol.requests.all') . '"', false)
                    ->assertDontSee('href="' . route('protocol.manager.queue') . '"', false);
            }

            $this->actingAs($approver)->post(route($route, $request), $payload)
                ->assertSessionHasNoErrors()->assertRedirect(route('protocol.requests.all'));
            $this->get(route('protocol.requests.all'))->assertOk()->assertSee($request->request_number);
        }

        $this->get(route('protocol.approval.queue'))->assertForbidden();
    }

    public function test_a_deleted_caretaker_already_on_the_request_is_still_offered_and_accepted(): void
    {
        $owner = $this->nonStaff();
        $staff = $this->allow($this->nonStaff([$owner->pk]), 'protocol.protocol_requests');
        [$assigned, $other] = array_map(fn (string $name) => ProtocolCaretakerMaster::create([
            'name' => $name . ' ' . uniqid(), 'mobile' => '9876543210', 'guest_house_id' => DB::table('building_master')->value('pk'),
        ]), ['Assigned', 'Other']);
        $guestHouse = GuestHouseRequest::create([
            'date_from' => now()->addDay(), 'date_to' => now()->addDays(2), 'no_of_rooms' => 1, 'payment_done_by' => 'Myself',
        ]);
        $guestHouse->forceFill(['caretaker_id' => $assigned->id])->save();
        $request = $this->seedRequest($owner, ProtocolRequest::STATUS_APPROVED, null, [
            'request_type' => 'guesthouse', 'requestable_id' => $guestHouse->id, 'requestable_type' => GuestHouseRequest::class,
        ]);
        $assigned->delete();
        $other->delete();

        $offered = $this->actingAs($staff)->get(route('protocol.approval.review', $request))->assertOk()->viewData('caretakers')->pluck('id');
        $this->assertTrue($offered->contains($assigned->id));
        $this->assertFalse($offered->contains($other->id));

        $rule = ['caretaker_id' => AssignProtocolRequest::guestHouseRules(null, $request->fresh())['caretaker_id']];
        $this->assertTrue(Validator::make(['caretaker_id' => $assigned->id], $rule)->passes());
        $this->assertFalse(Validator::make(['caretaker_id' => $other->id], $rule)->passes());
    }

    public function test_place_names_reach_the_daily_booking_forms_only_as_json(): void
    {
        $staff = $this->allow($this->nonStaff(), 'protocol.daily_vehicle_booking');
        $place = '${alert(1)}` ' . uniqid();
        DB::table('protocol_academy_fare_masters')->insert(['place' => $place, 'distance' => 5, 'one_way_price' => 100]);
        $request = $this->dailyBooking($staff, 'Test place ' . uniqid(), ProtocolRequest::STATUS_PENDING);

        foreach ([route('protocol.daily-vehicle-booking'), route('protocol.requests.edit', $request)] as $url) {
            $html = $this->actingAs($staff)->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, $place));
            $this->assertMatchesRegularExpression('/const ACADEMY_PLACES = \[.*' . preg_quote($place, '/') . '.*\];/', $html);
        }
    }

    private function assertLoggedBy(ProtocolRequest $request, string $action, int $employeePk, string $role): void
    {
        $log = $this->lastLog($request);
        $this->assertSame([$action, $employeePk, $role], [$log->action, (int) $log->action_by_id, $log->action_by_role]);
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
