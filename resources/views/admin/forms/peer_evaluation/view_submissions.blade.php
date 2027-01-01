@extends('admin.layouts.master')
@section('title', 'Submissions - ' . $currentGroup->group_name)

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    .pe-subs-page .programme-dt-table th,
    .pe-subs-page .programme-dt-table td { white-space: nowrap; }
    /* custom.css (column 2) and .pe-page (column 3) re-enable wrapping on the
       name columns with tbody/nth-child selectors; match them to keep names on one line. */
    .pe-subs-page .programme-dt-table tbody td:nth-child(2),
    .pe-subs-page .programme-dt-table tbody td:nth-child(3) { white-space: nowrap; max-width: none; }
    .pe-subs-page .programme-dt-table td.pe-reflection-cell {
        white-space: pre-wrap;
        min-width: 240px;
        max-width: 360px;
    }
    .pe-subs-page .pe-ot-name { font-weight: 600; color: var(--ds-ink); }
    .pe-subs-page .pe-ot-code { font-size: 0.75rem; color: var(--ds-ink-muted); }
    .pe-subs-page .pe-col-kind {
        display: block;
        font-weight: 400;
        color: var(--ds-ink-muted);
    }
</style>
@endpush

@section('setup_content')
@php
    // One row per (evaluated OT, evaluator) pair that has at least one score.
    $rows = [];
    foreach ($members as $member) {
        foreach ($scores->where('member_id', $member->id)->pluck('evaluator_id')->unique() as $evaluatorId) {
            $first = $scores->where('member_id', $member->id)->where('evaluator_id', $evaluatorId)->first();
            $rows[] = [
                'member' => $member,
                'evaluatorId' => $evaluatorId,
                'evaluator' => trim(($first->evaluator_first_name ?? '') . ' ' . ($first->evaluator_last_name ?? '')) ?: 'User ' . $evaluatorId,
            ];
        }
    }
@endphp
<div class="container-fluid pe-page pe-subs-page">
    <x-breadcrum :title="'Submissions: ' . $currentGroup->group_name"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'Peer Evaluation', 'url' => null],
                     ['label' => 'Manage Groups', 'url' => route('admin.peer.index')],
                     ['label' => 'Submissions', 'url' => null],
                 ]" />

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show d-flex gap-2 rounded-1 mb-3" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            <div class="flex-grow-1">{{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pe-secondary-actions">
        <div class="d-flex flex-wrap gap-2">
            <span class="ds-status ds-status--info">Members: {{ count($members) }}</span>
            <span class="ds-status ds-status--info">Submissions: {{ count($rows) }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.peer.index') }}" class="btn pe-export-btn">
                <i class="bi bi-arrow-left" aria-hidden="true"></i><span>Back to Groups</span>
            </a>
            <div class="dropdown">
                <button type="button" id="peSubsDownload" class="btn pe-export-btn dropdown-toggle"
                        data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="peSubsDownload">
                    @foreach ([['csv', 'bi-filetype-csv', 'CSV'], ['xlsx', 'bi-file-earmark-excel', 'Excel (.xlsx)']] as [$fmt, $icon, $label])
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2"
                               href="{{ route('admin.peer.export', ['groupId' => $selectedGroupId, 'format' => $fmt]) }}">
                                <i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            @if (count($rows) === 0)
                <div class="ds-empty-state">
                    <i class="bi bi-inbox fs-2 d-block mb-2" aria-hidden="true"></i>
                    <p class="mb-0">No evaluation submitted yet for this group.</p>
                </div>
            @else
                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                    <span class="programme-dt-filters-label">Evaluations</span>
                    <div class="programme-dt-search ms-lg-auto" data-dt-search-for="peerEvaluationTable"></div>
                </div>

                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        <table id="peerEvaluationTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                            <thead>
                                <tr>
                                    <th scope="col">S. No.</th>
                                    <th scope="col">Evaluated OT</th>
                                    <th scope="col">Evaluator</th>
                                    @foreach ($columns as $column)
                                        <th scope="col" class="text-center">{{ $column->column_name }}</th>
                                    @endforeach
                                    {{-- A reflection is written by the EVALUATOR, so it repeats on
                                         each of their rows. --}}
                                    @foreach ($reflectionFields as $field)
                                        <th scope="col">{{ $field->field_label }}<span class="pe-col-kind">Evaluator's reflection</span></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    @php $member = $row['member']; @endphp
                                    <tr>
                                        <td>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                        <td>
                                            <div class="pe-ot-name">{{ $member->first_name }}</div>
                                            <div class="pe-ot-code">- {{ $member->ot_code ?: 'No OT code' }}</div>
                                        </td>
                                        <td>{{ $row['evaluator'] }}</td>
                                        @foreach ($columns as $column)
                                            <td class="text-center">
                                                {{ $scores->where('member_id', $member->id)
                                                          ->where('column_id', $column->id)
                                                          ->where('evaluator_id', $row['evaluatorId'])
                                                          ->first()->score ?? '-' }}
                                            </td>
                                        @endforeach
                                        @foreach ($reflectionFields as $field)
                                            @php $response = $reflectionResponses->get($row['evaluatorId'] . '-' . $field->id); @endphp
                                            <td class="pe-reflection-cell">{{ ($response && $response->description) ? $response->description : '-' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="peerEvaluationTable"></div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    // No Responsive (the layout turns it on for every table; it folds the
    // reflection columns into a hidden child row) and no scrollX (it draws an
    // empty band under the header). .table-responsive already scrolls.
    if ($('#peerEvaluationTable').length) {
        $('#peerEvaluationTable').DataTable({
            responsive: false,
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order: [],
            columnDefs: [{ targets: 0, orderable: false }],
        });
    }
});
</script>
@endpush
