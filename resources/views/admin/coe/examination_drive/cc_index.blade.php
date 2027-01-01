@extends('admin.layouts.master')

@section('title', 'Examination Drive Configuration')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet" href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
.coe-page .coe-act--reject { color:#e5141a; }
.ccdc-readonly-date { background:var(--ds-surface-2); }
.ccdc-info        { display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px 18px;
                    background:var(--ds-surface-2);border:1px solid var(--ds-line);border-radius:8px;padding:12px 14px; }
.ccdc-info dt     { font-size:11px;font-weight:700;text-transform:uppercase;color:var(--ds-ink-muted);margin:0; }
.ccdc-info dd     { font-size:13px;color:var(--ds-ink);margin:2px 0 0; }
.ccdc-sec-title   { font-size:13px;font-weight:700;color:var(--ds-ink);margin:16px 0 6px; }
.ccdc-mini        { width:100%;border-collapse:collapse;font-size:12px; }
.ccdc-mini th     { background:var(--ds-surface-2);font-weight:700;color:var(--ds-ink-muted);padding:6px 8px;border-bottom:1px solid var(--ds-line);white-space:nowrap; }
.ccdc-mini td     { padding:6px 8px;border-bottom:1px solid var(--ds-line);vertical-align:top; }
/* The CC's per-component slot: highlighted so it reads as the part to fill in. */
.ccdc-mini th.ccdc-slot-col { background:#dbe8ff;color:#1e3a8a; }
.ccdc-mini td.ccdc-slot-col { background:#f2f7ff;min-width:290px; }
/* Exam Drive Date Confirmation (Figma): Date, then Start time / End time side by side. */
.ccdc-slot-date   { display:flex;align-items:center;gap:8px; }
.ccdc-slot-date > span { font-size:12px;color:var(--ds-ink-muted);flex:none;width:30px; }
.ccdc-slot-times  { display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:6px; }
.ccdc-slot-times label { display:block;font-size:12px;color:var(--ds-ink-muted);margin:0 0 2px; }
.ccdc-slot-col input.form-control { font-size:13px;padding:5px 8px;height:auto;background:#fff; }
.ccdc-mini th.ccdc-check, .ccdc-mini td.ccdc-check { width:34px;text-align:center; }
.ccdc-mini .form-check-input { width:18px;height:18px;margin:0;cursor:pointer; }
.ccdc-approved    { display:inline-block;font-size:11px;font-weight:700;color:#067647;background:#ecfdf3;border:1px solid #abefc6;border-radius:999px;padding:1px 8px;white-space:nowrap; }
.ccdc-mini tr.is-approved td:not(.ccdc-slot-col) { color:var(--ds-ink-muted); }
</style>
@endpush

@section('setup_content')
@php $isArchived = $scope === 'archived'; @endphp
<div class="container-fluid coe-page">
    <x-breadcrum title="Examination Drive Configuration" :showBack="false"
                 :items="['Setup', 'COE', 'Examination Management', 'Examination Drive (CC)']">
    </x-breadcrum>

    <x-session_message />

    {{-- Scope tabs + Download/Print --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Scope">
            <a href="{{ route('admin.coe.cc-examination-drive.index') }}"
               class="coe-tab {{ $isArchived ? '' : 'is-active' }}"
               @unless($isArchived) aria-current="page" @endunless>Active</a>
            <a href="{{ route('admin.coe.cc-examination-drive.index', ['scope' => 'archived']) }}"
               class="coe-tab {{ $isArchived ? 'is-active' : '' }}"
               @if($isArchived) aria-current="page" @endif>Archived</a>
        </nav>
        <div class="d-flex gap-2 coe-secondary-actions">
            <button type="button" id="ccdcDownloadBtn" class="btn programme-dt-btn-columns">
                <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
            </button>
            <button type="button" id="ccdcPrintBtn" class="btn programme-dt-btn-columns">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">

            {{-- Toolbar --}}
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select id="ccdcFilterCourse" class="form-select" aria-label="Course Name">
                            <option value="">Course Name</option>
                            @foreach ($courses as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="ccdcFilterTerm" class="form-select" aria-label="Term">
                            <option value="">Term</option>
                            @foreach ($terms as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="ccdcFilterPhase" class="form-select" aria-label="Phase">
                            <option value="">Phase</option>
                            @foreach ($phases as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="ccdcFilterType" class="form-select" aria-label="Examination Type">
                            <option value="">Examination Type</option>
                            @foreach ($examTypes as $et)<option value="{{ $et }}">{{ $et }}</option>@endforeach
                        </select>
                    </div>
                    <button type="button" id="ccdcResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#ccdcColumnVisibilityModal">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="ccdcDtSearch" class="programme-dt-search d-none" data-dt-search-for="ccdcTable"></div>
                    <button type="button" id="ccdcSearchToggle" class="coe-search-toggle"
                            aria-controls="ccdcDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive coe-table-scroll">
                    <table id="ccdcTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>S. NO.</th>
                                <th>DRIVE NAME</th>
                                <th>EXAMINATION TYPE</th>
                                <th>TERM</th>
                                <th>COURSE</th>
                                <th>ACADEMIC SESSION</th>
                                <th>FACULTY</th>
                                <th class="coe-col-center">SUB-COORDINATES</th>
                                <th class="coe-col-center">COMPONENTS</th>
                                <th>START DATE</th>
                                <th>END DATE</th>
                                <th class="coe-col-center">STATUS</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            {{-- Rows loaded via Yajra server-side AJAX --}}
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="ccdcTable"></div>
            </div>
        </div>
    </div>
</div>

{{-- Column Visibility --}}
<div class="modal fade" id="ccdcColumnVisibilityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0"><hr class="mt-0">
                <div class="row g-3" id="ccdcColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
{{-- ── Approve: Exam Drive Date Confirmation ─────────────────────────────── --}}
<div class="modal fade" id="ccdcApproveModal" tabindex="-1" aria-labelledby="ccdcApproveLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content coe-modal border-0 shadow">
            <form id="ccdcApproveForm" novalidate class="d-flex flex-column" style="min-height:0">
                <div class="modal-header coe-modal-header coe-modal-header--rule">
                    <h5 class="modal-title" id="ccdcApproveLabel">Exam Drive Date Confirmation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body coe-modal-body">
                    {{-- Drive details, Subject -> Faculty and components (ccDetails), filled on open --}}
                    <div id="ccdcDetails" class="mb-3"><div class="text-muted small">Loading drive details…</div></div>
                    {{-- No separate drive dates: the CC sets each component's slot in the Components
                         table above, and the drive's dates are taken from them (ccApprove). --}}
                </div>
                <div class="modal-footer coe-modal-footer">
                    <button type="button" class="btn coe-btn coe-btn-cancel" id="ccdcCancelBtn" data-bs-dismiss="modal">Cancel</button>
                    {{-- Save Draft: keeps the slots entered, approves nothing; the submit approves the ticked components --}}
                    <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" id="ccdcDraftBtn">Save Draft</button>
                    <button type="submit" class="btn coe-btn coe-btn-primary" id="ccdcApproveSubmit">Save Draft and Approve selected</button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    var dt = CoeGrid.init({
        table: '#ccdcTable',
        title: 'Examination Drive Configuration',
        snoCol: 0,
        order: [[1, 'asc']],
        noSort: [0, 12],
        exclude: [12],
        serverSide: true,
        processing: true,
        ajax: { url: @json(route('admin.coe.cc-examination-drive.index')), data: function (d) { d.scope = @json($scope); } },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex' },
            { data: 'name', name: 'name' },
            { data: 'exam_type', name: 'exam_type' },
            { data: 'term', name: 'term' },
            { data: 'course', name: 'course' },
            { data: 'academic_session', name: 'academic_session' },
            { data: 'faculty', name: 'faculty' },
            { data: 'sub_coords', name: 'sub_coords' },
            { data: 'components', name: 'components' },
            { data: 'start_date', name: 'start_date' },
            { data: 'end_date', name: 'end_date' },
            { data: 'status', name: 'status' },
            { data: 'actions', name: 'actions' }
        ],
        filters: { '#ccdcFilterCourse': 4, '#ccdcFilterTerm': 3, '#ccdcFilterType': 2 },
        reset: '#ccdcResetFilters',
        download: '#ccdcDownloadBtn',
        print: '#ccdcPrintBtn',
        searchToggle: '#ccdcSearchToggle',
        searchSlot: '#ccdcDtSearch',
        colvisGrid: '#ccdcColumnToggleGrid',
        colvisKey: 'coeCcExamDrive:hiddenColumns:v1',
        empty: { title: 'No Drives', text: 'No examination drives of the courses you coordinate yet.' }
    });

    var CSRF = @json(csrf_token());
    var BASE = @json(url('admin/coe/cc-examination-drive'));
    var $table = $('#ccdcTable');
    var $modal = $('#ccdcApproveModal');
    var driveId = null;
    var courseRange = ['', ''];
    var rangeWhat = 'course dates';

    function fail(xhr, fallback) {
        var r = xhr.responseJSON || {};
        var msg = r.errors ? Object.values(r.errors)[0][0] : (r.message || fallback);
        Swal.fire({ icon: 'error', title: 'Error', text: msg });
    }

    function esc(v) { return $('<div>').text(v == null || v === '' ? '-' : v).html(); }
    var DETAILS_URL = @json(route('admin.coe.cc-examination-drive.details', ['id' => '__ID__']));

    /* Full drive details in the Approve window: info, Subject -> Faculty, components. */
    // Date + Start time + End time for one component (Figma), prefilled from ccDetails cc_start /
    // cc_end ("Y-m-d\TH:i") and the date bounded by the course (or re-exam) dates.
    function slotInputs(c) {
        var bound = function (attr, v) { return v ? ' ' + attr + '="' + v + '"' : ''; };
        var lim = bound('min', courseRange[0]) + bound('max', courseRange[1]);
        var start = c.cc_start || '', end = c.cc_end || '';
        return '<div class="ccdc-slot" data-id="' + c.id + '" data-name="' + esc(c.subject + ' – ' + c.component) + '">' +
            '<div class="ccdc-slot-date"><span>Date</span><input type="date" class="form-control ccdc-slot-day" value="' + esc(start.slice(0, 10)).replace(/^-$/, '') + '"' + lim + '></div>' +
            '<div class="ccdc-slot-times"><div><label>Start time</label><input type="time" class="form-control ccdc-slot-from" value="' + esc(start.slice(11, 16)).replace(/^-$/, '') + '"></div>' +
            '<div><label>End time</label><input type="time" class="form-control ccdc-slot-to" value="' + esc(end.slice(11, 16)).replace(/^-$/, '') + '"></div></div></div>';
    }


    // View (a drive not pending at CC): the same details, read-only, slots as text.
    var readOnly = false;
    function slotText(c) {
        var show = function (d) { if (!d) { return '-'; } var p = d.slice(0, 10).split('-'); return p[2] + '-' + p[1] + '-' + p[0] + (d.length > 10 ? ' ' + d.slice(11, 16) : ''); };
        return '<span class="text-nowrap">' + esc(show(c.cc_start)) + '</span> – <span class="text-nowrap">' + esc(show(c.cc_end)) + '</span>';
    }

    function loadDetails(id) {
        var $box = $('#ccdcDetails').html('<div class="text-muted small">Loading drive details…</div>');
        $.getJSON(DETAILS_URL.replace('__ID__', id)).done(function (d) {
            // Drives no longer carry a Service; the passing rule (ResultMarksService::passingPercent) shows here instead.
            // Figma: Drive Name, Course, Service, Examination Type, Term / Academic Session, Drive Dates, Status
            // (each component's Passing Marks, with Bhutan's, is in the Components table; none on a Director Assessment drive).
            var info = [['Drive Name', d.name], ['Course', d.course], ['Service', d.service], ['Examination Type', d.exam_type],
                        ['Term', d.term], ['Academic Session', d.session], ['Drive Dates', (d.start_date || '-') + ' – ' + (d.end_date || '-')], ['Status', d.status]];
            var html = '<dl class="ccdc-info mb-0">' + info.map(function (i) { return '<div><dt>' + i[0] + '</dt><dd>' + esc(i[1]) + '</dd></div>'; }).join('') + '</dl>';
            html += '<div class="ccdc-sec-title">Subject &amp; Faculty</div><div class="table-responsive"><table class="ccdc-mini"><thead><tr><th>#</th><th>Subject</th><th>Faculty</th></tr></thead><tbody>' +
                (d.mapping.length ? d.mapping.map(function (m, i) { return '<tr><td>' + (i + 1) + '</td><td>' + esc(m.subject) + '</td><td>' + esc(m.faculty) + '</td></tr>'; }).join('')
                                  : '<tr><td colspan="3" class="text-muted">No subject mapped.</td></tr>') + '</tbody></table></div>';
            var open = d.components.filter(function (c) { return !c.approved; }).length;
            var first = readOnly ? '<th>#</th>' : '<th class="ccdc-check"><input type="checkbox" class="form-check-input" id="ccdcTickAll" aria-label="Select all"' + (open ? '' : ' disabled') + '></th>';
            html += '<div class="ccdc-sec-title">Components</div><div class="table-responsive"><table class="ccdc-mini"><thead><tr>' + first + '<th>Subject</th><th>Component</th><th>Topic</th><th>Max Marks</th>' + (d.shows_passing ? '<th>Passing Marks</th>' : '') + '<th>Weightage</th><th>Tentative Exam Range</th><th class="ccdc-slot-col">' + (readOnly ? 'Exam Date &amp; Time' : 'Proposed Exam Date &amp; Time<span class="coe-req">*</span>') + '</th><th>Mode</th><th>Exam Type</th><th>Faculty</th></tr></thead><tbody>' +
                (d.components.length ? d.components.map(function (c, i) {
                    // an approved component is locked: its slot as text, a badge instead of the tick
                    var lead = readOnly ? '<td>' + (i + 1) + '</td>'
                        : '<td class="ccdc-check">' + (c.approved ? '<span class="ccdc-approved" title="Approved">&#10003;</span>'
                            : '<input type="checkbox" class="form-check-input ccdc-tick" value="' + c.id + '" aria-label="Approve ' + esc(c.subject + ' – ' + c.component) + '">') + '</td>';
                    var slot = readOnly || c.approved ? slotText(c) + (c.approved && !readOnly ? '<div class="mt-1"><span class="ccdc-approved">Approved</span></div>' : '') : slotInputs(c);
                    return '<tr' + (c.approved && !readOnly ? ' class="is-approved"' : '') + '>' + lead + '<td>' + esc(c.subject) + '</td><td>' + esc(c.component) + '</td><td>' + esc(c.topic) + '</td><td>' + esc(c.max_marks) + (d.shows_passing ? '</td><td>' + esc(c.passing_marks) : '') +
                        '</td><td>' + esc(c.weightage) + '</td><td>' + esc(c.exam_date) + '</td><td class="ccdc-slot-col">' + slot + '</td><td>' + esc(c.exam_mode) + '</td><td>' + esc(c.exam_type) + '</td><td>' + esc(c.faculty) + '</td></tr>';
                }).join('') : '<tr><td colspan="' + (d.shows_passing ? 12 : 11) + '" class="text-muted">No components set up.</td></tr>') + '</tbody></table></div>';
            details = d;
            $box.html(html);
        }).fail(function (xhr) {
            $box.html('<div class="text-danger small">' + esc((xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the drive details.') + '</div>');
        });
    }

    var details = null;
    function setMode(view) {
        readOnly = view;
        $('#ccdcApproveLabel').text(view ? 'Examination Drive Details' : 'Exam Drive Date Confirmation');
        $('#ccdcApproveSubmit, #ccdcDraftBtn').toggleClass('d-none', view);
        $('#ccdcCancelBtn').text(view ? 'Close' : 'Cancel');
    }

    /* View: an approved (or rejected / not yet sent) drive's details, nothing to save. */
    $table.on('click', '.coe-act--view', function () {
        driveId = null;
        setMode(true);
        loadDetails($(this).closest('tr').attr('data-coe-id'));
        bootstrap.Modal.getOrCreateInstance($modal[0]).show();
    });

    /* Approve: confirm the drive dates and the proposed exam dates. */
    $table.on('click', '.coe-act--approve', function () {
        setMode(false);
        var $tr = $(this).closest('tr');
        driveId = $tr.attr('data-coe-id');
        // The confirmed dates must sit inside the course dates (ccApprove checks it too).
        courseRange = [$tr.attr('data-cc-course-start') || '', $tr.attr('data-cc-course-end') || ''];
        // "course dates", or "re-exam dates" on a re-exam drive.
        rangeWhat = $tr.attr('data-cc-range-what') || 'course dates';
        loadDetails(driveId);
        bootstrap.Modal.getOrCreateInstance($modal[0]).show();
    });

    // Select all: every component not approved yet.
    $('#ccdcDetails').on('change', '#ccdcTickAll', function () {
        $('#ccdcDetails .ccdc-tick').prop('checked', this.checked);
    }).on('change', '.ccdc-tick', function () {
        var $t = $('#ccdcDetails .ccdc-tick');
        $('#ccdcTickAll').prop('checked', $t.length && $t.filter(':checked').length === $t.length);
    });

    /* The slots entered (and, to approve, the ticked components): the same checks as the server,
       first, for a quicker message. Returns null when something is wrong (already shown). */
    function collect(approve) {
        var slots = {}, list = [], problem = null, ticked = [];
        var show = function (d) { var p = d.slice(0, 10).split('-'); return p[2] + '-' + p[1] + '-' + p[0] + (d.length > 10 ? ' ' + d.slice(11, 16) : ''); };
        $('#ccdcDetails .ccdc-tick:checked').each(function () { ticked.push(this.value); });
        $('#ccdcDetails .ccdc-slot').each(function () {
            var $w = $(this), id = $w.attr('data-id'), name = $w.attr('data-name');
            var $d = $w.find('.ccdc-slot-day'), $f = $w.find('.ccdc-slot-from'), $t = $w.find('.ccdc-slot-to');
            var day = $d.val(), from = $f.val(), to = $t.val(), isTicked = ticked.indexOf(id) !== -1;
            $d.add($f).add($t).removeClass('is-invalid');
            if (!day && !from && !to) {
                if (!problem && approve && isTicked) { problem = 'Enter the proposed exam date and time for ' + name + '.'; $d.addClass('is-invalid'); }
                return;
            }
            if (!problem && (!day || !from || !to)) {
                problem = 'Enter the date, start time and end time of ' + name + '.';
                (!day ? $d : (!from ? $f : $t)).addClass('is-invalid'); return;
            }
            var start = day + 'T' + from, end = day + 'T' + to;
            if (!problem && end <= start) { problem = 'The proposed exam of ' + name + ' must end after it starts.'; $t.addClass('is-invalid'); }
            else if (!problem && ((courseRange[0] && day < courseRange[0]) || (courseRange[1] && day > courseRange[1]))) {
                problem = 'The proposed exam of ' + name + ' must be within the ' + rangeWhat + ' (' + show(courseRange[0]) + ' to ' + show(courseRange[1]) + ').';
                $d.addClass('is-invalid');
            }
            slots[id] = { start: start, end: end };
            list.push({ name: name, start: start, end: end, $e: $t });
        });
        // approved components keep their slots: a new one may not overlap them either
        (details ? details.components : []).forEach(function (c) {
            if (c.approved && c.cc_start && c.cc_end) { list.push({ name: c.subject + ' – ' + c.component, start: c.cc_start, end: c.cc_end, $e: $() }); }
        });
        if (!problem && approve && !ticked.length) { problem = 'Tick the components to approve.'; }
        for (var i = 0; !problem && i < list.length; i++) {
            for (var j = i + 1; j < list.length; j++) {
                if (list[i].start < list[j].end && list[j].start < list[i].end) {
                    problem = list[i].name + ' and ' + list[j].name + ' overlap. Give each component its own slot.';
                    list[j].$e.addClass('is-invalid'); break;
                }
            }
        }
        if (problem) { Swal.fire({ icon: 'warning', title: 'Check the exam slots', text: problem }); return null; }
        return { slots: slots, approve: ticked };
    }

    function send(approve) {
        if (readOnly || !driveId) { return; }
        var data = collect(approve);
        if (!data) { return; }
        var $btns = $('#ccdcApproveSubmit, #ccdcDraftBtn').prop('disabled', true);
        $.ajax({ url: BASE + '/' + driveId + (approve ? '/approve' : '/draft'), method: 'PUT', headers: { 'X-CSRF-TOKEN': CSRF },
                 data: approve ? data : { slots: data.slots } })
            .done(function (res) {
                bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
                dt.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: approve ? 'Approved' : 'Draft saved', text: res.message });
            })
            .fail(function (xhr) { fail(xhr, approve ? 'Could not approve the components.' : 'Could not save the draft.'); })
            .always(function () { $btns.prop('disabled', false); });
    }

    $('#ccdcApproveForm').on('submit', function (e) { e.preventDefault(); send(true); });
    $('#ccdcDraftBtn').on('click', function () { send(false); });

    /* Reject: a reason is required; it shows on the status badge. */
    $table.on('click', '.coe-act--reject', function () {
        var id = $(this).closest('tr').attr('data-coe-id');
        Swal.fire({
            icon: 'warning', title: 'Reject examination drive?', input: 'textarea',
            inputLabel: 'Reason', inputPlaceholder: 'Why is this drive rejected?', inputAttributes: { maxlength: 500 },
            showCancelButton: true, confirmButtonText: 'Reject', confirmButtonColor: '#e5141a',
            inputValidator: function (v) { return $.trim(v) ? null : 'Enter the reason for rejecting.'; }
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            $.ajax({ url: BASE + '/' + id + '/reject', method: 'PUT', headers: { 'X-CSRF-TOKEN': CSRF },
                     data: { remarks: $.trim(r.value) } })
                .done(function (res) {
                    dt.ajax.reload(null, false);
                    Swal.fire({ icon: 'success', title: 'Rejected', text: res.message });
                })
                .fail(function (xhr) { fail(xhr, 'Could not reject the drive.'); });
        });
    });
});

</script>
@endpush
