@extends('admin.coe.reports.layout')

{{-- Live report (ReexamTabulationReport), Figma 3916:34414. The PDF is reexam_tabulation_pdf: keep the two in step. --}}
@php
    use App\Services\COE\DirectorAssessmentReport as Format;
    $query = array_filter(['course' => $coursePk, 'drive' => $driveId]);
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('css/coe-reports-live.css') }}?v={{ @filemtime(public_path('css/coe-reports-live.css')) ?: time() }}">
@endpush

@section('report')
    <form class="rep-card rep-toolbar" method="GET" action="{{ route('admin.coe.reports.reexam-tabulation') }}" id="repFilters">
        <span class="rep-toolbar-label">Filter</span>
        <label class="rep-filter" style="width: 230px">
            <span>Course</span>
            <select class="form-select" name="course" aria-label="Course" autocomplete="off">
                @foreach ($courses as $pk => $name)
                    <option value="{{ $pk }}" @selected($pk === $coursePk)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="rep-filter" style="width: 230px">
            <span>Examination</span>
            <select class="form-select" name="drive" aria-label="Examination" autocomplete="off">
                @foreach ($drives as $id => $name)
                    <option value="{{ $id }}" @selected($id === $driveId)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        @if ($report)
            <div class="rep-actions">
                <a class="rep-btn" href="{{ route('admin.coe.reports.reexam-tabulation.export', ['format' => 'pdf'] + $query) }}"><i class="bi bi-download" aria-hidden="true"></i>PDF</a>
                <a class="rep-btn" href="{{ route('admin.coe.reports.reexam-tabulation.export', ['format' => 'excel'] + $query) }}"><i class="bi bi-table" aria-hidden="true"></i>Excel</a>
                <button type="button" class="rep-btn rep-btn--primary" data-rep-print><i class="bi bi-printer" aria-hidden="true"></i>Print</button>
            </div>
        @endif
    </form>

    @if (! $report)
        <section class="rep-card text-center text-muted py-5">No re-exam has been approved by a Course Coordinator yet.</section>
    @else
        <section class="rep-card">
            @include('admin.coe.reports.partials.preview_head', ['chips' => [
                ['Source: Result Records & Marks Moderation', ''],
                $report['pending'] ? [$report['pending'].' pending, not listed', 'amber'] : ['Re-exam results locked', 'green'],
            ]])
            @include('admin.coe.reports.partials.live_unsigned', ['signatures' => $report['signatures']])
            <div class="rep-stage">
                <div class="rep-sheet rep-print rep-live">
                    @include('admin.coe.reports.partials.letterhead', [
                        'ref' => null, 'date' => $report['date'], 'heading' => 'RE-EXAMINATION TABULATION', 'sub' => $report['sub'],
                    ])
                    <table class="rep-table">
                        <thead>
                            <tr>
                                <th class="ctr">#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
                                @foreach ($report['columns'] as $c)
                                    <th class="num">{{ $c['name'] }} {{ Format::max($c['max']) }}@foreach ($c['topics'] as $topic)<span class="sub">{{ $topic }}</span>@endforeach</th>
                                @endforeach
                                <th>Marks in main exam</th><th>Re-exam date</th><th class="num">{{ $report['total_label'] }} {{ Format::max($report['max']) }}</th><th class="ctr">Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['rows'] as $r)
                                <tr>
                                    <td class="ctr">{{ $loop->iteration }}</td><td class="text-nowrap">{{ $r['roll'] }}</td><td>{{ $r['ot_code'] ?: '—' }}</td><td class="rep-name">{{ $r['name'] }}</td><td>{{ $r['service'] ?: '—' }}</td>
                                    @foreach ($report['columns'] as $pk => $c)
                                        <td @class(['num', 'rep-hl-amber' => array_key_exists($pk, $r['cells'])])>{{ array_key_exists($pk, $r['cells']) ? Format::cell($r['cells'][$pk]) : '' }}</td>
                                    @endforeach
                                    <td>{{ $r['main'] }}</td><td>{{ $r['date'] }}</td><td class="num strong">{{ Format::cell($r['total']) }}</td>
                                    <td class="ctr"><span class="rep-chip {{ $r['result'] === 'PASS' ? 'rep-chip--green' : 'rep-chip--red' }}">{{ $r['result'] }}</span></td>
                                </tr>
                            @empty
                                <tr><td class="ctr" colspan="{{ count($report['columns']) + 9 }}">No OT has every mark of this re-examination approved yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="rep-pills">
                        @foreach ($report['counts'] as $label => $n)
                            @continue($label === 'Absent' && $n === 0)
                            <span class="rep-chip {{ ['Passed' => 'rep-chip--green', 'Failed' => 'rep-chip--grey', 'Absent' => 'rep-chip--amber'][$label] ?? '' }}">{{ $label }}: {{ $n }}</span>
                        @endforeach
                    </div>
                    <div class="rep-note">{{ $report['note'] }}</div>
                    @include('admin.coe.reports.partials.live_signatures', ['signatures' => $report['signatures']])
                </div>
            </div>
        </section>
    @endif
@endsection

@push('scripts')
@include('admin.coe.reports.partials.live_filter_script')
@endpush
