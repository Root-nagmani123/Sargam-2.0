@extends('admin.layouts.master')

@section('title', 'Sync Student Master')

@push('styles')
    <style>
        #sm-sync-page thead th { white-space: nowrap; vertical-align: middle; }

        #sm-sync-page .sync-select-th,
        #sm-sync-page .sync-select-td {
            width: 48px; min-width: 48px; max-width: 48px;
            text-align: center !important; vertical-align: middle !important;
        }
        #sm-sync-page .sync-select-td .form-check-input,
        #sm-sync-page .sync-select-th .form-check-input { margin: 0; float: none; cursor: pointer; accent-color: #004384; }
        #sm-sync-page thead .sync-select-th .form-check-input {
            background-color: #fff !important; border: 2px solid #fff !important;
            box-shadow: 0 0 0 1px rgba(255, 255, 255, .35);
        }

        #sm-sync-page #filter_course + .choices,
        #sm-sync-page #filter_services + .choices { max-width: 100%; }
        #sm-sync-page #filter_course + .choices .choices__inner,
        #sm-sync-page #filter_services + .choices .choices__inner { min-height: calc(1.5em + .75rem + 2px); }
        #sm-sync-page #filter_services + .choices .choices__list--multiple .choices__item {
            margin-bottom: 0; padding: .125rem .5rem; font-size: .875rem;
        }

        #sm-sync-page #smSyncTabs .nav-link { color: #555; border-radius: 6px 6px 0 0; }
        #sm-sync-page #smSyncTabs .nav-link.active {
            color: #004384; font-weight: 600; background-color: #fff; border-color: #dee2e6 #dee2e6 #fff;
        }
        #sm-sync-page #smSyncTabs .badge { font-weight: 600; }

        #sm-sync-page .sync-groups .form-check { margin-right: 1.25rem; margin-bottom: .25rem; }
        #sm-sync-page .sync-groups .form-check-input:checked { background-color: #004384; border-color: #004384; }

        #sm-sync-page .ot-photo {
            width: 38px; height: 38px; border-radius: 50%; object-fit: cover;
            border: 1px solid #dee2e6; background: #f1f3f5;
        }
        #sm-sync-page .ot-photo-ph {
            width: 38px; height: 38px; border-radius: 50%; background: #e9eef5; color: #004384;
            display: inline-flex; align-items: center; justify-content: center; font-weight: 600;
        }
        #sm-sync-page .chip {
            display: inline-block; font-size: 11px; line-height: 1.3; padding: 1px 7px; margin: 1px 2px 1px 0;
            border-radius: 10px; background: #e7f0fa; color: #004384; white-space: nowrap;
        }
        #sm-sync-page .fill-count { font-weight: 700; color: #004384; }

        #smSyncDetailModal .compare-photo {
            width: 110px; height: 130px; object-fit: cover; border-radius: 6px; border: 1px solid #dee2e6; background: #f8f9fa;
        }
        #smSyncDetailModal .compare-photo-empty {
            width: 110px; height: 130px; border-radius: 6px; border: 1px dashed #ced4da;
            display: flex; align-items: center; justify-content: center; color: #868e96; font-size: 12px; text-align: center;
        }
        #smSyncDetailModal td.val { max-width: 260px; word-break: break-word; }
        #smSyncDetailModal tr.group-row td { background: #f1f5fa; color: #004384; font-weight: 600; }
        #smSyncDetailModal tr.act-fill td.new { color: #1b7f3b; font-weight: 600; }
        #smSyncDetailModal tr.act-skip td { color: #868e96; }
    </style>
@endpush

