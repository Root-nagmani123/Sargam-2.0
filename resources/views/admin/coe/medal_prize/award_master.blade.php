@extends('admin.coe.medal_prize.layout', [
    'title' => 'Award Master',
    'crumb' => 'Award Master (Settings)',
    'subtitle' => 'The awards each course type gives, who decides the winners and what is presented. A new award drive takes its award list from here.',
])

{{-- Award Master (Settings). No Figma frame: built in the style of the other Medal & Prize screens from what
     they say about it (FC 18 · Phase-I 6 · Phase-II 8 awards; nominated by COE / Training Induction / CRS).
     Sample data (design only): FC rows are the awards of the Award Drive frames, Phase-I / II rows are samples
     matching their counts. Tabs filter by course type; Add / Edit open the dialog; Save / Deactivate say "coming soon". --}}
@php
    $courses = ['fc' => 'Foundation Course', 'p1' => 'IAS Phase-I', 'p2' => 'IAS Phase-II'];
    $by = ['coe' => ['COE · result-based', ''], 'ti' => ['Training Induction', 'grey'], 'crs' => ['CRS', 'grey']];
    $awards = [ // [course, award, criteria, by, winner type, positions]
        ['fc', 'Director’s Gold Medal, Running Trophy & Certificate', 'Highest marks in written examination (out of 450)', 'coe', 'Individual', '1'],
        ['fc', 'Director’s Gold Medal & Certificate', 'Top 5 in Order of Merit (out of 622.50)', 'coe', 'Individual', 'Top 5'],
        ['fc', 'Director’s Gold Medal & Certificate', 'Top 5 in Director’s Assessment (out of 172.50)', 'coe', 'Individual', 'Top 5'],
        ['fc', 'Director’s Gold Medal, Running Trophy & Certificate', 'Highest marks in Management & Behavioural Science (out of 60)', 'coe', 'Individual', '1'],
        ['fc', 'Director’s Gold Medal & Certificate', 'Highest marks in ICT (out of 50)', 'coe', 'Individual', '1'],
        ['fc', 'President of India Gold Medal & Certificate', 'Best all-round record: Total (A) + 3 × Director’s Assessment (out of 967.50)', 'coe', 'Individual', '1'],
        ['fc', 'Award for Best Field Study & Research Programme (Group)', '1st, 2nd, 3rd best sub-group – Gold, Silver, Bronze (6 each)', 'ti', 'Sub-group', '1st – 3rd'],
        ['fc', 'FSRP Group Film Competition', '1st, 2nd, 3rd best film – cash prize', 'ti', 'Sub-group', '1st – 3rd'],
        ['fc', 'Director’s Running Shield – Group-centred Activities', 'Best House overall', 'ti', 'House', '1'],
        ['fc', 'Director’s Running Trophy – Sports', 'Best House in sports (points out of 25)', 'ti', 'House', '1'],
        ['fc', 'Esprit de Corps Running Trophy & Certificate', 'Best tutor group (fete / overall)', 'ti', 'Tutor group', '1'],
        ['fc', 'Director’s Gold Medal & Certificate – Best Athlete', 'Men’s and Women’s category', 'ti', 'Individual', '1 + 1 (Men / Women)'],
        ['fc', 'Director’s Gold Medal & Certificate – Riding', 'Best performance in riding (Men / Women)', 'ti', 'Individual', '1 + 1 (Men / Women)'],
        ['fc', 'Director’s Running Trophy – “Vibrant Village”', 'Group presentation – top two syndicates (out of 40)', 'ti', 'Syndicate', 'Top 2'],
        ['fc', 'Communal Harmony Running Shield – Armed Forces Attachment', 'Group report – top two syndicates (out of 100)', 'ti', 'Syndicate', 'Top 2'],
        ['fc', 'Director’s Running Shield – Himalayan Study Tour', 'Film making – top two syndicates (out of 10)', 'ti', 'Syndicate', 'Top 2'],
        ['fc', 'Director’s Shield – 10 km Cross-country Run (Women)', 'Individual', 'ti', 'Individual', '1'],
        ['fc', 'Director’s Shield – Differently-abled, Overall Sports', 'Individual', 'ti', 'Individual', '1'],
        ['p1', 'Director’s Gold Medal & Certificate', 'Highest marks in Phase-I examination', 'coe', 'Individual', '1'],
        ['p1', 'Director’s Gold Medal & Certificate', 'Top 5 in Order of Merit, Phase-I', 'coe', 'Individual', 'Top 5'],
        ['p1', 'Director’s Gold Medal & Certificate', 'Highest marks in Director’s Assessment, Phase-I', 'coe', 'Individual', '1'],
        ['p1', 'Prize for Public Administration', 'Highest marks in Public Administration', 'coe', 'Individual', '1'],
        ['p1', 'Best Bharat Darshan Report (Group)', 'Best group report – top two groups', 'ti', 'Group', 'Top 2'],
        ['p1', 'Director’s Trophy – Sports', 'Best House in sports, Phase-I', 'ti', 'House', '1'],
        ['p2', 'Director’s Gold Medal & Certificate', 'Highest marks in Phase-II examination', 'coe', 'Individual', '1'],
        ['p2', 'Director’s Gold Medal & Certificate', 'Top 5 in Order of Merit, Phase-II', 'coe', 'Individual', 'Top 5'],
        ['p2', 'Director’s Gold Medal & Certificate', 'Highest marks in Academy Assessment', 'coe', 'Individual', '1'],
        ['p2', 'Prize for Law', 'Highest marks in Law', 'coe', 'Individual', '1'],
        ['p2', 'Prize for Economics', 'Highest marks in Economics', 'coe', 'Individual', '1'],
        ['p2', 'Best Phase-II Group Project', 'Best group project – top group', 'ti', 'Syndicate', '1'],
        ['p2', 'Director’s Trophy – Sports', 'Best House in sports, Phase-II', 'ti', 'House', '1'],
        ['p2', 'B.N. Yugandhar CRS Award – Best Village Study Assignments', 'Evaluation of village study assignments by CRS (out of 100)', 'crs', 'Individual', '1st – 3rd'],
    ];
    $count = fn ($key, $value) => collect($awards)->where($key, $value)->count();
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#mpAwardModal">
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Add Award</span>
    </button>
