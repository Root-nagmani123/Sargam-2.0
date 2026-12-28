@extends('admin.layouts.master')

@section('title', 'Question Paper')

@push('styles')
{{-- Select2 JS is global; its CSS is per page (the filter selects are searchable). --}}
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
{{-- COE question-paper layer (coe-*), shared with My Question Paper. --}}
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
@php
    $isTranslatedScope = $scope === 'translated';
@endphp
<div class="container-fluid coe-page">
    <x-breadcrum title="Question Paper" :showBack="false"
                 :items="['Setup', 'COE', 'Question Paper Management', 'Question Paper']" />

    <x-session_message />

    {{-- Scope tabs (links, one URL each) · Download / Print — above the card, per §1 --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Question paper scope">
            <a href="{{ route('admin.coe.question-paper.index') }}"
               class="coe-tab {{ $isTranslatedScope ? '' : 'is-active' }}"
               @unless ($isTranslatedScope) aria-current="page" @endunless>All</a>
            <a href="{{ route('admin.coe.question-paper.index', ['scope' => 'translated']) }}"
               class="coe-tab {{ $isTranslatedScope ? 'is-active' : '' }}"
               @if ($isTranslatedScope) aria-current="page" @endif>Translated</a>
        </nav>

        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            <button type="button" id="qplDownloadBtn" class="btn programme-dt-btn-columns" title="Download as Excel">
                <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
            </button>
            <button type="button" id="qplPrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">

            {{-- Toolbar (§2). Translated scope drops Faculty + Status: every row there
                 is Published, and Faculty is not a filter in that design. --}}
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar {{ $isTranslatedScope ? '' : 'coe-toolbar--compact' }}">
                <div class="d-flex flex-wrap align-items-center {{ $isTranslatedScope ? 'gap-3' : 'gap-2' }}">
                    <span class="programme-dt-filters-label">Filter</span>

                    <div class="programme-dt-filter-select">
                        <select id="qplFilterDrive" class="form-select" data-placeholder="Drive Name" aria-label="Drive Name">
                            <option value="">Drive Name</option>
                            @foreach ($drives as $drive)
                                <option value="{{ $drive }}">{{ $drive }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="qplFilterBatch" class="form-select" data-placeholder="Batch" aria-label="Batch">
                            <option value="">Batch</option>
                            @foreach ($batches as $batch)
                                <option value="{{ $batch }}">{{ $batch }}</option>
                            @endforeach
                        </select>
                    </div>

                    @unless ($isTranslatedScope)
                        <div class="programme-dt-filter-select">
                            <select id="qplFilterFaculty" class="form-select" data-placeholder="Faculty" aria-label="Faculty">
                                <option value="">Faculty</option>
                                @foreach ($faculties as $faculty)
                                    <option value="{{ $faculty }}">{{ $faculty }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="programme-dt-filter-select">
                            <select id="qplFilterStatus" class="form-select" data-placeholder="Status" aria-label="Status">
                                <option value="">Status</option>
                                @foreach ($statusLabels as $label)
                                    <option value="{{ $label }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endunless

                    <button type="button" id="qplResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#qplColumnVisibilityModal"
                            title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>

                    <div id="qplDtSearch" class="programme-dt-search d-none" data-dt-search-for="qplTable"></div>
                    <button type="button" id="qplSearchToggle" class="coe-search-toggle"
                            aria-controls="qplDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="qplTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Question paper Code</th>
                                <th scope="col">Question Paper Name</th>
                                <th scope="col">Component</th>
                                <th scope="col">Topic</th>
                                <th scope="col">Drive</th>
                                <th scope="col">Faculty</th>
                                <th scope="col">Batch</th>
                                <th scope="col">Deadline</th>
                                <th scope="col">Original Exam Paper</th>
                                <th scope="col">Translated Exam Paper</th>
                                <th scope="col">Translated By (Rajbhasha)</th>
                                <th scope="col" class="coe-col-center">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        {{-- @foreach, not @forelse: an @empty colspan row breaks DataTables'
                             column count. DataTables renders its own empty state. --}}
                        <tbody>
                            @foreach ($papers as $paper)
                                @php
                                    $isPublished = $paper['status'] === 'published';
                                @endphp
                                <tr data-coe-id="{{ $paper['id'] }}"
                                    data-coe-paper="{{ $paper['paper_id'] }}"
                                    data-coe-code="{{ $paper['code'] }}"
                                    data-coe-name="{{ $paper['name'] }}{{ $paper['component'] !== '-' ? ' — '.$paper['component'] : '' }}"
                                    data-coe-version="{{ $paper['version'] }}">
                                    <td></td>
                                    <td>{{ $paper['code'] }}</td>
                                    <td>{{ $paper['name'] }}</td>
                                    <td class="coe-col-wrap">{!! $paper['component'] !== '-' ? e($paper['component']) : '<span class="coe-muted">-</span>' !!}</td>
                                    <td class="coe-col-wrap">{!! ($paper['topic'] ?? '') !== '' ? e($paper['topic']) : '<span class="coe-muted">-</span>' !!}</td>
                                    <td class="coe-col-wrap">{{ $paper['drive'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['faculty'] }}</td>
                                    <td>{{ $paper['batch'] }}</td>
                                    <td data-order="{{ $paper['deadline']->timestamp }}">
                                        <span class="coe-deadline">{{ $paper['deadline']->format('d/m/Y') }}</span>
                                    </td>
                                    <td>
                                        @if ($paper['original_file'])
                                            <a href="#" role="button" class="coe-attach" data-coe-view="original">See Attachment</a>
                                        @else
                                            <span class="coe-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($paper['translated_file'])
                                            <a href="#" role="button" class="coe-attach" data-coe-view="translated">See Attachment</a>
                                        @else
                                            <span class="coe-muted">-</span>
                                        @endif
                                    </td>
                                    <td>{!! $paper['translated_by'] ? e($paper['translated_by']) : '<span class="coe-muted">-</span>' !!}</td>
                                    <td class="coe-col-center">
                                        <span class="coe-state coe-state--{{ $paper['status'] }}">{{ $statusLabels[$paper['status']] ?? ucfirst($paper['status']) }}</span>
                                        @if ($paper['reopen_remarks'] ?? null)
                                            <div class="coe-muted small mt-1" title="{{ $paper['reopen_remarks'] }}">Reopen remarks: {{ \Illuminate\Support\Str::limit($paper['reopen_remarks'], 80) }}</div>
                                        @endif
                                        {{-- Question Paper Approval (CC): where it stands, and why this user has no View / Print. --}}
                                        @if ($paper['cc_note'] ?? null)
                                            <div class="coe-muted small mt-1" title="{{ $paper['cc_note'] }}">{{ \Illuminate\Support\Str::limit($paper['cc_note'], 80) }}</div>
                                        @endif
                                        @if (($paper['locked'] ?? null) && (! ($paper['cc_note'] ?? null) || str_starts_with($paper['locked'], 'Not selected')))
                                            <div class="coe-muted small mt-1"><i class="bi bi-lock" aria-hidden="true"></i> {{ $paper['locked'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="coe-act-group" role="group" aria-label="Row actions">
                                            {{-- Unfreeze: a published paper only. --}}
                                            @if ($isPublished)
                                                <button type="button" class="coe-act coe-act--unfreeze">
                                                    <span class="coe-act__icon"><i class="bi bi-unlock" aria-hidden="true"></i></span>
                                                    <span class="coe-act__label">Unfreeze</span>
                                                </button>
                                            @endif

                                            {{-- Print: the final paper only, so once it is published. Greyed,
                                                 not hidden, before that — keeps the column the same shape. --}}
                                            @foreach ([
                                                ['original', $paper['original_file'], 'Print Original Paper'],
                                                ['translated', $paper['translated_file'], 'Print Translated Paper'],
                                            ] as [$which, $file, $label])
                                                @if ($isPublished && $file)
                                                    <button type="button" class="coe-act coe-act--print" data-coe-print="{{ $which }}">
                                                        <span class="coe-act__icon"><i class="bi bi-printer" aria-hidden="true"></i></span>
                                                        <span class="coe-act__label">{{ $label }}</span>
                                                    </button>
                                                @else
                                                    <span class="coe-act is-disabled" aria-disabled="true" title="Can be printed once the paper is published">
                                                        <span class="coe-act__icon"><i class="bi bi-printer" aria-hidden="true"></i></span>
                                                        <span class="coe-act__label">{{ $label }}</span>
                                                    </span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Footer variant A — datatable-global-ui.js fills it (§4). --}}
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="qplTable"></div>
            </div>

        </div>
    </div>
</div>

{{-- Unfreeze (shared) --}}
@include('admin.coe.partials.confirm_unfreeze_modal')

{{-- See Attachment — read-only, no download (shared) --}}

{{-- Column Visibility --}}
<div class="modal fade" id="qplColumnVisibilityModal" tabindex="-1" aria-labelledby="qplColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="qplColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="qplColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@include('admin.coe.partials.idle_timeout', ['screen' => 'coe_question_paper'])
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script src="{{ asset('js/coe-paper-viewer.js') }}?v={{ @filemtime(public_path('js/coe-paper-viewer.js')) ?: time() }}"></script>
{{-- Built first: the json directive splits its argument on commas. --}}
@php
    $emptyState = $isTranslatedScope
        ? ['title' => 'No Translated Papers', 'zeroTitle' => 'No Translated Papers Found', 'text' => 'No question paper has been translated yet.']
        : ['title' => 'No Question Papers', 'zeroTitle' => 'No Question Papers Found', 'text' => 'No question paper has been created yet.'];
@endphp
<script>
$(function () {
    'use strict';

    /* Column indexes — keep in step with the <thead>. */
    var COL = { sno: 0, drive: 5, faculty: 6, batch: 7, deadline: 8, status: 12, action: 13 };

    var dt = CoeGrid.init({
        table: '#qplTable',
        title: @json($isTranslatedScope ? 'Question Paper - Translated' : 'Question Paper'),
        order: [[COL.deadline, 'asc']],
        noSort: [COL.sno, COL.action],
        exclude: [COL.action],
        filters: {
            '#qplFilterDrive': COL.drive,
            '#qplFilterBatch': COL.batch,
            '#qplFilterFaculty': COL.faculty,
            '#qplFilterStatus': COL.status
        },
        reset: '#qplResetFilters',
        download: '#qplDownloadBtn',
        print: '#qplPrintBtn',
        searchToggle: '#qplSearchToggle',
        searchSlot: '#qplDtSearch',
        colvisGrid: '#qplColumnToggleGrid',
        // v2: the Component column (2026-12-07) moved the indexes.
        colvisKey: 'coeQuestionPaperList:hiddenColumns:v3',
        empty: @json($emptyState)
    });

    var $table = $('#qplTable');

    var URLS = {
        original: @json(route('admin.coe.question-paper.original', ['paper' => '__PAPER__'])),
        translated: @json(route('admin.coe.question-paper.translated', ['paper' => '__PAPER__'])),
        // View Question Paper (2026-12-21): the page; Print still prints straight from …/original / …/translated.
        view: @json(route('admin.coe.question-paper.view', ['paper' => '__PAPER__', 'which' => '__WHICH__'])),
        unfreeze: @json(route('admin.coe.question-paper.unfreeze', ['paper' => '__PAPER__']))
    };

    function url(name, $row) { return URLS[name].replace('__PAPER__', $row.attr('data-coe-paper')); }

    function rowLabel($row) { return $row.attr('data-coe-code') + ' · ' + $row.attr('data-coe-name'); }

    // See Attachment / View … Paper: the View Question Paper page (read-only, no download).
    $table.on('click', '[data-coe-view]', function (e) {
        e.preventDefault();
        window.location.href = url('view', $(this).closest('tr')).replace('__WHICH__', $(this).attr('data-coe-view'));
    });

    // Print Original / Translated Paper: straight to the browser's print dialog.
    $table.on('click', '.coe-act--print', function () {
        var $btn = $(this);
        if ($btn.hasClass('is-busy')) { return; }
        var $row = $btn.closest('tr');
        var which = $btn.attr('data-coe-print');
        $btn.addClass('is-busy');
        CoePaperViewer.print({
            url: url(which, $row) + '?print=1',              // logged as Printed, not Viewed
            title: rowLabel($row) + (which === 'translated' ? ' (Hindi)' : '')
        }).fail(function (message) {
            Swal.fire({ icon: 'error', title: 'Error', text: message });
        }).always(function () { $btn.removeClass('is-busy'); });
    });

    /* ── Unfreeze (Published only) ───────────────────────────────────────────
       Sent first; on success the page reloads, so the row is repainted from the
       database (back to Pending at Faculty, for the faculty to verify).
       Remarks are required: an empty box keeps the dialog open (this handler is
       bound before CoeGrid.confirm's, so it can stop it). */
    var $unfreezeRemarks = $('#qpUnfreezeRemarks');
    var $unfreezeError = $('#qpUnfreezeRemarksError');
    function unfreezeRemarksError(show) {
        $unfreezeRemarks.toggleClass('is-invalid', show);
        $unfreezeError.toggleClass('d-none', !show);
    }
    $('#qpUnfreezeConfirm').on('click', function (e) {
        if ($(this).data('busy')) { return; }
        if (!$.trim($unfreezeRemarks.val())) {
            e.stopImmediatePropagation();
            unfreezeRemarksError(true);
            $unfreezeRemarks.trigger('focus');
        }
    });
    $unfreezeRemarks.on('input', function () { if ($.trim(this.value)) { unfreezeRemarksError(false); } });
    $('#qpUnfreezeModal').on('hidden.bs.modal', function () { $unfreezeRemarks.val(''); unfreezeRemarksError(false); });

    CoeGrid.confirm({
        table: '#qplTable',
        trigger: '.coe-act--unfreeze',
        modal: '#qpUnfreezeModal',
        confirm: '#qpUnfreezeConfirm',
        onConfirm: function ($row) {
            var d = $.Deferred();
            $.ajax({
                url: url('unfreeze', $row),
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                data: { remarks: $.trim($unfreezeRemarks.val()) }
            }).done(function (res) {
                d.resolve();
                Swal.fire({ icon: 'success', title: 'Success', text: (res && res.message) || 'Question paper unfrozen.' })
                    .then(function () { window.location.reload(); });
            }).fail(function (xhr) {
                d.reject();
                var r = xhr.responseJSON || {};
                var keys = r.errors ? Object.keys(r.errors) : [];
                Swal.fire({ icon: 'error', title: 'Error', text: keys.length ? r.errors[keys[0]][0] : (r.message || 'Could not unfreeze the question paper.') });
            });
            return d.promise();
        }
    });
});
</script>
@endpush
