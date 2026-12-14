@extends('admin.layouts.master')

@section('title', 'Leave Approval')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
@endpush

@section('content')

@include('admin.leave.faculty_approval.partials.styles')

<div class="container-fluid faculty-leave-approval-page">
    <x-breadcrum title="Leave Approval" />
    <x-session_message />

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white" role="group"
            id="approvalStatusTabs" aria-label="Filter by approval status">
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill active"
                    data-status="1" aria-pressed="true" aria-current="true">Pending</button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill"
                    data-status="2" aria-pressed="false">Approved</button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill"
                    data-status="3" aria-pressed="false">Rejected</button>
            </li>
        </ul>
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white" role="group"
            id="courseStatusTabs" aria-label="Filter by course status">
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill active"
                    data-course-status="active" aria-pressed="true" aria-current="true">Active</button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill"
                    data-course-status="archive" aria-pressed="false">Archived</button>
            </li>
        </ul>
        </div>
        <div class="dropdown">
            <button type="button" id="leaveApprovalDownload" class="btn fl-download-btn dropdown-toggle"
                data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Download</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm py-2" aria-labelledby="leaveApprovalDownload">
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" id="leaveApprovalExportPdf">
                        <i class="bi bi-file-earmark-pdf text-danger" aria-hidden="true"></i>
                        <span>Download PDF</span>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" id="leaveApprovalExportExcel">
                        <i class="bi bi-file-earmark-excel text-success" aria-hidden="true"></i>
                        <span>Download Excel</span>
                    </button>
                </li>
            </ul>
        </div>
    </div>

    <div class="card border-0 shadow-sm overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">

            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <select id="courseFilter" class="form-select fl-filter-select" aria-label="Filter by course">
                        <option value="">Course Name</option>
                        @foreach ($courses ?? [] as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <select id="leaveTypeFilter" class="form-select fl-filter-select" aria-label="Filter by leave type">
                        <option value="" selected hidden>Leave Type</option>
                        <option value="">All</option>
                        @foreach ($leaveTypes ?? [] as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="fl-daterange-wrap">
                        <i class="bi bi-calendar3 fl-daterange-icon" aria-hidden="true"></i>
                        <input type="text" id="timePeriodFilter"
                            class="form-control fl-filter-select fl-daterange-input"
                            placeholder="Time Period" autocomplete="off" readonly
                            aria-label="Filter by leave start-date range">
                    </div>
                    <button type="button" class="btn programme-dt-btn-reset" id="resetFilters">
                        Reset Filters
                    </button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns" id="btnLeaveColumns"
                        data-bs-toggle="modal" data-bs-target="#leaveColumnVisibilityModal"
                        title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="leaveDtSearch" class="programme-dt-search"
                        data-dt-search-for="faculty-leave-approval-table"></div>
                </div>
            </div>

            <p class="small text-secondary d-lg-none mb-2" role="note">
                Scroll inside the table area to see all rows and columns.
            </p>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-nowrap w-100 programme-dt-table"
                        id="faculty-leave-approval-table">
                        <thead>
                            <tr>
                                <th>S. No.</th>
                                <th>OT Code</th>
                                <th>OT Name</th>
                                <th>Course Name</th>
                                <th>Leave Type</th>
                                <th>Date From</th>
                                <th>Date To</th>
                                <th>Time From</th>
                                <th>Time To</th>
                                <th>Total Days</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Approved/Rejected By</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <div id="leaveDtFooter"
                    class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                    data-dt-footer-for="faculty-leave-approval-table"></div>
            </div>

        </div>
    </div>
</div>

<!-- Column Visibility Modal -->
<div class="modal fade" id="leaveColumnVisibilityModal" tabindex="-1"
    aria-labelledby="leaveColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="leaveColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="leaveColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<script>
$(function () {
    const exportUrl = "{{ route('faculty.leave-approval.export') }}";
    let currentStatus = '1';
    let currentCourseStatus = 'active';

    // Course Name options per course tab: Active = running courses, Archived = the rest.
    // Sent as [{pk, name}] lists: an object keyed by pk would be re-sorted by pk in JS.
    @php
        $toCourseList = fn ($list) => collect($list ?? [])->map(fn ($name, $pk) => ['pk' => $pk, 'name' => $name])->values();
        $activeCourseList = $toCourseList($courses ?? []);
        $archivedCourseList = $toCourseList($archivedCourses ?? []);
    @endphp
    const coursesByStatus = {
        active: @json($activeCourseList),
        archive: @json($archivedCourseList),
    };

    const table = $('#faculty-leave-approval-table').DataTable({
        processing: true,
        serverSide: true,
        searching: true,
        order: [[0, 'desc']],
        ajax: {
            url: "{{ route('faculty.leave-approval.index') }}",
            data: function (d) {
                d.status = currentStatus;
                d.course_status = currentCourseStatus;
                d.course_filter = $('#courseFilter').val();
                d.leave_type_filter = $('#leaveTypeFilter').val();
                d.from_date = $('#timePeriodFilter').data('from') || '';
                d.to_date = $('#timePeriodFilter').data('to') || '';
            }
        },
        columns: [
            { data: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'ot_code', name: 'student.generated_OT_code', orderable: false },
            { data: 'ot_name', name: 'student.display_name', orderable: false },
            { data: 'course_name', name: 'course.course_name', orderable: false },
            { data: 'leave_type_label', name: 'leave_type' },
            { data: 'from_date_display', name: 'from_date' },
            { data: 'to_date_display', name: 'to_date' },
            { data: 'time_from_display', name: 'time_from' },
            { data: 'time_to_display', name: 'time_to' },
            { data: 'total_days_display', name: 'total_days' },
            { data: 'reason_text', name: 'reason', orderable: false },
            { data: 'status_label', name: 'status', orderable: false, searchable: false },
            { data: 'approver_name', orderable: false, searchable: false },
            { data: 'action', orderable: false, searchable: false },
        ],
        language: {
            emptyTable: 'No leave applications found.',
        },
    });

    /* ── Status tabs (Pending / Approved / Rejected) ── */
    $('#approvalStatusTabs .programme-status-pill').on('click', function () {
        $('#approvalStatusTabs .programme-status-pill')
            .removeClass('active').attr('aria-pressed', 'false').removeAttr('aria-current');
        $(this).addClass('active').attr('aria-pressed', 'true').attr('aria-current', 'true');
        currentStatus = String($(this).data('status'));
        table.ajax.reload();
    });

    /* ── Course status tabs (Active / Archived) ── */
    function populateCourseFilter(status) {
        const $sel = $('#courseFilter');
        $sel.find('option:not(:first)').remove();
        $.each(coursesByStatus[status] || [], function (i, course) {
            $sel.append($('<option>', { value: course.pk, text: course.name }));
        });
        $sel.val('');
    }

    function setCourseStatusTab(status) {
        $('#courseStatusTabs .programme-status-pill')
            .removeClass('active').attr('aria-pressed', 'false').removeAttr('aria-current');
        $('#courseStatusTabs .programme-status-pill[data-course-status="' + status + '"]')
            .addClass('active').attr('aria-pressed', 'true').attr('aria-current', 'true');
        currentCourseStatus = status;
        populateCourseFilter(status);
    }

    $('#courseStatusTabs .programme-status-pill').on('click', function () {
        setCourseStatusTab(String($(this).data('course-status')));
        table.ajax.reload();
    });

    /* ── Time Period: date-range picker on leave start date ── */
    const $period = $('#timePeriodFilter');

    $period.daterangepicker({
        autoUpdateInput: false,
        opens: 'left',
        locale: {
            format: 'DD-MM-YYYY',
            cancelLabel: 'Clear',
            applyLabel: 'Apply',
        },
        ranges: {
            'Today': [moment(), moment()],
            'This Month': [moment().startOf('month'), moment().endOf('month')],
            'Last 3 Months': [moment().subtract(3, 'months').startOf('day'), moment()],
            'Last 6 Months': [moment().subtract(6, 'months').startOf('day'), moment()],
            'This Year': [moment().startOf('year'), moment().endOf('year')],
            'Last Year': [moment().subtract(1, 'year').startOf('year'), moment().subtract(1, 'year').endOf('year')],
        },
    });

    $period.on('apply.daterangepicker', function (ev, picker) {
        $(this)
            .val(picker.startDate.format('DD-MM-YYYY') + ' – ' + picker.endDate.format('DD-MM-YYYY'))
            .data('from', picker.startDate.format('YYYY-MM-DD'))
            .data('to', picker.endDate.format('YYYY-MM-DD'));
        table.ajax.reload();
    });

    $period.on('cancel.daterangepicker', function () {
        $(this).val('').removeData('from').removeData('to');
        table.ajax.reload();
    });

    /* ── Course / Leave Type filter → reload ── */
    $('#courseFilter, #leaveTypeFilter').on('change', function () {
        table.ajax.reload();
    });

    $('#resetFilters').on('click', function () {
        $('#courseFilter').val('');
        $('#leaveTypeFilter').val('');
        $period.val('').removeData('from').removeData('to');
        table.search('');
        $('#approvalStatusTabs .programme-status-pill')
            .removeClass('active').attr('aria-pressed', 'false').removeAttr('aria-current');
        $('#approvalStatusTabs .programme-status-pill[data-status="1"]')
            .addClass('active').attr('aria-pressed', 'true').attr('aria-current', 'true');
        currentStatus = '1';
        setCourseStatusTab('active');
        table.ajax.reload();
    });

    /* ── Download: export current tab + filters/search to PDF/Excel ── */
    function leaveApprovalExportUrl(format) {
        const params = $.param({
            format: format,
            status: currentStatus,
            course_status: currentCourseStatus,
            course_filter: $('#courseFilter').val() || '',
            leave_type_filter: $('#leaveTypeFilter').val() || '',
            from_date: $period.data('from') || '',
            to_date: $period.data('to') || '',
        });
        return exportUrl + '?' + params;
    }

    $('#leaveApprovalExportPdf').on('click', function () {
        window.location.href = leaveApprovalExportUrl('pdf');
    });

    $('#leaveApprovalExportExcel').on('click', function () {
        window.location.href = leaveApprovalExportUrl('excel');
    });

    /* ── Approve ── */
    $(document).on('click', '.faculty-leave-approve', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Approve leave?',
            text: 'This leave application will be approved.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            confirmButtonText: 'Yes, approve',
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.post("{{ route('faculty.leave-approval.approve', ':id') }}".replace(':id', id), {
                _token: '{{ csrf_token() }}'
            }).done(function (res) {
                toastr.success(res.message);
                table.ajax.reload(null, false);
            }).fail(function (xhr) {
                toastr.error(xhr.responseJSON?.message || 'Approval failed.');
            });
        });
    });

    /* ── Reject ── */
    $(document).on('click', '.faculty-leave-reject', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Reject leave?',
            input: 'textarea',
            inputLabel: 'Remarks (optional)',
            inputPlaceholder: 'Reason for rejection...',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Reject',
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.post("{{ route('faculty.leave-approval.reject', ':id') }}".replace(':id', id), {
                _token: '{{ csrf_token() }}',
                rejection_remarks: result.value || ''
            }).done(function (res) {
                toastr.success(res.message);
                table.ajax.reload(null, false);
            }).fail(function (xhr) {
                toastr.error(xhr.responseJSON?.message || 'Rejection failed.');
            });
        });
    });

    /* ---------------- Column show / hide (DataTables API) ---------------- */
    // Hidden columns are stored by index, so inserting a column would shift a
    // returning user's saved set onto the wrong columns. Bumped with the Course
    // Name / Time From / Time To columns; bump again whenever the order changes.
    const leaveColStorageKey = 'leaveApprovalGrid:hiddenColumns:v3';

    function leaveGetHiddenCols() {
        try {
            const raw = localStorage.getItem(leaveColStorageKey);
            const arr = raw ? JSON.parse(raw) : [];
            return Array.isArray(arr) ? arr : [];
        } catch (e) {
            return [];
        }
    }

    function leavePersistHiddenCols(arr) {
        try { localStorage.setItem(leaveColStorageKey, JSON.stringify(arr)); } catch (e) {}
    }

    function setupLeaveColumns(dt) {
        if (!dt) {
            return;
        }
        const hidden = leaveGetHiddenCols();

        dt.columns().every(function () {
            const idx = this.index();
            this.visible(hidden.indexOf(idx) === -1, false);
        });
        dt.columns.adjust();

        const $grid = $('#leaveColumnToggleGrid');
        if (!$grid.length) {
            return;
        }
        $grid.empty();

        dt.columns().every(function () {
            const idx = this.index();
            const title = $(this.header()).text().replace(/\s+/g, ' ').trim();
            if (!title) {
                return;
            }

            const inputId = 'leavecolvis_' + idx;
            const $cell = $('<div class="col-12 col-sm-6 col-md-4"></div>');
            const $label = $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-0 w-100"></label>')
                .attr('for', inputId);
            const $cb = $('<input type="checkbox" class="form-check-input m-0">')
                .attr('id', inputId)
                .prop('checked', hidden.indexOf(idx) === -1);

            $cb.on('change', function () {
                const h = leaveGetHiddenCols();
                const pos = h.indexOf(idx);
                if (this.checked) {
                    if (pos !== -1) h.splice(pos, 1);
                } else {
                    if (pos === -1) h.push(idx);
                }
                leavePersistHiddenCols(h);
                dt.column(idx).visible(this.checked, false);
                dt.columns.adjust();
            });

            $label.append($cb).append($('<span></span>').text(title));
            $cell.append($label);
            $grid.append($cell);
        });
    }

    table.on('init.dt', function () {
        setupLeaveColumns(table);
    });
    setTimeout(function () {
        if ($('#leaveColumnToggleGrid').children().length === 0) {
            setupLeaveColumns(table);
        }
    }, 400);
});
</script>
@endpush
