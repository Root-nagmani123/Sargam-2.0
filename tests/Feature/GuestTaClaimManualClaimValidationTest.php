<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Modules\GuestTaClaim\Http\Requests\StoreClaimRequest;
use Tests\TestCase;

class GuestTaClaimManualClaimValidationTest extends TestCase
{
    public function test_manual_claim_can_be_submitted_without_any_da_values(): void
    {
        $request = StoreClaimRequest::create('/', 'POST', $this->manualClaimData());
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        $this->assertFalse($validator->fails(), $validator->errors()->toJson());
    }

    public function test_manual_claim_requires_a_ten_digit_phone_number(): void
    {
        $data = $this->manualClaimData();
        $data['manual_faculty_phone'] = '1234567890';

        $request = StoreClaimRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('manual_faculty_phone', $validator->errors()->toArray());
    }

    public function test_manual_claim_can_omit_email_and_pan_number(): void
    {
        $data = $this->manualClaimData();
        unset($data['manual_faculty_email'], $data['pan_no']);

        $request = StoreClaimRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        $this->assertFalse($validator->fails(), $validator->errors()->toJson());
    }

    public function test_manual_claim_edit_does_not_require_new_speaker_lookup_fields(): void
    {
        $data = $this->manualClaimData();
        unset(
            $data['manual_speaker_key'],
            $data['manual_speaker_mode'],
            $data['bank_name'],
            $data['account_no'],
            $data['ifsc_code'],
            $data['pan_no'],
        );

        $request = StoreClaimRequest::create('/', 'PUT', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        $this->assertFalse($validator->fails(), $validator->errors()->toJson());
    }

    public function test_timetable_claim_can_be_submitted_without_any_da_values(): void
    {
        $data = $this->manualClaimData();
        foreach ([
            'manual_claim', 'manual_course_id', 'manual_faculty_name', 'manual_faculty_email',
            'manual_faculty_phone', 'manual_speaker_key', 'manual_speaker_mode',
        ] as $field) {
            unset($data[$field]);
        }
        $data['course_id'] = 'course-1';
        $data['faculty_id'] = 'faculty-1';

        $request = StoreClaimRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        $this->assertFalse($validator->fails(), $validator->errors()->toJson());
    }

    public function test_other_faculty_category_requires_a_custom_label(): void
    {
        $data = $this->manualClaimData();
        $data['faculty_category'] = 'Other';

        $request = StoreClaimRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('faculty_category_other', $validator->errors()->toArray());
    }

    public function test_price_per_km_accepts_two_decimal_places(): void
    {
        $data = $this->manualClaimData();
        $data['travelling_allowances'] = [[
            'departure_at' => '2026-12-01 09:00',
            'departure_from' => 'A',
            'arrival_at' => '2026-12-01 10:00',
            'arrival_to' => 'B',
            'travel_mode' => 'Air',
            'distance_km' => '10.5',
            'price_per_km' => '12.50',
        ]];

        $request = StoreClaimRequest::create('/', 'POST', $data);
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        $this->assertFalse($validator->fails(), $validator->errors()->toJson());
    }

    private function manualClaimData(): array
    {
        return [
            'manual_claim' => '1',
            'course_id' => 'manual-new',
            'faculty_id' => 'manual-new',
            'manual_course_id' => 'course-1',
            'manual_faculty_name' => 'Guest Speaker',
            'manual_faculty_email' => 'guest@example.org',
            'manual_faculty_phone' => '9876543210',
            'manual_speaker_key' => '12ab34cd-12ab-34cd-12ab-34cd12ab34cd',
            'manual_speaker_mode' => 'phone',
            'period_from' => '2026-12-01',
            'period_to' => '2026-12-01',
            'faculty_category' => array_key_first(config('guest-ta-claim.honorarium_rates')),
            'honorarium_rate' => 1000,
            'bank_name' => 'Example Bank',
            'account_no' => '1234567890',
            'ifsc_code' => 'EXAM0000001',
            'pan_no' => 'ABCDE1234F',
            'sessions' => [[
                'source_session_id' => '',
                'session_date' => '2026-12-01',
                'start_time' => '10:00',
                'end_time' => '11:00',
                'topic' => 'Training session',
                'venue' => 'Main hall',
                'status' => 'taken',
            ]],
            'sessions_confirmed' => '1',
            'action' => 'draft',
        ];
    }
}
