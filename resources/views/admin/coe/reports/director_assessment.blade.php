@extends('admin.coe.reports.layout')

{{-- Live report (DirectorAssessmentReport), Figma 3916:33874. The PDF is director_assessment_pdf: keep the two in step. --}}
@php
    use App\Services\COE\DirectorAssessmentReport as Report;
    $query = array_filter(['course' => $coursePk, 'drive' => $driveId, 'service' => $service]);
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('css/coe-reports-live.css') }}?v={{ @filemtime(public_path('css/coe-reports-live.css')) ?: time() }}">
@endpush

@section('report')
    <form class="rep-card rep-toolbar" method="GET" action="{{ route('admin.coe.reports.director-assessment') }}" id="repFilters">
        <span class="rep-toolbar-label">Filter</span>
        <label class="rep-filter" style="width: 230px">
            <span>Course</span>
            <select class="form-select" name="course" aria-label="Course" autocomplete="off">
                @foreach ($courses as $pk => $name)
                    <option value="{{ $pk }}" @selected($pk === $coursePk)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="rep-filter" style="width: 210px">
            <span>Examination</span>
            <select class="form-select" name="drive" aria-label="Examination" autocomplete="off">
                @foreach ($drives as $id => $name)
                    <option value="{{ $id }}" @selected($id === $driveId)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="rep-filter" style="width: 110px">
            <span>Service</span>
            <select class="form-select" name="service" aria-label="Service" autocomplete="off">
                <option value="">All</option>
                @foreach ($services as $name)
                    <option value="{{ $name }}" @selected($name === $service)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        @if ($report)
            <div class="rep-actions">
                <a class="rep-btn" href="{{ route('admin.coe.reports.director-assessment.export', ['format' => 'pdf'] + $query) }}"><i class="bi bi-download" aria-hidden="true"></i>PDF</a>
                <a class="rep-btn" href="{{ route('admin.coe.reports.director-assessment.export', ['format' => 'excel'] + $query) }}"><i class="bi bi-table" aria-hidden="true"></i>Excel</a>
                <button type="button" class="rep-btn rep-btn--primary" data-rep-print><i class="bi bi-printer" aria-hidden="true"></i>Print</button>
            </div>
        @endif
    </form>

    @if (! $report)
        <section class="rep-card text-center text-muted py-5">No Director Assessment drive has been approved by a Course Coordinator yet.</section>
    @else
        <section class="rep-card">
            @include('admin.coe.reports.partials.preview_head', ['chips' => array_filter([
                ['Source: Result Compilation – Director Assessment', ''],
                [count($report['rows']).' '.(count($report['rows']) === 1 ? 'OT' : 'OTs').' evaluated', 'green'],
                $report['pending'] ? [$report['pending'].' pending, not listed', 'amber'] : null,
            ])])
            @include('admin.coe.reports.partials.live_unsigned', ['signatures' => $report['signatures']])
            <div class="rep-stage">
                <div class="rep-sheet rep-print rep-live">
                    @include('admin.coe.reports.partials.letterhead', [
                        'ref' => null, 'date' => $report['date'],
                        'heading' => "DIRECTOR'S ASSESSMENT MARKS", 'sub' => $report['sub'],
                    ])
                    <table class="rep-table">
                        <thead>
                            <tr>
                                <th class="ctr">#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
                                @foreach ($report['columns'] as $c)
                                    <th class="num">{{ $c['name'] }} {{ Report::max($c['max']) }}@if ($c['topic'] !== '')<span class="sub">{{ $c['topic'] }}</span>@endif</th>
                                @endforeach
                                <th class="num">Total {{ Report::max($report['max']) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['rows'] as $r)
                                <tr>
                                    <td class="ctr">{{ $loop->iteration }}</td><td class="text-nowrap">{{ $r['roll'] }}</td><td>{{ $r['ot_code'] ?: '—' }}</td><td class="rep-name">{{ $r['name'] }}</td><td>{{ $r['service'] ?: '—' }}</td>
                                    @foreach ($report['columns'] as $key => $c)
                                        <td class="num">{{ Report::cell($r['marks'][$key] ?? null) }}</td>
                                    @endforeach
                                    <td class="num strong">{{ Report::cell($r['total']) }}</td>
                                </tr>
                            @empty
                                <tr><td class="ctr" colspan="{{ count($report['columns']) + 6 }}">No OT has every mark of this examination approved yet.</td></tr>
                            @endforelse
                            @if ($report['rows'])
                                <tr class="rep-total">
                                    <td></td><td></td><td></td><td>{{ $report['average_label'] }}</td><td></td>
                                    @foreach ($report['average']['marks'] as $m)
                                        <td class="num">{{ Report::cell($m) }}</td>
                                    @endforeach
                                    <td class="num">{{ Report::cell($report['average']['total']) }}</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                    @if ($report['note'])
                        <div class="rep-note">{{ $report['note'] }}</div>
                    @endif
                    @include('admin.coe.reports.partials.live_signatures', ['signatures' => $report['signatures']])
                </div>
            </div>
        </section>
    @endif
@endsection

@push('scripts')
@include('admin.coe.reports.partials.live_filter_script')
@endpush
