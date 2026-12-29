<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Messaging\GupshupSmsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolCaretakerMaster;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\VehiclePassRequest;
use Modules\Protocol\Http\Requests\AssignProtocolRequest;
use Modules\Protocol\Services\ProtocolDirectory;
use Modules\Protocol\Services\RequestService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Concerns\SeedsProtocolRequests;
use Tests\TestCase;

/** PR #417 round 3: who is an employee, what a limited approver sees, and assignment details. */
class ProtocolReviewFixesTest extends TestCase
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

    /** Gives the login exactly these permissions and roles; rolled back with the test */
    private function withOnly(User $user, array $permissions, array $roles = []): User
    {
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach ($roles as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->syncRoles($roles);
        $user->syncPermissions($permissions);

        return $user->fresh();
    }

    private function vehicleRequest(User $owner, array $attributes = []): ProtocolRequest
    {
        $pass = VehiclePassRequest::create(['one_way_booking' => false, 'payment_will_be_done_by' => 'Myself']);

        return $this->seedRequest($owner, ProtocolRequest::STATUS_APPROVED, null, $attributes + [
            'request_type' => 'vehicle', 'requestable_id' => $pass->id, 'requestable_type' => VehiclePassRequest::class,
        ]);
    }

    public function test_only_an_employee_login_matches_the_employee_named_on_a_request(): void
    {
        $owner = $this->employeeLogin();
        $named = $this->withOnly($this->employeeLogin([$owner->pk]), ['protocol.my_requests']);
        $employeePk = app(ProtocolDirectory::class)->employeePkFor($named);
        $request = $this->seedRequest($owner, ProtocolRequest::STATUS_PENDING, null, ['employee_id' => $employeePk]);
        $urls = [route('protocol.requests.show', $request), route('protocol.requests.edit', $request)];
        $listed = function (User $user): int {
            $this->actingAs($user);

            return collect(app(RequestService::class)->pageData()['tabs'])->firstWhere('type', 'all')['count'];
        };

        foreach ($urls as $url) {
            $this->actingAs($named)->get($url)->assertOk();
        }
        $this->assertGreaterThan(0, $listed($named));

        // The same user_id on a login of another category names somebody else
        foreach (['S', null] as $category) {
            DB::table('user_credentials')->where('pk', $named->pk)->update(['user_category' => $category]);
            $other = User::findOrFail($named->pk);

            foreach ($urls as $url) {
                $this->actingAs($other)->get($url)->assertForbidden();
            }
            $this->assertSame(ProtocolRequest::where('user_id', $other->pk)->count(), $listed($other));
        }
    }

    public function test_staff_limited_to_recommended_requests_see_and_report_only_those(): void
    {
        $owner = $this->employeeLogin();
        $approver = $this->withOnly($this->employeeLogin([$owner->pk]), [
            'protocol.my_requests', 'protocol.protocol_requests', 'protocol.recommended_booking', 'protocol.employee_bill_report',
        ]);
        $theirs = $this->vehicleRequest($owner, ['recommended_to_id' => $approver->pk]);
        $unrelated = $this->vehicleRequest($owner);
        foreach ([$theirs, $unrelated] as $request) {
            $request->bill()->create([
                'request_type' => 'vehicle', 'total_km' => 10, 'rate_per_km' => 10, 'total_amount' => 100, 'currency' => 'INR',
                'created_by_user_id' => $approver->pk, 'updated_by_user_id' => $approver->pk,
            ]);
        }

        foreach (['protocol.requests.show', 'protocol.requests.bill.show', 'protocol.requests.bill.pdf'] as $route) {
            $this->actingAs($approver)->get(route($route, $theirs))->assertOk();
            $this->actingAs($approver)->get(route($route, $unrelated))->assertForbidden();
        }

        $rows = null;
        View::composer('protocol::approval.employee-bill-report-pdf', function ($view) use (&$rows) {
            $rows = $view->getData()['reportRows']->map(fn ($row) => $row['request']->id);
        });
        $today = now()->toDateString();
        $this->post(route('protocol.employee-bill-report.pdf'), ['start_date' => $today, 'end_date' => $today])->assertOk();
        $this->assertTrue($rows->contains($theirs->id));
        $this->assertFalse($rows->contains($unrelated->id));

        $this->post(route('protocol.employee-bill-report.pdf'), ['start_date' => now()->subYear()->toDateString(), 'end_date' => $today])
            ->assertSessionHasErrors('end_date');
    }

    public function test_any_caretaker_may_be_assigned_to_any_guest_house(): void
    {
        $staff = $this->withOnly($this->employeeLogin(), ['protocol.protocol_requests'], [config('protocol.roles.protocol_staff')]);
        $stay = GuestHouseRequest::create([
            'date_from' => now()->addDay(), 'date_to' => now()->addDays(2), 'no_of_rooms' => 1, 'payment_done_by' => 'Myself',
        ]);
        $request = $this->seedRequest($staff, ProtocolRequest::STATUS_APPROVED, null, [
            'request_type' => 'guesthouse', 'requestable_id' => $stay->id, 'requestable_type' => GuestHouseRequest::class,
        ]);
        $caretaker = ProtocolCaretakerMaster::create(['name' => 'Test caretaker', 'mobile' => '9876543210', 'guest_house_id' => 900001]);

        $offered = $this->actingAs($staff)->get(route('protocol.approval.review', $request))->assertOk()->viewData('caretakers');
        $this->assertTrue($offered->contains('id', $caretaker->id));

        foreach ([900001, 900002] as $guestHouse) {
            $rule = ['caretaker_id' => AssignProtocolRequest::guestHouseRules($guestHouse)['caretaker_id']];
            $this->assertTrue(Validator::make(['caretaker_id' => $caretaker->id], $rule)->passes());
        }
    }

    public function test_the_vehicle_sms_leads_with_the_number_and_is_sent_only_when_the_assignment_changes(): void
    {
        $staff = $this->withOnly($this->employeeLogin(), ['protocol.protocol_requests'], [config('protocol.roles.protocol_staff')]);
        $request = $this->vehicleRequest($staff);
        $sent = [];
        $this->partialMock(GupshupSmsService::class, function ($mock) use (&$sent) {
            $mock->shouldReceive('sendTemplate')->andReturnUsing(function (string $template, string $to, array $values) use (&$sent) {
                $sent[] = $values['Vehicle'];

                return true;
            });
        });
        $details = ['vehicle_no' => 'UK07AB1234', 'vehicle_name' => str_repeat('Long name ', 6), 'driver_name' => 'Driver', 'driver_number' => '9876543210'];
        $save = fn (array $data) => $this->actingAs($staff)->post(route('protocol.approval.assign', $request), $data)->assertRedirect()->assertSessionHasNoErrors();

        $save($details);
        $perSave = count($sent);
        $this->assertGreaterThan(0, $perSave);
        $this->assertStringStartsWith('UK07AB1234', $sent[0]);

        $save($details);
        $this->assertCount($perSave, $sent);

        $save(['driver_name' => 'Another driver'] + $details);
        $this->assertCount($perSave * 2, $sent);
    }

    public function test_protocol_messages_wait_five_seconds_for_the_gateway_and_others_keep_thirty(): void
    {
        config(['gupshup.driver' => 'gupshup', 'gupshup.userid' => 'x', 'gupshup.password' => 'x']);
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response('success | 919876543210 | 1');
        });

        $sms = new GupshupSmsService;
        foreach (['protocol_request_rejected', 'registration_otp'] as $template) {
            $this->assertTrue($sms->sendTemplate($template, '9876543210', []));
        }

        $this->assertSame([5, 30], $timeouts);
    }

    public function test_the_vehicle_types_button_needs_its_own_permission(): void
    {
        $user = $this->withOnly($this->employeeLogin(), ['protocol.vehicle_master']);
        $link = 'href="'.route('protocol.vehicle-types.index').'"';
        $this->actingAs($user)->get(route('protocol.vehicle-master.index'))->assertOk()->assertDontSee($link, false);

        $user = $this->withOnly($user, ['protocol.vehicle_master', 'protocol.vehicle_types']);
        $this->actingAs($user)->get(route('protocol.vehicle-master.index'))->assertOk()->assertSee($link, false);
    }
}
