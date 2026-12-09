@extends('admin.layouts.master')
@section('title', 'Generate New ID Card')
@section('content')
<div class="container-fluid family-idcard-create-page">
    <x-breadcrum title="Generate New ID Card"></x-breadcrum>
   
    @if(count($errors) > 0)
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
    <strong>Validation Error - </strong>
    <ul class="mb-0 mt-1">
        @foreach($errors->all() as $message)
        <li>{{ $message }}</li>
        @endforeach
    </ul>
   </div>
    @endif

    <form action="{{ route('admin.family_idcard.store') }}" method="POST" enctype="multipart/form-data" class="needs-validation" id="familyIdcardForm" novalidate>
        @csrf
    
        @php
            $familyIdcardContractualEmployeeOnly = $familyIdcardContractualEmployeeOnly ?? false;
        @endphp
        <!-- Employee Type: Permanent / Contractual (Permanent staff may choose either; Contractual-only accounts see Contractual only) -->
        <fieldset class="ds-form-section">
            <legend class="ds-form-section-title">Employee type</legend>
            @if($familyIdcardContractualEmployeeOnly)
                <p class="ds-form-help mt-0 mb-0">Your profile is classified as <strong>Contractual</strong>. You may submit this request only as <strong>Contractual Employee</strong>.</p>
                <input type="hidden" name="employee_type" value="Contractual Employee">
            @else
                <div class="d-flex flex-wrap gap-4 align-items-center">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="employee_type" id="emp_type_govt" value="Permanent Employee"
                               {{ old('employee_type', 'Permanent Employee') == 'Permanent Employee' ? 'checked' : '' }} required>
                        <label class="form-check-label" for="emp_type_govt">Permanent Employee</label>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="employee_type" id="emp_type_cont" value="Contractual Employee"
                               {{ old('employee_type') == 'Contractual Employee' ? 'checked' : '' }} required>
                        <label class="form-check-label" for="emp_type_cont">Contractual Employee</label>
                    </div>
                </div>
            @endif
        </fieldset>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Employee details</h2>

            @php
                $isPermanent = old('employee_type', 'Permanent Employee') === 'Permanent Employee';
                $defaultEmployeeId = $isPermanent ? ($defaultEmployeeIdPermanent ?? '') : ($defaultEmployeeIdContractual ?? '');
                $oldEmployeeId = old('employee_id', $defaultEmployeeId);
                $oldDesignation = old('designation', $defaultDesignation ?? '');
                $oldCardType = old('card_type', 'Family');
                $oldSection = old('section', $userDepartmentName ?? 'NIELIT');
            @endphp

            <div class="row g-3 mb-4" data-employee-id-permanent="{{ e($defaultEmployeeIdPermanent ?? '') }}" data-employee-id-contractual="{{ e($defaultEmployeeIdContractual ?? '') }}" data-designation="{{ e($defaultDesignation ?? '') }}">
                <div class="col-md-6">
                    <label for="employee_id" class="ds-form-label">Employee ID <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text"
                           name="employee_id"
                           id="employee_id"
                           class="form-control ds-control {{ $isPermanent ? 'bg-light' : '' }} @error('employee_id') is-invalid @enderror"
                           value="{{ $oldEmployeeId }}"
                           placeholder="Enter your ID Card No."
                           required
                           @if($isPermanent) readonly @endif aria-required="true" @error('employee_id') aria-invalid="true" aria-describedby="employee_id_error" @enderror>
                    <div id="fmlContractualLookupHint" class="ds-form-help d-none" role="status"></div>
                    <div class="mt-2 {{ $isPermanent ? 'd-none' : '' }}" id="fmlContractualNameWrap">
                        <label for="fml_contractual_employee_display_name" class="ds-form-label">Employee name <span class="fw-normal text-muted">(from master, not submitted)</span></label>
                        <input type="text"
                               class="form-control ds-control"
                               id="fml_contractual_employee_display_name"
                               readonly
                               autocomplete="off"
                               tabindex="-1"
                               placeholder="Enter Employee ID above — autofill on blur / Enter">
                    </div>
                    @error('employee_id')<div id="employee_id_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="designation" class="ds-form-label">Designation <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text"
                           name="designation"
                           id="designation"
                           class="form-control ds-control {{ $isPermanent ? 'bg-light' : '' }} @error('designation') is-invalid @enderror"
                           value="{{ $oldDesignation }}"
                           placeholder="Enter Designation."
                           required
                           @if($isPermanent) readonly @endif aria-required="true" @error('designation') aria-invalid="true" aria-describedby="designation_error" @enderror>
                    @error('designation')<div id="designation_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="card_type" class="ds-form-label">Card Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="card_type" id="card_type" class="form-select ds-control @error('card_type') is-invalid @enderror" required aria-required="true" @error('card_type') aria-invalid="true" aria-describedby="card_type_error" @enderror>
                        <option value="">Select The Card Type</option>
                        <option value="Family" selected >Family</option>
                          </select>
                    @error('card_type')<div id="card_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="section" class="ds-form-label">Section <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text"
                           name="section"
                           id="section"
                           class="form-control ds-control {{ $isPermanent ? 'bg-light' : '' }} @error('section') is-invalid @enderror"
                           value="{{ $oldSection }}"
                           placeholder="Enter Section"
                           required
                           @if($isPermanent) readonly @endif aria-required="true" @error('section') aria-invalid="true" aria-describedby="section_error" @enderror>
                    @error('section')<div id="section_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label for="group_photo" class="ds-form-label">Upload Group Photo <span class="ds-req" aria-hidden="true">*</span></label>
                    <div class="family-idcard-upload-zone position-relative" id="groupPhotoUploadZone">
                        <input type="file" name="group_photo" id="group_photo" class="visually-hidden @error('group_photo') is-invalid @enderror" accept=".jpeg,.jpg,.png" required aria-required="true" aria-describedby="group_photo_help @error('group_photo')group_photo_error @enderror" @error('group_photo') aria-invalid="true" @enderror>
                        <div class="family-idcard-upload-placeholder" id="groupPhotoPlaceholder">
                            <i class="material-icons material-symbols-rounded family-idcard-upload-icon">upload</i>
                            <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                            <span id="group_photo_help" class="ds-form-help">One photo for all family members. Allowed: JPG, PNG. Max size: 2 MB</span>
                        </div>
                        <div class="family-idcard-upload-preview d-none position-relative" id="groupPhotoPreview">
                            <img src="" alt="Group Photo Preview" class="family-idcard-preview-img" id="groupPhotoPreviewImg">
                            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 family-idcard-preview-remove" id="groupPhotoRemove" aria-label="Remove photo">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    @error('group_photo')<div id="group_photo_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>

        </div>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Family members</h2>
            <div class="d-flex justify-content-end mb-3">
                <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" id="addFamilyMemberBtn">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    Add Family Member
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered family-idcard-members-table mb-0" id="familyMembersTable">
                    <thead>
                        <tr>
                            <th style="width: 60px;">S.No.</th>
                            <th>Name <span class="ds-req" aria-hidden="true">*</span></th>
                            <th>Relation</th>
                            <th>DOB</th>
                            <th>Valid From</th>
                            <th>Valid To</th>
                            <th>Individual Photo <span class="ds-req" aria-hidden="true">*</span></th>
                            <th style="width: 70px;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="familyMembersBody">
                        @php
                            $relationOptions = ['Spouse', 'Son', 'Daughter', 'Father', 'Mother', 'Brother', 'Sister', 'Other'];
                        @endphp
                        <!-- First row -->
                        <tr class="family-member-row" data-row-index="0">
                            <td class="align-middle fw-medium row-sno">1</td>
                            <td class="align-middle">
                                <input type="text" name="members[0][name]" aria-label="Family member name" class="form-control ds-control  member-name @error('members.0.name') is-invalid @enderror" placeholder="Name" required aria-required="true" @error('members.0.name') aria-invalid="true" aria-describedby="members_0_name_error" @enderror>
                                @error('members.0.name')<div id="members_0_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </td>
                            <td class="align-middle">
                                <select name="members[0][relation]" aria-label="Relation" class="form-select ds-control form-select-sm">
                                    <option value="">Select Relation</option>
                                    @foreach($relationOptions as $opt)
                                        <option value="{{ $opt }}" {{ old('members.0.relation') == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="align-middle">
                                <input type="date" name="members[0][dob]" aria-label="Date of birth" class="form-control ds-control " placeholder="DOB">
                            </td>
                            <td class="align-middle">
                                <input type="date" name="members[0][valid_from]" aria-label="Valid from" class="form-control ds-control  valid-from-field" min="{{ date('Y-m-d') }}">
                            </td>
                            <td class="align-middle">
                                <input type="date" name="members[0][valid_to]" aria-label="Valid to" class="form-control ds-control ">
                            </td>
                            <td class="align-middle">
                                <div class="family-idcard-upload-zone-sm position-relative member-photo-cell" data-row="0">
                                    <input type="file" name="members[0][family_photo]" aria-label="Individual photo" class="visually-hidden member-photo-input" accept=".jpeg,.jpg,.png" required data-row="0" aria-required="true">
                                    <div class="family-idcard-upload-placeholder-sm" data-placeholder="0">
                                        <i class="bi bi-upload text-muted fs-5" aria-hidden="true"></i>
                                        <span class="small d-block mt-1">Upload</span>
                                        <span class="small text-muted d-block">JPG, PNG. Max 2 MB</span>
                                    </div>
                                    <div class="family-idcard-upload-preview-sm d-none position-relative" data-preview="0">
                                        <img src="" alt="Preview" class="member-preview-img" data-img="0" style="max-height:60px; border-radius:4px;">
                                        <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-0 p-0 member-photo-remove" style="width:22px; height:22px; font-size:14px; line-height:1; border-radius:50%;" data-row="0" aria-label="Remove">&times;</button>
                                    </div>
                                </div>
                            </td>
                            <td class="align-middle text-center">
                                <button type="button" class="btn btn-outline-danger btn-sm remove-member-btn" data-row="0" title="Remove row" aria-label="Remove row">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p id="noMembersMsg" class="ds-form-help mt-2 mb-0 d-none">Add at least one family member using the button above.</p>
        </div>

        <p class="ds-form-help mb-0">Fields marked <span class="ds-req" aria-hidden="true">*</span> are mandatory.</p>

        <div class="ds-form-footer">
            <a href="{{ route('admin.family_idcard.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>

<template id="familyMemberRowTemplate">
@verbatim
    <tr class="family-member-row" data-row-index="{{INDEX}}">
        <td class="align-middle fw-medium row-sno">{{SNO}}</td>
        <td class="align-middle">
            <input type="text" name="members[{{INDEX}}][name]" aria-label="Family member name" class="form-control ds-control  member-name" placeholder="Name" required aria-required="true">
        </td>
        <td class="align-middle">
            <select name="members[{{INDEX}}][relation]" aria-label="Relation" class="form-select ds-control form-select-sm member-relation">
                <option value="">Select Relation</option>
                <option value="Spouse">Spouse</option>
                <option value="Son">Son</option>
                <option value="Daughter">Daughter</option>
                <option value="Father">Father</option>
                <option value="Mother">Mother</option>
                <option value="Brother">Brother</option>
                <option value="Sister">Sister</option>
                <option value="Other">Other</option>
            </select>
        </td>
        <td class="align-middle">
            <input type="date" name="members[{{INDEX}}][dob]" aria-label="Date of birth" class="form-control ds-control ">
        </td>
        <td class="align-middle">
            <input type="date" name="members[{{INDEX}}][valid_from]" aria-label="Valid from" class="form-control ds-control  valid-from-field" min="{{ date('Y-m-d') }}">
        </td>
        <td class="align-middle">
            <input type="date" name="members[{{INDEX}}][valid_to]" aria-label="Valid to" class="form-control ds-control ">
        </td>
        <td class="align-middle">
            <div class="family-idcard-upload-zone-sm position-relative member-photo-cell" data-row="{{INDEX}}">
                <input type="file" name="members[{{INDEX}}][family_photo]" aria-label="Individual photo" class="visually-hidden member-photo-input" accept=".jpeg,.jpg,.png" required data-row="{{INDEX}}" aria-required="true">
                <div class="family-idcard-upload-placeholder-sm" data-placeholder="{{INDEX}}">
                    <i class="bi bi-upload text-muted fs-5" aria-hidden="true"></i>
                    <span class="small d-block mt-1">Upload</span>
                    <span class="small text-muted d-block">JPG, PNG. Max 2 MB</span>
                </div>
                <div class="family-idcard-upload-preview-sm d-none position-relative" data-preview="{{INDEX}}">
                    <img src="" alt="Preview" class="member-preview-img" data-img="{{INDEX}}" style="max-height:60px; border-radius:4px;">
                    <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-0 p-0 member-photo-remove" style="width:22px; height:22px; font-size:14px; line-height:1; border-radius:50%;" data-row="{{INDEX}}" aria-label="Remove">&times;</button>
                </div>
            </div>
        </td>
        <td class="align-middle text-center">
            <button type="button" class="btn btn-outline-danger btn-sm remove-member-btn" data-row="{{INDEX}}" title="Remove row" aria-label="Remove row">
                <i class="bi bi-trash" aria-hidden="true"></i>
            </button>
        </td>
    </tr>
@endverbatim
</template>

<style>
.family-idcard-upload-zone {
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
.family-idcard-upload-zone:hover {
    background-color: #eef4fc;
    border-color: #004384;
}
.family-idcard-upload-icon { font-size: 2.5rem !important; color: #6c757d; }
.family-idcard-upload-zone:hover .family-idcard-upload-icon { color: #004384; }
.family-idcard-upload-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 120px; }
.family-idcard-upload-preview {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 160px;
    padding: 0.5rem;
    position: relative;
}
.family-idcard-preview-img {
    max-width: 100%;
    max-height: 180px;
    object-fit: contain;
    border-radius: 0.375rem;
}
.family-idcard-preview-remove {
    width: 32px;
    height: 32px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    z-index: 2;
    border-radius: 50%;
    box-shadow: 0 1px 3px rgba(0,0,0,0.2);
}
.family-idcard-preview-remove:hover { background-color: #dc3545 !important; color: #fff; }
.family-idcard-upload-zone-sm {
    background-color: #f8f9fa;
    border: 2px dashed #dee2e6;
    border-radius: 0.375rem;
    padding: 0.5rem;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    min-height: 80px;
    min-width: 90px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.family-idcard-upload-zone-sm:hover {
    background-color: #eef4fc;
    border-color: #004384;
}
.family-idcard-upload-placeholder-sm { display: flex; flex-direction: column; align-items: center; justify-content: center; }
.family-idcard-upload-preview-sm { display: flex; align-items: center; justify-content: center; padding: 0.25rem; position: relative; min-height: 80px; }
.family-idcard-members-table thead tr { background: #122442; color: #fff; }
.family-idcard-members-table thead th { font-weight: 600; font-size: 0.8125rem; padding: 0.75rem 0.5rem; border: none; }
.family-idcard-members-table tbody td { padding: 0.5rem; vertical-align: middle; }
/* File inputs are visually hidden but tabbable; show focus on their drop zone. */
.family-idcard-upload-zone:focus-within,
.family-idcard-upload-zone-sm:focus-within { border-color: var(--ds-primary); box-shadow: var(--ds-focus-ring); }
/* Table auto-layout squeezes text cells next to date inputs; keep name and relation readable. */
.family-idcard-members-table .member-name { min-width: 10rem; }
.family-idcard-members-table select { min-width: 9rem; }
</style>

<script>
(function() {
    'use strict';

    var familyIdcardContractualOnly = @json($familyIdcardContractualEmployeeOnly ?? false);
    var familyCapPermanentYmd = @json($familyIdCardCapPermanentYmd ?? null);
    var familyCapContractualYmd = @json($familyIdCardCapContractualYmd ?? null);

    function currentFamilyIdCardCapYmd() {
        if (familyIdcardContractualOnly) {
            return familyCapContractualYmd;
        }
        var perm = document.getElementById('emp_type_govt');
        var cont = document.getElementById('emp_type_cont');
        if (cont && cont.checked) {
            return familyCapContractualYmd;
        }
        if (perm && perm.checked) {
            return familyCapPermanentYmd;
        }
        return familyCapPermanentYmd || familyCapContractualYmd;
    }

    function applyFamilyMemberIdCardDateCaps() {
        var cap = currentFamilyIdCardCapYmd();
        var nodes = document.querySelectorAll('#familyMembersBody input[name$="[valid_from]"], #familyMembersBody input[name$="[valid_to]"]');
        nodes.forEach(function (inp) {
            if (!cap) {
                inp.removeAttribute('max');
                return;
            }
            inp.setAttribute('max', cap);
            if (inp.value && inp.value > cap) {
                inp.value = '';
            }
        });
    }

    function fmlIsContractualMode() {
        if (familyIdcardContractualOnly) return true;
        var contRad = document.getElementById('emp_type_cont');
        return !!(contRad && contRad.checked);
    }

    // Employee type toggle: Contractual = editable employee fields; Permanent = locked defaults
    function toggleFmlApprovalAuthority() {
        var contRad = document.getElementById('emp_type_cont');
        if (!familyIdcardContractualOnly && !contRad) return;
        var empIdInp = document.getElementById('employee_id');
        var desigInp = document.getElementById('designation');
        var sectionInp = document.getElementById('section');
        var nameWrap = document.getElementById('fmlContractualNameWrap');
        var nameDisp = document.getElementById('fml_contractual_employee_display_name');
        var hint = document.getElementById('fmlContractualLookupHint');

        if (fmlIsContractualMode()) {
            if (empIdInp) { empIdInp.readOnly = false; empIdInp.classList.remove('bg-light'); }
            if (desigInp) { desigInp.readOnly = false; desigInp.classList.remove('bg-light'); }
            if (sectionInp) { sectionInp.readOnly = false; sectionInp.classList.remove('bg-light'); }
            if (nameWrap) nameWrap.classList.remove('d-none');
        } else {
            // Permanent: lock employee fields (non-editable)
            if (empIdInp) { empIdInp.readOnly = true; empIdInp.classList.add('bg-light'); }
            if (desigInp) { desigInp.readOnly = true; desigInp.classList.add('bg-light'); }
            if (sectionInp) { sectionInp.readOnly = true; sectionInp.classList.add('bg-light'); }
            if (nameWrap) nameWrap.classList.add('d-none');
            if (nameDisp) nameDisp.value = '';
            if (hint) {
                hint.textContent = '';
                hint.classList.add('d-none');
                hint.classList.remove('text-success', 'text-danger', 'text-muted');
            }
        }
        var row = document.querySelector('.row.g-3.mb-4[data-employee-id-permanent]');
        if (row && empIdInp && desigInp) {
            var idPerm = row.getAttribute('data-employee-id-permanent') || '';
            var idCont = row.getAttribute('data-employee-id-contractual') || '';
            var desig = row.getAttribute('data-designation') || '';
            if (fmlIsContractualMode()) {
                empIdInp.value = idCont;
                desigInp.value = desig;
            } else {
                empIdInp.value = idPerm;
                desigInp.value = desig;
            }
        }
    }
    if (!familyIdcardContractualOnly) {
        document.getElementById('emp_type_govt')?.addEventListener('change', function () {
            toggleFmlApprovalAuthority();
            applyFamilyMemberIdCardDateCaps();
        });
        document.getElementById('emp_type_cont')?.addEventListener('change', function () {
            toggleFmlApprovalAuthority();
            applyFamilyMemberIdCardDateCaps();
        });
    }
    toggleFmlApprovalAuthority();
    applyFamilyMemberIdCardDateCaps();

    // Contractual: autofill from employee_master and/or security_con_oth_id_apply (lookup endpoint)
    var fmlLookupAbort = null;
    var fmlLookupUrl = @json(route('admin.family_idcard.lookup.employee_by_id'));

    function setFmlLookupHint(message, kind) {
        var el = document.getElementById('fmlContractualLookupHint');
        if (!el) return;
        if (!message) {
            el.textContent = '';
            el.classList.add('d-none');
            el.classList.remove('text-success', 'text-danger', 'text-muted');
            return;
        }
        el.classList.remove('d-none', 'text-success', 'text-danger', 'text-muted');
        el.classList.add(kind === 'error' ? 'text-danger' : (kind === 'success' ? 'text-success' : 'text-muted'));
        el.textContent = message;
    }

    function applyFmlContractualEmployeeLookup() {
        if (!fmlIsContractualMode()) return;
        var idInp = document.getElementById('employee_id');
        var desig = document.getElementById('designation');
        var section = document.getElementById('section');
        var nameDisp = document.getElementById('fml_contractual_employee_display_name');
        if (!idInp) return;
        var idVal = (idInp.value || '').trim();
        if (!idVal) {
            setFmlLookupHint('', '');
            if (nameDisp) nameDisp.value = '';
            return;
        }
        if (fmlLookupAbort) {
            try { fmlLookupAbort.abort(); } catch (e) {}
        }
        fmlLookupAbort = new AbortController();
        setFmlLookupHint('Looking up employee…', 'muted');
        var url = fmlLookupUrl + (fmlLookupUrl.indexOf('?') >= 0 ? '&' : '?') + 'employee_id=' + encodeURIComponent(idVal);
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            signal: fmlLookupAbort.signal
        }).then(function (r) {
            return r.json().then(function (body) { return { ok: r.ok, body: body }; });
        }).then(function (res) {
            if (!res.ok || !res.body.success || !res.body.data) {
                var msg = (res.body && res.body.message) ? res.body.message : 'No match in employee master or contractual ID applications.';
                setFmlLookupHint(msg, 'error');
                if (nameDisp) nameDisp.value = '';
                return;
            }
            var d = res.body.data;
            if (nameDisp) nameDisp.value = d.employee_name || '';
            if (desig) desig.value = d.designation || '';
            if (section && d.department) section.value = d.department;
            if (d.emp_id && idInp) idInp.value = d.emp_id;
            setFmlLookupHint('Name and designation loaded (employee master or contractual ID application). You can edit before save.', 'success');
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            setFmlLookupHint('Lookup failed. Try again.', 'error');
        });
    }

    var empIdForLookup = document.getElementById('employee_id');
    if (empIdForLookup) {
        empIdForLookup.addEventListener('blur', function () {
            if (fmlIsContractualMode()) {
                applyFmlContractualEmployeeLookup();
            }
        });
        empIdForLookup.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (fmlIsContractualMode()) {
                    applyFmlContractualEmployeeLookup();
                }
            }
        });
    }

    var tbody = document.getElementById('familyMembersBody');
    var addBtn = document.getElementById('addFamilyMemberBtn');
    var template = document.getElementById('familyMemberRowTemplate');
    var rowIndex = 1;

    function updateRowNumbers() {
        var rows = tbody.querySelectorAll('.family-member-row');
        rows.forEach(function(row, i) {
            row.setAttribute('data-row-index', i);
            var sno = row.querySelector('.row-sno');
            if (sno) sno.textContent = i + 1;
            row.querySelectorAll('[name]').forEach(function(inp) {
                var name = inp.getAttribute('name');
                if (name) {
                    name = name.replace(/members\[\d+\]/, 'members[' + i + ']');
                    inp.setAttribute('name', name);
                }
            });
            row.querySelectorAll('.member-photo-input, .member-photo-cell, [data-placeholder], [data-preview], .member-preview-img, .member-photo-remove, .remove-member-btn').forEach(function(el) {
                if (el.hasAttribute('data-row')) el.setAttribute('data-row', i);
                if (el.getAttribute('data-placeholder') !== null) el.setAttribute('data-placeholder', i);
                if (el.getAttribute('data-preview') !== null) el.setAttribute('data-preview', i);
                if (el.getAttribute('data-img') !== null) el.setAttribute('data-img', i);
            });
        });
    }

    function addRow() {
        var html = template.innerHTML
            .replace(/\{\{INDEX\}\}/g, rowIndex)
            .replace(/\{\{SNO\}\}/g, rowIndex + 1);
        tbody.insertAdjacentHTML('beforeend', html);
        rowIndex++;
        updateRowNumbers();
        bindRowEvents(tbody.querySelector('.family-member-row:last-child'));
    }

    function bindRowEvents(row) {
        if (!row) return;
        var idx = row.getAttribute('data-row-index');
        var photoCell = row.querySelector('.member-photo-cell');
        var input = row.querySelector('.member-photo-input');
        var placeholder = row.querySelector('[data-placeholder="' + idx + '"]');
        var preview = row.querySelector('[data-preview="' + idx + '"]');
        var img = row.querySelector('.member-preview-img[data-img="' + idx + '"]');
        var removePhotoBtn = row.querySelector('.member-photo-remove');
        var removeRowBtn = row.querySelector('.remove-member-btn');
        var nameInput = row.querySelector('.member-name');
        var dobInput = row.querySelector('input[name^="members"][name$="[dob]"]');
        var fromField = row.querySelector('.valid-from-field');
        var toField = row.querySelector('input[name^="members"][name$="[valid_to]"]');

        // Real-time duplicate checking for member name
        if (nameInput) {
            nameInput.addEventListener('blur', function() {
                var currentName = this.value.trim().toLowerCase();
                var isDuplicate = false;
                
                if (currentName) {
                    var allNameInputs = tbody.querySelectorAll('.member-name');
                    var nameCount = 0;
                    allNameInputs.forEach(function(inp) {
                        if (inp.value.trim().toLowerCase() === currentName) {
                            nameCount++;
                        }
                    });
                    isDuplicate = nameCount > 1;
                }
                
                if (isDuplicate) {
                    this.classList.add('is-invalid');
                    if (!this.nextElementSibling || !this.nextElementSibling.classList.contains('duplicate-warning')) {
                        var warning = document.createElement('div');
                        warning.className = 'ds-field-error duplicate-warning';
                        warning.textContent = 'This family member already exists in the list.';
                        this.parentNode.appendChild(warning);
                    }
                } else {
                    this.classList.remove('is-invalid');
                    var warning = this.parentNode.querySelector('.duplicate-warning');
                    if (warning) warning.remove();
                }
            });
        }

        // Age validation: block members younger than 13 years
        if (dobInput) {
            dobInput.addEventListener('change', function() {
                var val = this.value;
                if (!val) return;
                var dob = new Date(val);
                if (isNaN(dob.getTime())) return;
                var today = new Date();
                var thirteenYearsAgo = new Date(today.getFullYear() - 13, today.getMonth(), today.getDate());

                // If DOB is after (greater than) "13 years ago", member is younger than 13
                if (dob > thirteenYearsAgo) {
                    this.value = '';
                    this.classList.add('is-invalid');
                    var msg = 'Family members younger than 13 years do not require a separate ID card.';
                    if (!this.nextElementSibling || !this.nextElementSibling.classList.contains('age-warning')) {
                        var warning = document.createElement('div');
                        warning.className = 'ds-field-error age-warning';
                        warning.textContent = msg;
                        this.parentNode.appendChild(warning);
                    } else {
                        this.nextElementSibling.textContent = msg;
                    }
                } else {
                    this.classList.remove('is-invalid');
                    var warning = this.parentNode.querySelector('.age-warning');
                    if (warning) warning.remove();
                }
            });
        }

        // Valid From / Valid To validation (per row)
        (function() {
            var today = new Date().toISOString().split('T')[0];

            if (fromField) {
                // Ensure min is today
                fromField.setAttribute('min', today);

                // If there is already a value (old input), enforce min and sync Valid To
                if (fromField.value && fromField.value < today) {
                    fromField.value = today;
                }

                fromField.addEventListener('change', function() {
                    var fromVal = this.value;
                    if (fromVal && fromVal < today) {
                        this.value = today;
                        fromVal = today;
                    }
                    this.classList.remove('is-invalid');
                    this.setCustomValidity('');

                    if (toField) {
                        // Update min for Valid To
                        toField.setAttribute('min', fromVal || today);
                        if (toField.value && toField.value < (fromVal || today)) {
                            toField.value = '';
                            toField.classList.add('is-invalid');
                            toField.setCustomValidity('Valid To cannot be earlier than Valid From.');
                        } else {
                            toField.classList.remove('is-invalid');
                            toField.setCustomValidity('');
                        }
                    }
                });
            }

            if (toField) {
                // Initial min when row is bound
                var initialMin = fromField && fromField.value ? fromField.value : today;
                toField.setAttribute('min', initialMin);

                toField.addEventListener('change', function() {
                    var toVal = this.value;
                    var minVal = fromField && fromField.value ? fromField.value : today;
                    if (toVal && toVal < minVal) {
                        this.value = '';
                        this.classList.add('is-invalid');
                        this.setCustomValidity('Valid To cannot be earlier than Valid From.');
                    } else {
                        this.classList.remove('is-invalid');
                        this.setCustomValidity('');
                    }
                });
            }
        })();

        if (photoCell) {
            photoCell.addEventListener('click', function(e) {
                if (e.target.closest('.member-photo-remove')) return;
                if (input) input.click();
            });
        }
        if (input) {
            input.addEventListener('change', function() {
                var file = this.files[0];
                if (!file) return;
                
                // Check for GIF files and reject them
                if (file.type === 'image/gif' || file.name.toLowerCase().endsWith('.gif')) {
                    alert('GIF files are not allowed. Please upload JPG or PNG images only.');
                    this.value = '';
                    if (placeholder) placeholder.classList.remove('d-none');
                    if (preview) preview.classList.add('d-none');
                    if (img) img.src = '';
                    return;
                }
                
                if (!file.type.match(/^image\//)) return;
                var reader = new FileReader();
                reader.onload = function(e) {
                    if (img) img.src = e.target.result;
                    if (placeholder) placeholder.classList.add('d-none');
                    if (preview) preview.classList.remove('d-none');
                };
                reader.readAsDataURL(file);
            });
        }
        if (removePhotoBtn) {
            removePhotoBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (placeholder) placeholder.classList.remove('d-none');
                if (preview) preview.classList.add('d-none');
                if (img) img.src = '';
                if (input) input.value = '';
            });
        }
        if (removeRowBtn) {
            removeRowBtn.addEventListener('click', function() {
                var rows = tbody.querySelectorAll('.family-member-row');
                if (rows.length <= 1) return;
                row.remove();
                updateRowNumbers();
            });
        }
    }

    addBtn.addEventListener('click', addRow);

    // Apply date restrictions to Valid From / Valid To fields
    function applyDateRestrictions() {
        var today = new Date().toISOString().split('T')[0];
        var rows = tbody.querySelectorAll('.family-member-row');

        rows.forEach(function(row) {
            var fromField = row.querySelector('.valid-from-field');
            var toField = row.querySelector('input[name^="members"][name$="[valid_to]"]');

            if (fromField) {
                fromField.setAttribute('min', today);
                fromField.addEventListener('change', function() {
                    var fromVal = this.value;
                    if (fromVal && fromVal < today) {
                        this.value = today;
                        fromVal = today;
                    }
                    this.classList.remove('is-invalid');
                    this.setCustomValidity('');

                    // When Valid From changes, enforce min on Valid To
                    if (toField) {
                        toField.setAttribute('min', fromVal || today);
                        if (toField.value && toField.value < fromVal) {
                            // Clear invalid Valid To immediately
                            toField.value = '';
                            toField.classList.add('is-invalid');
                            toField.setCustomValidity('Valid To cannot be earlier than Valid From.');
                        } else {
                            toField.classList.remove('is-invalid');
                            toField.setCustomValidity('');
                        }
                    }
                });

                // Ensure initial min for Valid To (in case Valid From already has a value from old input)
                if (toField) {
                    var initialFrom = fromField.value || today;
                    toField.setAttribute('min', initialFrom);
                }
            }

            if (toField) {
                toField.addEventListener('change', function() {
                    var toVal = this.value;
                    var minVal = fromField && fromField.value ? fromField.value : today;
                    if (toVal && toVal < minVal) {
                        // Reset and mark invalid; user cannot keep a date earlier than Valid From
                        this.value = '';
                        this.classList.add('is-invalid');
                        this.setCustomValidity('Valid To cannot be earlier than Valid From.');
                    } else {
                        this.classList.remove('is-invalid');
                        this.setCustomValidity('');
                    }
                });
            }
        });
    }
    
    // Apply date restrictions on page load
    applyDateRestrictions();
    applyFamilyMemberIdCardDateCaps();

    // Reapply restrictions after adding new rows
    var originalAddRow = addRow;
    addRow = function() {
        originalAddRow();
        applyDateRestrictions();
        applyFamilyMemberIdCardDateCaps();
    };

    // Group photo: preview and remove
    var groupZone = document.getElementById('groupPhotoUploadZone');
    var groupInput = document.getElementById('group_photo');
    var groupPlaceholder = document.getElementById('groupPhotoPlaceholder');
    var groupPreview = document.getElementById('groupPhotoPreview');
    var groupPreviewImg = document.getElementById('groupPhotoPreviewImg');
    var groupRemove = document.getElementById('groupPhotoRemove');
    if (groupZone && groupInput) {
        groupZone.addEventListener('click', function(e) {
            if (e.target.closest('.family-idcard-preview-remove')) return;
            groupInput.click();
        });
        groupZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.style.borderColor = '#004384';
            this.style.backgroundColor = '#eef4fc';
        });
        groupZone.addEventListener('dragleave', function(e) {
            e.preventDefault();
            this.style.borderColor = '';
            this.style.backgroundColor = '';
        });
        groupZone.addEventListener('drop', function(e) {
            e.preventDefault();
            this.style.borderColor = '';
            this.style.backgroundColor = '';
            var files = e.dataTransfer.files;
            if (files.length) {
                groupInput.files = files;
                var file = files[0];
                if (file && file.type.match(/^image\//)) {
                    var reader = new FileReader();
                    reader.onload = function(ev) {
                        if (groupPreviewImg) groupPreviewImg.src = ev.target.result;
                        if (groupPlaceholder) groupPlaceholder.classList.add('d-none');
                        if (groupPreview) groupPreview.classList.remove('d-none');
                    };
                    reader.readAsDataURL(file);
                }
            }
        });
    }
    if (groupInput) {
        groupInput.addEventListener('change', function() {
            var file = this.files[0];
            if (!file || !file.type.match(/^image\//)) return;
            var reader = new FileReader();
            reader.onload = function(e) {
                if (groupPreviewImg) groupPreviewImg.src = e.target.result;
                if (groupPlaceholder) groupPlaceholder.classList.add('d-none');
                if (groupPreview) groupPreview.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        });
    }
    if (groupRemove) {
        groupRemove.addEventListener('click', function(e) {
            e.stopPropagation();
            if (groupPlaceholder) groupPlaceholder.classList.remove('d-none');
            if (groupPreview) groupPreview.classList.add('d-none');
            if (groupPreviewImg) groupPreviewImg.src = '';
            if (groupInput) groupInput.value = '';
        });
    }

    // Initial bind for first row
    var firstRow = tbody.querySelector('.family-member-row');
    if (firstRow) bindRowEvents(firstRow);

    // Function to check for duplicate family members
    function checkDuplicateMembers() {
        var rows = tbody.querySelectorAll('.family-member-row');
        var names = [];
        var duplicates = [];
        
        rows.forEach(function(row) {
            var nameInput = row.querySelector('.member-name');
            if (nameInput && nameInput.value.trim()) {
                var name = nameInput.value.trim().toLowerCase();
                if (names.includes(name) && !duplicates.includes(name)) {
                    duplicates.push(name);
                }
                names.push(name);
            }
        });
        
        return duplicates;
    }

    // Function to display duplicate error
    function displayDuplicateError(duplicates) {
        // Remove any existing error
        var existingError = document.getElementById('duplicateMembersError');
        if (existingError) existingError.remove();
        
        if (duplicates.length > 0) {
            var errorMsg = 'Duplicate family member(s) found: ' + duplicates.map(function(n) {
                return n.charAt(0).toUpperCase() + n.slice(1);
            }).join(', ') + '. Please ensure each family member is added only once.';
            
            var errorDiv = document.createElement('div');
            errorDiv.id = 'duplicateMembersError';
            errorDiv.className = 'alert alert-danger alert-dismissible fade show mt-3';
            errorDiv.innerHTML = '<button type="button" class="btn-close" data-bs-dismiss="alert"></button><strong>Validation Error - </strong>' + errorMsg;
            
            var form = document.getElementById('familyIdcardForm');
            form.insertBefore(errorDiv, form.firstChild);
            
            // Scroll to error
            errorDiv.scrollIntoView({ behavior: 'smooth' });
        }
    }

    // Form submit: ensure at least one member, no duplicates, and no under-13 members
    document.getElementById('familyIdcardForm').addEventListener('submit', function(e) {
        var rows = tbody.querySelectorAll('.family-member-row');
        if (rows.length === 0) {
            e.preventDefault();
            document.getElementById('noMembersMsg').classList.remove('d-none');
            return;
        }
        
        // Check for duplicates
        var duplicates = checkDuplicateMembers();
        if (duplicates.length > 0) {
            e.preventDefault();
            displayDuplicateError(duplicates);
            return;
        }

        // Block members younger than 13 years (server also validates)
        var underAge = false;
        var today = new Date();
        var thirteenYearsAgo = new Date(today.getFullYear() - 13, today.getMonth(), today.getDate());
        var dobInputs = tbody.querySelectorAll('input[name^="members"][name$="[dob]"]');
        dobInputs.forEach(function(input) {
            if (!input.value) return;
            var dob = new Date(input.value);
            if (isNaN(dob.getTime())) return;
            if (dob > thirteenYearsAgo) {
                underAge = true;
                input.classList.add('is-invalid');
                if (!input.nextElementSibling || !input.nextElementSibling.classList.contains('age-warning')) {
                    var warning = document.createElement('div');
                    warning.className = 'ds-field-error age-warning';
                    warning.textContent = 'Family members younger than 13 years do not require a separate ID card.';
                    input.parentNode.appendChild(warning);
                }
            }
        });
        if (underAge) {
            e.preventDefault();
            return;
        }
        
        var groupInput = document.getElementById('group_photo');
        if (groupInput && (!groupInput.files || !groupInput.files.length)) {
            e.preventDefault();
            groupInput.reportValidity();
        }
    });
})();

(function() {
    window.addEventListener('load', function() {
        var form = document.getElementById('familyIdcardForm');
        if (form) {
            form.addEventListener('submit', function(event) {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        }
    });
})();
</script>
@endsection
