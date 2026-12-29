@extends('admin.layouts.master')

@section('title', 'My Question Paper')

@push('styles')
{{-- Select2 JS is global; its CSS is per page (the filter selects are searchable). --}}
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
{{-- COE question-paper layer (coe-*), shared with the other COE grids. --}}
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="My Question Paper" :showBack="false"
                 :items="['Setup', 'COE', 'Question Paper Management', 'Question Paper']" />

    <x-session_message />

    {{-- Secondary actions (Download / Print) — above the card, per §1 --}}
    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3 coe-secondary-actions">
        @include('admin.coe.partials.download_menu', ['prefix' => 'qpf', 'csv' => true])
        @include('admin.coe.partials.print_brand')
        <button type="button" id="qpfPrintBtn" class="btn programme-dt-btn-columns" title="Print">
            <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
        </button>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">

            {{-- Toolbar (§2) --}}
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filter</span>

                    <div class="programme-dt-filter-select">
                        <select id="qpfFilterDrive" class="form-select" data-placeholder="Drive Name" aria-label="Drive Name">
                            <option value="">Drive Name</option>
                            @foreach ($drives as $drive)
                                <option value="{{ $drive }}">{{ $drive }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="qpfFilterBatch" class="form-select" data-placeholder="Batch" aria-label="Batch">
                            <option value="">Batch</option>
                            @foreach ($batches as $batch)
                                <option value="{{ $batch }}">{{ $batch }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="qpfFilterStatus" class="form-select" data-placeholder="Status" aria-label="Status">
                            <option value="">Status</option>
                            @foreach ($statusLabels as $label)
                                <option value="{{ $label }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="button" id="qpfResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#qpfColumnVisibilityModal"
                            title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>

                    <div id="qpfDtSearch" class="programme-dt-search d-none" data-dt-search-for="qpfTable"></div>
                    <button type="button" id="qpfSearchToggle" class="coe-search-toggle"
                            aria-controls="qpfDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="qpfTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col" class="coe-col-check">
                                    <input type="checkbox" class="form-check-input m-0" id="qpfCheckAll"
                                           aria-label="Select all rows">
                                </th>
                                <th scope="col">S. No.</th>
                                <th scope="col">Question paper Code</th>
                                <th scope="col">Question Paper Name</th>
                                <th scope="col">Component</th>
                                <th scope="col">Topic</th>
                                <th scope="col">Drive</th>
                                <th scope="col">Batch</th>
                                <th scope="col">Max Marks</th>
                                <th scope="col">Exam Date</th>
                                <th scope="col">Original Exam Paper</th>
                                <th scope="col">Translated Exam Paper</th>
                                <th scope="col">Translated By (Rajbhasha)</th>
                                <th scope="col">Comments</th>
                                <th scope="col">Version</th>
                                <th scope="col" class="coe-col-center">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        {{-- @foreach, not @forelse: an @empty colspan row breaks DataTables'
                             column count. DataTables renders its own empty state.
                             The Action cell is painted by the script from data-coe-state, so
                             the buttons for each state are defined in exactly one place. --}}
                        <tbody>
                            @foreach ($papers as $paper)
                                @php
                                    // Exam day reached and the paper is still with the faculty.
                                    $isOverdue = in_array($paper['status'], ['pending-cc', 'pending-faculty'], true)
                                        && $paper['exam_date']->isPast();
                                @endphp
                                <tr data-key="{{ $paper['id'] }}"
                                    data-coe-id="{{ $paper['id'] }}"
                                    data-coe-code="{{ $paper['code'] }}"
                                    data-coe-name="{{ $paper['name'] }}{{ $paper['component'] !== '-' ? ' — '.$paper['component'] : '' }}"
                                    data-coe-state="{{ $paper['status'] }}"
                                    data-coe-version="{{ $paper['version'] }}"
                                    data-coe-original="{{ $paper['original_file'] ? '1' : '0' }}"
                                    data-coe-translated="{{ $paper['translated_file'] ? '1' : '0' }}"
                                    data-coe-create-url="{{ $paper['editable'] ? route('admin.coe.faculty-question-paper.create', $paper['id']) : '' }}"
                                    data-coe-translate-url="{{ $paper['translation_editable'] ? route('admin.coe.faculty-question-paper.translation.edit', $paper['id']) : '' }}"
                                    data-coe-self-url="{{ $paper['translation_editable'] ? route('admin.coe.faculty-question-paper.self.edit', $paper['id']) : '' }}"
                                    data-coe-self-create-url="{{ $paper['self_creatable'] ? route('admin.coe.faculty-question-paper.self.create', $paper['id']) : '' }}"
                                    data-coe-self-pending="{{ $paper['self_pending'] ? '1' : '0' }}"
                                    data-coe-takeable="{{ $paper['takeable'] ? '1' : '0' }}"
                                    data-coe-resendable="{{ $paper['resendable'] ? '1' : '0' }}"
                                    data-coe-objective="{{ ! empty($paper['objective']) ? '1' : '0' }}"
                                    data-coe-access="{{ ! empty($paper['access_editable']) ? '1' : '0' }}"
                                    data-coe-viewers="{{ json_encode($paper['key_viewers'] ?? []) }}"
                                    data-coe-drive-approved="{{ $paper['drive_approved'] ? '1' : '0' }}">
                                    <td class="coe-col-check">
                                        <input type="checkbox" class="form-check-input m-0 qpf-row-check"
                                               aria-label="Select {{ $paper['name'] }}">
                                    </td>
                                    <td></td>
                                    <td>{{ $paper['code'] }}</td>
                                    <td>{{ $paper['name'] }}</td>
                                    <td class="coe-col-wrap">{!! $paper['component'] !== '-' ? e($paper['component']) : '<span class="coe-muted">-</span>' !!}</td>
                                    <td class="coe-col-wrap">{!! ($paper['topic'] ?? '') !== '' ? e($paper['topic']) : '<span class="coe-muted">-</span>' !!}</td>
                                    <td class="coe-col-wrap">{{ $paper['drive'] }}</td>
                                    <td>{{ $paper['batch'] }}</td>
                                    <td>{{ $paper['max_marks'] }}</td>
                                    <td data-order="{{ $paper['exam_date']->timestamp }}">
                                        <span class="coe-deadline {{ $isOverdue ? 'is-overdue' : '' }}"
                                              @if ($isOverdue) title="Exam date reached — paper not yet submitted" @endif>
                                            {{ $paper['exam_date']->format('d/m/Y') }}
                                        </span>
                                    </td>
                                    <td class="coe-cell-original">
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
                                    <td class="coe-col-comment">{!! $paper['comments'] ? e($paper['comments']) : '<span class="coe-muted">-</span>' !!}</td>
                                    <td class="coe-cell-version">V{{ $paper['version'] }}</td>
                                    <td class="coe-col-center coe-cell-status">
                                        <span class="coe-state coe-state--{{ $paper['status'] }}">{{ $statusLabels[$paper['status']] ?? ucfirst($paper['status']) }}</span>
                                    </td>
                                    <td class="coe-cell-actions"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Footer variant A — datatable-global-ui.js fills it (§4). --}}
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="qpfTable"></div>
            </div>

        </div>
    </div>
