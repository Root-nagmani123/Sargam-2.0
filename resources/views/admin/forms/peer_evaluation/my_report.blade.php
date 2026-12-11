@extends('admin.layouts.master')
@section('title', 'My Peer Evaluation Report | Sargam')

{{-- The OT's own report, laid out like the admin's Evaluation Report detail
     (reports/show.blade.php) and reusing its .per-* classes.

     What they RECEIVED is anonymous by design - see
     PeerEvaluationForm::receivedSummary(). There is no evaluator column and
     nothing to add one from: the names never leave that method. Remarks are a
     plain list for the same reason.

     Below that, the OT's OWN submission: the peers they scored, by name, and
     their reflection answers. That is their own data, so naming the peers there
     reveals nothing about who scored them.

     Reached from My Peer Evaluation, open or closed. --}}
@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    .pe-myreport-page .pe-remark {
        border-left: 3px solid var(--ds-line);
        padding-left: var(--ds-space-3);
        color: var(--ds-ink);
        white-space: pre-wrap;
    }
    .pe-myreport-page .pe-remark + .pe-remark { margin-top: var(--ds-space-3); }
    .pe-myreport-page .pe-note { font-size: 0.8125rem; color: var(--ds-ink-muted); }
</style>
@endpush

@section('setup_content')
@php
    $fmt = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp
<div class="container-fluid pe-page per-page per-detail-page pe-myreport-page">
    <x-breadcrum :title="'My Peer Evaluation Report'"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'My Peer Evaluation', 'url' => route('peer.user_groups')],
                     ['label' => 'My Report', 'url' => null],
                 ]" />

    {{-- Report Summary --}}
    <div class="card overflow-hidden rounded-3 mb-3">
        <div class="card-body p-3 p-md-4">
            <h2 class="per-detail-heading mb-3">Report Summary</h2>
            <hr class="mt-0 mb-3">

            <div class="per-summary">
                @foreach ([
                    ['Group Name', $group->group_name ?: '-'],
                    ['Event Name', $group->event_name ?? '-'],
                    ['OT Code', $member->ot_code ?? '-'],
                    ['Peers Who Scored You', $evaluators],
                ] as [$label, $value])
                    <div class="per-summary__cell">
                        <div class="per-summary__label">{{ $label }}</div>
                        <div class="per-summary__value">{{ $value }}</div>
                    </div>
                @endforeach

                <div class="per-summary__cell">
                    <div class="per-summary__label">Overall Peer Score</div>
                    <div class="per-summary__value per-summary__value--score">
                        {{ $overall === null ? '-' : number_format($overall, 2) }}
                    </div>
                </div>

                {{-- Null while the evaluation is still running. When there IS a
                     reason it is the same sentence the form gives. --}}
                <div class="per-summary__cell">
                    <div class="per-summary__label">Evaluation</div>
                    <div class="per-summary__value">
                        @if ($closedReason)
                            <span class="ds-status ds-status--danger" title="{{ $closedReason }}">Closed</span>
                        @else
                            <span class="ds-status ds-status--success">Open - more scores may come in</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Per criterion: the average of everybody who scored it. A criterion
         nobody filled reads "-" rather than 0 - not scored and scored nothing
         are different things. --}}
    <div class="card overflow-hidden rounded-3 mb-3">
        <div class="card-body p-3 p-md-4">
            <h2 class="per-detail-heading mb-3">Score by Criterion</h2>
            @if ($evaluators === 0)
                <div class="ds-empty-state">
                    <i class="bi bi-hourglass-split fs-2 d-block mb-2" aria-hidden="true"></i>
                    <p class="mb-0">No scores yet - nobody in this group has submitted an evaluation of you.</p>
                </div>
            @else
                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table per-detail-table">
                            <thead>
                                <tr>
                                    <th scope="col">S. No.</th>
                                    <th scope="col">Criterion</th>
                                    <th scope="col" class="text-center">Out Of</th>
                                    <th scope="col" class="text-center">Your Average</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($criteria as $criterion)
                                    <tr>
                                        <td>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                        <td>{{ $criterion->column_name }}</td>
                                        <td class="text-center">{{ $fmt(\App\Support\PeerEvaluationForm::cellMax($criterion, $group)) }}</td>
                                        <td class="text-center">
                                            <span class="per-score-box">
                                                {{ $averages[$criterion->id] === null ? '-' : number_format($averages[$criterion->id], 2) }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-4 text-body-secondary">This evaluation has no active criteria.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Remarks, unattributed. --}}
    @if (count($remarks))
        <div class="card overflow-hidden rounded-3 mb-3">
            <div class="card-body p-3 p-md-4">
                <h2 class="per-detail-heading mb-1">What Your Peers Wrote</h2>
                <p class="pe-note mb-3">
                    <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>
                    Feedback is anonymous - it is not shown who wrote which remark.
                </p>
                @foreach ($remarks as $remark)
                    <div class="pe-remark">{{ $remark }}</div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- What this OT gave. A peer they have not scored stays listed with
         dashes, so the gap is visible rather than hidden. --}}
    <div class="card overflow-hidden rounded-3 mb-3">
        <div class="card-body p-3 p-md-4">
            <h2 class="per-detail-heading mb-3">Evaluations You Gave</h2>
            @if (empty($given['scores']) && empty($given['remarks']))
                <div class="ds-empty-state">
                    <i class="bi bi-clipboard fs-2 d-block mb-2" aria-hidden="true"></i>
                    <p class="mb-0">You have not submitted an evaluation for this group yet.</p>
                </div>
            @else
                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table per-detail-table">
                            <thead>
                                <tr>
                                    <th scope="col">S. No.</th>
                                    <th scope="col">Peer and Code</th>
                                    @foreach ($criteria as $criterion)
                                        <th scope="col" class="text-center">{{ $criterion->column_name }}</th>
                                    @endforeach
                                    <th scope="col">Your Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($peers as $peer)
                                    <tr>
                                        <td>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                        <td>
                                            <div class="per-detail-name">{{ $peer->first_name }}</div>
                                            <div class="per-detail-code">- {{ $peer->ot_code ?: 'No OT code' }}</div>
                                        </td>
                                        @foreach ($criteria as $criterion)
                                            <td class="text-center">
                                                <span class="per-score-box">{{ $fmt($given['scores'][$peer->id][$criterion->id] ?? null) }}</span>
                                            </td>
                                        @endforeach
                                        <td class="per-detail-remarks">{{ $given['remarks'][$peer->id] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if (count($reflectionFields))
        <div class="card overflow-hidden rounded-3 mb-3">
            <div class="card-body p-3 p-md-4">
                <h2 class="per-detail-heading mb-3">Your Reflections</h2>
                <hr class="mt-0 mb-3">
                @foreach ($reflectionFields as $field)
                    @php $answer = trim((string) ($given['reflections'][$field->id] ?? '')); @endphp
                    <div class="per-reflection {{ $loop->last ? '' : 'mb-3' }}">
                        <div class="per-reflection__label">{{ $field->field_label }}</div>
                        <div class="per-reflection__answer {{ $answer === '' ? 'per-reflection__answer--empty' : '' }}">{{ $answer !== '' ? $answer : 'Not answered' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="ds-form-footer mt-0">
        <a href="{{ route('peer.user_groups') }}" class="btn ds-btn-cancel">Back to my evaluations</a>
        @unless ($closedReason)
            <a href="{{ route('peer.index', ['group_id' => $group->id]) }}" class="btn ds-btn-submit">Open the form</a>
        @endunless
    </div>
</div>
@endsection
