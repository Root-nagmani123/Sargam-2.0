@extends('admin.coe.medal_prize.layout', [
    'title' => 'Section Nominations – Training Induction',
    'crumb' => 'Section Nominations',
    'subtitle' => 'Prize Distribution – 101st FC · You can nominate only for the awards assigned to Training Induction.',
])

{{-- Figma "N1 · Section Nominations – Training Induction (101st FC)" + N2 / N3 / N5 dialogs, sample data
     (design only). Only the first award's View has a designed dialog (N2); Save / Send say "coming soon". --}}
@php
    $awards = [ // [award, criteria, winner type, nominated, sent?]
        ['Award for Best Field Study & Research Programme (Group)', '1st, 2nd, 3rd best sub-group – Gold, Silver, Bronze (6 each)', 'Sub-group', 'Sub-groups 07, 03, 11', true],
        ['FSRP Group Film Competition', '1st, 2nd, 3rd best film – cash prize', 'Sub-group', 'Sub-groups 04, 09, 02', true],
        ['Director’s Running Shield – Group-centred Activities', 'Best House overall', 'House', 'Nanda Devi House', true],
        ['Director’s Running Trophy – Sports', 'Best House in sports (points out of 25)', 'House', 'Kangchenjunga House · 21', true],
        ['Esprit de Corps Running Trophy & Certificate', 'Best tutor group (fete / overall)', 'Tutor group', 'Tutor Group – F', true],
        ['Director’s Gold Medal & Certificate – Best Athlete', 'Men’s and Women’s category', 'Individual', 'Rohan Das (B01) · Meera Nair (E01)', true],
        ['Director’s Gold Medal & Certificate – Riding', 'Best performance in riding (Men / Women)', 'Individual', '—', false],
        ['Director’s Running Trophy – “Vibrant Village”', 'Group presentation – top two syndicates (out of 40)', 'Syndicate', 'Syndicate 06 · 33.75, Syndicate 03 · 31.00', true],
        ['Communal Harmony Running Shield – Armed Forces Attachment', 'Group report – top two syndicates (out of 100)', 'Syndicate', 'Syndicate 05 · 80, Syndicate 16 · 79', true],
        ['Director’s Running Shield – Himalayan Study Tour', 'Film making – top two syndicates (out of 10)', 'Syndicate', 'Syndicate 14 · 10, Syndicate 20 · 9.5', true],
        ['Director’s Shield – 10 km Cross-country Run (Women)', 'Individual', 'Individual', 'Kavya Menon (G12)', true],
        ['Director’s Shield – Differently-abled, Overall Sports', 'Individual', 'Individual', 'Rahul Dev (H07)', true],
    ];
    $fsrp = [ // [position, prize, colour, sub-group, village, district, state, members (first = leader)]
        ['1st position', 'Gold Medals & Certificates (06)', 'gold', '07', 'Kotgarh', 'Shimla', 'Himachal Pradesh',
            ['Kabir Malhotra (A05)', 'Nikhil Reddy (B02)', 'Meera Nair (E01)', 'Farhan Ali (D02)', 'Aditya Sen (A02)', 'Priya Menon (F01)']],
        ['2nd position', 'Silver Medals & Certificates (06)', 'silver', '03', 'Tawang Khas', 'Tawang', 'Arunachal Pradesh',
            ['Rohan Das (B01)', 'Sana Qureshi (C01)', 'Tara Singh (D01)', 'Vikram Joshi (A03)', 'Ishita Rao (A01)', 'Arjun Pillai (A04)']],
        ['3rd position', 'Bronze Medals & Certificates (06)', 'bronze', '11', 'Mana', 'Chamoli', 'Uttarakhand',
            ['Kavya Menon (G12)', 'Rahul Dev (H07)', 'Neha Batra (G05)', 'Imran Shaikh (H19)', 'Pooja Iyer (K02)', 'Ankit Sood (L08)']],
    ];
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#mpSendModal">Send to COE</button>
@endsection

@section('page')
    @include('admin.coe.medal_prize._section_tabs', ['route' => 'admin.coe.medal-prize.nominations'])

    <div class="rep-kpis">
        @foreach ([
            ['Awards assigned to you', '12', 'Set by COE in Award Master', ''],
            ['Sent to COE', '11', 'On 18/11/2026', 'green'],
            ['Still to nominate', '1', 'Riding (Men / Women)', 'amber'],
            ['Due by', '20/11/2026', '05:00 PM', ''],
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
            <span class="rep-toolbar-label">Filter</span>
            @foreach ([['Award drive', 'Prize Distribution – 101st FC', 250], ['Status', 'All', 130]] as [$label, $value, $width])
                <label class="rep-filter" style="width: {{ $width }}px">
                    <span>{{ $label }}</span>
                    <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
                </label>
            @endforeach
        </div>
        <div class="rep-note mp-note">Your list goes to the COE Section. The COE reviews it, may return an award with remarks, and issues the medals and certificates at the ceremony. Sent awards are locked unless the COE returns them.</div>

        <div class="table-responsive">
            <table class="rep-grid-table mp-table">
                <thead>
                    <tr><th>#</th><th>Award / Honour</th><th>Criteria</th><th>Winner type</th><th>Nominated</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @foreach ($awards as [$award, $criteria, $type, $nominated, $sent])
                        <tr @class(['is-pending' => ! $sent])>
                            <td>{{ $loop->iteration }}</td>
                            <td class="mp-strong">{{ $award }}</td>
                            <td class="mp-small mp-muted">{{ $criteria }}</td>
                            <td class="mp-small">{{ $type }}</td>
                            <td class="mp-small">{{ $nominated }}</td>
                            <td>
                                @if ($sent)
                                    <span class="rep-chip rep-chip--green">Sent · 18/11</span>
                                @else
                                    <span class="rep-chip rep-chip--amber">Not started</span>
                                @endif
                            </td>
                            <td>
                                @if (! $sent)
                                    <button type="button" class="btn btn-primary btn-sm mp-btn-sm" data-bs-toggle="modal" data-bs-target="#mpNominateModal">Nominate</button>
                                @elseif ($loop->first)
                                    <a href="#" class="mp-link" role="button" data-bs-toggle="modal" data-bs-target="#mpViewModal">View</a>
                                @else
                                    <a href="#" class="mp-link" role="button" data-rep-soon>View</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection

@section('modals')
{{-- Figma "N2 · Nominate: Best FSRP Group Assignments" (read-only once sent). --}}
<div class="modal fade" id="mpViewModal" tabindex="-1" aria-labelledby="mpViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mp-dialog-860">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpViewTitle">View nomination – Best FSRP Group Assignments</h5>
                    <p class="mp-modal-sub">Sent to COE on 18/11/2026 · locked unless the COE returns it</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                @foreach ($fsrp as [$position, $prize, $colour, $group, $village, $district, $state, $members])
                    <fieldset class="mp-position mp-position--{{ $colour }}" disabled>
                        <legend><b>{{ $position }}</b> <span>{{ $prize }}</span></legend>
                        <div class="row g-3">
                            @foreach ([['Sub-group no.', $group], ['Village', $village], ['District', $district], ['State', $state]] as [$label, $value])
                                <div class="col-md-3">
                                    <label class="coe-form-label" for="mpFsrp{{ $loop->parent->index }}{{ $loop->index }}">{{ $label }}</label>
                                    <input id="mpFsrp{{ $loop->parent->index }}{{ $loop->index }}" class="form-control coe-control" value="{{ $value }}">
                                </div>
                            @endforeach
                        </div>
                        <div class="coe-form-label mt-3">Sub-group members (search by name or OT code)</div>
                        <div class="mp-tags">
                            @foreach ($members as $member)
                                <span class="mp-tag">{{ $member }}{{ $loop->first ? ' · Leader' : '' }}</span>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn coe-btn coe-btn-primary" data-rep-soon>Download sheet</button>
            </div>
        </div>
    </div>
</div>

{{-- Figma "N3 · Nominate: Riding (Men / Women)". --}}
<div class="modal fade" id="mpNominateModal" tabindex="-1" aria-labelledby="mpNominateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-680">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpNominateTitle">Nominate – Best performance in Riding</h5>
                    <p class="mp-modal-sub">Director’s Gold Medal &amp; Certificate · Individual · Men’s and Women’s category</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                @foreach ([['Men’s category – 1st position', 'gold', 'Arvind Kulkarni (J14) · Kangchenjunga House'], ['Women’s category – 1st position', 'silver', '']] as [$label, $colour, $value])
                    <div class="mp-position mp-position--{{ $colour }}">
                        <label class="coe-form-label" for="mpRider{{ $loop->index }}">{{ $label }}<span class="coe-req">*</span></label>
                        <div class="mp-search">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input id="mpRider{{ $loop->index }}" class="form-control coe-control" placeholder="Search OT by name or OT code" value="{{ $value }}">
                        </div>
                    </div>
                @endforeach
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpRideMarks">Marks / score (optional)</label>
                        <input id="mpRideMarks" class="form-control coe-control" placeholder="e.g. 46 / 50">
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="mpRideSheet">Evaluation sheet</label>
                        <input id="mpRideSheet" type="file" class="form-control coe-control" accept="application/pdf">
                    </div>
                    <div class="col-12">
                        <label class="coe-form-label" for="mpRideRemarks">Remarks for COE</label>
                        <input id="mpRideRemarks" class="form-control coe-control" maxlength="500">
                    </div>
                </div>
                <div class="rep-note mp-note mt-3 mb-0">Only OTs of this course are listed. An OT can be nominated once per category. Saving adds the award to your list; use “Send to COE” to submit.</div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary" data-rep-soon>Save Nomination</button>
            </div>
        </div>
    </div>
</div>

{{-- Figma "N5 · Send Nominations to COE". --}}
<div class="modal fade" id="mpSendModal" tabindex="-1" aria-labelledby="mpSendTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mp-dialog-560">
        <div class="modal-content coe-modal coe-mp-modal border-0 shadow">
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="mpSendTitle">Send nominations to COE?</h5>
                    <p class="mp-modal-sub">Prize Distribution – 101st FC · Training Induction</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <dl class="mp-kv">
                    <div><dt>Awards to send</dt><dd>1 (Riding – Men / Women)</dd></div>
                    <div><dt>Already sent</dt><dd>11 on 18/11/2026</dd></div>
                    <div><dt>Goes to</dt><dd>COE Section – Kerry Anderson, Controller of Examinations</dd></div>
                </dl>
                <div class="rep-note mp-note mp-note--amber mb-0">After sending you can’t edit these awards unless the COE returns them.</div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary" data-rep-soon>Send to COE</button>
            </div>
        </div>
    </div>
</div>
@endsection
