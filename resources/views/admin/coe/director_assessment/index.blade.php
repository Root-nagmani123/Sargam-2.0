@extends('admin.layouts.master')

@php
    $num = fn ($v) => \App\Services\COE\ResultMarksService::number($v);
    $two = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
    $isCompleted = $tab === 'completed';
    // One row per OT (tester, 2026-12-03, as the Figma): the service gives one row per OT × Director
    // paper; a drive with two Director papers ("Director Assisment" /75, "… - discussion" /15) listed
    // each OT twice. They are grouped here by drive + subject + OT, with a Director input per paper.
    // Pending shows an OT while any paper of theirs is not sent; Completed while any paper is.
    $groups = [];
    foreach ($rows as $r) {
        $groups[$r['drive_id'].':'.$r['subject_pk'].':'.$r['student']][] = $r;
    }
    $shownGroups = array_values(array_filter($groups, fn ($g) => collect($g)->contains(fn ($r) => $r['sent'] === $isCompleted)));
    $shown = array_merge([], ...array_map(fn ($g) => array_values(array_filter($g, fn ($r) => $r['sent'] === $isCompleted)), $shownGroups));
    $filters = array_filter(['course' => $coursePk, 'drive' => $drivePk, 'subject' => $subjectPk]);
    $tabFilters = $filters + ($isCompleted ? ['tab' => 'completed'] : []);
    $reviewUrl = fn ($r) => route('admin.coe.evaluation-marks.review', $tabFilters + ['key' => $r['key'], 'student' => $r['student']]);
    $editable = ! $isCompleted && $shown !== [];
    // One Director column per paper (component) the shown OTs have: "Director /75" with one
    // paper, "Director · <paper> /75" with several. A paper of the same name on two drives with
    // different maxes keeps one column, each cell giving its own max.
    $directorPapers = [];
    foreach ($shownGroups as $g) {
        foreach ($g as $r) {
            $directorPapers[$r['component']][] = (float) $r['max'];
        }
    }
    $directorPapers = array_map(fn ($maxes) => count(array_unique($maxes)) === 1 ? $maxes[0] : null, $directorPapers);
    $nDir = count($directorPapers);
    $directorHead = fn ($component, $max) => 'Director'.($nDir > 1 ? ' · '.$component : '').($max !== null ? ' /'.$num($max) : '');
    // Figma "Director assessment · Reviewer": Checkbox, Officer trainee, Course / subject, Topic (2026-12-28), Examination,
    // Source / faculty, one column per faculty component (read-only, e.g. "Journaling /50"),
    // Director /max (the TI's), Director remarks, Faculty remarks, Notices, Review status.
    // Send to COE waits for the faculty marks (2026-12-01).
    // Columns come from the rows this tab shows only (tester, 2026-12-02: another drive's
    // component appeared, and a name shared across drives lost its max).
    $facultyComponents = [];
    foreach ($shownGroups as $g) {
        foreach ($g as $row) {
            foreach ($row['faculty'] as $f) {
                $facultyComponents[$f['component']][] = $f['max'];
            }
        }
    }
    $facultyComponents = array_map(fn ($maxes) => count(array_unique($maxes)) === 1 ? (float) $maxes[0] : null, $facultyComponents);
    $nFac = count($facultyComponents);
    $directorCol = 6 + $nFac;
    $noteCol = $directorCol + $nDir;
    $statusCol = $noteCol + 3;
    $noSortCols = array_merge([0, 5], range(6, 5 + $nFac + $nDir), [$noteCol, $noteCol + 1, $statusCol]);
    // A component's cell; absent shows there, on that component (tester, 2026-12-02). With no
    // common max in the header, the cell carries its own ("10.00 / 40").
    $facultyCell = function (?array $f, ?float $headerMax = null) use ($two, $num) {
        return match (true) {
            $f === null => ['—', ''],
            $f['state'] === 'approved' && $f['absent'] => ['Absent', 'is-absent'],
            $f['state'] === 'approved' => [$two($f['value']).($headerMax === null ? ' / '.$num($f['max']) : ''), 'is-done'],
            ! $f['over'] => ['Exam not over', ''],
            $f['state'] === 'draft' => ['Draft', 'is-waiting'],
            default => ['Not entered', 'is-waiting'],
        };
    };
    $plural = fn ($n, $word) => $n.' '.$word.($n === 1 ? '' : 's');
    $initials = fn ($name) => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $emptyState = $isCompleted
        ? ['title' => 'Nothing Sent to COE Yet', 'zeroTitle' => 'No Records Found', 'text' => 'Director assessments you send to COE show here.']
        : ['title' => 'No Director Assessment to Review', 'zeroTitle' => 'No Records Found', 'text' => 'OTs show here once a Director Assessment drive is approved by its Course Coordinator and its Director component\'s exam date has passed. Only OTs with a roll number and a Unique Participant Code for the subject are listed.'];
