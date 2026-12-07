@extends('admin.layouts.master')
@section('title', 'Request For Duplicate ID Card - Sargam')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="{{ isset($edit_id) ? 'Edit Duplicate ID Card Request' : 'Request For Duplicate ID Card' }}"></x-breadcrum>

    <form action="{{ isset($edit_id) ? route('admin.duplicate_idcard.update', $edit_id) : route('admin.duplicate_idcard.store') }}" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
        @csrf
        @if(isset($edit_id))
            @method('POST')
            <input type="hidden" id="dup_stored_payment_receipt" value="{{ !empty($existing_docs['payment_receipt'] ?? null) ? '1' : '0' }}" autocomplete="off">
        @endif

            @if(isset($edit_id))
                <div class="alert alert-info mb-3" role="alert">
                    <strong>Note:</strong> In edit mode, only "Reason for Duplicate Card" and supporting documents can be modified. Other fields are read-only.
                </div>
            @endif

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">ID card details</h2>
            <div class="row g-3 align-items-start">
                @php
                    $lockedType = $lockedIdCardType ?? null;
                    $selectedType = old('id_card_type', $data['id_card_type'] ?? ($lockedType ?: ''));
                @endphp
                <div class="col-md-4">
                    <label for="id_card_type" class="ds-form-label">ID Card Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="id_card_type" id="id_card_type" class="form-select ds-control @error('id_card_type') is-invalid @enderror" {{ isset($edit_id) ? 'disabled' : 'required' }} aria-required="true" aria-describedby="id_card_type_help @error('id_card_type')id_card_type_error @enderror" @error('id_card_type') aria-invalid="true" @enderror>
                        <option value="" disabled>--Select--</option>
                        <option value="Permanent" {{ $selectedType==='Permanent' ? 'selected':'' }} @if($lockedType === 'Contractual') disabled @endif>Permanent</option>
                        <option value="Contractual" {{ $selectedType==='Contractual' ? 'selected':'' }} @if($lockedType === 'Permanent') disabled @endif>Contractual</option>
                        {{--<option value="Family" {{ old('id_card_type', $data['id_card_type'] ?? '')==='Family' ? 'selected':'' }}>Family</option> --}}
                    </select>
                    @if($lockedType)
                        <div id="id_card_type_help" class="ds-form-help">Allowed type: <strong>{{ $lockedType }}</strong></div>
                    @endif
                    @error('id_card_type')<div id="id_card_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label for="id_card_number" class="ds-form-label">ID Card Number <span class="ds-req" aria-hidden="true">*</span></label>
                    <div class="input-group">
                        <input type="text" name="id_card_number" id="id_card_number" class="form-control ds-control @error('id_card_number') is-invalid @enderror" value="{{ old('id_card_number', $data['id_card_number'] ?? '') }}" placeholder="Enter ID Card Number" {{ isset($edit_id) ? 'readonly' : 'required' }} aria-required="true" aria-describedby="id_card_number_help3 id_card_number_help2 id_card_number_help @error('id_card_number')id_card_number_error @enderror" @error('id_card_number') aria-invalid="true" @enderror>
                        @if(!isset($edit_id))
                            <button type="button" class="btn btn-outline-primary" id="btnFetchByCard">Fetch</button>
                        @endif
                    </div>
                    @error('id_card_number')<div id="id_card_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    <div id="id_card_number_help" class="ds-form-help">For <strong>Permanent</strong>, your current ID card number is filled automatically when on file (you can change it).</div>
                    <div id="id_card_number_help2" class="ds-form-help">Otherwise enter the number and click <strong>Fetch</strong> to load details.</div>
                    @if(!empty($userDepartmentName))
                        <div id="id_card_number_help3" class="ds-form-help">You may request a duplicate only for staff in <strong>your department</strong>: <strong>{{ $userDepartmentName }}</strong>. Another department’s card number will be rejected.</div>
                    @endif
                </div>

                <div class="col-md-4">
                    <label for="dup_photo" class="ds-form-label">Upload Photo <span class="ds-req" aria-hidden="true">*</span></label>
                    @if(isset($edit_id))
                        @php
                            $photoPath = $data['photo_path'] ?? null;
                            $photoExists = $photoPath && \Storage::disk('public')->exists($photoPath);
                        @endphp
                        @if($photoExists)
                            <a href="{{ asset('storage/' . $photoPath) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary d-block mb-2">View Current Photo</a>
                        @else
                            <div class="ds-form-help mb-2">No file available in storage</div>
                        @endif
                        <input id="dup_photo" type="file" name="photo" class="form-control ds-control @error('photo') is-invalid @enderror" accept=".jpeg,.jpg,.png,.gif" aria-required="true" aria-describedby="dup_photo_help @error('photo')dup_photo_error @enderror" @error('photo') aria-invalid="true" @enderror>
                        <div id="dup_photo_help" class="ds-form-help">Leave empty to keep current. Allowed: JPG, PNG, GIF. Max size: 2 MB</div>
                    @else
                        <input type="file" name="photo" id="dup_photo" class="form-control ds-control @error('photo') is-invalid @enderror" accept=".jpeg,.jpg,.png,.gif" required aria-required="true" aria-describedby="dup_photo_help2 @error('photo')dup_photo_error @enderror" @error('photo') aria-invalid="true" @enderror>
                        <div id="dup_photo_help2" class="ds-form-help">Allowed: JPG, PNG, GIF. Max size: 2 MB</div>
                    @endif
                    @error('photo')<div id="dup_photo_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label for="dup_id_proof" class="ds-form-label">ID Proof <span class="ds-req" aria-hidden="true">*</span></label>
                    <select id="dup_id_proof" name="id_proof" class="form-select ds-control @error('id_proof') is-invalid @enderror" required aria-required="true" @error('id_proof') aria-invalid="true" aria-describedby="dup_id_proof_error" @enderror>
                        @foreach($idProofOptions as $k => $label)
                            <option value="{{ $k }}" {{ (int)old('id_proof', $data['id_proof'] ?? 1)===(int)$k ? 'selected':'' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('id_proof')<div id="dup_id_proof_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label for="dup_aadhar_doc" class="ds-form-label">Upload Aadhar Copy <span class="ds-req" aria-hidden="true">*</span></label>
                    @if(isset($edit_id))
                        @php
                            $aadharDoc = $existing_docs['aadhar_doc'] ?? null;
                            $aadharPath = $aadharDoc ? 'idcard/dup_docs/' . $aadharDoc : null;
                            $aadharExists = $aadharPath && \Storage::disk('public')->exists($aadharPath);
                        @endphp
                        @if($aadharExists)
                            <a href="{{ asset('storage/' . $aadharPath) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary d-block mb-2">View Current Document</a>
                        @elseif($aadharDoc)
                            <div class="ds-form-help mb-2">No file available in storage</div>
                        @endif
                        <input id="dup_aadhar_doc" type="file" name="aadhar_doc" class="form-control ds-control @error('aadhar_doc') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_aadhar_doc_help @error('aadhar_doc')dup_aadhar_doc_error @enderror" @error('aadhar_doc') aria-invalid="true" @enderror>
                        <div id="dup_aadhar_doc_help" class="ds-form-help">Leave empty to keep current. Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @else
                        <input type="file" name="aadhar_doc" id="dup_aadhar_doc" class="form-control ds-control @error('aadhar_doc') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" required aria-required="true" aria-describedby="dup_aadhar_doc_help2 @error('aadhar_doc')dup_aadhar_doc_error @enderror" @error('aadhar_doc') aria-invalid="true" @enderror>
                        <div id="dup_aadhar_doc_help2" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @endif
                    @error('aadhar_doc')<div id="dup_aadhar_doc_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                {{-- Contractual-specific fields: Section & Approval Authority --}}
                @php
                    $sectionStored = old('section', $data['section'] ?? $userDepartmentName ?? '');
                @endphp
                <div class="col-md-4 contractual-only" style="display:none;">
                    <label for="section_contractual" class="ds-form-label">Section</label>
                    <select id="section_contractual" class="form-select ds-control @error('section') is-invalid @enderror" @if(isset($edit_id)) name="" disabled @else name="section" @endif @error('section') aria-invalid="true" aria-describedby="section_error" @enderror>
                        <option value="">--Select--</option>
                        @if(!empty($userDepartmentName))
                            <option value="{{ $userDepartmentName }}" {{ (string) $sectionStored === (string) $userDepartmentName ? 'selected' : '' }}>{{ $userDepartmentName }}</option>
                        @endif
                        @if($sectionStored !== '' && (string) $sectionStored !== (string) ($userDepartmentName ?? ''))
                            <option value="{{ $sectionStored }}" selected>{{ $sectionStored }}</option>
                        @endif
                    </select>
                    @if(isset($edit_id) && $sectionStored !== '')
                        <input type="hidden" name="section" value="{{ $sectionStored }}">
                    @endif
                    @error('section')<div id="section_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                @php
                    $approverStored = old('approval_authority', $data['approval_authority'] ?? '');
                @endphp
                <div class="col-md-4 contractual-only" style="display:none;">
                    <label for="approval_authority_contractual" class="ds-form-label">Approval Authority <span class="ds-req" aria-hidden="true">*</span></label>
                    <select id="approval_authority_contractual" class="form-select ds-control @error('approval_authority') is-invalid @enderror" @if(isset($edit_id)) name="" disabled @else name="approval_authority" @endif aria-required="true" @error('approval_authority') aria-invalid="true" aria-describedby="approval_authority_error" @enderror>
                        <option value="">--Select--</option>
                        @foreach($approvalAuthorityEmployees ?? [] as $emp)
                            @php $empName = trim(($emp->first_name ?? '') . ' ' . ($emp->last_name ?? '')); @endphp
                            <option value="{{ $emp->pk }}" {{ (string) $approverStored === (string) $emp->pk ? 'selected' : '' }}>
                                {{ $empName }}{{ $emp->designation ? ' (' . $emp->designation->designation_name . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if(isset($edit_id) && $approverStored !== '' && $approverStored !== null)
                        <input type="hidden" name="approval_authority" value="{{ $approverStored }}">
                    @endif
                    @error('approval_authority')<div id="approval_authority_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

            </div>
        </div>
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Employee details</h2>
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    <label for="employee_name" class="ds-form-label">Employee Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="employee_name" id="employee_name" class="form-control ds-control @error('employee_name') is-invalid @enderror" value="{{ old('employee_name', $data['employee_name'] ?? ($me?->first_name ? trim(($me->first_name ?? '').' '.($me->last_name ?? '')) : '')) }}" {{ isset($edit_id) ? 'readonly' : 'required' }} aria-required="true" @error('employee_name') aria-invalid="true" aria-describedby="employee_name_error" @enderror>
                    @error('employee_name')<div id="employee_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="designation" class="ds-form-label">Designation</label>
                    <input type="text" name="designation" id="designation" class="form-control ds-control @error('designation') is-invalid @enderror" value="{{ old('designation', $data['designation'] ?? ($me?->designation?->designation_name ?? '')) }}" {{ isset($edit_id) ? 'readonly' : '' }} @error('designation') aria-invalid="true" aria-describedby="designation_error" @enderror>
                    @error('designation')<div id="designation_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="date_of_birth" class="ds-form-label">Date Of Birth</label>
                    <input type="date" name="date_of_birth" id="date_of_birth" class="form-control ds-control @error('date_of_birth') is-invalid @enderror" value="{{ old('date_of_birth', $data['date_of_birth'] ?? ($me?->dob ?? '')) }}" {{ isset($edit_id) ? 'readonly' : '' }} @error('date_of_birth') aria-invalid="true" aria-describedby="date_of_birth_error" @enderror>
                    @error('date_of_birth')<div id="date_of_birth_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="blood_group" class="ds-form-label">Blood Group <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="blood_group" id="blood_group" class="form-select ds-control @error('blood_group') is-invalid @enderror" {{ isset($edit_id) ? 'disabled' : 'required' }} aria-required="true" @error('blood_group') aria-invalid="true" aria-describedby="blood_group_error" @enderror>
                        <option value="">--Select--</option>
                        <option value="O+ve" {{ old('blood_group', $data['blood_group'] ?? '')==='O+ve'?'selected':'' }}>O+ve</option>
                        <option value="O+" {{ old('blood_group', $data['blood_group'] ?? '')==='O+'?'selected':'' }}>O+</option>
                        <option value="O-" {{ old('blood_group', $data['blood_group'] ?? '')==='O-'?'selected':'' }}>O-</option>
                        
                        <option value="A+" {{ old('blood_group', $data['blood_group'] ?? '')==='A+'?'selected':'' }}>A+</option>
                        <option value="A-" {{ old('blood_group', $data['blood_group'] ?? '')==='A-'?'selected':'' }}>A-</option>
                        <option value="B+" {{ old('blood_group', $data['blood_group'] ?? '')==='B+'?'selected':'' }}>B+</option>
                        <option value="B-" {{ old('blood_group', $data['blood_group'] ?? '')==='B-'?'selected':'' }}>B-</option>
                        <option value="AB+" {{ old('blood_group', $data['blood_group'] ?? '')==='AB+'?'selected':'' }}>AB+</option>
                        <option value="AB-" {{ old('blood_group', $data['blood_group'] ?? '')==='AB-'?'selected':'' }}>AB-</option>
                    </select>
                    @error('blood_group')<div id="blood_group_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="mobile_number" class="ds-form-label">Mobile Number</label>
                    <input type="text" name="mobile_number" id="mobile_number" class="form-control ds-control @error('mobile_number') is-invalid @enderror" value="{{ old('mobile_number', $data['mobile_number'] ?? ($me?->mobile ?? '')) }}" {{ isset($edit_id) ? 'readonly' : '' }} @error('mobile_number') aria-invalid="true" aria-describedby="mobile_number_error" @enderror>
                    @error('mobile_number')<div id="mobile_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="father_name" class="ds-form-label">Father Name</label>
                    <input type="text" name="father_name" id="father_name" class="form-control ds-control @error('father_name') is-invalid @enderror" value="{{ old('father_name', $data['father_name'] ?? '') }}" {{ isset($edit_id) ? 'readonly' : '' }} @error('father_name') aria-invalid="true" aria-describedby="father_name_error" @enderror>
                    @error('father_name')<div id="father_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

            </div>
        </div>
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Reason for duplicate card</h2>
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    <label for="card_reason_select" class="ds-form-label">Reason for Applying Duplicate Card <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="card_reason" id="card_reason_select" class="form-select ds-control @error('card_reason') is-invalid @enderror" required aria-required="true" @error('card_reason') aria-invalid="true" aria-describedby="card_reason_select_error" @enderror>
                        <option value="">--Select--</option>
                        @php $selReason = old('card_reason', $data['card_reason'] ?? ''); @endphp
                        <option value="Damage Card" {{ $selReason==='Damage Card'?'selected':'' }}>Damage Card</option>
                        <option value="Card Lost" {{ $selReason==='Card Lost'?'selected':'' }}>Card Lost</option>
                        <option value="Service Extended" {{ $selReason==='Service Extended'?'selected':'' }}>Service Extended</option>
                        <option value="Change in Name" {{ $selReason==='Change in Name'?'selected':'' }}>Change in Name</option>
                        <option value="Designation Change" {{ $selReason==='Designation Change'?'selected':'' }}>Designation Change</option>
                    </select>
                    @error('card_reason')<div id="card_reason_select_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <!-- Damage Card - Damage Proof Photo -->
                <div class="col-md-6" id="damage_doc_section" style="display: none;">
                    <label for="dup_damage_doc" class="ds-form-label">Upload Damage Proof / Photo <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="dup_damage_doc" type="file" name="damage_doc" class="form-control ds-control @error('damage_doc') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_damage_doc_help @error('damage_doc')dup_damage_doc_error @enderror" @error('damage_doc') aria-invalid="true" @enderror>
                    <div id="dup_damage_doc_help" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @error('damage_doc')<div id="dup_damage_doc_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <!-- Card Lost - FIR Document -->
                <div class="col-md-6" id="fir_doc_section" style="display: none;">
                    <label for="dup_fir_doc" class="ds-form-label">Upload FIR Copy / Document Proof <span class="ds-req" aria-hidden="true">*</span></label>
                    @if(isset($edit_id))
                        @php
                            $firDoc = $existing_docs['fir_doc'] ?? null;
                            $firPath = $firDoc ? 'idcard/dup_docs/' . $firDoc : null;
                            $firExists = $firPath && \Storage::disk('public')->exists($firPath);
                        @endphp
                        @if($firExists)
                            <a href="{{ asset('storage/' . $firPath) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary d-block mb-2">View Current FIR Document</a>
                        @elseif($firDoc)
                            <div class="ds-form-help mb-2">No file available in storage</div>
                        @endif
                    @endif
                    <input id="dup_fir_doc" type="file" name="fir_doc" class="form-control ds-control @error('fir_doc') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_fir_doc_help2 dup_fir_doc_help @error('fir_doc')dup_fir_doc_error @enderror" @error('fir_doc') aria-invalid="true" @enderror>
                    @if(isset($edit_id))
                        <div id="dup_fir_doc_help" class="ds-form-help">Leave empty to keep current. Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @else
                        <div id="dup_fir_doc_help2" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @endif
                    @error('fir_doc')<div id="dup_fir_doc_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <!-- Card Lost - Payment Receipt (required on new request; on edit, required only if none on file) -->
                <div class="col-md-6" id="payment_receipt_section" style="display: none;">
                    <label for="dup_payment_receipt" class="ds-form-label">Upload Payment Receipt <span class="ds-req" aria-hidden="true">*</span></label>
                    @if(isset($edit_id))
                        @php
                            $payDoc = $existing_docs['payment_receipt'] ?? null;
                            $payPath = $payDoc ? 'idcard/dup_docs/' . $payDoc : null;
                            $payExists = $payPath && \Storage::disk('public')->exists($payPath);
                        @endphp
                        @if($payExists)
                            <a href="{{ asset('storage/' . $payPath) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary d-block mb-2">View Current Payment Receipt</a>
                        @elseif($payDoc)
                            <div class="ds-form-help mb-2">No file available in storage</div>
                        @endif
                    @endif
                    <input id="dup_payment_receipt" type="file" name="payment_receipt" class="form-control ds-control @error('payment_receipt') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_payment_receipt_help @error('payment_receipt')dup_payment_receipt_error @enderror" @error('payment_receipt') aria-invalid="true" @enderror>
                    <div id="dup_payment_receipt_help" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @error('payment_receipt')<div id="dup_payment_receipt_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <!-- Service Extended - Extension Proof -->
                <div class="col-md-6" id="service_ext_section" style="display: none;">
                    <label for="dup_service_ext" class="ds-form-label">Upload Service Extension / Renewal Proof <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="dup_service_ext" type="file" name="service_ext" class="form-control ds-control @error('service_ext') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_service_ext_help @error('service_ext')dup_service_ext_error @enderror" @error('service_ext') aria-invalid="true" @enderror>
                    <div id="dup_service_ext_help" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @error('service_ext')<div id="dup_service_ext_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <!-- Change in Name - New Name & Name Proof -->
                <div class="col-md-6" id="new_name_section" style="display: none;">
                    <label for="dup_new_employee_name" class="ds-form-label">New Employee Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="dup_new_employee_name" type="text" name="new_employee_name" class="form-control ds-control @error('new_employee_name') is-invalid @enderror" value="{{ old('new_employee_name') }}" placeholder="Enter new name" aria-required="true" @error('new_employee_name') aria-invalid="true" aria-describedby="dup_new_employee_name_error" @enderror>
                    @error('new_employee_name')<div id="dup_new_employee_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6" id="name_proof_section" style="display: none;">
                    <label for="dup_name_proof" class="ds-form-label">Upload Name Change Proof <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="dup_name_proof" type="file" name="name_proof" class="form-control ds-control @error('name_proof') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_name_proof_help @error('name_proof')dup_name_proof_error @enderror" @error('name_proof') aria-invalid="true" @enderror>
                    <div id="dup_name_proof_help" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @error('name_proof')<div id="dup_name_proof_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <!-- Designation Change - Official Order -->
                <div class="col-md-6" id="designation_order_section" style="display: none;">
                    <label for="dup_designation_order" class="ds-form-label">Upload Official Order / Transfer Letter <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="dup_designation_order" type="file" name="designation_order" class="form-control ds-control @error('designation_order') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpeg,.jpg,.png" aria-required="true" aria-describedby="dup_designation_order_help @error('designation_order')dup_designation_order_error @enderror" @error('designation_order') aria-invalid="true" @enderror>
                    <div id="dup_designation_order_help" class="ds-form-help">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</div>
                    @error('designation_order')<div id="dup_designation_order_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

            </div>
        </div>
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Validity</h2>
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    <label for="card_valid_from" class="ds-form-label">ID-Card Valid From</label>
                    <input type="date" name="card_valid_from" id="card_valid_from" class="form-control ds-control @error('card_valid_from') is-invalid @enderror" value="{{ old('card_valid_from', $data['card_valid_from'] ?? '') }}" @error('card_valid_from') aria-invalid="true" aria-describedby="card_valid_from_error" @enderror>
                    @error('card_valid_from')<div id="card_valid_from_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="card_valid_to" class="ds-form-label">ID-Card Valid Upto</label>
                    <input type="date" name="card_valid_to" id="card_valid_to" class="form-control ds-control @error('card_valid_to') is-invalid @enderror" value="{{ old('card_valid_to', $data['card_valid_to'] ?? '') }}" @error('card_valid_to') aria-invalid="true" aria-describedby="card_valid_to_error" @enderror>
                    @error('card_valid_to')<div id="card_valid_to_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.duplicate_idcard.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">{{ isset($edit_id) ? 'Update' : 'Save' }}</button>
        </div>
    </form>
</div>

<script>
    console.log('📝 Duplicate ID Card Script Loading...');
    console.log('📝 Document Ready State:', document.readyState);

    function initDuplicatePrefetch() {
        const btnFetch = document.getElementById('btnFetchByCard');
        const cardInput = document.getElementById('id_card_number');
        const typeSelect = document.getElementById('id_card_type');
        const prefetchedPermanentCardNo = @json($prefetchedPermanentCardNo ?? null);
        if (!btnFetch || !cardInput || !typeSelect) {
            return;
        }
        if (btnFetch.dataset.prefetchBound === '1') {
            return;
        }
        btnFetch.dataset.prefetchBound = '1';

        let isFetching = false;

        function showToast(message, isError) {
            alert(message);
        }

        function fetchByCardNumber(options) {
            options = options || {};
            if (isFetching) {
                return;
            }
            const cardNo = cardInput.value.trim();
            const type = typeSelect.value || 'Permanent';
            if (!cardNo) {
                if (!options.suppressCardEmptyPrompt) {
                    showToast('Please enter ID Card Number first.', true);
                    cardInput.focus();
                }
                return;
            }
            isFetching = true;
            btnFetch.disabled = true;
            fetch("{{ route('admin.duplicate_idcard.lookup') }}?id_card_number=" + encodeURIComponent(cardNo) + "&id_card_type=" + encodeURIComponent(type), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                .then(function (result) {
                    isFetching = false;
                    btnFetch.disabled = false;
                    if (!result.ok || !result.data || !result.data.success) {
                        const msg = (result.data && result.data.message) ? result.data.message : 'Could not fetch ID card details.';
                        showToast(msg, true);
                        return;
                    }
                    const d = result.data.data || {};
                    const setVal = function (id, value) {
                        const el = document.getElementById(id);
                        if (el && (el.tagName === 'INPUT' || el.tagName === 'SELECT')) {
                            el.value = value || '';
                        }
                    };
                    setVal('employee_name', d.employee_name || '');
                    setVal('designation', d.designation || '');
                    setVal('date_of_birth', d.date_of_birth || '');
                    setVal('blood_group', d.blood_group || '');
                    setVal('mobile_number', d.mobile_number || '');
                    setVal('father_name', d.father_name || '');
                    setVal('card_valid_from', d.card_valid_from || '');
                    setVal('card_valid_to', d.card_valid_to || '');
                    if (!options.silentSuccess) {
                        showToast('ID card details fetched successfully. Please select duplicate reason and upload required document.', false);
                    }
                })
                .catch(function () {
                    isFetching = false;
                    btnFetch.disabled = false;
                    showToast('Error while fetching ID card details. Please try again.', true);
                });
        }

        /** When Permanent is chosen, put the user's approved card number on file into the field and load details via lookup. */
        function applyPermanentIdCardPrefetch() {
            if (typeSelect.value !== 'Permanent' || !prefetchedPermanentCardNo) {
                return;
            }
            if (cardInput.value.trim() !== '') {
                return;
            }
            cardInput.value = prefetchedPermanentCardNo;
            fetchByCardNumber({ silentSuccess: true, suppressCardEmptyPrompt: true });
        }

        function onIdCardTypeChange() {
            cardInput.value = '';
            applyPermanentIdCardPrefetch();
        }
        typeSelect.addEventListener('change', onIdCardTypeChange);
        applyPermanentIdCardPrefetch();

        // Existing behaviour: user can click the fetch button.
        btnFetch.addEventListener('click', function () {
            fetchByCardNumber({});
        });

        // Trigger on Enter key in the input.
        cardInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                fetchByCardNumber({});
            }
        });
    }

    function initContractualFieldsToggle() {
        const typeSelect = document.getElementById('id_card_type');
        const contractualFields = document.querySelectorAll('.contractual-only');
        if (!typeSelect || contractualFields.length === 0) {
            return;
        }
        function updateVisibility() {
            const isContractual = typeSelect.value === 'Contractual';
            contractualFields.forEach(function (el) {
                el.style.display = isContractual ? '' : 'none';
            });
        }
        typeSelect.addEventListener('change', updateVisibility);
        // Initial state on page load
        updateVisibility();
    }

    function initCardReasonToggle() {
        console.log('🔧 initCardReasonToggle() called');
        
        const reasonSelect = document.getElementById('card_reason_select');
        console.log('🔍 reasonSelect element found:', reasonSelect ? 'YES ✅' : 'NO ❌');
        
        if (!reasonSelect) {
            console.error('❌ card_reason_select element not found!');
            return;
        }

        let lastValue = '';

        function toggleDocumentSections() {
            console.log('🔄 toggleDocumentSections() called');
            
            // Hide all conditional sections first
            const sections = {
                'damage_doc_section': null,
                'fir_doc_section': null,
                'payment_receipt_section': null,
                'service_ext_section': null,
                'new_name_section': null,
                'name_proof_section': null,
                'designation_order_section': null
            };

            // Hide all
            Object.keys(sections).forEach(id => {
                const el = document.getElementById(id);
                if (el) el.style.display = 'none';
            });

            // Clear required attribute from all conditional fields
            const damageDoc = document.querySelector('input[name="damage_doc"]');
            const firDoc = document.querySelector('input[name="fir_doc"]');
            const paymentReceipt = document.querySelector('input[name="payment_receipt"]');
            const serviceExt = document.querySelector('input[name="service_ext"]');
            const newEmpName = document.querySelector('input[name="new_employee_name"]');
            const nameProof = document.querySelector('input[name="name_proof"]');
            const designOrder = document.querySelector('input[name="designation_order"]');

            if (damageDoc) damageDoc.removeAttribute('required');
            if (firDoc) firDoc.removeAttribute('required');
            if (paymentReceipt) paymentReceipt.removeAttribute('required');
            if (serviceExt) serviceExt.removeAttribute('required');
            if (newEmpName) newEmpName.removeAttribute('required');
            if (nameProof) nameProof.removeAttribute('required');
            if (designOrder) designOrder.removeAttribute('required');

            // Get current value
            const reason = reasonSelect.value;
            console.log('✅ Selected reason:', reason);
            
            // Show appropriate section based on reason
            if (reason === 'Damage Card') {
                console.log('🔴 Showing Damage Card section');
                const el = document.getElementById('damage_doc_section');
                if (el) {
                    el.style.display = 'block';
                    console.log('✅ damage_doc_section display set to block');
                }
                if (damageDoc) {
                    damageDoc.setAttribute('required', 'required');
                    damageDoc.focus();
                }
            } else if (reason === 'Card Lost') {
                console.log('🟠 Showing Card Lost section');
                const el = document.getElementById('fir_doc_section');
                const payEl = document.getElementById('payment_receipt_section');
                const payStoredFlag = document.getElementById('dup_stored_payment_receipt');
                const skipPayRequired = payStoredFlag && payStoredFlag.value === '1';
                if (el) el.style.display = 'block';
                if (payEl) payEl.style.display = 'block';
                if (firDoc) firDoc.setAttribute('required', 'required');
                if (paymentReceipt && !skipPayRequired) {
                    paymentReceipt.setAttribute('required', 'required');
                }
            } else if (reason === 'Service Extended') {
                console.log('🟡 Showing Service Extended section');
                const el = document.getElementById('service_ext_section');
                if (el) el.style.display = 'block';
                if (serviceExt) serviceExt.setAttribute('required', 'required');
            } else if (reason === 'Change in Name') {
                console.log('🟢 Showing Change in Name section');
                const el1 = document.getElementById('new_name_section');
                const el2 = document.getElementById('name_proof_section');
                if (el1) el1.style.display = 'block';
                if (el2) el2.style.display = 'block';
                if (newEmpName) newEmpName.setAttribute('required', 'required');
                if (nameProof) nameProof.setAttribute('required', 'required');
            } else if (reason === 'Designation Change') {
                console.log('🔵 Showing Designation Change section');
                const el = document.getElementById('designation_order_section');
                if (el) el.style.display = 'block';
                if (designOrder) designOrder.setAttribute('required', 'required');
            } else {
                console.log('⚪ No matching reason condition');
            }
        }

        // Attach normal event listeners
        reasonSelect.addEventListener('change', function(e) {
            console.log('🎯 CHANGE EVENT FIRED!');
            toggleDocumentSections();
        });

        reasonSelect.addEventListener('input', function(e) {
            console.log('🎯 INPUT EVENT FIRED!');
            toggleDocumentSections();
        });

        // POLLING APPROACH: Check for value changes every 100ms
        // This works even if events are blocked by other libraries
        console.log('📌 Starting polling to detect dropdown changes...');
        setInterval(function() {
            const currentValue = reasonSelect.value;
            if (currentValue !== lastValue) {
                console.log('🔄 POLLING DETECTED VALUE CHANGE:', lastValue, '→', currentValue);
                lastValue = currentValue;
                toggleDocumentSections();
            }
        }, 100);

        // Also check via MutationObserver for attribute changes
        console.log('📌 Setting up MutationObserver...');
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.type === 'attributes' && mutation.attributeName === 'value') {
                    console.log('👁️ MutationObserver detected value attribute change');
                    toggleDocumentSections();
                }
            });
        });

        observer.observe(reasonSelect, {
            attributes: true,
            attributeFilter: ['value']
        });

        // Trigger on page load if there's a selected value
        console.log('🔍 Checking if reason already selected on page load...');
        if (reasonSelect.value) {
            console.log('✅ Initial value found:', reasonSelect.value);
            lastValue = reasonSelect.value;
            toggleDocumentSections();
        } else {
            console.log('⚪ No initial value selected');
        }
    }

    console.log('📍 Script execution point 1: registering DOMContentLoaded listener');
    
    // Initialize when DOM is ready
    document.addEventListener('DOMContentLoaded', function() {
        console.log('📍 DOMContentLoaded fired');
        initCardReasonToggle();
        initDuplicatePrefetch();
        initContractualFieldsToggle();
    });
    
    // Also try immediately in case DOM is already ready
    console.log('📍 Script execution point 2: checking readyState');
    if (document.readyState === 'loading') {
        console.log('📍 Document still loading, waiting for DOMContentLoaded');
    } else {
        console.log('📍 Document already loaded, calling initCardReasonToggle / initDuplicatePrefetch / initContractualFieldsToggle immediately');
        initCardReasonToggle();
        initDuplicatePrefetch();
        initContractualFieldsToggle();
    }
    
    console.log('📝 Script initialization complete!');
</script>
@endsection

