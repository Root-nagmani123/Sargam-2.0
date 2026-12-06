@extends('admin.layouts.master')

@section('title', 'Election Rules')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .er-page .er-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .er-page .er-card + .er-card { margin-top: 1rem; }
    .er-page .er-num { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem;
        border-radius: 50%; background: var(--bs-primary-bg-subtle); color: var(--bs-primary); font-weight: 600; font-size: .875rem; }
    .er-page .er-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .er-page .er-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .25rem .65rem; border-radius: 999px;
        background: var(--bs-secondary-bg); font-size: .8125rem; font-weight: 600; }
    .er-page tr.er-removed td { opacity: .45; text-decoration: line-through; }
    .er-page tr.er-removed td:last-child { opacity: 1; text-decoration: none; }
    .er-page .er-members { font-variant-numeric: tabular-nums; }
    .er-page .select2-container { width: 100% !important; }
</style>
@endpush

@section('setup_content')
@php
    // Read-only for anyone but the Super Admin; the server refuses their writes anyway.
    $readOnly = ! $canEdit;
    $locked   = $locked ?? false;
    $fmtDt    = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y, h:i A') : '—';
    $toInput  = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
@endphp

<div class="container-fluid cs-master-page er-page">
    <x-breadcrum title="Election Rules" />
    <x-session_message />

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <p class="fw-semibold mb-1">Nothing was saved. Please correct the following:</p>
            <ul class="mb-0">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Course picker --}}
    <div class="er-card p-3 p-md-4 mb-3">
        <form method="GET" action="{{ route('master.election.rules.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-lg-5">
                <label for="erCourse" class="form-label fw-semibold">Course</label>
                <span id="erCourseHint" class="visually-hidden">Choosing a course opens its page.</span>
                <select id="erCourse" aria-describedby="erCourseHint" name="course" class="form-select" data-searchable="true" data-placeholder="Search a course" onchange="this.form.submit()">
                    <option value="">Select a course</option>
                    @foreach ($courses as $course)
                        <option value="{{ $course->pk }}" @selected($coursePk === $course->pk)>{{ $course->label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-7 d-flex flex-wrap gap-2 justify-content-md-end align-items-center">
                <span class="er-chip"><i class="bi bi-lock-fill" aria-hidden="true"></i> Only Super Admin can edit</span>
                <noscript><button type="submit" class="btn btn-outline-primary">Open</button></noscript>
            </div>
        </form>
        <p class="er-sub mt-3 mb-0">
            Rules are set separately for each course. Changes apply only to the selected course and lock automatically
            when nominations open. Other roles can view these rules but cannot change them.
        </p>
    </div>

    @if (! $coursePk)
        <div class="er-card p-4 text-center er-sub">Select a course to see or set its Election Rules.</div>

    @elseif (! $rule)
        {{-- Not set up yet --}}
        <div class="er-card p-4">
            <h2 class="h5 fw-bold">{{ $courseLabel }} has no Election Rules yet</h2>

            @if ($houseGroups->isEmpty())
                <div class="alert alert-warning mt-3 mb-0" role="alert">
                    This course has no House Groups. Map its Houses under Course Group Mapping (group type "House Group")
                    before setting up the election.
                </div>
            @else
                <p class="er-sub">
                    Houses found for this course: {{ $houseGroups->pluck('group_name')->implode(', ') }}.
                </p>

                @if ($canEdit)
                    <div class="row g-4 mt-1">
                        <div class="col-12 col-lg-6">
                            <form method="POST" action="{{ route('master.election.rules.setup', ['course' => $coursePk]) }}">
                                @csrf
                                <h3 class="h6 fw-bold">Start from the default set-up</h3>
                                <p class="er-sub">
                                    Each House with a Chief Steward and 9 Stewards and a Steward post; the clubs/ societies
                                    mapped to this course in Club/ Society Programme Mapping, each with its roles from
                                    Club/ Society Role Programme Mapping and a representative post.
                                </p>
                                <button type="submit" class="btn btn-primary">Set up with defaults</button>
                            </form>
                        </div>
                        <div class="col-12 col-lg-6">
                            <form method="POST" action="{{ route('master.election.rules.copy', ['course' => $coursePk]) }}">
                                @csrf
                                <h3 class="h6 fw-bold">Copy from another course</h3>
                                <p class="er-sub">Copies rules, bodies, positions and posts. The nomination window and staff are not copied.</p>
                                @if ($copySources->isEmpty())
                                    <p class="er-sub mb-0">No course has Election Rules yet.</p>
                                @else
                                    <div class="d-flex gap-2">
                                        <label for="erCopyFrom" class="visually-hidden">Course to copy from</label>
                                        <select id="erCopyFrom" name="copy_from" class="form-select" required>
                                            <option value="">Choose a course</option>
                                            @foreach ($copySources as $src)
                                                <option value="{{ $src->pk }}">{{ $src->label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-outline-primary text-nowrap">Copy</button>
                                    </div>
                                @endif
                            </form>
                        </div>
                    </div>
                @else
                    <p class="er-sub mb-0">Only the Super Admin can set up Election Rules.</p>
                @endif
            @endif
        </div>

    @else
        @php
            $societies = $bodies->where('kind', 'SOCIETY');
            $postRows = old('posts') ?? $posts->map(fn ($p) => [
                'pk' => $p->pk, 'title' => $p->title, 'seats_per_house' => $p->seats_per_house,
                'feeds' => $p->feeds_body_pk === null ? 'HOUSE' : (string) $p->feeds_body_pk,
                'gender_rule' => $p->gender_rule, 'delete' => 0,
            ])->values()->all();
            // Only the Houses' positions are edited here; a society's come from Role Programme Mapping.
            $houseBodyPks = $bodies->where('kind', 'HOUSE')->pluck('pk')->map(fn ($p) => (int) $p)->all();
            $positionRows = old('positions') ?? $resps->flatten(1)->where('person_type', 'OT')
                ->filter(fn ($r) => in_array((int) $r->election_body_pk, $houseBodyPks, true))->map(fn ($r) => [
                'pk' => $r->pk, 'body_pk' => $r->election_body_pk, 'title' => $r->title, 'seats' => $r->seats, 'delete' => 0,
            ])->values()->all();
            $positionsByBody = collect($positionRows)->map(fn ($row, $i) => $row + ['i' => $i])->groupBy('body_pk');
            $divisor = (int) old('gender_min_divisor', $rule->gender_min_divisor);
            $examplePost = $posts->firstWhere('gender_rule', 'STAGE1');
        @endphp

        {{-- Status strip --}}
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <h2 class="h4 fw-bold mb-0 me-2">Election Rules – {{ $courseLabel }}</h2>
            <span class="er-chip">{{ $totals['bodies'] }} bodies</span>
            <span class="er-chip">{{ $totals['ot'] }} OT office bearers</span>
            <span class="er-chip">{{ $totals['staff'] }} staff</span>
            @if ($copiedFrom)
                <span class="er-chip">Copied from {{ $copiedFrom }}</span>
            @endif
        </div>

        @if ($locked)
            <div class="alert alert-info d-flex gap-2" role="status">
                <i class="bi bi-lock-fill" aria-hidden="true"></i>
                <div>Nominations opened on {{ $fmtDt($rule->nomination_open_at) }}, so these rules are locked.
                    Only card 7, "After the order is published", can still be changed.</div>
            </div>
        @endif

        @if ($problems)
            <div class="alert alert-warning" role="alert">
                <p class="fw-semibold mb-1">The seats do not add up yet:</p>
                <ul class="mb-0">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('master.election.rules.save', ['course' => $coursePk]) }}" id="erRulesForm" novalidate>
            @csrf

            <fieldset @disabled($readOnly || $locked)>

            {{-- 1 · Posts and seats per house --}}
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard1">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">1</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard1">Posts and seats per house</h3>
                        <div class="er-sub">Which posts OTs can nominate for, how many seats each House gets, and which body the selected OTs join</div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-2" id="erPostsTable">
                        <thead>
                            <tr>
                                <th scope="col">Post</th>
                                <th scope="col" style="width:10rem">Seats per house</th>
                                <th scope="col" style="width:18rem">Selected OTs join</th>
                                <th scope="col" style="width:6rem" class="text-center">Remove</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($postRows as $i => $row)
                                <tr class="{{ ! empty($row['delete']) ? 'er-removed' : '' }}">
                                    <td>
                                        <input type="hidden" name="posts[{{ $i }}][pk]" value="{{ $row['pk'] ?? '' }}">
                                        <label class="visually-hidden" for="erPostTitle{{ $i }}">Post name</label>
                                        <input type="text" class="form-control" id="erPostTitle{{ $i }}" name="posts[{{ $i }}][title]"
                                               value="{{ $row['title'] ?? '' }}" maxlength="100" required>
                                    </td>
                                    <td>
                                        <label class="visually-hidden" for="erPostSeats{{ $i }}">Seats per house for {{ $row['title'] ?? 'this post' }}</label>
                                        <input type="number" class="form-control" id="erPostSeats{{ $i }}" name="posts[{{ $i }}][seats_per_house]"
                                               value="{{ $row['seats_per_house'] ?? 1 }}" min="1" max="50" required>
                                    </td>
                                    <td>
                                        <label class="visually-hidden" for="erPostFeeds{{ $i }}">Body the selected OTs join</label>
                                        <select class="form-select" id="erPostFeeds{{ $i }}" name="posts[{{ $i }}][feeds]">
                                            <option value="HOUSE" @selected(($row['feeds'] ?? 'HOUSE') === 'HOUSE')>Own House</option>
                                            @foreach ($societies as $s)
                                                <option value="{{ $s->pk }}" @selected((string) ($row['feeds'] ?? '') === (string) $s->pk)>{{ $s->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="text-center">
                                        <input type="hidden" name="posts[{{ $i }}][delete]" value="0">
                                        <input type="checkbox" class="form-check-input er-remove" name="posts[{{ $i }}][delete]" value="1"
                                               aria-label="Remove {{ $row['title'] ?? 'this post' }}" @checked(! empty($row['delete']))>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <template id="erPostTemplate">
                    <tr>
                        <td>
                            <input type="hidden" name="posts[__i__][pk]" value="">
                            <input type="hidden" name="posts[__i__][gender_rule]" value="STAGE1">
                            <label class="visually-hidden" for="erPostTitle__i__">Post name</label>
                            <input type="text" class="form-control" id="erPostTitle__i__" name="posts[__i__][title]" maxlength="100" required>
                        </td>
                        <td>
                            <label class="visually-hidden" for="erPostSeats__i__">Seats per house</label>
                            <input type="number" class="form-control" id="erPostSeats__i__" name="posts[__i__][seats_per_house]" value="1" min="1" max="50" required>
                        </td>
                        <td>
                            <label class="visually-hidden" for="erPostFeeds__i__">Body the selected OTs join</label>
                            <select class="form-select" id="erPostFeeds__i__" name="posts[__i__][feeds]">
                                <option value="HOUSE">Own House</option>
                                @foreach ($societies as $s)
                                    <option value="{{ $s->pk }}">{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="text-center">
                            <input type="hidden" name="posts[__i__][delete]" value="0">
                            <input type="checkbox" class="form-check-input er-remove" name="posts[__i__][delete]" value="1" aria-label="Remove this post">
                        </td>
                    </tr>
                </template>
                <button type="button" class="btn btn-link px-0" id="erAddPost"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add post</button>
                <p class="er-sub mb-0">Chief Steward, President, Secretary, Treasurer and Coordinator are not nominated for: they are given by the second draw (card 5).</p>
            </section>

            {{-- 2 · Nominations --}}
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard2">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">2</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard2">Nominations</h3>
                        <div class="er-sub">How many posts an OT can hold nominations for, and the nomination window</div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label for="erMaxPosts" class="form-label fw-semibold">Maximum posts per OT</label>
                        <input type="number" class="form-control" id="erMaxPosts" name="max_nominations_per_ot"
                               value="{{ old('max_nominations_per_ot', $rule->max_nominations_per_ot) }}" min="1" max="10" required>
                        <div class="form-text">Self-nominations and accepted nominations by other OTs both count.</div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="erOpen" class="form-label fw-semibold">Nominations open (IST)</label>
                        <input type="datetime-local" class="form-control" id="erOpen" name="nomination_open_at"
                               value="{{ old('nomination_open_at', $toInput($rule->nomination_open_at)) }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="erClose" class="form-label fw-semibold">Nominations close (IST)</label>
                        <input type="datetime-local" class="form-control" id="erClose" name="nomination_close_at"
                               value="{{ old('nomination_close_at', $toInput($rule->nomination_close_at)) }}">
                    </div>
                    <div class="col-12">
                        <fieldset>
                            <legend class="form-label fw-semibold fs-6">If a post gets fewer nominations than seats</legend>
                            @php $shortfall = old('shortfall_mode', $rule->shortfall_mode); @endphp
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="shortfall_mode" id="erShortDn" value="DN_ADN" @checked($shortfall === 'DN_ADN')>
                                <label class="form-check-label" for="erShortDn">Nomination by the Director (DN/ ADN)</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="shortfall_mode" id="erShortVacant" value="VACANT" @checked($shortfall === 'VACANT')>
                                <label class="form-check-label" for="erShortVacant">Leave the seat vacant</label>
                            </div>
                        </fieldset>
                    </div>
                </div>
            </section>

            {{-- 3 · Gender balance --}}
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard3">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">3</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard3">Gender balance</h3>
                        <div class="er-sub">Minimum share of women and of men among those selected</div>
                    </div>
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-4">
                        <input type="hidden" name="gender_rule_enabled" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="erGenderOn" name="gender_rule_enabled" value="1"
                                   @checked(old('gender_rule_enabled', $rule->gender_rule_enabled))>
                            <label class="form-check-label fw-semibold" for="erGenderOn">Apply gender balance</label>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="erDivisor" class="form-label fw-semibold">Minimum share of each gender</label>
                        <select class="form-select" id="erDivisor" name="gender_min_divisor">
                            @foreach (\App\Services\ClubSociety\ElectionSetupService::GENDER_DIVISORS as $value => $label)
                                <option value="{{ $value }}" @selected($divisor === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                {{-- Figma R1 card 3: "Applies to", one box per post (QA sheet 16). A ticked
                     post keeps the stage it is checked in (Stage 1 for a post newly ticked);
                     an unticked one is not checked. The hidden NONE is sent when unticked. --}}
                <fieldset class="mt-3">
                    <legend class="form-label fw-semibold fs-6 mb-2">Applies to</legend>
                    <div class="d-flex flex-wrap gap-4">
                        @foreach ($postRows as $i => $row)
                            @php
                                $rule_   = $row['gender_rule'] ?? 'NONE';
                                $stage   = in_array($rule_, ['STAGE1', 'STAGE2'], true) ? $rule_ : 'STAGE1';
                                $feedsTo = ($row['feeds'] ?? 'HOUSE') === 'HOUSE' ? null : $societies->firstWhere('pk', (int) $row['feeds']);
                                $label   = $feedsTo ? $feedsTo->name : ($row['title'] ?? '');
                            @endphp
                            <div class="form-check mb-0">
                                <input type="hidden" name="posts[{{ $i }}][gender_rule]" value="NONE">
                                <input class="form-check-input" type="checkbox" id="erGender{{ $i }}" name="posts[{{ $i }}][gender_rule]"
                                       value="{{ $stage }}" @checked($rule_ !== 'NONE')
                                       title="{{ $stage === 'STAGE2' ? 'Checked in Stage 2, across all Houses' : 'Checked in Stage 1, within each House' }}">
                                <label class="form-check-label" for="erGender{{ $i }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                <p class="er-sub mt-3 mb-0">
                    @if ($examplePost)
                        Example: with {{ $examplePost->seats_per_house }} {{ $examplePost->title }} seats, at least
                        {{ (int) ceil($examplePost->seats_per_house / max(1, $divisor)) }} women and
                        {{ (int) ceil($examplePost->seats_per_house / max(1, $divisor)) }} men are selected.
                    @endif
                    A post added in card 1 is checked once it is saved.
                </p>
            </section>

            {{-- 4 · Two posts --}}
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard4">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">4</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard4">When an OT is selected for two posts</h3>
                        <div class="er-sub">What happens if the draw selects the same OT for both posts they nominated for</div>
                    </div>
                </div>
                @php $twoPost = old('two_post_mode', $rule->two_post_mode); @endphp
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="two_post_mode" id="erTwoChoose" value="OT_CHOOSES" @checked($twoPost === 'OT_CHOOSES')>
                    <label class="form-check-label" for="erTwoChoose">The OT keeps one post. The released seat goes to the next eligible nominee.</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="two_post_mode" id="erTwoRank" value="HIGHER_RANK" @checked($twoPost === 'HIGHER_RANK')>
                    <label class="form-check-label" for="erTwoRank">The system keeps the post where the OT ranked higher.</label>
                </div>
            </section>

            {{-- 5 · Stage 2 positions --}}
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard5">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">5</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard5">Stage 2 – positions</h3>
                        <div class="er-sub">Positions given by a second draw among the selected members. They must add up to the members.</div>
                    </div>
                </div>
                {{-- Figma R1 card 5: one row per group. A society's positions are its roles in
                     Club/ Society Role Programme Mapping (QA sheet 17, 18), so its Edit opens
                     the mapping; a House's are edited here. --}}
                <div class="table-responsive">
                    <table class="table align-middle mb-2" id="erPositionsSummary">
                        <thead>
                            <tr>
                                <th scope="col">Group</th>
                                <th scope="col" style="width:12rem">Members</th>
                                <th scope="col">Positions</th>
                                <th scope="col" style="width:6rem">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($bodies as $body)
                                @php
                                    $isHouse  = $body->kind === 'HOUSE';
                                    $ot       = collect($resps->get($body->pk, []))->where('person_type', 'OT');
                                    $need     = $members[$body->pk] ?? 0;
                                    $perHouse = $isHouse ? null : (int) $posts->where('feeds_body_pk', $body->pk)->sum('seats_per_house');
                                @endphp
                                <tr class="{{ isset($problems['body.' . $body->pk]) ? 'table-warning' : '' }}">
                                    <td>{{ $body->name }}{{ $isHouse ? ' House' : '' }}</td>
                                    <td class="er-members">{{ $need }}@if (! $isHouse && $perHouse) ({{ $perHouse }} per house)@endif</td>
                                    <td>
                                        @if ($ot->isEmpty())
                                            <span class="er-sub">None</span>
                                        @else
                                            {{ $ot->map(fn ($r) => $r->title . ' ×' . $r->seats)->implode(', ') }}
                                        @endif
                                    </td>
                                    <td>
                                        @if ($isHouse)
                                            <button type="button" class="btn btn-link p-0 er-edit-house" data-bs-toggle="collapse"
                                                    data-bs-target="#erHouse{{ $body->pk }}" aria-expanded="false" aria-controls="erHouse{{ $body->pk }}">Edit</button>
                                        @else
                                            <a href="{{ $mappingUrl }}" title="Positions come from Club/ Society Role Programme Mapping">Edit</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($bodies->where('kind', 'SOCIETY')->isEmpty())
                    <p class="er-sub mb-2">
                        No club/ society is mapped to this course. Map them in
                        <a href="{{ $programmeMappingUrl }}">Club/ Society Programme Mapping</a> and their roles in
                        <a href="{{ $mappingUrl }}">Club/ Society Role Programme Mapping</a>.
                    </p>
                @endif
                <div class="row g-3">
                    @foreach ($bodies->where('kind', 'HOUSE') as $body)
                        @php $rows = $positionsByBody->get($body->pk, collect()); @endphp
                        <div class="col-12 col-xl-6 collapse {{ old('positions') ? 'show' : '' }}" id="erHouse{{ $body->pk }}">
                            <div class="border rounded-3 p-3 h-100" data-er-body="{{ $body->pk }}">
                                <div class="d-flex justify-content-between align-items-baseline mb-2">
                                    <h4 class="h6 fw-bold mb-0">{{ $body->name }} House</h4>
                                    <span class="er-sub er-members">{{ $members[$body->pk] ?? 0 }} members</span>
                                </div>
                                <table class="table table-sm align-middle mb-1">
                                    <thead><tr><th scope="col">Position</th><th scope="col" style="width:6rem">Seats</th><th scope="col" style="width:5rem" class="text-center">Remove</th></tr></thead>
                                    <tbody>
                                        @foreach ($rows as $row)
                                            @php $i = $row['i']; @endphp
                                            <tr class="{{ ! empty($row['delete']) ? 'er-removed' : '' }}">
                                                <td>
                                                    <input type="hidden" name="positions[{{ $i }}][pk]" value="{{ $row['pk'] ?? '' }}">
                                                    <input type="hidden" name="positions[{{ $i }}][body_pk]" value="{{ $body->pk }}">
                                                    <label class="visually-hidden" for="erPos{{ $i }}">Position name</label>
                                                    <input type="text" class="form-control form-control-sm" id="erPos{{ $i }}" name="positions[{{ $i }}][title]"
                                                           value="{{ $row['title'] ?? '' }}" maxlength="100" required>
                                                </td>
                                                <td>
                                                    <label class="visually-hidden" for="erPosSeats{{ $i }}">Seats for {{ $row['title'] ?? 'this position' }}</label>
                                                    <input type="number" class="form-control form-control-sm" id="erPosSeats{{ $i }}" name="positions[{{ $i }}][seats]"
                                                           value="{{ $row['seats'] ?? 1 }}" min="1" max="99" required>
                                                </td>
                                                <td class="text-center">
                                                    <input type="hidden" name="positions[{{ $i }}][delete]" value="0">
                                                    <input type="checkbox" class="form-check-input er-remove" name="positions[{{ $i }}][delete]" value="1"
                                                           aria-label="Remove {{ $row['title'] ?? 'this position' }}" @checked(! empty($row['delete']))>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <button type="button" class="btn btn-link btn-sm px-0 er-add-position" data-body="{{ $body->pk }}">
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Add position
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <template id="erPositionTemplate">
                    <tr>
                        <td>
                            <input type="hidden" name="positions[__i__][pk]" value="">
                            <input type="hidden" name="positions[__i__][body_pk]" value="__body__">
                            <label class="visually-hidden" for="erPos__i__">Position name</label>
                            <input type="text" class="form-control form-control-sm" id="erPos__i__" name="positions[__i__][title]" maxlength="100" required>
                        </td>
                        <td>
                            <label class="visually-hidden" for="erPosSeats__i__">Seats</label>
                            <input type="number" class="form-control form-control-sm" id="erPosSeats__i__" name="positions[__i__][seats]" value="1" min="1" max="99" required>
                        </td>
                        <td class="text-center">
                            <input type="hidden" name="positions[__i__][delete]" value="0">
                            <input type="checkbox" class="form-check-input er-remove" name="positions[__i__][delete]" value="1" aria-label="Remove this position">
                        </td>
                    </tr>
                </template>
                <p class="er-sub mt-2 mb-0">
                    Members are recalculated from card 1 when you save. A society's positions are its roles and Number of Post in
                    Club/ Society Role Programme Mapping for this course; they follow the mapping until nominations open.
                </p>
            </section>

            {{-- 6 · Who runs the draw --}}
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard6">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">6</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard6">Who runs the draw</h3>
                        <div class="er-sub">Who conducts the randomisation and who must be present</div>
                    </div>
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-6">
                        <label for="erRunBy" class="form-label fw-semibold">Draw is run by</label>
                        @php $runBy = (int) old('draw_run_by_employee_pk', $rule->draw_run_by_employee_pk); @endphp
                        {{-- Employees whose designation is Technical Assistant (QA sheet 19). --}}
                        <select class="form-select" id="erRunBy" name="draw_run_by_employee_pk" aria-describedby="erRunByHelp">
                            <option value="">Select an IT Technical Assistant</option>
                            @foreach ($assistants as $pk => $label)
                                <option value="{{ $pk }}" @selected($runBy === (int) $pk)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text" id="erRunByHelp">
                            @if (empty($assistants))
                                No active employee has the designation Technical Assistant. Set it in the employee's record.
                            @else
                                Active employees with the designation Technical Assistant.
                            @endif
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <input type="hidden" name="dn_must_attend" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="erDnAttend" name="dn_must_attend" value="1" @checked(old('dn_must_attend', $rule->dn_must_attend))>
                            <label class="form-check-label" for="erDnAttend">DN/ADN of the house must be present</label>
                        </div>
                        <input type="hidden" name="members_must_attend" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="erMembersAttend" name="members_must_attend" value="1" @checked(old('members_must_attend', $rule->members_must_attend))>
                            <label class="form-check-label" for="erMembersAttend">House members must be present</label>
                        </div>
                    </div>
                </div>
            </section>

            </fieldset>

            {{-- 7 · After the order is published: stays editable after the lock --}}
            <fieldset @disabled($readOnly)>
            <section class="er-card p-3 p-md-4" aria-labelledby="erCard7">
                <div class="d-flex gap-3 mb-3">
                    <span class="er-num">7</span>
                    <div>
                        <h3 class="h6 fw-bold mb-0" id="erCard7">After the order is published</h3>
                        <div class="er-sub">Who can change office bearers, and what happens when the batch moves to its next course</div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="erWhoChanges" class="form-label fw-semibold">Who can change office bearers</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="erWhoChanges" value="Super Admin only" readonly aria-describedby="erWhoChangesHelp">
                            <span class="input-group-text"><i class="bi bi-lock-fill" aria-hidden="true"></i></span>
                        </div>
                        <div class="form-text" id="erWhoChangesHelp">Fixed. Other roles can only view the list.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="erCarry" class="form-label fw-semibold">When the batch moves to Phase I / Phase II</label>
                        @php $carry = old('carry_forward_mode', $rule->carry_forward_mode); @endphp
                        <select class="form-select" id="erCarry" name="carry_forward_mode">
                            <option value="ASK" @selected($carry === 'ASK')>Ask the Super Admin each time</option>
                            <option value="COPY" @selected($carry === 'COPY')>Always copy the same office bearers</option>
                            <option value="NEW_DRIVE" @selected($carry === 'NEW_DRIVE')>Always run a new election</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <input type="hidden" name="revised_order_on_change" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="erRevised" name="revised_order_on_change" value="1"
                                   @checked(old('revised_order_on_change', $rule->revised_order_on_change))>
                            <label class="form-check-label" for="erRevised">Issue a revised order (corrigendum) for every change</label>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <input type="hidden" name="notify_on_change" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="erNotify" name="notify_on_change" value="1"
                                   @checked(old('notify_on_change', $rule->notify_on_change))>
                            <label class="form-check-label" for="erNotify">Notify the OT and the DN/ADN when a change is saved</label>
                        </div>
                    </div>
                </div>
            </section>
            </fieldset>

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <span class="er-sub">
                    @if ($updatedBy)
                        Last saved by {{ $updatedBy }} on {{ $fmtDt($rule->updated_date) }}.
                    @else
                        Last saved on {{ $fmtDt($rule->updated_date) }}.
                    @endif
                </span>
                @if ($canEdit)
                    <button type="submit" class="btn btn-primary px-4">Save Rules</button>
                @endif
            </div>
        </form>

        {{-- Staff: not a card in the Figma; the order lists DN, ADN and clerk for every body (BRD A-02). --}}
        <form method="POST" action="{{ route('master.election.rules.staff', ['course' => $coursePk]) }}" id="staff" class="mt-4">
            @csrf
            <section class="er-card p-3 p-md-4" aria-labelledby="erStaff">
                <h3 class="h6 fw-bold mb-0" id="erStaff">Staff of each House and society</h3>
                <p class="er-sub">
                    The DN, ADN and Accountant-cum-clerk shown in the appointment order. They take office when the order is published.
                    @if ($published) The order is published: change staff from Office Bearers. @endif
                </p>
                <fieldset @disabled($readOnly || $published)>
                    <div class="row g-3">
                        @foreach ($bodies as $body)
                            <div class="col-12 col-lg-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <h4 class="h6 fw-bold">{{ $body->name }}{{ $body->kind === 'HOUSE' ? ' House' : '' }}</h4>
                                    @foreach (collect($resps->get($body->pk, []))->where('person_type', 'STAFF') as $r)
                                        @php $chosen = old("staff.{$r->pk}", optional($staff->get($r->pk))->employee_pk); @endphp
                                        <div class="mb-2">
                                            <label for="erStaff{{ $r->pk }}" class="form-label small fw-semibold mb-1">{{ $r->title }}</label>
                                            <select class="form-select er-employee" id="erStaff{{ $r->pk }}" name="staff[{{ $r->pk }}]" data-placeholder="Search an employee">
                                                <option value=""></option>
                                                @if ($chosen)
                                                    <option value="{{ $chosen }}" selected>{{ $employees[(int) $chosen] ?? 'Employee #' . $chosen }}</option>
                                                @endif
                                            </select>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                @if ($canEdit && ! $published)
                    <div class="text-end mt-3">
                        <button type="submit" class="btn btn-outline-primary px-4">Save Staff</button>
                    </div>
                @endif
            </section>
        </form>
    @endif
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
@endpush

@push('scripts')
<script>
    $(function () {
        var nextIndex = 100000; // new rows never clash with the indexes rendered by the server

        function addRow(templateId, tbody, body) {
            var html = document.getElementById(templateId).innerHTML
                .replace(/__i__/g, String(nextIndex++))
                .replace(/__body__/g, String(body || ''));
            $(tbody).append(html);
            $(tbody).find('tr:last input[type=text]').trigger('focus');
        }

        $('#erAddPost').on('click', function () {
            addRow('erPostTemplate', '#erPostsTable tbody');
        });

        $('.er-add-position').on('click', function () {
            var body = $(this).data('body');
            addRow('erPositionTemplate', $('[data-er-body="' + body + '"] tbody'), body);
        });

        // A ticked "Remove" greys the row out; the server drops it on save.
        $(document).on('change', '.er-remove', function () {
            $(this).closest('tr').toggleClass('er-removed', this.checked);
        });

        if ($.fn.select2) {
            $('.er-employee').each(function () {
                $(this).select2({
                    width: '100%',
                    allowClear: true,
                    placeholder: $(this).data('placeholder') || '',
                    minimumInputLength: 2,
                    ajax: {
                        url: @json(route('master.election.rules.employees')),
                        dataType: 'json',
                        delay: 250,
                        data: function (params) { return { q: params.term }; },
                        processResults: function (data) { return data; }
                    }
                });
            });
        }
    });
</script>
@endpush
