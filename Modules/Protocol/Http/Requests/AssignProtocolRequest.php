<?php

namespace Modules\Protocol\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolRequest as ProtocolRequestEntity;

class AssignProtocolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $protocolRequest = $this->route('protocolRequest');

        return $this->user()?->hasRole(config('protocol.roles.protocol_staff')) === true
            && $protocolRequest instanceof ProtocolRequestEntity
            && $protocolRequest->status === ProtocolRequestEntity::STATUS_APPROVED
            && in_array($protocolRequest->request_type, ['vehicle', 'guesthouse'], true);
    }

    public function rules(): array
    {
        $protocolRequest = $this->route('protocolRequest');

        if ($protocolRequest->request_type === 'vehicle') {
            return [
                'vehicle_no' => ['required', 'string', 'max:100'],
                'vehicle_name' => ['nullable', 'string', 'max:150'],
                'driver_name' => ['required', 'string', 'max:150'],
                'driver_number' => ['nullable', 'string', 'max:30'],
            ];
        }

        return self::guestHouseRules($this->input('assigned_guest_house'), $protocolRequest);
    }

    /**
     * Guest house = active building_master row; each room = an active
     * building_floor_room_mapping row of type "Room" in that building that is
     * not already booked by another request for overlapping dates.
     * Shared with ReviewProtocolRequest (direct approve-and-assign).
     */
    public static function guestHouseRules(mixed $guestHouseId, ?ProtocolRequestEntity $protocolRequest = null): array
    {
        $guestHouseRequest = $protocolRequest?->requestable;
        $bookedRoomIds = $guestHouseRequest instanceof GuestHouseRequest
            ? $guestHouseRequest->bookedRoomIds()
            : [];
        // A caretaker already on the request stays valid after being deleted from the master
        $currentCaretakerId = $guestHouseRequest instanceof GuestHouseRequest ? $guestHouseRequest->caretaker_id : null;

        return [
            'assigned_guest_house' => [
                'required',
                'integer',
                Rule::exists('building_master', 'pk')->where('active_inactive', 1),
            ],
            'assigned_room_ids' => ['required', 'array', 'min:1'],
            'assigned_room_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('building_floor_room_mapping', 'pk')
                    ->where('building_master_pk', is_numeric($guestHouseId) ? (int) $guestHouseId : 0)
                    ->where('room_type', 'Room')
                    ->where('active_inactive', 1),
                Rule::notIn($bookedRoomIds),
            ],
            'caretaker_id' => [
                'nullable',
                'integer',
                Rule::exists('protocol_caretaker_masters', 'id')->where(fn ($q) => $q->where(fn ($q) => $q
                    ->whereNull('deleted_at')
                    ->when($currentCaretakerId, fn ($q) => $q->orWhere('id', $currentCaretakerId)))),
            ],
        ];
    }

    public static function guestHouseMessages(): array
    {
        return [
            'assigned_guest_house.required' => 'Please select a guest house.',
            'assigned_guest_house.exists' => 'Please select an active guest house from the list.',
            'assigned_room_ids.required' => 'Select at least one room for this guest house assignment.',
            'assigned_room_ids.min' => 'Select at least one room for this guest house assignment.',
            'assigned_room_ids.*.exists' => 'Each selected room must be an active room of the selected guest house.',
            'assigned_room_ids.*.not_in' => 'A selected room is already booked for the requested dates. Please choose another room.',
            'caretaker_id.exists' => 'Please select an available caretaker.',
        ];
    }

    public function messages(): array
    {
        return self::guestHouseMessages();
    }
}
