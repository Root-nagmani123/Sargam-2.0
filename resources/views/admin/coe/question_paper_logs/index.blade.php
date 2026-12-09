@extends('admin.layouts.master')

@section('title', 'Question Paper Management Logs')

@push('styles')
{{-- Select2 JS is global; its CSS is per page (the filter selects are searchable). --}}
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
{{-- COE question-paper layer (coe-*), shared with the Question Paper screens. --}}
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
@php
    $isTranslatedScope = $scope === 'translated';
@endphp
<div class="container-fluid coe-page">
    <x-breadcrum title="Question Paper Management Logs" :showBack="false"
                 :items="['Setup', 'COE', 'Question Paper Management', 'Question Paper Management Logs']" />

    <x-session_message />

    {{-- Scope tabs (links, one URL each) · Download / Print — above the card, per §1 --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Log scope">
            <a href="{{ route('admin.coe.question-paper-logs.index') }}"
               class="coe-tab {{ $isTranslatedScope ? '' : 'is-active' }}"
               @unless ($isTranslatedScope) aria-current="page" @endunless>All</a>
            <a href="{{ route('admin.coe.question-paper-logs.index', ['scope' => 'translated']) }}"
               class="coe-tab {{ $isTranslatedScope ? 'is-active' : '' }}"
               @if ($isTranslatedScope) aria-current="page" @endif>Translated</a>
        </nav>

        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            @include('admin.coe.partials.download_menu', ['prefix' => 'qplg', 'csv' => true])
            @include('admin.coe.partials.print_brand')
            <button type="button" id="qplgPrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">

            {{-- Toolbar (§2) --}}
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar coe-toolbar--compact">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="programme-dt-filters-label">Filter</span>

                    @foreach ([
                        ['qplgFilterDrive', 'Drive Name', $drives],
                        ['qplgFilterBatch', 'Batch', $batches],
                        ['qplgFilterFaculty', 'Faculty', $faculties],
                        ['qplgFilterStatus', 'Status', array_keys($actions)],
                    ] as [$id, $label, $values])
                        <div class="programme-dt-filter-select">
                            <select id="{{ $id }}" class="form-select" data-placeholder="{{ $label }}" aria-label="{{ $label }}">
                                <option value="">{{ $label }}</option>
                                @foreach ($values as $value)
                                    <option value="{{ $value }}">{{ $value }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach

                    <button type="button" id="qplgResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#qplgColumnVisibilityModal"
                            title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>

                    <div id="qplgDtSearch" class="programme-dt-search d-none" data-dt-search-for="qplgTable"></div>
                    <button type="button" id="qplgSearchToggle" class="coe-search-toggle"
                            aria-controls="qplgDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="qplgTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Date &amp; Time</th>
                                <th scope="col">User Name</th>
                                <th scope="col">Role</th>
                                <th scope="col">Module</th>
                                <th scope="col">Question Paper Code</th>
                                <th scope="col">Action</th>
                                <th scope="col">IP Address</th>
                                <th scope="col">Location</th>
                            </tr>
                        </thead>
                        {{-- Server-side: the log only grows, so the rows come a page at a time from
                             QuestionPaperLogController (cells built there, escaped). Drive / Batch /
                             Faculty / Status are sent with each request. --}}
                        <tbody></tbody>
                    </table>
                </div>

                {{-- Footer variant A — datatable-global-ui.js fills it (§4). --}}
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="qplgTable"></div>
            </div>

        </div>
    </div>
</div>

{{-- Column Visibility --}}
<div class="modal fade" id="qplgColumnVisibilityModal" tabindex="-1" aria-labelledby="qplgColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="qplgColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="qplgColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
{{-- Built first: the json directive splits its argument on commas. --}}
@php
    $gridTitle = $isTranslatedScope ? 'Question Paper Management Logs - Translated' : 'Question Paper Management Logs';
    $emptyState = ['title' => 'No Log Entries', 'zeroTitle' => 'No Log Entries Found', 'text' => 'Nothing has been done to a question paper yet.'];
@endphp
<script>
$(function () {
    'use strict';

    /* Column indexes — keep in step with the <thead>. */
    var COL = { sno: 0, at: 1 };

    /* The log only grows: one page at a time from the server (filters, search and
       sort in SQL); Download / Print are built there too, from every matching row. */
    var COLUMNS = @json(\App\Http\Controllers\Admin\COE\QuestionPaperLogController::COLUMNS);

    CoeGrid.init({
        table: '#qplgTable',
        title: @json($gridTitle),
        order: [[COL.at, 'desc']],                          // newest first
        noSort: [COL.sno],
        serverSide: true,
        processing: true,
        searchDelay: 400,
        ajax: { url: @json(route('admin.coe.question-paper-logs.index')), data: function (d) { d.scope = @json($scope); } },
        columns: COLUMNS.map(function (key) { return { data: key, className: key === 'at' ? 'coe-col-wrap' : '' }; }),
        serverFilters: { '#qplgFilterDrive': 'drive', '#qplgFilterBatch': 'batch', '#qplgFilterFaculty': 'faculty', '#qplgFilterStatus': 'status' },
        serverExport: {
            url: @json(route('admin.coe.question-paper-logs.export', ['format' => '__FORMAT__'])),
            cols: COLUMNS, query: true, print: true, params: { scope: @json($scope) }
        },
        reset: '#qplgResetFilters',
        download: '#qplgDownloadExcel', pdf: '#qplgDownloadPdf', csv: '#qplgDownloadCsv',
        print: '#qplgPrintBtn',
        searchToggle: '#qplgSearchToggle',
        searchSlot: '#qplgDtSearch',
        colvisGrid: '#qplgColumnToggleGrid',
        colvisKey: 'coeQuestionPaperLogs:hiddenColumns:v1',
        empty: @json($emptyState)
    });
});
</script>
@endpush
