@extends('admin.layouts.timetable')
@section('title', 'Student Feedbacks')
@section('content')

{{-- Flatpickr (dual-month date range picker) --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13"></script>
{{-- Page layer shared with the sibling Session Feedback view; chrome is programme-dt (custom.css) --}}
<link rel="stylesheet" href="{{ asset('css/session-feedback.css') }}?v={{ @filemtime(public_path('css/session-feedback.css')) ?: time() }}">

    <div class="container-fluid sf-page py-3">
        <x-breadcrum title="Session Feedback" :showBack="false">
            {{-- Whose feedback listing this is --}}
            <span class="sf-identity">
                <i class="bi bi-person-circle" aria-hidden="true"></i>{{ $authFullName ?? (auth()->user()->user_name ?? '') }}
                
            </span>
        </x-breadcrum>

        {{-- Pending / Submitted tabs + bulk submit, above the card --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 sf-status-row">
            <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0" id="feedbackTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill active d-inline-flex align-items-center justify-content-center"
                        id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending-tab-pane" type="button" role="tab"
                        aria-controls="pending-tab-pane" aria-selected="true">Pending
                        <span class="badge rounded-1 ms-2" id="pending-count">{{ $pendingData->count() }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill d-inline-flex align-items-center justify-content-center"
                        id="submitted-tab" data-bs-toggle="tab" data-bs-target="#submitted-tab-pane" type="button" role="tab"
                        aria-controls="submitted-tab-pane" aria-selected="false">Submitted
                        <span class="badge rounded-1 ms-2" id="submitted-count">{{ $submittedData->count() }}</span>
                    </button>
                </li>
            </ul>
            <button type="submit" form="vertical-wizard" class="btn btn-primary rounded-1 px-4 sf-bulk-btn bulk-feedback-submit-btn">
                Bulk Feedback Submit
            </button>
        </div>

        <div class="card sf-main-card">
            <div class="card-body p-4">

                {{-- Filter toolbar (programme-dt design system) --}}
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span class="programme-dt-filters-label">Filters</span>

                        {{-- Time Period: dual-month range calendar --}}
                        <div class="sf-daterange-wrap">
                            <i class="bi bi-calendar3 sf-daterange-icon" aria-hidden="true"></i>
                            <input type="text" id="sf-daterange" class="form-control sf-daterange-input"
                                placeholder="Time Period" readonly aria-label="Filter by date range">
                        </div>

                        <div class="programme-dt-filter-select">
                            <select id="sf-rating-filter" class="form-select" aria-label="Filter by rating">
                                <option value="">Ratings</option>
                                <option value="5">5 Stars</option>
                                <option value="4">4 Stars &amp; up</option>
                                <option value="3">3 Stars &amp; up</option>
                            </select>
                        </div>

                        <button type="button" id="sf-reset-filters" class="btn programme-dt-btn-reset">Reset Filters</button>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto sf-toolbar-actions">
                        <button type="button" class="btn programme-dt-btn-columns" id="sf-columns-btn"
                            data-bs-toggle="modal" data-bs-target="#sfColumnsModal" title="Show / hide columns">
                            <span>Columns</span>
                            <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                        </button>
                        <input type="search" id="sf-search-input" class="form-control sf-search-input d-none"
                            placeholder="Search topic, faculty…" aria-label="Search feedback">
                        <button type="button" id="sf-search-btn" class="btn programme-dt-btn-columns sf-search-toggle"
                            aria-label="Search" aria-controls="sf-search-input" aria-expanded="false" title="Search">
                            <i class="bi bi-search" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                {{-- Hidden date-filter controls preserved for existing JS hooks --}}
                <input type="date" id="date-filter" class="d-none">
                <button type="button" id="clear-date-filter" class="d-none"></button>

            <!-- Tabs Content -->
            <div class="tab-content" id="feedbackTabsContent">
                <!-- Pending Feedback Tab -->
                <div class="tab-pane fade show active" id="pending-tab-pane" role="tabpanel"
                    aria-labelledby="pending-tab">
                    @if ($pendingData->count() > 0)
                        <form id="vertical-wizard" method="POST" action="{{ route('feedback.submit.feedback') }}">
                            @csrf
                            <div class="programme-dt-panel">

                                <div class="table-responsive sf-table-wrap">
                                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                                        <thead>
                                            <tr>
                                                <th class="text-center">S. No.</th>
                                                <th>Date &amp; time</th>
                                                <th>Topic Detail</th>
                                                <th>Faculty Name</th>
                                                <th class="text-center">Content Ratings</th>
                                                <th class="text-center">Presentation Ratings</th>
                                                <th>Remarks</th>
                                                <th class="text-center">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="pending-feedback-body">
                                            @php $pendingIndex = 0; @endphp
                                            @foreach ($pendingData as $feedback)
                                                @if ($feedback->feedback_checkbox == 1)
                                                    <tr data-feedback-date="{{ \Carbon\Carbon::parse($feedback->from_date)->format('Y-m-d') }}">
                                                        <td tabindex="0" class="text-center fw-semibold text-muted">{{ ++$pendingIndex }}</td>
                                                        <td tabindex="0" class="text-nowrap">
                                                            <span class="fw-medium">{{ \Carbon\Carbon::parse($feedback->from_date)->format('d/m/Y') }}</span>
                                                            <br>
                                                            <small class="text-muted">{{ $feedback->class_session }}</small>
                                                        </td>
                                                        <td tabindex="0" class="fw-medium sf-col-wrap">{{ $feedback->subject_topic }}</td>
                                                        <td tabindex="0" class="sf-col-name">{{ $feedback->faculty_name }}</td>

                                                        @php
                                                            $fbType = $feedback->faculty_feedback_type ?? 'both';
                                                            $showRating = in_array($fbType, ['rating', 'both']);
                                                            $showRemark = in_array($fbType, ['remark', 'both']);
                                                        @endphp

                                                        {{-- Content Rating (inline) --}}
                                                        <td class="text-center">
                                                            @if ($showRating)
                                                                <div class="star-rating">
                                                                    @for ($i = 5; $i >= 1; $i--)
                                                                        <input type="radio"
                                                                            id="content-{{ $i }}-{{ $loop->index }}" aria-label="Content rating {{ $i }} of 5"
                                                                            name="content[{{ $loop->index }}]"
                                                                            value="{{ $i }}"
                                                                            {{ old('content.' . $loop->index) == $i ? 'checked' : '' }}>
                                                                        <label for="content-{{ $i }}-{{ $loop->index }}"><span aria-hidden="true">&#9733;</span></label>
                                                                    @endfor
                                                                </div>
                                                            @else
                                                                <span class="text-muted small">—</span>
                                                            @endif
                                                        </td>

                                                        {{-- Presentation Rating (inline) --}}
                                                        <td class="text-center">
                                                            @if ($showRating)
                                                                <div class="star-rating">
                                                                    @for ($i = 5; $i >= 1; $i--)
                                                                        <input type="radio"
                                                                            id="presentation-{{ $i }}-{{ $loop->index }}" aria-label="Presentation rating {{ $i }} of 5"
                                                                            name="presentation[{{ $loop->index }}]"
                                                                            value="{{ $i }}"
                                                                            {{ old('presentation.' . $loop->index) == $i ? 'checked' : '' }}>
                                                                        <label for="presentation-{{ $i }}-{{ $loop->index }}"><span aria-hidden="true">&#9733;</span></label>
                                                                    @endfor
                                                                </div>
                                                            @else
                                                                <span class="text-muted small">—</span>
                                                            @endif
                                                        </td>

                                                        {{-- Remarks (inline) --}}
                                                        <td class="sf-col-remark">
                                                            @if ($showRemark)
                                                                <textarea class="form-control form-control-sm rounded-1 sf-remark" name="remarks[{{ $loop->index }}]" rows="1"
                                                                    placeholder="Enter remark">{{ old('remarks.' . $loop->index) }}</textarea>
                                                            @else
                                                                <span class="text-muted small">—</span>
                                                            @endif
                                                        </td>

                                                        {{-- Action --}}
                                                        <td class="text-center">
                                                            <button type="button"
                                                                class="btn btn-outline-primary btn-sm rounded-1 fw-semibold give-feedback-btn individual-feedback-submit-btn d-inline-flex align-items-center"
                                                                onclick="submitIndividual({{ $loop->index }})">
                                                                <i class="bi bi-send me-1"></i> Give Feedback
                                                            </button>

                                                            <!-- Hidden Inputs -->
                                                            <input type="hidden"
                                                                name="timetable_pk[{{ $loop->index }}]"
                                                                value="{{ $feedback->timetable_pk . '_' . $feedback->faculty_pk }}">
                                                            <input type="hidden" name="faculty_pk[{{ $loop->index }}]"
                                                                value="{{ $feedback->faculty_pk }}">
                                                            <input type="hidden"
                                                                name="original_timetable_pk[{{ $loop->index }}]"
                                                                value="{{ $feedback->timetable_pk }}">
                                                            <input type="hidden" name="topic_name[{{ $loop->index }}]"
                                                                value="{{ $feedback->subject_topic }}">
                                                            <input type="hidden"
                                                                name="Ratting_checkbox[{{ $loop->index }}]"
                                                                value="{{ $showRating ? 1 : 0 }}">
                                                            <input type="hidden"
                                                                name="Remark_checkbox[{{ $loop->index }}]"
                                                                value="{{ $showRemark ? 1 : 0 }}">
                                                        </td>
                                                    </tr>
                                                @endif
                                            @endforeach
                                        </tbody>
                                    </table>
                                    <div id="table-loader" class="sf-loader">
                                        <div class="sf-loader-inner">
                                            <svg class="spinner" width="32" height="32" viewBox="0 0 50 50" aria-hidden="true">
                                                <circle cx="25" cy="25" r="20" stroke="currentColor"
                                                    stroke-width="5" fill="rgba(255,255,255,0)" />
                                            </svg>
                                            <p role="status">Submitting...</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <nav class="programme-dt-pagination" aria-label="Feedback pagination">
                                    <ul class="pagination mb-0 sf-pagination flex-wrap"></ul>
                                </nav>
                                <div class="programme-dt-count d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                                    <div class="dataTables_length">
                                        <label class="mb-0">Showing
                                            <select class="form-select form-select-sm sf-pagesize" aria-label="Rows per page">
                                                <option selected>10</option>
                                                <option>20</option>
                                                <option>50</option>
                                                <option>100</option>
                                            </select>
                                        </label>
                                    </div>
                                    <div class="dataTables_info sf-showing-info"></div>
                                </div>
                            </div>
                        </form>
                    @else
                        <div class="ds-empty-state">
                            <i class="bi bi-check-circle-fill text-success sf-empty-icon" aria-hidden="true"></i>
                            <h2 class="h5 fw-semibold text-dark mt-3 mb-1">No pending feedback</h2>
                            <p class="mb-0">All feedback has been submitted.</p>
                        </div>
                    @endif
                </div>

                <!-- Submitted Feedback Tab -->
                <div class="tab-pane fade" id="submitted-tab-pane" role="tabpanel" aria-labelledby="submitted-tab">
                    <div class="programme-dt-panel">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table text-wrap">
                                <thead>
                                    <tr>
                                        <th class="text-center">S. No.</th>
                                        <th width="15%">Date &amp; time</th>
                                        <th>Topic Detail</th>
                                        <th>Faculty Name</th>
                                        <th class="text-center">Content Ratings</th>
                                        <th class="text-center">Presentation Ratings</th>
                                        <th>Remarks</th>
                                        <th width="15%">Submitted On</th>
                                    </tr>
                                </thead>
                                <tbody id="submitted-feedback-body">
                                    @if ($submittedData->count() > 0)
                                        @php $submittedIndex = 0; @endphp
                                        @foreach ($submittedData as $feedback)
                                            <tr
                                                data-feedback-date="{{ \Carbon\Carbon::parse($feedback->from_date)->format('Y-m-d') }}"
                                                data-rating="{{ $feedback->content ?? 0 }}">
                                                <td tabindex="0" class="text-center fw-semibold text-muted">{{ ++$submittedIndex }}</td>
                                                <td tabindex="0" class="text-nowrap">
                                                    <span class="fw-medium">{{ \Carbon\Carbon::parse($feedback->from_date)->format('d/m/Y') }}</span>
                                                    <br>
                                                    <small class="text-muted">{{ $feedback->class_session }}</small>
                                                </td>
                                                <td tabindex="0" class="fw-medium sf-col-wrap">{{ $feedback->subject_topic }}</td>
                                                <td tabindex="0" class="sf-col-name">{{ $feedback->faculty_name }}</td>

                                                {{-- Content Rating --}}
                                                <td class="text-center">
                                                    @if ($feedback->Ratting_checkbox == 1 && $feedback->content)
                                                        <div class="star-rating-display">
                                                            @for ($i = 1; $i <= 5; $i++)
                                                                @if ($i <= $feedback->content)
                                                                    <i class="bi bi-star-fill text-warning"></i>
                                                                @else
                                                                    <i class="bi bi-star text-secondary"></i>
                                                                @endif
                                                            @endfor
                                                            <div>
                                                                <small class="text-muted">({{ $feedback->content }}/5)</small>
                                                            </div>
                                                        </div>
                                                    @else
                                                        <span class="badge bg-light text-muted border">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Presentation Rating --}}
                                                <td class="text-center">
                                                    @if ($feedback->Ratting_checkbox == 1 && $feedback->presentation)
                                                        <div class="star-rating-display">
                                                            @for ($i = 1; $i <= 5; $i++)
                                                                @if ($i <= $feedback->presentation)
                                                                    <i class="bi bi-star-fill text-warning"></i>
                                                                @else
                                                                    <i class="bi bi-star text-secondary"></i>
                                                                @endif
                                                            @endfor
                                                            <div>
                                                                <small class="text-muted">({{ $feedback->presentation }}/5)</small>
                                                            </div>
                                                        </div>
                                                    @else
                                                        <span class="badge bg-light text-muted border">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Remarks --}}
                                                <td class="sf-col-wrap">
                                                    @if ($feedback->Remark_checkbox == 1 && $feedback->remark)
                                                        <div class="remarks-text small text-secondary">
                                                            {{ $feedback->remark }}
                                                        </div>
                                                    @else
                                                        <span class="badge bg-light text-muted border">N/A</span>
                                                    @endif
                                                </td>

                                                {{-- Submitted Date --}}
                                                <td class="text-nowrap">
                                                    <span class="fw-medium">{{ \Carbon\Carbon::parse($feedback->created_date)->format('d/m/Y') }}</span>
                                                    <br>
                                                    <small class="text-muted">
                                                        {{ \Carbon\Carbon::parse($feedback->created_date)->format('h:i A') }}
                                                    </small>
                                                </td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr>
                                            <td colspan="8">
                                                <div class="ds-empty-state">
                                                    <i class="bi bi-inbox sf-empty-icon" aria-hidden="true"></i>
                                                    <h2 class="h5 fw-semibold text-dark mt-3 mb-1">No submitted feedback yet</h2>
                                                    <p class="mb-0">Your submitted feedback will appear here.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                        <!-- Pagination (submitted) -->
                        @if ($submittedData->count() > 0)
                            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <nav class="programme-dt-pagination" aria-label="Submitted feedback pagination">
                                    <ul class="pagination mb-0 sf-pagination flex-wrap"></ul>
                                </nav>
                                <div class="programme-dt-count d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                                    <div class="dataTables_length">
                                        <label class="mb-0">Showing
                                            <select class="form-select form-select-sm sf-pagesize" aria-label="Rows per page">
                                                <option selected>10</option>
                                                <option>20</option>
                                                <option>50</option>
                                                <option>100</option>
                                            </select>
                                        </label>
                                    </div>
                                    <div class="dataTables_info sf-showing-info"></div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript for Tab Functionality -->
    <script>
    $(document).ready(function() {
        // Keys 1-5 pick that many stars; arrows step one star (inputs run 5..1 in the DOM, so native arrows go backwards)
        $(document).on('keydown', '.star-rating input[type="radio"]', function(e) {
            if (e.altKey || e.ctrlKey || e.metaKey) return;
            const $group = $(this).closest('.star-rating');
            const step = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[e.key];
            const cur = parseInt($group.find('input:checked').val(), 10) || 0;
            const n = step ? Math.min(5, Math.max(1, cur + step)) : parseInt(e.key, 10);
            if (n >= 1 && n <= 5) {
                e.preventDefault();
                $group.find('input[value="' + n + '"]').prop('checked', true).trigger('focus').trigger('change');
            }
        });

        // Initialize Bootstrap tabs
        const feedbackTabs = document.getElementById('feedbackTabs');
        const pendingTabBtn = feedbackTabs ? feedbackTabs.querySelector('button[data-bs-target="#pending-tab-pane"]') : null;
        if (pendingTabBtn) {
            new bootstrap.Tab(pendingTabBtn);
        }

        // Add form validation - PLACE IT HERE
        $('#vertical-wizard').validate({
            rules: {
                'timetable_pk[]': {
                    required: true
                }
            },
            errorPlacement: function(error, element) {
                if (element.attr("name").includes("presentation") || element.attr("name").includes(
                        "content")) {
                    error.insertAfter(element.closest('td'));
                } else if (element.attr("name").includes("remarks")) {
                    error.insertAfter(element);
                } else {
                    error.insertAfter(element);
                }
            },
            submitHandler: function(form) {
                // Show loader centered inside table
                $('#table-loader').show();

                // Disable all buttons while submitting
                $('.bulk-feedback-submit-btn, .individual-feedback-submit-btn').prop('disabled', true);

                // Filter out rows that don't have any feedback
                let hasFeedback = false;
                $('tr[data-feedback-date]').each(function() {
                    const contentChecked = $(this).find('input[name^="content"]:checked').length;
                    const presentationChecked = $(this).find('input[name^="presentation"]:checked').length;
                    const remarks = ($(this).find('textarea[name^="remarks"]').val() || '').trim();

                    if (contentChecked > 0 || presentationChecked > 0 || remarks !== '') {
                        hasFeedback = true;
                    }
                });

                if (!hasFeedback) {
                    $('#table-loader').hide();
                    $('.bulk-feedback-submit-btn, .individual-feedback-submit-btn').prop('disabled', false);
                    alert('Please provide feedback for at least one session.');
                    return false;
                }

                form.submit();
            }
        });

        // Handle tab click events
        $('#submitted-tab').on('click', function() {
            // Tab switching handled by Bootstrap
        });

        // Success/error flash alerts are rendered by the master layout (admin.layouts.timetable)

        // Prevent double form submission
        $('#vertical-wizard').on('submit', function(e) {
            const submitBtn = $('.bulk-feedback-submit-btn');
            if (submitBtn.prop('disabled')) {
                e.preventDefault();
                return false;
            }
        });

        // Auto-load submitted tab if URL has hash
        if (window.location.hash === '#submitted') {
            const submittedTab = new bootstrap.Tab(document.getElementById('submitted-tab'));
            submittedTab.show();
        }

        // Update URL hash when tabs change
        $('button[data-bs-toggle="tab"]').on('click', function() {
            const tabId = $(this).attr('id');
            if (tabId === 'submitted-tab') {
                window.location.hash = 'submitted';
            } else if (tabId === 'pending-tab') {
                window.location.hash = 'pending';
            }
        });

        /* ===== Filters: date range + rating + search + columns + pagination ===== */
        const sfFilters = { start: null, end: null, minRating: 0, search: '' };
        let sfPage = 1, sfTotalPages = 1;

        function sfPageSize() {
            const v = parseInt($('.tab-pane.active').find('.sf-pagesize').val(), 10);
            return v > 0 ? v : 8;
        }

        function sfPad(n) { return (n < 10 ? '0' : '') + n; }
        function sfFmt(d) { return d.getFullYear() + '-' + sfPad(d.getMonth() + 1) + '-' + sfPad(d.getDate()); }

        // Dual-month range calendar on the Time Period field
        let sfPicker = null;
        if (window.flatpickr) {
            sfPicker = flatpickr('#sf-daterange', {
                mode: 'range',
                showMonths: 2,
                dateFormat: 'Y-m-d',
                clickOpens: true,
                appendTo: document.body,
                onReady: function(selectedDates, dateStr, inst) {
                    inst.calendarContainer.classList.add('sf-flatpickr');
                },
                onChange: function(selectedDates) {
                    if (selectedDates.length === 2) {
                        sfFilters.start = sfFmt(selectedDates[0]);
                        sfFilters.end = sfFmt(selectedDates[1]);
                    } else if (selectedDates.length === 1) {
                        sfFilters.start = sfFilters.end = sfFmt(selectedDates[0]);
                    } else {
                        sfFilters.start = sfFilters.end = null;
                    }
                    sfApplyFilters();
                }
            });
        }

        // A row's rating: submitted rows expose data-rating; pending rows use the checked content star
        function sfRowRating($row) {
            const attr = $row.attr('data-rating');
            if (attr !== undefined && attr !== '') return parseInt(attr, 10) || 0;
            const checked = $row.find('input[name^="content"]:checked').val();
            return checked ? parseInt(checked, 10) : 0;
        }

        // resetPage defaults to true; pass false to stay on the current page (used by page-link clicks)
        function sfApplyFilters(resetPage) {
            if (resetPage !== false) sfPage = 1;

            const activeTab = $('.tab-pane.active');
            const tbody = activeTab.find('tbody');
            const dataRows = tbody.find('tr[data-feedback-date]');
            const emptyStateRow = tbody.find('tr:not([data-feedback-date])');

            // 1. Apply filters → collect matching rows
            const matched = [];
            dataRows.each(function() {
                const $row = $(this);
                let ok = true;

                const rowDate = $row.attr('data-feedback-date');
                if (sfFilters.start && rowDate < sfFilters.start) ok = false;
                if (ok && sfFilters.end && rowDate > sfFilters.end) ok = false;
                if (ok && sfFilters.minRating > 0 && sfRowRating($row) < sfFilters.minRating) ok = false;
                if (ok && sfFilters.search &&
                    $row.text().toLowerCase().indexOf(sfFilters.search) === -1) ok = false;

                if (ok) matched.push(this);
            });

            // 2. Paginate the matched rows
            const pageSize = sfPageSize();
            const total = matched.length;
            sfTotalPages = Math.max(1, Math.ceil(total / pageSize));
            if (sfPage > sfTotalPages) sfPage = sfTotalPages;
            if (sfPage < 1) sfPage = 1;
            const startIdx = (sfPage - 1) * pageSize;
            const endIdx = startIdx + pageSize;

            dataRows.hide();
            $(matched).slice(startIdx, endIdx).show();
            emptyStateRow.toggle(total === 0);

            // 3. Count badge reflects the filtered total
            if (activeTab.attr('id') === 'pending-tab-pane') {
                $('#pending-count').text(total);
            } else if (activeTab.attr('id') === 'submitted-tab-pane') {
                $('#submitted-count').text(total);
            }

            // 4. "Showing X–Y of N items" + pagination controls
            activeTab.find('.sf-showing-info').text('of ' + total + ' items');
            sfRenderPagination(activeTab, sfTotalPages);
        }

        // Build a windowed list of page numbers with ellipses, e.g. [1, '…', 4, 5, 6, '…', 20]
        function sfPageList(current, total) {
            const pages = [];
            const delta = 2;
            const left = Math.max(2, current - delta);
            const right = Math.min(total - 1, current + delta);
            pages.push(1);
            if (left > 2) pages.push('…');
            for (let i = left; i <= right; i++) pages.push(i);
            if (right < total - 1) pages.push('…');
            if (total > 1) pages.push(total);
            return pages;
        }

        function sfPageItem(page, label, disabled, active) {
            return '<li class="page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '') + '">' +
                '<a class="page-link" href="#" data-page="' + page + '"' + (active ? ' aria-current="page"' : '') + '>' + label + '</a></li>';
        }

        function sfRenderPagination($tab, totalPages) {
            const $ul = $tab.find('.sf-pagination').empty();
            $ul.append(sfPageItem('prev', '<span aria-hidden="true">&lsaquo;</span><span class="visually-hidden">Previous page</span>', sfPage <= 1, false));
            sfPageList(sfPage, totalPages).forEach(function(p) {
                if (p === '…') {
                    $ul.append('<li class="page-item disabled"><span class="page-link border-0 bg-transparent">…</span></li>');
                } else {
                    $ul.append(sfPageItem(p, p, false, p === sfPage));
                }
            });
            $ul.append(sfPageItem('next', '<span aria-hidden="true">&rsaquo;</span><span class="visually-hidden">Next page</span>', sfPage >= totalPages, false));
        }

        // Rating filter
        $('#sf-rating-filter').on('change', function() {
            sfFilters.minRating = parseInt($(this).val(), 10) || 0;
            sfApplyFilters();
        });

        // Search: reveal input on icon click, filter as you type
        $('#sf-search-btn').on('click', function() {
            const $input = $('#sf-search-input');
            $input.toggleClass('d-none');
            $(this).attr('aria-expanded', String(!$input.hasClass('d-none')));
            if (!$input.hasClass('d-none')) $input.trigger('focus');
        });
        $('#sf-search-input').on('input', function() {
            sfFilters.search = $(this).val().trim().toLowerCase();
            sfApplyFilters();
        });

        // Reset all filters
        $('#sf-reset-filters').on('click', function() {
            if (sfPicker) sfPicker.clear();
            sfFilters.start = sfFilters.end = null;
            sfFilters.minRating = 0;
            sfFilters.search = '';
            $('#sf-rating-filter').val('');
            $('#sf-search-input').val('').addClass('d-none');
            $('#sf-search-btn').attr('aria-expanded', 'false');
            sfApplyFilters();
        });

        // Columns: build the "Column Visibility" modal from the active table's headers
        function sfBuildColumnsMenu() {
            const table = $('.tab-pane.active').find('table').first();
            const $grid = $('#sf-columns-grid').empty();
            table.find('thead th').each(function(i) {
                const name = $.trim($(this).text()) || ('Column ' + (i + 1));
                const visible = $(this).is(':visible');
                $grid.append(
                    '<label class="sf-col-chip" title="' + name + '">' +
                    '<input type="checkbox" class="form-check-input sf-col-toggle" data-col="' + i + '" ' +
                    (visible ? 'checked' : '') + '><span>' + name + '</span></label>'
                );
            });
        }
        $('#sfColumnsModal').on('show.bs.modal', sfBuildColumnsMenu);
        $(document).on('change', '.sf-col-toggle', function() {
            const idx = parseInt($(this).data('col'), 10);
            const show = $(this).is(':checked');
            const table = $('.tab-pane.active').find('table').first();
            table.find('tr').each(function() {
                $(this).children().eq(idx).toggle(show);
            });
        });

        // Remarks grow with their text instead of scrolling inside a one-line box
        $(document).on('input', '.sf-remark', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight + this.offsetHeight - this.clientHeight) + 'px';
        });

        // Rows-per-page change → back to page 1
        $(document).on('change', '.sf-pagesize', function() {
            sfApplyFilters();
        });

        // Pagination clicks (prev / next / numbered)
        $(document).on('click', '.sf-pagination .page-link', function(e) {
            e.preventDefault();
            const $li = $(this).closest('.page-item');
            if ($li.hasClass('disabled') || $li.hasClass('active')) return;
            const val = $(this).data('page');
            if (val === 'prev') sfPage = Math.max(1, sfPage - 1);
            else if (val === 'next') sfPage = Math.min(sfTotalPages, sfPage + 1);
            else sfPage = parseInt(val, 10) || 1;
            sfApplyFilters(false);
        });

        // Re-apply filters whenever the tab changes
        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function() {
            sfApplyFilters();
        });

        // Initial render (paginate the first tab on load)
        sfApplyFilters();
    });

    // Individual row submission
    function submitIndividual(index) {
        // Show loader inside table
        $('#table-loader').show();

        // Disable all buttons
        $('.individual-feedback-submit-btn, .bulk-feedback-submit-btn').prop('disabled', true);

        // Create a temporary form for single row submission
        const form = $('<form>', {
            method: 'POST',
            action: '{{ route('feedback.submit.feedback') }}',
            id: 'individual-form-' + index
        }).append('@csrf');

        // Add a hidden input to indicate this is an individual submission
        form.append('<input type="hidden" name="submit_index" value="' + index + '">');

        // Append only the row inputs for this specific index
        $(`input[name="timetable_pk[${index}]"]`).clone().appendTo(form);
        $(`input[name="faculty_pk[${index}]"]`).clone().appendTo(form);
        $(`input[name="original_timetable_pk[${index}]"]`).clone().appendTo(form);
        $(`input[name="topic_name[${index}]"]`).clone().appendTo(form);
        $(`input[name="Ratting_checkbox[${index}]"]`).clone().appendTo(form);
        $(`input[name="Remark_checkbox[${index}]"]`).clone().appendTo(form);

        // Get checked radio buttons
        const contentChecked = $(`input[name="content[${index}]"]:checked`);
        if (contentChecked.length > 0) {
            contentChecked.clone().appendTo(form);
        }

        const presentationChecked = $(`input[name="presentation[${index}]"]:checked`);
        if (presentationChecked.length > 0) {
            presentationChecked.clone().appendTo(form);
        }

        // Get remarks textarea
        $(`textarea[name="remarks[${index}]"]`).clone().appendTo(form);

        $('body').append(form);

        // Submit the form
        setTimeout(function() {
            form.submit();
        }, 100);
    }
</script>

{{-- Column Visibility modal --}}
<div class="modal fade sf-modal" id="sfColumnsModal" tabindex="-1" aria-labelledby="sfColumnsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="sfColumnsModalLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <hr class="mt-0 mb-0 mx-3">
            <div class="modal-body">
                <div class="sf-cols-grid" id="sf-columns-grid"></div>
            </div>
            <div class="modal-footer border-0 pt-2">
                <button type="button" class="btn btn-outline-primary rounded-1 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection
