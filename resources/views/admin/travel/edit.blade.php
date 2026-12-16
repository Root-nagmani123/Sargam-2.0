@extends('admin.layouts.master')
@section('title', 'Edit Travel Plan — '.($displayName ?? $userId).(!empty($otCode) ? ' ('.$otCode.')' : ''))

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Travel Plan" :items="[
        ['label' => 'Travel Plans', 'url' => route('admin.travel.index')],
        ['label' => ($displayName ?? $userId).(!empty($otCode) ? ' ('.$otCode.')' : ''), 'url' => route('admin.travel.show', $userId)],
        ['label' => 'Edit Travel Plan', 'url' => null],
    ]" />

    @if(session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.travel.update', $userId) }}">
        @csrf
        @method('PUT')

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Arrival</h2>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="joiningDateSelect" class="ds-form-label">Arrival date <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="joining_date" id="joiningDateSelect" class="form-select ds-control @error('joining_date') is-invalid @enderror" required aria-required="true"
                            @error('joining_date') aria-invalid="true" aria-describedby="joiningDateSelect_error" @enderror>
                        <option value="">-- Select arrival date --</option>
                        @foreach($availableDates as $date)
                            <option value="{{ $date }}" {{ old('joining_date', $plan->joining_date?->format('Y-m-d')) === $date ? 'selected' : '' }}>
                                {{ \Carbon\Carbon::parse($date)->format('d M Y') }}
                            </option>
                        @endforeach
                    </select>
                    @error('joining_date')<div id="joiningDateSelect_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="arrivalSlotSelect" class="ds-form-label">Activity slot <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="fc_travel_arrival_slot_id" id="arrivalSlotSelect" class="form-select ds-control @error('fc_travel_arrival_slot_id') is-invalid @enderror" required aria-required="true"
                            @error('fc_travel_arrival_slot_id') aria-invalid="true" aria-describedby="arrivalSlotSelect_error" @enderror>
                        <option value="">-- Select slot --</option>
                        @foreach($slots as $s)
                            @php
                                $sel = (string) old('fc_travel_arrival_slot_id', $plan->fc_travel_arrival_slot_id) === (string) $s->id;
                                $noRoom = ! $s->hasRoomForUser($userId) && ! $sel;
                                $cap = $s->max_capacity;
                                $other = $s->countOtherBookings($userId);
                                $left = $cap ? max(0, (int) $cap - $other) : null;
                            @endphp
                            @if($noRoom)
                                @continue
                            @endif
                            <option value="{{ $s->id }}" data-slot-date="{{ $s->slot_date?->format('Y-m-d') }}" {{ $sel ? 'selected' : '' }}>
                                {{ $s->slot_label }}
                                @if($s->time_start && $s->time_end)
                                    ({{ \Illuminate\Support\Str::substr($s->time_start, 0, 5) }}–{{ \Illuminate\Support\Str::substr($s->time_end, 0, 5) }})
                                @endif
                                @if($left !== null) — {{ $left }} left @endif
                            </option>
                        @endforeach
                    </select>
                    @error('fc_travel_arrival_slot_id')<div id="arrivalSlotSelect_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="travelArrivalTime" class="ds-form-label">Arrival time at Dehradun Airport/Railway Station <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="arrival_time_dehradun" id="travelArrivalTime" class="form-control ds-control @error('arrival_time_dehradun') is-invalid @enderror" maxlength="120" required aria-required="true"
                           value="{{ old('arrival_time_dehradun', $plan->arrival_time_dehradun) }}"
                           @error('arrival_time_dehradun') aria-invalid="true" aria-describedby="travelArrivalTime_error" @enderror>
                    @error('arrival_time_dehradun')<div id="travelArrivalTime_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    @php
                        $requireValue = old('require_academy_vehicle');
                        if ($requireValue === null) {
                            $requireValue = \App\Models\FC\StudentTravelPlanMaster::interpretRequiresAcademyVehicle($plan->getRawOriginal('require_academy_vehicle')) ? '1' : '0';
                        }
                    @endphp
                    <fieldset @error('require_academy_vehicle') aria-describedby="reqVeh_error" @enderror>
                        <legend class="ds-form-label">Whether Require Academy Vehicle From Dehradun Airport/Railway Station to Academy <span class="ds-req" aria-hidden="true">*</span></legend>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input @error('require_academy_vehicle') is-invalid @enderror" type="radio" name="require_academy_vehicle" id="reqVehYes" value="1" required aria-required="true"
                                    {{ (string) $requireValue === '1' ? 'checked' : '' }}>
                                <label class="form-check-label" for="reqVehYes">Yes</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input @error('require_academy_vehicle') is-invalid @enderror" type="radio" name="require_academy_vehicle" id="reqVehNo" value="0" required aria-required="true"
                                    {{ (string) $requireValue === '0' ? 'checked' : '' }}>
                                <label class="form-check-label" for="reqVehNo">No</label>
                            </div>
                        </div>
                    </fieldset>
                    @error('require_academy_vehicle')<div id="reqVeh_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Journey</h2>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="travelModeOfJourney" class="ds-form-label">Mode of journey <span class="ds-req" aria-hidden="true">*</span></label>
                    {{-- Options come from mctp_travel_mode_masters (active rows),
                         plus this plan's own saved value if it predates the list. --}}
                    <select name="mode_of_journey" id="travelModeOfJourney" class="form-select ds-control @error('mode_of_journey') is-invalid @enderror" required aria-required="true"
                            @error('mode_of_journey') aria-invalid="true" aria-describedby="travelModeOfJourney_error" @enderror>
                        <option value="">-- Select --</option>
                        @foreach(($travelModes ?? []) as $m)
                            <option value="{{ $m }}" {{ old('mode_of_journey', $plan->mode_of_journey) === $m ? 'selected' : '' }}>{{ $m }}</option>
                        @endforeach
                    </select>
                    @error('mode_of_journey')<div id="travelModeOfJourney_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-6">
                    <label for="travelVehicleNo" class="ds-form-label">Flight No / Train No / Vehicle No <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="journey_vehicle_no" id="travelVehicleNo" class="form-control ds-control @error('journey_vehicle_no') is-invalid @enderror" maxlength="200" required aria-required="true"
                           value="{{ old('journey_vehicle_no', $plan->journey_vehicle_no) }}"
                           @error('journey_vehicle_no') aria-invalid="true" aria-describedby="travelVehicleNo_error" @enderror>
                    @error('journey_vehicle_no')<div id="travelVehicleNo_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <label for="travelRemarks" class="ds-form-label">Remarks (optional)</label>
                    <textarea name="special_requirements" id="travelRemarks" class="form-control ds-control @error('special_requirements') is-invalid @enderror" rows="2" maxlength="1000"
                              @error('special_requirements') aria-invalid="true" aria-describedby="travelRemarks_error" @enderror>{{ old('special_requirements', $plan->special_requirements) }}</textarea>
                    @error('special_requirements')<div id="travelRemarks_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.travel.show', $userId) }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save Changes</button>
        </div>
    </form>
</div>

<script>
    (function () {
        const dateSelect = document.getElementById('joiningDateSelect');
        const slotSelect = document.getElementById('arrivalSlotSelect');
        if (!dateSelect || !slotSelect) return;

        function filterSlotsByDate() {
            const selectedDate = dateSelect.value;
            const currentSlot = slotSelect.value;
            let hasVisible = false;

            Array.from(slotSelect.options).forEach((opt, idx) => {
                if (idx === 0) {
                    opt.hidden = false;
                    return;
                }

                const slotDate = opt.getAttribute('data-slot-date') || '';
                const isForSelectedDate = selectedDate && slotDate === selectedDate;
                opt.hidden = !isForSelectedDate;
                if (!isForSelectedDate && opt.selected) {
                    opt.selected = false;
                }
                if (isForSelectedDate) {
                    hasVisible = true;
                }
            });

            const hasCurrent = Array.from(slotSelect.options).some((opt) => !opt.hidden && opt.value === currentSlot);
            if (!hasCurrent) {
                slotSelect.value = '';
            }

            slotSelect.disabled = !selectedDate || !hasVisible;
            slotSelect.options[0].text = selectedDate && !hasVisible
                ? '-- No slot available for this date --'
                : '-- Select slot --';
        }

        dateSelect.addEventListener('change', filterSlotsByDate);
        filterSlotsByDate();
    })();
</script>
@endsection
