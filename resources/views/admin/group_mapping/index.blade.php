@extends('admin.layouts.master')

@section('title', 'Course Group Mapping')

@push('styles')
{{-- Select2 for the Course / Group Type / Faculty filters and the modal's Faculty field (CSS only — the JS is global). --}}
@include('admin.layouts.partials.select2-assets')
<link rel="stylesheet" href="{{ asset('css/programme-admin.css') }}?v={{ @filemtime(public_path('css/programme-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid prog-page gm-master-page">
    <x-breadcrum title="Course Group Mapping" :showBack="false">
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2">
            <div class="dropdown gm-add-student-hover">
                <button type="button"
                    class="btn btn-outline-primary d-inline-flex align-items-center gap-2 px-3 py-2 rounded-1 fw-semibold shadow-sm"
                    id="gmAddStudentTrigger"
                    aria-expanded="false"
                    aria-haspopup="true">
                    <i class="bi bi-person-plus" aria-hidden="true"></i>
                    <span>Add Student</span>
                    <i class="bi bi-chevron-down small opacity-75" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2 gm-add-student-menu"
                    aria-labelledby="gmAddStudentTrigger">
                    <li>
                        <button type="button"
                            class="dropdown-item d-flex align-items-center gap-2 rounded-1 mx-2 py-2"
                            data-bs-toggle="modal"
                            data-bs-target="#addStudentModal">
                            <i class="bi bi-person-plus text-primary" aria-hidden="true"></i>
                            <span>Add Single</span>
                        </button>
                    </li>
                    <li>
                        <button type="button"
                            class="dropdown-item d-flex align-items-center gap-2 rounded-1 mx-2 py-2"
                            data-bs-toggle="modal"
                            data-bs-target="#importModal">
                            <i class="bi bi-people text-primary" aria-hidden="true"></i>
                            <span>Add in Bulk</span>
                        </button>
                    </li>
                </ul>
            </div>
            <button type="button"
                class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 py-2 rounded-1 fw-semibold shadow-sm"
                data-bs-toggle="modal"
                data-bs-target="#gmAddGroupMappingModal">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                <span>Add Group Mapping</span>
            </button>
        </div>
    </x-breadcrum>

    <x-session_message />

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0" role="group"
            aria-label="Filter group mappings by course status">
            <li class="nav-item" role="presentation">
                <button type="button"
                    class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill active"
                    id="filterGroupActive"
                    aria-pressed="true"
                    aria-current="true">
                    Active
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button"
                    class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill"
                    id="filterGroupArchive"
                    aria-pressed="false">
                    Archived
                </button>
            </li>
        </ul>

        <div class="dropdown">
            <button type="button" class="btn programme-dt-btn-columns gm-download-btn dropdown-toggle border-0 text-primary"
                id="gmDownloadBtn" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Download</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="gmDownloadBtn">
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2" id="gmDownloadCsv">
                        <i class="bi bi-filetype-xlsx text-success" aria-hidden="true"></i>
                        <span>Download Excel</span>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2" id="gmDownloadPdf">
                        <i class="bi bi-filetype-pdf text-danger" aria-hidden="true"></i>
                        <span>Download PDF</span>
                    </button>
                </li>
            </ul>
        </div>
    </div>

    <div class="card gm-dt-card border-0 shadow-sm rounded-1 overflow-hidden">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        <select id="courseFilter" class="form-select form-select-sm" aria-label="Filter by course name">
                            <option value="">Course Name</option>
                            @foreach($courses ?? [] as $pk => $name)
                            <option value="{{ $pk }}" {{ count($courses) === 1 ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="groupTypeFilter" class="form-select form-select-sm" aria-label="Filter by group type">
                            <option value="">Group Type</option>
                            @foreach($groupTypes ?? [] as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="facultyFilter" class="form-select form-select-sm" aria-label="Filter by faculty">
                            <option value="">Faculty</option>
                            @foreach($filterFaculties ?? [] as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" class="btn programme-dt-btn-reset" id="resetFilters">
                        Reset Filters
                    </button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-xl-auto" id="gmSearchWrap">
                    <button type="button" class="btn programme-dt-btn-columns" id="gmBtnColumns"
                        data-bs-toggle="modal" data-bs-target="#gmColumnVisibilityModal"
                        title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="gmDtSearch" class="programme-dt-search" data-dt-search-for="group-mapping-table">
                        <div class="dataTables_filter">
                            <label class="mb-0 w-100">
                                <input type="search" id="gmCustomSearch" class="form-control shadow-none"
                                    placeholder="Search" aria-label="Search group mappings" autocomplete="off">
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="programme-dt-panel gm-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div id="gmDtFooter" class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                    data-dt-footer-for="group-mapping-table"></div>
            </div>
        </div>
    </div>
</div>

<!-- Add / Edit Group Mapping Modal -->
<div class="modal fade prog-modal gm-mapping-modal" id="gmAddGroupMappingModal" tabindex="-1"
    aria-labelledby="gmAddGroupMappingModalLabel" aria-hidden="true" data-bs-backdrop="static"
    data-bs-keyboard="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('group.mapping.store') }}" method="POST" id="classSessionForm" novalidate>
                @csrf
                <input type="hidden" name="pk" id="gmMappingPk" value="">
                <div class="prog-modal-header">
                    <h5 class="prog-modal-title" id="gmAddGroupMappingModalLabel">Add Group Mapping</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="prog-modal-body">
                    <div id="gmAddGroupMappingAlert" class="alert d-none mb-3" role="alert"></div>

                    <div class="gm-mapping-form-fields">
                        <div class="prog-field">
                            <label for="gmCourseId" class="prog-field-label">Course Name <span class="prog-req">*</span></label>
                            <select class="prog-control" id="gmCourseId" name="course_id" required>
                                <option value="">Select Course Name</option>
                                @foreach($allCourses ?? [] as $pk => $name)
                                <option value="{{ $pk }}" {{ count($allCourses ?? []) === 1 ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="prog-field">
                            <label for="gmTypeId" class="prog-field-label">Group Type <span class="prog-req">*</span></label>
                            <select class="prog-control" id="gmTypeId" name="type_id" required>
                                <option value="">Select Group Type</option>
                                @foreach($groupTypes ?? [] as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="prog-field">
                            <label for="gmGroupName" class="prog-field-label">Group Name <span class="prog-req">*</span></label>
                            <input type="text" class="prog-control" id="gmGroupName" name="group_name"
                                placeholder="eg. IAS Course" required maxlength="255" autocomplete="off">
                        </div>

                        <div class="prog-field">
                            <label for="gmFacilityId" class="prog-field-label">Faculty</label>
                            <select class="prog-control" id="gmFacilityId" name="facility_id">
                                <option value="">Select</option>
                                @foreach($facilities ?? [] as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="prog-modal-footer">
                    <button type="button" class="btn prog-btn-cancel btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn prog-btn-submit" id="saveClassSessionForm">
                        Create Group Mapping
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Student Modal (Single) -->
<div class="modal fade prog-modal" id="addStudentModal" tabindex="-1"
    aria-labelledby="addStudentModalLabel" aria-hidden="true" data-bs-backdrop="static"
    data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg">
            <form id="addStudentForm">
                @csrf
                <div class="prog-modal-header">
                    <h5 class="prog-modal-title" id="addStudentModalLabel">Add Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="prog-modal-body">
                    <div id="addStudentAlert" class="alert d-none" role="alert"></div>

                    <div class="prog-field">
                        <label for="studentCourse" class="prog-field-label">Course Name <span class="prog-req">*</span></label>
                        <select class="prog-control" id="studentCourse" name="course_master_pk" required>
                            <option value="">Select Course Name</option>
                            @foreach($allCourses ?? [] as $pk => $name)
                            <option value="{{ $pk }}" {{ count($allCourses ?? []) === 1 ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="studentOtCode" class="form-label cgt-field-label">OT Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-1" id="studentOtCode" name="otcode"
                            placeholder="eg. OT1344" required maxlength="255" disabled>
                        <small class="text-muted d-block mt-1" id="studentOtCodeHelp">Please select a course first</small>
                    </div>

                    <div class="mb-3">
                        <label for="studentName" class="form-label cgt-field-label">OT Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control rounded-1 bg-light" id="studentName" name="name"
                            placeholder="Auto-filled from OT code" maxlength="255" readonly tabindex="-1">
                    </div>

                    <div class="mb-3">
                        <label for="studentGroupType" class="form-label cgt-field-label">Group Type <span class="text-danger">*</span></label>
                        <select class="form-select rounded-1" id="studentGroupType" name="group_type" required>
                            <option value="">Select Group Type</option>
                            @foreach($groupTypes ?? [] as $pk => $name)
                            <option value="{{ $name }}" data-type-id="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="prog-field">
                        <label for="studentGroupName" class="prog-field-label">Group Name</label>
                        <select class="prog-control" id="studentGroupName" name="group_name" required disabled>
                            <option value="">Select</option>
                        </select>
                        <small class="text-muted d-block mt-1" id="groupNameHelp">Please select a group type first</small>
                    </div>
                </div>
                <div class="prog-modal-footer">
                    <button type="button" class="btn prog-btn-cancel btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn prog-btn-submit">
                        Add Student
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add in Bulk Modal -->
<div class="modal fade prog-modal" id="importModal" tabindex="-1"
    aria-labelledby="importModalLabel" aria-hidden="true" data-bs-backdrop="static"
    data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content gm-bulk-modal shadow-lg">
            <form method="POST" enctype="multipart/form-data" id="importExcelForm">
                @csrf
                <div class="prog-modal-header">
                    <h5 class="prog-modal-title" id="importModalLabel">Add in Bulk</h5>
                    <button type="button" class="btn-close btn-cancel" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="prog-modal-body">
                    <div class="gm-import-progress-wrap mb-4">
                        <div class="progress rounded-1" style="height: 6px;" role="progressbar"
                            aria-valuemin="0" aria-valuemax="100" aria-valuenow="50">
                            <div class="progress-bar bg-primary rounded-1" id="gmImportProgress" style="width: 50%;"></div>
                        </div>
                    </div>

                    <div id="gmImportStep1">
                        <label for="importFile" class="form-label cgt-field-label visually-hidden">Upload file</label>
                        <div class="gm-upload-dropzone rounded-1 text-center" id="gmUploadDropzone" role="button" tabindex="0">
                            <i class="bi bi-file-earmark-arrow-up gm-upload-icon d-block mb-2" aria-hidden="true"></i>
                            <p class="fw-semibold text-body mb-1">Drag or click here to upload your file</p>
                            <p class="text-muted small mb-0">
                                Allowed: .xlsx, .xls, .csv | Max ~500 MB |
                                <a href="{{ asset('admin_assets/sample/group_mapping_sample.xlsx') }}" class="text-primary fw-semibold" download>Sample File</a>
                            </p>
                            <p class="small text-primary fw-medium mt-2 mb-0 d-none" id="gmImportFileName"></p>
                        </div>
                        <input type="file" name="file" id="importFile" class="visually-hidden"
                            accept=".xlsx, .xls, .csv" required>
                    </div>

                    <div id="gmImportStep2" class="d-none">
                        <div id="importBulkInfo" class="alert alert-info d-flex align-items-start gap-2 rounded-1 border-0 d-none" role="status">
                            <i class="bi bi-info-circle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
                            <span id="importBulkInfoText">Your file is ready. Select a course to complete the import.</span>
                        </div>
                        <div class="prog-field-card">
                            <label for="course_master_pk_model" class="prog-field-label">Course Name <span class="prog-req">*</span></label>
                            <select name="course_master_pk" id="course_master_pk_model" class="prog-control" required>
                                <option value="">Select</option>
                                @foreach($allCourses ?? [] as $pk => $name)
                                <option value="{{ $pk }}" {{ count($allCourses ?? []) === 1 ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="prog-modal-footer">
                    <button type="button" class="btn prog-btn-cancel btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn prog-btn-submit" id="gmImportNext">Next</button>
                    <button type="button" class="btn prog-btn-submit d-none" id="upload_import">
                        Add Course Group Mapping
                    </button>
                </div>
            </form>

            <div id="importErrors" class="alert d-none mx-3 mb-3">
                <h5 class="text-center mb-3">
                    <i class="bi bi-exclamation-circle me-1"></i> Validation Errors Found
                </h5>
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 10%;">Row</th>
                                <th>Errors</th>
                            </tr>
                        </thead>
                        <tbody id="importErrorTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Student Details Modal -->
<div class="modal fade prog-modal" id="studentDetailsModal" tabindex="-1"
    aria-labelledby="studentDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content shadow-lg overflow-hidden">
            <div class="prog-modal-header">
                <h5 class="prog-modal-title" id="studentDetailsModalLabel">
                    <i class="bi bi-person-vcard me-2 text-primary" aria-hidden="true"></i> Student Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="prog-modal-body">
                <div class="mb-3">
                    <div class="programme-dt-search w-100">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 rounded-start-2">
                                <i class="bi bi-search text-muted" aria-hidden="true"></i>
                            </span>
                            <input type="text" class="form-control border-start-0 rounded-end-2 shadow-none"
                                id="studentSearchInput"
                                placeholder="Search students by name, OT code, email, or contact number..."
                                autocomplete="off"
                                aria-label="Search students">
                            <button class="btn btn-outline-secondary border-start-0" type="button"
                                id="clearStudentSearch" style="display: none;" aria-label="Clear search">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-1">
                        <span id="studentSearchResultsCount"></span>
                    </small>
                </div>
                {{-- No box of its own: the partial brings its own .programme-dt-panel,
                     and the old tinted-bordered-padded wrapper drew a second frame
                     around it. --}}
                <div id="studentDetailsContent">
                    <p class="text-muted mb-0">Loading student details...</p>
                </div>
                <div id="bulkMessageContainer" class="mt-4 d-none">
                    <div class="card border-0 shadow-sm rounded-1">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <div>
                                    <h6 class="fw-semibold mb-1">Send Message</h6>
                                    <p class="text-muted small mb-0">Send SMS or Email to selected Officer Trainees</p>
                                </div>
                                <button type="button" class="btn-close btn-close-sm" id="closeBulkMessage" aria-label="Close"></button>
                            </div>
                            <div id="bulkMessageAlert" class="alert d-none mb-3" role="alert"></div>
                            <div class="mb-3">
                                <label for="bulkMessageText" class="form-label fw-semibold">
                                    Message <span class="text-danger">*</span>
                                </label>
                                <textarea id="bulkMessageText" rows="4" maxlength="1000"
                                    class="form-control rounded-1"
                                    aria-describedby="bulkMessageCharHelp"
                                    placeholder="Type your message here..."></textarea>
                                <div id="bulkMessageCharHelp" class="form-text text-end text-secondary small">
                                    <span id="bulkMessageCharCount">0</span>/1000 characters
                                </div>
                            </div>
                            <div class="d-flex justify-content-end gap-2 flex-wrap">
                                <button type="button" class="btn btn-outline-success rounded-1 send-bulk-message" data-channel="sms">
                                    <i class="bi bi-chat-text me-1" aria-hidden="true"></i> Send SMS
                                </button>
                                <button type="button" class="btn btn-primary rounded-1 send-bulk-message" data-channel="email">
                                    <i class="bi bi-envelope me-1" aria-hidden="true"></i> Send Email
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top justify-content-between align-items-center px-4 py-3">
                <div class="text-muted small" id="selectedOtCount">0 OT(s) selected</div>
                <div class="d-flex gap-2 flex-wrap">
                    {{-- Same student-list report as the row Download icons: an LBSNAA-branded
                         sheet/PDF headed by Course Name, Course Duration and Group Type. --}}
                    <button type="button" class="btn btn-outline-success rounded-1" id="gmStudentListExcel">
                        <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i> Download Excel
                    </button>
                    <button type="button" class="btn btn-outline-danger rounded-1" id="gmStudentListPdf">
                        <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> Download PDF
                    </button>
                    <button type="button" class="btn btn-outline-primary rounded-1" id="toggleBulkMessage">
                        <i class="bi bi-send-check me-1" aria-hidden="true"></i> Send SMS / Send Email
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Column Visibility Modal -->
<div class="modal fade" id="gmColumnVisibilityModal" tabindex="-1" aria-labelledby="gmColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="gmColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="gmColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-1 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade prog-modal" id="editStudentModal" tabindex="-1"
    aria-labelledby="editStudentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg">
            <form id="editStudentForm">
                @csrf
                <div class="prog-modal-header">
                    <h5 class="prog-modal-title" id="editStudentModalLabel">Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="prog-modal-body">
                    <div id="editStudentAlert" class="alert d-none" role="alert"></div>
                    <input type="hidden" name="student_id" id="editStudentId">
                    <div class="prog-field-card">
                        <div class="prog-field">
                            <label for="editStudentName" class="prog-field-label">Display Name <span class="prog-req">*</span></label>
                            <input type="text" class="prog-control" id="editStudentName"
                                name="display_name" required maxlength="255">
                        </div>
                        <div class="prog-field">
                            <label for="editStudentEmail" class="prog-field-label">Email</label>
                            <input type="email" class="prog-control" id="editStudentEmail"
                                name="email" maxlength="255">
                        </div>
                        <div class="prog-field">
                            <label for="editStudentContact" class="prog-field-label">Contact No</label>
                            <input type="text" class="prog-control" id="editStudentContact"
                                name="contact_no" maxlength="20">
                        </div>
                    </div>
                </div>
                <div class="prog-modal-footer">
                    <button type="button" class="btn prog-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn prog-btn-submit">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
<script>
$(document).on('preXhr.dt', '#group-mapping-table', function(e, settings, data) {
    if (window.groupMappingCurrentFilter) {
        data.status_filter = window.groupMappingCurrentFilter;
    }
    var courseFilter = $('#courseFilter').val();
    var groupTypeFilter = $('#groupTypeFilter').val();
    var facultyFilter = $('#facultyFilter').val();
    if (courseFilter) {
        data.course_filter = courseFilter;
    }
    if (groupTypeFilter) {
        data.group_type_filter = groupTypeFilter;
    }
    if (facultyFilter) {
        data.faculty_filter = facultyFilter;
    }
});

$(document).ready(function() {
    window.groupMappingCurrentFilter = 'active';

    /* ---------- Searchable filters (Select2) ----------
       Initialised here, once, rather than through the global `.select2` /
       data-searchable hooks: custom.js runs an unscoped `$(".select2").select2()`
       that would paint a second widget. Select2 reports a pick as a jQuery
       `change`, so the handlers below keep working; after setting a value from
       JS, trigger 'change.select2' to refresh the widget without reloading. */
    var GM_FILTER_SELECTS = '#courseFilter, #groupTypeFilter, #facultyFilter';
    // Select2 4.1.0-rc.0 under jQuery 3.6+ opens without focusing its search
    // box, so typing goes nowhere until the user clicks it. Focus it ourselves.
    window.gmFocusSelect2Search = function() {
        setTimeout(function() {
            var field = document.querySelector('.select2-container--open .select2-search__field');
            if (field) {
                field.focus();
            }
        }, 0);
    };
    if ($.fn.select2) {
        $(GM_FILTER_SELECTS).each(function() {
            var $sel = $(this);
            if ($sel.hasClass('select2-hidden-accessible')) {
                $sel.select2('destroy');
            }
            $sel.select2({
                placeholder: $.trim($sel.find('option[value=""]').first().text()) || 'Select',
                allowClear: true,
                width: '100%',
                // The toolbar sits in a `.card.overflow-hidden` — a panel inside
                // the card would be clipped at its edge; on <body> it never is.
                dropdownParent: $('body'),
                // The panel is outside .programme-dt-filter-select, so its
                // custom.css styling hangs off this class instead.
                dropdownCssClass: 'programme-dt-filter-dropdown'
            });
            $sel.on('select2:open', window.gmFocusSelect2Search);
        });
    }

    function reloadFacultyFilterOptions(done) {
        $.get('{{ route('group.mapping.filter.faculties') }}', {
            status_filter: window.groupMappingCurrentFilter || 'active',
            course_filter: $('#courseFilter').val() || '',
            group_type_filter: $('#groupTypeFilter').val() || ''
        }).done(function(res) {
            var $sel = $('#facultyFilter');
            var current = $sel.val();
            $sel.find('option:not(:first)').remove();
            $.each(res.faculties || {}, function(pk, name) {
                $sel.append($('<option></option>').val(pk).text(name));
            });
            if (current && res.faculties && res.faculties[current]) {
                $sel.val(current);
            } else {
                $sel.val('');
            }
            $sel.trigger('change.select2');
            if (typeof done === 'function') {
                done();
            }
        });
    }

    function reloadCourseFilterOptions(done) {
        $.get('{{ route('group.mapping.filter.courses') }}', {
            status_filter: window.groupMappingCurrentFilter || 'active'
        }).done(function(res) {
            var $sel = $('#courseFilter');
            var current = $sel.val();
            $sel.find('option:not(:first)').remove();
            $.each(res.courses || {}, function(pk, name) {
                $sel.append($('<option></option>').val(pk).text(name));
            });
            if (current && res.courses && res.courses[current]) {
                $sel.val(current);
            } else {
                $sel.val('');
            }
            $sel.trigger('change.select2');
            if (typeof done === 'function') {
                done();
            }
        });
    }

    function setActiveFilterButton(activeBtn) {
        $('#filterGroupActive, #filterGroupArchive')
            .removeClass('active')
            .attr('aria-pressed', 'false')
            .removeAttr('aria-current');
        activeBtn
            .addClass('active')
            .attr('aria-pressed', 'true')
            .attr('aria-current', 'true');
    }

    /* Pagination and the "Showing N of M items" count are relocated into
       #gmDtFooter by the global enhancer (public/js/datatable-global-ui.js) via
       the data-dt-footer-for hook. Do NOT rebuild them here — a second enhancer
       races the global one and leaves the footer empty. The search box stays put:
       #gmDtSearch already ships its own .dataTables_filter driven by
       #gmCustomSearch, which the global enhancer leaves alone. */

    /* ---------- Column show / hide (DataTables API) ---------- */
    var gmColStorageKey = 'gmGrid:hiddenColumns:v1';

    function gmGetHiddenCols() {
        try {
            var raw = localStorage.getItem(gmColStorageKey);
            var arr = raw ? JSON.parse(raw) : [];
            return Array.isArray(arr) ? arr : [];
        } catch (e) {
            return [];
        }
    }

    function gmPersistHiddenCols(arr) {
        try { localStorage.setItem(gmColStorageKey, JSON.stringify(arr)); } catch (e) {}
    }

    // Exportable column indices (0..6); 7 = Action is never exported. Returns the
    // visible ones so downloads honour the "Columns" show/hide selection.
    function gmVisibleExportCols() {
        var hidden = gmGetHiddenCols();
        var exportable = [0, 1, 2, 3, 4, 5, 6];
        return exportable.filter(function(idx) {
            return hidden.indexOf(idx) === -1;
        });
    }

    function setupGmColumns(dt) {
        if (!dt) {
            return;
        }
        var hidden = gmGetHiddenCols();

        // Apply saved visibility — DataTables keeps this across redraws / ajax reloads.
        dt.columns().every(function() {
            var idx = this.index();
            this.visible(hidden.indexOf(idx) === -1, false);
        });
        dt.columns.adjust();

        // Build the modal checkboxes once from the live table headers.
        var $grid = $('#gmColumnToggleGrid');
        if (!$grid.length) {
            return;
        }
        $grid.empty();

        dt.columns().every(function() {
            var idx = this.index();
            var title = $(this.header()).text().replace(/\s+/g, ' ').trim();
            if (!title) {
                return;
            }

            var inputId = 'gmcolvis_' + idx;
            var $cell = $('<div class="col-12 col-sm-6 col-md-4"></div>');
            var $label = $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-1 px-3 py-2 mb-0 w-100"></label>')
                .attr('for', inputId);
            var $cb = $('<input type="checkbox" class="form-check-input m-0">')
                .attr('id', inputId)
                .prop('checked', hidden.indexOf(idx) === -1);

            $cb.on('change', function() {
                var h = gmGetHiddenCols();
                var pos = h.indexOf(idx);
                if (this.checked) {
                    if (pos !== -1) h.splice(pos, 1);
                } else {
                    if (pos === -1) h.push(idx);
                }
                gmPersistHiddenCols(h);
                dt.column(idx).visible(this.checked, false);
                dt.columns.adjust();
            });

            $label.append($cb).append($('<span></span>').text(title));
            $cell.append($label);
            $grid.append($cell);
        });
    }

    $('#group-mapping-table').on('init.dt', function() {
        setupGmColumns($(this).DataTable());
    });

    setTimeout(function() {
        if (!$.fn.DataTable.isDataTable('#group-mapping-table')) {
            return;
        }

        var table = $('#group-mapping-table').DataTable();
        setupGmColumns(table);

        setActiveFilterButton($('#filterGroupActive'));

        $('#filterGroupActive').on('click', function() {
            setActiveFilterButton($(this));
            window.groupMappingCurrentFilter = 'active';
            reloadCourseFilterOptions(function() {
                reloadFacultyFilterOptions(function() {
                    table.ajax.reload();
                });
            });
        });

        $('#filterGroupArchive').on('click', function() {
            setActiveFilterButton($(this));
            window.groupMappingCurrentFilter = 'archive';
            reloadCourseFilterOptions(function() {
                reloadFacultyFilterOptions(function() {
                    table.ajax.reload();
                });
            });
        });

        $('#courseFilter, #groupTypeFilter').on('change', function() {
            reloadFacultyFilterOptions(function() {
                table.ajax.reload();
            });
        });

        $('#facultyFilter').on('change', function() {
            table.ajax.reload();
        });

        $('#resetFilters').on('click', function() {
            // Clear only the filters/search — keep the current Active/Archived tab.
            $(GM_FILTER_SELECTS).val('').trigger('change.select2');
            $('#gmCustomSearch').val('');
            if ($.fn.DataTable.isDataTable('#group-mapping-table')) {
                $('#group-mapping-table').DataTable().search('');
            }
            reloadCourseFilterOptions(function() {
                reloadFacultyFilterOptions(function() {
                    table.ajax.reload();
                });
            });
        });
    }, 150);

    // Drive the DataTable search from the custom input (debounced).
    var gmSearchTimer = null;
    $('#gmCustomSearch').on('input', function() {
        var value = this.value;
        clearTimeout(gmSearchTimer);
        gmSearchTimer = setTimeout(function() {
            if ($.fn.DataTable.isDataTable('#group-mapping-table')) {
                $('#group-mapping-table').DataTable().search(value).draw();
            }
        }, 300);
    });

    /* ---------- Download PDF (respects applied filters) ---------- */
    $('#gmDownloadPdf').on('click', function() {
        var params = {
            status_filter: window.groupMappingCurrentFilter || 'active'
        };
        var courseFilter = $('#courseFilter').val();
        var groupTypeFilter = $('#groupTypeFilter').val();
        var facultyFilter = $('#facultyFilter').val();
        if (courseFilter) {
            params.course_filter = courseFilter;
        }
        if (groupTypeFilter) {
            params.group_type_filter = groupTypeFilter;
        }
        if (facultyFilter) {
            params.faculty_filter = facultyFilter;
        }
        if ($.fn.DataTable.isDataTable('#group-mapping-table')) {
            var searchValue = $('#group-mapping-table').DataTable().search();
            if (searchValue) {
                params.search = searchValue;
            }
        }
        params.columns = gmVisibleExportCols().join(',');
        var url = '{{ route('group.mapping.download.pdf') }}?' + $.param(params);
        window.open(url, '_blank');
    });

    /* ---------- Download CSV (server-side, respects applied filters) ---------- */
    $('#gmDownloadCsv').on('click', function() {
        var params = {
            status_filter: window.groupMappingCurrentFilter || 'active'
        };
        var courseFilter = $('#courseFilter').val();
        var groupTypeFilter = $('#groupTypeFilter').val();
        var facultyFilter = $('#facultyFilter').val();
        if (courseFilter) {
            params.course_filter = courseFilter;
        }
        if (groupTypeFilter) {
            params.group_type_filter = groupTypeFilter;
        }
        if (facultyFilter) {
            params.faculty_filter = facultyFilter;
        }
        if ($.fn.DataTable.isDataTable('#group-mapping-table')) {
            var searchValue = $('#group-mapping-table').DataTable().search();
            if (searchValue) {
                params.search = searchValue;
            }
        }
        params.columns = gmVisibleExportCols().join(',');
        var url = '{{ route('group.mapping.download.csv') }}?' + $.param(params);
        window.open(url, '_blank');
    });

    /* ---------- Student-list report for the group open in the View modal ----------
       window.currentGroupMappingId is the encrypted mapping id set by the .view-student
       handler (custom.js). Encoded the same way route() encodes it in the row links. */
    function gmDownloadStudentList(urlTemplate) {
        var id = window.currentGroupMappingId;
        if (!id) {
            return;
        }
        window.open(urlTemplate.replace('__GM_ID__', encodeURIComponent(id)), '_blank');
    }

    $('#gmStudentListExcel').on('click', function() {
        gmDownloadStudentList('{{ route('group.mapping.export.student.list', '__GM_ID__') }}');
    });

    $('#gmStudentListPdf').on('click', function() {
        gmDownloadStudentList('{{ route('group.mapping.export.student.list.pdf', '__GM_ID__') }}');
    });

    $('#studentGroupType').on('change', function() {
        const groupTypeSelect = $(this);
        const groupNameSelect = $('#studentGroupName');
        const groupNameHelp = $('#groupNameHelp');
        const selectedOption = groupTypeSelect.find('option:selected');
        const groupTypeId = selectedOption.data('type-id');
        const groupTypeName = selectedOption.val();

        groupNameSelect.html('<option value="">Loading...</option>').prop('disabled', true);

        if (!groupTypeId || !groupTypeName) {
            groupNameSelect.html('<option value="">Select Group Name</option>').prop('disabled', true);
            groupNameHelp.text('Please select a group type first').removeClass('text-success text-danger').addClass('text-muted');
            return;
        }

        $.ajax({
            url: routes.groupMappingGetGroupNamesByType,
            type: 'POST',
            data: {
                _token: $('meta[name="csrf-token"]').attr('content'),
                group_type_id: groupTypeId
            },
            success: function(response) {
                if (response.status === 'success' && response.group_names && response.group_names.length > 0) {
                    groupNameSelect.html('<option value="">Select Group Name</option>');
                    response.group_names.forEach(function(groupName) {
                        groupNameSelect.append($('<option>', { value: groupName, text: groupName }));
                    });
                    groupNameSelect.prop('disabled', false);
                    groupNameHelp.text(response.group_names.length + ' group name(s) available')
                        .removeClass('text-muted text-danger').addClass('text-success');
                } else {
                    groupNameSelect.html('<option value="">No group names found</option>').prop('disabled', true);
                    groupNameHelp.text('No group names available for this group type')
                        .removeClass('text-success text-muted').addClass('text-danger');
                }
            },
            error: function(xhr) {
                let errorMessage = 'Error loading group names.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    errorMessage = xhr.responseJSON.message;
                }
                groupNameSelect.html('<option value="">Error loading</option>').prop('disabled', true);
                groupNameHelp.text(errorMessage).removeClass('text-success text-muted').addClass('text-danger');
            }
        });
    });

    // Add Student (Single): Course must be picked before OT Code is usable, and
    // OT Name is always resolved server-side from OT Code + Course (never
    // free-typed) — OT codes repeat across different courses/batches, so the
    // name has to be looked up scoped to the selected course, not guessed.
    const studentOtCodeInput = $('#studentOtCode');
    const studentNameInput = $('#studentName');
    const studentOtCodeHelp = $('#studentOtCodeHelp');
    let studentOtCodeLookupTimer = null;
    let studentOtCodeXhr = null;
    // Bumped on every course change / OT-code edit so an in-flight request's
    // callback can tell it's been superseded and must not touch the DOM —
    // clearing the debounce timer only stops requests that haven't fired yet,
    // not ones already on the wire, so a slow, stale response could otherwise
    // land after a newer one and overwrite the Name field with the wrong
    // (previous course's) student.
    let studentOtCodeRequestId = 0;

    function abortPendingStudentLookup() {
        clearTimeout(studentOtCodeLookupTimer);
        if (studentOtCodeXhr) {
            studentOtCodeXhr.abort();
            studentOtCodeXhr = null;
        }
    }

    function resetStudentOtCodeAndName(courseSelected) {
        studentOtCodeRequestId++;
        abortPendingStudentLookup();
        studentOtCodeInput.val('').prop('disabled', !courseSelected);
        studentNameInput.val('');
        studentOtCodeHelp.text(courseSelected ? '' : 'Please select a course first')
            .removeClass('text-success text-danger').addClass('text-muted');
    }

    $('#studentCourse').on('change', function() {
        resetStudentOtCodeAndName(!!$(this).val());
    });

    // Covers the case where only one active course exists and its <option>
    // is pre-selected server-side (no 'change' event fires for that).
    $('#addStudentModal').on('show.bs.modal', function() {
        resetStudentOtCodeAndName(!!$('#studentCourse').val());
    });

    studentOtCodeInput.on('input', function() {
        const otcode = $(this).val().trim();
        const coursePk = $('#studentCourse').val();
        const requestId = ++studentOtCodeRequestId;

        studentNameInput.val('');
        abortPendingStudentLookup();

        if (!otcode || !coursePk) {
            studentOtCodeHelp.text('').removeClass('text-success text-danger').addClass('text-muted');
            return;
        }

        studentOtCodeHelp.text('Looking up...').removeClass('text-success text-danger').addClass('text-muted');

        studentOtCodeLookupTimer = setTimeout(function() {
            studentOtCodeXhr = $.ajax({
                url: routes.groupMappingGetStudentByOtCode,
                type: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    otcode: otcode,
                    course_master_pk: coursePk
                },
                success: function(response) {
                    if (requestId !== studentOtCodeRequestId) return; // superseded

                    if (response.status === 'success') {
                        studentNameInput.val(response.name);
                        studentOtCodeHelp.text('Student found').removeClass('text-muted text-danger').addClass('text-success');
                    } else {
                        studentNameInput.val('');
                        studentOtCodeHelp.text(response.message || 'Student not found')
                            .removeClass('text-muted text-success').addClass('text-danger');
                    }
                },
                error: function(xhr) {
                    if (requestId !== studentOtCodeRequestId || xhr.statusText === 'abort') return; // superseded/cancelled

                    studentNameInput.val('');
                    const message = (xhr.responseJSON && xhr.responseJSON.message) || 'Student not found for this course.';
                    studentOtCodeHelp.text(message).removeClass('text-muted text-success').addClass('text-danger');
                }
            });
        }, 400);
    });

    function resetGmImportWizard() {
        $('#gmImportStep1').removeClass('d-none');
        $('#gmImportStep2').addClass('d-none');
        $('#gmImportProgress').css('width', '50%');
        $('#gmImportProgress').parent().attr('aria-valuenow', 50);
        $('#gmImportNext').removeClass('d-none');
        $('#upload_import').addClass('d-none').prop('disabled', false).text('Add Course Group Mapping');
        $('#importBulkInfo').addClass('d-none');
        $('#gmImportFileName').addClass('d-none').text('');
    }

    $('#importModal').on('hidden.bs.modal', resetGmImportWizard);
    $('#importModal').on('show.bs.modal', resetGmImportWizard);

    $('#gmUploadDropzone').on('click', function() {
        $('#importFile').trigger('click');
    });

    $('#gmUploadDropzone').on('keydown', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $('#importFile').trigger('click');
        }
    });

    $('#importFile').on('change', function() {
        if (this.files && this.files.length) {
            $('#gmImportFileName').removeClass('d-none').text(this.files[0].name);
        }
    });

    $('#gmUploadDropzone').on('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('border-primary bg-white');
    });

    $('#gmUploadDropzone').on('dragleave drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('border-primary bg-white');
    });

    $('#gmUploadDropzone').on('drop', function(e) {
        var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
        var fileInput = document.getElementById('importFile');
        if (!files || !files.length || !fileInput) {
            return;
        }
        try {
            var dt = new DataTransfer();
            dt.items.add(files[0]);
            fileInput.files = dt.files;
            $('#gmImportFileName').removeClass('d-none').text(files[0].name);
        } catch (err) {
            alert('Could not attach the dropped file. Please use click to upload.');
        }
    });

    $('#gmImportNext').on('click', function() {
        var fileInput = $('#importFile')[0];
        if (!fileInput.files || !fileInput.files.length) {
            alert('Please select a file to upload.');
            return;
        }

        var fileName = fileInput.files[0].name;
        if (!/\.(xlsx|xls|csv)$/i.test(fileName)) {
            alert('Invalid file type. Please upload a .xlsx, .xls, or .csv file.');
            fileInput.value = '';
            $('#gmImportFileName').addClass('d-none').text('');
            return;
        }

        $('#gmImportStep1').addClass('d-none');
        $('#gmImportStep2').removeClass('d-none');
        $('#gmImportProgress').css('width', '100%');
        $('#gmImportProgress').parent().attr('aria-valuenow', 100);
        $('#importBulkInfo').removeClass('d-none');
        $('#gmImportNext').addClass('d-none');
        $('#upload_import').removeClass('d-none');
    });

    $('#addStudentModal').on('hidden.bs.modal', function() {
        $('#addStudentForm')[0].reset();
        $('#addStudentAlert').addClass('d-none');
        $('#studentGroupName').html('<option value="">Select</option>').prop('disabled', true);
        $('#groupNameHelp').text('Please select a group type first').removeClass('text-success text-danger').addClass('text-muted');
        resetStudentOtCodeAndName(!!$('#studentCourse').val());
    });

    const gmAddGroupMappingModalEl = document.getElementById('gmAddGroupMappingModal');
    const gmAddGroupMappingModal = gmAddGroupMappingModalEl
        ? bootstrap.Modal.getOrCreateInstance(gmAddGroupMappingModalEl)
        : null;
    let gmGroupMappingModalIsEdit = false;
    /* Course Name, Group Type and Faculty — searchable Select2 dropdowns,
       initialised once at page load. Their panels live in the modal
       (.modal-content): Bootstrap's focus trap would otherwise keep the search
       box from taking focus. Select2 reads the <option>s on every open, so adding
       one needs no re-init; after setting a value from JS, trigger
       'change.select2' so the widget shows it (see GM_MODAL_SELECTS below). */
    const GM_MODAL_SELECTS = '#gmCourseId, #gmTypeId, #gmFacilityId';
    function initGmModalSelect2() {
        if (!$.fn.select2) {
            return;
        }
        $(GM_MODAL_SELECTS).each(function() {
            const $el = $(this);
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
            }
            // Faculty is optional, so it can be cleared; the two required
            // fields cannot. The placeholder is each field's "Select …" option.
            const optional = !$el.prop('required');
            $el.select2({
                placeholder: $.trim($el.find('option[value=""]').first().text()) || 'Select',
                allowClear: optional,
                width: '100%',
                dropdownParent: $('#gmAddGroupMappingModal .modal-content'),
                dropdownCssClass: 'gm-modal-dropdown'
            });
            // Same search-box focus fix as the filters (defined with them above).
            $el.on('select2:open', function() {
                if (typeof window.gmFocusSelect2Search === 'function') {
                    window.gmFocusSelect2Search();
                }
            });
        });
    }
    initGmModalSelect2();

    function gmEnsureFacilityOption(value, label) {
        const el = document.getElementById('gmFacilityId');
        if (!value || !el) {
            return;
        }
        const val = String(value);
        const exists = Array.from(el.options).some(function(opt) {
            return String(opt.value) === val;
        });
        if (!exists) {
            const option = new Option(label || val, val, false, false);
            option.className = 'gm-extra-option';
            el.add(option);
        }
    }

    function gmSetFacilityValue(value) {
        $('#gmFacilityId').val(value ? String(value) : '').trigger('change.select2');
    }

    function gmEnsureSelectOption($select, value, label) {
        if (!value) {
            return;
        }
        const val = String(value);
        const exists = $select.find('option').filter(function() {
            return String($(this).val()) === val;
        }).length > 0;
        if (!exists) {
            $select.append(
                $('<option>', { value: val, text: label || val, class: 'gm-extra-option' })
            );
        }
    }

    function resetGmGroupMappingForm() {
        const form = document.getElementById('classSessionForm');
        if (form) {
            form.reset();
        }
        $('#gmMappingPk').val('');
        $('#gmAddGroupMappingModalLabel').text('Add Group Mapping');
        $('#saveClassSessionForm').text('Create Group Mapping');
        $('#gmCourseId option.gm-extra-option, #gmTypeId option.gm-extra-option, #gmFacilityId option.gm-extra-option').remove();
        // form.reset() moved the native selects; bring the Select2 widgets along.
        $(GM_MODAL_SELECTS).trigger('change.select2');
        $('#gmAddGroupMappingAlert').addClass('d-none').removeClass('alert-success alert-danger').empty();
        $('#saveClassSessionForm').prop('disabled', false);
    }

    function getGmGroupMappingSubmitText() {
        return $('#gmMappingPk').val() ? 'Update Group Mapping' : 'Create Group Mapping';
    }

    function openGmGroupMappingModalForEdit($btn) {
        gmGroupMappingModalIsEdit = true;
        resetGmGroupMappingForm();

        const editData = {
            id: $btn.data('id') || '',
            courseId: String($btn.data('course-id') || ''),
            courseName: $btn.data('course-name') || '',
            typeId: String($btn.data('type-id') || ''),
            typeName: $btn.data('type-name') || '',
            groupName: $btn.data('group-name') || '',
            facilityId: String($btn.data('facility-id') || ''),
            facultyName: $btn.data('faculty-name') || ''
        };

        $('#gmMappingPk').val(editData.id);
        $('#gmAddGroupMappingModalLabel').text('Edit Group Mapping');
        $('#saveClassSessionForm').text('Update Group Mapping');

        gmEnsureSelectOption($('#gmCourseId'), editData.courseId, editData.courseName);
        gmEnsureSelectOption($('#gmTypeId'), editData.typeId, editData.typeName);
        $('#gmCourseId').val(editData.courseId).trigger('change.select2');
        $('#gmTypeId').val(editData.typeId).trigger('change.select2');
        $('#gmGroupName').val(editData.groupName);
        if (editData.facilityId) {
            gmEnsureFacilityOption(editData.facilityId, editData.facultyName);
        }
        gmSetFacilityValue(editData.facilityId || '');

        if (gmAddGroupMappingModal) {
            gmAddGroupMappingModal.show();
            setTimeout(function() {
                $('#gmGroupName').trigger('focus');
            }, 300);
        }
    }

    if (gmAddGroupMappingModalEl) {
        gmAddGroupMappingModalEl.addEventListener('show.bs.modal', function() {
            if (!gmGroupMappingModalIsEdit) {
                resetGmGroupMappingForm();
            }
            gmGroupMappingModalIsEdit = false;
        });

        gmAddGroupMappingModalEl.addEventListener('hidden.bs.modal', function() {
            resetGmGroupMappingForm();
        });
    }

    $(document).on('click', '#group-mapping-table .gm-edit-btn', function(e) {
        e.preventDefault();
        openGmGroupMappingModalForEdit($(this));
    });

    $('#classSessionForm').on('submit', function(e) {
        e.preventDefault();

        const form = $(this);
        const submitBtn = form.find('#saveClassSessionForm');
        const alertBox = $('#gmAddGroupMappingAlert');
        const defaultBtnText = getGmGroupMappingSubmitText();

        submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...');
        alertBox.addClass('d-none');

        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: form.serialize(),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            success: function(response) {
                const isEdit = !!$('#gmMappingPk').val();
                const fallbackMsg = isEdit
                    ? 'Group Mapping updated successfully.'
                    : 'Group Mapping created successfully.';
                const msg = (response && response.message) ? response.message : fallbackMsg;
                alertBox.removeClass('d-none alert-danger')
                    .addClass('alert-success')
                    .html('<i class="bi bi-check-circle me-1"></i>' + msg);

                resetGmGroupMappingForm();
                $('#group-mapping-table').DataTable().ajax.reload();

                setTimeout(function() {
                    bootstrap.Modal.getInstance(gmAddGroupMappingModalEl)?.hide();
                    alertBox.addClass('d-none');
                }, 1200);
            },
            error: function(xhr) {
                let errorMessage = 'An error occurred while saving the group mapping.';
                if (xhr.status === 422 && xhr.responseJSON) {
                    if (xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    } else if (xhr.responseJSON.errors) {
                        errorMessage = Object.values(xhr.responseJSON.errors).flat().join('<br>');
                    }
                } else if (xhr.responseJSON && xhr.responseJSON.message) {
                    errorMessage = xhr.responseJSON.message;
                }
                alertBox.removeClass('d-none alert-success')
                    .addClass('alert-danger')
                    .html('<i class="bi bi-exclamation-circle me-1"></i>' + errorMessage);
            },
            complete: function() {
                submitBtn.prop('disabled', false).text(defaultBtnText);
            }
        });
    });

    $('#addStudentForm').on('submit', function(e) {
        e.preventDefault();

        const form = $(this);
        const submitBtn = form.find('button[type="submit"]');
        const alertBox = $('#addStudentAlert');

        if (!studentNameInput.val()) {
            alertBox.removeClass('d-none alert-success')
                .addClass('alert-danger')
                .html('<i class="bi bi-exclamation-circle me-1"></i>Enter a valid OT code for the selected course — the name must be auto-filled before adding.');
            return;
        }

        submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Adding...');
        alertBox.addClass('d-none');

        $.ajax({
            url: '{{ route("group.mapping.add.single.student") }}',
            type: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.status === 'success') {
                    alertBox.removeClass('d-none alert-danger')
                        .addClass('alert-success')
                        .html('<i class="bi bi-check-circle me-1"></i>' + response.message);

                    form[0].reset();
                    $('#group-mapping-table').DataTable().ajax.reload();

                    setTimeout(function() {
                        bootstrap.Modal.getInstance(document.getElementById('addStudentModal'))?.hide();
                        alertBox.addClass('d-none');
                    }, 1500);
                }
            },
            error: function(xhr) {
                let errorMessage = 'An error occurred while adding the student.';
                if (xhr.responseJSON) {
                    if (xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    } else if (xhr.responseJSON.errors) {
                        errorMessage = Object.values(xhr.responseJSON.errors).flat().join('<br>');
                    }
                }
                alertBox.removeClass('d-none alert-success')
                    .addClass('alert-danger')
                    .html('<i class="bi bi-exclamation-circle me-1"></i>' + errorMessage);
            },
            complete: function() {
                submitBtn.prop('disabled', false).html('<i class="bi bi-person-plus me-1" aria-hidden="true"></i> Add Student');
            }
        });
    });
});
</script>
@endpush
