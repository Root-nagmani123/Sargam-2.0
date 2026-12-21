@extends('admin.layouts.master')

@php
    $num = fn ($v) => \App\Services\COE\ResultMarksService::number($v);
    $two = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
    $isCompleted = $tab === 'completed';
    $shown = array_values(array_filter($entries, fn ($e) => (bool) $e['mark']?->isLocked() === $isCompleted));
    $filters = array_filter(['course' => $coursePk, 'drive' => $driveId, 'subject' => $subjectPk, 'component' => $componentKey]);
    $editable = ! $isCompleted && $shown !== [];
    // Attendance comes from Attendance Records, marked by COE (2026-12-18): an OT not marked there takes no marks (2026-12-21).
    $notMarked = $isCompleted ? 0 : count(array_filter($shown, fn ($e) => ($e['attendance'] ?? null) === null));
    $approveText = 'Every mark on this sheet ('.$pendingCount.' pending) whose OT\'s attendance is marked will be saved and locked, and sent to Result Compilation. Approved marks cannot be changed.'
        .($notMarked ? ' '.$notMarked.' '.($notMarked === 1 ? 'row' : 'rows').' with no attendance marked yet '.($notMarked === 1 ? 'is' : 'are').' left out.' : '');
    $attLabels = [\App\Services\COE\ExamAttendance::PRESENT => 'Present', \App\Services\COE\ExamAttendance::ABSENT => 'Absent'];
    // What Generate Unique Code chose to show the faculty (OT Code, Roll Number, OT Name, User
    // Name), one column each after OT Unique Code; '—' on a row whose subject doesn't show it.
    $displayColumns = $displayColumns ?? [];
    $extra = count($displayColumns);
    // OT Unique Code, the display columns, Course, Subject / Component, Exam Date, then Attendance,
    // Attendance Remarks (COE's, read-only), Marks (and Remarks) are fields.
    $fieldCols = array_map(fn ($i) => $i + $extra, $withRemarks ? [4, 6, 7] : [4, 6]);
    // Exam Date filter (on screen): the exam days of the rows on this tab, oldest first.
    $examDays = collect($shown)->pluck('exam_day')->filter()->unique()->sort()->values()->all();
    $emptyState = $isCompleted
        ? ['title' => 'No Approved Marks', 'zeroTitle' => 'No Records Found', 'text' => 'Marks you approve show here.']
        : ['title' => 'No Marks to Enter', 'zeroTitle' => 'No Records Found', 'text' => 'Marks entry opens once you are mapped on an examination drive, its Course Coordinator approves it and the exam is over.'];
@endphp

