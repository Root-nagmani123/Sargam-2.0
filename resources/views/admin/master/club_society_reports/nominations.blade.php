@extends('admin.layouts.master')

@section('title', 'Reports – ' . $list->title)

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .rp-page .rp-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .rp-page .rp-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .rp-page .rp-stat { background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .85rem 1rem; height: 100%; }
    .rp-page .rp-num { font-size: 1.25rem; font-weight: 600; line-height: 1.3; }
    .rp-page .rp-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
    .rp-page .rp-avatar { width: 2rem; height: 2rem; border-radius: 50%; object-fit: cover; background: var(--bs-secondary-bg); display: inline-flex; align-items: center; justify-content: center; flex: none; }
    .rp-page .rp-chip { display: inline-block; padding: .15rem .6rem; border-radius: 999px; font-size: .8125rem; font-weight: 500; background: var(--bs-secondary-bg); color: var(--bs-secondary-color); }
    .rp-page .rp-chip-ok { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .rp-page .rp-chip-warn { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
    @media print { .rp-noprint { display: none !important; } }
</style>
@endpush

@section('setup_content')
@php
    $c = $list->cards;
    $q = array_filter(['course' => $coursePk, 'house' => $housePk, 'post' => $postPk]);
@endphp
<div class="container-fluid rp-page">
    <x-breadcrum :title="$list->title" />

    <div class="rp-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('master.club.society.reports.index', ['course' => $coursePk]) }}" class="btn btn-light rp-noprint"><i class="bi bi-arrow-left" aria-hidden="true"></i> Nomination Summary</a>
            <span class="rp-sub">Reports · {{ $list->course }}</span>
        </div>
        <div class="d-flex gap-2 rp-noprint">
            <div class="dropdown">
                <button type="button" class="btn btn-light rp-tool dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download" aria-hidden="true"></i> Download
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('master.club.society.reports.export', ['format' => 'xlsx'] + $q + ['list' => 1]) }}">Excel</a></li>
                    <li><a class="dropdown-item" href="{{ route('master.club.society.reports.export', ['format' => 'pdf'] + $q + ['list' => 1]) }}">PDF</a></li>
                </ul>
            </div>
            <button type="button" class="btn btn-light rp-tool" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
        </div>
    </div>

    <div class="rp-card p-3 p-md-4">
        <div class="alert alert-primary d-flex gap-2" role="note">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <div>
                OTs {{ $list->house ? "of {$list->house} House" : 'of all houses' }} who nominated
                {{ $list->post ? "for {$list->post->title}" : 'for any post' }} – {{ $list->course }}@if ($list->closeAt) (nominations closed {{ $list->closeAt->format('d/m/Y, h:i A') }})@endif.
                @if ($list->runCodes)
                    Result is from Stage 1 draw {{ implode(', ', $list->runCodes) }} and later changes.
                @else
                    Stage 1 has not been run yet, so there is no result.
                @endif
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6 col-xl-3">
                <div class="rp-stat">
                    <div class="rp-sub">Seats</div>
                    <div class="rp-num">{{ $c->seats }}</div>
                    <div class="rp-sub">{{ $c->seatsWhere }}</div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <div class="rp-stat">
                    <div class="rp-sub">Nominations</div>
                    <div class="rp-num @if ($c->nominations < $c->seats) text-danger @endif">{{ $c->nominations }}</div>
                    <div class="rp-sub">From {{ $c->ots }} {{ $c->ots === 1 ? 'OT' : 'OTs' }}</div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <div class="rp-stat">
                    <div class="rp-sub">Gender</div>
                    <div class="rp-num">Women {{ $c->women }} · Men {{ $c->men }}</div>
                    <div class="rp-sub">{{ $c->ruleNote ?: 'No gender rule for this list' }}</div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <div class="rp-stat">
                    <div class="rp-sub">Source</div>
                    <div class="rp-num">Self {{ $c->self }} · By OT {{ $c->peer }}</div>
                    <div class="rp-sub">DN/ADN {{ $c->dnAdn }}</div>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-2">
                <thead class="table-light">
                    <tr>
                        <th scope="col">S No.</th>
                        <th scope="col">Officer Trainee</th>
                        <th scope="col">OT Code</th>
                        <th scope="col">Gender</th>
                        @if (! $list->house)<th scope="col">House</th>@endif
                        @if (! $list->post)<th scope="col">Post</th>@endif
                        <th scope="col">Source</th>
                        <th scope="col">Also nominated for</th>
                        <th scope="col">Nominated on</th>
                        <th scope="col">Result</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $i => $r)
                        <tr>
                            <td>{{ $items->firstItem() + $i }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if ($r->photo)
                                        <img src="{{ $r->photo }}" alt="" class="rp-avatar" loading="lazy">
                                    @else
                                        <span class="rp-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>
                                    @endif
                                    <span class="fw-semibold">{{ $r->name }}</span>
                                </div>
                            </td>
                            <td>{{ $r->code ?: '—' }}</td>
                            <td>{{ $r->gender }}</td>
                            @if (! $list->house)<td>{{ $r->house }}</td>@endif
                            @if (! $list->post)<td>{{ $r->post }}</td>@endif
                            <td>{{ $r->sourceLabel }}</td>
                            <td>{{ $r->also ?: '—' }}</td>
                            <td>{{ $r->on ? $r->on->format('d/m/Y') : '—' }}</td>
                            <td>
                                <span class="rp-chip {{ $r->tone === 'ok' ? 'rp-chip-ok' : ($r->tone === 'warn' ? 'rp-chip-warn' : '') }}">{{ $r->result }}</span>
                                @if ($r->note)<div class="rp-sub small mt-1">{{ $r->note }}</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="rp-sub">No nominations.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <p class="rp-sub mb-0">Each row is one nomination. Declined, withdrawn and expired requests are not listed. Download exports the whole list in Excel or PDF.</p>
            <div class="rp-noprint">{{ $items->links() }}</div>
        </div>
    </div>
</div>
@endsection
