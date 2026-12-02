@extends('admin.layouts.master')
@section('title', 'Edit Vehicle Pass Application - Security Management')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Vehicle Pass Application - {{ $vehiclePass->vehicle_req_id }}" />

    <p class="ds-form-help mb-3">Only pending applications can be edited.</p>

    <form action="{{ route('admin.security.vehicle_pass.update', encrypt($vehiclePass->vehicle_tw_pk)) }}" method="POST" enctype="multipart/form-data" id="vehiclePassForm">
        @csrf
        <input type="hidden" name="emp_master_pk" value="{{ old('emp_master_pk', $vehiclePass->emp_master_pk) }}">

        @php
            $storedApplicantTypeStr = \App\Models\VehiclePassTWApply::applicantTypeToFormValue($vehiclePass->applicant_type ?? null);
            if (! in_array($storedApplicantTypeStr, ['employee', 'others', 'government_vehicle'], true)) {
                $storedApplicantTypeStr = $vehiclePass->gov_veh == 1 ? 'government_vehicle' : ($vehiclePass->emp_master_pk ? 'employee' : 'others');
            }
            $editApplicantType = old('applicant_type', $storedApplicantTypeStr ?? 'others');
            $editOthersMode = ($editApplicantType === 'others');
            $editName = old('applicant_name', $editApplicantDisplay['name'] ?? '');
            $editDesignation = old('designation', $editApplicantDisplay['designation'] ?? '');
            $editDepartment = old('department', $editApplicantDisplay['department'] ?? '');
        @endphp

        <fieldset class="ds-form-section">
            <legend class="ds-form-section-title">Applicant type</legend>
            <div class="d-flex flex-wrap gap-4 align-items-center">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="applicant_type" id="applicant_type_employee" value="employee" {{ $editApplicantType === 'employee' ? 'checked' : '' }}>
                    <label class="form-check-label" for="applicant_type_employee">Employee</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="applicant_type" id="applicant_type_others" value="others" {{ $editApplicantType === 'others' ? 'checked' : '' }}>
                    <label class="form-check-label" for="applicant_type_others">Others</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="applicant_type" id="applicant_type_government" value="government_vehicle" {{ $editApplicantType === 'government_vehicle' ? 'checked' : '' }}>
                    <label class="form-check-label" for="applicant_type_government">Government Vehicle</label>
                </div>
            </div>
            @error('applicant_type')<div class="ds-field-error" role="alert">{{ $message }}</div>@enderror
            @error('emp_master_pk')<div class="ds-field-error" role="alert">{{ $message }}</div>@enderror
        </fieldset>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Vehicle and applicant details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="employee_id_card" class="ds-form-label">ID Card Number</label>
                    <input type="text" name="employee_id_card" id="employee_id_card" class="form-control ds-control {{ $editOthersMode ? '' : 'bg-light' }} @error('employee_id_card') is-invalid @enderror"
                        value="{{ old('employee_id_card', $vehiclePass->employee_id_card) }}" placeholder="Enter ID Card Number" maxlength="100"
                        @unless($editOthersMode) readonly @endunless @error('employee_id_card') aria-invalid="true" aria-describedby="employee_id_card_error" @enderror>
                    <div id="editVehiclePassIdCardLookupHint" class="ds-form-help d-none" role="status"></div>
                    @error('employee_id_card')<div id="employee_id_card_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="applicant_name" class="ds-form-label">Name</label>
                    <input type="text" name="applicant_name" id="applicant_name" class="form-control ds-control {{ $editOthersMode ? '' : 'bg-light' }} @error('applicant_name') is-invalid @enderror"
                        value="{{ $editName }}" placeholder="—"
                        @unless($editOthersMode) readonly @endunless @error('applicant_name') aria-invalid="true" aria-describedby="applicant_name_error" @enderror>
                    @error('applicant_name')<div id="applicant_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="designation" class="ds-form-label">Designation</label>
                    <input type="text" name="designation" id="designation" class="form-control ds-control {{ $editOthersMode ? '' : 'bg-light' }} @error('designation') is-invalid @enderror"
                        value="{{ $editDesignation }}" placeholder="—"
                        @unless($editOthersMode) readonly @endunless @error('designation') aria-invalid="true" aria-describedby="designation_error" @enderror>
                    @error('designation')<div id="designation_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="department" class="ds-form-label">Department</label>
                    <input type="text" name="department" id="department" class="form-control ds-control {{ $editOthersMode ? '' : 'bg-light' }} @error('department') is-invalid @enderror"
                        value="{{ $editDepartment }}" placeholder="—"
                        @unless($editOthersMode) readonly @endunless @error('department') aria-invalid="true" aria-describedby="department_error" @enderror>
                    @error('department')<div id="department_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vehicle_type" class="ds-form-label">Vehicle Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="vehicle_type" id="vehicle_type" class="form-select ds-control @error('vehicle_type') is-invalid @enderror" required aria-required="true" @error('vehicle_type') aria-invalid="true" aria-describedby="vehicle_type_error" @enderror>
                        <option value="">Select</option>
                        @foreach($vehicleTypes as $vt)
                            <option value="{{ $vt->pk }}" {{ (old('vehicle_type', $vehiclePass->vehicle_type) == $vt->pk) ? 'selected' : '' }}>{{ $vt->vehicle_type }}</option>
                        @endforeach
                    </select>
                    @error('vehicle_type')<div id="vehicle_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vehicle_no" class="ds-form-label">Vehicle Number <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="vehicle_no" id="vehicle_no" class="form-control ds-control @error('vehicle_no') is-invalid @enderror"
                        value="{{ old('vehicle_no', $vehiclePass->vehicle_no) }}" placeholder="Enter Vehicle Number" required aria-required="true" maxlength="50" @error('vehicle_no') aria-invalid="true" aria-describedby="vehicle_no_error" @enderror>
                    @error('vehicle_no')<div id="vehicle_no_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Validity period</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="veh_card_valid_from" class="ds-form-label">Valid From <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="veh_card_valid_from" id="veh_card_valid_from"
                        class="form-control ds-control @error('veh_card_valid_from') is-invalid @enderror"
                        value="{{ old('veh_card_valid_from', $vehiclePass->veh_card_valid_from ? \Carbon\Carbon::parse($vehiclePass->veh_card_valid_from)->format('Y-m-d') : '') }}"
                        min="{{ now()->format('Y-m-d') }}"
                        required aria-required="true" @error('veh_card_valid_from') aria-invalid="true" aria-describedby="veh_card_valid_from_error" @enderror>
                    @error('veh_card_valid_from')<div id="veh_card_valid_from_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="vech_card_valid_to" class="ds-form-label">Valid To <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="vech_card_valid_to" id="vech_card_valid_to"
                        class="form-control ds-control @error('vech_card_valid_to') is-invalid @enderror"
                        value="{{ old('vech_card_valid_to', $vehiclePass->vech_card_valid_to ? \Carbon\Carbon::parse($vehiclePass->vech_card_valid_to)->format('Y-m-d') : '') }}"
                        min="{{ now()->format('Y-m-d') }}"
                        required aria-required="true" @error('vech_card_valid_to') aria-invalid="true" aria-describedby="vech_card_valid_to_error" @enderror>
                    @error('vech_card_valid_to')<div id="vech_card_valid_to_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Additional information</h2>
            <label for="doc_upload" class="ds-form-label">Ownership Documents</label>
            @php
                $docPath = $vehiclePass->doc_upload;
                $docExists = $docPath && \Storage::disk('public')->exists($docPath);
            @endphp
            @if($docExists)
                @php $ext = strtolower(pathinfo($docPath, PATHINFO_EXTENSION)); @endphp
                <div class="vehicle-pass-edit-current mb-2 position-relative d-inline-block">
                    <div class="vehicle-pass-preview-inner position-relative p-2 rounded border bg-light">
                        @if(in_array($ext, ['jpg','jpeg','png','gif']))
                            <img src="{{ asset('storage/' . $docPath) }}" alt="Current document" style="max-height:120px; border-radius:4px; display:block;">
                        @else
                            <div class="d-flex flex-column align-items-center justify-content-center p-2">
                                <i class="bi bi-file-earmark-text text-muted mb-1" aria-hidden="true"></i>
                                <span class="small text-break text-center">{{ basename($docPath) }}</span>
                            </div>
                        @endif
                        <a href="{{ asset('storage/' . $docPath) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary mt-2 w-100">View</a>
                    </div>
                </div>
            @elseif($docPath)
                <div class="ds-form-help mb-2">No file available in storage</div>
            @endif
            <div class="vehicle-pass-upload-zone position-relative" id="editDocUploadZone">
                <input type="file" name="doc_upload" id="doc_upload" class="visually-hidden @error('doc_upload') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png" aria-describedby="doc_upload_help @error('doc_upload')doc_upload_error @enderror" @error('doc_upload') aria-invalid="true" @enderror>
                <div class="vehicle-pass-upload-placeholder text-center" id="editDocPlaceholder">
                    <i class="bi bi-upload text-muted" aria-hidden="true"></i>
                    <p class="small mb-0 mt-1">Click to upload or drag and drop (optional - replace current)</p>
                    <span id="doc_upload_help" class="ds-form-help d-block">Allowed: PDF, JPG, PNG. Max size: 2 MB</span>
                </div>
                <div class="vehicle-pass-upload-preview d-none" id="editDocPreview">
                    <div class="vehicle-pass-preview-inner position-relative d-inline-block p-2 rounded border bg-white shadow-sm" style="min-width:200px; min-height:100px;">
                        <img src="" alt="Preview" class="d-none" id="editDocPreviewImg" style="max-height:120px; border-radius:4px;">
                        <div class="d-none flex-column align-items-center justify-content-center p-2" id="editDocFileNameWrap">
                            <i class="bi bi-file-earmark-text text-muted mb-1" aria-hidden="true"></i>
                            <p class="small text-muted mb-0 text-break text-center" id="editDocFileName"></p>
                        </div>
                        <button type="button" class="btn btn-danger btn-sm position-absolute rounded-circle shadow border border-2 border-white vehicle-pass-edit-remove" id="editDocRemove" aria-label="Remove" title="Remove"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>
            @error('doc_upload')<div id="doc_upload_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.security.vehicle_pass.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>

