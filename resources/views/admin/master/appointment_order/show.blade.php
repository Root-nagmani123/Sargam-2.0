@extends('admin.layouts.master')

@section('title', 'Appointment Order')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>
    .ao-page .ao-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .ao-page .ao-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .ao-page .ao-sheet { max-width: 210mm; margin: 0 auto; padding: 14mm 12mm; background: #fff; box-shadow: 0 0 0 1px var(--bs-border-color), 0 .25rem 1rem rgba(0,0,0,.08); }
    .ao-page .ao-sheet img.ao-photo { width: 26px; height: 32px; object-fit: cover; }
    .ao-page .ao-sheet .ao-noimg { width: 26px; height: 32px; }
    .ao-page .select2-container { width: 100% !important; }
</style>
@endpush

@section('setup_content')
@php $dt = fn ($v) => $v ? \App\Services\ClubSociety\NominationService::at($v)->format('d/m/Y, h:i A') : '—'; @endphp
<div class="container-fluid ao-page">
    <x-breadcrum title="Appointment Order" />
    <x-session_message />

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="ao-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between gap-2 align-items-center">
        <div>
            <h2 class="h5 fw-bold mb-1">Appointment Order – {{ $course->short }}</h2>
            <div class="ao-sub">
                @if ($published)
                    Published {{ $dt($order->published_at) }} · Order No. {{ $order->order_no }} · Sent to All OTs and All LBSNAA through Sargam
                @else
                    Draft · generated from the locked draws and the staff in Election Rules
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('master.election.draw.index', ['course' => $coursePk]) }}">Back to Randomisation</a>
            @if ($order)
                <a class="btn btn-outline-primary" href="{{ route('master.election.draw.order.pdf', ['course' => $coursePk]) }}" target="_blank" rel="noopener">
                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> {{ $published ? 'Download PDF' : 'Download draft PDF' }}
                </a>
            @endif
            @if (! $published && $canEdit)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#aoPublishModal" @disabled(! $order || $blocking)>Publish</button>
            @endif
        </div>
    </div>

    @if ($published)
        <div class="alert alert-info" role="status">This order is published and can't be edited. Appointees appear under Office Bearers; changes go through Office Bearers (revised order). <a href="{{ route('master.office.bearer.course', ['course' => $coursePk]) }}" class="alert-link">Open Office Bearers</a></div>
        <div class="ao-card p-3 p-md-4 mb-3">
            <h3 class="h6 fw-bold">Change History</h3>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th scope="col">Change</th><th scope="col">Effective</th><th scope="col">Recorded</th><th scope="col">Remarks</th></tr></thead>
                    <tbody>
                        @foreach ($changes as $c)
                            <tr><td>{{ ucfirst(strtolower(str_replace('_', ' ', $c->change_type))) }}</td><td>{{ \Illuminate\Support\Carbon::parse($c->effective_date)->format('d/m/Y') }}</td><td>{{ $dt($c->changed_at) }}</td><td>{{ $c->remarks }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        @if ($blocking)
            <div class="alert alert-warning" role="alert">
                <p class="fw-semibold mb-1">The order can't be published yet:</p>
                <ul class="mb-0">@foreach ($blocking as $b)<li>{{ $b }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="ao-card p-3 p-md-4 mb-3">
            <h3 class="h6 fw-bold">Order details</h3>
            <form method="POST" action="{{ route('master.election.draw.order.save', ['course' => $coursePk]) }}">
                @csrf
                <fieldset @disabled(! $canEdit)>
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="aoNo" class="form-label fw-semibold">Order No. <span class="text-danger">*</span></label>
                            <input type="text" id="aoNo" name="order_no" class="form-control" maxlength="100" required value="{{ old('order_no', $order->order_no ?? '') }}" placeholder="e.g. A-50/21/2026-ADM">
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="aoDate" class="form-label fw-semibold">Order date <span class="text-danger">*</span></label>
                            <input type="date" id="aoDate" name="order_date" class="form-control" required value="{{ old('order_date', $order->order_date ?? '') }}">
                        </div>
                        <div class="col-12 col-md-5">
                            <label for="aoSigner" class="form-label fw-semibold">Signed by <span class="text-danger">*</span></label>
                            <select id="aoSigner" name="signed_by" class="form-select ao-employee" required data-placeholder="Search an employee">
                                <option value=""></option>
                                @if ($order)<option value="{{ $order->signed_by_employee_pk }}" selected>{{ $signer->name }}</option>@endif
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="aoDesig" class="form-label fw-semibold">Designation of the signing officer <span class="text-danger">*</span></label>
                            <input type="text" id="aoDesig" name="signer_designation" class="form-control" maxlength="255" required value="{{ old('signer_designation', $order->signer_designation ?? '') }}" placeholder="e.g. Deputy Director &amp; I/c Establishment">
                        </div>
                        <div class="col-12">
                            <label for="aoIntro" class="form-label fw-semibold">Opening paragraph <span class="text-danger">*</span></label>
                            <textarea id="aoIntro" name="intro" class="form-control" rows="3" maxlength="3000" required>{{ old('intro', $order->intro ?? $course->intro) }}</textarea>
                        </div>
                    </div>
                    @if ($canEdit)
                        <div class="mt-3"><button type="submit" class="btn btn-primary">Save details</button></div>
                    @endif
                </fieldset>
            </form>
        </div>

        <div class="ao-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                <h3 class="h6 fw-bold mb-0">Preview</h3>
                <span class="ao-sub">{{ $built->ot + $built->staff }} office bearers: {{ $built->ot }} OTs and {{ $built->staff }} staff @if ($built->vacant) · {{ $built->vacant }} vacant @endif</span>
            </div>
            <div class="ao-sheet">
                @include('admin.master.appointment_order.document', [
                    'order'  => $order ?? (object) ['order_no' => '—', 'order_date' => now()->toDateString(), 'intro' => $course->intro],
                    'signer' => $signer ?? (object) ['name' => '—', 'designation' => '—'],
                    'pdf'    => false,
                ])
            </div>
        </div>

        @if ($canEdit && $order && ! $blocking)
            {{-- Figma 12: Publish confirmation --}}
            <div class="modal fade" id="aoPublishModal" tabindex="-1" aria-labelledby="aoPublishTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="{{ route('master.election.draw.order.publish', ['course' => $coursePk]) }}" class="modal-content">
                        @csrf
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="aoPublishTitle">Publish Appointment Order</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>This publishes the appointment order for the {{ $course->name }}.</p>
                            <dl class="row mb-0">
                                <dt class="col-4">Order No.</dt><dd class="col-8">{{ $order->order_no }}</dd>
                                <dt class="col-4">Appointees</dt><dd class="col-8">{{ $built->ot + $built->staff }} office bearers: {{ $built->ot }} OTs and {{ $built->staff }} staff @if ($built->vacant); {{ $built->vacant }} seats vacant @endif</dd>
                                <dt class="col-4">Sent to</dt><dd class="col-8">All OTs and All LBSNAA (through Sargam)</dd>
                                <dt class="col-4">Signed by</dt><dd class="col-8">{{ $signer->name }}, {{ $order->signer_designation }}</dd>
                            </dl>
                            <p class="ao-sub mt-3 mb-0">After publishing, the order can't be edited. Appointees will appear under Office Bearers.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Publish</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        if (!$.fn.select2) { return; }
        $('.ao-employee').select2({
            width: '100%',
            placeholder: $('.ao-employee').data('placeholder') || '',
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
