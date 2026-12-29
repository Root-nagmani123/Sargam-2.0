@extends('admin.layouts.master')

@section('title', 'Club and Society Result Drive')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>
    .nd-page .nd-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .nd-page .nd-sub, .nd-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .nd-page .nd-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .2rem .65rem; border-radius: 999px;
        font-size: .8125rem; font-weight: 600; background: var(--bs-secondary-bg); }
    .nd-page .nd-chip-ok { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .nd-page .nd-chip-warn { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
    .nd-page .nd-avatar { width: 28px; height: 35px; border-radius: .25rem; object-fit: cover; background: var(--bs-secondary-bg);
        display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); flex: none; }
    .nd-page tr.nd-out td { color: var(--bs-secondary-color); }
    .nd-page tr.nd-chief td { background: var(--bs-success-bg-subtle); }
    /* Stage 1 result: selected women light pink, selected men light blue */
    .nd-page tr.nd-sel-f > td { background-color: #fde4ef; }
    .nd-page tr.nd-sel-m > td { background-color: #e3f0ff; }
    .nd-page .select2-container { width: 100% !important; }
</style>
@endpush

@section('setup_content')
@php
    $NS  = \App\Services\ClubSociety\NominationService::class;
    $dt  = fn ($v) => $v ? $NS::at($v)->format('d/m/Y, h:i A') : '—';
    $gen = fn ($g) => ['F' => 'F', 'M' => 'M'][$g ?? ''] ?? '—';
    $who = function ($p) {
        if (! $p) { return '—'; }
        $img = $p->photo
            ? '<img src="' . e($p->photo) . '" alt="" class="nd-avatar">'
            : '<span class="nd-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>';
        return '<div class="d-flex align-items-center gap-2">' . $img . '<span class="fw-semibold">' . e($p->name) . '</span></div>';
    };
    $outcomeText = [
        'SELECTED' => 'Selected', 'MOVED_UP' => 'Selected', 'SKIPPED_GENDER' => 'Skipped',
        'BELOW_LIMIT' => 'Not selected', 'ADDED' => 'Selected (DN/ADN)',
    ];
@endphp

<div class="container-fluid nd-page">
    <x-breadcrum title="Club and Society Result Drive" />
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

    <div class="nd-card p-3 p-md-4 mb-3">
        <form method="GET" action="{{ route('master.election.draw.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-lg-5">
                <label for="ndCourse" class="form-label fw-semibold">Course</label>
                <span id="ndCourseHint" class="visually-hidden">Choosing a course opens its page.</span>
                <select id="ndCourse" aria-describedby="ndCourseHint" name="course" class="form-select" data-searchable="true" data-placeholder="Search a course" onchange="this.form.submit()">
                    @forelse ($courses as $course)
                        <option value="{{ $course->pk }}" @selected($coursePk === $course->pk)>{{ $course->label }}</option>
                    @empty
                        <option value="">No course has Election Rules yet</option>
                    @endforelse
                </select>
            </div>
            <div class="col-auto"><noscript><button type="submit" class="btn btn-outline-primary">Open</button></noscript></div>
            <div class="col-auto ms-auto d-flex gap-2">
                @if ($coursePk)
                    @php
                        $resultUrl = fn ($format, $query) => route('master.election.draw.result.export', ['course' => $coursePk, 'format' => $format] + $query);
                        $exports   = array_filter([
                            $housePk ? [optional($houses->firstWhere('pk', $housePk))->group_name . ' – Stage 1 result', ['house' => $housePk]] : null,
                            ['All Houses – Stage 1 result', ['house' => 'all']],
                            ['All societies – Stage 2 result', ['stage' => 2]],
                        ]);
                    @endphp
                    <div class="dropdown">
                        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download" aria-hidden="true"></i> Download</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            @foreach ($exports as [$title, $query])
                                @unless ($loop->first)<li><hr class="dropdown-divider"></li>@endunless
                                <li><h3 class="dropdown-header">{{ $title }}</h3></li>
                                <li><a class="dropdown-item" href="{{ $resultUrl('pdf', $query) }}"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> PDF</a></li>
                                <li><a class="dropdown-item" href="{{ $resultUrl('excel', $query) }}"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i> Excel (.xlsx)</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <a class="btn btn-outline-secondary" href="{{ route('master.election.draw.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> All drives</a>
            </div>
        </form>
        <p class="nd-sub mt-3 mb-0">
            Stage 1 is run once per House in its house meeting and is locked with a Run ID. An OT selected for two posts keeps one;
            the released seat goes to the next eligible nominee. The Chief Steward is then drawn from the House's Stewards.
        </p>
    </div>

    @if (! $coursePk)
        <div class="nd-card p-4 text-center nd-sub">Set up Election Rules for a course first.</div>
    @else
        @include('admin.master.nomination_draw._schedule')

        @php
            // A re-run is allowed until the appointment order is published; Stage 1 also stops once Stage 2 has run.
            $orderOpen  = ($order->status ?? null) !== 'PUBLISHED';
            $stage2Done = $societies->contains(fn ($s) => (bool) $s->run);
        @endphp
        @if ($board || $bodyBoard)
            {{-- "Open" shows one House or society on its own page. --}}
            <div class="mb-3">
                <a class="btn btn-outline-secondary" href="{{ route('master.election.draw.index', ['course' => $coursePk]) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Drive overview</a>
            </div>
        @else
        {{-- Figma 02: Drive Overview --}}
        <div class="nd-card p-3 p-md-4 mb-3">
            <h2 class="h6 fw-bold">Drive overview</h2>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th scope="col">House</th><th scope="col">Venue</th><th scope="col">Nominations</th><th scope="col">Seats</th><th scope="col">Shortfall</th><th scope="col">Stage 1</th><th scope="col">Chief Steward</th><th scope="col"><span class="visually-hidden">Action</span></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($overview->houses as $h)
                            <tr @if ($housePk === $h->pk) class="table-active" @endif>
                                <td class="fw-semibold">{{ $h->name }}</td>
                                <td>{{ $h->venue ?: '—' }}</td>
                                <td>{{ $h->nominations }}</td>
                                <td>{{ $h->seats }}</td>
                                <td>{{ $h->shortfall ?: '—' }}</td>
                                <td>
                                    <span class="nd-chip {{ $h->status === 'Done' ? 'nd-chip-ok' : ($h->status === 'Not ready' ? 'nd-chip-warn' : '') }}">{{ $h->status }}</span>
                                    @if ($h->stage1)<div class="nd-sub">{{ $h->stage1->run_code }}</div>@endif
                                </td>
                                <td>{{ $h->chief->name ?? '—' }}</td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('master.election.draw.index', ['course' => $coursePk, 'house' => $h->pk]) }}">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="nd-sub">This course has no House Groups.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @foreach ($overview->warnings as $w)
                <div class="alert alert-warning mt-3 mb-0" role="status"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> {{ $w }}</div>
            @endforeach
        </div>

        {{-- Figma 02, lower table: Stage 2 per society --}}
        <div class="nd-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <div>
                    <h2 class="h6 fw-bold mb-1">Stage 2 – positions in clubs and societies</h2>
                    <div class="nd-sub">Members selected in all Houses are drawn again; the draw order sets the position.</div>
                </div>
                <a class="btn btn-outline-primary align-self-start" href="{{ route('master.election.draw.order.show', ['course' => $coursePk]) }}">
                    Appointment Order @if ($order) <span class="nd-chip ms-1 {{ $order->status === 'PUBLISHED' ? 'nd-chip-ok' : '' }}">{{ $order->status === 'PUBLISHED' ? 'Published' : 'Draft' }}</span> @endif
                </a>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th scope="col">Club / Society</th><th scope="col">Members</th><th scope="col">Positions (Stage 2)</th><th scope="col">Gender rule</th><th scope="col">Stage 2</th><th scope="col"><span class="visually-hidden">Action</span></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($societies as $s)
                            <tr @if ($bodyPk === $s->pk) class="table-active" @endif>
                                <td class="fw-semibold">{{ $s->name }}</td>
                                <td>{{ $s->members }}</td>
                                <td>{{ $s->positions }}</td>
                                <td>{{ $s->applies === null ? '—' : ($s->applies ? 'Applies (warning only)' : 'Not specified') }}</td>
                                <td>
                                    <span class="nd-chip {{ $s->status === 'Done' ? 'nd-chip-ok' : ($s->status === 'Not ready' ? 'nd-chip-warn' : '') }}">{{ $s->status }}</span>
                                    @if ($s->run)<div class="nd-sub">{{ $s->run->run_code }}</div>@endif
                                </td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('master.election.draw.index', ['course' => $coursePk, 'body' => $s->pk]) }}">Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="nd-sub">This course has no societies in Election Rules.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if ($bodyBoard)
            {{-- Figma 10: Stage 2 role allocation --}}
            @php $bb = $bodyBoard; $rd = $bb->readiness; @endphp
            @php $canStage2 = $canEdit && ! $rd->blocking && $rd->members->isNotEmpty() && (! $bb->run || $orderOpen); @endphp
            <h2 class="h5 fw-bold mt-4 mb-3">{{ $bb->body->name }} – Stage 2</h2>
            <div class="nd-card p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <div class="d-flex flex-wrap gap-2">
                        <span class="nd-chip">Members {{ $bb->run ? $bb->rows->count() : $rd->members->count() }}</span>
                        <span class="nd-chip {{ $rd->ruleMet ? '' : 'nd-chip-warn' }}">Women {{ $rd->women }} · Men {{ $rd->men }}</span>
                        <span class="nd-chip">{{ $rd->applies ? ($rd->ruleMet ? "{$rd->label} met" : "{$rd->label} not met: recorded as a warning") : 'Gender rule not specified' }}</span>
                    </div>
                    @if ($canStage2)
                        <button type="button" class="btn {{ $bb->run ? 'btn-outline-primary' : 'btn-primary' }}" data-bs-toggle="modal" data-bs-target="#ndStage2Modal">
                            @if ($bb->run)<i class="bi bi-arrow-repeat" aria-hidden="true"></i> Run Stage 2 again @else Run Stage 2 @endif
                        </button>
                    @endif
                </div>
                <p class="nd-sub">Draw order sets the position: {{ collect($rd->slots)->map(fn ($s, $i) => ($i + 1) . ' ' . $s->title)->implode(' · ') }}</p>

                @if ($bb->run)
                    <div class="nd-sub mb-2">Run ID <span class="fw-semibold">{{ $bb->run->run_code }}</span> · {{ $dt($bb->run->run_at) }} · {{ $bb->run->venue ?: '—' }}
                        · Run by {{ $bb->employees[(int) $bb->run->run_by_employee_pk] ?? '—' }}
                        @if ($bb->run->witness_employee_pk) · In presence of {{ $bb->employees[(int) $bb->run->witness_employee_pk] ?? '—' }}@endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th scope="col">Draw</th><th scope="col">Member</th><th scope="col">OT Code</th><th scope="col">House</th><th scope="col">Gender</th><th scope="col">Position allocated</th><th scope="col">Stage 1 Run ID</th></tr></thead>
                            <tbody>
                                @foreach ($bb->rows as $r)
                                    <tr><td>{{ $r->rank }}</td><td>{!! $who($r->person) !!}</td><td>{{ $r->person->code ?? '—' }}</td><td>{{ $r->house }}</td><td>{{ $gen($r->gender) }}</td><td class="fw-semibold">{{ $r->position }}</td><td>{{ $r->runCode }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    @if ($rd->blocking)
                        <div class="alert alert-danger mb-3" role="alert">
                            <p class="fw-semibold mb-1">Stage 2 cannot run yet:</p>
                            <ul class="mb-0">@foreach ($rd->blocking as $b)<li>{{ $b }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th scope="col">Member</th><th scope="col">OT Code</th><th scope="col">House</th><th scope="col">Gender</th><th scope="col">Stage 1 Run ID</th></tr></thead>
                            <tbody>
                                @forelse ($rd->members as $m)
                                    <tr><td>{!! $who($m->person) !!}</td><td>{{ $m->person->code ?? '—' }}</td><td>{{ $m->house }}</td><td>{{ $gen($m->gender) }}</td><td>{{ $m->runCode }}</td></tr>
                                @empty
                                    <tr><td colspan="5" class="nd-sub">No members yet: they come from the Houses' Stage 1.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($canStage2)
                @include('admin.master.nomination_draw._run_modal', [
                    'id' => 'ndStage2Modal', 'title' => ($bb->run ? 'Run Stage 2 again – ' : 'Run Stage 2 – ') . $bb->body->name, 'button' => 'Run and lock',
                    'rerun' => (bool) $bb->run,
                    'action' => route('master.election.draw.stage2', ['course' => $coursePk, 'body' => $bb->body->pk]),
                    'board' => (object) ['stage1' => null, 'venue' => $bb->venue, 'employees' => [], 'rule' => $bb->rule, 'staff' => $bb->staff],
                ])
            @endif
        @endif

        @if ($board)
            @php
                $houseName = optional($houses->firstWhere('pk', $housePk))->group_name;
                $s1 = $board->stage1;
                $canStage1Again = $canEdit && $s1 && $orderOpen && ! $stage2Done;
                $canChief = $canEdit && $s1 && $board->conflicts->isEmpty() && $board->open->isEmpty() && (! $board->chief || $orderOpen);
            @endphp
            <h2 class="h5 fw-bold mt-4 mb-3">{{ $houseName }}</h2>

            @if (! $s1)
                {{-- Figma 05: before the draw --}}
                @php $ready = $board->readiness; @endphp
                <div class="nd-card p-3 p-md-4 mb-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                        <h3 class="h6 fw-bold mb-0">Stage 1 – random draw</h3>
                        @if ($canEdit && ! $ready->blocking)
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ndStage1Modal">Run Stage 1</button>
                        @endif
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th scope="col">Post</th><th scope="col">Seats</th><th scope="col">Eligible</th><th scope="col">Women</th><th scope="col">Men</th><th scope="col">Rule applied</th></tr></thead>
                            <tbody>
                                @foreach ($ready->posts as $p)
                                    <tr>
                                        <td>{{ $p->title }}</td><td>{{ $p->seats }}</td><td>{{ $p->eligible }}@if ($p->dnAdn) <span class="nd-chip nd-chip-warn">short</span>@endif</td>
                                        <td>{{ $p->women }}</td><td>{{ $p->men }}</td><td>{{ $p->applied }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($ready->blocking)
                        <div class="alert alert-danger mt-3 mb-0" role="alert">
                            <p class="fw-semibold mb-1">Stage 1 cannot run yet:</p>
                            <ul class="mb-0">@foreach ($ready->blocking as $b)<li>{{ $b }}</li>@endforeach</ul>
                        </div>
                    @endif
                    @foreach ($ready->warnings as $w)
                        <div class="alert alert-warning mt-3 mb-0" role="status">{{ $w }}</div>
                    @endforeach
                </div>

                @if ($canEdit && ! $ready->blocking)
                    @include('admin.master.nomination_draw._run_modal', [
                        'id' => 'ndStage1Modal', 'title' => "Run Stage 1 – {$houseName}", 'button' => 'Run and lock',
                        'action' => route('master.election.draw.stage1', ['course' => $coursePk, 'house' => $housePk]),
                        'posts' => $ready->posts,
                    ])
                @endif
            @else
                {{-- Figma 07: Stage 1 result --}}
                <div class="nd-card p-3 p-md-4 mb-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                        <div>
                            <h3 class="h6 fw-bold mb-1">Stage 1 result</h3>
                            <div class="nd-sub">
                                Run ID <span class="fw-semibold">{{ $s1->run_code }}</span> · {{ $dt($s1->run_at) }} · {{ $s1->venue ?: '—' }}
                                · Run by {{ $board->employees[(int) $s1->run_by_employee_pk] ?? '—' }}
                                @if ($s1->witness_employee_pk) · In presence of {{ $board->employees[(int) $s1->witness_employee_pk] ?? '—' }}@endif
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-items-start">
                            <span class="nd-chip">Seats filled {{ $board->summary->filled }} of {{ $board->summary->seats }}</span>
                            <span class="nd-chip">Women {{ $board->summary->women }} · Men {{ $board->summary->men }}</span>
                            <span class="nd-chip {{ $board->summary->twoPost ? 'nd-chip-warn' : '' }}">Selected for two posts: {{ $board->summary->twoPost }}</span>
                            @if ($canStage1Again)
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ndStage1Modal"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Run Stage 1 again</button>
                            @endif
                        </div>
                    </div>
                    @if ($s1->remarks)<p class="nd-sub mb-2">Remarks: {{ $s1->remarks }}</p>@endif

                    @foreach ($board->results as $post)
                        @continue($post->rows->isEmpty())
                        <h4 class="h6 fw-bold mt-4 mb-2">{{ $post->title }}
                            <span class="nd-sub fw-normal">· {{ $post->held }} of {{ $post->seats }} seat{{ $post->seats > 1 ? 's' : '' }} · Women {{ $post->women }} · Men {{ $post->men }}</span>
                        </h4>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th scope="col">Rank</th><th scope="col">Nominee</th><th scope="col">OT Code</th><th scope="col">Gender</th><th scope="col">Result</th><th scope="col">Remarks</th></tr></thead>
                                <tbody>
                                    @foreach ($post->rows as $r)
                                        @php
                                            $holds = in_array($r->seat, ['HELD', 'FILLED'], true);
                                            $result = $r->seat === 'RELEASED' ? 'Released' : ($r->seat === 'FILLED' && $r->outcome !== 'ADDED' ? 'Selected (replacement)' : ($outcomeText[$r->outcome] ?? $r->outcome));
                                            $notes = array_filter([
                                                $r->remark,
                                                $holds && $r->alsoHolding ? 'Also selected as ' . implode(', ', $r->alsoHolding) : null,
                                                $r->seatRemark,
                                            ]);
                                        @endphp
                                        <tr class="{{ $holds ? (['F' => 'nd-sel-f', 'M' => 'nd-sel-m'][$r->gender ?? ''] ?? '') : 'nd-out' }}">
                                            <td>{{ $r->rank }}</td>
                                            <td>{!! $who($r->person) !!}</td>
                                            <td>{{ $r->person->code ?? '—' }}</td>
                                            <td>{{ $gen($r->gender) }}</td>
                                            <td>{{ $result }}</td>
                                            <td>{{ implode(' · ', $notes) ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>

                {{-- Figma 08 / E2: two-post choices --}}
                @if ($board->conflicts->isNotEmpty())
                    <div class="nd-card p-3 p-md-4 mb-3">
                        <h3 class="h6 fw-bold">Resolve two-post selections</h3>
                        <p class="nd-sub">Each OT below was selected for more than one post and keeps one. The choice is confirmed by the DN/ADN and cannot be changed afterwards.</p>
                        @foreach ($board->conflicts as $i => $c)
                            <form method="POST" action="{{ route('master.election.draw.two_post', ['run' => $s1->pk]) }}" class="border rounded-3 p-3 mb-3">
                                @csrf
                                <input type="hidden" name="student" value="{{ $c->student->pk }}">
                                <div class="mb-2">{!! $who($c->student) !!}
                                    <div class="nd-sub mt-1">Selected as {{ $c->holding->map(fn ($h) => "{$h->title} (rank {$h->rank})")->implode(' and ') }}</div>
                                </div>
                                <fieldset class="mb-3" @disabled(! $canEdit)>
                                    <legend class="form-label fw-semibold fs-6">Post the OT keeps <span class="text-danger">*</span></legend>
                                    @foreach ($c->options as $o)
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="radio" name="keep" value="{{ $o->postPk }}" id="ndKeep{{ $i }}-{{ $o->postPk }}" required>
                                            <label class="form-check-label" for="ndKeep{{ $i }}-{{ $o->postPk }}">
                                                <span class="fw-semibold">Keep {{ $o->title }}</span>
                                                @foreach ($o->effects as $e)<span class="d-block nd-sub">{{ $e }}</span>@endforeach
                                            </label>
                                        </div>
                                    @endforeach
                                </fieldset>
                                @if ($canEdit)
                                    <div class="row g-3 align-items-end">
                                        <div class="col-12 col-md-5">
                                            <label for="ndConfirmBy{{ $i }}" class="form-label fw-semibold">Choice confirmed by</label>
                                            <select id="ndConfirmBy{{ $i }}" name="employee" class="form-select">
                                                <option value="">Choose the DN or ADN</option>
                                                @foreach ($board->staff as $s)<option value="{{ $s->pk }}">{{ $s->label }}</option>@endforeach
                                            </select>
                                        </div>
                                        <div class="col-12 col-md-5">
                                            <label for="ndRemarks{{ $i }}" class="form-label fw-semibold">Remarks</label>
                                            <input type="text" id="ndRemarks{{ $i }}" name="remarks" class="form-control" maxlength="500">
                                        </div>
                                        <div class="col-12 col-md-2 d-grid">
                                            <button type="submit" class="btn btn-primary">Confirm</button>
                                        </div>
                                    </div>
                                @endif
                            </form>
                        @endforeach
                    </div>
                @endif

                {{-- Decision D-1: open seats --}}
                @if ($board->open->isNotEmpty())
                    <div class="nd-card p-3 p-md-4 mb-3">
                        <h3 class="h6 fw-bold">Open seats</h3>
                        <p class="nd-sub">No eligible nominee was left for these released seats. The DN/ADN adds a nomination and that OT takes the seat directly; the Run ID does not change.</p>
                        @foreach ($board->open as $o)
                            <div class="border rounded-3 p-3 mb-3">
                                <p class="mb-2"><span class="fw-semibold">{{ $o->released }}</span> · released by {{ $o->student->name ?? '—' }} (kept {{ $o->kept }})
                                    @if ($o->openReason === 'GENDER' && ! $o->next)<span class="nd-chip nd-chip-warn ms-1">Gender shortfall after two-post choice</span>@endif
                                </p>
                                @if ($o->next)
                                    {{-- The rule no longer waits for a gender nobody can supply: the seat can follow the draw order. --}}
                                    <form method="POST" action="{{ route('master.election.draw.open_seat.pass', ['choice' => $o->pk]) }}" class="mb-3">
                                        @csrf
                                        <p class="nd-sub mb-2">Next eligible in the draw order for {{ $o->released }}: <span class="fw-semibold">{{ $o->next->name }}</span>@if ($o->next->code) ({{ $o->next->code }})@endif. Give the seat to them, or choose an OT below.</p>
                                        @if ($canEdit)<button type="submit" class="btn btn-primary">Give the seat to {{ $o->next->name }}</button>@endif
                                    </form>
                                @endif
                                @if ($o->gender)<p class="nd-sub">Choose a {{ $o->gender === 'F' ? 'woman' : 'man' }} to meet the {{ $board->label }}.</p>
                                @elseif ($o->relaxed)<p class="nd-sub">No {{ $o->needed === 'F' ? 'woman' : 'man' }} of this House is free to take the seat, so the {{ $board->label }} cannot be met here; any free OT of the House may take it.</p>
                                @endif
                                @if ($o->candidates->isEmpty())<p class="nd-sub text-danger">No OT of this House is free to take this seat: every OT already holds a seat or is in the draw order for {{ $o->released }}.</p>@endif
                                @if ($canEdit && $board->rule->shortfall_mode === 'DN_ADN')
                                    <form method="POST" action="{{ route('master.election.draw.open_seat', ['choice' => $o->pk]) }}">
                                        @csrf
                                        <div class="row g-3 align-items-end">
                                            <div class="col-12 col-md-5">
                                                <label for="ndOpenStudent{{ $o->pk }}" class="form-label fw-semibold">Officer Trainee <span class="text-danger">*</span></label>
                                                <select id="ndOpenStudent{{ $o->pk }}" name="student" class="form-select nd-search" data-placeholder="Search by name or OT code" required>
                                                    <option value="">Choose an OT of this House</option>
                                                    @foreach ($o->candidates as $m)
                                                        <option value="{{ $m->pk }}">{{ $m->name }}{{ $m->code ? ' · ' . $m->code : '' }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 col-md-5">
                                                <label for="ndOpenBy{{ $o->pk }}" class="form-label fw-semibold">Nominated by <span class="text-danger">*</span></label>
                                                <select id="ndOpenBy{{ $o->pk }}" name="employee" class="form-select nd-search" data-placeholder="Search the DN or ADN" required>
                                                    <option value="">Choose the DN or ADN</option>
                                                    @foreach ($board->staff as $s)<option value="{{ $s->pk }}">{{ $s->label }}</option>@endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 col-md-2 d-grid"><button type="submit" class="btn btn-primary">Add Nomination</button></div>
                                        </div>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($board->choices->isNotEmpty())
                    <div class="nd-card p-3 p-md-4 mb-3">
                        <h3 class="h6 fw-bold">Two-post choices</h3>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th scope="col">Officer Trainee</th><th scope="col">Kept</th><th scope="col">Released</th><th scope="col">Seat goes to</th><th scope="col">Confirmed by</th><th scope="col">Confirmed on</th><th scope="col">Remarks</th></tr></thead>
                                <tbody>
                                    @foreach ($board->choices as $c)
                                        <tr>
                                            <td>{{ $c->student->name ?? '—' }}</td>
                                            <td>{{ $c->kept }}</td>
                                            <td>{{ $c->released }}</td>
                                            <td>
                                                @if ($c->replacement){{ $c->replacement->name }}{{ $c->via === 'DN_ADN' ? ' (DN/ADN nomination)' : '' }}
                                                @elseif ($c->via === 'VACANT') Vacant
                                                @else <span class="nd-chip nd-chip-warn">Open</span>
                                                @endif
                                            </td>
                                            <td>{{ $c->mode === 'HIGHER_RANK' ? 'Higher rank kept (Election Rules)' : ($c->confirmedBy ?? '—') }}</td>
                                            <td>{{ $dt($c->confirmedAt) }}</td>
                                            <td>{{ $c->remarks ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Figma 09: Chief Steward draw --}}
                <div class="nd-card p-3 p-md-4 mb-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                        <h3 class="h6 fw-bold mb-0">{{ $board->chiefTitle }} draw</h3>
                        @if ($canChief)
                            <button type="button" class="btn {{ $board->chief ? 'btn-outline-primary' : 'btn-primary' }}" data-bs-toggle="modal" data-bs-target="#ndChiefModal">
                                @if ($board->chief)<i class="bi bi-arrow-repeat" aria-hidden="true"></i> Run {{ $board->chiefTitle }} Draw again @else Run {{ $board->chiefTitle }} Draw @endif
                            </button>
                        @endif
                    </div>
                    @if ($board->chief)
                        @php $ch = $board->chief; @endphp
                        <div class="nd-sub mb-2">Run ID <span class="fw-semibold">{{ $ch->run_code }}</span> · {{ $dt($ch->run_at) }} · {{ $ch->venue ?: '—' }}
                            · Run by {{ $ch->run_by_employee_pk ? ($board->employees[(int) $ch->run_by_employee_pk] ?? '—') : '—' }}
                            @if ($ch->witness_employee_pk) · In presence of {{ $board->employees[(int) $ch->witness_employee_pk] ?? '—' }}@endif
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th scope="col">Draw order</th><th scope="col">{{ $board->stewardPost->title ?? 'Steward' }}</th><th scope="col">OT Code</th><th scope="col">Gender</th><th scope="col">Result</th></tr></thead>
                                <tbody>
                                    @foreach ($board->chiefOrder as $r)
                                        <tr class="{{ $r->outcome === 'CHIEF' ? 'nd-chief' : '' }}">
                                            <td>{{ $r->rank }}</td><td>{!! $who($r->person) !!}</td><td>{{ $r->person->code ?? '—' }}</td><td>{{ $gen($r->gender) }}</td>
                                            <td>{{ $r->outcome === 'CHIEF' ? $board->chiefTitle : ($board->stewardPost->title ?? 'Steward') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif ($board->conflicts->isNotEmpty() || $board->open->isNotEmpty())
                        <p class="nd-sub mb-0">The {{ $board->chiefTitle }} is drawn from the final {{ $board->stewardPost->title ?? 'Steward' }}s, once every two-post choice is confirmed and no seat is open.</p>
                    @else
                        <p class="nd-sub mb-0">Ready: the first in the shuffled order of the final {{ $board->stewardPost->title ?? 'Steward' }}s becomes {{ $board->chiefTitle }}.</p>
                    @endif
                </div>

                @if ($canChief)
                    @include('admin.master.nomination_draw._run_modal', [
                        'id' => 'ndChiefModal', 'title' => "{$board->chiefTitle} Draw" . ($board->chief ? ' again' : '') . " – {$houseName}", 'button' => 'Run and lock',
                        'action' => route('master.election.draw.chief', ['course' => $coursePk, 'house' => $housePk]),
                        'optional' => true, 'rerun' => (bool) $board->chief,
                    ])
                @endif

                @if ($canStage1Again)
                    @include('admin.master.nomination_draw._run_modal', [
                        'id' => 'ndStage1Modal', 'title' => "Run Stage 1 again – {$houseName}", 'button' => 'Run and lock',
                        'action' => route('master.election.draw.stage1', ['course' => $coursePk, 'house' => $housePk]),
                        'rerun' => true,
                        'rerunNote' => "The current Stage 1 result is replaced by a new draw with a new Run ID. Its two-post choices, DN/ADN seat nominations"
                            . ($board->chief ? " and the {$board->chiefTitle} draw" : '') . ' are cleared and must be done again. The earlier run stays on record.',
                    ])
                @endif
            @endif
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        if (!$.fn.select2) { return; }
        // Open-seat dropdowns: search the OTs and DN/ADN already listed on the page.
        $('.nd-search').each(function () {
            $(this).select2({
                width: '100%',
                placeholder: $(this).data('placeholder') || '',
                language: { noResults: function () { return 'No match'; } }
            });
        });
        $('.nd-employee').each(function () {
            $(this).select2({
                width: '100%',
                dropdownParent: $(this).closest('.modal'),
                placeholder: $(this).data('placeholder') || '',
                minimumInputLength: 2,
                ajax: {
                    url: @json(route('master.election.draw.employees')),
                    dataType: 'json',
                    delay: 250,
                    data: function (params) { return { q: params.term }; },
                    processResults: function (data) { return data; }
                }
            });
        });
    });
</script>
@endpush
