@extends('admin.coe.reports.layout')

{{-- Figma sample data (design only). --}}
@php
    $rows = [
        // [#, subject, total, details, date / time, mode, remarks] — '' # = a total row
        [1, 'Public Administration', '90', ['Mid-term: 30 marks', 'Final: 60 marks'], ['Mid-term: 18 Aug 2026, 10:00–11:00', 'Final: 07 Sep 2026, 10:00–13:00'], ['Mid-term: Online MCQ', 'Final: Offline descriptive'], 'Counted in Total (A)'],
        [2, 'Basic Economics', '90', ['Mid-term: 30 marks', 'Final: 60 marks'], ['Mid-term: 19 Aug 2026, 10:00–11:00', 'Final: 08 Sep 2026, 10:00–13:00'], ['Mid-term: Online MCQ', 'Final: Offline descriptive'], 'Counted in Total (A)'],
        [3, 'Law', '90', ['Mid-term: 30 marks', 'Final: 60 marks'], ['Mid-term: 20 Aug 2026, 10:00–11:00', 'Final: 09 Sep 2026, 10:00–13:00'], ['Mid-term: Online MCQ', 'Final: Offline descriptive'], 'Counted in Total (A)'],
        [4, 'Political Concepts & Constitution of India', '60', ['Mid-term: 20 marks', 'Final: 40 marks'], ['Mid-term: 21 Aug 2026, 10:00–10:45', 'Final: 10 Sep 2026, 10:00–12:00'], ['Mid-term: Online MCQ', 'Final: Offline descriptive'], 'Counted in Total (A)'],
        [5, 'Indian History & Culture', '60', ['Mid-term: 20 marks', 'Final: 40 marks'], ['Mid-term: 22 Aug 2026, 10:00–10:45', 'Final: 11 Sep 2026, 10:00–12:00'], ['Mid-term: Online MCQ', 'Final: Offline descriptive'], 'Counted in Total (A)'],
        [6, 'Management & Behavioural Science', '60', ['Concurrent (case studies, group work): 20 marks', 'Final: 40 marks'], ['Concurrent: through the course', 'Final: 12 Sep 2026, 10:00–12:00'], ['Concurrent: Assignment', 'Final: Offline descriptive'], 'Counted in Total (A)'],
        ['', 'Total (A)', null, ['450 marks'], [], [], ''],
        [7, "Director's Assessment", '172.50', ["ICT 15 · Journaling 30 · Physical Fitness & Sports 20 · Extra-curricular 20 · Peer Evaluation 10 · Discipline 40 · Director's Overall 37.50"], ['Continuous, throughout the course'], ['Faculty & Director assessment'], 'Counted as (B)'],
        ['', 'Grand Total (A + B)', null, ['622.50 marks'], [], [], 'Basis of Order of Merit'],
        [8, 'ICT', '50', ['Practical test: 50 marks'], ['05 Sep 2026, 14:00–15:30'], ['Computer-based practical'], 'Qualifying – not added to total'],
        [9, 'Hindi', '50', ['Final: 50 marks'], ['13 Sep 2026, 10:00–12:00'], ['Offline descriptive'], 'Qualifying – "NA" for exempted OTs'],
    ];
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 240], ['Examination', 'Final Examination · 2026', 220]],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [['Source: Subject Max Marks', ''], ['Approved by COE', 'green']]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => 'No. T-23020/2/2026-COE', 'date' => '01 Aug 2026',
                    'heading' => 'SUBJECT-WISE BREAK-UP OF MARKS',
                    'sub' => 'FC-101 Foundation Course · 2026 Batch · Final Examination 2026',
                ])
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th class="ctr" style="width: 40px">#</th>
                            <th style="width: 210px">Subject (Total Marks)</th>
                            <th style="width: 250px">Details of exam</th>
                            <th style="width: 175px">Date / Time</th>
                            <th style="width: 140px">Mode of exam</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as [$no, $subject, $total, $details, $dates, $modes, $remarks])
                            <tr @class(['rep-total' => $no === ''])>
                                <td class="ctr">{{ $no }}</td>
                                <td>
                                    <span class="strong">{{ $subject }}</span>
                                    @if ($total)<span class="sub">Total: {{ $total }} marks</span>@endif
                                </td>
                                <td>{!! collect($details)->map(fn ($l) => e($l))->implode('<br>') !!}</td>
                                <td>{!! collect($dates)->map(fn ($l) => e($l))->implode('<br>') !!}</td>
                                <td>{!! collect($modes)->map(fn ($l) => e($l))->implode('<br>') !!}</td>
                                <td>{{ $remarks }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="rep-note rep-note--amber">President of India Gold Medal basis: Total (A) 450 + 3 × Director's Assessment (3 × 172.50 = 517.50) = 967.50 marks</div>
                <div class="rep-note rep-note--amber">Passing marks: 40% in each subject, as per Service Passing Marks master. OTs below passing marks appear for re-examination.</div>
                @include('admin.coe.reports.partials.signatures', ['signs' => [['Kerry Anderson', 'Controller of Examinations', '01 Aug 2026']]])
            </div>
        </div>
    </section>
@endsection
