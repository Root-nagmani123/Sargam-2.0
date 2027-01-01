{{-- FC / Phase-I body: one row per subject → TOTAL → Director's Assessment → GRAND TOTAL, then the
     qualifying papers the drive holds (not totalled; NA when the OT has no mark; a paper not held has no row).
     In: $who (label => value), $qualifyingRows (paper => [label, max kept for reference]). --}}
@php
    $sum = $m['summary'];
    $max = fn ($v) => $v === null ? '' : (fmod((float) $v, 1.0) == 0.0 ? number_format((float) $v, 0) : number_format((float) $v, 2));
    $got = fn ($v) => $v === null ? 'NA' : number_format((float) $v, 2);
    $n = 0;
    // "*" beside the marks of what the OT did not qualify in (none on marksheets published before 2026-12-30).
    $failed = ($m['failed'] ?? []) + ['subjects' => [], 'director' => false, 'qualifying' => []];
    $star = fn (bool $on) => $on ? ' *' : '';
    $percent = rtrim(rtrim(number_format((float) ($m['pass_percent'] ?? 50), 2, '.', ''), '0'), '.');
@endphp
@include('admin.coe.marksheet.templates._header')

<table class="mt-who">
    @foreach ($who as $label => $value)
        <tr><th>{{ $label }}:</th><td>{{ $value }}</td></tr>
    @endforeach
</table>

<table class="ms-table mt-table">
    <thead>
        <tr>
            <th style="width: 9%;">Sl.No</th>
            <th class="text-start">Subject</th>
            <th style="width: 15%;">Maximum<br>Marks</th>
            <th style="width: 16%;">Marks<br>Obtained</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($sum['subjects'] as $s)
            <tr>
                <td class="ms-num">{{ ++$n }}.</td>
                <td>{{ $s['name'] }}</td>
                <td class="ms-num">{{ $max($s['max']) }}</td>
                <td class="ms-num{{ in_array($s['name'], $failed['subjects'], true) ? ' ms-fail' : '' }}">{{ $got($s['obtained']) }}{{ $star(in_array($s['name'], $failed['subjects'], true)) }}</td>
            </tr>
        @endforeach
        <tr class="mt-band">
            <td></td>
            <td class="text-end">TOTAL:</td>
            <td class="ms-num">{{ $max($sum['total']['max']) }}</td>
            <td class="ms-num">{{ $got($sum['total']['obtained']) }}</td>
        </tr>
        @if ($sum['director'])
            <tr>
                <td class="ms-num">{{ ++$n }}.</td>
                <td>Director's Assessment</td>
                <td class="ms-num">{{ $max($sum['director']['max']) }}</td>
                <td class="ms-num{{ $failed['director'] ? ' ms-fail' : '' }}">{{ $got($sum['director']['obtained']) }}{{ $star($failed['director']) }}</td>
            </tr>
            <tr class="mt-band">
                <td></td>
                <td class="text-end">GRAND TOTAL:</td>
                <td class="ms-num">{{ $max($sum['grand']['max']) }}</td>
                <td class="ms-num">{{ $got($sum['grand']['obtained']) }}</td>
            </tr>
        @endif
        @foreach ($qualifyingRows as $paper => [$label, $defaultMax])
            @php $q = $sum['qualifying'][$paper] ?? ['max' => null, 'obtained' => null]; @endphp
            {{-- Only a paper the drive holds (max set); one not held prints no row. --}}
            @continue($q['max'] === null)
            <tr>
                <td class="ms-num">{{ ++$n }}.</td>
                <td>{{ $label }}</td>
                <td class="ms-num">{{ $max($q['max']) }}</td>
                <td class="ms-num{{ in_array($paper, $failed['qualifying'], true) ? ' ms-fail' : '' }}">{{ $got($q['obtained']) }}{{ $star(in_array($paper, $failed['qualifying'], true)) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="mt-note">
    {{-- No note on a Director Assessment drive's own marksheet: it has no Pass / Fail (2027-01-01). --}}
    <div>@if ($m['result'] !== \App\Services\COE\ResultMarksService::NO_RESULT)Note: Pass marks {{ $percent }}% in each subject.@endif @if ($failed['subjects'] || $failed['director'] || $failed['qualifying'])<br>* Did not qualify @endif</div>
    <div class="ms-right">Result: <strong>{{ $m['result'] }}</strong></div>
</div>

@include('admin.coe.marksheet.templates._signatures')
