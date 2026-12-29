@extends('admin.layouts.master')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css" />

@section('title', 'Discipline Memo')

@section('setup_content')
{{-- flatpickr: same pinned version the feedback pages already use for their range pickers. --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<link rel="stylesheet" href="{{ asset('css/notice-memo-discipline.css') }}?v={{ @filemtime(public_path('css/notice-memo-discipline.css')) ?: time() }}">
<div class="container-fluid disc-page">
    <x-breadcrum title="Send Discipline Memo">
        @if(hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Super Admin') ||
        hasRole('Training Induction Admin') || hasRole('Training-Induction'))
        <button type="button" data-bs-toggle="modal" data-bs-target="#genMemoModal"
            class="btn btn-primary d-inline-flex align-items-center gap-1 px-3 shadow-sm">
            <i class="material-icons material-symbols-rounded" style="font-size:20px;">add</i>
            Generate Discipline Memo
        </button>
        @endif
    </x-breadcrum>
    <x-session_message />

    {{-- Generate Discipline Memo modal --}}
    <div class="modal fade gen-memo-modal" id="genMemoModal" tabindex="-1" aria-labelledby="genMemoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="genMemoModalLabel">Generate Discipline Memo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ route('memo.discipline.discipline_generate_memo_store') }}" method="POST" id="genMemoForm">
                    @csrf
                    <input type="hidden" name="submission_type" value="1">
                    <div class="modal-body">
                        <div class="gm-note">
                            <i class="bi bi-info-circle"></i>
                            As you submit this form the Notice will be automatically sent to the concerned person.
                        </div>

                        <div class="row g-3 mb-2">
                            <div class="col-md-6">
                                <label class="form-label">Course Name <span class="text-danger">*</span></label>
                                <select class="form-select" name="course_master_pk" id="gmCourse" required>
                                    <option value="">Select Course Name</option>
                                    @foreach($courses as $course)
                                        <option value="{{ $course->pk }}">{{ $course->course_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="date_of_memo" id="gmDate" max="{{ date('Y-m-d') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Discipline <span class="text-danger">*</span></label>
                                <select class="form-select" name="discipline_master_pk" id="gmDiscipline" required>
                                    <option value="">Select Discipline</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Discipline Marks <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" class="form-control" name="discipline_marks" id="gmMarks" placeholder="eg. 24.50" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Template <span class="text-muted small">(Optional)</span></label>
                                <select class="form-select" name="memo_notice_template_pk" id="gmTemplate">
                                    <option value="">Select Discipline first</option>
                                </select>
                                <small class="text-muted">Optional. Options depend on the selected discipline.</small>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Select Students <span class="text-danger">*</span></label>
                                <button type="button" class="gm-picker-trigger" id="gmSelectStudents">
                                    <span id="gmSelectedSummary" class="text-muted">Select Students</span>
                                    <i class="bi bi-chevron-down"></i>
                                </button>
                                <div id="gmSelectedHidden"></div>
                            </div>
                        </div>

                        <h6 class="gm-section-title mt-3">Preview</h6>
                        <div class="gm-preview" id="gmPreview">
                            <h5 class="text-center fw-bold mb-1" id="gmPvCourse">Course Name</h5>
                            <p class="text-center mb-0 small">Lal Bahadur Shastri National Academy of Administration, Mussoorie</p>
                            <hr>
                            <p class="mb-2"><strong>Date:</strong> <span id="gmPvDate">—</span></p>
                            {{-- Template body rendered here --}}
                            <div id="gmPvTemplateContent" class="mb-2 small text-muted fst-italic">Select a discipline and template to preview content.</div>
                            <div class="table-responsive">
                                <table class="table table-sm mb-2">
                                    <thead><tr><th>#</th><th>OT</th></tr></thead>
                                    <tbody id="gmPvStudents"><tr><td colspan="2" class="text-muted">No students selected.</td></tr></tbody>
                                </table>
                            </div>
                            <div class="text-end mb-0 small" id="gmPvDirectorBlock" style="display:none;">
                                <div id="gmPvSignature"></div>
                                <strong id="gmPvDirectorName"></strong><br><span id="gmPvDirectorDesig"></span>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label mt-3">Message (If Any)</label>
                            <textarea class="form-control" name="Remark" id="gmRemark" rows="2" placeholder="Enter remarks..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary px-4">Send Discipline Memo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Student List picker (dual-listbox) — opens from "Select Students" --}}
    <div class="modal fade student-picker-modal" id="studentPickerModal" tabindex="-1" aria-labelledby="studentPickerLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="studentPickerLabel">Student List</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="an-dual">
                        <div class="an-panel">
                            <div class="an-panel-title">Defaulter Students</div>
                            <div class="an-search"><i class="bi bi-search"></i><input type="text" class="an-filter" data-target="spAvailable" placeholder="Search"></div>
                            <label class="an-selectall"><input type="checkbox" class="form-check-input an-select-all" data-panel="spAvailable"> Select All</label>
                            <div class="an-list" id="spAvailable"></div>
                        </div>
                        <div class="an-moves">
                            <button type="button" class="an-move-btn" data-move="all-right">Move all right</button>
                            <button type="button" class="an-move-btn" data-move="right">Move right</button>
                            <button type="button" class="an-move-btn" data-move="left">Move left</button>
                            <button type="button" class="an-move-btn" data-move="all-left">Move all left</button>
                        </div>
                        <div class="an-panel">
                            <div class="an-panel-title">Selected Students</div>
                            <div class="an-search"><i class="bi bi-search"></i><input type="text" class="an-filter" data-target="spSelected" placeholder="Search"></div>
                            <label class="an-selectall"><input type="checkbox" class="form-check-input an-select-all" data-panel="spSelected"> Select All</label>
                            <div class="an-list" id="spSelected"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary px-4" id="spSaveBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Column Visibility modal --}}
    <div class="modal fade sn-colvis-modal" id="discColumnModal" tabindex="-1" aria-labelledby="discColumnModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="discColumnModalLabel">Column Visibility</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="sn-colvis-grid" id="discColumnGrid"></div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn-close-colvis" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabs + Download --}}
    <div class="card-body py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="disc-tabs">
            @if(hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Super Admin') || hasRole('Training Induction Admin') || hasRole('Training-Induction'))
            <a href="{{ route('send.notice.management.index') }}" class="disc-tab js-nav-tab">Send Direct Notice</a>
            <a href="{{ route('memo.notice.management.index') }}" class="disc-tab js-nav-tab">Send Memo / Notice</a>
            @endif
            <a href="{{ route('memo.discipline.index') }}" class="disc-tab js-nav-tab active">Send Discipline Memo</a>
        </div>
        @php
            // Built from the controller's own resolved filter values, coerced to strings
            // via ?? '' — NOT request()->query() and NOT route()'s array-param form.
            // ConvertEmptyStringsToNull turns "from_date=" into PHP null before this
            // renders; route()'s array-parameter builder then silently DROPS null-valued
            // keys entirely (while $request->has() on the receiving end still treats an
            // explicitly-present "from_date=" as present). So either of those shortcuts
            // produces a Download link with NO from_date/to_date keys at all whenever no
            // date filter is active — exportCsv() then reads that as "brand new request,
            // default to today-only", silently downloading the wrong (empty) dataset.
            // http_build_query() with real '' strings guarantees the keys stay present.
            $discExportParams = [
                'program_name' => $programNameFilter ?? '',
                'discipline_master_pk' => $disciplineFilter ?? '',
                'status' => $statusFilter ?? '',
                'minor_major' => $categoryFilter ?? '',
                'from_date' => $fromDateFilter ?? '',
                'to_date' => $toDateFilter ?? '',
                'search' => $searchFilter ?? '',
            ];
            $discDownloadUrl = route('memo.discipline.export_csv') . '?' . http_build_query($discExportParams);
            $discDownloadPdfUrl = route('memo.discipline.export_pdf') . '?' . http_build_query($discExportParams);
        @endphp
        <div class="dropdown">
            <button type="button" id="discDownloadToggle" class="disc-download dropdown-toggle border-0" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download"></i> Download
            </button>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="discDownloadToggle">
                <li><a href="{{ $discDownloadUrl }}" id="discDownloadLink" class="dropdown-item"><i class="bi bi-file-earmark-excel me-1"></i> Excel (.xlsx)</a></li>
                <li><a href="{{ $discDownloadPdfUrl }}" id="discDownloadPdfLink" class="dropdown-item"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</a></li>
            </ul>
        </div>
    </div>

    <!-- start Zero Configuration -->
    <div class="card shadow-sm border-0 overflow-hidden">
        <div class="card-body">
            @php
            $today = \Carbon\Carbon::today()->toDateString();
            @endphp
            <form method="GET" action="{{ route('memo.discipline.index') }}" id="filterForm">
                <div class="disc-filter-bar mb-3">
                    <span class="disc-filter-label">Filters</span>

                    <select class="form-select" id="program_name" name="program_name" aria-label="Program Name">
                        <option value="">Program Name</option>
                        @foreach($courses as $course)
                        <option value="{{ $course->pk }}"
                            {{ (string)$programNameFilter == (string)$course->pk ? 'selected' : '' }}>
                            {{ $course->course_name }}</option>
                        @endforeach
                    </select>

                    <select class="form-select" id="discipline_master_pk" name="discipline_master_pk" aria-label="Discipline Type">
                        <option value="">Discipline Type</option>
                        @foreach($disciplines as $disc)
                        <option value="{{ $disc->discipline_name }}" {{ $disciplineFilter == $disc->discipline_name ? 'selected' : '' }}>
                            {{ $disc->discipline_name }}
                        </option>
                        @endforeach
                    </select>

                    <select class="form-select" id="status" name="status" aria-label="Status">
                        <option value="">Status</option>
                        <option value="open" {{ $statusFilter === 'open' ? 'selected' : '' }} title="Recorded or Memo Sent">Open</option>
                        <option value="1" {{ $statusFilter == '1' ? 'selected' : '' }}>Recorded</option>
                        <option value="2" {{ $statusFilter == '2' ? 'selected' : '' }}>Memo Sent</option>
                        <option value="3" {{ $statusFilter == '3' ? 'selected' : '' }}>Closed</option>
                    </select>

                    <select class="form-select" id="minor_major" name="minor_major" aria-label="Category">
                        <option value="">Category</option>
                        <option value="2" {{ (string)$categoryFilter === '2' ? 'selected' : '' }}>Major</option>
                        <option value="1" {{ (string)$categoryFilter === '1' ? 'selected' : '' }}>Minor</option>
                    </select>

                    {{-- Date range (flatpickr, two months side by side).
                         #from_date / #to_date are the REAL filter fields — they carry the names
                         the controller reads and are what FormData submits; the visible input is
                         just the picker's display. They must stay in the form even when empty:
                         the controller treats "from_date absent" as first load (=> today only)
                         but "from_date present and empty" as no date filter (=> all dates), which
                         is what the removed "All" preset used to produce. --}}
                    <div class="disc-daterange-wrap">
                        <i class="bi bi-calendar3 disc-daterange-icon"></i>
                        <input type="text" class="form-control disc-daterange-input" id="discDateRange"
                            placeholder="All dates" autocomplete="off" aria-label="Filter by date range">
                        <button type="button" class="disc-daterange-clear" id="discDateRangeClear"
                            aria-label="Clear date range" title="Clear date range"
                            {{ ($fromDateFilter || $toDateFilter) ? '' : 'hidden' }}>
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <input type="hidden" id="from_date" name="from_date" value="{{ $fromDateFilter }}">
                    <input type="hidden" id="to_date" name="to_date" value="{{ $toDateFilter }}">

                    <a href="{{ route('memo.discipline.index') }}" class="disc-reset">Reset Filters</a>

                    <div class="ms-auto d-flex align-items-center gap-2">
                        <button type="button" class="disc-icon-btn" data-bs-toggle="modal" data-bs-target="#discColumnModal">
                            <i class="bi bi-layout-three-columns"></i> Columns
                        </button>
                        <button type="button" class="disc-icon-btn" id="discSearchToggle" aria-label="Search"><i
                                class="bi bi-search"></i></button>
                        <div class="disc-search-wrap {{ $searchFilter ? '' : 'd-none' }}" id="discSearchWrap" style="position:relative;">
                            <input type="text" class="disc-search-input" id="search" name="search"
                                placeholder="Search..." value="{{ $searchFilter }}" autocomplete="off" style="padding-right:1.9rem;">
                            <button type="button" id="discSearchClear" aria-label="Clear search" title="Clear"
                                style="position:absolute;top:50%;right:.35rem;transform:translateY(-50%);border:0;background:transparent;color:#94a3b8;line-height:1;padding:.15rem;{{ $searchFilter ? '' : 'display:none;' }}">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            <!-- Add this JavaScript for enhanced UX -->
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Update active filter count badge
                function updateFilterCount() {
                    const form = document.getElementById('filterForm');
                    if (!form) return;
                    const inputs = form.querySelectorAll('select, input[type="text"], input[type="date"]');
                    let activeCount = 0;
                    inputs.forEach(function(input) {
                        if ((input.tagName === 'SELECT' && input.value !== '') ||
                            (input.type === 'text' && input.value.trim() !== '') ||
                            (input.type === 'date' && input.value !== '')) {
                            activeCount++;
                        }
                    });
                    const badge = document.getElementById('activeFilterCount');
                    if (badge) badge.textContent = activeCount;
                }

                // Fetch a fully-formed list URL and swap ONLY the list container.
                // The filter form lives OUTSIDE this container, so its values are never
                // touched — that is what keeps filters intact across pagination.
                function discFetchAndRender(url) {
                    const form = document.getElementById('filterForm');
                    const listContainer = document.getElementById('memoDisciplineListContainer');
                    if (!listContainer) return;
                    listContainer.style.opacity = '0.5';
                    fetch(url, {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        })
                        .then(function(r) {
                            return r.text();
                        })
                        .then(function(html) {
                            const parser = new DOMParser();
                            const doc = parser.parseFromString(html, 'text/html');
                            const newSummary = doc.querySelector('#filterSummary');
                            const currentSummary = document.getElementById('filterSummary');
                            if (newSummary) {
                                if (currentSummary) currentSummary.replaceWith(newSummary.cloneNode(true));
                                else if (form) {
                                    const anchor = form.querySelector('.row, .disc-filter-bar');
                                    if (anchor) anchor.appendChild(newSummary.cloneNode(true));
                                }
                            } else if (currentSummary) {
                                currentSummary.remove();
                            }
                            const newList = doc.querySelector('#memoDisciplineListContainer');
                            // Tear down the current DataTable BEFORE its DOM is removed, so its
                            // settings don't leak and block a clean re-init (which can blank the rows).
                            if (window.jQuery && $.fn.DataTable && $.fn.DataTable.isDataTable('#discTable')) {
                                $('#discTable').DataTable().destroy();
                            }
                            if (newList) listContainer.innerHTML = newList.innerHTML;
                            window.history.replaceState({}, '', url);
                            updateFilterCount();

                            // The Download links are static server-rendered hrefs from page
                            // load — without this, they'd keep pointing at whatever
                            // filters were active on that initial load (e.g. today-only)
                            // even after AJAX-applying different filters, silently
                            // exporting the wrong/empty dataset. Reuse this fetch's own
                            // query string (minus per_page, which the export doesn't use).
                            const listParams = new URLSearchParams(url.split('?')[1] || '');
                            listParams.delete('per_page');
                            const excelLink = document.getElementById('discDownloadLink');
                            if (excelLink) {
                                excelLink.href = "{{ route('memo.discipline.export_csv') }}" + '?' + listParams.toString();
                            }
                            const pdfLink = document.getElementById('discDownloadPdfLink');
                            if (pdfLink) {
                                pdfLink.href = "{{ route('memo.discipline.export_pdf') }}" + '?' + listParams.toString();
                            }
                        })
                        .catch(function() {
                            alert('Failed to load records');
                        })
                        .finally(function() {
                            listContainer.style.opacity = '1';
                            if (typeof window.reinitDiscTable === 'function') {
                                window.reinitDiscTable();
                            }
                        });
                }
                window.discFetchAndRender = discFetchAndRender;

                // Apply the filter form (+ current page size) via AJAX — always page 1.
                function applyFiltersAjax() {
                    const form = document.getElementById('filterForm');
                    if (!form) return;
                    const params = new URLSearchParams(new FormData(form));
                    const pp = document.getElementById('discPerPage');
                    if (pp && pp.value) params.set('per_page', pp.value);
                    const q = params.toString();
                    discFetchAndRender("{{ route('memo.discipline.index') }}" + (q ? '?' + q : ''));
                }
                window.applyFiltersAjax = applyFiltersAjax;

                // Pagination is a NORMAL full-page navigation (no AJAX). The links now
                // carry every RESOLVED filter (controller ->appends()), so a reload
                // reproduces the same filtered view on the requested page — filters are
                // preserved and the server returns the rows directly. (AJAX-swapping the
                // DataTable-managed table proved unreliable and could blank the rows.)

                // Page-size dropdown → reload from page 1 with the new size + current filters.
                document.addEventListener('change', function(e) {
                    if (e.target && e.target.id === 'discPerPage') {
                        const form = document.getElementById('filterForm');
                        const params = new URLSearchParams(form ? new FormData(form) : undefined);
                        params.set('per_page', e.target.value);
                        window.location.href = "{{ route('memo.discipline.index') }}" + '?' + params.toString();
                    }
                });

                // Submit form via AJAX instead of full page reload
                const filterForm = document.getElementById('filterForm');
                if (filterForm) {
                    filterForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        applyFiltersAjax();
                    });
                }

                // Initialize filter count
                updateFilterCount();

                // Update count on input change
                document.querySelectorAll('#filterForm select, #filterForm input').forEach(function(input) {
                    input.addEventListener('change', updateFilterCount);
                    input.addEventListener('input', updateFilterCount);
                });

                // Clear Filters button
                const clearFiltersBtn = document.getElementById('clearFiltersBtn');
                if (clearFiltersBtn && filterForm) {
                    clearFiltersBtn.addEventListener('click', function() {
                        filterForm.querySelectorAll('select').forEach(function(s) {
                            s.value = '';
                        });
                        filterForm.querySelectorAll('input[type="text"]').forEach(function(i) {
                            i.value = '';
                        });
                        filterForm.querySelectorAll('input[type="date"]').forEach(function(i) {
                            i.value = '';
                        });
                        applyFiltersAjax();
                    });
                }

                // Toggle Active Filters alert visibility
                document.addEventListener('click', function(e) {
                    const summary = document.getElementById('filterSummary');
                    if (!summary) return;
                    const alertEl = summary.querySelector('.filter-summary-alert');
                    const linkEl = summary.querySelector('.show-filter-details-link');
                    if (!alertEl || !linkEl) return;
                    if (e.target.closest('.filter-summary-close')) {
                        e.preventDefault();
                        alertEl.classList.add('d-none');
                        linkEl.classList.remove('d-none');
                    } else if (e.target.closest('.show-filter-details-link')) {
                        e.preventDefault();
                        alertEl.classList.remove('d-none');
                        linkEl.classList.add('d-none');
                    }
                });
            });

            // Remove specific filter and resubmit
            function removeFilter(filterName) {
                const input = document.querySelector('[name="' + filterName + '"]');
                if (input) input.value = '';
                if (typeof window.applyFiltersAjax === 'function') {
                    window.applyFiltersAjax();
                } else {
                    document.getElementById('filterForm').submit();
                }
            }

            // Remove date filters and resubmit
            function removeDateFilters() {
                document.getElementById('from_date').value = '';
                document.getElementById('to_date').value = '';
                if (typeof window.applyFiltersAjax === 'function') {
                    window.applyFiltersAjax();
                } else {
                    document.getElementById('filterForm').submit();
                }
            }
            </script>

            <hr class="my-3">
            <div class="d-flex align-items-center gap-2 mb-2">
                <button type="button" class="btn btn-sm btn-outline-primary" id="discBulkPdfBtn" disabled>
                    <i class="bi bi-file-earmark-pdf"></i> Download Selected as PDF (ZIP)<span id="discBulkCount"></span>
                </button>
                @if(hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Super Admin') || hasRole('Training Induction Admin') || hasRole('Training-Induction'))
                <button type="button" class="btn btn-sm btn-outline-success" id="discBulkSendBtn" disabled>
                    <i class="material-icons material-symbols-rounded align-middle" style="font-size:16px;">send</i> Send Selected Memos<span id="discBulkSendCount"></span>
                </button>
                @endif
                @if(isTrainingSectionUser())
                <form method="POST" action="{{ route('memo.discipline.ot_marks_visibility') }}" class="ms-auto">
                    @csrf
                    <input type="hidden" name="show" value="{{ $otShowsSubmittedMarks ? 0 : 1 }}">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="otMarksSwitch"
                            {{ $otShowsSubmittedMarks ? 'checked' : '' }} onchange="this.form.submit()">
                        <label class="form-check-label small" for="otMarksSwitch">Show submitted marks on OT page</label>
                    </div>
                </form>
                @endif
            </div>
            <div id="memoDisciplineListContainer">
                <div class="table-responsive">
                    {{-- data-sargam-dt-ui="false": this page uses server-side Laravel
                         pagination with its own .programme-dt-footer below. Opt out of the
                         global DataTables UI enhancer so it doesn't hijack + empty that footer. --}}
                    {{-- data-first-item: the S. No. this page starts at. discRenumberSerial()
                         re-reads it from the DOM on every draw rather than closing over a
                         page-load value, because an AJAX filter swaps a fresh table in here
                         (and always resets to page 1). --}}
                    <table id="discTable" class="table align-middle mb-0 text-nowrap" data-sargam-dt-ui="false"
                        data-first-item="{{ $memos->firstItem() ?? 1 }}">
                        <thead>
                            <tr>
                                <th><input type="checkbox" class="form-check-input" id="discSelectAll" aria-label="Select all"></th>
                                <th>S. No.</th>
                                <th>Program Name</th>
                                <th>Name</th>
                                <th>OT/Participant Code</th>
                                <th>Cadre</th>
                                <th>Email</th>
                                <th>Mobile No.</th>
                                <th>Date of Infraction</th>
                                <th>Infraction</th>
                                <th>Category</th>
                                {{-- Every column here is left-aligned in BOTH the header and its
                                     cell. Adding text-center/text-end to one without the other is
                                     what puts a label on the opposite edge from the values it
                                     labels. --}}
                                <th>Submitted</th>
                                <th>Final</th>
                                <th>Remarks</th>
                                <th>Conclusion Remark</th>
                                <th>Created Date</th>
                                <th>Status</th>
                                @if(! hasRole('Officer Trainee'))
                                <th>Action</th>
                                @endif
                            </tr>
                        </thead>

                        <tbody>
                            @php
                                // Which side of the conversation the current user sees. Depends only
                                // on the viewer's role, not on the row, so it's resolved once here
                                // instead of re-running five hasRole() lookups per rendered row.
                                $discChatType = (hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Super Admin')
                                    || hasRole('Training Induction Admin') || hasRole('Training-Induction')) ? 'admin' : 'OT';
                            @endphp
                            @forelse ($memos as $index => $memo)
                            <tr>
                                <td><input type="checkbox" class="form-check-input disc-row-check" value="{{ $memo->pk }}" data-status="{{ $memo->status }}" aria-label="Select record"></td>
                                <td class="fw-semibold text-muted">{{ $memos->firstItem() + $index }}</td>
                                <td class="fw-semibold">{{ $memo->course->course_name ?? 'N/A' }}</td>
                                <td class="fw-semibold disc-nowrap">{{ $memo->student->display_name ?? 'N/A' }}</td>
                                <td class="text-muted">{{ $memo->student->generated_OT_code ?? 'N/A' }}</td>
                                <td class="text-muted disc-nowrap">{{ $memo->student->cadre->cadre_name ?? 'N/A' }}</td>
                                {{-- ?: not ?? — these two are blank strings far more often than
                                     they are NULL, and both should read "N/A". optional() keeps
                                     it safe when the student row itself is missing. --}}
                                <td class="text-muted">{{ optional($memo->student)->email ?: 'N/A' }}</td>
                                <td class="text-muted disc-nowrap">{{ optional($memo->student)->contact_no ?: 'N/A' }}</td>
                                <td class="text-muted">{{ $memo->date ? \Carbon\Carbon::parse($memo->date)->format('d M Y') : 'N/A' }}</td>
                                <td><span class="badge bg-info-subtle text-info">{{ $memo->discipline->discipline_name ?? 'N/A' }}</span></td>
                                <td>
                                    @if($memo->minor_major == 2)
                                    <span class="badge bg-danger-subtle text-danger">Major</span>
                                    @elseif($memo->minor_major == 1)
                                    <span class="badge bg-secondary-subtle text-secondary">Minor</span>
                                    @else
                                    <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="fw-semibold text-warning">{{ $memo->mark_deduction_submit }}</td>
                                <td class="fw-semibold text-danger">{{ $memo->final_mark_deduction }}</td>
                                @php
                                    // One source of truth for the three status presentations. They
                                    // were three near-identical branches whose only real differences
                                    // are these four values — everything else was copy-pasted, so the
                                    // markup could drift apart per status (and had).
                                    // Keys match the Status filter dropdown: 1 Recorded, 2 Memo Sent, 3 Closed.
                                    $discStatus = match ((int) $memo->status) {
                                        1 => ['class' => 'bg-success-subtle text-success', 'icon' => 'bi-check-circle', 'label' => 'Recorded', 'chat' => false],
                                        2 => ['class' => 'bg-warning-subtle text-warning', 'icon' => 'bi-envelope', 'label' => 'Memo Sent', 'chat' => true],
                                        default => ['class' => 'bg-secondary-subtle text-secondary', 'icon' => 'bi-lock', 'label' => 'Closed', 'chat' => true],
                                    };
                                    // Everything this row shows, for the Read more modal (partials/remark_cell).
                                    $memoDetails = [
                                        ['title' => 'Officer Trainee', 'fields' => [
                                            ['label' => 'Name', 'value' => $memo->student->display_name ?? 'N/A'],
                                            ['label' => 'OT/Participant Code', 'value' => $memo->student->generated_OT_code ?? 'N/A'],
                                            ['label' => 'Cadre', 'value' => $memo->student->cadre->cadre_name ?? 'N/A'],
                                            ['label' => 'Program Name', 'value' => $memo->course->course_name ?? 'N/A'],
                                            ['label' => 'Email', 'value' => optional($memo->student)->email ?: 'N/A'],
                                            ['label' => 'Mobile No.', 'value' => optional($memo->student)->contact_no ?: 'N/A'],
                                        ]],
                                        ['title' => 'Memo', 'fields' => [
                                            ['label' => 'Infraction', 'value' => $memo->discipline->discipline_name ?? 'N/A', 'badge' => 'bg-info-subtle text-info'],
                                            ['label' => 'Category', 'value' => $memo->minor_major == 2 ? 'Major' : ($memo->minor_major == 1 ? 'Minor' : '—'),
                                                'badge' => $memo->minor_major == 2 ? 'bg-danger-subtle text-danger' : ($memo->minor_major == 1 ? 'bg-secondary-subtle text-secondary' : null)],
                                            ['label' => 'Date of Infraction', 'value' => $memo->date ? \Carbon\Carbon::parse($memo->date)->format('d M Y') : 'N/A'],
                                            ['label' => 'Created Date', 'value' => !empty($memo->created_date) ? \Carbon\Carbon::parse($memo->created_date)->format('d M Y') : 'N/A'],
                                            ['label' => 'Submitted', 'value' => $memo->mark_deduction_submit],
                                            ['label' => 'Final', 'value' => $memo->final_mark_deduction],
                                            ['label' => 'Status', 'value' => $discStatus['label'], 'badge' => $discStatus['class']],
                                        ]],
                                        ['title' => 'Remarks', 'fields' => [
                                            ['label' => 'Remarks', 'value' => $memo->remarks, 'wide' => true],
                                            ['label' => 'Conclusion Remark', 'value' => $memo->conclusion_remark, 'wide' => true],
                                        ]],
                                    ];
                                @endphp
                                <td class="text-muted disc-wrap">@include('admin.memo_discipline.partials.remark_cell', ['text' => $memo->remarks, 'details' => $memoDetails])</td>
                                <td class="text-muted disc-wrap">@include('admin.memo_discipline.partials.remark_cell', ['text' => $memo->conclusion_remark, 'details' => $memoDetails])</td>
                                <td class="text-muted">{{ !empty($memo->created_date) ? \Carbon\Carbon::parse($memo->created_date)->format('d M Y') : 'N/A' }}</td>

                                <!-- Status -->
                                <td class="disc-status-cell">
                                    <span class="badge disc-status {{ $discStatus['class'] }}">
                                        <i class="bi {{ $discStatus['icon'] }}"></i> {{ $discStatus['label'] }}
                                    </span>
                                    {{-- .disc-status-links centres the text link against the taller
                                         Material chat icon and owns the spacing via gap. --}}
                                    <div class="disc-status-links">
                                        <a href="{{ route('memo.discipline.memo.show', encrypt($memo->pk)) }}"
                                            class="link-primary small fw-medium">View Memo</a>
                                        @if($discStatus['chat'])
                                        <a class="text-success view-conversation" data-bs-toggle="offcanvas"
                                            data-bs-target="#chatOffcanvas" data-id="{{ $memo->pk }}"
                                            data-type="{{ $discChatType }}" title="Open chat">
                                            <i class="material-icons material-symbols-rounded">chat</i>
                                        </a>
                                        @endif
                                    </div>
                                </td>

                                <!-- Action -->
                                @if(! hasRole('Officer Trainee'))
                                <td class="disc-action-cell">
                                    {{-- .disc-actions is a flex row: it puts every control on one
                                         shared centre line regardless of whether it's a bordered
                                         button, a borderless icon or the "—" placeholder, and owns
                                         the spacing via gap (no per-button me-*/ms-* margins). --}}
                                    <div class="disc-actions">
                                        @if(hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Super Admin') || hasRole('Training Induction Admin') || hasRole('Training-Induction'))
                                        @if($memo->status == 1)
                                        <button class="btn btn-sm btn-outline-secondary btn-edit-memo border-0"
                                            data-id="{{ $memo->pk }}" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-primary border-0 bg-transparent text-primary" data-discipline="{{ $memo->pk }}"
                                            id="sendMemoBtn" title="Send Memo">
                                            <i class="material-icons material-symbols-rounded">send</i>
                                        </button>
                                        @elseif($memo->status == 2)
                                        <a href="{{ route('memo.discipline.memo.show', encrypt($memo->pk)) }}"
                                            class="btn btn-sm btn-outline-danger border-0 bg-transparent text-primary" title="Close Memo">
                                            <i class="material-icons material-symbols-rounded">close</i> Close
                                        </a>
                                        @else
                                        <span class="text-muted small">—</span>
                                        @endif
                                        {{-- Delete: admins/faculty only, hard-deletes the discipline memo + its chat.
                                             Active only while the memo is open (Recorded/Memo Sent); disabled once closed. --}}
                                        @php $isMemoClosed = !in_array($memo->status, [1, 2]); @endphp
                                        <a href="javascript:void(0)"
                                            class="btn btn-sm btn-outline-danger discipline-delete-record border-0 bg-transparent text-primary {{ $isMemoClosed ? 'disabled' : '' }}"
                                            data-id="{{ $memo->pk }}"
                                            title="{{ $isMemoClosed ? 'Cannot delete a closed memo' : 'Delete' }}"
                                            @if($isMemoClosed) aria-disabled="true" tabindex="-1" @endif>
                                            <i class="material-icons material-symbols-rounded">delete</i>
                                        </a>
                                        @else
                                        <span class="text-muted small">—</span>
                                        @endif
                                    </div>
                                </td>
                                @endif
                            </tr>
                            @empty
                            <tr>
                                <td colspan="{{ hasRole('Officer Trainee') ? 17 : 18 }}" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                    <span class="fw-medium">No memo records available</span>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <!-- Pagination (design-system footer: numbered pages + "Showing [N] of M items") -->
                @php
                    $discPerPage = (string) request('per_page', '10');
                    if (!in_array($discPerPage, ['10', '25', '50', '100', '200', 'all'], true)) $discPerPage = '10';
                @endphp
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                    <div class="programme-dt-pagination">
                        {{ $memos->links('vendor.pagination.custom') }}
                    </div>
                    <div class="programme-dt-count d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                        <div class="dataTables_length">
                            <label class="mb-0">Showing
                                <select id="discPerPage" class="form-select form-select-sm" aria-label="Rows per page">
                                    @foreach(['10' => '10', '25' => '25', '50' => '50', '100' => '100', '200' => '200', 'all' => 'All'] as $ppValue => $ppLabel)
                                    <option value="{{ $ppValue }}" {{ $discPerPage === $ppValue ? 'selected' : '' }}>{{ $ppLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <div class="dataTables_info">of {{ number_format($memos->total()) }} items</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- end Zero Configuration -->

    @include('admin.memo_discipline.partials.remark_modal')

    {{-- Edit Discipline Memo modal --}}
    <div class="modal fade gen-memo-modal" id="editMemoModal" tabindex="-1" aria-labelledby="editMemoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="editMemoModalLabel">Edit Discipline Memo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editMemoForm">
                    @csrf
                    <input type="hidden" id="editMemoPk">
                    <div class="modal-body">
                        <div class="alert alert-info d-flex align-items-center gap-2 py-2 mb-3" id="editMemoCategoryBanner">
                            <i class="bi bi-info-circle"></i>
                            <span id="editMemoCategoryBannerText"></span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Course</label>
                                <input type="text" id="editMemoCourse" class="form-control" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Participant</label>
                                <input type="text" id="editMemoStudent" class="form-control" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
                                <input type="date" id="editMemoDate" name="date" class="form-control" max="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Discipline <span class="text-danger">*</span></label>
                                <select id="editMemoDiscipline" name="discipline_master_pk" class="form-select" required>
                                    <option value="">Select Discipline</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Discipline Marks <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" id="editMemoMarks" name="mark_deduction_submit" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold d-block">Category <span class="text-danger">*</span></label>
                                <div class="d-flex gap-3 pt-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="minor_major" id="editMemoMajor" value="2" required>
                                        <label class="form-check-label" for="editMemoMajor">Major</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="minor_major" id="editMemoMinor" value="1" required>
                                        <label class="form-check-label" for="editMemoMinor">Minor</label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Template</label>
                                <select id="editMemoTemplate" name="memo_notice_template_pk" class="form-select">
                                    <option value="">Select Discipline first</option>
                                </select>
                                <small class="text-muted">Changes to match the selected discipline.</small>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Remarks</label>
                                <textarea id="editMemoRemarks" name="remarks" class="form-control" rows="3" placeholder="Enter remarks..."></textarea>
                            </div>
                        </div>

                        <h6 class="gm-section-title mt-3">Preview</h6>
                        <div class="gm-preview" id="editMemoPreview">
                            <h5 class="text-center fw-bold mb-1" id="emPvCourse">Course Name</h5>
                            <p class="text-center mb-0 small">Lal Bahadur Shastri National Academy of Administration, Mussoorie</p>
                            <hr>
                            <p class="mb-2"><strong>Date:</strong> <span id="emPvDate">—</span></p>
                            <div id="emPvTemplateContent" class="mb-2 small text-muted fst-italic">Select a discipline to preview content.</div>
                            <div class="table-responsive">
                                <table class="table table-sm mb-2">
                                    <thead><tr><th>#</th><th>OT</th></tr></thead>
                                    <tbody id="emPvStudents"><tr><td colspan="2" class="text-muted">—</td></tr></tbody>
                                </table>
                            </div>
                            <div class="text-end mb-0 small" id="emPvDirectorBlock" style="display:none;">
                                <div id="emPvSignature"></div>
                                <strong id="emPvDirectorName"></strong><br><span id="emPvDirectorDesig"></span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary px-4" id="editMemoSaveBtn">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Enhanced Offcanvas with GIGW Guidelines -->
    <div class="offcanvas offcanvas-end" tabindex="-1" id="chatOffcanvas" aria-labelledby="conversationTopic"
        role="dialog">
        <div class="offcanvas-header">
            <div class="d-flex flex-column w-100">
                <h4 class="offcanvas-title mb-2" id="conversationTopic">
                    <i class="material-symbols-rounded me-2" style="vertical-align: middle; font-size: 24px;">forum</i>
                    Conversation
                </h4>
                <h5 id="type_side_menu">Loading...</h5>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close conversation panel"
                title="Close">
            </button>
        </div>
        <input type="hidden" id="userType" value="" aria-hidden="true">

        <div class="offcanvas-body d-flex flex-column">
            <!-- Chat Body with Enhanced Styling -->
            <div class="chat-body flex-grow-1" id="chatBody" role="log" aria-live="polite"
                aria-label="Conversation messages">
                <div class="d-flex align-items-center justify-content-center h-100">
                    <div class="text-center">
                        <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Loading conversation...</span>
                        </div>
                        <p class="text-muted">Loading conversation...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13"></script>

@push('scripts')
<script>
$(document).ready(function() {

    @php
        // Column 0 is the select checkbox, column 1 is S. No. — neither is orderable.
        $discActionTargets = hasRole('Officer Trainee') ? '[0, 1]' : '[0, 1, -1]';
    @endphp

    // Maps #discTable header column index -> the sort key exportCsv() understands.
    // Must stay in the same order as the <th> cells. Blank entries (checkbox, S. No.,
    // Action) are not orderable, so they never produce a sort key.
    var DISC_COLUMN_SORT_KEYS = ['', '', 'program', 'name', 'ot_code', 'cadre', 'email',
        'mobile', 'date', 'infraction', '', 'submitted', 'final', 'remarks',
        'conclusion_remark', 'created_date', 'status', ''
    ];

    // Maps #discTable header column index -> the export column key the server's
    // ?cols= filter understands. Must stay in the same order as the <th> cells.
    // null = a column that isn't in the Excel/PDF at all (the select box, Category,
    // Action), so hiding those changes nothing in a download.
    var DISC_EXPORT_COLUMN_KEYS = ['', 'sno', 'program', 'name', 'ot_code', 'cadre',
        'email', 'mobile', 'date', 'infraction', '', 'submitted', 'final', 'remarks',
        'conclusion_remark', 'created_date', 'status', ''
    ];
    var DISC_EXPORT_COL_COUNT = DISC_EXPORT_COLUMN_KEYS.filter(Boolean).length;

    // ── Remembered column visibility ──
    // Persisted in localStorage, so the choice survives a refresh, an AJAX filter,
    // and a logout/login on this browser. Keyed by user id so two people sharing a
    // machine don't inherit each other's hidden columns.
    //
    // The stored value is a list of column LABELS, deliberately NOT indices:
    // indices shift the moment a column is added to the table (adding Email/Mobile
    // did exactly that), which would silently hide the wrong columns for everyone
    // holding an older saved preference. A label that no longer matches any header
    // is simply ignored, so a renamed column comes back VISIBLE rather than hiding
    // something else — the safe direction to fail in.
    var DISC_COLVIS_KEY = 'sargam.disciplineMemo.hiddenCols.{{ auth()->id() ?? 'guest' }}';

    window.discReadHiddenCols = function () {
        try {
            var raw = window.localStorage.getItem(DISC_COLVIS_KEY);
            var arr = raw ? JSON.parse(raw) : [];
            return Array.isArray(arr) ? arr : [];
        } catch (e) {
            return []; // private mode / storage disabled / corrupt value
        }
    };

    window.discSaveHiddenCols = function () {
        var hidden = [];
        document.querySelectorAll('.disc-col-toggle').forEach(function (cb) {
            if (!cb.checked) hidden.push(cb.dataset.label);
        });
        try {
            window.localStorage.setItem(DISC_COLVIS_KEY, JSON.stringify(hidden));
        } catch (e) { /* storage unavailable — the preference just won't persist */ }
    };

    // Keep the Download links' (Excel + PDF) ?cols= in sync with the Column
    // Visibility modal, so a column hidden on screen is left out of the download
    // too. The checkboxes are the source of truth, not the DOM: the table markup
    // is replaced wholesale on every AJAX filter, which resets the cells' inline
    // display, while the modal lives outside that container and keeps its state.
    window.discUpdateDownloadCols = function () {
        var toggles = document.querySelectorAll('.disc-col-toggle');
        var keys = [];
        toggles.forEach(function (cb) {
            var key = DISC_EXPORT_COLUMN_KEYS[parseInt(cb.dataset.col, 10)];
            if (key && cb.checked) keys.push(key);
        });

        ['discDownloadLink', 'discDownloadPdfLink'].forEach(function (id) {
            var link = document.getElementById(id);
            if (!link) return;
            var base = link.href.split('?')[0];
            var params = new URLSearchParams(link.href.split('?')[1] || '');
            params.delete('cols');
            // Omit ?cols= entirely while nothing is hidden (and before the modal has
            // been built) — the server reads "no cols" as "every column", so the
            // common case keeps a clean URL and the original behaviour.
            if (toggles.length && keys.length !== DISC_EXPORT_COL_COUNT) {
                params.set('cols', keys.join(','));
            }
            link.href = base + '?' + params.toString();
        });
    };

    // Re-apply the modal's column choices to a freshly rendered table. Without this
    // an AJAX filter would bring hidden columns back on screen while their
    // checkboxes still read as unticked (and the export would then disagree).
    window.discApplyColumnVisibility = function () {
        var toggles = document.querySelectorAll('.disc-col-toggle');
        if (toggles.length) {
            toggles.forEach(function (cb) {
                var nth = parseInt(cb.dataset.col, 10) + 1;
                $('#discTable tr').each(function () {
                    $(this).children(':nth-child(' + nth + ')').toggle(cb.checked);
                });
            });
            return;
        }

        // First paint: the Columns modal is built in a LATER ready handler, so there
        // are no checkboxes to read yet. Fall back to the saved labels — otherwise
        // hidden columns would flash back onto the screen on every page load until
        // that handler runs.
        var hidden = window.discReadHiddenCols();
        if (!hidden.length) return;
        $('#discTable thead th').each(function (i) {
            if (hidden.indexOf($(this).text().trim()) === -1) return;
            var nth = i + 1;
            $('#discTable tr').each(function () {
                $(this).children(':nth-child(' + nth + ')').hide();
            });
        });
    };

    // Keep the Download links' (Excel + PDF) sort_col/sort_dir in sync with however
    // the table is currently sorted on screen — whatever order the data is in on
    // the page is the order it should download in.
    window.discUpdateDownloadSort = function () {
        ['discDownloadLink', 'discDownloadPdfLink'].forEach(function (id) {
            var link = document.getElementById(id);
            if (!link) return;
            var base = link.href.split('?')[0];
            var params = new URLSearchParams(link.href.split('?')[1] || '');
            params.delete('sort_col');
            params.delete('sort_dir');
            if (window.discSortCol) {
                params.set('sort_col', window.discSortCol);
                params.set('sort_dir', window.discSortDir || 'asc');
            }
            link.href = base + '?' + params.toString();
        });
    };

    $(document).on('order.dt', '#discTable', function () {
        var order = $('#discTable').DataTable().order();
        var key = order && order.length ? DISC_COLUMN_SORT_KEYS[order[0][0]] : '';
        window.discSortCol = key || null;
        window.discSortDir = key ? order[0][1] : null;
        window.discUpdateDownloadSort();
    });

    // ── Bulk "Download Selected as PDF (ZIP)" ──
    // Checkboxes live inside #memoDisciplineListContainer, which gets replaced
    // wholesale on every AJAX filter/reinit — delegate from a stable ancestor
    // instead of binding to the checkboxes directly.
    window.discUpdateBulkPdfState = function () {
        var checked = document.querySelectorAll('.disc-row-check:checked');
        var btn = document.getElementById('discBulkPdfBtn');
        var countEl = document.getElementById('discBulkCount');
        if (btn) btn.disabled = checked.length === 0;
        if (countEl) countEl.textContent = checked.length ? ' (' + checked.length + ')' : '';

        // Only "Recorded" (status 1) rows are eligible to send — already-sent/closed
        // rows are excluded from this count so the button never implies it will
        // (re)send something it can't. Checking one alongside eligible rows just
        // silently leaves it out, same as the server-side skip in sendMemoBulk().
        var sendableChecked = Array.from(checked).filter(function (cb) { return cb.dataset.status === '1'; });
        var sendBtn = document.getElementById('discBulkSendBtn');
        var sendCountEl = document.getElementById('discBulkSendCount');
        if (sendBtn) sendBtn.disabled = sendableChecked.length === 0;
        if (sendCountEl) sendCountEl.textContent = sendableChecked.length ? ' (' + sendableChecked.length + ')' : '';

        var selectAll = document.getElementById('discSelectAll');
        var all = document.querySelectorAll('.disc-row-check');
        if (selectAll) selectAll.checked = all.length > 0 && checked.length === all.length;
    };

    $(document).on('change', '#discSelectAll', function () {
        var checked = this.checked;
        document.querySelectorAll('.disc-row-check').forEach(function (cb) { cb.checked = checked; });
        window.discUpdateBulkPdfState();
    });

    $(document).on('change', '.disc-row-check', function () {
        window.discUpdateBulkPdfState();
    });

    $(document).on('click', '#discBulkPdfBtn', function () {
        var ids = Array.from(document.querySelectorAll('.disc-row-check:checked')).map(function (cb) { return cb.value; });
        if (!ids.length) return;

        var form = document.createElement('form');
        form.method = 'POST';
        form.action = "{{ route('memo.discipline.export_pdf_zip') }}";
        form.style.display = 'none';

        var csrf = document.createElement('input');
        csrf.type = 'hidden';
        csrf.name = '_token';
        csrf.value = "{{ csrf_token() }}";
        form.appendChild(csrf);

        ids.forEach(function (id) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();
    });

    // ── Bulk "Send Selected Memos" ──
    // Reuses the same .disc-row-check selection as the PDF bulk action above. The
    // server (sendMemoBulk) silently skips any selected row that isn't status 1
    // "Recorded" (already sent/closed), so a mixed-status selection is safe — the
    // response's sent/skipped counts are surfaced back to the user.
    $(document).on('click', '#discBulkSendBtn', function () {
        var ids = Array.from(document.querySelectorAll('.disc-row-check:checked'))
            .filter(function (cb) { return cb.dataset.status === '1'; })
            .map(function (cb) { return cb.value; });
        if (!ids.length) return;

        Swal.fire({
            title: 'Are you sure?',
            text: 'Send memo to ' + ids.length + ' selected record(s)?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, send it!'
        }).then(function (result) {
            if (!result.isConfirmed) return;

            $.ajax({
                url: "{{ route('memo.discipline.sendMemoBulk') }}",
                type: 'POST',
                data: {
                    _token: "{{ csrf_token() }}",
                    ids: ids
                },
                success: function (response) {
                    Swal.fire('Done!', response.message, 'success').then(function () {
                        location.reload();
                    });
                },
                error: function () {
                    Swal.fire('Error!', 'Something went wrong.', 'error');
                }
            });
        });
    });

    // ── S. No. is a display counter, not data ──
    // The server prints each row's position in the UNSORTED page. DataTables sorts
    // client-side by moving the <tr>s, so each number would travel with its row and
    // the column would read 7, 3, 10, 1... after sorting. Renumber in display order
    // after every draw. (The downloads were never affected: they send sort_col to
    // the server, which re-sorts and re-numbers the rows itself.)
    var DISC_SERIAL_COL = 1; // header index of "S. No."

    window.discRenumberSerial = function () {
        var table = document.getElementById('discTable');
        if (!table) return;

        var n = parseInt(table.dataset.firstItem, 10);
        if (isNaN(n)) n = 1;

        table.querySelectorAll('tbody > tr').forEach(function (row) {
            // The empty-state row is one colspan cell — nothing to number.
            if (row.children.length <= DISC_SERIAL_COL) return;
            row.children[DISC_SERIAL_COL].textContent = n++;
        });
    };

    // ── Freeze the leading columns while the table scrolls horizontally ──
    // Each pinned column's `left` is the summed width of the pinned columns
    // before it. Those widths depend on content, sort, the Columns modal and the
    // viewport, so they're measured here rather than hard-coded in CSS.
    // select, S. No., Program Name, Name. Exposed on window so the Column
    // Visibility modal (built in a separate ready handler) can lock these.
    var DISC_FROZEN_COLS = window.DISC_FROZEN_COLS = 4;

    window.discFreezeColumns = function () {
        var table = document.getElementById('discTable');
        var scroller = table ? table.closest('.table-responsive') : null;
        if (!table || !scroller) return;

        // Re-runs on sort/filter/resize/colvis, so always start from a clean slate.
        table.querySelectorAll('.disc-sticky').forEach(function (cell) {
            cell.classList.remove('disc-sticky', 'disc-sticky-edge');
            cell.style.left = '';
        });

        var headCells = table.querySelectorAll('thead > tr > th');
        if (headCells.length < DISC_FROZEN_COLS) return;

        // Measure from the header: it's the one row guaranteed to hold exactly one
        // cell per column. Columns hidden via the Columns modal have no width and
        // must not be pinned, but the ones after them still shift left.
        var offsets = [], running = 0, lastVisible = -1;
        for (var i = 0; i < DISC_FROZEN_COLS; i++) {
            if (window.getComputedStyle(headCells[i]).display === 'none') {
                offsets.push(null);
                continue;
            }
            offsets.push(running);
            running += headCells[i].getBoundingClientRect().width;
            lastVisible = i;
        }
        if (lastVisible === -1) return;

        // Pinning only helps while there's still room to read the rest. On a narrow
        // viewport four frozen columns would swallow the scrollable area, so leave
        // the table alone and let it scroll normally.
        if (running > scroller.clientWidth * 0.6) return;

        table.querySelectorAll('thead > tr, tbody > tr').forEach(function (row) {
            // The empty-state row is a single colspan cell — nothing to pin.
            if (row.children.length < headCells.length) return;
            for (var i = 0; i < DISC_FROZEN_COLS; i++) {
                if (offsets[i] === null) continue;
                var cell = row.children[i];
                cell.classList.add('disc-sticky');
                cell.style.left = offsets[i] + 'px';
                if (i === lastVisible) cell.classList.add('disc-sticky-edge');
            }
        });
    };

    // Sorting rebuilds the rows: renumber S. No. into the new display order, then
    // re-measure the frozen columns (the redraw drops their inline offsets).
    $(document).on('draw.dt', '#discTable', function () {
        window.discRenumberSerial();
        window.discFreezeColumns();
    });

    var discResizeTimer = null;
    $(window).on('resize', function () {
        clearTimeout(discResizeTimer);
        discResizeTimer = setTimeout(window.discFreezeColumns, 150);
    });

    window.reinitDiscTable = function () {
        if ($.fn.DataTable.isDataTable('#discTable')) {
            $('#discTable').DataTable().destroy();
        }
        // A fresh (re)load always starts from the server's own order (pk desc),
        // so the download link's sort should reset to match — until the user
        // clicks a column header again.
        window.discSortCol = null;
        window.discSortDir = null;
        window.discUpdateDownloadSort();
        window.discUpdateBulkPdfState();
        // The table markup is brand new after an AJAX filter — re-apply the hidden
        // columns to it, and re-stamp ?cols= onto the rebuilt Download links.
        window.discApplyColumnVisibility();
        window.discUpdateDownloadCols();
        if ($('#discTable tbody tr td[colspan]').length === 0) {
            $('#discTable').DataTable({
                paging: false,
                searching: false,
                ordering: true,
                info: false,
                order: [],
                // The app-wide DataTables default turns this on, which makes DataTables
                // treat column 0 (the select checkbox) as its "responsive control" column
                // — clicking the checkbox then also toggles a child detail row. This table
                // already handles overflow via its own horizontal scroll, so responsive
                // column-collapsing isn't needed here.
                responsive: false,
                columnDefs: [
                    { orderable: false, targets: {!! $discActionTargets !!} }
                ]
            });
        }
        // After init (and on the empty-state path, where no DataTable is created
        // and so no draw.dt ever fires).
        window.discRenumberSerial();
        window.discFreezeColumns();
    };

    window.reinitDiscTable();
});
</script>
@endpush

@push('scripts')
<script>
$(document).ready(function() {
    const disciplineChoicesIds = ['program_name', 'discipline_master_pk', 'status', 'minor_major'];

    function initDisciplineChoices() {
        if (typeof window.Choices === 'undefined') return;
        disciplineChoicesIds.forEach(function(id) {
            const el = document.getElementById(id);
            if (!el || el.dataset.choicesInitialized === 'true') return;

            new Choices(el, {
                shouldSort: false,
                searchEnabled: true,
                searchResultLimit: 50,
                itemSelectText: '',
                allowHTML: false,
                classNames: {
                    containerInner: ['choices__inner', 'form-select', 'shadow-sm'],
                    input: ['choices__input', 'form-control', 'form-control-sm', 'border-0',
                        'shadow-none', 'my-1'
                    ],
                    inputCloned: ['choices__input--cloned'],
                    listDropdown: ['choices__list--dropdown', 'dropdown-menu', 'mt-1', 'p-0',
                        'shadow-sm', 'w-100'
                    ],
                    item: ['choices__item', 'dropdown-item', 'rounded-0'],
                    itemSelectable: ['choices__item--selectable'],
                    itemDisabled: ['choices__item--disabled', 'disabled'],
                    itemChoice: ['choices__item--choice'],
                    placeholder: ['choices__placeholder', 'text-muted', 'opacity-75'],
                    highlightedState: ['is-highlighted', 'active'],
                    notice: ['choices__notice', 'dropdown-item-text', 'text-muted', 'small',
                        'py-2'
                    ]
                }
            });

            el.dataset.choicesInitialized = 'true';
        });
    }

    initDisciplineChoices();

    /* ===============================
       FILTER (AJAX - no page refresh)
    =============================== */
    function discRunFilter() {
        if (typeof window.applyFiltersAjax === 'function') {
            window.applyFiltersAjax();
        } else {
            $('#filterForm')[0].submit();
        }
    }

    // #from_date/#to_date are hidden and written by the picker below, so they never
    // fire a change event of their own — the picker calls discRunFilter() directly.
    $('#program_name, #discipline_master_pk, #status, #minor_major').on('change', discRunFilter);

    /* ── Date range picker (two months, like a range calendar) ── */
    // Local Y-m-d. NOT toISOString(), which converts to UTC first and so reports the
    // previous day for any date picked while east of UTC (IST is +5:30).
    function discFmt(d) {
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    var discFrom = document.getElementById('from_date');
    var discTo = document.getElementById('to_date');
    var discClearBtn = document.getElementById('discDateRangeClear');

    function discSyncClearBtn() {
        if (discClearBtn) discClearBtn.hidden = !(discFrom.value || discTo.value);
    }

    var discRangePicker = null;
    if (window.flatpickr) {
        discRangePicker = flatpickr('#discDateRange', {
            mode: 'range',
            showMonths: 2,
            dateFormat: 'Y-m-d',
            maxDate: "{{ $today }}",
            defaultDate: [discFrom.value, discTo.value].filter(Boolean),
            onReady: function(selectedDates, dateStr, inst) {
                inst.calendarContainer.classList.add('disc-flatpickr');
            },
            onChange: function(selectedDates) {
                // Range mode fires once on the first click too. Wait for both ends,
                // otherwise every range would filter twice — once as a bogus
                // single-day range on the way to the real one.
                if (selectedDates.length === 1) return;
                if (selectedDates.length === 2) {
                    discFrom.value = discFmt(selectedDates[0]);
                    discTo.value = discFmt(selectedDates[1]);
                } else {
                    discFrom.value = '';
                    discTo.value = '';
                }
                discSyncClearBtn();
                discRunFilter();
            }
        });
    }

    // Clearing = submit both dates present but EMPTY, which the controller reads as
    // "no date filter" (all dates) rather than as a first load (today only).
    $('#discDateRangeClear').on('click', function() {
        // clear(false): don't fire onChange, or the filter would run twice — once
        // from the picker's own change and again from this handler.
        if (discRangePicker) discRangePicker.clear(false);
        discFrom.value = '';
        discTo.value = '';
        discSyncClearBtn();
        discRunFilter();
    });

    /* ── Search: toggle, live (debounced) filtering, clear ── */
    $('#discSearchToggle').on('click', function() {
        var $wrap = $('#discSearchWrap');
        $wrap.toggleClass('d-none');
        if (!$wrap.hasClass('d-none')) {
            $('#search').trigger('focus');
        }
    });

    var discSearchTimer = null;
    $('#search').on('input', function() {
        $('#discSearchClear').toggle(this.value.length > 0);
        clearTimeout(discSearchTimer);
        discSearchTimer = setTimeout(discRunFilter, 350); // search as you type
    });
    $('#search').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(discSearchTimer);
            discRunFilter();
        }
    });
    $('#discSearchClear').on('click', function() {
        var $s = $('#search');
        $s.val('');
        $(this).hide();
        clearTimeout(discSearchTimer);
        discRunFilter();
        $s.trigger('focus');
    });

    /* ── Column Visibility modal (built from the actual header cells) ── */
    var $discGrid = $('#discColumnGrid');
    // Whatever the user hid last time (see DISC_COLVIS_KEY) comes back unticked.
    var discHidden = window.discReadHiddenCols();
    $('#discTable thead th').each(function(i) {
        // Header cells with no text aren't real, nameable columns — the only one is
        // the row-select checkbox column, which held the select-all box and so used
        // to be listed as a meaningless "Column 1" chip that let you hide the row
        // checkboxes. No label, no chip.
        var label = $(this).text().trim();
        if (!label) return;

        // Frozen (pinned) columns must always stay visible — hiding one would leave
        // a gap in the sticky block — so their toggle is locked on and disabled.
        var frozen = i < window.DISC_FROZEN_COLS;
        var lockTitle = 'Frozen column — always visible';

        var id = 'discCol' + i;
        var $checkbox = $('<input type="checkbox" class="form-check-input disc-col-toggle">')
            .attr({ id: id, 'data-col': i, 'data-label': label })
            .prop('checked', frozen ? true : discHidden.indexOf(label) === -1);
        if (frozen) {
            $checkbox.prop('disabled', true);
        }

        var $chip = $('<label class="sn-colvis-chip' + (frozen ? ' sn-colvis-chip--locked' : '') + '">')
            .attr({ 'for': id, title: frozen ? lockTitle : label })
            .append($checkbox)
            .append(' ')
            .append($('<span>').text(label));
        if (frozen) {
            $chip.append($('<i class="bi bi-lock-fill sn-colvis-lock" aria-hidden="true">'));
        }
        $discGrid.append($chip);
    });

    // Normalise storage: a column that is now frozen must not linger in a
    // previously-saved hidden list, or discApplyColumnVisibility would fight the lock.
    window.discSaveHiddenCols();
    $discGrid.on('change', '.disc-col-toggle', function() {
        window.discSaveHiddenCols();
        var nth = parseInt($(this).data('col'), 10) + 1;
        var show = this.checked;
        $('#discTable tr').each(function() {
            $(this).children(':nth-child(' + nth + ')').toggle(show);
        });
        // Hiding/showing a column changes the width every frozen column to its
        // right is offset by, so the pinned offsets have to be re-measured.
        if (typeof window.discFreezeColumns === 'function') {
            window.discFreezeColumns();
        }
        // Whatever is hidden on screen must also be left out of the downloads.
        if (typeof window.discUpdateDownloadCols === 'function') {
            window.discUpdateDownloadCols();
        }
    });

    // The grid above is built from the header cells on ready, i.e. AFTER the first
    // reinitDiscTable() ran with no checkboxes to read. Now that they exist, apply
    // the restored state to the table for real and stamp the Download links to
    // match, so a remembered hidden column is left out of the exports too.
    if (typeof window.discApplyColumnVisibility === 'function') {
        window.discApplyColumnVisibility();
    }
    if (typeof window.discFreezeColumns === 'function') {
        window.discFreezeColumns();
    }
    if (typeof window.discUpdateDownloadCols === 'function') {
        window.discUpdateDownloadCols();
    }

    /* ── Guarantee a full page reload when switching tabs ── */
    $(document).on('click', '.js-nav-tab', function(e) {
        if ($(this).hasClass('active')) {
            return;
        }
        var href = this.getAttribute('href');
        if (href) {
            e.preventDefault();
            window.location.assign(href);
        }
    });

    /* ===============================
       SEND MEMO
    =============================== */
    $(document).on('click', '#sendMemoBtn', function() {

        let discipline = $(this).data('discipline');

        Swal.fire({
            title: 'Are you sure?',
            text: "Do you want to send the memo?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, send it!'
        }).then((result) => {
            if (result.isConfirmed) {

                $.ajax({
                    url: "{{ route('memo.discipline.sendMemo') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        discipline_pk: discipline
                    },
                    success: function(response) {
                        Swal.fire(
                            'Sent!',
                            'The memo has been sent.',
                            'success'
                        ).then(() => {
                            location.reload(); // refresh list
                        });
                    },
                    error: function() {
                        Swal.fire('Error!', 'Something went wrong.', 'error');
                    }
                });

            }
        });
    });
    $(document).on('click', '.view-conversation', function() {
        let memoId = $(this).data('id');
        let type = $(this).data('type');

        $('#conversationTopic').text("Discipline Memo Conversation");
        $('#type_side_menu').text(type === 'OT' ? 'Officer Trainee view' : 'Incharge view');
        $('#chatBody').html('<p class="text-muted text-center">Loading conversation...</p>');

        $.ajax({
            url: '/memo/discipline/get_conversation_model/' + memoId + '/' + type,
            type: 'GET',
            success: function(res) {
                $('#chatBody').html(res);
            },
            error: function() {
                $('#chatBody').html(
                    '<p class="text-danger text-center">Failed to load conversation.</p>'
                );
            }
        });

        // Show offcanvas
        let chatOffcanvas = new bootstrap.Offcanvas(document.getElementById('chatOffcanvas'));
        chatOffcanvas.show();
    });
});
</script>

@endpush

@push('scripts')
<script>
/* ── Generate Discipline Memo modal + Student picker ── */
$(function () {
    var routeStudents  = "{{ route('memo.discipline.getStudentByCourse') }}";
    var routeMark      = "{{ route('memo.discipline.getMarkDeduction') }}";
    var routeTemplates = "{{ route('memo.discipline.templatesByDiscipline') }}";
    var todayStr       = "{{ date('Y-m-d') }}";

    var gmDefaulters = [];   // [{pk, name}] for the current course
    var gmSelected   = [];   // array of selected pks (strings)
    var gmTemplateMap = {};  // pk → template object (includes content, director fields)

    var genModalEl = document.getElementById('genMemoModal');
    var pickerModalEl = document.getElementById('studentPickerModal');
    var genModal = bootstrap.Modal.getOrCreateInstance(genModalEl);
    var pickerModal = bootstrap.Modal.getOrCreateInstance(pickerModalEl);
    var pendingOpenPicker = false;

    // One-at-a-time flow: Generate → (hide) → Picker → (hide/Save) → Generate.
    $('#gmSelectStudents').on('click', function () {
        pendingOpenPicker = true;
        genModal.hide();
    });
    $(genModalEl).on('hidden.bs.modal', function () {
        if (pendingOpenPicker) { pendingOpenPicker = false; pickerModal.show(); }
        else { resetGenMemoForm(); }
    });

    // Clear everything on a real close (Cancel, backdrop click, Esc, or after submit) —
    // but not when hiding temporarily to open the student picker (handled above).
    function resetGenMemoForm() {
        var form = document.getElementById('genMemoForm');
        if (form) form.reset();
        gmDefaulters = [];
        gmSelected = [];
        gmTemplateMap = {};
        $('#gmDiscipline').html('<option value="">Select Discipline</option>');
        $('#gmTemplate').html('<option value="">Select Discipline first</option>');
        $('#gmSelectedHidden').empty();
        syncSelection();
        $('#gmPvCourse').text('Course Name');
        $('#gmPvDate').text('—');
        updateTemplatePreview();
    }
    $(pickerModalEl).on('hidden.bs.modal', function () {
        // Closing the picker (Save or dismiss) always returns to the Generate modal.
        genModal.show();
    });

    function nameByPk(pk) {
        var f = gmDefaulters.filter(function (d) { return String(d.pk) === String(pk); })[0];
        return f ? f.name : '';
    }

    // ── Main form: summary, hidden inputs, preview ──
    function syncSelection() {
        // Summary text
        $('#gmSelectedSummary')
            .toggleClass('text-muted', gmSelected.length === 0)
            .text(gmSelected.length ? (gmSelected.length + ' student' + (gmSelected.length > 1 ? 's' : '') + ' selected') : 'Select Students');

        // Hidden inputs for submit
        var $h = $('#gmSelectedHidden').empty();
        gmSelected.forEach(function (pk) {
            $h.append($('<input type="hidden" name="selected_student_list[]">').val(pk));
        });

        // Preview student rows
        var $rows = $('#gmPvStudents').empty();
        if (!gmSelected.length) {
            $rows.append('<tr><td colspan="2" class="text-muted">No students selected.</td></tr>');
        } else {
            gmSelected.forEach(function (pk, i) {
                $rows.append($('<tr>').append($('<td>').text(i + 1)).append($('<td>').text(nameByPk(pk))));
            });
        }
    }

    function updatePreview() {
        $('#gmPvCourse').text($('#gmCourse option:selected').text() || 'Course Name');
        var d = $('#gmDate').val();
        $('#gmPvDate').text(d ? d.split('-').reverse().join('/') : '—');
    }

    function updateTemplatePreview() {
        var pk = $('#gmTemplate').val();
        var tpl = pk ? gmTemplateMap[pk] : null;
        var $content = $('#gmPvTemplateContent');
        var $dirBlock = $('#gmPvDirectorBlock');

        if (tpl && tpl.content) {
            $content.removeClass('text-muted fst-italic').html(tpl.content);
        } else {
            $content.addClass('text-muted fst-italic').text(pk ? 'No content in this template.' : 'No template selected.');
        }

        if (tpl && (tpl.director_name || tpl.director_designation)) {
            if (tpl.signature_image) {
                $('#gmPvSignature').html('<img src="/storage/' + tpl.signature_image + '" style="max-height:50px;display:block;margin-left:auto;margin-bottom:4px;" alt="Signature">');
            } else {
                $('#gmPvSignature').empty();
            }
            $('#gmPvDirectorName').text(tpl.director_name || '');
            $('#gmPvDirectorDesig').text(tpl.director_designation || '');
            $dirBlock.show();
        } else {
            $dirBlock.hide();
        }
    }

    // ── Course change → load defaulters + disciplines ──
    $('#gmCourse').on('change', function () {
        var courseId = $(this).val();
        gmDefaulters = [];
        gmSelected = [];
        $('#gmDiscipline').html('<option value="">Select Discipline</option>');
        $('#gmMarks').val('');
        $('#gmTemplate').html('<option value="">Select Discipline first</option>');
        syncSelection();
        updatePreview();
        if (!courseId) return;

        $.get(routeStudents, { course_id: courseId }).done(function (res) {
            if (res && res.status) {
                gmDefaulters = (res.students || []).map(function (s) {
                    return {
                        pk: String(s.pk),
                        name: s.display_name + (s.generated_OT_code ? ' (' + s.generated_OT_code + ')' : ''),
                        majorCount: s.major_count || 0,
                        minorCount: s.minor_count || 0
                    };
                });
                (res.discipline_master_data || []).forEach(function (d) {
                    $('#gmDiscipline').append($('<option>').val(d.pk).text(d.discipline_name));
                });
            }
        });
    });

    function loadTemplates() {
        var course = $('#gmCourse').val();
        var disc   = $('#gmDiscipline').val();
        var $t = $('#gmTemplate');
        if (!course || !disc) {
            $t.html('<option value="">Select Discipline first</option>');
            gmTemplateMap = {};
            updateTemplatePreview();
            return;
        }
        $t.html('<option value="">Loading templates...</option>');
        $.get(routeTemplates, { course_id: course, discipline_master_pk: disc }).done(function (res) {
            $t.empty();
            gmTemplateMap = {};
            if (Array.isArray(res) && res.length) {
                // Template is optional: a blank choice is always available and is the default.
                $t.append('<option value="">Select Template (Optional)</option>');
                res.forEach(function (t) {
                    var label = t.title + (t.discipline_master_pk ? '' : ' (course default)');
                    $t.append($('<option>').val(t.pk).text(label));
                    gmTemplateMap[String(t.pk)] = t;
                });
            } else {
                $t.append('<option value="">No template configured</option>');
            }
            updateTemplatePreview();
        }).fail(function () {
            $t.html('<option value="">Failed to load templates</option>');
            updateTemplatePreview();
        });
    }

    $('#gmTemplate').on('change', function () {
        updateTemplatePreview();
    });

    $('#gmDiscipline').on('change', function () {
        var disc = $(this).val();
        var course = $('#gmCourse').val();
        if (disc && course) {
            $.get(routeMark, { discipline_master_pk: disc, course_id: course }).done(function (res) {
                $('#gmMarks').val(typeof res === 'number' ? res : (res || ''));
                updatePreview();
            });
            loadTemplates();
        } else {
            $('#gmMarks').val('');
            $('#gmTemplate').html('<option value="">Select Discipline first</option>');
            updatePreview();
        }
    });
    $('#gmMarks, #gmDate').on('input change', updatePreview);

    $('#genMemoModal').on('show.bs.modal', function () {
        if (!$('#gmDate').val()) $('#gmDate').val(todayStr);
        updatePreview();
    });

    // ── Student picker ──
    function pickerItem(pk, name, majorCount, minorCount) {
        var $item = $('<label class="an-item">')
            .attr('data-pk', pk)
            .attr('data-search', name.toLowerCase())
            .append($('<input type="checkbox" class="form-check-input an-check">'))
            .append($('<span class="flex-grow-1">').text(name));
        if (majorCount) {
            $item.append($('<span class="badge bg-danger-subtle text-danger">').text(majorCount + ' Major'));
        }
        if (minorCount) {
            $item.append($('<span class="badge bg-warning-subtle text-warning">').text(minorCount + ' Minor'));
        }
        return $item;
    }
    function renderPicker() {
        var $av = $('#spAvailable').empty();
        var $sel = $('#spSelected').empty();
        gmDefaulters.forEach(function (d) {
            (gmSelected.indexOf(d.pk) > -1 ? $sel : $av).append(pickerItem(d.pk, d.name, d.majorCount, d.minorCount));
        });
        if (!$av.children('.an-item').length) $av.append('<div class="an-empty text-muted">No students.</div>');
        if (!$sel.children('.an-item').length) $sel.append('<div class="an-empty text-muted">No students selected.</div>');
        $('.student-picker-modal .an-select-all').prop('checked', false);
        $('.student-picker-modal .an-filter').val('');
    }
    $('#studentPickerModal').on('show.bs.modal', renderPicker);

    function refreshPickerEmpties() {
        $('#spAvailable, #spSelected').each(function () {
            var $l = $(this);
            $l.children('.an-empty').remove();
            if (!$l.children('.an-item').length) {
                $l.append($('<div class="an-empty text-muted">').text(this.id === 'spSelected' ? 'No students selected.' : 'No students.'));
            }
        });
    }
    function moveItems(from, to, all) {
        var $items = $(from).children('.an-item');
        if (!all) $items = $items.filter(function () { return $(this).find('.an-check').prop('checked'); });
        $items.each(function () { $(this).find('.an-check').prop('checked', false); $(this).show(); $(to).append(this); });
        $('.student-picker-modal .an-select-all').prop('checked', false);
        refreshPickerEmpties();
    }
    $('#studentPickerModal').on('click', '.an-move-btn', function () {
        var m = $(this).data('move');
        if (m === 'all-right') moveItems('#spAvailable', '#spSelected', true);
        else if (m === 'right') moveItems('#spAvailable', '#spSelected', false);
        else if (m === 'left') moveItems('#spSelected', '#spAvailable', false);
        else if (m === 'all-left') moveItems('#spSelected', '#spAvailable', true);
    });
    $('#studentPickerModal').on('change', '.an-select-all', function () {
        $('#' + $(this).data('panel')).children('.an-item:visible').find('.an-check').prop('checked', this.checked);
    });
    $('#studentPickerModal').on('input', '.an-filter', function () {
        var q = this.value.toLowerCase();
        $('#' + $(this).data('target')).children('.an-item').each(function () {
            $(this).toggle(($(this).attr('data-search') || '').indexOf(q) > -1);
        });
    });

    // Save → commit picker's Selected panel, then return to the Generate modal
    $('#spSaveBtn').on('click', function () {
        gmSelected = $('#spSelected').children('.an-item').map(function () { return String($(this).data('pk')); }).get();
        syncSelection();
        updatePreview();
        pickerModal.hide(); // 'hidden.bs.modal' re-opens the Generate modal
    });

    // Guard submit
    $('#genMemoForm').on('submit', function (e) {
        if (!gmSelected.length) {
            e.preventDefault();
            alert('Please select at least one student.');
        }
    });

    /* ── Delete a discipline memo (admins only) ── */
    $(document).on('click', '.discipline-delete-record', function () {
        if ($(this).hasClass('disabled')) { return; } // closed memo — delete not allowed
        var id = $(this).data('id');
        if (!id) { return; }

        Swal.fire({
            title: 'Delete this discipline memo?',
            text: 'This will permanently remove the memo and its conversation. This cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it',
            cancelButtonText: 'Cancel',
        }).then(function (result) {
            if (!result.isConfirmed) { return; }

            var url = "{{ route('memo.discipline.destroy', ['id' => '__ID__']) }}".replace('__ID__', id);

            $.ajax({
                url: url,
                type: 'DELETE',
                data: { _token: "{{ csrf_token() }}" },
                success: function (res) {
                    toastr.success(res.message || 'Deleted successfully.');
                    setTimeout(function () { window.location.reload(); }, 600);
                },
                error: function (xhr) {
                    toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to delete.');
                }
            });
        });
    });
});
</script>
@endpush

@push('scripts')
<script>
$(function () {
    var editMemoModalEl = document.getElementById('editMemoModal');
    var editMemoModal   = new bootstrap.Modal(editMemoModalEl);
    var editRouteBase   = "{{ rtrim(route('memo.discipline.edit', ''), '/') }}/";
    var updateRouteBase = "{{ rtrim(route('memo.discipline.update', ''), '/') }}/";
    var markRoute       = "{{ route('memo.discipline.getMarkDeduction') }}";
    var routeTemplates  = "{{ route('memo.discipline.templatesByDiscipline') }}";
    var csrf            = "{{ csrf_token() }}";
    var editMemoCourseId = null;

    // Reload the Template list AND the preview for the current course + given discipline.
    // Mirrors the Generate modal's loadTemplates(): the template is optional, so a
    // blank choice comes first and is the default; then discipline-specific
    // templates, course-wide last (see getTemplatesByDiscipline()). currentTpl is the
    // memo's pinned template (edit()'s current_template): kept as a choice even when
    // it is not in that list, so opening and saving the modal never drops it silently.
    function loadEditTemplates(disciplineId, selectedPk, currentTpl) {
        var $t = $('#editMemoTemplate');
        emTemplateMap = {};
        emSelectedTplPk = null;
        if (!editMemoCourseId || !disciplineId) {
            $t.html('<option value="">Select Discipline first</option>');
            updateEditTemplatePreview();
            return;
        }
        $t.html('<option value="">Loading templates...</option>');
        $('#emPvTemplateContent').addClass('text-muted fst-italic').text('Loading preview…');
        $.get(routeTemplates, { course_id: editMemoCourseId, discipline_master_pk: disciplineId }).done(function (res) {
            $t.empty();
            var list = Array.isArray(res) ? res.slice() : [];
            if (currentTpl && currentTpl.pk && String(currentTpl.pk) === String(selectedPk)
                && !list.some(function (t) { return String(t.pk) === String(currentTpl.pk); })) {
                list.unshift($.extend({}, currentTpl, { _current: true }));
            }
            if (list.length) {
                $t.append('<option value="">Select Template (Optional)</option>');
                list.forEach(function (t) {
                    var label = t.title + (t._current ? ' (current)' : (t.discipline_master_pk ? '' : ' (course default)'));
                    $t.append($('<option>').val(t.pk).text(label));
                    emTemplateMap[String(t.pk)] = t;
                });
                // Keep the memo's own template; otherwise blank — never res[0].
                $t.val(selectedPk && $t.find('option[value="' + selectedPk + '"]').length ? String(selectedPk) : '');
                emSelectedTplPk = $t.val() || null;
            } else {
                $t.append('<option value="">No template configured</option>');
            }
            updateEditTemplatePreview();
        }).fail(function () {
            $t.html('<option value="">Failed to load templates</option>');
            updateEditTemplatePreview();
        });
    }

    var emTemplateMap   = {};   // pk → template object (content + director fields)
    var emSelectedTplPk = null; // discipline template auto-picked for the preview
    var editCoursePk    = null; // course id of the memo being edited

    // Preview: course / date / (single) student.
    function updateEditPreview() {
        $('#emPvCourse').text($('#editMemoCourse').val() || 'Course Name');
        var d = $('#editMemoDate').val();
        $('#emPvDate').text(d ? d.split('-').reverse().join('/') : '—');
        var student = $('#editMemoStudent').val() || '';
        var $rows = $('#emPvStudents').empty();
        if (student) {
            $rows.append($('<tr>').append($('<td>').text('1')).append($('<td>').text(student)));
        } else {
            $rows.append('<tr><td colspan="2" class="text-muted">—</td></tr>');
        }
    }

    // Preview: template content + director block (mirrors the Generate modal).
    function updateEditTemplatePreview() {
        var tpl = emSelectedTplPk ? emTemplateMap[emSelectedTplPk] : null;
        var $content = $('#emPvTemplateContent');
        if (tpl && tpl.content) {
            $content.removeClass('text-muted fst-italic').html(tpl.content);
        } else {
            $content.addClass('text-muted fst-italic').text('No template selected — the memo will have no template body.');
        }
        if (tpl && (tpl.director_name || tpl.director_designation)) {
            $('#emPvSignature').html(tpl.signature_image
                ? '<img src="/storage/' + tpl.signature_image + '" style="max-height:50px;display:block;margin-left:auto;margin-bottom:4px;" alt="Signature">'
                : '');
            $('#emPvDirectorName').text(tpl.director_name || '');
            $('#emPvDirectorDesig').text(tpl.director_designation || '');
            $('#emPvDirectorBlock').show();
        } else {
            $('#emPvDirectorBlock').hide();
        }
    }

    // ── Open modal: fetch memo data + disciplines ──
    $(document).on('click', '.btn-edit-memo', function () {
        var id = $(this).data('id');
        $('#editMemoForm')[0].reset();
        $('#editMemoPk').val('');
        $('#editMemoDiscipline').html('<option value="">Loading…</option>');
        $('#editMemoTemplate').html('<option value="">Select Discipline first</option>');
        $('#editMemoCategoryBannerText').text('Loading history…');
        $('#editMemoSaveBtn').prop('disabled', true);
        // Reset the preview for the freshly opened memo.
        emTemplateMap = {}; emSelectedTplPk = null; editCoursePk = null;
        $('#emPvDirectorBlock').hide();
        $('#emPvTemplateContent').addClass('text-muted fst-italic').text('Loading preview…');
        updateEditPreview();

        $.get(editRouteBase + id).done(function (data) {
            $('#editMemoPk').val(data.pk);
            $('#editMemoCourse').val(data.course_name);
            $('#editMemoStudent').val(data.student_name);
            $('#editMemoDate').val(data.date);
            $('#editMemoMarks').val(data.mark_deduction_submit);
            // Defaults to Minor when this memo has no category yet.
            $('input[name="minor_major"][value="' + (data.minor_major || 1) + '"]').prop('checked', true);
            var majorCount = data.major_count || 0;
            var minorCount = data.minor_count || 0;
            $('#editMemoCategoryBannerText').text(
                (majorCount || minorCount)
                    ? ('This participant already has ' + majorCount + ' Major and ' + minorCount + ' Minor memo(s) in this course.')
                    : 'This is the first memo for this participant in this course.'
            );
            $('#editMemoRemarks').val(data.remarks);
            editMemoCourseId = data.course_master_pk;

            var $sel = $('#editMemoDiscipline').empty().append('<option value="">Select Discipline</option>');
            (data.disciplines || []).forEach(function (d) {
                $sel.append(
                    $('<option>').val(d.pk).text(d.discipline_name)
                                 .attr('data-mark', d.mark_deduction)
                );
            });
            $sel.val(data.discipline_master_pk);
            // Preview mirrors the Generate modal: course/date/student + the
            // discipline's template content & director signature.
            editCoursePk = data.course_master_pk || null;
            updateEditPreview();
            // Populates the template dropdown AND the template-content preview.
            loadEditTemplates(data.discipline_master_pk, data.memo_notice_template_pk, data.current_template);
            $('#editMemoSaveBtn').prop('disabled', false);
        }).fail(function () {
            alert('Failed to load memo data.');
        });

        editMemoModal.show();
    });

    // ── Discipline changes → auto-fill marks + reload templates for the new discipline ──
    $('#editMemoDiscipline').on('change', function () {
        var mark = $('option:selected', this).data('mark');
        if (mark !== undefined && mark !== '') {
            $('#editMemoMarks').val(mark);
        }
         loadEditTemplates($(this).val(), null);   // refresh dropdown + preview for the new discipline
        updateEditPreview();
    });

    // Template selection changes → refresh the preview content.
    $('#editMemoTemplate').on('change', function () {
        emSelectedTplPk = $(this).val() || null;
        updateEditTemplatePreview();
    });

    // Date change → refresh the preview date.
    $('#editMemoDate').on('change input', updateEditPreview);

    // ── Submit edit form ──
    $('#editMemoForm').on('submit', function (e) {
        e.preventDefault();
        var id  = $('#editMemoPk').val();
        var $btn = $('#editMemoSaveBtn').prop('disabled', true).text('Saving…');

        $.ajax({
            url: updateRouteBase + id,
            type: 'POST',
            data: {
                _token:                    csrf,
                date:                      $('#editMemoDate').val(),
                discipline_master_pk:      $('#editMemoDiscipline').val(),
                mark_deduction_submit:     $('#editMemoMarks').val(),
                minor_major:               $('input[name="minor_major"]:checked').val(),
                remarks:                   $('#editMemoRemarks').val(),
                memo_notice_template_pk:   $('#editMemoTemplate').val(),
            },
            success: function (res) {
                if (res.success) {
                    editMemoModal.hide();
                    Swal.fire({ icon: 'success', title: 'Updated!', text: res.message, timer: 1500, showConfirmButton: false })
                        .then(function () { location.reload(); });
                } else {
                    alert(res.message || 'Update failed.');
                    $btn.prop('disabled', false).text('Save Changes');
                }
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Something went wrong.';
                alert(msg);
                $btn.prop('disabled', false).text('Save Changes');
            }
        });
    });
});
</script>
@endpush

@endsection
