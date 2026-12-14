@extends('admin.layouts.master')

@php
    $a       = $activity;
    $editing = (bool) $a;
    $isPub   = $editing && $a->status === 'PUBLISHED';
    $start   = $a && $a->start_at ? \Illuminate\Support\Carbon::parse($a->start_at) : null;
    $end     = $a && $a->end_at ? \Illuminate\Support\Carbon::parse($a->end_at) : null;
    $close   = $a && $a->join_close_at ? \Illuminate\Support\Carbon::parse($a->join_close_at) : null;
    $v       = fn ($k, $d = '') => old($k, $d);
    $title   = $editing ? 'Edit Activity' : 'Post Activity';
    $chosen  = collect(old('participants', $participants->pluck('pk')->all()))->map(fn ($p) => (int) $p)->all();
    $orgs    = collect(old('co_organisers', $chosenOrganisers))->map(fn ($p) => (int) $p)->all();
    // Figma S3: a new activity starts with "Let OTs ask to join" ticked, so its options show.
    $allowJoin = $joinClosed ? (bool) $a->allow_join : (bool) $v('allow_join', $a ? (int) $a->allow_join : 1);
    // Once a published activity has started, its date and times are the Super Admin's to change.
    $timesLocked = ! $admin && $isPub && $start && $now->gte($start);
    $ro      = $timesLocked ? 'readonly' : '';
    // QA: the creator's own list closes once "Add OTs on the spot" opens (join requests closed, or started).
    $listLocked = ! $admin && $isPub && ($timesLocked || $spotOpen);
    $lock    = $joinClosed;
    // One choice for joining (QA): Request to Join or Join instantly. "OTs cannot ask to join" was
    // removed (QA), so an older activity saved without joining opens on Request to Join.
    $joinMode = old('join_mode', ($joinClosed ? (int) $a->auto_approve : (int) $v('auto_approve', $a ? (int) $a->auto_approve : 0)) ? 'AUTO' : 'REQUEST');
    $joinMode = in_array($joinMode, ['REQUEST', 'AUTO'], true) ? $joinMode : 'REQUEST';
    $allowJoin = true;
    $fmt     = fn ($c) => $c ? $c->format('d/m/Y, h:i A') : '';
@endphp

@section('title', $title)

@include('club_society.activities._style')

