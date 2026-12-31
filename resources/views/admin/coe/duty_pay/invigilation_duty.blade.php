@extends('admin.coe.duty_pay.layout')

{{-- Invigilation Duty Report (Figma "COE Duty Pay › Invigilation Duty Report"): duties on frozen seating
     plans of the month (DutyPayService::dutyReport), and the month's Payment status (::payments), where
     COE marks persons Paid. --}}
@php
    use App\Services\COE\DutyPayService as DP;
    $rs = fn ($n) => number_format((float) $n);
    $monthName = $month ? \Carbon\Carbon::parse($month.'-01')->format('F Y') : '—';
    $kpi = $report['kpi'];
    $query = array_filter(['month' => $month, 'course' => $course, 'drive' => $drive, 'role' => $role]);
    $payChip = ['Paid' => 'green', 'Pending' => 'amber', 'Unpaid' => 'red', DP::NOT_UPDATED => 'grey'];
    $dmy = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : null;
    $statusChip = ['Completed' => 'green', 'Upcoming' => '', 'In progress' => 'amber'];
@endphp

@section('page')
    <div class="rep-card rep-toolbar programme-dt-toolbar coe-toolbar">
        <form method="GET" action="{{ route('admin.coe.duty-pay.invigilation-duty') }}">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <span class="programme-dt-filters-label">Filter</span>
            <div class="programme-dt-filter-select">
                    <select data-placeholder="Month" name="month" class="form-select" data-dp-auto aria-label="Month">
                    @forelse ($months as $m)
                        <option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\Carbon::parse($m.'-01')->format('F Y') }}</option>
                    @empty
                        <option value="">No duties yet</option>
                    @endforelse
                </select>
</div>
            <div class="programme-dt-filter-select coe-filter-wide">
                    <select data-placeholder="Course" name="course" class="form-select" data-dp-auto aria-label="Course">
                    <option value="">All courses</option>
                    @foreach ($courses as $pk => $name)
                        <option value="{{ $pk }}" @selected($course === (int) $pk)>{{ $name }}</option>
                    @endforeach
                </select>
