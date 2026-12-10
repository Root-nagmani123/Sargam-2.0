@extends('admin.layouts.master')

@section('title', 'Join Requests')

@include('club_society.activities._style')

@php
    $a     = $board->activity;
    $list  = $board->{$tab};
    $close = $a->joinCloseAt?->format('d/m/Y, h:i A');
    $open  = $a->joinCloseAt === null || \App\Services\ClubSociety\NominationService::now()->lt($a->joinCloseAt);
    $pct   = $a->maxParticipants ? min(100, (int) round($a->joined * 100 / max(1, $a->maxParticipants))) : 0;
@endphp

@section('setup_content')
<div class="container-fluid sa-page">
    <x-breadcrum title="Join Requests" />
    @include('club_society._your_house')
    <x-session_message />
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('club.society.my_activities.index', ['body' => $a->bodyPk]) }}" class="btn btn-link px-0"><i class="bi bi-arrow-left" aria-hidden="true"></i> My Society Activities</a>
        @if ($board->pending->count() > 1)
            <form method="POST" action="{{ route('club.society.my_activities.requests.approve_all', $a->pk) }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary">Approve All ({{ $board->pending->count() }})</button>
            </form>
        @endif
    </div>

    <div class="sa-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap gap-3 align-items-center">
            <span class="sa-cover {{ $a->photos->isNotEmpty() ? 'has-photo' : 'sa-cat-' . $a->category }}" style="width:120px;height:80px;border-radius:.5rem;flex:none">
                @if ($a->photos->isNotEmpty())<img src="{{ $a->photos->first()->thumb }}" alt="">@else<i class="bi {{ $a->icon }} sa-icon" style="font-size:2rem" aria-hidden="true"></i>@endif
            </span>
            <div class="flex-grow-1">
                <h2 class="h5 fw-bold mb-1">{{ $a->title }}</h2>
                <div class="sa-sub">{{ $a->body }} · {{ $a->start?->format('d/m/Y, h:i A') }}@if ($a->venue) · {{ $a->venue }}@endif</div>
                <div class="sa-sub">@if ($close) Join requests {{ $open ? 'close' : 'closed' }} {{ $close }} @endif</div>
            </div>
            <div style="min-width: 12rem">
                <div class="h5 fw-bold mb-1 text-end">{{ $a->joined }}{{ $a->maxParticipants !== null ? ' of ' . $a->maxParticipants : '' }} joined</div>
                @if ($a->maxParticipants !== null)
                    <div class="sa-progress" role="progressbar" aria-label="Spots filled" aria-valuenow="{{ $a->joined }}" aria-valuemin="0" aria-valuemax="{{ $a->maxParticipants }}"><span style="width: {{ $pct }}%"></span></div>
                    <div class="sa-sub text-end mt-1">{{ $a->spotsLeft }} {{ $a->spotsLeft === 1 ? 'spot' : 'spots' }} left</div>
                @endif
            </div>
        </div>
        <form method="POST" action="{{ route('club.society.my_activities.auto_approve', $a->pk) }}" class="form-check form-switch mt-3 mb-0">
            @csrf
            <input type="hidden" name="on" value="{{ $a->autoApprove ? 0 : 1 }}">
            <input class="form-check-input" type="checkbox" role="switch" id="saAutoToggle" @checked($a->autoApprove) onchange="this.form.submit()">
            <label class="form-check-label" for="saAutoToggle">Auto-approve new join requests ({{ $a->autoApprove ? 'on' : 'off' }}) – {{ $a->autoApprove ? 'OTs join at once; turn off to approve each request' : 'turn on to let OTs join without your approval' }}</label>
            <noscript><button type="submit" class="btn btn-sm btn-outline-primary ms-2">Switch</button></noscript>
        </form>
    </div>

    <div class="sa-card p-3 p-md-4">
        <nav class="sa-segment mb-3" aria-label="Requests">
            @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'declined' => 'Declined'] as $k => $label)
                <a href="{{ route('club.society.my_activities.requests', [$a->pk, 'tab' => $k]) }}" class="{{ $tab === $k ? 'active' : '' }}" @if ($tab === $k) aria-current="page" @endif>{{ $label }} ({{ $board->{$k}->count() }})</a>
            @endforeach
        </nav>

        <div class="table-responsive">
            <table class="table align-middle mb-2">
                <thead class="table-light">
                    <tr><th scope="col">Officer Trainee</th><th scope="col">House</th><th scope="col">Message</th><th scope="col">Requested on</th><th scope="col">{{ $tab === 'pending' ? 'Action' : ($tab === 'approved' ? 'Approved on' : 'Declined on') }}</th></tr>
                </thead>
                <tbody>
                    @forelse ($list as $r)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if ($r->photo)<img class="sa-person" src="{{ $r->photo }}" alt="">@else<span class="sa-person"><i class="bi bi-person" aria-hidden="true"></i></span>@endif
                                    <div><div class="fw-medium">{{ $r->name }}</div><div class="sa-sub">OT Code {{ $r->code }}</div></div>
                                </div>
                            </td>
                            <td>{{ $r->house ?: '—' }}</td>
                            <td class="small" style="max-width: 22rem">{{ $r->message !== '' ? $r->message : '—' }}</td>
                            <td class="text-nowrap">{{ $r->at->format('d/m/Y, h:i A') }}</td>
                            <td class="text-nowrap">
                                @if ($tab === 'pending')
                                    <form method="POST" action="{{ route('club.society.my_activities.requests.decline', [$a->pk, $r->pk]) }}" class="d-inline">
                                        @csrf <button type="submit" class="btn btn-sm btn-outline-danger">Decline</button>
                                    </form>
                                    <form method="POST" action="{{ route('club.society.my_activities.requests.approve', [$a->pk, $r->pk]) }}" class="d-inline">
                                        @csrf <button type="submit" class="btn btn-sm btn-primary" @disabled($a->spotsLeft === 0)>Approve</button>
                                    </form>
                                @else
                                    {{ $r->decided?->format('d/m/Y, h:i A') }}
                                    @if ($r->status === 'AUTO_DECLINED')<div class="sa-sub">Pending when requests closed</div>@endif
                                    @if ($r->left)<div class="sa-sub">Left on {{ $r->left->format('d/m/Y') }}</div>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center sa-sub py-4">No {{ $tab }} request.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="sa-sub mb-0">Approved OTs are added to the activity’s participant list and notified. Declined OTs are notified without a reason.@if ($close) Requests still pending at {{ $close }} are declined automatically.@endif</p>
    </div>
</div>
@endsection
