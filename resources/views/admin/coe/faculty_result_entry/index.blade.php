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
    // OT Unique Code, the display columns, Course, Subject / Component, Topic, Exam Date, then Attendance,
    // Attendance Remarks (COE's, read-only), Marks (and Remarks) are fields.
    $fieldCols = array_map(fn ($i) => $i + $extra, $withRemarks ? [5, 7, 8] : [5, 7]);
    // Exam Date filter (on screen): the exam days of the rows on this tab, oldest first.
    $examDays = collect($shown)->pluck('exam_day')->filter()->unique()->sort()->values()->all();
    // What the page's script needs for this sheet; it is re-read after each in-place reload.
    $pageConfig = [
        'tab' => $tab,
        'filters' => (object) $filters,
        'title' => 'Evaluation & Marks Entry'.($coursePk ? ' - '.\App\Services\COE\CourseParticipants::plainName($courses[$coursePk]) : ''),
        'noSort' => $isCompleted ? [] : $fieldCols,
        'colvisKey' => 'coeFacultyResultEntry:hiddenColumns:v6:'.implode('+', array_keys($displayColumns)),
        'approveText' => $approveText,
        'withRemarks' => $withRemarks,
        'editable' => $editable,
        'importExtensions' => $importExtensions,
        'importMaxMb' => $importMaxMb,
    ];
    $emptyState = $isCompleted
        ? ['title' => 'No Approved Marks', 'zeroTitle' => 'No Records Found', 'text' => 'Marks you approve show here.']
        : ['title' => 'No Marks to Enter', 'zeroTitle' => 'No Records Found', 'text' => 'Marks entry opens once you are mapped on an examination drive, its Course Coordinator approves it and the exam is over.'];
    $pageConfig['empty'] = $emptyState;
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
{{-- #rrePage is swapped in place when a filter, tab or Remove Filter changes the sheet (tester 2026-12-21:
     no full page reload); #rreConfig holds what the script needs for this sheet. --}}
<div id="rrePage">
<script type="application/json" id="rreConfig">@json($pageConfig)</script>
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
        @if ($editable && $hasOmr)
            {{-- OMR components: marks come from the verified OMR sheets only on this click (2026-12-30). --}}
            <button type="button" id="rreOmrBtn" class="btn coe-btn-header coe-btn-header--outline" title="Fetch the marks of the verified OMR sheets and save them as a draft">
                <i class="bi bi-cloud-download" aria-hidden="true"></i><span>Fetch OMR Marks</span>
            </button>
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
                {{-- Course / Drive / Subject / Component change what is on the sheet: the page swaps #rrePage in place. --}}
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
                    <a href="{{ route('admin.coe.faculty-result-entry.index', $isCompleted ? ['tab' => 'completed'] : []) }}" id="rreRemoveFilter"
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
                                <th scope="col">Topic</th>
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
                                @endphp
                                <tr data-attendance="{{ $attFilter }}" data-exam-date="{{ $e['exam_day'] ?? '' }}">
                                    <td>{{ $e['code'] }}</td>
                                    @foreach (array_keys($displayColumns) as $field)
                                        <td>{{ ($e['display'][$field] ?? '') !== '' ? $e['display'][$field] : '—' }}</td>
                                    @endforeach
                                    <td>{{ $e['course'] }}</td>
                                    <td>{{ $label }}</td>
                                    <td>{{ $e['topic'] !== '' ? $e['topic'] : '—' }}</td>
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
                                        {{-- Kept short (tester 2026-12-21: slow page; ~3 KB a row): no per-row aria-labels; the
                                             attendance tooltip is on the badge only. --}}
                                        <td><input type="number" inputmode="decimal" min="0" max="{{ $e['max'] }}" step="0.01" class="form-control rre-mark" value="{{ $attAbsent ? '' : $marks }}" data-key="{{ $e['key'] }}" data-student="{{ $e['student'] }}" data-max="{{ $e['max'] }}" data-initial="{{ $attAbsent ? 'AB' : $marks }}" data-absent="{{ $attAbsent ? 1 : 0 }}"@if ($mark?->from_omr && $marks !== '') data-omr="1"@endif placeholder="{{ $attAbsent ? 'Not applicable' : ($attNone ? 'Attendance not marked' : '0 - '.$num($e['max'])) }}" data-no-attendance="{{ $attNone ? 1 : 0 }}"{{ ($attAbsent || $attNone) ? ' disabled' : '' }}></td>
                                        @if ($withRemarks)
                                            <td><input type="text" class="form-control rre-remark" value="{{ $remark }}" maxlength="{{ \App\Services\COE\ResultMarksService::REMARKS_MAX }}" data-initial="{{ $remark }}" placeholder="{{ $attNone ? '' : 'Optional Notes' }}" autocomplete="off"{{ $attNone ? ' disabled' : '' }}></td>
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

</div>{{-- #rrePage --}}
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    var CSRF = { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' };
    var INDEX_URL = @json(route('admin.coe.faculty-result-entry.index'));
    var SAVE_URL = @json(route('admin.coe.faculty-result-entry.save'));
    var OMR_URL = @json(route('admin.coe.faculty-result-entry.omr-marks'));
    var IMPORT_URL = @json(route('admin.coe.faculty-result-entry.import'));

    /* The sheet lives in #rrePage. A filter, a tab, Remove Filter, and the reload after Approve /
       Import fetch the page and swap #rrePage in place (tester 2026-12-21: the whole page reloaded on
       every filter): no sidebar / scripts reload; the grid is built again (initPage). */
    var cfg, dt, dz, importFile;

    function validMark(value, max) {
        value = $.trim(value);
        return value === '' || (/^\d+(\.\d{1,2})?$/.test(value) && parseFloat(value) <= max);
    }

    // Every page of the grid, not only the one on screen.
    function rows() { return dt ? dt.rows().nodes().to$() : $(); }
    function parts($tr) {
        return { mark: $tr.find('.rre-mark'), remark: $tr.find('.rre-remark') };
    }
    // Attendance is read from Attendance Records (COE); Absent there = AB (the server makes it so).
    function isAbsent(p) { return p.mark.attr('data-absent') === '1'; }

    // Typed and not saved.
    function dirty() {
        var any = false;
        rows().each(function () {
            var p = parts($(this));
            if (!p.mark.length || p.mark.attr('data-no-attendance') === '1' || isAbsent(p)) { return; }
            var markChanged = $.trim(p.mark.val()) !== p.mark.attr('data-initial');
            var noteChanged = cfg.withRemarks && p.remark.length && $.trim(p.remark.val()) !== p.remark.attr('data-initial');
            if (markChanged || noteChanged) { any = true; return false; }
        });
        return any;
    }

    function sheetUrl(filters, tab) {
        var url = new URL(INDEX_URL, window.location.href);
        // Other query params of the address (e.g. menu) are kept.
        new URL(window.location.href).searchParams.forEach(function (v, k) {
            if (['course', 'drive', 'subject', 'component', 'tab'].indexOf(k) === -1) { url.searchParams.set(k, v); }
        });
        $.each(filters || {}, function (k, v) { if (v !== '' && v !== null) { url.searchParams.set(k, v); } });
        if (tab === 'completed') { url.searchParams.set('tab', 'completed'); }
        return url.toString();
    }

    function initPage() {
        cfg = JSON.parse(document.getElementById('rreConfig').textContent);
        dt = CoeGrid.init({
            table: '#rreTable',
            title: cfg.title,
            snoCol: false,
            // Rows arrive in OT-code order (A2 before A10), which a text sort would break.
            order: [],
            noSort: cfg.noSort,
            searchToggle: '#rreSearchToggle',
            searchSlot: '#rreDtSearch',
            download: '#rreDownloadExcel',
            pdf: '#rreDownloadPdf',
            print: '#rrePrintBtn',
            colvisGrid: '#rreColumnToggleGrid',
            rowFilters: { '#rreFilterAttendance': 'attendance', '#rreFilterExamDate': 'exam-date' },
            // The column set depends on the display options, so each set keeps its own choice.
            colvisKey: cfg.colvisKey,
            empty: cfg.empty
        });

        importFile = null;
        dz = null;
        if (cfg.editable && $('#rreImportFile').length) {
            dz = CoeGrid.dropzone({
                root: '#rreImportFile',
                accept: new RegExp('\\.(' + cfg.importExtensions.join('|') + ')$', 'i'),
                acceptText: 'Only ' + cfg.importExtensions.map(function (e) { return '.' + e; }).join(', ') + ' files are allowed.',
                maxBytes: cfg.importMaxMb * 1024 * 1024,
                onChange: function (file) { importFile = file; $('#rreImportSubmit').prop('disabled', !file); }
            });
        }
    }

    // Fetch the sheet at url and swap it in. ask: confirm first when there are unsaved marks.
    function load(url, ask) {
        var go = ask && dirty() ? Swal.fire({
            icon: 'warning', title: 'Discard unsaved marks?',
            text: 'Marks you have entered on this sheet are not saved yet. Changing the filter discards them.',
            showCancelButton: true, confirmButtonText: 'Discard and continue', cancelButtonText: 'Stay'
        }).then(function (r) { return r.isConfirmed; }) : $.Deferred().resolve(true).promise();

        return $.when(go).then(function (ok) {
            if (!ok) { restoreFilters(); return; }
            var $page = $('#rrePage');
            $page.find('select, a, button').prop('disabled', true).addClass('disabled');
            $page.find('.programme-dt-panel').css('opacity', .5);
            return $.ajax({ url: url, dataType: 'html' }).done(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('rrePage');
                if (!fresh) { window.location.href = url; return; }   // e.g. sent to login
                // Tear down what lives outside #rrePage: Select2 lists, the grid, open modals.
                $page.find('select').each(function () { if ($(this).data('select2')) { $(this).select2('destroy'); } });
                if (dt) { dt.destroy(); dt = null; }
                $page.find('.modal.show').each(function () { bootstrap.Modal.getOrCreateInstance(this).hide(); });
                $('.modal-backdrop').remove();
                $('body').removeClass('modal-open').css({ overflow: '', paddingRight: '' });
                $page[0].replaceWith(document.importNode(fresh, true));
                history.replaceState(null, '', url);
                initPage();
            }).fail(function () {
                $page.find('select, a, button').prop('disabled', false).removeClass('disabled');
                $page.find('.programme-dt-panel').css('opacity', '');
                restoreFilters();
                Swal.fire({ icon: 'error', title: 'Could not load', text: 'Reload the page and try again.' });
            });
        });
    }

    // Back to the sheet's own values (a cancelled or failed change).
    function restoreFilters() {
        $.each(['course', 'drive', 'subject', 'component'], function (_, k) {
            $('#rreFilterForm select[name="' + k + '"]').val(cfg.filters[k] !== undefined ? String(cfg.filters[k]) : '').trigger('change.select2');
        });
    }

    // A component belongs to one course / subject: changing either starts from All Components.
    $(document).on('change', '#rreFilterForm .rre-filter', function () {
        var next = $.extend({}, cfg.filters);
        next[this.name] = this.value;
        if (this.name !== 'component') { next.component = ''; }
        if (this.name === 'course') { next.drive = ''; }
        load(sheetUrl(next, cfg.tab), true);
    });
    // Pending / Completed and Remove Filter: same, in place.
    $(document).on('click', '#rrePage .coe-tabs a, #rreRemoveFilter', function (e) {
        e.preventDefault();
        load(this.href, true);
    });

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
            var note = cfg.withRemarks ? $.trim(p.remark.val()) : '';
            var noteChanged = cfg.withRemarks && note !== p.remark.attr('data-initial');
            if (value === initial && !noteChanged) { return; }

            var key = p.mark.attr('data-key'), student = p.mark.attr('data-student');
            (marks[key] = marks[key] || {})[student] = value;
            if (cfg.withRemarks) { (remarks[key] = remarks[key] || {})[student] = note; }
        });
        if (bad) {
            Swal.fire({ icon: 'error', title: 'Check the marks', text: bad + ' mark(s) are not valid. Fix the highlighted cells.' });
            return;
        }

        var $btns = $('#rreDraftBtn, #rreApproveBtn').prop('disabled', true);
        var f = cfg.filters;
        $.ajax({
            url: SAVE_URL,
            method: 'POST',
            contentType: 'application/json',
            // JSON, not form fields: a full sheet can pass PHP's max_input_vars.
            data: JSON.stringify({ course: f.course || null, drive: f.drive || null, subject: f.subject || null, component: f.component || null,
                marks: marks, remarks: remarks, approve: approve }),
            headers: CSRF
        }).done(function (res) {
            // Approve: the marks are locked and listed on Completed, with this sheet's filters.
            if (approve) {
                // OTs without attendance stay on Pending: land there when nothing was approved.
                Swal.fire({ icon: res.held ? 'info' : 'success', title: res.approved ? 'Approved' : 'Saved as draft', text: res.message })
                    .then(function () { load(sheetUrl(cfg.filters, res.approved ? 'completed' : 'pending'), false); });
                return;
            }
            // Save as Draft: drafts stay on Pending (still editable), so the sheet stays as it is
            // (filters, search, page); what was sent is now the saved state.
            rows().each(function () {
                var p = parts($(this));
                var value = isAbsent(p) ? 'AB' : $.trim(p.mark.val());
                // A mark typed over an OMR one is the faculty's from now on.
                if (value !== p.mark.attr('data-initial')) { p.mark.attr('data-omr', '0'); }
                p.mark.attr('data-initial', value);
                if (cfg.withRemarks) { p.remark.attr('data-initial', $.trim(p.remark.val())); }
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

    $(document).on('click', '#rreDraftBtn', function () { submit(false); });
    $(document).on('click', '#rreApproveBtn', function () {
        Swal.fire({
            icon: 'question', title: 'Approve marks?',
            text: cfg.approveText,
            showCancelButton: true, confirmButtonText: 'Approve', cancelButtonText: 'Cancel'
        }).then(function (r) { if (r.isConfirmed) { submit(true); } });
    });

    /* Fetch OMR Marks: the verified sheets' scores, read now, for the rows the filters show (every
       page), and saved as a draft at once, so they stay after a reload. Clicking again brings new
       sheets and changed scores. A saved mark that came from a sheet (data-omr, from_omr) is updated, or
       removed when its OT has no verified sheet any more (e.g. the sheet's roll number was corrected to
       another OT), without asking; a typed one only once the faculty says so. Other typed marks are not
       saved here; approved ones are locked. */
    $(document).on('click', '#rreOmrBtn', function () {
        var $btns = $('#rreOmrBtn, #rreDraftBtn, #rreApproveBtn').prop('disabled', true), sheet = cfg;
        var free = function () { $btns.prop('disabled', false); };
        $.ajax({ url: OMR_URL, data: cfg.filters, dataType: 'json', headers: CSRF, cache: false }).done(function (res) {
            if (cfg !== sheet) { return; }   // the sheet was changed meanwhile
            var n = { same: 0, none: 0, over: 0, noAtt: 0, absent: 0, kept: 0, removed: 0, keptNoSheet: 0 }, fill = [], differ = [], gone = [], auto = [];
            dt.rows({ search: 'applied' }).nodes().to$().each(function () {
                var $tr = $(this), p = parts($tr), key = p.mark.attr('data-key');
                if (!p.mark.length || res.columns.indexOf(key) === -1) { return; }
                if (isAbsent(p)) { n.absent++; return; }
                if (p.mark.attr('data-no-attendance') === '1') { n.noAtt++; return; }
                var now = $.trim(p.mark.val());
                // badInput: something is typed that is not a number (val() reads as empty).
                var blank = now === '' && !p.mark[0].validity.badInput;
                var score = (res.scores[key] || {})[p.mark.attr('data-student')];
                if (score === undefined) {
                    var saved = p.mark.attr('data-initial');
                    if (saved !== '' && now !== saved && !blank) {
                        n.keptNoSheet++;   // typed over the saved mark, not saved yet: the faculty's
                    } else if (saved !== '') {
                        (p.mark.attr('data-omr') === '1' ? auto : gone).push({ mark: p.mark, key: key, student: p.mark.attr('data-student'), value: '',
                            code: $.trim($tr.children('td').first().text()), now: p.mark.attr('data-initial') });
                    } else if (blank) { n.none++; }
                    return;
                }
                if (score > parseFloat(p.mark.attr('data-max'))) { n.over++; return; }
                var cell = { mark: p.mark, key: key, student: p.mark.attr('data-student'), value: Number(score).toFixed(2),
                    code: $.trim($tr.children('td').first().text()), now: now };
                if (blank) { fill.push(cell); return; }
                if (parseFloat(now) !== Number(score)) {
                    (p.mark.attr('data-omr') === '1' && now === p.mark.attr('data-initial') ? auto : differ).push(cell);
                    return;
                }
                // Same score: only one typed and not saved yet has to be saved.
                if (now !== p.mark.attr('data-initial')) { fill.push(cell); } else { n.same++; }
            });

            // Lists the cells and asks; true = the first button. No cells: not asked.
            var ask = function (cells, title, intro, line, yes) {
                if (!cells.length) { return $.Deferred().resolve(false).promise(); }
                var $q = $('<div></div>').append($('<p class="mb-2"></p>').text(intro));
                var $ql = $('<ul class="small text-start mb-0" style="max-height:220px;overflow:auto"></ul>').appendTo($q);
                cells.forEach(function (c) { $ql.append($('<li></li>').text(c.code + ': ' + line(c))); });
                return Swal.fire({
                    icon: 'question', title: title.replace('#', cells.length + (cells.length === 1 ? ' mark' : ' marks')),
                    html: $q[0], showCancelButton: true, confirmButtonText: yes, cancelButtonText: 'Keep these marks'
                }).then(function (r) { return r.isConfirmed; });
            };
            $.when(ask(differ, 'Replace # with the OMR score?', 'These marks are not the same as the OMR sheet now:',
                function (c) { return (c.now || 'not a number') + ' → ' + c.value; }, 'Replace')
            ).then(function (replace) {
                if (replace) { fill = fill.concat(differ); } else { n.kept = differ.length; }
                return ask(gone, 'Remove # without an OMR sheet?', 'These OTs have a saved mark but no verified OMR sheet now (for example, the roll number on the sheet was changed):',
                    function (c) { return c.now; }, 'Remove');
            }).then(function (remove) {
                if (cfg !== sheet) { return; }
                if (remove) { fill = fill.concat(gone); } else { n.keptNoSheet += gone.length; }
                fill = fill.concat(auto);
                n.removed = fill.filter(function (c) { return c.value === ''; }).length;
                // Saved marks this changes, named in the message.
                n.changes = fill.filter(function (c) { return c.now !== '' && c.now !== c.value; }).map(function (c) {
                    return c.code + ': ' + (c.value === '' ? c.now + ' removed, no verified OMR sheet now' : c.now + ' → ' + c.value);
                });
                if (!fill.length) { free(); omrDone(0, n); return; }
                var marks = {}, f = cfg.filters;
                fill.forEach(function (c) { (marks[c.key] = marks[c.key] || {})[c.student] = c.value; });
                // The same save as Save as Draft; without remarks, so each row keeps its own.
                $.ajax({
                    url: SAVE_URL, method: 'POST', contentType: 'application/json', headers: CSRF,
                    data: JSON.stringify({ course: f.course || null, drive: f.drive || null, subject: f.subject || null, component: f.component || null,
                        marks: marks, approve: false, omr: true })
                }).done(function () {
                    fill.forEach(function (c) {
                        c.mark.val(c.value).attr({ 'data-initial': c.value, 'data-omr': c.value === '' ? '0' : '1' }).removeClass('is-invalid').attr('title', c.value === '' ? null : 'From the OMR sheet');
                    });
                    omrDone(fill.length - n.removed, n);
                }).fail(function (xhr) {
                    var res = xhr.responseJSON || {}, first = Object.keys(res.errors || {})[0];
                    Swal.fire({ icon: 'error', title: 'OMR marks not saved',
                        text: (first ? res.errors[first] : res.message || 'Could not save the marks.') + ' Nothing was changed.' });
                }).always(free);
            });
        }).fail(function (xhr) {
            free();
            Swal.fire({ icon: 'error', title: 'Could not fetch the OMR marks',
                text: xhr.status === 429 ? 'Too many tries. Wait a minute and try again.' : 'Reload the page and try again.' });
        });
    });

    // What Fetch OMR Marks did, with a count of the rows it left as they were.
    function omrDone(saved, n) {
        var lines = [
            [n.same, 'already up to date'],
            [n.kept, 'kept as entered (different from the OMR sheet)'],
            [n.keptNoSheet, 'kept without a verified OMR sheet'],
            [n.none, 'without a verified OMR sheet'],
            [n.over, 'with an OMR score above the maximum marks (not filled)'],
            [n.noAtt, 'with attendance not marked yet (skipped)'],
            [n.absent, 'absent (skipped)']
        ].filter(function (l) { return l[0] > 0; });
        var $html = $('<div></div>');
        if (saved) { $html.append($('<p class="mb-2"></p>').text('Saved as draft. Check them, then press Approve.')); }
        if ((n.changes || []).length) {
            var $changed = $('<ul class="text-start mb-2" style="max-height:180px;overflow:auto"></ul>').appendTo($html);
            n.changes.forEach(function (t) { $changed.append($('<li></li>').text(t)); });
        }
        if (lines.length) {
            var $list = $('<ul class="small text-start mb-0"></ul>').appendTo($html);
            lines.forEach(function (l) { $list.append($('<li></li>').text(l[0] + (l[0] === 1 ? ' row ' : ' rows ') + l[1])); });
        }
        if (!saved && !lines.length) { $html.text('No row on this sheet is evaluated through OMR with the filters picked.'); }
        Swal.fire({
            icon: 'info',   // not 'success': the global toast shows html as text and closes in 3 s
            title: saved ? saved + (saved === 1 ? ' OMR mark fetched' : ' OMR marks fetched')
                : (n.removed ? n.removed + (n.removed === 1 ? ' mark removed' : ' marks removed') : 'No new OMR marks'),
            html: $html[0]
        });
    }

    // Back to what is saved; nothing is sent.
    $(document).on('click', '#rreResetBtn', function () {
        Swal.fire({
            icon: 'warning', title: 'Reset the data?',
            text: 'Changes you have not saved on this sheet will be discarded.',
            showCancelButton: true, confirmButtonText: 'Reset', cancelButtonText: 'Cancel'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            rows().each(function () {
                var p = parts($(this));
                if (isAbsent(p)) { p.remark.val(p.remark.attr('data-initial')); return; }
                p.mark.val(p.mark.attr('data-initial')).removeClass('is-invalid').attr('title', null);
                p.remark.val(p.remark.attr('data-initial'));
            });
        });
    });

    /* ── Import ──────────────────────────────────────────────────────────── */
    $(document).on('click', '#rreImportSubmit', function () {
        if (!importFile) { return; }
        var $btn = $(this);
        var form = new FormData();
        form.append('file', importFile);
        // Onto this sheet: the same Course / Subject the template came from.
        $.each(cfg.filters, function (k, v) { form.append(k, v); });
        $btn.prop('disabled', true);
        $.ajax({
            url: IMPORT_URL,
            method: 'POST', data: form, processData: false, contentType: false, headers: CSRF
        }).done(function (res) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('rreImportModal')).hide();
            Swal.fire({ icon: 'success', title: 'Imported', text: res.message })
                .then(function () { load(sheetUrl(cfg.filters, 'pending'), false); });
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            var $html = $('<div class="text-start"></div>').append($('<p class="mb-2"></p>').text(res.message || 'Could not import the file.'));
            if ((res.failures || []).length) {
                var $list = $('<ul class="small mb-0 ps-3" style="max-height:220px;overflow:auto"></ul>');
                res.failures.forEach(function (f) { $list.append($('<li></li>').text(f)); });
                $html.append($list);
            }
            Swal.fire({ icon: 'error', title: 'Nothing imported', html: $html[0] });
        }).always(function () { $btn.prop('disabled', !importFile); });
    });

    $(document).on('hidden.bs.modal', '#rreImportModal', function () {
        if (dz) { dz.reset(); }
        importFile = null;
        $('#rreImportSubmit').prop('disabled', true);
    });

    initPage();
});
</script>
@endpush
