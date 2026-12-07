@extends('admin.layouts.master')

@section('title', 'Nominations')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .on-page .on-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .on-page .on-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .on-page .on-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .2rem .65rem; border-radius: 999px;
        font-size: .8125rem; font-weight: 600; background: var(--bs-secondary-bg); }
    .on-page .on-chip-open { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .on-page .on-chip-closed { background: var(--bs-secondary-bg); color: var(--bs-secondary-color); }
    .on-page .on-chip-ok { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .on-page .on-chip-wait { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
    .on-page .on-chip-no { background: var(--bs-danger-bg-subtle); color: var(--bs-danger-text-emphasis); }
    .on-page .on-stat { border-radius: .5rem; background: var(--bs-tertiary-bg); padding: .75rem 1rem; height: 100%; }
    .on-page .on-stat .on-num { font-size: 1.25rem; font-weight: 700; }
    .on-page .on-avatar { width: 32px; height: 40px; border-radius: .25rem; object-fit: cover; background: var(--bs-secondary-bg);
        display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); flex: none; }
    .on-page .on-request { border: 1px solid var(--bs-primary-border-subtle); border-radius: .75rem; }
    .on-candidates { max-height: 18rem; overflow-y: auto; }
    .on-candidates .list-group-item.disabled { opacity: .6; }
</style>
@endpush

@section('setup_content')
@php
    $dt   = fn ($v) => $v ? \App\Services\ClubSociety\NominationService::at($v)->format('d/m/Y, h:i A') : '—';
    $d    = fn ($v) => $v ? \App\Services\ClubSociety\NominationService::at($v)->format('d/m/Y') : '—';
    $photo = function ($person) {
        if ($person && $person->photo) {
            return '<img src="' . e($person->photo) . '" alt="" class="on-avatar">';
        }
        return '<span class="on-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>';
    };
@endphp

<div class="container-fluid on-page">
    <x-breadcrum title="Nominations" />
    <x-session_message />

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! $board)
        <div class="on-card p-4">
            <h2 class="h5 fw-bold">No nominations for you right now</h2>
            <p class="on-sub mb-0">
                Nominations open for your course once the Super Admin sets its Election Rules and you are a member of a House.
                If you think your House is missing, contact your course coordinator.
            </p>
        </div>
    @else
        @php
            $b = $board;
            $courseQ = ['course' => $b->coursePk];
            // Whether an OT may nominate another OT (config club_society.ot_peer_nominations).
            $peer = \App\Services\ClubSociety\NominationService::peerNominationsOn();
            // Requests already sent stay answerable when peer nomination is off.
            $showRequests = $peer || $b->forMe->isNotEmpty();
            $statCol = 'col-md-' . (12 / (1 + (int) $showRequests + (int) $peer));
        @endphp

        @if ($courses->count() > 1)
            <form method="GET" action="{{ route('club.society.nominations.index') }}" class="mb-3 d-flex gap-2 align-items-center">
                <label for="onCourse" class="form-label mb-0 fw-semibold">Course</label>
                <span id="onCourseHint" class="visually-hidden">Choosing a course opens its page.</span>
                <select id="onCourse" aria-describedby="onCourseHint" name="course" class="form-select w-auto" onchange="this.form.submit()">
                    @foreach ($courses as $c)
                        <option value="{{ $c->course_master_pk }}" @selected($c->course_master_pk === $b->coursePk)>
                            {{ \App\Services\ClubSociety\NominationBoard::courseLabel($c->course_master_pk) }}
                        </option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-outline-primary">Open</button></noscript>
            </form>
        @endif

        <div class="d-flex justify-content-end mb-2">
            <span class="on-sub me-2 align-self-center">Your house</span>
            <span class="on-chip">{{ $b->house->house_name }}</span>
        </div>

        {{-- D-11: updates for this OT since their last visit --}}
        @foreach ($updates as $update)
            <div class="alert alert-warning py-2" role="status"><i class="bi bi-bell-fill me-1" aria-hidden="true"></i>{{ $update }}</div>
        @endforeach

        {{-- D-01: header --}}
        <div class="on-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <h2 class="h5 fw-bold mb-1">Self-nomination for Houses, Clubs &amp; Societies – {{ $b->courseName }}</h2>
                    <p class="on-sub mb-0">
                        @if ($b->openAt)
                            Nominations open {{ $dt($b->openAt) }} to {{ $dt($b->closeAt) }}
                        @else
                            The nomination window has not been set yet.
                        @endif
                    </p>
                </div>
                <div>
                    @switch($b->state)
                        @case('OPEN')
                            <span class="on-chip on-chip-open">Open · closes in {{ $b->closesIn }}</span>
                            @break
                        @case('UPCOMING')
                            <span class="on-chip">Opens {{ $dt($b->openAt) }}</span>
                            @break
                        @case('CLOSED')
                            <span class="on-chip on-chip-closed">Closed</span>
                            @break
                        @default
                            <span class="on-chip on-chip-closed">Not scheduled</span>
                    @endswitch
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-12 {{ $statCol }}">
                    <div class="on-stat">
                        <div class="on-sub">Your nominations</div>
                        <div class="on-num">{{ $b->used }} of {{ $b->limit }}</div>
                        <div class="on-sub">{{ $b->usedPosts->isEmpty() ? "You haven't been nominated yet" : $b->usedPosts->implode(', ') }}</div>
                    </div>
                </div>
                @if ($showRequests)
                <div class="col-12 {{ $statCol }}">
                    <div class="on-stat">
                        <div class="on-sub">Requests for you</div>
                        <div class="on-num">{{ $b->pendingForMe }}</div>
                        <div class="on-sub">{{ $b->pendingForMe ? 'Respond by ' . $dt($b->closeAt) : 'Nothing to respond to' }}</div>
                    </div>
                </div>
                @endif
                @if ($peer)
                <div class="col-12 {{ $statCol }}">
                    <div class="on-stat">
                        <div class="on-sub">Nominated by you</div>
                        <div class="on-num">{{ $b->byMe->count() }}</div>
                        <div class="on-sub">{{ $b->byMeSummary }}</div>
                    </div>
                </div>
                @endif
            </div>
        </div>

        <div class="alert alert-primary d-flex gap-2" role="note">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <div>
                @if ($peer)
                You can be nominated for up to {{ $b->limit }} posts in your house – this includes nominations by other OTs that you
                accept. You can also nominate other OTs of your house; their nomination is submitted only after they accept.
                @else
                You can nominate yourself for up to {{ $b->limit }} posts in your house.
                @endif
            </div>
        </div>

        @if (! $b->open)
            <p class="on-sub">
                <i class="bi bi-lock" aria-hidden="true"></i>
                {{ $b->state === 'UPCOMING' ? 'Nominations have not opened yet.' : 'Nominations are closed.' }}
                This screen is read-only.
            </p>
        @endif

        {{-- D-02: tabs --}}
        @php
            $tabs = [
                'posts'  => 'Posts',
                'mine'   => 'My Nominations (' . $b->used . ')',
                'by-me'  => 'Nominated by Me (' . $b->byMe->count() . ')',
                'for-me' => 'Requests for Me (' . $b->pendingForMe . ')',
            ];
            if (! $peer) {
                unset($tabs['by-me']);
            }
            if (! $showRequests) {
                unset($tabs['for-me']);
            }
        @endphp
        <div class="on-card p-3 p-md-4">
            <ul class="nav nav-pills gap-2 mb-3" role="tablist">
                @foreach ($tabs as $key => $label)
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link @if ($tab === $key) active @endif" id="tab-{{ $key }}"
                                data-bs-toggle="tab" data-bs-target="#pane-{{ $key }}" role="tab"
                                aria-controls="pane-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    </li>
                @endforeach
            </ul>

            <div class="tab-content">
                {{-- D-03: Posts --}}
                <div class="tab-pane fade @if ($tab === 'posts') show active @endif" id="pane-posts" role="tabpanel" aria-labelledby="tab-posts">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr><th scope="col">S No.</th><th scope="col">Post</th><th scope="col">Seats in your house</th><th scope="col">Your status</th><th scope="col">Action</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($b->posts as $i => $post)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td class="fw-semibold">{{ $post->title }}</td>
                                        <td>{{ $post->seats }}</td>
                                        <td>
                                            @if ($post->status)
                                                <span class="on-chip on-chip-ok">{{ $post->status }}</span>
                                            @elseif ($post->hasRequest)
                                                <span class="on-chip on-chip-wait">Request waiting for you</span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>
                                            @if ($post->nomination)
                                                @if ($b->open && $post->nomination->source !== 'DN_ADN')
                                                    <form method="POST" action="{{ route('club.society.nominations.withdraw', ['nominationPk' => $post->nomination->pk]) }}"
                                                          class="d-inline" onsubmit="return confirm('Withdraw your nomination for {{ e($post->title) }}?');">
                                                        @csrf
                                                        <button class="btn btn-sm btn-outline-danger">Withdraw</button>
                                                    </form>
                                                @endif
                                            @elseif ($b->open)
                                                <button type="button" class="btn btn-sm btn-primary"
                                                        data-bs-toggle="modal" data-bs-target="#selfModal"
                                                        data-post="{{ $post->pk }}" data-title="{{ $post->title }}" data-seats="{{ $post->seats }}"
                                                        @disabled($b->used >= $b->limit || $post->hasRequest)
                                                        @if ($b->used >= $b->limit) title="You already have {{ $b->limit }} of {{ $b->limit }} nominations" @endif>
                                                    Nominate Myself
                                                </button>
                                                @if ($peer)
                                                <button type="button" class="btn btn-sm btn-outline-primary"
                                                        data-bs-toggle="modal" data-bs-target="#peerModal" data-post="{{ $post->pk }}">
                                                    Nominate an OT
                                                </button>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="on-sub">No posts have been set for this course.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="on-sub mb-0">
                        Chief Steward, President, Secretary, Treasurer and Coordinator are not nominated for. They are given later by a
                        second draw among the selected members.
                    </p>
                </div>

                {{-- D-10: My Nominations --}}
                <div class="tab-pane fade @if ($tab === 'mine') show active @endif" id="pane-mine" role="tabpanel" aria-labelledby="tab-mine">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr><th scope="col">S No.</th><th scope="col">Post</th><th scope="col">How</th><th scope="col">Submitted on</th><th scope="col">Status</th><th scope="col">Action</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($b->mine as $i => $n)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td class="fw-semibold">{{ $n->post }}</td>
                                        <td>{{ $n->how }}</td>
                                        <td>{{ $dt($n->submitted) }}</td>
                                        <td>
                                            <span class="on-chip {{ $n->status === 'Submitted' ? 'on-chip-ok' : '' }}">{{ $n->status }}</span>
                                            @if ($n->withdrawn) <div class="on-sub">{{ $dt($n->withdrawn) }}</div> @endif
                                        </td>
                                        <td>
                                            @if ($b->open && $n->canWithdraw)
                                                <form method="POST" action="{{ route('club.society.nominations.withdraw', ['nominationPk' => $n->pk]) }}"
                                                      onsubmit="return confirm('Withdraw your nomination for {{ e($n->post) }}?');">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-danger">Withdraw</button>
                                                </form>
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="on-sub">You have no nominations yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($b->mine->contains(fn ($n) => str_starts_with($n->how, 'Nominated by')))
                        <p class="on-sub mb-0">
                            A nomination you accepted is yours, the same as a self-nomination. You can withdraw it until
                            {{ $dt($b->closeAt) }}.
                        </p>
                    @endif
                </div>

                {{-- D-06: Nominated by Me --}}
                @if ($peer)
                <div class="tab-pane fade @if ($tab === 'by-me') show active @endif" id="pane-by-me" role="tabpanel" aria-labelledby="tab-by-me">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr><th scope="col">S No.</th><th scope="col">Officer Trainee</th><th scope="col">Post</th><th scope="col">Sent on</th><th scope="col">Status</th><th scope="col">Action</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($b->byMe as $i => $q)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                {!! $photo($q->nominee) !!}
                                                <div>
                                                    <div class="fw-semibold">{{ optional($q->nominee)->name }}</div>
                                                    <div class="on-sub">OT Code {{ optional($q->nominee)->code ?: '—' }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>{{ $q->post }}</td>
                                        <td>{{ $dt($q->sent) }}</td>
                                        <td>
                                            <span class="on-chip {{ ['ACCEPTED' => 'on-chip-ok', 'PENDING' => 'on-chip-wait', 'DECLINED' => 'on-chip-no'][$q->status] ?? '' }}">{{ $q->label }}</span>
                                            @if (in_array($q->status, ['DECLINED', 'EXPIRED', 'WITHDRAWN'], true) && $q->responded)
                                                <div class="on-sub">{{ $dt($q->responded) }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($q->status === 'PENDING' && $b->open)
                                                <form method="POST" action="{{ route('club.society.nominations.request.withdraw', ['requestPk' => $q->pk]) }}"
                                                      onsubmit="return confirm('Withdraw this request?');">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-danger">Withdraw</button>
                                                </form>
                                            @elseif ($q->status === 'DECLINED' && $b->open)
                                                <button type="button" class="btn btn-sm btn-outline-primary"
                                                        data-bs-toggle="modal" data-bs-target="#peerModal" data-post="{{ $q->postPk }}">
                                                    Nominate Other
                                                </button>
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="on-sub">You haven't nominated anyone.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="on-sub mb-0">If an OT declines, you see only that they declined and when. Their reason is not shown to you.</p>
                </div>
                @endif

                {{-- D-07 / D-09: Requests for Me --}}
                <div class="tab-pane fade @if ($tab === 'for-me') show active @endif" id="pane-for-me" role="tabpanel" aria-labelledby="tab-for-me">
                    @forelse ($b->forMe as $q)
                        <div class="on-request p-3 mb-3">
                            <div class="d-flex flex-wrap gap-3 justify-content-between">
                                <div class="d-flex gap-3">
                                    {!! $photo($q->nominator) !!}
                                    <div>
                                        <div class="on-sub">{{ optional($q->nominator)->name }}{{ optional($q->nominator)->code ? ' (' . $q->nominator->code . ')' : '' }} nominated you for</div>
                                        <div class="fw-bold">{{ $q->post }}</div>
                                        @if ($q->message)
                                            <div class="fst-italic">“{{ $q->message }}”</div>
                                        @endif
                                        <div class="on-sub">
                                            Received {{ $dt($q->sent) }}
                                            @if ($q->status === 'PENDING') · Respond by {{ $dt($b->closeAt) }} @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="text-end">
                                    @if ($q->status === 'PENDING' && $b->open)
                                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#declineModal"
                                                data-request="{{ $q->pk }}" data-post="{{ $q->post }}" data-name="{{ optional($q->nominator)->name }}">Decline</button>
                                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#acceptModal"
                                                data-request="{{ $q->pk }}" data-post="{{ $q->post }}" data-name="{{ optional($q->nominator)->name }}"
                                                @disabled($b->used >= $b->limit)>Accept</button>
                                    @elseif ($q->status === 'DECLINED')
                                        <span class="on-chip on-chip-no">Declined by you · {{ $d($q->responded) }}</span>
                                        @if ($q->reason || $q->comment)
                                            <div class="on-sub mt-1">Your reason (only you and the Super Admin see it): {{ $q->reason }}{{ $q->reason && $q->comment ? ' – ' : '' }}{{ $q->comment }}</div>
                                        @endif
                                    @elseif ($q->status === 'ACCEPTED')
                                        <span class="on-chip on-chip-ok">Accepted by you · {{ $d($q->responded) }}</span>
                                    @else
                                        <span class="on-chip">{{ ucfirst(strtolower($q->status)) }}</span>
                                    @endif
                                </div>
                            </div>
                            @if ($q->status === 'PENDING')
                                <div class="alert alert-light border mt-3 mb-0 py-2">
                                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                                    @if ($b->used >= $b->limit)
                                        You already have {{ $b->used }} of {{ $b->limit }} nominations. Withdraw one nomination first if you want to accept this one.
                                    @else
                                        If you accept, this becomes your nomination and uses 1 of your {{ $b->limit }} nominations (you have used {{ $b->used }}).
                                        If you decline, {{ optional($q->nominator)->name }} only sees that you declined.
                                    @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="on-sub">No OT has nominated you.</p>
                    @endforelse
                    <p class="on-sub mb-0">Only OTs of your house can nominate you. You can be nominated for at most {{ $b->limit }} posts in total.</p>
                </div>
            </div>
        </div>

        @if ($b->open)
            {{-- D-04: Nominate Myself --}}
            <div class="modal fade" id="selfModal" tabindex="-1" aria-labelledby="selfModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="{{ route('club.society.nominations.self') }}" class="modal-content">
                        @csrf
                        <input type="hidden" name="course" value="{{ $b->coursePk }}">
                        <input type="hidden" name="post" value="" data-field="post">
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="selfModalTitle">Nominate Myself</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-1"><span class="fw-bold" data-field="title"></span> · <span data-field="seats"></span> seat(s) in {{ $b->house->house_name }}</p>
                            <p class="on-sub">This uses 1 of your {{ $b->limit }} nominations (you have used {{ $b->used }}).</p>
                            @if ($b->limit > 1)
                                <div class="alert alert-warning py-2">
                                    If you are selected for two posts in the draw, you will be asked to keep one of them.
                                </div>
                            @endif
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="consent" value="1" id="selfConsent" required>
                                <label class="form-check-label" for="selfConsent">
                                    I am willing to serve as <span data-field="title"></span> if selected.
                                </label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Submit</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- D-05: Nominate an OT --}}
            @if ($peer)
            <div class="modal fade" id="peerModal" tabindex="-1" aria-labelledby="peerModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form method="POST" action="{{ route('club.society.nominations.request') }}" class="modal-content">
                        @csrf
                        <input type="hidden" name="course" value="{{ $b->coursePk }}">
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="peerModalTitle">Nominate an OT</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="on-sub">{{ $b->house->house_name }} · the OT you nominate must accept before {{ $dt($b->closeAt) }}.</p>
                            <div class="row g-3">
                                <div class="col-12 col-md-5">
                                    <label for="peerPost" class="form-label fw-semibold">Post <span class="text-danger">*</span></label>
                                    <select id="peerPost" name="post" class="form-select" required>
                                        @foreach ($b->posts as $post)
                                            <option value="{{ $post->pk }}">{{ $post->title }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-7">
                                    <label for="peerSearch" class="form-label fw-semibold">Officer Trainee <span class="text-danger">*</span></label>
                                    <input type="search" id="peerSearch" class="form-control" placeholder="Search by name or OT code" autocomplete="off">
                                </div>
                            </div>
                            <fieldset class="mt-2">
                                <legend class="visually-hidden">Officer Trainee</legend>
                                <div class="list-group on-candidates" id="peerList" aria-live="polite">
                                    <div class="list-group-item on-sub">Loading…</div>
                                </div>
                            </fieldset>
                            <p class="on-sub mt-1 mb-3">OTs who already have {{ $b->limit }} nominations, or who have already declined you for this post, can't be selected.</p>
                            <label for="peerMessage" class="form-label fw-semibold">Message (optional)</label>
                            <textarea id="peerMessage" name="message" class="form-control" rows="2" maxlength="{{ \App\Services\ClubSociety\NominationService::MAX_MESSAGE }}"></textarea>
                            <div class="alert alert-primary mt-3 mb-0 py-2">
                                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                                Nominating someone doesn't use your own {{ $b->limit }} nominations. They get a request in Sargam and by
                                email. The nomination is submitted only if they accept.
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="peerSubmit" disabled>Send Request</button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            {{-- D-08: Accept --}}
            <div class="modal fade" id="acceptModal" tabindex="-1" aria-labelledby="acceptModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="" class="modal-content" data-action="{{ route('club.society.nominations.accept', ['requestPk' => '__ID__']) }}">
                        @csrf
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="acceptModalTitle">Accept Nomination</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <dl class="row mb-2">
                                <dt class="col-5">Post</dt><dd class="col-7" data-field="post"></dd>
                                <dt class="col-5">Nominated by</dt><dd class="col-7" data-field="name"></dd>
                                <dt class="col-5">Your nominations after accepting</dt><dd class="col-7">{{ $b->used + 1 }} of {{ $b->limit }}</dd>
                                <dt class="col-5">You can withdraw until</dt><dd class="col-7">{{ $dt($b->closeAt) }}</dd>
                            </dl>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="consent" value="1" id="acceptConsent" required>
                                <label class="form-check-label" for="acceptConsent">I am willing to serve as <span data-field="post"></span> if selected.</label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Accept &amp; Submit</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- D-09: Decline --}}
            <div class="modal fade" id="declineModal" tabindex="-1" aria-labelledby="declineModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="" class="modal-content" data-action="{{ route('club.society.nominations.decline', ['requestPk' => '__ID__']) }}">
                        @csrf
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="declineModalTitle">Decline Nomination</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>You are declining <span data-field="name"></span>'s nomination for <span data-field="post"></span>.</p>
                            <fieldset>
                                <legend class="form-label fw-semibold fs-6">Reason (optional)</legend>
                                @foreach ($reasons as $code => $text)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="reason" value="{{ $code }}" id="reason{{ $code }}">
                                        <label class="form-check-label" for="reason{{ $code }}">{{ $text }}</label>
                                    </div>
                                @endforeach
                            </fieldset>
                            <label for="declineComment" class="form-label fw-semibold mt-3">Comments (optional)</label>
                            <textarea id="declineComment" name="comment" class="form-control" rows="2" maxlength="500"></textarea>
                            <div class="alert alert-primary mt-3 mb-0 py-2">
                                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                                <span data-field="name"></span> will only see that you declined, not your reason. Your reason is visible only
                                to you and the Super Admin. They can't nominate you for this post again in this drive.
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Decline Nomination</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif
</div>
@endsection

