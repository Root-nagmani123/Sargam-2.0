@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only): nothing is saved; Add / Edit / Deactivate and the switches say so. --}}
@php
    $rates = [ // [role, css modifier, applicable to, rate, effective from]
        ['Chief Invigilator', 'chief', 'Faculty – Deputy Director and above', 300, '01 Apr 2026'],
        ['Invigilator', 'inv', 'Faculty – all teaching staff', 200, '01 Apr 2026'],
        ['Assistant Invigilator', 'asst', 'Staff – SO, UDC, LDC', 150, '01 Apr 2026'],
        ['MTS', 'mts', 'Multi-Tasking Staff', 100, '01 Apr 2026'],
    ];
    $history = [ // [role, css modifier, old, new, effective, approved by]
        ['Chief Invigilator', 'chief', 250, 300, '01 Apr 2026', 'Kerry Anderson (COE)'],
        ['Invigilator', 'inv', 175, 200, '01 Apr 2026', 'Kerry Anderson (COE)'],
        ['Assistant Invigilator', 'asst', 125, 150, '01 Apr 2026', 'Kerry Anderson (COE)'],
    ];
    $rules = [ // [title, help, on]
        ['Pay only completed sessions', 'Sessions marked absent or replaced in attendance are not paid', true],
        ['Allow partial pay for half sessions', 'Pay 50% when duty is less than half of the session', false],
        ['Lock rates once a report is signed', 'Signed Invigilation Duty / Honorarium reports keep the rate used', true],
        ['Show rate on duty notification', 'Duty notification shows role and rate per session', true],
    ];
@endphp

@section('header_action')
    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-rep-soon>
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Add Duty Rate</span>
    </button>
@endsection

@section('report')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Duty rates">
            <a href="{{ route('admin.coe.reports.show', 'duty-pay-settings') }}" class="coe-tab is-active" aria-current="page">Active ({{ count($rates) }})</a>
            <a href="#" class="coe-tab" role="button" data-rep-soon>Archived ({{ count($history) }})</a>
        </nav>
        <a class="rep-tile-open text-decoration-none" href="{{ route('admin.coe.reports.show', 'invigilation-duty') }}">View Invigilation Duty Report&nbsp; →</a>
    </div>

    <section class="rep-card">
        <div class="rep-toolbar mb-3">
            <span class="rep-toolbar-label">Filter</span>
            @foreach ([['Duty role', 'All', 170], ['Status', 'Active', 140], ['Applicable to', 'All', 160]] as [$label, $value, $width])
                <label class="rep-filter" style="width: {{ $width }}px">
                    <span>{{ $label }}</span>
                    <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
                </label>
            @endforeach
        </div>
        <div class="table-responsive">
            <table class="rep-grid-table">
                <thead>
                    <tr><th>S. No.</th><th>Duty Role</th><th>Applicable To</th><th class="num">Rate / Session (Rs.)</th><th>Pay Basis</th><th>Effective From</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @foreach ($rates as [$role, $css, $to, $rate, $from])
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><span class="rep-role rep-role--{{ $css }}">{{ $role }}</span></td>
                            <td>{{ $to }}</td>
                            <td class="num"><b>{{ $rate }}</b></td>
                            <td>Per session<span class="d-block small text-muted">completed sessions only</span></td>
                            <td>{{ $from }}</td>
                            <td><span class="rep-chip rep-chip--green">Active</span></td>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-link p-0 me-3 text-decoration-none" style="color: var(--coe-brand)" data-rep-soon>Edit</button>
                                <button type="button" class="btn btn-link p-0 text-danger text-decoration-none" data-rep-soon>Deactivate</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-lg-6">
            <section class="rep-card h-100 mb-0">
                <div class="rep-preview-head"><h2>Payment rules</h2></div>
                @foreach ($rules as $i => [$rule, $help, $on])
                    <div class="rep-rule-row">
                        <label for="repRule{{ $i }}"><b>{{ $rule }}</b><small>{{ $help }}</small></label>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="repRule{{ $i }}" @checked($on) onclick="return false" data-rep-soon>
                        </div>
                    </div>
                @endforeach
                <div class="rep-rule-row">
                    <b>Session length</b>
                    <label class="rep-filter" style="width: 140px">
                        <span>Up to</span>
                        <select class="form-select" aria-label="Session length"><option>3 hours</option></select>
                    </label>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="rep-card h-100 mb-0">
                <div class="rep-preview-head"><h2>Rate revision history (Archived)</h2></div>
                <table class="rep-grid-table mb-2">
                    <thead><tr><th>Duty Role</th><th>Old → New (Rs.)</th><th>Effective</th><th>Approved By</th></tr></thead>
                    <tbody>
                        @foreach ($history as [$role, $css, $old, $new, $from, $by])
                            <tr><td><span class="rep-role rep-role--{{ $css }}">{{ $role }}</span></td><td>{{ $old }} → {{ $new }}</td><td>{{ $from }}</td><td>{{ $by }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <small class="text-muted">A revised rate applies to duties notified on or after its effective date; earlier duties keep the old rate.</small>
            </section>
        </div>
    </div>
@endsection