@endphp

@section('title', 'Evaluation & Marks')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@include('admin.coe.director_assessment.styles')
<style>
.da-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin: 4px 0 16px; }
.da-head__title { margin: 0; font-size: 1.0625rem; font-weight: 600; color: var(--da-ink); }
.da-head__sub { margin: 2px 0 0; font-size: .8125rem; color: var(--da-muted); }
.coe-page .da-table thead th { background: #e9eaec; color: #1d2939; font-size: .8125rem; font-weight: 600; white-space: nowrap; vertical-align: middle; }
.coe-page .da-table tbody td { font-size: .8125rem; vertical-align: middle; }
.coe-page .da-table th:last-child,
.coe-page .da-table td:last-child { text-align: left; }
.coe-page .da-table tbody tr.is-picked > * { background: var(--da-tint) !important; }
.da-ot { display: flex; align-items: center; gap: 10px; min-width: 170px; }
.da-ot__name { font-weight: 600; color: var(--da-ink); line-height: 1.2; }
.da-ot__code { font-size: .75rem; color: var(--da-muted); }
.da-course { min-width: 150px; max-width: 190px; font-size: .75rem; color: #344054; line-height: 1.35; }
.da-att { display: block; font-weight: 600; font-size: .75rem; margin-top: 2px; }
.da-mark { width: 84px; font-size: .8125rem; }
.da-mark.is-saved, .da-note.is-saved { border-color: var(--coe-success); }
.da-note { min-width: 190px; font-size: .8125rem; resize: vertical; }
.da-note-text { min-width: 160px; max-width: 240px; color: #344054; }
.da-notes { display: flex; flex-direction: column; gap: 2px; font-size: .75rem; white-space: nowrap; }
.da-remark { min-width: 150px; max-width: 220px; color: #344054; }
.da-notice { color: var(--coe-brand); font-weight: 600; text-decoration: none; }
.da-status { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; min-width: 120px; }
.da-status__label { font-size: .75rem; color: #475467; }
.da-status__label--sent { color: #067647; font-weight: 600; }
.da-fac { min-width: 72px; font-size: .8125rem; color: #344054; white-space: nowrap; }
.da-fac.is-waiting { color: #b54708; font-size: .75rem; }
.da-fac.is-absent { color: #b42318; font-weight: 600; }
.da-absent-note { display: block; margin-top: 3px; font-size: .6875rem; color: #b42318; }
.da-src { min-width: 110px; font-size: .8125rem; color: #344054; }
.da-src__who { display: block; font-size: .75rem; color: var(--da-muted); }
.da-att--absent { color: #b42318; }
.da-status__label--wait { color: #b54708; font-weight: 600; }
.da-review-btn { padding: 5px 10px; border-radius: 6px; background: var(--da-tint); color: var(--coe-brand); font-size: .8125rem; font-weight: 600; text-decoration: none; white-space: nowrap; }
.da-review-btn:hover { background: #d9e3f5; color: var(--coe-brand); }
.da-foot-note { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-top: 12px; font-size: .75rem; color: var(--da-muted); }
.coe-page .da-approve { min-width: 112px; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="Evaluation & Marks" :showBack="false"
                 :items="['Setup', 'COE', 'Examination Management', 'Evaluation & Marks']">
        @if ($editable)
            <button type="button" id="daApproveBtn" class="btn coe-btn-header da-approve"
                    title="Send the ticked OTs' Director assessment to COE">
                <span>Approve</span>
            </button>
        @endif
    </x-breadcrum>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Review status">
            <a href="{{ route('admin.coe.evaluation-marks.index', $filters) }}"
               class="coe-tab {{ $isCompleted ? '' : 'is-active' }}" @unless ($isCompleted) aria-current="page" @endunless>Pending: {{ $pendingCount }}</a>
            <a href="{{ route('admin.coe.evaluation-marks.index', $filters + ['tab' => 'completed']) }}"
               class="coe-tab {{ $isCompleted ? 'is-active' : '' }}" @if ($isCompleted) aria-current="page" @endif>Completed: {{ $completedCount }}</a>
        </nav>
        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            @include('admin.coe.partials.download_menu', ['prefix' => 'da'])
            <button type="button" id="daPrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            @include('admin.coe.partials.print_brand')
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3 programme-dt-toolbar coe-toolbar">
                <form method="GET" action="{{ route('admin.coe.evaluation-marks.index') }}" id="daFilterForm"
                      class="d-flex flex-wrap align-items-center gap-3">
                    @if ($isCompleted)
                        <input type="hidden" name="tab" value="completed">
                    @endif
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="course" class="form-select da-filter" aria-label="Course Name">
                            <option value="">All Courses</option>
                            @foreach ($courses as $pk => $name)
                                <option value="{{ $pk }}" @selected($pk === $coursePk)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="drive" class="form-select da-filter" aria-label="Examination">
                            <option value="">All Examinations</option>
                            @foreach ($drives as $id => $name)
                                <option value="{{ $id }}" @selected($id === $drivePk)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="subject" class="form-select da-filter" aria-label="Subject">
                            <option value="">All Subjects</option>
                            @foreach ($subjects as $pk => $name)
                                <option value="{{ $pk }}" @selected($pk === $subjectPk)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($filters)
                        <a href="{{ route('admin.coe.evaluation-marks.index', $isCompleted ? ['tab' => 'completed'] : []) }}"
                           class="btn da-remove-filter">Remove Filter</a>
                    @endif
                </form>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#daColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="daDtSearch" class="programme-dt-search d-none" data-dt-search-for="daTable"></div>
                    <button type="button" id="daSearchToggle" class="coe-search-toggle"
                            aria-controls="daDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            @unless ($canSave)
                <div class="alert alert-danger py-2 mb-3" role="alert">
                    Saving is off on this server: the database has no <code>coe_evaluation_marks.remarks</code>
                    column yet, which holds the Director's remarks. Ask the DBA to add it.
                </div>
            @endunless
            <div class="da-head">
                <div>
                    <h2 class="da-head__title">Director assessment · Reviewer</h2>
                    <p class="da-head__sub">
                        @if ($isCompleted)
                            Sent to COE · locked. Open the OT profile to see the full review.
                        @else
                            Quick-enter director marks · Open the OT profile for full review and COE submission
                        @endif
                    </p>
                </div>
                <div class="da-seg" role="group" aria-label="View">
                    <span class="da-seg__btn is-active" aria-current="page">Table view</span>
                    @if ($shown)
                        <a class="da-seg__btn" id="daProfileView" href="{{ $reviewUrl($shown[0]) }}">OT profile</a>
                    @else
                        <span class="da-seg__btn is-disabled" aria-disabled="true">OT profile</span>
                    @endif
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="daTable" class="table align-middle mb-0 w-100 programme-dt-table coe-table--no-sno da-table">
                        <thead>
                            <tr>
                                <th scope="col" class="coe-col-check">
                                    @if ($editable)
                                        <input type="checkbox" class="form-check-input" id="daCheckAll" aria-label="Select all OTs">
                                    @endif
                                </th>
                                <th scope="col">Officer trainee</th>
                                <th scope="col">Course /<br>subject</th>
                                <th scope="col">Topic</th>
                                <th scope="col">Examination</th>
                                <th scope="col">Source /<br>faculty</th>
                                @foreach ($facultyComponents as $component => $componentMax)
                                    <th scope="col" title="Faculty marks (read-only)">{{ $component }}@if ($componentMax !== null)<br>/{{ $num($componentMax) }}@endif</th>
                                @endforeach
                                @foreach ($directorPapers as $component => $paperMax)
                                    <th scope="col" class="da-dir-head">{!! str_replace([' · ', ' /'], ['<br>', '<br>/'], e($directorHead($component, $paperMax))) !!}</th>
                                @endforeach
                                <th scope="col">Director remarks</th>
                                <th scope="col">Faculty remarks</th>
                                <th scope="col">Notices</th>
                                <th scope="col">Review status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($shownGroups as $g)
                                @php
                                    $r = $g[0];
                                    $byPaper = collect($g)->keyBy('component');
                                    // This tab's papers of the OT (Pending: not sent; Completed: sent).
                                    $here = array_values(array_filter($g, fn ($p) => $p['sent'] === $isCompleted));
                                    $open = array_values(array_filter($g, fn ($p) => ! $p['sent']));
                                    $notes = $r['notices'] + $r['memos'];
                                    // The OT's faculty marks over all their papers (each paper's row has
                                    // the plain components and its own faculty-evaluated paper).
                                    $faculty = collect($g)->pluck('faculty')->flatten(1)->unique('component')->values();
                                    $sources = collect($g)->pluck('sources')->flatten()->unique()->values()->all();
                                    $evaluators = collect($g)->pluck('evaluators')->flatten()->unique()->values()->all();
                                    $facultyRemarks = collect($g)->pluck('faculty_remarks')->flatten()->unique()->values()->all();
                                    // One Director remarks box for the OT, saved to each paper.
                                    $groupNote = collect($here)->pluck('note')->filter(fn ($n) => $n !== '')->unique()->implode(' · ');
                                    $waitingOn = collect($open)->reject(fn ($p) => $p['faculty_ready'])
                                        ->map(fn ($p) => \App\Services\COE\DirectorAssessmentService::facultyWaiting($p))->filter()->unique()->implode(', ');
                                    $sentCount = count($g) - count($open);
                                    $reviewRow = $here[0] ?? $r;
                                @endphp
                                <tr data-student="{{ $r['student'] }}">
                                    <td class="coe-col-check">
                                        @if ($editable)
                                            <input type="checkbox" class="form-check-input da-check"
                                                   aria-label="Select {{ $r['name'] }} ({{ $r['code'] }})">
                                        @endif
                                    </td>
                                    <td>
                                        <div class="da-ot">
                                            @include('admin.coe.director_assessment.avatar', ['photo' => $r['photo'], 'name' => $r['name'], 'size' => 32, 'initials' => $initials($r['name'])])
                                            <div>
                                                <div class="da-ot__name">{{ $r['name'] }}</div>
                                                <div class="da-ot__code">{{ $r['sno'] }} · {{ $r['code'] }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="da-course">
                                            {{ $r['course'] }}
                                            <span class="da-att">{{ $r['subject'] }}</span>
                                        </div>
                                    </td>
                                    {{-- The faculty components' topics (the Director row has none). --}}
                                    <td><div class="da-course">{{ implode(' · ', \App\Services\COE\ResultMarksService::topicLines($faculty)) ?: '—' }}</div></td>
                                    <td><div class="da-course">{{ $r['drive'] }}</div></td>
                                    <td>
                                        <div class="da-src">
                                            {{ $sources ? implode(', ', $sources) : '—' }}
                                            <span class="da-src__who">{{ $evaluators ? implode(', ', $evaluators) : '-' }}</span>
                                        </div>
                                    </td>
                                    @foreach ($facultyComponents as $component => $componentMax)
                                        @php [$value, $state] = $facultyCell($faculty->firstWhere('component', $component), $componentMax); @endphp
                                        <td><div class="da-fac {{ $state }}">{{ $value }}</div></td>
                                    @endforeach
                                    @foreach ($directorPapers as $component => $paperMax)
                                        @php
                                            $p = $byPaper[$component] ?? null;
                                            // A faculty-evaluated paper opens for review only once its faculty approved it.
                                            $locked = $p && $p['reviewed'] && ! ($p['mark']?->awaitsReview());
                                            $ownMax = $p && $paperMax === null ? ' / '.$num($p['max']) : '';
                                        @endphp
                                        <td>
                                            @if ($p === null)
                                                <span class="da-fac">—</span>
                                            @elseif ($p['sent'])
                                                <span class="fw-semibold">{{ $p['absent'] && $p['marks'] === null ? 'AB' : $two($p['marks']) }}{{ $ownMax }}</span>
                                                <i class="bi bi-lock-fill text-muted small" title="Sent to COE" aria-hidden="true"></i>
                                            @elseif ($isCompleted)
                                                <span class="da-fac is-waiting" title="Still on Pending">Pending</span>
                                            @else
                                                <input type="text" inputmode="decimal" class="form-control form-control-sm da-mark"
                                                       value="{{ $two($p['marks']) }}" data-initial="{{ $two($p['marks']) }}"
                                                       data-key="{{ $p['key'] }}" data-paper="{{ $component }}"
                                                       data-note-initial="{{ $p['note'] }}"
                                                       data-ready="{{ $p['faculty_ready'] ? 1 : 0 }}"
                                                       data-waiting="{{ \App\Services\COE\DirectorAssessmentService::facultyWaiting($p) }}"
                                                       data-max="{{ $p['max'] }}" data-absent="{{ $p['reviewed'] && $p['absent'] ? 1 : 0 }}"
                                                       placeholder="0–{{ $num($p['max']) }}" autocomplete="off"
                                                       @disabled($locked) @if ($locked) title="Opens once the faculty approve this mark on Result Entry" @endif
                                                       aria-label="Director marks ({{ $component }}) of {{ $r['name'] }} ({{ $r['code'] }}), out of {{ $num($p['max']) }}">
                                                @if ($p['reviewed'] && $p['absent'])
                                                    <span class="da-absent-note">Absent (faculty): marks optional</span>
                                                @endif
                                            @endif
                                        </td>
                                    @endforeach
                                    <td>
                                        @if ($isCompleted)
                                            <div class="da-note-text">{{ $groupNote !== '' ? $groupNote : '—' }}</div>
                                        @else
                                            @php $noteLocked = collect($open)->every(fn ($p) => $p['reviewed'] && ! ($p['mark']?->awaitsReview())); @endphp
                                            <textarea class="form-control form-control-sm da-note" rows="1" maxlength="{{ $remarksMax }}" @disabled($noteLocked)
                                                      data-initial="{{ $groupNote }}" placeholder="Director's remarks"
                                                      aria-label="Director remarks of {{ $r['name'] }} ({{ $r['code'] }})">{{ $groupNote }}</textarea>
                                        @endif
                                    </td>
                                    <td><div class="da-remark">{{ $facultyRemarks ? implode(' · ', $facultyRemarks) : '—' }}</div></td>
                                    <td data-order="{{ $notes }}">
                                        <div class="da-notes" title="Notices and memos on record">
                                            @if ($notes)
                                                <a class="da-notice" href="{{ $reviewUrl($reviewRow) }}#da-notices">{{ $plural($r['notices'], 'Notice') }}</a>
                                                <a class="da-notice" href="{{ $reviewUrl($reviewRow) }}#da-notices">{{ $plural($r['memos'], 'Memo') }}</a>
                                            @else
                                                <span>0 Notices</span><span>0 Memos</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="da-status">
                                            @if ($open === [])
                                                <span class="da-status__label da-status__label--sent">Sent to COE</span>
                                            @elseif ($waitingOn !== '')
                                                <span class="da-status__label da-status__label--wait" title="{{ $waitingOn }}">Waiting for faculty marks</span>
                                            @elseif (collect($open)->contains('reviewed', true))
                                                <span class="da-status__label">Faculty approved · review</span>
                                            @elseif (collect($open)->contains(fn ($p) => $p['mark'] !== null))
                                                <span class="da-status__label">Draft saved</span>
                                            @else
                                                <span class="da-status__label">Pending Review</span>
                                            @endif
                                            @if ($sentCount > 0 && $open !== [])
                                                <span class="da-status__label da-status__label--sent">{{ $sentCount }} of {{ count($g) }} sent to COE</span>
                                            @endif
                                            <a class="da-review-btn" href="{{ $reviewUrl($reviewRow) }}">Review profile</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="daTable"></div>
            </div>

            @if ($shown)
                <div class="da-foot-note">
                    <span>{{ count($shownGroups) }} OTs · {{ $coursePk ? ($courses[$coursePk] ?? '') : 'All courses' }} &nbsp;|&nbsp; Faculty marks → Director assessment (TI) → COE</span>
                    <span>Only OTs with a roll number and a Unique Participant Code for the subject are listed</span>
                </div>
            @endif
        </div>
    </div>
</div>

@include('admin.coe.partials.colvis_modal', ['id' => 'daColumnVisibilityModal', 'grid' => 'daColumnToggleGrid'])
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    var CSRF = { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' };
    var SAVE_URL = @json(route('admin.coe.evaluation-marks.save'));

    var dt = CoeGrid.init({
        table: '#daTable',
        title: @json('Evaluation & Marks - Director Assessment' . ($coursePk ? ' - ' . $courses[$coursePk] : '') . ($subjectPk ? ' - ' . $subjects[$subjectPk] : '')),
        snoCol: false,
        // Rows arrive in drive, subject and OT-code order (A2 before A10).
        order: [],
        noSort: @json($noSortCols),
        exclude: [0],
        rowCheck: '.da-check',
        searchToggle: '#daSearchToggle',
        searchSlot: '#daDtSearch',
        download: '#daDownloadExcel',
        pdf: '#daDownloadPdf',
        print: '#daPrintBtn',
        colvisGrid: '#daColumnToggleGrid',
        // The faculty component columns vary with the filter: the key carries their names.
        colvisKey: @json('coeDirectorAssessment:hiddenColumns:v7:'.md5(implode('|', array_keys($facultyComponents)).'#'.implode('|', array_keys($directorPapers)))),
        empty: @json($emptyState)
    });

    // Course / Examination / Subject change the table, so they reload it; a wider filter
    // clears the narrower ones (their lists depend on it).
    $('.da-filter').on('change', function () {
        var $f = $('#daFilterForm');
        if (this.name === 'course') { $f.find('select[name="drive"]').val(''); }
        if (this.name !== 'subject') { $f.find('select[name="subject"]').val(''); }
        $f.find('select').each(function () { if (!this.value) { this.disabled = true; } });
        $f.submit();
    });

    if (!$('#daApproveBtn').length) { return; }

    function rows() { return dt.rows().nodes().to$(); }
    // One row per OT, one .da-mark per Director paper (data-key); a cell is "key|student".
    function cellOf($in) { return $in.attr('data-key') + '|' + $in.closest('tr').attr('data-student'); }
    function validMark(value, max) {
        value = $.trim(value);
        return value === '' || (/^\d+(\.\d{1,2})?$/.test(value) && parseFloat(value) <= max);
    }

    // Ticked rows: highlighted, as in the Figma; OT profile opens the first ticked one.
    function syncPicked() {
        rows().each(function () {
            $(this).toggleClass('is-picked', $(this).find('.da-check').prop('checked'));
        });
        var $first = rows().filter('.is-picked').first();
        if ($first.length) {
            $('#daProfileView').attr('href', $first.find('.da-review-btn').attr('href'));
        }
    }
    $(document).on('change', '.da-check', syncPicked);
    $('#daCheckAll').on('change', function () {
        // Only the rows the search leaves.
        dt.rows({ search: 'applied' }).nodes().to$().find('.da-check').prop('checked', this.checked);
        syncPicked();
    });

    // Quick entry: a mark is saved as a draft as soon as it is typed and left.
    $(document).on('input', '.da-mark', function () {
        var $in = $(this), bad = !validMark($in.val(), parseFloat($in.data('max')));
        $in.removeClass('is-saved').toggleClass('is-invalid', bad)
            .attr('title', bad ? 'Enter marks from 0 to ' + $in.data('max') + ' (up to 2 decimals)' : null);
    });
    $(document).on('change', '.da-mark', function () {
        var $in = $(this), $tr = $in.closest('tr'), value = $.trim($in.val());
        if (!validMark(value, parseFloat($in.data('max'))) || value === $in.attr('data-initial')) { return; }
        var marks = {};
        (marks[$in.attr('data-key')] = {})[$tr.attr('data-student')] = value;
        $.ajax({ url: SAVE_URL, method: 'POST', contentType: 'application/json', headers: CSRF,
                 data: JSON.stringify({ marks: marks }) })
            .done(function () {
                $in.attr('data-initial', value).addClass('is-saved').attr('title', 'Saved as draft');
                if (value !== '') { $tr.find('.da-status__label').not('.da-status__label--wait').text('Draft saved'); }
            })
            .fail(function (xhr) {
                var res = xhr.responseJSON || {};
                $in.addClass('is-invalid').attr('title', res.message || 'Could not save.');
                Swal.fire({ icon: 'error', title: 'Not saved', text: res.message || 'Could not save the marks.' });
            });
    });

    // Director remarks on the list: saved as a draft when left, like the marks.
    $(document).on('change', '.da-note', function () {
        var $in = $(this), $tr = $in.closest('tr'), value = $.trim($in.val());
        if (value === $in.attr('data-initial')) { return; }
        // Saved to each open paper of the OT whose faculty mark is in (a reviewed paper
        // still waiting for its faculty takes nothing yet).
        var remarks = {}, student = $tr.attr('data-student');
        $tr.find('.da-mark').not(':disabled').each(function () {
            (remarks[$(this).attr('data-key')] = remarks[$(this).attr('data-key')] || {})[student] = value;
        });
        if ($.isEmptyObject(remarks)) { return; }
        $.ajax({ url: SAVE_URL, method: 'POST', contentType: 'application/json', headers: CSRF,
                 data: JSON.stringify({ remarks: remarks }) })
            .done(function () {
                $in.attr('data-initial', value).removeClass('is-invalid').addClass('is-saved').attr('title', 'Saved as draft');
                $tr.find('.da-mark').not(':disabled').attr('data-note-initial', value);
                $tr.find('.da-status__label').not('.da-status__label--wait').text('Draft saved');
            })
            .fail(function (xhr) {
                var res = xhr.responseJSON || {};
                $in.addClass('is-invalid').attr('title', res.message || 'Could not save.');
                Swal.fire({ icon: 'error', title: 'Not saved', text: res.message || 'Could not save the remarks.' });
            });
    });

    // Approve: send the ticked OTs to COE. Each needs marks and remarks (typed on the list
    // or in the OT profile), and every faculty mark of the OT approved. Ticked OTs without
    // remarks can be given one common remark in the confirm dialog.
    // Select all (e.g. on All Courses) ticks every OT the filters leave, on every page: OTs still
    // waiting for faculty marks, or without Director marks, are left out and named, and the
    // rest are sent (tester, 2026-12-03: one such OT used to stop the whole Approve).
    function otName($tr) { return $.trim($tr.find('.da-ot__name').text()) + ' (' + $.trim($tr.find('.da-ot__code').text()) + ')'; }
    function nameList(title, items) {
        var $ul = $('<ul class="small text-start mb-2 ps-3" style="max-height:160px;overflow:auto"></ul>');
        $.each(items, function (_, t) { $ul.append($('<li></li>').text(t)); });
        return $('<div></div>').append($('<p class="mb-1 small fw-semibold text-start"></p>').text(title)).append($ul);
    }
    // With several Director papers, name the paper too.
    var MANY_PAPERS = $('#daTable thead .da-dir-head').length > 1;
    function paperLabel($in) { return MANY_PAPERS ? ' · ' + $in.attr('data-paper') : ''; }
    $('#daApproveBtn').on('click', function () {
        var $ticked = rows().filter(function () { return $(this).find('.da-check').prop('checked'); });
        if (!$ticked.length) {
            Swal.fire({ icon: 'info', title: 'Select OTs', text: 'Tick the OTs whose Director assessment you want to send to COE.' });
            return;
        }
        var bad = $ticked.find('.da-mark').filter(function () { return !validMark($(this).val(), parseFloat($(this).data('max'))); }).length;
        if (bad) {
            Swal.fire({ icon: 'error', title: 'Check the marks', text: bad + ' mark(s) are not valid. Fix the highlighted cells.' });
            return;
        }
        // Each paper of a ticked OT on its own: sent when its faculty marks are approved and it
        // has Director marks (or the faculty's Absent); the others stay on Pending, named.
        var waiting = [], noMarks = [], $send = $(), otCount = 0;
        $ticked.each(function () {
            var $tr = $(this), took = false;
            $tr.find('.da-mark').each(function () {
                var $in = $(this), label = otName($tr) + paperLabel($in);
                if ($in.attr('data-ready') !== '1') {
                    waiting.push(label + ($in.attr('data-waiting') ? ': ' + $in.attr('data-waiting') : ''));
                } else if ($.trim($in.val()) === '' && $in.attr('data-absent') !== '1') {
                    noMarks.push(label);
                    $in.addClass('is-invalid').attr('title', 'Enter the Director marks');
                } else {
                    $send = $send.add($in);
                    took = true;
                }
            });
            if (took) { otCount++; }
        });
        var $skipped = $('<div></div>');
        if (waiting.length) {
            $skipped.append(nameList(waiting.length + ' waiting for faculty marks (approve them on Result Entry first):', waiting));
        }
        if (noMarks.length) {
            $skipped.append(nameList(noMarks.length + ' without Director marks (enter them in the highlighted cells):', noMarks));
        }
        if (!$send.length) {
            Swal.fire({ icon: 'info', title: 'Nothing can be sent yet',
                        html: $('<div></div>').append($('<p class="mb-2"></p>').text('None of the ticked OTs is ready to send to COE.')).append($skipped)[0] });
            return;
        }
        var noNote = $send.closest('tr').filter(function () { return $.trim($(this).find('.da-note').val()) === ''; }).length;
        var text = 'The Director assessment of ' + otCount + ' OT(s) will be locked and sent to COE. It cannot be changed afterwards.';
        if (noNote) {
            text += ' ' + noNote + ' of them have no remarks: enter remarks for them below (each keeps its own if it has one).';
        }
        var $html = $('<div></div>').append($('<p class="mb-2"></p>').text(text));
        if (waiting.length || noMarks.length) {
            $html.append($('<p class="mb-1 small text-start"></p>').text('Not sent this time (they stay on Pending):')).append($skipped);
        }
        var dialog = { icon: 'question', title: 'Send to COE?', html: $html[0],
                       showCancelButton: true, confirmButtonText: 'Send ' + otCount + ' to COE', cancelButtonText: 'Cancel' };
        if (noNote) {
            dialog.input = 'textarea';
            dialog.inputPlaceholder = "Director's remarks";
            dialog.inputAttributes = { maxlength: {{ $remarksMax }}, 'aria-label': "Director's remarks" };
            dialog.inputValidator = function (v) { return $.trim(v) === '' ? 'Enter the remarks, or type them per OT in the Director remarks column.' : null; };
        }
        Swal.fire(dialog).then(function (r) {
            if (!r.isConfirmed) { return; }
            var common = noNote ? $.trim(r.value || '') : '';
            var marks = {}, remarks = {}, send = [];
            $send.each(function () {
                var $in = $(this), $tr = $in.closest('tr'), key = $in.attr('data-key'), student = $tr.attr('data-student');
                var note = $.trim($tr.find('.da-note').val());
                send.push(cellOf($in));
                if ($.trim($in.val()) !== $in.attr('data-initial')) {
                    (marks[key] = marks[key] || {})[student] = $.trim($in.val());
                }
                if (note === '' && common !== '') { note = common; }
                if (note !== ($in.attr('data-note-initial') || '')) {
                    (remarks[key] = remarks[key] || {})[student] = note;
                }
            });
            var $btn = $('#daApproveBtn').prop('disabled', true);
            $.ajax({ url: SAVE_URL, method: 'POST', contentType: 'application/json', headers: CSRF,
                     data: JSON.stringify({ marks: marks, remarks: remarks, send: send }) })
                .done(function (res) {
                    Swal.fire({ icon: 'success', title: 'Sent to COE', text: res.message }).then(function () { window.location.reload(); });
                })
                .fail(function (xhr) {
                    var res = xhr.responseJSON || {}, $list = $('<ul class="small text-start mb-0 ps-3" style="max-height:220px;overflow:auto"></ul>');
                    $.each(res.errors || {}, function (c, message) {
                        $list.append($('<li></li>').text(message));
                        var $hit = rows().find('.da-mark').filter(function () { return cellOf($(this)) === c; });
                        $hit.add($hit.closest('tr').find('.da-note')).addClass('is-invalid').attr('title', message);
                    });
                    var $html = $('<div></div>').append($('<p class="mb-2"></p>').text('Nothing was sent. ' + (res.message || '')));
                    if ($list.children().length > 1) { $html.append($list); }
                    Swal.fire({ icon: 'error', title: 'Not sent', html: $html[0] });
                })
                .always(function () { $btn.prop('disabled', false); });
        });
    });
});
</script>
@endpush
