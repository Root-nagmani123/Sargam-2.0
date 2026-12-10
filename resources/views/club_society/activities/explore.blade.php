@extends('admin.layouts.master')

@section('title', 'Explore Activities')

@include('club_society.activities._style')

@section('setup_content')
<div class="container-fluid sa-page">
    <x-breadcrum title="Explore Activities" />
    @include('club_society._your_house', ['yourHouseCourse' => $course->course_master_pk ?? null])
    <x-session_message />
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    @if (! $course)
        <div class="sa-card p-4 text-center">
            <h2 class="h5 fw-bold">Explore Activities</h2>
            <p class="sa-sub mb-0">You are not in a House of a course with a Club/ Society election yet.</p>
        </div>
    @else
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
            <span class="sa-sub">Course</span>
            @if ($courses->count() > 1)
                <label for="saCourse" class="visually-hidden">Course</label>
                <select id="saCourse" class="form-select form-select-sm w-auto" onchange="window.location = this.value">
                    @foreach ($courses as $c)
                        <option value="{{ route('club.society.activities.index', ['course' => $c->course_master_pk]) }}" @selected($c->course_master_pk === $course->course_master_pk)>{{ \App\Services\ClubSociety\AppointmentOrderService::course($c->course_master_pk)->short }}</option>
                    @endforeach
                </select>
            @else
                <span class="sa-tag up">{{ $courseName }}</span>
            @endif
        </div>

        <div class="sa-info mb-3">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <div>Activities posted by the elected office bearers of the Officers’ Mess and the Societies. Houses don’t post here. For upcoming activities you can ask to join; the organiser approves your request unless auto-approval is on. Participant lists and plans are seen only by the Super Admin.</div>
        </div>

        <nav class="sa-segment mb-3" aria-label="Filter by body">
            @php $q = ['course' => $course->course_master_pk]; @endphp
            <a href="{{ route('club.society.activities.index', $q) }}" class="{{ $body ? '' : 'active' }}" @if (! $body) aria-current="page" @endif>All ({{ $total }})</a>
            @foreach ($bodies as $b)
                <a href="{{ route('club.society.activities.index', $q + ['body' => $b->pk]) }}" class="{{ $body && $body->pk === $b->pk ? 'active' : '' }}" @if ($body && $body->pk === $b->pk) aria-current="page" @endif>{{ $b->name }} ({{ $b->count }})</a>
            @endforeach
        </nav>

        @if ($activities->isEmpty())
            <div class="sa-card p-4 text-center sa-sub">No activity has been published {{ $body ? 'by ' . $body->name : '' }} yet.</div>
        @else
            <div class="row g-3">
                @foreach ($activities as $a)
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="sa-tile">
                            <a class="sa-tile-link" href="{{ route('club.society.activities.show', $a->pk) }}">
                                <div class="sa-cover {{ $a->cover ? 'has-photo' : 'sa-cat-' . $a->category }}" style="height: 150px">
                                    @if ($a->cover)
                                        <img src="{{ $a->cover }}" alt="" loading="lazy">
                                    @else
                                        <i class="bi {{ $a->icon }} sa-icon" style="font-size: 3rem" aria-hidden="true"></i>
                                    @endif
                                    <span class="sa-tag">{{ $a->stateLabel }}</span>
                                </div>
                            </a>
                            <div class="p-3 d-flex flex-column gap-2 flex-grow-1">
                                <div><span class="sa-body">{{ $a->body }}</span></div>
                                <a class="sa-tile-link" href="{{ route('club.society.activities.show', $a->pk) }}"><h2 class="h6 fw-bold mb-0">{{ $a->title }}</h2></a>
                                <div class="sa-sub">{{ $a->start ? $a->start->format('d/m/Y, h:i A') : '' }}@if ($a->venue) · {{ $a->venue }}@endif</div>
                                <p class="mb-0 small">{{ \Illuminate\Support\Str::limit($a->description, 140) }}</p>
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-auto">
                                    <span class="sa-avatars" aria-hidden="true">
                                        @foreach ($a->team->take(3) as $p)
                                            @if ($p->photo)<img src="{{ $p->photo }}" alt="">@else<span><i class="bi bi-person"></i></span>@endif
                                        @endforeach
                                    </span>
                                    <span class="sa-sub">by {{ $a->creator->name ?? '' }}{{ $a->team->count() > 1 ? ' & team' : '' }}</span>
                                    @if ($a->state === 'COMPLETED')
                                        <span class="sa-pill">{{ $a->tookPart }} OTs took part</span>
                                    @elseif ($a->allowJoin)
                                        <span class="sa-pill">{{ $a->maxParticipants !== null ? $a->joined . ' of ' . $a->maxParticipants : $a->joined }} joined</span>
                                    @endif
                                </div>
                                @include('club_society.activities._join', ['a' => $a, 'from' => 'explore'])
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
        @include('club_society.activities._join_modal', ['from' => 'explore'])
    @endif
</div>
@endsection
