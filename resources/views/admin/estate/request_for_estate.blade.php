@extends('admin.layouts.master')

@section('title', 'Request For Estate')

@php
    $estateSelfHomeTab = request('scope') === 'self'
        && (isEstateAuthority());
    $requestForEstateEmployeesListUrl = route('admin.estate.request-for-estate.employees');
    if (request('scope') === 'self') {
        $requestForEstateEmployeesListUrl .= (str_contains($requestForEstateEmployeesListUrl, '?') ? '&' : '?') . 'scope=self';
    }
@endphp
@section($estateSelfHomeTab ? 'content' : 'setup_content')
<div class="container-fluid rfe-page">
    <x-breadcrum title="Request For Estate" :showBack="false">
        <button type="button"
            class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 py-2 rounded-1 fw-semibold text-nowrap shadow-sm"
            id="btn-open-add-request-estate" title="Add Estate Request">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Estate Request</span>
        </button>
    </x-breadcrum>

    <x-session_message />

    <x-estate-workflow-stepper current="request-for-estate" />

    {{-- Exports sit above the card (docs/new-design-index-page.md §1). Both honour
         the applied Request Status filter, the search box and the Columns choice. --}}
    @include('admin.estate.partials.export_actions', ['prefix' => 'rfe'])

    <div class="card overflow-hidden rounded-1">
        <div class="card-body p-3 p-md-4">
            <div id="request-for-estate-card-body">
            @php
                $showUserActionHelp = request('scope') === 'self' || ! (
                    hasRole('Estate Admin') ||
                    hasRole('Super Admin') ||
                    hasRole('Super Admin')
                );
            @endphp

            @if($showUserActionHelp)
            <div class="alert alert-light border request-action-help shadow-sm mb-3" role="note">
                <div class="fw-semibold text-dark mb-1">Action buttons</div>
                <div class="small text-body-secondary d-flex flex-wrap gap-3">
                    <span><i class="material-icons material-symbols-rounded align-middle text-primary">visibility</i> View request details</span>
                    <span><i class="material-icons material-symbols-rounded align-middle text-success">add_home</i> Add possession</span>
                    <span><i class="material-icons material-symbols-rounded align-middle text-success">check_circle</i> Possession already done</span>
                    <span><i class="material-icons material-symbols-rounded align-middle text-warning">logout</i> Return house</span>
                    <span><i class="material-icons material-symbols-rounded align-middle text-info">swap_horiz</i> Raise change request</span>
                </div>
            </div>
            @endif

            <div class="row align-items-end mb-3">
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="estateStatusFilter" class="form-label fw-semibold small mb-1">Status</label>
                    <select id="estateStatusFilter" class="form-select form-select-sm">
                        {{-- ?status_filter= (a dashboard card) preselects; the DataTable sends this value. --}}
                        @php $estateStatusFromUrl = is_string(request()->query('status_filter')) ? request()->query('status_filter') : ''; @endphp
                        <option value="">All</option>
                        <option value="0" @selected($estateStatusFromUrl === '0')>Pending</option>
                        <option value="1" @selected($estateStatusFromUrl === '1')>Allotted</option>
                        <option value="3" @selected($estateStatusFromUrl === '3')>Returned</option>
                    </select>
                </div>
                <div class="col-auto mt-2 mt-md-0">
                    <button type="button" id="estateStatusClear" class="btn btn-outline-secondary btn-sm">
                        Clear
                    </button>
                </div>

                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        {!! $dataTable->table(['aria-describedby' => 'request-for-estate-caption']) !!}
                    </div>
                    {{-- Left empty on purpose: datatable-global-ui.js fills this with the
                         pagination and the "Showing [10] of N items" count. --}}
                    <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                        data-dt-footer-for="requestForEstateTable"></div>
                </div>

                <div id="request-for-estate-caption" class="visually-hidden">Request For Estate list</div>
            </div>
        </div>
    </div>
</div>

