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
    .obr-page .obr-segment { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .obr-page .obr-segment button { border: 0; padding: .5rem 1rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); }
    .obr-page .obr-segment button.active { background: var(--bs-primary); color: #fff; }
    .obr-page .obr-segment button:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    .obr-page .obr-photo { width: 32px; height: 40px; object-fit: cover; border-radius: .25rem; }
    .obr-page .obr-nophoto { width: 32px; height: 40px; border-radius: .25rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); }
    .obr-page .obr-warn-text { color: #8a4b00; }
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

    {{-- Figma B3: back arrow, title and the copy button in the header. --}}
    <div class="obr-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between gap-3 align-items-center">
        <div class="d-flex align-items-center gap-3">
            <a class="btn btn-link text-body p-0 fs-4" href="{{ route('master.office.bearer.course', ['course' => $coursePk]) }}" aria-label="Back to the office bearers of {{ $review->source->short }}"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
            <div>
                <h2 class="h4 fw-bold mb-1">Copy Office Bearers – {{ $review->source->short }} to {{ $review->target->short }}</h2>
                <div class="obr-sub">Review before copying · enrolment checked against {{ $review->target->short }}</div>
            </div>
        </div>
        <button type="submit" form="obrCopyForm" class="btn btn-primary btn-lg obr-submit" data-base="{{ $review->copy }}"><i class="bi bi-check-lg" aria-hidden="true"></i> <span class="obr-submit-text">Copy {{ $review->copy }} Office Bearers</span></button>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="obr-card p-3 h-100"><div class="obr-sub">Responsibilities in {{ $review->source->short }}</div><div class="obr-stat">{{ $review->total }}</div><div class="obr-sub">{{ $review->split['total']['ot'] }} OTs · {{ $review->split['total']['staff'] }} staff</div></div></div>
        <div class="col-6 col-lg-3"><div class="obr-card p-3 h-100"><div class="obr-sub">Will be copied</div><div class="obr-stat">{{ $review->copy }}</div><div class="obr-sub">{{ $review->split['copy']['ot'] }} OTs · {{ $review->split['copy']['staff'] }} staff (DN, ADN, clerks)</div></div></div>
        <div class="col-6 col-lg-3"><div class="obr-card p-3 h-100"><div class="obr-sub">Not enrolled in {{ $review->target->short }}</div><div class="obr-stat obr-warn-text">{{ $review->notEnrolled }}</div><div class="obr-sub">Seats left vacant after copying</div></div></div>
        <div class="col-6 col-lg-3"><div class="obr-card p-3 h-100"><div class="obr-sub">Copy to</div><div class="obr-stat">{{ $review->target->short }}</div><div class="obr-sub">{{ $review->target->name }}</div></div></div>
    </div>

    @if ($review->createsRules)
        <div class="alert alert-info d-flex gap-2" role="note"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><div>{{ $review->target->short }} has no Election Rules yet. They are copied from {{ $review->source->short }} with the office bearers.</div></div>
    @endif

    <form method="POST" id="obrCopyForm" action="{{ route('master.office.bearer.copy', ['course' => $coursePk]) }}">
        @csrf
        <input type="hidden" name="to" value="{{ $review->targetPk }}">
        <input type="hidden" name="ot" value="{{ $review->opts['ot'] ? 1 : 0 }}">
        <input type="hidden" name="staff" value="{{ $review->opts['staff'] ? 1 : 0 }}">
        <input type="hidden" name="publish" value="{{ $publish ? 1 : 0 }}">

        <div class="obr-card p-3 p-md-4 mb-3">
            @if ($review->notEnrolled)
                <div class="alert alert-warning d-flex gap-2" role="note">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <div>{{ $review->notEnrolled }} office {{ $review->notEnrolled === 1 ? 'bearer is' : 'bearers are' }} not enrolled in {{ $review->target->short }}, for example because they belong to other services.
                        Their seats will be left vacant unless you choose an OT below. You can fill them later using Fill Seat on Office Bearers.</div>
                </div>
            @endif

            <div class="obr-segment mb-3" role="group" aria-label="Filter seats">
                <button type="button" class="active obr-tab" data-filter="all" aria-pressed="true">All ({{ $review->total }})</button>
                <button type="button" class="obr-tab" data-filter="copy" aria-pressed="false">Will be copied ({{ $review->copy }})</button>
                <button type="button" class="obr-tab" data-filter="attention" aria-pressed="false">Needs attention ({{ $review->attention }})</button>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <caption class="visually-hidden">Seats of {{ $review->source->short }} and what the copy does to each</caption>
                    <thead class="table-light">
                        <tr><th scope="col">S No.</th><th scope="col">Body</th><th scope="col">Responsibility</th><th scope="col">Office Bearer</th><th scope="col">{{ $review->target->short }} enrolment</th><th scope="col">After copying</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($review->rows as $r)
                            <tr class="obr-row" data-copy="{{ $r->status === 'COPY' ? 1 : 0 }}" data-attention="{{ $r->attention ? 1 : 0 }}">
                                <td class="obr-sno">{{ $loop->iteration }}</td>
                                <td>{{ $r->body }}</td>
                                <td>{{ $r->responsibility }}</td>
                                <td>
                                    @if ($r->vacant)
                                        <span class="obr-sub fst-italic">Vacant</span>
                                    @else
                                        <span class="d-inline-flex align-items-center">
                                            @if ($r->photoUrl)
                                                <img src="{{ $r->photoUrl }}" alt="" class="obr-photo me-2" loading="lazy" width="32" height="40">
                                            @else
                                                <span class="obr-nophoto me-2" aria-hidden="true"><i class="bi bi-person"></i></span>
                                            @endif
                                            <span>{{ $r->name }}<span class="d-block obr-sub">{{ $r->type === 'OT' ? ($r->code ? 'OT Code ' . $r->code : 'OT') : 'Faculty / Staff' }}</span></span>
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    @if ($r->status === 'NOT_ENROLLED')
                                        <span class="obr-chip obr-chip-warn">Not enrolled{{ $r->service ? ' · ' . $r->service : '' }}</span>
                                        <span class="visually-hidden">{{ $r->note }}</span>
                                    @else
                                        <span class="obr-chip {{ $r->status === 'COPY' ? 'obr-chip-ok' : ($r->attention ? 'obr-chip-warn' : '') }}">{{ $r->label }}</span>
                                        @if ($r->note)<span class="d-block obr-sub mt-1">{{ $r->note }}</span>@endif
                                    @endif
                                </td>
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
            <p class="obr-sub mt-3 mb-0">Nothing is copied until you select “<span class="obr-submit-text">Copy {{ $review->copy }} Office Bearers</span>”. Copied office bearers keep their responsibility, photo, email and mobile from Sargam. The office bearers of {{ $review->source->short }} stay as they are.</p>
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
            var i = 0;
            $('.obr-row').each(function () {
                var show = f === 'all' || (f === 'copy' && $(this).data('copy') === 1) || (f === 'attention' && $(this).data('attention') === 1);
                $(this).toggle(show);
                if (show) { $(this).find('.obr-sno').text(++i); }
            });
        });

        function count() {
            var n = parseInt($('.obr-submit').data('base'), 10) + $('.obr-choice').filter(function () { return $(this).val() !== 'VACANT'; }).length;
            $('.obr-submit-text').text('Copy ' + n + ' Office Bearers');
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
