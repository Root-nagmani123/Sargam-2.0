@extends('admin.layouts.master')

@section('title', 'Reports')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .rp-page .rp-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .rp-page .rp-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .rp-page .rp-stat { background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .85rem 1rem; height: 100%; }
    .rp-page .rp-stat.rp-blue { background: #e8f0fe; }
    .rp-page .rp-stat.rp-blue .rp-num, .rp-page .rp-stat.rp-blue .rp-sub { color: #0b4ea2; }
    .rp-page .rp-num { font-size: 1.5rem; font-weight: 600; line-height: 1.2; }
    .rp-page .rp-segment { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .rp-page .rp-segment a, .rp-page .rp-segment span { padding: .5rem 1.25rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); text-decoration: none; }
    .rp-page .rp-segment a.active { background: var(--bs-primary); color: #fff; }
    .rp-page .rp-segment span { color: var(--bs-secondary-color); cursor: not-allowed; }
    .rp-page .rp-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
    .rp-page .rp-avatar { width: 32px; height: 38px; border-radius: .25rem; object-fit: cover; background: var(--bs-secondary-bg); display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); flex: none; }
    .rp-page .rp-link { font-weight: 600; text-decoration: underline; }
    .rp-page .rp-chip { display: inline-block; min-width: 2rem; padding: .1rem .5rem; border-radius: .35rem; background: #e8f0fe; color: #0b4ea2; font-weight: 600; text-decoration: underline; }
    .rp-page .rp-legend { display: inline-block; min-width: 1.4rem; text-align: center; font-weight: 600; color: #0b4ea2; }
    .rp-page .rp-legend.rp-chipped { background: #e8f0fe; border-radius: .3rem; }
    @media print { .rp-noprint { display: none !important; } }
</style>
@endpush

@section('setup_content')
@php
    $q = $query;
@endphp
<div class="container-fluid rp-page">
    <x-breadcrum title="Reports" />
    <x-session_message />

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 rp-noprint">
        <div class="rp-segment" role="group" aria-label="Report">
            <a href="{{ route('master.club.society.reports.index', ['course' => $coursePk]) }}">Nomination Summary</a>
            <span title="To be specified (BRD Q-11)" aria-disabled="true">Result Summary</span>
            <a class="active" aria-current="page" href="{{ route('master.club.society.reports.activity', ['course' => $coursePk]) }}">Activity Participation</a>
        </div>
        @if ($report)
            <div class="d-flex gap-2">
                <div class="dropdown">
                    <button type="button" class="btn btn-light rp-tool dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-download" aria-hidden="true"></i> Download
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('master.club.society.reports.activity.export', ['format' => 'xlsx'] + $q) }}">Excel</a></li>
                        <li><a class="dropdown-item" href="{{ route('master.club.society.reports.activity.export', ['format' => 'pdf'] + $q) }}">PDF</a></li>
                    </ul>
                </div>
                <button type="button" class="btn btn-light rp-tool" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
            </div>
        @endif
    </div>

    <div class="rp-card p-3 p-md-4">
        <form method="GET" action="{{ route('master.club.society.reports.activity') }}" class="d-flex flex-wrap align-items-end gap-2 mb-3 rp-noprint">
            <span class="rp-sub mb-2">Filter</span>
            <div>
                <label for="apCourse" class="form-label small mb-0">Course</label>
                <select id="apCourse" name="course" class="form-select" onchange="this.form.submit()">
                    @forelse ($courses as $c)
                        <option value="{{ $c->pk }}" @selected($c->pk === $coursePk)>{{ $c->label }}</option>
                    @empty
                        <option value="">No course has Election Rules</option>
                    @endforelse
                </select>
            </div>
            @if ($report)
                <div>
                    <label for="apHouse" class="form-label small mb-0">OT's house</label>
                    <select id="apHouse" name="house" class="form-select" onchange="this.form.submit()">
                        <option value="">All houses</option>
                        @foreach ($houses as $h)
                            <option value="{{ $h->pk }}" @selected(($f['house'] ?? null) === (int) $h->pk)>{{ $h->group_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="apBody" class="form-label small mb-0">Club / Society</label>
                    <select id="apBody" name="body" class="form-select" onchange="this.form.submit()">
                        <option value="">All</option>
                        @foreach ($societies as $b)
                            <option value="{{ $b->pk }}" @selected(($f['body'] ?? null) === $b->pk)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <span class="form-label small mb-0 d-block" id="apPeriod">Period</span>
                    <div class="d-flex align-items-center gap-1" role="group" aria-labelledby="apPeriod">
                        <input type="date" name="from" class="form-control" value="{{ isset($f['from']) ? $f['from']->format('Y-m-d') : '' }}" aria-label="From">
                        <span aria-hidden="true">–</span>
                        <input type="date" name="to" class="form-control" value="{{ isset($f['to']) ? $f['to']->format('Y-m-d') : '' }}" aria-label="To">
                    </div>
                </div>
                <div class="form-check mb-2 ms-1">
                    <input class="form-check-input" type="checkbox" name="other" value="1" id="apOther" @checked(! empty($f['other'])) onchange="this.form.submit()">
                    <label class="form-check-label" for="apOther">Only OTs who joined other houses</label>
                </div>
                <button type="submit" class="btn btn-primary mb-0">Apply</button>
                @if (count($q) > 1)
                    <a class="btn btn-outline-danger" href="{{ route('master.club.society.reports.activity', ['course' => $coursePk]) }}">Remove Filter</a>
                @endif
            @endif
        </form>

        @if (! $report)
            <p class="rp-sub mb-0">No course has Election Rules yet. Set them up in Election Rules first.</p>
        @else
            @php $c = $report->cards; @endphp
            <p class="rp-sub">
                Officer Trainees of the {{ $courses->firstWhere('pk', $coursePk)->label ?? '' }} who took part in activities posted by the Officers’ Mess and the Societies (completed activities only).
                Click any number to see each activity – when the OT joined, the organiser, the venue, the OT’s house and the house that organised it.
                Organising house = the house of the office bearer who ran the activity.
            </p>

            <div class="row g-3 mb-3">
                <div class="col-12 col-md-6 col-xl-3"><div class="rp-stat">
                    <div class="rp-sub">Activities completed</div>
                    <div class="rp-num">{{ $c->activities }}</div>
                    <div class="rp-sub">{{ $c->since ? 'Since ' . $c->since->format('d/m/Y') : 'None yet' }}</div>
                </div></div>
                <div class="col-12 col-md-6 col-xl-3"><div class="rp-stat">
                    <div class="rp-sub">OTs who took part</div>
                    <div class="rp-num">{{ $c->ots }}</div>
                    <div class="rp-sub">of {{ $c->totalOts }} OTs {{ ($f['house'] ?? null) ? 'in the house' : 'in the course' }}</div>
                </div></div>
                <div class="col-12 col-md-6 col-xl-3"><div class="rp-stat">
                    <div class="rp-sub">Total participations</div>
                    <div class="rp-num">{{ $c->participations }}</div>
                    <div class="rp-sub">An OT counts once per activity</div>
                </div></div>
                <div class="col-12 col-md-6 col-xl-3"><div class="rp-stat rp-blue">
                    <div class="rp-sub">Joined another house’s activity</div>
                    <div class="rp-num">{{ $c->other }}</div>
                    <div class="rp-sub">{{ $c->otherPct }}% of participations</div>
                </div></div>
            </div>

            <p class="rp-sub mb-2">
                <span class="rp-legend text-decoration-underline">5</span> Underlined numbers open the OT’s activity list
                <span class="ms-3 rp-legend rp-chipped">3</span> Activities organised by another house (houses listed below the number)
            </p>

            <div class="table-responsive">
                <table class="table align-middle mb-2">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">S No.</th><th scope="col">Officer Trainee</th><th scope="col">OT Code</th><th scope="col">Gender</th><th scope="col">OT’s house</th>
                            <th scope="col" class="text-center">Activities joined</th><th scope="col" class="text-center">Own house’s activities</th>
                            <th scope="col" class="text-center">Other houses’ activities</th><th scope="col">Clubs / Societies</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $i => $r)
                            @php $link = route('master.club.society.reports.activity.ot', ['student' => $r->pk] + $q); @endphp
                            <tr>
                                <td>{{ $rows->firstItem() + $i }}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($r->photo)<img src="{{ $r->photo }}" alt="" class="rp-avatar">@else<span class="rp-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>@endif
                                        <span class="fw-semibold">{{ $r->name }}</span>
                                    </div>
                                </td>
                                <td>{{ $r->code }}</td>
                                <td>{{ $r->gender }}</td>
                                <td>{{ $r->house }}{{ $r->house !== '—' ? ' House' : '' }}</td>
                                <td class="text-center"><a class="rp-link" href="{{ $link }}" aria-label="{{ $r->joined }} activities joined by {{ $r->name }}">{{ $r->joined }}</a></td>
                                <td class="text-center">{{ $r->own }}</td>
                                <td class="text-center">
                                    @if ($r->other)
                                        <a class="rp-chip" href="{{ route('master.club.society.reports.activity.ot', ['student' => $r->pk, 'other' => 1] + $q) }}" aria-label="{{ $r->other }} activities of other houses joined by {{ $r->name }}">{{ $r->other }}</a>
                                        <div class="rp-sub small">{{ $r->otherBy }}</div>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td>{{ $r->bodies }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="rp-sub text-center py-4">No OT took part in a completed activity{{ count($q) > 1 ? ' with these filters' : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows->total())
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 rp-noprint">
                    <span class="rp-sub">Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} {{ $rows->total() === 1 ? 'OT' : 'OTs' }}</span>
                    {{ $rows->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
