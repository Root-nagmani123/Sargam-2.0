@extends('admin.coe.medal_prize.layout', [
    'title' => 'Award Drives',
    'subtitle' => 'One award drive per course. Training Induction and CRS nominate for their awards; COE computes result-based awards, reviews everything and holds the ceremony.',
])

{{-- Figma "M1 · Award Drives (COE)", sample data (design only). --}}
@php
    $drives = [ // [drive, course, ceremony, venue, awards, [COE chip], [TI chip], [CRS chip], [status chip], action]
        ['Prize Distribution – 101st FC', 'FC-101 Foundation Course (2026)', '28/11/2026, 09:45 AM', 'Main Convention Hall', 18,
            ['6 / 6 computed', 'green'], ['11 / 12 submitted', 'amber'], ['Not applicable', 'grey'], ['Nominations open', ''], 'review'],
        ['Prize Distribution – IAS Phase-II', 'IAS Professional Course Phase-II (2025–27)', '14/08/2026, 10:30 AM', 'Main Convention Hall', 8,
            ['5 / 5 computed', 'green'], ['2 / 2 submitted', 'green'], ['1 / 1 submitted', 'green'], ['Published', 'green'], 'winners'],
        ['Prize Distribution – IAS Phase-I', 'IAS Professional Course Phase-I (2026–28)', '09/04/2027, 11:00 AM', 'Academy Auditorium', 6,
            ['Not started', 'grey'], ['Not started', 'grey'], ['Not applicable', 'grey'], ['Draft', 'grey'], 'edit'],
    ];
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#mpCreateModal">
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Create Award Drive</span>
    </button>
@endsection

@section('page')
    <div class="rep-kpis">
        @foreach ([
            ['Award drives (2026)', '4', 'FC, Phase-I, Phase-II', ''],
            ['Awards configured', '32', 'FC 18 · Phase-I 6 · Phase-II 8', ''],
            ['Nominations pending', '1', 'Training Induction · FC-101', 'amber'],
            ['Next ceremony', '28/11/2026', 'FC-101 · Main Convention Hall', ''],
        ] as [$label, $value, $sub, $tone])
            <div class="rep-kpi">
                <div class="rep-kpi-label">{{ $label }}</div>
                <div class="rep-kpi-value {{ $tone ? 'mp-'.$tone : '' }}">{{ $value }}</div>
                <div class="rep-kpi-sub">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <section class="rep-card">
        <div class="rep-toolbar mb-3">
            <nav class="coe-tabs" aria-label="Award drives">
                <a href="{{ route('admin.coe.medal-prize.drives') }}" class="coe-tab is-active" aria-current="page">Active (3)</a>
                <a href="#" class="coe-tab" role="button" data-rep-soon>Archived (12)</a>
            </nav>
            <span class="rep-toolbar-label ms-auto">Filter</span>
            @foreach ([['Course type', 'All', 150], ['Year', '2026', 110], ['Status', 'All', 130]] as [$label, $value, $width])
                <label class="rep-filter" style="width: {{ $width }}px">
                    <span>{{ $label }}</span>
                    <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
                </label>
            @endforeach
        </div>

        <div class="table-responsive">
            <table class="rep-grid-table mp-table">
                <thead>
                    <tr>
                        <th>S. No.</th><th>Award Drive</th><th>Course</th><th>Ceremony</th><th class="text-center">Awards</th>
                        <th>COE (result-based)</th><th>Training Induction</th><th>CRS</th><th>Status</th><th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($drives as [$drive, $course, $when, $venue, $awards, $coe, $ti, $crs, $status, $action])
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="mp-strong">{{ $drive }}</td>
                            <td class="mp-small mp-course">{{ $course }}</td>
                            <td class="mp-small"><span class="text-nowrap">{{ $when }}</span><span class="mp-sub">{{ $venue }}</span></td>
                            <td class="text-center">{{ $awards }}</td>
                            @foreach ([$coe, $ti, $crs, $status] as [$text, $colour])
                                <td><span class="rep-chip {{ $colour ? 'rep-chip--'.$colour : '' }}">{{ $text }}</span></td>
                            @endforeach
                            <td>
                                @if ($action === 'edit')
                                    <a href="#" class="mp-link" role="button" data-bs-toggle="modal" data-bs-target="#mpCreateModal">Edit</a>
                                @else
                                    <a href="{{ route('admin.coe.medal-prize.'.$action) }}" class="mp-link">View</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="rep-note mp-note mt-3 mb-0">Only the COE can create a drive, change its award list, return a nomination or publish the List of Prize Winners. Training Induction and CRS see only the awards assigned to them.</div>
    </section>
