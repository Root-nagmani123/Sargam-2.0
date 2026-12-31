@extends('admin.coe.reports.layout')

{{-- Live (Figma 4331:44249): CoeReportController::live(), CoeReportData::tabulation(). --}}
@php
    $query = ['course' => $filters['course'], 'drive' => $drive?->id, 'service' => $service];
    $chips = [
        ['Source: Result Compilation · Merit & Ranking', ''],
        ['Results locked '.$locked.'/'.$total, $total > 0 && $locked === $total ? 'green' : 'amber'],
    ];
@endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [
            ['Course', $filters['course'], 230, 'course', $filters['courses']],
            ['Examination', $drive?->id, 210, 'drive', $filters['drives']],
            ['Service', $service, 110, 'service', ['' => 'All'] + array_combine($services, $services)],
        ],
        'downloads' => $drive ? [
            'pdf' => route('admin.coe.reports.export', ['final-tabulation', 'pdf'] + $query),
            'excel' => route('admin.coe.reports.export', ['final-tabulation', 'excel'] + $query),
        ] : [],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => $chips])
        <div class="rep-stage">
            <div class="rep-sheet rep-sheet--table rep-print">
                @include('admin.coe.reports.partials.tabulation_table')
            </div>
        </div>
    </section>
@endsection
