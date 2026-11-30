<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Modules\Protocol\Entities\VehicleLeg;
use Modules\Protocol\Http\Requests\StoreCombinedRequest;
use Tests\TestCase;

class ProtocolVehiclePointTest extends TestCase
{
    public function test_standard_and_custom_points_have_their_expected_labels(): void
    {
        $leg = (new VehicleLeg())->forceFill([
            'pickup_type' => 'location',
            'pickup_value' => 'Airport',
            'drop_type' => 'location',
            'drop_value' => 'North Gate',
        ]);

        $this->assertSame('Airport', $leg->pickupLabel());
        $this->assertSame('North Gate', $leg->dropLabel());
    }

    public function test_custom_point_requires_a_location_and_accepts_entered_text(): void
    {
        $data = [
            'types' => ['vehicle'],
            'purpose' => 'Official',
            'escort_required' => 'no',
            'guests' => [[
                'salutation' => 'Mr',
                'guest_name' => 'Test Guest',
                'sex' => 'Male',
                'mobile_no' => '9876543210',
            ]],
            'vehicle' => [
                'vehicle_type' => '1',
                'legs' => [[
                    'date_time_from' => now()->toDateString(),
                    'pickup_type' => 'Other',
                    'pickup_value' => '',
                    'drop_type' => 'ISBT',
                ]],
            ],
        ];

        $request = StoreCombinedRequest::create('/protocol', 'POST', $data);
        $request->setContainer($this->app);
        $validator = Validator::make($data, $request->rules(), $request->messages());
        $request->withValidator($validator);

        $this->assertFalse($validator->passes());
        $this->assertTrue($validator->errors()->has('vehicle.legs.0.pickup_value'));

        $data['vehicle']['legs'][0]['pickup_value'] = 'North Gate';
        $request = StoreCombinedRequest::create('/protocol', 'POST', $data);
        $request->setContainer($this->app);
        $validator = Validator::make($data, $request->rules(), $request->messages());
        $request->withValidator($validator);

        $this->assertTrue($validator->passes(), $validator->errors()->toJson());
    }
}
