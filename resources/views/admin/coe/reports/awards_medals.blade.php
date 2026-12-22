@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only). The first row of each award is the winner. --}}
@php
    $awards = [ // [title, basis, rows [position, name, roll no, OT code, service, marks]]
        ["Director's Gold Medal", 'For securing the highest marks in the written examination – Total (A), out of 450', [
            ['Winner', 'Ishita Rao', 'FC101-014', 'A01', 'IAS', '360.00 / 450'],
        ]],
        ['Order of Merit – Top 5', 'Grand Total (A + B), out of 622.50', [
            ['1st', 'Ishita Rao', 'FC101-014', 'A01', 'IAS', '513.50 / 622.50'],
            ['2nd', 'Tara Singh', 'FC101-112', 'D01', 'IPS', '512.00 / 622.50'],
            ['3rd', 'Arjun Pillai', 'FC101-039', 'A04', 'IAS', '510.00 / 622.50'],
            ['4th', 'Rohan Das', 'FC101-006', 'B01', 'IFS', '500.50 / 622.50'],
            ['5th', 'Sana Qureshi', 'FC101-009', 'C01', 'IRS (IT)', '496.50 / 622.50'],
        ]],
        ["Director's Assessment – Top 5", "Director's Assessment (B), out of 172.50 (equal marks share the same position)", [
            ['1st', 'Arjun Pillai', 'FC101-039', 'A04', 'IAS', '154.50 / 172.50'],
            ['2nd', 'Ishita Rao', 'FC101-014', 'A01', 'IAS', '153.50 / 172.50'],
            ['2nd', 'Tara Singh', 'FC101-112', 'D01', 'IPS', '153.50 / 172.50'],
            ['4th', 'Sana Qureshi', 'FC101-009', 'C01', 'IRS (IT)', '152.50 / 172.50'],
            ['4th', 'Priya Menon', 'FC101-063', 'F01', 'IRS (C&IT)', '152.50 / 172.50'],
        ]],
        ['Prize for Management & Behavioural Science', 'Highest marks in Management & Behavioural Science, out of 60', [
            ['Winner', 'Tara Singh', 'FC101-112', 'D01', 'IPS', '53.00 / 60'],
        ]],
        ['Prize for ICT', 'Highest marks in ICT, out of 50', [
            ['Winner', 'Arjun Pillai', 'FC101-039', 'A04', 'IAS', '47.50 / 50'],
        ]],
    ];
    $gold = [ // [position, name, roll no, service, written (A), Director's (B), 3 × B, total]
        ['Winner', 'Ishita Rao', 'FC101-014', 'IAS', '360.00', '153.50', '460.50', '820.50'],
        ['2nd', 'Tara Singh', 'FC101-112', 'IPS', '358.50', '153.50', '460.50', '819.00'],
        ['2nd', 'Arjun Pillai', 'FC101-039', 'IAS', '355.50', '154.50', '463.50', '819.00'],
    ];
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 230], ['Examination', 'Final Examination · 2026', 210]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: Merit & Ranking', ''], [(count($awards) + 1).' awards computed', 'green']]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/1/2026-COE', 'date' => '26 Sep 2026',
                    'heading' => 'LIST OF PRIZE WINNERS',
                    'sub' => 'FC-101 Foundation Course (2026 Batch) · Valedictory function, 30 Sep 2026 · Venue: Academy Auditorium',
                ])
                @foreach ($awards as [$award, $basis, $rows])
                    <div class="rep-section">{{ $loop->iteration }}.&nbsp; {{ $award }}</div>
                    <div class="rep-section-sub">{{ $basis }}</div>
                    <table class="rep-table">
                        <thead><tr><th>Position</th><th>Officer Trainee</th><th>Roll No.</th><th>OT Code</th><th>Service</th><th class="num">Marks</th></tr></thead>
                        <tbody>
                            @foreach ($rows as [$position, $name, $roll, $code, $service, $marks])
                                <tr @class(['rep-winner' => $loop->first])>
                                    <td class="strong">{{ $position }}</td><td>{{ $name }}</td><td class="text-nowrap">{{ $roll }}</td><td>{{ $code }}</td><td>{{ $service }}</td>
                                    <td class="num strong">{{ $marks }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endforeach

                <div class="rep-section">{{ count($awards) + 1 }}.&nbsp; President of India Gold Medal</div>
                <div class="rep-section-sub">Total (A) + 3 × Director's Assessment (B), out of 967.50</div>
                <div class="rep-note rep-note--amber"><b>Formula:</b> Subject marks (A) out of 450 &nbsp;+&nbsp; 3 × Director's Assessment (B) out of 172.50 &nbsp;→&nbsp; 450 + (172.50 × 3 = 517.50) &nbsp;=&nbsp; 967.50</div>
                <table class="rep-table">
                    <thead>
                        <tr><th>Position</th><th>Officer Trainee</th><th>Roll No.</th><th>Service</th><th class="num">Written (A) /450</th><th class="num">Director's Assess. (B) /172.50</th><th class="num">3 × B /517.50</th><th class="num">Total (A + 3B) /967.50</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($gold as [$position, $name, $roll, $service, $a, $b, $b3, $total])
                            <tr @class(['rep-winner' => $loop->first])>
                                <td class="strong">{{ $position }}</td><td>{{ $name }}</td><td class="text-nowrap">{{ $roll }}</td><td>{{ $service }}</td>
                                <td class="num">{{ $a }}</td><td class="num">{{ $b }}</td><td class="num">{{ $b3 }}</td><td class="num strong">{{ $total }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="rep-note">Only the medal winner is announced; positions 2–3 are shown for record. Equal totals share the same position.</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [['Kerry Anderson', 'Controller of Examinations', '26 Sep 2026']]])
            </div>
        </div>
    </section>
@endsection