@endsection

@section('page')
    <div class="rep-kpis">
        @foreach ([
            ['Awards configured', count($awards), 'FC '.$count(0, 'fc').' · Phase-I '.$count(0, 'p1').' · Phase-II '.$count(0, 'p2')],
            ['COE · result-based', $count(3, 'coe'), 'Computed from Merit & Ranking'],
            ['Training Induction', $count(3, 'ti'), 'Nominated in Section Nominations'],
            ['CRS', $count(3, 'crs'), 'Nominated in Section Nominations'],
        ] as [$label, $value, $sub])
            <div class="rep-kpi">
                <div class="rep-kpi-label">{{ $label }}</div>
                <div class="rep-kpi-value">{{ $value }}</div>
                <div class="rep-kpi-sub">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <section class="rep-card">
        <div class="rep-toolbar mb-3">
            <nav class="coe-tabs" aria-label="Course type" data-mp-rows="#mpAwards tbody tr">
                @foreach ($courses as $key => $name)
                    <a href="#" @class(['coe-tab', 'is-active' => $loop->first]) role="button" data-mp-filter="{{ $key }}">{{ $name }} ({{ $count(0, $key) }})</a>
                @endforeach
            </nav>
            <span class="rep-toolbar-label ms-auto">Filter</span>
            @foreach ([['Nominated by', 'All', 170], ['Status', 'Active', 130]] as [$label, $value, $width])
                <label class="rep-filter" style="width: {{ $width }}px">
                    <span>{{ $label }}</span>
                    <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
                </label>
            @endforeach
        </div>

        <div class="table-responsive">
            <table class="rep-grid-table mp-table" id="mpAwards">
                <thead>
                    <tr><th>#</th><th>Award / Honour</th><th>Criteria</th><th>Nominated by</th><th>Winner type</th><th>Positions</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @php $no = []; @endphp {{-- numbered per course type --}}
                    @foreach ($awards as [$course, $award, $criteria, $who, $type, $positions])
                        <tr data-by="{{ $course }}" @class(['d-none' => $course !== 'fc'])>
                            <td>{{ $no[$course] = ($no[$course] ?? 0) + 1 }}</td>
                            <td class="mp-strong">{{ $award }}</td>
                            <td class="mp-small mp-muted">{{ $criteria }}</td>
                            <td><span class="rep-chip {{ $by[$who][1] ? 'rep-chip--'.$by[$who][1] : '' }}">{{ $by[$who][0] }}</span></td>
                            <td class="mp-small">{{ $type }}</td>
                            <td class="mp-small text-nowrap">{{ $positions }}</td>
                            <td><span class="rep-chip rep-chip--green">Active</span></td>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-link mp-link p-0 me-3" data-bs-toggle="modal" data-bs-target="#mpAwardModal"
                                        data-course="{{ $course }}" data-award="{{ $award }}" data-criteria="{{ $criteria }}"
                                        data-by="{{ $who }}" data-type="{{ $type }}" data-positions="{{ $positions }}">Edit</button>
                                <button type="button" class="btn btn-link mp-link mp-link--danger p-0" data-rep-soon>Deactivate</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="rep-note mp-note mt-3 mb-0">COE · result-based awards take their winners from Merit &amp; Ranking and the Director’s Assessment; Training Induction and CRS nominate theirs in Section Nominations. A change here applies to award drives created after it; a drive already created keeps its own list.</div>
    </section>
