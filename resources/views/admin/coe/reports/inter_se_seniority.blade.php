@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only). Grand Total is summed here and ranks follow it (the
     Figma totals did not add up), equal totals ordered by the earlier date of birth. --}}
@php
    $columns = ['UPSC /2025', 'FC Written /150', "FC Director's Assess. /172.50", 'Phase-I Written /300', 'Phase-I DA /200', 'District Training /200', 'Phase-II DA /177.5'];
    $fcColumns = [1, 2]; // highlighted: from the locked FC-101 results
    $ots = [ // [name, roll no, cadre, marks per column, DOB (Y-m-d)]
        ['Arjun Pillai', 'FC101-039', 'Tamil Nadu', [1075, 118.5, 154.5, 231, 121, 168, 126], '1998-06-27'],
        ['Ishita Rao', 'FC101-014', 'Kerala', [1062, 120, 153.5, 228, 118.5, 162, 121], '1999-03-14'],
        ['Kabir Malhotra', 'FC101-044', 'Gujarat', [1041, 114.5, 147.5, 219, 114, 158, 117], '2000-01-09'],
        ['Vikram Joshi', 'FC101-005', 'Rajasthan', [1018, 99, 133.5, 214, 109, 151, 112], '1997-11-02'],
    ];
    usort($ots, fn ($a, $b) => [array_sum($b[3]), $a[4]] <=> [array_sum($a[3]), $b[4]]);
    $fmt = fn ($n) => number_format($n, 2, '.', '');
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Batch', '2026', 110], ['Service', 'IAS', 110], ['Status', 'Final', 110]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: FC + Phase-I + Phase-II results', ''], ['Service: IAS · '.count($ots).' OTs', 'green']]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/8/2026-COE', 'date' => '15 Jun 2028',
                    'heading' => 'INTER SE SENIORITY – IAS (2026 BATCH)',
                    'sub' => 'Based on UPSC CSE marks, Foundation Course (FC-101), Phase-I, District Training and Phase-II',
                ])
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th class="ctr">Sl. No.</th><th>Name</th><th>Cadre</th>
                            @foreach ($columns as $c)
                                <th class="num">{{ $c }}</th>
                            @endforeach
                            <th class="num">Grand Total /3225</th><th class="ctr">Rank</th><th>Remarks / DOB</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ots as [$name, $roll, $cadre, $marks, $dob])
                            <tr>
                                <td class="ctr">{{ $loop->iteration }}</td>
                                <td>{{ $name }}<span class="sub">{{ $roll }}</span></td>
                                <td>{{ $cadre }}</td>
                                @foreach ($marks as $i => $m)
                                    <td @class(['num', 'rep-hl' => in_array($i, $fcColumns, true)])>{{ $fmt($m) }}</td>
                                @endforeach
                                <td class="num strong">{{ $fmt(array_sum($marks)) }}</td>
                                <td class="ctr strong">{{ $loop->iteration }}</td>
                                <td>DOB: {{ \Carbon\Carbon::parse($dob)->format('d-m-Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="rep-note">Highlighted FC columns are pulled from the locked FC-101 results (Final Marks Tabulation &amp; Director's Assessment). Phase-I, District Training and Phase-II columns are pulled once those results are locked. DOB is shown to resolve equal totals.</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [
                    ['Jane Doe', 'Asst. Administrative Officer (AAO)', '15 Jun 2028'],
                    ['Kerry Anderson', 'Controller of Examinations', '15 Jun 2028'],
                ]])
            </div>
        </div>
    </section>
@endsection
