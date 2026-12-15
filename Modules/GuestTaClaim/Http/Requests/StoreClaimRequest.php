<?php

namespace Modules\GuestTaClaim\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\GuestTaClaim\Enums\Permission;
use Modules\GuestTaClaim\Services\PermissionService;

class StoreClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $att = config('guest-ta-claim.attachments');
        $manual = $this->boolean('manual_claim');
        $canUpdateBankDetails = app(PermissionService::class)->has($this->user(), Permission::Forward);
        $bankDetailRule = $manual && $this->isMethod('post') && $canUpdateBankDetails ? 'required' : 'nullable';

        return array_merge([
            'manual_claim' => ['nullable', 'boolean'],
            'course_id' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:64'],
            'faculty_id' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:64'],
            'period_from' => [$this->isMethod('post') || $manual ? 'required' : 'sometimes', 'date'],
            'period_to' => [$this->isMethod('post') || $manual ? 'required' : 'sometimes', 'date', 'after_or_equal:period_from'],
            'manual_course_id' => [$manual ? 'required' : 'nullable', 'string', 'max:64'],
            'manual_faculty_name' => [$manual ? 'required' : 'nullable', 'string', 'max:255'],
            'manual_faculty_designation' => ['nullable', 'string', 'max:255'],
            'manual_faculty_organisation' => ['nullable', 'string', 'max:255'],
            'manual_faculty_city' => ['nullable', 'string', 'max:120'],
            'manual_faculty_email' => ['nullable', 'email', 'max:254'],
            'manual_faculty_phone' => [$manual ? 'required' : 'nullable', 'regex:/^[6-9][0-9]{9}$/'],
            'manual_speaker_key' => [$manual && $this->isMethod('post') ? 'required' : 'nullable', 'string', 'max:48'],
            'manual_speaker_mode' => [$manual && $this->isMethod('post') ? 'required' : 'nullable', Rule::in(['phone', 'existing', 'new_entry'])],
            'faculty_category' => ['required', Rule::in(array_keys(config('guest-ta-claim.honorarium_rates')))],
            'faculty_category_other' => ['nullable', 'required_if:faculty_category,Other', 'string', 'max:64'],
            'honorarium_rate' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'faculty_official_address' => ['nullable', 'string', 'max:2000'],
            'basic_pay' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'bank_name' => [$bankDetailRule, 'string', 'max:200'],
            'account_no' => [$bankDetailRule, 'string', 'max:100'],
            'ifsc_code' => [$bankDetailRule, 'string', 'max:20'],
            'pan_no' => ['nullable', 'string', 'max:20'],
            'travelling_allowances' => ['nullable', 'array', 'max:30'],
            'travelling_allowances.*' => ['array'],
            'travelling_allowances.*.departure_at' => ['nullable', 'date'],
            'travelling_allowances.*.departure_from' => ['nullable', 'string', 'max:200'],
            'travelling_allowances.*.arrival_at' => ['nullable', 'date'],
            'travelling_allowances.*.arrival_to' => ['nullable', 'string', 'max:200'],
            'travelling_allowances.*.travel_mode' => ['nullable', Rule::in(array_merge(config('guest-ta-claim.travel_modes'), ['Other']))],
            'travelling_allowances.*.distance_km' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'travelling_allowances.*.price_per_km' => ['nullable', 'decimal:0,2', 'min:0', 'max:1000000'],
            'travelling_allowances.*.fare_paid' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'travelling_allowances.*.fare_admissible' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'travelling_allowances.*.accommodation' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'da_journey_days' => ['nullable', 'integer', 'min:0', 'max:'.config('guest-ta-claim.max_da_days', 30)],
            'da_stay_days' => ['nullable', 'integer', 'min:0', 'max:'.config('guest-ta-claim.max_da_days', 30)],
            'da_rate' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'da_percentage' => ['nullable', Rule::in([70, 100])],
            'da_rate_basis' => ['nullable', Rule::in(['old', 'revised'])],
            'admissible_journey_numbers' => ['nullable', 'string', 'max:500'],
            'higher_class_journey_numbers' => ['nullable', 'string', 'max:500'],
            'higher_class_reimbursement_basis' => ['nullable', Rule::in(['admissible_rate', 'actual_fare_public_interest'])],
            'sessions_confirmed' => ['required', 'accepted'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:'.implode(',', $att['mimes']), 'max:'.$att['max_kb']],
            'action' => ['required', 'in:draft,forward'],
        ], SessionRules::rules());
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            SessionRules::after($v, (array) $this->input('sessions', []));
            $taken = collect((array) $this->input('sessions', []))->where('status', 'taken')->count();
            if ($taken === 0) {
                $v->errors()->add('sessions', 'Mark at least one session as taken.');
            }

            foreach ((array) $this->input('travelling_allowances', []) as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                if (! collect((array) $row)->contains(fn ($value) => $value !== null && $value !== '' && $value !== '0')) {
                    continue;
                }

                foreach (['departure_at', 'departure_from', 'arrival_at', 'arrival_to', 'travel_mode'] as $field) {
                    if (empty($row[$field])) {
                        $v->errors()->add("travelling_allowances.$index.$field", 'Complete the departure and arrival details for each journey.');
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'sessions_confirmed.accepted' => 'Confirm the session details before saving or forwarding the claim.',
            'manual_faculty_phone.regex' => 'Enter a valid 10-digit mobile number starting with 6, 7, 8, or 9.',
        ];
    }
}
