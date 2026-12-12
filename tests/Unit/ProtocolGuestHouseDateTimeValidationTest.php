<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Modules\Protocol\Http\Requests\StoreCombinedRequest;
use Tests\TestCase;

class ProtocolGuestHouseDateTimeValidationTest extends TestCase
{
    public function test_guest_house_datetime_fields_accept_datetime_local_values(): void
    {
        $start = now()->addDay()->format('Y-m-d') . 'T10:00';
        $end = now()->addDay()->format('Y-m-d') . 'T11:00';

        $this->assertTrue($this->validator($start, $end)->passes());
    }

    public function test_guest_house_end_time_must_follow_start_time_on_the_same_day(): void
    {
        $date = now()->addDay()->format('Y-m-d');
        $validator = $this->validator($date . 'T10:00', $date . 'T09:00');

        $this->assertFalse($validator->passes());
        $this->assertTrue($validator->errors()->has('guest_house.date_to'));
    }

    private function validator(string $dateFrom, string $dateTo)
    {
        $request = new StoreCombinedRequest();
        $request->replace([
            'types' => ['guesthouse'],
            'guest_house' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
        $request->setRouteResolver(static fn () => null);

        $rules = array_intersect_key($request->rules(), array_flip([
            'types',
            'guest_house.date_from',
            'guest_house.date_to',
        ]));

        return Validator::make($request->all(), $rules, $request->messages());
    }
}
