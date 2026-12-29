@extends('admin.layouts.master')

@section('title', 'Other Nominations')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .ox-page .ox-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .ox-page .ox-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .ox-page .ox-group th { font-weight: 500; }
    .ox-page .ox-head td { background: #e8f0fe; font-size: .875rem; }
    .ox-page .ox-initials { width: 2rem; height: 2rem; border-radius: 50%; background: #e8f0fe; color: #0b4ea2; font-size: .75rem; font-weight: 600;
        display: inline-flex; align-items: center; justify-content: center; flex: none; }
    .ox-page .ox-source { display: inline-block; padding: .15rem .6rem; border-radius: .35rem; background: #e8f0fe; color: #0b4ea2; font-size: .8125rem; }
    .ox-page .ox-also { color: #0b4ea2; }
    .ox-page .ox-sep { color: var(--bs-border-color); margin: 0 .4rem; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid ox-page">
    <x-breadcrum title="Other Nominations" />

    @if (! $board)
        <div class="ox-card p-4 text-center ox-sub">You are not in a House of a course with a Club/ Society election yet.</div>
    @else
        @include('club_society._your_house', ['yourHouseCourse' => $coursePk])

        @if ($courses->count() > 1)
            <form method="GET" action="{{ route('club.society.other_nominations.index') }}" class="mb-3 d-flex gap-2 align-items-center">
                <label for="oxCourse" class="form-label mb-0 fw-semibold">Course</label>
                <select id="oxCourse" name="course" class="form-select w-auto" onchange="this.form.submit()">
                    @foreach ($courses as $c)
                        <option value="{{ $c->course_master_pk }}" @selected($c->course_master_pk === $coursePk)>{{ \App\Services\ClubSociety\NominationBoard::courseLabel($c->course_master_pk) }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-outline-primary">Open</button></noscript>
            </form>
        @endif

        <div class="ox-card p-3 p-md-4">
            <form method="GET" action="{{ route('club.society.other_nominations.index') }}" class="d-flex flex-wrap align-items-end gap-2 mb-2" role="search">
                <input type="hidden" name="course" value="{{ $coursePk }}">
                <span class="ox-sub mb-2">Filter</span>
                <div>
                    <label for="oxPost" class="form-label small mb-0">Post</label>
                    <select id="oxPost" name="post" class="form-select" onchange="this.form.submit()">
                        <option value="">All posts</option>
                        @foreach ($board->posts as $p)
                            <option value="{{ $p->pk }}" @selected($f['post'] === $p->pk)>{{ $p->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="oxSource" class="form-label small mb-0">Source</label>
                    <select id="oxSource" name="source" class="form-select" onchange="this.form.submit()">
                        <option value="">All</option>
                        @foreach (\App\Services\ClubSociety\OtherNominations::SOURCES as $k => $label)
                            <option value="{{ $k }}" @selected($f['source'] === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <span class="form-label small mb-0 d-block" id="oxDates">Nominated on</span>
                    <div class="d-flex align-items-center gap-1" role="group" aria-labelledby="oxDates">
                        <input type="date" name="from" class="form-control" value="{{ $f['from']?->format('Y-m-d') }}" aria-label="From">
                        <span aria-hidden="true">–</span>
                        <input type="date" name="to" class="form-control" value="{{ $f['to']?->format('Y-m-d') }}" aria-label="To">
                    </div>
                </div>
                <div>
                    <label for="oxQ" class="form-label small mb-0">Search</label>
                    <input type="search" id="oxQ" name="q" class="form-control" value="{{ $f['q'] }}" placeholder="Name or OT code" maxlength="100">
                </div>
                <button type="submit" class="btn btn-primary">Apply</button>
                @if ($f['post'] || $f['source'] || $f['from'] || $f['to'] || $f['q'] !== '')
                    <a class="btn btn-outline-danger" href="{{ route('club.society.other_nominations.index', ['course' => $coursePk]) }}">Remove Filter</a>
                @endif
                <div class="dropdown ms-auto">
                    <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Columns</button>
                    <div class="dropdown-menu dropdown-menu-end p-2" id="oxColumns">
                        @foreach (['code' => 'OT Code', 'gender' => 'Gender', 'also' => 'Also Nominated For', 'on' => 'Nominated On', 'source' => 'Source'] as $key => $label)
                            <div class="form-check"><input class="form-check-input" type="checkbox" id="oxCol{{ $key }}" data-col="{{ $key }}" checked><label class="form-check-label" for="oxCol{{ $key }}">{{ $label }}</label></div>
                        @endforeach
                    </div>
                </div>
            </form>
            <p class="ox-sub mb-3">
                Nominations in your house for {{ \App\Services\ClubSociety\NominationBoard::courseLabel($coursePk) }}
                @if ($board->openAt && $board->closeAt)
                    (nominations {{ $board->state === 'CLOSED' ? 'were' : 'are' }} open {{ $board->openAt->format('d/m/Y') }} – {{ $board->closeAt->format('d/m/Y, h:i A') }})
                @endif.
                Only submitted nominations are listed; requests still waiting for consent, declined or withdrawn are not. This list is read-only.
            </p>

            @if ($board->groups->isEmpty())
                <p class="ox-sub mb-0">Election Rules have no posts for this course yet.</p>
            @endif
            @foreach ($board->groups as $g)
                <div class="table-responsive mb-3">
                    <table class="table align-middle mb-0 ox-group">
                        <caption class="visually-hidden">Nominations for {{ $g->title }}</caption>
                        <tbody>
                            <tr class="ox-head">
                                <td colspan="7">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <div><span class="fw-semibold">Post : {{ $g->title }}</span>@if ($g->note)<span class="ox-sub ms-2">{{ $g->note }}</span>@endif</div>
                                        <div>Seats : {{ $g->seats }}<span class="ox-sep">|</span>Nominations : {{ $g->count }}@if ($g->women + $g->men)<span class="ox-sep">|</span>Women {{ $g->women }} · Men {{ $g->men }}@endif</div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                        <thead class="table-light">
                            <tr>
                                <th scope="col">S No.</th><th scope="col">Nominee</th><th scope="col" data-col="code">OT Code</th><th scope="col" data-col="gender">Gender</th>
                                <th scope="col" data-col="also">Also Nominated For</th><th scope="col" data-col="on">Nominated On</th><th scope="col" data-col="source">Source</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($g->rows as $i => $r)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td><div class="d-flex align-items-center gap-2"><span class="ox-initials" aria-hidden="true">{{ $r->initials }}</span><span>{{ $r->name }}</span></div></td>
                                    <td data-col="code">{{ $r->code }}</td>
                                    <td data-col="gender">{{ $r->gender }}</td>
                                    <td data-col="also">@if ($r->also)<span class="ox-also">{{ $r->also }}</span>@else — @endif</td>
                                    <td data-col="on">{{ $r->on?->format('d/m/Y') ?? '—' }}</td>
                                    <td data-col="source"><span class="ox-source">{{ $r->sourceLabel }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="ox-sub">No nomination{{ ($f['source'] || $f['from'] || $f['to'] || $f['q'] !== '') ? ' with these filters' : ' yet' }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    // K-12 Columns chooser: show or hide a column in every post's table.
    document.querySelectorAll('#oxColumns [data-col]').forEach(function (box) {
        box.addEventListener('change', function () {
            document.querySelectorAll('.ox-group [data-col="' + box.dataset.col + '"]').forEach(function (cell) { cell.hidden = !box.checked; });
        });
    });
})();
</script>
@endpush
