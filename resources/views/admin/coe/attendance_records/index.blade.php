@extends('admin.layouts.master')

@php
    $isArchived = $tab === 'archived';
    $tabFilters = $isArchived ? ['tab' => 'archived'] : [];
    $filterState = ['course' => (string) ($coursePk ?? ''), 'drive' => (string) ($driveId ?? ''), 'subject' => (string) ($subjectPk ?? ''), 'component' => (string) ($componentKey ?? '')];
    $emptyState = [
        'title' => 'No Exams to Mark',
        'zeroTitle' => 'No Records Found',
        'text' => 'Attendance opens on the exam day for papers of drives that are Active and approved by the Course Coordinator.',
    ];
@endphp

@section('title', 'Attendance Records')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
.coe-page .arc-table th:last-child,
.coe-page .arc-table td:last-child { text-align: left; }
.arc-att { display: flex; align-items: center; gap: 20px; white-space: nowrap; }
.arc-att label { margin: 0; display: flex; align-items: center; gap: 8px; cursor: pointer; }
.arc-att .form-check-input { margin: 0; float: none; width: 18px; height: 18px; cursor: pointer; }
.arc-att .form-check-input:disabled { cursor: not-allowed; }
/* Locked rows: the reason shows on hover of the whole cell (one title for the table, not per row). */
.arc-locked .arc-att { cursor: not-allowed; }
tr.is-invalid .arc-att { outline: 2px solid #d92d20; outline-offset: 4px; border-radius: 4px; }
.arc-remark { min-width: 220px; }
.arc-sub { font-size: 12px; color: #667085; }
.arc-locked .bi { font-size: 12px; opacity: .6; }
.arc-reset { font-weight: 600; text-decoration: underline; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="Attendance Records" :showBack="false"
                 :items="['Setup', 'COE', 'Examination Management', 'Attendance Records']">
    </x-breadcrum>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Courses">
            <a href="{{ route('admin.coe.attendance-records.index') }}"
               class="coe-tab {{ $isArchived ? '' : 'is-active' }}" @unless ($isArchived) aria-current="page" @endunless>Active</a>
            <a href="{{ route('admin.coe.attendance-records.index', ['tab' => 'archived']) }}"
               class="coe-tab {{ $isArchived ? 'is-active' : '' }}" @if ($isArchived) aria-current="page" @endif>Archived</a>
        </nav>
        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            @include('admin.coe.partials.download_menu', ['prefix' => 'arc', 'csv' => true])
            <button type="button" id="arcPrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar">
                {{-- Course / Examination Drive / Subject / Component change which papers are on the sheet: the rows and
                     the other lists come back as JSON, no page reload (tester 2026-12-21). --}}
                <form method="GET" action="{{ route('admin.coe.attendance-records.index') }}" id="arcFilterForm"
                      class="d-flex flex-wrap align-items-center gap-3">
                    @if ($isArchived)
                        <input type="hidden" name="tab" value="archived">
                    @endif
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="course" class="form-select arc-filter" aria-label="Course Name">
                            <option value="">All Courses</option>
                            @foreach ($courses as $pk => $name)
                                <option value="{{ $pk }}" @selected($pk === $coursePk)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="drive" class="form-select arc-filter" aria-label="Examination Drive">
                            <option value="">All Examination Drives</option>
                            @foreach ($drives as $id => $name)
                                <option value="{{ $id }}" @selected($id === $driveId)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="subject" class="form-select arc-filter" aria-label="Subject">
                            <option value="">All Subjects</option>
                            @foreach ($subjects as $pk => $name)
                                <option value="{{ $pk }}" @selected($pk === $subjectPk)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="component" class="form-select arc-filter" aria-label="Component">
                            <option value="">All Components</option>
                            @foreach ($components as $key => $label)
                                <option value="{{ $key }}" @selected($key === $componentKey)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Attendance narrows the rows on screen only (no reload), on what is saved. --}}
                    <div class="programme-dt-filter-select">
                        <select id="arcFilterAttendance" class="form-select" aria-label="Attendance">
                            <option value="">All Attendance</option>
                            <option value="present">Present</option>
                            <option value="absent">Absent</option>
                            <option value="none">Not marked</option>
                        </select>
                    </div>
                    <a href="{{ route('admin.coe.attendance-records.index', $tabFilters) }}" id="arcRemoveFilter"
                       class="btn programme-dt-btn-reset d-inline-flex align-items-center">Remove Filter</a>
                </form>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#arcColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="arcDtSearch" class="programme-dt-search d-none" data-dt-search-for="arcTable"></div>
                    <button type="button" id="arcSearchToggle" class="coe-search-toggle"
                            aria-controls="arcDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="alert alert-info d-flex align-items-start gap-2 py-2 mb-3 {{ $notMarked > 0 ? '' : 'd-none' }}" role="status" id="arcNotMarked">
                <i class="bi bi-info-circle mt-1" aria-hidden="true"></i>
                <div><span id="arcNotMarkedText">{{ $notMarked }} {{ $notMarked === 1 ? 'row is' : 'rows are' }}</span> not marked yet. The faculty cannot enter their marks
                    on Evaluation &amp; Marks Entry until the attendance is marked here.</div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="arcTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table coe-table--no-sno arc-table">
                        <thead>
                            <tr>
                                <th scope="col">Roll Number</th>
                                <th scope="col">OT Name - OT Code</th>
                                <th scope="col">Course</th>
                                <th scope="col">Subject / Component</th>
                                <th scope="col">Topic</th>
                                <th scope="col">Exam Date &amp; Time</th>
                                <th scope="col">Attendance</th>
                                <th scope="col">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            @include('admin.coe.attendance_records._rows')
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="arcTable"></div>
            </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4 {{ $editable ? '' : 'd-none' }}" id="arcActions">
                    <div class="d-flex flex-wrap align-items-center gap-4">
                        <button type="button" class="btn btn-link p-0 arc-reset" id="arcResetBtn">Reset the data</button>
                        <button type="button" class="btn btn-link p-0 arc-reset" id="arcRestPresentBtn"
                                title="Every row the filters show that is not marked yet becomes Present; nothing is saved until Save Attendance Details.">Mark the rest Present</button>
                    </div>
                    <button type="button" class="btn coe-btn coe-btn-primary" id="arcSaveBtn">Save Attendance Details</button>
                </div>
        </div>
    </div>
</div>

@include('admin.coe.partials.colvis_modal', ['id' => 'arcColumnVisibilityModal', 'grid' => 'arcColumnToggleGrid'])
@include('admin.coe.partials.print_brand')
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    var CSRF = { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' };

    // The grid's options stay referenced: a filter reload changes the export / print title.
    var gridOpts = {
        table: '#arcTable',
        title: @json($printTitle),
        snoCol: false,
        // Rows arrive in roll-number order (FC-101-2 before FC-101-10), which a text sort would break.
        order: [],
        noSort: [6, 7],
        searchToggle: '#arcSearchToggle',
        searchSlot: '#arcDtSearch',
        download: '#arcDownloadExcel',
        pdf: '#arcDownloadPdf',
        csv: '#arcDownloadCsv',
        print: '#arcPrintBtn',
        colvisGrid: '#arcColumnToggleGrid',
        colvisKey: 'coeAttendanceRecords:hiddenColumns:v2',
        rowFilters: { '#arcFilterAttendance': 'attendance' },
        empty: @json($emptyState)
    };
    var dt = CoeGrid.init(gridOpts);

    // Every page of the grid, not only the one on screen.
    function rows() { return dt.rows().nodes().to$(); }
    function picked($tr) { return $tr.find('.arc-radio:checked').val() || ''; }
    function changed($tr) {
        if ($tr.attr('data-locked') === '1') { return false; }
        var $note = $tr.find('.arc-remark');
        return picked($tr) !== $tr.attr('data-initial') || $.trim($note.val()) !== $note.attr('data-initial');
    }
    function dirty() {
        var any = false;
        rows().each(function () { if (changed($(this))) { any = true; return false; } });
        return any;
    }

    /* Course / Examination Drive / Subject / Component: the server sends the rows and the lists for
       the new choice as JSON and the grid is refilled in place, no page reload (tester 2026-12-21).
       The address keeps the filters, so a reload or a shared link opens the same sheet. */
    var TAB = @json($tab);
    var ALL = { course: 'All Courses', drive: 'All Examination Drives', subject: 'All Subjects', component: 'All Components' };
    var state = @json($filterState);
    var $form = $('#arcFilterForm');
    function $filter(name) { return $form.find('select[name="' + name + '"]'); }
    function showState() {
        $.each(state, function (name, value) { $filter(name).val(value).trigger('change.select2'); });
    }
    function query(params) {
        var q = $.extend({}, TAB === 'archived' ? { tab: 'archived' } : {}, params);
        $.each(q, function (k, v) { if (v === '' || v === null) { delete q[k]; } });
        return q;
    }

    function load(params) {
        var go = dirty() ? Swal.fire({
            icon: 'warning', title: 'Discard unsaved attendance?',
            text: 'Attendance you have marked on this sheet is not saved yet. Changing the filter discards it.',
            showCancelButton: true, confirmButtonText: 'Discard and continue', cancelButtonText: 'Stay'
        }).then(function (r) { return r.isConfirmed; }) : $.Deferred().resolve(true).promise();

        $.when(go).then(function (ok) {
            if (!ok) { showState(); return; }
            var $busy = $form.find('select, a').addClass('disabled').prop('disabled', true);
            $('#arcTable').closest('.programme-dt-panel').css('opacity', .5);
            $.ajax({
                url: @json(route('admin.coe.attendance-records.index')),
                data: query(params),
                headers: { 'Accept': 'application/json' }
            }).done(function (res) {
                dt.clear().rows.add($($.parseHTML($.trim(res.html))).filter('tr')).draw();
                $.each(res.options, function (name, pairs) {
                    var $sel = $filter(name).empty().append(new Option(ALL[name], ''));
                    $.each(pairs, function (_, p) { $sel.append(new Option(p[1], p[0])); });
                });
                state = res.selected;
                showState();
                $('#arcNotMarked').toggleClass('d-none', res.notMarked < 1);
                $('#arcNotMarkedText').text(res.notMarked + (res.notMarked === 1 ? ' row is' : ' rows are'));
                $('#arcActions').toggleClass('d-none', !res.editable);
                gridOpts.title = res.title;
                var qs = $.param(query(state));
                history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
            }).fail(function (xhr) {
                showState();
                Swal.fire({ icon: 'error', title: 'Could not load', text: (xhr.responseJSON || {}).message || 'Reload the page and try again.' });
            }).always(function () {
                $busy.removeClass('disabled').prop('disabled', false);
                $('#arcTable').closest('.programme-dt-panel').css('opacity', '');
            });
        });
    }

    // A component belongs to one course / drive / subject: changing any of them starts from All
    // Components; a new course also starts from All Examination Drives and All Subjects.
    $('.arc-filter').on('change', function () {
        var next = $.extend({}, state);
        next[this.name] = this.value;
        if (this.name !== 'component') { next.component = ''; }
        if (this.name === 'course') { next.drive = ''; next.subject = ''; }
        load(next);
    });
    $('#arcRemoveFilter').on('click', function (e) {
        e.preventDefault();
        $('#arcFilterAttendance').val('').trigger('change.select2');
        dt.search('');
        load({});
    });

    $(document).on('change', '.arc-radio', function () { $(this).closest('tr').removeClass('is-invalid').attr('title', null); });

    // A locked row says why on hover (set here, not printed on every row).
    $('#arcTable').on('mouseenter', 'td.arc-locked', function () {
        if (!this.title) { this.title = 'The faculty has approved this OT\'s marks, so the attendance cannot change.'; }
    });

    // Leaving with unsaved marks asks first (reload / close / link).
    window.addEventListener('beforeunload', function (e) {
        if (dirty()) { e.preventDefault(); e.returnValue = ''; }
    });

    $('#arcSaveBtn').on('click', function () {
        var status = {}, remarks = {}, missing = 0;
        rows().each(function () {
            var $tr = $(this);
            if (!changed($tr)) { return; }
            var value = picked($tr);
            // Remarks alone: the OT must be marked Present or Absent first.
            if (!value) { missing++; $tr.addClass('is-invalid').attr('title', 'Mark the OT Present or Absent.'); return; }
            var key = $tr.attr('data-key'), student = $tr.attr('data-student');
            (status[key] = status[key] || {})[student] = value;
            (remarks[key] = remarks[key] || {})[student] = $.trim($tr.find('.arc-remark').val());
        });
        if (missing) {
            Swal.fire({ icon: 'error', title: 'Mark the attendance', text: missing + ' row(s) have remarks but no Present / Absent. Mark them, or clear the remarks.' });
            return;
        }
        if ($.isEmptyObject(status)) {
            Swal.fire({ icon: 'info', title: 'Nothing to save', text: 'Mark Present or Absent for the OTs first.' });
            return;
        }

        var $btn = $('#arcSaveBtn').prop('disabled', true);
        $.ajax({
            url: @json(route('admin.coe.attendance-records.save')),
            method: 'POST',
            contentType: 'application/json',
            // JSON, not form fields: a full course can pass PHP's max_input_vars.
            data: JSON.stringify($.extend({ tab: TAB, status: status, remarks: remarks }, query(state))),
            headers: CSRF
        }).done(function (res) {
            // What was sent is now the saved state (no reload: filters, search and page stay).
            rows().each(function () {
                var $tr = $(this);
                if ($tr.attr('data-locked') === '1') { return; }
                var value = picked($tr), $note = $tr.find('.arc-remark');
                $tr.attr('data-initial', value).attr('data-attendance', value || 'none');
                $note.attr('data-initial', $.trim($note.val()));
            });
            dt.draw(false);
            Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 2000, showConfirmButton: false });
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            $.each(res.errors || {}, function (cell, message) {
                var bits = cell.split('|');
                rows().filter(function () {
                    return $(this).attr('data-key') === bits[0] && $(this).attr('data-student') === bits[1];
                }).addClass('is-invalid').attr('title', message);
            });
            Swal.fire({ icon: 'error', title: 'Not saved', text: res.message || 'Could not save the attendance.' });
        }).always(function () { $btn.prop('disabled', false); });
    });

    // Every row the filters / search show that is not marked yet becomes Present (not saved yet).
    $('#arcRestPresentBtn').on('click', function () {
        var n = 0;
        dt.rows({ search: 'applied' }).nodes().to$().each(function () {
            var $tr = $(this);
            if ($tr.attr('data-locked') === '1' || picked($tr)) { return; }
            $tr.find('.arc-radio[value="present"]').prop('checked', true);
            n++;
        });
        Swal.fire({ icon: n ? 'success' : 'info', title: n ? 'Marked Present' : 'Nothing to mark',
            text: n ? n + ' row(s) marked Present. Press Save Attendance Details to save.' : 'Every row shown is already marked.',
            timer: n ? 2500 : undefined, showConfirmButton: !n });
    });

    // Back to what is saved; nothing is sent.
    $('#arcResetBtn').on('click', function () {
        Swal.fire({
            icon: 'warning', title: 'Reset the data?',
            text: 'Changes you have not saved on this sheet will be discarded.',
            showCancelButton: true, confirmButtonText: 'Reset', cancelButtonText: 'Cancel'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            rows().each(function () {
                var $tr = $(this), initial = $tr.attr('data-initial');
                $tr.find('.arc-radio').each(function () { this.checked = this.value === initial; });
                $tr.find('.arc-remark').val($tr.find('.arc-remark').attr('data-initial'));
                $tr.removeClass('is-invalid').attr('title', null);
            });
        });
    });
});
</script>
@endpush
