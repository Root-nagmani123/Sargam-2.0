@extends('admin.layouts.master')
@section('title', 'Generate New ID Card')
@section('content')
<div class="container-fluid idcard-create-page">
    <x-breadcrum title="Generate New ID Card"></x-breadcrum>
  
    @if(count($errors) > 0)
    <div class="alert alert-danger">
        <ul>
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif
    @if(session('success'))
    <div class="alert alert-success">
        {{ session('success') }}
    </div>
    @endif

    <form action="{{ route('admin.employee_idcard.store') }}" method="POST" enctype="multipart/form-data" class="needs-validation" id="idcardForm" novalidate>
        @csrf

        <fieldset class="ds-form-section">
            <legend class="ds-form-section-title">Employee type</legend>
            @php
                $lockedType = $lockedEmployeeType ?? null;
                $selectedType = old('employee_type', $lockedType ?: 'Permanent Employee');
            @endphp
            <div class="d-flex flex-wrap gap-4 align-items-center">
                <div class="form-check idcard-radio-option mb-0">
                    <input class="form-check-input" type="radio" name="employee_type" id="permanent" value="Permanent Employee"
                           {{ $selectedType == 'Permanent Employee' ? 'checked' : '' }} @if($lockedType === 'Contractual Employee') disabled @endif required>
                    <label class="form-check-label" for="permanent">Permanent Employee</label>
                </div>
                <div class="form-check idcard-radio-option mb-0">
                    <input class="form-check-input" type="radio" name="employee_type" id="contractual" value="Contractual Employee"
                           {{ $selectedType == 'Contractual Employee' ? 'checked' : '' }} required>
                    <label class="form-check-label" for="contractual">Contractual Employee</label>
                </div>
            </div>
            @if($lockedType === 'Contractual Employee')
                <div class="ds-form-help mt-2">
                    Your profile type is <strong>{{ $lockedType }}</strong>. Only this type is allowed.
                </div>
            @endif
        </fieldset>

            @php
                $cardTypes = $cardTypes ?? [];
                $oldCardType = old('card_type', '');
                $oldSubType = old('sub_type', '');
                $oldRequestFor = old('request_for', '');
                $oldName = old('name', '');
                $oldDesignation = old('designation', '');
                $oldDob = old('date_of_birth', '');
                $oldAcademy = old('academy_joining', '');
                $defaultIdCardValidUptoOneYear = now()->addYear()->format('Y-m-d');
                $oldIdValid = old('id_card_valid_upto', $defaultIdCardValidUptoOneYear);
                $oldMobile = old('mobile_number', '');
                $oldBlood = old('blood_group', '');
            @endphp
            <input type="hidden" name="employee_master_pk" id="employee_master_pk_input" value="{{ old('employee_master_pk') }}">

            <!-- ========== PERMANENT EMPLOYEE VIEW ========== -->
            <div id="permanent-view" class="idcard-view-fields">
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Card details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="card_type_perm" class="ds-form-label">Card Type <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="card_type" id="card_type_perm" class="form-select ds-control idcard-perm-field idcard-step-field @error('card_type') is-invalid @enderror" data-field="card_type" required aria-required="true" @error('card_type') aria-invalid="true" aria-describedby="card_type_perm_error" @enderror>
                            <option value="">Select Card Type</option>
                            @foreach($cardTypes as $ct)
                                <option value="{{ $ct }}" {{ $oldCardType == $ct ? 'selected' : '' }}>{{ $ct }}</option>
                            @endforeach
                        </select>
                        @error('card_type')<div id="card_type_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="sub_type_perm" class="ds-form-label">Sub Type <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="sub_type" id="sub_type_perm" class="form-select ds-control idcard-perm-field idcard-step-field @error('sub_type') is-invalid @enderror" data-field="sub_type" required aria-required="true" @error('sub_type') aria-invalid="true" aria-describedby="sub_type_perm_error" @enderror>
                            <option value="">Select Sub Type</option>
                        </select>
                        @error('sub_type')<div id="sub_type_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="request_for_perm" class="ds-form-label">Request For <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="request_for" id="request_for_perm" class="form-select ds-control idcard-perm-field idcard-step-field @error('request_for') is-invalid @enderror" data-field="request_for" required aria-required="true" @error('request_for') aria-invalid="true" aria-describedby="request_for_perm_error" @enderror>
                            <option value="">Select Request</option>
                            <option value="Own ID Card" {{ $oldRequestFor == 'Own ID Card' ? 'selected' : '' }}>Own ID Card</option>
                            {{--<option value="Replacement" {{ $oldRequestFor == 'Replacement' ? 'selected' : '' }}>Replacement</option>
                            <option value="Duplication" {{ $oldRequestFor == 'Duplication' ? 'selected' : '' }}>Duplication</option>
                            <option value="Extension" {{ $oldRequestFor == 'Extension' ? 'selected' : '' }}>Extension</option> --}}
                        </select>
                        @error('request_for')<div id="request_for_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 duplication-extension-field" id="duplicationExtensionPerm" style="display:none;">
                    </div>
                </div>
            </div>
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Employee details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name_perm" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="name" id="name_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('name') is-invalid @enderror" data-field="name" value="{{ $oldName }}" required aria-required="true" @error('name') aria-invalid="true" aria-describedby="name_perm_error" @enderror>
                        @error('name')<div id="name_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="designation_perm" class="ds-form-label">Designation</label>
                        <input type="text" name="designation" id="designation_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('designation') is-invalid @enderror" data-field="designation" value="{{ $oldDesignation }}" @error('designation') aria-invalid="true" aria-describedby="designation_perm_error" @enderror>
                        @error('designation')<div id="designation_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="father_name_perm" class="ds-form-label">Father Name</label>
                        <input type="text" name="father_name" id="father_name_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('father_name') is-invalid @enderror" data-field="father_name" value="{{ old('father_name', '') }}" @error('father_name') aria-invalid="true" aria-describedby="father_name_perm_error" @enderror>
                        @error('father_name')<div id="father_name_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="date_of_birth_perm" class="ds-form-label">Date of Birth</label>
                        <input type="date" name="date_of_birth" id="date_of_birth_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('date_of_birth') is-invalid @enderror" data-field="date_of_birth" value="{{ $oldDob }}" @error('date_of_birth') aria-invalid="true" aria-describedby="date_of_birth_perm_error" @enderror>
                        @error('date_of_birth')<div id="date_of_birth_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="academy_joining_perm" class="ds-form-label">Academy Joining</label>
                        <input type="date" name="academy_joining" id="academy_joining_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('academy_joining') is-invalid @enderror" data-field="academy_joining" value="{{ $oldAcademy }}" @error('academy_joining') aria-invalid="true" aria-describedby="academy_joining_perm_error" @enderror>
                        @error('academy_joining')<div id="academy_joining_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="mobile_number_perm" class="ds-form-label">Mobile Number</label>
                        <input type="tel" name="mobile_number" id="mobile_number_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('mobile_number') is-invalid @enderror" data-field="mobile_number" value="{{ $oldMobile }}" placeholder="10 digit mobile number" @error('mobile_number') aria-invalid="true" aria-describedby="mobile_number_perm_error" @enderror>
                        @error('mobile_number')<div id="mobile_number_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="telephone_number_perm" class="ds-form-label">Telephone Number</label>
                        <input type="tel" name="telephone_number" id="telephone_number_perm" class="form-control ds-control idcard-perm-field idcard-autofill-field @error('telephone_number') is-invalid @enderror" data-field="telephone_number" value="{{ old('telephone_number', '') }}" @error('telephone_number') aria-invalid="true" aria-describedby="telephone_number_perm_error" @enderror>
                        @error('telephone_number')<div id="telephone_number_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="blood_group_perm" class="ds-form-label">Blood Group <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="blood_group" id="blood_group_perm" class="form-select ds-control idcard-perm-field @error('blood_group') is-invalid @enderror" data-field="blood_group" required aria-required="true" @error('blood_group') aria-invalid="true" aria-describedby="blood_group_perm_error" @enderror>
                            <option value="">Select Blood Group</option>
                            <option value="O+ve" {{ $oldBlood == 'O+ve' ? 'selected' : '' }}>O+ve</option>
                            <option value="O+" {{ $oldBlood == 'O+' ? 'selected' : '' }}>O+</option>
                            <option value="O-" {{ $oldBlood == 'O-' ? 'selected' : '' }}>O-</option>
                            <option value="A+" {{ $oldBlood == 'A+' ? 'selected' : '' }}>A+</option>
                            <option value="A-" {{ $oldBlood == 'A-' ? 'selected' : '' }}>A-</option>
                            <option value="B+" {{ $oldBlood == 'B+' ? 'selected' : '' }}>B+</option>
                            <option value="B-" {{ $oldBlood == 'B-' ? 'selected' : '' }}>B-</option>
                            <option value="AB+" {{ $oldBlood == 'AB+' ? 'selected' : '' }}>AB+</option>
                            <option value="AB-" {{ $oldBlood == 'AB-' ? 'selected' : '' }}>AB-</option>
                        </select>
                        @error('blood_group')<div id="blood_group_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_card_valid_from_perm" class="ds-form-label">ID Card Valid From</label>
                        <input type="date" name="id_card_valid_from" id="id_card_valid_from_perm" class="form-control ds-control idcard-perm-field @error('id_card_valid_from') is-invalid @enderror" value="{{ old('id_card_valid_from', now()->format('Y-m-d')) }}" placeholder="DD/MM/YYYY" @error('id_card_valid_from') aria-invalid="true" aria-describedby="id_card_valid_from_perm_error" @enderror>
                        @error('id_card_valid_from')<div id="id_card_valid_from_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_card_valid_upto_perm" class="ds-form-label">ID Card Valid Upto</label>
                        <input type="date" name="id_card_valid_upto" id="id_card_valid_upto_perm" class="form-control ds-control idcard-perm-field @error('id_card_valid_upto') is-invalid @enderror" data-field="id_card_valid_upto" value="{{ $oldIdValid }}" placeholder="DD/MM/YYYY" min="{{ now()->format('Y-m-d') }}" @error('id_card_valid_upto') aria-invalid="true" aria-describedby="id_card_valid_upto_perm_error" @enderror>
                        @error('id_card_valid_upto')<div id="id_card_valid_upto_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Documents</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="photo_perm" class="ds-form-label">Upload Photo <span class="ds-req" aria-hidden="true">*</span></label>
                        <label for="photo_perm" class="idcard-upload-zone position-relative d-block cursor-pointer mb-0" id="photoUploadAreaPerm" style="cursor:pointer;">
                            <input type="file" name="photo_perm" id="photo_perm" class="visually-hidden idcard-perm-field @error('photo') is-invalid @enderror" data-field="photo" accept="image/*" required aria-required="true" aria-describedby="photo_perm_help @error('photo')photo_error @enderror" @error('photo') aria-invalid="true" @enderror>
                            <div class="idcard-upload-placeholder" id="photoPlaceholderPerm">
                                <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                            </div>
                            <div class="idcard-upload-preview d-none" id="photoPreviewPerm">
                                <img src="" alt="Preview" class="idcard-preview-img" id="photoPreviewImgPerm">
                                <span class="idcard-preview-remove btn btn-sm btn-danger position-absolute top-0 end-0 m-1" id="photoRemovePerm" aria-label="Remove photo" role="button" tabindex="0">&times;</span>
                            </div>
                        </label>
                        <div id="photo_perm_help" class="ds-form-help">Allowed: JPG, PNG, GIF. Max size: 2 MB</div>
                        @error('photo')<div id="photo_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="joining_letter_perm" class="ds-form-label">Upload Joining Letter <span class="ds-req" aria-hidden="true">*</span></label>
                        <label for="joining_letter_perm" class="idcard-upload-zone position-relative d-block cursor-pointer mb-0" id="joiningLetterUploadAreaPerm" style="cursor:pointer;">
                            <input type="file" name="joining_letter" id="joining_letter_perm" class="visually-hidden idcard-perm-field @error('joining_letter') is-invalid @enderror" data-field="joining_letter" accept=".pdf,.doc,.docx" aria-required="true" aria-describedby="joining_letter_perm_help @error('joining_letter')joining_letter_perm_error @enderror" @error('joining_letter') aria-invalid="true" @enderror>
                            <div class="idcard-upload-placeholder" id="joiningLetterPlaceholderPerm">
                                <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                            </div>
                            <div class="idcard-upload-preview idcard-doc-preview idcard-joining-doc-selected d-none" id="joiningLetterPreviewPerm">
                                <i class="material-icons material-symbols-rounded idcard-doc-icon text-success">description</i>
                                <span class="small text-muted d-block">Selected file:</span>
                                <span class="idcard-doc-name fw-semibold text-success" id="joiningLetterFileNamePerm"></span>
                                <div class="d-flex gap-2 justify-content-center flex-wrap mt-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="joiningLetterPreviewBtnPerm" aria-label="Preview joining letter">
                                        <i class="material-icons material-symbols-rounded" style="font-size:1rem;vertical-align:middle;">visibility</i> Preview
                                    </button>
                                    <span class="idcard-preview-remove btn btn-sm btn-danger" id="joiningLetterRemovePerm" aria-label="Remove joining letter" role="button" tabindex="0">&times;</span>
                                </div>
                            </div>
                        </label>
                        <div id="joining_letter_perm_help" class="ds-form-help">Allowed: PDF, DOC, DOCX. Max size: 5 MB</div>
                        <div id="joiningLetterSuccessPerm" class="small text-success mt-1 d-none fw-medium" role="status"><i class="material-icons material-symbols-rounded" style="font-size:1rem;vertical-align:middle;">check_circle</i> <span id="joiningLetterSuccessTextPerm">Joining document selected — will be uploaded on submit.</span></div>
                        @error('joining_letter')<div id="joining_letter_perm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            </div>

            <!-- ========== CONTRACTUAL EMPLOYEE VIEW ========== -->
            <div id="contractual-view" class="idcard-view-fields" style="display: none;">
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Card details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="card_type_cont" class="ds-form-label">Card Type <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="card_type" id="card_type_cont" class="form-select ds-control idcard-cont-field idcard-step-field" required disabled aria-required="true">
                            <option value="">Select Card Type</option>
                            @foreach($cardTypes as $ct)
                                <option value="{{ $ct }}" {{ $oldCardType == $ct ? 'selected' : '' }}>{{ $ct }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="sub_type_cont" class="ds-form-label">Sub Type <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="sub_type" id="sub_type_cont" class="form-select ds-control idcard-cont-field idcard-step-field" required disabled aria-required="true">
                            <option value="">Select Sub Type</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="request_for" id="request_for_cont" value="{{ old('request_for', 'Others ID Card') }}" class="idcard-cont-field idcard-step-field" autocomplete="off">
                        <p class="ds-form-help mb-0">Contractual new ID card is always <strong>Others ID Card</strong> — enter the beneficiary&rsquo;s details below.</p>
                    </div>
                    <div class="col-12 duplication-extension-field" id="duplicationExtensionCont" style="display:none;">
                    </div>
                    <!-- Contractual: Left col = Name, DOB, Academy Joining, Mobile, Section | Right col = Designation, Father Name, ID Card Valid upto, Vender/Org, Approval Authority -->
                </div>
            </div>
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Employee details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name_cont" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="name" id="name_cont" class="form-control ds-control idcard-cont-field idcard-autofill-field" value="{{ $oldName }}" disabled required placeholder="Name" aria-required="true">
                    </div>
                    <div class="col-md-6">
                        <label for="designation_cont" class="ds-form-label">Designation <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="designation" id="designation_cont" class="form-control ds-control idcard-cont-field idcard-autofill-field" value="{{ $oldDesignation }}" disabled required placeholder="Designation" aria-required="true">
                    </div>
                    <div class="col-md-6">
                        <label for="date_of_birth_cont" class="ds-form-label">Date Of Birth <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="date" name="date_of_birth" id="date_of_birth_cont" class="form-control ds-control idcard-cont-field idcard-autofill-field" value="{{ $oldDob }}" disabled required aria-required="true">
                    </div>
                    <div class="col-md-6">
                        <label for="father_name_cont" class="ds-form-label">Father Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="father_name" id="father_name_cont" class="form-control ds-control idcard-cont-field idcard-autofill-field @error('father_name') is-invalid @enderror" value="{{ old('father_name', '') }}" disabled required placeholder="Father Name" aria-required="true" @error('father_name') aria-invalid="true" aria-describedby="father_name_cont_error" @enderror>
                        @error('father_name')<div id="father_name_cont_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="academy_joining_cont" class="ds-form-label">Academy Joining <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="date" name="academy_joining" id="academy_joining_cont" class="form-control ds-control idcard-cont-field idcard-autofill-field" value="{{ $oldAcademy }}" disabled required aria-required="true">
                    </div>
                    <div class="col-md-6">
                        <label for="id_card_valid_upto_cont" class="ds-form-label">ID Card Valid Upto <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="date" name="id_card_valid_upto" id="id_card_valid_upto_cont" class="form-control ds-control idcard-cont-field " value="{{ old('id_card_valid_upto', $defaultIdCardValidUptoOneYear) }}" min="{{ now()->format('Y-m-d') }}" required aria-required="true">
                    </div>
                    <div class="col-md-6">
                        <label for="mobile_number_cont" class="ds-form-label">Mobile Number <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="tel" name="mobile_number" id="mobile_number_cont" class="form-control ds-control idcard-cont-field idcard-autofill-field" value="{{ $oldMobile }}" placeholder="10 digit mobile number" disabled required aria-required="true">
                    </div>
                    
                    <div class="col-md-6">
                        <label for="vendor_organization_name_cont" class="ds-form-label">Vender / Organization Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="vendor_organization_name" id="vendor_organization_name_cont" class="form-control ds-control idcard-cont-field @error('vendor_organization_name') is-invalid @enderror" value="{{ old('vendor_organization_name') }}" disabled required placeholder="Vender / Organization Name" aria-required="true" @error('vendor_organization_name') aria-invalid="true" aria-describedby="vendor_organization_name_cont_error" @enderror>
                        @error('vendor_organization_name')<div id="vendor_organization_name_cont_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="section_cont" class="ds-form-label">Section <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="section" id="section_cont" class="form-select ds-control idcard-cont-field @error('section') is-invalid @enderror" disabled required aria-required="true" @error('section') aria-invalid="true" aria-describedby="section_cont_error" @enderror>
                            <option value="">--Select--</option>
                            @if(!empty($userDepartmentName))
                                <option value="{{ $userDepartmentName }}" {{ old('section', $userDepartmentName) == $userDepartmentName ? 'selected' : '' }}>{{ $userDepartmentName }}</option>
                            @endif
                        </select>
                        @error('section')<div id="section_cont_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="approval_authority_cont" class="ds-form-label">Approval Authority <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="approval_authority" id="approval_authority_cont" class="form-select ds-control idcard-cont-field @error('approval_authority') is-invalid @enderror" disabled required aria-required="true" @error('approval_authority') aria-invalid="true" aria-describedby="approval_authority_cont_error" @enderror>
                            <option value="">--Select--</option>
                            @foreach($approvalAuthorityEmployees ?? [] as $emp)
                                @php $empName = trim(($emp->first_name ?? '') . ' ' . ($emp->last_name ?? '')); @endphp
                                <option value="{{ $emp->pk }}" {{ old('approval_authority') == $emp->pk ? 'selected' : '' }}>{{ $empName }}{{ $emp->designation ? ' (' . $emp->designation->designation_name . ')' : '' }}</option>
                            @endforeach
                        </select>
                        @error('approval_authority')<div id="approval_authority_cont_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="blood_group_cont" class="ds-form-label">Blood Group <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="blood_group" id="blood_group_cont" class="form-select ds-control idcard-cont-field"  required aria-required="true">
                            <option value="">Select Blood Group</option>
                            <option value="O+ve" {{ $oldBlood == 'O+ve' ? 'selected' : '' }}>O+ve</option>
                            <option value="O+" {{ $oldBlood == 'O+' ? 'selected' : '' }}>O+</option>
                            <option value="O-" {{ $oldBlood == 'O-' ? 'selected' : '' }}>O-</option>
                            <option value="A+" {{ $oldBlood == 'A+' ? 'selected' : '' }}>A+</option>
                            <option value="A-" {{ $oldBlood == 'A-' ? 'selected' : '' }}>A-</option>
                            <option value="B+" {{ $oldBlood == 'B+' ? 'selected' : '' }}>B+</option>
                            <option value="B-" {{ $oldBlood == 'B-' ? 'selected' : '' }}>B-</option>
                            <option value="AB+" {{ $oldBlood == 'AB+' ? 'selected' : '' }}>AB+</option>
                            <option value="AB-" {{ $oldBlood == 'AB-' ? 'selected' : '' }}>AB-</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Documents</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="photo_cont" class="ds-form-label">Upload Photo <span class="ds-req" aria-hidden="true">*</span></label>
                        <label for="photo_cont" class="idcard-upload-zone position-relative d-block cursor-pointer mb-0" id="photoUploadAreaCont" style="cursor:pointer;">
                            <input type="file" name="photo_cont" id="photo_cont" class="visually-hidden idcard-cont-field" accept="image/*" required aria-required="true" aria-describedby="photo_cont_help">
                            <div class="idcard-upload-placeholder" id="photoPlaceholderCont">
                                <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                            </div>
                            <div class="idcard-upload-preview d-none" id="photoPreviewCont">
                                <img src="" alt="Preview" class="idcard-preview-img" id="photoPreviewImgCont">
                                <span class="idcard-preview-remove btn btn-sm btn-danger position-absolute top-0 end-0 m-1" id="photoRemoveCont" aria-label="Remove photo" role="button" tabindex="0">&times;</span>
                            </div>
                        </label>
                        <div id="photo_cont_help" class="ds-form-help">Allowed: JPG, PNG, GIF. Max size: 2 MB</div>
                    </div>
                    <div class="col-md-6">
                        <label for="documents" class="ds-form-label">Upload supporting document <span class="ds-req" aria-hidden="true">*</span></label>
                        <div class="alert alert-light border small py-2 px-3 mb-2 mb-md-3 text-body-secondary" role="note">
                            <strong class="text-dark d-block mb-1">What to attach (one combined file)</strong>
                            Upload a single <strong>PDF</strong> or <strong>DOC/DOCX</strong> (max 5 MB) that clearly shows at least one of the following, as applicable:
                            <ul class="mb-0 mt-1 ps-3">
                                <li>Appointment letter / offer or engagement order</li>
                                <li>Joining letter or joining report</li>
                                <li>Contract / agreement with vendor or organization</li>
                                <li>Any other official proof of engagement for this ID card request</li>
                            </ul>
                            <p class="mb-0 mt-2 small"><span class="text-dark">Note:</span> Not required when <strong>Request for</strong> is Replacement, Duplication, or Extension (modal flow applies).</p>
                        </div>
                        <label for="documents" class="idcard-upload-zone position-relative d-block cursor-pointer mb-0" id="documentsUploadArea" style="cursor:pointer;">
                            <input type="file" name="documents" id="documents" class="visually-hidden idcard-cont-field @error('documents') is-invalid @enderror" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" aria-required="true" aria-describedby="documents_help @error('documents')documents_error @enderror" @error('documents') aria-invalid="true" @enderror>
                            <div class="idcard-upload-placeholder" id="documentsPlaceholder">
                                <i class="material-icons material-symbols-rounded idcard-upload-icon">upload_file</i>
                                <p class="mt-2 mb-0">Click to upload or drag and drop</p>
                            </div>
                            <div class="idcard-upload-preview idcard-doc-preview idcard-joining-doc-selected d-none" id="documentsPreview">
                                <i class="material-icons material-symbols-rounded idcard-doc-icon text-success">description</i>
                                <span class="small text-muted d-block">Selected file:</span>
                                <span class="idcard-doc-name fw-semibold text-success" id="documentsFileName"></span>
                                <div class="d-flex gap-2 justify-content-center flex-wrap mt-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="documentsPreviewBtn" aria-label="Preview document">
                                        <i class="material-icons material-symbols-rounded" style="font-size:1rem;vertical-align:middle;">visibility</i> Preview
                                    </button>
                                    <span class="idcard-preview-remove btn btn-sm btn-danger" id="documentsRemove" aria-label="Remove document" role="button" tabindex="0">&times;</span>
                                </div>
                            </div>
                        </label>
                        <div id="documents_help" class="ds-form-help">Allowed: PDF, DOC, DOCX. Max size: 5 MB</div>
                        <div id="documentsSuccess" class="small text-success mt-1 d-none fw-medium" role="status"><i class="material-icons material-symbols-rounded" style="font-size:1rem;vertical-align:middle;">check_circle</i> <span id="documentsSuccessText">Document selected — will be uploaded on submit.</span></div>
                        @error('documents')<div id="documents_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            </div>

        <p class="ds-form-help mb-0">Fields marked <span class="ds-req" aria-hidden="true">*</span> are mandatory.</p>

        <div class="ds-form-footer">
            <a href="{{ route('admin.employee_idcard.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>

        <!-- Duplication / Extension Modal (inside form for submission) -->
    <div class="modal fade" id="duplicationExtensionModal" tabindex="-1" aria-labelledby="duplicationExtensionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content ds-modal border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title" id="duplicationExtensionModalLabel">Add Duplicate / Extension ID Card Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="ds-form-help mt-0 mb-3">Fill the following details for Duplication (Expired / Lost / Damaged) or Extension requests.</p>
                    <div class="row g-3">
                        <div class="col-md-6" id="duplicationReasonField">
                            <label for="duplication_reason_modal" class="ds-form-label">Reason for Applying Duplicate Card <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="duplication_reason" id="duplication_reason_modal" class="form-select ds-control @error('duplication_reason') is-invalid @enderror" aria-required="true" @error('duplication_reason') aria-invalid="true" aria-describedby="duplication_reason_modal_error" @enderror>
                                <option value="">Select Reason</option>
                                <option value="Expired Card" {{ old('duplication_reason') == 'Expired Card' ? 'selected' : '' }}>Expired Card</option>
                                <option value="Lost" {{ old('duplication_reason') == 'Lost' ? 'selected' : '' }}>Card Lost</option>
                                <option value="Damage" {{ old('duplication_reason') == 'Damage' ? 'selected' : '' }}>Card Damaged</option>
                            </select>
                            @error('duplication_reason')<div id="duplication_reason_modal_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="id_card_number_modal" class="ds-form-label">ID Card Number</label>
                            <input type="text" name="id_card_number" id="id_card_number_modal" class="form-control ds-control @error('id_card_number') is-invalid @enderror" value="{{ old('id_card_number') }}" placeholder="e.g. NOP00148" @error('id_card_number') aria-invalid="true" aria-describedby="id_card_number_modal_error" @enderror>
                            @error('id_card_number')<div id="id_card_number_modal_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="id_card_valid_from_modal" class="ds-form-label">ID Card Valid From</label>
                            <input type="text" name="id_card_valid_from" id="id_card_valid_from_modal" class="form-control ds-control @error('id_card_valid_from') is-invalid @enderror" value="{{ old('id_card_valid_from') }}" placeholder="DD/MM/YYYY" @error('id_card_valid_from') aria-invalid="true" aria-describedby="id_card_valid_from_modal_error" @enderror>
                            @error('id_card_valid_from')<div id="id_card_valid_from_modal_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="id_card_valid_upto_modal" class="ds-form-label">ID Card Valid Upto <span class="text-muted">(New validity for Extension)</span></label>
                            <input type="text" name="id_card_valid_upto" id="id_card_valid_upto_modal" class="form-control ds-control @error('id_card_valid_upto') is-invalid @enderror" value="{{ old('id_card_valid_upto', $oldIdValid ?? '') }}" placeholder="DD/MM/YYYY" @error('id_card_valid_upto') aria-invalid="true" aria-describedby="id_card_valid_upto_modal_error" @enderror>
                            @error('id_card_valid_upto')<div id="id_card_valid_upto_modal_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6" id="firReceiptField" style="display:none;">
                            <label for="fir_receipt_modal" class="ds-form-label">Upload FIR (First Information Report) <span class="ds-req" aria-hidden="true">*</span> <span class="text-muted">(Required when Card Lost)</span></label>
                            <div class="idcard-upload-zone position-relative" id="firReceiptUploadArea">
                                <input type="file" name="fir_receipt" id="fir_receipt_modal" class="visually-hidden @error('fir_receipt') is-invalid @enderror" accept=".pdf,.doc,.docx,image/*" @error('fir_receipt') aria-invalid="true" aria-describedby="fir_receipt_modal_error" @enderror>
                                <div class="idcard-upload-placeholder" id="firReceiptPlaceholder">
                                    <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                    <p class="mt-2 mb-0 small">Upload FIR filed against lost card</p>
                                    <p class="mb-0 small text-muted">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</p>
                                </div>
                                <div class="idcard-upload-preview idcard-doc-preview d-none" id="firReceiptPreview">
                                    <i class="material-icons material-symbols-rounded idcard-doc-icon">description</i>
                                    <span class="idcard-doc-name" id="firReceiptFileName"></span>
                                    <button type="button" class="idcard-preview-remove btn btn-sm btn-danger" id="firReceiptRemove">&times;</button>
                                </div>
                            </div>
                            @error('fir_receipt')<div id="fir_receipt_modal_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="payment_receipt_modal" class="ds-form-label">Upload Payment Receipt</label>
                            <div class="idcard-upload-zone position-relative" id="paymentReceiptUploadArea">
                                <input type="file" name="payment_receipt" id="payment_receipt_modal" class="visually-hidden @error('payment_receipt') is-invalid @enderror" accept=".pdf,.doc,.docx,image/*" @error('payment_receipt') aria-invalid="true" aria-describedby="payment_receipt_modal_error" @enderror>
                                <div class="idcard-upload-placeholder" id="paymentReceiptPlaceholder">
                                    <i class="material-icons material-symbols-rounded idcard-upload-icon">upload</i>
                                    <p class="mt-2 mb-0 small">Click to upload</p>
                                    <p class="mb-0 small text-muted">Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5 MB</p>
                                </div>
                                <div class="idcard-upload-preview idcard-doc-preview d-none" id="paymentReceiptPreview">
                                    <i class="material-icons material-symbols-rounded idcard-doc-icon">description</i>
                                    <span class="idcard-doc-name" id="paymentReceiptFileName"></span>
                                    <button type="button" class="idcard-preview-remove btn btn-sm btn-danger" id="paymentReceiptRemove">&times;</button>
                                </div>
                            </div>
                            @error('payment_receipt')<div id="payment_receipt_modal_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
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
.idcard-create-page .breadcrumb { font-size: 0.8125rem; --bs-breadcrumb-divider: ">"; }
.idcard-create-page .breadcrumb-item a:hover { color: #004384 !important; }
.idcard-radio-option { margin-bottom: 0; }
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
.idcard-upload-zone:hover { background-color: #eef4fc; border-color: #004384; }
/* The file input inside is visually hidden but tabbable; show focus on the zone. */
.idcard-upload-zone:focus-within { border-color: var(--ds-primary); box-shadow: var(--ds-focus-ring); }
.idcard-upload-icon { font-size: 2.5rem !important; color: #6c757d; }
.idcard-upload-zone:hover .idcard-upload-icon { color: #004384; }
.idcard-upload-zone p { font-size: 0.875rem; color: #6c757d; margin-bottom: 0; }
.idcard-upload-zone-active { background-color: #e7f1ff !important; border-color: #004384 !important; }
.idcard-upload-zone-active .idcard-upload-icon { color: #004384 !important; }
.idcard-upload-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 120px; }
.idcard-upload-preview { position: relative; display: flex; align-items: center; justify-content: center; min-height: 140px; padding: 0.5rem; }
.idcard-preview-img { max-width: 100%; max-height: 180px; object-fit: contain; border-radius: 0.375rem; }
.idcard-preview-remove { width: 28px; height: 28px; padding: 0; font-size: 1.25rem; line-height: 1; border-radius: 50%; display: flex; align-items: center; justify-content: center; z-index: 2; box-shadow: 0 1px 3px rgba(0,0,0,0.2); cursor: pointer; }
.idcard-preview-remove:hover { background-color: #dc3545 !important; border-color: #dc3545 !important; color: #fff; }
.idcard-doc-preview { flex-direction: column; gap: 0.5rem; }
.idcard-doc-icon { font-size: 3rem !important; color: #6c757d; }
.idcard-doc-name { font-size: 0.875rem; color: #495057; text-align: center; word-break: break-all; padding: 0 1.5rem; }
.idcard-joining-doc-selected { background: #d4edda; border: 1px solid #28a745; border-radius: 0.5rem; min-height: 140px; }
.idcard-joining-doc-selected .idcard-doc-name { color: #155724; }
.duplication-reason-field .form-select.w-auto { min-width: 180px; }
</style>

<script>
(function() {
    'use strict';
    function initIdcardForm() {
    var form = document.getElementById('idcardForm');
    var permanentView = document.getElementById('permanent-view');
    var contractualView = document.getElementById('contractual-view');
    var permRad = document.getElementById('permanent');
    var contRad = document.getElementById('contractual');
    var lockedEmployeeType = @json($lockedEmployeeType ?? null);
    if (!form || !permanentView || !contractualView || !permRad || !contRad) return;

    function idcardSyncDocumentsRequired() {
        var docEl = document.getElementById('documents');
        if (!docEl) return;
        if (contractualView.style.display === 'none') {
            docEl.required = false;
            return;
        }
        var rf = document.getElementById('request_for_cont');
        var dup = rf && ['Replacement', 'Duplication', 'Extension'].indexOf(rf.value) !== -1;
        docEl.required = !dup;
    }

    /** Contractual + Others ID Card: beneficiary details entered manually; keep section / vendor / approver usable. */
    function idcardContractualOthersEnableManualEntry(clearValues) {
        if (contractualView.style.display === 'none') return;
        if (clearValues) {
            document.getElementById('employee_master_pk_input').value = '';
            contractualView.querySelectorAll('.idcard-autofill-field').forEach(function(el) {
                el.value = '';
            });
        }
        contractualView.querySelectorAll('.idcard-autofill-field').forEach(function(el) {
            el.disabled = false;
            el.removeAttribute('readonly');
        });
        ['section_cont', 'approval_authority_cont', 'vendor_organization_name_cont'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.disabled = false;
        });
        var vuOthers = document.getElementById('id_card_valid_upto_cont');
        if (vuOthers) vuOthers.value = idcardValidUptoOneYearFromToday();
        idcardSyncDocumentsRequired();
    }

    function showPermanent() {
        permanentView.style.display = 'block';
        contractualView.style.display = 'none';
        permanentView.querySelectorAll('.idcard-perm-field').forEach(function(el) { el.disabled = false; });
        contractualView.querySelectorAll('.idcard-cont-field').forEach(function(el) { el.disabled = true; });
        var photoPerm = document.getElementById('photo_perm');
        var photoCont = document.getElementById('photo_cont');
        if (photoPerm) photoPerm.required = true;
        if (photoCont) photoCont.required = false;
        idcardSyncDocumentsRequired();
    }

    function showContractual() {
        permanentView.style.display = 'none';
        contractualView.style.display = 'block';
        permanentView.querySelectorAll('.idcard-perm-field').forEach(function(el) {
            if (!(el.tagName === 'INPUT' && el.type === 'file')) el.disabled = true;
        });
        contractualView.querySelectorAll('.idcard-cont-field').forEach(function(el) { el.disabled = false; });
        var photoPerm = document.getElementById('photo_perm');
        var photoCont = document.getElementById('photo_cont');
        if (photoPerm) photoPerm.required = false;
        if (photoCont) photoCont.required = true;
        idcardSyncDocumentsRequired();
        var vuOnContShow = document.getElementById('id_card_valid_upto_cont');
        if (vuOnContShow && (!vuOnContShow.value || vuOnContShow.value.trim() === '')) {
            vuOnContShow.value = idcardValidUptoOneYearFromToday();
        }
    }

    /** Full wipe of both Permanent and Contractual fields + uploads + dup modal (used when switching employee type). */
    function idcardResetEntireForm() {
        var empPk = document.getElementById('employee_master_pk_input');
        if (empPk) empPk.value = '';

        ['duplication_reason_modal', 'id_card_number_modal', 'id_card_valid_from_modal', 'id_card_valid_upto_modal'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.value = '';
        });
        var firM = document.getElementById('fir_receipt_modal');
        if (firM) {
            firM.value = '';
            clearDocPreviewModal('firReceiptPlaceholder', 'firReceiptPreview', 'firReceiptFileName');
        }
        var payM = document.getElementById('payment_receipt_modal');
        if (payM) {
            payM.value = '';
            clearDocPreviewModal('paymentReceiptPlaceholder', 'paymentReceiptPreview', 'paymentReceiptFileName');
        }
        var dsp = document.getElementById('duplicationSummaryPerm');
        var dsc = document.getElementById('duplicationSummaryCont');
        if (dsp) dsp.textContent = '';
        if (dsc) dsc.textContent = '';

        function clearContainerFields(container) {
            if (!container) return;
            container.querySelectorAll('input, select, textarea').forEach(function(el) {
                if (el.type === 'file') {
                    el.value = '';
                    return;
                }
                if (el.tagName === 'SELECT') {
                    el.selectedIndex = 0;
                    return;
                }
                el.value = '';
            });
        }
        clearContainerFields(permanentView);
        clearContainerFields(contractualView);

        var rfc = document.getElementById('request_for_cont');
        if (rfc) rfc.value = 'Others ID Card';

        ['sub_type_perm', 'sub_type_cont'].forEach(function(id) {
            var st = document.getElementById(id);
            if (st) {
                st.innerHTML = '<option value="">Select Sub Type</option>';
                st.disabled = true;
            }
        });

        var ppm = document.getElementById('photo_perm');
        if (ppm) ppm.value = '';
        clearPhotoPreview('photoPlaceholderPerm', 'photoPreviewPerm', 'photoPreviewImgPerm');
        var pcm = document.getElementById('photo_cont');
        if (pcm) pcm.value = '';
        clearPhotoPreview('photoPlaceholderCont', 'photoPreviewCont', 'photoPreviewImgCont');
        var jlp = document.getElementById('joining_letter_perm');
        if (jlp) jlp.value = '';
        clearDocPreview('joiningLetterPlaceholderPerm', 'joiningLetterPreviewPerm', 'joiningLetterFileNamePerm');
        var jls = document.getElementById('joiningLetterSuccessPerm');
        var jlst = document.getElementById('joiningLetterSuccessTextPerm');
        if (jls) jls.classList.add('d-none');
        if (jlst) jlst.textContent = 'Joining document selected — will be uploaded on submit.';
        var jlc = document.getElementById('joining_letter_cont');
        if (jlc) jlc.value = '';
        clearDocPreview('joiningLetterPlaceholderCont', 'joiningLetterPreviewCont', 'joiningLetterFileNameCont');
        var jlsc = document.getElementById('joiningLetterSuccessCont');
        if (jlsc) jlsc.classList.add('d-none');
        var doc = document.getElementById('documents');
        if (doc) doc.value = '';
        clearDocPreview('documentsPlaceholder', 'documentsPreview', 'documentsFileName');
        var ds = document.getElementById('documentsSuccess');
        var dst = document.getElementById('documentsSuccessText');
        if (ds) ds.classList.add('d-none');
        if (dst) dst.textContent = 'Document selected — will be uploaded on submit.';

        var vuC = document.getElementById('id_card_valid_upto_cont');
        if (vuC) vuC.value = idcardValidUptoOneYearFromToday();

        toggleDuplicationExtension();
    }

    function idcardApplyFileInputAvailability() {
        ['photo_perm', 'photo_cont', 'joining_letter_perm', 'joining_letter_cont', 'documents'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el && el.type === 'file') el.disabled = true;
        });
        if (permanentView.style.display !== 'none') {
            ['photo_perm', 'joining_letter_perm'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el && el.type === 'file') el.disabled = false;
            });
        } else {
            ['photo_cont', 'documents'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el && el.type === 'file') el.disabled = false;
            });
        }
        idcardSyncDocumentsRequired();
    }

    permRad.addEventListener('change', function() {
        if (!permRad.checked) return;
        idcardResetEntireForm();
        showPermanent();
        idcardResetFlow();
        idcardApplyFileInputAvailability();
        document.getElementById('sub_type_perm').disabled = true;
        document.getElementById('request_for_perm').disabled = true;
        if (document.getElementById('card_type_perm').value) idcardLoadSubTypes();
        var sfp = document.getElementById('request_for_perm');
        var stp = document.getElementById('sub_type_perm');
        if (sfp && stp && stp.value && sfp.value === 'Own ID Card') {
            idcardLoadMe();
        }
    });
    contRad.addEventListener('change', function() {
        if (!contRad.checked) return;
        idcardResetEntireForm();
        showContractual();
        idcardResetFlow();
        idcardApplyFileInputAvailability();
        document.getElementById('sub_type_cont').disabled = true;
        var rfcI = document.getElementById('request_for_cont');
        if (rfcI) {
            rfcI.value = 'Others ID Card';
            rfcI.disabled = false;
        }
        if (document.getElementById('card_type_cont').value) idcardLoadSubTypes();
        var stc = document.getElementById('sub_type_cont');
        if (rfcI && stc && stc.value) {
            idcardContractualOthersEnableManualEntry(false);
        }
    });
    if (lockedEmployeeType === 'Permanent Employee') {
        permRad.checked = true;
        contRad.checked = false;
    } else if (lockedEmployeeType === 'Contractual Employee') {
        contRad.checked = true;
        permRad.checked = false;
    }
    if (contRad.checked) showContractual();
    else showPermanent();

    var subTypesUrl = '{{ route("admin.employee_idcard.subTypes") }}';
    var meUrl = '{{ route("admin.employee_idcard.me") }}';

    function idcardGetStepFields() {
        var isPerm = permanentView.style.display !== 'none';
        return {
            cardType: document.getElementById(isPerm ? 'card_type_perm' : 'card_type_cont'),
            subType: document.getElementById(isPerm ? 'sub_type_perm' : 'sub_type_cont'),
            requestFor: document.getElementById(isPerm ? 'request_for_perm' : 'request_for_cont'),
            isPerm: isPerm
        };
    }

    function idcardResetFlow() {
        var step = idcardGetStepFields();
        step.subType.innerHTML = '<option value="">Select Sub Type</option>';
        step.subType.disabled = true;
        if (step.isPerm) {
            step.requestFor.disabled = true;
            step.requestFor.value = '';
        } else {
            step.requestFor.disabled = false;
            step.requestFor.value = 'Others ID Card';
        }
        var autofillFields = (step.isPerm ? permanentView : contractualView).querySelectorAll('.idcard-autofill-field');
        autofillFields.forEach(function(el) {
            el.disabled = true;
            el.removeAttribute('readonly');
            el.value = '';
        });
        document.getElementById('employee_master_pk_input').value = '';
        var bloodPerm = document.getElementById('blood_group_perm');
        var bloodCont = document.getElementById('blood_group_cont');
        if (bloodPerm) bloodPerm.value = '';
        if (bloodCont) bloodCont.value = '';
        idcardDisableAutofillExceptStep();
        idcardSyncDocumentsRequired();
        var vuContReset = document.getElementById('id_card_valid_upto_cont');
        if (vuContReset && contractualView.style.display !== 'none') {
            vuContReset.value = idcardValidUptoOneYearFromToday();
        }
    }

    function idcardDisableAutofillExceptStep() {
        var step = idcardGetStepFields();
        var view = step.isPerm ? permanentView : contractualView;
        view.querySelectorAll('.idcard-autofill-field').forEach(function(el) { el.disabled = true; });
        // Photo and Joining Letter: keep enabled so user can always select file when this view is visible
        // Blood Group: always enabled so user can select (never disabled)
    }

    /** @param {boolean} lockAutofill - if true, text/date/tel autofill fields are read-only (Permanent own card); contractual uses false so user can edit after autofill */
    function idcardEnableOnlyPhotoAndBlood(lockAutofill) {
        if (typeof lockAutofill === 'undefined') {
            lockAutofill = true;
        }
        var step = idcardGetStepFields();
        var view = step.isPerm ? permanentView : contractualView;
        view.querySelectorAll('.idcard-autofill-field').forEach(function(el) {
            el.disabled = false;
            el.removeAttribute('readonly');
            if (lockAutofill && el.tagName === 'INPUT' && el.type !== 'hidden' && (el.type === 'text' || el.type === 'date' || el.type === 'tel')) {
                el.readOnly = true;
            }
        });
        var photoInput = document.getElementById(step.isPerm ? 'photo_perm' : 'photo_cont');
        var joinInput = document.getElementById(step.isPerm ? 'joining_letter_perm' : 'joining_letter_cont');
        if (photoInput) { photoInput.disabled = false; photoInput.required = true; }
        if (joinInput) joinInput.disabled = false;
        if (step.isPerm) {
            var bg = document.getElementById('blood_group_perm');
            if (bg) { bg.disabled = false; bg.required = true; }
        } else {
            var bg = document.getElementById('blood_group_cont');
            if (bg) { bg.disabled = false; bg.required = true; }
            var docEl = document.getElementById('documents');
            if (docEl) docEl.disabled = false;
            idcardSyncDocumentsRequired();
        }
    }

    function idcardLoadSubTypes() {
        var step = idcardGetStepFields();
        var cardType = step.cardType.value;
        var employeeType = document.getElementById('permanent').checked ? 'Permanent Employee' : 'Contractual Employee';
        if (!cardType) {
            step.subType.innerHTML = '<option value="">Select Sub Type</option>';
            step.subType.disabled = true;
            if (step.isPerm) {
                step.requestFor.disabled = true;
            } else {
                step.requestFor.disabled = false;
                step.requestFor.value = 'Others ID Card';
            }
            return;
        }
        fetch(subTypesUrl + '?card_type=' + encodeURIComponent(cardType) + '&employee_type=' + encodeURIComponent(employeeType))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                step.subType.innerHTML = '<option value="">Select Sub Type</option>';
                (data.sub_types || []).forEach(function(o) {
                    var opt = document.createElement('option');
                    opt.value = o.value;
                    opt.textContent = o.text;
                    step.subType.appendChild(opt);
                });
                step.subType.disabled = false;
                step.subType.value = '';
                if (step.isPerm) {
                    step.requestFor.disabled = true;
                } else {
                    step.requestFor.value = 'Others ID Card';
                    step.requestFor.disabled = false;
                }
                if (step.isPerm && permanentView.style.display !== 'none') {
                    var oldSubPerm = @json(old('sub_type', ''));
                    var oldRfPerm = @json(old('request_for', ''));
                    if (oldSubPerm) {
                        step.subType.value = oldSubPerm;
                        step.requestFor.disabled = !step.subType.value;
                    }
                    if (oldRfPerm) {
                        step.requestFor.value = oldRfPerm;
                    }
                    if (step.requestFor.value === 'Own ID Card' && step.subType.value) {
                        idcardLoadMe();
                    }
                }
                if (!step.isPerm && contractualView.style.display !== 'none') {
                    var oldSub = @json(old('sub_type', ''));
                    step.requestFor.value = 'Others ID Card';
                    step.requestFor.disabled = false;
                    if (oldSub) {
                        step.subType.value = oldSub;
                    }
                    if (step.subType.value) {
                        idcardContractualOthersEnableManualEntry(false);
                    }
                }
            })
            .catch(function() {
                step.subType.innerHTML = '<option value="">Select Sub Type</option>';
                step.subType.disabled = false;
            });
    }

    /** Default ID Card Valid Upto = same calendar date, one year from today (browser local date). */
    function idcardValidUptoOneYearFromToday() {
        var d = new Date();
        d.setFullYear(d.getFullYear() + 1);
        var y = d.getFullYear();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + day;
    }

    function idcardLoadMe() {
        var step = idcardGetStepFields();
        var rf = step.requestFor.value;
        if (rf !== 'Own ID Card') return;
        fetch(meUrl)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var emp = data.employee;
                if (!emp) return;
                document.getElementById('employee_master_pk_input').value = emp.employee_master_pk || '';
                var view = step.isPerm ? permanentView : contractualView;
                var set = function(id, val) {
                    var el = document.getElementById(id);
                    if (el) el.value = val || '';
                };
                if (step.isPerm) {
                    set('name_perm', emp.name);
                    set('designation_perm', emp.designation);
                    set('date_of_birth_perm', emp.date_of_birth);
                    set('father_name_perm', emp.father_name);
                    set('academy_joining_perm', emp.academy_joining);
                    set('mobile_number_perm', emp.mobile_number);
                    set('telephone_number_perm', emp.telephone_number);
                    set('id_card_valid_upto_perm', emp.id_card_valid_upto || idcardValidUptoOneYearFromToday());
                } else {
                    set('name_cont', emp.name);
                    set('designation_cont', emp.designation);
                    set('date_of_birth_cont', emp.date_of_birth);
                    set('father_name_cont', emp.father_name);
                    set('academy_joining_cont', emp.academy_joining);
                    set('mobile_number_cont', emp.mobile_number);
                    set('id_card_valid_upto_cont', idcardValidUptoOneYearFromToday());
                }
                idcardEnableOnlyPhotoAndBlood(!!step.isPerm);
            })
            .catch(function() {});
    }

    document.getElementById('card_type_perm').addEventListener('change', function() {
        if (permanentView.style.display !== 'none') idcardLoadSubTypes();
    });
    document.getElementById('card_type_cont').addEventListener('change', function() {
        if (contractualView.style.display !== 'none') idcardLoadSubTypes();
    });
    document.getElementById('sub_type_perm').addEventListener('change', function() {
        if (permanentView.style.display !== 'none') {
            var rf = document.getElementById('request_for_perm');
            rf.disabled = !document.getElementById('sub_type_perm').value;
            if (!rf.disabled && rf.value === 'Own ID Card') {
                idcardLoadMe();
            }
        }
    });
    document.getElementById('sub_type_cont').addEventListener('change', function() {
        if (contractualView.style.display !== 'none') {
            var rf = document.getElementById('request_for_cont');
            if (rf) rf.value = 'Others ID Card';
            if (document.getElementById('sub_type_cont').value) {
                idcardContractualOthersEnableManualEntry(true);
            }
        }
    });
    document.getElementById('request_for_perm').addEventListener('change', function() {
        if (permanentView.style.display !== 'none') idcardLoadMe();
    });

    idcardDisableAutofillExceptStep();
    idcardApplyFileInputAvailability();
    if (permanentView.style.display !== 'none') {
        document.getElementById('sub_type_perm').disabled = true;
        document.getElementById('request_for_perm').disabled = true;
        if (document.getElementById('card_type_perm').value) idcardLoadSubTypes();
        var sfpInit = document.getElementById('request_for_perm');
        var stpInit = document.getElementById('sub_type_perm');
        if (sfpInit && stpInit && stpInit.value && sfpInit.value === 'Own ID Card') {
            idcardLoadMe();
        }
    } else {
        document.getElementById('sub_type_cont').disabled = true;
        var rfcInit = document.getElementById('request_for_cont');
        if (rfcInit) {
            rfcInit.value = 'Others ID Card';
            rfcInit.disabled = false;
        }
        if (document.getElementById('card_type_cont').value) idcardLoadSubTypes();
        var stcInit = document.getElementById('sub_type_cont');
        if (rfcInit && stcInit && stcInit.value) {
            idcardContractualOthersEnableManualEntry(false);
        }
    }

    function toggleDuplicationExtension() {
        var reqPerm = document.getElementById('request_for_perm');
        var reqCont = document.getElementById('request_for_cont');
        var dupPerm = document.getElementById('duplicationExtensionPerm');
        var dupCont = document.getElementById('duplicationExtensionCont');
        var showDup = ['Replacement', 'Duplication', 'Extension'];
        var isDupExt = (reqPerm && showDup.includes(reqPerm.value)) || (reqCont && showDup.includes(reqCont.value));
        if (dupPerm) dupPerm.style.display = (reqPerm && showDup.includes(reqPerm.value)) ? '' : 'none';
        if (dupCont) dupCont.style.display = (reqCont && showDup.includes(reqCont.value)) ? '' : 'none';
        var openBtnCont = document.getElementById('openDuplicationModalCont');
        if (openBtnCont) openBtnCont.disabled = !(reqCont && showDup.includes(reqCont.value));
        var modalInputs = ['duplication_reason_modal', 'id_card_number_modal', 'id_card_valid_from_modal', 'id_card_valid_upto_modal', 'fir_receipt_modal', 'payment_receipt_modal'];
        modalInputs.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.disabled = !isDupExt;
        });
        idcardSyncDocumentsRequired();
    }
    document.getElementById('request_for_perm').addEventListener('change', toggleDuplicationExtension);
    toggleDuplicationExtension();

    document.getElementById('duplication_reason_modal').addEventListener('change', function() {
        var firField = document.getElementById('firReceiptField');
        firField.style.display = this.value === 'Lost' ? '' : 'none';
    });
    if (document.getElementById('duplication_reason_modal').value) {
        document.getElementById('duplication_reason_modal').dispatchEvent(new Event('change'));
    }

    document.getElementById('duplicationExtensionModal').addEventListener('shown.bs.modal', function() {
        document.getElementById('duplication_reason_modal').dispatchEvent(new Event('change'));
    });
    document.getElementById('duplicationExtensionModal').addEventListener('hidden.bs.modal', function() {
        var reason = document.getElementById('duplication_reason_modal').value;
        var validFrom = document.getElementById('id_card_valid_from_modal').value;
        var validUpto = document.getElementById('id_card_valid_upto_modal').value;
        var summary = [reason, validFrom, validUpto].filter(Boolean).join(' | ') || 'Not filled';
        document.getElementById('duplicationSummaryPerm').textContent = summary ? '(' + summary + ')' : '';
        document.getElementById('duplicationSummaryCont').textContent = summary ? '(' + summary + ')' : '';
        var reqPerm = document.getElementById('request_for_perm');
        if (reqPerm && ['Duplication', 'Extension'].includes(reqPerm.value)) {
            var permValid = document.getElementById('id_card_valid_upto_perm');
            if (permValid) permValid.value = validUpto;
        }
        var reqCont = document.getElementById('request_for_cont');
        if (reqCont && ['Duplication', 'Extension'].includes(reqCont.value)) {
            var contValid = document.getElementById('id_card_valid_upto_cont');
            if (contValid) contValid.value = validUpto;
        }
    });

    function showDocPreviewModal(input, placeholderId, previewId, fileNameId) {
        var placeholder = document.getElementById(placeholderId);
        var preview = document.getElementById(previewId);
        var fileNameEl = document.getElementById(fileNameId);
        if (!input.files || !input.files[0]) return;
        var file = input.files[0];
        if (placeholder) placeholder.classList.add('d-none');
        if (preview) { preview.classList.remove('d-none'); if (fileNameEl) fileNameEl.textContent = file.name; }
    }
    function clearDocPreviewModal(placeholderId, previewId, fileNameId) {
        var placeholder = document.getElementById(placeholderId);
        var preview = document.getElementById(previewId);
        var fileNameEl = document.getElementById(fileNameId);
        if (placeholder) placeholder.classList.remove('d-none');
        if (preview) preview.classList.add('d-none');
        if (fileNameEl) fileNameEl.textContent = '';
    }
    var firReceiptInput = document.getElementById('fir_receipt_modal');
    if (firReceiptInput) {
        firReceiptInput.addEventListener('change', function() {
            showDocPreviewModal(this, 'firReceiptPlaceholder', 'firReceiptPreview', 'firReceiptFileName');
        });
    }
    var paymentReceiptInput = document.getElementById('payment_receipt_modal');
    if (paymentReceiptInput) {
        paymentReceiptInput.addEventListener('change', function() {
            showDocPreviewModal(this, 'paymentReceiptPlaceholder', 'paymentReceiptPreview', 'paymentReceiptFileName');
        });
    }
    var firReceiptRemove = document.getElementById('firReceiptRemove');
    if (firReceiptRemove) {
        firReceiptRemove.addEventListener('click', function(e) {
            e.stopPropagation();
            if (firReceiptInput) firReceiptInput.value = '';
            clearDocPreviewModal('firReceiptPlaceholder', 'firReceiptPreview', 'firReceiptFileName');
        });
    }
    var paymentReceiptRemove = document.getElementById('paymentReceiptRemove');
    if (paymentReceiptRemove) {
        paymentReceiptRemove.addEventListener('click', function(e) {
            e.stopPropagation();
            if (paymentReceiptInput) paymentReceiptInput.value = '';
            clearDocPreviewModal('paymentReceiptPlaceholder', 'paymentReceiptPreview', 'paymentReceiptFileName');
        });
    }
    var firReceiptUploadArea = document.getElementById('firReceiptUploadArea');
    if (firReceiptUploadArea && firReceiptInput) {
        firReceiptUploadArea.addEventListener('click', function(e) {
            if (!e.target.closest('button')) firReceiptInput.click();
        });
    }
    var paymentReceiptUploadArea = document.getElementById('paymentReceiptUploadArea');
    if (paymentReceiptUploadArea && paymentReceiptInput) {
        paymentReceiptUploadArea.addEventListener('click', function(e) {
            if (!e.target.closest('button')) paymentReceiptInput.click();
        });
    }

    function showPhotoPreview(input, placeholderId, previewId, imgId) {
        var placeholder = document.getElementById(placeholderId);
        var preview = document.getElementById(previewId);
        var img = document.getElementById(imgId);
        if (!input.files || !input.files[0]) return;
        var file = input.files[0];
        if (placeholder) placeholder.classList.add('d-none');
        if (preview) {
            preview.classList.remove('d-none');
            if (img) {
                var reader = new FileReader();
                reader.onload = function(e) { img.src = e.target.result; };
                reader.readAsDataURL(file);
            }
        }
    }

    function showDocPreview(input, placeholderId, previewId, fileNameId) {
        var placeholder = document.getElementById(placeholderId);
        var preview = document.getElementById(previewId);
        var fileNameEl = document.getElementById(fileNameId);
        if (!input.files || !input.files[0]) return;
        var file = input.files[0];
        if (placeholder) placeholder.classList.add('d-none');
        if (preview) {
            preview.classList.remove('d-none');
            if (fileNameEl) fileNameEl.textContent = file.name;
        }
    }

    function clearPhotoPreview(placeholderId, previewId, imgId) {
        var placeholder = document.getElementById(placeholderId);
        var preview = document.getElementById(previewId);
        var img = document.getElementById(imgId);
        if (placeholder) placeholder.classList.remove('d-none');
        if (preview) preview.classList.add('d-none');
        if (img) img.src = '';
    }

    function clearDocPreview(placeholderId, previewId, fileNameId) {
        var placeholder = document.getElementById(placeholderId);
        var preview = document.getElementById(previewId);
        var fileNameEl = document.getElementById(fileNameId);
        if (placeholder) placeholder.classList.remove('d-none');
        if (preview) preview.classList.add('d-none');
        if (fileNameEl) fileNameEl.textContent = '';
    }

    var photoPermInput = document.getElementById('photo_perm');
    if (photoPermInput) {
        photoPermInput.addEventListener('change', function() {
            showPhotoPreview(this, 'photoPlaceholderPerm', 'photoPreviewPerm', 'photoPreviewImgPerm');
        });
    }
    var photoContInput = document.getElementById('photo_cont');
    if (photoContInput) {
        photoContInput.addEventListener('change', function() {
            showPhotoPreview(this, 'photoPlaceholderCont', 'photoPreviewCont', 'photoPreviewImgCont');
        });
    }
    var documentsInput = document.getElementById('documents');
    if (documentsInput) {
        documentsInput.addEventListener('change', function() {
            showDocPreview(this, 'documentsPlaceholder', 'documentsPreview', 'documentsFileName');
            var successEl = document.getElementById('documentsSuccess');
            var successText = document.getElementById('documentsSuccessText');
            if (this.files && this.files.length) {
                if (successEl) successEl.classList.remove('d-none');
                if (successText) successText.textContent = 'Selected file: ' + this.files[0].name + ' — will be uploaded on submit.';
            } else {
                if (successEl) successEl.classList.add('d-none');
                if (successText) successText.textContent = 'Document selected — will be uploaded on submit.';
            }
        });
    }
    var joiningLetterPermInput = document.getElementById('joining_letter_perm');
    if (joiningLetterPermInput) {
        joiningLetterPermInput.addEventListener('change', function() {
            showDocPreview(this, 'joiningLetterPlaceholderPerm', 'joiningLetterPreviewPerm', 'joiningLetterFileNamePerm');
            var successEl = document.getElementById('joiningLetterSuccessPerm');
            var successText = document.getElementById('joiningLetterSuccessTextPerm');
            if (this.files && this.files.length) {
                if (successEl) successEl.classList.remove('d-none');
                if (successText) successText.textContent = 'Selected file: ' + this.files[0].name + ' — will be uploaded on submit.';
            } else {
                if (successEl) successEl.classList.add('d-none');
                if (successText) successText.textContent = 'Joining document selected — will be uploaded on submit.';
            }
        });
    }
    var joiningLetterContInput = document.getElementById('joining_letter_cont');
    if (joiningLetterContInput) {
        joiningLetterContInput.addEventListener('change', function() {
            showDocPreview(this, 'joiningLetterPlaceholderCont', 'joiningLetterPreviewCont', 'joiningLetterFileNameCont');
            var successEl = document.getElementById('joiningLetterSuccessCont');
            if (successEl) successEl.classList.toggle('d-none', !this.files || !this.files.length);
        });
    }

    function openDocPreview(inputId) {
        var input = document.getElementById(inputId);
        if (!input || !input.files || !input.files[0]) return;
        var file = input.files[0];
        var url = URL.createObjectURL(file);
        window.open(url, '_blank', 'noopener,noreferrer');
        setTimeout(function() { URL.revokeObjectURL(url); }, 60000);
    }

    var joiningLetterPreviewBtnPerm = document.getElementById('joiningLetterPreviewBtnPerm');
    if (joiningLetterPreviewBtnPerm) {
        joiningLetterPreviewBtnPerm.addEventListener('click', function(e) {
            e.stopPropagation();
            openDocPreview('joining_letter_perm');
        });
    }
    var joiningLetterPreviewBtnCont = document.getElementById('joiningLetterPreviewBtnCont');
    if (joiningLetterPreviewBtnCont) {
        joiningLetterPreviewBtnCont.addEventListener('click', function(e) {
            e.stopPropagation();
            openDocPreview('joining_letter_cont');
        });
    }
    var documentsPreviewBtn = document.getElementById('documentsPreviewBtn');
    if (documentsPreviewBtn) {
        documentsPreviewBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            openDocPreview('documents');
        });
    }

    var photoRemovePerm = document.getElementById('photoRemovePerm');
    if (photoRemovePerm && photoPermInput) {
        photoRemovePerm.addEventListener('click', function(e) {
            e.stopPropagation();
            photoPermInput.value = '';
            clearPhotoPreview('photoPlaceholderPerm', 'photoPreviewPerm', 'photoPreviewImgPerm');
        });
    }
    var photoRemoveCont = document.getElementById('photoRemoveCont');
    if (photoRemoveCont && photoContInput) {
        photoRemoveCont.addEventListener('click', function(e) {
            e.stopPropagation();
            photoContInput.value = '';
            clearPhotoPreview('photoPlaceholderCont', 'photoPreviewCont', 'photoPreviewImgCont');
        });
    }
    var documentsRemove = document.getElementById('documentsRemove');
    if (documentsRemove && documentsInput) {
        documentsRemove.addEventListener('click', function(e) {
            e.stopPropagation();
            documentsInput.value = '';
            clearDocPreview('documentsPlaceholder', 'documentsPreview', 'documentsFileName');
            var successEl = document.getElementById('documentsSuccess');
            var successText = document.getElementById('documentsSuccessText');
            if (successEl) successEl.classList.add('d-none');
            if (successText) successText.textContent = 'Document selected — will be uploaded on submit.';
        });
    }
    var joiningLetterRemovePerm = document.getElementById('joiningLetterRemovePerm');
    if (joiningLetterRemovePerm && joiningLetterPermInput) {
        joiningLetterRemovePerm.addEventListener('click', function(e) {
            e.stopPropagation();
            joiningLetterPermInput.value = '';
            clearDocPreview('joiningLetterPlaceholderPerm', 'joiningLetterPreviewPerm', 'joiningLetterFileNamePerm');
            var successEl = document.getElementById('joiningLetterSuccessPerm');
            var successText = document.getElementById('joiningLetterSuccessTextPerm');
            if (successEl) successEl.classList.add('d-none');
            if (successText) successText.textContent = 'Joining document selected — will be uploaded on submit.';
        });
    }
    var joiningLetterRemoveCont = document.getElementById('joiningLetterRemoveCont');
    if (joiningLetterRemoveCont && joiningLetterContInput) {
        joiningLetterRemoveCont.addEventListener('click', function(e) {
            e.stopPropagation();
            joiningLetterContInput.value = '';
            clearDocPreview('joiningLetterPlaceholderCont', 'joiningLetterPreviewCont', 'joiningLetterFileNameCont');
            var successEl = document.getElementById('joiningLetterSuccessCont');
            if (successEl) successEl.classList.add('d-none');
        });
    }

    var uploadAreas = [
        { areaId: 'photoUploadAreaPerm', inputId: 'photo_perm' },
        { areaId: 'photoUploadAreaCont', inputId: 'photo_cont' },
        { areaId: 'joiningLetterUploadAreaPerm', inputId: 'joining_letter_perm' },
        { areaId: 'joiningLetterUploadAreaCont', inputId: 'joining_letter_cont' },
        { areaId: 'documentsUploadArea', inputId: 'documents' }
    ];
    uploadAreas.forEach(function(item) {
        var area = document.getElementById(item.areaId);
        var input = document.getElementById(item.inputId);
        if (!area || !input) return;
        area.addEventListener('click', function(e) {
            if (e.target.closest('button') || e.target.closest('[role="button"]')) return;
            input.disabled = false;
            if (area.tagName !== 'LABEL') input.click();
        });
        area.addEventListener('dragover', function(e) { e.preventDefault(); this.classList.add('idcard-upload-zone-active'); });
        area.addEventListener('dragleave', function(e) { e.preventDefault(); this.classList.remove('idcard-upload-zone-active'); });
        area.addEventListener('drop', function(e) {
            e.preventDefault();
            var files = e.dataTransfer.files;
            if (files.length) {
                input.disabled = false;
                input.files = files;
                if (item.inputId === 'photo_perm') showPhotoPreview(input, 'photoPlaceholderPerm', 'photoPreviewPerm', 'photoPreviewImgPerm');
                else if (item.inputId === 'photo_cont') showPhotoPreview(input, 'photoPlaceholderCont', 'photoPreviewCont', 'photoPreviewImgCont');
                else if (item.inputId === 'joining_letter_perm') {
                    showDocPreview(input, 'joiningLetterPlaceholderPerm', 'joiningLetterPreviewPerm', 'joiningLetterFileNamePerm');
                    var successEl = document.getElementById('joiningLetterSuccessPerm');
                    var successText = document.getElementById('joiningLetterSuccessTextPerm');
                    if (files[0] && successEl) { successEl.classList.remove('d-none'); if (successText) successText.textContent = 'Selected file: ' + files[0].name + ' — will be uploaded on submit.'; }
                }
                else if (item.inputId === 'joining_letter_cont') {
                    showDocPreview(input, 'joiningLetterPlaceholderCont', 'joiningLetterPreviewCont', 'joiningLetterFileNameCont');
                    var successElCont = document.getElementById('joiningLetterSuccessCont');
                    var successTextCont = document.getElementById('joiningLetterSuccessTextCont');
                    if (files[0] && successElCont) { successElCont.classList.remove('d-none'); if (successTextCont) successTextCont.textContent = 'Selected file: ' + files[0].name + ' — will be uploaded on submit.'; }
                }
                else if (item.inputId === 'documents') {
                    showDocPreview(input, 'documentsPlaceholder', 'documentsPreview', 'documentsFileName');
                    var ds = document.getElementById('documentsSuccess');
                    var dst = document.getElementById('documentsSuccessText');
                    if (files[0] && ds) { ds.classList.remove('d-none'); if (dst) dst.textContent = 'Selected file: ' + files[0].name + ' — will be uploaded on submit.'; }
                }
            }
            this.classList.remove('idcard-upload-zone-active');
        });
    });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initIdcardForm);
    } else {
        initIdcardForm();
    }
})();

(function() {
    window.addEventListener('load', function() {
        var forms = document.querySelectorAll('.needs-validation');
        Array.from(forms).forEach(function(form) {
            form.addEventListener('submit', function(event) {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    });
})();
</script>
@endsection
