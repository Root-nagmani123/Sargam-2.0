@extends('admin.coe.reports.layout')

{{-- Live (Figma 4331:43941): CoeReportController::live(), CoeReportData::breakup(). --}}
@php $query = ['course' => $filters['course'], 'drive' => $drive?->id]; @endphp

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [
            ['Course', $filters['course'], 240, 'course', $filters['courses']],
            ['Examination', $drive?->id, 220, 'drive', $filters['drives']],
        ],
        'downloads' => $drive ? [
            'pdf' => route('admin.coe.reports.export', ['subject-breakup', 'pdf'] + $query),
            'excel' => route('admin.coe.reports.export', ['subject-breakup', 'excel'] + $query),
        ] : [],
    ])

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => []])
        <div class="rep-stage">
            <div class="rep-sheet rep-sheet--table rep-print">
                @include('admin.coe.reports.partials.breakup_table')
            </div>
        </div>
    </section>
@endsection
