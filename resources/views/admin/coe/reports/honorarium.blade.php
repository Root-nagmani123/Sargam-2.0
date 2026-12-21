@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only); amounts and totals are worked out from duties × rates. --}}
@php
    $rates = ['Invigilation' => 200, 'Evaluation (answer scripts)' => 15, 'Hindi evaluation' => 100];
    $people = [ // [name, designation, [duty => number], category]
        ['Dr. Kavita Sharma', 'Professor, Public Administration', ['Invigilation' => 4, 'Evaluation (answer scripts)' => 24], 'Faculty'],
        ['Mr. Anil Verma', 'Deputy Director', ['Invigilation' => 6], 'Faculty'],
        ['Dr. Ramesh Iyer', 'Professor, Economics', ['Invigilation' => 3, 'Evaluation (answer scripts)' => 24], 'Faculty'],
        ['Ms. Neha Gupta', 'Assistant Director, Law', ['Invigilation' => 5, 'Evaluation (answer scripts)' => 24], 'Faculty'],
        ['Mr. Suresh Kumar', 'Hindi Faculty', ['Invigilation' => 2, 'Hindi evaluation' => 4], 'Faculty'],
        ['Mr. Deepak Rawat', 'Section Officer, COE', ['Invigilation' => 8], 'Staff'],
        ['Ms. Pooja Negi', 'Upper Division Clerk', ['Invigilation' => 8], 'Staff'],
        ['Mr. Manoj Bisht', 'Multi-Tasking Staff', ['Invigilation' => 8], 'Staff'],
    ];
    $count = fn ($duty) => array_sum(array_map(fn ($p) => $p[2][$duty] ?? 0, $people));
    $amount = fn ($duties) => array_sum(array_map(fn ($duty, $n) => $n * $rates[$duty], array_keys($duties), $duties));
    $total = array_sum(array_map(fn ($p) => $amount($p[2]), $people));
    $rs = fn ($n) => number_format($n);
    $lines = fn ($items) => collect($items)->map(fn ($l) => e($l))->implode('<br>');
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 230], ['Examination', 'Mid-term & Final · 2026', 210], ['Duty type', 'All', 120]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [
            ['Source: Venue Allocation · Duty roster', ''], [count($people).' persons · Rs. '.$rs($total), 'green'],
        ]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/7/2026-COE', 'date' => '28 Sep 2026',
                    'heading' => 'HONORARIUM – EXAMINATION DUTIES',
                    'sub' => 'FC-101 Foundation Course (2026 Batch) · Mid-term & Final Examinations, Aug–Sep 2026',
                ])
                <div class="rep-pills">
                    <span class="rep-chip">Invigilation: {{ $count('Invigilation') }} sessions · Rs. {{ $rs($count('Invigilation') * $rates['Invigilation']) }}</span>
                    <span class="rep-chip">Evaluation: {{ $count('Evaluation (answer scripts)') }} scripts · Rs. {{ $rs($count('Evaluation (answer scripts)') * $rates['Evaluation (answer scripts)']) }}</span>
                    <span class="rep-chip">Hindi evaluation: {{ $count('Hindi evaluation') }} scripts · Rs. {{ $rs($count('Hindi evaluation') * $rates['Hindi evaluation']) }}</span>
                    <span class="rep-chip rep-chip--green">Total payable: Rs. {{ $rs($total) }}</span>
                </div>
                <table class="rep-table">
                    <thead>
                        <tr><th class="ctr">#</th><th>Name &amp; Designation</th><th>Details of duty</th><th class="num">No.</th><th class="num">Rate (Rs.)</th><th class="num">Amount (Rs.)</th><th class="num">Total (Rs.)</th><th>Category</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($people as [$name, $designation, $duties, $category])
                            <tr>
                                <td class="ctr">{{ $loop->iteration }}</td>
                                <td><span class="strong">{{ $name }}</span><span class="sub">{{ $designation }}</span></td>
                                <td>{!! $lines(array_keys($duties)) !!}</td>
                                <td class="num">{!! $lines($duties) !!}</td>
                                <td class="num">{!! $lines(array_map(fn ($d) => '@ '.$rates[$d], array_keys($duties))) !!}</td>
                                <td class="num">{!! $lines(array_map(fn ($d, $n) => $rs($n * $rates[$d]), array_keys($duties), $duties)) !!}</td>
                                <td class="num strong">{{ $rs($amount($duties)) }}</td>
                                <td>{{ $category }}</td>
                            </tr>
                        @endforeach
                        <tr class="rep-total">
                            <td></td><td>Grand Total</td><td></td><td></td><td></td><td></td><td class="num">{{ $rs($total) }}</td><td></td>
                        </tr>
                    </tbody>
                </table>
                <div class="rep-words">Amount in words: Rupees Ten Thousand Two Hundred and Eighty only</div>
                <div class="rep-note">Rates as per honorarium rate master: Invigilation Rs. 200 per session · Evaluation Rs. 15 per answer script · Hindi evaluation Rs. 100 per script. Duties are pulled from Venue Allocation / invigilator duty roster and evaluation assignments.</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [
                    ['Kattey Peter', 'Prepared by – UDC', '28 Sep 2026'],
                    ['Jane Doe', 'Checked by – AAO', '28 Sep 2026'],
                    ['Kerry Anderson', 'Approved by – Controller of Examinations', '28 Sep 2026'],
                ]])
            </div>
        </div>
    </section>
@endsection
