@extends('admin.layouts.master')
@section('title', 'Descriptive Roll Report')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
<style>
    #drColMenu { max-height: 320px; overflow-y: auto; min-width: 220px; }
    #drColMenu .form-check-label { cursor: pointer; }
    /* Keep the DataTables search box compact and right-aligned above the table. */
    #descriptiveRollTable_wrapper .dataTables_filter { text-align: right; }
    #descriptiveRollTable_wrapper .dataTables_filter input { width: auto; min-width: 220px; }
    /* Choices.js course dropdown sized like form-select-sm, aligned with Reset. */
    .dr-course-picker .choices-wrap { flex: 0 1 380px; max-width: 380px; min-width: 0; }
    .dr-course-picker .choices { margin-bottom: 0; width: 100%; }
    .dr-course-picker .choices__inner {
        min-height: 31px; padding: 4px 26px 4px 8px; font-size: .875rem;
        background: #fff; border: 1px solid #dee2e6; border-radius: .25rem; line-height: 1.4;
    }
    .dr-course-picker .choices__list--single { padding: 0; }
    .dr-course-picker .choices[data-type*="select-one"]::after { right: 10px; }
    .choices__list--dropdown .choices__item { font-size: .875rem; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid px-3">

    {{-- Page header --}}
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-0" style="color:#1a3c6e;">
                <i class="bi bi-journal-text me-2"></i>Descriptive Roll Report
            </h4>
            <small class="text-muted">
                Combined report of the first 2 steps (Descriptive Roll &amp; Descriptive Roll Continue…) — course wise.
            </small>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <div class="dropdown" id="drColDropdown">
                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Show / hide columns">
                    <i class="bi bi-layout-three-columns"></i> Columns
                </button>
                <ul class="dropdown-menu dropdown-menu-end py-2" id="drColMenu"></ul>
            </div>
            <button type="button" id="btnClearSelection" class="btn btn-sm btn-link text-danger d-none"
                    title="Untick all students">Clear selection</button>
            <a href="{{ route('admin.reports.descriptive-roll.zip') }}"
               id="btnCombinedPdf"
               class="btn btn-sm btn-danger {{ $form ? '' : 'd-none' }}"
               title="Download a ZIP (named after the course) with one Descriptive Roll (Steps 1–2) PDF per student">
                <i class="bi bi-file-earmark-zip me-1"></i><span id="drZipLabel">Download All (ZIP)</span>
            </a>
        </div>
    </div>

    {{-- Progress for the step-wise ZIP build (one small batch per request). --}}
    <div id="drZipProgress" class="alert alert-info d-none mb-3" role="status" aria-live="polite">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span id="drZipProgressText" class="fw-semibold">Preparing ZIP…</span>
            <button type="button" id="drZipCancel" class="btn btn-sm btn-outline-secondary">Cancel</button>
        </div>
        <div class="progress" style="height: 10px;">
            <div id="drZipProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
        </div>
        <small class="text-muted d-block mt-2">Please keep this page open until the download starts.</small>
    </div>

    <x-session_message />

    {{-- Course filter --}}
    <div class="card border-0 shadow-sm mb-3" style="border-radius:8px;">
        <div class="card-body py-3 px-3">
            <div class="row g-2">
                <div class="col-12 col-md-8 col-lg-6">
                    <label for="filter_form_id" class="form-label small mb-1">Course <span class="text-danger">*</span></label>
                    <div class="d-flex align-items-center gap-2 dr-course-picker">
                        <div class="choices-wrap">
                            <select id="filter_form_id" class="form-select form-select-sm"></select>
                        </div>
                        <button type="button" id="btnResetFilters" class="btn btn-outline-secondary btn-sm px-3 flex-shrink-0">
                            <i class="bi bi-x-lg me-1"></i>Reset
                        </button>
                    </div>
                    <small class="text-muted d-block mt-1">Select a course, then use the Search box above the table to find a student.</small>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label for="filter_status" class="form-label small mb-1">Registration</label>
                    {{-- Whole registration, counted exactly as the course's form report counts it. --}}
                    <select id="filter_status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="COMPLETE">Complete</option>
                        <option value="INCOMPLETE">Incomplete</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    {{-- Table --}}
    <div class="card border-0 shadow-sm" style="border-radius:8px;">
        <div class="card-body p-3">
            <div class="table-responsive">
                {!! $dataTable->table(['class' => 'table table-bordered table-striped table-hover text-nowrap align-middle mb-0', 'style' => 'width:100%;', 'data-sargam-dt-ui' => 'false']) !!}
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
<script>
$(function () {
    var ajaxUrl      = "{{ route('admin.reports.descriptive-roll') }}";
    var combinedBase = "{{ route('admin.reports.descriptive-roll.zip') }}";
    var ALL_COURSES  = @json(collect($forms)->map(fn ($f) => ['id' => (string) $f->id, 'label' => ($f->course_name ?: $f->form_name)])->values());
    var preselectId  = "{{ (int) request('form_id') ?: '' }}";

    function currentFormId() { return $('#filter_form_id').val() || ''; }
    function currentStatus() { return $('#filter_status').val() || ''; }

    var table = $('#descriptiveRollTable').DataTable({
        processing: true,
        serverSide: true,
        searching: true,
        ordering: true,
        order: [],
        autoWidth: false,
        responsive: false,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
        language: {
            processing: 'Loading…',
            search: '',
            searchPlaceholder: 'Search',
            lengthMenu: 'Showing _MENU_',
            info: 'of _TOTAL_ items',
            infoEmpty: 'of 0 items',
            infoFiltered: 'of _MAX_ items',
            emptyTable: 'No students found.',
            zeroRecords: 'No students found.',
            paginate: {
                previous: '<i class="material-icons material-symbols-rounded" style="font-size:20px;vertical-align:middle;">chevron_left</i>',
                next: '<i class="material-icons material-symbols-rounded" style="font-size:20px;vertical-align:middle;">chevron_right</i>'
            }
        },
        ajax: {
            url: ajaxUrl,
            type: 'GET',
            data: function (d) {
                d.form_id = currentFormId();
                d.status  = currentStatus();
            }
        },
        columns: [
            { data: 'select',         name: 'select',         orderable: false, searchable: false, className: 'text-center', width: '36px' },
            { data: 'DT_RowIndex',   name: 'DT_RowIndex',    orderable: false, searchable: false, className: 'text-center', width: '50px' },
            { data: 'login_username', name: 'login_username', orderable: false },
            { data: 'ot_code',        name: 'ot_code',        orderable: false, searchable: false, defaultContent: '—' },
            { data: 'full_name',      name: 'full_name' },
            { data: 'service_code',   name: 'service_code',   searchable: false },
            { data: 'allotted_state', name: 'allotted_state', searchable: false },
            { data: 'mobile_no',      name: 'mobile_no' },
            { data: 'action',         name: 'action',         orderable: false, searchable: false, className: 'text-center' }
        ],
        // Length (Showing _MENU_) left, Search right — above the table; info + pagination below.
        dom: "<'row mb-2 align-items-center'<'col-sm-6'l><'col-sm-6'f>>" +
             "<'row'<'col-sm-12'tr>>" +
             "<'row mt-2 align-items-center'<'col-sm-5'i><'col-sm-7'p>>"
    });

    // ── Choices.js searchable course dropdown ──
    var courseChoices = new Choices('#filter_form_id', {
        shouldSort: false, searchEnabled: true, searchResultLimit: 100,
        searchPlaceholderValue: 'Search course...', itemSelectText: '', allowHTML: false,
        placeholder: true, placeholderValue: '— Select Course —'
    });

    function populateCourses(selectId) {
        var opts = ALL_COURSES.map(function (c) { return { value: c.id, label: c.label }; });
        courseChoices.clearStore();
        courseChoices.setChoices(opts, 'value', 'label', true);
        if (selectId) { courseChoices.setChoiceByValue(String(selectId)); }
    }

    // Keep the "Download All (Combined PDF)" link in sync with the active course + search.
    function syncCombinedButton() {
        var id = currentFormId();
        var $btn = $('#btnCombinedPdf');
        if (!id) { $btn.addClass('d-none'); return; }
        $btn.removeClass('d-none')
            .attr('href', combinedBase + '?form_id=' + encodeURIComponent(id) + '&search=' + encodeURIComponent(table.search() || '')
                + '&status=' + encodeURIComponent(currentStatus()));
    }

    // ── Step-wise ZIP: start → step (one small batch per request) → download ──
    // A single request rendering every PDF ran for minutes and was cut off by server
    // timeouts, so the ZIP is now built in batches with visible progress.
    var zipStartUrl    = "{{ route('admin.reports.descriptive-roll.zip.start') }}";
    var zipStepUrl     = "{{ route('admin.reports.descriptive-roll.zip.step') }}";
    var zipDownloadUrl = "{{ route('admin.reports.descriptive-roll.zip.download') }}";
    var zipCsrf        = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var zipRunning     = false;
    var zipCancelled   = false;
    var zipMode        = 'all students';

    function zipUi(text, pct) {
        $('#drZipProgress').removeClass('d-none alert-danger').addClass('alert-info');
        $('#drZipProgressText').text(text);
        $('#drZipProgressBar').css('width', (pct || 0) + '%');
    }
    function zipButtonsBusy(busy) {
        $('#btnCombinedPdf').toggleClass('disabled', busy);
    }
    function zipFail(msg) {
        zipRunning = false;
        $('#drZipProgress').removeClass('alert-info').addClass('alert-danger');
        $('#drZipProgressText').text(msg || 'Download failed. Please try again.');
        $('#drZipProgressBar').css('width', '0%');
        zipButtonsBusy(false);
    }
    function zipErrorMessage(xhr) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Download failed. Please try again.';
    }
    function zipStep(token, total, retries) {
        if (zipCancelled) { return; }
        $.ajax({ url: zipStepUrl, type: 'POST', data: { export_id: token, _token: zipCsrf }, dataType: 'json' })
            .done(function (r) {
                var pct = r.total ? Math.round(r.processed * 100 / r.total) : 100;
                zipUi('Preparing ZIP (' + zipMode + ')… ' + r.processed + ' / ' + r.total + ' students', pct);
                if (r.done) {
                    zipRunning = false;
                    zipButtonsBusy(false);
                    zipUi('ZIP ready (' + r.added + ' PDFs). Your download is starting…', 100);
                    window.location.href = zipDownloadUrl + '?export_id=' + encodeURIComponent(token);
                    setTimeout(function () { $('#drZipProgress').addClass('d-none'); }, 8000);
                } else {
                    zipStep(token, total, 3);
                }
            })
            .fail(function (xhr) {
                // A busy lock or a dropped connection is retried; anything else stops.
                if (retries > 0 && (!xhr.status || xhr.status === 409 || xhr.status >= 502)) {
                    setTimeout(function () { zipStep(token, total, retries - 1); }, 3000);
                } else {
                    zipFail(zipErrorMessage(xhr));
                }
            });
    }

    // data: the export's filter — the current search (Download All) or the ticked ids.
    function zipStart(data) {
        if (zipRunning || !currentFormId()) { return; }
        zipRunning = true;
        zipCancelled = false;
        zipButtonsBusy(true);
        zipUi('Collecting students…', 0);
        $.ajax({
            url: zipStartUrl, type: 'POST', dataType: 'json',
            data: $.extend({ form_id: currentFormId(), _token: zipCsrf }, data)
        })
            .done(function (r) {
                zipUi('Preparing ZIP (' + zipMode + ')… 0 / ' + r.total + ' students', 0);
                zipStep(r.export_id, r.total, 3);
            })
            .fail(function (xhr) { zipFail(zipErrorMessage(xhr)); });
    }

    // One button: the ticked students when any are ticked (the search box is then not
    // applied, so ticks made under an earlier search are kept), otherwise everyone
    // matching the course + search.
    $('#btnCombinedPdf').on('click', function (e) {
        e.preventDefault();
        if (zipRunning) { return; }
        if (selected.size > 0) {
            zipMode = 'selected';
            zipStart({ uids: Array.from(selected) });
        } else {
            zipMode = 'all students';
            zipStart({ search: table.search() || '', status: currentStatus() });
        }
    });

    $('#btnClearSelection').on('click', function () {
        clearSelection();
        $('#descriptiveRollTable .dr-row-check').prop('checked', false);
    });

    $('#drZipCancel').on('click', function () {
        zipCancelled = true;
        zipRunning = false;
        $('#drZipProgress').addClass('d-none');
        zipButtonsBusy(false);
    });

    // ── Row selection, kept across pages / searches until the course changes ──
    var selected = new Set();

    function syncSelectionUi() {
        $('#drZipLabel').text(selected.size > 0
            ? 'Download Selected (' + selected.size + ') ZIP'
            : 'Download All (ZIP)');
        $('#btnClearSelection').toggleClass('d-none', selected.size === 0);
        var $boxes = $('#descriptiveRollTable .dr-row-check');
        var all = $boxes.length > 0 && $boxes.filter(':checked').length === $boxes.length;
        $('#drCheckAll').prop('checked', all);
    }
    function clearSelection() { selected.clear(); syncSelectionUi(); }

    $('#descriptiveRollTable').on('change', '.dr-row-check', function () {
        if (this.checked) { selected.add(this.value); } else { selected.delete(this.value); }
        syncSelectionUi();
    });
    // The header checkbox ticks / unticks every row on the current page.
    $(document).on('change', '#drCheckAll', function () {
        var on = this.checked;
        $('#descriptiveRollTable .dr-row-check').each(function () {
            this.checked = on;
            if (on) { selected.add(this.value); } else { selected.delete(this.value); }
        });
        syncSelectionUi();
    });
    $(document).on('click', '#drCheckAll', function (e) { e.stopPropagation(); });

    // Custom "Columns" show/hide menu (buttons.colVis isn't loaded app-wide).
    function buildColMenu() {
        var $menu = $('#drColMenu').empty();
        table.columns().every(function () {
            var col   = this;
            var title = ($(col.header()).text() || '').trim();
            if (!title || title.toLowerCase() === 's.no.') { return; }
            var $li = $('<li class="px-3 py-1"><div class="form-check mb-0">' +
                '<input type="checkbox" class="form-check-input me-2"' + (col.visible() ? ' checked' : '') + '>' +
                '<label class="form-check-label">' + title + '</label></div></li>');
            $li.find('input').on('change', function () { col.visible($(this).prop('checked')); });
            $li.find('label').on('click', function (e) {
                e.preventDefault();
                var $cb = $(this).closest('.form-check').find('input');
                $cb.prop('checked', !$cb.prop('checked')).trigger('change');
            });
            $menu.append($li);
        });
    }

    document.getElementById('filter_form_id').addEventListener('change', function () {
        clearSelection();
        syncCombinedButton();
        table.ajax.reload();
    });

    $('#filter_status').on('change', function () {
        syncCombinedButton();
        table.ajax.reload();
    });

    $('#btnResetFilters').on('click', function () {
        $('#filter_status').val('');
        populateCourses('');
        table.search('');
        clearSelection();
        syncCombinedButton();
        table.ajax.reload();
    });

    table.on('draw', function () {
        syncCombinedButton();
        // Re-tick rows chosen on another page or under another search.
        $('#descriptiveRollTable .dr-row-check').each(function () {
            this.checked = selected.has(this.value);
        });
        syncSelectionUi();
    });

    populateCourses(preselectId);
    buildColMenu();
    syncCombinedButton();
    syncSelectionUi();
});
</script>
@endpush
