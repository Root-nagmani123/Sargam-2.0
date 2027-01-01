<?php

namespace Modules\Protocol\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Protocol\Authorization\ProtocolRequestAccess;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Services\ProtocolDirectory;

class ReviewProtocolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $protocolRequest = $this->route('protocolRequest');

        return $protocolRequest instanceof ProtocolRequest
            && ProtocolRequestAccess::canDecide($this->user(), $protocolRequest);
    }

    public function rules(): array
    {
        $rules = [
            'decision' => ['required', 'in:approve,reject,recommend'],
            // Only someone on the review screen's approver list: they alone can act on a recommended request
            'recommended_to_id' => ['required_if:decision,recommend', 'nullable', 'integer', Rule::in(app(ProtocolDirectory::class)->approverLoginPks())],
            'remarks' => ['required_if:decision,reject', 'nullable', 'string', 'max:1000'],
        ];

        $protocolRequest = $this->route('protocolRequest');
        $directResourceApproval = $this->input('decision') === 'approve'
            && $protocolRequest instanceof ProtocolRequest
            && $protocolRequest->status === ProtocolRequest::STATUS_PENDING
            && $this->user()?->hasRole(config('protocol.roles.protocol_staff'))
            && in_array($protocolRequest->request_type, ['vehicle', 'guesthouse'], true);

        if ($directResourceApproval && $protocolRequest->request_type === 'vehicle') {
            return $rules + [
                'vehicle_no' => ['required', 'string', 'max:100'],
                'vehicle_name' => ['nullable', 'string', 'max:150'],
                'driver_name' => ['required', 'string', 'max:150'],
                'driver_number' => ['nullable', 'string', 'max:30'],
            ];
        }

        if ($directResourceApproval) {
            return $rules + AssignProtocolRequest::guestHouseRules($this->input('assigned_guest_house'), $protocolRequest);
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'recommended_to_id.required_if' => 'Please select who this request should be recommended to.',
            'recommended_to_id.in' => 'Please select a Protocol Approver from the list.',
            'remarks.required_if' => 'Remarks are required when rejecting a request.',
            'remarks.max' => 'Remarks cannot exceed 1000 characters.',
            'vehicle_no.required' => 'Please enter the vehicle number before approving this request.',
            'driver_name.required' => 'Please enter the driver name before approving this request.',
            'assigned_guest_house.required' => 'Please select a guest house before approving this request.',
        ] + AssignProtocolRequest::guestHouseMessages();
    }
}