<!-- Column Visibility Modal -->
<div class="modal fade" id="rfeColumnVisibilityModal" tabindex="-1" aria-labelledby="rfeColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="rfeColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="rfeColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-1 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Add / Edit Request For Estate modal -->
<div class="modal fade ds-modal" id="addEditRequestEstateModal" tabindex="-1" aria-labelledby="addEditRequestEstateModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="formAddEditRequestEstate" method="POST" action="{{ route('admin.estate.request-for-estate.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="addEditRequestEstateModalLabel">Add Estate Request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="addEditRequestEstateFormErrors" class="alert alert-danger d-none" role="alert"><span id="addEditRequestEstateFormErrorsText"></span></div>

                    <input type="hidden" name="id" id="request_estate_id" value="">
                    <input type="hidden" name="employee_pk" id="request_employee_pk" value="">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="modal_req_id" class="form-label">Request ID <span class="ds-req">*</span></label>
                            <input type="text" class="form-control" id="modal_req_id" name="req_id" maxlength="50" readonly>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_req_date" class="form-label">Request Date <span class="ds-req">*</span></label>
                            <input type="date" class="form-control" id="modal_req_date" name="req_date" required readonly>
                            <div class="text-danger small field-error" data-field="req_date" role="alert"></div>
                        </div>
                        <div class="col-md-6 d-none" id="modal_status_wrap">
                            <label for="modal_status" class="form-label">Status <span class="ds-req">*</span></label>
                            <select class="form-select" id="modal_status" name="status">
                                <option value="0">Pending</option>
                                <option value="1">Allotted</option>
                                <option value="2">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_employee_pk" class="form-label">Employee Name <span class="ds-req">*</span></label>
                            <select class="form-select" id="modal_employee_pk">
                                <option value="">Select Employee</option>
                            </select>
                            <input type="hidden" id="modal_emp_name" name="emp_name" value="">
                            <div class="text-danger small field-error mt-1" data-field="emp_name" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_employee_id" class="form-label">Employee ID <span class="ds-req">*</span></label>
                            <input type="text" class="form-control" id="modal_employee_id" name="employee_id" placeholder="Employee ID" required maxlength="50" readonly>
                            <div class="text-danger small field-error" data-field="employee_id" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_emp_designation" class="form-label">Designation <span class="ds-req">*</span></label>
                            <input type="text" class="form-control" id="modal_emp_designation" name="emp_designation" placeholder="Designation" required maxlength="50" readonly>
                            <div class="text-danger small field-error" data-field="emp_designation" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_pay_scale" class="form-label">Pay Scale <span class="ds-req">*</span></label>
                            <input type="text" class="form-control" id="modal_pay_scale" name="pay_scale" placeholder="Pay Scale" required maxlength="50" readonly>
                            <div class="text-danger small field-error" data-field="pay_scale" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_doj_pay_scale" class="form-label">DOJ (Pay Scale) <span class="ds-req">*</span></label>
                            <input type="date" class="form-control" id="modal_doj_pay_scale" name="doj_pay_scale" required readonly>
                            <div class="text-danger small field-error" data-field="doj_pay_scale" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_doj_academic" class="form-label">DOJ (Academy) <span class="ds-req">*</span></label>
                            <input type="date" class="form-control" id="modal_doj_academic" name="doj_academic" required readonly>
                            <div class="text-danger small field-error" data-field="doj_academic" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_doj_service" class="form-label">DOJ (Service) <span class="ds-req">*</span></label>
                            <input type="date" class="form-control" id="modal_doj_service" name="doj_service" required readonly>
                            <div class="text-danger small field-error" data-field="doj_service" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="modal_eligibility_type_pk" class="form-label">Eligibility Type <span class="ds-req">*</span></label>
                            <select class="form-select" id="modal_eligibility_type_pk" name="eligibility_type_pk" required>
                                <option value="">Select Type</option>
                                @foreach($eligibilityTypes ?? [] as $pk => $name)
                                    <option value="{{ (string) $pk }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" id="modal_eligibility_type_pk_hidden" value="">
                            <div class="text-danger small field-error" data-field="eligibility_type_pk" role="alert"></div>
                        </div>
                        <div class="col-12">
                            <label for="modal_remarks" class="form-label">Remarks</label>
                            <textarea class="form-control" id="modal_remarks" name="remarks" rows="3" maxlength="500" placeholder="Enter remarks, if any (optional)"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn ds-btn-submit" id="btnSubmitRequestEstate">Add Estate Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('admin.estate._raise_change_request_modal')

<!-- Delete confirmation modal -->
<div class="modal fade ds-modal ds-modal-confirm" id="deleteRequestEstateModal" tabindex="-1" aria-labelledby="deleteRequestEstateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body">
                <div class="ds-confirm-icon" aria-hidden="true">!</div>
                <h5 class="ds-confirm-title" id="deleteRequestEstateModalLabel">Confirm Delete?</h5>
                <p class="ds-confirm-text">Are you sure you want to delete this Estate Request? This action can't be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn ds-btn-danger" id="confirmDeleteRequestEstateBtn">Yes, Delete</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet" href="{{ asset('css/estate-request-admin.css') }}?v={{ @filemtime(public_path('css/estate-request-admin.css')) ?: time() }}">
<style>
    .select2-container--open { z-index: 1060; } /* sirf khula dropdown modal ke upar; closed widget normal flow me (modal ke peeche) */
    .select2-container--default .select2-selection--single { min-height: calc(1.5em + 0.75rem + 2px); display: flex; align-items: center; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 1.5; padding-left: 0.25rem; }
</style>
@endpush

@push('scripts')
    <script>
        window.requestEstateSelfEmployeePk = @json($selfEmployeePk ?? null);
        window.requestEstateCanChooseEligibilityOnAdd = @json(isEstateAuthority());
        window.requestEstateLockEligibilityOnSelfScopeAdd = @json(request('scope') === 'self');
    </script>
    {!! $dataTable->scripts() !!}
    {{-- Select2 JS globally footer (admin.layouts.footer) se load hoti hai; yahan include ki zaroorat nahi. --}}
    <script>
    $(function() {
        var deleteRequestEstateUrl = '';
        var $requestForEstateTable = $('#requestForEstateTable');

        var tsModalEmployee = null, tsModalStatus = null, tsModalEligibility = null;
        // NOTE: ye module pehle TomSelect use karta tha; ab Select2 (baaki app ke saath consistent).
        // ts* variables sirf state tracking ke liye hain (instance $(el).data('select2') se milta hai).
        // The page-level Request Status filter deliberately stays a NATIVE <select>:
        // .programme-dt-filter-select styles it directly (docs/new-design-index-page.md).
        function isSelect2(el) { return !!(el && $(el).data('select2')); }
        function getSelectVal(el) { var v = el ? $(el).val() : ''; return (v === null || v === undefined) ? '' : v; }
        function initTs(el, opts) {
            if (!el || typeof $.fn.select2 === 'undefined') return null;
            if (isSelect2(el)) { try { $(el).select2('destroy'); } catch (e) {} }
            opts = opts || {};
            var cfg = { placeholder: opts.placeholder || '', allowClear: false, width: '100%' };
            // Modal ke andar hai to dropdownParent modal set karo (page-level filter ke liye omit).
            var $modal = $(el).closest('.modal');
            if ($modal.length) cfg.dropdownParent = $modal;
            $(el).select2(cfg);
            return el;
        }

        if ($requestForEstateTable.length && $.fn.DataTable && $requestForEstateTable.DataTable) {
            $requestForEstateTable.on('preXhr.dt', function(e, settings, data) {
                var el = document.getElementById('estateStatusFilter');
                var val = el ? getSelectVal(el) : '';
                data.status_filter = (val !== undefined && val !== null) ? val : '';
            });
            $(document).on('change', '#estateStatusFilter', function() {
                if ($requestForEstateTable.DataTable) $requestForEstateTable.DataTable().ajax.reload(null, false);
            });
            $('#estateStatusClear').on('click', function() {
                $('#estateStatusFilter').val('');
                if (!$.fn.DataTable.isDataTable($requestForEstateTable)) return;
                // "Remove Filter" clears the search box too — it resets the whole toolbar.
                $requestForEstateTable.DataTable().search('').ajax.reload(null, false);
            });
        }

        /* ---------- Column visibility (persisted per browser, per user) ---------- */
        // Header index -> export column key. POSITIONAL: adding a table column means
        // adding an entry here too. '' = a column that is never exported (Action).
        var RFE_EXPORT_COLUMN_KEYS = ['sno', 'req_id', 'req_date', 'name_id', 'status', 'change_req_status', ''];
        var rfeColStorageKey = 'sargam.requestForEstate.hiddenCols.{{ auth()->id() ?? 'guest' }}';

        function rfeGetHiddenCols() {
            try {
                var raw = localStorage.getItem(rfeColStorageKey);
                var arr = raw ? JSON.parse(raw) : [];
                return Array.isArray(arr) ? arr : [];
            } catch (e) {
                return []; // private mode / storage disabled / corrupt value
            }
        }

        function rfePersistHiddenCols(arr) {
            try { localStorage.setItem(rfeColStorageKey, JSON.stringify(arr)); } catch (e) {}
        }

        // Export keys for the columns still on screen — sent as ?cols= so Download
        // and Print carry exactly the columns the table is showing.
        function rfeVisibleExportCols() {
            var hidden = rfeGetHiddenCols();
            return RFE_EXPORT_COLUMN_KEYS.filter(function(key, idx) {
                return key !== '' && hidden.indexOf(idx) === -1;
            });
        }

        function setupRfeColumns(dt) {
            if (!dt) return;
            var hidden = rfeGetHiddenCols();

            dt.columns().every(function() {
                var idx = this.index();
                this.visible(hidden.indexOf(idx) === -1, false);
            });
            dt.columns.adjust();

            var $grid = $('#rfeColumnToggleGrid');
            if (!$grid.length) return;
            $grid.empty();

            dt.columns().every(function() {
                var idx = this.index();
                var title = $(this.header()).text().replace(/\s+/g, ' ').trim();
                if (!title) return;

                var inputId = 'rfecolvis_' + idx;
                var $cell = $('<div class="col-12 col-sm-6"></div>');
                var $label = $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-1 px-3 py-2 mb-0 w-100"></label>')
                    .attr('for', inputId);
                var $cb = $('<input type="checkbox" class="form-check-input m-0">')
                    .attr('id', inputId)
                    .prop('checked', hidden.indexOf(idx) === -1);

                $cb.on('change', function() {
                    var h = rfeGetHiddenCols();
                    var pos = h.indexOf(idx);
                    if (this.checked) {
                        if (pos !== -1) h.splice(pos, 1);
                    } else {
                        if (pos === -1) h.push(idx);
                    }
                    rfePersistHiddenCols(h);
                    dt.column(idx).visible(this.checked, false);
                    dt.columns.adjust();
                });

                $label.append($cb).append($('<span></span>').text(title));
                $cell.append($label);
                $grid.append($cell);
            });
        }

        $requestForEstateTable.on('init.dt', function() {
            setupRfeColumns($(this).DataTable());
        });
        // Yajra may have finished initialising before this handler was bound.
        if ($.fn.DataTable && $.fn.DataTable.isDataTable($requestForEstateTable)) {
            setupRfeColumns($requestForEstateTable.DataTable());
        }

        /* ---------- Download / Print (server-side, honour the applied filters) ---------- */
        function rfeExportParams() {
            var params = {};
            var status = $('#estateStatusFilter').val();
            if (status !== '' && status !== null && status !== undefined) {
                params.status_filter = status;
            }
            if ($.fn.DataTable && $.fn.DataTable.isDataTable($requestForEstateTable)) {
                var searchValue = $requestForEstateTable.DataTable().search();
                if (searchValue) params.search = searchValue;
                // The grid's sort, read back by the export as the grid's own column index.
                params.order = $requestForEstateTable.DataTable().order().map(function (o) { return { column: o[0], dir: o[1] }; });
            }
            // ?scope=self must ride along or the export would widen the row scope.
            var scope = new URLSearchParams(window.location.search).get('scope');
            if (scope) params.scope = scope;
            params.cols = rfeVisibleExportCols().join(',');
            return params;
        }

        // Download menu (CSV · Excel · PDF) — partials/export_actions; every format runs the
        // same server payload, so it carries the filters, search and Columns choice.
        $(document).on('click', '[data-export-for="rfe"]', function() {
            var params = rfeExportParams();
            params.format = $(this).data('format');
            window.location.href = '{{ route('admin.estate.request-for-estate.export') }}?' + $.param(params);
        });

        $('#rfePrintBtn').on('click', function() {
            window.open('{{ route('admin.estate.request-for-estate.print') }}?' + $.param(rfeExportParams()), '_blank');
        });
        var addEditModalEl = document.getElementById('addEditRequestEstateModal');
        var addEditModal = addEditModalEl ? new bootstrap.Modal(addEditModalEl) : null;
        var deleteModalEl = document.getElementById('deleteRequestEstateModal');
        var deleteModal = deleteModalEl ? new bootstrap.Modal(deleteModalEl) : null;

        if (typeof $.fn.select2 !== 'undefined') {
            var statusEl = document.getElementById('modal_status');
            var eligEl = document.getElementById('modal_eligibility_type_pk');
            if (statusEl) tsModalStatus = initTs(statusEl, { placeholder: 'Pending' });
            if (eligEl) tsModalEligibility = initTs(eligEl, { placeholder: 'Select Type' });
        }

        /* ---------- Toast-style inline notice inside the card ---------- */
        function rfeNotify(type, message) {
            var $host = $('#request-for-estate-card-body');
            var cls = type === 'success' ? 'alert-success' : 'alert-danger';
            var icon = type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill';
            $host.find('.' + cls).remove();
            $host.prepend('<div class="alert ' + cls + ' alert-dismissible fade show d-flex align-items-center rounded-1 shadow-sm" role="alert">' +
                '<i class="bi ' + icon + ' me-2"></i><span class="flex-grow-1">' + message + '</span>' +
                '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');
            if (type === 'success') {
                setTimeout(function() { $host.find('.alert-success').fadeOut(); }, 4000);
            }
        }

        /* ---------- Change Request modal ----------
           Markup + open/submit wiring live in _raise_change_request_modal; this
           page only decides what to refresh once a request is raised. */
        document.addEventListener('rfe:change-request-created', function(e) {
            if ($.fn.DataTable.isDataTable($requestForEstateTable)) {
                $requestForEstateTable.DataTable().ajax.reload(null, false);
            }
            rfeNotify('success', e.detail.message);
        });
        document.addEventListener('rfe:change-request-error', function(e) {
            rfeNotify('error', e.detail.message);
        });

        function loadRequestEstateEmployees(includePk, thenSelectPk, onDone) {
            var url = @json($requestForEstateEmployeesListUrl);
            if (includePk) {
                url += (url.indexOf('?') >= 0 ? '&' : '?') + 'include_pk=' + encodeURIComponent(includePk);
            }
            var selEl = document.getElementById('modal_employee_pk');
            var $sel = $('#modal_employee_pk');
            if (selEl && isSelect2(selEl)) { try { $(selEl).select2('destroy'); } catch (e) {} tsModalEmployee = null; }
            $sel.find('option[value!=""]').remove();
            $.get(url, function(list) {
                if (Array.isArray(list)) {
                    list.forEach(function(o) {
                        $sel.append($('<option></option>').attr('value', o.pk).text(o.label || (o.emp_name + ' (' + o.employee_id + ')')));
                    });
                }
                if (typeof $.fn.select2 !== 'undefined' && selEl) {
                    tsModalEmployee = initTs(selEl, { placeholder: 'Select Employee' });
                    // Silent set: cascade/derived-fields change handler yahan fire na ho (caller onDone me manage karta hai).
                    if (thenSelectPk) $sel.val(String(thenSelectPk)).trigger('change.select2');
                } else if (thenSelectPk) {
                    $sel.val(thenSelectPk);
                }
                if (typeof onDone === 'function') onDone();
            });
        }

        var eligibilityLocked = false;
        function setEligibilityLock(locked) {
            eligibilityLocked = !!locked;
            var $sel = $('#modal_eligibility_type_pk');
            var $hidden = $('#modal_eligibility_type_pk_hidden');
            if (eligibilityLocked) {
                $sel.prop('disabled', true).removeAttr('name');
                $hidden.attr('name', 'eligibility_type_pk');
            } else {
                $sel.prop('disabled', false).attr('name', 'eligibility_type_pk');
                $hidden.removeAttr('name');
            }
            // disabled prop upar $sel.prop('disabled', ...) se set ho chuka; Select2 widget ko refresh karo.
            var eligNative = document.getElementById('modal_eligibility_type_pk');
            if (eligNative && isSelect2(eligNative)) {
                try { $(eligNative).trigger('change.select2'); } catch (e) {}
            }
        }

        function ensureEligibilityOptionAndSetVal(pk, label, force) {
            if (eligibilityLocked && !force) return;
            var selEl = document.getElementById('modal_eligibility_type_pk');
            var $sel = $('#modal_eligibility_type_pk');
            var $hidden = $('#modal_eligibility_type_pk_hidden');
            var val = (pk !== undefined && pk !== null && pk !== '') ? String(pk) : '';
            if (!val) {
                // Silent clear (Select2 laga ho to change.select2, warna plain change).
                if (selEl && isSelect2(selEl)) $sel.val('').trigger('change.select2'); else $sel.val('').trigger('change');
                $hidden.val('');
                return;
            }
            if ($sel.find('option[value="' + val + '"]').length === 0) {
                $sel.append(new Option(label || ('Type ' + val), val, false, false));
                // Select2 native <option> ko live padhta hai; naya option reflect karne ke liye widget refresh.
                if (selEl && isSelect2(selEl)) $sel.trigger('change.select2');
            }
            // Silent set: eligibility change se koi cascade fire nahi hota, sirf widget sync.
            if (selEl && isSelect2(selEl)) $sel.val(val).trigger('change.select2'); else $sel.val(val).trigger('change');
            $hidden.val(val);
        }

        function fillFromEmployeeDetails(data) {
            $('#modal_emp_name').val(data.emp_name || '');
            $('#modal_employee_id').val(data.employee_id || '');
            $('#modal_emp_designation').val(data.emp_designation || '');
            $('#modal_pay_scale').val(data.pay_scale || '');
            $('#modal_doj_pay_scale').val(data.doj_pay_scale || '');
            $('#modal_doj_academic').val(data.doj_academic || '');
            $('#modal_doj_service').val(data.doj_service || '');
            ensureEligibilityOptionAndSetVal(data.eligibility_type_pk, data.eligibility_type_name, eligibilityLocked);
        }

        function clearEmployeeDerivedFields() {
            fillFromEmployeeDetails({});
        }

        $('#btn-open-add-request-estate').on('click', function() {
            $('#addEditRequestEstateModalLabel').text('Add Estate Request');
            $('#btnSubmitRequestEstate').text('Add Estate Request');
            $('#request_estate_id').val('');
            $('#request_employee_pk').val('0');
            $('#formAddEditRequestEstate')[0].reset();
            $('#request_estate_id').val('');
            $('#modal_employee_pk').val('');
            $('#modal_req_id').val('');
            $('#modal_req_date').val(new Date().toISOString().slice(0, 10));
            $('#modal_status_wrap').addClass('d-none');
            $('#modal_status').removeAttr('required');
            setEligibilityLock(!window.requestEstateCanChooseEligibilityOnAdd || window.requestEstateLockEligibilityOnSelfScopeAdd);
            $('#modal_eligibility_self_scope_hint').removeClass('d-none');
            clearEmployeeDerivedFields();
            $('#addEditRequestEstateFormErrors').addClass('d-none').find('#addEditRequestEstateFormErrorsText').empty();
            $('#formAddEditRequestEstate').find('.field-error').empty().end().find('.is-invalid').removeClass('is-invalid');
            var selfPk = (typeof window.requestEstateSelfEmployeePk !== 'undefined' && window.requestEstateSelfEmployeePk)
                ? String(window.requestEstateSelfEmployeePk)
                : null;
            loadRequestEstateEmployees(null, selfPk, function() {
                if (selfPk) {
                    // Ensure change handler runs so derived fields (designation, pay scale, DOJ, eligibility type) are filled.
                    $('#modal_employee_pk').trigger('change');
                }
            });
            $.get('{{ route("admin.estate.request-for-estate.next-req-id") }}', function(res) {
                if (res.next_req_id) $('#modal_req_id').val(res.next_req_id);
                if (addEditModal) addEditModal.show();
            });
        });

        $(document).on('click', '.btn-edit-request-estate', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var rowPk = $btn.data('id');
            var employeePk = $btn.data('employee_pk') || 0;
            $('#addEditRequestEstateModalLabel').text('Edit Estate Request');
            $('#btnSubmitRequestEstate').text('Update Estate Request');
            $('#request_estate_id').val(rowPk || '');
            $('#request_employee_pk').val(employeePk);
            $('#modal_req_id').val($btn.data('req_id') || '');
            $('#modal_req_date').val($btn.data('req_date') || '');
            $('#modal_emp_name').val($btn.data('emp_name') || '');
            $('#modal_employee_id').val($btn.data('employee_id') || '');
            $('#modal_emp_designation').val($btn.data('emp_designation') || '');
            $('#modal_pay_scale').val($btn.data('pay_scale') || '');
            $('#modal_doj_pay_scale').val($btn.data('doj_pay_scale') || '');
            $('#modal_doj_academic').val($btn.data('doj_academic') || '');
            $('#modal_doj_service').val($btn.data('doj_service') || '');
            var eligPk = $btn.data('eligibility_type_pk');
            var eligLabel = $btn.data('eligibility_type_label');
            // Match add modal: editable only for Estate/Admin/Super Admin and not on ?scope=self.
            setEligibilityLock(!window.requestEstateCanChooseEligibilityOnAdd || window.requestEstateLockEligibilityOnSelfScopeAdd);
            $('#modal_eligibility_self_scope_hint').addClass('d-none');
            ensureEligibilityOptionAndSetVal(eligPk, eligLabel, true);
            var statusVal = $btn.data('status') !== undefined ? String($btn.data('status')) : '0';
            $('#modal_status').val(statusVal);
            // Silent: native val upar set kar di, ab Select2 widget ko sync karo.
            if ($('#modal_status').data('select2')) $('#modal_status').trigger('change.select2');
            $('#modal_remarks').val($btn.data('remarks') || '');
            $('#addEditRequestEstateFormErrors').addClass('d-none').find('#addEditRequestEstateFormErrorsText').empty();
            $('#formAddEditRequestEstate').find('.field-error').empty().end().find('.is-invalid').removeClass('is-invalid');
            loadRequestEstateEmployees(rowPk, employeePk, function() {
                if (addEditModal) addEditModal.show();
            });
        });

        $(document).on('change', '#modal_employee_pk', function() {
            var pk = getSelectVal(this);
            var $ro = $('#modal_employee_id, #modal_emp_designation, #modal_pay_scale, #modal_doj_pay_scale, #modal_doj_academic, #modal_doj_service');
            if (!pk) {
                clearEmployeeDerivedFields();
                $ro.prop('readonly', true);
                return;
            }
            $ro.prop('readonly', true);
            $.get('{{ route("admin.estate.request-for-estate.employee-details", ["pk" => "__PK__"]) }}'.replace('__PK__', pk), function(data) {
                fillFromEmployeeDetails(data);
            }).fail(function() {
                clearEmployeeDerivedFields();
            });
        });

        $('#formAddEditRequestEstate').on('submit', function(e) {
            e.preventDefault();
            var selVal = getSelectVal(document.getElementById('modal_employee_pk'));
            $('#request_employee_pk').val(selVal || '0');
            var eligVal = getSelectVal(document.getElementById('modal_eligibility_type_pk'));
            if (!eligibilityLocked) {
                $('#modal_eligibility_type_pk_hidden').val(eligVal || '');
            } else {
                $('#modal_eligibility_type_pk_hidden').val(eligVal || $('#modal_eligibility_type_pk_hidden').val() || '');
            }
            var $form = $(this);
            var $errors = $('#addEditRequestEstateFormErrors');
            var $btn = $('#btnSubmitRequestEstate');
            $errors.addClass('d-none').find('#addEditRequestEstateFormErrorsText').empty();
            $form.find('.field-error').empty();
            $form.find('.is-invalid').removeClass('is-invalid');
            $btn.prop('disabled', true);
            $.ajax({
                url: $form.attr('action'),
                type: 'POST',
                data: $form.serialize(),
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                success: function(res) {
                    if (addEditModal) addEditModal.hide();
                    if (res.success && res.message) {
                        var isNew = !$('#request_estate_id').val();
                        $('#requestForEstateTable').DataTable().ajax.reload(null, isNew);
                        rfeNotify('success', res.message);
                    }
                },
                error: function(xhr) {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                        var errs = xhr.responseJSON.errors;
                        var globalMsg = xhr.responseJSON.message || '';
                        $.each(errs, function(key, msgs) {
                            var msg = Array.isArray(msgs) ? msgs[0] : msgs;
                            var $err = $form.find('.field-error[data-field="' + key + '"]');
                            if ($err.length) $err.text(msg);
                            if (key === 'emp_name') {
                                $('#modal_employee_pk').addClass('is-invalid');
                            } else if (key === 'eligibility_type_pk') {
                                $('#modal_eligibility_type_pk').addClass('is-invalid');
                            } else if (key === 'employee_pk') {
                                // Business rule errors like "already have an active request" surface as employee_pk.
                                // Show them in the top alert so user can see clearly.
                                $errors.removeClass('d-none').find('#addEditRequestEstateFormErrorsText').text(msg || globalMsg);
                            } else {
                                $form.find('[name="' + key + '"]').addClass('is-invalid');
                            }
                        });
                        var $firstErr = $form.find('.field-error:not(:empty)').first();
                        if ($firstErr.length) {
                            $firstErr[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        } else if (!$errors.hasClass('d-none')) {
                            $errors[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        }
                    } else {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Something went wrong. Please try again.';
                        $errors.removeClass('d-none').find('#addEditRequestEstateFormErrorsText').text(msg);
                    }
                },
                complete: function() { $btn.prop('disabled', false); }
            });
        });

        $(document).on('click', '.btn-delete-request-estate', function(e) {
            e.preventDefault();
            deleteRequestEstateUrl = $(this).data('url');
            if (deleteModal) deleteModal.show();
        });

        $('#confirmDeleteRequestEstateBtn').on('click', function() {
            if (!deleteRequestEstateUrl) return;
            $.ajax({
                url: deleteRequestEstateUrl,
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (deleteModal) deleteModal.hide();
                    if (res.success) {
                        $('#requestForEstateTable').DataTable().ajax.reload(null, false);
                        rfeNotify('success', res.message);
                    }
                },
                error: function(xhr) {
                    if (deleteModal) deleteModal.hide();
                    rfeNotify('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to delete.');
                }
            });
            deleteRequestEstateUrl = '';
        });
    });
    </script>
@endpush