</div>
            <div class="programme-dt-filter-select coe-filter-wide">
                    <select data-placeholder="Examination" name="drive" class="form-select" data-dp-auto aria-label="Examination">
                    <option value="">All</option>
                    @foreach ($drives as $id => $name)
                        <option value="{{ $id }}" @selected($drive === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
</div>
            <div class="programme-dt-filter-select">
                    <select data-placeholder="Duty role" name="role" class="form-select" data-dp-auto aria-label="Duty role">
                    <option value="">All roles</option>
                    @foreach (DP::invigilationRoles() as $key)
                        <option value="{{ $key }}" @selected($role === $key)>{{ DP::roleLabel($key) }}</option>
                    @endforeach
                </select>
</div>
            <div class="programme-dt-filter-select">
                    <select data-placeholder="Payment status" name="pay_status" class="form-select" data-dp-auto aria-label="Payment status">
                    <option value="">All statuses</option>
                    @foreach ([...array_values(DP::PAYMENT_STATUSES), DP::NOT_UPDATED] as $st)
                        <option value="{{ $st }}" @selected($pay_status === $st)>{{ $st }}</option>
                    @endforeach
                </select>
</div>
        </form>
        <div class="rep-actions">
            <a class="rep-btn text-decoration-none" href="{{ route('admin.coe.duty-pay.export', ['invigilation-duty', 'pdf'] + $query) }}"><i class="bi bi-download" aria-hidden="true"></i>PDF</a>
            <a class="rep-btn text-decoration-none" href="{{ route('admin.coe.duty-pay.export', ['invigilation-duty', 'excel'] + $query) }}"><i class="bi bi-table" aria-hidden="true"></i>Excel</a>
            <button type="button" class="rep-btn rep-btn--primary" data-rep-print><i class="bi bi-printer" aria-hidden="true"></i>Print</button>
        </div>
    </div>

    <nav class="coe-tabs mb-3" role="tablist" aria-label="Invigilation duty">
        <a href="#" class="coe-tab {{ $tab === 'duty' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'duty' ? 'true' : 'false' }}"
           data-dp-tab="dpDutyPanel" data-dp-tab-key="duty">Duty report</a>
        <a href="#" class="coe-tab {{ $tab === 'payment' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'payment' ? 'true' : 'false' }}"
           data-dp-tab="dpPaymentPanel" data-dp-tab-key="payment">Payment status
            <span class="dp-tab-count">Paid {{ $payments['paid']['persons'] }} · Pending {{ $payments['pending']['persons'] }} · Unpaid {{ $payments['unpaid']['persons'] }}</span></a>
    </nav>

    <div id="dpDutyPanel" role="tabpanel" @if ($tab !== 'duty') hidden @endif>
        @if ($report['missing_rates'])
            <div class="dp-warn">No rate is set for {{ implode(', ', $report['missing_rates']) }} on the notified date: those duties are priced at 0.
                <a href="{{ route('admin.coe.duty-pay.settings') }}">Set it in Duty Pay Settings</a>.</div>
        @endif

        <div class="rep-kpis">
            @foreach ([
                ['Duty notifications sent', $kpi['persons'], 'persons · '.$kpi['sessions'].' sessions'],
                ['Sessions completed', $kpi['completed'], 'of '.$kpi['sessions'].' notified'],
                ['Not completed', $kpi['sessions'] - $kpi['completed'], 'exam date not passed yet'],
                ['Total payable', 'Rs. '.$rs($kpi['amount']), $monthName],
            ] as [$label, $value, $sub])
                <div class="rep-kpi">
                    <div class="rep-kpi-label">{{ $label }}</div>
                    <div class="rep-kpi-value">{{ $value }}</div>
                    <div class="rep-kpi-sub">{{ $sub }}</div>
                </div>
            @endforeach
        </div>

        <section class="rep-card">
            @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: Venue Allocation · Frozen seating plans', ''], ['Month: '.$monthName, 'green']]])
            <div class="rep-stage">
                <div class="rep-sheet rep-print">
                    @include('admin.coe.reports.partials.letterhead', [
                        'ref' => '', 'date' => now()->format('d M Y'),
                        'heading' => 'INVIGILATION DUTY REPORT – '.strtoupper($monthName),
                        'sub' => 'Chief Invigilator · Assistant Invigilator · MTS  |  '
                            .($course ? $courses[$course] : 'All courses').' · '.($drive ? $drives[$drive] : 'all examinations').' held during the month',
                    ])
                    <table class="rep-table">
                        <thead>
                            <tr><th class="ctr">#</th><th>Name &amp; Designation</th><th>Duty role</th><th>Course</th><th>Examination</th><th>Duty dates</th><th class="num">Notified</th><th class="num">Completed</th><th class="num">Rate (Rs.)</th><th class="num">Amount (Rs.)</th><th class="ctr">Status</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($report['rows'] as $r)
                                <tr>
                                    <td class="ctr">{{ $loop->iteration }}</td>
                                    <td><span class="strong">{{ $r['name'] }}</span><span class="sub">{{ $r['designation'] }}</span></td>
                                    <td><span class="rep-role rep-role--{{ $r['css'] }}">{{ $r['role_label'] }}</span></td>
                                    <td>{{ $r['course'] }}</td>
                                    <td>{{ $r['exam'] }}</td>
                                    <td>{{ $r['dates'] }}@if ($r['notified_on'])<span class="sub">Notified on {{ \Carbon\Carbon::parse($r['notified_on'])->format('d M Y') }}</span>@endif</td>
                                    <td class="num">{{ $r['notified'] }}</td>
                                    <td class="num strong">{{ $r['completed'] }}</td>
                                    <td class="num">{{ $r['rate'] === null ? 'No rate' : $rs($r['rate']) }}{{ $r['mixed_rate'] ? '*' : '' }}</td>
                                    <td class="num strong">{{ $rs($r['amount']) }}</td>
                                    <td class="ctr"><span class="rep-chip {{ $statusChip[$r['status']] ? 'rep-chip--'.$statusChip[$r['status']] : '' }}">{{ $r['status'] }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="11" class="dp-empty">No invigilation duties on frozen seating plans for these filters.</td></tr>
                            @endforelse
                            @if ($report['rows'])
                                <tr class="rep-total">
                                    <td></td><td colspan="5">Total</td><td class="num">{{ $kpi['sessions'] }}</td><td class="num">{{ $kpi['completed'] }}</td><td></td><td class="num">{{ $rs($kpi['amount']) }}</td><td></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                    <div class="rep-words">Amount in words: {{ DP::amountInWords($kpi['amount']) }}</div>
                    <div class="rep-note">Duties are taken from the invigilators of frozen seating plans (Venue Allocation); a session is completed once its exam date has passed, and a cancelled duty is not listed.
                        {{ $payCompletedOnly ? 'Only completed sessions are paid.' : '' }}
                        Rate per session as per Duty Pay Settings on the date the duty was notified.
                        @if (collect($report['rows'])->contains('mixed_rate', true)) * The rate changed during the month; the highest is shown, the amount uses each session's rate. @endif</div>
                    @include('admin.coe.reports.partials.signatures', ['section' => 'Duty Pay', 'signs' => array_map(fn ($s) => [$s[0], $s[1], null, $s[2] ?? null], $signers)])
                </div>
            </div>
        </section>
    </div>

    <div id="dpPaymentPanel" role="tabpanel" @if ($tab !== 'payment') hidden @endif>
        <div class="rep-kpis">
            @php
                $persons = fn ($n) => $n.' '.($n === 1 ? 'person' : 'persons');
                $cards = [
                    ['Total payable', $payments['total']['amount'], $persons($payments['total']['persons']).' · '.$monthName, 'dp-kpi--blue'],
                    ['Paid', $payments['paid']['amount'], $persons($payments['paid']['persons']), 'dp-kpi--green'],
                    ['Pending', $payments['pending']['amount'], $persons($payments['pending']['persons']).' · awaiting payment', 'dp-kpi--amber'],
                    ['Unpaid', $payments['unpaid']['amount'], $persons($payments['unpaid']['persons']).($payments['not_updated']['persons'] ? ' · '.$payments['not_updated']['persons'].' not updated yet' : ''), 'dp-kpi--red'],
                ];
            @endphp
            @foreach ($cards as [$label, $amount, $sub, $css])
                <div class="rep-kpi {{ $css }}">
                    <div class="rep-kpi-label">{{ $label }}</div>
                    <div class="rep-kpi-value">Rs. {{ $rs($amount) }}</div>
                    <div class="rep-kpi-sub">{{ $sub }}</div>
                </div>
            @endforeach
        </div>

        <section class="rep-card">
            <div class="rep-preview-head"><h2>Duty pay – payment status</h2></div>
            @if ($payments['rows'])
                <div class="dp-bulk" id="dpBulk" data-month="{{ $month }}" data-month-name="{{ $monthName }}">
                    <span class="dp-bulk-count" id="dpBulkCount">0 selected · Rs. 0</span>
                    <span class="dp-bulk-label">Mark selected as:</span>
                    <button type="button" class="dp-mark dp-mark--paid" data-dp-mark="1">Mark Paid</button>
                    <button type="button" class="dp-mark dp-mark--pending" data-dp-mark="2">Mark Pending</button>
                    <button type="button" class="dp-mark dp-mark--unpaid" data-dp-mark="3">Mark Unpaid</button>
                    <a href="#" class="dp-bulk-clear ms-auto" id="dpClear">Clear selection</a>
                </div>
            @endif
            <div class="table-responsive">
                <table class="rep-grid-table">
                    <thead>
                        <tr>
                            <th style="width: 36px"><input type="checkbox" class="form-check-input" id="dpPayAll" aria-label="Select all" autocomplete="off"></th>
                            <th>#</th><th>Name &amp; Designation</th><th>Duty role</th><th class="num">Sessions</th><th class="num">Amount (Rs.)</th>
                            <th>Payment status</th><th>Paid on · Reference</th><th>Updated by</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payments['rows'] as $p)
                            @php $amount = $p['paid_amount'] ?? $p['amount']; @endphp
                            <tr>
                                <td><input type="checkbox" class="form-check-input" data-dp-pay value="{{ $p['person'] }}" data-name="{{ $p['name'] }}" data-amount="{{ $p['amount'] }}" aria-label="Select {{ $p['name'] }}" autocomplete="off"></td>
                                <td>{{ $loop->iteration }}</td>
                                <td><b>{{ $p['name'] }}</b><span class="d-block small text-muted">{{ $p['designation'] }}</span></td>
                                <td>@forelse ($p['roles'] as $pr)<span class="d-block">{{ $pr['label'] }}</span>@empty — @endforelse</td>
                                <td class="num">{{ $p['sessions'] }}</td>
                                <td class="num">{{ $rs($amount) }}
                                    @if ($p['paid_amount'] !== null && abs($p['amount'] - $p['paid_amount']) > 0.005)
                                        <span class="d-block small text-danger">now due Rs. {{ $rs($p['amount']) }}</span>
                                    @endif</td>
                                <td>
                                    <div class="dropdown">
                                        <button type="button" class="rep-chip rep-chip--{{ $payChip[$p['status']] }} dp-status-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">{{ $p['status'] }} <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                                        <ul class="dropdown-menu">
                                            @foreach (DP::PAYMENT_STATUSES as $code => $st)
                                                <li><a class="dropdown-item" href="#" data-dp-one="{{ $code }}">Mark {{ $st }}</a></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </td>
                                <td>
                                    @switch($p['status'])
                                        @case('Paid')
                                            <b>{{ $dmy($p['paid_on']) }}</b><span class="d-block small text-muted" title="{{ $p['mode'] }}">{{ $p['reference'] }}@if ($p['mode']) · {{ $p['mode'] }}@endif</span>
                                            @break
                                        @case('Pending')
                                            —<span class="d-block small text-muted">Bill {{ $p['bill_no'] }} sent to Accounts {{ $dmy($p['updated_on']) }}</span>
                                            @break
                                        @case('Unpaid')
                                            —<span class="d-block small text-muted">{{ $p['reason'] }}</span>
                                            @break
                                        @default
                                            —
                                    @endswitch
                                </td>
                                <td>@if ($p['updated_by']){{ $p['updated_by'] }}<span class="d-block small text-muted">{{ $dmy($p['updated_on']) }}</span>@else — @endif</td>
                                <td><a href="#" class="dp-update" data-dp-update>Update</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="dp-empty">Nothing payable in {{ $monthName }}{{ $pay_status ? ' with status '.$pay_status : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <small class="text-muted">Every person with an amount payable for duties in {{ $monthName }} (all courses; the Course / Examination / Duty role filters pick whose rows show).
                Paid keeps the amount paid then. Every change is logged.</small>
        </section>
    </div>
@endsection

@section('modals')
<div class="modal fade" id="dpPayModal" tabindex="-1" aria-labelledby="dpPayTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content coe-modal coe-dp-modal border-0 shadow" id="dpPayForm" novalidate>
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="dpPayTitle">Mark as Paid?</h5>
                    <p class="dp-sub" id="dpPaySub"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <ul class="dp-pay-list" id="dpPayList"></ul>
                <div class="dp-pay-total" id="dpPayTotal"></div>
                <div class="row g-3" data-dp-for="1">
                    <div class="col-md-6">
                        <label class="coe-form-label" for="dpPaidOn">Payment date<span class="coe-req">*</span></label>
                        <input id="dpPaidOn" type="date" max="{{ now()->toDateString() }}" class="form-control coe-control">
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="dpMode">Payment mode<span class="coe-req">*</span></label>
                        <select id="dpMode" class="form-select coe-control">
                            @foreach (DP::PAYMENT_MODES as $mode)<option value="{{ $mode }}">{{ $mode }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="coe-form-label" for="dpRef">Batch reference no.<span class="coe-req">*</span></label>
                        <input id="dpRef" maxlength="100" class="form-control coe-control" placeholder="e.g. Bill no. 118 / UTR batch 0510-A">
                    </div>
                </div>
                <div class="row g-3" data-dp-for="2">
                    <div class="col-12">
                        <label class="coe-form-label" for="dpBillNo">Bill / file no.<span class="coe-req">*</span></label>
                        <input id="dpBillNo" maxlength="100" class="form-control coe-control" placeholder="e.g. COE/INV/SEP-26/118">
                    </div>
                </div>
                <div class="row g-3" data-dp-for="3">
                    <div class="col-12">
                        <label class="coe-form-label" for="dpReason">Reason for Unpaid<span class="coe-req">*</span></label>
                        <select id="dpReason" class="form-select coe-control">
                            <option value="">Select reason</option>
                            @foreach (DP::UNPAID_REASONS as $reason)<option value="{{ $reason }}">{{ $reason }}</option>@endforeach
                            <option value="__other">Other</option>
                        </select>
                        <input id="dpReasonOther" maxlength="150" class="form-control coe-control mt-2 d-none" placeholder="Type the reason">
                    </div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="dpConfirm" autocomplete="off">
                    <label class="form-check-label" for="dpConfirm" id="dpConfirmText"></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="dpPaySave">Mark as Paid</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Delegated throughout: the payment panel is inside #dpPage, which the filters replace.
    var STATUS = {1: 'Paid', 2: 'Pending', 3: 'Unpaid'};
    var CONFIRM = {
        1: 'I confirm these payments are verified with Accounts.',
        2: 'I confirm the bills have been sent to Accounts.',
        3: 'I confirm these staff have not been paid for this month.'
    };
    var rs = function (n) { return Number(n).toLocaleString('en-IN', {maximumFractionDigits: 2}); };
    var boxes = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-dp-pay]')); };
    var ticked = function () { return boxes().filter(function (b) { return b.checked; }); };
    var count = function () {
        var el = document.getElementById('dpBulkCount');
        if (!el) { return; }
        var t = ticked(), sum = t.reduce(function (s, b) { return s + Number(b.dataset.amount || 0); }, 0);
        el.textContent = t.length + ' selected · Rs. ' + rs(sum);
    };
    var reset = function () {
        boxes().forEach(function (b) { b.checked = false; });
        var all = document.getElementById('dpPayAll');
        if (all) { all.checked = false; }
        count();
    };
    reset();
    document.addEventListener('dp:loaded', reset);
    document.addEventListener('change', function (e) {
        if (e.target.id === 'dpPayAll') { boxes().forEach(function (b) { b.checked = e.target.checked; }); }
        if (e.target.id === 'dpPayAll' || e.target.matches('[data-dp-pay]')) { count(); }
    });

    var modalEl = document.getElementById('dpPayModal');
    if (!modalEl || !window.bootstrap) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var form = document.getElementById('dpPayForm');
    var state = {status: 1, persons: [], month: ''};
    var reason = document.getElementById('dpReason'), other = document.getElementById('dpReasonOther');
    reason.addEventListener('change', function () { other.classList.toggle('d-none', reason.value !== '__other'); });

    var open = function (status, picked) {
        var bulk = document.getElementById('dpBulk');
        if (!picked.length) { return dpFail(new Error('Tick the persons to update.')); }
        state = {status: status, persons: picked.map(function (b) { return b.value; }), month: bulk.dataset.month};
        var label = STATUS[status], n = picked.length;
        document.getElementById('dpPayTitle').textContent = 'Mark ' + n + ' staff as ' + label + '?';
        document.getElementById('dpPaySub').textContent = 'Invigilation duty pay · ' + bulk.dataset.monthName;
        var list = document.getElementById('dpPayList'), sum = 0;
        list.innerHTML = '';
        picked.forEach(function (b) {
            var li = document.createElement('li');
            li.textContent = b.dataset.name + ' – Rs. ' + rs(b.dataset.amount);
            list.appendChild(li);
            sum += Number(b.dataset.amount || 0);
        });
        document.getElementById('dpPayTotal').textContent = 'Total Rs. ' + rs(sum);
        form.querySelectorAll('[data-dp-for]').forEach(function (el) { el.hidden = el.dataset.dpFor !== String(status); });
        form.reset();
        document.getElementById('dpPaidOn').value = new Date().toISOString().slice(0, 10);
        other.classList.add('d-none');
        document.getElementById('dpConfirmText').textContent = CONFIRM[status];
        document.getElementById('dpPaySave').textContent = 'Mark as ' + label;
        modal.show();
    };

    document.addEventListener('click', function (e) {
        var mark = e.target.closest('[data-dp-mark]');
        if (mark) { return open(Number(mark.dataset.dpMark), ticked()); }
        var one = e.target.closest('[data-dp-one]');
        if (one) {
            e.preventDefault();
            return open(Number(one.dataset.dpOne), [one.closest('tr').querySelector('[data-dp-pay]')]);
        }
        var upd = e.target.closest('[data-dp-update]');
        if (upd) {
            e.preventDefault();
            var btn = upd.closest('tr').querySelector('.dp-status-btn');
            return bootstrap.Dropdown.getOrCreateInstance(btn).toggle();
        }
        if (e.target.closest('#dpClear')) { e.preventDefault(); reset(); }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var s = state.status, body = {month: state.month, status: s, persons: state.persons, confirm: document.getElementById('dpConfirm').checked ? 1 : 0};
        if (s === 1) {
            body.paid_on = document.getElementById('dpPaidOn').value;
            body.payment_mode = document.getElementById('dpMode').value;
            body.reference = document.getElementById('dpRef').value.trim();
            if (!body.paid_on || !body.reference) { return dpFail(new Error('Enter the payment date and the batch reference no.')); }
        } else if (s === 2) {
            body.bill_no = document.getElementById('dpBillNo').value.trim();
            if (!body.bill_no) { return dpFail(new Error('Enter the bill / file no.')); }
        } else {
            body.reason = reason.value === '__other' ? other.value.trim() : reason.value;
            if (!body.reason) { return dpFail(new Error('Pick the reason for Unpaid.')); }
        }
        if (!body.confirm) { return dpFail(new Error('Tick the confirmation.')); }
        var save = document.getElementById('dpPaySave');
        save.disabled = true;
        dpPost(@json(route('admin.coe.duty-pay.payment-status')), body)
            .then(function (res) { modal.hide(); dpDone(res); }).catch(dpFail).finally(function () { save.disabled = false; });
    });
})();
</script>
@endpush
