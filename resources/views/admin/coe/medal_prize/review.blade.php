@extends('admin.coe.medal_prize.layout', [
    'title' => 'Prize Distribution – 101st FC',
    'subtitle' => 'FC-101 Foundation Course (2026) · Ceremony 28/11/2026, 09:45 AM · Main Convention Hall',
])

{{-- Figma "M2 · Award Drive – 101st FC (COE review)", sample data (design only).
     Return opens the Return Nomination dialog with the row's award; nothing is saved. --}}
@php
    $awards = [ // [award, criteria, by (coe | ti | crs), winners, marks / position, status: computed | submitted | pending]
        ['Director’s Gold Medal, Running Trophy & Certificate', 'Highest marks in written examination (out of 450)', 'coe', 'Ishita Rao (A01)', '360.00', 'computed'],
        ['Director’s Gold Medal & Certificate', 'Top 5 in Order of Merit (out of 622.50)', 'coe', 'Ishita Rao (A01) + 4 more', '513.50 · 1st', 'computed'],
        ['Director’s Gold Medal & Certificate', 'Top 5 in Director’s Assessment (out of 172.50)', 'coe', 'Arjun Pillai (A04) + 4 more', '154.50 · 1st', 'computed'],
        ['Director’s Gold Medal, Running Trophy & Certificate', 'Highest marks in Management & Behavioural Science (out of 60)', 'coe', 'Tara Singh (D01)', '53.00', 'computed'],
        ['Director’s Gold Medal & Certificate', 'Highest marks in ICT (out of 50)', 'coe', 'Arjun Pillai (A04)', '47.50', 'computed'],
        ['President of India Gold Medal & Certificate', 'Best all-round record: Total (A) + 3 × Director’s Assessment (out of 967.50)', 'coe', 'Ishita Rao (A01)', '820.50', 'computed'],
        ['Award for Best Field Study & Research Programme (Group)', '1st, 2nd, 3rd best sub-group – Gold, Silver, Bronze medals', 'ti', 'Sub-groups 07, 03, 11 (6 OTs each)', '1st – 3rd', 'submitted'],
        ['FSRP Group Film Competition', '1st, 2nd, 3rd best film – cash prize', 'ti', 'Sub-groups 04, 09, 02', '1st – 3rd', 'submitted'],
        ['Director’s Running Shield – Group-centred Activities', 'Best House overall', 'ti', 'Nanda Devi House', '—', 'submitted'],
        ['Director’s Running Trophy – Sports', 'Best House in sports (points out of 25)', 'ti', 'Kangchenjunga House', '21 / 25', 'submitted'],
        ['Esprit de Corps Running Trophy & Certificate', 'Best tutor group (fete / overall)', 'ti', 'Tutor Group – F', '—', 'submitted'],
        ['Director’s Gold Medal & Certificate – Best Athlete', 'Men’s and Women’s category', 'ti', 'Rohan Das (B01) · Meera Nair (E01)', '—', 'submitted'],
        ['Director’s Gold Medal & Certificate – Riding', 'Best performance in riding (Men / Women)', 'ti', '—', '—', 'pending'],
    ];
    $by = ['coe' => ['COE · auto', ''], 'ti' => ['Training Induction', 'grey'], 'crs' => ['CRS', 'grey']];
    $steps = [['Award list fixed', 'done'], ['Sections nominate', 'current'], ['COE review', ''], ['Generate list', ''], ['Ceremony & publish', '']];
@endphp

@section('header_action')
    <a href="{{ route('admin.coe.medal-prize.winners') }}" class="btn btn-primary d-inline-flex align-items-center gap-2">
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Generate List of Prize Winners</span>
    </a>
@endsection

@section('page')
    <ol class="rep-card mp-steps" aria-label="Award drive progress">
        @foreach ($steps as [$step, $state])
            <li @class(['mp-step', 'is-'.$state => $state]) @if ($state === 'current') aria-current="step" @endif>
                <span class="mp-step-no">{{ $state === 'done' ? '✓' : $loop->iteration }}</span>{{ $step }}
            </li>
        @endforeach
    </ol>

    <div class="rep-kpis">
        @foreach ([
            ['Awards in this drive', '18', 'From Award Master · FC', ''],
            ['COE · result-based', '6 / 6', 'Computed from Merit & Ranking', 'green'],
            ['Training Induction', '11 / 12', 'Due 20/11/2026 · 1 pending', 'amber'],
            ['CRS', '—', 'No CRS award in FC', ''],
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
            <nav class="coe-tabs" aria-label="Nominated by" data-mp-rows="#mpReview tbody tr">
                <a href="#" class="coe-tab is-active" role="button" data-mp-filter="">All (18)</a>
                <a href="#" class="coe-tab" role="button" data-mp-filter="coe">COE · result-based (6)</a>
                <a href="#" class="coe-tab" role="button" data-mp-filter="ti">Training Induction (12)</a>
                <a href="#" class="coe-tab" role="button" data-mp-filter="crs">CRS (0)</a>
            </nav>
            <div class="rep-actions">
                <button type="button" class="rep-btn" data-rep-soon>Send reminder</button>
                <button type="button" class="rep-btn" data-rep-soon>Download</button>
            </div>
        </div>

        <div class="rep-note rep-note--amber mp-note mp-note--amber">Training Induction has not yet nominated for “Best performance in Riding (Men / Women)”. If you generate the list now, this award shows “To be announced”.</div>

        <div class="table-responsive">
            <table class="rep-grid-table mp-table" id="mpReview">
                <thead>
                    <tr><th>#</th><th>Award / Honour</th><th>Criteria</th><th>Nominated by</th><th>Winner(s)</th><th>Marks / Position</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @foreach ($awards as [$award, $criteria, $who, $winners, $marks, $status])
                        <tr data-by="{{ $who }}" @class(['is-pending' => $status === 'pending'])>
                            <td>{{ $loop->iteration }}</td>
                            <td class="mp-strong">{{ $award }}</td>
                            <td class="mp-small mp-muted">{{ $criteria }}</td>
                            <td><span class="rep-chip {{ $by[$who][1] ? 'rep-chip--'.$by[$who][1] : '' }}">{{ $by[$who][0] }}</span></td>
                            <td class="mp-small">{{ $winners }}</td>
                            <td class="mp-small">{{ $marks }}</td>
                            <td class="text-nowrap">
                                @if ($status === 'computed')
                                    <span class="rep-chip rep-chip--green">Computed</span>
                                @elseif ($status === 'submitted')
                                    <span class="rep-chip">Submitted · 18/11</span>
                                    <button type="button" class="btn btn-link mp-link mp-link--danger p-0 ms-2" data-bs-toggle="modal" data-bs-target="#mpReturnModal"
                                            data-award="{{ $award }}" data-winner="{{ $winners }}">Return</button>
                                @else
                                    <span class="rep-chip rep-chip--amber">Pending</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 mp-muted">
            <span class="mp-small">Showing 1–13 of 18 awards</span>
            <span class="mp-small">Result-based awards are recomputed if results change before the list is generated.</span>
        </div>
    </section>

    <section class="rep-card">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h2 class="mp-card-title m-0">Ceremony details</h2>
            <a href="#" class="mp-link" role="button" data-rep-soon>Edit</a>
        </div>
        <dl class="mp-facts">
            @foreach ([['Order no.', 'T-23020/1/2026-COE'], ['Date & time', '28/11/2026, 09:45 AM'], ['Venue', 'Main Convention Hall'], ['Signed by', 'Kerry Anderson, Controller of Examinations']] as [$label, $value])
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </section>
@endsection

@section('modals')
{{-- Figma "O2 · Return Nomination"; the award and nominee come from the row's Return button. --}}
<div class="modal fade" id="mpReturnModal" tabindex="-1" aria-labelledby="mpReturnTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-600">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpReturnTitle">Return nomination to Training Induction</h5>
                    <p class="mp-modal-sub"><span data-mp-award>Esprit de Corps Running Trophy &amp; Certificate</span> · 101st FC</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <dl class="mp-box mp-kv">
                    <div><dt>Nominated</dt><dd data-mp-winner>Tutor Group – F</dd></div>
                    <div><dt>Submitted by</dt><dd>Anita Rawat, Training Induction · 18/11/2026</dd></div>
                </dl>
                <label class="coe-form-label mt-3" for="mpReturnReason">Reason for returning<span class="coe-req">*</span></label>
                <textarea id="mpReturnReason" class="form-control coe-control" rows="3" maxlength="500">Please attach the fete score sheet and confirm the tutor group number.</textarea>
                <div class="rep-note mp-note mt-3 mb-0">The section can edit and resubmit this award only. Other awards stay as submitted.</div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn mp-btn-danger" data-rep-soon>Return Nomination</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('mpReturnModal').addEventListener('show.bs.modal', function (e) {
    var btn = e.relatedTarget;
    if (!btn || !btn.dataset.award) return;
    this.querySelector('[data-mp-award]').textContent = btn.dataset.award;
    this.querySelector('[data-mp-winner]').textContent = btn.dataset.winner;
});
</script>
@endpush
