@extends('admin.layouts.master')
@section('title', 'Edit ID Card Request')
@section('content')
<div class="container-fluid idcard-create-page">
    <x-breadcrum title="Edit ID Card Request"></x-breadcrum>
    <x-session_message />

    <form action="{{ route('admin.employee_idcard.update', $request->id) }}" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
        @csrf
        @method('PUT')

        <fieldset class="ds-form-section">
            <legend class="ds-form-section-title">Employee type</legend>
            <div class="d-flex flex-wrap gap-4 align-items-center">
                <div class="form-check idcard-radio-option mb-0">
                    <input class="form-check-input" type="radio" name="employee_type" id="permanent" value="Permanent Employee"
                           {{ old('employee_type', $request->employee_type) == 'Permanent Employee' ? 'checked' : '' }} required>
                    <label class="form-check-label" for="permanent">Permanent Employee</label>
                </div>
                <div class="form-check idcard-radio-option mb-0">
                    <input class="form-check-input" type="radio" name="employee_type" id="contractual" value="Contractual Employee"
                           {{ old('employee_type', $request->employee_type) == 'Contractual Employee' ? 'checked' : '' }} required>
                    <label class="form-check-label" for="contractual">Contractual Employee</label>
                </div>
            </div>
        </fieldset>

        @php $isContractual = ($request->employee_type ?? '') === 'Contractual Employee'; @endphp
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Card details</h2>
            <div class="row g-3">
                <!-- Row 1: Card Type, Sub Type, Request For -->
                <div class="col-md-6">
                    <label for="card_type" class="ds-form-label">Card Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="card_type" id="card_type" class="form-select ds-control @error('card_type') is-invalid @enderror" required aria-required="true" @error('card_type') aria-invalid="true" aria-describedby="card_type_error" @enderror>
                        <option value="">Select Card Type</option>
                        @foreach($cardTypes ?? [] as $ct)
                            <option value="{{ $ct }}" {{ old('card_type', $request->card_type) == $ct ? 'selected' : '' }}>{{ $ct }}</option>
                        @endforeach
                    </select>
                    @error('card_type')
                        <div id="card_type_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="sub_type" class="ds-form-label">Sub Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="sub_type" id="sub_type" class="form-select ds-control @error('sub_type') is-invalid @enderror" required aria-required="true" @error('sub_type') aria-invalid="true" aria-describedby="sub_type_error" @enderror>
                        <option value="">Select Sub Type</option>
                        @if(!empty($request->sub_type))
                            <option value="{{ $request->sub_type }}" selected>{{ $request->sub_type }}</option>
                        @endif
                    </select>
                    @error('sub_type')
                        <div id="sub_type_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="request_for" class="ds-form-label">Request For <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="request_for" id="request_for" class="form-select ds-control @error('request_for') is-invalid @enderror" required aria-required="true" @error('request_for') aria-invalid="true" aria-describedby="request_for_error" @enderror>
                        @if($isContractual)
                            <option value="Others ID Card" {{ old('request_for', $request->request_for ?? 'Others ID Card') == 'Others ID Card' ? 'selected' : '' }}>Others ID Card</option>
                        @else
                            <option value="Own ID Card" {{ old('request_for', $request->request_for ?? 'Own ID Card') == 'Own ID Card' ? 'selected' : '' }}>Own ID Card</option>
                        @endif
                    </select>
                    @error('request_for')
                        <div id="request_for_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @if(!$isContractual)
                <div class="col-12" id="duplicationExtensionEdit" style="{{ in_array(old('request_for', $request->request_for), ['Replacement', 'Duplication', 'Extension']) ? '' : 'display:none;' }}">
                    <button type="button" class="btn btn-outline-warning btn-sm" data-bs-toggle="modal" data-bs-target="#duplicationExtensionModalEdit">
                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                        Fill Duplication / Extension Details
                    </button>
                    <span class="ms-2 small text-muted" id="duplicationSummaryEdit"></span>
                </div>
                @endif

            </div>
        </div>
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Employee details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="name" id="name" class="form-control ds-control @error('name') is-invalid @enderror" 
                           value="{{ old('name', $request->name) }}" required aria-required="true" @error('name') aria-invalid="true" aria-describedby="name_error" @enderror>
                    @error('name')
                        <div id="name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="designation" class="ds-form-label">Designation</label>
                    <select name="designation" id="designation" class="form-select ds-control @error('designation') is-invalid @enderror" @error('designation') aria-invalid="true" aria-describedby="designation_error" @enderror>
                        <option value="">-- Select Designation --</option>
                        @php
                            $currentDesignation = old('designation', $request->designation ?? '');
                            $designationList = $designations ?? [];
                            if ($currentDesignation && !isset($designationList[$currentDesignation])) {
                                $designationList = [$currentDesignation => $currentDesignation] + $designationList;
                            }
                        @endphp
                        @foreach($designationList as $pk => $name)
                            <option value="{{ $name }}" {{ $currentDesignation == $name ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('designation')
                        <div id="designation_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <!-- Row 3: Date of Birth, Father Name -->
                <div class="col-md-6">
                    <label for="date_of_birth" class="ds-form-label">Date of Birth</label>
                    <input type="date" name="date_of_birth" id="date_of_birth" class="form-control ds-control @error('date_of_birth') is-invalid @enderror" 
                           value="{{ old('date_of_birth', $request->date_of_birth ? (\Carbon\Carbon::parse($request->date_of_birth)->format('Y-m-d')) : '') }}" @error('date_of_birth') aria-invalid="true" aria-describedby="date_of_birth_error" @enderror>
                    @error('date_of_birth')
                        <div id="date_of_birth_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="father_name" class="ds-form-label">Father Name</label>
                    <input type="text" name="father_name" id="father_name" class="form-control ds-control @error('father_name') is-invalid @enderror" 
                           value="{{ old('father_name', $request->father_name) }}" @error('father_name') aria-invalid="true" aria-describedby="father_name_error" @enderror>
                    @error('father_name')
                        <div id="father_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <!-- Row 4: Academy Joining, ID Card Valid Upto (date inputs need Y-m-d) -->
                @php
                    $academyJoiningEdit = old('academy_joining');
                    if ($academyJoiningEdit === null || $academyJoiningEdit === '') {
                        $academyJoiningEdit = $request->academy_joining ?? '';
                        if ($academyJoiningEdit && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($academyJoiningEdit), $m)) {
                            $academyJoiningEdit = $m[3] . '-' . $m[2] . '-' . $m[1];
                        }
                    }
                    $idCardValidUptoEdit = old('id_card_valid_upto');
                    if ($idCardValidUptoEdit === null || $idCardValidUptoEdit === '') {
                        $raw = $request->card_valid_to ?? $request->id_card_valid_upto ?? null;
                        if ($raw instanceof \DateTimeInterface) {
                            $idCardValidUptoEdit = $raw->format('Y-m-d');
                        } elseif (!empty($raw) && is_string($raw) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($raw), $m)) {
                            $idCardValidUptoEdit = $m[3] . '-' . $m[2] . '-' . $m[1];
                        } else {
                            $idCardValidUptoEdit = is_string($raw) ? $raw : ($raw ?? '');
                        }
                    }
                @endphp
                <div class="col-md-6">
                    <label for="academy_joining" class="ds-form-label">Academy Joining</label>
                    <input type="date" name="academy_joining" id="academy_joining" class="form-control ds-control @error('academy_joining') is-invalid @enderror" 
                           value="{{ $academyJoiningEdit }}" @error('academy_joining') aria-invalid="true" aria-describedby="academy_joining_error" @enderror>
                    @error('academy_joining')
                        <div id="academy_joining_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="id_card_valid_upto" class="ds-form-label">ID Card Valid Upto</label>
                    <input type="date" name="id_card_valid_upto" id="id_card_valid_upto" class="form-control ds-control @error('id_card_valid_upto') is-invalid @enderror" 
                           value="{{ $idCardValidUptoEdit }}" placeholder="DD/MM/YYYY" @error('id_card_valid_upto') aria-invalid="true" aria-describedby="id_card_valid_upto_error" @enderror>
                    @error('id_card_valid_upto')
                        <div id="id_card_valid_upto_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <!-- Row 5: Mobile Number, Telephone Number (Telephone only for Permanent) -->
                <div class="col-md-6">
                    <label for="mobile_number" class="ds-form-label">Mobile Number</label>
                    <input type="tel" name="mobile_number" id="mobile_number" class="form-control ds-control @error('mobile_number') is-invalid @enderror" 
                           value="{{ old('mobile_number', $request->mobile_number) }}" placeholder="10 digit mobile number" @error('mobile_number') aria-invalid="true" aria-describedby="mobile_number_error" @enderror>
                    @error('mobile_number')
                        <div id="mobile_number_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @if(!$isContractual)
                <div class="col-md-6">
                    <label for="telephone_number" class="ds-form-label">Telephone Number</label>
                    <input type="tel" name="telephone_number" id="telephone_number" class="form-control ds-control @error('telephone_number') is-invalid @enderror" 
                           value="{{ old('telephone_number', $request->telephone_number) }}" @error('telephone_number') aria-invalid="true" aria-describedby="telephone_number_error" @enderror>
                    @error('telephone_number')
                        <div id="telephone_number_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @endif
                @if($isContractual)
                <!-- Contractual-only: Vender/Org, Section, Approval Authority (same as create) -->
                <div class="col-md-6">
                    <label for="vendor_organization_name" class="ds-form-label">Vender / Organization Name</label>
                    <input type="text" name="vendor_organization_name" id="vendor_organization_name" class="form-control ds-control @error('vendor_organization_name') is-invalid @enderror" 
                           value="{{ old('vendor_organization_name', $request->vendor_organization_name) }}" placeholder="Vender / Organization Name" @error('vendor_organization_name') aria-invalid="true" aria-describedby="vendor_organization_name_error" @enderror>
                    @error('vendor_organization_name')
                        <div id="vendor_organization_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="section" class="ds-form-label">Section</label>
                    <select name="section" id="section" class="form-select ds-control @error('section') is-invalid @enderror" @error('section') aria-invalid="true" aria-describedby="section_error" @enderror>
                        <option value="">--Select--</option>
                        @if(!empty($userDepartmentName ?? null))
                            <option value="{{ $userDepartmentName }}" {{ old('section', $userDepartmentName) == $userDepartmentName ? 'selected' : '' }}>{{ $userDepartmentName }}</option>
                        @endif
                    </select>
                    @error('section')
                        <div id="section_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="approval_authority" class="ds-form-label">Approval Authority <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="approval_authority" id="approval_authority" class="form-select ds-control @error('approval_authority') is-invalid @enderror" required aria-required="true" @error('approval_authority') aria-invalid="true" aria-describedby="approval_authority_error" @enderror>
                        <option value="">--Select--</option>
                        @foreach($approvalAuthorityEmployees ?? [] as $emp)
                            @php $empName = trim(($emp->first_name ?? '') . ' ' . ($emp->last_name ?? '')); @endphp
                            <option value="{{ $emp->pk }}" {{ (int) (old('approval_authority', $request->approval_authority) ?? 0) === (int) $emp->pk ? 'selected' : '' }}>{{ $empName }}{{ $emp->designation ? ' (' . $emp->designation->designation_name . ')' : '' }}</option>
                        @endforeach
                    </select>
                    @error('approval_authority')
                        <div id="approval_authority_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @endif

                <!-- Row 6: Blood Group -->
                <div class="col-md-6">
                    <label for="blood_group" class="ds-form-label">Blood Group <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="blood_group" id="blood_group" class="form-select ds-control @error('blood_group') is-invalid @enderror" required aria-required="true" @error('blood_group') aria-invalid="true" aria-describedby="blood_group_error" @enderror>
                        <option value="">Select Blood Group</option>
                        <option value="O+ve" {{ old('blood_group', $request->blood_group) == 'O+ve' ? 'selected' : '' }}>O+ve</option>
                        <option value="O+" {{ old('blood_group', $request->blood_group) == 'O+' ? 'selected' : '' }}>O+</option>
                        <option value="O-" {{ old('blood_group', $request->blood_group) == 'O-' ? 'selected' : '' }}>O-</option>
                        <option value="A+" {{ old('blood_group', $request->blood_group) == 'A+' ? 'selected' : '' }}>A+</option>
                        <option value="A-" {{ old('blood_group', $request->blood_group) == 'A-' ? 'selected' : '' }}>A-</option>
                        <option value="B+" {{ old('blood_group', $request->blood_group) == 'B+' ? 'selected' : '' }}>B+</option>
                        <option value="B-" {{ old('blood_group', $request->blood_group) == 'B-' ? 'selected' : '' }}>B-</option>
                        <option value="AB+" {{ old('blood_group', $request->blood_group) == 'AB+' ? 'selected' : '' }}>AB+</option>
                        <option value="AB-" {{ old('blood_group', $request->blood_group) == 'AB-' ? 'selected' : '' }}>AB-</option>
                    </select>
                    @error('blood_group')
                        <div id="blood_group_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

            </div>
        </div>
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Documents</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="photo" class="ds-form-label">Upload Photo</label>
                    @php
                        $editPhotoPath = $request->photo;
                        $editPhotoExists = $editPhotoPath && \Storage::disk('public')->exists($editPhotoPath);
                    @endphp
                    @if($editPhotoExists)
                        <div class="alert alert-success py-2 px-3 mb-2 small">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
                            <a href="{{ asset('storage/' . $editPhotoPath) }}" target="_blank" rel="noopener">View / Download</a>
                        </div>
                    @elseif($editPhotoPath)
                        <div class="alert alert-warning py-2 px-3 mb-2 small">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            No file available in storage
                        </div>
                    @endif
                    <div class="idcard-upload-zone" id="photoUploadArea">
                        <input type="file" name="photo" id="photo" class="visually-hidden @error('photo') is-invalid @enderror" 
                               accept=".jpeg,.jpg,.png,.gif" onchange="displayFileName(this, 'photoName')" aria-describedby="photo_help @error('photo')photo_error @enderror" @error('photo') aria-invalid="true" @enderror>
                        <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                        <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                    </div>
                    <div id="photo_help" class="ds-form-help">Allowed: JPG, PNG, GIF. Max size: 2 MB</div>
                    <div id="photoName" class="ds-form-help" role="status"></div>
                    @error('photo')
                        <div id="photo_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @if(!$isContractual)
                <div class="col-md-6">
                    <label for="joining_letter" class="ds-form-label">Upload Joining Letter</label>
                    @php
                        $editJoinPath = $request->joining_letter ?? null;
                        $editJoinExists = $editJoinPath && \Storage::disk('public')->exists($editJoinPath);
                    @endphp
                    @if($editJoinExists)
                        <div class="alert alert-success py-2 px-3 mb-2 small">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
                            <a href="{{ asset('storage/' . $editJoinPath) }}" target="_blank" rel="noopener">View / Download</a>
                        </div>
                    @elseif($editJoinPath)
                        <div class="alert alert-warning py-2 px-3 mb-2 small">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            No file available in storage
                        </div>
                    @endif
                    <div class="idcard-upload-zone" id="joiningLetterUploadArea">
                        <input type="file" name="joining_letter" id="joining_letter" class="visually-hidden @error('joining_letter') is-invalid @enderror" 
                               accept=".pdf,.doc,.docx" onchange="displayFileName(this, 'joiningLetterName')" aria-describedby="joining_letter_help @error('joining_letter')joining_letter_error @enderror" @error('joining_letter') aria-invalid="true" @enderror>
                        <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                        <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                    </div>
                    <div id="joining_letter_help" class="ds-form-help">Allowed: PDF, DOC, DOCX. Max size: 5 MB</div>
                    <div id="joiningLetterName" class="ds-form-help" role="status"></div>
                    @error('joining_letter')
                        <div id="joining_letter_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @endif
                @if($isContractual)
                <div class="col-md-6">
                    <label for="documents_edit" class="ds-form-label">Supporting document</label>
                    @php
                        $editDocPath = $request->documents ?? null;
                        $editDocExists = $editDocPath && \Storage::disk('public')->exists($editDocPath);
                    @endphp
                    @if($editDocExists)
                        <div class="alert alert-success py-2 px-3 mb-2 small">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
                            <a href="{{ asset('storage/' . $editDocPath) }}" target="_blank" rel="noopener">View / Download</a>
                        </div>
                    @elseif($editDocPath)
                        <div class="alert alert-warning py-2 px-3 mb-2 small">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            No file available in storage
                        </div>
                    @endif
                    <div class="idcard-upload-zone" id="documentsUploadAreaEdit">
                        <input type="file" name="documents" id="documents_edit" class="visually-hidden @error('documents') is-invalid @enderror"
                               accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" onchange="displayFileName(this, 'documentsEditName')" aria-describedby="documents_edit_help @error('documents')documents_edit_error @enderror" @error('documents') aria-invalid="true" @enderror>
                        <i class="material-icons material-symbols-rounded idcard-upload-icon">upload_file</i>
                        <p class="mt-2 mb-0">Click to upload or drag and drop (replace existing)</p>
                    </div>
                    <div id="documents_edit_help" class="ds-form-help">Allowed: PDF, DOC, DOCX. Max size: 5 MB</div>
                    <div id="documentsEditName" class="ds-form-help" role="status"></div>
                    @error('documents')
                        <div id="documents_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                @endif

            </div>
        </div>
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Remarks</h2>
            <div class="row g-3">
                <div class="col-12" id="remarks-section">
                    <label for="remarks" class="ds-form-label">Remarks</label>
                    <textarea name="remarks" id="remarks" class="form-control ds-control @error('remarks') is-invalid @enderror" 
                              rows="3" placeholder="Add any additional remarks..." @error('remarks') aria-invalid="true" aria-describedby="remarks_error" @enderror>{{ old('remarks', $request->remarks ?? '') }}</textarea>
                    @error('remarks')
                        <div id="remarks_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

            </div>
        </div>

        <p class="ds-form-help mb-0">Fields marked <span class="ds-req" aria-hidden="true">*</span> are mandatory.</p>

        <div class="ds-form-footer">
            <a href="{{ route('admin.employee_idcard.show', $request->id) }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>

        <!-- Duplication / Extension Modal (edit) -->
        <div class="modal fade" id="duplicationExtensionModalEdit" tabindex="-1" aria-labelledby="duplicationExtensionModalEditLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content ds-modal border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title" id="duplicationExtensionModalEditLabel">Add Duplicate / Extension ID Card Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="ds-form-help mt-0 mb-3">Fill the following details for Duplication (Expired / Lost / Damaged) or Extension requests.</p>
                        <div class="row g-3">
                            <div class="col-md-6" id="duplicationReasonFieldEdit">
                                <label for="duplication_reason_edit" class="ds-form-label">Reason for Applying Duplicate Card <span class="ds-req" aria-hidden="true">*</span></label>
                                <select name="duplication_reason" id="duplication_reason_edit" class="form-select ds-control @error('duplication_reason') is-invalid @enderror" aria-required="true" @error('duplication_reason') aria-invalid="true" aria-describedby="duplication_reason_edit_error" @enderror>
                                    <option value="">Select Reason</option>
                                    <option value="Expired Card" {{ old('duplication_reason', $request->duplication_reason) == 'Expired Card' ? 'selected' : '' }}>Expired Card</option>
                                    <option value="Lost" {{ old('duplication_reason', $request->duplication_reason) == 'Lost' ? 'selected' : '' }}>Card Lost</option>
                                    <option value="Damage" {{ old('duplication_reason', $request->duplication_reason) == 'Damage' ? 'selected' : '' }}>Card Damaged</option>
                                </select>
                                @error('duplication_reason')<div id="duplication_reason_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="id_card_number_edit" class="ds-form-label">ID Card Number</label>
                                <input type="text" name="id_card_number" id="id_card_number_edit" class="form-control ds-control @error('id_card_number') is-invalid @enderror" value="{{ old('id_card_number', $request->id_card_number) }}" placeholder="e.g. NOP00148" @error('id_card_number') aria-invalid="true" aria-describedby="id_card_number_edit_error" @enderror>
                                @error('id_card_number')<div id="id_card_number_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="id_card_valid_from_edit" class="ds-form-label">ID Card Valid From</label>
                                <input type="date" name="id_card_valid_from_extension" id="id_card_valid_from_edit" class="form-control ds-control @error('id_card_valid_from_extension') is-invalid @enderror" value="{{ old('id_card_valid_from_extension', $request->id_card_valid_from) }}" placeholder="DD/MM/YYYY" @error('id_card_valid_from_extension') aria-invalid="true" aria-describedby="id_card_valid_from_edit_error" @enderror>
                                @error('id_card_valid_from_extension')<div id="id_card_valid_from_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="id_card_valid_upto_edit" class="ds-form-label">ID Card Valid Upto</label>
                                <input type="date" name="id_card_valid_upto_extension" id="id_card_valid_upto_edit" class="form-control ds-control @error('id_card_valid_upto_extension') is-invalid @enderror" value="{{ old('id_card_valid_upto_extension', $request->id_card_valid_upto) }}" placeholder="DD/MM/YYYY" @error('id_card_valid_upto_extension') aria-invalid="true" aria-describedby="id_card_valid_upto_edit_error" @enderror>
                                @error('id_card_valid_upto_extension')<div id="id_card_valid_upto_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" id="firReceiptFieldEdit" style="display:none;">
                                <label for="fir_receipt_edit" class="ds-form-label">Upload FIR (First Information Report) <span class="ds-req" aria-hidden="true">*</span> <span class="text-muted">(Required when Card Lost)</span></label>
                                <div class="idcard-upload-zone position-relative" id="firReceiptUploadAreaEdit">
                                    <input type="file" name="fir_receipt" id="fir_receipt_edit" class="visually-hidden @error('fir_receipt') is-invalid @enderror" accept=".pdf,.doc,.docx,image/*" @error('fir_receipt') aria-invalid="true" aria-describedby="fir_receipt_edit_error" @enderror>
                                    <div class="idcard-upload-placeholder {{ $request->fir_receipt ? 'd-none' : '' }}" id="firReceiptPlaceholderEdit">
                                        <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                        <p class="mt-2 mb-0 small">Upload FIR filed against lost card</p>
                                        <p class="mb-0 small text-muted">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</p>
                                    </div>
                                    <div class="idcard-upload-preview idcard-doc-preview {{ $request->fir_receipt ? '' : 'd-none' }}" id="firReceiptPreviewEdit">
                                        <i class="material-icons material-symbols-rounded idcard-doc-icon">description</i>
                                        <span class="idcard-doc-name" id="firReceiptFileNameEdit">{{ $request->fir_receipt ? basename($request->fir_receipt) : '' }}</span>
                                        @if($request->fir_receipt)
                                        <small class="text-muted">Current: <a href="{{ asset('storage/' . $request->fir_receipt) }}" target="_blank">View</a></small>
                                        @endif
                                        <button type="button" class="idcard-preview-remove btn btn-sm btn-danger" id="firReceiptRemoveEdit">&times;</button>
                                    </div>
                                </div>
                                @error('fir_receipt')<div id="fir_receipt_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="payment_receipt_edit" class="ds-form-label">Upload Payment Receipt</label>
                                <div class="idcard-upload-zone position-relative" id="paymentReceiptUploadAreaEdit">
                                    <input type="file" name="payment_receipt" id="payment_receipt_edit" class="visually-hidden @error('payment_receipt') is-invalid @enderror" accept=".pdf,.doc,.docx,image/*" @error('payment_receipt') aria-invalid="true" aria-describedby="payment_receipt_edit_error" @enderror>
                                    <div class="idcard-upload-placeholder {{ $request->payment_receipt ? 'd-none' : '' }}" id="paymentReceiptPlaceholderEdit">
                                        <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                        <p class="mt-2 mb-0 small">Click to upload</p>
                                        <p class="mb-0 small text-muted">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</p>
                                    </div>
                                    <div class="idcard-upload-preview idcard-doc-preview {{ $request->payment_receipt ? '' : 'd-none' }}" id="paymentReceiptPreviewEdit">
                                        <i class="material-icons material-symbols-rounded idcard-doc-icon">description</i>
                                        <span class="idcard-doc-name" id="paymentReceiptFileNameEdit">{{ $request->payment_receipt ? basename($request->payment_receipt) : '' }}</span>
                                        @if($request->payment_receipt)
                                        <small class="text-muted">Current: <a href="{{ asset('storage/' . $request->payment_receipt) }}" target="_blank">View</a></small>
                                        @endif
                                        <button type="button" class="idcard-preview-remove btn btn-sm btn-danger" id="paymentReceiptRemoveEdit">&times;</button>
                                    </div>
                                </div>
                                @error('payment_receipt')<div id="payment_receipt_edit_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="ds-form-footer">
                            <button type="button" class="btn ds-btn-submit" data-bs-dismiss="modal">Done</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<style>
