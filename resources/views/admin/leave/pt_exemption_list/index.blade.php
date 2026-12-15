@extends('admin.layouts.master')

@section('title', 'PT Exemption List')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/daterangepicker/daterangepicker.css') }}" />
@endpush

@section('setup_content')

@include('admin.leave.partials.styles')

<div class="container-fluid leave-module pt-exemption-list">
    <x-breadcrum title="PT Exemption List" :showBack="false" />
    <x-session_message />

    <div class="d-flex flex-wrap align-items-center justify-content-end gap-3 mb-3">
        <div class="dropdown">
            <button type="button" id="ptlDownload" class="btn fl-download-btn dropdown-toggle"
                data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Download</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="ptlDownload">
                <li><button type="button" class="dropdown-item ptl-export-option" data-format="excel">
                    <i class="bi bi-file-earmark-excel me-2" aria-hidden="true"></i>Excel (.xlsx)
                </button></li>
                <li><button type="button" class="dropdown-item ptl-export-option" data-format="pdf">
                    <i class="bi bi-file-earmark-pdf me-2" aria-hidden="true"></i>PDF
                </button></li>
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
                    <select id="statusFilter" class="form-select fl-filter-select" aria-label="Filter by status">
                        <option value="">Status</option>
                        <option value="{{ \App\Models\LeaveApplication::STATUS_APPROVED }}">Approved</option>
                        <option value="{{ \App\Models\LeaveApplication::STATUS_PENDING }}">Pending</option>
                        <option value="{{ \App\Models\LeaveApplication::STATUS_REJECTED }}">Rejected</option>
                    </select>
                    <div class="fl-daterange-wrap">
                        <i class="bi bi-calendar3 fl-daterange-icon" aria-hidden="true"></i>
                        <input type="text" id="timePeriodFilter"
                            class="form-control fl-filter-select fl-daterange-input"
                            placeholder="Time Period" autocomplete="off" readonly
                            aria-label="Filter by exemption start-date range">
                    </div>
                    <button type="button" class="btn programme-dt-btn-reset" id="resetFilters">Reset Filters</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <div id="ptlDtSearch" class="programme-dt-search" data-dt-search-for="pt-exemption-list-table"></div>
                </div>
            </div>

            <p class="small text-secondary d-lg-none mb-2" role="note">
                Scroll inside the table area to see all rows and columns.
            </p>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-nowrap w-100 programme-dt-table"
                        id="pt-exemption-list-table">
                        <thead>
                            <tr>
                                <th>S. No.</th>
                                <th>Course Name</th>
                                <th>OT Code</th>
                                <th>OT Name</th>
                                <th>Nature of Exemption</th>
                                <th>Date From</th>
                                <th>Date To</th>
                                <th>Total Days</th>
                                <th>Reason</th>
                                <th>Applied By</th>
                                <th>Applied On</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <div id="ptlDtFooter"
                    class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                    data-dt-footer-for="pt-exemption-list-table"></div>
            </div>

        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('admin_assets/js/extra-libs/moment/moment.min.js') }}"></script>
<script src="{{ asset('admin_assets/libs/daterangepicker/daterangepicker.js') }}"></script>
<script>
$(function () {
    const exportUrl = "{{ route('admin.pt-exemption-list.export') }}";
    const $period = $('#timePeriodFilter');

    const table = $('#pt-exemption-list-table').DataTable({
        processing: true,
        serverSide: true,
        searching: true,
        ordering: false,
        ajax: {
            url: "{{ route('admin.pt-exemption-list.index') }}",
            data: function (d) {
                d.course_filter = $('#courseFilter').val();
                d.status_filter = $('#statusFilter').val();
                d.from_date = $period.data('from') || '';
                d.to_date = $period.data('to') || '';
            }
        },
        columns: [
            { data: 'DT_RowIndex', searchable: false },
            { data: 'course_name', name: 'course.course_name' },
            { data: 'ot_code', name: 'student.generated_OT_code' },
            { data: 'ot_name', name: 'student.display_name' },
            { data: 'nature_name', name: 'nature.nature_name' },
            { data: 'from_date_display', name: 'from_date' },
            { data: 'to_date_display', name: 'to_date' },
            { data: 'total_days_display', name: 'total_days' },
            { data: 'reason_text', name: 'reason' },
            { data: 'applied_by', searchable: false },
            { data: 'applied_on', searchable: false },
            { data: 'status_badge', searchable: false },
        ],
        language: {
            emptyTable: 'No PT exemption has been applied yet.',
        },
    });

    /* ── Time Period: date-range picker on the exemption start date ── */
    $period.daterangepicker({
        autoUpdateInput: false,
        opens: 'left',
        locale: { format: 'DD-MM-YYYY', cancelLabel: 'Clear', applyLabel: 'Apply' },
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
        $(this).val('').data('from', '').data('to', '');
        table.ajax.reload();
    });

    $('#courseFilter, #statusFilter').on('change', function () { table.ajax.reload(); });

    $('#resetFilters').on('click', function () {
        $('#courseFilter').val('');
        $('#statusFilter').val('');
        $period.val('').data('from', '').data('to', '');
        table.search('');
        table.ajax.reload();
    });

    /* ── Download: same filters as the grid, so list and file agree ── */
    $(document).on('click', '.ptl-export-option', function () {
        const params = $.param({
            course_filter: $('#courseFilter').val() || '',
            status_filter: $('#statusFilter').val() || '',
            from_date: $period.data('from') || '',
            to_date: $period.data('to') || '',
            search: { value: table.search() },
            format: $(this).data('format'),
        });
        window.location.href = exportUrl + '?' + params;
    });
});
</script>
@endpush
