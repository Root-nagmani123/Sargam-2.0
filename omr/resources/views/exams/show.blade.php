@extends('omr::layout')
@section('title', $exam->name)
@section('omr_content')
<div class="head">
    <div>
        <h1>{{ $exam->name }}</h1>
        @if ($exam->subject_name || $exam->component_name || $exam->examination_drive_id)
            <p class="muted" style="margin:2px 0 0">@if ($exam->examination_drive_id)Drive {{ $exam->examination_drive_id }} · @endif{{ collect([$exam->subject_name, $exam->component_name, $exam->topic() !== '' ? 'Topic: '.$exam->topic() : null, $exam->exam_type])->filter()->implode(' · ') }}
                @if ($exam->max_marks) · max {{ $exam->max_marks + 0 }} @endif @if (config('omr.show_marks_and_result') && $exam->passingLabel()) · pass {{ $exam->passingLabel() }} @endif</p>
        @endif
        <p class="muted">@if ($exam->course){{ $exam->course }} · @endif{{ $exam->exam_date?->format('d M Y') ?? 'No date' }} · {{ $exam->total_questions }} questions · +{{ $exam->marks_correct + 0 }} / −{{ $exam->marks_wrong + 0 }}
            · @php $keyInfo = collect($exam->answer_key ?? [])->map(fn ($k, $s) => ($s === 'default' ? 'main key' : 'series '.$s).' ('.count(array_filter($k, fn ($a) => $a !== '')).')'); @endphp
            {{ $keyInfo->isNotEmpty() ? 'Keys: '.$keyInfo->implode(', ') : 'no answer key yet' }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('admin.coe.omr.exams.upload', $exam) }}">Upload scans</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.grid', $exam) }}">All data</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.export.summary', $exam) }}">Export results CSV</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.export.full', $exam) }}">Export all data CSV</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.edit', $exam) }}">Key &amp; marking</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.designer', $exam) }}">OMR sheet</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.candidates', $exam) }}">Candidate list ({{ $roster->count() }})</a>
    </div>
</div>

@php $missingKeys = collect($sheets)->pluck('series')->filter()->unique()->reject(fn ($s) => ! empty($exam->answer_key[$s] ?? null) || ! empty($exam->answer_key['default'] ?? null)); @endphp
@if ($missingKeys->isNotEmpty())
    <div class="flash err">No answer key for series {{ $missingKeys->implode(', ') }} — those sheets score 0. Add the key under OMR sheet → Answer key.</div>
@endif
@unless ($exam->answer_key)
    <div class="flash err">This exam has no answer key yet, so every score is 0. Upload the key sheet under <a href="{{ route('admin.coe.omr.exams.edit', $exam) }}">Key &amp; marking</a>.</div>
@endunless

<div class="stats">
    <div class="stat"><b>{{ $counts->sum() }}</b><span>Sheets</span></div>
    <div class="stat"><b>{{ ($counts['processed'] ?? 0) + ($counts['verified'] ?? 0) }}</b><span>Read or verified</span></div>
    <div class="stat {{ ($counts['review'] ?? 0) ? 'alert' : '' }}"><b>{{ $counts['review'] ?? 0 }}</b><span>Need review</span></div>
    <div class="stat"><b>{{ ($counts['pending'] ?? 0) + ($counts['processing'] ?? 0) }}</b><span>Waiting</span></div>
    <div class="stat {{ ($counts['failed'] ?? 0) ? 'alert' : '' }}"><b>{{ $counts['failed'] ?? 0 }}</b><span>Failed</span></div>
</div>

<div class="filters">
    @php $st = request('status'); @endphp
    <a class="chip {{ ! $st && ! request('series') ? 'on' : '' }}" href="{{ route('admin.coe.omr.exams.show', [$exam, 'sort' => $sort]) }}">All</a>
    @foreach ($seriesCounts as $ser => $c)
        <a class="chip {{ request('series') === $ser ? 'on' : '' }}" href="{{ route('admin.coe.omr.exams.show', [$exam, 'series' => $ser, 'sort' => $sort]) }}">Series {{ $ser }} ({{ $c }})</a>
    @endforeach
    @foreach (\Omr\Models\Sheet::STATUS_LABELS as $key => $label)
        @if ($counts[$key] ?? 0)
            <a class="chip {{ $st === $key ? 'on' : '' }}" href="{{ route('admin.coe.omr.exams.show', [$exam, 'status' => $key, 'sort' => $sort]) }}">{{ $label }} ({{ $counts[$key] }})</a>
        @endif
    @endforeach
    @if ($counts['failed'] ?? 0)
        <form method="post" action="{{ route('admin.coe.omr.exams.reprocess-failed', $exam) }}" style="margin:0">@csrf<button class="btn ghost sm" type="submit">Retry failed</button></form>
    @endif
    @if ($counts->sum() > 0)
        <form method="post" action="{{ route('admin.coe.omr.exams.reprocess-all', $exam) }}" style="margin:0" onsubmit="return confirm('Read every sheet again? Verified sheets keep their checked answers; they only get the name picture.')">@csrf
            <button class="btn ghost sm" type="submit">Read all again</button></form>
    @endif
    @if ($counts->sum() > 1)
        <form method="post" action="{{ route('admin.coe.omr.exams.dedupe', $exam) }}" style="margin:0" onsubmit="return confirm('Remove repeated uploads of the same scan? The most complete copy of each is kept.')">@csrf
            <button class="btn ghost sm" type="submit">Remove repeated uploads{{ $dupFiles ? ' ('.$dupFiles.')' : '' }}</button></form>
    @endif
    <form method="get">
        <input type="hidden" name="status" value="{{ $st }}">
        <input type="hidden" name="series" value="{{ request('series') }}">
        <select name="sort" onchange="this.form.submit()" style="width:auto">
            @foreach (['rank' => 'Sort by rank', 'name' => 'Sort by name', 'roll' => 'Sort by roll number', 'uploaded' => 'Sort by upload order'] as $k => $l)
                <option value="{{ $k }}" @selected($sort === $k)>{{ $l }}</option>
            @endforeach
        </select>
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Name, roll, OT code or file" style="width:240px">
        <button class="btn ghost sm" type="submit">Search</button>
    </form>
