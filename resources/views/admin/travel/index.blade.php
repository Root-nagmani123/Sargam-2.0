@extends('admin.layouts.master')
@section('title', 'FC Travel Plans')

@push('styles')
<style>
    .travel-report-page .travel-summary-icon { font-size: 2rem; }
    .travel-report-page .travel-summary-value { font-size: 2rem; font-weight: 800; line-height: 1.1; }
    .travel-report-page .travel-summary-label { font-size: .9rem; font-weight: 600; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid travel-report-page">
    <x-breadcrum title="FC Travel Plans">
        @if(!empty($scopedForm))
            <a href="{{ route('admin.reports.form', $scopedForm) }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 rounded-1">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                <span>Back to {{ Str::limit($scopedForm->form_name, 28) }}</span>
            </a>
        @endif
        <a href="{{ route('admin.travel.slots.index') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            <span>Manage arrival slots</span>
        </a>
    </x-breadcrum>

    <div class="row g-2 mb-3">
        @foreach([
            ['Total Plans', $summary['total'], 'bi-people-fill', '#1a3c6e'],
            ['Submitted', $summary['submitted'], 'bi-send-check-fill', '#198754'],
            ['Vehicle Required (Yes)', $summary['vehicle_yes'], 'bi-car-front-fill', '#0891b2'],
            ['Vehicle Required (No)', $summary['vehicle_no'], 'bi-car-front', '#d97706'],
        ] as [$l, $v, $ic, $c])
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm text-center py-3 rounded-2 h-100">
                    <i class="bi {{ $ic }} mb-1 travel-summary-icon" style="color:{{ $c }}" aria-hidden="true"></i>
                    <div class="travel-summary-value" style="color:{{ $c }}">{{ $v }}</div>
                    <div class="text-muted travel-summary-label">{{ $l }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Export — above the card, right-aligned (docs/new-design-index-page.md §1). --}}
    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
        <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" id="btnExportJoining" title="Download styled Excel (.xlsx) with current filters">
            <i class="bi bi-file-earmark-excel" aria-hidden="true"></i><span>Export Excel</span>
        </button>
    </div>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        <select id="f_form_id" class="form-select" aria-label="Form">
                            <option value="">All forms</option>
                            @foreach($forms as $form)
                                <option value="{{ $form->id }}" {{ (string) request('form_id') === (string) $form->id ? 'selected' : '' }}>
                                    {{ $form->form_name }}@if($form->courseMaster?->course_name) — {{ $form->courseMaster->course_name }}@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="f_slot_id" class="form-select" aria-label="Slot">
                            <option value="">All slots</option>
                            @foreach($slots as $sl)
                                <option value="{{ $sl->id }}">{{ $sl->slot_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="f_mode" class="form-select" aria-label="Mode of journey">
                            <option value="">All modes</option>
                            @foreach($modes as $m)
                                <option value="{{ $m }}">{{ $m }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="f_vehicle" class="form-select" aria-label="Academy vehicle">
                            <option value="">Vehicle: All</option>
                            <option value="yes">Yes</option>
                            <option value="no">No</option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <label for="f_date_from" class="small text-muted mb-0 text-nowrap">Arrival from</label>
                        <input type="date" id="f_date_from" class="form-control">
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <label for="f_date_to" class="small text-muted mb-0 text-nowrap">to</label>
                        <input type="date" id="f_date_to" class="form-control">
                    </div>
                    <button type="button" class="btn btn-primary rounded-1" id="btnApplyFilters">Apply filters</button>
                    <button type="button" class="btn programme-dt-btn-reset" id="btnResetFilters">Reset Filters</button>
                </div>
            </div>

            {{-- The DataTable's own `dom` (FcTravelPlanReportDataTable::html()) renders its
                 length/search/info/pager in place, so there is no search slot or footer slot here. --}}
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    {!! $dataTable->scripts() !!}
    <script>
(function () {
    function applyAndReload() {
        if (window.jQuery && $.fn.DataTable && $.fn.DataTable.isDataTable('#fcTravelPlanReportTable')) {
            $('#fcTravelPlanReportTable').DataTable().ajax.reload();
        }
    }
    document.getElementById('btnApplyFilters')?.addEventListener('click', applyAndReload);
    document.getElementById('btnResetFilters')?.addEventListener('click', function () {
        document.getElementById('f_form_id').value = '';
        document.getElementById('f_slot_id').value = '';
        document.getElementById('f_mode').value = '';
        document.getElementById('f_vehicle').value = '';
        document.getElementById('f_date_from').value = '';
        document.getElementById('f_date_to').value = '';
        applyAndReload();
    });
    document.getElementById('btnExportJoining')?.addEventListener('click', function () {
        const p = new URLSearchParams();
        p.set('form_id', document.getElementById('f_form_id')?.value || '');
        p.set('filter_slot_id', document.getElementById('f_slot_id')?.value || '');
        p.set('filter_mode', document.getElementById('f_mode')?.value || '');
        p.set('filter_vehicle', document.getElementById('f_vehicle')?.value || '');
        p.set('date_from', document.getElementById('f_date_from')?.value || '');
        p.set('date_to', document.getElementById('f_date_to')?.value || '');
        window.location.href = '{{ route('admin.travel.export.joining') }}?' + p.toString();
    });
})();
    </script>
@endpush
