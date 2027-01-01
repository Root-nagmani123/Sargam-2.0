@extends('admin.layouts.master')
@section('title', 'My Peer Ratings | Sargam')

{{-- The OT's own report, laid out like the admin's Evaluation Report detail
     (reports/show.blade.php) and reusing its .per-* classes.

     What they RECEIVED appears only once an admin shares it, and only as much as
     the admin chose to show - see PeerEvaluationForm::receivedSummary().

     Below that, the OT's OWN submission: the peers they scored, by name, and
     their reflection answers. That is their own data, so naming the peers there
     reveals nothing about who scored them.

     Reached from My Peer Evaluation, open or closed. --}}
@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    .pe-shared-bar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 0.25rem 1rem;
        padding: 0.75rem 1rem;
        border-radius: 12px;
        background: #f0edff;
        font-size: 0.75rem;
        color: #5b6270;
    }
    .pe-shared-bar__scope { font-size: 0.8125rem; font-weight: 600; color: #5c45c7; }
    .pe-tile { height: 100%; padding: 1rem; border-radius: 12px; background: #fff; }
    .pe-tile__value { font-size: 1.5rem; font-weight: 700; line-height: 1.3; color: #004384; }
    .pe-tile__label { font-size: 0.75rem; color: #667085; }
    .pe-bar { display: grid; grid-template-columns: minmax(120px, 240px) minmax(80px, 560px) auto; align-items: center; gap: 0.75rem; }
    .pe-bar + .pe-bar { margin-top: 0.75rem; }
    .pe-bar__name { font-size: 0.8125rem; }
    .pe-bar__track { height: 10px; border-radius: 5px; background: #eaebf0; overflow: hidden; }
    .pe-bar__track > span { display: block; height: 100%; border-radius: 5px; background: #5c45c7; }
    .pe-bar__value { font-size: 0.8125rem; font-weight: 600; white-space: nowrap; }
    .pe-myreport-page .pe-note { font-size: 0.8125rem; color: var(--ds-ink-muted); }
</style>
@endpush

@section('setup_content')
@php
    $fmt = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp
<div class="container-fluid pe-page per-page per-detail-page pe-myreport-page">
    <x-breadcrum :title="'My Peer Ratings'"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'My Peer Evaluation', 'url' => route('peer.user_groups')],
                     ['label' => 'My Peer Ratings', 'url' => null],
                 ]" />

    @if (! $member->is_shared)
        <div class="card ds-card mb-3">
            <div class="card-body">
                <div class="ds-empty-state">
                    <i class="bi bi-lock fs-2 d-block mb-2" aria-hidden="true"></i>
                    <h2 class="h6 fw-semibold text-body mb-1">Your peer ratings have not been shared yet</h2>
                    <p class="mb-0">You will get a notification on your dashboard when the Academy shares your results.</p>
                </div>
            </div>
        </div>
    @else
        @php
            $scope = collect(['Peer Evaluation', $group->course_name, $group->event_name, $group->group_name])->filter()->implode(' · ');
            // "Best" and "lowest" compare against each criterion's own maximum, so
            // 8 out of 10 ranks above 12 out of 20.
            $rated = $criteria->filter(fn ($c) => $averages[$c->id] !== null)
                ->map(fn ($c) => (object) [
                    'name' => $c->column_name,
                    'average' => $averages[$c->id],
                    'max' => \App\Support\PeerEvaluationForm::cellMax($c, $group),
                ])
                ->sortByDesc(fn ($c) => $c->max > 0 ? $c->average / $c->max : 0)
                ->values();
            $tiles = [
                [$overall === null ? '-' : number_format($overall, 2), 'Overall peer score'],
                [$evaluators, $evaluators === 1 ? 'Peer rated you' : 'Peers rated you'],
            ];
            if ($rated->count() > 1) {
                $tiles[] = [number_format($rated->first()->average, 2) . ' / ' . (float) $rated->first()->max, 'Best parameter · ' . $rated->first()->name];
                $tiles[] = [number_format($rated->last()->average, 2) . ' / ' . (float) $rated->last()->max, 'Lowest parameter · ' . $rated->last()->name];
            }
        @endphp

        <div class="pe-shared-bar mb-3">
            <span class="pe-shared-bar__scope">{{ $scope }}</span>
            <span>
                Shared by the Academy{{ $member->shared_at ? ' on ' . \Illuminate\Support\Carbon::parse($member->shared_at)->format('d/m/Y') : '' }}
                · Evaluator names are {{ $member->show_evaluators ? 'shown' : 'hidden' }}
            </span>
        </div>

        <div class="row g-3 mb-3">
            @foreach ($tiles as [$value, $label])
                <div class="col-6 col-lg">
                    <div class="pe-tile">
                        <div class="pe-tile__value">{{ $value }}</div>
                        <div class="pe-tile__label">{{ $label }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($evaluators === 0)
            <div class="card ds-card mb-3">
                <div class="card-body">
                    <div class="ds-empty-state">
                        <i class="bi bi-hourglass-split fs-2 d-block mb-2" aria-hidden="true"></i>
                        <p class="mb-0">No ratings yet - nobody in this group has submitted an evaluation of you.</p>
                    </div>
                </div>
            </div>
        @else
            <div class="card overflow-hidden rounded-3 mb-3">
                <div class="card-body p-3 p-md-4">
                    <h2 class="per-detail-heading mb-3">Average rating by parameter</h2>
                    @foreach ($criteria as $criterion)
                        @php
                            $average = $averages[$criterion->id];
                            $max = \App\Support\PeerEvaluationForm::cellMax($criterion, $group);
                        @endphp
                        <div class="pe-bar">
                            <span class="pe-bar__name">{{ $criterion->column_name }}</span>
                            <span class="pe-bar__track" aria-hidden="true"><span style="width: {{ $average === null || $max <= 0 ? 0 : min(100, round($average / $max * 100, 1)) }}%"></span></span>
                            <span class="pe-bar__value">{{ $average === null ? 'Not rated' : number_format($average, 2) . ' / ' . $fmt($max) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card overflow-hidden rounded-3 mb-3">
                <div class="card-body p-3 p-md-4">
                    <h2 class="per-detail-heading mb-3">Ratings you received</h2>
                    <div class="programme-dt-panel">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table per-detail-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Peer</th>
                                        @foreach ($criteria as $criterion)
                                            <th scope="col" class="text-center">{{ $criterion->column_name }}</th>
                                        @endforeach
                                        @if ($member->show_remarks)
                                            <th scope="col">Remarks</th>
                                        @endif
                                        @foreach ($receivedQuestions as $question)
                                            <th scope="col">{{ $question->field_label }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($received as $row)
                                        <tr>
                                            <td class="text-nowrap">{{ $row['peer'] }}</td>
                                            @foreach ($criteria as $criterion)
                                                <td class="text-center">{{ isset($row['scores'][$criterion->id]) ? number_format((float) $row['scores'][$criterion->id], 2) : '-' }}</td>
                                            @endforeach
                                            @if ($member->show_remarks)
                                                <td class="per-detail-remarks">{{ $row['remark'] ?? '—' }}</td>
                                            @endif
                                            @foreach ($receivedQuestions as $question)
                                                <td class="per-detail-remarks">{{ ($row['reflections'][$question->id] ?? '') ?: '—' }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @unless ($member->show_evaluators)
                        <p class="pe-note mt-3 mb-0">Ratings are shown without evaluator names. For any concern, contact the Training Induction section.</p>
                    @endunless
                </div>
            </div>
        @endif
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
