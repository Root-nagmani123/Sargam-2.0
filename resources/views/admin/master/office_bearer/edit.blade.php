@extends('admin.layouts.master')

@section('title', 'Update Office Bearer')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>
    .obe-page .obe-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .obe-page .obe-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .obe-page .obe-photo { width: 64px; height: 80px; object-fit: cover; border-radius: .375rem; }
    .obe-page .obe-nophoto { width: 64px; height: 80px; border-radius: .375rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); display: inline-flex; align-items: center; justify-content: center; font-size: 1.5rem; color: var(--bs-secondary-color); }
    .obe-page .obe-ok { color: #146c43; }
    .obe-page .obe-bad { color: #b02a37; }
    .obe-page tr.obe-skip td { color: var(--bs-secondary-color); }
    .obe-page .select2-container { width: 100% !important; }
</style>
@endpush

@section('setup_content')
@php
    $a = $seat->a;
    $h = $seat->holder;
    $isOt = $a->person_type === 'OT';
    $action = old('action', $h->vacant ? 'REPLACE' : 'REPLACE');
    $since = $h->since ? \Illuminate\Support\Carbon::parse($h->since)->format('d/m/Y') : '—';
    $gender = ['F' => 'Female', 'M' => 'Male'][$seat->gender] ?? '—';
@endphp
<div class="container-fluid obe-page">
    <x-breadcrum title="Update Office Bearer" />
    <x-session_message />

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="obe-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0">Update Office Bearer – {{ $seat->body->name }}</h2>
            <a class="btn btn-outline-secondary" href="{{ route('master.office.bearer.course', ['course' => $seat->coursePk, 'body' => $seat->body->pk]) }}">Back to Office Bearers</a>
        </div>
        <div class="d-flex gap-3 align-items-center">
            @if ($h->photoUrl)
                <img src="{{ $h->photoUrl }}" alt="" class="obe-photo">
            @else
                <span class="obe-nophoto" aria-hidden="true"><i class="bi bi-person"></i></span>
            @endif
            <dl class="row mb-0 flex-grow-1">
                <dt class="col-5 col-md-3">Current holder</dt><dd class="col-7 col-md-9">{{ $h->vacant ? 'Vacant' : $h->name }}</dd>
                <dt class="col-5 col-md-3">Responsibility</dt><dd class="col-7 col-md-9">{{ $h->responsibility }}</dd>
                @if ($isOt)
                    <dt class="col-5 col-md-3">OT Code</dt><dd class="col-7 col-md-9">{{ $h->vacant ? '—' : ($h->code ?: '—') }}</dd>
                    <dt class="col-5 col-md-3">Gender</dt><dd class="col-7 col-md-9">{{ $h->vacant ? '—' : $gender }}</dd>
                @else
                    <dt class="col-5 col-md-3">Type</dt><dd class="col-7 col-md-9">Faculty / Staff</dd>
                @endif
                <dt class="col-5 col-md-3">Since</dt><dd class="col-7 col-md-9">{{ $since }}</dd>
            </dl>
        </div>
    </div>

    <form method="POST" action="{{ route('master.office.bearer.update', ['assignment' => $a->pk]) }}" class="obe-card p-3 p-md-4 mb-3">
        @csrf
        <fieldset class="mb-3">
            <legend class="h6 fw-bold">Action <span class="text-danger">*</span></legend>
            @foreach ($actions as $key => $label)
                @continue($key === 'REMOVE' && $h->vacant)
                <div class="form-check">
                    <input class="form-check-input obe-action" type="radio" name="action" id="obeAction{{ $key }}" value="{{ $key }}" @checked($action === $key)>
                    <label class="form-check-label" for="obeAction{{ $key }}">{{ $h->vacant && $key === 'REPLACE' ? 'Fill the seat' : $label }}</label>
                </div>
            @endforeach
        </fieldset>

        {{-- (a) Replace --}}
        <div class="obe-section mb-3" data-action="REPLACE">
            @if ($isOt)
                <h3 class="h6 fw-bold">Next eligible nominee</h3>
                @if ($suggest->run)
                    <p class="obe-sub">From the locked Stage 1 order of {{ $seat->post->title }} in {{ $seat->house->name }} (Run ID {{ $suggest->run->run_code }}).</p>
                @endif
                @if ($suggest->why)
                    <div class="alert alert-warning py-2" role="status">{{ $suggest->why }}</div>
                @endif
                @if ($suggest->list)
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle">
                            <thead class="table-light"><tr><th scope="col"><span class="visually-hidden">Choose</span></th><th scope="col">Rank</th><th scope="col">OT</th><th scope="col">Gender</th><th scope="col">Status</th><th scope="col">Rule check</th></tr></thead>
                            <tbody>
                                @foreach ($suggest->list as $c)
                                    <tr class="{{ $c->eligible ? '' : 'obe-skip' }}">
                                        <td>
                                            @if ($c->eligible)
                                                <input class="form-check-input" type="radio" name="student" id="obeStudent{{ $c->studentPk }}" value="{{ $c->studentPk }}"
                                                    @checked((string) old('student', $suggest->next->studentPk ?? '') === (string) $c->studentPk) aria-label="Choose {{ $c->name }}">
                                            @endif
                                        </td>
                                        <td>{{ $c->rank }}</td>
                                        <td><label for="obeStudent{{ $c->studentPk }}" class="mb-0">{{ $c->name }}</label> <span class="obe-sub">{{ $c->code }}</span>
                                            @if ($suggest->next && $suggest->next->studentPk === $c->studentPk)<span class="badge text-bg-primary ms-1">Suggested</span>@endif</td>
                                        <td>{{ ['F' => 'F', 'M' => 'M'][$c->gender] ?? '—' }}</td>
                                        <td>{{ $c->status }}</td>
                                        <td class="{{ $c->check->ok ? 'obe-ok' : 'obe-bad' }}">{{ $c->check->text }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <label for="obeManual" class="form-label fw-semibold">Or choose another OT{{ $seat->house ? ' of ' . $seat->house->name : '' }}</label>
                <select id="obeManual" name="manual_student" class="form-select obe-select" data-placeholder="Search an OT">
                    <option value=""></option>
                    @foreach ($manual as $m)
                        <option value="{{ $m->pk }}" data-ok="{{ $m->check->ok ? 1 : 0 }}" data-check="{{ $m->check->text }}" @selected((string) old('manual_student') === (string) $m->pk)>{{ $m->name }}{{ $m->code ? ' · ' . $m->code : '' }}{{ $m->gender ? ' · ' . $m->gender : '' }}</option>
                    @endforeach
                </select>
                <p class="obe-sub mt-1 mb-3" id="obeManualCheck" aria-live="polite"></p>

                <label for="obeJustification" class="form-label fw-semibold">Justification</label>
                <textarea id="obeJustification" name="justification" class="form-control" rows="2" maxlength="1000" aria-describedby="obeJustificationHelp">{{ old('justification') }}</textarea>
                <p id="obeJustificationHelp" class="obe-sub">Required when the choice breaks the {{ $seat->label }}.</p>
            @else
                <label for="obeEmployee" class="form-label fw-semibold">New {{ $h->responsibility }} <span class="text-danger">*</span></label>
                <select id="obeEmployee" name="employee" class="form-select obe-employee" data-placeholder="Search an employee">
                    <option value=""></option>
                </select>
                <p class="obe-sub mt-1">Chosen from the employee master.</p>
            @endif
        </div>

        {{-- (b) Change the responsibility --}}
        <div class="obe-section mb-3" data-action="ROLE_CHANGE">
            <label for="obeTarget" class="form-label fw-semibold">Swap with <span class="text-danger">*</span></label>
            <select id="obeTarget" name="target" class="form-select">
                <option value="">Choose a responsibility in {{ $seat->body->name }}</option>
                @foreach ($targets as $t)
                    <option value="{{ $t->pk }}" @selected((string) old('target') === (string) $t->pk)>{{ $t->responsibility }} – {{ $t->vacant ? 'Vacant' : $t->name }}</option>
                @endforeach
            </select>
            <p class="obe-sub mt-1">The two holders exchange responsibilities, e.g. a Steward becomes Chief Steward.</p>
        </div>

        {{-- (c) Remove --}}
        <div class="obe-section mb-3" data-action="REMOVE">
            <p class="mb-0">The seat will be shown as Vacant until it is filled.</p>
        </div>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label for="obeReason" class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
                <select id="obeReason" name="reason" class="form-select" required>
                    <option value="">Choose a reason</option>
                    @foreach ($reasons as $key => $label)
                        <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-6">
                <label for="obeEffective" class="form-label fw-semibold">Effective from <span class="text-danger">*</span></label>
                <input type="date" id="obeEffective" name="effective_date" class="form-control" required
                    min="{{ max($seat->since, substr((string) ($a->start_date ?? ''), 0, 10)) }}"
                    value="{{ old('effective_date', now('Asia/Kolkata')->toDateString()) }}">
            </div>
            <div class="col-12">
                <label for="obeRemarks" class="form-label fw-semibold">Remarks</label>
                <textarea id="obeRemarks" name="remarks" class="form-control" rows="2" maxlength="500">{{ old('remarks') }}</textarea>
            </div>
            @if ($seat->order)
                <div class="col-12">
                    <div class="form-check">
                        <input type="hidden" name="revised_order" value="0">
                        <input class="form-check-input" type="checkbox" name="revised_order" id="obeRevise" value="1" @checked(old('revised_order', $seat->rule->revised_order_on_change ? '1' : '0') === '1')>
                        <label class="form-check-label" for="obeRevise">Prepare a revised appointment order (corrigendum)</label>
                    </div>
                </div>
            @else
                <div class="col-12"><p class="obe-sub mb-0">This list was copied without an appointment order, so no revised order is prepared. The change is kept in Change History.</p></div>
            @endif
        </div>

        <div class="mt-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save</button>
            <a class="btn btn-outline-secondary" href="{{ route('master.office.bearer.course', ['course' => $seat->coursePk, 'body' => $seat->body->pk]) }}">Cancel</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        function show() {
            var action = $('.obe-action:checked').val();
            $('.obe-section').each(function () { $(this).toggle($(this).data('action') === action); });
        }
        $('.obe-action').on('change', show);
        show();

        function manualCheck() {
            var opt = $('#obeManual option:selected');
            $('#obeManualCheck').text(opt.val() ? opt.data('check') : '')
                .toggleClass('obe-bad', opt.val() !== '' && String(opt.data('ok')) === '0')
                .toggleClass('obe-ok', opt.val() !== '' && String(opt.data('ok')) === '1');
            if (opt.val()) { $('input[name="student"]').prop('checked', false); }
        }
        $('#obeManual').on('change', manualCheck);
        $('input[name="student"]').on('change', function () { $('#obeManual').val('').trigger('change'); });
        manualCheck();

        if (!$.fn.select2) { return; }
        $('.obe-select').select2({ width: '100%', allowClear: true, placeholder: $('#obeManual').data('placeholder') || '' });
        $('.obe-employee').select2({
            width: '100%',
            placeholder: $('.obe-employee').data('placeholder') || '',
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
