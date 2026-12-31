{{-- Director's Assessment Marks as a PDF (mPDF, A4 landscape): the sheet of director_assessment, laid out with tables. --}}
@php use App\Services\COE\DirectorAssessmentReport as Report; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
@include('admin.coe.reports.partials.pdf_style')
</head>
<body>
@include('admin.coe.reports.partials.pdf_letterhead', ['heading' => "DIRECTOR'S ASSESSMENT MARKS"])
<table class="marks">
    <thead><tr>
        <th class="ctr">#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
        @foreach ($report['columns'] as $c)
            <th class="num">{{ $c['name'] }} {{ Report::max($c['max']) }}@if ($c['topic'] !== '')<br><span class="topic">{{ $c['topic'] }}</span>@endif</th>
        @endforeach
        <th class="num">Total {{ Report::max($report['max']) }}</th>
    </tr></thead>
    <tbody>
        @forelse ($report['rows'] as $r)
            <tr>
                <td class="ctr">{{ $loop->iteration }}</td><td style="white-space: nowrap">{{ $r['roll'] }}</td><td>{{ $r['ot_code'] ?: '—' }}</td><td>{{ $r['name'] }}</td><td>{{ $r['service'] ?: '—' }}</td>
                @foreach ($report['columns'] as $key => $c)
                    <td class="num">{{ Report::cell($r['marks'][$key] ?? null) }}</td>
                @endforeach
                <td class="num"><b>{{ Report::cell($r['total']) }}</b></td>
            </tr>
        @empty
            <tr><td class="ctr" colspan="{{ count($report['columns']) + 6 }}">No OT has every mark of this examination approved yet.</td></tr>
        @endforelse
        @if ($report['rows'])
            <tr class="total">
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
    <div class="note">{{ $report['note'] }}</div>
@endif
@include('admin.coe.reports.partials.pdf_signatures')
</body>
</html>
