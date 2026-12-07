@extends('admin.layouts.master')
@section('title', 'Edit Duplicate Vehicle Pass Request - Sargam')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Duplicate Vehicle Pass Request"></x-breadcrum>

    <form action="{{ route('admin.security.duplicate_vehicle_pass.update', encrypt($req->vehicle_tw_pk)) }}" method="POST" enctype="multipart/form-data" class="needs-validation" id="dupVehPassForm" novalidate>
        @csrf
        @method('PUT')

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Request details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="vehicle_number" class="ds-form-label">Vehicle Number <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="vehicle_number" id="vehicle_number" class="form-control ds-control @error('vehicle_number') is-invalid @enderror" value="{{ old('vehicle_number', $req->vehicle_no) }}" placeholder="Enter Vehicle Number" required aria-required="true" aria-describedby="vehicle_number_help @error('vehicle_number')vehicle_number_error @enderror" @error('vehicle_number') aria-invalid="true" @enderror>
                    <div id="vehicle_number_help" class="ds-form-help"><i class="bi bi-info-circle" aria-hidden="true"></i> Press Tab or click outside the field to update details</div>
                    @error('vehicle_number')<div id="vehicle_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vehicle_pass_no" class="ds-form-label">Vehicle Pass No: <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="vehicle_pass_no" id="vehicle_pass_no" class="form-control ds-control @error('vehicle_pass_no') is-invalid @enderror" value="{{ old('vehicle_pass_no', $req->vehicle_pass_no) }}" placeholder="Vehicle Pass Number" required aria-required="true" @error('vehicle_pass_no') aria-invalid="true" aria-describedby="vehicle_pass_no_error" @enderror>
                    @error('vehicle_pass_no')<div id="vehicle_pass_no_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="id_card_number" class="ds-form-label">Id Card Number <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="id_card_number" id="id_card_number" class="form-control ds-control @error('id_card_number') is-invalid @enderror" value="{{ old('id_card_number', $req->employee_id_card) }}" placeholder="Enter Id Card Number" aria-required="true" @error('id_card_number') aria-invalid="true" aria-describedby="id_card_number_error" @enderror>
                    @error('id_card_number')<div id="id_card_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="employee_name_display" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" id="employee_name_display" class="form-control ds-control @error('emp_master_pk') is-invalid @enderror" value="{{ old('employee_name_display', trim(($req->employee?->first_name ?? '') . ' ' . ($req->employee?->last_name ?? ''))) }}" placeholder="Enter Employee Name" readonly aria-required="true" @error('emp_master_pk') aria-invalid="true" aria-describedby="emp_master_pk_error" @enderror>
                    <input type="hidden" name="emp_master_pk" id="emp_master_pk" value="{{ old('emp_master_pk', $req->emp_master_pk) }}" required>
                    @error('emp_master_pk')<div id="emp_master_pk_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="ds-form-label" for="designation">Designation</label>
                    <input type="text" id="designation" class="form-control ds-control" value="{{ $req->designation ?? '--' }}" readonly>
                </div>
                <div class="col-md-6">
                    <label class="ds-form-label" for="department">Department</label>
                    <input type="text" id="department" class="form-control ds-control" value="{{ $req->department ?? '--' }}" readonly>
                </div>
                <div class="col-md-6">
                    <label for="vehicle_type" class="ds-form-label">Vehicle Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="vehicle_type" id="vehicle_type" class="form-select ds-control @error('vehicle_type') is-invalid @enderror" required aria-required="true" @error('vehicle_type') aria-invalid="true" aria-describedby="vehicle_type_error" @enderror>
                        <option value="">-- Select --</option>
                        @foreach($vehicleTypes as $vt)
                            <option value="{{ $vt->pk }}" {{ (string)old('vehicle_type', $req->vehicle_type) === (string)$vt->pk ? 'selected' : '' }}>{{ $vt->vehicle_type }}</option>
                        @endforeach
                    </select>
                    @error('vehicle_type')<div id="vehicle_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="reason_for_duplicate" class="ds-form-label">Reason For Duplicate Card <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="reason_for_duplicate" id="reason_for_duplicate" class="form-select ds-control @error('reason_for_duplicate') is-invalid @enderror" required aria-required="true" @error('reason_for_duplicate') aria-invalid="true" aria-describedby="reason_for_duplicate_error" @enderror>
                        <option value="">-- Select --</option>
                        @foreach(\App\Models\VehiclePassDuplicateApplyTwfw::reasonOptions() as $val => $label)
                            <option value="{{ $val }}" {{ old('reason_for_duplicate', $req->reason_for_duplicate) === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason_for_duplicate')<div id="reason_for_duplicate_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="doc_upload" class="ds-form-label">Upload Document</label>
                    <input type="file" name="doc_upload" id="doc_upload" class="form-control ds-control @error('doc_upload') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png" aria-describedby="doc_upload_help @error('doc_upload')doc_upload_error @enderror" @error('doc_upload') aria-invalid="true" @enderror>
                    @php
                        $docPath = $req->doc_upload;
                        $docExists = $docPath && \Storage::disk('public')->exists($docPath);
                    @endphp
                    @if($docExists)
                        <div class="ds-form-help">Current: <a href="{{ asset('storage/' . $docPath) }}" target="_blank" rel="noopener">Download</a></div>
                    @elseif($docPath)
                        <div class="ds-form-help">No file available in storage</div>
                    @endif
                    <div id="doc_upload_help" class="ds-form-help">Allowed: PDF, JPG, PNG. Max size: 2 MB</div>
                    @error('doc_upload')<div id="doc_upload_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="start_date" class="ds-form-label">Start Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="start_date" id="start_date" class="form-control ds-control @error('start_date') is-invalid @enderror" value="{{ old('start_date', $req->veh_card_valid_from?->format('Y-m-d')) }}" required aria-required="true" @error('start_date') aria-invalid="true" aria-describedby="start_date_error" @enderror>
                    @error('start_date')<div id="start_date_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="end_date" class="ds-form-label">End Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="end_date" id="end_date" class="form-control ds-control @error('end_date') is-invalid @enderror" value="{{ old('end_date', $req->vech_card_valid_to?->format('Y-m-d')) }}" required aria-required="true" @error('end_date') aria-invalid="true" aria-describedby="end_date_error" @enderror>
                    @error('end_date')<div id="end_date_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.security.duplicate_vehicle_pass.show', encrypt($req->vehicle_tw_pk)) }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
(function() {
    var empMasterPk = document.getElementById('emp_master_pk');
    var empNameDisplay = document.getElementById('employee_name_display');
    var designation = document.getElementById('designation');
    var department = document.getElementById('department');
    var idCard = document.getElementById('id_card_number');
    var vehicleNumberInput = document.getElementById('vehicle_number');
    var vehiclePassNo = document.getElementById('vehicle_pass_no');
    var vehicleType = document.getElementById('vehicle_type');
    var startDate = document.getElementById('start_date');
    var endDate = document.getElementById('end_date');
    var reasonForDuplicate = document.getElementById('reason_for_duplicate');

    // Handle vehicle number change for auto-fill
    if (vehicleNumberInput) {
        vehicleNumberInput.addEventListener('blur', function() {
            var vehicleNo = this.value.trim();
            if (!vehicleNo) {
                return;
            }

            // Fetch vehicle details via API
            fetch('{{ route("admin.security.duplicate_vehicle_pass.api.vehicle_details") }}?vehicle_number=' + encodeURIComponent(vehicleNo))
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.data) {
                        var vehData = data.data;
                        
                        // Auto-fill vehicle pass number
                        if (vehData.vehicle_pass_no) {
                            vehiclePassNo.value = vehData.vehicle_pass_no;
                        }

                        // Auto-fill vehicle type
                        if (vehData.vehicle_type) {
                            vehicleType.value = vehData.vehicle_type;
                        }

                        // Auto-fill employee name and PK
                        if (vehData.emp_master_pk) {
                            empMasterPk.value = vehData.emp_master_pk;
                        }
                        if (vehData.employee_name) {
                            empNameDisplay.value = vehData.employee_name;
                        }

                        // Auto-fill designation
                        if (vehData.designation) {
                            designation.value = vehData.designation;
                        }

                        // Auto-fill department
                        if (vehData.department) {
                            department.value = vehData.department;
                        }

                        // Auto-fill ID card number
                        if (vehData.id_card_number) {
                            idCard.value = vehData.id_card_number;
                        }

                        // Auto-fill dates
                        if (vehData.start_date) {
                            startDate.value = vehData.start_date;
                        }

                        if (vehData.end_date) {
                            endDate.value = vehData.end_date;
                        }

                        // Show success message
                        showNotification('Vehicle details updated successfully!', 'success');
                    } else {
                        showNotification(data.message || 'Vehicle not found.', 'warning');
                    }
                })
                .catch(error => {
                    console.error('Error fetching vehicle details:', error);
                    showNotification('Error loading vehicle details.', 'danger');
                });
        });
    }

    // No need for fillFromEmployee since it's now a text input
    // Employee details are handled by vehicle autofill

    document.getElementById('dupVehPassForm')?.addEventListener('submit', function(e) {
        var end = document.getElementById('end_date').value, start = document.getElementById('start_date').value;
        if (end && start && new Date(end) < new Date(start)) { alert('End Date must be on or after Start Date.'); e.preventDefault(); return false; }
        return true;
    });

    // Helper function to show notifications
    function showNotification(message, type = 'info') {
        var alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-' + type + ' alert-dismissible fade show';
        alertDiv.role = 'alert';
        alertDiv.innerHTML = message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        
        var container = document.querySelector('.container-fluid');
        if (container) {
            container.insertBefore(alertDiv, container.firstChild);
            setTimeout(() => alertDiv.remove(), 5000);
        }
    }
})();
</script>
@endpush
@endsection
