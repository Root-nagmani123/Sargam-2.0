@extends('admin.layouts.master')

@section('title', 'OT/ Participants List')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
<style>
    .ot-list-page .sl-filter-select {
        width: 200px; flex: 0 0 auto; height: 40px; border-radius: 8px;
        font-size: 0.9375rem; color: #344054;
        padding: 0.5rem 2.25rem 0.5rem 0.875rem; background-position: right 0.75rem center;
    }
    .ot-list-page .sl-filter-item { display: inline-flex; align-items: center; }
    .ot-list-page .sl-filter-select:focus { border-color: #004384; box-shadow: 0 0 0 3px rgba(0, 67, 132, 0.12); }
    .ot-list-page .sl-daterange-wrap { position: relative; }
    .ot-list-page .sl-daterange-input {
        width: 220px; height: 40px; padding: 1.05rem 0.875rem 0.15rem; cursor: pointer;
        background-image: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 0.85rem;
    }
    .ot-list-page .sl-daterange-label { position: absolute; top: 4px; left: 0.875rem; font-size: 0.68rem; color: #667085; pointer-events: none; }

    .ot-list-page .sl-toolbar-btn {
        height: 40px; display: inline-flex; align-items: center; gap: 0.5rem; padding: 0 1.1rem;
        font-size: 0.9375rem; font-weight: 500; color: #004384; border: 1px solid #d0d5dd; border-radius: 8px; background: #fff;
    }
    .ot-list-page .sl-toolbar-btn:hover { background: #f9fafb; }
    .ot-list-page .sl-toolbar-btn i { font-size: 1rem; line-height: 1; }

    .ot-list-page .sl-table-shell { position: relative; }
    .ot-list-page .sl-table-loading {
        position: absolute; inset: 0; background: rgba(255, 255, 255, 0.74);
        display: none; align-items: center; justify-content: center; z-index: 30; backdrop-filter: blur(1px);
    }
    .ot-list-page .sl-table-loading.is-active { display: flex; }
    .ot-list-page .sl-table-loading-card {
        display: inline-flex; align-items: center; gap: 0.65rem; padding: 0.7rem 0.95rem;
        border: 1px solid #d0d5dd; border-radius: 10px; background: #fff;
        box-shadow: 0 8px 22px rgba(16, 24, 40, 0.12); color: #344054; font-weight: 600; font-size: 0.9rem;
    }

    .ot-list-page .programme-dt-table tbody td a.sl-count,
    .ot-list-page .programme-dt-table tbody td span.sl-count {
        color: #004384; font-weight: 600; text-decoration: none; white-space: wrap;
    }
    .ot-list-page .programme-dt-table tbody td a.sl-count:hover { text-decoration: underline; cursor: pointer; }
    .ot-list-page .programme-dt-table tbody td span.sl-count:hover { text-decoration: underline; cursor: default; }

    .ot-list-page .programme-dt-table { width: 100% !important; }
    .ot-list-page .programme-dt-table th,
    .ot-list-page .programme-dt-table td { white-space: nowrap; }
    /* Headers dark so they read clearly (bold comes from sargam-app.css). */
    .ot-list-page .programme-dt-table thead th { color: #1d2939 !important; }
    .ot-list-page .programme-dt-table th:nth-child(1), .ot-list-page .programme-dt-table td:nth-child(1) { min-width: 70px; }
    .ot-list-page .programme-dt-table th:nth-child(2), .ot-list-page .programme-dt-table td:nth-child(2) { min-width: 120px; }
    .ot-list-page .programme-dt-table th:nth-child(3), .ot-list-page .programme-dt-table td:nth-child(3) { min-width: 200px; }

    /* Action column trigger — a link-styled button so the grid keeps its light look. */
    .ot-list-page .ot-add-comment-btn {
        display: inline-flex; align-items: center; gap: 0.35rem;
        border: 0; background: none; padding: 0; color: #004384;
        font-size: 0.8125rem; font-weight: 600; line-height: 1.25; text-align: left;
        white-space: normal; max-width: 8.5rem; cursor: pointer;
    }
    .ot-list-page .ot-add-comment-btn:hover { text-decoration: underline; }
    .ot-list-page .ot-add-comment-btn i { font-size: 1rem; flex: 0 0 auto; }
    .ot-list-page .ot-add-comment-btn:focus-visible { outline: 2px solid #004384; outline-offset: 2px; }

    .ot-comment-modal .form-label { font-weight: 600; font-size: 0.875rem; color: #344054; }
    .ot-comment-modal .req { color: #d92d20; }
    .ot-comment-modal .form-control:disabled,
    .ot-comment-modal .form-select:disabled { background-color: #eaecf0; }

    .ot-list-page .sl-dt-scroll-host { overflow-x: auto; overflow-y: visible; }
    .ot-list-page .programme-dt-table { overflow: visible !important; }
    .ot-list-page .programme-dt-table { --sl-pin-left-0: 0px; --sl-pin-left-1: 70px; --sl-pin-left-2: 190px; }
    .ot-list-page .programme-dt-table thead th:nth-child(-n+3),
    .ot-list-page .programme-dt-table tbody td:nth-child(-n+3) { position: sticky; }
    .ot-list-page .programme-dt-table thead th:nth-child(-n+3) { z-index: 6; background: #f2f4f7 !important; }
    .ot-list-page .programme-dt-table tbody td:nth-child(-n+3) { z-index: 3; background: #fff; }
    .ot-list-page .programme-dt-table tbody tr:hover td:nth-child(-n+3) { background: #f7fafc; }
    .ot-list-page .programme-dt-table th:nth-child(1), .ot-list-page .programme-dt-table td:nth-child(1) { left: var(--sl-pin-left-0); }
    .ot-list-page .programme-dt-table th:nth-child(2), .ot-list-page .programme-dt-table td:nth-child(2) { left: var(--sl-pin-left-1); }
    .ot-list-page .programme-dt-table th:nth-child(3), .ot-list-page .programme-dt-table td:nth-child(3) { left: var(--sl-pin-left-2); }
    .ot-list-page .programme-dt-table th:nth-child(3), .ot-list-page .programme-dt-table td:nth-child(3) { box-shadow: 1px 0 0 #e5e7eb; }

    /* Cadre / House view toggle — same visual weight as the status pills. */
    .ot-list-page .ot-view-btn {
        display: inline-flex; align-items: center; gap: 0.45rem;
        background: #fff; border: 1px solid #d0d5dd; border-radius: 0.25rem;
        padding: 0.5rem 1.15rem; font-size: 0.875rem; font-weight: 600; color: #475467;
    }
    .ot-list-page .ot-view-btn i { font-size: 1rem; }
    .ot-list-page .ot-view-btn:hover { background: #f9fafb; color: #004384; }
    .ot-list-page .ot-view-btn.active {
        background: #004384; border-color: #004384; color: #fff;
    }
    .ot-list-page .ot-view-btn.active:hover { background: #003b76; color: #fff; }
    .ot-list-page .ot-view-btn:focus-visible { outline: 2px solid #004384; outline-offset: 2px; }
</style>
@endpush

@section('content')
@php
    $filters = $filters ?? [];
    $activeStatus = ($filters['status'] ?? 'active') === 'archive' ? 'archive' : 'active';
    // Cadre or House. The page shows ONE Course Group Mapping pair at a time.
    // $filters['view'] is the URL value: 'cadre', 'house_group' (the toggle's
    // House view) or 'house' (the House Wise Details card) — both of the last
    // two are the House group view.
    $viewParam = (string) ($filters['view'] ?? 'cadre');
    $activeView = in_array($viewParam, ['house', 'house_group'], true) ? 'house' : 'cadre';
    // Which group types this viewer's role reaches — a view (and its columns)
    // outside it is not offered at all.
    $typeScope = $typeScope ?? ['cadre' => true, 'house' => true];
    // Both view buttons are always offered. Opening the one this viewer's role
    // does not reach shows a "not available" notice in place of the list.
    // A course coordinator with no group of either type still gets their roster on the Cadre tab (rosterOnly); the House tab is "not available".
    // ... and so does a coordinator on the All course participants tab (scopeTabs).
    // ... and My Counsellees / Tutor: its rows ARE the viewer's Counsellor / Tutor groups,
    // whatever $typeScope says (a Tutor Group sets $typeScope['cadre'] as well, through
    // counsellorGroupTypePks(), so this is a guard rather than a live case).
    $viewAvailable = ! empty($typeScope[$activeView]) || ($rosterOnly ?? false) || (($scopeTabs['active'] ?? '') === 'course')
        || ($isCounselleeView ?? false);
    $activeViewLabel = $activeView === 'house' ? 'House' : 'My Counsellees / Tutor';
@endphp
<div class="container-fluid ot-list-page">
    <x-breadcrum title="OT/ Participants List" :showBack="true" :items="[
        ['label' => 'Home', 'url' => route('admin.dashboard')],
        ['label' => 'Academics'],
        ['label' => 'Time Table'],
        ['label' => 'OT/ Participants List'],
    ]" />
    <x-session_message />

    {{-- Active / Archived tabs + Print. The counsellee view is the faculty's
         Counsellor Groups whatever state their courses are in, so the tabs would
         be a control that changes nothing — it shows a heading instead. --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        @if(($isCounselleeView ?? false) || ($isHouseView ?? false))
        <h2 class="h6 fw-semibold mb-0">{{ ($isHouseView ?? false) ? 'House Wise Details' : 'My Counsellees / Tutor' }}</h2>
        @else
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white" role="group" aria-label="Course status">
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill {{ $activeStatus === 'active' ? 'active' : '' }}"
                    data-status="active">Active</button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill {{ $activeStatus === 'archive' ? 'active' : '' }}"
                    data-status="archive">Archived</button>
            </li>
        </ul>
        @endif
        <div class="d-flex flex-wrap align-items-center gap-2 {{ $viewAvailable ? '' : 'd-none' }}">
            <button type="button" class="btn sl-toolbar-btn border-0" id="otListPrintBtn" >
                <i class="bi bi-printer" aria-hidden="true"></i>
                <span>Print</span>
            </button>
            <div class="dropdown">
                <button type="button" class="btn sl-toolbar-btn dropdown-toggle border-0" id="otListDownloadBtn" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download" aria-hidden="true"></i>
                    <span>Download</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="otListDownloadBtn">
                    <li><button type="button" class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2" id="otListDownloadCsv"><i class="bi bi-file-earmark-excel text-success"></i><span>Download Excel</span></button></li>
                    <li><button type="button" class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2" id="otListDownloadPdf"><i class="bi bi-filetype-pdf text-danger"></i><span>Download PDF</span></button></li>
                </ul>
            </div>
        </div>
    </div>

    {{-- Cadre / House view toggle. The list shows ONE Course Group Mapping pair at
         a time — Cadre + Cadre Counsellor, or House Group + House Group Faculty —
         and the filters follow it, so a Cadre view carries no House data and vice
         versa. The roster itself, the layout and the total participant count are
         the same in both views; only which mapping is on show changes.

         Switching is a full reload, like the Active/Archived tabs and the Course
         filter: which filters exist at all is rendered server-side. --}}
    @if($scopeTabs ?? null)
    {{-- A course coordinator who also owns groups: their own groups (the default) or
         every participant of the courses they coordinate. The second is what their
         Total Students card counts; the other counsellors' group data stays blank. --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 ot-scope-toggle" role="group" aria-label="Whose participants">
        @foreach(['mine' => 'My groups', 'course' => 'All course participants'] as $scopeKey => $scopeLabel)
        <button type="button" class="btn ot-view-btn {{ $scopeTabs['active'] === $scopeKey ? 'active' : '' }}"
            data-scope="{{ $scopeKey === 'course' ? 'course' : '' }}" aria-pressed="{{ $scopeTabs['active'] === $scopeKey ? 'true' : 'false' }}">
            <span>{{ $scopeLabel }}</span>
            <span class="badge rounded-1 text-bg-light border">{{ number_format($scopeTabs[$scopeKey]) }}</span>
        </button>
        @endforeach
    </div>
    @push('scripts')
    <script>
        $(function() {
            $('.ot-scope-toggle [data-scope]').on('click', function() {
                if ($(this).hasClass('active')) { return; }
                const p = new URLSearchParams(window.location.search);
                const scope = $(this).data('scope');
                if (scope) { p.set('scope', scope); } else { p.delete('scope'); }
                // Group selections belong to the tab being left.
                ['cadre', 'counsellor_faculty', 'house_group', 'house_faculty'].forEach(k => p.delete(k));
                window.location.href = "{{ route('admin.dashboard.ot-participants') }}" + (p.toString() ? '?' + p.toString() : '');
            });
        });
    </script>
    @endpush
    @endif

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 ot-view-toggle" role="group" aria-label="Group view">
        <button type="button" class="btn ot-view-btn {{ $activeView === 'cadre' ? 'active' : '' }}"
            data-view="cadre" aria-pressed="{{ $activeView === 'cadre' ? 'true' : 'false' }}">
            <i class="bi bi-geo-alt-fill" aria-hidden="true"></i><span>Cadre / Group</span>
        </button>
        <button type="button" class="btn ot-view-btn {{ $activeView === 'house' ? 'active' : '' }}"
            data-view="house_group" aria-pressed="{{ $activeView === 'house' ? 'true' : 'false' }}">
            <i class="bi bi-house-door-fill" aria-hidden="true"></i><span>House</span>
        </button>
    </div>

    @if (! $viewAvailable)
    {{-- The viewer's Course Group Mapping has no group of this type, so there is
         nothing to list here. --}}
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-4 p-md-5 text-center" role="status">
            <i class="bi bi-info-circle text-secondary d-block mb-2" style="font-size: 2rem;" aria-hidden="true"></i>
            <h2 class="h5 fw-semibold mb-1">{{ $activeViewLabel }} not available</h2>
            <p class="text-muted mb-0">
                You are not mapped to any {{ $activeView === 'house' ? 'House Group' : 'Counsellor or Tutor Group' }} in Course Group Mapping.
            </p>
        </div>
    </div>
    @else
    <div class="card border-0 shadow-sm overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">

            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>

                    @if(($courseOptions ?? collect())->isNotEmpty())
                    <div class="sl-filter-item">
                        <select id="courseFilter" class="form-select sl-filter-select" aria-label="Filter by course">
                            <option value="">Course Name</option>
                            @foreach($courseOptions as $course)
                                @php
                                    $cStart = !empty($course->start_year) ? \Carbon\Carbon::parse($course->start_year)->format('j F Y') : '';
                                    $cEnd = !empty($course->end_date) ? \Carbon\Carbon::parse($course->end_date)->format('j F Y') : '';
                                    $cDuration = ($cStart && $cEnd) ? $cStart . ' to ' . $cEnd : '';
                                @endphp
                                <option value="{{ $course->pk }}"
                                    data-shortname="{{ $course->couse_short_name ?? '' }}"
                                    data-duration="{{ $cDuration }}"
                                    {{ (string)($filters['course_id'] ?? '') === (string)$course->pk ? 'selected' : '' }}>{{ $course->course_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    {{-- Cadre and House list only what this viewer's participants
                         actually belong to, and both default to "All" so the page
                         opens on the whole set. --}}
                    @if(! ($isHouseView ?? false) && ($cadreOptions ?? collect())->isNotEmpty())
                    <div class="sl-filter-item">
                        <select id="cadreFilter" class="form-select sl-filter-select" aria-label="Filter by Cadre / Group">
                            <option value="">Cadre / Group: All</option>
                            @foreach($cadreOptions as $cadre)
                                <option value="{{ $cadre }}" {{ (string)($filters['cadre'] ?? '') === (string)$cadre ? 'selected' : '' }}>{{ $cadre }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Cadre Counsellor — dependent on Cadre. Hidden until a cadre is
                         picked, then filled from COUNSELLORS_BY_CADRE with the faculty
                         who actually counsel that cadre's participants. --}}
                    <div class="sl-filter-item" id="otItemCounsellor" style="display:none;">
                        <select id="counsellorFacultyFilter" class="form-select sl-filter-select" aria-label="Filter by Counsellor / Tutor">
                            <option value="">Counsellor / Tutor</option>
                        </select>
                    </div>
                    @endif

                    {{-- House Group — the course's House Group from Course Group
                         Mapping ("Nanda Devi", "Stok Kangri"), matching the
                         House Group column. --}}
                    @if(($houseGroupOptions ?? collect())->isNotEmpty())
                    <div class="sl-filter-item">
                        <select id="houseGroupFilter" class="form-select sl-filter-select" aria-label="Filter by house group">
                            <option value="">House Group</option>
                            @foreach($houseGroupOptions as $hg)
                                <option value="{{ $hg }}" {{ (string)($filters['house_group'] ?? '') === (string)$hg ? 'selected' : '' }}>{{ $hg }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- House Group Faculty — dependent on House Group, filled from
                         FACULTY_BY_HOUSE_GROUP (gmap.facility_id of the house group). --}}
                    <div class="sl-filter-item" id="otItemHouseFaculty" style="display:none;">
                        <select id="houseFacultyFilter" class="form-select sl-filter-select" aria-label="Filter by house group faculty">
                            <option value="">House Group Faculty</option>
                        </select>
                    </div>
                    @endif

                    {{-- On the House view these are the faculty's House Groups (the House
                         Group column). Everywhere else they are hostel rooms, which no
                         column shows — so say so, rather than call a room a "House"
                         beside a House Group column (PR #334 F-043). --}}
                    @if(! ($isCounselleeView ?? false) && ($houseOptions ?? collect())->isNotEmpty())
                    <div class="sl-filter-item">
                        <select id="houseFilter" class="form-select sl-filter-select" aria-label="{{ ($isHouseView ?? false) ? 'Filter by house' : 'Filter by hostel room' }}">
                            <option value="">{{ ($isHouseView ?? false) ? 'House: All' : 'Hostel Room: All' }}</option>
                            @foreach($houseOptions as $house)
                                <option value="{{ $house }}" {{ (string)($filters['house'] ?? '') === (string)$house ? 'selected' : '' }}>{{ $house }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    <div class="sl-filter-item">
                        <div class="sl-daterange-wrap">
                            <span class="sl-daterange-label">Time Period</span>
                            <input type="text" id="timePeriodFilter" class="form-control sl-filter-select sl-daterange-input"
                                placeholder="Select dates" autocomplete="off" readonly aria-label="Filter by time period"
                                value="{{ (!empty($filters['from_date']) && !empty($filters['to_date'])) ? \Carbon\Carbon::parse($filters['from_date'])->format('d/m/Y').' - '.\Carbon\Carbon::parse($filters['to_date'])->format('d/m/Y') : '' }}">
                        </div>
                    </div>
                    <button type="button" class="btn programme-dt-btn-reset" id="resetFilters">Reset Filters</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns sl-toolbar-btn" id="btnOtColumns" data-bs-toggle="modal" data-bs-target="#otColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div class="sl-filter-item">
                        <div id="otDtSearch" class="programme-dt-search" data-dt-search-for="otParticipantsTable"></div>
                    </div>
                </div>
            </div>

            <div class="sl-table-shell">
                <div class="sl-table-loading" id="otTableLoading" aria-live="polite" aria-busy="false">
                    <div class="sl-table-loading-card">
                        <span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span>
                        <span>Loading participants...</span>
                    </div>
                </div>

                <div class="programme-dt-panel">
                    <div class="sl-dt-scroll-host">
                        <table class="table programme-dt-table" id="otParticipantsTable">
                            <thead>
                                <tr>
                                    <th>S. No.</th>
                                    <th>OT Code</th>
                                    <th>Name</th>
                                    <th>Pending Feedback</th>
                                    <th>Email</th>
                                    <th>Mobile No</th>
                                    <th>User Name</th>
                                    @foreach ($groupColumns as $gc)
                                        <th>{{ $gc[1] }}</th>
                                    @endforeach
                                    <th>MDO Duty</th>
                                    <th>Duty Type</th>
                                    <th>Medical Exemption</th>
                                    <th>PT Exemption</th>
                                    <th>Stationed Leave</th>
                                    <th>Notice/Memo</th>
                                    <th>Discipline Memo</th>
                                    <th>Comments/ Feedbacks</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div id="otDtFooter" class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="otParticipantsTable"></div>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

<!-- Column Visibility Modal -->
<div class="modal fade" id="otColumnVisibilityModal" tabindex="-1" aria-labelledby="otColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="otColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="otColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Add Comment/ Feedback — opened from the Action column. --}}
<div class="modal fade ot-comment-modal" id="otCommentModal" tabindex="-1" aria-labelledby="otCommentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom pb-3">
                <h5 class="modal-title fw-bold" id="otCommentModalLabel">Add Comment/ Feedback</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="otCommentForm" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="otCommentStudentPk" name="student_master_pk" value="">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="otCommentOtName">OT Name<span class="req">*</span></label>
                            {{-- Read-only: the row decides who the feedback is about. --}}
                            <input type="text" class="form-control" id="otCommentOtName" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="otCommentBy">Comment/ Feedback by<span class="req">*</span></label>
                            <input type="text" class="form-control" id="otCommentBy" disabled
                                value="{{ trim((auth()->user()->first_name ?? '') . ' ' . (auth()->user()->last_name ?? '')) ?: (auth()->user()->user_name ?? '') }}">
                        </div>
                        <div class="col-12">
                            <span class="form-label d-block">Notify OT<span class="req">*</span></span>
                            <div class="d-flex align-items-center gap-4">
                                <div class="form-check m-0">
                                    <input class="form-check-input" type="radio" name="notify_ot" id="otNotifyYes" value="1" checked>
                                    <label class="form-check-label" for="otNotifyYes">Yes</label>
                                </div>
                                <div class="form-check m-0">
                                    <input class="form-check-input" type="radio" name="notify_ot" id="otNotifyNo" value="0">
                                    <label class="form-check-label" for="otNotifyNo">No</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="otCommentMessage">Message<span class="req">*</span></label>
                            <textarea class="form-control" id="otCommentMessage" name="message" rows="4"
                                maxlength="5000" placeholder="Lorem ipsum dolor sit amet"></textarea>
                            <div class="invalid-feedback" id="otCommentMessageError">Please enter a message.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-danger rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4" id="otCommentSubmit">Add Comment/ Feedback</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
@if (! $viewAvailable)
{{-- No list on screen: only the view toggle and the Active / Archived tabs
     need to work. --}}
<script>
    $(function() {
        const baseUrl = "{{ route('admin.dashboard.ot-participants') }}";
        const GROUP_VIEW = @json($activeView);
        const VIEW_PARAM = @json($viewParam);
        function go(key, value) {
            const p = new URLSearchParams(window.location.search);
            p.set(key, value);
            if (key === 'status') { p.set('view', VIEW_PARAM); p.delete('course_id'); }
            ['cadre', 'counsellor_faculty', 'house_group', 'house_faculty'].forEach(k => p.delete(k));
            window.location.href = baseUrl + '?' + p.toString();
        }
        $('.ot-view-toggle .ot-view-btn[data-view]').on('click', function() {
            const v = $(this).data('view');
            if ((v === 'cadre' ? 'cadre' : 'house') !== GROUP_VIEW) { go('view', v); }
        });
        $('.programme-status-tabs .programme-status-pill[data-status]').on('click', function() {
            if (!$(this).hasClass('active')) { go('status', $(this).data('status')); }
        });
    });
</script>
@else
@php
    // Official letterhead logos embedded as base64 so the print window (a blank
    // about:blank document) can render them without extra network requests.
    $__printAsset = function (array $candidates): string {
        foreach ($candidates as $rel) {
            $path = public_path($rel);
            if (! is_file($path) || ! is_readable($path)) { continue; }
            $raw = @file_get_contents($path);
            if ($raw === false) { continue; }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = $ext === 'svg' ? 'image/svg+xml' : (in_array($ext, ['jpg', 'jpeg']) ? 'image/jpeg' : 'image/png');
            return 'data:' . $mime . ';base64,' . base64_encode($raw);
        }
        return '';
    };
    $printLogoLeft  = $__printAsset(['admin_assets/images/logos/logo_new.png', 'images/lbsnaa_logo.jpg']);
    $printLogoRight = $__printAsset(['admin_assets/images/logos/constitution-75.png', 'admin_assets/images/logos/Azadi-Ka-Amrit-Mahotsav-Logo.png', 'images/azadi.png']);
@endphp
<script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<script>
    $(document).ready(function() {
        const PRINT_LOGO_LEFT = @json($printLogoLeft);
        const PRINT_LOGO_RIGHT = @json($printLogoRight);
        const ACADEMY_HI = 'लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी, मसूरी';
        const ACADEMY_EN = 'Lal Bahadur Shastri National Academy of Administration, Mussoorie';
        const filters = @json($filters ?? []);
        const baseUrl = "{{ route('admin.dashboard.ot-participants') }}";
        // { "<cadre>": [{pk, name}, ...] } — the faculty who counsel each cadre's
        // participants. Sent whole at page load so the dependent dropdown fills
        // without a round trip.
        // Rebuilt from every DataTable response (`filterOptions`) so the dropdowns
        // only ever offer values that still have rows under the current filters.
        let COUNSELLORS_BY_CADRE = @json($counsellorsByCadre ?? new stdClass);
        let FACULTY_BY_HOUSE_GROUP = @json($facultyByHouseGroup ?? new stdClass);
        const LOCKED_COLUMNS = [0, 1, 2]; // S.No, OT Code, Name — frozen & always visible
        const GROUP_VIEW = @json($activeView ?? 'cadre');
        // The URL value of the view (see $viewParam) — what every reload carries.
        const VIEW_PARAM = @json($viewParam);
        // The dashboard card views, decided server-side.
        const IS_COUNSELLEE_VIEW = @json((bool) ($isCounselleeView ?? false));
        // The four Course Group Mapping columns (thead indexes 7–10), in this view's
        // order — the active view's pair first. Each entry is [data key, title, width].
        const GROUP_COLUMNS = @json($groupColumns);
        // The table index of a group column in this view (7–10).
        function groupColumnIndex(key) {
            const i = GROUP_COLUMNS.findIndex(c => c[0] === key);
            return 7 + Math.max(i, 0);
        }
        // Index tracks the <thead> order above — bump it when a column is inserted before it.
        const DUTY_TYPE_COL = 12; // "Duty Type" — only meaningful for a single-day filter
        let dt = null;

        // Duty Type is per-day, so it only makes sense when the Time Period is a single
        // day (from == to). For a multi-day range (or no date), it is hidden.
        function isSingleDayFilter() {
            const f = (filters.from_date || '').toString();
            const t = (filters.to_date || '').toString();
            return f !== '' && f === t;
        }
        let currentStatus = (filters.status === 'archive') ? 'archive' : 'active';
        let loadingRequests = 0;

        function setTableLoading(show) {
            const $loader = $('#otTableLoading');
            if (!$loader.length) { return; }
            loadingRequests = show ? loadingRequests + 1 : Math.max(loadingRequests - 1, 0);
            const active = loadingRequests > 0;
            $loader.toggleClass('is-active', active).attr('aria-busy', active ? 'true' : 'false');
        }

        function getFilterState() {
            return {
                status: currentStatus,
                course_id: $('#courseFilter').val() || '',
                cadre: $('#cadreFilter').val() || '',
                house: $('#houseFilter').val() || '',
                // Decides which mapping pair the server resolves and returns, and
                // keeps a dashboard card's scope.
                view: (filters.view || '').toString(),
                // The All course participants tab (a coordinator's whole course).
                scope: (filters.scope || '').toString(),
                // Only meaningful alongside a cadre — cleared with it below.
                counsellor_faculty: $('#counsellorFacultyFilter').val() || '',
                house_group: $('#houseGroupFilter').val() || '',
                // Only meaningful alongside a house group — cleared with it.
                house_faculty: $('#houseFacultyFilter').val() || '',
                session: $('#sessionFilter').val() || '',
                participant: $('#participantFilter').val() || '',
                from_date: (filters.from_date || '').toString(),
                to_date: (filters.to_date || '').toString(),
            };
        }

        function syncUrl() {
            const p = new URLSearchParams(window.location.search);
            const state = getFilterState();
            Object.entries(state).forEach(([k, v]) => {
                if (v === '' || v === null || v === undefined) { p.delete(k); } else { p.set(k, v); }
            });
            const qs = p.toString();
            window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
        }

        function applyFilter(changes) {
            Object.entries(changes || {}).forEach(([k, v]) => {
                if (k === 'from_date' || k === 'to_date') { filters[k] = v || ''; }
            });
            syncUrl();
            if (dt) { dt.ajax.reload(null, true); }
        }

        function relayoutPinnedColumns() {
            if (!dt) { return; }
            const tableNode = dt.table().node();
            if (!tableNode) { return; }
            const $headCells = $(tableNode).find('thead th');
            if (!$headCells.length) { return; }
            const fallbackWidths = [70, 120, 200];
            let runningLeft = 0;
            LOCKED_COLUMNS.forEach(function(colIdx, i) {
                const $cell = $headCells.eq(colIdx);
                const width = Math.max(0, Math.round(($cell.outerWidth() || fallbackWidths[i] || 100)));
                tableNode.style.setProperty('--sl-pin-left-' + i, runningLeft + 'px');
                runningLeft += width;
            });
        }

        dt = $('#otParticipantsTable').DataTable({
            processing: true,
            serverSide: true,
            deferRender: true,
            searchDelay: 400,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, 100, 200], [10, 25, 50, 100, 200]],
            // The House Wise Details card opens this list with ?sort=house, so it
            // lands grouped by house (col 9) instead of by serial number; the My
            // Counsellees card lands grouped by cadre (col 6).
            order: (filters.sort === 'house') ? [[groupColumnIndex('house'), 'asc']]
                : IS_COUNSELLEE_VIEW ? [[groupColumnIndex('cadre'), 'asc']] : [[0, 'asc']],
            language: { emptyTable: 'Data not found.' },
            responsive: false,
            autoWidth: false,
            ajax: {
                url: baseUrl,
                type: 'GET',
                data: function(d) {
                    Object.assign(d, getFilterState());
                },
                dataSrc: function(json) {
                    // Re-scope the filter dropdowns to what this result set can
                    // still reach, before the rows are handed to DataTables.
                    applyFilterOptions(json.filterOptions);
                    return json.data || [];
                }
            },
            columns: [
                { data: 's_no', name: 's_no', orderable: false },
                { data: 'ot_code', name: 'ot_code' },
                { data: 'name', name: 'name' },
                { data: 'pending_feedback', name: 'pending_feedback', orderable: false, searchable: false },
                { data: 'email', name: 'email' },
                { data: 'mobile', name: 'mobile' },
                { data: 'user_name', name: 'user_name' },
                ...GROUP_COLUMNS.map(c => ({ data: c[0], name: c[0] })),
                { data: 'duty_count', name: 'duty_count', orderable: false, searchable: false },
                { data: 'duty_type', name: 'duty_type', orderable: false, searchable: false },
                { data: 'medical', name: 'medical', orderable: false, searchable: false },
                { data: 'pt', name: 'pt', orderable: false, searchable: false },
                { data: 'stationed', name: 'stationed', orderable: false, searchable: false },
                { data: 'notice_memo', name: 'notice_memo', orderable: false, searchable: false },
                { data: 'discipline_memo', name: 'discipline_memo', orderable: false, searchable: false },
                { data: 'comments', name: 'comments', orderable: false, searchable: false },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ]
        });

        dt.on('preXhr.dt', function() { setTableLoading(true); })
          .on('xhr.dt', function() { setTableLoading(false); })
          .on('error.dt', function() { setTableLoading(false); })
          .on('draw.dt column-visibility.dt', function() { relayoutPinnedColumns(); });

        /* ── Cadre / House view toggle (full reload — the filters are server-rendered) ── */
        $('.ot-view-toggle .ot-view-btn[data-view]').on('click', function() {
            const v = $(this).data('view');
            if ((v === 'cadre' ? 'cadre' : 'house') === GROUP_VIEW) { return; }
            const p = new URLSearchParams(window.location.search);
            p.set('view', v);
            // The group selections belong to the view being left; carrying them
            // over would filter the new view by a dropdown it does not show.
            ['cadre', 'counsellor_faculty', 'house_group', 'house_faculty'].forEach(k => p.delete(k));
            window.location.href = baseUrl + (p.toString() ? '?' + p.toString() : '');
        });

        /* ── Active / Archived tabs (full reload — course options + data are status-specific) ── */
        $('.programme-status-tabs .programme-status-pill[data-status]').on('click', function() {
            const st = $(this).data('status');
            if (st === currentStatus) { return; }
            const p = new URLSearchParams(window.location.search);
            p.set('status', st);
            p.set('view', VIEW_PARAM); // stay in the view the viewer is on
            p.delete('course_id'); // the course list differs per status
            window.location.href = baseUrl + (p.toString() ? '?' + p.toString() : '');
        });

        /* ── Filters ── */
        // Course change is a STRUCTURAL change, not just a narrower row set: which
        // filters exist at all follows the course's Course Group Mapping (a
        // counsellor-group course offers Cadre / Cadre Counsellor, a house-group one
        // offers House Group / House Group Faculty), and that markup is rendered
        // server-side. So reload the page, exactly as the Active/Archived tabs do.
        // The group selections belong to the previous course, so they are dropped.
        $('#courseFilter').on('change', function() {
            const p = new URLSearchParams(window.location.search);
            p.set('status', currentStatus);
            p.set('view', VIEW_PARAM); // a course change does not leave the view
            if (this.value) { p.set('course_id', this.value); } else { p.delete('course_id'); }
            ['cadre', 'counsellor_faculty', 'house_group', 'house_faculty'].forEach(k => p.delete(k));
            window.location.href = baseUrl + (p.toString() ? '?' + p.toString() : '');
        });
        // Cadre Counsellor cascades off Cadre: no cadre → hidden and cleared; a cadre
        // → VISIBLE, listing that cadre's counsellors. When the cadre has none
        // mapped the control still shows, disabled, reading "No counsellor mapped"
        // — hiding it outright looked like the filter was missing. `keep` restores
        // a selection carried in the URL on first paint.
        function refreshDependentFaculty(opts) {
            const parent = $(opts.parent).val() || '';
            const $item = $(opts.item);
            const $sel = $(opts.select);
            const list = (parent && opts.map[parent]) ? opts.map[parent] : [];

            const previous = opts.keep !== undefined ? String(opts.keep) : String($sel.val() || '');
            $sel.empty().append($('<option>', {
                value: '',
                text: list.length ? opts.placeholder : opts.emptyText,
            }));
            list.forEach(function(f) {
                $sel.append($('<option>', { value: String(f.pk), text: f.name }));
            });
            // Keep the previous faculty only if the new parent value still has them.
            const stillValid = previous !== '' && list.some(f => String(f.pk) === previous);
            let value = stillValid ? previous : '';
            // With nothing carried over and exactly ONE faculty for this parent,
            // pre-select them — picking a cadre then picking its only counsellor is
            // two clicks for one outcome. Never guessed when the parent has more than
            // one, and never applied while re-scoping the lists after a draw (that
            // would make the blank "all" option impossible to keep).
            if (value === '' && opts.autoSelectSingle && list.length === 1) {
                value = String(list[0].pk);
            }
            $sel.val(value);
            $sel.prop('disabled', list.length === 0);
            $item.toggle(!!parent);
            return !stillValid && previous !== '';
        }

        function refreshCounsellorOptions(keep, autoSelectSingle) {
            return refreshDependentFaculty({
                parent: '#cadreFilter', item: '#otItemCounsellor', select: '#counsellorFacultyFilter',
                map: COUNSELLORS_BY_CADRE, placeholder: 'Counsellor / Tutor',
                emptyText: 'No counsellor mapped', keep: keep,
                autoSelectSingle: autoSelectSingle === true,
            });
        }

        // House Group Faculty cascades off House Group, exactly as Cadre Counsellor
        // cascades off Cadre.
        function refreshHouseFacultyOptions(keep, autoSelectSingle) {
            return refreshDependentFaculty({
                parent: '#houseGroupFilter', item: '#otItemHouseFaculty', select: '#houseFacultyFilter',
                map: FACULTY_BY_HOUSE_GROUP, placeholder: 'House Group Faculty',
                emptyText: 'No faculty mapped', keep: keep,
                autoSelectSingle: autoSelectSingle === true,
            });
        }

        // Rebuild a plain <select> from a list of values, keeping the current
        // selection when it survives. The selected value is always kept as an
        // option even if the server no longer lists it, so the control never
        // silently shows a different filter than the one in effect.
        function rebuildValueSelect($sel, values, placeholder) {
            if (!$sel.length) { return; }
            const previous = String($sel.val() || '');
            const list = (values || []).map(String);
            if (previous !== '' && list.indexOf(previous) === -1) { list.push(previous); list.sort(); }

            $sel.empty().append($('<option>', { value: '', text: placeholder }));
            list.forEach(function(v) { $sel.append($('<option>', { value: v, text: v })); });
            $sel.val(previous);
        }

        // Apply the re-scoped option lists that came back with the rows.
        function applyFilterOptions(opts) {
            if (!opts) { return; }
            if (opts.counsellorsByCadre) { COUNSELLORS_BY_CADRE = opts.counsellorsByCadre; }
            if (opts.facultyByHouseGroup) { FACULTY_BY_HOUSE_GROUP = opts.facultyByHouseGroup; }
            rebuildValueSelect($('#cadreFilter'), opts.cadre, 'Cadre / Group: All');
            rebuildValueSelect($('#houseGroupFilter'), opts.houseGroup, 'House Group');
            // The parents may have been rebuilt, so the dependent lists follow them.
            refreshCounsellorOptions($('#counsellorFacultyFilter').val() || '');
            refreshHouseFacultyOptions($('#houseFacultyFilter').val() || '');
        }

        $('#cadreFilter').on('change', function() {
            // Dropping an out-of-cadre counsellor must reach the server too, so
            // refresh the options BEFORE reading the filter state. autoSelectSingle:
            // picking a cadre pre-selects its counsellor when it has only one.
            refreshCounsellorOptions('', true);
            applyFilter({ cadre: this.value });
        });
        $('#counsellorFacultyFilter').on('change', function() { applyFilter({ counsellor_faculty: this.value }); });
        $('#houseGroupFilter').on('change', function() {
            // Dropping an out-of-house faculty must reach the server too, so refresh
            // the options BEFORE reading the filter state. autoSelectSingle: picking
            // a house group pre-selects its faculty when it has only one.
            refreshHouseFacultyOptions('', true);
            applyFilter({ house_group: this.value });
        });
        $('#houseFacultyFilter').on('change', function() { applyFilter({ house_faculty: this.value }); });
        $('#houseFilter').on('change', function() { applyFilter({ house: this.value }); });
        // First paint: restore the faculty carried in the URL, and pre-select the
        // parent's only faculty when the URL names a parent but no faculty —
        // ?cadre=AGMUT picks that cadre's lone counsellor, ?house_group=Kangchendjunga
        // picks that house's lone warden. If either changed what the server was
        // given, push it ONCE so the table and the dropdowns never disagree.
        refreshCounsellorOptions(filters.counsellor_faculty || '', true);
        refreshHouseFacultyOptions(filters.house_faculty || '', true);
        if ((($('#counsellorFacultyFilter').val() || '') !== (filters.counsellor_faculty || ''))
            || (($('#houseFacultyFilter').val() || '') !== (filters.house_faculty || ''))) {
            applyFilter({});
        }
        $('#sessionFilter').on('change', function() { applyFilter({ session: this.value }); });
        $('#participantFilter').on('change', function() { applyFilter({ participant: this.value }); });
        $('#resetFilters').on('click', function() {
            // Reset clears the filters, not the scope the page was opened in.
            const keep = new URLSearchParams();
            if (filters.view) { keep.set('view', filters.view); }
            if (filters.scope) { keep.set('scope', filters.scope); }
            window.location.href = baseUrl + (keep.toString() ? '?' + keep.toString() : '');
        });

        /* ── Time Period date-range ── */
        const $period = $('#timePeriodFilter');
        $period.daterangepicker({
            autoUpdateInput: false, opens: 'left',
            locale: { format: 'DD-MM-YYYY', cancelLabel: 'Clear', applyLabel: 'Apply' },
            ranges: {
                'Today': [moment(), moment()],
                'This Month': [moment().startOf('month'), moment().endOf('month')],
                'Last 3 Months': [moment().subtract(3, 'months').startOf('day'), moment()],
                'This Year': [moment().startOf('year'), moment().endOf('year')],
            },
        });
        $period.on('apply.daterangepicker', function(ev, picker) {
            $period.val(picker.startDate.format('DD/MM/YYYY') + ' - ' + picker.endDate.format('DD/MM/YYYY'));
            applyFilter({ from_date: picker.startDate.format('YYYY-MM-DD'), to_date: picker.endDate.format('YYYY-MM-DD') });
            setupOtColumns(); // re-evaluate Duty Type column availability for the new range
        });
        $period.on('cancel.daterangepicker', function() { $period.val(''); applyFilter({ from_date: '', to_date: '' }); setupOtColumns(); });

        /* ── Print (table data only, all filtered rows, clean header) ── */
        // Column titles + data keys, in table order. Only currently-visible columns
        // are printed so the printout matches what's on screen.
        // `w` = relative width weight used to size columns in the fixed-layout print
        // table so text columns get room and numeric columns stay compact.
        const PRINT_COLUMNS = [
            { title: 'S. No.', data: 's_no', w: 3 },
            { title: 'OT Code', data: 'ot_code', w: 6 },
            { title: 'Name', data: 'name', w: 12 },
            { title: 'Pending Feedback', data: 'pending_feedback', w: 6 },
            { title: 'Email', data: 'email', w: 14 },
            { title: 'Mobile No', data: 'mobile', w: 8 },
            { title: 'User Name', data: 'user_name', w: 10 },
            // Index-aligned with the table; role-hidden columns are skipped because
            // they are never visible there.
            ...GROUP_COLUMNS.map(c => ({ title: c[1], data: c[0], w: c[2] })),
            { title: 'MDO Duty', data: 'duty_count', w: 6 },
            { title: 'Duty Type', data: 'duty_type', w: 8 },
            { title: 'Medical Exemption', data: 'medical', w: 7 },
            { title: 'PT Exemption', data: 'pt', w: 7 },
            { title: 'Stationed Leave', data: 'stationed', w: 7 },
            { title: 'Notice/Memo', data: 'notice_memo', w: 6 },
            { title: 'Discipline Memo', data: 'discipline_memo', w: 6 },
            // Action is a control, not data — it is never printed or exported.
            { title: 'Comments/ Feedbacks', data: 'comments', w: 6 },
        ];

        function stripHtml(html) {
            const tmp = document.createElement('div');
            tmp.innerHTML = html == null ? '' : String(html);
            return (tmp.textContent || tmp.innerText || '').replace(/\s+/g, ' ').trim();
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        }

        function buildLetterheadHtml() {
            const $sel = $('#courseFilter option:selected');
            const hasCourse = !!$('#courseFilter').val();
            const courseName = hasCourse ? $sel.text().trim() : '';
            const shortName = hasCourse ? ($sel.attr('data-shortname') || '') : '';
            const duration = hasCourse ? ($sel.attr('data-duration') || '') : '';
            const courseTitle = courseName + (shortName ? ' (' + shortName + ')' : '');

            const leftImg = PRINT_LOGO_LEFT ? '<img class="lh-logo" src="' + PRINT_LOGO_LEFT + '" alt="">' : '';
            const rightImg = PRINT_LOGO_RIGHT ? '<img class="lh-logo" src="' + PRINT_LOGO_RIGHT + '" alt="">' : '';

            return '' +
                '<table class="lh"><tr>' +
                '<td class="lh-side">' + leftImg + '</td>' +
                '<td class="lh-center">' +
                    '<div class="lh-hi">' + escapeHtml(ACADEMY_HI) + '</div>' +
                    '<div class="lh-en">' + escapeHtml(ACADEMY_EN) + '</div>' +
                    (courseTitle ? '<div class="lh-course">' + escapeHtml(courseTitle) + '</div>' : '') +
                    (duration ? '<div class="lh-dates">(' + escapeHtml(duration) + ')</div>' : '') +
                '</td>' +
                '<td class="lh-side">' + rightImg + '</td>' +
                '</tr></table>' +
                '<hr class="lh-rule">' +
                '<h2 class="doc-title">OT / Participants List</h2>';
        }

        function buildFilterSummary() {
            const parts = [];
            const course = $('#courseFilter option:selected').text().trim();
            if ($('#courseFilter').val()) { parts.push('Course: ' + course); }
            const cadre = $('#cadreFilter').val();
            if (cadre) { parts.push('Cadre / Group: ' + cadre); }
            if ($('#counsellorFacultyFilter').val()) {
                parts.push('Counsellor / Tutor: ' + $('#counsellorFacultyFilter option:selected').text().trim());
            }
            const houseGroup = $('#houseGroupFilter').val();
            if (houseGroup) { parts.push('House Group: ' + houseGroup); }
            if ($('#houseFacultyFilter').val()) {
                parts.push('House Group Faculty: ' + $('#houseFacultyFilter option:selected').text().trim());
            }
            const period = $('#timePeriodFilter').val().trim();
            if (period) { parts.push('Time Period: ' + period); }
            parts.push('Status: ' + (currentStatus === 'archive' ? 'Archived' : 'Active'));
            return parts.join(' &nbsp;|&nbsp; ');
        }

        // The columns switched on in Column Visibility, in table order — shared by
        // Print and the Excel / PDF downloads so all three carry the same columns.
        function visiblePrintColumns() {
            return PRINT_COLUMNS.filter(function(col, idx) {
                try { return dt.column(idx).visible(); } catch (e) { return true; }
            });
        }

        function renderPrint(win, rows) {
            if (!win) { return; }

            // Respect on-screen column visibility.
            const visibleCols = visiblePrintColumns();

            const totalWeight = visibleCols.reduce(function(sum, c) { return sum + (c.w || 6); }, 0) || 1;
            const colGroupHtml = '<colgroup>' + visibleCols.map(function(c) {
                const pct = ((c.w || 6) / totalWeight * 100).toFixed(2);
                return '<col style="width:' + pct + '%">';
            }).join('') + '</colgroup>';

            const headHtml = visibleCols.map(function(c) { return '<th>' + escapeHtml(c.title) + '</th>'; }).join('');

            let bodyHtml = '';
            if (!rows.length) {
                bodyHtml = '<tr><td colspan="' + visibleCols.length + '" style="text-align:center">No data found.</td></tr>';
            } else {
                bodyHtml = rows.map(function(row) {
                    const cells = visibleCols.map(function(c) {
                        return '<td>' + escapeHtml(stripHtml(row[c.data])) + '</td>';
                    }).join('');
                    return '<tr>' + cells + '</tr>';
                }).join('');
            }

            const html =
                '<html><head><title>OT / Participants List</title><style>' +
                '@page{size:A4 landscape;margin:1cm;}' +
                'body{font-family:Arial,sans-serif;margin:20px;color:#101828;}' +
                '*{box-sizing:border-box;}' +
                // ── Official letterhead ──
                '.lh{width:100%;border-collapse:collapse;margin-bottom:4px;}' +
                '.lh td{vertical-align:middle;}' +
                '.lh-side{width:90px;text-align:center;}' +
                '.lh-logo{max-height:72px;max-width:88px;}' +
                '.lh-center{text-align:center;padding:0 8px;}' +
                '.lh-hi{font-size:15px;font-weight:bold;color:#1a1a1a;line-height:1.3;}' +
                '.lh-en{font-size:13px;font-weight:bold;color:#102a43;margin-top:2px;line-height:1.3;}' +
                '.lh-course{font-size:12px;font-weight:bold;color:#243b53;margin-top:5px;}' +
                '.lh-dates{font-size:11px;color:#486581;margin-top:1px;}' +
                '.lh-rule{border:0;border-top:2px solid #004384;margin:6px 0 2px;}' +
                '.doc-title{text-align:center;color:#004384;margin:8px 0 4px;font-size:20px;}' +
                '.meta{font-size:12px;color:#475467;margin:0 0 14px;text-align:center;}' +
                'table.data-tbl{width:100%;border-collapse:collapse;margin-top:8px;font-size:9px;table-layout:fixed;}' +
                'table.data-tbl th,table.data-tbl td{border:1px solid #ddd;padding:4px 5px;text-align:left;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;white-space:normal;}' +
                'table.data-tbl th{background-color:#004384;color:#fff;font-weight:bold;}' +
                'table.data-tbl tbody tr:nth-child(even){background-color:#f7f7f7;}' +
                'table.data-tbl tr{page-break-inside:avoid;}' +
                'table.data-tbl thead{display:table-header-group;}' +
                '@media print{body{margin:0;}}' +
                '</style></head><body>' +
                buildLetterheadHtml() +
                '<p class="meta">' + buildFilterSummary() + '<br>Total Records: ' + rows.length +
                ' &nbsp;|&nbsp; Print Date: ' + escapeHtml(new Date().toLocaleString()) + '</p>' +
                '<table class="data-tbl">' + colGroupHtml + '<thead><tr>' + headHtml + '</tr></thead><tbody>' + bodyHtml + '</tbody></table>' +
                '</body></html>';

            win.document.open();
            win.document.write(html);
            win.document.close();
            win.focus();
            setTimeout(function() { win.print(); }, 300);
        }

        $('#otListPrintBtn').on('click', function() {
            // Open the window synchronously (inside the click) so pop-up blockers allow it.
            const win = window.open('', '_blank');
            if (win) {
                win.document.write('<p style="font-family:Arial;padding:20px">Preparing print&hellip;</p>');
            }
            // Pull ALL filtered rows (length = -1), not just the current page.
            const params = Object.assign({}, getFilterState(), { start: 0, length: -1, draw: 1 });
            setTableLoading(true);
            $.ajax({ url: baseUrl, type: 'GET', data: params })
                .done(function(res) {
                    setTableLoading(false);
                    renderPrint(win, (res && res.data) ? res.data : []);
                })
                .fail(function() {
                    setTableLoading(false);
                    if (win) { win.close(); }
                    alert('Unable to load data for printing. Please try again.');
                });
        });

        /* ── Add Comment/ Feedback ── */
        // The button lives in a DataTables-rendered cell, so the handler is
        // delegated from the table — it must keep working after every redraw.
        const otCommentModalEl = document.getElementById('otCommentModal');
        const otCommentModal = otCommentModalEl ? new bootstrap.Modal(otCommentModalEl) : null;

        $('#otParticipantsTable').on('click', '.ot-add-comment-btn', function() {
            if (!otCommentModal) { return; }
            $('#otCommentStudentPk').val($(this).data('student'));
            $('#otCommentOtName').val($(this).data('name'));
            $('#otCommentMessage').val('').removeClass('is-invalid');
            $('#otNotifyYes').prop('checked', true);
            otCommentModal.show();
        });

        $('#otCommentForm').on('submit', function(e) {
            e.preventDefault();
            const $msg = $('#otCommentMessage');
            const message = ($msg.val() || '').trim();
            if (message === '') { $msg.addClass('is-invalid').focus(); return; }
            $msg.removeClass('is-invalid');

            const $btn = $('#otCommentSubmit');
            $btn.prop('disabled', true).text('Saving…');

            $.ajax({
                url: "{{ route('admin.dashboard.ot-participants.comment.store') }}",
                type: 'POST',
                data: {
                    _token: "{{ csrf_token() }}",
                    student_master_pk: $('#otCommentStudentPk').val(),
                    course_master_pk: $('#courseFilter').val() || '',
                    message: message,
                    notify_ot: $('input[name="notify_ot"]:checked').val(),
                },
            }).done(function(res) {
                otCommentModal.hide();
                // Reload keeps the row's Comments/Feedbacks count honest without
                // hand-patching the cell.
                if (dt) { dt.ajax.reload(null, false); }
                if (window.toastr && res && res.message) { toastr.success(res.message); }
                else if (res && res.message) { alert(res.message); }
            }).fail(function(xhr) {
                const err = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
                    || 'Unable to save the comment. Please try again.';
                alert(err);
            }).always(function() {
                $btn.prop('disabled', false).text('Add Comment/ Feedback');
            });
        });

        /* ── Download (Excel / PDF) ── */
        // The file follows the on-screen view: same filters, same Active/Archived
        // tab, same search text.
        function buildDownloadUrl(format) {
            const params = new URLSearchParams();
            Object.entries(getFilterState()).forEach(function([k, v]) {
                if (v !== '' && v !== null && v !== undefined) { params.set(k, v); }
            });
            const search = dt ? dt.search() : '';
            if (search) { params.set('search', search); }
            // Same columns as Print: only those switched on in Column Visibility.
            const visibleKeys = visiblePrintColumns().map(function(c) { return c.data; });
            if (visibleKeys.length) { params.set('visible_columns', visibleKeys.join(',')); }
            const base = format === 'csv'
                ? "{{ route('admin.dashboard.ot-participants.export', ['format' => 'csv']) }}"
                : "{{ route('admin.dashboard.ot-participants.export', ['format' => 'pdf']) }}";
            const q = params.toString();
            return q ? base + '?' + q : base;
        }
        $('#otListDownloadCsv').on('click', function(e) { e.preventDefault(); window.location.href = buildDownloadUrl('csv'); });
        $('#otListDownloadPdf').on('click', function(e) { e.preventDefault(); window.open(buildDownloadUrl('pdf'), '_blank'); });

        /* ── Dynamic columns: show / hide ── */
        // Stored values are column INDEXES, so bump the version whenever the column
        // order changes — v1 entries would otherwise hide the wrong columns.
        // v5: Mobile No / User Name inserted after Email, so every stored index
        // past it shifted — a v4 list would hide the wrong columns.
        // v6: the default set below was introduced, so v5 entries (which meant
        // "everything visible") must not survive as a saved preference.
        // v7: the Cadre/House view toggle. The active view's pair is now visible by
        // default (showing it is the point of the view) and the other view's pair is
        // force-hidden, so a v6 list — which hid all four mapping columns — must not
        // survive as a saved preference.
        // v8: both views show all four mapping columns, ordered per view, so index
        // 6–9 means a different column in each view — the preference is kept per view.
        // v9: the four mapping columns joined the default-hidden set below, so v8
        // lists (which showed them) must not survive as a saved preference.
        // v10: Pending Feedback inserted before Comments/ Feedbacks, shifting Comments
        // and Action — a v9 list would hide the wrong column.
        // v11: Pending Feedback moved to just after Name (index 3), shifting every
        // column after it — a v10 list would hide the wrong columns.
        const otColStorageKey = 'otParticipantsGrid:hiddenColumns:v11:' + GROUP_VIEW;
        // What the page opens with: the frozen identity columns plus the counts
        // the list exists for. The contact / mapping columns are one click away in
        // Column Visibility, so a viewer who wants them turns them on — and that
        // choice is then saved and wins over this default for good.
        //   (3 Pending Feedback stays visible)
        //   4 Email · 5 Mobile No · 6 User Name
        //   7–10 Cadre · Cadre Counsellor · House Group · House Group Faculty
        //       (in this view's order — see GROUP_COLUMNS)
        const DEFAULT_HIDDEN_COLUMNS = [4, 5, 6, 7, 8, 9, 10];
        // Cadre is always shown on the My Counsellees card view — it is what that
        // list opens sorted by (index 7, the first group column; see GROUP_COLUMNS).
        // Not saved, so the general preference is left alone. The House view forces
        // nothing: House Group starts unticked like the other mapping columns.
        const VIEW_FORCED_COLUMNS = IS_COUNSELLEE_VIEW ? [groupColumnIndex('cadre')] : [];
        function otGetHiddenCols() {
            try {
                const raw = localStorage.getItem(otColStorageKey);
                // No saved preference yet (null) → the default set. An empty ARRAY is
                // a real choice ("show everything") and must be honoured as one.
                if (raw === null) { return DEFAULT_HIDDEN_COLUMNS.slice(); }
                const arr = JSON.parse(raw);
                return Array.isArray(arr) ? arr : DEFAULT_HIDDEN_COLUMNS.slice();
            }
            catch (e) { return DEFAULT_HIDDEN_COLUMNS.slice(); }
        }
        function otPersistHiddenCols(arr) { try { localStorage.setItem(otColStorageKey, JSON.stringify(arr)); } catch (e) {} }
        function setupOtColumns() {
            if (!dt) { return; }
            const singleDay = isSingleDayFilter();
            let hidden = otGetHiddenCols()
                .filter(idx => LOCKED_COLUMNS.indexOf(idx) === -1);
            otPersistHiddenCols(hidden);
            hidden = hidden.filter(idx => VIEW_FORCED_COLUMNS.indexOf(idx) === -1);
            dt.columns().every(function() {
                const idx = this.index();
                if (LOCKED_COLUMNS.indexOf(idx) !== -1) { this.visible(true, false); return; }
                // Duty Type is forced hidden unless a single day is filtered.
                if (idx === DUTY_TYPE_COL) { this.visible(singleDay && hidden.indexOf(idx) === -1, false); return; }
                this.visible(hidden.indexOf(idx) === -1, false);
            });
            dt.columns.adjust();
            relayoutPinnedColumns();
            const $grid = $('#otColumnToggleGrid');
            if (!$grid.length) { return; }
            $grid.empty();
            dt.columns().every(function() {
                const idx = this.index();
                const title = $(this.header()).text().replace(/\s+/g, ' ').trim();
                if (!title) { return; }
                const isLocked = LOCKED_COLUMNS.indexOf(idx) !== -1;
                // Duty Type toggle is disabled (and unchecked) unless a single day is filtered.
                const dutyLocked = (idx === DUTY_TYPE_COL) && !singleDay;
                const inputId = 'otcolvis_' + idx;
                const $cell = $('<div class="col-12 col-sm-6 col-md-4"></div>');
                const $label = $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-0 w-100"></label>').attr('for', inputId);
                if (dutyLocked) { $label.attr('title', 'Available only when a single day is selected in Time Period'); }
                const $cb = $('<input type="checkbox" class="form-check-input m-0">')
                    .attr('id', inputId)
                    .prop('checked', isLocked || (!dutyLocked && hidden.indexOf(idx) === -1))
                    .prop('disabled', isLocked || dutyLocked);
                $cb.on('change', function() {
                    if (isLocked || dutyLocked) { return; }
                    const h = otGetHiddenCols();
                    const pos = h.indexOf(idx);
                    if (this.checked) { if (pos !== -1) h.splice(pos, 1); } else { if (pos === -1) h.push(idx); }
                    otPersistHiddenCols(h);
                    dt.column(idx).visible(this.checked, false);
                    dt.columns.adjust();
                    relayoutPinnedColumns();
                });
                $label.append($cb).append($('<span></span>').text(title));
                $cell.append($label);
                $grid.append($cell);
            });
        }
        setupOtColumns();

        $(window).on('resize', function() {
            if (dt) { dt.columns.adjust(); relayoutPinnedColumns(); }
        });
    });
</script>
@endif
@endpush

@endsection