@endsection

@section('modals')
{{-- Add / Edit — one dialog; an Edit button fills it from its row. --}}
<div class="modal fade" id="mpAwardModal" tabindex="-1" aria-labelledby="mpAwardTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-680">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpAwardTitle">Add Award</h5>
                    <p class="mp-modal-sub">Award drives of this course type created from now on include it.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpAwCourse">Course type<span class="coe-req">*</span></label>
                        <select id="mpAwCourse" class="form-select coe-control">
                            @foreach ($courses as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpAwBy">Nominated by<span class="coe-req">*</span></label>
                        <select id="mpAwBy" class="form-select coe-control">
                            @foreach ($by as $key => [$name])<option value="{{ $key }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="coe-form-label" for="mpAwName">Award / Honour<span class="coe-req">*</span></label>
                        <input id="mpAwName" class="form-control coe-control" maxlength="200" placeholder="e.g. Director’s Gold Medal &amp; Certificate">
                    </div>
                    <div class="col-12">
                        <label class="coe-form-label" for="mpAwCriteria">Criteria<span class="coe-req">*</span></label>
                        <textarea id="mpAwCriteria" class="form-control coe-control" rows="2" maxlength="500" placeholder="e.g. Highest marks in ICT (out of 50)"></textarea>
                    </div>
                    <div class="col-12" data-mp-coe-only>
                        <label class="coe-form-label" for="mpAwFrom">Computed from<span class="coe-req">*</span></label>
                        <select id="mpAwFrom" class="form-select coe-control">
                            <option>Total (A) – written examination</option>
                            <option>Grand Total (A + B) – Order of Merit</option>
                            <option>Director’s Assessment (B)</option>
                            <option>Total (A) + 3 × Director’s Assessment (B)</option>
                            <option>One subject (pick in the next step)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpAwType">Winner type<span class="coe-req">*</span></label>
                        <select id="mpAwType" class="form-select coe-control">
                            @foreach (['Individual', 'Sub-group', 'Group', 'House', 'Tutor group', 'Syndicate'] as $type)<option>{{ $type }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpAwPositions">Positions<span class="coe-req">*</span></label>
                        <select id="mpAwPositions" class="form-select coe-control">
                            @foreach (['1', 'Top 2', '1st – 3rd', 'Top 5', '1 + 1 (Men / Women)'] as $positions)<option>{{ $positions }}</option>@endforeach
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary" data-rep-soon>Save Award</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('mpAwardModal');
    var by = document.getElementById('mpAwBy');
    var coeOnly = modal.querySelector('[data-mp-coe-only]');
    var field = function (id) { return document.getElementById(id); };
    var showCoeOnly = function () { coeOnly.hidden = by.value !== 'coe'; };

    by.addEventListener('change', showCoeOnly);
    modal.addEventListener('show.bs.modal', function (e) {
        var d = (e.relatedTarget && e.relatedTarget.dataset) || {};
        var edit = !!d.award;
        field('mpAwardTitle').textContent = edit ? 'Edit Award' : 'Add Award';
        // Add starts on the course type whose tab is open.
        var tab = document.querySelector('#mpAwards').closest('.rep-card').querySelector('[data-mp-filter].is-active');
        field('mpAwCourse').value = d.course || (tab ? tab.getAttribute('data-mp-filter') : 'fc');
        by.value = d.by || 'coe';
        field('mpAwName').value = d.award || '';
        field('mpAwCriteria').value = d.criteria || '';
        field('mpAwType').value = d.type || 'Individual';
        field('mpAwPositions').value = d.positions || '1';
        showCoeOnly();
    });
})();
</script>
@endpush
