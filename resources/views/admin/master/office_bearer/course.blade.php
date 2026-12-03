@extends('admin.layouts.master')

@section('title', 'Office Bearers – ' . $course->short)

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>
    .obc-page .obc-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .obc-page .obc-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .obc-page .obc-chip { display: inline-flex; align-items: center; gap: .25rem; padding: .125rem .5rem; border-radius: 999px; font-size: .75rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); }
    .obc-page .obc-chip-warn { background: #fff4e5; border-color: #ffd8a8; color: #8a4b00; }
    .obc-page .obc-photo { width: 32px; height: 40px; object-fit: cover; border-radius: .25rem; }
    .obc-page .obc-nophoto { width: 32px; height: 40px; border-radius: .25rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); }
    .obc-page tr.obc-highlight > td { background: #e8f4ff; }
    .obc-page .obc-vacant { color: var(--bs-secondary-color); font-style: italic; }
    .obc-page .select2-container { width: 100% !important; }
</style>
@endpush

@php
    $d  = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
    $dt = fn ($v) => $v ? \App\Services\ClubSociety\NominationService::at($v)->format('d/m/Y, h:i A') : '—';
    $person = function ($p) {
        if (! $p || $p->vacant) {
            // Figma B5: a seat the copy left vacant says whose it was and why.
            return '<span class="d-inline-flex align-items-center"><span class="obc-nophoto me-2" aria-hidden="true"><i class="bi bi-person"></i></span>'
                . '<span><span class="obc-vacant">Seat vacant</span>'
                . (! empty($p->former) ? '<span class="d-block obc-sub">' . e($p->former) . '</span>' : '') . '</span></span>';
        }
        $img = $p->photoUrl
            ? '<img src="' . e($p->photoUrl) . '" alt="" class="obc-photo me-2" loading="lazy" width="32" height="40">'
            : '<span class="obc-nophoto me-2" aria-hidden="true"><i class="bi bi-person"></i></span>';

        return '<span class="d-inline-flex align-items-center">' . $img . '<span>' . e($p->name)
            . '<span class="d-block obc-sub">' . e($p->type === 'OT' ? ($p->code ?: 'OT') : 'Faculty / Staff') . '</span></span></span>';
    };
@endphp

@section('setup_content')
<div class="container-fluid obc-page">
    <x-breadcrum title="Office Bearers" />
    <x-session_message />

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="obc-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between gap-3 align-items-center">
        <div>
            <h2 class="h5 fw-bold mb-1">Office Bearers – {{ $course->short }}</h2>
            <div class="obc-sub">
                @if ($original)
                    <a href="{{ route('master.office.bearer.order.pdf', ['course' => $coursePk, 'order' => $original->pk]) }}">Order No. {{ $original->order_no }}</a> dated {{ $d($original->order_date) }}
                    @foreach ($corrigenda as $c) · <a href="{{ route('master.office.bearer.order.pdf', ['course' => $coursePk, 'order' => $c->pk]) }}">Corr. {{ $c->corr_no }}</a> @endforeach
                @else
                    No appointment order for this course
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="d-flex gap-2 align-items-center">
                <label for="obcCourse" class="visually-hidden">Course</label>
                <select id="obcCourse" class="form-select" onchange="window.location = this.value">
                    @foreach ($courses as $c)
                        <option value="{{ route('master.office.bearer.course', ['course' => $c->pk]) }}" @selected($c->pk === $coursePk)>{{ $c->label }}</option>
                    @endforeach
                </select>
            </div>
            <span class="obc-chip"><i class="bi bi-lock" aria-hidden="true"></i> Only Super Admin can edit</span>
            {{-- B-05: the current list of every body, with photos and contact details. --}}
            <div class="dropdown">
                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download" aria-hidden="true"></i> Download</button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="{{ route('master.office.bearer.list.export', ['course' => $coursePk, 'format' => 'pdf']) }}">PDF (with photos)</a></li>
                    <li><a class="dropdown-item" href="{{ route('master.office.bearer.list.export', ['course' => $coursePk, 'format' => 'xlsx']) }}">Excel</a></li>
                </ul>
            </div>
            <a class="btn btn-outline-primary" href="{{ route('master.office.bearer.list.export', ['course' => $coursePk, 'format' => 'print']) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Print</a>
            @if ($canEdit)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#obcCopyModal"><i class="bi bi-copy" aria-hidden="true"></i> Copy to Next Course</button>
            @endif
        </div>
    </div>

    @if ($base->copy && $base->source)
        {{-- C-08 --}}
        <div class="alert alert-primary" role="note">
            @php
                $allRows     = $bodies->flatMap(fn ($b) => $b->rows);
                $vacantSeats = $allRows->where('vacant', true)->count();
                $notIn       = $allRows->where('vacant', true)->filter(fn ($r) => $r->former)->count();
                $filled      = $allRows->count() - $vacantSeats;
            @endphp
            Copied from the {{ $base->source->short }} on {{ $d($base->copy->effective_date) }}@if ($base->by) by {{ $base->by }}@endif.
            {{ $filled }} office {{ $filled === 1 ? 'bearer' : 'bearers' }} in place;
            @if ($vacantSeats)
                {{ $vacantSeats }} {{ $vacantSeats === 1 ? 'seat is' : 'seats are' }} vacant{{ $notIn === $vacantSeats ? ' because ' . ($vacantSeats === 1 ? 'that OT is' : 'those OTs are') . ' not in ' . $course->short : '' }}; use Fill Seat to fill {{ $vacantSeats === 1 ? 'it' : 'them' }}.
            @else
                no seat is vacant.
            @endif
            Only the Super Admin can change this list.
        </div>
    @endif

    <div class="alert alert-info" role="note">
        After the order is published, only the Super Admin can change an office bearer. The old record is kept with an end date,
        every change is listed in Change History, and changes are issued together as a revised order (corrigendum).
    </div>

    @if ($canEdit && $pending->isNotEmpty())
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span>{{ $pending->count() }} {{ $pending->count() === 1 ? 'change is' : 'changes are' }} waiting for a revised order.</span>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#obcRevisedModal">Publish Revised Order</button>
        </div>
    @endif

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link {{ $tab === 'current' ? 'active' : '' }}" @if ($tab === 'current') aria-current="page" @endif href="{{ route('master.office.bearer.course', ['course' => $coursePk, 'body' => $body->pk ?? null]) }}">Current List</a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link {{ $tab === 'history' ? 'active' : '' }}" @if ($tab === 'history') aria-current="page" @endif href="{{ route('master.office.bearer.course', ['course' => $coursePk, 'tab' => 'history']) }}">
                Change History <span class="badge text-bg-secondary ms-1">{{ $changes }}</span>
            </a>
        </li>
    </ul>

    @if ($tab === 'current')
        <ul class="nav nav-pills gap-2 mb-3 flex-wrap" aria-label="Bodies">
            @foreach ($bodies as $b)
                <li class="nav-item">
                    <a class="nav-link {{ $body && $b->pk === $body->pk ? 'active' : '' }}" href="{{ route('master.office.bearer.course', ['course' => $coursePk, 'body' => $b->pk]) }}">{{ $b->name }}</a>
                </li>
            @endforeach
        </ul>

        @if ($body)
            <div class="obc-card p-3 p-md-4 mb-3">
                <h3 class="h6 fw-bold">{{ $body->name }}</h3>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">S No.</th><th scope="col">Responsibility</th><th scope="col">Office Bearer</th>
                                <th scope="col">Email</th><th scope="col">Mobile</th><th scope="col">Since</th>
                                @if ($canEdit)<th scope="col">Action</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($body->rows as $row)
                                <tr class="{{ in_array($row->pk, $highlight, true) ? 'obc-highlight' : ($row->vacant ? 'table-warning' : '') }}">
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $row->responsibility }}</td>
                                    <td>{!! $person($row) !!}</td>
                                    <td>{{ $row->vacant ? '—' : ($row->email ?: '—') }}</td>
                                    <td>{{ $row->vacant ? '—' : ($row->mobile ?: '—') }}</td>
                                    <td>{{ $d($row->since) }}</td>
                                    @if ($canEdit)
                                        <td><a class="btn btn-sm {{ $row->vacant ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('master.office.bearer.edit', ['assignment' => $row->pk]) }}">{{ $row->vacant ? 'Fill Seat' : 'Edit' }}</a></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @else
        <div class="obc-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                <h3 class="h6 fw-bold mb-0">Change History</h3>
                <div class="d-flex gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('master.office.bearer.history.export', ['course' => $coursePk, 'format' => 'pdf']) }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF</a>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('master.office.bearer.history.export', ['course' => $coursePk, 'format' => 'xlsx']) }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Excel</a>
                </div>
            </div>
            <p class="obc-sub">Entries cannot be edited or deleted.</p>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Date and time</th><th scope="col">Body · Responsibility</th><th scope="col">Change</th>
                            <th scope="col">Reason</th><th scope="col">Changed by</th><th scope="col">Order status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $h)
                            <tr>
                                <td>{{ $dt($h->changedAt) }}<span class="d-block obc-sub">Effective {{ $d($h->effective) }}</span></td>
                                @if ($h->type === 'PUBLISH')
                                    <td>All bodies</td>
                                    <td>{{ $h->typeLabel }}<span class="d-block obc-sub">{{ $h->remarks }}</span></td>
                                    <td>—</td>
                                @else
                                    <td>{{ $h->body }}<span class="d-block obc-sub">{{ $h->oldResp }}@if ($h->newResp && $h->newResp !== $h->oldResp) → {{ $h->newResp }}@endif</span></td>
                                    <td>
                                        <span class="fw-semibold d-block mb-1">{{ $h->typeLabel }}</span>
                                        <span class="d-inline-flex align-items-center gap-2 flex-wrap">{!! $person($h->old) !!} <i class="bi bi-arrow-right" aria-label="to"></i> {!! $h->type === 'ROLE_CHANGE' ? e($h->newResp) : $person($h->new) !!}</span>
                                        @if ($h->runCode)<span class="d-block obc-sub">Rank {{ $h->drawRank }} in {{ $h->runCode }}</span>@endif
                                        @if ($h->ruleCheck)<span class="d-block obc-sub">{{ $h->ruleCheck }}</span>@endif
                                    </td>
                                    <td>
                                        {{ $h->reason }}
                                        @if ($h->remarks)<span class="d-block obc-sub">{{ $h->remarks }}</span>@endif
                                        @if ($h->justification)<span class="d-block obc-sub">Justification: {{ $h->justification }}</span>@endif
                                    </td>
                                @endif
                                <td>{{ $h->changedBy }}<span class="d-block obc-sub">Super Admin</span></td>
                                <td>
                                    <span class="obc-chip {{ $h->pending ? 'obc-chip-warn' : '' }}">{{ $h->status }}</span>
                                    @if ($h->orderPk)
                                        <a class="d-block small mt-1" href="{{ route('master.office.bearer.order.pdf', ['course' => $coursePk, 'order' => $h->orderPk]) }}">PDF</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($canEdit)
        {{-- C-01 to C-03: Copy to Next Course --}}
        <div class="modal fade" id="obcCopyModal" tabindex="-1" aria-labelledby="obcCopyTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="GET" action="{{ route('master.office.bearer.copy.review', ['course' => $coursePk]) }}" class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="obcCopyTitle">Copy Office Bearers to Next Course</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @if ($targets->isEmpty())
                            <p class="mb-0">No course starts after {{ $course->short }} without office bearers of its own. Set up the next course (Phase I / Phase II) first.</p>
                        @else
                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="obcFrom">From course</label>
                                <input type="text" id="obcFrom" class="form-control" value="{{ $course->name }}" readonly>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="obcTo">To course <span class="text-danger">*</span></label>
                                <select id="obcTo" name="to" class="form-select" required>
                                    @foreach ($targets as $t)<option value="{{ $t->pk }}">{{ $t->label }}</option>@endforeach
                                </select>
                            </div>
                            <fieldset class="mb-3">
                                <legend class="form-label fw-semibold fs-6">Method <span class="text-danger">*</span></legend>
                                <div class="form-check">
                                    <input class="form-check-input obc-method" type="radio" name="method" id="obcMethodCopy" value="COPY" @checked($carryMode !== 'NEW_DRIVE')>
                                    <label class="form-check-label" for="obcMethodCopy">Copy the same office bearers</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input obc-method" type="radio" name="method" id="obcMethodNew" value="NEW_DRIVE" @checked($carryMode === 'NEW_DRIVE')>
                                    <label class="form-check-label" for="obcMethodNew">Run a new election drive</label>
                                </div>
                            </fieldset>
                            <fieldset class="obc-copy-options">
                                <legend class="form-label fw-semibold fs-6">Copy</legend>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="ot" value="1" id="obcOt" checked>
                                    <label class="form-check-label" for="obcOt">OT office bearers ({{ $counts->ot }})</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="staff" value="1" id="obcStaff" checked>
                                    <label class="form-check-label" for="obcStaff">DN/ADN and Accountant-cum-clerks ({{ $counts->staff }})</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="publish" value="1" id="obcPublish">
                                    <label class="form-check-label" for="obcPublish">Publish an appointment order for the new course after copying</label>
                                </div>
                            </fieldset>
                            <p class="obc-sub mt-3 mb-0">The next screen checks enrolment in the new course. Nothing is copied until you confirm there.</p>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        @if ($targets->isNotEmpty())<button type="submit" class="btn btn-primary">Continue</button>@endif
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($canEdit && $pending->isNotEmpty())
        {{-- B-20: Publish Revised Order confirmation --}}
        <div class="modal fade" id="obcRevisedModal" tabindex="-1" aria-labelledby="obcRevisedTitle" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <form method="POST" action="{{ route('master.office.bearer.revised', ['course' => $coursePk]) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="obcRevisedTitle">Publish Revised Order</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <dl class="row">
                            <dt class="col-4">Corrigendum No.</dt><dd class="col-8">{{ $original->order_no }} (Corr. {{ $corrigenda->count() + 1 }})</dd>
                            <dt class="col-4">Sent to</dt><dd class="col-8">All OTs and All LBSNAA (through Sargam)</dd>
                            <dt class="col-4">Original order</dt><dd class="col-8">Stays on record unchanged</dd>
                        </dl>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm align-middle">
                                <thead class="table-light"><tr><th scope="col">Body</th><th scope="col">Responsibility</th><th scope="col">Old → New</th><th scope="col">Effective</th><th scope="col">Reason</th></tr></thead>
                                <tbody>
                                    @foreach ($pending as $h)
                                        <tr>
                                            <td>{{ $h->body }}</td>
                                            <td>{{ $h->oldResp }}@if ($h->newResp && $h->newResp !== $h->oldResp) → {{ $h->newResp }}@endif</td>
                                            <td>{{ ($h->old && ! $h->old->vacant) ? $h->old->name : 'Vacant' }} → {{ $h->type === 'ROLE_CHANGE' ? $h->newResp : (($h->new && ! $h->new->vacant) ? $h->new->name : 'Vacant') }}</td>
                                            <td>{{ $d($h->effective) }}</td>
                                            <td>{{ $h->reason }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label for="obcDate" class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
                                <input type="date" id="obcDate" name="order_date" class="form-control" required value="{{ old('order_date', now('Asia/Kolkata')->toDateString()) }}">
                            </div>
                            <div class="col-12 col-md-8">
                                <label for="obcSigner" class="form-label fw-semibold">Signed by <span class="text-danger">*</span></label>
                                <select id="obcSigner" name="signed_by" class="form-select obc-employee" required data-placeholder="Search an employee">
                                    <option value="{{ $original->signed_by_employee_pk }}" selected>{{ $signer->name }}</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label for="obcDesig" class="form-label fw-semibold">Designation of the signing officer <span class="text-danger">*</span></label>
                                <input type="text" id="obcDesig" name="signer_designation" class="form-control" maxlength="255" required value="{{ old('signer_designation', $original->signer_designation) }}">
                            </div>
                        </div>
                        <p class="obc-sub mt-3 mb-0">After publishing, the revised order can't be edited.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Publish Revised Order</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        function copyMethod() { $('.obc-copy-options').toggle($('.obc-method:checked').val() !== 'NEW_DRIVE'); }
        $('.obc-method').on('change', copyMethod);
        copyMethod();

        if (!$.fn.select2) { return; }
        $('.obc-employee').select2({
            width: '100%',
            dropdownParent: $('#obcRevisedModal'),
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
