@extends('admin.layouts.master')

@section('title', ($member->user_name ?: 'Officer Trainee') . "'s Evaluation Report")

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid pe-page per-page per-detail-page">
    <x-breadcrum :title="($member->user_name ?: 'Officer Trainee') . chr(39) . 's Evaluation Report'"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'Setup', 'url' => null],
                     ['label' => 'FC Forms', 'url' => null],
                     ['label' => 'Peer Evaluation', 'url' => null],
                     ['label' => 'Reports', 'url' => route('admin.peer.reports.index')],
                     ['label' => 'View Report', 'url' => null],
                 ]" />

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3 pe-secondary-actions">
        <div class="dropdown">
            <button type="button" id="perdDownloadToggle" class="btn pe-export-btn dropdown-toggle"
                    data-bs-toggle="dropdown" aria-expanded="false" title="Download">
                <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="perdDownloadToggle">
                @foreach ([['csv', 'bi-filetype-csv', 'CSV'], ['excel', 'bi-file-earmark-excel', 'Excel (.xlsx)'], ['pdf', 'bi-file-earmark-pdf', 'PDF']] as [$fmt, $icon, $label])
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2"
                       href="{{ route('admin.peer.reports.export-detail', ['member' => $member->id, 'format' => $fmt]) }}">
                        <i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                    </a>
                </li>
                @endforeach
            </ul>
        </div>

        <a href="{{ route('admin.peer.reports.export-detail', ['member' => $member->id, 'format' => 'print']) }}"
           class="btn pe-export-btn" target="_blank" rel="noopener" title="Print">
            <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
        </a>
    </div>

    @php
        $shareData = \App\Models\PeerGroupMember::shareData($member, count($rows), $overallScore);
        $otName = $member->user_name ?: 'this Officer Trainee';
    @endphp
    <div class="per-share {{ $member->is_shared ? 'is-shared' : '' }} mb-3" id="perShareCard"
         data-share="{{ json_encode($shareData) }}">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
            <div>
                <h2 class="per-share__title">Share this report with {{ $otName }}{{ $member->ot_code ? ' (' . $member->ot_code . ')' : '' }}</h2>
                <p class="per-share__sub mb-0">
                    <span class="per-share__on">{{ $otName }} can see the ratings their peers gave them in “My Peer Ratings”.</span>
                    <span class="per-share__off">Only admins can see this report. {{ $otName }} sees “Results not shared yet”.</span>
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="per-share__pill per-share__on">Visible to OT</span>
                <span class="per-share__pill per-share__off">Admin only</span>
                <input type="checkbox" role="switch" class="form-check-input pe-switch" id="perShareToggle"
                       aria-label="Share this report with {{ $otName }}" @checked($member->is_shared)>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-4 mt-2">
            @foreach ([
                ['show_evaluators', 'names', 'Show evaluator names'],
                ['show_remarks', 'remarks', 'Show overall remarks'],
                ['show_reflections', 'reflections', 'Show reflection answers'],
            ] as [$flag, $key, $label])
                <label class="per-share__flag">
                    <input type="checkbox" role="switch" class="form-check-input pe-switch per-share-flag"
                           data-flag="{{ $flag }}" data-key="{{ $key }}" @checked($member->{$flag})> {{ $label }}
                </label>
            @endforeach
            <span class="per-share__note ms-md-auto" id="perShareNote">{{ $sharedNote }}</span>
        </div>
    </div>

    {{-- Report Summary --}}
    <div class="card overflow-hidden rounded-3 mb-3">
        <div class="card-body p-3 p-md-4">
            <h6 class="per-detail-heading mb-3">Report Summary</h6>
            <hr class="mt-0 mb-3">

            <div class="per-summary">
                @foreach ([
                    ['Course Name', $member->course_name ?: '-'],
                    ['Event Name',  $member->event_name ?: '-'],
                    ['Group Name',  $member->group_name ?: '-'],
                    ['OT Code',     $member->ot_code ?: '-'],
                ] as [$label, $value])
                    <div class="per-summary__cell">
                        <div class="per-summary__label">{{ $label }}</div>
                        <div class="per-summary__value">{{ $value }}</div>
                    </div>
                @endforeach

                <div class="per-summary__cell">
                    <div class="per-summary__label">Overall Peer Score</div>
                    <div class="per-summary__value per-summary__value--score">
                        {{ $overallScore === null ? '-' : number_format($overallScore, 2) }}
                    </div>
                </div>

                <div class="per-summary__cell">
                    <div class="per-summary__label">Status</div>
                    <div class="per-summary__value">
                        <span class="status-pill badge rounded-1 {{ $submitted ? 'bg-success-subtle' : 'bg-danger-subtle' }}">
                            {{ $submitted ? 'Submitted' : 'Pending' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Per-evaluator scores --}}
    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table per-detail-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Evaluator and Code</th>
                                @foreach ($criteria as $criterion)
                                    <th scope="col" class="text-center">{{ $criterion->column_name }}</th>
                                @endforeach
                                <th scope="col" class="text-center">Overall</th>
                                <th scope="col">Remarks</th>
                                @foreach ($questions as $question)
                                    <th scope="col">{{ $question->field_label }} (Reflection)</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $index => $row)
                                <tr>
                                    <td>{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td>
                                        <div class="per-detail-name">{{ $row['name'] }}</div>
                                        <div class="per-detail-code">- {{ $row['code'] ?: 'No OT code' }}</div>
                                    </td>
                                    @foreach ($criteria as $criterion)
                                        <td class="text-center">
                                            <span class="per-score-box">
                                                {{ $row['scores'][$criterion->id] === null ? '-' : number_format($row['scores'][$criterion->id], 2) }}
                                            </span>
                                        </td>
                                    @endforeach
                                    <td class="text-center">
                                        {{ $row['overall'] === null ? '-' : number_format($row['overall'], 2) }}
                                    </td>
                                    <td class="per-detail-remarks">{{ $row['remarks'] ?: '-' }}</td>
                                    @foreach ($questions as $question)
                                        <td class="per-detail-remarks">{{ ($row['reflections'][$question->id] ?? '') ?: '-' }}</td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ 4 + $criteria->count() + $questions->count() }}" class="text-center py-4 text-body-secondary">
                                        No one has evaluated this Officer Trainee yet.
                                    </td>
                                </tr>
                            @endforelse

                            @if (count($rows))
                                {{-- Average across evaluators, per criterion. --}}
                                <tr class="per-detail-average">
                                    <td colspan="2">Average</td>
                                    @foreach ($criteria as $criterion)
                                        <td class="text-center">
                                            <span class="per-score-box per-score-box--avg">
                                                {{ $averages[$criterion->id] === null ? '-' : number_format($averages[$criterion->id], 2) }}
                                            </span>
                                        </td>
                                    @endforeach
                                    <td class="text-center fw-semibold">
                                        {{ $overallScore === null ? '-' : number_format($overallScore, 2) }}
                                    </td>
                                    <td colspan="{{ 1 + $questions->count() }}"></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Reflections --}}
    {{-- The direction the rest of this page does not cover. Everything above is
         what the OT RECEIVED; these are the free-text questions THEY answered
         under the scored grid, and nothing on the admin side showed them. Every
         question in the group's scope is listed, answered or not - "asked and left
         blank" is a different fact from "never asked". --}}
    @if (count($reflections))
        <div class="card overflow-hidden rounded-3 mt-3">
            <div class="card-body p-3 p-md-4">
                <h6 class="per-detail-heading mb-3">Reflection &amp; Feedback written by {{ $otName }}</h6>
                <hr class="mt-0 mb-3">

                @foreach ($reflections as $reflection)
                    <div class="per-reflection {{ $loop->last ? '' : 'mb-3' }}">
                        <div class="per-reflection__label">{{ $reflection['label'] }}</div>
                        <div class="per-reflection__answer {{ $reflection['answer'] ? '' : 'per-reflection__answer--empty' }}">
                            {{ $reflection['answer'] ?: 'Not answered' }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>

@include('admin.forms.peer_evaluation.reports._share_modal')
@endsection

@push('scripts')
<script>
(function ($) {
    'use strict';

    $(function () {
        var $card = $('#perShareCard');
        var share = $card.data('share');

        function applied(res) {
            $card.toggleClass('is-shared', res.is_shared);
            $('#perShareToggle').prop('checked', res.is_shared);
            $('#perShareNote').text(res.shared_note);
        }

        $('#perShareToggle').on('change', function () {
            PeerShare.toggle(share, this, applied);
        });

        $('.per-share-flag').on('change', function () {
            var box = this;
            var data = {};
            data[$(box).data('flag')] = box.checked ? 1 : 0;
            PeerShare.save(share.url, data)
                .done(function () { share[$(box).data('key')] = box.checked; })
                .fail(function () { box.checked = !box.checked; });
        });
    });
})(jQuery);
</script>
@endpush
