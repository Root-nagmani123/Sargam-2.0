@extends('admin.layouts.master')
@section('title', 'Request for Vehicle Pass - Sargam')
@section('setup_content')
<div class="container-fluid vehicle-pass-create-page">
    <x-breadcrum title="Request for Vehicle Pass"></x-breadcrum>

    <form action="{{ route('admin.security.vehicle_pass.store') }}" method="POST" enctype="multipart/form-data" class="needs-validation" id="vehiclePassForm" novalidate>
        @csrf

        @php
            $oldApplicantType = old('applicant_type', 'others');
            $oldIdCard = old('employee_id_card', '');
            $oldName = old('applicant_name', '');
            $oldDesignation = old('designation', '');
            $oldDepartment = old('department', '');
            $oldVehicleNo = old('vehicle_no', '');
            $todayYmd = now()->format('Y-m-d');
            $oldValidFrom = old('veh_card_valid_from', $todayYmd);
            $oldValidTo = old('vech_card_valid_to', now()->addYear()->format('Y-m-d'));
            $idCap = $idCardValidityCapYmd ?? null;

            // Keep range on/after today so min="" and value="" never disagree (avoids broken native date pickers).
            if ($oldValidFrom < $todayYmd) {
                $oldValidFrom = $todayYmd;
            }
            if ($oldValidTo < $todayYmd) {
                $oldValidTo = $todayYmd;
            }
            if ($oldValidTo < $oldValidFrom) {
                $oldValidTo = $oldValidFrom;
            }

            // End-of-ID-card cap only when the cap is still in the future; never set max < min in the browser.
            if ($idCap && $idCap >= $todayYmd) {
                if ($oldValidTo > $idCap) {
                    $oldValidTo = $idCap;
                }
                if ($oldValidFrom > $idCap) {
                    $oldValidFrom = $todayYmd;
                }
                if ($oldValidTo < $oldValidFrom) {
                    $oldValidTo = $oldValidFrom;
                }
            }

            // Fresh defaults when user switches applicant type (same rules as unposted create).
            $vehiclePassResetValidFrom = $todayYmd;
            $vehiclePassResetValidTo = now()->addYear()->format('Y-m-d');
            if ($vehiclePassResetValidTo < $vehiclePassResetValidFrom) {
                $vehiclePassResetValidTo = $vehiclePassResetValidFrom;
            }
            if ($idCap && $idCap >= $todayYmd) {
                if ($vehiclePassResetValidTo > $idCap) {
                    $vehiclePassResetValidTo = $idCap;
                }
                if ($vehiclePassResetValidFrom > $idCap) {
                    $vehiclePassResetValidFrom = $todayYmd;
                }
                if ($vehiclePassResetValidTo < $vehiclePassResetValidFrom) {
                    $vehiclePassResetValidTo = $vehiclePassResetValidFrom;
                }
            }

            if (in_array($oldApplicantType, ['employee', 'government_vehicle']) && isset($currentUserEmployee) && $currentUserEmployee) {
                if ($oldIdCard === '') {
                    $oldIdCard = $currentUserEmployee->emp_id ?? '';
                }
                if ($oldName === '') $oldName = $currentUserEmployee->name ?? '';
                if ($oldDesignation === '') $oldDesignation = $currentUserEmployee->designation ?? '';
                if ($oldDepartment === '') $oldDepartment = $currentUserEmployee->department ?? '';
            }
        @endphp

        {{-- 3 Radio buttons: Employee, Others, Government Vehicle --}}
        <fieldset class="ds-form-section">
            <legend class="ds-form-section-title">Applicant type</legend>
            <div class="d-flex flex-wrap gap-4 align-items-center">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="applicant_type" id="applicant_type_employee" value="employee" {{ $oldApplicantType === 'employee' ? 'checked' : '' }}>
                    <label class="form-check-label" for="applicant_type_employee">Employee</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="applicant_type" id="applicant_type_others" value="others" {{ $oldApplicantType === 'others' ? 'checked' : '' }}>
                    <label class="form-check-label" for="applicant_type_others">Others</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="applicant_type" id="applicant_type_government" value="government_vehicle" {{ $oldApplicantType === 'government_vehicle' ? 'checked' : '' }}>
                    <label class="form-check-label" for="applicant_type_government">Government Vehicle</label>
                </div>
            </div>
        </fieldset>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Vehicle and applicant details</h2>

            {{-- Employee / Government Vehicle: logged-in user's details auto-fill; no employee selection. Others: user fills manually. --}}
            <input type="hidden" name="emp_master_pk" id="emp_master_pk" value="{{ in_array($oldApplicantType, ['employee', 'government_vehicle']) && isset($currentUserEmployee) && $currentUserEmployee ? $currentUserEmployee->pk : old('emp_master_pk', '') }}">

            <div class="row g-3">
                <div class="col-md-6">
                    <label for="employee_id_card" class="ds-form-label">ID Card Number <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="employee_id_card" id="employee_id_card" class="form-control ds-control @error('employee_id_card') is-invalid @enderror" value="{{ $oldIdCard }}" placeholder="Enter ID Card Number" autocomplete="off" aria-required="true" @error('employee_id_card') aria-invalid="true" aria-describedby="employee_id_card_error" @enderror>
                    <div id="othersIdCardLookupHint" class="ds-form-help d-none" role="status"></div>
                    @error('employee_id_card')<div id="employee_id_card_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="applicant_name" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="applicant_name" id="applicant_name" class="form-control ds-control @error('applicant_name') is-invalid @enderror" value="{{ $oldName }}" placeholder="Enter Employee Name" aria-required="true" @error('applicant_name') aria-invalid="true" aria-describedby="applicant_name_error" @enderror>
                    @error('applicant_name')<div id="applicant_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="designation" class="ds-form-label">Designation <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="designation" id="designation" class="form-control ds-control @error('designation') is-invalid @enderror" value="{{ $oldDesignation }}" placeholder="Employee Designation" aria-required="true" @error('designation') aria-invalid="true" aria-describedby="designation_error" @enderror>
                    @error('designation')<div id="designation_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="department" class="ds-form-label">Department <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="department" id="department" class="form-control ds-control @error('department') is-invalid @enderror" value="{{ $oldDepartment }}" placeholder="Employee Department" aria-required="true" @error('department') aria-invalid="true" aria-describedby="department_error" @enderror>
                    @error('department')<div id="department_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vehicle_type" class="ds-form-label">Vehicle Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="vehicle_type" id="vehicle_type" class="form-select ds-control @error('vehicle_type') is-invalid @enderror" required aria-required="true" @error('vehicle_type') aria-invalid="true" aria-describedby="vehicle_type_error" @enderror>
                        <option value="">Select</option>
                        @foreach($vehicleTypes as $vt)
                            <option value="{{ $vt->pk }}" {{ old('vehicle_type') == $vt->pk ? 'selected' : '' }}>{{ $vt->vehicle_type }}</option>
                        @endforeach
                    </select>
                    @error('vehicle_type')<div id="vehicle_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vehicle_no" class="ds-form-label">Vehicle Number <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="vehicle_no" id="vehicle_no" class="form-control ds-control @error('vehicle_no') is-invalid @enderror" value="{{ $oldVehicleNo }}" placeholder="Enter Vehicle Number" required aria-required="true" @error('vehicle_no') aria-invalid="true" aria-describedby="vehicle_no_error" @enderror>
                    @error('vehicle_no')<div id="vehicle_no_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="veh_card_valid_from" class="ds-form-label">Start Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="veh_card_valid_from" id="veh_card_valid_from" class="form-control ds-control @error('veh_card_valid_from') is-invalid @enderror" value="{{ $oldValidFrom }}" min="{{ $todayYmd }}" required aria-required="true" @error('veh_card_valid_from') aria-invalid="true" aria-describedby="veh_card_valid_from_error" @enderror>
                    @error('veh_card_valid_from')<div id="veh_card_valid_from_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vech_card_valid_to" class="ds-form-label">End Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="vech_card_valid_to" id="vech_card_valid_to" class="form-control ds-control @error('vech_card_valid_to') is-invalid @enderror" value="{{ $oldValidTo }}" min="{{ $todayYmd }}" required aria-required="true" @error('vech_card_valid_to') aria-invalid="true" aria-describedby="vech_card_valid_to_error" @enderror>
                    @error('vech_card_valid_to')<div id="vech_card_valid_to_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label for="doc_upload" class="ds-form-label">Ownership Documents <span class="ds-req" aria-hidden="true">*</span></label>
                    <div class="vehicle-pass-upload-zone position-relative" id="ownershipDocUploadZone">
                        <input type="file" name="doc_upload" id="doc_upload" class="visually-hidden @error('doc_upload') is-invalid @enderror" accept="image/*,.pdf" aria-required="true" aria-describedby="doc_upload_help @error('doc_upload')doc_upload_error @enderror" @error('doc_upload') aria-invalid="true" @enderror>
                        <div class="vehicle-pass-upload-placeholder" id="ownershipDocPlaceholder">
                            <i class="material-icons material-symbols-rounded vehicle-pass-upload-icon">upload</i>
                            <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                            <span id="doc_upload_help" class="ds-form-help">Allowed: PDF, JPG, PNG. Max size: 2 MB</span>
                        </div>
                        <div class="vehicle-pass-upload-preview d-none" id="ownershipDocPreview">
                            <div class="vehicle-pass-preview-inner position-relative">
                                <img src="" alt="Document Preview" class="vehicle-pass-preview-img d-none" id="ownershipDocPreviewImg">
                                <div class="vehicle-pass-preview-filename d-none" id="ownershipDocFileNameWrap">
                                    <i class="material-icons material-symbols-rounded text-muted mb-2">description</i>
                                    <p class="small text-muted mb-0 text-break" id="ownershipDocFileName"></p>
                                </div>
                                <button type="button" class="btn btn-danger btn-sm vehicle-pass-preview-remove rounded-circle shadow" id="ownershipDocRemove" aria-label="Remove document" title="Remove">
                                    <i class="material-icons material-symbols-rounded">close</i>
                                </button>
                            </div>
                        </div>
                    </div>
                    @error('doc_upload')<div id="doc_upload_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>

            <p class="ds-form-help mt-3 mb-0">Fields marked <span class="ds-req" aria-hidden="true">*</span> are mandatory.</p>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.security.vehicle_pass.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>

<style>
.vehicle-pass-upload-zone {
    background-color: #f8f9fa;
    border: 2px dashed #dee2e6;
    border-radius: 0.5rem;
    padding: 2rem 1rem;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    min-height: 160px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.vehicle-pass-upload-zone:hover {
    background-color: #eef4fc;
    border-color: #004384;
}
.vehicle-pass-upload-icon { font-size: 2.5rem !important; color: #6c757d; }
.vehicle-pass-upload-zone:hover .vehicle-pass-upload-icon { color: #004384; }
.vehicle-pass-upload-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 120px; }
.vehicle-pass-upload-preview {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 160px;
    padding: 1rem;
    width: 100%;
}
.vehicle-pass-preview-inner {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.75rem;
    background: #fff;
    border: 1px solid #dee2e6;
    border-radius: 0.5rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    min-width: 200px;
    min-height: 140px;
}
.vehicle-pass-preview-img {
    max-width: 100%;
    max-height: 180px;
    object-fit: contain;
    border-radius: 0.375rem;
    display: block;
}
.vehicle-pass-preview-filename {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 0.5rem;
    text-align: center;
}
.vehicle-pass-preview-filename .material-icons { font-size: 2.5rem !important; }
.vehicle-pass-preview-remove {
    position: absolute;
    top: -8px;
    right: -8px;
    width: 32px;
    height: 32px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    z-index: 10;
    border-radius: 50%;
    border: 2px solid #fff;
    box-shadow: 0 2px 6px rgba(0,0,0,0.2);
}
.vehicle-pass-preview-remove .material-icons { font-size: 20px !important; }
.vehicle-pass-preview-remove:hover { background-color: #bb2d3b !important; border-color: #bb2d3b; color: #fff; }
.text-break { word-break: break-all; }
.vehicle-pass-upload-zone:focus-within { border-color: var(--ds-primary); box-shadow: var(--ds-focus-ring); }
</style>

@push('scripts')
<script>
(function() {
    'use strict';
    var zone = document.getElementById('ownershipDocUploadZone');
    var input = document.getElementById('doc_upload');
    var placeholder = document.getElementById('ownershipDocPlaceholder');
    var preview = document.getElementById('ownershipDocPreview');
    var previewImg = document.getElementById('ownershipDocPreviewImg');
    var removeBtn = document.getElementById('ownershipDocRemove');

    var fileNameWrap = document.getElementById('ownershipDocFileNameWrap');
    function showPreview(file) {
        if (!file) return;
        if (file.type && file.type.indexOf('image/') === 0) {
            var reader = new FileReader();
            reader.onload = function(e) {
                previewImg.src = e.target.result;
                previewImg.classList.remove('d-none');
                if (fileNameWrap) fileNameWrap.classList.add('d-none');
                var fn = document.getElementById('ownershipDocFileName');
                if (fn) fn.textContent = '';
                placeholder.classList.add('d-none');
                preview.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        } else {
            previewImg.classList.add('d-none');
            previewImg.src = '';
            var fn = document.getElementById('ownershipDocFileName');
            if (fn) { fn.textContent = file.name; }
            if (fileNameWrap) fileNameWrap.classList.remove('d-none');
            placeholder.classList.add('d-none');
            preview.classList.remove('d-none');
        }
    }

    if (zone) {
        zone.addEventListener('click', function(e) {
            if (!e.target.closest('.vehicle-pass-preview-remove')) input.click();
        });
        zone.addEventListener('dragover', function(e) { e.preventDefault(); zone.classList.add('border-primary'); });
        zone.addEventListener('dragleave', function() { zone.classList.remove('border-primary'); });
        zone.addEventListener('drop', function(e) {
            e.preventDefault();
            zone.classList.remove('border-primary');
            var files = e.dataTransfer.files;
            if (files.length) { input.files = files; showPreview(files[0]); }
        });
    }
    if (input) {
        input.addEventListener('change', function() {
            var file = this.files[0];
            if (file) showPreview(file);
        });
    }
    if (removeBtn) {
        removeBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            input.value = '';
            previewImg.src = '';
            previewImg.classList.add('d-none');
            var fn = document.getElementById('ownershipDocFileName');
            if (fn) fn.textContent = '';
            if (fileNameWrap) fileNameWrap.classList.add('d-none');
            preview.classList.add('d-none');
            placeholder.classList.remove('d-none');
        });
    }

    // Employee / Government Vehicle: auto-fill from logged-in user only (no employee dropdown). Others: user fills manually.
    var applicantTypeEmployee = document.getElementById('applicant_type_employee');
    var applicantTypeOthers = document.getElementById('applicant_type_others');
    var applicantTypeGovernment = document.getElementById('applicant_type_government');
    var empMasterPkInput = document.getElementById('emp_master_pk');
    var currentUserEmployee = @json($currentUserEmployee ?? null);
    var loggedInUserIdCardCapYmd = @json($idCardValidityCapYmd ?? null);
    var othersLookupIdCardCapYmd = null;
    var idCardInput = document.getElementById('employee_id_card');
    var othersLookupHint = document.getElementById('othersIdCardLookupHint');
    var othersLookupAbort = null;
    var vehiclePassCreateDefaults = {
        validFrom: @json($vehiclePassResetValidFrom),
        validTo: @json($vehiclePassResetValidTo),
    };
    var hasServerOldInput = @json((bool) old('_token'));
    var isInitialApplicantHydration = true;
    var lastApplicantType = null;

    function getCurrentApplicantType() {
        if (applicantTypeEmployee && applicantTypeEmployee.checked) return 'employee';
        if (applicantTypeGovernment && applicantTypeGovernment.checked) return 'government_vehicle';
        if (applicantTypeOthers && applicantTypeOthers.checked) return 'others';
        return 'others';
    }

    function clearVehiclePassServerValidationUi() {
        var form = document.getElementById('vehiclePassForm');
        if (!form) return;
        form.querySelectorAll('.ds-field-error').forEach(function (el) {
            el.remove();
        });
        form.querySelectorAll('.is-invalid').forEach(function (el) {
            el.classList.remove('is-invalid');
        });
        form.classList.remove('was-validated');
    }

    function resetVehiclePassSharedFieldsOnApplicantSwitch() {
        var vt = document.getElementById('vehicle_type');
        var vn = document.getElementById('vehicle_no');
        if (vt) vt.value = '';
        if (vn) vn.value = '';
        var fromEl = document.getElementById('veh_card_valid_from');
        var toEl = document.getElementById('vech_card_valid_to');
        if (fromEl) fromEl.value = vehiclePassCreateDefaults.validFrom;
        if (toEl) toEl.value = vehiclePassCreateDefaults.validTo;
        var docInput = document.getElementById('doc_upload');
        if (docInput) docInput.value = '';
        if (removeBtn) removeBtn.click();
        if (othersLookupAbort) {
            try { othersLookupAbort.abort(); } catch (e) {}
        }
        othersLookupIdCardCapYmd = null;
        setOthersLookupHint('', '');
    }

    function onApplicantTypeRadioChange() {
        var cur = getCurrentApplicantType();
        if (lastApplicantType !== null && cur !== lastApplicantType) {
            clearVehiclePassServerValidationUi();
            resetVehiclePassSharedFieldsOnApplicantSwitch();
        }
        lastApplicantType = cur;
        updateApplicantTypeFields();
    }

    function setOthersLookupHint(message, kind) {
        if (!othersLookupHint) return;
        if (!message) {
            othersLookupHint.classList.add('d-none');
            othersLookupHint.textContent = '';
            othersLookupHint.classList.remove('text-success', 'text-danger', 'text-muted');
            return;
        }
        othersLookupHint.classList.remove('d-none', 'text-success', 'text-danger', 'text-muted');
        othersLookupHint.classList.add(kind === 'error' ? 'text-danger' : (kind === 'success' ? 'text-success' : 'text-muted'));
        othersLookupHint.textContent = message;
    }

    function applyOthersIdCardLookup() {
        if (!applicantTypeOthers || !applicantTypeOthers.checked) return;
        if (!idCardInput) return;
        var idVal = (idCardInput.value || '').trim();
        var validToInput = document.getElementById('vech_card_valid_to');
        if (!idVal) {
            setOthersLookupHint('', '');
            othersLookupIdCardCapYmd = null;
            if (typeof syncVehicleDateConstraints === 'function') syncVehicleDateConstraints();
            return;
        }
        if (othersLookupAbort) {
            try { othersLookupAbort.abort(); } catch (e) {}
        }
        othersLookupAbort = new AbortController();
        setOthersLookupHint('Looking up ID card…', 'muted');
        var url = '{{ route("admin.security.vehicle_pass.lookup.by_id_card") }}' + '?id_card_number=' + encodeURIComponent(idVal);
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            signal: othersLookupAbort.signal
        }).then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
 .then(function (res) {
            if (!res.ok || !res.body.success || !res.body.data) {
                var msg = (res.body && res.body.message) ? res.body.message : 'Could not load details for this ID card.';
                setOthersLookupHint(msg, 'error');
                othersLookupIdCardCapYmd = null;
                if (typeof syncVehicleDateConstraints === 'function') syncVehicleDateConstraints();
                return;
            }
            var d = res.body.data;
            idCardInput.value = d.employee_id_card || idVal;
            var nameEl = document.getElementById('applicant_name');
            var desEl = document.getElementById('designation');
            var deptEl = document.getElementById('department');
            if (nameEl) nameEl.value = d.applicant_name || '';
            if (desEl) desEl.value = d.designation || '';
            if (deptEl) deptEl.value = d.department || '';
            if (empMasterPkInput && d.emp_master_pk) {
                empMasterPkInput.value = String(d.emp_master_pk);
            }
            othersLookupIdCardCapYmd = d.id_card_valid_to || null;
            var validToEl = document.getElementById('vech_card_valid_to');
            if (validToEl && d.id_card_valid_to && (!validToEl.value || validToEl.value > d.id_card_valid_to)) {
                validToEl.value = d.id_card_valid_to;
            }
            syncVehicleDateConstraints();
            setOthersLookupHint(
                d.id_card_valid_to
                    ? 'Details loaded. Vehicle pass end date cannot exceed ID card validity.'
                    : 'Name, designation and department loaded from employee master.',
                'success'
            );
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            setOthersLookupHint('Request failed. Please try again.', 'error');
        });
    }

    function isEmployeeOrGovVehicle() {
        return (applicantTypeEmployee && applicantTypeEmployee.checked) || (applicantTypeGovernment && applicantTypeGovernment.checked);
    }

    function setApplicantFields(idCard, name, designation, department, readonly) {
        var idCardEl = document.getElementById('employee_id_card');
        var nameEl = document.getElementById('applicant_name');
        var desEl = document.getElementById('designation');
        var deptEl = document.getElementById('department');
        if (idCardEl) { idCardEl.value = idCard || ''; idCardEl.readOnly = !!readonly; }
        if (nameEl) { nameEl.value = name || ''; nameEl.readOnly = !!readonly; }
        if (desEl) { desEl.value = designation || ''; desEl.readOnly = !!readonly; }
        if (deptEl) { deptEl.value = department || ''; deptEl.readOnly = !!readonly; }
    }

    function clearVehiclePassValidToMaxFromIdCard() {
        othersLookupIdCardCapYmd = null;
    }

    function effectiveVehiclePassIdCardCapYmd() {
        if (typeof isEmployeeOrGovVehicle === 'function' && isEmployeeOrGovVehicle()) {
            return loggedInUserIdCardCapYmd || null;
        }
        return othersLookupIdCardCapYmd || null;
    }

    function updateApplicantTypeFields() {
        if (isEmployeeOrGovVehicle()) {
            setOthersLookupHint('', '');
            if (currentUserEmployee && empMasterPkInput) {
                empMasterPkInput.value = currentUserEmployee.pk;
                setApplicantFields(
                    currentUserEmployee.emp_id,
                    currentUserEmployee.name,
                    currentUserEmployee.designation,
                    currentUserEmployee.department,
                    true
                );
            } else if (empMasterPkInput) {
                empMasterPkInput.value = '';
                setApplicantFields('', '', '', '', false);
            }
        } else {
            // On first render after validation error, preserve old input for "Others"/contractual.
            if (isInitialApplicantHydration && hasServerOldInput) {
                if (empMasterPkInput) empMasterPkInput.value = empMasterPkInput.value || '';
                setApplicantFields(
                    idCardInput ? idCardInput.value : '',
                    document.getElementById('applicant_name') ? document.getElementById('applicant_name').value : '',
                    document.getElementById('designation') ? document.getElementById('designation').value : '',
                    document.getElementById('department') ? document.getElementById('department').value : '',
                    false
                );
            } else {
                if (empMasterPkInput) empMasterPkInput.value = '';
                // For "Others" keep fields editable; do not force-readonly
                setApplicantFields('', '', '', '', false);
            }
            setOthersLookupHint('', '');
        }
        clearVehiclePassValidToMaxFromIdCard();
        if (typeof syncVehicleDateConstraints === 'function') {
            syncVehicleDateConstraints();
        }
        isInitialApplicantHydration = false;
    }

    if (applicantTypeEmployee) applicantTypeEmployee.addEventListener('change', onApplicantTypeRadioChange);
    if (applicantTypeOthers) applicantTypeOthers.addEventListener('change', onApplicantTypeRadioChange);
    if (applicantTypeGovernment) applicantTypeGovernment.addEventListener('change', onApplicantTypeRadioChange);
    lastApplicantType = getCurrentApplicantType();
    updateApplicantTypeFields();
    if (hasServerOldInput && applicantTypeOthers && applicantTypeOthers.checked && idCardInput && (idCardInput.value || '').trim() !== '') {
        applyOthersIdCardLookup();
    }

    if (idCardInput) {
        idCardInput.addEventListener('blur', function () {
            if (!applicantTypeOthers || !applicantTypeOthers.checked) {
                setOthersLookupHint('', '');
                return;
            }
            applyOthersIdCardLookup();
        });
        idCardInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (applicantTypeOthers && applicantTypeOthers.checked) applyOthersIdCardLookup();
            }
        });
    }

    // Date guards: block past dates and keep "Valid To" >= "Valid From"
    var fromDateInput = document.getElementById('veh_card_valid_from');
    var toDateInput = document.getElementById('vech_card_valid_to');
    var today = new Date();
    var tzOffsetMs = today.getTimezoneOffset() * 60000;
    var todayYmd = new Date(today.getTime() - tzOffsetMs).toISOString().slice(0, 10);

    function syncVehicleDateConstraints() {
        if (!fromDateInput || !toDateInput) return;
        fromDateInput.min = todayYmd;
        // End date must be >= start date (and also not in past).
        var minTo = todayYmd;
        if (fromDateInput.value) {
            minTo = fromDateInput.value > todayYmd ? fromDateInput.value : todayYmd;
        }
        toDateInput.min = minTo;

        // If user somehow has an older date in field, clear it.
        if (fromDateInput.value && fromDateInput.value < todayYmd) {
            fromDateInput.value = '';
        }
        if (toDateInput.value && fromDateInput.value && toDateInput.value < fromDateInput.value) {
            toDateInput.value = '';
        } else if (toDateInput.value && toDateInput.value < toDateInput.min) {
            toDateInput.value = '';
        }

        var capY = (typeof effectiveVehiclePassIdCardCapYmd === 'function') ? effectiveVehiclePassIdCardCapYmd() : null;
        // If cap is before today, do not set max: it would be less than min and the browser date UI breaks.
        if (capY && capY >= todayYmd) {
            fromDateInput.setAttribute('max', capY);
            toDateInput.setAttribute('max', capY);
            if (fromDateInput.value && fromDateInput.value > capY) {
                fromDateInput.value = '';
            }
            if (toDateInput.value && toDateInput.value > capY) {
                toDateInput.value = '';
            }
        } else {
            fromDateInput.removeAttribute('max');
            toDateInput.removeAttribute('max');
        }
    }

    if (fromDateInput && toDateInput) {
        syncVehicleDateConstraints();
        fromDateInput.addEventListener('change', function() {
            syncVehicleDateConstraints();
            // If end date is empty, keep UX flexible (user may choose later),
            // but never allow selecting before start date.
        });
        toDateInput.addEventListener('change', syncVehicleDateConstraints);
    }

    var vehiclePassForm = document.getElementById('vehiclePassForm');
    if (vehiclePassForm && toDateInput) {
        vehiclePassForm.addEventListener('submit', function (ev) {
            var capY = (typeof effectiveVehiclePassIdCardCapYmd === 'function') ? effectiveVehiclePassIdCardCapYmd() : null;
            if (capY && toDateInput.value && toDateInput.value > capY) {
                ev.preventDefault();
                if (typeof toastr !== 'undefined') {
                    toastr.error('End date cannot be later than this employee\'s ID card validity end date.');
                } else {
                    alert('End date cannot be later than this employee\'s ID card validity end date.');
                }
            }
        });
    }
})();
</script>
@endpush
@endsection
