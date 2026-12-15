@extends('admin.layouts.master')

@section('title', 'Activity Selections')

@push('styles')
<style>
    .ecm-stat { border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .75rem; background: var(--bs-body-bg, #fff); height: 100%; }
    .ecm-stat .ecm-stat-value { font-size: 1.75rem; font-weight: 700; line-height: 1.1; }
    .ecm-stat .ecm-stat-label { font-size: .8125rem; color: var(--bs-secondary-color, #6c757d); }
    .ecm-stat .ecm-stat-icon { width: 2.5rem; height: 2.5rem; border-radius: .6rem; display: inline-flex; align-items: center; justify-content: center; font-size: 1.2rem; flex: 0 0 auto; }
    .ecm-activity { border: 1px solid var(--bs-border-color, #dee2e6); border-left: 4px solid var(--bs-primary, #004a93); border-radius: .5rem; padding: .6rem .85rem; background: var(--bs-body-bg, #fff); height: 100%; }
    .ecm-activity.is-empty { border-left-color: var(--bs-border-color, #dee2e6); }
    .ecm-activity .ecm-activity-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ecm-activity .ecm-activity-count { font-size: 1.25rem; font-weight: 700; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Activity Selections" :showBack="false">
        <button type="button" id="ecmAssignBtn"
                class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold shadow-sm">
            <i class="bi bi-person-plus" aria-hidden="true"></i>
            <span>Assign Activities</span>
        </button>
    </x-breadcrum>

    <x-session_message />
    <div id="ecmAlert" role="status"></div>

    {{-- Filters: the grid, the cards and the downloads all follow them. --}}
    <div class="card rounded-3 mb-3">
        <div class="card-body p-3">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="ecmFilterGroupType" class="form-label fw-semibold small mb-1">Group Type</label>
                    <select id="ecmFilterGroupType" class="form-select js-ecm-filter">
                        <option value="">All group types</option>
                        @foreach ($groupTypes as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="ecmFilterCourse" class="form-label fw-semibold small mb-1">Course</label>
                    <select id="ecmFilterCourse" class="form-select js-ecm-filter">
                        <option value="">All courses</option>
                        @foreach ($courses as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="ecmFilterLink" class="form-label fw-semibold small mb-1">Choice Link</label>
                    <select id="ecmFilterLink" class="form-select js-ecm-filter">
                        <option value="">All choice links</option>
                        @foreach ($choiceLinks as $link)
                            <option value="{{ $link->id }}" data-group-type="{{ $link->group_type_pk }}" data-course="{{ $link->course_pk }}">
                                {{ $link->label }}{{ (int) $link->status === 1 ? '' : ' (Inactive)' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary" id="ecmFilterReset">
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reset
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Cards: students who chose each activity, chosen and pending, under the filters. --}}
    <div class="row g-3 mb-3" id="ecmStats" aria-live="polite">
        <div class="col-sm-4">
            <div class="ecm-stat p-3 d-flex align-items-center gap-3">
                <span class="ecm-stat-icon bg-primary-subtle text-primary"><i class="bi bi-people" aria-hidden="true"></i></span>
                <div>
                    <div class="ecm-stat-value" data-stat="eligible">–</div>
                    <div class="ecm-stat-label">Eligible OTs</div>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="ecm-stat p-3 d-flex align-items-center gap-3">
                <span class="ecm-stat-icon bg-success-subtle text-success"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
                <div>
                    <div class="ecm-stat-value text-success" data-stat="chosen">–</div>
                    <div class="ecm-stat-label">Activity Chosen</div>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="ecm-stat p-3 d-flex align-items-center gap-3">
                <span class="ecm-stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
                <div class="flex-grow-1">
                    <div class="ecm-stat-value text-warning-emphasis" data-stat="pending">–</div>
                    <div class="ecm-stat-label">Pending (not chosen yet)</div>
                </div>
                {{-- The pending students themselves, under the same filters. --}}
                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-outline-warning dropdown-toggle d-inline-flex align-items-center gap-1"
                            id="ecmPendingDownloadBtn" data-bs-toggle="dropdown" aria-expanded="false"
                            title="Download the OTs who have not chosen yet">
                        <i class="bi bi-download" aria-hidden="true"></i>
                        <span>Download</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="ecmPendingDownloadBtn">
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-pending-export"
                               href="{{ route('ecm.selection.export-pending', 'csv') }}">
                                <i class="bi bi-filetype-csv text-success" aria-hidden="true"></i><span>Download CSV</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-pending-export"
                               href="{{ route('ecm.selection.export-pending', 'excel') }}">
                                <i class="bi bi-file-earmark-spreadsheet text-success" aria-hidden="true"></i><span>Download Excel</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-pending-export"
                               href="{{ route('ecm.selection.export-pending', 'pdf') }}">
                                <i class="bi bi-filetype-pdf text-danger" aria-hidden="true"></i><span>Download PDF</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-pending-export"
                               href="{{ route('ecm.selection.export-pending', 'print') }}" target="_blank" rel="noopener">
                                <i class="bi bi-printer text-primary" aria-hidden="true"></i><span>Print</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="ecm-stat p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fw-semibold">OTs per Activity</span>
                    <span class="small text-muted">An OT is counted once per course.</span>
                </div>
                <div class="row g-2" id="ecmActivityStats">
                    <div class="col-12 text-muted small">Loading…</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="dropdown">
                        <button type="button" class="btn programme-dt-btn-columns dropdown-toggle border-0 text-primary"
                                id="ecmDownloadBtn" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-download" aria-hidden="true"></i>
                            <span>Download</span>
                        </button>
                        <ul class="dropdown-menu shadow-sm border-0 rounded-1 py-2" aria-labelledby="ecmDownloadBtn">
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-export"
                                   href="{{ route('ecm.selection.export', 'csv') }}">
                                    <i class="bi bi-filetype-csv text-success" aria-hidden="true"></i><span>Download CSV</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-export"
                                   href="{{ route('ecm.selection.export', 'excel') }}">
                                    <i class="bi bi-file-earmark-spreadsheet text-success" aria-hidden="true"></i><span>Download Excel</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 js-ecm-export"
                                   href="{{ route('ecm.selection.export', 'pdf') }}">
                                    <i class="bi bi-filetype-pdf text-danger" aria-hidden="true"></i><span>Download PDF</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                    <a class="btn programme-dt-btn-columns border-0 text-primary js-ecm-export"
                       href="{{ route('ecm.selection.export', 'print') }}" target="_blank" rel="noopener"
                       title="Print the filtered list">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                        <span>Print</span>
                    </a>
                </div>
                <div class="programme-dt-search" data-dt-search-for="ecm-selection-table"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="ecm-selection-table"></div>
            </div>
        </div>
    </div>
</div>

{{-- Change Activities popup: a dropdown (single) or checkboxes (multiple), as the student's choice link allows --}}
<div class="modal fade" id="ecmChangeModal" tabindex="-1" aria-labelledby="ecmChangeTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="ecmChangeForm" class="modal-content rounded-3 border-0 shadow" novalidate>
            @csrf
            @method('PUT')

            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="ecmChangeTitle">Change Activities</h5>
                    <p class="text-muted small mb-0" id="ecmChangeStudent"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="form-label fw-semibold mb-0" id="ecmChangeLabel">
                        Activity <span class="text-danger" aria-hidden="true">*</span>
                    </span>
                    <span class="badge bg-light text-dark border" id="ecmChangeMode"></span>
                </div>
                <div id="ecmChangeOptions" aria-labelledby="ecmChangeLabel">
                    <p class="text-muted mb-0">Loading…</p>
                </div>
                <div class="invalid-feedback d-block" data-error-for="ecm_master_ids"></div>
                <div class="form-text" id="ecmChangeHelp">Seat limits do not apply here: you can assign an activity even when it is full.</div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" id="ecmChangeSubmit">Save</button>
            </div>
        </form>
    </div>
</div>

{{-- Logs: who chose, assigned or changed this row's activities, and when --}}
<div class="modal fade" id="ecmLogsModal" tabindex="-1" aria-labelledby="ecmLogsTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content rounded-3 border-0 shadow">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="ecmLogsTitle">Activity Logs</h5>
                    <p class="text-muted small mb-0" id="ecmLogsStudent"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="ecmLogsBody">
                <p class="text-muted mb-0">Loading…</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Assign Activities: choice link → course → a student with nothing through that link yet → activities --}}
<div class="modal fade" id="ecmAssignModal" tabindex="-1" aria-labelledby="ecmAssignTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form id="ecmAssignForm" class="modal-content rounded-3 border-0 shadow" novalidate>
            @csrf

            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="ecmAssignTitle">Assign Activities</h5>
                    <p class="text-muted small mb-0">For an OT who has not chosen through the link. Seat limits do not apply here.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="ecmAssignLink" class="form-label fw-semibold">
                            Choice Link <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="choice_link" id="ecmAssignLink" class="form-select" required>
                            <option value="">Select choice link</option>
                            @foreach ($choiceLinks as $link)
                                <option value="{{ $link->id }}" data-course="{{ $link->course_pk }}" data-course-name="{{ $link->course_name }}">
                                    {{ $link->label }}{{ (int) $link->status === 1 ? '' : ' (Inactive)' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error-for="choice_link"></div>
                    </div>
                    <div class="col-md-6">
                        <label for="ecmAssignCourse" class="form-label fw-semibold">
                            Course <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="course" id="ecmAssignCourse" class="form-select" required disabled>
                            <option value="">Select course</option>
                            @foreach ($courses as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <div class="form-text" id="ecmAssignCourseHelp"></div>
                        <div class="invalid-feedback" data-error-for="course"></div>
                    </div>
                    <div class="col-12">
                        <label for="ecmAssignStudent" class="form-label fw-semibold">
                            OT <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input type="search" class="form-control form-control-sm mb-2" id="ecmAssignStudentSearch"
                               placeholder="Search by name or OT code" aria-label="Search OTs" disabled>
                        <select name="student" id="ecmAssignStudent" class="form-select" required disabled>
                            <option value="">Select the choice link and course first</option>
                        </select>
                        <div class="form-text">Only active OTs of the course with no activity through this link are listed.</div>
                        <div class="invalid-feedback" data-error-for="student"></div>
                    </div>
                    <div class="col-12">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="form-label fw-semibold mb-0" id="ecmAssignActivitiesLabel">
                                Activity <span class="text-danger" aria-hidden="true">*</span>
                            </span>
                            <span class="badge bg-light text-dark border" id="ecmAssignMode"></span>
                        </div>
                        <div id="ecmAssignOptions" aria-labelledby="ecmAssignActivitiesLabel">
                            <p class="text-muted small mb-0">Select an OT to see the activities.</p>
                        </div>
                        <div class="invalid-feedback d-block" data-error-for="ecm_master_ids"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" id="ecmAssignSubmit" disabled>Assign</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
<script>
    $(function () {
        const $modal = $('#ecmChangeModal');
        const modal = bootstrap.Modal.getOrCreateInstance($modal[0]);
        const $form = $('#ecmChangeForm');
        const $options = $('#ecmChangeOptions');
        const $mode = $('#ecmChangeMode');
        const $label = $('#ecmChangeLabel');
        const $help = $('#ecmChangeHelp');
        const $submit = $('#ecmChangeSubmit');
        const $error = $form.find('[data-error-for="ecm_master_ids"]');
        let optionsRequest = 0;

        /* ---- Filters, cards and downloads ---------------------------------- */
        const summaryUrl = @json(route('ecm.selection.summary'));
        const $groupType = $('#ecmFilterGroupType');
        const $course = $('#ecmFilterCourse');
        const $link = $('#ecmFilterLink');
        const table = () => $('#ecm-selection-table').DataTable();
        let summaryRequest = 0;

        function filterParams() {
            const params = {};
            if ($groupType.val()) params.group_type = $groupType.val();
            if ($course.val()) params.course = $course.val();
            if ($link.val()) params.choice_link = $link.val();
            return params;
        }

        // A choice link belongs to one group type (and maybe one course): offer only
        // the links that fit the other two filters.
        function syncLinkOptions() {
            const type = $groupType.val();
            const course = $course.val();
            $link.find('option[value!=""]').each(function () {
                const $o = $(this);
                const fits = (!type || String($o.data('groupType')) === type)
                    && (!course || !$o.attr('data-course') || $o.attr('data-course') === course);
                $o.prop('hidden', !fits).prop('disabled', !fits);
            });
            if ($link.find('option:selected').prop('disabled')) {
                $link.val('');
            }
        }

        function syncExportLinks() {
            // The pending download follows the filters only (the grid search is about chosen rows).
            const filters = new URLSearchParams(filterParams()).toString();
            $('.js-ecm-pending-export').each(function () {
                const url = new URL(this.href, window.location.origin);
                url.search = filters;
                this.href = url.toString();
            });

            const params = filterParams();
            let search = '';
            try { search = $.trim(table().search() || ''); } catch (e) {}
            if (search) params.q = search;
            $('.js-ecm-export').each(function () {
                const url = new URL(this.href, window.location.origin);
                url.search = new URLSearchParams(params).toString();
                this.href = url.toString();
            });
        }

        function renderSummary(data) {
            const fmt = n => Number(n || 0).toLocaleString('en-IN');
            $('[data-stat="eligible"]').text(fmt(data.eligible));
            $('[data-stat="chosen"]').text(fmt(data.chosen));
            $('[data-stat="pending"]').text(fmt(data.pending));

            const $list = $('#ecmActivityStats').empty();
            if (!(data.activities || []).length) {
                $list.append('<div class="col-12 text-muted small">No activities for these filters.</div>');
                return;
            }
            data.activities.forEach(a => {
                const $card = $('<div class="ecm-activity d-flex align-items-center justify-content-between gap-2">')
                    .toggleClass('is-empty', !a.students)
                    .append($('<span class="ecm-activity-name">').text(a.name).attr('title', a.name))
                    .append($('<span class="ecm-activity-count">').text(fmt(a.students)));
                $('<div class="col-sm-6 col-md-4 col-xl-3">').append($card).appendTo($list);
            });
        }

        function loadSummary() {
            const requestId = ++summaryRequest;
            $('[data-stat]').text('…');
            $.getJSON(summaryUrl, filterParams())
                .done(data => { if (requestId === summaryRequest) renderSummary(data); })
                .fail(() => {
                    if (requestId !== summaryRequest) return;
                    $('[data-stat]').text('–');
                    $('#ecmActivityStats').html('<div class="col-12 text-danger small">Unable to load the counts.</div>');
                });
        }

        function applyFilters() {
            syncLinkOptions();
            syncExportLinks();
            loadSummary();
            table().ajax.reload();
        }

        $('.js-ecm-filter').on('change', applyFilters);
        $('#ecmFilterReset').on('click', function () {
            $('.js-ecm-filter').val('');
            applyFilters();
        });
        // The grid's search box goes into the exports too.
        $('#ecm-selection-table').on('search.dt', syncExportLinks);

        syncLinkOptions();
        syncExportLinks();
        loadSummary();

        function showAlert(message, type) {
            const $alert = $('<div class="alert alert-dismissible fade show" role="alert">')
                .addClass('alert-' + type).text(message)
                .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
            $('#ecmAlert').empty().append($alert);
        }

        function clearErrors() {
            $options.find('.is-invalid').removeClass('is-invalid');
            $error.text('');
        }

        // The admin is not bound by limits: every option comes back available; the label
        // still shows seats left (or Full) for information.
        function renderOptions(data) {
            const current = (data.current || []).map(String);
            const multiple = data.mode === 'multiple';
            const opts = data.options || [];

            $mode.text(multiple ? 'Multiple' : 'Single');
            $label.html((multiple ? 'Activities' : 'Activity') + ' <span class="text-danger" aria-hidden="true">*</span>');
            $help.text(multiple
                ? 'Tick one or more activities. Seat limits do not apply here: you can assign an activity even when it is full.'
                : 'Choose one activity. Seat limits do not apply here: you can assign an activity even when it is full.');

            if (!opts.length) {
                $options.html('<div class="alert alert-info mb-0">No active activity for this OT\'s group type.</div>');
                return false;
            }

            if (multiple) {
                const $list = $('<div class="list-group">');
                opts.forEach(o => {
                    const $input = $('<input type="checkbox" class="form-check-input m-0" name="ecm_master_ids[]">')
                        .val(o.id)
                        .prop('checked', current.includes(String(o.id)))
                        .prop('disabled', !o.available);
                    $('<label class="list-group-item d-flex align-items-center gap-2">')
                        .toggleClass('text-body-secondary', !o.available)
                        .append($input, $('<span>').text(o.label))
                        .appendTo($list);
                });
                $options.empty().append($list);
            } else {
                const $select = $('<select name="ecm_master_ids[]" class="form-select" required>')
                    .append('<option value="">Select Activity</option>');
                opts.forEach(o => {
                    $('<option>').val(o.id).text(o.label)
                        .prop('disabled', !o.available)
                        .prop('selected', current.includes(String(o.id)))
                        .appendTo($select);
                });
                $options.empty().append($select);
            }
            return true;
        }

        $(document).on('click', '.js-ecm-change', function () {
            const $btn = $(this);
            const requestId = ++optionsRequest;

            clearErrors();
            $form.attr('action', $btn.data('update-url'));
            $('#ecmChangeStudent').text([$btn.data('student'), $btn.data('course')].filter(Boolean).join(' · '));
            $mode.text('');
            $options.html('<p class="text-muted mb-0">Loading…</p>');
            $submit.prop('disabled', true);
            modal.show();

            $.getJSON($btn.data('options-url'))
                .done(data => {
                    if (requestId !== optionsRequest) return;
                    $submit.prop('disabled', !renderOptions(data));
                })
                .fail(() => {
                    if (requestId === optionsRequest) {
                        $options.html('<div class="alert alert-danger mb-0">Unable to load activities. Please try again.</div>');
                    }
                });
        });

        $form.on('submit', function (e) {
            e.preventDefault();
            clearErrors();

            if (!$options.find('[name="ecm_master_ids[]"]').filter(function () {
                return this.type === 'checkbox' ? this.checked : this.value !== '';
            }).length) {
                $error.text('Please select an activity.');
                return;
            }

            $submit.prop('disabled', true);

            $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), headers: { Accept: 'application/json' } })
                .done(response => {
                    modal.hide();
                    showAlert(response.message, 'success');
                    table().ajax.reload(null, false);
                    loadSummary();
                })
                .fail(xhr => {
                    const errors = xhr.responseJSON?.errors || {};
                    const message = errors.ecm_master_ids?.[0]
                        || Object.keys(errors).filter(k => k.startsWith('ecm_master_ids')).map(k => errors[k][0])[0];
                    if (xhr.status === 422 && message) {
                        $options.find('select').addClass('is-invalid');
                        $error.text(message);
                        return;
                    }
                    modal.hide();
                    showAlert('Something went wrong. Please try again.', 'danger');
                })
                .always(() => $submit.prop('disabled', false));
        });

        /* ---- Logs ----------------------------------------------------------- */
        const logsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('ecmLogsModal'));
        const $logsBody = $('#ecmLogsBody');
        let logsRequest = 0;

        $(document).on('click', '.js-ecm-logs', function () {
            const $btn = $(this);
            const requestId = ++logsRequest;
            $('#ecmLogsStudent').text([$btn.data('student'), $btn.data('course')].filter(Boolean).join(' · '));
            $logsBody.html('<p class="text-muted mb-0">Loading…</p>');
            logsModal.show();

            $.getJSON($btn.data('logs-url'))
                .done(data => {
                    if (requestId !== logsRequest) return;
                    const logs = data.logs || [];
                    if (!logs.length) {
                        $logsBody.html('<div class="alert alert-info mb-0">No log yet. Changes are logged from now on; earlier choices have no entry.</div>');
                        return;
                    }
                    const $tbody = $('<tbody>');
                    logs.forEach(l => {
                        $('<tr>')
                            .append($('<td class="text-nowrap small">').text(l.at))
                            .append($('<td>').append($('<span class="badge border">')
                                .addClass(l.is_admin ? 'bg-primary-subtle text-primary-emphasis' : 'bg-success-subtle text-success-emphasis')
                                .text(l.action)))
                            .append($('<td>').text(l.by))
                            .append($('<td class="small">')
                                .append(l.before ? $('<div class="text-muted text-decoration-line-through">').text(l.before) : '')
                                .append($('<div class="fw-semibold">').text(l.after || '—')))
                            .appendTo($tbody);
                    });
                    $logsBody.empty().append(
                        $('<div class="table-responsive">').append(
                            $('<table class="table table-sm align-middle mb-0">')
                                .append('<thead><tr><th>Date &amp; Time</th><th>Action</th><th>Done By</th><th>Activities</th></tr></thead>')
                                .append($tbody)));
                })
                .fail(() => {
                    if (requestId === logsRequest) {
                        $logsBody.html('<div class="alert alert-danger mb-0">Unable to load the logs. Please try again.</div>');
                    }
                });
        });

        /* ---- Assign Activities -------------------------------------------- */
        const assignModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('ecmAssignModal'));
        const $aForm = $('#ecmAssignForm');
        const $aLink = $('#ecmAssignLink');
        const $aCourse = $('#ecmAssignCourse');
        const $aStudent = $('#ecmAssignStudent');
        const $aSearch = $('#ecmAssignStudentSearch');
        const $aOptions = $('#ecmAssignOptions');
        const $aMode = $('#ecmAssignMode');
        const $aSubmit = $('#ecmAssignSubmit');
        const assignUrls = {
            students: @json(route('ecm.selection.assign.students')),
            options: @json(route('ecm.selection.assign.options')),
            save: @json(route('ecm.selection.assign')),
        };
        let assignStudents = [];
        let assignRequest = 0;

        function aClearErrors() {
            $aForm.find('.is-invalid').removeClass('is-invalid');
            $aForm.find('[data-error-for]').text('');
        }

        function aResetActivities(message) {
            $aMode.text('');
            $aOptions.html($('<p class="text-muted small mb-0">').text(message || 'Select an OT to see the activities.'));
            $aSubmit.prop('disabled', true);
        }

        function aResetStudents(message) {
            assignStudents = [];
            $aSearch.val('').prop('disabled', true);
            $aStudent.prop('disabled', true).empty().append($('<option value="">').text(message));
            aResetActivities();
        }

        function aRenderStudents() {
            const term = $.trim($aSearch.val()).toLowerCase();
            const shown = assignStudents.filter(s => !term || s.label.toLowerCase().includes(term));
            $aStudent.empty().append($('<option value="">').text(
                assignStudents.length ? 'Select OT (' + shown.length + ' of ' + assignStudents.length + ')' : 'Every OT here has activities through this link'));
            shown.forEach(s => $('<option>').val(s.id).text(s.label).appendTo($aStudent));
            $aStudent.prop('disabled', !assignStudents.length);
            $aSearch.prop('disabled', !assignStudents.length);
        }

        function aLoadStudents() {
            const link = $aLink.val();
            const course = $aCourse.val();
            if (!link || !course) {
                aResetStudents('Select the choice link and course first');
                return;
            }
            const requestId = ++assignRequest;
            aResetStudents('Loading…');
            $.getJSON(assignUrls.students, { choice_link: link, course: course })
                .done(data => {
                    if (requestId !== assignRequest) return;
                    assignStudents = data.students || [];
                    aRenderStudents();
                })
                .fail(xhr => {
                    if (requestId !== assignRequest) return;
                    aResetStudents(xhr.responseJSON?.message || 'Unable to load OTs. Please try again.');
                });
        }

        function aRenderOptions(data) {
            const multiple = data.mode === 'multiple';
            $aMode.text((multiple ? 'Multiple' : 'Single') + (data.group_name ? ' · ' + data.group_name : ''));
            $('#ecmAssignActivitiesLabel').html((multiple ? 'Activities' : 'Activity') + ' <span class="text-danger" aria-hidden="true">*</span>');
            const opts = data.options || [];
            if (!opts.length) {
                aResetActivities('No active activity for this group type.');
                return;
            }
            if (multiple) {
                const $list = $('<div class="list-group">');
                opts.forEach(o => {
                    $('<label class="list-group-item d-flex align-items-center gap-2">')
                        .append($('<input type="checkbox" class="form-check-input m-0" name="ecm_master_ids[]">').val(o.id))
                        .append($('<span>').text(o.label))
                        .appendTo($list);
                });
                $aOptions.empty().append($list);
            } else {
                const $select = $('<select name="ecm_master_ids[]" class="form-select" required>')
                    .append('<option value="">Select Activity</option>');
                opts.forEach(o => $('<option>').val(o.id).text(o.label).appendTo($select));
                $aOptions.empty().append($select);
            }
            $aSubmit.prop('disabled', false);
        }

        $('#ecmAssignBtn').on('click', function () {
            aClearErrors();
            $aForm[0].reset();
            // Pre-fill from the page filters when they are set.
            $aLink.val($('#ecmFilterLink').val() || '').trigger('change');
            if (!$aCourse.prop('disabled') && $('#ecmFilterCourse').val()) {
                $aCourse.val($('#ecmFilterCourse').val()).trigger('change');
            }
            assignModal.show();
        });

        // A link set to one course fixes the course; otherwise any of the module's courses.
        $aLink.on('change', function () {
            const $opt = $aLink.find('option:selected');
            const fixed = $opt.attr('data-course');
            $aCourse.find('option.js-link-course').remove();
            if (!$aLink.val()) {
                $aCourse.val('').prop('disabled', true);
                $('#ecmAssignCourseHelp').text('');
            } else if (fixed) {
                if (!$aCourse.find('option[value="' + fixed + '"]').length) {
                    $('<option class="js-link-course">').val(fixed).text($opt.attr('data-course-name') || ('Course #' + fixed)).appendTo($aCourse);
                }
                $aCourse.val(fixed).prop('disabled', true);
                $('#ecmAssignCourseHelp').text('This link is for this course only.');
            } else {
                $aCourse.prop('disabled', false);
                $('#ecmAssignCourseHelp').text('');
            }
            aLoadStudents();
        });

        $aCourse.on('change', aLoadStudents);
        $aSearch.on('input', aRenderStudents);

        $aStudent.on('change', function () {
            const student = $aStudent.val();
            if (!student) {
                aResetActivities();
                return;
            }
            const requestId = ++assignRequest;
            aResetActivities('Loading…');
            $.getJSON(assignUrls.options, { choice_link: $aLink.val(), course: $aCourse.val(), student: student })
                .done(data => { if (requestId === assignRequest) aRenderOptions(data); })
                .fail(xhr => { if (requestId === assignRequest) aResetActivities(xhr.responseJSON?.message || 'Unable to load activities. Please try again.'); });
        });

        $aForm.on('submit', function (e) {
            e.preventDefault();
            aClearErrors();

            if (!$aOptions.find('[name="ecm_master_ids[]"]').filter(function () {
                return this.type === 'checkbox' ? this.checked : this.value !== '';
            }).length) {
                $aForm.find('[data-error-for="ecm_master_ids"]').text('Please select an activity.');
                return;
            }

            // The course select may be disabled (fixed by the link): send it anyway.
            const data = $aForm.serializeArray().filter(f => f.name !== 'course');
            data.push({ name: 'course', value: $aCourse.val() });

            $aSubmit.prop('disabled', true);
            $.ajax({ url: assignUrls.save, type: 'POST', data: $.param(data), headers: { Accept: 'application/json' } })
                .done(response => {
                    assignModal.hide();
                    showAlert(response.message, 'success');
                    table().ajax.reload(null, false);
                    loadSummary();
                })
                .fail(xhr => {
                    const errors = xhr.responseJSON?.errors || {};
                    if (xhr.status === 422 && Object.keys(errors).length) {
                        $.each(errors, function (field, messages) {
                            const key = field.startsWith('ecm_master_ids') ? 'ecm_master_ids' : field;
                            $aForm.find('[name="' + key + '"]').addClass('is-invalid');
                            $aForm.find('[data-error-for="' + key + '"]').text(messages[0]);
                        });
                        return;
                    }
                    assignModal.hide();
                    showAlert(xhr.responseJSON?.message || 'Something went wrong. Please try again.', 'danger');
                })
                .always(() => $aSubmit.prop('disabled', false));
        });
    });
</script>
@endpush
