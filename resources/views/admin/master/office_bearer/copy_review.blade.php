@extends('admin.layouts.master')

@section('title', 'Review before copying')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>
    .obr-page .obr-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .obr-page .obr-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .obr-page .obr-stat { font-size: 1.5rem; font-weight: 700; }
    .obr-page .obr-chip { display: inline-flex; padding: .125rem .5rem; border-radius: 999px; font-size: .75rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); }
    .obr-page .obr-chip-ok { background: #e7f5ec; border-color: #a3d9b8; color: #146c43; }
    .obr-page .obr-chip-warn { background: #fff4e5; border-color: #ffd8a8; color: #8a4b00; }
    .obr-page .select2-container { width: 100% !important; }
</style>
@endpush

@section('setup_content')
@php
    $who = fn ($r) => $r->vacant ? 'Vacant' : $r->name . ($r->type === 'OT' ? ($r->code ? " · {$r->code}" : '') : ' · Faculty / Staff');
@endphp
<div class="container-fluid obr-page">
    <x-breadcrum title="Copy Office Bearers" />
    <x-session_message />

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="obr-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between gap-2 align-items-center">
        <div>
            <h2 class="h5 fw-bold mb-1">Review before copying</h2>
            <div class="obr-sub">{{ $review->source->short }} → {{ $review->target->short }} · enrolment checked against {{ $review->target->short }}</div>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('master.office.bearer.course', ['course' => $coursePk]) }}">Back</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="obr-card p-3"><div class="obr-sub">Total responsibilities</div><div class="obr-stat">{{ $review->total }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="obr-card p-3"><div class="obr-sub">Will be copied</div><div class="obr-stat text-success">{{ $review->copy }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="obr-card p-3"><div class="obr-sub">Not enrolled</div><div class="obr-stat text-warning">{{ $review->notEnrolled }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="obr-card p-3"><div class="obr-sub">Target course</div><div class="fw-semibold">{{ $review->target->name }}</div></div></div>
    </div>

    @if ($review->createsRules)
        <div class="alert alert-info" role="note">{{ $review->target->short }} has no Election Rules yet. They are copied from {{ $review->source->short }} with the office bearers.</div>
    @endif

    <form method="POST" action="{{ route('master.office.bearer.copy', ['course' => $coursePk]) }}">
        @csrf
        <input type="hidden" name="to" value="{{ $review->targetPk }}">
        <input type="hidden" name="ot" value="{{ $review->opts['ot'] ? 1 : 0 }}">
        <input type="hidden" name="staff" value="{{ $review->opts['staff'] ? 1 : 0 }}">
        <input type="hidden" name="publish" value="{{ $publish ? 1 : 0 }}">

        <div class="obr-card p-3 p-md-4 mb-3">
            <ul class="nav nav-pills gap-2 mb-3" role="tablist" aria-label="Filter seats">
                <li class="nav-item"><button type="button" class="nav-link active obr-tab" data-filter="all" aria-pressed="true">All ({{ $review->total }})</button></li>
                <li class="nav-item"><button type="button" class="nav-link obr-tab" data-filter="copy" aria-pressed="false">Will be copied ({{ $review->copy }})</button></li>
                <li class="nav-item"><button type="button" class="nav-link obr-tab" data-filter="attention" aria-pressed="false">Needs attention ({{ $review->attention }})</button></li>
            </ul>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th scope="col">Body</th><th scope="col">Responsibility</th><th scope="col">Office Bearer in {{ $review->source->short }}</th><th scope="col">Status</th><th scope="col">In {{ $review->target->short }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($review->rows as $r)
                            <tr class="obr-row" data-copy="{{ $r->status === 'COPY' ? 1 : 0 }}" data-attention="{{ $r->attention ? 1 : 0 }}">
                                <td>{{ $r->body }}</td>
                                <td>{{ $r->responsibility }}</td>
                                <td>{{ $who($r) }}</td>
                                <td><span class="obr-chip {{ $r->status === 'COPY' ? 'obr-chip-ok' : ($r->attention ? 'obr-chip-warn' : '') }}">{{ $r->label }}</span>
                                    @if ($r->note)<span class="d-block obr-sub mt-1">{{ $r->note }}</span>@endif</td>
                                <td style="min-width: 16rem;">
                                    @if ($r->status === 'NOT_ENROLLED')
                                        <label for="obrChoice{{ $r->pk }}" class="visually-hidden">Seat in {{ $review->target->short }}</label>
                                        <select id="obrChoice{{ $r->pk }}" name="choice[{{ $r->pk }}]" class="form-select obr-choice">
                                            <option value="VACANT">Leave seat vacant</option>
                                            @foreach ($review->options as $o)
                                                <option value="{{ $o->pk }}" @selected((string) old("choice.{$r->pk}") === (string) $o->pk)>{{ $o->name }}{{ $o->code ? ' · ' . $o->code : '' }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($r->status === 'COPY')
                                        Same office bearer
                                    @elseif ($r->status === 'NOT_IN_RULES')
                                        Not copied
                                    @else
                                        Vacant
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($publish)
            <div class="obr-card p-3 p-md-4 mb-3">
                <h3 class="h6 fw-bold">Appointment order for {{ $review->target->short }}</h3>
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label for="obrNo" class="form-label fw-semibold">Order No. <span class="text-danger">*</span></label>
                        <input type="text" id="obrNo" name="order_no" class="form-control" maxlength="100" required value="{{ old('order_no') }}">
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="obrDate" class="form-label fw-semibold">Order date <span class="text-danger">*</span></label>
                        <input type="date" id="obrDate" name="order_date" class="form-control" required value="{{ old('order_date', now('Asia/Kolkata')->toDateString()) }}">
                    </div>
                    <div class="col-12 col-md-5">
                        <label for="obrSigner" class="form-label fw-semibold">Signed by <span class="text-danger">*</span></label>
                        <select id="obrSigner" name="signed_by" class="form-select obr-employee" required data-placeholder="Search an employee">
                            @if ($signerPk)<option value="{{ $signerPk }}" selected>{{ $signer->name }}</option>@else<option value=""></option>@endif
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="obrDesig" class="form-label fw-semibold">Designation of the signing officer <span class="text-danger">*</span></label>
                        <input type="text" id="obrDesig" name="signer_designation" class="form-control" maxlength="255" required value="{{ old('signer_designation', $signer->designation ?? '') }}">
                    </div>
                    <div class="col-12">
                        <label for="obrIntro" class="form-label fw-semibold">Opening paragraph <span class="text-danger">*</span></label>
                        <textarea id="obrIntro" name="intro" class="form-control" rows="2" maxlength="3000" required>{{ old('intro', \App\Services\ClubSociety\CarryForwardService::intro($review)) }}</textarea>
                    </div>
                </div>
            </div>
        @endif

        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-primary" id="obrSubmit" data-base="{{ $review->copy }}">Copy {{ $review->copy }} Office Bearers</button>
            <span class="obr-sub">The office bearers of {{ $review->source->short }} stay as they are.</span>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        $('.obr-tab').on('click', function () {
            var f = $(this).data('filter');
            $('.obr-tab').removeClass('active').attr('aria-pressed', 'false');
            $(this).addClass('active').attr('aria-pressed', 'true');
            $('.obr-row').each(function () {
                var show = f === 'all' || (f === 'copy' && $(this).data('copy') === 1) || (f === 'attention' && $(this).data('attention') === 1);
                $(this).toggle(show);
            });
        });

        function count() {
            var n = parseInt($('#obrSubmit').data('base'), 10) + $('.obr-choice').filter(function () { return $(this).val() !== 'VACANT'; }).length;
            $('#obrSubmit').text('Copy ' + n + ' Office Bearers');
        }
        $('.obr-choice').on('change', count);
        count();

        if (!$.fn.select2) { return; }
        $('.obr-employee').select2({
            width: '100%',
            minimumInputLength: 2,
            ajax: {
                url: @json(route('master.election.draw.employees')),
                dataType: 'json',
                delay: 250,
                data: function (params) { return { q: params.term }; },
                processResults: function (data) { return data; }
            }
        });
    });
</script>
@endpush
