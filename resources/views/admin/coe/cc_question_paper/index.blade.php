{{-- COE → Question Paper Management → Question Paper Approval (CC), 2026-12-21.
     The Course Coordinator's frozen objective papers whose faculty ticked who may see the answer
     key: View the paper and key (View Question Paper page), Approve (the ticked users then see
     both) or Reject with remarks. CcQuestionPaperController / CcPaperService. --}}
@extends('admin.layouts.master')

@section('title', 'Question Paper Approval (CC)')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="Question Paper Approval (CC)" :showBack="false"
                 :items="['Setup', 'COE', 'Question Paper Management', 'Question Paper Approval (CC)']" />

    <x-session_message />

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <p class="coe-muted mb-0">
            Frozen question papers and answer keys of your courses. The users the faculty selected can see them only after you approve.
        </p>
        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            <button type="button" id="ccqDownloadBtn" class="btn programme-dt-btn-columns" title="Download as Excel">
                <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
            </button>
            <button type="button" id="ccqPrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar coe-toolbar--compact">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="programme-dt-filters-label">Filter</span>

                    <div class="programme-dt-filter-select">
                        <select id="ccqFilterCourse" class="form-select" data-placeholder="Course" aria-label="Course">
                            <option value="">Course</option>
                            @foreach ($courses as $course)
                                <option value="{{ $course }}">{{ $course }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="ccqFilterDrive" class="form-select" data-placeholder="Drive Name" aria-label="Drive Name">
                            <option value="">Drive Name</option>
                            @foreach ($drives as $drive)
                                <option value="{{ $drive }}">{{ $drive }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="ccqFilterStatus" class="form-select" data-placeholder="Status" aria-label="Status">
                            <option value="">Status</option>
                            @foreach ($stateLabels as $label)
                                <option value="{{ $label }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="button" id="ccqResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#ccqColumnVisibilityModal"
                            title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>

                    <div id="ccqDtSearch" class="programme-dt-search d-none" data-dt-search-for="ccqTable"></div>
                    <button type="button" id="ccqSearchToggle" class="coe-search-toggle"
                            aria-controls="ccqDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="ccqTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Question paper Code</th>
                                <th scope="col">Question Paper Name</th>
                                <th scope="col">Course</th>
                                <th scope="col">Drive</th>
                                <th scope="col">Faculty</th>
                                <th scope="col">Visible To</th>
                                <th scope="col">Frozen On</th>
                                <th scope="col">Question Paper</th>
                                <th scope="col" class="coe-col-center">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($papers as $paper)
                                <tr data-coe-paper="{{ $paper['paper_id'] }}"
                                    data-coe-code="{{ $paper['code'] }}"
                                    data-coe-name="{{ $paper['name'] }}"
                                    data-coe-viewers='@json($paper['viewers'])'>
                                    <td></td>
                                    <td>{{ $paper['code'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['name'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['course'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['drive'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['faculty'] }}</td>
                                    <td class="coe-col-wrap">{{ implode(', ', $paper['viewers']) }}</td>
                                    <td data-order="{{ $paper['frozen_at']?->timestamp ?? 0 }}">{{ $paper['frozen_at']?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        <a href="#" role="button" class="coe-attach d-block" data-coe-view="original">View Original Paper</a>
                                        @if ($paper['has_translation'])
                                            <a href="#" role="button" class="coe-attach d-block" data-coe-view="translated">View Translated Paper</a>
                                        @endif
                                    </td>
                                    <td class="coe-col-center">
                                        <span class="coe-state coe-state--{{ $paper['state'] === 'approved' ? 'published' : ($paper['state'] === 'rejected' ? 'rejected' : 'pending') }}">{{ $stateLabels[$paper['state']] ?? ucfirst((string) $paper['state']) }}</span>
                                        @if ($paper['state'] === 'rejected' && $paper['remarks'])
                                            <div class="coe-muted small mt-1" title="{{ $paper['remarks'] }}">Remarks: {{ \Illuminate\Support\Str::limit($paper['remarks'], 80) }}</div>
                                        @endif
                                        @if ($paper['decided_at'])
                                            <div class="coe-muted small">{{ $paper['decided_at']->format('d/m/Y H:i') }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="coe-act-group" role="group" aria-label="Row actions">
                                            @if ($paper['can_decide'])
                                                <button type="button" class="coe-act coe-act--approve" data-ccq-approve>
                                                    <span class="coe-act__icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
                                                    <span class="coe-act__label">Approve</span>
                                                </button>
                                                <button type="button" class="coe-act coe-act--reject" data-ccq-reject>
                                                    <span class="coe-act__icon"><i class="bi bi-x-circle" aria-hidden="true"></i></span>
                                                    <span class="coe-act__label">Reject</span>
                                                </button>
                                            @else
                                                <span class="coe-muted">-</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="ccqTable"></div>
            </div>
        </div>
    </div>
</div>

{{-- Column Visibility --}}
<div class="modal fade" id="ccqColumnVisibilityModal" tabindex="-1" aria-labelledby="ccqColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="ccqColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="ccqColumnToggleGrid"></div>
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
<script>
$(function () {
    'use strict';

    /* Column indexes — keep in step with the <thead>. */
    var COL = { sno: 0, course: 3, drive: 4, frozen: 7, paper: 8, status: 9, action: 10 };

    CoeGrid.init({
        table: '#ccqTable',
        title: 'Question Paper Approval (CC)',
        order: [[COL.frozen, 'desc']],
        noSort: [COL.sno, COL.paper, COL.action],
        exclude: [COL.paper, COL.action],
        filters: {
            '#ccqFilterCourse': COL.course,
            '#ccqFilterDrive': COL.drive,
            '#ccqFilterStatus': COL.status
        },
        reset: '#ccqResetFilters',
        download: '#ccqDownloadBtn',
        print: '#ccqPrintBtn',
        searchToggle: '#ccqSearchToggle',
        searchSlot: '#ccqDtSearch',
        colvisGrid: '#ccqColumnToggleGrid',
        colvisKey: 'coeCcQuestionPaper:hiddenColumns:v1',
        empty: {
            title: 'No Question Papers',
            zeroTitle: 'No Question Papers Found',
            text: 'No frozen question paper of your courses is waiting for your approval.'
        }
    });

    var $table = $('#ccqTable');
    var URLS = {
        view: @json(route('admin.coe.cc-question-paper.view', ['paper' => '__PAPER__', 'which' => '__WHICH__'])),
        approve: @json(route('admin.coe.cc-question-paper.approve', ['paper' => '__PAPER__'])),
        reject: @json(route('admin.coe.cc-question-paper.reject', ['paper' => '__PAPER__']))
    };
    function url(name, $row) { return URLS[name].replace('__PAPER__', $row.attr('data-coe-paper')); }

    function post(href, data) {
        return $.ajax({
            url: href,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            data: data || {}
        }).done(function (res) {
            Swal.fire({ icon: 'success', title: 'Success', text: (res && res.message) || 'Saved.' })
                .then(function () { window.location.reload(); });
        }).fail(function (xhr) {
            var r = xhr.responseJSON || {};
            var keys = r.errors ? Object.keys(r.errors) : [];
            Swal.fire({ icon: 'error', title: 'Error', text: keys.length ? r.errors[keys[0]][0] : (r.message || 'Could not save. Please try again.') });
        });
    }

    // View Original / Translated Paper: the View Question Paper page (paper + answer key).
    $table.on('click', '[data-coe-view]', function (e) {
        e.preventDefault();
        window.location.href = url('view', $(this).closest('tr')).replace('__WHICH__', $(this).attr('data-coe-view'));
    });

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

    // Approve: says plainly who will see the paper and key, and where (tester 2026-12-22).
    $table.on('click', '[data-ccq-approve]', function () {
        var $row = $(this).closest('tr');
        var viewers = [];
        try { viewers = JSON.parse($row.attr('data-coe-viewers') || '[]'); } catch (e) { viewers = []; }
        var list = viewers.length
            ? viewers.map(function (v) { return esc(v); }).join('<br>')
            : '<em>Nobody selected</em>';
        Swal.fire({
            icon: 'question',
            title: 'Approve question paper?',
            html: '<p class="mb-2">' + esc($row.attr('data-coe-code')) + ' · ' + esc($row.attr('data-coe-name')) + '</p>'
                + '<p class="mb-1">Paper and answer key will be visible to:</p>'
                + '<p class="mb-0 fw-semibold">' + list + '</p>',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then(function (r) { if (r.isConfirmed) { post(url('approve', $row)); } });
    });

    $table.on('click', '[data-ccq-reject]', function () {
        var $row = $(this).closest('tr');
        Swal.fire({
            icon: 'warning',
            title: 'Reject question paper?',
            text: 'The selected users will not see the question paper and its answer key.',
            input: 'textarea',
            inputLabel: 'Remarks (required, max 500 characters)',
            inputAttributes: { maxlength: 500 },
            showCancelButton: true,
            confirmButtonText: 'Reject',
            cancelButtonText: 'Cancel',
            inputValidator: function (value) {
                if (!$.trim(value)) { return 'Enter the reason for rejecting.'; }
                if (value.length > 500) { return 'The reason may not be longer than 500 characters.'; }
            }
        }).then(function (r) { if (r.isConfirmed) { post(url('reject', $row), { remarks: $.trim(r.value) }); } });
    });
});
</script>
@endpush