@endsection

@section('modals')
{{-- Figma "O1 · Create Award Drive". --}}
<div class="modal fade" id="mpCreateModal" tabindex="-1" aria-labelledby="mpCreateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-760">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpCreateTitle">Create Award Drive</h5>
                    <p class="mp-modal-sub">The award list is taken from Award Master for the course type. Sections are notified to nominate.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpCourse">Course<span class="coe-req">*</span></label>
                        <select id="mpCourse" class="form-select coe-control"><option>FC-101 Foundation Course (2026)</option></select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpDriveName">Award drive name<span class="coe-req">*</span></label>
                        <input id="mpDriveName" class="form-control coe-control" value="Prize Distribution – 101st FC">
                    </div>
                    <div class="col-md-4">
                        <label class="coe-form-label" for="mpDate">Ceremony date<span class="coe-req">*</span></label>
                        <input id="mpDate" type="date" class="form-control coe-control" value="2026-11-28">
                    </div>
                    <div class="col-md-4">
                        <label class="coe-form-label" for="mpTime">Time<span class="coe-req">*</span></label>
                        <input id="mpTime" type="time" class="form-control coe-control" value="09:45">
                    </div>
                    <div class="col-md-4">
                        <label class="coe-form-label" for="mpVenue">Venue<span class="coe-req">*</span></label>
                        <select id="mpVenue" class="form-select coe-control"><option>Main Convention Hall</option><option>Academy Auditorium</option></select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpOrder">Order no.<span class="coe-req">*</span></label>
                        <input id="mpOrder" class="form-control coe-control" value="T-23020/1/2026-COE">
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpDue">Nominations due from sections<span class="coe-req">*</span></label>
                        <input id="mpDue" type="datetime-local" class="form-control coe-control" value="2026-11-20T17:00">
                    </div>
                </div>

                <fieldset class="mp-box mt-3">
                    <legend class="mp-box-head">
                        <span>Awards included (18) – from Award Master · Foundation Course</span>
                        <a href="{{ route('admin.coe.medal-prize.award-master') }}" class="mp-link">Manage in Award Master</a>
                    </legend>
                    @foreach ([
                        ['COE · result-based', '6 awards · computed from Merit & Ranking (written, order of merit, DA, MBS, ICT, President’s Gold Medal)', true],
                        ['Training Induction', '12 awards · FSRP, film, house shields and trophies, tutor group, athletes, riding, cross-country, special awards', true],
                        ['CRS', '0 awards for Foundation Course', false],
                    ] as $i => [$group, $help, $on])
                        <div class="form-check mp-check">
                            <input class="form-check-input" type="checkbox" id="mpAwards{{ $i }}" @checked($on)>
                            <label class="form-check-label" for="mpAwards{{ $i }}"><b>{{ $group }}</b><small>{{ $help }}</small></label>
                        </div>
                    @endforeach
                </fieldset>

                <div class="form-check mt-3 mb-0">
                    <input class="form-check-input" type="checkbox" id="mpNotify" checked>
                    <label class="form-check-label mp-small" for="mpNotify">Notify Training Induction and CRS to nominate for their awards</label>
                </div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary" data-rep-soon>Create &amp; Notify Sections</button>
            </div>
        </div>
    </div>
</div>
@endsection
