@extends('admin.coe.duty_pay.layout')

{{-- Duty Pay Settings (Figma "COE Duty Pay › Duty Pay Settings"): coe_duty_rates by status, the Payment
     rules (coe_duty_pay_rules, saved on change) and the replaced / deactivated rates as revision history.
     Add Duty Rate / Edit open the rate dialog (DutyPayService::saveRate). --}}
@php
    use App\Services\COE\DutyPayService as DP;
    $statusNames = [DP::STATUS_ACTIVE => 'Active', DP::STATUS_DEACTIVATED => 'Deactivated'];
    $statusChip = [DP::STATUS_ACTIVE => 'green', DP::STATUS_DEACTIVATED => 'red'];
    $tab = fn ($s) => route('admin.coe.duty-pay.settings', ['status' => $s]);
    $rs = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-dp-rate>
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Add Duty Rate</span>
    </button>
@endsection

@section('page')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Duty rates">
            <a data-dp-nav href="{{ $tab(DP::STATUS_ACTIVE) }}" class="coe-tab {{ $status === DP::STATUS_ACTIVE ? 'is-active' : '' }}"
               @if ($status === DP::STATUS_ACTIVE) aria-current="page" @endif>Active ({{ $counts[DP::STATUS_ACTIVE] }})</a>
            <a data-dp-nav href="{{ $tab(DP::STATUS_DEACTIVATED) }}" class="coe-tab {{ $status !== DP::STATUS_ACTIVE ? 'is-active' : '' }}"
               @if ($status !== DP::STATUS_ACTIVE) aria-current="page" @endif>Deactivated ({{ $counts[DP::STATUS_DEACTIVATED] }})</a>
        </nav>
        <a class="rep-tile-open text-decoration-none" href="{{ route('admin.coe.duty-pay.invigilation-duty') }}">View Invigilation Duty Report&nbsp; →</a>
    </div>

    <section class="rep-card">
        <div class="rep-toolbar programme-dt-toolbar coe-toolbar mb-3">
            <form method="GET" action="{{ route('admin.coe.duty-pay.settings') }}">
                <span class="programme-dt-filters-label">Filter</span>
                <div class="programme-dt-filter-select">
                    <select data-placeholder="Duty role" name="role" class="form-select" data-dp-auto aria-label="Duty role">
                        <option value="">All</option>
                        @foreach (DP::roles() as $key => $def)
                            <option value="{{ $key }}" @selected($role === $key)>{{ $def['label'] }}</option>
                        @endforeach
                    </select>
</div>
                <div class="programme-dt-filter-select">
                    <select data-placeholder="Status" name="status" class="form-select" data-dp-auto aria-label="Status">
                        @foreach ($statusNames as $value => $name)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $name }}</option>
                        @endforeach
                    </select>
