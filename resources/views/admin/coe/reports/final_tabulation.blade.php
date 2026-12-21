@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only). --}}
@php
    $groups = [ // subject => [component columns]
        'Public Administration (90)' => ['Urban Assignment (30)', 'IGOT Assessment (30)', 'FSRP Group work (30)', 'Office Procedure (35) objective', 'PA 90 out of 125'],
        'Basic Economics for Administrators (90)' => ['Economics (66) objective', 'Economics (90) descriptive'],
        'Law (90 marks)' => ['Law (90)'],
        'Political Concept & Constitution of India (60)' => ['Ethics (60)', 'Essay on Viksit Bharat Talks (60)'],
        'Indian History and Culture (60)' => ['Total (60)', 'Video Making on HST (10)'],
        'Management and Behavioural' => ['F and PM (50)', 'IHC (60)', 'Management and Behavioural: Management (60)'],
        'ICT (50)' => ['ICT (50)'],
    ];
    $ots = [ // [roll no, OT code, name, service, marks or null = not yet]
        ['FC101-014', 'A01', 'Ishita Rao', 'IAS', [24, 22.2, 20.5, 18.31, 61.21, '43.00', 58.64, 61.07, 54, 53, 53.5, 9, 36.75, 45.75, 39, 38]],
        ['FC101-112', 'D01', 'Tara Singh', 'IPS', null],
        ['FC101-039', 'A04', 'Arjun Pillai', 'IAS', [24, 22.95, 18, 16.71, '58.80', '52.50', 71.59, 61.07, 56, 46, 51, 8, 40.75, 48.75, 49.5, 38]],
        ['FC101-006', 'B01', 'Rohan Das', 'IFS', null],
        ['FC101-009', 'C01', 'Sana Qureshi', 'IRS (IT)', null],
        ['FC101-063', 'F01', 'Priya Menon', 'IRS (C&IT)', null],
        ['FC101-044', 'A05', 'Kabir Malhotra', 'IAS', [24, 22.05, 19.5, 20.5, 61.96, '45.00', 61.36, 59.46, 56, 39, 47.5, 7.5, 39.75, 47.25, 39, 39]],
        ['FC101-021', 'E01', 'Meera Nair', 'IA&AS', null],
        ['FC101-052', 'B02', 'Nikhil Reddy', 'IFS', null],
        ['FC101-071', 'D02', 'Farhan Ali', 'IPS', null],
        ['FC101-017', 'A02', 'Aditya Sen', 'IPS', [24, 24.3, 19, 24.29, 65.94, '49.00', 66.82, 83.57, 54, 52, 53, 7.5, 40.5, '48.00', 42, 40]],
        ['FC101-005', 'A03', 'Vikram Joshi', 'IAS', [24, 22.35, 23.2, 17.31, 62.54, '42.00', 57.27, 51.43, 55, 41, 48, 9, 39.75, 48.75, 40.5, 32]],
    ];
    $columns = array_merge(...array_values($groups));
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 230], ['Examination', 'Final Examination · 2026', 210], ['Service', 'All', 110]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [
            ['Source: Result Compilation · Merit & Ranking', ''], ['Results locked 12/12', 'green'], ['Re-exam marks applied: 2', 'amber'],
        ]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print" style="padding: 12px">
                <table class="rep-grid-table">
                    <thead>
                        <tr>
                            <th colspan="5"></th>
                            @foreach ($groups as $subject => $cols)
                                <th colspan="{{ count($cols) }}" class="text-center">{{ $subject }}</th>
                            @endforeach
                        </tr>
                        <tr>
                            <th>#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
                            @foreach ($columns as $col)
                                <th>{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ots as [$roll, $code, $name, $service, $marks])
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="text-nowrap">{{ $roll }}</td>
                                <td>{{ $code }}</td>
                                <td class="text-nowrap">{{ $name }}</td>
                                <td>{{ $service }}</td>
                                @foreach ($columns as $i => $col)
                                    <td>{{ $marks[$i] ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
