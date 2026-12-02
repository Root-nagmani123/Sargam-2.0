@extends('admin.layouts.master')
@section('title', 'Edit Vehicle Pass Configuration - Security Management')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Vehicle Pass Configuration" />

    <form action="{{ route('admin.security.vehicle_pass_config.update', encrypt($config->pk)) }}" method="POST" id="updateVehiclePassConfigForm">
        @csrf
        @method('PUT')

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Configuration details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="sec_vehicle_type_pk" class="ds-form-label">Vehicle Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="sec_vehicle_type_pk" id="sec_vehicle_type_pk" class="form-select ds-control @error('sec_vehicle_type_pk') is-invalid @enderror"
                        required aria-required="true"
                        aria-describedby="sec_vehicle_type_pk_help @error('sec_vehicle_type_pk')sec_vehicle_type_pk_error @enderror" @error('sec_vehicle_type_pk') aria-invalid="true" @enderror>
                        <option value="">---Select Vehicle Type---</option>
                        @foreach($vehicleTypes as $vt)
                            <option value="{{ $vt->pk }}" {{ (old('sec_vehicle_type_pk', $config->sec_vehicle_type_pk) == $vt->pk) ? 'selected' : '' }}>
                                {{ $vt->vehicle_type }}
                            </option>
                        @endforeach
                    </select>
                    <div id="sec_vehicle_type_pk_help" class="ds-form-help">Please select the vehicle type</div>
                    @error('sec_vehicle_type_pk')
                        <div id="sec_vehicle_type_pk_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="charges" class="ds-form-label">Charges (₹) <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="number" name="charges" id="charges"
                        class="form-control ds-control @error('charges') is-invalid @enderror"
                        value="{{ old('charges', $config->charges) }}"
                        step="0.01" min="0" placeholder="Enter charges"
                        required aria-required="true"
                        aria-describedby="charges_help @error('charges')charges_error @enderror" @error('charges') aria-invalid="true" @enderror>
                    <div id="charges_help" class="ds-form-help">Enter the vehicle pass charges</div>
                    @error('charges')
                        <div id="charges_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="start_counter" class="ds-form-label">Start Counter <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="number" name="start_counter" id="start_counter"
                        class="form-control ds-control @error('start_counter') is-invalid @enderror"
                        value="{{ old('start_counter', $config->start_counter) }}"
                        min="1" placeholder="Enter start counter"
                        required aria-required="true"
                        aria-describedby="start_counter_help @error('start_counter')start_counter_error @enderror" @error('start_counter') aria-invalid="true" @enderror>
                    <div id="start_counter_help" class="ds-form-help">Enter the starting number for vehicle pass IDs</div>
                    @error('start_counter')
                        <div id="start_counter_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="preview" class="ds-form-label">Preview</label>
                    <input type="text" id="preview" class="form-control ds-control" readonly
                        value="VP{{ now()->format('Ymd') }}{{ str_pad($config->start_counter, 4, '0', STR_PAD_LEFT) }}" aria-describedby="preview_help">
                    <div id="preview_help" class="ds-form-help">Preview of vehicle pass ID format</div>
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.security.vehicle_pass_config.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    // Update preview when start counter changes
    function updatePreview() {
        const counter = $('#start_counter').val() || 1;
        const paddedCounter = String(counter).padStart(4, '0');
        const today = '{{ now()->format("Ymd") }}';
        $('#preview').val('VP' + today + paddedCounter);
    }
    
    // Initial preview
    updatePreview();
    
    $('#start_counter').on('input', updatePreview);

    // Form validation
    $('#updateVehiclePassConfigForm').on('submit', function(e) {
        const charges = parseFloat($('#charges').val());
        const counter = parseInt($('#start_counter').val());
        
        if (charges < 0) {
            e.preventDefault();
            toastr.error('Charges cannot be negative');
            return false;
        }
        
        if (counter < 1) {
            e.preventDefault();
            toastr.error('Start counter must be at least 1');
            return false;
        }
    });
});
</script>
@endpush