</div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="rep-grid-table">
                <thead>
                    <tr><th>S. No.</th><th>Duty Role</th><th>Applicable To</th><th class="num">Rate (Rs.)</th><th>Pay Basis</th><th>Effective From</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse ($rates as $r)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><span class="rep-role rep-role--{{ $r->role['css'] }}">{{ $r->role['label'] }}</span></td>
                            <td>{{ $r->applicable ?: '—' }}</td>
                            <td class="num"><b>{{ $rs($r->rate) }}</b></td>
                            <td>{{ $r->basis[0] }}<span class="d-block small text-muted">{{ $r->basis[1] }}</span></td>
                            <td>{{ \Carbon\Carbon::parse($r->effective_from)->format('d M Y') }}
                                @if ($r->remarks)<span class="d-block small text-muted">{{ $r->remarks }}</span>@endif</td>
                            <td><span class="rep-chip {{ $statusChip[$r->status] ? 'rep-chip--'.$statusChip[$r->status] : '' }}">{{ $statusNames[$r->status] }}</span></td>
                            <td class="text-nowrap">
                                @if ((int) $r->status === DP::STATUS_ACTIVE)
                                    <button type="button" class="btn btn-link p-0 me-3 text-decoration-none" style="color: var(--coe-brand)"
                                            data-dp-rate data-rate-json="{{ json_encode(['role' => $r->duty_role, 'rate' => (float) $r->rate, 'basis' => $r->pay_basis, 'from' => $r->effective_from, 'remarks' => $r->remarks]) }}">Edit</button>
                                    <button type="button" class="btn btn-link p-0 text-danger text-decoration-none"
                                            data-dp-deactivate="{{ route('admin.coe.duty-pay.rates.deactivate', $r->pk) }}" data-role="{{ $r->role['label'] }}">Deactivate</button>
                                @elseif ((int) $r->status === DP::STATUS_DEACTIVATED)
                                    @if (isset($activeRoles[$r->duty_role]))
                                        <span title="{{ $r->role['label'] }} already has an active rate (Rs. {{ $rs($activeRoles[$r->duty_role]) }}). Deactivate it first, or use Edit to change it.">
                                            <button type="button" class="btn btn-link p-0 text-decoration-none" disabled>Activate</button>
                                        </span>
                                        <span class="d-block small text-muted">Rs. {{ $rs($activeRoles[$r->duty_role]) }} is active</span>
                                    @else
                                        <button type="button" class="btn btn-link p-0 text-decoration-none" style="color: var(--coe-brand)"
                                                data-dp-activate="{{ route('admin.coe.duty-pay.rates.activate', $r->pk) }}"
                                                data-text="{{ $r->role['label'] }}: Rs. {{ $rs($r->rate) }} applies again to duties notified from {{ \Carbon\Carbon::parse($r->effective_from)->format('d M Y') }}, including those notified while it was deactivated.">Activate</button>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="dp-empty">
                            {{ $status === DP::STATUS_ACTIVE && ! $role ? 'No duty rates yet. Use Add Duty Rate to set the pay for each role.' : 'No rates match the filters.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-lg-6">
            <section class="rep-card h-100 mb-0">
                <div class="rep-preview-head"><h2>Payment rules</h2></div>
                <form id="dpRules">
                    @foreach (DP::RULES as $key => [$ruleTitle, $help])
                        @continue($key === 'session_hours')
                        <div class="rep-rule-row">
                            <label for="dpRule_{{ $key }}"><b>{{ $ruleTitle }}</b><small>{{ $help }}</small></label>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="dpRule_{{ $key }}" name="{{ $key }}" value="1" @checked($rules[$key] === '1')>
                            </div>
                        </div>
                    @endforeach
                    <div class="rep-rule-row">
                        <b>{{ DP::RULES['session_hours'][0] }}</b>
                        <label class="rep-filter" style="width: 140px">
                            <span>Up to</span>
                            <select name="session_hours" class="form-select" aria-label="Session length">
                                @foreach (DP::SESSION_HOURS as $h)
                                    <option value="{{ $h }}" @selected($rules['session_hours'] === $h)>{{ $h }} hours</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </form>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="rep-card h-100 mb-0">
                <div class="rep-preview-head"><h2>Rate revision history</h2></div>
                <table class="rep-grid-table mb-2">
                    <thead><tr><th>Duty Role</th><th>Old → New (Rs.)</th><th>Effective</th><th>Approved By</th></tr></thead>
                    <tbody>
                        @forelse ($history as $h)
                            <tr>
                                <td><span class="rep-role rep-role--{{ $h->role['css'] }}">{{ $h->role['label'] }}</span></td>
                                @php($off = (int) $h->status === DP::STATUS_DEACTIVATED)
                                @php($since = $off ? $h->modified_date : $h->new_from)
                                <td>{{ $rs($h->rate) }} → {{ $off ? 'Deactivated' : ($h->new_rate !== null ? $rs($h->new_rate) : '—') }}</td>
                                <td>{{ $since ? \Carbon\Carbon::parse($since)->format('d M Y') : '—' }}</td>
                                <td>{{ $h->approved_by ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="dp-empty">No rate has been revised yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <small class="text-muted">A revised rate applies to duties notified on or after its effective date; earlier duties keep the old rate.</small>
            </section>
        </div>
    </div>
@endsection

@section('modals')
{{-- Figma "Add Duty Rate". Edit opens it filled in. --}}
<div class="modal fade" id="dpRateModal" tabindex="-1" aria-labelledby="dpRateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content coe-modal coe-dp-modal border-0 shadow" id="dpRateForm" novalidate>
            <div class="modal-header coe-modal-header">
                <div>
                    <h5 class="modal-title" id="dpRateTitle">Add Duty Rate</h5>
                    <p class="dp-sub">COE › Duty Pay › Duty Pay Settings</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="coe-form-label" for="dpRole">Duty role<span class="coe-req">*</span></label>
                        <select id="dpRole" name="duty_role" class="form-select coe-control" required>
                            <option value="">Select duty role</option>
                            @foreach (DP::roles() as $key => $def)
                                <option value="{{ $key }}" data-kind="{{ $def['kind'] }}">{{ $def['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="dpRate"><span id="dpRateLabel">Rate per session</span> (Rs.)<span class="coe-req">*</span></label>
                        <input id="dpRate" name="rate" type="number" min="0" max="999999" step="0.01" class="form-control coe-control" placeholder="e.g. 200" required>
                    </div>
                    <div class="col-12">
                        <span class="coe-form-label d-block">Applicable to</span>
                        <div id="dpTo" class="form-control coe-control bg-light" aria-live="polite">Select a duty role</div>
                        <div class="dp-help">As set in Venue Allocation for this role (who can be assigned it); not changed here</div>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="dpBasis">Pay basis<span class="coe-req">*</span></label>
                        <select id="dpBasis" name="pay_basis" class="form-select coe-control" required>
                            @foreach (DP::PAY_BASES as $key => [$label, $help, $kind])
                                <option value="{{ $key }}" data-kind="{{ $kind }}">{{ $label }} ({{ $help }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="coe-form-label" for="dpFrom">Effective from<span class="coe-req">*</span></label>
                        <input id="dpFrom" name="effective_from" type="date" class="form-control coe-control" required>
                    </div>
                    <div class="col-12">
                        <label class="coe-form-label" for="dpRemarks">Remarks / order reference</label>
                        <input id="dpRemarks" name="remarks" maxlength="255" class="form-control coe-control" placeholder="e.g. Office order no. &amp; date">
                    </div>
                </div>
                <div class="dp-info mt-3">Only one active rate per duty role. Saving a new rate for an existing role replaces the old one from the effective date; the old rate stays in the Rate revision history.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="dpRateSave">Save rate</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var modalEl = document.getElementById('dpRateModal');
    var form = document.getElementById('dpRateForm');
    if (!modalEl || !window.bootstrap) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var role = document.getElementById('dpRole'), basis = document.getElementById('dpBasis');
    var applicable = {{ \Illuminate\Support\Js::from($applicable) }};
    var showTo = function () { document.getElementById('dpTo').textContent = applicable[role.value] || 'Select a duty role'; };
    // Pay basis follows the role: sessions for invigilators, scripts for evaluation.
    var syncBasis = function (keep) {
        var kind = (role.selectedOptions[0] || {}).dataset ? role.selectedOptions[0].dataset.kind : '';
        Array.prototype.forEach.call(basis.options, function (o) { o.hidden = kind && o.dataset.kind !== kind; });
        if (!keep || basis.selectedOptions[0].hidden) {
            var first = Array.prototype.find.call(basis.options, function (o) { return !o.hidden; });
            if (first) basis.value = first.value;
        }
        document.getElementById('dpRateLabel').textContent = kind === 'script' ? 'Rate per answer sheet' : 'Rate per session';
    };
    role.addEventListener('change', function () { syncBasis(false); showTo(); });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-dp-rate]');
        if (btn) {
            e.preventDefault();
            var r = btn.dataset.rateJson ? JSON.parse(btn.dataset.rateJson) : null;
            document.getElementById('dpRateTitle').textContent = r ? 'Edit Duty Rate' : 'Add Duty Rate';
            role.value = r ? r.role : '';
            role.disabled = !!r;
            document.getElementById('dpRate').value = r ? r.rate : '';
            document.getElementById('dpFrom').value = r ? r.from : '';
            document.getElementById('dpRemarks').value = r && r.remarks ? r.remarks : '';
            showTo();
            syncBasis(false);
            if (r) basis.value = r.basis;
            modal.show();
            return;
        }
        var on = e.target.closest('[data-dp-activate]');
        if (on) {
            e.preventDefault();
            var start = function () { dpPost(on.dataset.dpActivate).then(dpDone).catch(dpFail); };
            window.Swal ? Swal.fire({ icon: 'question', title: 'Activate rate?', text: on.dataset.text, showCancelButton: true, confirmButtonText: 'Activate' })
                .then(function (r) { if (r.isConfirmed) start(); })
                : (confirm('Activate this rate?') && start());
            return;
        }
        var off = e.target.closest('[data-dp-deactivate]');
        if (off) {
            e.preventDefault();
            var go = function () { dpPost(off.dataset.dpDeactivate).then(dpDone).catch(dpFail); };
            window.Swal ? Swal.fire({ icon: 'warning', title: 'Deactivate rate?', text: off.dataset.role + ' will have no rate from today: duties notified from today are priced at 0 until a new rate is added. Earlier duties keep this rate.',
                showCancelButton: true, confirmButtonText: 'Deactivate', confirmButtonColor: '#c62828' }).then(function (r) { if (r.isConfirmed) go(); })
                : (confirm('Deactivate this rate?') && go());
        }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var save = document.getElementById('dpRateSave');
        save.disabled = true;
        dpPost(@json(route('admin.coe.duty-pay.rates.store')), {
            duty_role: role.value, rate: document.getElementById('dpRate').value,
            pay_basis: basis.value, effective_from: document.getElementById('dpFrom').value, remarks: document.getElementById('dpRemarks').value
        }).then(function (body) { modal.hide(); dpDone(body); }).catch(dpFail).finally(function () { save.disabled = false; });
    });

    // Payment rules save as they change.
    // Delegated: the rules card is inside #dpPage, which filters replace.
    document.addEventListener('change', function (e) {
        var rules = e.target.closest('#dpRules');
        if (!rules) { return; }
        var data = {};
        rules.querySelectorAll('input[type=checkbox]').forEach(function (c) { data[c.name] = c.checked ? 1 : 0; });
        data.session_hours = rules.querySelector('[name=session_hours]').value;
        dpPost(@json(route('admin.coe.duty-pay.rules.save')), data).then(function (body) {
            window.Swal ? Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: body.message, timer: 1500, showConfirmButton: false }) : null;
        }).catch(dpFail);
    });
})();
</script>
@endpush
