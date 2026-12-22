@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only). KPIs, the role-wise summary, pay and status are worked out
     from the duty rows: pay = completed sessions × the role's rate. --}}
@php
    $roles = [ // role => [css modifier, rate per session, effective from]
        'Chief Invigilator' => ['chief', 300, '01 Apr 2026'],
        'Invigilator' => ['inv', 200, '01 Apr 2026'],
        'Assistant Invigilator' => ['asst', 150, '01 Apr 2026'],
        'MTS' => ['mts', 100, '01 Apr 2026'],
    ];
    $fc = 'FC-101 Foundation Course';
    $duties = [ // [name, designation, role, course, examination, duty dates, notified on, notified, completed]
        ['Dr. Kavita Sharma', 'Professor, Public Administration', 'Chief Invigilator', $fc, 'Final Examination 2026', '07–12 Sep 2026', '01 Sep 2026', 6, 6],
        ['Mr. Anil Verma', 'Deputy Director', 'Chief Invigilator', 'Phase-I 2025', 'Mid-term Examination', '15–17 Sep 2026', '08 Sep 2026', 3, 3],
        ['Ms. Neha Gupta', 'Assistant Director, Law', 'Invigilator', $fc, 'Final Examination 2026', '07, 09, 11, 12 Sep 2026', '01 Sep 2026', 4, 3],
        ['Dr. Ramesh Iyer', 'Professor, Economics', 'Invigilator', $fc, 'Final Examination 2026', '08, 10 Sep 2026', '01 Sep 2026', 2, 2],
        ['Mr. Suresh Kumar', 'Hindi Faculty', 'Invigilator', $fc, 'Re-examination', '22 Sep 2026', '18 Sep 2026', 1, 1],
        ['Mr. Deepak Rawat', 'Section Officer, COE', 'Assistant Invigilator', $fc, 'Final Examination 2026', '07–12 Sep 2026', '01 Sep 2026', 6, 6],
        ['Ms. Pooja Negi', 'Upper Division Clerk', 'Assistant Invigilator', 'Phase-I 2025', 'Mid-term Examination', '15–17 Sep 2026', '08 Sep 2026', 3, 3],
        ['Ms. Anjali Rana', 'Lower Division Clerk', 'Assistant Invigilator', $fc, 'Re-examination', '22 Sep 2026', '18 Sep 2026', 1, 0],
        ['Mr. Manoj Bisht', 'Multi-Tasking Staff', 'MTS', $fc, 'Final Examination 2026', '07–12 Sep 2026', '01 Sep 2026', 6, 6],
        ['Mr. Ravi Thapa', 'Multi-Tasking Staff', 'MTS', 'Phase-I 2025', 'Mid-term Examination', '15–17 Sep 2026', '08 Sep 2026', 3, 3],
    ];
    $pay = fn ($d) => $d[8] * $roles[$d[2]][1];
    $summary = [];
    foreach ($duties as $d) {
        $s = $summary[$d[2]] ?? [0, 0, 0, 0];
        $summary[$d[2]] = [$s[0] + 1, $s[1] + $d[7], $s[2] + $d[8], $s[3] + $pay($d)];
    }
    $total = [count($duties), array_sum(array_column($duties, 7)), array_sum(array_column($duties, 8)), array_sum(array_map($pay, $duties))];
    $rs = fn ($n) => number_format($n);
    $role = fn ($r) => '<span class="rep-role rep-role--'.$roles[$r][0].'">'.e($r).'</span>';
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Month', 'September 2026', 150], ['Course', 'All courses', 150], ['Examination', 'All', 110], ['Duty role', 'All roles', 125]],
    ])

    <div class="rep-kpis">
        @foreach ([
            ['Duty notifications sent', $total[0], 'persons · '.$total[1].' sessions'],
            ['Sessions completed', $total[2], 'of '.$total[1].' notified'],
            ['Not completed', $total[1] - $total[2], 'absent / replaced'],
            ['Total payable', 'Rs. '.$rs($total[3]), 'September 2026'],
        ] as [$label, $value, $sub])
            <div class="rep-kpi">
                <div class="rep-kpi-label">{{ $label }}</div>
                <div class="rep-kpi-value">{{ $value }}</div>
                <div class="rep-kpi-sub">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <section class="rep-card h-100 mb-0">
                <div class="rep-preview-head">
                    <h2>Duty pay settings applied</h2>
                    <a class="rep-tile-open text-decoration-none" href="{{ route('admin.coe.reports.show', 'duty-pay-settings') }}">Edit in settings&nbsp; →</a>
                </div>
                <table class="rep-table mb-2">
                    <thead><tr><th>Duty role</th><th class="num">Rate per session (Rs.)</th><th>Effective from</th></tr></thead>
                    <tbody>
                        @foreach ($roles as $name => [, $rate, $from])
                            <tr><td>{!! $role($name) !!}</td><td class="num">{{ $rate }}</td><td>{{ $from }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <small class="text-muted">Pay is calculated only for completed sessions. Rates come from COE › Reports › Duty Pay Settings.</small>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="rep-card h-100 mb-0">
                <div class="rep-preview-head"><h2>Role-wise summary · September 2026</h2></div>
                <table class="rep-table mb-0">
                    <thead><tr><th>Duty role</th><th class="num">Persons</th><th class="num">Notified</th><th class="num">Completed</th><th class="num">Amount (Rs.)</th></tr></thead>
                    <tbody>
                        @foreach ($roles as $name => $r)
                            @php [$persons, $notified, $completed, $amount] = $summary[$name] ?? [0, 0, 0, 0]; @endphp
                            <tr><td>{!! $role($name) !!}</td><td class="num">{{ $persons }}</td><td class="num">{{ $notified }}</td><td class="num">{{ $completed }}</td><td class="num strong">{{ $rs($amount) }}</td></tr>
                        @endforeach
                        <tr class="rep-total"><td>Total</td><td class="num">{{ $total[0] }}</td><td class="num">{{ $total[1] }}</td><td class="num">{{ $total[2] }}</td><td class="num">{{ $rs($total[3]) }}</td></tr>
                    </tbody>
                </table>
            </section>
        </div>
    </div>

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: Duty notifications · Attendance', ''], ['Month: September 2026', 'green']]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/9/2026-COE', 'date' => '01 Oct 2026',
                    'heading' => 'INVIGILATION DUTY REPORT – SEPTEMBER 2026',
                    'sub' => 'Chief Invigilator · Invigilator · Assistant Invigilator · MTS  |  All courses and examinations held during the month',
                ])
                <table class="rep-table">
                    <thead>
                        <tr><th class="ctr">#</th><th>Name &amp; Designation</th><th>Duty role</th><th>Course</th><th>Examination</th><th>Duty dates</th><th class="num">Notified</th><th class="num">Completed</th><th class="num">Rate (Rs.)</th><th class="num">Amount (Rs.)</th><th class="ctr">Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($duties as $d)
                            @php [$name, $designation, $dutyRole, $course, $exam, $dates, $notifiedOn, $notified, $completed] = $d; @endphp
                            <tr>
                                <td class="ctr">{{ $loop->iteration }}</td>
                                <td><span class="strong">{{ $name }}</span><span class="sub">{{ $designation }}</span></td>
                                <td>{!! $role($dutyRole) !!}</td>
                                <td>{{ $course }}</td>
                                <td>{{ $exam }}</td>
                                <td>{{ $dates }}<span class="sub">Notified on {{ $notifiedOn }}</span></td>
                                <td class="num">{{ $notified }}</td>
                                <td class="num strong">{{ $completed }}</td>
                                <td class="num">{{ $roles[$dutyRole][1] }}</td>
                                <td class="num strong">{{ $rs($pay($d)) }}</td>
                                <td class="ctr">
                                    @if ($completed === $notified)
                                        <span class="rep-chip rep-chip--green">Completed</span>
                                    @elseif ($completed === 0)
                                        <span class="rep-chip rep-chip--red">Absent</span>
                                    @else
                                        <span class="rep-chip rep-chip--amber">Partial</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        <tr class="rep-total">
                            <td></td><td colspan="5">Total</td><td class="num">{{ $total[1] }}</td><td class="num">{{ $total[2] }}</td><td></td><td class="num">{{ $rs($total[3]) }}</td><td></td>
                        </tr>
                    </tbody>
                </table>
                <div class="rep-words">Amount in words: Rupees Six Thousand One Hundred and Fifty only</div>
                <div class="rep-note">Duties are taken from the duty notifications issued to staff and the invigilation attendance marked for each session. Partial / absent sessions are not paid. Rate per session as per Duty Pay Settings (Chief Invigilator Rs. 300 · Invigilator Rs. 200 · Assistant Invigilator Rs. 150 · MTS Rs. 100).</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [
                    ['Kattey Peter', 'Prepared by – UDC', '01 Oct 2026'],
                    ['Jane Doe', 'Checked by – AAO', '01 Oct 2026'],
                    ['Kerry Anderson', 'Approved by – Controller of Examinations', '01 Oct 2026'],
                ]])
            </div>
        </div>
    </section>
@endsection