/* Edit ID Card - Match create page design */
.idcard-create-page .breadcrumb {
    font-size: 0.8125rem;
    --bs-breadcrumb-divider: ">";
}
.idcard-create-page .breadcrumb-item a:hover {
    color: #004384 !important;
}
.idcard-back-arrow {
    font-size: 1.5rem !important;
    vertical-align: middle;
}
.idcard-radio-option {
    margin-bottom: 0;
}
.idcard-radio-option .form-check-input {
    width: 1.125rem;
    height: 1.125rem;
    border: 2px solid #adb5bd;
    margin-top: 0.125rem;
}
.idcard-radio-option .form-check-input:checked {
    background-color: #004384;
    border-color: #004384;
}
.idcard-radio-option .form-check-label {
    font-size: 0.9375rem;
    margin-left: 0.5rem;
    cursor: pointer;
    color: #212529;
}
.idcard-upload-zone {
    background-color: #f8f9fa;
    border: 2px dashed #dee2e6;
    border-radius: 0.5rem;
    padding: 2rem 1rem !important;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    min-height: 140px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.idcard-upload-zone:hover {
    background-color: #eef4fc;
    border-color: #004384;
}
.idcard-upload-icon {
    font-size: 2.5rem !important;
    color: #6c757d;
}
.idcard-upload-zone:hover .idcard-upload-icon {
    color: #004384;
}
.idcard-upload-zone p {
    font-size: 0.875rem;
    color: #6c757d;
    margin-bottom: 0;
}
/* The file inputs are visually hidden but tabbable; show focus on the zone. */
.idcard-upload-zone:focus-within { border-color: var(--ds-primary); box-shadow: var(--ds-focus-ring); }
</style>

<script>
    var subTypesUrlEdit = '{{ route("admin.employee_idcard.subTypes") }}';
    var currentSubTypeEdit = '{{ old("sub_type", $request->sub_type ?? "") }}';

    function editLoadSubTypes() {
        var cardType = document.getElementById('card_type')?.value;
        if (!cardType) {
            document.getElementById('sub_type').innerHTML = '<option value="">Select Sub Type</option>';
            return;
        }
        fetch(subTypesUrlEdit + '?card_type=' + encodeURIComponent(cardType) + '&employee_type=Permanent%20Employee')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var sel = document.getElementById('sub_type');
                sel.innerHTML = '<option value="">Select Sub Type</option>';
                (data.sub_types || []).forEach(function(o) {
                    var opt = document.createElement('option');
                    opt.value = o.value;
                    opt.textContent = o.text;
                    if (o.value === currentSubTypeEdit) opt.selected = true;
                    sel.appendChild(opt);
                });
                if (!sel.value && currentSubTypeEdit) {
                    var addOpt = document.createElement('option');
                    addOpt.value = currentSubTypeEdit;
                    addOpt.textContent = currentSubTypeEdit;
                    addOpt.selected = true;
                    sel.appendChild(addOpt);
                }
            })
            .catch(function() {
                if (currentSubTypeEdit) {
                    var sel = document.getElementById('sub_type');
                    if (sel.options.length <= 1) {
                        var opt = document.createElement('option');
                        opt.value = currentSubTypeEdit;
                        opt.textContent = currentSubTypeEdit;
                        opt.selected = true;
                        sel.appendChild(opt);
                    }
                }
            });
    }

    document.addEventListener('DOMContentLoaded', function() {
        editLoadSubTypes();
    });
    document.getElementById('card_type')?.addEventListener('change', function() {
        currentSubTypeEdit = '';
        editLoadSubTypes();
    });

    // Enable Bootstrap validation
    (function() {
        'use strict';
        window.addEventListener('load', function() {
            const forms = document.querySelectorAll('.needs-validation');
            Array.from(forms).forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });
        }, false);
    })();

    function displayFileName(input, displayElementId) {
        const fileName = input.files[0]?.name || '';
        document.getElementById(displayElementId).textContent = fileName ? '✓ Selected: ' + fileName : '';
    }

    document.getElementById('photoUploadArea')?.addEventListener('click', function() {
        document.getElementById('photo').click();
    });
    document.getElementById('photoUploadArea')?.addEventListener('dragover', function(e) {
        e.preventDefault();
        this.classList.add('idcard-upload-zone-active');
    });
    document.getElementById('photoUploadArea')?.addEventListener('dragleave', function(e) {
        e.preventDefault();
        this.classList.remove('idcard-upload-zone-active');
    });
    document.getElementById('photoUploadArea')?.addEventListener('drop', function(e) {
        e.preventDefault();
        const files = e.dataTransfer.files;
        if (files.length) {
            document.getElementById('photo').files = files;
            displayFileName(document.getElementById('photo'), 'photoName');
        }
        this.classList.remove('idcard-upload-zone-active');
    });

    document.getElementById('joiningLetterUploadArea')?.addEventListener('click', function() {
        document.getElementById('joining_letter').click();
    });
    document.getElementById('joiningLetterUploadArea')?.addEventListener('dragover', function(e) {
        e.preventDefault();
        this.classList.add('idcard-upload-zone-active');
    });
    document.getElementById('joiningLetterUploadArea')?.addEventListener('dragleave', function(e) {
        e.preventDefault();
        this.classList.remove('idcard-upload-zone-active');
    });
    document.getElementById('joiningLetterUploadArea')?.addEventListener('drop', function(e) {
        e.preventDefault();
        const files = e.dataTransfer.files;
        if (files.length) {
            document.getElementById('joining_letter').files = files;
            displayFileName(document.getElementById('joining_letter'), 'joiningLetterName');
        }
        this.classList.remove('idcard-upload-zone-active');
    });

    document.getElementById('documentsUploadAreaEdit')?.addEventListener('click', function() {
        document.getElementById('documents_edit')?.click();
    });
    document.getElementById('documentsUploadAreaEdit')?.addEventListener('dragover', function(e) {
        e.preventDefault();
        this.classList.add('idcard-upload-zone-active');
    });
    document.getElementById('documentsUploadAreaEdit')?.addEventListener('dragleave', function(e) {
        e.preventDefault();
        this.classList.remove('idcard-upload-zone-active');
    });
    document.getElementById('documentsUploadAreaEdit')?.addEventListener('drop', function(e) {
        e.preventDefault();
        const files = e.dataTransfer.files;
        const inp = document.getElementById('documents_edit');
        if (files.length && inp) {
            inp.files = files;
            displayFileName(inp, 'documentsEditName');
        }
        this.classList.remove('idcard-upload-zone-active');
    });

    document.getElementById('request_for')?.addEventListener('change', function() {
        const dupEl = document.getElementById('duplicationExtensionEdit');
        const showDup = ['Replacement', 'Duplication', 'Extension'];
        const isDupExt = showDup.includes(this.value);
        if (dupEl) dupEl.style.display = isDupExt ? '' : 'none';
        const idValid = document.getElementById('id_card_valid_upto');
        if (idValid) idValid.disabled = isDupExt;
        ['duplication_reason_edit', 'id_card_number_edit', 'id_card_valid_from_edit', 'id_card_valid_upto_edit', 'fir_receipt_edit', 'payment_receipt_edit'].forEach(function(id) {
            const el = document.getElementById(id);
            if (el) el.disabled = !isDupExt;
        });
    });
    document.getElementById('duplication_reason_edit')?.addEventListener('change', function() {
        const firField = document.getElementById('firReceiptFieldEdit');
        if (firField) firField.style.display = this.value === 'Lost' ? '' : 'none';
    });
    document.getElementById('duplicationExtensionModalEdit')?.addEventListener('shown.bs.modal', function() {
        document.getElementById('duplication_reason_edit')?.dispatchEvent(new Event('change'));
    });
    document.getElementById('duplicationExtensionModalEdit')?.addEventListener('hidden.bs.modal', function() {
        const reason = document.getElementById('duplication_reason_edit')?.value;
        const validFrom = document.getElementById('id_card_valid_from_edit')?.value;
        const validUpto = document.getElementById('id_card_valid_upto_edit')?.value;
        const summary = [reason, validFrom, validUpto].filter(Boolean).join(' | ') || 'Not filled';
        document.getElementById('duplicationSummaryEdit').textContent = summary ? '(' + summary + ')' : '';
        if (['Duplication', 'Extension'].includes(document.getElementById('request_for')?.value)) {
            const idValid = document.getElementById('id_card_valid_upto');
            if (idValid) idValid.value = validUpto;
        }
    });
    document.getElementById('fir_receipt_edit')?.addEventListener('change', function() {
        if (this.files?.[0]) {
            document.getElementById('firReceiptPlaceholderEdit')?.classList.add('d-none');
            document.getElementById('firReceiptPreviewEdit')?.classList.remove('d-none');
            document.getElementById('firReceiptFileNameEdit').textContent = this.files[0].name;
        }
    });
    document.getElementById('payment_receipt_edit')?.addEventListener('change', function() {
        if (this.files?.[0]) {
            document.getElementById('paymentReceiptPlaceholderEdit')?.classList.add('d-none');
            document.getElementById('paymentReceiptPreviewEdit')?.classList.remove('d-none');
            document.getElementById('paymentReceiptFileNameEdit').textContent = this.files[0].name;
        }
    });
    document.getElementById('firReceiptRemoveEdit')?.addEventListener('click', function(e) {
        e.stopPropagation();
        document.getElementById('fir_receipt_edit').value = '';
        document.getElementById('firReceiptPlaceholderEdit')?.classList.remove('d-none');
        document.getElementById('firReceiptPreviewEdit')?.classList.add('d-none');
        document.getElementById('firReceiptFileNameEdit').textContent = '';
    });
    document.getElementById('paymentReceiptRemoveEdit')?.addEventListener('click', function(e) {
        e.stopPropagation();
        document.getElementById('payment_receipt_edit').value = '';
        document.getElementById('paymentReceiptPlaceholderEdit')?.classList.remove('d-none');
        document.getElementById('paymentReceiptPreviewEdit')?.classList.add('d-none');
        document.getElementById('paymentReceiptFileNameEdit').textContent = '';
    });
    document.getElementById('firReceiptUploadAreaEdit')?.addEventListener('click', function(e) {
        if (!e.target.closest('button')) document.getElementById('fir_receipt_edit').click();
    });
    document.getElementById('paymentReceiptUploadAreaEdit')?.addEventListener('click', function(e) {
        if (!e.target.closest('button')) document.getElementById('payment_receipt_edit').click();
    });
    if (['Replacement', 'Duplication', 'Extension'].includes(document.getElementById('request_for')?.value)) {
        document.getElementById('id_card_valid_upto').disabled = true;
    }
</script>
<style>
.idcard-upload-zone-active {
    background-color: #e7f1ff !important;
    border-color: #004384 !important;
}
.idcard-upload-zone-active .idcard-upload-icon {
    color: #004384 !important;
}
</style>
@endsection
