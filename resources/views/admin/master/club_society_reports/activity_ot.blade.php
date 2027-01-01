@extends('admin.layouts.master')

@section('title', $ot->person->name . ' · Activities joined')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .rp-page .rp-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .rp-page .rp-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .rp-page .rp-stat { background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .65rem 1rem; min-width: 9rem; }
    .rp-page .rp-stat.rp-blue { background: #e8f0fe; color: #0b4ea2; }
    .rp-page .rp-num { font-size: 1.4rem; font-weight: 600; line-height: 1.2; }
    .rp-page .rp-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
    .rp-page .rp-photo { width: 64px; height: 80px; border-radius: .35rem; object-fit: cover; background: var(--bs-secondary-bg); display: inline-flex; align-items: center; justify-content: center; font-size: 1.6rem; color: var(--bs-secondary-color); flex: none; }
    .rp-page .rp-avatar { width: 28px; height: 34px; border-radius: .25rem; object-fit: cover; background: var(--bs-secondary-bg); display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); flex: none; }
    .rp-page .rp-house { display: inline-block; padding: .15rem .55rem; border-radius: .35rem; font-size: .8125rem; font-weight: 600; }
    .rp-page .rp-house-own { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .rp-page .rp-house-other { background: #e8f0fe; color: #0b4ea2; }
    /* M-13: another house's activity — light-blue row and a blue stripe on the left edge. */
    .rp-page tr.rp-other td { background: #f1f6fe; }
    .rp-page tr.rp-other td:first-child { box-shadow: inset 4px 0 0 #0b4ea2; }
    .rp-page .rp-key { display: inline-block; width: 1.4rem; height: .9rem; border: 1px solid var(--bs-border-color); vertical-align: middle; margin-right: .3rem; }
    .rp-page .rp-key.rp-key-other { background: #e8f0fe; border-color: #e8f0fe; box-shadow: inset 4px 0 0 #0b4ea2; }
    @media print { .rp-noprint { display: none !important; } }
</style>
@endpush

@section('setup_content')
@php
    $p = $ot->person;
    $filtered = ($f['orgHouse'] ?? null) || ($f['body'] ?? null) || ($f['from'] ?? null) || ($f['to'] ?? null) || ! empty($f['other']);
@endphp
<div class="container-fluid rp-page">
    <x-breadcrum title="{{ $p->name }} · Activities joined" />

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 rp-noprint">
        <a class="btn btn-outline-secondary" href="{{ $back }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Activity Participation</a>
        <div class="d-flex gap-2">
            <div class="dropdown">
                <button type="button" class="btn btn-light rp-tool dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download" aria-hidden="true"></i> Download
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('master.club.society.reports.activity.export', ['format' => 'xlsx'] + $query) }}">Excel</a></li>
                    <li><a class="dropdown-item" href="{{ route('master.club.society.reports.activity.export', ['format' => 'pdf'] + $query) }}">PDF</a></li>
                </ul>
            </div>
            <button type="button" class="btn btn-light rp-tool" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
        </div>
    </div>

    <div class="rp-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div class="d-flex gap-3">
                @if ($p->photo)<img src="{{ $p->photo }}" alt="" class="rp-photo">@else<span class="rp-photo" aria-hidden="true"><i class="bi bi-person"></i></span>@endif
                <div>
                    <h2 class="h5 fw-bold mb-1">{{ $p->name }}</h2>
                    <div class="rp-sub">{{ $p->code }} · {{ $ot->gender }} · {{ $course->short }}</div>
                    @if ($ot->house)<span class="rp-house rp-house-own mt-1">OT’s house: {{ $ot->house }} House</span>@endif
                    @foreach ($ot->posts as $post)<div class="small text-primary mt-1">{{ $post }}</div>@endforeach
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-self-start">
                <div class="rp-stat"><div class="rp-sub">Activities joined</div><div class="rp-num">{{ $ot->stats->joined }}</div></div>
                <div class="rp-stat"><div class="rp-sub">Own house’s activities</div><div class="rp-num">{{ $ot->stats->own }}</div></div>
                <div class="rp-stat rp-blue"><div class="small">Other houses’ activities</div><div class="rp-num">{{ $ot->stats->other }}</div></div>
                <div class="rp-stat"><div class="rp-sub">Clubs / Societies</div><div class="rp-num">{{ $ot->stats->bodies }}</div></div>
            </div>
        </div>
    </div>

    <div class="rp-card p-3 p-md-4">
        <form method="GET" action="{{ route('master.club.society.reports.activity.ot', ['student' => $p->pk]) }}" class="d-flex flex-wrap align-items-end gap-2 mb-3 rp-noprint">
            <input type="hidden" name="course" value="{{ $coursePk }}">
            <span class="rp-sub mb-2">Filter</span>
            <div>
                <label for="aoHouse" class="form-label small mb-0">Organising house</label>
                <select id="aoHouse" name="org_house" class="form-select" onchange="this.form.submit()">
                    <option value="">All</option>
                    @foreach ($houses as $h)
                        <option value="{{ $h->pk }}" @selected(($f['orgHouse'] ?? null) === (int) $h->pk)>{{ $h->group_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="aoBody" class="form-label small mb-0">Club / Society</label>
                <select id="aoBody" name="body" class="form-select" onchange="this.form.submit()">
                    <option value="">All</option>
                    @foreach ($societies as $b)
                        <option value="{{ $b->pk }}" @selected(($f['body'] ?? null) === $b->pk)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <span class="form-label small mb-0 d-block" id="aoPeriod">Period</span>
                <div class="d-flex align-items-center gap-1" role="group" aria-labelledby="aoPeriod">
                    <input type="date" name="from" class="form-control" value="{{ isset($f['from']) ? $f['from']->format('Y-m-d') : '' }}" aria-label="From">
                    <span aria-hidden="true">–</span>
                    <input type="date" name="to" class="form-control" value="{{ isset($f['to']) ? $f['to']->format('Y-m-d') : '' }}" aria-label="To">
                </div>
            </div>
            <div class="form-check mb-2 ms-1">
                <input class="form-check-input" type="checkbox" name="other" value="1" id="aoOther" @checked(! empty($f['other'])) onchange="this.form.submit()">
                <label class="form-check-label" for="aoOther">Only other houses’ activities</label>
            </div>
            <button type="submit" class="btn btn-primary">Apply</button>
            @if ($filtered)
                <a class="btn btn-outline-danger" href="{{ route('master.club.society.reports.activity.ot', ['student' => $p->pk, 'course' => $coursePk]) }}">Remove Filter</a>
            @endif
            <div class="ms-auto rp-sub mb-2">
                <span class="rp-key rp-key-other" aria-hidden="true"></span>Another house’s activity
                <span class="rp-key ms-3" aria-hidden="true"></span>Own house’s activity
            </div>
        </form>

        <p class="rp-sub">
            Activities {{ $p->name }} joined ({{ $ot->rows->count() }}{{ $filtered ? ' with these filters' : '' }}).
            Rows with a blue stripe were organised by another house@if ($ot->house) – {{ $p->name }} belongs to {{ $ot->house }} House@endif.
        </p>

        <div class="table-responsive">
            <table class="table align-middle mb-2">
                <thead class="table-light">
                    <tr>
                        <th scope="col">S No.</th><th scope="col">Activity</th><th scope="col">Date &amp; time</th><th scope="col">Venue</th><th scope="col">Organised by</th>
                        <th scope="col">Organiser</th><th scope="col">Organising house</th><th scope="col">OT’s house</th><th scope="col">Joined</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ot->rows as $i => $r)
                        <tr @class(['rp-other' => $r->other])>
                            <td>{{ $i + 1 }}@if ($r->other)<span class="visually-hidden"> (another house’s activity)</span>@endif</td>
                            <td>
                                <a class="fw-semibold" href="{{ route('master.society.activities.show', $r->activityPk) }}">{{ $r->title }}</a>
                                @if ($r->joinedAt)<div class="rp-sub small">Joined {{ $r->joinedAt->format('d/m/Y') }}</div>@endif
                            </td>
                            <td>{{ $r->start ? $r->start->format('d/m/Y, h:i A') : '—' }}</td>
                            <td>{{ $r->venue }}</td>
                            <td>{{ $r->body }}</td>
                            <td>
                                @if ($r->organiser)
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($r->organiser->photo)<img src="{{ $r->organiser->photo }}" alt="" class="rp-avatar">@else<span class="rp-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>@endif
                                        <div><div class="fw-semibold">{{ $r->organiser->name }}</div><div class="rp-sub small">{{ $r->organiser->position }}</div></div>
                                    </div>
                                @else
                                    —
                                @endif
                            </td>
                            <td><span class="rp-house {{ $r->other ? 'rp-house-other' : 'rp-house-own' }}">{{ $r->orgHouse }}</span></td>
                            <td>{{ $r->otHouse }}</td>
                            <td>{{ $r->how }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="rp-sub text-center py-4">No completed activity{{ $filtered ? ' with these filters' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="rp-sub small mb-0">
            Organising house is the house of the office bearer who posted and ran the activity. Joined: Request approved = the organiser approved the join request ·
            Auto-join = auto-approval was on · Added on the spot = added by the organiser on the activity day · Added by the organiser = put on the list when the activity was posted · Organiser = ran it.
        </p>
    </div>
</div>
@endsection
