@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only). --}}
@php
    $subjects = ['Pub. Admin. /90', 'Basic Eco. /90', 'Law /90', 'PCCI /60', 'IHC /60', 'MBS /60'];
    $ots = [ // [roll no, OT code, name, service, [subject index => re-exam mark], main-exam mark, re-exam date, revised total, result]
        ['FC101-017', 'A02', 'Aditya Sen', 'IPS', [2 => '58.00'], 'Law: 28.00', '22 Sep 2026', '309.00', 'PASS'],
        ['FC101-005', 'A03', 'Vikram Joshi', 'IAS', [1 => '54.00'], 'Basic Eco.: 25.00', '22 Sep 2026', '297.00', 'PASS'],
    ];
    $passed = count(array_filter($ots, fn ($ot) => $ot[8] === 'PASS'));
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 230], ['Examination', 'Re-examination · Sep 2026', 230]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: Result Records & Marks Moderation', ''], ['Re-exam results locked', 'green']]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/5/2026-COE', 'date' => '24 Sep 2026',
                    'heading' => 'RE-EXAMINATION TABULATION',
                    'sub' => 'FC-101 Foundation Course (2026 Batch) · Re-examination held on 22 Sep 2026',
                ])
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th class="ctr">#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
                            @foreach ($subjects as $s)
                                <th class="num">{{ $s }}</th>
                            @endforeach
                            <th>Marks in main exam</th><th>Re-exam date</th><th class="num">Revised Total (A) /450</th><th class="ctr">Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ots as [$roll, $code, $name, $service, $reexam, $main, $date, $total, $result])
                            <tr>
                                <td class="ctr">{{ $loop->iteration }}</td><td class="text-nowrap">{{ $roll }}</td><td>{{ $code }}</td><td>{{ $name }}</td><td>{{ $service }}</td>
                                @foreach ($subjects as $i => $s)
                                    <td @class(['num', 'rep-hl-amber' => isset($reexam[$i])])>{{ $reexam[$i] ?? '' }}</td>
                                @endforeach
                                <td>{{ $main }}</td><td>{{ $date }}</td><td class="num strong">{{ $total }}</td>
                                <td class="ctr"><span class="rep-chip {{ $result === 'PASS' ? 'rep-chip--green' : 'rep-chip--red' }}">{{ $result }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="rep-pills">
                    <span class="rep-chip">Appeared: {{ count($ots) }}</span>
                    <span class="rep-chip rep-chip--green">Passed: {{ $passed }}</span>
                    <span class="rep-chip rep-chip--grey">Failed: {{ count($ots) - $passed }}</span>
                </div>
                <div class="rep-note">Only re-examination subjects are filled; all other subjects retain main-examination marks (see Final Marks Tabulation, marked *). Eligibility: marks below 40% passing marks as per Service Passing Marks master.</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [
                    ['Kattey Peter', 'Upper Division Clerk (UDC)', '24 Sep 2026'],
                    ['Jane Doe', 'Asst. Administrative Officer (AAO)', '24 Sep 2026'],
                    ['Kerry Anderson', 'Controller of Examinations', '24 Sep 2026'],
                ]])
            </div>
        </div>
    </section>
@endsection
