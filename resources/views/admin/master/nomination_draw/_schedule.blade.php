{{-- House meeting schedule (Figma "Create Election Drive" Stage 1 – House meetings, and "Publish Randomisation Schedule"). --}}
@php
    $SS       = \App\Services\ClubSociety\MeetingScheduleService::class;
    $close    = $rule->nomination_close_at ? \App\Services\ClubSociety\NominationService::at($rule->nomination_close_at) : null;
    $drafts   = $schedule->filter(fn ($r) => $r->status === $SS::DRAFT && ! $r->stage1Run)->values();
    $editable = $schedule->where('editable', true)->values();
    $fmtDate  = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '—';
    $fmtTime  = fn ($t) => $t ? \Illuminate\Support\Carbon::createFromFormat('H:i', $t)->format('h:i A') : null;
@endphp
<div class="nd-card p-3 p-md-4 mb-3" id="ndSchedule">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
        <div>
            <h2 class="h6 fw-bold mb-1">Stage 1 – House meetings</h2>
            <div class="nd-sub">Each House is randomised at its meeting. Publishing sends the venue, date and time to all OTs of the House and its DN/ADN through Sargam.</div>
        </div>
        @if ($canEdit)
            <div class="d-flex flex-wrap gap-2 align-self-start">
                @if ($editable->isNotEmpty())
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ndScheduleModal"><i class="bi bi-pencil" aria-hidden="true"></i> Edit Schedule</button>
                @endif
                @if ($drafts->isNotEmpty())
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ndPublishSchedule"><i class="bi bi-send" aria-hidden="true"></i> Publish Schedule</button>
                @endif
            </div>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr><th scope="col">House</th><th scope="col">Meeting Venue</th><th scope="col">Date</th><th scope="col">Time</th><th scope="col">Schedule</th>@if ($canEdit)<th scope="col"><span class="visually-hidden">Action</span></th>@endif</tr>
            </thead>
            <tbody>
                @forelse ($schedule as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->house }}</td>
                        <td>{{ $r->status ? $r->venue : '—' }}</td>
                        <td>{{ $fmtDate($r->date) }}</td>
                        <td>{{ $r->start ? $fmtTime($r->start) . ' – ' . $fmtTime($r->end) : '—' }}</td>
                        <td>
                            @if ($r->status === $SS::PUBLISHED)
                                <span class="nd-chip nd-chip-ok">Published</span>
                                <div class="nd-sub">{{ $r->publishedAt->format('d/m/Y, h:i A') }}</div>
                            @elseif ($r->status === $SS::DRAFT)
                                <span class="nd-chip">Draft</span>
                            @else
                                <span class="nd-chip nd-chip-warn">Not set</span>
                            @endif
                            @if ($r->stage1Run)<div class="nd-sub">Stage 1 run</div>@endif
                        </td>
                        @if ($canEdit)
                            <td class="text-end">
                                @if ($r->status === $SS::PUBLISHED && ! $r->stage1Run)
                                    <form method="POST" action="{{ route('master.election.draw.schedule.cancel', ['course' => $coursePk, 'house' => $r->housePk]) }}"
                                          onsubmit="return confirm(@js('Cancel the ' . $r->house . ' House meeting? Its OTs and DN/ADN are told, and you can change it and publish again.'))">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel Schedule</button>
                                    </form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="nd-sub">This course has no House Groups.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($close)
        <p class="nd-sub mt-2 mb-0">Nominations close on {{ $close->format('d/m/Y, h:i A') }}; each meeting is after that. A published schedule is changed only by cancelling and republishing it.</p>
    @endif
</div>

