@extends('admin.layouts.master')

@section('title', 'Faculty')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
<style>
input.is-invalid {
    border-color: #dc3545;
}

.mobile-duplicate {
    border: 2px solid #dc3545 !important;
    background-color: #fff5f5;
}

#suggestionList a {
    cursor: pointer;
}

@media print {
    body, html {
        margin: 0 !important;
        padding: 0 !important;
    }

    .container-fluid,
    .card,
    .card-body,
    .card-header {
        margin: 0 !important;
        padding-top: 10px !important;
        page-break-before: avoid !important;
    }

    .mb-4, .mt-4, .pt-4, .py-4 {
        margin: 0 !important;
        padding: 0 !important;
    }

    .shadow-sm,
    .shadow,
    .card {
        box-shadow: none !important;
    }

	 .col-md-6,
    .col-12.col-md-6 {
        max-width: 50% !important;
        flex: 0 0 50% !important;
    }

    .row {
        display: flex !important;
        flex-wrap: wrap !important;
    }
}

</style>
@endpush

@section('setup_content')
<div class="container-fluid mst-page" id="printFacultyFormData">
    <x-breadcrum title="Add Faculty" />
    <x-session_message />
    <!-- start Vertical Steps Example -->
        <form class="facultyForm">
			  @csrf
			  <input type="hidden" name="faculty_id" id="faculty_id" value="">
              <div class="mst-wizard" data-mst-final-last>
                <aside class="mst-wizard__rail">
                    <ol class="mst-steps" role="tablist" aria-label="Faculty form steps">
                        @foreach ([
                            1 => 'Personal Information',
                            2 => 'Qualifications Details',
                            3 => 'Experience Details',
                            4 => 'Bank Details',
                            5 => 'Other information',
                        ] as $stepNo => $stepLabel)
                            <li class="mst-step" data-step="{{ $stepNo }}" role="tab"
                                tabindex="{{ $stepNo === 1 ? 0 : -1 }}" aria-selected="{{ $stepNo === 1 ? 'true' : 'false' }}">
                                <span class="mst-step__index"><span class="mst-step__num">{{ $stepNo }}</span></span>
                                <span class="mst-step__label">{{ $stepLabel }}</span>
                            </li>
                        @endforeach
                    </ol>
                </aside>

                <div class="mst-wizard__body">
                <div class="card mst-form-card" data-mst-step="1">
                    <div class="card-body">
                        <h3 class="mst-form-section-title">Personal Information</h3>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">

                                    <x-select
                                        name="facultytype"
                                        label="Faculty Type :"
                                        formLabelClass="form-label"
                                        :options="$facultyTypeList"
                                        required="true"
                                        labelRequired="true"
                                        value="{{ $hostelFloorMapping->hostel_building_master_pk ?? '' }}"
                                        />
                                </div>
                            </div>

                            <div class="col-md-6">
                            <div class="mb-3">
                            <x-select
                            name="appellation"
                            label="Salutation (Title) :"
                            placeholder="Select Salutation"
                            formLabelClass="form-label"
                            :options="$appellationMasterList"
                             labelRequired="true"
                            value="{{ old('appellation', $faculty->appellation ?? '') }}"
                            />
                            </div>
                            </div>

                            <div class="col-md-6 d-none" id="facultyPaContainer">
                                <div class="mb-3">
                                    <x-input
                                        name="faculty_pa"
                                        label="Faculty (PA) :"
                                        placeholder="Faculty (PA)"
                                        formLabelClass="form-label"
                                        />
                                </div>
                            </div>
                            <div class="col-md-6">
							<div class="mb-3">
								<x-input
									name="firstName"
									label="First Name :"
									placeholder="First Name"
									formLabelClass="form-label"
									required="true"
									labelRequired="true"
									title="Only letters and spaces are allowed"
									id="firstName"
									formInputClass="letters-with-space"
								/>

								<div id="suggestionList" class="list-group position-absolute" style="z-index: 1000; width:100%; display:none;"></div>
							</div>
						</div>

                            <div class="col-md-6">
                                <div class="mb-3">

                                    <x-input
                                        name="middlename"
                                        label="Middle Name :"
                                        placeholder="Middle Name"
                                        formLabelClass="form-label"
                                        formInputClass="only-letters"
                                        />
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <x-input
                                        name="lastname"
                                        label="Last Name :"
                                        placeholder="Last Name"
                                        formLabelClass="form-label"
                                        formInputClass="only-letters"
                                        />
                                </div>
                            </div>

                            <div class="col-md-3">
                                <div class="mb-3">
                                    <x-input
                                        name="fullname"
                                        label="Full Name :"
                                        placeholder="Full Name"
                                        formLabelClass="form-label"
                                        required="true"
                                        labelRequired="true"
                                        />

                                </div>
                            </div>
                           <div class="col-md-3">
                                <div class="mb-3">
                                    <x-input
                                        name="faculty_code"
                                        label="Faculty Code :"
                                        placeholder="Faculty Code"
                                        formLabelClass="form-label"
                                        class="bg-light"
                                        readonly
                                    />
                                </div>
                            </div>
                            {{-- Printed beside the session taker on the weekly
                                 timetable, e.g. "(MK)". Curated, not derived. --}}
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <x-input
                                        name="abbreviation"
                                        label="Abbreviation :"
                                        placeholder="e.g. MK"
                                        formLabelClass="form-label"
                                        maxlength="12"
                                    />
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="mb-3">

                                    @php
                                        $genderList = [

                                            'male' => 'Male',
                                            'female' => 'Female',
                                            'other' => 'Other',
                                        ];
                                    @endphp
                                    <x-select
                                        name="gender"
                                        label="Gender :"
                                        placeholder="Gender"
                                        formLabelClass="form-label"
                                        :options="$genderList"
                                        required="true"
                                        labelRequired="true"
                                        />

                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">

                                    <x-input
                                        type="text"
                                        name="landline"
                                        label="Landline Number"
                                        placeholder="Landline Number"
                                        formLabelClass="form-label"
                                        inputmode="numeric"
                                        pattern="\d*"
                                        formInputClass="only-numbers"
                                        />

                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <x-input
                                        type="text"
                                        name="mobile"
                                        label="Mobile Number :"
                                        placeholder="Mobile Number"
                                        formLabelClass="form-label"
                                        required="true"
                                        labelRequired="true"
                                        inputmode="numeric"
                                        pattern="\d*"
                                        formInputClass="only-numbers"
                                        />
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <x-input
                                        name="current_designation"
                                        label="Current Designation :"
                                        placeholder="Current Designation"
                                        formLabelClass="form-label"


                                    />
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="mb-3">
                                    <x-input
                                        name="current_department"
                                        label="Organisation :"
                                        placeholder="Current Organisation"
                                        formLabelClass="form-label"

                                    />
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="mb-3">
                                    <x-select
                                        name="country"
                                        label="Country :"
                                        placeholder="Country"
                                        formLabelClass="form-label"
                                        :options="$country"
                                        required="true"
                                        labelRequired="true"
                                        />

                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">

            			    <x-select
							name="state"
							label="State :"
							placeholder="State"
							formLabelClass="form-label"
							:options="$state"
							required="true"
							labelRequired="true" />

                            </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">

                                       <x-select
                                        name="district"
                                        label="District :"
                                        placeholder="District"
                                        formLabelClass="form-label"
                                        :options="$district"
                                         required="true"
                                         labelRequired="true"
                                        />

                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                      <x-select
                                        name="city"
                                        label="City :"
                                        placeholder="City"
                                        formLabelClass="form-label"
                                         required="true"
                                         labelRequired="true"
                                        :options="$city" />

                                </div>
                            </div>

                            <div class="col-md-6 d-none" id="otherCityContainer">
                                <div class="mb-3">

                                    <x-input
                                        name="other_city"
                                        label="Other City :"
                                        placeholder="Other City"
                                        formLabelClass="form-label"
                                        value=""
                                        />

                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                <x-input
                                    name="residence_address"
                                    label="Residence Address :"
                                    placeholder="Residence Address :"
                                    formLabelClass="form-label"
                                    />

                                </div>

                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                <x-input
                                    name="permanent_address"
                                    label="Permanent Address :"
                                    placeholder="Permanent Address :"
                                    formLabelClass="form-label"
                                    />
                                </div>

                            </div>
                            <div class="col-md-6">

                                <x-input
                                    name="email"
                                    label="Email :"
                                    placeholder="Email :"
                                    formLabelClass="form-label"
                                    required="true"
                                    labelRequired="true"
                                    />

                            </div>
                            <div class="col-md-6">
                                <x-input
                                    name="alternativeEmail"
                                    label="Alternate Email :"
                                    placeholder="Alternate Email :"
                                    formLabelClass="form-label"
                                    />
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <x-select
                                        name="service_master_pk"
                                        label="Service :"
                                        placeholder="Select Service"
                                        formLabelClass="form-label"
                                        :options="$serviceMasterList"
                                    />
                                </div>
                            </div>
                            <div class="col-md-6 mt-3">
                                <x-input
                                    type="file"
                                    name="photo"
                                    id="photoInput"
                                    label="Photo Upload:"
                                    placeholder="Photo Upload:"
                                    formLabelClass="form-label"
                                    accept="image/jpeg,image/png"
                                    helperSmallText="Please upload a recent passport-sized photo (Max 2 MB, JPG or PNG only)"
                                />

                                <!-- File Validation Message -->
                                <div id="photoErrorMessage" class="alert alert-danger alert-dismissible fade mt-2 d-none" role="alert">
                                    <i class="material-icons align-middle me-2">error</i>
                                    <span id="photoErrorText"></span>
                                    <button type="button" class="btn-close photo-close-btn" aria-label="Close"></button>
                                </div>

                                <!-- Preview Container -->
                                <div class="mt-2">
                                    <img id="photoPreview" src="#" alt="Photo Preview" class="img-thumbnail d-none" style="max-width: 200px;">
                                </div>
                                <div class="existing-photo"></div>
                            </div>

                            <div class="col-md-6 mt-3">
                                <x-input
                                    type="file"
                                    name="document"
                                    label="Document upload :"
                                    placeholder="Document upload :"
                                    formLabelClass="form-label"
                                    helperSmallText="CV or any other supporting document"
                                    />

                                <!-- PDF Preview -->
                                <div class="d-flex align-items-start mt-2">
                                    <iframe id="documentPreviewPDF" class="d-none border"
                                            style="width: 100%; max-width: 200px; height: 200px; border-radius: 6px;"></iframe>
                                </div>

                                <!-- Existing Document Link -->
                                <div class="existing-document mt-2"></div>
                            </div>


                            </div>
                        </div>
                    </div>

                <div class="card mst-form-card" data-mst-step="2">
                    <div class="card-body">
                        <div>
                            <h3 class="mst-form-section-title">Qualification Details</h3>
                            <div class="row degree-row mb-3">
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        name="degree[]"
                                        label="Degree :"
                                        placeholder="Degree Name"
                                        formLabelClass="form-label"
                                        helperSmallText="Bachelors, Masters, PhD"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        name="university_institution_name[]"
                                        label="University/Institution Name :"
                                        placeholder="University/Institution Name"
                                        formLabelClass="form-label"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-select
                                        name="year_of_passing[]"
                                        label="Year of Passing :"
                                        placeholder="Year of Passing"
                                        formLabelClass="form-label"
                                        :options="$years"
                                        helperSmallText="Select the year of passing"
                                    />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        type="number"
                                        min="0"
                                        max="100"
                                        name="percentage_CGPA[]"
                                        label="Percentage/CGPA"
                                        placeholder="Percentage/CGPA"
                                        formLabelClass="form-label"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3 mt-3">
                                    <x-input
                                        type="file"
                                        name="certificate[]"
                                        label="Certificates/Documents Upload :"
                                        placeholder="Certificates/Documents Upload"
                                        formLabelClass="form-label"
                                        helperSmallText="Please upload your certificates/documents, if any"
                                        />
                                    <div class="existing-certificate"></div>
                                </div>
                            </div>
                            <div id="education_fields"></div>
                            <div class="row">
                                <div class="col-12">
                                    <div class="mb-3 float-end d-flex gap-2">
                                        <button onclick="remove_last_education_field();" class="btn btn-danger btn-sm" type="button">
                                            <i class="material-icons menu-icon">remove</i>
                                        </button>
                                        <button onclick="education_fields();" class="btn btn-success btn-sm" type="button">
                                            <i class="material-icons menu-icon">add</i>
                                        </button>
                                    </div>
                                </div>
                            </div>


                        </div>
                    </div>
                </div>
                <div class="card mst-form-card" data-mst-step="3">
                    <div class="card-body">
                        <h3 class="mst-form-section-title">Experience Details</h3>
                            <div class="row experience-row mb-3">
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        name="experience[]"
                                        label="Years of Experience :"
                                        placeholder="Years of Experience"
                                        formLabelClass="form-label"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        name="specialization[]"
                                        label="Area of Specialization :"
                                        placeholder="Area of Specialization"
                                        formLabelClass="form-label"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        name="institution[]"
                                        label="Previous Institutions :"
                                        placeholder="Previous Institutions"
                                        formLabelClass="form-label"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3">
                                    <x-input
                                        name="position[]"
                                        label="Position Held :"
                                        placeholder="Position Held"
                                        formLabelClass="form-label"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3 mt-3">
                                    <x-input
                                        type="number"
                                        name="duration[]"
                                        label="Duration :"
                                        placeholder="Duration"
                                        formLabelClass="form-label"
                                        min="0"
                                        />
                                </div>
                                <div class="col-12 col-sm-6 col-md-3 mt-3">
                                    <x-input
                                        name="work[]"
                                        label="Nature of Work :"
                                        placeholder="Nature of Work"
                                        formLabelClass="form-label"
                                        />
                                </div>
                            </div>
                            <div id="experience_fields"></div>
                            <div class="row">
                                <div class="col-12">
                                    <div class="mb-3 float-end d-flex gap-2">
                                        <button onclick="remove_last_experience_field();" class="btn btn-danger btn-sm" type="button">
                                            <i class="material-icons menu-icon">remove</i>
                                        </button>
                                        <button onclick="experience_fields();" class="btn btn-success btn-sm" type="button">
                                            <i class="material-icons menu-icon">add</i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                    </div>
                </div>

                <div class="card mst-form-card" data-mst-step="4">
                    <div class="card-body">

                        <div>
                            <h3 class="mst-form-section-title">Bank Details</h3>
                            <div class="row">
                                <div class="col-6">
                                    <x-input
                                        name="bankname"
                                        label="Bank Name :"
                                        placeholder="Bank Name"
                                        formLabelClass="form-label"
                                        />

                                </div>
                                <div class="col-6">

                                    <x-input
                                        type="text"
                                        name="accountnumber"
                                        label="Account Number :"
                                        placeholder="Account Number"
                                        formLabelClass="form-label"
                                        formInputClass="only-numbers"
                                        />

                                </div>
                                <div class="col-6 mt-3">

                                    <x-input
                                        name="ifsccode"
                                        label="IFSC Code :"
                                        placeholder="IFSC Code"
                                        formLabelClass="form-label"
                                        />

                                </div>
                                <div class="col-6 mt-3">

                                    <x-input
                                        type="text"
                                        name="pannumber"
                                        label="PAN Number :"
                                        placeholder="PAN Number"
                                        formLabelClass="form-label"
                                        />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card mst-form-card" data-mst-step="5">
                    <div class="card-body">
                        <div>
                            <h3 class="mst-form-section-title">Other information</h3>
                            <div class="row">
                                <div class="col-12 col-md-6">

                                    <x-input
                                        type="file"
                                        name="researchpublications"
                                        label="Research Publications :"
                                        placeholder="Research Publications"
                                        formLabelClass="form-label"
                                        helperSmallText="Please upload your research publications, if any"
                                        />
										<div class="research_publications"></div>

                                        <div class="mt-2">
                                    <iframe id="researchPreview" class="d-none"
                                            style="width:100%; height:250px; border:1px solid #ccc;"></iframe>
                                </div>
                                <div class="existing-research mt-2"></div>

                                </div>
                                <div class="col-12 col-md-6">

                                    <x-input
                                        type="file"
                                        name="professionalmemberships"
                                        label="Professional Memberships :"
                                        placeholder="Professional Memberships"
                                        formLabelClass="form-label"
                                        helperSmallText="Please upload your professional memberships, if any"
                                        />
                                     <div class="mt-2">
                                    <iframe id="membershipPreview" class="d-none"
                                            style="width:100%; height:250px; border:1px solid #ccc;"></iframe>
                                </div>
                                <div class="existing-membership mt-2"></div>
                                </div>
                                <div class="col-12 col-md-6 mt-3">

                                    <x-input
                                        type="file"
                                        name="recommendationdetails"
                                        label="Reference/Recommendation Details :"
                                        placeholder="Reference/Recommendation Details"
                                        formLabelClass="form-label"
                                        helperSmallText="Please upload your reference/recommendation details, if any"
                                        />

                                         <div class="mt-2">
                                    <iframe id="referencePreview" class="d-none"
                                            style="width:100%; height:250px; border:1px solid #ccc;"></iframe>
                                </div>
                                <div class="existing-reference mt-2"></div>

                                </div>
                                <div class="col-12 col-md-6 mt-3">
                                    <x-input
                                        type="date"
                                        name="joiningdate"
                                        label="Joining Date :"
                                        placeholder="Joining Date"
                                        formLabelClass="form-label"
										value="{{ $value ?? '' }}"

                                        />

                                </div>
                            </div>
                        </div>
                    </div>
                </div>


