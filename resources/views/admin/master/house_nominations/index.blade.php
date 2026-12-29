@extends('admin.layouts.master')

@section('title', 'House Nominations')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<style>
    .hn-page .hn-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .hn-page .hn-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .hn-page .hn-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .2rem .65rem; border-radius: 999px;
        font-size: .8125rem; font-weight: 600; background: var(--bs-secondary-bg); }
    .hn-page .hn-chip-short { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
    .hn-page .hn-chip-ok { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .hn-page .hn-avatar { width: 28px; height: 35px; border-radius: .25rem; object-fit: cover; background: var(--bs-secondary-bg);
        display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); flex: none; }
    .hn-page tr.hn-withdrawn td { opacity: .55; }
    .hn-page .hn-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
</style>
@endpush

@section('setup_content')
@php
    $dt = fn ($v) => $v ? \App\Services\ClubSociety\NominationService::at($v)->format('d/m/Y, h:i A') : '—';
    $who = function ($p) {
        if (! $p) { return '—'; }
        $img = $p->photo
            ? '<img src="' . e($p->photo) . '" alt="" class="hn-avatar">'
            : '<span class="hn-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>';
        return '<div class="d-flex align-items-center gap-2">' . $img . '<div><div class="fw-semibold">' . e($p->name)
            . '</div><div class="hn-sub">OT Code ' . e($p->code ?: '—') . '</div></div></div>';
    };
    $stateText = [
        'OPEN' => 'Nominations open', 'UPCOMING' => 'Nominations not open yet',
        'CLOSED' => 'Nominations closed', 'NOT_SCHEDULED' => 'Window not set in Election Rules',
    ];
@endphp

<div class="container-fluid hn-page">
    <x-breadcrum title="House Nominations" />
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

    <div class="hn-card p-3 p-md-4 mb-3">
        <form method="GET" action="{{ route('master.house.nominations.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-lg-5">
                <label for="hnCourse" class="form-label fw-semibold">Course</label>
                <span id="hnCourseHint" class="visually-hidden">Choosing a course opens its page.</span>
                <select id="hnCourse" aria-describedby="hnCourseHint" name="course" class="form-select" data-searchable="true" data-placeholder="Search a course" onchange="this.form.submit()">
                    @forelse ($courses as $course)
                        <option value="{{ $course->pk }}" @selected($coursePk === $course->pk)>{{ $course->label }}</option>
                    @empty
                        <option value="">No course has Election Rules yet</option>
                    @endforelse
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-7 d-flex flex-wrap gap-2 justify-content-md-end align-items-center">
                @if ($coursePk)
                    <span class="hn-chip">{{ $stateText[$state] ?? '' }}</span>
                    @if ($rule && $rule->nomination_open_at)
                        <span class="hn-sub">{{ $dt($rule->nomination_open_at) }} – {{ $dt($rule->nomination_close_at) }}</span>
                    @endif
                @endif
                <noscript><button type="submit" class="btn btn-outline-primary">Open</button></noscript>
            </div>
        </form>
        <p class="hn-sub mt-3 mb-0">
            Only submitted nominations are listed: self-nominations, peer nominations the OT accepted, and DN/ADN nominations.
            Requests still waiting for consent are listed separately and do not go to the draw.
        </p>
    </div>

    @if (! $coursePk)
        <div class="hn-card p-4 text-center hn-sub">Set up Election Rules for a course first.</div>
    @elseif ($houses->isEmpty())
        <div class="hn-card p-4 text-center hn-sub">This course has no House Groups.</div>
    @else
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <ul class="nav nav-pills gap-2 mb-0">
                @foreach ($houses as $house)
                    <li class="nav-item">
                        <a class="nav-link @if ($housePk === (int) $house->pk) active @endif" @if ($housePk === (int) $house->pk) aria-current="page" @endif
                           href="{{ route('master.house.nominations.index', ['course' => $coursePk, 'house' => $house->pk]) }}">{{ $house->group_name }}</a>
                    </li>
                @endforeach
            </ul>
            @if ($housePk)
                @php
                    $exportUrl = fn ($f, $h = null) => route('master.house.nominations.export', ['course' => $coursePk, 'format' => $f, 'house' => $h ?? $housePk]);
                    $houseName = optional($houses->firstWhere('pk', $housePk))->group_name;
                @endphp
                <div class="d-flex gap-2">
                    <div class="dropdown">
                        <button type="button" class="btn btn-light hn-tool dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download" aria-hidden="true"></i> Download</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><h3 class="dropdown-header">{{ $houseName }}</h3></li>
                            <li><a class="dropdown-item" href="{{ $exportUrl('pdf') }}">PDF</a></li>
                            <li><a class="dropdown-item" href="{{ $exportUrl('xlsx') }}">Excel</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><h3 class="dropdown-header">All Houses</h3></li>
                            <li><a class="dropdown-item" href="{{ $exportUrl('pdf', 'all') }}">All Houses – PDF</a></li>
                            <li><a class="dropdown-item" href="{{ $exportUrl('xlsx', 'all') }}">All Houses – Excel</a></li>
                            <li><a class="dropdown-item" href="{{ $exportUrl('print', 'all') }}" target="_blank" rel="noopener">All Houses – Print</a></li>
                        </ul>
                    </div>
                    <a class="btn btn-light hn-tool" href="{{ $exportUrl('print') }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Print</a>
                </div>
            @endif
        </div>

        @php $showAdd = $canEdit && $state === 'CLOSED' && ! $stage1; @endphp
        @if ($stage1)
            <div class="alert alert-info" role="status">Stage 1 was run for this House (Run ID {{ $stage1->run_code }}), so its nominations are locked. See Club and Society Result Drive for the result.</div>
        @endif

        @foreach ($board->posts as $post)
            @php
                $short   = $post->submitted < $post->seats && $rule->shortfall_mode === 'DN_ADN';
                $canAdd  = $showAdd && ($short || $post->genderShort);
            @endphp
            <div class="hn-card p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <h2 class="h6 fw-bold mb-0">{{ $post->title }}</h2>
                    <div class="d-flex gap-2 align-items-center">
                        @php $isShort = $post->submitted < $post->seats; @endphp
                        <span class="hn-chip {{ $isShort ? 'hn-chip-short' : 'hn-chip-ok' }}">
                            {{ $post->submitted }} nominated · {{ $post->seats }} seat{{ $post->seats > 1 ? 's' : '' }}{{ $isShort ? ' · short by ' . ($post->seats - $post->submitted) : '' }}
                        </span>
                        <span class="hn-chip {{ $post->genderShort ? 'hn-chip-short' : '' }}" title="Submitted nominees by gender">Women {{ $post->women }} · Men {{ $post->men }}@if ($post->min) · needs {{ $post->min }} each @endif</span>
                        @if ($canAdd)
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#dnAdnModal"
                                    data-post="{{ $post->pk }}" data-title="{{ $post->title }}">Add DN/ADN Nomination</button>
                        @endif
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr><th scope="col">S No.</th><th scope="col">Officer Trainee</th><th scope="col">Gender</th><th scope="col">Also nominated for</th><th scope="col">Source</th><th scope="col">Submitted on</th><th scope="col">Status</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($post->rows as $i => $row)
                                <tr class="{{ $row->status === 'WITHDRAWN' ? 'hn-withdrawn' : '' }}">
                                    <td>{{ $i + 1 }}</td>
                                    <td>{!! $who($row->nominee) !!}</td>
                                    <td>{{ ['F' => 'Female', 'M' => 'Male'][$row->nominee->gender ?? ''] ?? '—' }}</td>
                                    <td>{{ $row->alsoFor ? implode(', ', $row->alsoFor) : '—' }}</td>
                                    <td>{{ $row->source }}</td>
                                    <td>{{ $dt($row->submitted) }}</td>
                                    <td>{{ $row->status === 'SUBMITTED' ? 'Submitted' : 'Withdrawn ' . $dt($row->withdrawn) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="hn-sub">No nominations.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div class="hn-card p-3 p-md-4 mb-3">
            <h2 class="h6 fw-bold">Peer nomination requests</h2>
            @unless ($canEdit)
                <p class="hn-sub">Decline reasons are visible to the nominee and the Super Admin only.</p>
            @endunless
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th scope="col">Nominated by</th><th scope="col">Officer Trainee</th><th scope="col">Post</th><th scope="col">Sent on</th><th scope="col">Status</th>@if ($canEdit)<th scope="col">Decline reason</th>@endif</tr>
                    </thead>
                    <tbody>
                        @forelse ($board->requests as $q)
                            <tr>
                                <td>{!! $who($q->nominator) !!}</td>
                                <td>{!! $who($q->nominee) !!}</td>
                                <td>{{ $q->post }}</td>
                                <td>{{ $dt($q->sent) }}</td>
                                <td>{{ ucfirst(strtolower($q->status)) }}@if ($q->responded)<div class="hn-sub">{{ $dt($q->responded) }}</div>@endif</td>
                                @if ($canEdit)
                                    <td>{{ $q->reason }}{{ $q->reason && $q->comment ? ' – ' : '' }}{{ $q->comment }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canEdit ? 6 : 5 }}" class="hn-sub">No peer nominations in this House.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($showAdd)
            <div class="modal fade" id="dnAdnModal" tabindex="-1" aria-labelledby="dnAdnTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="{{ route('master.house.nominations.dn_adn.store', ['course' => $coursePk]) }}" class="modal-content">
                        @csrf
                        <input type="hidden" name="house" value="{{ $housePk }}">
                        <input type="hidden" name="post" value="" id="dnAdnPost">
                        <div class="modal-header">
                            <h2 class="modal-title h5" id="dnAdnTitle">Add DN/ADN Nomination</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-3"><span class="fw-bold" id="dnAdnPostTitle"></span> · {{ optional($houses->firstWhere('pk', $housePk))->group_name }}</p>
                            <label for="dnAdnStudent" class="form-label fw-semibold">Officer Trainee <span class="text-danger">*</span></label>
                            <select id="dnAdnStudent" name="student" class="form-select mb-3" required>
                                <option value="">Choose an OT of this House</option>
                                @foreach ($members as $m)
                                    <option value="{{ $m->pk }}">{{ $m->name }}{{ $m->code ? ' · ' . $m->code : '' }}</option>
                                @endforeach
                            </select>
                            <label for="dnAdnEmployee" class="form-label fw-semibold">Nominated by <span class="text-danger">*</span></label>
                            <select id="dnAdnEmployee" name="employee" class="form-select" required>
                                <option value="">Choose the DN or ADN</option>
                                @foreach ($staff as $s)
                                    <option value="{{ $s->pk }}">{{ $s->label }}</option>
                                @endforeach
                            </select>
                            @if ($staff->isEmpty())
                                <p class="text-danger small mt-2 mb-0">No DN or ADN is set for this House. Set them in Election Rules first.</p>
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Add Nomination</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('dnAdnModal');
    if (!modal) { return; }
    modal.addEventListener('show.bs.modal', function (e) {
        document.getElementById('dnAdnPost').value = e.relatedTarget.dataset.post;
        document.getElementById('dnAdnPostTitle').textContent = e.relatedTarget.dataset.title;
    });
})();
</script>
@endpush