@section('setup_content')
    @include('admin.partials.choices-bootstrap5')
    <div id="sm-sync-page" class="container-fluid choices-bs-scope">
        <x-breadcrum title="Sync Student Master" />

        <div class="card" style="border-left: 4px solid #004384;">
            <div class="card-header">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <h4 class="mb-1">Sync Student Master from FC Forms</h4>
                        <p class="mb-0 text-muted small">
                            Fills <strong>empty</strong> <strong>student_master</strong> fields of migrated trainees
                            (photo, date of birth, address, category, family …) from their FC registration forms.
                            Existing values are never overwritten, a form is used only when its email or mobile is the
                            trainee's own, and every run can be <strong>undone</strong> from the <strong>Sync history</strong> tab.
                        </p>
                    </div>
                </div>
                <hr class="mb-0">

                <div class="pt-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label for="filter_course" class="form-label">Course</label>
                            <select id="filter_course" class="form-select" data-placeholder="All courses" data-search="true">
                                <option value="">All courses</option>
                                @foreach ($courses as $course)
                                    <option value="{{ $course->pk }}">
                                        {{ $course->course_name }}@if ($course->couse_short_name) ({{ $course->couse_short_name }})@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label for="filter_services" class="form-label">Service</label>
                            <select id="filter_services" class="form-select" multiple data-placeholder="All services" data-search="true">
                                @foreach ($services as $service)
                                    <option value="{{ $service->pk }}">
                                        {{ $service->service_name }}@if ($service->service_short_name) ({{ $service->service_short_name }})@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="filter_search" class="form-label">Quick search</label>
                            <input type="text" id="filter_search" class="form-control"
                                placeholder="Username, name, email, mobile, course/service short name…">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label mb-1">Fields to fill</label>
                            <div class="sync-groups d-flex flex-wrap">
                                @foreach ($groups as $key => $label)
                                    <div class="form-check">
                                        <input class="form-check-input js-sync-group" type="checkbox" value="{{ $key }}"
                                            id="grp_{{ $key }}" checked>
                                        <label class="form-check-label" for="grp_{{ $key }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="col-md-12 d-flex flex-wrap gap-2 align-items-center">
                            <button type="button" id="filterBtn" class="btn btn-primary btn-sm">
                                <i class="fas fa-filter"></i> Apply filters
                            </button>
                            <button type="button" id="resetFilterBtn" class="btn btn-outline-secondary btn-sm">Reset</button>
                            <span class="text-muted small ms-2" id="syncLoading" style="display:none;">
                                <span class="spinner-border spinner-border-sm"></span> Loading…
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body">
                <ul class="nav nav-tabs mb-3" id="smSyncTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-needs" data-bs-toggle="tab" data-bs-target="#pane-needs" type="button" role="tab">
                            Needs sync <span class="badge bg-primary ms-1" id="cnt-needs">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-synced" data-bs-toggle="tab" data-bs-target="#pane-synced" type="button" role="tab">
                            Up to date <span class="badge bg-success ms-1" id="cnt-synced">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-blocked" data-bs-toggle="tab" data-bs-target="#pane-blocked" type="button" role="tab">
                            Not syncable <span class="badge bg-warning text-dark ms-1" id="cnt-blocked">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-runs" data-bs-toggle="tab" data-bs-target="#pane-runs" type="button" role="tab">
                            Sync history
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="pane-needs" role="tabpanel" tabindex="0">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h5 class="mb-0">
                                Trainees with fields to fill (<span id="needsHeaderCount">0</span>)
                                <span class="text-muted small fw-normal ms-2">Selected: <strong id="selectedCount">0</strong></span>
                            </h5>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="selectAllFilteredBtn">
                                    Select all <span id="selectAllCount">0</span>
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="clearSelectionBtn">Clear</button>
                                <button type="button" class="btn btn-primary btn-sm" id="syncSelectedBtn">
                                    <i class="bi bi-arrow-repeat"></i> Preview &amp; sync selected
                                </button>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table id="needsTable" class="table table-striped table-hover table-sm align-middle w-100">
                                <thead>
                                    <tr>
                                        <th class="sync-select-th"><input type="checkbox" class="form-check-input" id="needsSelectPage" title="Select this page"></th>
                                        <th>Photo</th>
                                        <th>Name / Login</th>
                                        <th>Course</th>
                                        <th>Service</th>
                                        <th>Fields to fill</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="pane-synced" role="tabpanel" tabindex="0">
                        <p class="text-muted small mb-3">Every field the FC form can supply is already filled in <strong>student_master</strong>.</p>
                        <div class="table-responsive">
                            <table id="syncedTable" class="table table-striped table-hover table-sm align-middle w-100">
                                <thead>
                                    <tr><th>Photo</th><th>Name / Login</th><th>Course</th><th>Service</th><th class="text-end">Action</th></tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="pane-blocked" role="tabpanel" tabindex="0">
                        <p class="text-muted small mb-3">
                            Not synced automatically. <strong>Identity mismatch</strong>: the FC form row's email and mobile are not this
                            trainee's, so it may be another person's form. <strong>No form</strong>: the trainee has no FC registration row.
                            Check these manually.
                        </p>
                        <div class="table-responsive">
                            <table id="blockedTable" class="table table-striped table-hover table-sm align-middle w-100">
                                <thead>
                                    <tr><th>Name / Login</th><th>Course</th><th>Service</th><th>Status</th><th>Reason</th><th class="text-end">Action</th></tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="pane-runs" role="tabpanel" tabindex="0">
                        <p class="text-muted small mb-3">
                            <strong>Undo</strong> puts back exactly what a run replaced. A field edited after the run is left as it is.
                        </p>
                        <div class="table-responsive">
                            <table id="runsTable" class="table table-striped table-hover table-sm align-middle w-100">
                                <thead>
                                    <tr><th>#</th><th>When</th><th>By</th><th>Source</th><th>Field groups</th><th>Trainees</th><th>Fields</th><th>Photos</th><th>Status</th><th class="text-end">Action</th></tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="smSyncDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:#004384;color:#fff;">
                    <h5 class="modal-title" id="detailTitle">Trainee</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="detailBody" class="small text-muted">Loading…</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" id="detailSyncBtn" style="display:none;">
                        <i class="bi bi-arrow-repeat"></i> Sync this trainee
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function () {
            var urls = {
                data: @json(route('students.sync.data')),
                detail: @json(url('/admin/student-master-sync/detail')),
                preview: @json(route('students.sync.preview')),
                store: @json(route('students.sync.store')),
                runs: @json(route('students.sync.runs')),
                undo: @json(url('/admin/student-master-sync/runs'))
            };
            var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            var selected = new Set();
            var needsRows = [];
            var detailPk = null;

            var ACTIONS = {
                fill: ['Will fill', 'bg-success'],
                has_value: ['Has value – kept', 'bg-secondary'],
                too_long: ['Too long for column – skipped', 'bg-warning text-dark'],
                invalid: ['Invalid value – skipped', 'bg-warning text-dark'],
                unmapped: ['No matching master – skipped', 'bg-warning text-dark'],
                lookup_unknown: ['Lookup unknown – skipped', 'bg-warning text-dark'],
                file_missing: ['Photo file not found – skipped', 'bg-danger'],
                name_taken: ['Photo file name in use – skipped', 'bg-danger'],
                group_off: ['Group not selected', 'bg-light text-dark border']
            };

            function esc(v) {
                return $('<div>').text(v === null || v === undefined ? '' : String(v)).html();
            }

            var root = document.getElementById('sm-sync-page');
            if (root && typeof window.initChoicesBootstrap5In === 'function') {
                window.initChoicesBootstrap5In(root);
            }

            function courseValue() {
                var el = document.getElementById('filter_course');
                if (el && el._choicesBs && typeof el._choicesBs.getValue === 'function') {
                    var v = el._choicesBs.getValue(true);
                    if (v !== null && v !== undefined && v !== '') { return String(v); }
                }
                return String($(el).val() || '');
            }

            function groups() {
                return $('.js-sync-group:checked').map(function () { return this.value; }).get();
            }

            function params() {
                return {
                    course_filter: courseValue(),
                    filter_services: $('#filter_services').val() || [],
                    filter_search: ($('#filter_search').val() || '').trim(),
                    groups: groups()
                };
            }

            function photoCell(r) {
                if (r.photo) {
                    return '<img class="ot-photo" loading="lazy" src="' + esc(r.photo) + '" alt="" ' +
                        'onerror="this.outerHTML=\'<span class=&quot;ot-photo-ph&quot;>' + esc((r.name || '?').charAt(0)) + '</span>\'">';
                }
                return '<span class="ot-photo-ph">' + esc((r.name || '?').charAt(0)) + '</span>';
            }

            function nameCell(r) {
                return '<div class="fw-semibold">' + esc(r.name) + '</div><div class="text-muted small">' + esc(r.login) + '</div>';
            }

            function viewBtn(r) {
                return '<button type="button" class="btn btn-outline-primary btn-sm js-view" data-pk="' + r.pk + '">View</button>';
            }

            var dtLang = { emptyTable: 'No trainees in this list for the current filters.' };

            var needsTable = $('#needsTable').DataTable({
                data: [], order: [[2, 'asc']], pageLength: 25, language: dtLang,
                columns: [
                    { data: null, orderable: false, className: 'sync-select-td', render: function (r) {
                        return '<input type="checkbox" class="form-check-input js-row" value="' + r.pk + '"' + (selected.has(r.pk) ? ' checked' : '') + '>';
                    } },
                    { data: null, orderable: false, render: photoCell },
                    { data: 'name', render: function (d, t, r) { return t === 'display' ? nameCell(r) : (r.name + ' ' + r.login); } },
                    { data: 'course', render: function (d) { return esc(d); } },
                    { data: 'service', render: function (d) { return esc(d); } },
                    { data: 'fill_count', render: function (d, t, r) {
                        if (t !== 'display') { return d; }
                        return '<span class="fill-count">' + d + '</span> <span class="text-muted small">field(s)</span><br>' +
                            r.fill_groups.map(function (g) { return '<span class="chip">' + esc(g) + '</span>'; }).join('');
                    } },
                    { data: null, orderable: false, className: 'text-end', render: viewBtn }
                ]
            });

            var syncedTable = $('#syncedTable').DataTable({
                data: [], order: [[1, 'asc']], pageLength: 25, language: dtLang,
                columns: [
                    { data: null, orderable: false, render: photoCell },
                    { data: 'name', render: function (d, t, r) { return t === 'display' ? nameCell(r) : (r.name + ' ' + r.login); } },
                    { data: 'course', render: function (d) { return esc(d); } },
                    { data: 'service', render: function (d) { return esc(d); } },
                    { data: null, orderable: false, className: 'text-end', render: viewBtn }
                ]
            });

            var blockedTable = $('#blockedTable').DataTable({
                data: [], order: [[0, 'asc']], pageLength: 25, language: dtLang,
                columns: [
                    { data: 'name', render: function (d, t, r) { return t === 'display' ? nameCell(r) : (r.name + ' ' + r.login); } },
                    { data: 'course', render: function (d) { return esc(d); } },
                    { data: 'service', render: function (d) { return esc(d); } },
                    { data: 'status', render: function (d) {
                        return d === 'blocked'
                            ? '<span class="badge bg-warning text-dark">Identity mismatch</span>'
                            : '<span class="badge bg-secondary">No form</span>';
                    } },
                    { data: 'reason', render: function (d) { return '<span class="small">' + esc(d) + '</span>'; } },
                    { data: null, orderable: false, className: 'text-end', render: viewBtn }
                ]
            });

            var runsTable = $('#runsTable').DataTable({
                data: [], order: [[0, 'desc']], pageLength: 25,
                language: { emptyTable: 'No sync has been run yet.' },
                columns: [
                    { data: 'id' },
                    { data: 'created_at', render: function (d) { return esc(d); } },
                    { data: 'actor', render: function (d) { return esc(d); } },
                    { data: 'source', render: function (d) {
                        return { page: 'This page', migration: 'Auto (migration)', command: 'Command line' }[d] || esc(d);
                    } },
                    { data: 'groups', orderable: false, render: function (d) {
                        return d.map(function (g) { return '<span class="chip">' + esc(g) + '</span>'; }).join('');
                    } },
                    { data: 'students_updated' },
                    { data: 'fields_filled' },
                    { data: 'photos_copied' },
                    { data: 'undone_at', render: function (d, t, r) {
                        return d ? '<span class="badge bg-secondary">Undone</span> <span class="small text-muted">' + esc(d) + (r.undone_by ? ' by ' + esc(r.undone_by) : '') + '</span>'
                                 : '<span class="badge bg-success">Applied</span>';
                    } },
                    { data: null, orderable: false, className: 'text-end', render: function (r) {
                        return (r.undone_at || r.fields_filled === 0) ? ''
                            : '<button type="button" class="btn btn-outline-danger btn-sm js-undo" data-id="' + r.id + '">Undo</button>';
                    } }
                ]
            });

            function syncSelectionUi() {
                $('#selectedCount').text(selected.size);
                var $page = $('#needsTable tbody .js-row');
                var on = $page.filter(':checked').length;
                var head = document.getElementById('needsSelectPage');
                head.checked = $page.length > 0 && on === $page.length;
                head.indeterminate = on > 0 && on < $page.length;
            }

            function loadData() {
                $('#syncLoading').show();
                return $.ajax({ url: urls.data, data: params(), dataType: 'json' })
                    .done(function (res) {
                        var rows = res.data || [];
                        needsRows = rows.filter(function (r) { return r.status === 'needs'; });
                        var keep = new Set(needsRows.map(function (r) { return r.pk; }));
                        Array.from(selected).forEach(function (pk) { if (!keep.has(pk)) { selected.delete(pk); } });

                        needsTable.clear().rows.add(needsRows).draw();
                        syncedTable.clear().rows.add(rows.filter(function (r) { return r.status === 'synced'; })).draw();
                        blockedTable.clear().rows.add(rows.filter(function (r) { return r.status === 'blocked' || r.status === 'no_form'; })).draw();

                        var c = res.counts || {};
                        $('#cnt-needs, #needsHeaderCount, #selectAllCount').text(c.needs || 0);
                        $('#cnt-synced').text(c.synced || 0);
                        $('#cnt-blocked').text((c.blocked || 0) + (c.no_form || 0));
                        syncSelectionUi();
                    })
                    .fail(function () { Swal.fire('Error', 'Could not load trainees. Please try again.', 'error'); })
                    .always(function () { $('#syncLoading').hide(); });
            }

            function loadRuns() {
                return $.getJSON(urls.runs).done(function (res) {
                    runsTable.clear().rows.add(res.data || []).draw();
                });
            }

            $('#needsTable').on('change', '.js-row', function () {
                var pk = parseInt(this.value, 10);
                if (this.checked) { selected.add(pk); } else { selected.delete(pk); }
                syncSelectionUi();
            });
            $('#needsSelectPage').on('change', function () {
                var on = this.checked;
                $('#needsTable tbody .js-row').each(function () {
                    this.checked = on;
                    var pk = parseInt(this.value, 10);
                    if (on) { selected.add(pk); } else { selected.delete(pk); }
                });
                syncSelectionUi();
            });
            needsTable.on('draw', syncSelectionUi);

            $('#selectAllFilteredBtn').on('click', function () {
                needsRows.forEach(function (r) { selected.add(r.pk); });
                needsTable.rows().invalidate().draw(false);
            });
            $('#clearSelectionBtn').on('click', function () {
                selected.clear();
                needsTable.rows().invalidate().draw(false);
            });

            function runSync(pks) {
                if (!pks.length) {
                    Swal.fire('Nothing selected', 'Select at least one trainee in “Needs sync”.', 'info');
                    return;
                }
                if (!groups().length) {
                    Swal.fire('No fields selected', 'Tick at least one group under “Fields to fill”.', 'info');
                    return;
                }
                var payload = { pks: pks, groups: groups(), _token: csrf };

                $.ajax({ url: urls.preview, method: 'POST', data: payload, dataType: 'json' }).done(function (p) {
                    if (!p.fields) {
                        Swal.fire('Nothing to fill', 'The selected trainees have no empty field the form can fill with the chosen groups.', 'info');
                        return;
                    }
                    var list = Object.keys(p.columns).map(function (k) {
                        return '<tr><td class="text-start">' + esc(k) + '</td><td class="text-end">' + p.columns[k] + '</td></tr>';
                    }).join('');
                    Swal.fire({
                        title: 'Fill ' + p.fields + ' field(s) for ' + p.students + ' trainee(s)?',
                        html: '<p class="small text-muted mb-2">Only empty fields are written. Existing values stay as they are. ' +
                              'You can undo this run from “Sync history”.' +
                              (p.blocked ? '<br><strong>' + p.blocked + '</strong> selected trainee(s) are not syncable and will be skipped.' : '') +
                              '</p><div style="max-height:300px;overflow:auto"><table class="table table-sm small mb-0"><thead><tr>' +
                              '<th class="text-start">Field</th><th class="text-end">Trainees</th></tr></thead><tbody>' + list + '</tbody></table></div>',
                        width: 560,
                        showCancelButton: true,
                        confirmButtonText: 'Sync now',
                        confirmButtonColor: '#004384',
                        showLoaderOnConfirm: true,
                        allowOutsideClick: function () { return !Swal.isLoading(); },
                        preConfirm: function () {
                            return $.ajax({ url: urls.store, method: 'POST', data: payload, dataType: 'json' })
                                .then(function (r) { return r; }, function (xhr) {
                                    Swal.showValidationMessage((xhr.responseJSON && xhr.responseJSON.message) || 'Sync failed.');
                                });
                        }
                    }).then(function (res) {
                        if (!res.isConfirmed || !res.value) { return; }
                        var s = res.value;
                        selected.clear();
                        $('#smSyncDetailModal').modal('hide');
                        Swal.fire('Sync complete',
                            s.fields_filled + ' field(s) filled for ' + s.students_updated + ' trainee(s)' +
                            (s.photos_copied ? ', ' + s.photos_copied + ' photo(s) copied' : '') + '. Run #' + s.run_id + '.',
                            'success');
                        loadData();
                        loadRuns();
                    });
                }).fail(function () { Swal.fire('Error', 'Could not prepare the preview.', 'error'); });
            }

            $('#syncSelectedBtn').on('click', function () { runSync(Array.from(selected)); });
            $('#detailSyncBtn').on('click', function () { if (detailPk) { runSync([detailPk]); } });

            $(document).on('click', '#sm-sync-page .js-view', function () {
                detailPk = parseInt($(this).data('pk'), 10);
                $('#detailTitle').text('Loading…');
                $('#detailBody').html('<div class="text-muted small">Loading…</div>');
                $('#detailSyncBtn').hide();
                $('#smSyncDetailModal').modal('show');

                $.getJSON(urls.detail + '/' + detailPk, { groups: groups() }).done(function (d) {
                    $('#detailTitle').text(d.name + ' (' + d.login + ')');

                    function photo(src, label) {
                        return '<div class="text-center me-3"><div class="small text-muted mb-1">' + label + '</div>' +
                            (src ? '<img class="compare-photo" src="' + esc(src) + '" alt="" onerror="this.outerHTML=\'<div class=&quot;compare-photo-empty&quot;>Not available</div>\'">'
                                 : '<div class="compare-photo-empty">None</div>') + '</div>';
                    }

                    var html = '<div class="d-flex align-items-start mb-3">' +
                        photo(d.photo_current, 'Student master photo') + photo(d.photo_form, 'FC form photo');
                    if (d.reason) {
                        html += '<div class="alert alert-warning small mb-0 flex-grow-1">' + esc(d.reason) + '</div>';
                    }
                    html += '</div>';

                    if (d.changes.length) {
                        html += '<table class="table table-sm table-bordered small mb-0"><thead><tr>' +
                            '<th>Field</th><th>Now in student master</th><th>From FC form</th><th>Source</th><th>Result</th></tr></thead><tbody>';
                        Object.keys(d.groups).forEach(function (g) {
                            var rows = d.changes.filter(function (c) { return c.group === g; });
                            if (!rows.length) { return; }
                            html += '<tr class="group-row"><td colspan="5">' + esc(d.groups[g]) + '</td></tr>';
                            rows.forEach(function (c) {
                                var a = ACTIONS[c.action] || [c.action, 'bg-secondary'];
                                html += '<tr class="' + (c.action === 'fill' ? 'act-fill' : 'act-skip') + '">' +
                                    '<td>' + esc(c.label) + '<div class="text-muted" style="font-size:11px">' + esc(c.column) + '</div></td>' +
                                    '<td class="val">' + (c.current === null || c.current === '' ? '<span class="text-muted">—</span>' : esc(c.current)) + '</td>' +
                                    '<td class="val new">' + esc(c.new) + '</td>' +
                                    '<td class="text-muted" style="font-size:11px">' + esc(c.source) + '</td>' +
                                    '<td><span class="badge ' + a[1] + '">' + esc(a[0]) + '</span></td></tr>';
                            });
                        });
                        html += '</tbody></table>';
                    } else if (!d.reason) {
                        html += '<p class="text-muted small mb-0">The FC form has nothing more to add.</p>';
                    }

                    $('#detailBody').html(html);
                    $('#detailSyncBtn').toggle(d.status === 'needs' && d.changes.some(function (c) { return c.action === 'fill'; }));
                }).fail(function () {
                    $('#detailBody').html('<div class="alert alert-danger small">Could not load this trainee.</div>');
                });
            });

            $(document).on('click', '#sm-sync-page .js-undo', function () {
                var id = $(this).data('id');
                Swal.fire({
                    title: 'Undo sync run #' + id + '?',
                    text: 'Every field this run filled goes back to what it was. Fields edited since the run are left as they are.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Undo run',
                    confirmButtonColor: '#d33',
                    showLoaderOnConfirm: true,
                    allowOutsideClick: function () { return !Swal.isLoading(); },
                    preConfirm: function () {
                        return $.ajax({ url: urls.undo + '/' + id + '/undo', method: 'POST', data: { _token: csrf }, dataType: 'json' })
                            .then(function (r) { return r; }, function (xhr) {
                                Swal.showValidationMessage((xhr.responseJSON && xhr.responseJSON.message) || 'Undo failed.');
                            });
                    }
                }).then(function (res) {
                    if (!res.isConfirmed || !res.value) { return; }
                    Swal.fire('Run undone', res.value.reverted + ' field(s) restored' +
                        (res.value.skipped ? ', ' + res.value.skipped + ' left because they were changed after the run' : '') + '.', 'success');
                    loadData();
                    loadRuns();
                });
            });

            $('#filterBtn').on('click', loadData);
            $('.js-sync-group').on('change', loadData);
            $('#filter_search').on('keypress', function (e) { if (e.which === 13) { e.preventDefault(); loadData(); } });
            $('#resetFilterBtn').on('click', function () {
                $('#filter_course').val('');
                $('#filter_search').val('');
                $('#filter_services').val([]);
                ['filter_course', 'filter_services'].forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el && typeof window.reinitChoicesBootstrap5 === 'function') { window.reinitChoicesBootstrap5(el); }
                });
                $('.js-sync-group').prop('checked', true);
                loadData();
            });

            document.querySelectorAll('#smSyncTabs button[data-bs-toggle="tab"]').forEach(function (btn) {
                btn.addEventListener('shown.bs.tab', function () {
                    [needsTable, syncedTable, blockedTable, runsTable].forEach(function (t) { t.columns.adjust(); });
                });
            });

            loadData();
            loadRuns();
        });
    </script>
@endpush
