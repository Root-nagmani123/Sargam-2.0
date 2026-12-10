@extends('admin.layouts.master')

@section('title', $activity->title)

@include('club_society.activities._style')

@php
    $admin   = $admin ?? false;
    $canEdit = $canEdit ?? false;
    $a       = $activity;
@endphp

@section('setup_content')
<div class="container-fluid sa-page">
    <x-breadcrum :title="$a->title" />
    @include('club_society._your_house', ['yourHouseCourse' => $a->course_master_pk ?? null])
    <x-session_message />
    @if ($errors->any() && ! $errors->has('reason'))<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ $back }}" class="btn btn-link px-0"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ $crumb }}</a>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="sa-body">{{ $a->body }}</span>
            <span class="sa-tag {{ $a->tag }}">{{ $a->stateLabel }}</span>
            @if ($full && $a->locked)<span class="sa-tag done"><i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Locked · edits by the Super Admin only</span>@endif
            @if ($a->publishedAt)<span class="sa-tag done">Published {{ $a->publishedAt->format('d/m/Y') }}</span>@endif
            @if ($a->hidden)<span class="sa-tag hid">Hidden from Explore</span>@endif
            @if ($admin)
                <a class="btn btn-sm btn-outline-primary sa-noprint" href="{{ route('master.society.activities.edit', $a->pk) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Edit</a>
            @endif
            @if ($canEdit)
                <a class="btn btn-sm btn-outline-primary" href="{{ route('club.society.my_activities.edit', $a->pk) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Edit</a>
            @endif
        </div>
    </div>

    @if ($admin && $a->hidden && $a->hiddenReason)
        <div class="alert alert-danger">Hidden from Explore: {{ $a->hiddenReason }}</div>
    @endif

    <div class="sa-card overflow-hidden mb-3">
        <div class="sa-cover {{ $a->cover ? 'has-photo' : 'sa-cat-' . $a->category }}" style="height: 220px">
            @if ($a->photos->isNotEmpty())
                <img src="{{ $a->photos->first()->url }}" alt="">
            @else
                <i class="bi {{ $a->icon }} sa-icon" style="font-size: 4.5rem" aria-hidden="true"></i>
            @endif
        </div>
        <div class="p-3 p-md-4">
            <h2 class="h4 fw-bold mb-3">{{ $a->title }}</h2>
            <dl class="sa-meta d-flex flex-wrap gap-4 mb-3">
                <div><dt>Date</dt><dd>{{ $a->start ? $a->start->format('d/m/Y') : '—' }}</dd></div>
                <div><dt>Time</dt><dd>{{ $a->start && $a->end ? $a->start->format('h:i A') . ' – ' . $a->end->format('h:i A') : '—' }}</dd></div>
                <div><dt>Venue</dt><dd>{{ $a->venue ?: '—' }}</dd></div>
                <div><dt>Category</dt><dd>{{ $a->categoryLabel ?: '—' }}</dd></div>
                <div><dt>Took part</dt><dd>{{ $a->tookPart }} OTs</dd></div>
                @if ($full)<div><dt>Staff volunteers</dt><dd>{{ $a->staff }}</dd></div>@endif
            </dl>
            <p class="mb-3" style="white-space: pre-line">{{ $a->description }}</p>
            @if (! empty($joinable) && ($a->join->state ?? null))
                <div class="mb-3" style="max-width: 22rem">
                    @if ($a->allowJoin && $a->state !== 'COMPLETED')<div class="sa-sub mb-1">{{ $a->maxParticipants !== null ? $a->joined . ' of ' . $a->maxParticipants : $a->joined }} joined</div>@endif
                    @include('club_society.activities._join', ['a' => $a, 'from' => 'show'])
                </div>
            @endif

            @if ($a->photos->count() > 0)
                <h3 class="h6 fw-bold">Photos</h3>
                <div class="row g-2 sa-gallery mb-3">
                    @foreach ($a->photos as $ph)
                        <div class="col-6 col-md-3"><a href="{{ $ph->url }}" target="_blank" rel="noopener"><img src="{{ $ph->thumb }}" alt="Photo {{ $loop->iteration }} of {{ $a->title }}" loading="lazy"></a></div>
                    @endforeach
                </div>
            @endif

            <h3 class="h6 fw-bold">Conducted by</h3>
            <div class="d-flex flex-wrap gap-4 mb-3">
                @foreach ($a->conductedBy as $p)
                    <div class="d-flex align-items-center gap-2">
                        @if ($p->photo)<img class="sa-person" src="{{ $p->photo }}" alt="">@else<span class="sa-person"><i class="bi bi-person" aria-hidden="true"></i></span>@endif
                        <div>
                            <div class="fw-medium">{{ $p->name }}@if ($full && $p->code) · {{ $p->code }}@endif</div>
                            <div class="sa-sub">{{ $p->position }}, {{ $a->body }}@if ($p->creator && $full) · posted this activity @endif</div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if (! $full)
                <div class="sa-info" style="background: var(--bs-tertiary-bg)">
                    <i class="bi bi-lock-fill" aria-hidden="true" style="color: var(--bs-secondary-color)"></i>
                    <div class="sa-sub">The list of participants, the main goal and the activity plan are visible only to the Super Admin.</div>
                </div>
            @endif
        </div>
    </div>

    @if ($full)
        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-6">
                <div class="sa-card p-3 p-md-4 h-100">
                    <h3 class="h6 fw-bold d-flex flex-wrap align-items-center gap-2">Main goal <span class="sa-lock"><i class="bi bi-lock-fill" aria-hidden="true"></i> Super Admin only</span></h3>
                    <p class="mb-2" style="white-space: pre-line">{{ $a->mainGoal ?: '—' }}</p>
                    @if ($a->outcome)
                        <div class="alert alert-success py-2 mb-0">Outcome reported: {{ $a->outcome }}</div>
                    @endif
                </div>
            </div>
            <div class="col-12 col-lg-6">
                <div class="sa-card p-3 p-md-4 h-100">
                    <h3 class="h6 fw-bold d-flex flex-wrap align-items-center gap-2">Arrangements and set-up <span class="sa-lock"><i class="bi bi-lock-fill" aria-hidden="true"></i> Super Admin only</span></h3>
                    <p class="mb-2" style="white-space: pre-line">{{ $a->arrangements ?: '—' }}</p>
                    @if ($a->expected !== null)<div class="sa-sub">Expected participants: {{ $a->expected }}</div>@endif
                </div>
            </div>
        </div>

        <div class="sa-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="h6 fw-bold mb-0 d-flex flex-wrap align-items-center gap-2">OTs who took part ({{ $a->participants->count() }}) <span class="sa-lock"><i class="bi bi-lock-fill" aria-hidden="true"></i> Super Admin only</span></h3>
                @if ($admin)
                    <a class="btn btn-outline-primary btn-sm sa-noprint" href="{{ route('master.society.activities.participants', $a->pk) }}"><i class="bi bi-download" aria-hidden="true"></i> Download list</a>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th scope="col">S No.</th><th scope="col">Officer Trainee</th><th scope="col">OT Code</th><th scope="col">House</th><th scope="col">Role in the activity</th><th scope="col">How added</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($a->participants as $p)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($p->photo)<img class="sa-person" src="{{ $p->photo }}" alt="">@else<span class="sa-person"><i class="bi bi-person" aria-hidden="true"></i></span>@endif
                                        <span class="fw-medium">{{ $p->name }}</span>
                                    </div>
                                </td>
                                <td>{{ $p->code }}</td>
                                <td>{{ $p->house ?: '—' }}</td>
                                <td>{{ $p->role }}</td>
                                <td class="sa-sub">{{ $p->sourceLabel }}@if ($p->source === 'ON_THE_SPOT' && $p->addedAt) · {{ $p->addedAt->format('d/m/Y, h:i A') }}@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="sa-sub text-center">No OT is on the list yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($a->changes->isNotEmpty())
            <div class="sa-card p-3 p-md-4 mb-3">
                <h3 class="h6 fw-bold">Changes after publishing</h3>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th scope="col">When</th><th scope="col">By</th><th scope="col">What</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                        <tbody>
                            @foreach ($a->changes as $c)
                                <tr>
                                    <td class="text-nowrap">{{ $c->at->format('d/m/Y h:i A') }}</td>
                                    <td>{{ $c->by }}</td>
                                    <td>{{ $c->field }}</td>
                                    <td class="small">{{ \Illuminate\Support\Str::limit((string) $c->old, 120) ?: '—' }}</td>
                                    <td class="small">{{ \Illuminate\Support\Str::limit((string) $c->new, 120) ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($admin)
            <div class="sa-card p-3 p-md-4 mb-3 sa-noprint">
                @if ($a->hidden)
                    <form method="POST" action="{{ route('master.society.activities.visibility', $a->pk) }}" class="d-flex flex-wrap align-items-center gap-2">
                        @csrf
                        <input type="hidden" name="hide" value="0">
                        <span class="sa-sub">This activity is hidden from Explore Activities.</span>
                        <button type="submit" class="btn btn-outline-primary">Show in Explore again</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('master.society.activities.visibility', $a->pk) }}">
                        @csrf
                        <input type="hidden" name="hide" value="1">
                        <label for="saReason" class="form-label fw-medium">Hide from Explore</label>
                        <div class="sa-sub mb-2">If the activity breaks the Academy’s guidelines. OTs no longer see it; the reason is logged.</div>
                        <div class="d-flex flex-wrap gap-2">
                            <input id="saReason" name="reason" class="form-control @error('reason') is-invalid @enderror" style="max-width: 32rem" maxlength="500" placeholder="Reason" value="{{ old('reason') }}" required>
                            <button type="submit" class="btn btn-outline-danger">Hide from Explore</button>
                        </div>
                        @error('reason')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </form>
                @endif
            </div>
        @endif
    @endif
    @if (! empty($joinable))
        @include('club_society.activities._join_modal', ['from' => 'show'])
    @endif
</div>
@endsection
