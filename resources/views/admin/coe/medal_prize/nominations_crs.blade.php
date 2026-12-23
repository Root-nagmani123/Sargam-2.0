@extends('admin.coe.medal_prize.layout', [
    'title' => 'Section Nominations – CRS',
    'crumb' => 'Section Nominations',
    'subtitle' => 'Prize Distribution – IAS Phase-II · CRS nominates only for the B.N. Yugandhar CRS Award.',
])

{{-- Figma "N4 · Section Nominations – CRS (IAS Phase-II)" (draft) and "C4 · CRS – My Nominations (sent to COE,
     locked)", with the C2 / C3 dialogs; sample data (design only). Both states are on the page: C3's Send to COE
     shows the sent one ([data-mp-draft] / [data-mp-sent]), in this browser only; nothing is saved or sent. --}}
@php
    $winners = [ // [position, prize, colour, OT, OT code, cadre, marks]
        ['1st', 'Gold Medal', 'gold', 'Vikas Rao', 'B12', 'Karnataka', '92.0'],
        ['2nd', 'Silver Medal', 'silver', 'Sneha Pillai', 'A63', 'Gujarat', '89.5'],
        ['3rd', 'Bronze Medal', 'bronze', 'Karan Bhatia', 'A14', 'Odisha', '87.0'],
    ];
    $file = 'CRS_Village_Study_Evaluation_2025-27.pdf · 1.2 MB';
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#mpCrsSendModal" data-mp-draft>Send to COE</button>
@endsection

@section('page')
    @include('admin.coe.medal_prize._section_tabs', ['route' => 'admin.coe.medal-prize.nominations'])

    <div class="rep-kpis">
        @foreach ([['Awards assigned to you', '1', 'B.N. Yugandhar CRS Award', ''], ['Positions', '3 of 3', 'Gold, Silver, Bronze', 'green']] as [$label, $value, $sub, $tone])
            <div class="rep-kpi">
                <div class="rep-kpi-label">{{ $label }}</div>
                <div class="rep-kpi-value {{ $tone ? 'mp-'.$tone : '' }}">{{ $value }}</div>
                <div class="rep-kpi-sub">{{ $sub }}</div>
            </div>
        @endforeach
        <div class="rep-kpi">
            <div class="rep-kpi-label">Status</div>
            <div data-mp-draft><div class="rep-kpi-value mp-amber">Draft</div><div class="rep-kpi-sub">Not yet sent to COE</div></div>
            <div data-mp-sent hidden><div class="rep-kpi-value mp-green">Sent</div><div class="rep-kpi-sub">05/08/2026, 04:20 PM</div></div>
        </div>
        <div class="rep-kpi">
            <div class="rep-kpi-label">Due by</div>
            <div class="rep-kpi-value">05/08/2026</div>
            <div class="rep-kpi-sub">05:00 PM</div>
        </div>
    </div>

    <section class="rep-card">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
            <div>
                <h2 class="mp-card-title m-0">Award for Best Village Study Assignments – B.N. Yugandhar CRS Award</h2>
                <span class="mp-small mp-muted">IAS Professional Course Phase-II (2025–27) · Criteria: evaluation of village study assignments by CRS · Individual</span>
            </div>
            <button type="button" class="rep-btn mp-btn-outline" data-bs-toggle="modal" data-bs-target="#mpCrsEditModal" data-mp-draft>Edit nominations</button>
            <button type="button" class="rep-btn mp-btn-outline" disabled data-mp-sent hidden>View only</button>
        </div>

        <div class="table-responsive">
            <table class="rep-grid-table mp-table">
                <thead><tr><th>Position</th><th>Prize</th><th>Officer Trainee</th><th>OT Code</th><th>Cadre</th><th>Marks</th><th>Remarks</th></tr></thead>
                <tbody>
                    @foreach ($winners as [$position, $prize, $colour, $ot, $code, $cadre, $marks])
                        <tr class="mp-row--{{ $colour }}">
                            <td class="mp-strong">{{ $position }}</td><td>{{ $prize }}</td><td class="mp-strong">{{ $ot }}</td>
                            <td>{{ $code }}</td><td>{{ $cadre }}</td><td>{{ $marks }} / 100</td><td>—</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mp-file mt-3">
            <i class="bi bi-paperclip" aria-hidden="true"></i><span>{{ $file }}</span>
            <a href="#" class="mp-link ms-auto" role="button" data-rep-soon data-mp-draft>Replace</a>
        </div>
        <div class="rep-note mp-note mt-3 mb-0" data-mp-draft>After you send, the COE reviews the nomination and adds it to the List of Prize Winners. You will be notified if the COE returns it.</div>
        <div class="rep-note mp-note mt-3 mb-0" data-mp-sent hidden>Sent to COE on 05/08/2026 at 04:20 PM. The nomination is locked; the COE will review it and add it to the List of Prize Winners. You will be notified if the COE returns it.</div>
    </section>

    <section class="rep-card" data-mp-sent hidden>
        <h2 class="mp-card-title mb-3">Status</h2>
        <ol class="mp-timeline">
            @foreach ([['Draft saved', '01/08/2026', 'green'], ['Sent to COE', '05/08/2026', 'green'], ['COE review', 'In progress', ''], ['List published', 'Ceremony 14/08/2026', 'grey']] as [$step, $when, $colour])
                <li><span class="rep-chip {{ $colour ? 'rep-chip--'.$colour : '' }}">{{ $step }}</span><small>{{ $when }}</small></li>
            @endforeach
        </ol>
    </section>