@section('title', 'Evaluation & Marks Entry')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
.coe-page .rre-table th:last-child,
.coe-page .rre-table td:last-child { text-align: left; }
.rre-att { display: inline-block; min-width: 92px; padding: 4px 10px; border-radius: 999px; font-size: 13px; font-weight: 600; text-align: center; white-space: nowrap; }
.rre-att--present { background: #e7f6ec; color: #1e7b3c; }
.rre-att--absent { background: #fef7d6; color: #8a6100; }
.rre-att--none { background: #eef0f3; color: #475467; }
.rre-att-remarks { min-width: 140px; max-width: 260px; white-space: normal; word-break: break-word; color: #475467; }
.rre-mark { width: 150px; }
.rre-mark:disabled { background-color: #eef0f3; }
.rre-mark:disabled::placeholder { color: #344054; opacity: 1; }
.rre-remark { min-width: 220px; }
.rre-locked .bi { font-size: 12px; opacity: .6; }
.rre-reset { font-weight: 600; text-decoration: underline; }
.coe-page .coe-btn-header--outline { background: #fff; color: var(--coe-brand); }
.coe-page .coe-btn-header--outline:hover { background: #eef3fb; color: var(--coe-brand); }
</style>
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="Evaluation & Marks Entry" :showBack="false"
                 :items="['Setup', 'COE', 'Examination Management', 'Evaluation & Marks Entry']">
        {{-- Answer Key: objective papers whose faculty let the evaluating faculty see it (AnswerKeyAccess).
             Opens the View Question Paper page (key only) in a new tab, so unsaved marks stay here. --}}
        @if (count($answerKeys ?? []) === 1)
            <a href="{{ $answerKeys[0]['url'] }}" target="_blank" rel="noopener" class="btn coe-btn-header coe-btn-header--outline" title="{{ $answerKeys[0]['label'] }}">
                <i class="bi bi-key" aria-hidden="true"></i><span>Answer Key</span>
            </a>
        @elseif (count($answerKeys ?? []) > 1)
            <div class="dropdown">
                <button type="button" class="btn coe-btn-header coe-btn-header--outline dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-key" aria-hidden="true"></i><span>Answer Key</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @foreach ($answerKeys as $k)
                        <li><a class="dropdown-item" href="{{ $k['url'] }}" target="_blank" rel="noopener">{{ $k['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if ($editable)
            <button type="button" id="rreDraftBtn" class="btn coe-btn-header coe-btn-header--outline">
                <i class="bi bi-folder-symlink" aria-hidden="true"></i><span>Save as Draft</span>
            </button>
            <button type="button" class="btn coe-btn-header" data-bs-toggle="modal" data-bs-target="#rreImportModal">
                <i class="bi bi-upload" aria-hidden="true"></i><span>Import</span>
            </button>
        @endif
    </x-breadcrum>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Marks status">
            <a href="{{ route('admin.coe.faculty-result-entry.index', $filters) }}"
               class="coe-tab {{ $isCompleted ? '' : 'is-active' }}" @unless ($isCompleted) aria-current="page" @endunless>Pending: {{ $pendingCount }}</a>
            <a href="{{ route('admin.coe.faculty-result-entry.index', $filters + ['tab' => 'completed']) }}"
               class="coe-tab {{ $isCompleted ? 'is-active' : '' }}" @if ($isCompleted) aria-current="page" @endif>Completed: {{ $completedCount }}</a>
        </nav>
        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            @include('admin.coe.partials.download_menu', ['prefix' => 'rre'])
            <button type="button" id="rrePrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar">
                {{-- Course / Subject / Component change what is on the sheet, so they reload the page. --}}
                <form method="GET" action="{{ route('admin.coe.faculty-result-entry.index') }}" id="rreFilterForm"
                      class="d-flex flex-wrap align-items-center gap-3">
                    @if ($isCompleted)
                        <input type="hidden" name="tab" value="completed">
                    @endif
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="course" class="form-select rre-filter" aria-label="Course">
                            <option value="">All Courses</option>
                            @foreach ($courses as $pk => $name)
                                <option value="{{ $pk }}" @selected($pk === $coursePk)>{{ \App\Services\COE\CourseParticipants::plainName($name) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="drive" class="form-select rre-filter" aria-label="Examination Drive">
                            <option value="">All Examination Drives</option>
                            @foreach ($drives as $id => $name)
                                <option value="{{ $id }}" @selected($id === $driveId)>{{ \App\Services\COE\CourseParticipants::plainName($name) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="subject" class="form-select rre-filter" aria-label="Subject">
                            <option value="">All Subjects</option>
                            @foreach ($allSubjects as $pk => $s)
                                <option value="{{ $pk }}" @selected($pk === $subjectPk)>{{ $s['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="component" class="form-select rre-filter" aria-label="Component">
                            <option value="">All Components</option>
                            @foreach ($components as $key => $label)
                                <option value="{{ $key }}" @selected($key === $componentKey)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Attendance narrows the rows on screen only (no reload). --}}
                    <div class="programme-dt-filter-select">
                        <select id="rreFilterAttendance" class="form-select" aria-label="Attendance">
                            <option value="">All Attendance</option>
                            <option value="present">Present</option>
                            <option value="absent">Absent</option>
                            @unless ($isCompleted)
                                <option value="none">Not marked</option>
                            @endunless
                        </select>
                    </div>
                    {{-- Exam Date narrows the rows on screen only (no reload). --}}
                    <div class="programme-dt-filter-select">
                        <select id="rreFilterExamDate" class="form-select" aria-label="Exam Date">
                            <option value="">All Exam Dates</option>
                            @foreach ($examDays as $day)
                                <option value="{{ $day }}">{{ \Carbon\Carbon::parse($day)->format('d/m/Y') }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Back to every course, subject and component (the tab is kept). --}}
                    <a href="{{ route('admin.coe.faculty-result-entry.index', $isCompleted ? ['tab' => 'completed'] : []) }}"
                       class="btn programme-dt-btn-reset d-inline-flex align-items-center">Remove Filter</a>
                </form>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#rreColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="rreDtSearch" class="programme-dt-search d-none" data-dt-search-for="rreTable"></div>
                    <button type="button" id="rreSearchToggle" class="coe-search-toggle"
                            aria-controls="rreDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            @if ($notMarked > 0)
                <div class="alert alert-warning d-flex align-items-start gap-2 py-2 mb-3" role="status">
                    <i class="bi bi-info-circle mt-1" aria-hidden="true"></i>
                    <div>Attendance is marked by COE on Attendance Records. {{ $notMarked }} {{ $notMarked === 1 ? 'row has' : 'rows have' }} no attendance marked for the exam yet:
                        {{ $notMarked === 1 ? 'its marks' : 'their marks' }} can be entered once COE marks the attendance.</div>
                </div>
            @endif

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="rreTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table coe-table--no-sno rre-table">
                        <thead>
                            <tr>
                                <th scope="col">OT Unique Code</th>
                                @foreach ($displayColumns as $header)
                                    <th scope="col">{{ $header }}</th>
                                @endforeach
                                <th scope="col">Course</th>
                                <th scope="col">Subject / Component</th>
                                <th scope="col">Exam Date</th>
                                <th scope="col">Attendance</th>
                                <th scope="col">Attendance Remarks</th>
                                <th scope="col">{{ $marksHead }}</th>
                                @if ($withRemarks)
                                    <th scope="col">Remarks</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($shown as $e)
                                @php
                                    $mark = $e['mark'];
                                    $absent = (bool) $mark?->is_absent;
                                    $marks = $absent ? '' : $two($mark?->marks);
                                    // Pending: absent only when Attendance Records says so (a draft AB saved before is cleared on save).
                                    $att = $e['attendance'] ?? null;
                                    $attAbsent = $att === \App\Services\COE\ExamAttendance::ABSENT;
                                    $attTitle = $att !== null ? 'Marked by COE on Attendance Records'
                                        : 'COE has not marked the attendance'.(($e['exam_day'] ?? null) ? ' for the exam on '.\Carbon\Carbon::parse($e['exam_day'])->format('d/m/Y') : '').' yet. Marks can be entered once it is marked.';
                                    // Not marked: no marks or remarks until COE marks the attendance (tester 2026-12-21).
                                    $attNone = $att === null;
                                    // The Attendance filter: the sheet's value on Pending, the saved mark on Completed.
                                    $attFilter = $isCompleted ? ($absent ? 'absent' : 'present') : ($att ?? 'none');
                                    $remark = (string) ($mark?->remarks ?? '');
                                    $label = $e['subject'].' — '.$e['component'];
                                    // OMR component, no mark saved yet: pre-filled from the OMR sheet, saved on Save / Approve.
                                    $omr = $two($e['omr'] ?? null);
                                @endphp
                                <tr data-attendance="{{ $attFilter }}" data-exam-date="{{ $e['exam_day'] ?? '' }}">
                                    <td>{{ $e['code'] }}</td>
                                    @foreach (array_keys($displayColumns) as $field)
                                        <td>{{ ($e['display'][$field] ?? '') !== '' ? $e['display'][$field] : '—' }}</td>
                                    @endforeach
                                    <td>{{ $e['course'] }}</td>
                                    <td>{{ $label }}</td>
                                    <td data-order="{{ $e['exam_day'] ?? '' }}">{{ ($e['exam_day'] ?? null) ? \Carbon\Carbon::parse($e['exam_day'])->format('d/m/Y') : '—' }}</td>
                                    @if ($isCompleted)
                                        <td>{{ $absent ? 'Absent' : 'Present' }}</td>
                                        <td class="rre-att-remarks">{{ $e['attendance_remarks'] !== '' ? $e['attendance_remarks'] : '-' }}</td>
                                        <td class="rre-locked" title="Approved">
                                            {{ $absent ? 'Not applicable' : $marks.' / '.$num($e['max']) }}
                                            <i class="bi bi-lock-fill" aria-hidden="true"></i>
                                        </td>
                                        @if ($withRemarks)
                                            <td>{{ $remark !== '' ? $remark : '-' }}</td>
                                        @endif
                                    @else
                                        <td>
                                            <span class="rre-att rre-att--{{ $att ?? 'none' }}" title="{{ $attTitle }}">{{ $attLabels[$att] ?? 'Not marked' }}</span>
                                        </td>
                                        {{-- COE's remarks on Attendance Records, read-only here. --}}
                                        <td class="rre-att-remarks">{{ $e['attendance_remarks'] !== '' ? $e['attendance_remarks'] : '-' }}</td>
                                        <td>
                                            <input type="number" inputmode="decimal" min="0" max="{{ $e['max'] }}" step="0.01"
                                                   class="form-control rre-mark" value="{{ $attAbsent ? '' : ($omr !== '' ? $omr : $marks) }}"
                                                   data-key="{{ $e['key'] }}" data-student="{{ $e['student'] }}" data-max="{{ $e['max'] }}"
                                                   data-initial="{{ $attAbsent ? 'AB' : $marks }}" data-absent="{{ $attAbsent ? 1 : 0 }}"
                                                   @if ($omr !== '' && ! $attAbsent) data-omr="{{ $omr }}" title="From the OMR sheet" @endif
                                                   placeholder="{{ $attAbsent ? 'Not applicable' : ($attNone ? 'Attendance not marked' : '0 - '.$num($e['max'])) }}"
                                                   data-no-attendance="{{ $attNone ? 1 : 0 }}" @if ($attNone) title="{{ $attTitle }}" @endif
                                                   @disabled($attAbsent || $attNone)
                                                   aria-label="Marks of {{ $e['code'] }}, {{ $label }}, out of {{ $num($e['max']) }}">
                                        </td>
                                        @if ($withRemarks)
                                            <td>
                                                <input type="text" class="form-control rre-remark" value="{{ $remark }}"
                                                       maxlength="{{ \App\Services\COE\ResultMarksService::REMARKS_MAX }}"
                                                       data-initial="{{ $remark }}" placeholder="{{ $attNone ? '' : 'Optional Notes' }}" autocomplete="off" @disabled($attNone)
                                                       aria-label="Remarks for {{ $e['code'] }}, {{ $label }}">
                                            </td>
                                        @endif
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="rreTable"></div>
            </div>

            @if ($editable)
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4">
                    <button type="button" class="btn btn-link p-0 rre-reset" id="rreResetBtn">Reset the data</button>
                    <button type="button" class="btn coe-btn coe-btn-primary" id="rreApproveBtn">Approve</button>
                </div>
            @endif
        </div>
    </div>
</div>

@include('admin.coe.partials.colvis_modal', ['id' => 'rreColumnVisibilityModal', 'grid' => 'rreColumnToggleGrid'])

@if ($editable)
{{-- ── Import marks from the template ─────────────────────────────────── --}}
<div class="modal fade" id="rreImportModal" tabindex="-1" aria-labelledby="rreImportModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content coe-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <h5 class="modal-title" id="rreImportModalLabel">Import Marks</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                @include('admin.coe.partials.dropzone', [
                    'id' => 'rreImportFile',
                    'field' => 'marks_file',
                    'accept' => collect($importExtensions)->map(fn ($e) => '.'.$e)->implode(','),
                    'hint' => 'File type: '.collect($importExtensions)->map(fn ($e) => '.'.$e)->implode(' ').' | Max size: '.$importMaxMb.' MB',
                    'icon' => 'bi-file-earmark-spreadsheet',
                ])
                <div class="coe-instructions">
                    <h6 class="coe-instructions__title">Instructions &amp; Excel Template</h6>
                    <ul class="coe-instructions__list">
                        <li><a href="{{ route('admin.coe.faculty-result-entry.template', $filters) }}">Download the template file</a> to ensure your Excel file has the correct format for importing marks. It lists every pending row of this table ({{ $pendingCount }}); fill in Marks{{ $withRemarks ? ', and Remarks if any' : '' }}. Attendance is shown from Attendance Records (COE) and is not read back.</li>
                        <li><span class="coe-tip">Tip:</span> Make sure your Excel file matches the template format exactly to avoid import errors. Imported marks are saved as a draft — press Approve once you have checked them.</li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary" id="rreImportSubmit" disabled>Import Marks Entry</button>
            </div>
        </div>
    </div>
</div>
@endif

@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    var WITH_REMARKS = @json($withRemarks);
    var CSRF = { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' };

    var dt = CoeGrid.init({
        table: '#rreTable',
        title: @json('Evaluation & Marks Entry' . ($coursePk ? ' - ' . \App\Services\COE\CourseParticipants::plainName($courses[$coursePk]) : '')),
        snoCol: false,
        // Rows arrive in OT-code order (A2 before A10), which a text sort would break.
        order: [],
        noSort: @json($isCompleted ? [] : $fieldCols),
        searchToggle: '#rreSearchToggle',
        searchSlot: '#rreDtSearch',
        download: '#rreDownloadExcel',
        pdf: '#rreDownloadPdf',
        print: '#rrePrintBtn',
        colvisGrid: '#rreColumnToggleGrid',
        rowFilters: { '#rreFilterAttendance': 'attendance', '#rreFilterExamDate': 'exam-date' },
        // The column set depends on the display options, so each set keeps its own choice.
        colvisKey: @json('coeFacultyResultEntry:hiddenColumns:v5:' . implode('+', array_keys($displayColumns))),
        empty: @json($emptyState)
    });

    // A component belongs to one course / subject: changing either starts from All Components.
    // Bound before the early return below, so the filters also work on an empty sheet
    // (the first course may have nothing to enter while another course does).
    $('.rre-filter').on('change', function () {
        if (this.name !== 'component') { $('#rreFilterForm select[name="component"]').val(''); }
        if (this.name === 'course') { $('#rreFilterForm select[name="drive"]').val(''); }
        $('#rreFilterForm').submit();
    });

    if (!$('#rreApproveBtn').length) { return; }

    // After a save, back to this sheet with its Course / Subject / Component kept
    // (they are often not in the address bar, e.g. when opened from the menu);
    // approved marks are shown on Completed. Other query params (menu) are kept.
    var SHEET_FILTERS = @json((object) $filters);
    function reloadSheet(tab) {
        var url = new URL(window.location.href);
        ['course', 'drive', 'subject', 'component', 'tab'].forEach(function (k) { url.searchParams.delete(k); });
        $.each(SHEET_FILTERS, function (k, v) { url.searchParams.set(k, v); });
        if (tab === 'completed') { url.searchParams.set('tab', 'completed'); }
        window.location.href = url.toString();
    }

    function validMark(value, max) {
        value = $.trim(value);
        return value === '' || (/^\d+(\.\d{1,2})?$/.test(value) && parseFloat(value) <= max);
    }

    // Every page of the grid, not only the one on screen.
    function rows() { return dt.rows().nodes().to$(); }
    function parts($tr) {
        return { mark: $tr.find('.rre-mark'), remark: $tr.find('.rre-remark') };
    }
    // Attendance is read from Attendance Records (COE); Absent there = AB (the server makes it so).
    function isAbsent(p) { return p.mark.attr('data-absent') === '1'; }

    $(document).on('input', '.rre-mark', function () {
        var $in = $(this);
        var bad = !validMark($in.val(), parseFloat($in.data('max')));
        $in.toggleClass('is-invalid', bad).attr('title', bad ? 'Enter marks from 0 to ' + $in.data('max') + ' (up to 2 decimals)' : null);
    });

    function submit(approve) {
        var marks = {}, remarks = {}, bad = 0;
        rows().each(function () {
            var p = parts($(this));
            // Attendance not marked yet: nothing to send for this row.
            if (p.mark.attr('data-no-attendance') === '1') { return; }
            var absent = isAbsent(p);
            var value = absent ? 'AB' : $.trim(p.mark.val());
            if (!absent && !validMark(value, parseFloat(p.mark.data('max')))) { bad++; return; }

            var initial = p.mark.attr('data-initial');
            var note = WITH_REMARKS ? $.trim(p.remark.val()) : '';
            var noteChanged = WITH_REMARKS && note !== p.remark.attr('data-initial');
            if (value === initial && !noteChanged) { return; }

            var key = p.mark.attr('data-key'), student = p.mark.attr('data-student');
            (marks[key] = marks[key] || {})[student] = value;
            if (WITH_REMARKS) { (remarks[key] = remarks[key] || {})[student] = note; }
        });
        if (bad) {
            Swal.fire({ icon: 'error', title: 'Check the marks', text: bad + ' mark(s) are not valid. Fix the highlighted cells.' });
            return;
        }

        var $btns = $('#rreDraftBtn, #rreApproveBtn').prop('disabled', true);
        $.ajax({
            url: @json(route('admin.coe.faculty-result-entry.save')),
            method: 'POST',
            contentType: 'application/json',
            // JSON, not form fields: a full sheet can pass PHP's max_input_vars.
            data: JSON.stringify({ course: @json($coursePk), drive: @json($driveId), subject: @json($subjectPk), component: @json($componentKey), marks: marks, remarks: remarks, approve: approve }),
            headers: CSRF
        }).done(function (res) {
            // Approve: the marks are locked and listed on Completed, with this sheet's filters.
            if (approve) {
                // OTs without attendance stay on Pending: land there when nothing was approved.
                Swal.fire({ icon: res.held ? 'info' : 'success', title: res.approved ? 'Approved' : 'Saved as draft', text: res.message })
                    .then(function () { reloadSheet(res.approved ? 'completed' : 'pending'); });
                return;
            }
            // Save as Draft: drafts stay on Pending (still editable), so no reload: the
            // filters, search and page stay as they are; what was sent is now the saved state.
            rows().each(function () {
                var p = parts($(this));
                p.mark.attr('data-initial', isAbsent(p) ? 'AB' : $.trim(p.mark.val()));
                if (WITH_REMARKS) { p.remark.attr('data-initial', $.trim(p.remark.val())); }
            });
            Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 2000, showConfirmButton: false });
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            $.each(res.errors || {}, function (cell, message) {
                var bits = cell.split('|');
                rows().find('.rre-mark').filter(function () {
                    return $(this).attr('data-key') === bits[0] && $(this).attr('data-student') === bits[1];
                }).addClass('is-invalid').attr('title', message);
            });
            Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Could not save the marks.' });
        }).always(function () { $btns.prop('disabled', false); });
    }

    $('#rreDraftBtn').on('click', function () { submit(false); });
    $('#rreApproveBtn').on('click', function () {
        Swal.fire({
            icon: 'question', title: 'Approve marks?',
            text: @json($approveText),
            showCancelButton: true, confirmButtonText: 'Approve', cancelButtonText: 'Cancel'
        }).then(function (r) { if (r.isConfirmed) { submit(true); } });
    });

    // Back to what is saved; nothing is sent.
    $('#rreResetBtn').on('click', function () {
        Swal.fire({
            icon: 'warning', title: 'Reset the data?',
            text: 'Changes you have not saved on this sheet will be discarded.',
            showCancelButton: true, confirmButtonText: 'Reset', cancelButtonText: 'Cancel'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            rows().each(function () {
                var p = parts($(this));
                if (isAbsent(p)) { p.remark.val(p.remark.attr('data-initial')); return; }
                // An OMR cell goes back to its OMR score, not to empty.
                p.mark.val(p.mark.attr('data-omr') || p.mark.attr('data-initial')).removeClass('is-invalid').attr('title', null);
                p.remark.val(p.remark.attr('data-initial'));
            });
        });
    });

    /* ── Import ──────────────────────────────────────────────────────────── */
    var IMPORT_EXT = @json($importExtensions);
    var $importBtn = $('#rreImportSubmit');
    var importFile = null;

    var dz = CoeGrid.dropzone({
        root: '#rreImportFile',
        accept: new RegExp('\\.(' + IMPORT_EXT.join('|') + ')$', 'i'),
        acceptText: 'Only ' + IMPORT_EXT.map(function (e) { return '.' + e; }).join(', ') + ' files are allowed.',
        maxBytes: @json($importMaxMb) * 1024 * 1024,
        onChange: function (file) { importFile = file; $importBtn.prop('disabled', !file); }
    });

    $importBtn.on('click', function () {
        if (!importFile) { return; }
        var form = new FormData();
        form.append('file', importFile);
        // Onto this sheet: the same Course / Subject the template came from.
        $.each(@json($filters), function (k, v) { form.append(k, v); });
        $importBtn.prop('disabled', true);
        $.ajax({
            url: @json(route('admin.coe.faculty-result-entry.import')),
            method: 'POST', data: form, processData: false, contentType: false, headers: CSRF
        }).done(function (res) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('rreImportModal')).hide();
            Swal.fire({ icon: 'success', title: 'Imported', text: res.message })
                .then(function () { reloadSheet('pending'); });
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            var $html = $('<div class="text-start"></div>').append($('<p class="mb-2"></p>').text(res.message || 'Could not import the file.'));
            if ((res.failures || []).length) {
                var $list = $('<ul class="small mb-0 ps-3" style="max-height:220px;overflow:auto"></ul>');
                res.failures.forEach(function (f) { $list.append($('<li></li>').text(f)); });
                $html.append($list);
            }
            Swal.fire({ icon: 'error', title: 'Nothing imported', html: $html[0] });
        }).always(function () { $importBtn.prop('disabled', !importFile); });
    });

    $('#rreImportModal').on('hidden.bs.modal', function () { dz.reset(); importFile = null; $importBtn.prop('disabled', true); });
});
</script>
@endpush
