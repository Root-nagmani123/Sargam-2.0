@extends('omr::layout')
@section('title', 'All data · '.$exam->name)
@section('omr_content')
<div class="head">
    <div><h1>All data</h1><p class="muted">{{ $exam->name }} — every answer of every sheet against the main key.</p></div>
    <div class="actions">
        <a class="btn" href="{{ route('admin.coe.omr.exams.export.full', $exam) }}">Export all data CSV</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Back to results</a>
    </div>
</div>
<div class="legend">
    <span><span class="badge c-ok">A</span> correct</span>
    <span><span class="badge c-bad">B</span> wrong</span>
    <span><span class="badge c-multi">AC</span> more than one mark</span>
    <span><span class="badge c-blank">·</span> blank</span>
</div>
@php $mainKey = $exam->keyFor(null); @endphp
<div class="table-wrap" style="max-height:calc(100vh - 210px)">
    <table class="grid-table">
        <thead><tr>
            <th class="stick l">Candidate</th><th>Rank</th><th>Roll</th><th>Score</th>
            @for ($q = 1; $q <= $exam->total_questions; $q++)<th>{{ $q }}</th>@endfor
        </tr></thead>
        <tbody>
        <tr class="keyrow">
            <td class="stick l">Answer key</td><td></td><td></td><td></td>
            @foreach ($mainKey as $k)<td>{{ $k ?: '–' }}</td>@endforeach
        </tr>
        @foreach ($sheets as $s)
            @php $key = $exam->keyFor($s->series); @endphp
            <tr>
                <td class="stick l"><a href="{{ route('admin.coe.omr.sheets.show', $s) }}">{{ $s->candidate_name ?: $s->upload_name }}</a>
                    @if ($s->name_image)<br><img class="nameimg-sm" src="{{ route('admin.coe.omr.sheets.name-image', $s) }}?v={{ $s->updated_at?->timestamp }}" alt="" loading="lazy">@endif</td>
                <td>{{ $s->rank ?? '—' }}</td>
                <td class="mono">{{ $s->roll_number }}@if ($s->ot_code)<br><span class="small muted">{{ $s->ot_code }}</span>@endif</td>
                <td><strong>{{ number_format($s->score, 2) }}</strong></td>
                @for ($q = 1; $q <= $exam->total_questions; $q++)
                    @php $a = $s->answer($q); $k = $key[$q] ?? ''; @endphp
                    @if ($a === '')<td class="c-blank">·</td>
                    @elseif (strlen($a) > 1)<td class="c-multi">{{ $a === 'MM' ? 'M' : $a }}</td>
                    @elseif ($k === '')<td>{{ $a }}</td>
                    @else<td class="{{ $a === $k ? 'c-ok' : 'c-bad' }}">{{ $a }}</td>@endif
                @endfor
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