@endsection

@section('modals')
{{-- Figma "C2 · CRS: Edit Nominations". --}}
<div class="modal fade" id="mpCrsEditModal" tabindex="-1" aria-labelledby="mpCrsEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mp-dialog-860">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpCrsEditTitle">Edit nominations – B.N. Yugandhar CRS Award</h5>
                    <p class="mp-modal-sub">Best Village Study Assignments · IAS Phase-II (2025–27) · Individual</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                @foreach ($winners as $i => [$position, $prize, $colour, $ot, $code, $cadre, $marks])
                    <fieldset class="mp-position mp-position--{{ $colour }}">
                        <legend><b>{{ $position }} – {{ $prize }}</b></legend>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="coe-form-label" for="mpCrsOt{{ $i }}">Officer Trainee<span class="coe-req">*</span></label>
                                <div class="mp-search">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <input id="mpCrsOt{{ $i }}" class="form-control coe-control" placeholder="Search OT by name or OT code" value="{{ $ot }} ({{ $code }}) · {{ $cadre }}">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <label class="coe-form-label" for="mpCrsMarks{{ $i }}">Marks (out of 100)</label>
                                <input id="mpCrsMarks{{ $i }}" class="form-control coe-control" inputmode="decimal" value="{{ $marks }}">
                            </div>
                            <div class="col-md-4">
                                <label class="coe-form-label" for="mpCrsRemarks{{ $i }}">Remarks</label>
                                <input id="mpCrsRemarks{{ $i }}" class="form-control coe-control" placeholder="—" maxlength="500">
                            </div>
                        </div>
                    </fieldset>
                @endforeach
                <div class="mp-file">
                    <i class="bi bi-paperclip" aria-hidden="true"></i><span>{{ $file }}</span>
                    <a href="#" class="mp-link ms-auto" role="button" data-rep-soon>Replace</a>
                </div>
                <div class="rep-note mp-note mt-3 mb-0">Only OTs of this course appear in search. One OT can hold only one position. Saving keeps it as a draft; use “Send to COE” to submit.</div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary mp-btn-auto" data-rep-soon>Save Draft</button>
            </div>
        </div>
    </div>
</div>

{{-- Figma "C3 · CRS: Send to COE". --}}
<div class="modal fade" id="mpCrsSendModal" tabindex="-1" aria-labelledby="mpCrsSendTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-560">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpCrsSendTitle">Send nomination to COE?</h5>
                    <p class="mp-modal-sub">Prize Distribution – IAS Phase-II · CRS</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <dl class="mp-kv">
                    <div><dt>Award</dt><dd>B.N. Yugandhar CRS Award – Best Village Study Assignments</dd></div>
                    <div><dt>Winners</dt><dd>Gold: Vikas Rao · Silver: Sneha Pillai · Bronze: Karan Bhatia</dd></div>
                    <div><dt>Attachment</dt><dd>Evaluation sheet (PDF)</dd></div>
                    <div><dt>Goes to</dt><dd>COE Section – Kerry Anderson, Controller of Examinations</dd></div>
                </dl>
                <div class="rep-note mp-note mp-note--amber mb-0">After sending you can’t edit this nomination unless the COE returns it.</div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary" id="mpCrsSend">Send to COE</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
// Design only: show the "sent" state of the Figma (C4); nothing leaves the browser.
document.getElementById('mpCrsSend').addEventListener('click', function () {
    bootstrap.Modal.getOrCreateInstance(document.getElementById('mpCrsSendModal')).hide();
    document.querySelectorAll('[data-mp-draft]').forEach(function (el) { el.hidden = true; });
    document.querySelectorAll('[data-mp-sent]').forEach(function (el) { el.hidden = false; });
});
</script>
@endpush
