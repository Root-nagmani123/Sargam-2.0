@extends('admin.layouts.master')
@section('title', 'FC Activities')

@push('styles')
@include('admin.layouts.partials.select2-assets')
<style>
    /* The FC tools partial appends Columns / Print / PDF / Excel into the DataTables
       filter, so this slot must grow past the default 300px search width. */
    .fc-act-page #fcActivitiesDtSearch { width: auto; }
    .fc-act-page #fcActivitiesDtSearch .dataTables_filter label { width: 300px; max-width: 100%; }
    /* scrollX (set by the partial) clones the thead into the body as a sizing row; the
       grid's forced 14px header padding turns that clone into an empty grey strip. */
    .fc-act-page .dataTables_scrollBody thead tr { visibility: collapse; } /* keeps column widths, unlike display:none */
</style>
@endpush

@section('setup_content')
<div class="container-fluid px-3 fc-act-page">
    <x-breadcrum title="Post-Arrival Activities"></x-breadcrum>

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
        <a href="{{ route('fc-reg.admin.activities.status.index') }}" class="btn programme-dt-btn-columns border-0 text-primary">
            <i class="bi bi-building" aria-hidden="true"></i><span>Status</span>
        </a>
        <a href="{{ route('fc-reg.admin.activities.status.matrix') }}" class="btn programme-dt-btn-columns border-0 text-primary">
            <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i><span>All-deps matrix</span>
        </a>
        <a href="{{ route('fc-reg.admin.activities.reports.summary') }}" class="btn programme-dt-btn-columns border-0 text-primary">
            <i class="bi bi-graph-up" aria-hidden="true"></i><span>Reports</span>
        </a>
        @if($canAccessMedical ?? false)
            <a href="{{ route('fc-reg.admin.activities.medical.index') }}" class="btn programme-dt-btn-columns border-0 text-primary">
                <i class="bi bi-heart-pulse" aria-hidden="true"></i><span>Medical</span>
            </a>
        @endif
        @if($showSetupLinks ?? false)
            <a href="{{ route('fc-reg.admin.activity-setup.departments.index') }}" class="btn programme-dt-btn-columns border-0 text-primary">
                <i class="bi bi-diagram-3" aria-hidden="true"></i><span>Departments setup</span>
            </a>
            <a href="{{ route('fc-reg.admin.activity-setup.masters.index') }}" class="btn programme-dt-btn-columns border-0 text-primary">
                <i class="bi bi-list-check" aria-hidden="true"></i><span>Activities setup</span>
            </a>
        @endif
    </div>

    @if(session('success')) <div class="alert alert-success py-2">{{ session('success') }}</div> @endif

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <p class="small fw-semibold text-secondary text-uppercase mb-3" style="letter-spacing: 0.04em;">Record new activity</p>
            <p class="small text-muted mb-2"><span class="text-danger" aria-hidden="true">*</span> Required to save an activity.</p>
            <div class="row g-3 align-items-end">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label small mb-1" for="selcourse">Course <span class="text-danger" title="Required">*</span></label>
                    <select id="selcourse" class="form-select form-select-sm" required aria-required="true">
                        <option value="">Select Course</option>
                        @foreach($forms ?? [] as $form)
                            @php
                                $cCode = trim((string) ($form->courseMaster?->course_name ?? $form->form_name));
                                $cLabel = $form->form_name.($form->courseMaster?->course_name ? ' — '.$form->courseMaster->course_name : '');
                            @endphp
                            <option value="{{ $form->id }}"
                                data-course-code="{{ e($cCode) }}"
                                data-course-master-pk="{{ $form->course_master_pk ?? '' }}">{{ $cLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label small mb-1" for="txtotcode">OT code <span class="text-danger" title="Required">*</span></label>
                    <input type="text" id="txtotcode" class="form-control form-control-sm" placeholder="Enter OT code" autocomplete="off" required aria-required="true">
                </div>
                <div class="col-12 col-lg-3">
                    <label class="form-label small mb-1" for="selot">OT name</label>
                    <input type="text" id="selot" class="form-control form-control-sm" readonly>
                    <small id="prewarning" class="text-danger d-none mt-1 d-block">Consultation required</small>
                    <small id="migratewarning" class="text-warning d-none mt-1 d-block">Trainee not migrated — save is disabled until Admin → Migrate students creates login credentials.</small>
                </div>
                <div class="col-6 col-sm-6 col-lg-2">
                    <label class="form-label small mb-1" for="txthouse">House</label>
                    <input type="text" id="txthouse" class="form-control form-control-sm" readonly>
                </div>
                <div class="col-6 col-sm-6 col-lg-2">
                    <label class="form-label small mb-1" for="txthousen">Rank</label>
                    <input type="text" id="txthousen" class="form-control form-control-sm" readonly>
                </div>
            </div>
            <div class="row g-3 align-items-end mt-1 mt-lg-2">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label small mb-1" for="seldepartment">Department <span class="text-danger" title="Required">*</span></label>
                    <select id="seldepartment" class="form-select form-select-sm" required aria-required="true"><option value="">Select Department</option></select>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label small mb-1" for="selactivity">Activity <span class="text-danger" title="Required">*</span></label>
                    <select id="selactivity" class="form-select form-select-sm" required aria-required="true"><option value="">Select Activity</option></select>
                </div>
                <div class="col-12 col-md-6 col-lg-3">
                    <label class="form-label small mb-1" for="txtactvalue">Value <span class="text-danger" title="Required">*</span></label>
                    <input type="text" id="txtactvalue" class="form-control form-control-sm" maxlength="500" autocomplete="off" required aria-required="true">
                </div>
                <div class="col-12 col-md-6 col-lg-3 d-grid d-md-block">
                    <label class="form-label small mb-1 d-none d-lg-block">&nbsp;</label>
                    <button type="button" id="btnSaveActivity" class="btn btn-sm btn-primary w-100 w-lg-auto px-lg-4">Save activity</button>
                </div>
            </div>

        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        <label class="visually-hidden" for="fcGridCourse">Course</label>
                        <select id="fcGridCourse" class="form-select" data-searchable="true" data-placeholder="Select course">
                            <option value="">Select course</option>
                            @foreach($forms ?? [] as $form)
                                @php
                                    $cCode = trim((string) ($form->courseMaster?->course_name ?? $form->form_name));
                                    $cLabel = $form->form_name.($form->courseMaster?->course_name ? ' — '.$form->courseMaster->course_name : '');
                                @endphp
                                <option value="{{ $form->id }}"
                                    data-course-code="{{ e($cCode) }}"
                                    data-course-master-pk="{{ $form->course_master_pk ?? '' }}">{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <label class="visually-hidden" for="fcGridOtcode">OT code contains</label>
                        <input type="text" id="fcGridOtcode" class="form-control" placeholder="OT code contains" autocomplete="off">
                    </div>
                    <div class="programme-dt-filter-select">
                        <label class="visually-hidden" for="fcGridActivity">Activity</label>
                        <select id="fcGridActivity" class="form-select" data-searchable="true" data-placeholder="All activities"><option value="">All activities</option></select>
                    </div>
                    <button type="button" id="fcGridApply" class="btn btn-primary rounded-1">Apply Filters</button>
                    <button type="button" id="fcGridClear" class="btn programme-dt-btn-reset">Reset Filters</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <div id="fcActivitiesDtSearch" class="programme-dt-search" data-dt-search-for="fcActivitiesDataTable"></div>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="fcActivitiesDataTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table js-fc-datatable"
                        data-export-title="FC Post-Arrival Activities"
                        data-server-ajax="{{ route('fc-reg.admin.activities.data') }}"
                        data-filter-form="#fcGridCourse"
                        data-filter-otcode="#fcGridOtcode"
                        data-filter-activity="#fcGridActivity">
                        <thead>
                            <tr>
                                <th>#</th><th>Name</th><th>OT Code</th><th>Course</th><th>Activity</th><th>Value</th><th>Date/Time</th><th class="fc-dt-no-export text-end text-nowrap">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="fcActivitiesDataTable"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalFcActEdit" tabindex="-1" aria-labelledby="modalFcActEditLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="modalFcActEditLabel">Edit activity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Course and OT cannot be changed here; only activity type and value are saved.</p>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small mb-0">Course</label>
                        <input type="text" class="form-control form-control-sm" id="fcActEditCourse" readonly>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small mb-0">OT</label>
                        <input type="text" class="form-control form-control-sm" id="fcActEditOt" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">House</label>
                        <input type="text" class="form-control form-control-sm" id="fcActEditHouse" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Rank</label>
                        <input type="text" class="form-control form-control-sm" id="fcActEditHousen" readonly>
                    </div>
                </div>
                <div class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Department</label>
                        <input type="text" class="form-control form-control-sm" id="fcActEditDept" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="fcActEditActivity">Activity <span class="text-danger" title="Required">*</span></label>
                        <select id="fcActEditActivity" class="form-select form-select-sm" required aria-required="true"><option value="">Loading…</option></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="fcActEditValue">Value <span class="text-danger" title="Required">*</span></label>
                        <input type="text" id="fcActEditValue" class="form-control form-control-sm" maxlength="500" required aria-required="true">
                    </div>
                </div>
                <div id="fcActEditErr" class="alert alert-danger py-2 small mt-2 d-none mb-0"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="fcActEditSave">Save</button>
            </div>
        </div>
    </div>
</div>
@endsection

@include('admin.fc-activities.partials.datatable-tools')

@push('scripts')
<script>
jQuery(function($) {
    const R = {
        courses: "{{ route('fc-reg.admin.activities.ajax.courses') }}",
        otName: "{{ route('fc-reg.admin.activities.ajax.ot-name') }}",
        house: "{{ route('fc-reg.admin.activities.ajax.house') }}",
        departments: "{{ route('fc-reg.admin.activities.ajax.departments') }}",
        activities: "{{ route('fc-reg.admin.activities.ajax.activities') }}",
        store: "{{ route('fc-reg.admin.activities.store') }}",
        csrf: "{{ csrf_token() }}",
    };
    var fcActEditRow = null;
    var otLookupXhr = null;
    var departmentsMap = {}; // id -> name, populated on load

    function asArray(data) {
        if (Array.isArray(data)) return data;
        if (data && Array.isArray(data.data)) return data.data;
        return [];
    }

    function reloadFcActivitiesGrid() {
        var $t = $('#fcActivitiesDataTable');
        if ($t.length && $.fn.dataTable && $.fn.dataTable.isDataTable($t)) {
            $t.DataTable().ajax.reload(null, false);
        }
    }

    /** Read data-* from &lt;option&gt; via .attr() — jQuery .data() is unreliable on options. */
    function selectedOptionAttr($sel, name) {
        var opt = $sel.find('option:selected');
        if (!opt.length) return '';
        return String(opt.attr('data-' + name) || '').trim();
    }

    function selectedFormCourseCode($sel) {
        return selectedOptionAttr($sel, 'course-code');
    }

    function selectedFormCourseMasterPk($sel) {
        var n = parseInt(selectedOptionAttr($sel, 'course-master-pk'), 10);
        return isNaN(n) ? 0 : n;
    }

    function clearOtDetails() {
        $('#selot, #txthouse, #txthousen').val('');
        $('#prewarning, #migratewarning').addClass('d-none');
    }

    function applyOtDetails(d) {
        d = d || {};
        $('#selot').val(d.name || '');
        $('#txthouse').val(d.house || '');
        $('#txthousen').val(d.housen || '');
        $('#prewarning').toggleClass('d-none', !d.warning);
        var needsMigrate = d.found && d.has_credentials === false;
        $('#migratewarning').toggleClass('d-none', !needsMigrate);
    }

    function fetchOtDetails() {
        var otcode = $('#txtotcode').val().trim();
        if (!otcode) {
            clearOtDetails();
            return;
        }
        var course = selectedFormCourseCode($('#selcourse'));
        var courseMasterPk = selectedFormCourseMasterPk($('#selcourse'));
        if (otLookupXhr && otLookupXhr.abort) {
            otLookupXhr.abort();
        }
        otLookupXhr = $.get(R.otName, {
            otcode: otcode,
            course: course,
            course_master_pk: courseMasterPk > 0 ? courseMasterPk : ''
        }).done(function(d) {
            if (d && d.found === false && !d.name) {
                clearOtDetails();
                return;
            }
            applyOtDetails(d);
        }).fail(function(xhr) {
            if (xhr && xhr.statusText === 'abort') return;
            clearOtDetails();
            console.error('OT lookup failed', xhr && xhr.responseText);
        });
    }

    function fillActivitySelect($sel, ccode, defaultFirstLabel, deptId) {
        var params = { ccode: ccode || '' };
        if (deptId) params.dept_id = deptId;
        $.get(R.activities, params, function(data) {
            const rows = asArray(data);
            $sel.empty().append('<option value="">' + defaultFirstLabel + '</option>');
            rows.forEach(function(a){
                let hint = '';
                if (a.entry_policy === 'upsert') hint = ' (upsert)';
                else if (a.entry_policy === 'repeat') hint = ' (repeat)';
                $sel.append(`<option value="${a.menuid}">${a.menun}${hint}</option>`);
            });
            if (rows.length === 0 && defaultFirstLabel.indexOf('All') === -1) {
                $sel.append('<option value="" disabled>No activities in your scope</option>');
            }
            $sel.trigger('change.select2'); // repaint a searchable (Select2) box after the rebuild
        }).fail(function(xhr) {
            $sel.empty()
                .append('<option value="">' + defaultFirstLabel + '</option>')
                .append('<option value="" disabled>Failed to load activities</option>');
            console.error('Activity load failed', xhr && xhr.responseText);
        });
    }

    function appendFormOptions($select, rows, includePlaceholder) {
        if (!$select.length) return;
        if ($select.find('option').length > (includePlaceholder ? 1 : 0)) {
            return;
        }
        rows.forEach(function(c) {
            const label = c.c_name || String(c.form_id || '');
            $('<option>')
                .val(c.form_id)
                .attr('data-course-code', c.c_code || '')
                .attr('data-course-master-pk', c.course_master_pk || '')
                .text(label)
                .appendTo($select);
        });
    }

    function loadForms() {
        const selEntry = $('#selcourse');
        const selGrid = $('#fcGridCourse');
        if (selEntry.find('option').length > 1) {
            fillActivitySelect($('#fcGridActivity'), '', 'All activities');
            return;
        }
        $.get(R.courses, function(data) {
            const rows = asArray(data);
            appendFormOptions(selEntry, rows, true);
            appendFormOptions(selGrid, rows, true);
            fillActivitySelect($('#fcGridActivity'), '', 'All activities');
        }).fail(function() {
            if (selEntry.find('option').length <= 1) {
                alert('Unable to load forms. Please refresh the page.');
            }
        });
    }

    loadForms();

    // Load departments the current user is assigned to
    $.get(R.departments, function(data) {
        var rows = asArray(data);
        var $sel = $('#seldepartment');
        $sel.empty().append('<option value="">Select Department</option>');
        rows.forEach(function(d) {
            departmentsMap[String(d.id)] = d.name;
            $sel.append('<option value="' + d.id + '">' + d.name + '</option>');
        });
        // Auto-select when user only belongs to one department
        if (rows.length === 1) {
            $sel.val(rows[0].id).trigger('change');
        }
    }).fail(function() {
        console.error('Failed to load departments');
    });

    $('#seldepartment').on('change', function() {
        var deptId = $(this).val();
        var ccode = selectedFormCourseCode($('#selcourse'));
        fillActivitySelect($('#selactivity'), ccode, 'Select Activity', deptId);
    });

    $('#selcourse').on('change', function() {
        var deptId = $('#seldepartment').val();
        fillActivitySelect($('#selactivity'), selectedFormCourseCode($(this)), 'Select Activity', deptId);
        if ($('#txtotcode').val().trim()) fetchOtDetails();
    });
    $('#fcGridCourse').on('change', function() {
        fillActivitySelect($('#fcGridActivity'), selectedFormCourseCode($(this)), 'All activities');
    });

    $('#fcGridApply').on('click', function() { reloadFcActivitiesGrid(); });
    $('#fcGridClear').on('click', function() {
        $('#fcGridCourse').val('').trigger('change.select2');
        $('#fcGridOtcode').val('');
        fillActivitySelect($('#fcGridActivity'), '', 'All activities');
        reloadFcActivitiesGrid();
    });

    $('#txtotcode').on('blur', fetchOtDetails);
    $('#txtotcode').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            fetchOtDetails();
        }
    });
    $('#btnSaveActivity').on('click', function() {
        const payload = {
            _token: '{{ csrf_token() }}',
            ccode: selectedFormCourseCode($('#selcourse')),
            course_master_pk: selectedFormCourseMasterPk($('#selcourse')),
            otcode: $('#txtotcode').val().trim(),
            uactivity: $('#selactivity').val(),
            actvalue: $('#txtactvalue').val().trim(),
        };
        if (!payload.ccode || !$('#selcourse').val() || !payload.otcode || !$('#seldepartment').val() || !payload.uactivity || !payload.actvalue) {
            alert('All fields are mandatory.');
            return;
        }
        if (!$('#migratewarning').hasClass('d-none')) {
            alert('This trainee is not migrated to user_credentials yet. Use Admin → Migrate students first.');
            return;
        }
        $.post(R.store, payload, function(resp) {
            if (resp.status === 'ok') {
                $('#txtactvalue').val('');
                return reloadFcActivitiesGrid();
            }
            if (resp.status === 'al') return alert('Already submitted for this OT and activity (unique policy).');
            alert('Unable to save activity. The trainee must be migrated to user_credentials first (Admin → Migrate students).');
        });
    });

    var modalFcActEdit = document.getElementById('modalFcActEdit');
    if (modalFcActEdit) {
        modalFcActEdit.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn || !btn.hasAttribute('data-fc-act-edit')) return;
            fcActEditRow = JSON.parse(btn.getAttribute('data-fc-act-edit'));
            $('#fcActEditErr').addClass('d-none').text('');
            $('#fcActEditCourse').val(fcActEditRow.course || '');
            var otLine = (fcActEditRow.otname || '') + (fcActEditRow.otcode ? ' — ' + fcActEditRow.otcode : '');
            $('#fcActEditOt').val(otLine);
            $('#fcActEditHouse').val(fcActEditRow.house || '');
            $('#fcActEditHousen').val(fcActEditRow.housen || '');
            $('#fcActEditValue').val(fcActEditRow.activityval || '');
            var deptId = fcActEditRow.department_id ? String(fcActEditRow.department_id) : '';
            var deptName = deptId && departmentsMap[deptId] ? departmentsMap[deptId] : (deptId || '');
            $('#fcActEditDept').val(deptName);
            var sel = $('#fcActEditActivity').empty().append('<option value="">Loading…</option>');
            var actParams = { ccode: fcActEditRow.course || '' };
            if (deptId) actParams.dept_id = deptId;
            $.get(R.activities, actParams, function (data) {
                var rows = asArray(data);
                sel.empty().append($('<option>').val('').text('Select Activity'));
                rows.forEach(function (a) {
                    var hint = '';
                    if (a.entry_policy === 'upsert') hint = ' (upsert)';
                    else if (a.entry_policy === 'repeat') hint = ' (repeat)';
                    sel.append($('<option>').val(a.menuid).text((a.menun || '') + hint));
                });
                var mid = fcActEditRow.menuid != null ? String(fcActEditRow.menuid) : '';
                if (mid && !sel.find('option').filter(function () { return $(this).val() === mid; }).length) {
                    sel.append($('<option>').val(mid).text((fcActEditRow.menun || mid) + ' (current)'));
                }
                sel.val(mid);
                if (rows.length === 0 && !mid) {
                    sel.append($('<option>').val('').text('No activities in your scope').prop('disabled', true));
                }
            }).fail(function () {
                sel.empty().append('<option value="">Failed to load</option>');
            });
        });
    }
    $('#fcActEditSave').on('click', function () {
        if (!fcActEditRow || !fcActEditRow.updateUrl) return;
        var uactivity = $('#fcActEditActivity').val();
        var actvalue = $('#fcActEditValue').val().trim();
        if (!uactivity || !actvalue) {
            $('#fcActEditErr').removeClass('d-none').text('Activity and value are required.');
            return;
        }
        $('#fcActEditErr').addClass('d-none').text('');
        $.ajax({
            url: fcActEditRow.updateUrl,
            method: 'POST',
            data: { _token: R.csrf, _method: 'PUT', uactivity: uactivity, actvalue: actvalue },
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        }).done(function (resp) {
            if (resp && resp.status === 'ok') {
                var el = document.getElementById('modalFcActEdit');
                if (el && window.bootstrap && bootstrap.Modal) {
                    var inst = bootstrap.Modal.getInstance(el);
                    if (inst) inst.hide();
                }
                reloadFcActivitiesGrid();
                return;
            }
            $('#fcActEditErr').removeClass('d-none').text('Unable to save changes.');
        }).fail(function (xhr) {
            var msg = 'Unable to save changes.';
            if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
            if (xhr.responseJSON && xhr.responseJSON.errors) {
                var parts = [];
                Object.keys(xhr.responseJSON.errors).forEach(function (k) {
                    (xhr.responseJSON.errors[k] || []).forEach(function (line) { parts.push(line); });
                });
                if (parts.length) msg = parts.join(' ');
            }
            $('#fcActEditErr').removeClass('d-none').text(msg);
        });
    });
});
</script>
@endpush