<div class="card mst-form-card" data-mst-step="5">
     <div class="card-body">
          <div class="row">
               <div class="col-12 col-md-6">
                    <div class="mb-3">
                        <x-select
                            name="current_sector"
                            label="Current Sector :"
                            placeholder="Select Sector"
                            formLabelClass="form-label"
                            :options="$facultySectorList"
                            required="true"
                            labelRequired="true"
                        />
                        <div id="current-sector-error-placeholder"></div>
                    </div>
                </div>

                 <div class="col-12">

                                <label for="expertise" class="form-label">Area of Expertise :</label>
                                <div class="mb-3 expertise-row">
                                    {{-- faculties --}}
                                    <x-checkbox
                                        name="faculties[]"
                                        label="Area of Expertise :"
                                        formLabelClass="form-label"
                                        :options="$faculties"
                                        />
                                </div>
                            </div>
                        </div>
                        <hr>
		<div class="mst-form-footer mb-3">
			<a href="{{ route('faculty.index') }}" class="btn mst-btn-cancel d-inline-flex align-items-center gap-2 px-4">
				<span>Cancel</span>
			</a>
			<button type="button" class="btn mst-btn-submit d-inline-flex align-items-center gap-2 px-4" data-mst-next>
				<span>Save &amp; Next</span>
			</button>
			{{-- Shown on the last step only: the wizard has data-mst-final-last.
			     The edit page leaves that off and keeps the submit on every step.
			     See master-form-wizard.js. --}}
			<button class="btn mst-btn-submit d-inline-flex align-items-center gap-2 px-4"
					type="button" id="saveFacultyForm" data-mst-final>
				<i class="material-icons material-symbols-rounded" style="font-size:18px;" aria-hidden="true">save</i>
				<span>Add Faculty</span>
			</button>
		</div>



                    </div>
                </div>

                </div>
              </div>
            </form>
        {{-- </div>
    </div> --}}
    <!-- end Vertical Steps Example -->