@section('setup_content')
<div class="container-fluid sa-page">
    <x-breadcrum :title="$title" />
    @if (! $admin) @include('club_society._your_house', ['yourHouseCourse' => $mine->course ?? null]) @endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ $routes['back'] }}" class="btn btn-link px-0"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ $admin ? 'Back to the activity' : 'My Society Activities' }}</a>
        <span class="d-flex flex-wrap gap-2">
            <span class="sa-body">{{ $mine->name }}</span>
            @if ($isPub && $joinClosed)<span class="sa-tag live">{{ $detail->state === 'LIVE' ? 'Live now · ' : '' }}requests closed</span>@endif
        </span>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <div class="fw-medium mb-1">Please correct the following:</div>
            <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($isPub)
        <div class="alert alert-warning d-flex gap-2" role="note">
            <i class="bi bi-clock" aria-hidden="true"></i>
            <div>
                @if ($admin)
                    You are editing this activity as the Super Admin{{ $editUntil && $now->gte($editUntil) ? '; the creator’s edit window closed ' . $fmt($editUntil) : '' }}.
                @else
                    {{ $coEditor ? 'You are a co-organiser of this activity' : 'You created this activity' }}, so you can edit it until it ends, at <span id="saUntil" class="fw-medium">{{ $fmt($editUntil) }}</span>{{ $timesLocked ? '' : '; if you change the date or end time, this moves with it' }}. After that, only the Super Admin can change it.
                    @if ($timesLocked) It has started, so its date and times can no longer be changed; ask the Super Admin if they are wrong.@endif
                @endif
                @if ($coEditor) Only the office bearer who posted it can add OTs on the spot or change the co-organisers.@elseif ($joinClosed) Join requests are closed, but you can add OTs who join on the spot.@elseif ($spotOpen) The activity has started; you can add OTs who join on the spot.@endif
                Every change is recorded with your name and time.
            </div>
        </div>
    @endif

    <form method="POST" enctype="multipart/form-data" id="saForm" action="{{ $routes['action'] }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <input type="hidden" name="body" value="{{ $mine->body }}">

        {{-- 1. Basic details --}}
        <section class="sa-card p-3 p-md-4 mb-3" aria-labelledby="saS1">
            <div class="d-flex gap-2 mb-3"><span class="sa-step">1</span><div><h2 id="saS1" class="h6 fw-bold mb-0">Basic details</h2><div class="sa-sub">What, when and where</div></div></div>
            <div class="row g-3">
                <div class="col-md-8">
                    <label for="saTitle" class="form-label">Activity title <span class="text-danger">*</span></label>
                    <input id="saTitle" name="title" class="form-control" maxlength="150" required value="{{ $v('title', $a->title ?? '') }}">
                </div>
                <div class="col-md-4">
                    <label for="saCategory" class="form-label">Category <span class="text-danger">*</span></label>
                    <select id="saCategory" name="category" class="form-select" data-publish-required>
                        <option value="">Select</option>
                        @foreach ($categories as $k => $label)
                            <option value="{{ $k }}" @selected($v('category', $a->category ?? '') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="saDate" class="form-label">Date <span class="text-danger">*</span></label>
                    <input id="saDate" type="date" name="date" class="form-control" data-publish-required {{ $ro }} value="{{ $v('date', $start?->format('Y-m-d')) }}">
                </div>
                <div class="col-6 col-md-3">
                    <label for="saStart" class="form-label">Start time <span class="text-danger">*</span></label>
                    <input id="saStart" type="time" name="start_time" class="form-control" data-publish-required {{ $ro }} value="{{ $v('start_time', $start?->format('H:i')) }}">
                </div>
                <div class="col-6 col-md-3">
                    <label for="saEnd" class="form-label">End time <span class="text-danger">*</span></label>
                    <input id="saEnd" type="time" name="end_time" class="form-control" data-publish-required {{ $ro }} value="{{ $v('end_time', $end?->format('H:i')) }}">
                </div>
                <div class="col-6 col-md-3">
                    <label for="saVenue" class="form-label">Venue <span class="text-danger">*</span></label>
                    <input id="saVenue" name="venue" class="form-control" maxlength="255" data-publish-required value="{{ $v('venue', $a->venue ?? '') }}">
                </div>
            </div>
        </section>

        {{-- 2. About the activity (public) --}}
        <section class="sa-card p-3 p-md-4 mb-3" aria-labelledby="saS2">
            <div class="d-flex gap-2 mb-3"><span class="sa-step">2</span><div><h2 id="saS2" class="h6 fw-bold mb-0">About the activity</h2><div class="sa-sub">Shown to all OTs in Explore</div></div></div>
            <label for="saDesc" class="form-label">Description <span class="text-danger">*</span></label>
            <textarea id="saDesc" name="description" rows="3" class="form-control mb-3" maxlength="5000" data-publish-required>{{ $v('description', $a->description ?? '') }}</textarea>

            <div class="form-label">Photos (up to {{ $maxPhotos }}, JPG or PNG, max 5 MB each; add them before the activity ends)</div>
            @if ($detail && $detail->photos->isNotEmpty())
                <div class="d-flex flex-wrap gap-2 mb-2">
                    @foreach ($detail->photos as $ph)
                        <label class="position-relative d-inline-block" title="Tick to remove">
                            <img src="{{ $ph->thumb }}" alt="Photo {{ $loop->iteration }}" style="width:96px;height:72px;object-fit:cover;border-radius:.4rem">
                            <span class="position-absolute bottom-0 start-0 end-0 text-center small bg-white bg-opacity-75">
                                <input type="checkbox" class="form-check-input" name="remove_photos[]" value="{{ $ph->pk }}" @checked(in_array($ph->pk, old('remove_photos', [])))> Remove
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif
            <input id="saPhotos" type="file" name="photos[]" class="form-control" accept="image/jpeg,image/png" multiple aria-describedby="saPhotosHint">
            <div id="saPhotosHint" class="sa-sub mt-1">{{ $detail ? $detail->photos->count() : 0 }} of {{ $maxPhotos }} photos used.</div>
        </section>

        {{-- 3. Who can join (Feature F) --}}
        <section class="sa-card p-3 p-md-4 mb-3" aria-labelledby="saS3">
            <div class="d-flex gap-2 mb-3"><span class="sa-step">3</span><div><h2 id="saS3" class="h6 fw-bold mb-0">Who can join</h2><div class="sa-sub">How OTs ask to take part from Explore</div></div></div>
            @if ($lock)
                <div class="mb-3"><span class="sa-tag live">Join requests closed {{ $fmt($detail->joinCloseAt) }} · {{ $approved }} approved</span>
                    <span class="sa-sub ms-1">Only Maximum participants can change now.</span></div>
            @endif
            @php
                $joinModes = [
                    'REQUEST' => ['Request to Join – approve each request', 'A “Request to Join” button appears on the activity in Explore; an organiser approves or declines each request.'],
                    'AUTO'    => ['Join instantly – auto-approve', 'The button says “Join” and OTs join at once, until Maximum participants is reached.'],
                ];
            @endphp
            <fieldset class="mb-3" @disabled($lock)>
                <legend class="form-label fs-6 mb-2">How OTs join <span class="text-danger">*</span></legend>
                @foreach ($joinModes as $k => [$label, $help])
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="join_mode" id="saMode{{ $k }}" value="{{ $k }}" @checked($joinMode === $k)>
                        <label class="form-check-label" for="saMode{{ $k }}">{{ $label }}</label>
                        <div class="sa-sub">{{ $help }}</div>
                    </div>
                @endforeach
            </fieldset>
            <div id="saJoin" @if (! $allowJoin) hidden @endif>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="saMax" class="form-label">Maximum participants <span class="text-danger">*</span></label>
                        <input id="saMax" type="number" min="1" max="5000" name="max_participants" class="form-control" value="{{ $v('max_participants', $a->max_participants ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label for="saClose" class="form-label">Join requests close <span class="sa-sub">(optional)</span></label>
                        <input id="saClose" type="datetime-local" name="join_close_at" class="form-control" @disabled($lock) value="{{ $v('join_close_at', $close?->format('Y-m-d\TH:i')) }}" aria-describedby="saCloseHint">
                        <div id="saCloseHint" class="sa-sub mt-1">Leave empty to take requests until the activity starts.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="saWho" class="form-label">Who can ask to join <span class="text-danger">*</span></label>
                        <select id="saWho" name="who_can_join" class="form-select" @disabled($lock)>
                            @foreach ($whoCanJoin as $k => $label)
                                <option value="{{ $k }}" @selected($v('who_can_join', $a->who_can_join ?? 'COURSE') === $k)>{{ $k === 'COURSE' ? 'All OTs of the ' . $courseName : 'OTs of my House' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="sa-sub mt-2">Approved OTs are added to the participant list in section 4 automatically. Requests that are still pending when requests close are declined automatically.</div>
            </div>
        </section>

        {{-- 4. Plan and participants (Super Admin only) --}}
        <section class="sa-card p-3 p-md-4 mb-3" aria-labelledby="saS4" style="border-color: #93a5d6">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                <div class="d-flex gap-2"><span class="sa-step">4</span><div><h2 id="saS4" class="h6 fw-bold mb-0">Plan and participants</h2><div class="sa-sub">Not shown in Explore</div></div></div>
                <span class="sa-lock align-self-start"><i class="bi bi-lock-fill" aria-hidden="true"></i> Visible only to the Super Admin</span>
            </div>
            <label for="saGoal" class="form-label">Main goal of the activity <span class="text-danger">*</span></label>
            <textarea id="saGoal" name="main_goal" rows="2" class="form-control mb-3" maxlength="5000" data-publish-required>{{ $v('main_goal', $a->main_goal ?? '') }}</textarea>

            <label for="saArr" class="form-label">Arrangements and set-up <span class="text-danger">*</span></label>
            <textarea id="saArr" name="arrangements" rows="3" class="form-control mb-3" maxlength="5000" data-publish-required>{{ $v('arrangements', $a->arrangements ?? '') }}</textarea>

            @if ($isPub)
                <label for="saOutcome" class="form-label">Outcome (optional)</label>
                <input id="saOutcome" name="outcome_note" class="form-control mb-3" maxlength="500" placeholder="e.g. 53 units collected (goal 40)" value="{{ $v('outcome_note', $a->outcome_note ?? '') }}">
            @endif

            <label for="saSearch" class="form-label">OTs taking part (added by you)</label>
            <div class="border rounded p-2 mb-1">
                @if ($listLocked)
                    <div class="sa-sub mb-2"><i class="bi bi-lock-fill" aria-hidden="true"></i> {{ $timesLocked ? 'The activity has started' : 'Join requests have closed' }}, so this list is closed. {{ $coEditor ? 'The office bearer who posted it adds OTs who turn up.' : 'Add OTs who turn up under “Add OTs on the spot”.' }}</div>
                @endif
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2" @if ($listLocked) hidden @endif>
                    <div class="position-relative flex-grow-1" style="min-width: 16rem">
                        <i class="bi bi-search position-absolute" style="left:.6rem;top:.55rem;color:var(--bs-secondary-color)" aria-hidden="true"></i>
                        <input id="saSearch" type="search" class="form-control ps-4" placeholder="Search OTs by name or OT code" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="saResults" aria-autocomplete="list">
                        <ul id="saResults" class="list-group position-absolute w-100 shadow sa-dropdown" style="z-index: 1060; max-height: 260px; overflow:auto" role="listbox" hidden></ul>
                    </div>
                    <label class="btn btn-outline-primary btn-sm mb-0">
                        <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Upload a list (Excel)
                        <input id="saUpload" type="file" accept=".xlsx,.xls,.csv" hidden aria-describedby="saUploadHint">
                    </label>
                    <a class="btn btn-link btn-sm px-1" href="{{ $routes['format'] }}"><i class="bi bi-download" aria-hidden="true"></i> Download format</a>
                </div>
                @if ($creatorHouse)
                    <div id="saHouseHint" class="alert alert-info py-1 px-2 small mb-2" @if (! ($allowJoin && $v('who_can_join', $a->who_can_join ?? 'COURSE') === 'HOUSE')) hidden @endif>
                        Only OTs of {{ $creatorHouse->name }} can be added, as the activity is open to the OTs of {{ $admin ? 'the organiser’s' : 'your' }} House.
                    </div>
                @endif
                <div id="saUploadHint" class="sa-sub mb-2" @if ($listLocked) hidden @endif>Excel (.xlsx, .xls) or CSV, up to 2 MB, with the OT codes in the “OT Code” column (one per row, e.g. A20). Codes not of this course are skipped.</div>
                <div id="saChips" class="d-flex flex-wrap gap-2">
                    @foreach ($participants->whereIn('pk', $chosen) as $p)
                        <span class="sa-pill d-inline-flex align-items-center gap-1" data-pk="{{ $p->pk }}">{{ $p->name }} · {{ $p->code }}
                            <input type="hidden" name="participants[]" value="{{ $p->pk }}">
                            @unless ($listLocked)<button type="button" class="btn-close" style="font-size:.55rem" aria-label="Remove {{ $p->name }}"></button>@endunless
                        </span>
                    @endforeach
                </div>
                <div class="sa-sub mt-2" aria-live="polite">
                    @if ($isPub){{ $joined->count() }} joined through requests · @endif<span id="saCount">{{ count($chosen) }}</span> added by you{{ $isPub ? ' before' : '' }}@if ($isPub) · <span id="saSpotCount">{{ $onTheSpot->count() }}</span> added on the spot · <span id="saTotal" data-base="{{ $joined->count() + $onTheSpot->count() }}">{{ $joined->count() + count($chosen) + $onTheSpot->count() }}</span> in total @endif<span id="saMsg"></span>
                </div>
            </div>
            @if ($joined->isNotEmpty())
                <div class="sa-sub mb-3">Also taking part through join requests: {{ $joined->pluck('name')->implode(', ') }}.</div>
            @else
                <div class="mb-3"></div>
            @endif

            @if ($spotOpen && ! $coEditor)
                <div class="rounded p-3 mb-3" style="background:#fffbeb;border:1px solid #fcd34d" id="saSpotBox">
                    <div class="fw-bold mb-2"><i class="bi bi-person-plus-fill" aria-hidden="true"></i> Add OTs on the spot</div>
                    <label for="saSpotSearch" class="visually-hidden">Search OTs to add on the spot</label>
                    <input id="saSpotSearch" type="search" class="form-control mb-2" placeholder="Search OTs of the course by name or OT code" autocomplete="off">
                    <ul id="saSpotResults" class="list-group mb-2 sa-dropdown" hidden></ul>
                    @if ($onTheSpot->isNotEmpty())
                        <div class="sa-sub mb-1">Added on the spot</div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            @foreach ($onTheSpot as $p)
                                <span class="sa-pill">{{ $p->name }} · {{ $p->code }} <span class="text-warning-emphasis">On the spot · {{ $p->addedAt?->format('h:i A') }}</span></span>
                            @endforeach
                        </div>
                    @endif
                    <div id="saSpotChips" class="d-flex flex-wrap gap-2 mb-2">
                        @foreach (\App\Services\ClubSociety\SocietyActivityService::courseStudents($mine->course, '', 0, array_map('intval', old('on_the_spot', [])) ?: [0]) as $p)
                            <span class="sa-pill d-inline-flex align-items-center gap-1" data-spot="{{ $p->pk }}">{{ $p->name }} · {{ $p->code }} <span class="text-warning-emphasis">On the spot · not saved</span>
                                <input type="hidden" name="on_the_spot[]" value="{{ $p->pk }}">
                                <button type="button" class="btn-close" style="font-size:.55rem" aria-label="Remove {{ $p->name }}"></button>
                            </span>
                        @endforeach
                    </div>
                    <div class="sa-sub">OTs added on the spot are notified, appear in the participant list sent to the Super Admin with an “Added on the spot” tag and time, and count towards the participant limit.@if ($allowJoin) You can raise the limit in section 3 (now {{ $a->max_participants }}).@endif</div>
                </div>
            @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="form-label">Co-organisers (office bearers of {{ $mine->name }})</div>
                    @forelse ($coOrganisers as $p)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="co_organisers[]" value="{{ $p->pk }}" id="saOrg{{ $p->pk }}" @checked(in_array($p->pk, $orgs, true)) @disabled($coEditor)>
                            <label class="form-check-label" for="saOrg{{ $p->pk }}">{{ $p->name }} <span class="sa-sub">· {{ $p->position }}</span></label>
                        </div>
                    @empty
                        <div class="sa-sub">No other office bearer in {{ $mine->name }}.</div>
                    @endforelse
                </div>
                <div class="col-6 col-md-3">
                    <label for="saExpected" class="form-label">Expected participants</label>
                    <input id="saExpected" type="number" min="0" max="5000" name="expected_participants" class="form-control" value="{{ $v('expected_participants', $a->expected_participants ?? '') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label for="saStaff" class="form-label">Staff volunteers</label>
                    <input id="saStaff" type="number" min="0" max="1000" name="staff_volunteers" class="form-control" value="{{ $v('staff_volunteers', $a->staff_volunteers ?? 0) }}">
                </div>
            </div>
        </section>

        <div class="d-flex flex-wrap justify-content-end gap-2 mb-4">
            <a href="{{ $routes['back'] }}" class="btn btn-outline-danger">Cancel</a>
            @if ($isPub)
                <button type="submit" name="action" value="publish" class="btn btn-primary" id="saSave">Save Changes</button>
            @else
                <button type="submit" name="action" value="draft" class="btn btn-outline-primary" formnovalidate>Save as Draft</button>
                <button type="submit" name="action" value="publish" class="btn btn-primary" id="saPublish">Publish Activity</button>
            @endif
        </div>
    </form>
    @if (session('sa_spot'))
        @php $sp = session('sa_spot'); $names = $sp['names']; $last = array_pop($names); @endphp
        <div class="modal fade" id="saSaved" tabindex="-1" aria-labelledby="saSavedTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header"><h2 class="modal-title h5" id="saSavedTitle">Changes Saved</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body text-center">
                        <div class="mb-2"><i class="bi bi-check-circle-fill text-success" style="font-size:2.2rem" aria-hidden="true"></i></div>
                        <div class="fw-bold mb-2">{{ count($sp['names']) }} {{ count($sp['names']) === 1 ? 'OT' : 'OTs' }} added on the spot</div>
                        <p class="sa-sub mb-0">{{ $names ? implode(', ', $names) . ' and ' . $last : $last }} {{ count($sp['names']) === 1 ? 'is' : 'are' }} now on the participant list ({{ $sp['total'] }} in total) and {{ count($sp['names']) === 1 ? 'has' : 'have' }} been notified. The Super Admin sees them tagged “Added on the spot” with the time.</p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Keep Editing</button>
                        <a class="btn btn-primary" href="{{ $routes['back'] }}">{{ $admin ? 'Back to the activity' : 'Back to My Activities' }}</a>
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
    const saved = document.getElementById('saSaved');
    if (saved && window.bootstrap) { new bootstrap.Modal(saved).show(); }
    const form = document.getElementById('saForm');
    const modes = [...form.querySelectorAll('input[name=join_mode]')];
    const allow = { get checked() { const m = modes.find((r) => r.checked); return ! m || m.value !== 'NONE'; } };
    const join = document.getElementById('saJoin');
    modes.forEach((r) => r.addEventListener('change', () => { join.hidden = ! allow.checked; }));

    // The creator's edit window follows the date and end time being typed.
    const until = document.getElementById('saUntil');
    if (until) {
        const dateIn = document.getElementById('saDate');
        const endIn = document.getElementById('saEnd');
        const pad = (n) => String(n).padStart(2, '0');
        const showUntil = () => {
            const d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateIn.value || '');
            const t = /^(\d{2}):(\d{2})/.exec(endIn.value || '');
            if (! d || ! t) return;
            const h = +t[1];
            until.textContent = d[3] + '/' + d[2] + '/' + d[1] + ', '
                + pad(h % 12 || 12) + ':' + t[2] + ' ' + (h < 12 ? 'AM' : 'PM');
        };
        dateIn.addEventListener('change', showUntil);
        endIn.addEventListener('change', showUntil);
    }
    const studentsUrl = @json($routes['students']);
    const sep = studentsUrl.includes('?') ? '&' : '?';
    // F-01: "OTs of my House" limits the searches and the upload to the organiser's House.
    const who = document.getElementById('saWho');
    const houseHint = document.getElementById('saHouseHint');
    const houseOnly = () => allow.checked && who && who.value === 'HOUSE';
    const houseQ = () => houseOnly() ? '&house=1' : '';
    const showHouse = () => { if (houseHint) houseHint.hidden = ! houseOnly(); };
    modes.forEach((r) => r.addEventListener('change', showHouse));
    if (who) who.addEventListener('change', showHouse);

    // Publishing needs every starred field; a draft needs only the title.
    form.addEventListener('submit', (e) => {
        const publish = e.submitter && e.submitter.value === 'publish';
        form.querySelectorAll('[data-publish-required]').forEach((el) => { el.required = publish; });
        if (publish && ! form.reportValidity()) { e.preventDefault(); return; }
        if (publish && e.submitter.id === 'saPublish' && ! confirm('Publish this activity? It will appear in Explore Activities for every OT of the course.')) { e.preventDefault(); }
        const spotN = document.querySelectorAll('[data-spot]').length;
        if (e.submitter && e.submitter.id === 'saSave' && ! confirm(spotN ? 'Save changes? ' + spotN + (spotN === 1 ? ' OT' : ' OTs') + ' added on the spot will be notified.' : 'Save changes? Every change is recorded with your name and time.')) { e.preventDefault(); }
    });

    const chips = document.getElementById('saChips');
    const count = document.getElementById('saCount');
    const msg = document.getElementById('saMsg');
    const search = document.getElementById('saSearch');
    const results = document.getElementById('saResults');
    const have = () => new Set([...chips.querySelectorAll('[data-pk]')].map((c) => c.dataset.pk));
    const recount = () => { count.textContent = chips.querySelectorAll('[data-pk]').length; };

    function addChip(p) {
        if (have().has(String(p.pk))) return false;
        const chip = document.createElement('span');
        chip.className = 'sa-pill d-inline-flex align-items-center gap-1';
        chip.dataset.pk = p.pk;
        chip.append(document.createTextNode(p.name + ' · ' + p.code + ' '));
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = 'participants[]'; input.value = p.pk;
        const x = document.createElement('button');
        x.type = 'button'; x.className = 'btn-close'; x.style.fontSize = '.55rem'; x.setAttribute('aria-label', 'Remove ' + p.name);
        chip.append(input, x);
        chips.append(chip);
        return true;
    }
    chips.addEventListener('click', (e) => {
        if (e.target.classList.contains('btn-close')) { e.target.closest('[data-pk]').remove(); recount(); }
    });

    let timer, seq = 0;
    search.addEventListener('input', () => {
        clearTimeout(timer);
        const q = search.value.trim();
        if (q.length < 2) { results.hidden = true; search.setAttribute('aria-expanded', 'false'); return; }
        timer = setTimeout(async () => {
            const mine = ++seq;
            const url = studentsUrl + sep + 'q=' + encodeURIComponent(q) + houseQ();
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (mine !== seq || ! res.ok) return;
            const data = await res.json();
            results.innerHTML = '';
            const taken = have();
            (data.results || []).forEach((p) => {
                const li = document.createElement('li');
                li.className = 'list-group-item list-group-item-action';
                li.setAttribute('role', 'option');
                li.tabIndex = 0;
                li.textContent = p.name + ' · ' + p.code + (p.house ? ' · ' + p.house : '') + (taken.has(String(p.pk)) ? ' (added)' : '');
                const pick = () => { addChip(p); recount(); results.hidden = true; search.value = ''; search.focus(); };
                li.addEventListener('click', pick);
                li.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); pick(); } });
                results.append(li);
            });
            if (! results.children.length) {
                const li = document.createElement('li');
                li.className = 'list-group-item sa-sub';
                li.textContent = 'No OT of this course matches.';
                results.append(li);
            }
            results.hidden = false;
            search.setAttribute('aria-expanded', 'true');
        }, 250);
    });
    search.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); }
        if (e.key === 'ArrowDown' && ! results.hidden && results.firstElementChild) { e.preventDefault(); results.firstElementChild.focus(); }
        if (e.key === 'Escape') { results.hidden = true; }
    });
    document.addEventListener('click', (e) => { if (! results.contains(e.target) && e.target !== search) results.hidden = true; });

    document.getElementById('saUpload').addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (! file) return;
        const body = new FormData();
        body.append('list', file);
        body.append('body', '{{ $mine->body }}');
        if (houseOnly()) body.append('house', '1');
        body.append('_token', form.querySelector('input[name=_token]').value);
        msg.textContent = ' · reading the file…';
        const res = await fetch(@json($routes['upload']), { method: 'POST', body, headers: { 'Accept': 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (! res.ok) { msg.textContent = ' · ' + (data.message || 'The file could not be read.'); e.target.value = ''; return; }
        let added = 0;
        (data.results || []).forEach((p) => { if (addChip(p)) added++; });
        recount();
        msg.textContent = ' · ' + data.message + ' ' + added + ' added.';
        e.target.value = '';
    });

    // I-04: on-the-spot additions.
    const spotSearch = document.getElementById('saSpotSearch');
    if (spotSearch) {
        const spotResults = document.getElementById('saSpotResults');
        const spotChips = document.getElementById('saSpotChips');
        const spotCount = document.getElementById('saSpotCount');
        const total = document.getElementById('saTotal');
        const taken = () => new Set([...document.querySelectorAll('[data-pk],[data-spot]')].map((c) => c.dataset.pk || c.dataset.spot));
        const recountSpot = () => {
            const saved = {{ $onTheSpot->count() }};
            const n = spotChips.querySelectorAll('[data-spot]').length;
            if (spotCount) spotCount.textContent = saved + n;
            if (total) total.textContent = Number(total.dataset.base) + chips.querySelectorAll('[data-pk]').length + n;
        };
        chips.addEventListener('click', () => setTimeout(recountSpot));
        spotChips.addEventListener('click', (e) => {
            if (e.target.classList.contains('btn-close')) { e.target.closest('[data-spot]').remove(); recountSpot(); }
        });
        const time = () => new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', hour12: true }).toUpperCase();
        let spotTimer, spotSeq = 0;
        spotSearch.addEventListener('input', () => {
            clearTimeout(spotTimer);
            const q = spotSearch.value.trim();
            if (q.length < 2) { spotResults.hidden = true; return; }
            spotTimer = setTimeout(async () => {
                const mine = ++spotSeq;
                const res = await fetch(studentsUrl + sep + 'q=' + encodeURIComponent(q) + houseQ(), { headers: { 'Accept': 'application/json' } });
                if (mine !== spotSeq || ! res.ok) return;
                const data = await res.json();
                spotResults.innerHTML = '';
                const have = taken();
                (data.results || []).forEach((p) => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item d-flex justify-content-between align-items-center gap-2';
                    const label = document.createElement('div');
                    label.innerHTML = '<div class="fw-medium"></div><div class="sa-sub"></div>';
                    label.firstChild.textContent = p.name + ' · ' + p.code;
                    label.lastChild.textContent = p.house || '';
                    li.append(label);
                    if (have.has(String(p.pk))) {
                        const s = document.createElement('span'); s.className = 'sa-sub'; s.textContent = 'Already taking part'; li.append(s);
                    } else {
                        const b = document.createElement('button');
                        b.type = 'button'; b.className = 'btn btn-sm btn-outline-primary'; b.textContent = '+ Add';
                        b.addEventListener('click', () => {
                            const chip = document.createElement('span');
                            chip.className = 'sa-pill d-inline-flex align-items-center gap-1';
                            chip.dataset.spot = p.pk;
                            chip.append(document.createTextNode(p.name + ' · ' + p.code + ' '));
                            const tag = document.createElement('span'); tag.className = 'text-warning-emphasis'; tag.textContent = 'On the spot · ' + time();
                            const input = document.createElement('input'); input.type = 'hidden'; input.name = 'on_the_spot[]'; input.value = p.pk;
                            const x = document.createElement('button'); x.type = 'button'; x.className = 'btn-close'; x.style.fontSize = '.55rem'; x.setAttribute('aria-label', 'Remove ' + p.name);
                            chip.append(tag, input, x);
                            spotChips.append(chip);
                            recountSpot();
                            spotResults.hidden = true; spotSearch.value = ''; spotSearch.focus();
                        });
                        li.append(b);
                    }
                    spotResults.append(li);
                });
                if (! spotResults.children.length) {
                    const li = document.createElement('li'); li.className = 'list-group-item sa-sub'; li.textContent = 'No OT of this course matches.'; spotResults.append(li);
                }
                spotResults.hidden = false;
            }, 250);
        });
        spotSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    }
})();
</script>
@endpush
