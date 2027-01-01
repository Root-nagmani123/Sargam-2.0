@extends('admin.layouts.master')

@section('title', 'Notice notification List')

@push('styles')
@include('admin.layouts.partials.select2-assets')
<style>
/* Status badge + row-action stack: the docs/new-design-index-page.md §3b pattern
   (Centcom's ic-*), ported under this page's root. Tokens from docs/design.md. */
.nn-page .status-pill {
    padding: 0.4em 0.85em;
    font-weight: 600;
    font-size: 0.75rem;
}
.nn-page .status-pill.bg-success-subtle { color: #146c43; }
.nn-page .status-pill.bg-danger-subtle  { color: #b02a37; }

.nn-page .nn-act-group {
    display: inline-flex;
    align-items: stretch;
    gap: var(--ds-space-1);
}

/* Equal widths keep "Edit" and "Deactivate" on an evenly spaced icon row. */
.nn-page .nn-act {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-start;
    gap: var(--ds-space-1);
    min-width: 62px;
    font-size: 0.72rem;
    font-weight: 500;
    line-height: 1;
    text-decoration: none;
    background: transparent;
    border: 0;
    padding: 0;
    margin: 0;
    cursor: pointer;
}

/* One fixed strip so the glyphs and the switch share a baseline. */
.nn-page .nn-act__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 22px;
}
.nn-page .nn-act__icon > i { font-size: 1.1rem; line-height: 1; }
.nn-page .nn-act__icon .form-check-input { margin: 0; float: none; }
.nn-page .nn-act__label { white-space: nowrap; }

.nn-page .nn-act--edit { color: var(--ds-primary); }
.nn-page .nn-act--del { color: var(--bs-danger, #dc3545); }
.nn-page .nn-act--del.is-disabled { color: #98a2b3; cursor: not-allowed; opacity: 0.65; }
.nn-page .nn-act--toggle { color: var(--ds-ink-muted); }

/* "+N Filters" popover — same look as the Attendance toolbar's. */
.nn-page .nn-more-filters {
    color: var(--ds-primary);
    font-weight: 600;
    font-size: 0.9375rem;
    text-decoration: none;
    white-space: nowrap;
}
.nn-page .nn-more-filters:hover { text-decoration: underline; }
.nn-page .nn-more-filters.dropdown-toggle::after { display: none; }
.nn-page .nn-more-menu { min-width: 280px; }
.nn-page .nn-more-menu .programme-dt-filter-select { width: 100%; }

/* The delete <form> is only a wrapper; it must not add a box of its own. */
.nn-page .nn-delete-form { display: flex; margin: 0; padding: 0; }
</style>
@endpush

@section('content')
@php
    // Scalar only: an array (?menu[]= / ?course_id[]= / ?department_id[]=) hit
    // e() / the string casts below and returned 500 (PR #334 F-025).
    $menuFilter = is_scalar(request('menu')) ? (string) request('menu') : '';
    $courseFilter = is_scalar(request('course_id')) ? (string) request('course_id') : '';
    $departmentFilter = is_scalar(request('department_id')) ? (string) request('department_id') : '';
    $statusFilter = is_scalar(request('status')) ? (string) request('status') : '';
    $yearFieldFilter = is_string(request('year_field')) ? request('year_field') : 'display';
    $yearFilter = is_scalar(request('year')) ? (string) request('year') : '';
    $searchFilter = is_scalar(request('search')) ? (string) request('search') : '';

    $toggleColumns = [
        'title' => 'Notice Title',
        'type' => 'Notice Type',
        'course' => 'Course Name',
        'department' => 'Department',
        'audience' => 'Target Audience',
        'created_by' => 'Created By',
        'created_date' => 'Created Date',
        'display_date' => 'Display Date',
        'expiry_date' => 'Expiry Date',
        'status' => 'Status',
    ];
@endphp
<div class="container-fluid nn-page">
    <x-breadcrum title="Notice notification List">
        <a href="{{ route('admin.notice.create') }}"
            class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold shadow-sm text-nowrap">
            <i class="material-icons material-symbols-rounded fs-5 lh-1" aria-hidden="true">add</i>
            <span>Add Notice Notification</span>
        </a>
    </x-breadcrum>

    @if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show mb-3 js-auto-hide-alert" role="alert">
        <strong>There were some problems with your request.</strong>
        <ul class="mb-0 mt-2 ps-3">
            @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show mb-3 js-auto-hide-alert" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    <div id="status-msg" class="mb-3"></div>

    {{-- Status scope tabs, above the card (§1). Links, not JS: each is the same
         list with ?status= changed, so every other filter is kept. --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0"
            aria-label="Filter notices by status">
            @foreach(['' => 'All', '1' => 'Active', '0' => 'Inactive'] as $value => $label)
            @php $isCurrent = $statusFilter === (string) $value; @endphp
            <a href="{{ request()->fullUrlWithQuery(['status' => (string) $value === '' ? null : (string) $value, 'page' => null]) }}"
                class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill {{ $isCurrent ? 'active' : '' }}"
                @if($isCurrent) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    <div class="card">
        <div class="card-body p-3 p-md-4">
            {{-- Toolbar (§2): filters + reset left, columns + search right. --}}
            <form method="GET" action="{{ route('admin.notice.index') }}"
                class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                {{-- The sidebar reaches this page as ?menu=NNN; a GET filter submit
                     would otherwise drop it and the menu would lose its highlight. --}}
                @if($menuFilter !== '')
                <input type="hidden" name="menu" value="{{ $menuFilter }}">
                @endif
                @if($statusFilter !== '')
                <input type="hidden" name="status" value="{{ $statusFilter }}">
                @endif
                @if(request()->filled('per_page'))
                <input type="hidden" name="per_page" value="{{ $notices->perPage() }}">
                @endif

                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>

                    <div class="programme-dt-filter-select">
                        <select name="notice_type" class="form-select js-nn-autosubmit" aria-label="Notice Type"
                            data-searchable="true" data-placeholder="Notice Type" data-allow-clear="true">
                            <option value="">All</option>
                            @foreach($types as $type)
                            <option value="{{ $type }}" {{ request('notice_type') == $type ? 'selected' : '' }}>
                                {{ $type }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Every comparison below is strict on strings. With loose ==,
                         an unset filter (null) equals the department whose pk is 0
                         — the real "NIAR" row — so NIAR was pre-selected on page
                         load and "All" could never win. --}}
                    <div class="programme-dt-filter-select">
                        <select name="course_id" class="form-select js-nn-autosubmit" aria-label="Course"
                            data-searchable="true" data-placeholder="Course" data-allow-clear="true">
                            <option value="">All</option>
                            <option value="{{ $allTargets }}" {{ $courseFilter === $allTargets ? 'selected' : '' }}>
                                All courses (not course-specific)
                            </option>
                            @foreach($courses as $c)
                            <option value="{{ $c->pk }}" {{ $courseFilter === (string) $c->pk ? 'selected' : '' }}>
                                {{ $c->course_name }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select name="department_id" class="form-select js-nn-autosubmit" aria-label="Department"
                            data-searchable="true" data-placeholder="Department" data-allow-clear="true">
                            <option value="">All</option>
                            {{-- Finds the notices the Department column shows as
                                 "All departments". They carry no department rows,
                                 so no ordinary value could ever match them. --}}
                            <option value="{{ $allTargets }}" {{ $departmentFilter === $allTargets ? 'selected' : '' }}>
                                All departments (not department-specific)
                            </option>
                            @foreach($departments as $d)
                            <option value="{{ $d->pk }}" {{ $departmentFilter === (string) $d->pk ? 'selected' : '' }}>
                                {{ $d->department_name }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- "+N Filters" popover (§2 filter overflow, as on Attendance). --}}
                    <div class="dropdown" id="noticeMoreFiltersWrap">
                        <a href="javascript:void(0)" class="nn-more-filters dropdown-toggle" id="noticeMoreFilters"
                            data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            +2 Filters
                            {{-- A set filter hidden in a closed popover would otherwise go unnoticed. --}}
                            @if($yearFilter !== '')
                            <span class="badge rounded-1 bg-primary-subtle text-primary ms-1">1 active</span>
                            @endif
                        </a>
                        <div class="dropdown-menu nn-more-menu p-3 shadow-sm border rounded-2"
                            aria-labelledby="noticeMoreFilters">
                            {{-- The year on its own never said which of the three date
                                 columns it applied to, so the date column is picked
                                 here rather than assumed. --}}
                            <div class="mb-3">
                                <label class="form-label fw-semibold small mb-1" for="noticeYearField">Year of</label>
                                <div class="programme-dt-filter-select">
                                    <select name="year_field" id="noticeYearField" class="form-select js-nn-autosubmit"
                                        aria-label="Which date the year applies to" data-searchable="true">
                                        @foreach($yearFields as $key => $column)
                                        <option value="{{ $key }}" {{ $yearFieldFilter === (string) $key ? 'selected' : '' }}>
                                            {{ ucfirst($key) }} Date
                                        </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="form-label fw-semibold small mb-1" for="noticeYear">Year</label>
                                <div class="programme-dt-filter-select">
                                    <select name="year" id="noticeYear" class="form-select js-nn-autosubmit" aria-label="Year"
                                        data-searchable="true" data-placeholder="Year" data-allow-clear="true">
                                        <option value="">All</option>
                                        @foreach($years as $y)
                                        <option value="{{ $y }}" {{ $yearFilter === (string) $y ? 'selected' : '' }}>
                                            {{ $y }}
                                        </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <a href="{{ route('admin.notice.index', $menuFilter !== '' ? ['menu' => $menuFilter] : []) }}"
                        class="btn programme-dt-btn-reset d-inline-flex align-items-center">Reset Filters</a>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns" data-bs-toggle="modal"
                        data-bs-target="#noticeColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>

                    {{-- Server-side search; the dataTables_filter markup only borrows
                         the shared search-box styling. Enter submits the form. --}}
                    <div class="programme-dt-search">
                        <div class="dataTables_filter">
                            <label>
                                <input type="search" name="search" class="form-control" value="{{ $searchFilter }}"
                                    placeholder="Title, type, course, creator..." aria-label="Search notices">
                            </label>
                        </div>
                    </div>
                </div>
            </form>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {{-- Laravel paginates, so the global DataTables enhancer is kept off. --}}
                    <table id="noticeTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table"
                        data-sargam-dt-ui="false">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col" class="col-title">Notice Title</th>
                                <th scope="col" class="col-type">Notice Type</th>
                                <th scope="col" class="col-course">Course Name</th>
                                <th scope="col" class="col-department">Department</th>
                                <th scope="col" class="col-audience">Target Audience</th>
                                <th scope="col" class="col-created_by">Created By</th>
                                <th scope="col" class="col-created_date">Created Date</th>
                                <th scope="col" class="col-display_date">Display Date</th>
                                <th scope="col" class="col-expiry_date">Expiry Date</th>
                                <th scope="col" class="col-status">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($notices as $index => $n)
                            @php
                                $encId = Crypt::encrypt($n->pk);
                                $isActive = $n->active_inactive == 1;
                            @endphp
                            <tr>
                                <td>{{ $index + $notices->firstItem() }}</td>
                                <td class="fw-semibold col-title">{{ $n->notice_title }}</td>
                                <td class="col-type">
                                    <span class="badge rounded-1 bg-info-subtle text-info text-capitalize">
                                        {{ $n->notice_type }}
                                    </span>
                                </td>
                                {{-- course_label / department_label read the audience map,
                                     so a multi-course or multi-department notice lists all
                                     of them and an empty selection reads "All ...". --}}
                                <td class="col-course">
                                    @if($n->course_label)
                                    <span class="{{ $n->courses->isEmpty() ? 'text-muted' : '' }}">{{ $n->course_label }}</span>
                                    @else
                                    N/A
                                    @endif
                                </td>
                                <td class="col-department">
                                    @if($n->department_label)
                                    <span class="{{ $n->departments->isEmpty() ? 'text-muted' : '' }}">{{ $n->department_label }}</span>
                                    @else
                                    N/A
                                    @endif
                                </td>
                                <td class="col-audience">
                                    <span class="badge rounded-1 bg-primary-subtle text-primary">
                                        {{ $n->target_audience }}
                                    </span>
                                    {{-- audience_mode is the trainee scope; named staff are their E rows.
                                         On a combined notice each line says which side it describes. --}}
                                    @php $combined = str_contains((string) $n->target_audience, ','); @endphp
                                    @if($n->audience_mode === \App\Models\NoticeNotification::MODE_GROUP)
                                    <span class="d-block small text-muted mt-1">
                                        {{ $combined ? 'Trainees: ' : '' }}{{ $n->group_labels->isEmpty() ? 'Group' : $n->group_labels->implode(', ') }}
                                    </span>
                                    @elseif($n->audience_mode === \App\Models\NoticeNotification::MODE_INDIVIDUAL && $n->student_count)
                                    <span class="d-block small text-muted mt-1">
                                        {{ $combined ? 'Trainees: ' : '' }}Individual · {{ $n->student_count }} selected
                                    </span>
                                    @endif
                                    @if($n->employee_count)
                                    <span class="d-block small text-muted mt-1">
                                        {{ $combined ? 'Staff: ' : '' }}Individual · {{ $n->employee_count }} selected
                                    </span>
                                    @endif
                                </td>
                                <td class="col-created_by">{{ $n->user->first_name }} {{ $n->user->last_name }}</td>
                                {{-- created_at, not created_date: this table has no
                                     created_date column, so Carbon::parse(null) was
                                     returning "now" and every row showed today. --}}
                                <td class="col-created_date">{{ $n->created_at ? \Carbon\Carbon::parse($n->created_at)->format('d-m-Y') : '—' }}</td>
                                <td class="col-display_date">{{ $n->display_date ? \Carbon\Carbon::parse($n->display_date)->format('d-m-Y') : '—' }}</td>
                                <td class="col-expiry_date">{{ $n->expiry_date ? \Carbon\Carbon::parse($n->expiry_date)->format('d-m-Y') : '—' }}</td>

                                <td class="col-status">
                                    <span class="status-pill badge rounded-1 js-notice-status-badge {{ $isActive ? 'bg-success-subtle' : 'bg-danger-subtle' }}"
                                        data-id="{{ $n->pk }}">
                                        {{ $isActive ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="nn-act-group js-notice-delete-actions" role="group"
                                        aria-label="Row actions" data-id="{{ $n->pk }}">
                                        <a href="{{ route('admin.notice.edit', $encId) }}" class="nn-act nn-act--edit"
                                            aria-label="Edit notice">
                                            <span class="nn-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                            <span class="nn-act__label">Edit</span>
                                        </a>

                                        {{-- No .form-check/.form-switch wrapper: custom.css pulls the
                                             switch -2.375rem left inside one (§3b trap 1). --}}
                                        <label class="nn-act nn-act--toggle">
                                            <span class="nn-act__icon">
                                                <input class="form-check-input status-toggle" type="checkbox" role="switch"
                                                    data-table="notices_notification" data-column="active_inactive"
                                                    aria-label="Active" data-id="{{ $n->pk }}" @checked($isActive)>
                                            </span>
                                            <span class="nn-act__label js-notice-toggle-label">{{ $isActive ? 'Deactivate' : 'Activate' }}</span>
                                        </label>

                                        {{-- Only an inactive notice may be deleted. --}}
                                        <form id="deleteForm{{ $encId }}" action="{{ route('admin.notice.destroy', $encId) }}"
                                            method="POST" class="nn-delete-form js-notice-delete-enabled {{ $isActive ? 'd-none' : '' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" class="nn-act nn-act--del" aria-label="Delete notice"
                                                onclick="deleteConfirm('{{ $encId }}')">
                                                <span class="nn-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                <span class="nn-act__label">Delete</span>
                                            </button>
                                        </form>
                                        <span class="nn-act nn-act--del is-disabled js-notice-delete-disabled {{ $isActive ? '' : 'd-none' }}"
                                            title="Deactivate the notice before deleting it" aria-disabled="true">
                                            <span class="nn-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                            <span class="nn-act__label">Delete</span>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="12" class="text-center text-muted py-4">No notices found.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Footer variant B — Laravel paginator (§4). --}}
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="programme-dt-pagination">
                        {{ $notices->links('vendor.pagination.custom') }}
                    </div>
                    <div class="programme-dt-count d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                        <div class="dataTables_length">
                            <label class="mb-0">Showing
                                <select id="noticePerPage" class="form-select form-select-sm" aria-label="Rows per page">
                                    @foreach(\App\Http\Controllers\Admin\NoticeNotificationController::PER_PAGE_OPTIONS as $pp)
                                    <option value="{{ $pp }}" @selected($notices->perPage() === $pp)>{{ $pp }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <div class="dataTables_info">of {{ number_format($notices->total()) }} items</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Column visibility (docs/column-visibility.md, colvis-item variant). --}}
<div class="modal fade" id="noticeColumnVisibilityModal" tabindex="-1"
    aria-labelledby="noticeColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-2 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="noticeColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="noticeColumnToggleGrid">
                    @foreach($toggleColumns as $key => $label)
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="colvis-item d-flex align-items-center gap-2 border rounded-2 px-3 py-2 mb-0 w-100"
                            for="noticeCol_{{ $key }}">
                            <input type="checkbox" class="form-check-input m-0 js-col-toggle" id="noticeCol_{{ $key }}"
                                data-col="{{ $key }}" checked>
                            <span>{{ $label }}</span>
                        </label>
                    </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-1 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function autoHideAlert(alertEl) {
    if (!alertEl || alertEl.dataset.autoHideBound === 'true') {
        return;
    }

    alertEl.dataset.autoHideBound = 'true';

    setTimeout(function() {
        if (!document.body.contains(alertEl)) {
            return;
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
            bootstrap.Alert.getOrCreateInstance(alertEl).close();
            return;
        }

        alertEl.classList.remove('show');
        alertEl.remove();
    }, 1000);
}

function initColumnToggle() {
    var toggles = document.querySelectorAll('.js-col-toggle');
    if (!toggles.length) {
        return;
    }

    var storageKey = 'noticeNotificationHiddenCols';
    var hidden = [];

    try {
        hidden = JSON.parse(localStorage.getItem(storageKey)) || [];
    } catch (e) {
        hidden = [];
    }

    function applyColumn(col, visible) {
        document.querySelectorAll('.col-' + col).forEach(function(cell) {
            cell.classList.toggle('d-none', !visible);
        });
    }

    function persist() {
        var hiddenCols = [];
        toggles.forEach(function(cb) {
            if (!cb.checked) {
                hiddenCols.push(cb.dataset.col);
            }
        });
        try {
            localStorage.setItem(storageKey, JSON.stringify(hiddenCols));
        } catch (e) {}
    }

    toggles.forEach(function(cb) {
        var col = cb.dataset.col;

        if (hidden.indexOf(col) !== -1) {
            cb.checked = false;
            applyColumn(col, false);
        }

        cb.addEventListener('change', function() {
            applyColumn(col, cb.checked);
            persist();
        });
    });
}

function initNoticeIndexPage() {
    document.querySelectorAll('.js-auto-hide-alert').forEach(autoHideAlert);

    initColumnToggle();

    var statusMsgBox = document.getElementById('status-msg');
    if (statusMsgBox && statusMsgBox.dataset.observingAutoHide !== 'true') {
        statusMsgBox.dataset.observingAutoHide = 'true';

        var observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                mutation.addedNodes.forEach(function(node) {
                    if (!(node instanceof Element)) {
                        return;
                    }

                    if (node.classList.contains('alert')) {
                        autoHideAlert(node);
                    }

                    node.querySelectorAll('.alert').forEach(autoHideAlert);
                });
            });
        });

        observer.observe(statusMsgBox, {
            childList: true,
            subtree: true
        });

        statusMsgBox.querySelectorAll('.alert').forEach(autoHideAlert);
    }

    if (!window.jQuery) {
        return;
    }

    // Select2 opens its panel under .card-body by default; a click there is
    // "outside" the popover and would close it, so keep these panels inside it.
    var $moreMenu = $('#noticeMoreFiltersWrap .nn-more-menu');
    if (window.DropdownSearch) {
        $moreMenu.find('select[data-searchable="true"]').each(function() {
            window.DropdownSearch.init(this, {
                placeholder: this.getAttribute('data-placeholder') || 'Search and select...',
                allowClear: this.getAttribute('data-allow-clear') === 'true',
                dropdownParent: $moreMenu
            });
        });
    }

    // Select2 fires a jQuery change, which addEventListener never hears (§2).
    $('.js-nn-autosubmit').on('change', function() {
        this.form.submit();
    });

    $('#noticePerPage').on('change', function() {
        var url = new URL(window.location.href);
        url.searchParams.set('per_page', this.value);
        url.searchParams.set('page', '1'); // page 1, or the user lands past the end
        window.location.href = url.toString();
    });

    if (window.noticeStatusUiSyncBound !== true) {
        window.noticeStatusUiSyncBound = true;

        $(document).on('ajaxSuccess.noticeStatusUi', function(event, xhr, settings) {
            if (!settings || !settings.url || settings.url.indexOf('toggle-status') === -1) {
                return;
            }

            var tableName = '';
            var itemId = '';
            var statusValue = '';

            if (typeof settings.data === 'string') {
                var params = new URLSearchParams(settings.data);
                tableName = params.get('table') || '';
                itemId = params.get('id') || '';
                statusValue = params.get('status') || '';
            } else if (settings.data && typeof settings.data === 'object') {
                tableName = settings.data.table || '';
                itemId = settings.data.id || '';
                statusValue = settings.data.status;
            }

            if (tableName !== 'notices_notification' || !itemId) {
                return;
            }

            var isActive = String(statusValue) === '1';
            var $badge = $('.js-notice-status-badge[data-id="' + itemId + '"]');

            if ($badge.length) {
                $badge
                    .removeClass('bg-success-subtle bg-danger-subtle')
                    .addClass(isActive ? 'bg-success-subtle' : 'bg-danger-subtle')
                    .text(isActive ? 'Active' : 'Inactive');
            }

            var $actions = $('.js-notice-delete-actions[data-id="' + itemId + '"]');
            if ($actions.length) {
                // The caption names the action, not the state (§3b).
                $actions.find('.js-notice-toggle-label').text(isActive ? 'Deactivate' : 'Activate');
                $actions.find('.js-notice-delete-enabled').toggleClass('d-none', isActive);
                $actions.find('.js-notice-delete-disabled').toggleClass('d-none', !isActive);
            }
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initNoticeIndexPage);
} else {
    initNoticeIndexPage();
}
</script>
@endpush

@endsection