@if ($canEdit && $editable->isNotEmpty())
    @php $sameDate = $editable->pluck('date')->filter()->unique()->count() <= 1; $sameTime = $editable->map(fn ($r) => $r->start . '-' . $r->end)->filter(fn ($v) => $v !== '-')->unique()->count() <= 1; @endphp
    <div class="modal fade" id="ndScheduleModal" tabindex="-1" aria-labelledby="ndScheduleModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <form method="POST" action="{{ route('master.election.draw.schedule.save', ['course' => $coursePk]) }}" class="modal-content" id="ndScheduleForm">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title h5" id="ndScheduleModalTitle">Stage 1 – House meetings</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <fieldset class="col-12 col-md-6">
                            <legend class="form-label fw-semibold fs-6 mb-1">Mark Same Date for All</legend>
                            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="same_date" id="ndSameDateYes" value="1" @checked($sameDate)><label class="form-check-label" for="ndSameDateYes">Yes</label></div>
                            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="same_date" id="ndSameDateNo" value="0" @checked(! $sameDate)><label class="form-check-label" for="ndSameDateNo">No</label></div>
                        </fieldset>
                        <fieldset class="col-12 col-md-6">
                            <legend class="form-label fw-semibold fs-6 mb-1">Mark Same Time for All</legend>
                            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="same_time" id="ndSameTimeYes" value="1" @checked($sameTime)><label class="form-check-label" for="ndSameTimeYes">Yes</label></div>
                            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="same_time" id="ndSameTimeNo" value="0" @checked(! $sameTime)><label class="form-check-label" for="ndSameTimeNo">No</label></div>
                        </fieldset>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr><th scope="col">House</th><th scope="col">Meeting Venue</th><th scope="col">Date</th><th scope="col">Start Time</th><th scope="col">End Time</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($editable as $r)
                                    @php $k = $r->housePk; $o = old("schedule.{$k}", []); @endphp
                                    <tr>
                                        <th scope="row" class="fw-semibold">{{ $r->house }}</th>
                                        <td><input type="text" class="form-control" name="schedule[{{ $k }}][venue]" maxlength="255" value="{{ $o['venue'] ?? $r->venue }}" aria-label="Meeting venue, {{ $r->house }}"></td>
                                        <td><input type="date" class="form-control nd-s-date" name="schedule[{{ $k }}][date]" value="{{ $o['date'] ?? $r->date }}" @if ($close) min="{{ $close->format('Y-m-d') }}" @endif aria-label="Date, {{ $r->house }}"></td>
                                        <td><input type="time" class="form-control nd-s-start" name="schedule[{{ $k }}][start]" value="{{ $o['start'] ?? $r->start }}" aria-label="Start time, {{ $r->house }}"></td>
                                        <td><input type="time" class="form-control nd-s-end" name="schedule[{{ $k }}][end]" value="{{ $o['end'] ?? $r->end }}" aria-label="End time, {{ $r->house }}"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="nd-sub mt-2 mb-0">Leave a House blank to keep it without a meeting for now. Saving keeps the schedule as a draft; nobody is told until it is published.@if ($schedule->where('status', $SS::PUBLISHED)->isNotEmpty()) Published Houses are not listed here; cancel one to change it.@endif</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Draft</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($canEdit && $drafts->isNotEmpty())
    <div class="modal fade" id="ndPublishSchedule" tabindex="-1" aria-labelledby="ndPublishScheduleTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="POST" action="{{ route('master.election.draw.schedule.publish', ['course' => $coursePk]) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title h5" id="ndPublishScheduleTitle">Publish Randomisation Schedule</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>This sends the schedule for Office Bearers – {{ \App\Services\ClubSociety\NominationBoard::courseLabel($coursePk) }} to all OTs of {{ $drafts->count() === 1 ? 'the house and its' : 'each house and its' }} DN/ADN through Sargam.</p>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light"><tr><th scope="col">House</th><th scope="col">Venue</th><th scope="col">Date</th><th scope="col">Time</th></tr></thead>
                            <tbody>
                                @foreach ($drafts as $r)
                                    <tr><td>{{ $r->house }}</td><td>{{ $r->venue }}</td><td>{{ $fmtDate($r->date) }}</td><td>{{ $fmtTime($r->start) }} – {{ $fmtTime($r->end) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($schedule->whereNull('status')->isNotEmpty())
                        <div class="alert alert-warning py-2 mb-2" role="status"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> No meeting is set yet for {{ $schedule->whereNull('status')->pluck('house')->join(', ', ' and ') }}.</div>
                    @endif
                    <div class="alert alert-primary py-2 mb-0" role="note">
                        <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                        @if ($close) Nominations for this drive close on {{ $close->format('d/m/Y') }}. @endif After publishing, the schedule can only be changed by cancelling and republishing.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Publish Schedule</button>
                </div>
            </form>
        </div>
    </div>
@endif

@push('scripts')
<script>
(function () {
    const form = document.getElementById('ndScheduleForm');
    if (!form) { return; }
    const same = (name) => form.querySelector('input[name="' + name + '"]:checked')?.value === '1';
    const copy = (cls, src) => form.querySelectorAll(cls).forEach((el) => { if (el !== src) { el.value = src.value; } });
    // "Mark Same Date / Time for All": a change in one House's row is copied to every House.
    form.addEventListener('change', (e) => {
        const t = e.target;
        if (same('same_date') && t.classList.contains('nd-s-date')) { copy('.nd-s-date', t); }
        if (same('same_time') && t.classList.contains('nd-s-start')) { copy('.nd-s-start', t); }
        if (same('same_time') && t.classList.contains('nd-s-end')) { copy('.nd-s-end', t); }
    });
    @if ($errors->has('schedule.*'))
        if (window.bootstrap) { new bootstrap.Modal(document.getElementById('ndScheduleModal')).show(); }
    @endif
})();
</script>
@endpush