</div>

<div class="table-wrap">
    <table>
        {{-- Marks /max and Pass / Fail: hidden for now (config omr.show_marks_and_result). --}}
        @php $showResult = (bool) config('omr.show_marks_and_result'); @endphp
        <thead><tr>
            <th>Rank</th><th>Candidate</th><th>Roll number</th>@if ($hasOt)<th>OT code</th>@endif<th>Series</th><th>Status</th>
            <th class="num">Correct</th><th class="num">Wrong</th><th class="num">Multiple</th><th class="num">Blank</th>
            <th class="num">Score</th><th class="num">%</th>@if ($showResult) @if ($exam->max_marks)<th class="num">Marks /{{ $exam->max_marks + 0 }}</th>@endif @if ($exam->passing_marks !== null)<th>Result</th>@endif @endif<th></th>
        </tr></thead>
        <tbody>
        @forelse ($sheets as $s)
            <tr>
                <td>@isset($s->rank)<span class="rank {{ $s->rank <= 3 ? 'top' : '' }}">{{ $s->rank }}</span>@else — @endisset</td>
                <td class="cand"><a href="{{ route('admin.coe.omr.sheets.show', $s) }}"><strong>{{ $s->candidate_name ?: 'Name not typed yet' }}</strong></a>
                    @if ($s->name_image)<a href="{{ route('admin.coe.omr.sheets.show', $s) }}" class="nameimg" title="Name as written on the sheet"><img src="{{ route('admin.coe.omr.sheets.name-image', $s) }}?v={{ $s->updated_at?->timestamp }}" alt="Handwritten name of {{ $s->candidate_name ?: 'the candidate' }}" loading="lazy"></a>@endif
                    <div class="small muted">{{ $s->upload_name }}@if($s->page > 1) · page {{ $s->page }}@endif
                        @if ($s->name_source === 'list') · name from list @elseif ($s->name_source === 'sheet') · name from bubbles @elseif ($s->name_source === 'manual') · name typed @elseif ($s->name_source === 'file') · name from file @endif</div></td>
                <td class="mono">{{ $s->roll_number ?: '—' }}
                    @if ($s->rollHasProblem())<span class="dup" title="{{ implode('; ', $s->rollProblems()) }}">check</span>
                    @elseif (in_array($s->roll_number, $dupRolls, true))<span class="dup" title="Same roll number on another sheet">duplicate</span>
                    @elseif ($roster->isNotEmpty() && $s->roll_number && ! isset($roster[$s->roll_number]))<span class="dup" title="Not in the candidate list">not in list</span>@endif</td>
                @if ($hasOt)<td class="mono">{{ $s->ot_code ?: '—' }}@if ($s->otHasProblem())<span class="dup">check</span>@endif</td>@endif
                <td>{{ $s->series ?: '—' }}@if ($s->upload_series)<div class="small muted">batch</div>@endif</td>
                <td><span class="badge b-{{ $s->status }}" @if($s->error) title="{{ $s->error }}" @endif>{{ $s->statusLabel() }}</span>
                    @if ($s->status === 'review')
                        <div class="small muted">{{ collect([count($s->review ?? []) ? count($s->review).' answers' : null, $s->rollHasProblem() ? 'roll number' : null, $s->error && ! $s->rollHasProblem() ? 'see note' : null])->filter()->implode(' · ') ?: 'check sheet' }}</div>
                    @endif</td>
                <td class="num">{{ $s->correct }}</td>
                <td class="num">{{ $s->wrong }}</td>
                <td class="num">{{ $s->multiple }}</td>
                <td class="num">{{ $s->blank }}</td>
                <td class="num"><strong>{{ number_format($s->score, 2) }}</strong></td>
                <td class="num">{{ number_format($s->percentage, 2) }}</td>
                @if ($showResult)
                @if ($exam->max_marks)<td class="num"><strong>{{ number_format($exam->scaledMarks($s), 2) }}</strong></td>@endif
                @if ($exam->passing_marks !== null)<td>@if ($r = $exam->resultFor($s))<span class="badge {{ $r === 'Pass' ? 'b-verified' : 'b-failed' }}">{{ $r }}</span>@else — @endif</td>@endif
                @endif
                <td style="text-align:right"><a class="btn ghost sm" href="{{ route('admin.coe.omr.sheets.show', $s) }}">{{ $s->status === 'review' ? 'Review' : 'Open' }}</a></td>
            </tr>
        @empty
            <tr><td colspan="15" class="muted">No sheets here yet. <a href="{{ route('admin.coe.omr.exams.upload', $exam) }}">Upload scans</a>.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
