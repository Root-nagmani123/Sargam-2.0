@extends('admin.layouts.master')

@section('title', 'Society Activities')

@include('club_society.activities._style')

@section('setup_content')
<div class="container-fluid sa-page">
    <x-breadcrum title="Society Activities" />
    <x-session_message />

    @php $q = array_filter(['course' => $coursePk, 'body' => $body->pk ?? null]); @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 sa-noprint">
        <nav class="sa-segment" aria-label="View">
            <a href="{{ route('master.society.activities.index', $q) }}" class="{{ $tab === 'activities' ? 'active' : '' }}" @if ($tab === 'activities') aria-current="page" @endif>Activities{{ $coursePk ? ' (' . $total . ')' : '' }}</a>
            <a href="{{ route('master.society.activities.index', ['course' => $coursePk, 'tab' => 'summary']) }}" class="{{ $tab === 'summary' ? 'active' : '' }}" @if ($tab === 'summary') aria-current="page" @endif>Summary by Society</a>
        </nav>
        @if ($coursePk)
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="sa-lock"><i class="bi bi-lock-fill" aria-hidden="true"></i> Full details – Super Admin only</span>
                <a class="btn btn-light border" href="{{ route('master.society.activities.export', $q) }}"><i class="bi bi-download" aria-hidden="true"></i> Download</a>
                <button type="button" class="btn btn-light border" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
            </div>
        @endif
    </div>

    <div class="sa-card p-3 p-md-4">
        <form method="GET" action="{{ route('master.society.activities.index') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3 sa-noprint">
            <span class="sa-sub">Filter</span>
            <label for="saCourse" class="visually-hidden">Course</label>
            <select id="saCourse" name="course" class="form-select w-auto" onchange="this.form.submit()">
                @forelse ($courses as $c)
                    <option value="{{ $c->pk }}" @selected($c->pk === $coursePk)>{{ $c->label }}</option>
                @empty
                    <option value="">No course has Election Rules</option>
                @endforelse
            </select>
            @if ($coursePk && $tab === 'activities')
                <label for="saBody" class="visually-hidden">Club or society</label>
                <select id="saBody" name="body" class="form-select w-auto" onchange="this.form.submit()">
                    <option value="">All Clubs &amp; Societies</option>
                    @foreach ($bodies as $b)
                        <option value="{{ $b->pk }}" @selected($body && $body->pk === $b->pk)>{{ $b->name }}</option>
                    @endforeach
                </select>
                @if ($body)
                    <a class="btn btn-outline-danger" href="{{ route('master.society.activities.index', ['course' => $coursePk]) }}">Remove Filter</a>
                @endif
            @endif
            @if ($tab === 'summary')<input type="hidden" name="tab" value="summary">@endif
            <noscript><button type="submit" class="btn btn-primary">Show</button></noscript>
        </form>

        @if (! $coursePk)
            <p class="sa-sub mb-0">No course has Election Rules yet.</p>
        @else
            <div class="sa-info mb-3">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>Activities posted by elected office bearers of the Officers’ Mess and the Societies. Open an activity to see its main goal, set-up and the full list of OTs who took part – these are visible only to the Super Admin.</div>
            </div>

            @if ($tab === 'summary')
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr><th scope="col">Society</th><th scope="col" class="text-center">Activities published</th><th scope="col" class="text-center">Upcoming or live</th><th scope="col" class="text-center">OTs who took part</th><th scope="col" class="text-center">Hidden</th><th scope="col">Last activity</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($summary as $s)
                                <tr>
                                    <td class="fw-medium"><a href="{{ route('master.society.activities.index', ['course' => $coursePk, 'body' => $s->pk]) }}">{{ $s->name }}</a></td>
                                    <td class="text-center">{{ $s->published }}</td>
                                    <td class="text-center">{{ $s->upcoming }}</td>
                                    <td class="text-center">{{ $s->tookPart }}</td>
                                    <td class="text-center">{{ $s->hidden ?: '—' }}</td>
                                    <td>@if ($s->last)<a href="{{ route('master.society.activities.show', $s->last->pk) }}">{{ $s->last->title }}</a> <span class="sa-sub">· {{ $s->last->start?->format('d/m/Y') }}</span>@else <span class="sa-sub">—</span> @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="fw-semibold">
                                <td>Total</td>
                                <td class="text-center">{{ $summary->sum('published') }}</td>
                                <td class="text-center">{{ $summary->sum('upcoming') }}</td>
                                <td class="text-center">{{ $summary->sum('tookPart') }}</td>
                                <td class="text-center">{{ $summary->sum('hidden') ?: '—' }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="sa-sub mt-2 mb-0">OTs who took part counts each OT once per activity; an OT in two activities is counted twice.</p>
            @else
                <nav class="sa-segment mb-3 sa-noprint" aria-label="Filter by body">
                    <a href="{{ route('master.society.activities.index', ['course' => $coursePk]) }}" class="{{ $body ? '' : 'active' }}" @if (! $body) aria-current="page" @endif>All ({{ $total }})</a>
                    @foreach ($bodies as $b)
                        <a href="{{ route('master.society.activities.index', ['course' => $coursePk, 'body' => $b->pk]) }}" class="{{ $body && $body->pk === $b->pk ? 'active' : '' }}" @if ($body && $body->pk === $b->pk) aria-current="page" @endif>{{ $b->name }} ({{ $b->count }})</a>
                    @endforeach
                </nav>

                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr><th scope="col">S No.</th><th scope="col">Activity</th><th scope="col">Society</th><th scope="col">Conducted by</th><th scope="col">Date</th><th scope="col">Took part</th><th scope="col">Status</th><th scope="col" class="sa-noprint">Action</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($activities as $a)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="sa-cover sa-thumb {{ $a->cover ? 'has-photo' : 'sa-cat-' . $a->category }}">
                                                @if ($a->cover)<img src="{{ $a->cover }}" alt="" loading="lazy">@else<i class="bi {{ $a->icon }} sa-icon" aria-hidden="true"></i>@endif
                                            </span>
                                            <div>
                                                <div class="fw-medium">{{ $a->title }}</div>
                                                <div class="sa-sub">{{ $a->categoryLabel }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $a->body }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            @if ($a->creator && $a->creator->photo)<img class="rounded-circle" style="width:28px;height:28px;object-fit:cover" src="{{ $a->creator->photo }}" alt="">@endif
                                            <span>{{ $a->creator->name ?? '' }}@if ($a->team->count() > 1) <span class="sa-sub">+{{ $a->team->count() - 1 }}</span>@endif</span>
                                        </div>
                                    </td>
                                    <td class="text-nowrap">{{ $a->start ? $a->start->format('d/m/Y') : '—' }}</td>
                                    <td>{{ $a->tookPart }}</td>
                                    <td>
                                        @if ($a->hidden)
                                            <span class="sa-tag hid">Hidden</span>
                                        @elseif ($a->locked)
                                            <span class="sa-tag done" title="The creator's edit window closed {{ \App\Services\ClubSociety\SocietyActivityService::EDIT_HOURS }} hours after the end"><i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Locked</span>
                                        @else
                                            <span class="sa-tag {{ $a->state === 'COMPLETED' ? 'pub' : $a->tag }}">{{ $a->state === 'COMPLETED' ? 'Published' : $a->stateLabel }}</span>
                                        @endif
                                    </td>
                                    <td class="sa-noprint"><a class="btn btn-sm btn-outline-primary" href="{{ route('master.society.activities.show', $a->pk) }}"><i class="bi bi-eye" aria-hidden="true"></i> View</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center sa-sub py-4">No activity has been published{{ $body ? ' by ' . $body->name : '' }} for this course yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
