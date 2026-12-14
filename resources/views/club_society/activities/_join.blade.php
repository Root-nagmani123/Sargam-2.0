{{-- Feature F (F-02): the join panel of one activity for the OT viewing it. Needs $a (decorated by SocietyActivityJoinService) and $from ('explore' or 'show'). --}}
@php $j = $a->join ?? null; @endphp
@if ($j && $j->state)
    <div class="sa-join">
        @switch($j->state)
            @case('REQUEST')
                <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#saJoinModal"
                        data-action="{{ route('club.society.activities.join', $a->pk) }}"
                        data-title="{{ $a->title }}"
                        data-meta="{{ $a->body }} · {{ $a->start?->format('d/m/Y, h:i A') }}{{ $a->end ? ' – ' . $a->end->format('h:i A') : '' }}"
                        data-spots="{{ $a->venue }}{{ $a->maxParticipants !== null ? ' · ' . $a->joined . ' of ' . $a->maxParticipants . ' spots filled' : '' }}"
                        data-who="{{ $a->creator->name ?? 'The organiser' }}"
                        data-close="{{ $a->joinCloseAt?->format('d/m/Y, h:i A') }}"
                        data-cover="{{ 'sa-cat-' . $a->category }}" data-icon="{{ $a->icon }}">Request to Join</button>
                <div class="sa-sub mt-1">The organiser approves each request</div>
                @if ($a->joinCloseAt)<div class="sa-sub fw-medium text-danger-emphasis"><i class="bi bi-clock" aria-hidden="true"></i> Requests close {{ $a->joinCloseAt->format('d/m/Y, h:i A') }}</div>@endif
                @break
            @case('JOIN')
                <form method="POST" action="{{ route('club.society.activities.join', $a->pk) }}">
                    @csrf <input type="hidden" name="from" value="{{ $from }}">
                    <button type="submit" class="btn btn-outline-primary w-100">Join</button>
                </form>
                <div class="sa-sub mt-1">Joins instantly – auto-approval is on</div>
                @if ($a->joinCloseAt)<div class="sa-sub fw-medium text-danger-emphasis"><i class="bi bi-clock" aria-hidden="true"></i> Joining closes {{ $a->joinCloseAt->format('d/m/Y, h:i A') }}</div>@endif
                @break
            @case('PENDING')
                <div class="sa-state sa-state-wait"><i class="bi bi-clock" aria-hidden="true"></i> Requested · awaiting approval</div>
                <form method="POST" action="{{ route('club.society.activities.request.cancel', $j->requestPk) }}" class="sa-sub mt-1">
                    @csrf <input type="hidden" name="from" value="{{ $from }}">
                    Sent {{ $j->sentAt?->format('d/m/Y, h:i A') }} · <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Cancel request</button>
                </form>
                @break
            @case('APPROVED')
            @case('JOINED')
                <div class="sa-state sa-state-ok"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ $j->state === 'JOINED' ? 'Joined' : 'You’re in · approved' }}</div>
                <div class="sa-sub mt-1">
                    {{ $j->state === 'JOINED' ? 'You’re in – added automatically' : 'The organiser approved your request' }}
                    @if ($j->canLeave)
                        <form method="POST" action="{{ route('club.society.activities.leave', $a->pk) }}" class="d-inline" onsubmit="return confirm('Leave this activity?')">
                            @csrf <input type="hidden" name="from" value="{{ $from }}">
                            · <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Leave</button>
                        </form>
                    @endif
                </div>
                @break
            @case('TAKING_PART')
                <div class="sa-state sa-state-ok"><i class="bi bi-check-lg" aria-hidden="true"></i> You’re taking part</div>
                <div class="sa-sub mt-1">The organiser added you</div>
                @break
            @case('ORGANISER')
                <div class="sa-sub"><i class="bi bi-person-badge" aria-hidden="true"></i> You are organising this activity</div>
                @break
            @case('DECLINED')
                <div class="sa-state sa-state-no">Request declined</div>
                @break
            @case('FULL')
                <button type="button" class="btn btn-secondary w-100" disabled>Full</button>
                @break
            @case('CLOSED')
                <div class="sa-sub">Join requests closed {{ $a->joinCloseAt?->format('d/m/Y, h:i A') }}</div>
                @break
            @case('NOT_OPEN')
                <div class="sa-sub">Open to the OTs of the organiser’s House only</div>
                @break
        @endswitch
    </div>
@endif
