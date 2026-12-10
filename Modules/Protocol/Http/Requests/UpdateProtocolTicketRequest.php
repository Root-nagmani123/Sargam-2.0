<?php

namespace Modules\Protocol\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\TicketRequest;

class UpdateProtocolTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        $protocolRequest = $this->route('protocolRequest');

        return $this->user()?->hasRole(config('protocol.roles.protocol_staff')) === true
            && $protocolRequest instanceof ProtocolRequest
            && $protocolRequest->request_type === 'ticket'
            && $protocolRequest->requestable instanceof TicketRequest;
    }

    public function rules(): array
    {
        return [
            'journeys' => ['required', 'array', 'min:1'],
            'journeys.*.id' => ['required', 'integer', 'distinct'],
            'journeys.*.origin' => ['required', 'string', 'max:150'],
            'journeys.*.destination' => ['required', 'string', 'max:150'],
            'journeys.*.ticket_type' => ['required', 'in:Air,Rail,Bus'],
            'journeys.*.class' => ['nullable', 'string', 'max:100'],
            'journeys.*.date_of_journey' => ['required', 'date'],
            'journeys.*.train_flight_bus_name' => ['required', 'string', 'max:150'],
            'journeys.*.train_flight_bus_no' => ['required', 'string', 'max:100'],
            'journeys.*.quota' => ['nullable', Rule::in(['General', 'Tatkal'])],
            'journeys.*.book_if_waiting' => ['nullable', 'boolean'],
            'journeys.*.meal_type' => ['nullable', Rule::in(array_keys(TicketRequest::mealTypes()))],
            'journeys.*.payment_will_be_done_by' => ['nullable', 'in:Myself,Academy,Guest,Other'],
            'journeys.*.payment_will_be_done_by_other' => ['nullable', 'string', 'max:93'],
            'journeys.*.remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $protocolRequest = $this->route('protocolRequest');
            $rows = $this->input('journeys', []);

            if (! $protocolRequest instanceof ProtocolRequest || ! is_array($rows)) {
                return;
            }

            $submittedIds = [];
            foreach ($rows as $index => $row) {
                if (is_array($row) && isset($row['id']) && is_numeric($row['id'])) {
                    $submittedIds[] = (int) $row['id'];
                }

                if (
                    is_array($row)
                    && ($row['payment_will_be_done_by'] ?? null) === 'Other'
                    && (! is_string($row['payment_will_be_done_by_other'] ?? null)
                        || trim($row['payment_will_be_done_by_other']) === '')
                ) {
                    $validator->errors()->add(
                            "journeys.{$index}.payment_will_be_done_by_other",
                        'Please specify who will pay when Other is selected.'
                    );
                }
            }

            $existingIds = $protocolRequest->requestable->journeys()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            sort($submittedIds);
            sort($existingIds);

            if ($submittedIds !== $existingIds) {
                $validator->errors()->add(
                    'journeys',
                    'Ticket journey rows changed. Reload the page and try again.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'journeys.required' => 'At least one ticket journey is required.',
            'journeys.min' => 'At least one ticket journey is required.',
            'journeys.*.id.distinct' => 'Each ticket journey must be listed only once.',
            'journeys.*.origin.required' => 'Origin is required for every ticket journey.',
            'journeys.*.destination.required' => 'Destination is required for every ticket journey.',
            'journeys.*.ticket_type.required' => 'Ticket type is required for every ticket journey.',
            'journeys.*.date_of_journey.required' => 'Date of journey is required for every ticket journey.',
            'journeys.*.train_flight_bus_name.required' => 'Train/flight/bus name is required for every ticket journey.',
            'journeys.*.train_flight_bus_no.required' => 'Train/flight/bus number is required for every ticket journey.',
            'journeys.*.quota.in' => 'Please select a valid quota.',
            'journeys.*.meal_type.in' => 'Please select a valid meal option.',
            'journeys.*.payment_will_be_done_by.in' => 'Please select a valid payment option.',
            'journeys.*.payment_will_be_done_by_other.max' => 'Other payer cannot exceed 93 characters.',
        ];
    }
}
