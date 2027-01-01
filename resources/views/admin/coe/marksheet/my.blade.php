@extends('admin.layouts.master')

@section('title', 'My Marksheet')

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
/* My Marksheet (MyMarksheetController::index): an OT's own published marksheets. */
.mym-who        { display:flex;flex-wrap:wrap;gap:6px 24px;font-size:14px;color:#475467;margin-bottom:14px; }
.mym-who strong { color:#101828; }
.mym-list       { display:grid;grid-template-columns:repeat(auto-fill, minmax(min(100%, 420px), 1fr));gap:14px; }
.mym-card       { border:1px solid var(--ds-line, #eaecf0);border-radius:12px;background:#fff;padding:16px 18px;display:flex;flex-direction:column;gap:12px; }
.mym-head       { display:flex;align-items:flex-start;justify-content:space-between;gap:10px; }
.mym-exam       { font-size:17px;font-weight:600;color:#004384;line-height:1.3; }
.mym-course     { font-size:13px;color:#667085;margin-top:2px; }
.mym-result     { border-radius:10px;padding:2px 10px;font-size:12px;font-weight:600;white-space:nowrap; }
.mym-result.is-pass { background:#ecfdf3;color:#027a48; }
.mym-result.is-fail { background:#fef3f2;color:#b42318; }
.mym-facts dt   { font-size:12px;color:#667085;font-weight:500;margin:0; }
.mym-facts dd   { font-size:14px;color:#101828;font-weight:500;margin:1px 0 8px; }
.mym-facts dd:last-child { margin-bottom:0; }
.mym-tag        { border-radius:4px;padding:1px 8px;font-size:12px;font-weight:500;background:#eef4ff;color:#004384; }
.mym-actions    { display:flex;gap:8px;justify-content:flex-end; }
.mym-empty      { text-align:center;padding:40px 16px;color:#667085; }
.mym-empty i    { font-size:32px;color:#98a2b3; }
</style>
@endpush

@section('setup_content')
@php
    $name = trim(preg_replace('/\s+/', ' ', $student->display_name
        ?: implode(' ', array_filter([$student->first_name, $student->middle_name, $student->last_name]))));
@endphp
<div class="container-fluid coe-page">
    <x-breadcrum title="My Marksheet" :showBack="false"
                 :items="['General', 'Examination Centre', 'My Marksheet']" />

    <x-session_message />

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="mym-who">
                <span>Name: <strong>{{ $name }}</strong></span>
                @if ($student->generated_OT_code)<span>OT Code: <strong>{{ $student->generated_OT_code }}</strong></span>@endif
            </div>

            @if ($sheets->isEmpty())
                <div class="mym-empty">
                    <i class="bi bi-file-earmark-text d-block mb-2" aria-hidden="true"></i>
                    <h6 class="fw-semibold mb-1">No marksheet published yet</h6>
                    <p class="mb-0 small">Your marksheet appears here, and you get a notification, once the Controller of Examinations verifies and publishes it.</p>
                </div>
            @else
                <div class="mym-list">
                    @foreach ($sheets as $s)
                        <article class="mym-card">
                            <div class="mym-head">
                                <div>
                                    <div class="mym-exam">{{ $s['examination'] }}</div>
                                    <div class="mym-course">{{ $s['course'] }}</div>
                                </div>
                                <span class="mym-result {{ ['Pass' => 'is-pass', 'Fail' => 'is-fail'][$s['result']] ?? '' }}">{{ $s['result'] }}</span>
                            </div>
                            <dl class="mym-facts mb-0">
                                <dt>Marksheet No.</dt><dd>{{ $s['number'] }}</dd>
                                <dt>Issue Date</dt><dd>{{ $s['issued'] }}</dd>
                            </dl>
                            @if ($s['reexam'])<div><span class="mym-tag">Re-exam</span></div>@endif
                            <div class="mym-actions">
                                <a href="{{ $s['url'] }}" class="btn coe-btn btn-outline-primary">
                                    <i class="bi bi-eye me-1" aria-hidden="true"></i>View
                                </a>
                                <a href="{{ $s['url'] }}?print=1" class="btn coe-btn btn-outline-primary" target="_blank" rel="noopener">
                                    <i class="bi bi-download me-1" aria-hidden="true"></i>Download
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