</div>


@endsection

@section('scripts')
<script src="{{ asset('js/master-form-wizard.js') }}?v={{ @filemtime(public_path('js/master-form-wizard.js')) ?: time() }}"></script>
<script>
// Show/Hide Faculty (PA) field based on Faculty Type
$(document).ready(function() {
    function toggleFacultyPaField() {
        var facultyType = $('select[name="facultytype"]').val();
        if (facultyType == '1') { // Internal
            $('#facultyPaContainer').removeClass('d-none');
        } else {
            $('#facultyPaContainer').addClass('d-none');
            $('input[name="faculty_pa"]').val(''); // Clear the field when hidden
        }
    }

    // Initial check on page load
    toggleFacultyPaField();

    // On change of faculty type
    $('select[name="facultytype"]').on('change', function() {
        toggleFacultyPaField();
    });
});
</script>
<script>
let isMobileDuplicate = false;
$(document).ready(function () {

    /*if (isMobileDuplicate) {
    toastr.error("Cannot save. Mobile number already exists.");
    return;
}*/

	if (isMobileDuplicate && !facultyId) {
    toastr.error("Mobile already exists. Please search and update the existing faculty.");
    return;
	}


    // Check Email
    $('input[name="email"]').on('blur', function () {
        let email = $(this).val().trim();
        $(this).nextAll('.unique-error, .faculty-error-msg').remove(); // Clear all error messages
        if (!email) return;
        // Strict email format: must contain exactly one @, with text before and a valid domain after
        let emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(email)) {
            $(this).addClass('is-invalid');
            $(this).after('<small class="text-danger unique-error">Please enter a valid email address (e.g. name@example.com)</small>');
            return;
        }
        $(this).removeClass('is-invalid');
        checkUnique('email', email, $(this));
    });

    // Check Mobile
    $('input[name="mobile"]').on('blur', function () {
        let mobile = $(this).val().trim();
        $(this).nextAll('.unique-error, .faculty-error-msg').remove(); // Clear all error messages
        if (!mobile) return;
        // Must be exactly 10 digits
        let mobileRegex = /^[0-9]{10}$/;
        if (!mobileRegex.test(mobile)) {
            $(this).addClass('is-invalid mobile-duplicate');
            $(this).after('<small class="text-danger unique-error">Mobile number must be exactly 10 digits</small>');
            isMobileDuplicate = true;
            return;
        }
        $(this).removeClass('is-invalid mobile-duplicate');
        isMobileDuplicate = false;
        checkUnique('mobile', mobile, $(this));
    });

    /*
   // ENABLE SAVE BUTTON WHEN USER EDITS MOBILE
    $('input[name="mobile"]').on('input', function () {
    $("#saveFacultyForm").prop('disabled', false);
    isMobileDuplicate = false;
    });
    */

    function checkUnique(type, value, inputElement) {



        $.ajax({
            url: "{{ route('faculty.checkUnique') }}",
            method: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                type: type,
                value: value
            },
            success: function (response) {
                inputElement.nextAll('.unique-error, .faculty-error-msg').remove(); // remove all error/success messages
                inputElement.removeClass('mobile-duplicate is-invalid');

                if (response.exists) {
                    inputElement.after('<small class="text-danger unique-error">' + response.message + '</small>');
                    inputElement.addClass('is-invalid mobile-duplicate');

                    if (type === 'mobile') {
                        isMobileDuplicate = true;
                        toastr.warning("Mobile exists. You can update other details.");
                    }
                } else {
                    inputElement.after('<small class="text-success unique-error">' + response.message + '</small>');
                    inputElement.removeClass('is-invalid');

                    if (type === 'mobile') {
                        isMobileDuplicate = false;
                        $("#saveFacultyForm").prop('disabled', false);
                    }
                }
            }
        });
    }
});


