@extends('admin.layouts.master')

@section('title', 'Reports')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .rp-page .rp-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .rp-page .rp-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .rp-page .rp-stat { background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .85rem 1rem; height: 100%; }
    .rp-page .rp-num { font-size: 1.5rem; font-weight: 600; line-height: 1.2; }
    .rp-page .rp-segment { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .rp-page .rp-segment a, .rp-page .rp-segment span { padding: .5rem 1.25rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); text-decoration: none; }
    .rp-page .rp-segment a.active { background: var(--bs-primary); color: #fff; }
    .rp-page .rp-segment span { color: var(--bs-secondary-color); cursor: not-allowed; }
    .rp-page .rp-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
    .rp-page .rp-matrix th { font-weight: 500; font-size: .875rem; vertical-align: middle; }
    .rp-page .rp-matrix td, .rp-page .rp-matrix th.n { text-align: center; }
    .rp-page .rp-matrix td:first-child { text-align: left; }
    .rp-page .rp-matrix a { font-weight: 500; }
    .rp-page .rp-matrix a.rp-short { color: var(--bs-danger); }
    .rp-page .rp-matrix tr.rp-total td { background: var(--bs-tertiary-bg); font-weight: 600; }
    @media print { .rp-noprint { display: none !important; } .rp-page .rp-matrix a { text-decoration: none; } }
</style>
@endpush

@section('setup_content')
<div class="container-fluid rp-page">
    <x-breadcrum title="Reports" />
    <x-session_message />

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 rp-noprint">
        <div class="rp-segment" role="group" aria-label="Report">
            <a class="active" aria-current="page" href="{{ route('master.club.society.reports.index', ['course' => $coursePk]) }}">Nomination Summary</a>
            <span title="To be specified (BRD Q-11)" aria-disabled="true">Result Summary</span>
            <a href="{{ route('master.club.society.reports.activity', ['course' => $coursePk]) }}">Activity Participation</a>
        </div>
        @if ($report)
            <div class="d-flex gap-2">
                <div class="dropdown">
                    <button type="button" class="btn btn-light rp-tool dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-download" aria-hidden="true"></i> Download
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('master.club.society.reports.export', ['format' => 'xlsx', 'course' => $coursePk]) }}">Excel (table and every OT list)</a></li>
                        <li><a class="dropdown-item" href="{{ route('master.club.society.reports.export', ['format' => 'pdf', 'course' => $coursePk]) }}">PDF (table)</a></li>
                    </ul>
                </div>
                <button type="button" class="btn btn-light rp-tool" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
            </div>
        @endif
    </div>

    <div class="rp-card p-3 p-md-4">
        <form method="GET" action="{{ route('master.club.society.reports.index') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3 rp-noprint">
            <label for="rpCourse" class="rp-sub mb-0">Filter</label>
            <select id="rpCourse" name="course" class="form-select w-auto" onchange="this.form.submit()" aria-label="Course">
                @forelse ($courses as $c)
                    <option value="{{ $c->pk }}" @selected($c->pk === $coursePk)>{{ $c->label }}</option>
                @empty
                    <option value="">No course has Election Rules</option>
                @endforelse
            </select>
            <noscript><button type="submit" class="btn btn-primary">Show</button></noscript>
        </form>

        @if (! $report)
            <p class="rp-sub mb-0">No course has Election Rules yet. Set them up in Election Rules first.</p>
        @else
            @php $s = $report; $q = ['course' => $coursePk]; @endphp

            <div class="alert alert-primary d-flex gap-2" role="note">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>
                    Nominations received in each house for each post
                    @if ($s->closeAt)
                        (nominations {{ $s->state === 'CLOSED' ? 'closed' : 'close' }} {{ $s->closeAt->format('d/m/Y, h:i A') }})
                    @else
                        (no nomination window is set)
                    @endif.
                    Click any number to see the OTs who nominated, with gender, OT code, source and result. A red number means fewer nominations than seats.
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="rp-stat">
                        <div class="rp-sub">Total nominations</div>
                        <div class="rp-num">{{ $s->cards->total }}</div>
                        <div class="rp-sub">Across {{ $s->cards->houses }} {{ Str::plural('house', $s->cards->houses) }} and {{ $s->cards->postCount }} {{ Str::plural('post', $s->cards->postCount) }}</div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="rp-stat">
                        <div class="rp-sub">OTs who nominated</div>
                        <div class="rp-num">{{ $s->cards->ots }}</div>
                        <div class="rp-sub">{{ $s->cards->twoPosts }} {{ $s->cards->twoPosts === 1 ? 'OT' : 'OTs' }} nominated for 2 posts</div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="rp-stat">
                        <div class="rp-sub">Added by DN/ADN</div>
                        <div class="rp-num">{{ $s->cards->dnAdn }}</div>
                        <div class="rp-sub">{{ $s->cards->dnAdnWhere ?: ($s->cards->dnAdn ? 'To fill seats short of nominations' : 'None') }}</div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="rp-stat">
                        <div class="rp-sub">Nominated by another OT</div>
                        <div class="rp-num">{{ $s->cards->peer }}</div>
                        <div class="rp-sub">Accepted peer nominations</div>
                    </div>
                </div>
            </div>

            @if ($s->posts->isEmpty() || $s->houses->isEmpty())
                <p class="rp-sub">This course has no {{ $s->posts->isEmpty() ? 'posts in Election Rules' : 'Houses' }} yet.</p>
            @else
                <div class="table-responsive">
                    <table class="table align-middle rp-matrix mb-2">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">House</th>
                                @foreach ($s->posts as $p)
                                    <th scope="col" class="n">{{ $p->title }}<div class="rp-sub small">{{ $p->seats }} {{ $p->seats === 1 ? 'seat' : 'seats' }}</div></th>
                                @endforeach
                                <th scope="col" class="n">Total nominations</th>
                                <th scope="col" class="n">OTs who nominated</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($s->houses as $h)
                                @php $c = $s->cells[$h->pk]; @endphp
                                <tr>
                                    <td>{{ $h->name }} House</td>
                                    @foreach ($s->posts as $p)
                                        @php $n = (int) ($c->posts[$p->pk] ?? 0); @endphp
                                        <td>
                                            <a href="{{ route('master.club.society.reports.nominations', $q + ['house' => $h->pk, 'post' => $p->pk]) }}"
                                               class="{{ $n < $p->seats ? 'rp-short' : '' }}"
                                               aria-label="{{ $n }} nominations for {{ $p->title }} in {{ $h->name }} House{{ $n < $p->seats ? ', fewer than the ' . $p->seats . ' seats' : '' }}">{{ $n }}</a>
                                        </td>
                                    @endforeach
                                    <td><a href="{{ route('master.club.society.reports.nominations', $q + ['house' => $h->pk]) }}" aria-label="{{ $c->total }} nominations in {{ $h->name }} House">{{ $c->total }}</a></td>
                                    <td><a href="{{ route('master.club.society.reports.nominations', $q + ['house' => $h->pk]) }}" aria-label="{{ $c->ots }} OTs nominated in {{ $h->name }} House">{{ $c->ots }}</a></td>
                                </tr>
                            @endforeach
                            <tr class="rp-total">
                                <td>All houses</td>
                                @foreach ($s->posts as $p)
                                    <td><a href="{{ route('master.club.society.reports.nominations', $q + ['post' => $p->pk]) }}" aria-label="{{ $s->all->posts[$p->pk] ?? 0 }} nominations for {{ $p->title }} in all houses">{{ $s->all->posts[$p->pk] ?? 0 }}</a></td>
                                @endforeach
                                <td><a href="{{ route('master.club.society.reports.nominations', $q) }}" aria-label="{{ $s->all->total }} nominations in all houses">{{ $s->all->total }}</a></td>
                                <td><a href="{{ route('master.club.society.reports.nominations', $q) }}" aria-label="{{ $s->all->ots }} OTs nominated in all houses">{{ $s->all->ots }}</a></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="rp-sub mb-0">
                    Total nominations counts every post an OT nominated for (an OT can nominate for up to {{ (int) ($s->rule->max_nominations_per_ot ?? 2) }}).
                    Self, DN/ADN and accepted OT nominations are all included; declined, withdrawn and expired requests are not.
                    Download gives this table and all OT lists in Excel.
                </p>
            @endif
        @endif
    </div>
</div>
@endsection
