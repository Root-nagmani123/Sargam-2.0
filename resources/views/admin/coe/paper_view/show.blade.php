{{-- COE question papers — View Question Paper (2026-12-21, design "View Question Paper").
     Every View Original / Translated Paper (faculty, Rajbhasha, COE) and the evaluating faculty's
     Answer Key open this page: the paper's facts, a card per set, Question Paper | Answer Key, and
     the selected set's paper or key. The page holds no paper: CoePaperViewer.page() asks $dataUrl
     (the screen's own JSON, which checks access, uses Rajbhasha's OTP pass and logs the view).
     Params: $paper (RajbhashaPaperService::editorRow()), $dataUrl, $subtitle, $list {label, url,
     idle?}, $keyOnly (the evaluator: the key, no paper), $showBack. Guarded like the viewer. --}}
@extends('admin.layouts.master')

@section('title', 'View Question Paper')

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page coe-qp-add coe-sets coe-qp-viewpage" id="coePaperPage">
    <x-breadcrum title="View Question Paper" :showBack="$showBack"
                 :items="['Setup', 'COE', 'Question Paper Management', ['label' => $list['label'], 'url' => $list['url']], 'View Question Paper']" />

    {{-- The paper being viewed --}}
    <div class="card rounded-3 mb-3">
        <dl class="card-body coe-qp-summary mb-0">
            <div>
                <dt>Course Name</dt>
                <dd>{{ $paper['course'] }}</dd>
            </div>
            <div>
                <dt>Examination Name</dt>
                <dd>{{ $paper['name'] }}{{ ($paper['component'] ?? '-') !== '-' ? ' — '.$paper['component'] : '' }}</dd>
            </div>
            <div>
                <dt>Term Name</dt>
                <dd>{{ $paper['term'] }}</dd>
            </div>
            <div>
                <dt>Total Marks</dt>
                <dd>{{ $paper['max_marks'] }}</dd>
            </div>
        </dl>
    </div>

    <section class="card rounded-3 coe-qp-form" id="qpvCard" aria-label="{{ $subtitle }}">
        {{-- Covers the paper while the window is not in use (screen capture tools, Alt+Tab). --}}
        <div class="coe-qp-shield" aria-hidden="true">
            <i class="bi bi-eye-slash" aria-hidden="true"></i>
            <p>The paper is hidden while this window is not in use.<br>Click here to continue.</p>
        </div>
        <div class="card-body p-3 p-md-4">
            <p class="coe-qp-viewpage__sub">
                <span>{{ $paper['code'] }} · {{ $subtitle }}</span>
                <span class="coe-viewer__badge"><i class="bi bi-shield-lock" aria-hidden="true"></i>View only</span>
            </p>
            {{-- One card per set (a paper with sets): click to show that set. --}}
            <div class="row g-3 mb-3" id="qpvSets" hidden></div>
            {{-- Question Paper | Answer Key: only where the key is shown to this viewer. --}}
            <div class="coe-qp-tabs" id="qpvTabs" role="group" aria-label="Question paper or answer key" hidden>
                <button type="button" class="is-active" data-qpv-tab="paper" aria-pressed="true">Question Paper</button>
                <button type="button" data-qpv-tab="key" aria-pressed="false">Answer Key</button>
            </div>
            <p class="coe-viewer__state" id="qpvState" role="status">Loading the question paper…</p>
            <div class="coe-viewer__stage coe-qp-viewpage__stage" id="qpvStage" hidden>
                <div class="coe-viewer__sheet" id="qpvSheet" aria-live="polite"></div>
                <div class="coe-viewer__mark" id="qpvMark" aria-hidden="true"></div>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
@include('admin.coe.partials.idle_timeout', ['screen' => $list['idle'] ?? ''])
<script src="{{ asset('js/coe-paper-viewer.js') }}?v={{ @filemtime(public_path('js/coe-paper-viewer.js')) ?: time() }}"></script>
<script>
$(function () {
    CoePaperViewer.page({
        url: @json($dataUrl),
        keyOnly: @json((bool) $keyOnly),
        startOnKey: @json((bool) ($startOnKey ?? false))
    });
});
</script>
@endpush