$(document).ready(function () {

    let $input = $('#firstName');
    let $suggestionBox = $('#suggestionList');



    // ====== ADD THIS BLOCK HERE (before fillFacultyForm) ======
    $("input[name='document']").on("change", function (e) {
        const file = e.target.files[0];

        // Reset preview
        $("#documentPreviewPDF").addClass("d-none").attr("src", "");
        $(".existing-document").html("");

        if (!file) return;

        const type = file.type;
        const fileURL = URL.createObjectURL(file);

        // PDF preview
        if (type === "application/pdf") {
            $("#documentPreviewPDF")
                .attr("src", fileURL)
                .removeClass("d-none");
        }
        // DOC/DOCX — no preview
        else if (
            type === "application/msword" ||
            type === "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
        ) {
            $(".existing-document").html(`
                <span class="text-info">DOC File Selected: ${file.name}</span>
            `);
        }
        else {
            alert("Only PDF or DOC/DOCX allowed.");
            $(this).val("");
        }
    });
    // ====== END BLOCK ======


	  //$('#suggestionList').hide();

    // Hide suggestions when typing
        $input.on("keydown", function () {
            setTimeout(function () {
                $suggestionBox.hide();
            }, 100);
        });

    // Hide suggestions when mouse leaves or user tabs to next input
    $input.on("blur", function () {
    setTimeout(function () {
        $suggestionBox.hide();
    }, 200);
    });

    // Hide when mouse leaves suggestion dropdown
    $suggestionBox.on("mouseleave", function () {
    setTimeout(function () {
        $suggestionBox.hide();
    }, 200);
    });


    // =============================
    // 1) Live Search Full Name
    // =============================
    $input.on('input', function () {
        let query = $(this).val().trim();
        // Always hide 'No results found' if any value is present
        if (query.length > 0) {
            $suggestionBox.hide();
        }
    });

    $input.on('keyup', function () {
        let query = $(this).val().trim();
        $suggestionBox.find('.list-group-item.disabled').remove();
        if (query.length > 1) {
            $.ajax({
                url: "{{ route('faculty.checkFullName') }}",
                type: "GET",
                data: { query: query },
                success: function (response) {
                    let html = "";
                    if (response.suggestions.length > 0) {
                        response.suggestions.forEach(function (item) {
                            let displayText = item.full_name;
                            if (item.faculty_code) {
                                displayText += ` (${item.faculty_code})`;
                            }
                            html += `<a href="#" class="list-group-item list-group-item-action suggestion-item"
                                      data-id="${item.id}"
                                      data-fullname="${item.full_name}">
                                        ${displayText}
                                     </a>`;
                        });
                    } else {
                            html = '<a class="list-group-item disabled">No results found</a>';
                    }
                        $suggestionBox.html(html).show();
                        // If "No results found" is shown, hide it after 1.5 seconds
                        if (response.suggestions.length === 0) {
                            setTimeout(function() {
                                // Only hide if still showing and still no suggestions
                                if ($suggestionBox.find('.list-group-item.disabled').length > 0) {
                                    $suggestionBox.hide();
                                }
                            }, 1500);
                        }
                }
            });
        } else {
            $suggestionBox.hide();
        }
    });

function lockNameFields() {
				$("input[name='firstName'], input[name='middlename'], input[name='lastname']")
					//.prop("readonly", true)
					//.addClass("bg-light");
			}

function fillFacultyForm(faculty) {

    		//Personal Information

			// Auto-fill name
			lockNameFields();


            $("input[name='firstName']").val(faculty.first_name ?? "");
            $("input[name='middlename']").val(faculty.middle_name ?? "");
            $("input[name='lastname']").val(faculty.last_name ?? "");
            $("input[name='fullname']").val(
                [faculty.first_name, faculty.middle_name, faculty.last_name]
                    .map(function (p) { return (p ?? "").toString().trim(); })
                    .filter(Boolean)
                    .join(" ")
            );

            // Auto-fill remaining fields
           // The dropdown lists active types only. An existing faculty may hold a
           // type that has since been deactivated: add that one type back so the
           // record keeps its type (and its faculty code) when saved.
           var $facultyTypeSelect = $("select[name='facultytype']");
           $facultyTypeSelect.find("option[data-loaded-record-type]").remove();
           if (faculty.faculty_type !== null && faculty.faculty_type !== undefined && faculty.faculty_type !== '') {
               var typeVal = String(faculty.faculty_type);
               var hasOption = $facultyTypeSelect.find("option").filter(function () {
                   return this.value === typeVal;
               }).length > 0;
               if (!hasOption) {
                   var typeName = (faculty.faculty_type_master && faculty.faculty_type_master.faculty_type_name)
                       ? faculty.faculty_type_master.faculty_type_name
                       : 'Type ' + typeVal;
                   $('<option>', { value: typeVal, text: typeName + ' (inactive)' })
                       .attr('data-loaded-record-type', '1')
                       .appendTo($facultyTypeSelect);
               }
           }
           $facultyTypeSelect.val(faculty.faculty_type).trigger('change');
           $("select[name='appellation']").val(faculty.appellation ?? '').trigger('change');

           $("input[name='faculty_pa']").val(faculty.faculty_pa ?? '');
           $("input[name='faculty_code']").val(faculty.faculty_code);
           $("input[name='landline']").val(faculty.landline_no);
           $("input[name='mobile']").val(faculty.mobile_no);
           $("input[name='email']").val(faculty.email_id);


           $("input[name='current_designation']").val(faculty.current_designation);
           $("input[name='current_department']").val(faculty.current_department);

		   $("input[name='alternativeEmail']").val(faculty.alternate_email_id);

            $("select[name='gender']").val(faculty.gender);

// --- COUNTRY ---

    $("select[name='country']").val(faculty.country_master.pk);


// --- STATE ---

    $("select[name='state']").val(faculty.state_master.Pk);


// --- DISTRICT ---

    $("select[name='district']").val(faculty.district_master.pk);


// --- CITY ---

    $("select[name='city']").val(faculty.city_master.pk);
	$("input[name='residence_address']").val(faculty.Residence_address);


	$("input[name='permanent_address']").val(faculty.Permanent_Address);


	if (faculty.photo_uplode_path) {
    const photoURL = `/storage/${faculty.photo_uplode_path}`;

    // show inside <img id="photoPreview">
    $("#photoPreview").attr("src", photoURL);

    // show "view existing photo" link
    $(".existing-photo").html(`
        <a href="${photoURL}"
            target="_blank"
            class="text-primary d-inline-flex align-items-center gap-1">
                View Existing Photo
                <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
            </a>
    `);
	}

    if (faculty.Doc_uplode_path) {
    const docURL = `/storage/${faculty.Doc_uplode_path}`;

    $(".existing-document").html(`
        <a href="${docURL}" target="_blank" class="text-primary d-inline-flex align-items-center gap-1">
            View Existing Document <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
        </a>
    `);

    // Reset preview (new upload only)
    $("#documentPreviewPDF").addClass("d-none").attr("src", "");
}

if (faculty.Professional_Memberships_doc_upload_path) {
    const docURL = `/storage/${faculty.Professional_Memberships_doc_upload_path}`;

    $(".existing-membership").html(`
        <a href="${docURL}" target="_blank" class="text-primary d-inline-flex align-items-center gap-1">
            View Membership Document <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
        </a>
    `);

    // Reset preview (new upload only)
    $("#membershipPreview").addClass("d-none").attr("src", "");
}

if (faculty.Reference_Recommendation) {
    const docURL = `/storage/${faculty.Reference_Recommendation}`;

    $(".existing-reference").html(`
        <a href="${docURL}"
   target="_blank"
   class="text-primary d-inline-flex align-items-center gap-1 fw-medium">
    View Reference Document
    <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
</a>

    `);

    // Reset preview (new upload only)
    $("#referencePreview").addClass("d-none").attr("src", "");
}


//Qualification Details

    // Clear existing dynamic rows except the first template row
    $(".degree-row:gt(0)").remove();
   // $(".experience-row:gt(0)").remove();

    // Add rows if needed for qualifications
    for (let i = 1; i < faculty.faculty_qualification_map.length; i++) {
        education_fields();
    }
    faculty.faculty_qualification_map.forEach(function(q, index) {
    const row = $(".degree-row").eq(index);
    row.find("input[name='degree[]']").val(q.Degree_name);
    row.find("input[name='university_institution_name[]']").val(q.University_Institution_Name);
    row.find("select[name='year_of_passing[]']").val(q.Year_of_passing).trigger('change');
    row.find("input[name='percentage_CGPA[]']").val(q.Percentage_CGPA);
    if (q.Certifcates_upload_path) {
        row.find(".existing-certificate").html(`
           <a href="storage/${q.Certifcates_upload_path}"
            target="_blank"
            class="text-primary d-inline-flex align-items-center gap-1 fw-medium">
                View Existing Certificate
                <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
            </a>

        `);
    }
    });

    // Add rows if needed for experience
    for (let i = 1; i < faculty.faculty_experience_map.length; i++) {
        experience_fields();
    }
    faculty.faculty_experience_map.forEach(function(exp, index) {
        const row = $(".experience-row").eq(index);
        row.find("input[name='experience[]']").val(exp.Years_Of_Experience);
        row.find("input[name='specialization[]']").val(exp.Specialization);
        row.find("input[name='institution[]']").val(exp.pre_Institutions);
        row.find("input[name='position[]']").val(exp.Position_hold);
        row.find("input[name='duration[]']").val(exp.duration);
        row.find("input[name='work[]']").val(exp.Nature_of_Work);
    });

	//Bank Details
	$("input[name='bankname']").val(faculty.bank_name);
	$("input[name='accountnumber']").val(faculty.Account_No);
	$("input[name='ifsccode']").val(faculty.IFSC_Code);
	$("input[name='pannumber']").val(faculty.PAN_No);

    if (faculty.Rech_Publi_Upload_path) {
    const docURL = `/storage/${faculty.Rech_Publi_Upload_path}`;

    $(".existing-research").html(`
        <a href="${docURL}" target="_blank" class="text-primary d-inline-flex align-items-center gap-1 fw-medium">
            View Existing Document <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
        </a>
    `);

        // Reset preview (new upload only)
        $("#researchPreview").addClass("d-none").attr("src", "");
    }


    if (faculty.Rech_Publi_Upload_path) {
    const docURL = `/storage/${faculty.Rech_Publi_Upload_path}`;

    $(".existing-research").html(`
        <a href="${docURL}" target="_blank" class="text-primary d-inline-flex align-items-center gap-1 fw-medium">
            View Existing Document <iconify-icon icon="lets-icons:eye" width="20" height="20"></iconify-icon>
        </a>
    `);

        // Reset preview (new upload only)
        $("#researchPreview").addClass("d-none").attr("src", "");
    }


	if (faculty.joining_date) {
    let formattedDate = new Date(faculty.joining_date).toISOString().slice(0, 10);
    $("input[name='joiningdate']").val(formattedDate);
	}

	faculty.faculty_expertise_map.forEach(item => {
    $('input[name="faculties[]"][value="' + item.faculty_expertise_pk + '"]').prop("checked", true);
});


 $("select[name='current_sector']").val(faculty.faculty_sector).trigger('change');
 $("select[name='service_master_pk']").val(faculty.service_master_pk ?? '').trigger('change');


	$("#faculty_id").val(faculty.pk);

	}

    // =========================================
    // 3) When User Clicks a Suggested Full Name
    // =========================================
    $(document).on('click', '.suggestion-item', function (e) {
    e.preventDefault();

    let id = $(this).data('id');
    let fullname = $(this).data('fullname');

    $('#firstName').val(fullname);

    $('#suggestionList').hide();

    // GET full faculty details
    $.ajax({
        url: "/faculty/details/" + id,
        type: "GET",
        success: function (faculty) {
			fillFacultyForm(faculty);  // <--- AUTO FILL FULL FORM


        }
    });
});

    // ======= PHOTO FILE VALIDATION (type + size) =======
    // Custom close button handler for photo error
    $(document).on('click', '.photo-close-btn', function() {
        $('#photoErrorMessage').addClass('d-none').removeClass('show');
    });

    $("input[name='photo']").on("change", function (e) {
        try {
            const file = this.files[0];
            const maxSizeInBytes = 2 * 1024 * 1024; // 2 MB
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
            const errorMessageDiv = $("#photoErrorMessage");
            const errorText = $("#photoErrorText");
            const photoPreview = $("#photoPreview");

            // Reset error state completely - remove all Bootstrap alert classes and add d-none
            errorMessageDiv.removeClass("show").addClass("d-none");
            errorText.text("");
            photoPreview.addClass("d-none").attr("src", "#");

            // If no file selected, just return
            if (!file) {
                return;
            }

            // Check file type
            if (!allowedTypes.includes(file.type)) {
                errorText.text("Unsupported format. Only JPG and PNG files are allowed.");
                errorMessageDiv.removeClass("d-none").addClass("show");
                this.value = "";
                console.warn("Photo validation failed: unsupported format", file.type);
                return;
            }

            // Check file size
            if (file.size > maxSizeInBytes) {
                errorText.text("File size exceeds limit. Maximum file size allowed is 2 MB.");
                errorMessageDiv.removeClass("d-none").addClass("show");
                this.value = "";
                console.warn("Photo validation failed: file size exceeded", file.size);
                return;
            }

            // Valid file — show preview
            const reader = new FileReader();
            reader.onload = function (event) {
                try {
                    photoPreview
                        .attr("src", event.target.result)
                        .removeClass("d-none");
                } catch (err) {
                    console.warn("Photo preview error:", err);
                }
            };
            reader.readAsDataURL(file);
        } catch (err) {
            console.error("Photo validation error:", err);
        }
    });
    // ======= END PHOTO VALIDATION =======

});




</script>

@endsection
