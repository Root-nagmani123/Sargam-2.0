@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only); row totals and the course average are worked out here. --}}
@php
    $components = ['ICT /15', 'Journaling /30', 'Physical Fitness & Sports /20', 'Extra-curricular /20', 'Peer Evaluation /10', 'Discipline /40', "Director's Overall /37.50"];
    $ots = [ // [roll no, OT code, name, service, component marks]
        ['FC101-014', 'A01', 'Ishita Rao', 'IAS', [12.5, 27, 17, 18, 8.5, 37, 33.5]],
        ['FC101-017', 'A02', 'Aditya Sen', 'IPS', [10, 24, 18, 15, 7, 35, 29]],
        ['FC101-005', 'A03', 'Vikram Joshi', 'IAS', [9.5, 23, 19, 14, 6.5, 34, 27.5]],
        ['FC101-039', 'A04', 'Arjun Pillai', 'IAS', [13.5, 26, 16, 18, 9, 38, 34]],
        ['FC101-044', 'A05', 'Kabir Malhotra', 'IAS', [12, 25, 18, 17, 7.5, 37, 31]],
        ['FC101-006', 'B01', 'Rohan Das', 'IFS', [13, 26, 16, 17, 8, 36, 31.5]],
        ['FC101-052', 'B02', 'Nikhil Reddy', 'IFS', [10.5, 24, 17, 16, 8, 35, 29.5]],
        ['FC101-009', 'C01', 'Sana Qureshi', 'IRS (IT)', [11.5, 28, 15, 19, 9, 38, 32]],
        ['FC101-112', 'D01', 'Tara Singh', 'IPS', [12, 27.5, 20, 16, 8, 37, 33]],
        ['FC101-071', 'D02', 'Farhan Ali', 'IPS', [10, 25, 19, 15, 7, 36, 28]],
        ['FC101-021', 'E01', 'Meera Nair', 'IA&AS', [11, 29, 14, 20, 8.5, 36, 30.5]],
        ['FC101-063', 'F01', 'Priya Menon', 'IRS (C&IT)', [11, 28, 15, 18, 9, 39, 32.5]],
    ];
    $fmt = fn ($n) => number_format($n, 2);
    $average = fn ($i) => array_sum(array_map(fn ($ot) => $i === null ? array_sum($ot[4]) : $ot[4][$i], $ots)) / count($ots);
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 230], ['Examination', 'Final Examination · 2026', 210], ['Service', 'All', 110]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: Result Compilation – Director Assessment', ''], [count($ots).' OTs evaluated', 'green']]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/4/2026-COE', 'date' => '14 Sep 2026',
                    'heading' => "DIRECTOR'S ASSESSMENT MARKS",
                    'sub' => 'FC-101 Foundation Course (2026 Batch) · Final Examination 2026',
                ])
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th class="ctr">#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
                            @foreach ($components as $c)
                                <th class="num">{{ $c }}</th>
                            @endforeach
                            <th class="num">Total /172.50</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ots as [$roll, $code, $name, $service, $marks])
                            <tr>
                                <td class="ctr">{{ $loop->iteration }}</td><td class="text-nowrap">{{ $roll }}</td><td>{{ $code }}</td><td>{{ $name }}</td><td>{{ $service }}</td>
                                @foreach ($marks as $m)
                                    <td class="num">{{ $fmt($m) }}</td>
                                @endforeach
                                <td class="num strong">{{ $fmt(array_sum($marks)) }}</td>
                            </tr>
                        @endforeach
                        <tr class="rep-total">
                            <td colspan="5" class="text-end">Course average</td>
                            @foreach ($components as $i => $c)
                                <td class="num">{{ $fmt($average($i)) }}</td>
                            @endforeach
                            <td class="num">{{ $fmt($average(null)) }}</td>
                        </tr>
                    </tbody>
                </table>
                <div class="rep-note">Director's Assessment (B) is added to Total (A) /450 to arrive at Grand Total /622.50, and is weighted 3× for the President of India Gold Medal (3 × 172.50 = 517.50).</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [
                    ['Jane Doe', 'AAO (Training – Induction)', '14 Sep 2026'],
                    ['Rahul Mehra', 'Course Coordinator, FC-101', '14 Sep 2026'],
                    ['Kerry Anderson', 'Controller of Examinations', '14 Sep 2026'],
                ]])
            </div>
        </div>
    </section>
@endsection
