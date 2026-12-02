@extends('admin.layouts.master')

@section('title', 'My Session Feedback')

@push('styles')
<style>
    /* Scoped to the page root: the old block redefined :root --primary and body. */
    .fb-page .loading-spinner {
        display: none;
        text-align: center;
        padding: 20px;
    }

    .fb-page .fb-date {
        width: 160px;
    }

    .fb-page .fb-date .form-control {
        height: 40px;
    }

    /* Rating matrix (partials/portal_results): row labels are <th scope="row">;
       the theme's `.table th` !important already greys them like a header. */
    .fb-page .programme-dt-table tbody th {
        padding: 1rem;
        font-size: 0.875rem;
        border-bottom: 1px solid var(--ds-line);
    }

    .fb-page .percentage-cell {
        font-weight: 600;
        color: var(--ds-primary);
    }

    .fb-page .remarks-title {
        background: var(--ds-surface-2);
        color: var(--ds-ink);
        border: 1px solid var(--ds-line);
        padding: 0.5rem 0.75rem;
        font-weight: 600;
        border-radius: var(--ds-radius-1) var(--ds-radius-1) 0 0;
    }

    .fb-page .remarks-list {
        border: 1px solid var(--ds-line);
        border-top: 0;
        border-radius: 0 0 var(--ds-radius-1) var(--ds-radius-1);
        padding: 1rem 1rem 1rem 2rem;
    }
</style>
@endpush