@push('styles')
<style>
/* Upload drop zone (was inline styles). The file input is visually hidden but
   still tabbable, so the zone carries the focus ring. */
#editDocUploadZone { min-height: 120px; border: 2px dashed var(--ds-line); border-radius: var(--ds-radius-2); padding: 1rem; cursor: pointer; background: var(--ds-surface-2); }
#editDocUploadZone:focus-within { border-color: var(--ds-primary); box-shadow: var(--ds-focus-ring); }
.vehicle-pass-edit-remove { top: -8px; right: -8px; width: 32px; height: 32px; padding: 0; z-index: 10; display: inline-flex; align-items: center; justify-content: center; }
</style>
@endpush
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    window.editVehiclePassLoggedInCapYmd = @json($idCardValidityCapYmd ?? null);
    window.editOthersLookupIdCardCapYmd = null;

    function editEffectiveIdCardCapYmd() {
        var emp = document.getElementById('applicant_type_employee');
        var gov = document.getElementById('applicant_type_government');
        if ((emp && emp.checked) || (gov && gov.checked)) {
            return window.editVehiclePassLoggedInCapYmd || null;
        }
        return window.editOthersLookupIdCardCapYmd || null;
    }

    // Others: ID card lookup (employee_master) + applicant type toggle (same behaviour as create)
    (function () {
        var applicantTypeEmployee = document.getElementById('applicant_type_employee');
        var applicantTypeOthers = document.getElementById('applicant_type_others');
        var applicantTypeGovernment = document.getElementById('applicant_type_government');
        var empMasterPkInput = document.getElementById('emp_master_pk');
        var currentUserEmployee = @json($currentUserEmployee ?? null);
        var idCardInput = document.getElementById('employee_id_card');
        var nameEl = document.getElementById('applicant_name');
        var desEl = document.getElementById('designation');
        var deptEl = document.getElementById('department');
        var validToInput = document.getElementById('vech_card_valid_to');
        var lookupHint = document.getElementById('editVehiclePassIdCardLookupHint');
        var othersLookupAbort = null;
        var lookupUrl = @json(route('admin.security.vehicle_pass.lookup.by_id_card'));

        function isEmployeeOrGovVehicle() {
            return (applicantTypeEmployee && applicantTypeEmployee.checked) || (applicantTypeGovernment && applicantTypeGovernment.checked);
        }

        function setEditLookupHint(message, kind) {
            if (!lookupHint) return;
            if (!message) {
                lookupHint.classList.add('d-none');
                lookupHint.textContent = '';
                lookupHint.classList.remove('text-success', 'text-danger', 'text-muted');
                return;
            }
            lookupHint.classList.remove('d-none', 'text-success', 'text-danger', 'text-muted');
            lookupHint.classList.add(kind === 'error' ? 'text-danger' : (kind === 'success' ? 'text-success' : 'text-muted'));
            lookupHint.textContent = message;
        }

        function setApplicantFieldsReadonly(readonly) {
            var ro = !!readonly;
            [idCardInput, nameEl, desEl, deptEl].forEach(function (el) {
                if (!el) return;
                el.readOnly = ro;
                if (ro) el.classList.add('bg-light');
                else el.classList.remove('bg-light');
            });
        }

        function applyEditOthersIdCardLookup() {
            if (!applicantTypeOthers || !applicantTypeOthers.checked) return;
            if (!idCardInput) return;
            var idVal = (idCardInput.value || '').trim();
            if (!idVal) {
                setEditLookupHint('', '');
                window.editOthersLookupIdCardCapYmd = null;
                if (typeof syncEditDateConstraints === 'function') syncEditDateConstraints();
                return;
            }
            if (othersLookupAbort) {
                try { othersLookupAbort.abort(); } catch (e) {}
            }
            othersLookupAbort = new AbortController();
            setEditLookupHint('Looking up employee…', 'muted');
            var url = lookupUrl + (lookupUrl.indexOf('?') >= 0 ? '&' : '?') + 'id_card_number=' + encodeURIComponent(idVal);
            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                signal: othersLookupAbort.signal
            }).then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
                .then(function (res) {
                    if (!res.ok || !res.body.success || !res.body.data) {
                        var msg = (res.body && res.body.message) ? res.body.message : 'Could not load details for this ID.';
                        setEditLookupHint(msg, 'error');
                        window.editOthersLookupIdCardCapYmd = null;
                        if (typeof syncEditDateConstraints === 'function') syncEditDateConstraints();
                        return;
                    }
                    var d = res.body.data;
                    if (idCardInput) idCardInput.value = d.employee_id_card || idVal;
                    if (nameEl) nameEl.value = d.applicant_name || '';
                    if (desEl) desEl.value = d.designation || '';
                    if (deptEl) deptEl.value = d.department || '';
                    if (empMasterPkInput && d.emp_master_pk) empMasterPkInput.value = String(d.emp_master_pk);
                    window.editOthersLookupIdCardCapYmd = d.id_card_valid_to || null;
                    var editValidToEl = document.getElementById('vech_card_valid_to');
                    if (editValidToEl && d.id_card_valid_to && (!editValidToEl.value || editValidToEl.value > d.id_card_valid_to)) {
                        editValidToEl.value = d.id_card_valid_to;
                    }
                    if (typeof syncEditDateConstraints === 'function') syncEditDateConstraints();
                    setEditLookupHint(
                        d.id_card_valid_to
                            ? 'Name, designation and department loaded. Pass dates cannot exceed ID card validity.'
                            : 'Name, designation and department loaded from employee master.',
                        'success'
                    );
                }).catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    setEditLookupHint('Request failed. Please try again.', 'error');
                });
        }

        function updateEditApplicantTypeFields() {
            if (isEmployeeOrGovVehicle()) {
                setEditLookupHint('', '');
                if (currentUserEmployee && empMasterPkInput) {
                    empMasterPkInput.value = String(currentUserEmployee.pk);
                    if (idCardInput) idCardInput.value = currentUserEmployee.emp_id || '';
                    if (nameEl) nameEl.value = currentUserEmployee.name || '';
                    if (desEl) desEl.value = currentUserEmployee.designation || '';
                    if (deptEl) deptEl.value = currentUserEmployee.department || '';
                } else if (empMasterPkInput) {
                    empMasterPkInput.value = '';
                    if (idCardInput) idCardInput.value = '';
                    if (nameEl) nameEl.value = '';
                    if (desEl) desEl.value = '';
                    if (deptEl) deptEl.value = '';
                }
                setApplicantFieldsReadonly(true);
                window.editOthersLookupIdCardCapYmd = null;
            } else {
                if (empMasterPkInput) empMasterPkInput.value = '';
                if (idCardInput) idCardInput.value = '';
                if (nameEl) nameEl.value = '';
                if (desEl) desEl.value = '';
                if (deptEl) deptEl.value = '';
                setApplicantFieldsReadonly(false);
                window.editOthersLookupIdCardCapYmd = null;
                setEditLookupHint('', '');
            }
            if (typeof syncEditDateConstraints === 'function') {
                syncEditDateConstraints();
            }
        }

        function initEditApplicantUiFromServer() {
            if (isEmployeeOrGovVehicle()) {
                setApplicantFieldsReadonly(true);
                window.editOthersLookupIdCardCapYmd = null;
            } else {
                setApplicantFieldsReadonly(false);
            }
            if (typeof syncEditDateConstraints === 'function') syncEditDateConstraints();
        }

        if (applicantTypeEmployee) applicantTypeEmployee.addEventListener('change', updateEditApplicantTypeFields);
        if (applicantTypeOthers) applicantTypeOthers.addEventListener('change', updateEditApplicantTypeFields);
        if (applicantTypeGovernment) applicantTypeGovernment.addEventListener('change', updateEditApplicantTypeFields);
        initEditApplicantUiFromServer();

        if (idCardInput) {
            idCardInput.addEventListener('blur', function () {
                if (applicantTypeOthers && applicantTypeOthers.checked) {
                    applyEditOthersIdCardLookup();
                } else {
                    setEditLookupHint('', '');
                }
            });
            idCardInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    if (applicantTypeOthers && applicantTypeOthers.checked) applyEditOthersIdCardLookup();
                }
            });
        }
    })();

    // Edit doc upload: click zone, preview, remove
    var editZone = document.getElementById('editDocUploadZone');
    var editInput = document.getElementById('doc_upload');
    var editPlaceholder = document.getElementById('editDocPlaceholder');
    var editPreview = document.getElementById('editDocPreview');
    var editPreviewImg = document.getElementById('editDocPreviewImg');
    var editFileName = document.getElementById('editDocFileName');
    var editRemove = document.getElementById('editDocRemove');
    if (editZone && editInput) {
        editZone.addEventListener('click', function(e) {
            if (!$(e.target).closest('#editDocRemove').length) editInput.click();
        });
        editInput.addEventListener('change', function() {
            var file = this.files[0];
            if (!file) return;
            var editFileNameWrap = document.getElementById('editDocFileNameWrap');
            if (file.type && file.type.indexOf('image/') === 0) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    editPreviewImg.src = e.target.result;
                    editPreviewImg.classList.remove('d-none');
                    if (editFileNameWrap) editFileNameWrap.classList.add('d-none');
                    editFileName.textContent = '';
                    editPlaceholder.classList.add('d-none');
                    editPreview.classList.remove('d-none');
                };
                reader.readAsDataURL(file);
            } else {
                editPreviewImg.classList.add('d-none');
                editPreviewImg.src = '';
                editFileName.textContent = file.name;
                if (editFileNameWrap) { editFileNameWrap.classList.remove('d-none'); editFileNameWrap.classList.add('d-flex'); }
                editPlaceholder.classList.add('d-none');
                editPreview.classList.remove('d-none');
            }
        });
    }
    if (editRemove) {
        editRemove.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (editInput) editInput.value = '';
            if (editPreviewImg) { editPreviewImg.src = ''; editPreviewImg.classList.add('d-none'); }
            if (editFileName) editFileName.textContent = '';
            var editFileNameWrap = document.getElementById('editDocFileNameWrap');
            if (editFileNameWrap) { editFileNameWrap.classList.add('d-none'); editFileNameWrap.classList.remove('d-flex'); }
            if (editPreview) editPreview.classList.add('d-none');
            if (editPlaceholder) editPlaceholder.classList.remove('d-none');
        });
    }

    // Date guards: block past dates and keep valid_to >= valid_from
    function getTodayYmdLocal() {
        var now = new Date();
        var tzOffsetMs = now.getTimezoneOffset() * 60000;
        return new Date(now.getTime() - tzOffsetMs).toISOString().slice(0, 10);
    }

    function syncEditDateConstraints() {
        var fromEl = document.getElementById('veh_card_valid_from');
        var toEl = document.getElementById('vech_card_valid_to');
        if (!fromEl || !toEl) return;
        var todayYmd = getTodayYmdLocal();
        fromEl.min = todayYmd;
        // End date must be >= start date (and also not in past).
        var minTo = todayYmd;
        if (fromEl.value) {
            minTo = (fromEl.value > todayYmd) ? fromEl.value : todayYmd;
        }
        toEl.min = minTo;

        if (fromEl.value && fromEl.value < todayYmd) {
            fromEl.value = '';
        }
        if (toEl.value && fromEl.value && toEl.value < fromEl.value) {
            toEl.value = '';
        } else         if (toEl.value && toEl.value < toEl.min) {
            toEl.value = '';
        }

        var capY = (typeof editEffectiveIdCardCapYmd === 'function') ? editEffectiveIdCardCapYmd() : null;
        if (capY && capY >= todayYmd) {
            fromEl.setAttribute('max', capY);
            toEl.setAttribute('max', capY);
            if (fromEl.value && fromEl.value > capY) {
                fromEl.value = '';
            }
            if (toEl.value && toEl.value > capY) {
                toEl.value = '';
            }
        } else {
            fromEl.removeAttribute('max');
            toEl.removeAttribute('max');
        }
    }

    syncEditDateConstraints();
    $('#veh_card_valid_from').on('change', syncEditDateConstraints);
    $('#vech_card_valid_to').on('change', syncEditDateConstraints);

    // Validate valid_to date is after valid_from
    $('#vech_card_valid_to').on('change', function() {
        var validFrom = new Date($('#veh_card_valid_from').val());
        var validTo = new Date($(this).val());
        if (validTo < validFrom) {
            if (typeof toastr !== 'undefined') toastr.error('Valid To date must be after or equal to Valid From date');
            $(this).val('');
        }
    });

    $('#vehiclePassForm').on('submit', function(e) {
        var validFrom = new Date($('#veh_card_valid_from').val());
        var validTo = new Date($('#vech_card_valid_to').val());
        if (validTo < validFrom) {
            e.preventDefault();
            if (typeof toastr !== 'undefined') toastr.error('Valid To date must be after or equal to Valid From date');
            return false;
        }
    });
});
</script>
@endpush
