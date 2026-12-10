@extends('admin.layouts.master')

@section('title', 'My Society Activities')

@include('club_society.activities._style')

@section('setup_content')
<div class="container-fluid sa-page">
    <x-breadcrum title="My Society Activities" />
    @include('club_society._your_house', ['yourHouseCourse' => $mine->course ?? null])
    <x-session_message />
    @php $waiting = $activities->filter(fn ($a) => ($pending[$a->pk] ?? 0) > 0); @endphp
    @foreach ($dayOf as $d)
        @php $until = $d->end?->copy()->addHours(\App\Services\ClubSociety\SocietyActivityService::EDIT_HOURS); @endphp
        <div class="sa-info mb-2" role="status">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <div>
                @if ($d->allowJoin && $d->joinCloseAt)Join requests for “{{ $d->title }}” closed on {{ $d->joinCloseAt->format('d/m/Y, h:i A') }} ({{ $approvedCounts[$d->pk] ?? 0 }} approved).@else “{{ $d->title }}”:@endif
                {{ $d->state === 'LIVE' ? 'The activity is on now' : 'The activity has ended' }} – you can still edit it and add OTs on the spot until {{ $until?->format('d/m/Y, h:i A') }}.
                <a href="{{ route('club.society.my_activities.edit', $d->pk) }}">Edit / Add OTs</a>
            </div>
        </div>
    @endforeach
    @foreach ($waiting as $w)
        <div class="sa-info mb-2" role="status">
            <i class="bi bi-bell-fill" aria-hidden="true"></i>
            <div>{{ $pending[$w->pk] }} {{ $pending[$w->pk] === 1 ? 'OT' : 'OTs' }} asked to join “{{ $w->title }}”.@if (! $w->autoApprove) Auto-approval is off for this activity, so please review the requests.@endif
                <a href="{{ route('club.society.my_activities.requests', $w->pk) }}">Review requests</a></div>
        </div>
    @endforeach

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        @if ($bearer->count() > 1)
            <nav class="sa-segment" aria-label="Body">
                @foreach ($bearer as $b)
                    <a href="{{ route('club.society.my_activities.index', ['body' => $b->body]) }}" class="{{ $b->body === $mine->body ? 'active' : '' }}" @if ($b->body === $mine->body) aria-current="page" @endif>{{ $b->name }}</a>
                @endforeach
            </nav>
        @else
            <span></span>
        @endif
        <a class="btn btn-primary" href="{{ route('club.society.my_activities.create', ['body' => $mine->body]) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> Post Activity</a>
    </div>

    <div class="sa-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-1">{{ $mine->name }}</h2>
                <div class="sa-sub">{{ $courseName }} · You are the {{ $mine->position }}@if ($mine->since) · since {{ \Illuminate\Support\Carbon::parse($mine->since)->format('d/m/Y') }}@endif</div>
            </div>
            <div class="text-end">
                <span class="sa-avatars" aria-hidden="true">
                    @foreach ($bearers->take(10) as $p)
                        @if ($p->photo)<img src="{{ $p->photo }}" alt="" title="{{ $p->name }}, {{ $p->position }}">@else<span title="{{ $p->name }}"><i class="bi bi-person"></i></span>@endif
                    @endforeach
                </span>
                <div class="sa-sub">{{ $bearers->count() }} office {{ $bearers->count() === 1 ? 'bearer' : 'bearers' }} can post</div>
            </div>
        </div>
        <div class="row g-2">
            <div class="col-6 col-lg-3"><div class="sa-stat"><div class="sa-sub">Activities published</div><div class="sa-num">{{ $stats->published }}</div><div class="sa-sub">{{ $stats->since ? 'Since ' . $stats->since->format('d/m/Y') : 'None yet' }}</div></div></div>
            <div class="col-6 col-lg-3"><div class="sa-stat"><div class="sa-sub">Drafts</div><div class="sa-num">{{ $stats->drafts }}</div><div class="sa-sub">Not visible to others</div></div></div>
            <div class="col-6 col-lg-3"><div class="sa-stat"><div class="sa-sub">OTs who took part</div><div class="sa-num">{{ $stats->tookPart }}</div><div class="sa-sub">Across all activities</div></div></div>
            <div class="col-6 col-lg-3"><div class="sa-stat"><div class="sa-sub">Last activity</div><div class="sa-num">{{ $stats->last && $stats->last->start ? $stats->last->start->format('d/m/Y') : '—' }}</div><div class="sa-sub text-truncate">{{ $stats->last->title ?? 'None completed yet' }}</div></div></div>
        </div>
    </div>

    <div class="sa-info mb-3">
        <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
        <div>Only elected office bearers of a club or society get this panel – Houses don’t. Published activities appear in Explore for all OTs. The main goal, plan and participant list go only to the Super Admin.</div>
    </div>

    <div class="sa-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3">Activities</h2>
        <div class="table-responsive">
            <table class="table align-middle mb-2">
                <thead class="table-light">
                    <tr><th scope="col">S No.</th><th scope="col">Activity</th><th scope="col">Date</th><th scope="col">Posted by</th><th scope="col">Took part</th><th scope="col">Status</th><th scope="col">Action</th></tr>
                </thead>
                <tbody>
                    @forelse ($activities as $a)
                        <tr @if (session('sa_saved') === $a->pk) class="table-success" @endif>
                            <td>{{ $loop->iteration }}</td>
                            <td class="fw-medium">{{ $a->title }}@if ($a->hidden) <span class="sa-tag hid ms-1">Hidden by the Super Admin</span>@endif</td>
                            <td>{{ $a->start ? $a->start->format('d/m/Y') : '—' }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if ($a->creator && $a->creator->photo)<img class="rounded-circle" style="width:28px;height:28px;object-fit:cover" src="{{ $a->creator->photo }}" alt="">@endif
                                    <span>{{ $a->creator->name ?? '' }}</span>
                                </div>
                            </td>
                            <td>@if ($a->status !== 'PUBLISHED') — @elseif ($a->allowJoin && $a->state !== 'COMPLETED') {{ ($joined[$a->pk] ?? 0) }}{{ $a->maxParticipants !== null ? ' of ' . $a->maxParticipants : '' }} <span class="sa-sub">joined</span> @else {{ $a->tookPart }} @endif</td>
                            <td>@if ($a->locked)<span class="sa-tag done" title="The creator's edit window closed {{ \App\Services\ClubSociety\SocietyActivityService::EDIT_HOURS }} hours after the end"><i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Locked</span>@else<span class="sa-tag {{ $a->status === 'DRAFT' ? 'draft' : ($a->state === 'COMPLETED' ? 'pub' : $a->tag) }}">{{ $a->state === 'COMPLETED' ? 'Published' : $a->stateLabel }}</span>@endif</td>
                            <td class="text-nowrap">
                                @php $edit = \App\Services\ClubSociety\SocietyActivityService::creatorCanEdit((object) ['status' => $a->status, 'end_at' => $a->end?->format('Y-m-d H:i:s'), 'created_by_student_pk' => $a->creatorPk], $studentPk); @endphp
                                @if ($a->status === 'DRAFT')
                                    @if ($edit)
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('club.society.my_activities.edit', $a->pk) }}">Edit</a>
                                    @else
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('club.society.my_activities.show', $a->pk) }}">View</a>
                                    @endif
                                @else
                                    @if ($a->creatorPk === $studentPk && ($pending[$a->pk] ?? 0) > 0)
                                        <a class="btn btn-sm btn-primary" href="{{ route('club.society.my_activities.requests', $a->pk) }}">Requests ({{ $pending[$a->pk] }})</a>
                                    @elseif ($a->creatorPk === $studentPk && $a->allowJoin)
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('club.society.my_activities.requests', $a->pk) }}">Requests</a>
                                    @endif
                                    @if ($edit && $dayOf->contains('pk', $a->pk))
                                        <a class="btn btn-sm btn-primary" href="{{ route('club.society.my_activities.edit', $a->pk) }}">Edit / Add OTs</a>
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('club.society.my_activities.show', $a->pk) }}">View</a>
                                    @else
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('club.society.my_activities.show', $a->pk) }}">View</a>
                                        @if ($edit)
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('club.society.my_activities.edit', $a->pk) }}">Edit</a>
                                        @endif
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center sa-sub py-4">No activity yet. Use “Post Activity” to add the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="sa-sub mb-0">Any of the {{ $bearers->count() }} office bearers can post. The office bearer who created an activity can edit it until {{ \App\Services\ClubSociety\SocietyActivityService::EDIT_HOURS }} hours after it ends; after that, ask the Super Admin.</p>
    </div>

    @if (session('sa_published'))
        @php $pub = session('sa_published'); $n = (int) $pub['participants']; @endphp
        <div class="modal fade" id="saPublished" tabindex="-1" aria-labelledby="saPublishedTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header"><h2 class="modal-title h5" id="saPublishedTitle">Activity Published</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body text-center">
                        <div class="mb-2"><i class="bi bi-check-circle-fill text-success" style="font-size:2.2rem" aria-hidden="true"></i></div>
                        <div class="fw-bold mb-2">{{ $pub['title'] }} is live</div>
                        <p class="sa-sub mb-0">All OTs can now see it in Explore Activities. The main goal, set-up{{ $n ? ' and the ' . $n . ' ' . ($n === 1 ? 'participant was' : 'participants were') : ' were' }} sent to the Super Admin only. You can add photos after the activity.</p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Close</button>
                        <a class="btn btn-primary" href="{{ $pub['url'] }}">View in Explore</a>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const published = document.getElementById('saPublished');
    if (published && window.bootstrap) { new bootstrap.Modal(published).show(); }
})();
</script>
@endpush