@section('setup_content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid fb-page">
    <x-breadcrum title="My Session Feedback"></x-breadcrum>

    @if ($facultyMissing ?? false)
        <div class="alert alert-warning">
            <strong>Faculty profile not found.</strong>
            Your login could not be matched to a faculty record (employee link, faculty ID, or timetable assignment). Please contact the administrator.
        </div>
    @else
        {{-- Secondary actions above the card (§1): Download (Excel / PDF) + Print. --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h2 class="h6 fw-semibold mb-0">Average Rating - Course / Topic wise
                <small class="text-muted fw-normal ms-2" id="refreshTime">Data refreshed: {{ now()->format('d-M-Y H:i') }}</small>
            </h2>
            <div class="d-flex flex-wrap gap-2">
                <div class="dropdown">
                    <button type="button" id="fbDownloadToggle"
                            class="btn programme-dt-btn-columns border-0 text-primary dropdown-toggle"
                            data-bs-toggle="dropdown" aria-expanded="false" title="Download">
                        <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="fbDownloadToggle">
                        <li>
                            <button type="button" class="dropdown-item" onclick="exportToExcel()">
                                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i> Excel (.xlsx)
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item" onclick="exportToPDF()">
                                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> PDF
                            </button>
                        </li>
                    </ul>
                </div>
                <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" onclick="printReport()" title="Print">
                    <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
                </button>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-2">
            <div class="card-body">
                <form method="POST" action="{{ route('feedback.portal.data') }}" id="filterForm"
                      class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                    @csrf
                    <input type="hidden" name="page" id="pageInput" value="1">

                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span class="programme-dt-filters-label">Filters</span>

                        <div class="btn-group" role="group" aria-label="Course Status">
                            <input class="btn-check course-type-radio" type="radio" name="course_type"
                                value="current" id="course_current"
                                {{ ($courseType ?? 'current') === 'current' ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary rounded-1" for="course_current">Current Courses</label>
                            <input class="btn-check course-type-radio" type="radio" name="course_type"
                                value="archived" id="course_archived"
                                {{ ($courseType ?? '') === 'archived' ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary rounded-1" for="course_archived">Archived Courses</label>
                        </div>

                        <div class="programme-dt-filter-select">
                            <select class="form-select" name="program_id" id="programSelect" aria-label="Program Name">
                                <option value="">All Programs</option>
                                @foreach ($programs ?? [] as $id => $name)
                                    <option value="{{ $id }}" {{ ($currentProgram ?? '') == $id ? 'selected' : '' }}>
                                        {{ $name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="fb-date">
                            <label class="visually-hidden" for="from_date">From Date</label>
                            <input type="date" name="from_date" id="from_date" class="form-control" value="" title="From Date">
                        </div>

                        <div class="fb-date">
                            <label class="visually-hidden" for="to_date">To Date</label>
                            <input type="date" name="to_date" id="to_date" class="form-control" value="" title="To Date">
                        </div>

                        <button type="submit" class="btn btn-primary rounded-1 px-4">Apply</button>
                        <button type="button" class="btn programme-dt-btn-reset" id="resetButton">Reset Filters</button>
                    </div>
                </form>

                <div class="loading-spinner" id="loadingSpinner">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2 mb-0">Loading feedback data...</p>
                </div>
                <div id="contentContainer"></div>
            </div>
        </div>
    @endif
</div>

@if (!($facultyMissing ?? false))
<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterForm = document.getElementById('filterForm');
    const programSelect = document.getElementById('programSelect');
    const resetButton = document.getElementById('resetButton');
    const pageInput = document.getElementById('pageInput');
    const contentContainer = document.getElementById('contentContainer');
    const loadingSpinner = document.getElementById('loadingSpinner');
    const refreshTimeEl = document.getElementById('refreshTime');
    const dataUrl = @json(route('feedback.portal.data'));
    const exportUrl = @json(route('feedback.portal.export'));
    const printUrl = @json(route('feedback.portal.print'));
    const defaultLoadingText = 'Loading feedback data...';

    function updatePrograms(programs, selectedId) {
        const current = selectedId || programSelect.value;
        programSelect.innerHTML = '<option value="">All Programs</option>';
        Object.entries(programs || {}).forEach(([id, name]) => {
            const opt = document.createElement('option');
            opt.value = id;
            opt.textContent = name;
            if (String(id) === String(current)) {
                opt.selected = true;
            }
            programSelect.appendChild(opt);
        });
    }

    function bindPagination() {
        contentContainer.querySelectorAll('.portal-page-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                loadFeedbackData(parseInt(this.dataset.page, 10) || 1);
            });
        });
    }

    window.loadFeedbackData = function(page = 1) {
        pageInput.value = page;
        loadingSpinner.style.display = 'block';
        contentContainer.style.display = 'none';

        const formData = new FormData(filterForm);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf) {
            formData.set('_token', csrf);
        }

        fetch(dataUrl, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        })
        .then(res => {
            if (!res.ok) {
                throw new Error('Request failed');
            }
            return res.json();
        })
        .then(data => {
            if (!data.success) {
                throw new Error(data.message || 'Failed to load data');
            }
            contentContainer.innerHTML = data.html || '';
            pageInput.value = data.currentPage || 1;
            updatePrograms(data.programs, programSelect.value);
            if (refreshTimeEl && data.refreshTime) {
                refreshTimeEl.textContent = 'Data refreshed: ' + data.refreshTime;
            }
            bindPagination();
        })
        .catch(() => {
            contentContainer.innerHTML =
                '<div class="alert alert-danger text-center mb-0">Error loading data. Please try again.</div>';
        })
        .finally(() => {
            loadingSpinner.style.display = 'none';
            contentContainer.style.display = 'block';
        });
    };

    filterForm.addEventListener('submit', function(e) {
        e.preventDefault();
        loadFeedbackData(1);
    });

    resetButton.addEventListener('click', function() {
        filterForm.reset();
        document.getElementById('course_current').checked = true;
        pageInput.value = 1;
        loadFeedbackData(1);
    });

    programSelect.addEventListener('change', () => loadFeedbackData(1));

    document.querySelectorAll('.course-type-radio').forEach(radio => {
        radio.addEventListener('change', () => {
            pageInput.value = 1;
            loadFeedbackData(1);
        });
    });

    document.querySelectorAll('#filterForm input[type="date"]').forEach(el => {
        el.addEventListener('change', () => loadFeedbackData(1));
    });

    loadFeedbackData(1);

    window.exportToExcel = function() {
        const formData = new FormData(filterForm);
        formData.append('export_type', 'excel');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf) {
            formData.set('_token', csrf);
        }

        loadingSpinner.style.display = 'block';
        loadingSpinner.querySelector('p').textContent = 'Generating Excel report...';

        fetch(exportUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
        .then(res => {
            if (!res.ok) {
                throw new Error('Export failed');
            }
            return res.blob();
        })
        .then(blob => {
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `my_session_feedback_${new Date().toISOString().split('T')[0]}.xlsx`;
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        })
        .catch(() => alert('Error exporting to Excel. Please try again.'))
        .finally(() => {
            loadingSpinner.style.display = 'none';
            loadingSpinner.querySelector('p').textContent = defaultLoadingText;
        });
    };

    window.exportToPDF = function() {
        const formData = new FormData(filterForm);
        formData.append('export_type', 'pdf');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf) {
            formData.set('_token', csrf);
        }

        loadingSpinner.style.display = 'block';
        loadingSpinner.querySelector('p').textContent = 'Generating PDF report...';

        fetch(exportUrl, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
        .then(res => {
            if (!res.ok) {
                throw new Error('Export failed');
            }
            return res.blob();
        })
        .then(blob => {
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `my_session_feedback_${new Date().toISOString().split('T')[0]}.pdf`;
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        })
        .catch(() => alert('Error exporting to PDF. Please try again.'))
        .finally(() => {
            loadingSpinner.style.display = 'none';
            loadingSpinner.querySelector('p').textContent = defaultLoadingText;
        });
    };

    window.printReport = function() {
        const formData = new FormData(filterForm);
        const params = new URLSearchParams();
        for (const [key, value] of formData.entries()) {
            params.append(key, value);
        }
        window.open(`${printUrl}?${params.toString()}`, '_blank');
    };
});
</script>
@endif
@endsection
