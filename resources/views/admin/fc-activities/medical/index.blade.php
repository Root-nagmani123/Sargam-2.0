@extends('admin.layouts.master')
@section('title', 'Activity Medical')

@push('styles')
@include('admin.layouts.partials.select2-assets')
@endpush

@section('setup_content')
<div class="container-fluid px-3">
    <x-breadcrum title="Medical — trainees" :showStatusPill="false"></x-breadcrum>

    <p class="text-muted small mb-3">
        Filter the list below, then use <strong>Print</strong>, <strong>PDF</strong>, or <strong>Excel</strong> to export the <em>same</em> filtered rows. Exports use the LBSNAA report layout.
    </p>

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
        <a href="{{ route('fc-reg.admin.activities.status.index') }}" class="btn programme-dt-btn-columns border-0 text-primary">
            <i class="bi bi-building" aria-hidden="true"></i><span>Department picker</span>
        </a>
        <a href="{{ route('fc-reg.admin.activities.index') }}" class="btn programme-dt-btn-columns border-0 text-primary">
            <i class="bi bi-house" aria-hidden="true"></i><span>Activities home</span>
        </a>
        <a href="{{ route('fc-reg.admin.activities.reports.summary') }}" class="btn programme-dt-btn-columns border-0 text-primary">
            <i class="bi bi-graph-up" aria-hidden="true"></i><span>Reports</span>
        </a>
        <a href="#" class="btn programme-dt-btn-columns border-0 text-primary" id="medicalExportPrint" target="_blank" rel="noopener" title="Print (current filters)">
            <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
        </a>
        <a href="#" class="btn programme-dt-btn-columns border-0 text-primary" id="medicalExportPdf" title="Download PDF (current filters)">
            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span>
        </a>
        <a href="#" class="btn programme-dt-btn-columns border-0 text-primary" id="medicalExportExcel" title="Download Excel (current filters)">
            <i class="bi bi-file-earmark-excel" aria-hidden="true"></i><span>Excel</span>
        </a>
    </div>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        <label class="visually-hidden" for="medicalFilterCourse">Course</label>
                        <select id="medicalFilterCourse" class="form-select" data-searchable="true" data-placeholder="All courses">
                            <option value="">All courses</option>
                            @if($activeCourses->isNotEmpty())
                                <optgroup label="— Active —">
                                    @foreach($activeCourses as $c)
                                        <option value="{{ $c->pk }}">{{ $c->course_name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if($archivedCourses->isNotEmpty())
                                <optgroup label="— Archived —">
                                    @foreach($archivedCourses as $c)
                                        <option value="{{ $c->pk }}">{{ $c->course_name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <label class="visually-hidden" for="medicalFilterService">Service (contains)</label>
                        <input type="text" id="medicalFilterService" class="form-control" placeholder="Service contains" autocomplete="off">
                    </div>
                    <div class="programme-dt-filter-select">
                        <label class="visually-hidden" for="medicalFilterConsultation">Consultation marked</label>
                        <select id="medicalFilterConsultation" class="form-select" data-searchable="true" data-placeholder="Consultation: All">
                            <option value="">Consultation: All</option>
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>
                    <button type="button" id="medicalApplyFilters" class="btn btn-primary rounded-1">Apply Filters</button>
                    <button type="button" id="medicalResetFilters" class="btn programme-dt-btn-reset">Reset Filters</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <div class="programme-dt-search" data-dt-search-for="fcMedicalOtTable"></div>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="fcMedicalOtTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table" data-export-title="FC Medical trainees">
                        <thead>
                            <tr>
                                <th>OT name</th>
                                <th>OT code</th>
                                <th>Course</th>
                                <th>Service</th>
                                <th>Pre-history</th>
                                <th>Consultation</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="fcMedicalOtTable"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalMedicalPreHistory" tabindex="-1" aria-labelledby="modalMedicalPreHistoryLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="modalMedicalPreHistoryLabel">Pre-medical history</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-2" id="modalMedicalPreHistoryBody">
                <div class="text-muted small">Loading…</div>
            </div>
        </div>
    </div>
</div>
@endsection

@include('admin.fc-activities.partials.datatable-tools')

@push('scripts')
<script>
$(function () {
    var exportPrintBase = @json(route('fc-reg.admin.activities.medical.export.print'));
    var exportPdfBase = @json(route('fc-reg.admin.activities.medical.export.pdf'));
    var exportExcelBase = @json(route('fc-reg.admin.activities.medical.export.excel'));

    function medicalExportQueryString() {
        var p = new URLSearchParams();
        var c = $('#medicalFilterCourse').val();
        var s = $('#medicalFilterService').val();
        if (s) {
            s = String(s).trim();
        }
        var cons = $('#medicalFilterConsultation').val();
        if (c) {
            p.set('course_filter', c);
        }
        if (s) {
            p.set('service_filter', s);
        }
        if (cons !== '' && cons !== undefined && cons !== null) {
            p.set('consultation_filter', cons);
        }
        return p.toString();
    }

    function refreshMedicalExportLinks() {
        var q = medicalExportQueryString();
        var suffix = q ? ('?' + q) : '';
        $('#medicalExportPrint').attr('href', exportPrintBase + suffix);
        $('#medicalExportPdf').attr('href', exportPdfBase + suffix);
        $('#medicalExportExcel').attr('href', exportExcelBase + suffix);
    }

    refreshMedicalExportLinks();
    $('#medicalFilterCourse, #medicalFilterConsultation').on('change', refreshMedicalExportLinks);
    $('#medicalFilterService').on('input', refreshMedicalExportLinks);

    var $t = $('#fcMedicalOtTable');
    if (!$t.length || !$.fn.DataTable) {
        return;
    }

    // The controller sends two Bootstrap buttons; restyle them as the shared
    // icon-over-caption row actions, keeping every class and data-* attribute.
    function medicalActionsHtml(html) {
        var $w = $('<div>').html(html || '');
        var $pre = $w.find('.js-medical-prehistory');
        var $rep = $w.find('a');
        $pre.attr({ 'class': 'ds-act ds-act--view js-medical-prehistory', 'aria-label': 'Pre-medical history' })
            .html('<span class="ds-act__icon"><i class="bi bi-clipboard2-pulse" aria-hidden="true"></i></span><span class="ds-act__label">History</span>');
        $rep.attr({ 'class': 'ds-act ds-act--view', 'aria-label': 'Full report' })
            .html('<span class="ds-act__icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><span class="ds-act__label">Report</span>');
        return '<div class="ds-act-group" role="group" aria-label="Row actions">' + ($pre.prop('outerHTML') || '') + ($rep.prop('outerHTML') || '') + '</div>';
    }

    var dt = $t.DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: @json(route('fc-reg.admin.activities.medical.data')),
            type: 'GET',
            data: function (d) {
                d.course_filter = $('#medicalFilterCourse').val() || '';
                d.service_filter = ($('#medicalFilterService').val() || '').trim();
                d.consultation_filter = $('#medicalFilterConsultation').val() || '';
            }
        },
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
        order: [[0, 'asc']],
        autoWidth: false,
        responsive: false, // .table-responsive scrolls instead; Responsive would fold the Action column away
        columnDefs: [
            { targets: -1, className: 'text-nowrap text-end' },
            { targets: -2, className: 'text-nowrap', orderable: true, searchable: false }
        ],
        columns: [
            { data: 'otname', name: 'otname' },
            { data: 'otcode', name: 'otcode' },
            { data: 'course_display_name', name: 'course_display_name', searchable: false, orderable: false },
            { data: 'service', name: 'service' },
            { data: 'pre_history_badge', name: 'pre_history_exists', orderable: true, searchable: false, render: function (d, type) {
                if (type !== 'display') return d;
                var yes = String(d || '').indexOf('>Yes<') !== -1;
                return '<span class="ds-status' + (yes ? ' ds-status--success' : '') + '">' + (yes ? 'Yes' : 'No') + '</span>';
            } },
            { data: 'consultation', name: 'consultation_required', orderable: true, searchable: false },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, render: function (d, type) {
                return type === 'display' ? medicalActionsHtml(d) : d;
            } }
        ]
    });

    $('#medicalApplyFilters').on('click', function () {
        refreshMedicalExportLinks();
        dt.ajax.reload(null, false);
    });

    $('#medicalResetFilters').on('click', function () {
        $('#medicalFilterCourse, #medicalFilterConsultation').val('').trigger('change.select2');
        $('#medicalFilterService').val('');
        refreshMedicalExportLinks();
        dt.ajax.reload();
    });

    var modalEl = document.getElementById('modalMedicalPreHistory');
    var modalBody = document.getElementById('modalMedicalPreHistoryBody');
    var modalTitle = document.getElementById('modalMedicalPreHistoryLabel');

    $(document).on('change', '.js-medical-consultation', function () {
        var $cb = $(this);
        var id = $cb.data('id');
        var url = $cb.data('url');
        var checked = $cb.prop('checked');
        var token = $('meta[name="csrf-token"]').attr('content');
        if (!id || !url || !token) return;
        $.ajax({
            url: url,
            method: 'POST',
            data: {
                _token: token,
                fc_ot_detail_id: id,
                consultation_required: checked ? 1 : 0
            },
            error: function () {
                $cb.prop('checked', !checked);
                alert('Could not update consultation flag.');
            }
        });
    });

    $(document).on('click', '.js-medical-prehistory', function () {
        var url = $(this).data('url');
        var otname = $(this).data('otname') || '';
        var otcode = $(this).data('otcode') || '';
        if (!url || !modalEl || !modalBody) return;

        modalTitle.textContent = 'Pre-medical — ' + otname + ' (' + otcode + ')';
        modalBody.innerHTML = '<div class="text-muted small py-3">Loading…</div>';

        if (window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        $.getJSON(url)
            .done(function (res) {
                modalBody.innerHTML = res.html || '<p class="text-muted mb-0">No content.</p>';
                if (res.course) {
                    modalTitle.textContent = 'Pre-medical — ' + (res.otname || otname) + ' (' + (res.otcode || otcode) + ') — ' + res.course;
                }
            })
            .fail(function () {
                modalBody.innerHTML = '<div class="alert alert-danger mb-0 small">Could not load pre-medical history.</div>';
            });
    });
});
</script>
@endpush