@if ($board && $board->open)
@push('scripts')
<script>
(function () {
    'use strict';

    // Fill a dialog's [data-field] spans from the button that opened it.
    function fill(modal, data) {
        Object.keys(data).forEach(function (key) {
            modal.querySelectorAll('[data-field="' + key + '"]').forEach(function (el) {
                if (el.tagName === 'INPUT') { el.value = data[key]; } else { el.textContent = data[key]; }
            });
        });
    }

    var selfModal = document.getElementById('selfModal');
    selfModal.addEventListener('show.bs.modal', function (e) {
        var b = e.relatedTarget.dataset;
        fill(selfModal, { post: b.post, title: b.title, seats: b.seats });
        selfModal.querySelector('#selfConsent').checked = false;
    });

    ['acceptModal', 'declineModal'].forEach(function (id) {
        var modal = document.getElementById(id);
        modal.addEventListener('show.bs.modal', function (e) {
            var b = e.relatedTarget.dataset;
            var form = modal.querySelector('form');
            form.action = form.dataset.action.replace('__ID__', encodeURIComponent(b.request));
            fill(modal, { post: b.post, name: b.name });
        });
    });

    @if ($peer)
    // Nominate an OT: the House's OTs for the chosen post, ineligible ones disabled with the reason.
    var peerModal = document.getElementById('peerModal');
    var postSel = document.getElementById('peerPost');
    var list = document.getElementById('peerList');
    var search = document.getElementById('peerSearch');
    var submit = document.getElementById('peerSubmit');
    var candidatesUrl = @json(route('club.society.nominations.candidates'));
    var course = @json($board->coursePk);
    var rows = [];

    function render() {
        var term = search.value.trim().toLowerCase();
        list.innerHTML = '';
        var shown = rows.filter(function (r) {
            return term === '' || r.name.toLowerCase().indexOf(term) !== -1 || (r.code || '').toLowerCase().indexOf(term) !== -1;
        });
        if (!shown.length) {
            list.innerHTML = '<div class="list-group-item on-sub">No OT matches.</div>';
        }
        shown.forEach(function (r) {
            var label = document.createElement('label');
            label.className = 'list-group-item d-flex gap-3 align-items-center' + (r.reason ? ' disabled' : '');
            var input = document.createElement('input');
            input.type = 'radio'; input.name = 'nominee'; input.value = r.id; input.className = 'form-check-input flex-none';
            input.disabled = !!r.reason;
            input.addEventListener('change', function () { submit.disabled = false; });
            var img = document.createElement(r.photo ? 'img' : 'span');
            img.className = 'on-avatar';
            if (r.photo) { img.src = r.photo; img.alt = ''; } else { img.setAttribute('aria-hidden', 'true'); img.innerHTML = '<i class="bi bi-person"></i>'; }
            var text = document.createElement('div');
            var name = document.createElement('div');
            name.className = 'fw-semibold';
            name.textContent = r.name + (r.code ? ' · OT Code ' + r.code : '');
            var note = document.createElement('div');
            note.className = 'small ' + (r.reason ? 'text-danger' : 'text-success');
            note.textContent = r.reason ? r.reason : 'Can be nominated – has ' + r.has + ' of ' + r.limit + ' nominations';
            text.appendChild(name); text.appendChild(note);
            label.appendChild(input); label.appendChild(img); label.appendChild(text);
            list.appendChild(label);
        });
    }

    function load() {
        submit.disabled = true;
        list.innerHTML = '<div class="list-group-item on-sub">Loading…</div>';
        var url = candidatesUrl + '?course=' + encodeURIComponent(course) + '&post=' + encodeURIComponent(postSel.value);
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (json) { rows = json.results || []; render(); })
            .catch(function () { list.innerHTML = '<div class="list-group-item text-danger">Could not load the OTs of your house. Try again.</div>'; });
    }

    peerModal.addEventListener('show.bs.modal', function (e) {
        if (e.relatedTarget && e.relatedTarget.dataset.post) { postSel.value = e.relatedTarget.dataset.post; }
        search.value = '';
        load();
    });
    postSel.addEventListener('change', load);
    search.addEventListener('input', render);
    @endif
})();
</script>
@endpush
@endif
