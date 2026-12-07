@extends('admin.layouts.master')

@section('title', 'Office Bearers – ' . $course->short)

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>.obc-course-pick { width: 18rem; max-width: 100%; }</style>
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
    /* Figma segmented control (tabs and body pills) and toolbar. */
    .obc-page .obc-segment { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .obc-page .obc-segment-wrap { flex-wrap: wrap; }
    .obc-page .obc-segment a { padding: .5rem 1rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); text-decoration: none; }
    .obc-page .obc-segment a.active { background: var(--bs-primary); color: #fff; }
    .obc-page .obc-segment a:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    .obc-page .obc-chip-lock { background: var(--bs-primary-bg-subtle); border-color: transparent; color: var(--bs-primary-text-emphasis); padding: .35rem .75rem; font-size: .8125rem; }
    .obc-page .obc-chip-ok { background: #e7f5ec; border-color: #a3d9b8; color: #146c43; }
    .obc-page .obc-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
    .obc-page .obc-search { width: 14rem; }
    .obc-page tr.obc-vacant-row > td { background: #fff8eb; }
    .obc-page tr.obc-vacant-row .obc-vacant { color: #8a4b00; font-style: normal; font-weight: 500; }
    .obc-page .obc-hide { display: none; }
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

    {{-- Figma A2 / A5 / B5: title and Copy to Next Course in the header. --}}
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
        @if ($canEdit)
            <button type="button" class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#obcCopyModal"><i class="bi bi-copy" aria-hidden="true"></i> Copy to Next Course</button>
        @endif
    </div>

    @if ($canEdit && $pending->isNotEmpty())
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span>{{ $pending->count() }} {{ $pending->count() === 1 ? 'change is' : 'changes are' }} waiting for a revised order.</span>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#obcRevisedModal">Publish Revised Order</button>
        </div>
    @endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="obc-segment" role="group" aria-label="View">
            <a class="{{ $tab === 'current' ? 'active' : '' }}" @if ($tab === 'current') aria-current="page" @endif href="{{ route('master.office.bearer.course', ['course' => $coursePk, 'body' => $body->pk ?? null]) }}">Current List</a>
            <a class="{{ $tab === 'history' ? 'active' : '' }}" @if ($tab === 'history') aria-current="page" @endif href="{{ route('master.office.bearer.course', ['course' => $coursePk, 'tab' => 'history']) }}">Change History ({{ $changes }})</a>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="obc-chip obc-chip-lock"><i class="bi bi-lock-fill" aria-hidden="true"></i> Only Super Admin can edit</span>
            {{-- B-05 (current list, with photos and contacts) and B-23 (the change log). --}}
            <div class="dropdown">
                <button type="button" class="btn btn-light obc-tool dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download" aria-hidden="true"></i> Download</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @if ($tab === 'current')
                        <li><a class="dropdown-item" href="{{ route('master.office.bearer.list.export', ['course' => $coursePk, 'format' => 'pdf']) }}">PDF (with photos)</a></li>
                        <li><a class="dropdown-item" href="{{ route('master.office.bearer.list.export', ['course' => $coursePk, 'format' => 'xlsx']) }}">Excel</a></li>
                    @else
                        <li><a class="dropdown-item" href="{{ route('master.office.bearer.history.export', ['course' => $coursePk, 'format' => 'pdf']) }}">Change History – PDF</a></li>
                        <li><a class="dropdown-item" href="{{ route('master.office.bearer.history.export', ['course' => $coursePk, 'format' => 'xlsx']) }}">Change History – Excel</a></li>
                    @endif
                </ul>
            </div>
            <a class="btn btn-light obc-tool" href="{{ $tab === 'current' ? route('master.office.bearer.list.export', ['course' => $coursePk, 'format' => 'print']) : route('master.office.bearer.history.export', ['course' => $coursePk, 'format' => 'pdf']) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Print</a>
        </div>
    </div>

    <div class="obc-card p-3 p-md-4 mb-3">
        {{-- Figma toolbar: course filter, Remove Filter, Columns, search. --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <label for="obcCourse" class="obc-sub mb-0">Filter</label>
                <span id="obcCourseHint" class="visually-hidden">Choosing a course opens its page.</span>
                {{-- Searchable (dropdown-search.js): Select2 fills its parent, so the wrapper sets the width. --}}
                <div class="obc-course-pick">
                    <select id="obcCourse" aria-describedby="obcCourseHint" class="form-select" data-searchable="true" data-placeholder="Search a course" onchange="window.location = this.value">
                        @foreach ($courses as $c)
                            <option value="{{ route('master.office.bearer.course', ['course' => $c->pk, 'tab' => $tab === 'history' ? 'history' : null]) }}" @selected($c->pk === $coursePk)>{{ $c->label }}</option>
                        @endforeach
                    </select>
                </div>
                <a class="btn btn-outline-danger" href="{{ route('master.office.bearer.index') }}">Remove Filter</a>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if ($tab === 'current')
                    <div class="dropdown">
                        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Columns <i class="bi bi-layout-three-columns" aria-hidden="true"></i></button>
                        <div class="dropdown-menu dropdown-menu-end p-2">
                            @foreach (['email' => 'Email', 'mobile' => 'Mobile', 'since' => 'Since'] as $key => $label)
                                <div class="form-check">
                                    <input class="form-check-input obc-col-toggle" type="checkbox" id="obcCol{{ $key }}" data-col="{{ $key }}" checked>
                                    <label class="form-check-label" for="obcCol{{ $key }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <label for="obcSearch" class="visually-hidden">Search this list</label>
                <div class="input-group obc-search">
                    <span class="input-group-text bg-white" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" id="obcSearch" class="form-control" placeholder="Search" autocomplete="off">
                </div>
            </div>
        </div>

        @if ($tab === 'current')
            @if ($base->copy && $base->source)
                {{-- C-08 --}}
                <div class="alert alert-primary d-flex gap-2" role="note">
                    <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                    <div>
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
                </div>
            @else
                <div class="alert alert-primary d-flex gap-2" role="note">
                    <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                    <div>After the order is published, only the Super Admin can change an office bearer. The old record is kept with an end date,
                        every change is listed in Change History, and changes are issued together as a revised order (corrigendum).</div>
                </div>
            @endif

            <div class="obc-segment obc-segment-wrap mb-3" role="group" aria-label="Bodies">
                @foreach ($bodies as $b)
                    <a class="{{ $body && $b->pk === $body->pk ? 'active' : '' }}" @if ($body && $b->pk === $body->pk) aria-current="page" @endif href="{{ route('master.office.bearer.course', ['course' => $coursePk, 'body' => $b->pk]) }}">{{ $b->name }}</a>
                @endforeach
            </div>

            @if ($body)
                <div class="table-responsive">
                    <table class="table align-middle mb-0 obc-table">
                        <caption class="visually-hidden">Office bearers of {{ $body->name }}</caption>
                        <thead class="table-light">
                            <tr>
                                <th scope="col">S No.</th><th scope="col">Responsibility</th><th scope="col">Office Bearer</th>
                                <th scope="col" data-col="email">Email</th><th scope="col" data-col="mobile">Mobile</th><th scope="col" data-col="since">Since</th>
                                @if ($canEdit)<th scope="col">Action</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($body->rows as $row)
                                <tr class="obc-row {{ in_array($row->pk, $highlight, true) ? 'obc-highlight' : ($row->vacant ? 'obc-vacant-row' : '') }}">
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="{{ str_starts_with($row->responsibility, 'Chief') ? 'fw-semibold' : '' }}">{{ $row->responsibility }}</td>
                                    <td>{!! $person($row) !!}</td>
                                    <td data-col="email">{{ $row->vacant ? '—' : ($row->email ?: '—') }}</td>
                                    <td data-col="mobile">{{ $row->vacant ? '—' : ($row->mobile ?: '—') }}</td>
                                    <td data-col="since">{{ $d($row->since) }}</td>
                                    @if ($canEdit)
                                        <td>
                                            <a class="btn btn-sm {{ $row->vacant ? 'btn-primary' : 'btn-outline-primary' }} text-nowrap" href="{{ route('master.office.bearer.edit', ['assignment' => $row->pk]) }}">
                                                <i class="bi {{ $row->vacant ? 'bi-plus-lg' : 'bi-pencil-fill' }}" aria-hidden="true"></i> {{ $row->vacant ? 'Fill Seat' : 'Edit' }}
                                            </a>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @else
            <div class="alert alert-primary d-flex gap-2" role="note">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>Every change made to the office bearers of the {{ $course->short }} after the order was published. Only the Super Admin can make changes. Entries can't be edited or deleted.</div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 obc-table">
                    <caption class="visually-hidden">Change History of {{ $course->short }}</caption>
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Date &amp; Time</th><th scope="col">Body · Responsibility</th><th scope="col">Change</th>
                            <th scope="col">Reason</th><th scope="col">Changed By</th><th scope="col">Order</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $h)
                            <tr class="obc-row">
                                <td>{{ \App\Services\ClubSociety\NominationService::at($h->changedAt)->format('d/m/Y') }}<span class="d-block obc-sub">{{ \App\Services\ClubSociety\NominationService::at($h->changedAt)->format('h:i A') }} · effective {{ $d($h->effective) }}</span></td>
                                @if ($h->type === 'PUBLISH')
                                    <td>All Houses, Mess &amp; Societies<span class="d-block obc-sub">All responsibilities</span></td>
                                    <td>{{ $h->typeLabel }}<span class="d-block obc-sub">{{ $h->remarks }}</span></td>
                                    <td>—</td>
                                @else
                                    <td>{{ $h->body }}<span class="d-block obc-sub">{{ $h->oldResp }}@if ($h->newResp && $h->newResp !== $h->oldResp) → {{ $h->newResp }}@endif</span></td>
                                    <td>
                                        <span class="obc-sub d-block mb-1">{{ $h->typeLabel }}</span>
                                        <span class="d-inline-flex align-items-center gap-2 flex-wrap">{!! $person($h->old) !!} <i class="bi bi-arrow-right text-primary" role="img" aria-label="to"></i> {!! $h->type === 'ROLE_CHANGE' ? e($h->newResp) : $person($h->new) !!}</span>
                                    </td>
                                    <td>
                                        {{ $h->reason }}
                                        @if ($h->remarks)<span class="d-block obc-sub">{{ $h->remarks }}</span>@endif
                                        @if ($h->runCode)<span class="d-block obc-sub">Next eligible nominee from the Stage 1 draw · Rank {{ $h->drawRank }} in {{ $h->runCode }}</span>@endif
                                        @if ($h->ruleCheck)<span class="d-block obc-sub">{{ $h->ruleCheck }}</span>@endif
                                        @if ($h->justification)<span class="d-block obc-sub">Justification: {{ $h->justification }}</span>@endif
                                    </td>
                                @endif
                                <td>{{ $h->changedBy }}<span class="d-block obc-sub">Super Admin</span></td>
                                <td>
                                    <span class="obc-chip {{ $h->pending ? 'obc-chip-warn' : 'obc-chip-ok' }}">{{ $h->status }}</span>
                                    @if ($h->orderPk)
                                        <a class="d-block small mt-1" href="{{ route('master.office.bearer.order.pdf', ['course' => $coursePk, 'order' => $h->orderPk]) }}">PDF</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="obc-sub mt-3 mb-0">Showing {{ $history->count() }} {{ $history->count() === 1 ? 'entry' : 'entries' }}. Download the log as a PDF or Excel file from Download.</p>
        @endif
    </div>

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
                            <p class="mb-0">No course can take these office bearers yet. A course is offered when it starts after {{ $course->short }}, has no office bearers of its own, and at least half of the OT office bearers of {{ $course->short }} are enrolled in it. Set up the next course (Phase I / Phase II) and its enrolment first.</p>
                        @else
                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="obcFrom">From course</label>
                                <input type="text" id="obcFrom" class="form-control" value="{{ $course->name }}" readonly>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="obcTo">To course <span class="text-danger">*</span></label>
                                <select id="obcTo" name="to" class="form-select" required aria-describedby="obcToHelp">
                                    @foreach ($targets as $t)<option value="{{ $t->pk }}">{{ $t->label }} · {{ $t->enrolled }} of {{ $t->of }} OT office bearers enrolled</option>@endforeach
                                </select>
                                <div id="obcToHelp" class="form-text">Only later courses in which at least half of these OT office bearers are enrolled are listed.</div>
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
        // Figma toolbar: show or hide columns, and search the rows on screen.
        $('.obc-col-toggle').on('change', function () {
            $('[data-col="' + $(this).data('col') + '"]').toggleClass('obc-hide', !this.checked);
        });
        $('#obcSearch').on('input', function () {
            var q = $(this).val().toLowerCase().trim();
            $('.obc-row').each(function () { $(this).toggle(q === '' || $(this).text().toLowerCase().indexOf(q) !== -1); });
        });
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