</div>

@include('admin.coe.partials.freeze_modal', ['phoneMasked' => $otpPhoneMasked])

{{-- Column Visibility --}}
<div class="modal fade" id="qpfColumnVisibilityModal" tabindex="-1" aria-labelledby="qpfColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="qpfColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="qpfColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@include('admin.coe.partials.idle_timeout', ['screen' => 'faculty_question_paper'])
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script src="{{ asset('js/coe-paper-viewer.js') }}?v={{ @filemtime(public_path('js/coe-paper-viewer.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    /* Column indexes — keep in step with the <thead>. */
    var COL = { check: 0, sno: 1, drive: 6, batch: 7, examDate: 9, status: 15, action: 16 };
    var $table = $('#qpfTable');

    /* ── Row actions per state — the ONE place they are defined ─────────── */
    // href: null → a button; 'create' → the row's own URL (data-coe-create-url);
    // 'translate' → its Edit Translated Paper URL (data-coe-translate-url), while Pending Verification.
    // view: 'original' / 'translated' → opens that paper in the read-only viewer,
    // shown only when the row has it (data-coe-original / data-coe-translated).
    function act(cls, icon, label, href, view) {
        var $el = href ? $('<a></a>').attr('href', href) : $('<button type="button"></button>');
        if (view) { $el.attr('data-coe-view', view); }
        return $el.addClass('coe-act ' + cls).append(
            '<span class="coe-act__icon"><i class="bi ' + icon + '" aria-hidden="true"></i></span>',
            $('<span class="coe-act__label"></span>').text(label)
        ).prop('outerHTML');
    }

    var ACTIONS = {
        // Drive not approved by the Course Coordinator yet: shown greyed (see paintActions).
        'pending-cc': [
            ['coe-act--create coe-act--wide', 'bi-plus-lg', 'Create Original Paper', 'create']
        ],
        // Opens the Add Question Paper page (written from a template).
        // Create & Self-Translate: the faculty writes the translation too; not sent to Rajbhasha.
        'pending-faculty': [
            ['coe-act--create coe-act--wide', 'bi-plus-lg', 'Create Original Paper', 'create'],
            ['coe-act--create coe-act--wide', 'bi-translate', 'Create & Self-Translate', 'selfcreate']
        ],
        // Added: straight to Rajbhasha, no freeze. Editable (next version) until
        // Rajbhasha uploads the translation - then the row has no create URL.
        // Self-Translate: until Rajbhasha starts on it, the faculty may take it back to translate it.
        'pending-rajbhasha': [
            ['coe-act--create coe-act--wide', 'bi-pencil-square', 'Edit Original Paper', 'create'],
            ['coe-act--create coe-act--wide coe-act--takeback', 'bi-translate', 'Self-Translate', 'takeback']
        ],
        // Pending Verification: Rajbhasha sent the translation back; Freeze (OTP) publishes it.
        // Papers are only ever viewed here, never downloaded. Pending Verification:
        // Freeze publishes it; Edit Original Paper sends it back to Rajbhasha.
        // Edit Translated Paper (the row's translate URL): stays Pending Verification, to freeze.
        // Edit & Self-Translate (the row's self URL): edits the original, stays with the faculty
        // (Rajbhasha not told), then on to Edit Translated Paper.
        'translated': [
            ['coe-act--download', 'bi-eye', 'View Original Paper', null, 'original'],
            ['coe-act--download', 'bi-translate', 'View Translated Paper', null, 'translated'],
            ['coe-act--create coe-act--wide', 'bi-pencil-square', 'Edit Translated Paper', 'translate'],
            ['coe-act--create coe-act--wide', 'bi-pencil', 'Edit & Self-Translate', 'self'],
            // Same version back to Rajbhasha to translate again (any number of times), with remarks.
            ['coe-act--create coe-act--wide coe-act--sendback', 'bi-send', 'Send to Rajbhasha', 'sendback'],
            ['coe-act--create coe-act--wide coe-act--resend', 'bi-pencil-square', 'Edit Original Paper', 'create'],
            ['coe-act--freeze', 'bi-snow', 'Freeze']
        ],
        'published': [
            ['coe-act--download', 'bi-eye', 'View Original Paper', null, 'original'],
            ['coe-act--download', 'bi-translate', 'View Translated Paper', null, 'translated'],
            // Update Access (2026-12-21): change who can see the paper and key; goes to the CC again.
            ['coe-act--create coe-act--wide coe-act--access', 'bi-people', 'Update Access', 'access']
        ]
    };

    // Drive not approved by the Course Coordinator yet: Add / Edit is shown, but greyed and inert.
    var WAIT_FOR_CC = 'Available once the Course Coordinator approves the examination drive';

    function waitingAct(icon, label) {
        return $('<span class="coe-act is-disabled" aria-disabled="true"></span>').attr('title', WAIT_FOR_CC).append(
            '<span class="coe-act__icon"><i class="bi ' + icon + '" aria-hidden="true"></i></span>',
            $('<span class="coe-act__label"></span>').text(label)
        ).prop('outerHTML');
    }

    function paintActions($row) {
        var waitsForCc = $row.attr('data-coe-drive-approved') !== '1';
        // Self-translated, translation still to be written: Translate Paper; no Freeze yet, and
        // no Edit Original Paper (that one sends it to Rajbhasha; Edit & Self-Translate keeps it).
        var selfPending = $row.attr('data-coe-self-pending') === '1';
        var list = (ACTIONS[$row.attr('data-coe-state')] || []).filter(function (a) {
            if (selfPending && (a[2] === 'Freeze' || a[3] === 'create')) { return false; }
            if (a[3] === 'selfcreate') { return !!$row.attr('data-coe-self-create-url'); }
            if (a[3] === 'create') { return waitsForCc || !!$row.attr('data-coe-create-url'); }   // locked: no Add / Edit
            if (a[3] === 'translate') { return !!$row.attr('data-coe-translate-url'); }
            if (a[3] === 'self') { return !!$row.attr('data-coe-self-url'); }
            if (a[3] === 'sendback') { return $row.attr('data-coe-resendable') === '1'; }
            if (a[3] === 'takeback') { return $row.attr('data-coe-takeable') === '1'; }
            if (a[3] === 'access') { return $row.attr('data-coe-access') === '1'; }
            return !a[4] || $row.attr('data-coe-' + a[4]) === '1';
        });
        $row.find('.coe-cell-actions').html(
            '<div class="coe-act-group" role="group" aria-label="Row actions">' +
            list.map(function (a) {
                // An objective paper (Online / Offline Objective) is written with its answer key (Figma).
                if (a[2] === 'Create Original Paper' && $row.attr('data-coe-objective') === '1') { a = a.slice(); a[2] = 'Create Original Paper & Answer Key'; }
                if (a[3] === 'translate' && selfPending) { a = a.slice(); a[2] = 'Translate Paper'; }
                if (a[3] === 'create' && waitsForCc) { return waitingAct(a[1], a[2]); }
                var href = a[3] === 'create' ? $row.attr('data-coe-create-url')
                    : a[3] === 'translate' ? $row.attr('data-coe-translate-url')
                    : a[3] === 'self' ? $row.attr('data-coe-self-url')
                    : a[3] === 'selfcreate' ? $row.attr('data-coe-self-create-url')
                    : a[3] === 'sendback' || a[3] === 'takeback' || a[3] === 'access' ? null : a[3];
                return act(a[0], a[1], a[2], href, a[4]);
            }).join('') + '</div>'
        );
    }

    // Paint before DataTables reads the DOM.
    $table.find('tbody tr').each(function () { paintActions($(this)); });

    var dt = CoeGrid.init({
        table: '#qpfTable',
        title: 'My Question Paper',
        snoCol: COL.sno,
        order: [[COL.examDate, 'asc']],
        noSort: [COL.check, COL.sno, COL.action],
        exclude: [COL.check, COL.action],
        rowCheck: '.qpf-row-check',
        filters: { '#qpfFilterDrive': COL.drive, '#qpfFilterBatch': COL.batch, '#qpfFilterStatus': COL.status },
        reset: '#qpfResetFilters',
        download: '#qpfDownloadExcel', pdf: '#qpfDownloadPdf', csv: '#qpfDownloadCsv',
        // CSV / Excel / PDF from the server in the Sargam master format (as Marksheet Generation).
        serverExport: {
            url: @json(route('admin.coe.faculty-question-paper.export', ['format' => '__FORMAT__'])),
            cols: [null, 'sno', 'code', 'name', 'component', 'topic', 'drive', 'batch', 'max', 'exam_date', 'original', 'translated', 'translated_by', 'comments', 'version', 'status', null]
        },
        print: '#qpfPrintBtn',
        searchToggle: '#qpfSearchToggle',
        searchSlot: '#qpfDtSearch',
        colvisGrid: '#qpfColumnToggleGrid',
        // v2: the Component column (2026-12-07) moved the indexes.
        colvisKey: 'coeFacultyQuestionPaper:hiddenColumns:v3',
        empty: { title: 'No Question Papers', zeroTitle: 'No Question Papers Found', text: 'No question paper has been assigned to you yet.' }
    });

    /* ── Row selection ───────────────────────────────────────────────────────
       "Select all" ticks every row the current filters/search let through, not
       just the visible page. Download / Print take only the ticked rows, if any. */
    function syncSelection() {
        var $all = dt.rows({ search: 'applied' }).nodes().to$();
        var n = $all.find('.qpf-row-check:checked').length;
        $('#qpfCheckAll')
            .prop('checked', n > 0 && n === $all.length)
            .prop('indeterminate', n > 0 && n < $all.length);
    }

    $('#qpfCheckAll').on('change', function () {
        dt.rows({ search: 'applied' }).nodes().to$().find('.qpf-row-check').prop('checked', this.checked);
        syncSelection();
    });
    $table.on('change', '.qpf-row-check', syncSelection);
    dt.on('search.dt', function () { setTimeout(syncSelection, 0); });

    /* ── Row actions → server ────────────────────────────────────────────────
       Every change is sent first; on success the page reloads, so a row is
       always repainted from the database, never from the client alone. */
    var URLS = {
        // View Question Paper (2026-12-21): the page; it asks …/original / …/translated for the paper.
        view: @json(route('admin.coe.faculty-question-paper.view', ['paper' => '__PAPER__', 'which' => '__WHICH__'])),
        freezeOtp: @json(route('admin.coe.faculty-question-paper.freeze-otp', ['paper' => '__PAPER__'])),
        freeze: @json(route('admin.coe.faculty-question-paper.freeze', ['paper' => '__PAPER__'])),
        sendBack: @json(route('admin.coe.faculty-question-paper.send-back', ['paper' => '__PAPER__'])),
        selfTranslate: @json(route('admin.coe.faculty-question-paper.self.translate', ['paper' => '__PAPER__'])),
        access: @json(route('admin.coe.faculty-question-paper.access', ['paper' => '__PAPER__']))
    };

    function url(name, $row) { return URLS[name].replace('__PAPER__', $row.attr('data-coe-id')); }

    // Editing a translated paper undoes its translation: say so before the editor opens.
    $table.on('click', 'a.coe-act--resend', function (e) {
        e.preventDefault();
        var href = this.href;
        Swal.fire({
            icon: 'warning',
            title: 'Edit the original paper?',
            text: 'After you upload the changes, the paper goes back to Rajbhasha to translate again. You can freeze it once the new translation is sent to you.',
            showCancelButton: true,
            confirmButtonText: 'Edit Paper',
            cancelButtonText: 'Cancel'
        }).then(function (r) { if (r.isConfirmed) { window.location.href = href; } });
    });

    // Send to Rajbhasha: the same version goes back to be translated again; optional remarks
    // (what to correct) go to Rajbhasha with the bell and show in Comments.
    $table.on('click', 'button.coe-act--sendback', function (e) {
        e.preventDefault();
        var $row = $(this).closest('tr');
        Swal.fire({
            icon: 'question',
            title: 'Send to Rajbhasha?',
            text: $row.attr('data-coe-code') + ($row.attr('data-coe-self-pending') === '1' ? ' goes to Rajbhasha to translate.' : ' goes back to Rajbhasha to translate again.') + ' You can freeze it once the translation is sent to you.',
            input: 'textarea',
            inputLabel: 'Remarks for Rajbhasha (optional, max {{ $remarksMax }} characters)',
            inputPlaceholder: 'What should be corrected in the translation?',
            inputAttributes: { maxlength: 500 },
            // More than the limit: say so and keep the popup open (the server refuses it too).
            inputValidator: function (remarks) {
                var n = Array.from((remarks || '').trim()).length;
                if (n > {{ $remarksMax }}) {
                    return 'Remarks can be at most {{ $remarksMax }} characters (you typed ' + n + ').';
                }
            },
            showCancelButton: true,
            confirmButtonText: 'Send',
            cancelButtonText: 'Cancel',
            showLoaderOnConfirm: true,
            preConfirm: function (remarks) {
                return send('POST', url('sendBack', $row), { remarks: remarks || '' })
                    .then(function (res) { return res; }, function (msg) { Swal.showValidationMessage(msg); });
            },
            allowOutsideClick: function () { return !Swal.isLoading(); }
        }).then(function (r) { if (r.isConfirmed && r.value) { successThenReload(r.value); } });
    });

    // Self-Translate on a paper Pending at Rajbhasha: it comes back to the faculty, on to the translation page.
    $table.on('click', 'button.coe-act--takeback', function (e) {
        e.preventDefault();
        var $row = $(this).closest('tr');
        Swal.fire({
            icon: 'question',
            title: 'Translate it yourself?',
            text: $row.attr('data-coe-code') + ' comes back to you and leaves Rajbhasha\'s list. You write the translation, then freeze it.',
            showCancelButton: true,
            confirmButtonText: 'Self-Translate',
            cancelButtonText: 'Cancel',
            showLoaderOnConfirm: true,
            preConfirm: function () {
                return send('POST', url('selfTranslate', $row), {})
                    .then(function (res) { return res; }, function (msg) { Swal.showValidationMessage(msg); });
            },
            allowOutsideClick: function () { return !Swal.isLoading(); }
        }).then(function (r) { if (r.isConfirmed && r.value) { window.location.href = r.value.redirect; } });
    });

    // Update Access (2026-12-21): a published paper's "Who can see your answer Key" changes and goes
    // to the Course Coordinator again; nobody ticked sees the paper or key until the CC approves.
    var KEY_VIEWERS = @json(\App\Support\COE\AnswerKeyAccess::options());
    $table.on('click', 'button.coe-act--access', function (e) {
        e.preventDefault();
        var $row = $(this).closest('tr');
        var current = [];
        try { current = JSON.parse($row.attr('data-coe-viewers') || '[]'); } catch (err) { current = []; }
        var boxes = Object.keys(KEY_VIEWERS).map(function (k) {
            var on = current.indexOf(k) !== -1, off = KEY_VIEWERS[k].disabled && !on;
            return '<label class="d-flex align-items-center gap-2 mb-2 text-start' + (off ? ' text-muted' : '') + '">' +
                '<input type="checkbox" class="form-check-input m-0 qpf-access" value="' + k + '"' + (on ? ' checked' : '') + (off ? ' disabled' : '') + '>' +
                '<span>' + $('<span>').text(KEY_VIEWERS[k].label).html() + '</span></label>';
        }).join('');
        Swal.fire({
            icon: 'question',
            title: 'Update Access',
            html: '<p class="small text-muted text-start mb-3">Who can see the question paper and answer key of ' + $('<span>').text($row.attr('data-coe-code')).html() +
                '. It goes to the Course Coordinator for approval again; until then nobody selected can see it.</p>' + boxes,
            showCancelButton: true,
            confirmButtonText: 'Send to CC',
            cancelButtonText: 'Cancel',
            showLoaderOnConfirm: true,
            preConfirm: function () {
                var picked = $(Swal.getHtmlContainer()).find('.qpf-access:checked').map(function () { return this.value; }).get();
                if (!picked.length) { Swal.showValidationMessage('Tick at least one user.'); return false; }
                return send('POST', url('access', $row), { key_viewers: picked })
                    .then(function (res) { return res; }, function (msg) { Swal.showValidationMessage(msg); });
            },
            allowOutsideClick: function () { return !Swal.isLoading(); }
        }).then(function (r) { if (r.isConfirmed && r.value) { successThenReload(r.value); } });
    });

    // See Attachment / View … Paper: the View Question Paper page (read-only, no download).
    $table.on('click', '[data-coe-view]', function (e) {
        e.preventDefault();
        window.location.href = url('view', $(this).closest('tr')).replace('__WHICH__', $(this).attr('data-coe-view'));
    });

    function errorText(xhr) {
        var r = (xhr && xhr.responseJSON) || {};
        var keys = r.errors ? Object.keys(r.errors) : [];
        return keys.length ? r.errors[keys[0]][0] : (r.message || 'Something went wrong. Please try again.');
    }

    // Resolves with the JSON response; rejects with the server's message.
    function send(method, href, data) {
        var isForm = data instanceof FormData;
        var d = $.Deferred();
        $.ajax({
            url: href,
            method: method,
            data: data || {},
            processData: !isForm,
            contentType: isForm ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).done(function (res) { d.resolve(res || {}); })
          .fail(function (xhr) { d.reject(errorText(xhr)); });
        return d.promise();
    }

    function successThenReload(res) {
        Swal.fire({ icon: 'success', title: 'Success', text: res.message || 'Done.' })
            .then(function () { window.location.reload(); });
    }

    // Freeze (Pending Verification only) publishes the translation. The OTP is
    // sent when the modal opens and on Resend; errors show under the boxes.
    CoeGrid.freeze({
        table: '#qpfTable',
        trigger: '.coe-act--freeze',
        onOpen: function ($row) { return send('POST', url('freezeOtp', $row)); },
        onResend: function ($row) { return send('POST', url('freezeOtp', $row)); },
        onConfirm: function ($row, otp) {
            var request = send('POST', url('freeze', $row), { otp: otp });
            request.then(successThenReload);
            return request;
        }
    });
});
</script>
@endpush
