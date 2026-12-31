{{-- Re-examination Tabulation as a PDF (mPDF, A4 landscape): the sheet of reexam_tabulation, laid out with tables. --}}
@php use App\Services\COE\DirectorAssessmentReport as Format; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
@include('admin.coe.reports.partials.pdf_style')
</head>
<body>
@include('admin.coe.reports.partials.pdf_letterhead', ['heading' => 'RE-EXAMINATION TABULATION'])
@php
    // Few subjects: share the spare width out. Many: let mPDF size the columns, in smaller type, so no word is cut.
    $many = count($report['columns']) > 3;
    $width = fn ($w) => $many ? '' : 'style="width: '.$w.'"';
@endphp
@if ($many)<style>table.marks th, table.marks td { font-size: 6pt; padding: 4px 3px; }</style>@endif
<table class="marks">
    <thead><tr>
        <th class="ctr">#</th><th>Roll No.</th><th>OT Code</th><th {!! $width('18%') !!}>Officer Trainee</th><th>Service</th>
        @foreach ($report['columns'] as $c)
            <th class="num">{{ $c['name'] }} {{ Format::max($c['max']) }}@foreach ($c['topics'] as $topic)<br><span class="topic">{{ $topic }}</span>@endforeach</th>
        @endforeach
        <th {!! $width('16%') !!}>Marks in main exam</th><th>Re-exam date</th><th class="num" {!! $width('11%') !!}>{{ $report['total_label'] }} {{ Format::max($report['max']) }}</th><th class="ctr">Result</th>
    </tr></thead>
    <tbody>
        @forelse ($report['rows'] as $r)
            <tr>
                <td class="ctr">{{ $loop->iteration }}</td><td style="white-space: nowrap">{{ $r['roll'] }}</td><td>{{ $r['ot_code'] ?: '—' }}</td><td>{{ $r['name'] }}</td><td>{{ $r['service'] ?: '—' }}</td>
                @foreach ($report['columns'] as $pk => $c)
                    @if (array_key_exists($pk, $r['cells']))
                        <td class="num" style="background-color: #fff8e0"><b>{{ Format::cell($r['cells'][$pk]) }}</b></td>
                    @else
                        <td></td>
                    @endif
                @endforeach
                <td>{{ $r['main'] }}</td><td style="white-space: nowrap">{{ $r['date'] }}</td><td class="num"><b>{{ Format::cell($r['total']) }}</b></td>
                <td class="ctr" style="color: {{ $r['result'] === 'PASS' ? '#128842' : '#d92d20' }}"><b>{{ $r['result'] }}</b></td>
            </tr>
        @empty
            <tr><td class="ctr" colspan="{{ count($report['columns']) + 9 }}">No OT has every mark of this re-examination approved yet.</td></tr>
        @endforelse
    </tbody>
</table>
<div style="margin-top: 8px">
    @foreach ($report['counts'] as $label => $n)
        @continue($label === 'Absent' && $n === 0)
        <b>{{ $label }}: {{ $n }}</b> &nbsp;&nbsp;&nbsp;
    @endforeach
</div>
<div class="note">{{ $report['note'] }}</div>
@include('admin.coe.reports.partials.pdf_signatures')
</body>
</html>
