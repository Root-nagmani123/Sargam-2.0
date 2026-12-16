@extends('admin.layouts.master')
@section('title', 'Descriptive Data Report')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
<style>
    #ddColMenu { max-height: 420px; overflow-y: auto; min-width: 290px; }
    #ddColMenu .form-check-label { cursor: pointer; }
    #descriptiveDataTable_wrapper .dataTables_filter { text-align: right; }
    #descriptiveDataTable_wrapper .dataTables_filter input { width: auto; min-width: 220px; }
    .dd-course-picker .choices-wrap { flex: 0 1 380px; max-width: 380px; min-width: 0; }
    .dd-course-picker .choices { margin-bottom: 0; width: 100%; }
    .dd-course-picker .choices__inner {
        min-height: 31px; padding: 4px 26px 4px 8px; font-size: .875rem;
        background: #fff; border: 1px solid #dee2e6; border-radius: .25rem; line-height: 1.4;
    }
    .dd-course-picker .choices__list--single { padding: 0; }
    .dd-course-picker .choices[data-type*="select-one"]::after { right: 10px; }
    .choices__list--dropdown .choices__item { font-size: .875rem; }
    /* ~25 columns: keep the table scrolling inside its card instead of the page. */
    #descriptiveDataTable td, #descriptiveDataTable th { font-size: .8rem; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid px-3">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-0" style="color:#1a3c6e;">
                <i class="bi bi-table me-2"></i>Descriptive Data Report
            </h4>
            <small class="text-muted">
                The Descriptive Roll fields in tabular form — course wise, with Excel and PDF export.
            </small>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <div class="dropdown" id="ddColDropdown">
                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Show / hide columns">
                    <i class="bi bi-layout-three-columns"></i> Columns
                </button>
                <ul class="dropdown-menu dropdown-menu-end py-2" id="ddColMenu"></ul>
            </div>
            <a href="#" id="btnExportExcel" class="btn btn-sm btn-success {{ $form ? '' : 'd-none' }}"
               title="Export the rows currently filtered, as .xlsx">
                <i class="bi bi-file-earmark-excel me-1"></i>Excel
            </a>
            <a href="#" id="btnExportCsv" class="btn btn-sm btn-outline-success {{ $form ? '' : 'd-none' }}"
               title="Export as CSV — streamed, no row limit. Use this for large courses.">
                <i class="bi bi-filetype-csv me-1"></i>CSV
            </a>
            <a href="#" id="btnExportPdf" class="btn btn-sm btn-danger {{ $form ? '' : 'd-none' }}"
               title="Export the rows currently filtered, as PDF (landscape)">
                <i class="bi bi-file-earmark-pdf me-1"></i>PDF
            </a>
            <a href="#" id="btnExportPhotos" class="btn btn-sm btn-outline-primary {{ $form ? '' : 'd-none' }}"
               title="Download every photo for the filtered trainees as one ZIP, named Name_Rank_ExamYear">
                <i class="bi bi-file-earmark-zip me-1"></i>Photos (ZIP)
            </a>
        </div>
    </div>

    <x-session_message />

    {{-- Photo archive progress. The archive is fetched part by part (≤ PHOTO_PART_SIZE photos
         each) so no single download is long enough to be cut off; a part that arrives short is
         retried automatically. --}}
    <div id="ddPhotoProgress" class="alert alert-info d-none mb-3" role="status" aria-live="polite">
        <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
            <span id="ddPhotoProgressText" class="fw-semibold">Preparing photos…</span>
            <button type="button" id="ddPhotoCancel" class="btn btn-sm btn-outline-secondary">Cancel</button>
        </div>
        <div class="progress" style="height: 10px;">
            <div id="ddPhotoProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
        </div>
        <small id="ddPhotoProgressNote" class="text-muted d-block mt-2">
            Please keep this page open until every part has downloaded. If the browser asks to allow multiple downloads, choose Allow.
        </small>
    </div>
        </div>
    </div>
    {{-- Filled by the DataTables error handler below; hidden until something actually fails. --}}
    <div id="ddTableError" class="alert alert-warning d-none py-2 px-3 mb-3" role="alert"></div>

    {{-- Course + field filters --}}
    <div class="card border-0 shadow-sm mb-3" style="border-radius:8px;">
        <div class="card-body py-3 px-3">
            <div class="row g-2 align-items-end" id="ddFilterRow">
                <div class="col-12 col-md-6 col-lg-4">
                    <label for="filter_form_id" class="form-label small mb-1">Course <span class="text-danger">*</span></label>
                    <div class="d-flex align-items-center gap-2 dd-course-picker">
                        <div class="choices-wrap">
                            {{-- The empty option is deliberate: it gives the native select a
                                 valid "nothing chosen" value before Choices populates it. --}}
                            <select id="filter_form_id" class="form-select form-select-sm">
                                <option value=""></option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Field filters are appended here by JS so the initial load and a course
                     switch go through exactly one code path. --}}
            </div>

            {{-- Reset lives on its own line, not in the filter grid. As a grid cell it sat
                 wherever the flow happened to leave it — mid-row with a course selected,
                 stranded beside the course picker with none — and w-100 stretched it to the
                 full width of its column. Here it is the same size and the same place in
                 every state. --}}
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 pt-2 border-top">
                <small class="text-muted mb-0">
                    Select a course to load its fields. Columns differ per course because each form maps its own fields.
                </small>
                <button type="button" id="btnResetFilters" class="btn btn-outline-secondary btn-sm px-3 flex-shrink-0">
                    <i class="bi bi-x-lg me-1"></i>Reset
                </button>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm" style="border-radius:8px;">
        <div class="card-body p-3">
            {{-- No .table-responsive wrapper here on purpose. It would enclose the whole
                 DataTables wrapper — search box, length menu, info and pagination included —
                 so scrolling a 97-column table sideways dragged all of them along with it.
                 The horizontal scroller is declared inside the dom layout below instead, so
                 it wraps the table alone and the controls stay at page width. --}}
            {!! $dataTable->table(['class' => 'table table-bordered table-striped table-hover text-nowrap align-middle mb-0', 'style' => 'width:100%;', 'data-sargam-dt-ui' => 'false']) !!}
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
<script>
$(function () {
    var ajaxUrl     = "{{ route('admin.reports.descriptive-data') }}";
    var metaUrl     = "{{ route('admin.reports.descriptive-data.columns') }}";
    var excelBase   = "{{ route('admin.reports.descriptive-data.export.excel') }}";
    var csvBase     = "{{ route('admin.reports.descriptive-data.export.csv') }}";
    var pdfBase     = "{{ route('admin.reports.descriptive-data.export.pdf') }}";
    var photosBase  = "{{ route('admin.reports.descriptive-data.export.photos') }}";
    var photoPartsUrl = "{{ route('admin.reports.descriptive-data.export.photos.parts') }}";
    var ALL_COURSES = @json(collect($forms)->map(fn ($f) => ['id' => (string) $f->id, 'label' => ($f->course_name ?: $f->form_name)])->values());
    var preselectId = "{{ (int) request('form_id') ?: '' }}";

    // Metadata for the course already on screen. A course switch fetches the same shape from
    // metaUrl, so the initial render and every later one share one code path.
    var META = {
        fields: @json($fieldsJson ?? []),
        filterOptions: @json((object) ($filterOptions ?? []))
    };

    var table = null;

    function esc(v) { return $('<div>').text(v == null ? '' : v).html(); }
    function currentFormId() { return $('#filter_form_id').val() || ''; }

    function filterParams() {
        var params = { form_id: currentFormId() };
        $('.dd-filter').each(function () {
            var v = $(this).val();
            if (v) { params[$(this).data('param')] = v; }
        });
        return params;
    }

    // ── Remembered column selection ───────────────────────────────────────────
    // Stored per COURSE, because the column set differs per course — one shared list would
    // hide a column on a course that does not even have it. HIDDEN keys are stored rather
    // than visible ones, so a column added to the form later shows up by default instead of
    // silently staying out of a saved list that predates it.
    // Every localStorage call is wrapped: it throws in private-browsing modes and when the
    // quota is full, and losing the saved selection must never take the report down.
    // formId is optional: with no argument this is the currently-selected course, which is
    // what every read and write wants. Reset passes an explicit id because it clears the key
    // for a course it is about to navigate away from.
    function colStoreKey(formId) {
        var id = (formId === undefined || formId === null || formId === '') ? currentFormId() : formId;
        return id ? 'fcDescData.hiddenCols.' + id : '';
    }

    function savedHiddenColumns() {
        var key = colStoreKey();
        if (!key) { return null; }
        try {
            var raw = window.localStorage.getItem(key);
            var arr = raw ? JSON.parse(raw) : null;
            return Array.isArray(arr) ? arr : null;
        } catch (e) {
            return null;
        }
    }

    function saveHiddenColumns() {
        var key = colStoreKey();
        if (!key || !table) { return; }
        var hidden = [];
        table.columns().every(function () {
            var name = this.dataSrc();
            if (name && name !== 'DT_RowIndex' && !this.visible()) { hidden.push(name); }
        });
        try {
            window.localStorage.setItem(key, JSON.stringify(hidden));
        } catch (e) {
            // Storage unavailable — the selection just will not survive the refresh.
        }
    }

    function visibleColumnKeys() {
        // Before the table exists (the first draw of a page load) the saved selection is the
        // only record of what is visible. Without this the first request after a refresh
        // would ask for all ~97 columns and then immediately redraw.
        if (!table) {
            var hidden = savedHiddenColumns();
            if (!hidden || !hidden.length) { return []; }
            return ['login_username', 'ot_code']
                .concat(META.fields.map(function (f) { return f.key; }))
                .filter(function (k) { return hidden.indexOf(k) === -1; });
        }
        var keys = [];
        table.columns().every(function () {
            var name = this.dataSrc();
            if (name && name !== 'DT_RowIndex' && this.visible()) { keys.push(name); }
        });
        return keys;
    }

    // ── Rendering driven entirely by META ─────────────────────────────────────
    function renderFilters() {
        var $row = $('#ddFilterRow');
        $row.find('.dd-filter-col').remove();

        // Registration Complete / Incomplete — the whole registration, counted exactly as the
        // course's form report counts it. A .dd-filter like the rest, so the table, Reset and
        // every export (Excel, CSV, PDF, Photos) pick it up through filterParams().
        $row.append('<div class="col-6 col-md-3 col-lg-2 dd-filter-col">' +
            '<label class="form-label small mb-1">Registration</label>' +
            '<select class="form-select form-select-sm dd-filter" data-param="f_completion">' +
            '<option value="">All</option><option value="complete">Complete</option>' +
            '<option value="incomplete">Incomplete</option></select></div>');

        META.fields.forEach(function (f) {
            if (!f.filter) { return; }
            var html;
            if (f.filter === 'date_range') {
                html = '<div class="col-6 col-md-3 col-lg-2 dd-filter-col">' +
                       '<label class="form-label small mb-1">' + esc(f.label) + ' (From)</label>' +
                       '<input type="date" class="form-control form-control-sm dd-filter" data-param="f_' + esc(f.key) + '_from"></div>' +
                       '<div class="col-6 col-md-3 col-lg-2 dd-filter-col">' +
                       '<label class="form-label small mb-1">' + esc(f.label) + ' (To)</label>' +
                       '<input type="date" class="form-control form-control-sm dd-filter" data-param="f_' + esc(f.key) + '_to"></div>';
            } else {
                var opts = (META.filterOptions || {})[f.key] || [];
                var o = '<option value="">All</option>';
                opts.forEach(function (item) {
                    o += '<option value="' + esc(item.value) + '">' + esc(item.label) + '</option>';
                });
                html = '<div class="col-6 col-md-3 col-lg-2 dd-filter-col">' +
                       '<label class="form-label small mb-1">' + esc(f.label) + '</label>' +
                       '<select class="form-select form-select-sm dd-filter" data-param="f_' + esc(f.key) + '">' + o + '</select></div>';
            }
            // Appended, not inserted before Reset — Reset is no longer part of this grid.
            $row.append(html);
        });
    }

    // No course chosen means no columns are known yet, so the header stays blank rather than
    // advertising S.No. / Username above a table that can never hold a row. One unnamed
    // column is still emitted because DataTables needs a header cell per column definition,
    // and the "Select a course to begin." message spans it.
    function hasColumns() { return META.fields.length > 0; }

    function renderHeader() {
        if (!hasColumns()) {
            $('#descriptiveDataTable').html('<thead><tr><th></th></tr></thead><tbody></tbody>');
            return;
        }
        var h = '<thead><tr><th class="text-center" style="width:50px;">S.No.</th><th>Username</th>';
        META.fields.forEach(function (f) { h += '<th>' + esc(f.label) + '</th>'; });
        $('#descriptiveDataTable').html(h + '</tr></thead><tbody></tbody>');
    }

    function columnDefs() {
        // Must match renderHeader() cell-for-cell: one unnamed column while no course is
        // chosen, so nothing is labelled before there is anything to label.
        if (!hasColumns()) {
            return [{ data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, defaultContent: '' }];
        }

        // Restore the remembered selection here rather than toggling after init: a column
        // created hidden is never drawn at all, so a refresh does not flash the full table
        // before collapsing to the saved set.
        var hidden = savedHiddenColumns() || [];
        function shown(key) { return hidden.indexOf(key) === -1; }

        var cols = [
            { data: 'DT_RowIndex',    name: 'DT_RowIndex',    orderable: false, searchable: false, className: 'text-center', width: '50px' },
            { data: 'login_username', name: 'login_username', orderable: false, searchable: false, visible: shown('login_username') },
            { data: 'ot_code',        name: 'ot_code',        orderable: false, searchable: false, visible: shown('ot_code'), defaultContent: '—' }
        ];
        META.fields.forEach(function (f) {
            cols.push({ data: f.key, name: f.key, searchable: false, orderable: !!f.orderable, visible: shown(f.key) });
        });
        return cols;
    }

    // DataTables' default "Ajax error" alert says nothing useful. The overwhelmingly common cause
    // here is an expired session: the AJAX call gets 401, or a 302 to the login page that returns
    // HTML, and the JSON parse fails. Say what actually happened instead.
    $.fn.dataTable.ext.errMode = 'none';

    function describeAjaxError(xhr) {
        if (!xhr || xhr.status === 0) {
            return 'Could not reach the server. Check your connection and try again.';
        }
        if (xhr.status === 401 || xhr.status === 419) {
            return 'Your session has expired. Please log in again — this page will reload.';
        }
        if (xhr.status === 403) {
            return 'You do not have access to this report.';
        }
        // A 302 to the login page arrives at jQuery as a 200 carrying HTML, so the redirect is
        // detected by content type rather than status.
        var ct = (xhr.getResponseHeader && xhr.getResponseHeader('Content-Type')) || '';
        if (xhr.status === 302 || ct.indexOf('text/html') === 0) {
            return 'Your session has expired. Please log in again — this page will reload.';
        }
        if (xhr.status >= 500) {
            return 'The report failed to load (server error ' + xhr.status + '). Try again, or narrow the filters.';
        }
        return 'The report could not be loaded (HTTP ' + xhr.status + ').';
    }

    function sessionHasExpired(xhr) {
        if (!xhr) { return false; }
        var ct = (xhr.getResponseHeader && xhr.getResponseHeader('Content-Type')) || '';
        return xhr.status === 401 || xhr.status === 419 || xhr.status === 302 || ct.indexOf('text/html') === 0;
    }

    function initTable() {
        table = $('#descriptiveDataTable').DataTable({
            // Opt in to DataTables' native server-side ordering. Without this flag
            // datatable-global-ui.js forces ordering:false on every serverSide table and
            // substitutes a client-side sorter that only reorders the ~10 rows already on
            // screen. Two reasons that is wrong here:
            //  1. this report resolves a real ORDER BY for all 64 sortable columns —
            //     lookups sort by their resolved NAME via the lk_<key> alias, Service by
            //     the coalesced service name — so sorting the whole course is already
            //     built and paging through it stays consistent;
            //  2. that substitute sorter decorates the header once and guards on a flag
            //     stored on the table node. This report destroys and re-inits the table on
            //     every course change, and the flag survives, so from the second init on it
            //     bailed out early — leaving the header with no .sorting classes, which is
            //     why the sort arrows disappeared and header clicks did nothing.
            sargamServerOrder: true,
            processing: true,
            serverSide: true,
            searching: true,
            ordering: true,
            order: [],
            autoWidth: false,
            responsive: false,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            language: {
                processing: 'Loading…',
                search: '',
                searchPlaceholder: 'Search name / mobile / email / ID',
                lengthMenu: 'Showing _MENU_',
                info: 'of _TOTAL_ items',
                infoEmpty: 'of 0 items',
                infoFiltered: 'of _MAX_ items',
                emptyTable: currentFormId() ? 'No students found.' : 'Select a course to begin.',
                zeroRecords: 'No students found.',
                paginate: {
                    previous: '<i class="material-icons material-symbols-rounded" style="font-size:20px;vertical-align:middle;">chevron_left</i>',
                    next: '<i class="material-icons material-symbols-rounded" style="font-size:20px;vertical-align:middle;">chevron_right</i>'
                }
            },
            ajax: {
                url: ajaxUrl,
                // POST, not GET: DataTables sends 6 parameters per column and this report has
                // ~99 columns, which as a query string is ~25 KB — past the server's URL limit
                // (observed: 414 URI Too Long on production). The body has no such limit.
                type: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: function (d) {
                    // Tell the server which columns are on screen so it can skip the lookup
                    // joins — and the whole extra query per repeating section — for the ones
                    // that are hidden. Omitted on the first draw, when the table does not
                    // exist yet; the server then sends everything.
                    var keys = visibleColumnKeys();
                    $.extend(d, filterParams(), keys.length ? { cols: keys.join(',') } : {});
                }
            },
            columns: columnDefs(),
            // The horizontal scroller lives HERE, around the table only ('t' and the
            // processing overlay 'r'). Wrapping the whole wrapper in .table-responsive
            // instead made the search, length menu, info and pagination scroll sideways
            // with the table — the search box drifted into the middle of the page and
            // "Showing 10" left the screen entirely.
            dom: "<'row mb-2 align-items-center'<'col-sm-6'l><'col-sm-6'f>>" +
                 "<'row'<'col-sm-12'<'table-responsive'tr>>>" +
                 "<'row mt-2 align-items-center'<'col-sm-5'i><'col-sm-7'p>>"
        });
        table.on('draw', syncExportButtons);

        table.on('error.dt', function (e, settings) {
            var xhr = settings && settings.jqXHR;
            $('#ddTableError').removeClass('d-none').text(describeAjaxError(xhr));
            // An expired session is only fixable by logging in again — reload so the user lands
            // on the login page instead of staring at a dead table.
            if (sessionHasExpired(xhr)) {
                setTimeout(function () { window.location.reload(); }, 2500);
            }
        });
    }

    // Full rebuild for the new column set. destroy(true) is NOT used: it removes the <table>
    // element itself, and renderHeader() needs it to still be in the DOM.
    function rebuild() {
        if (table) { table.destroy(); table = null; }
        renderFilters();
        renderHeader();
        initTable();
        buildColMenu();
        syncExportButtons();
    }

    function loadCourse(formId) {
        if (!formId) {
            META = { fields: [], filterOptions: {} };
            rebuild();
            return;
        }
        $.getJSON(metaUrl, { form_id: formId })
            .done(function (meta) {
                META = { fields: meta.fields || [], filterOptions: meta.filterOptions || {} };
                rebuild();
            })
            .fail(function () {
                // Metadata is what defines the columns; without it a reload is the only
                // honest fallback, and it surfaces the real error to the user.
                window.location = ajaxUrl + '?form_id=' + encodeURIComponent(formId);
            });
    }

    // ── Course picker: populated BEFORE the table, so the first AJAX carries form_id ──
    var courseChoices = new Choices('#filter_form_id', {
        shouldSort: false, searchEnabled: true, searchResultLimit: 100,
        searchPlaceholderValue: 'Search course...', itemSelectText: '', allowHTML: false,
        placeholder: true, placeholderValue: '— Select Course —'
    });

    function populateCourses(selectId) {
        // The first entry MUST be a real empty-valued option, not just Choices' visual
        // placeholder. The underlying <select> ships with no options at all, so once Choices
        // fills it the browser auto-selects the FIRST one — Choices went on displaying
        // "— Select Course —" while $(select).val() already returned the first course's id.
        // The table then loaded that course's rows against a header built for no course:
        // one stray record under just S.No. and Username.
        var opts = [{ value: '', label: '— Select Course —', placeholder: true, selected: !selectId }]
            .concat(ALL_COURSES.map(function (c) { return { value: c.id, label: c.label }; }));

        courseChoices.clearStore();
        courseChoices.setChoices(opts, 'value', 'label', true);
        courseChoices.setChoiceByValue(selectId ? String(selectId) : '');
    }

    function syncExportButtons() {
        var id = currentFormId();
        var $x = $('#btnExportExcel'), $p = $('#btnExportPdf'), $c = $('#btnExportCsv');
        var $z = $('#btnExportPhotos');
        if (!id) {
            $x.addClass('d-none'); $p.addClass('d-none'); $c.addClass('d-none'); $z.addClass('d-none');
            return;
        }
        var qs = $.param($.extend(filterParams(), {
            search_term: table ? (table.search() || '') : '',
            cols: visibleColumnKeys().join(',')
        }));
        $x.removeClass('d-none').attr('href', excelBase + '?' + qs);
        $c.removeClass('d-none').attr('href', csvBase + '?' + qs);
        $p.removeClass('d-none').attr('href', pdfBase + '?' + qs);
        // The photo archive follows the filters but not the visible columns — it contains
        // images, so `cols` means nothing to it.
        $('#btnExportPhotos').removeClass('d-none')
            .attr('href', photosBase + '?' + $.param($.extend(filterParams(), {
                search_term: table ? (table.search() || '') : ''
            })));
    }

    // ── Photo archive ─────────────────────────────────────────────────────────
    // The server splits the filtered photos into parts (ranges of trainee id, so nobody is
    // skipped or repeated). Each part is fetched here with a progress bar and saved as its own
    // ZIP. The server sends each part's exact size, so a part cut off mid-transfer is detected
    // (fewer bytes than announced) and fetched again instead of being saved short.
    function photoParams() {
        return $.extend(filterParams(), { search_term: table ? (table.search() || '') : '' });
    }

    function photoPartUrl(part, total) {
        var p = photoParams();
        if (part.after !== null) { p.after = part.after; }
        if (part.upto !== null) { p.upto = part.upto; }
        if (total > 1) { p.part = part.part; p.parts = total; }
        return photosBase + '?' + $.param(p);
    }

    var photoRun = null;   // { ctrl: AbortController, cancelled: bool } while running

    function photoUi(text, pct, state) {
        var $box = $('#ddPhotoProgress').removeClass('d-none alert-info alert-danger alert-success alert-warning')
            .addClass('alert-' + (state || 'info'));
        $('#ddPhotoProgressText').text(text);
        $('#ddPhotoProgressBar').css('width', Math.max(0, Math.min(100, pct || 0)) + '%')
            .toggleClass('progress-bar-animated', !state || state === 'info');
        $('#ddPhotoCancel').toggleClass('d-none', !!state && state !== 'info');
        return $box;
    }

    function photoBusy(busy) {
        $('#btnExportPhotos').toggleClass('disabled', busy).attr('aria-disabled', busy ? 'true' : null);
    }

    function mb(bytes) { return (bytes / 1048576).toFixed(1) + ' MB'; }

    function fileNameFrom(disposition, fallback) {
        var m = /filename\*=UTF-8''([^;]+)/i.exec(disposition || '');
        if (m) { try { return decodeURIComponent(m[1]); } catch (e) {} }
        m = /filename="?([^";]+)"?/i.exec(disposition || '');
        return m ? m[1] : fallback;
    }

    function saveBlob(blob, name) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url; a.download = name; a.style.display = 'none';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
    }

    // One attempt at one part. Rejects with {fatal:true} for a refusal the server meant
    // (nothing to export, no access) and {fatal:false} for a transfer problem worth retrying.
    async function fetchPhotoPart(url, signal, onBytes) {
        var res;
        try {
            res = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: signal
            });
        } catch (e) {
            if (e && e.name === 'AbortError') { throw e; }
            throw { fatal: false, message: 'Connection lost.' };
        }
        if (!res.ok) {
            var msg = '';
            try { msg = (await res.json()).message || ''; } catch (e) {}
            if (res.status >= 500 || res.status === 408 || res.status === 429) {
                throw { fatal: false, message: msg || ('Server error ' + res.status + '.') };
            }
            throw { fatal: true, message: msg || ('The server refused the download (' + res.status + ').') };
        }
        if ((res.headers.get('Content-Type') || '').indexOf('zip') === -1) {
            // e.g. the session expired and the login page came back instead of a ZIP.
            throw { fatal: true, message: 'The server did not return a ZIP. Your session may have expired — reload the page and try again.' };
        }
        var expected = parseInt(res.headers.get('Content-Length') || '0', 10) || 0;
        var reader = res.body.getReader(), chunks = [], received = 0;
        try {
            for (;;) {
                var step = await reader.read();
                if (step.done) { break; }
                chunks.push(step.value);
                received += step.value.length;
                onBytes(received, expected);
            }
        } catch (e) {
            if (e && e.name === 'AbortError') { throw e; }
            throw { fatal: false, message: 'Connection lost after ' + mb(received) + '.' };
        }
        if (expected && received !== expected) {
            throw { fatal: false, message: 'Incomplete: ' + mb(received) + ' of ' + mb(expected) + ' received.' };
        }
        return {
            blob: new Blob(chunks, { type: 'application/zip' }),
            name: fileNameFrom(res.headers.get('Content-Disposition'), 'photos.zip'),
            count: parseInt(res.headers.get('X-Photo-Count') || '0', 10) || 0,
            missing: parseInt(res.headers.get('X-Photo-Missing') || '0', 10) || 0,
            truncated: res.headers.get('X-Photo-Truncated') === '1'
        };
    }

    function wait(ms, signal) {
        return new Promise(function (resolve, reject) {
            var t = setTimeout(resolve, ms);
            signal.addEventListener('abort', function () { clearTimeout(t); reject({ name: 'AbortError' }); }, { once: true });
        });
    }

    async function runPhotoExport() {
        if (photoRun || !currentFormId()) { return; }
        var run = photoRun = { ctrl: new AbortController() };
        var signal = run.ctrl.signal;
        photoBusy(true);
        photoUi('Collecting trainees…', 0);

        try {
            var plan = await $.getJSON(photoPartsUrl, photoParams());
            var parts = plan.parts || [];
            if (!parts.length) {
                photoUi('No trainees with a photo match the current filters. Nothing to export.', 0, 'warning');
                return;
            }

            var total = plan.total, partsTotal = parts.length;
            var donePhotos = 0, saved = 0, missing = 0, truncated = false;

            for (var i = 0; i < parts.length; i++) {
                var part = parts[i], label = partsTotal > 1 ? ('Part ' + part.part + ' of ' + partsTotal + ' — ') : '';
                var url = photoPartUrl(part, partsTotal), result = null, lastErr = null;

                for (var attempt = 1; attempt <= 3 && !result; attempt++) {
                    try {
                        photoUi(label + (attempt > 1 ? 'retrying (' + attempt + '/3)… ' : 'preparing… ')
                            + donePhotos + ' / ' + total + ' photos', donePhotos * 100 / total);
                        result = await fetchPhotoPart(url, signal, function (got, expected) {
                            var frac = expected ? got / expected : 0;
                            photoUi(label + 'downloading ' + mb(got) + (expected ? ' of ' + mb(expected) : '')
                                + ' — ' + Math.round(donePhotos + frac * part.count) + ' / ' + total + ' photos',
                                (donePhotos + frac * part.count) * 100 / total);
                        });
                    } catch (e) {
                        if (e && e.name === 'AbortError') { throw e; }
                        lastErr = e;
                        if (e.fatal) { break; }
                        if (attempt < 3) { await wait(3000, signal); }
                    }
                }

                if (!result) {
                    var msg = (lastErr && lastErr.message) || 'Download failed.';
                    if (lastErr && lastErr.fatal && partsTotal === 1) {
                        photoUi(msg, 0, lastErr.message.indexOf('Nothing to export') !== -1 ? 'warning' : 'danger');
                    } else {
                        photoUi(label + 'failed: ' + msg + ' ' + (saved ? saved + ' earlier part(s) were saved. ' : '')
                            + 'Click Photos (ZIP) to try again.', donePhotos * 100 / total, 'danger');
                    }
                    return;
                }

                saveBlob(result.blob, result.name);
                saved++;
                donePhotos += part.count;
                missing += result.missing;
                truncated = truncated || result.truncated;
            }

            var done = 'Done — ' + saved + (saved === 1 ? ' ZIP' : ' ZIP files') + ' saved (' + total + ' trainees).';
            var notes = [];
            if (missing) { notes.push(missing + ' photo file(s) could not be found on the server and were skipped'); }
            if (truncated) { notes.push('a part reached the size limit and is incomplete'); }
            photoUi(done + (notes.length ? ' Note: ' + notes.join('; ') + '.' : ''), 100, notes.length ? 'warning' : 'success');
            if (!notes.length) {
                setTimeout(function () { if (!photoRun) { $('#ddPhotoProgress').addClass('d-none'); } }, 10000);
            }
        } catch (e) {
            if (e && e.name === 'AbortError') {
                $('#ddPhotoProgress').addClass('d-none');
            } else {
                var m = (e && e.responseJSON && e.responseJSON.message) || (e && e.message) || 'Could not prepare the photo download.';
                photoUi(m, 0, 'danger');
            }
        } finally {
            photoRun = null;
            photoBusy(false);
        }
    }

    $('#btnExportPhotos').on('click', function (e) {
        e.preventDefault();
        if ($(this).hasClass('disabled')) { return; }
        runPhotoExport();
    });

    $('#ddPhotoCancel').on('click', function () {
        if (photoRun) { photoRun.ctrl.abort(); }
        $('#ddPhotoProgress').addClass('d-none');
    });

    // Showing a column that was hidden needs a redraw: the server did not send its data on the
    // previous draw, so the cells would otherwise come up blank. Debounced, so ticking a
    // section header (nine columns at once) costs one request, not nine.
    var colReloadTimer = null;
    function reloadForColumnChange() {
        clearTimeout(colReloadTimer);
        colReloadTimer = setTimeout(function () {
            if (table) { table.ajax.reload(null, false); }   // keep the current page
        }, 200);
    }

    // One flat list — every column the same shape, no section rows.
    function buildColMenu() {
        var $menu = $('#ddColMenu').empty();
        if (!table) { return; }

        table.columns().every(function () {
            var col = this;
            var title = ($(col.header()).text() || '').trim();
            if (!title || title.toLowerCase() === 's.no.') { return; }

            var $li = $('<li class="px-3 py-1"><div class="form-check mb-0">' +
                '<input type="checkbox" class="form-check-input me-2"' + (col.visible() ? ' checked' : '') + '>' +
                '<label class="form-check-label"></label></div></li>');
            $li.find('label').text(title);
            $li.find('input').data('colIdx', col.index()).on('change', function () {
                col.visible($(this).prop('checked'));
                saveHiddenColumns();
                syncExportButtons();
                reloadForColumnChange();
            });
            $li.find('label').on('click', function (e) {
                e.preventDefault();
                var $cb = $(this).closest('.form-check').find('input');
                $cb.prop('checked', !$cb.prop('checked')).trigger('change');
            });
            $menu.append($li);
        });
    }

    // Course change rebuilds in place — no page reload.
    document.getElementById('filter_form_id').addEventListener('change', function () {
        loadCourse(currentFormId());
    });

    // Delegated: the filter controls are re-created on every course switch.
    $('#ddFilterRow').on('change', '.dd-filter', function () {
        if (table) { table.ajax.reload(); }
        syncExportButtons();
    });

    // Reset returns the page to exactly the state it loads in — course picker back to
    // whatever the URL asked for (nothing, normally), no field filters, empty search box,
    // page 1, every column visible again.
    //
    // It rebuilds rather than blanking values. The old version set .val('') on each control
    // and reloaded, which left the controls themselves in place: anything holding its own
    // state (the Choices-backed course picker, a browser that keeps a rendered <select>
    // showing its old label) went on displaying the previous selection even though the
    // underlying value had been cleared — so Reset looked like it had done nothing.
    // populateCourses() + loadCourse() destroy and re-create the whole set, which is the
    // same path a course switch already takes, so there is no stale widget left to disagree.
    $('#btnResetFilters').on('click', function () {
        // Clear the saved hidden-column list BEFORE rebuilding. columnDefs() re-applies that
        // list on every re-init, so without this the rebuild handed the user back the same
        // narrow table and Reset appeared to do nothing — contradicting the promise above.
        // Both the course being left and the one being restored are cleared, because the
        // key is per-course and Reset resets the picker too.
        [colStoreKey(), colStoreKey(preselectId)].forEach(function (key) {
            if (!key) { return; }
            try { window.localStorage.removeItem(key); } catch (e) {}
        });

        populateCourses(preselectId);
        loadCourse(preselectId);
    });

    populateCourses(preselectId);
    rebuild();
});
</script>
@endpush

