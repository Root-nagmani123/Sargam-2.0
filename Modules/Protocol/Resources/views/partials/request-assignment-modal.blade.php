@php
  $selectedRoomIds = (array) old(
      'assigned_room_ids',
      $protocolRequest->requestable?->assignedRooms?->pluck('pk')->all() ?? []
  );
  $roomAssignmentErrors = collect($errors->getBag('default')->getMessages())
      ->filter(fn ($messages, $key) => $key === 'assigned_room_ids' || str_starts_with($key, 'assigned_room_ids.'));
@endphp
<div class="modal fade" id="resourceAssignmentModal" tabindex="-1" aria-labelledby="resourceAssignmentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content protocol-modal">
      <form method="POST" action="{{ $action }}">
        @csrf
        @if ($directApproval ?? false)
          <input type="hidden" name="decision" value="approve">
          <input type="hidden" name="remarks" id="directApprovalRemarks" value="{{ old('remarks') }}">
        @endif

        <div class="modal-header">
          <h5 class="modal-title" id="resourceAssignmentModalLabel">
            @if ($directApproval ?? false)
              {{ $protocolRequest->request_type === 'vehicle' ? 'Approve and Assign Vehicle and Driver' : 'Approve and Assign Guest House' }}
            @else
              {{ $protocolRequest->request_type === 'vehicle' ? 'Assign Vehicle and Driver' : 'Assign Guest House' }}
            @endif
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <p class="text-muted small">
            {{ ($directApproval ?? false) ? 'Provide the assignment details to approve this request.' : 'Save the assignment details for this approved request.' }}
          </p>
          <div class="row g-3">
            @if ($protocolRequest->request_type === 'vehicle')
              @php($driver = $protocolRequest->vehicleDriver)
              <div class="col-md-6">
                <label class="form-label" for="assignmentVehicleNo">Vehicle Number <span class="required-star">*</span></label>
                <input type="text" name="vehicle_no" id="assignmentVehicleNo" maxlength="100" required
                  value="{{ old('vehicle_no', $driver?->vehicle_no) }}" class="form-control @error('vehicle_no') is-invalid @enderror">
                @error('vehicle_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
              <div class="col-md-6">
                <label class="form-label" for="assignmentVehicleName">Vehicle Name <span class="required-star">*</span></label>
                <input type="text" name="vehicle_name" id="assignmentVehicleName" maxlength="150" required
                  value="{{ old('vehicle_name', $driver?->vehicle_name) }}" class="form-control @error('vehicle_name') is-invalid @enderror">
                @error('vehicle_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
              <div class="col-md-6">
                <label class="form-label" for="assignmentDriverName">Driver Name <span class="required-star">*</span></label>
                <input type="text" name="driver_name" id="assignmentDriverName" maxlength="150" required
                  value="{{ old('driver_name', $driver?->driver_name) }}" class="form-control @error('driver_name') is-invalid @enderror">
                @error('driver_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
              <div class="col-md-6">
                <label class="form-label" for="assignmentDriverNumber">Driver Number <span class="required-star">*</span></label>
                <input type="tel" name="driver_number" id="assignmentDriverNumber" maxlength="30" required
                  value="{{ old('driver_number', $driver?->driver_number) }}" class="form-control @error('driver_number') is-invalid @enderror">
                @error('driver_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
            @else
              <div class="col-12">
                <label class="form-label" for="assignedGuestHouse">Guest House <span class="required-star">*</span></label>
                <select name="assigned_guest_house" id="assignedGuestHouse" class="form-select @error('assigned_guest_house') is-invalid @enderror"
                  data-searchable="true" data-placeholder="Select guest house" required>
                  <option value="">-- select --</option>
                  @foreach ($GuestHouse as $key => $value)
                    <option value="{{ $key }}" @selected(old('assigned_guest_house', $protocolRequest->requestable?->assigned_guest_house) == $key)>{{ $value }}</option>
                  @endforeach
                </select>
                @error('assigned_guest_house')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
              <div class="col-12">
                <label class="form-label" for="assignedCaretaker">Caretaker <span class="text-muted">(optional)</span></label>
                <select name="caretaker_id" id="assignedCaretaker" class="form-select @error('caretaker_id') is-invalid @enderror"
                  data-searchable="true" data-placeholder="Select a caretaker">
                  <option value="">-- no caretaker --</option>
                  @foreach ($caretakers as $caretaker)
                    <option value="{{ $caretaker->id }}" @selected(old('caretaker_id', $protocolRequest->requestable?->caretaker_id) == $caretaker->id)>
                      {{ $caretaker->name }} — {{ $caretaker->mobile }}
                    </option>
                  @endforeach
                </select>
                @error('caretaker_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
              <div class="col-12">
                <label class="form-label" for="assignedGuestHouseRooms">Room Numbers <span class="required-star">*</span></label>
                <select name="assigned_room_ids[]" id="assignedGuestHouseRooms" class="form-select @if ($roomAssignmentErrors->isNotEmpty()) is-invalid @endif"
                  multiple data-searchable="true" data-placeholder="Select one or more rooms"
                  data-rooms-url="{{ route('protocol.requests.guest-house-rooms', ['guestHouse' => '__GUEST_HOUSE_ID__', 'protocol_request' => $protocolRequest->getKey()]) }}"
                  @disabled(! old('assigned_guest_house', $protocolRequest->requestable?->assigned_guest_house))>
                  @foreach ($protocolRequest->requestable?->assignedRooms ?? collect() as $assignedRoom)
                    <option value="{{ $assignedRoom->pk }}" selected>{{ \Modules\Protocol\Entities\GuestHouseRequest::roomLabel($assignedRoom) }}</option>
                  @endforeach
                </select>
                @if ($roomAssignmentErrors->isNotEmpty())
                  <div class="invalid-feedback d-block">{{ $roomAssignmentErrors->first()[0] }}</div>
                @endif
                <div id="assignedGuestHouseRoomsStatus" class="form-text" role="status">
                  Select a guest house to load its available room numbers.
                </div>
              </div>
            @endif
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn pr-btn-cancel" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-green">
            <i class="bi bi-check-lg me-1" aria-hidden="true"></i>{{ ($directApproval ?? false) ? 'Approve Request and Save Assignment' : 'Save Assignment' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

@if ($errors->has('vehicle_no') || $errors->has('vehicle_name') || $errors->has('driver_name') || $errors->has('driver_number') || $errors->has('assigned_guest_house') || $errors->has('caretaker_id'))
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      bootstrap.Modal.getOrCreateInstance(document.getElementById('resourceAssignmentModal')).show();
    });
  </script>
@elseif ($roomAssignmentErrors->isNotEmpty())
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      bootstrap.Modal.getOrCreateInstance(document.getElementById('resourceAssignmentModal')).show();
    });
  </script>
@endif

@if ($protocolRequest->request_type === 'guesthouse')
  @push('scripts')
    <script>
      $(function () {
        var guestHouseSelect = document.getElementById('assignedGuestHouse');
        var roomSelect = document.getElementById('assignedGuestHouseRooms');
        var status = document.getElementById('assignedGuestHouseRoomsStatus');
        var initialRoomIds = @json(array_map('strval', $selectedRoomIds));
        var roomUrlTemplate = roomSelect.getAttribute('data-rooms-url');
        var latestRoomRequest = 0;

        function setRoomOptions(rooms, selectedRoomIds) {
          roomSelect.innerHTML = '';
          rooms.forEach(function (room) {
            var option = document.createElement('option');
            option.value = String(room.id);
            option.textContent = room.label || room.room_no;
            option.selected = selectedRoomIds.indexOf(String(room.id)) !== -1;
            roomSelect.appendChild(option);
          });
          $(roomSelect).trigger('change');
        }

        function loadRooms(selectedRoomIds) {
          var guestHouseId = guestHouseSelect.value;
          var requestId = ++latestRoomRequest;
          roomSelect.innerHTML = '';
          roomSelect.disabled = !guestHouseId;
          $(roomSelect).trigger('change');
          if (!guestHouseId) {
            status.textContent = 'Select a guest house to load its available room numbers.';
            return;
          }

          status.textContent = 'Loading room numbers…';
          var url = roomUrlTemplate.replace('__GUEST_HOUSE_ID__', encodeURIComponent(guestHouseId));
          fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (response) {
              if (!response.ok) throw new Error('Unable to load guest house rooms.');
              return response.json();
            })
            .then(function (data) {
              // Ignore a slower response for a guest house that is no longer selected
              if (requestId !== latestRoomRequest) return;
              setRoomOptions(data.rooms || [], selectedRoomIds);
              roomSelect.disabled = false;
              status.textContent = data.rooms && data.rooms.length
                ? 'Select one or more room numbers.'
                : 'No rooms of this guest house are free for the requested dates.';
              $(roomSelect).trigger('change');
            })
            .catch(function () {
              status.textContent = 'Unable to load room numbers. Please try again.';
            });
        }

        // Bind through jQuery: the dropdown is a Select2 widget, and Select2
        // fires a jQuery "change" that native addEventListener never receives,
        // which left the previous guest house's rooms in the list.
        $(guestHouseSelect).on('change', function () {
          loadRooms([]);
        });

        if (guestHouseSelect.value) {
          loadRooms(initialRoomIds);
        }
      });
    </script>
  @endpush
@endif
