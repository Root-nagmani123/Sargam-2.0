@extends('omr::layout')
@section('title', ($sheet->candidate_name ?: 'Sheet').' · '.$exam->name)
@section('omr_content')
@php
    $review = $sheet->review ?? [];
    $notes = ['multiple' => 'More than one option marked', 'faint' => 'Faint mark — may be an answer',
              'extra-faint' => 'A second, lighter mark', 'extra-mark' => 'Clear mark plus a lighter one (darker taken)'];
@endphp
<div class="head">
    <div>
        <h1>{{ $sheet->candidate_name ?: 'Unnamed sheet' }}</h1>
        <p class="muted">{{ $exam->name }} · {{ $sheet->upload_name }}@if($sheet->page > 1) · page {{ $sheet->page }}@endif ·
            <span class="badge b-{{ $sheet->status }}">{{ $sheet->statusLabel() }}</span>
            @if ($sheet->reviewed_at) · verified {{ $sheet->reviewed_at->format('d M Y H:i') }}@endif</p>
    </div>
    <div class="actions">
        @if ($prev)<a class="btn ghost" href="{{ route('admin.coe.omr.sheets.show', $prev) }}">← Previous</a>@endif
        @if ($next)<a class="btn ghost" href="{{ route('admin.coe.omr.sheets.show', $next) }}">Next →</a>@endif
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Results</a>
    </div>
</div>

@if ($sheet->status === 'review' && $sheet->error)
    <div class="flash err">{{ $sheet->error }}</div>
@endif
@if ($sheet->status === 'failed')
    <div class="flash err"><strong>Could not read this sheet:</strong> {{ $sheet->error }}
        @if ($printed = $sheet->printedForOtherLayout())
            @php
                $fromLabel = isset($printed['exam']) ? 'the sheet design of “'.$printed['exam']->name.'”' : 'the standard LBSNAA sheet';
            @endphp
            <form method="post" action="{{ route('admin.coe.omr.exams.adopt-design', $sheet->exam) }}" style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap"
                  onsubmit="return confirm(@js('Use '.$fromLabel.' for this exam and read its failed sheets again?'.(isset($printed['exam']) ? ' The question count becomes that design\'s; sheets printed from this exam\'s current design still read.' : ' Sheets printed from this exam\'s own design will no longer read.')))">
                @csrf
                <input type="hidden" name="from" value="{{ isset($printed['exam']) ? $printed['exam']->getKey() : 'standard' }}">
                <button class="btn" type="submit">Use {{ $fromLabel }} for this exam</button>
                @if (isset($printed['exam']))
                    <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $printed['exam']) }}">Open “{{ $printed['exam']->name }}”</a>
                @endif
            </form>
        @endif
    </div>
@elseif (in_array($sheet->status, ['pending', 'processing']))
    <div class="flash err">This sheet is still waiting to be read. Keep <code>php artisan queue:work</code> running and refresh.</div>
@endif

@if (! in_array($sheet->status, ['pending', 'processing', 'failed']))
<div class="stats">
    <div class="stat"><b>{{ number_format($sheet->score, 2) }}</b><span>Score of {{ number_format($sheet->max_questions * $exam->marks_correct, 2) }}</span></div>
    <div class="stat"><b>{{ number_format($sheet->percentage, 2) }}%</b><span>Percentage</span></div>
    <div class="stat"><b>{{ $sheet->correct }} / {{ $sheet->wrong }}</b><span>Correct / wrong</span></div>
    <div class="stat"><b>{{ $sheet->multiple }} / {{ $sheet->blank }}</b><span>Multiple / blank</span></div>
</div>
@endif

<div class="review">
    <div class="scan" id="scan" title="Click to zoom">
        <img src="{{ route('admin.coe.omr.sheets.image', $sheet) }}" alt="Scan of {{ $sheet->upload_name }}">
    </div>

    <form method="post" action="{{ route('admin.coe.omr.sheets.update', $sheet) }}" class="panel">
        @csrf @method('PUT')
        @if ($sheet->name_image)
            <div class="field">
                <label>Name as written on the sheet</label>
                <img class="nameimg-lg" src="{{ route('admin.coe.omr.sheets.name-image', $sheet) }}?v={{ $sheet->updated_at?->timestamp }}" alt="Handwritten name box">
                @if ($sheet->name_read)<div class="hint">Read from the name bubbles: <strong>{{ $sheet->name_read }}</strong>@if (str_contains($sheet->name_read, '?')) — ? = more than one letter marked @endif</div>@endif
            </div>
        @endif
        <div class="row">
            <div class="field"><label for="candidate_name">Candidate name</label>
                <input id="candidate_name" type="text" name="candidate_name" value="{{ old('candidate_name', $sheet->candidate_name) }}" placeholder="{{ $roster->isNotEmpty() ? 'Filled from the candidate list by roll number' : 'Type the name as written above' }}">
                <div class="hint">
                    @if ($sheet->name_source === 'list') From the candidate list (roll number).
                    @elseif ($sheet->name_source === 'sheet') Read from the name bubbles on the sheet.
                    @elseif ($sheet->name_source === 'file') From the file name.
                    @elseif ($sheet->name_source === 'manual') Typed by an admin.
                    @else Type the name shown above, or add a <a href="{{ route('admin.coe.omr.exams.candidates', $exam) }}">candidate list</a> to fill names by roll number. @endif
                </div></div>
            <div class="field"><label for="roll_number">Roll number</label>
                <input id="roll_number" type="text" name="roll_number" value="{{ old('roll_number', $sheet->roll_number) }}" class="mono" list="roster-rolls" autocomplete="off" placeholder="e.g. FC101001" style="text-transform:uppercase">
                @if ($roster->isNotEmpty())
                    <datalist id="roster-rolls">@foreach ($roster as $c)<option value="{{ $c->roll_number }}">{{ $c->name }}</option>@endforeach</datalist>
                @endif
                @if ($sheet->rollHasProblem())
                    <div class="hint" style="color:var(--warn)">Read from the bubbles: {{ implode('; ', $sheet->rollProblems()) }}. Type the correct number from the scan.</div>
                @elseif ($roster->isNotEmpty() && $sheet->roll_number && ! $roster->firstWhere('roll_number', $sheet->roll_number))
                    <div class="hint" style="color:var(--warn)">This roll number is not in the candidate list.</div>
                @endif</div>
            @if ($sheet->ot_code !== null || $exam->hasCustomSheet())
            <div class="field"><label for="ot_code">OT code</label>
                <input id="ot_code" type="text" name="ot_code" value="{{ old('ot_code', $sheet->ot_code) }}" class="mono" placeholder="e.g. A01">
                @if ($sheet->otHasProblem())<div class="hint" style="color:var(--warn)">? = nothing marked, # = more than one marked. Type it from the scan.</div>@endif</div>
            @endif
            <div class="field"><label for="series">Booklet series @if ($sheet->upload_series)<span class="muted small">(uploaded as {{ $sheet->upload_series }})</span>@endif</label>
                <select id="series" name="series">
                    <option value="">None</option>
                    @foreach ($exam->seriesList() as $s)<option value="{{ $s }}" @selected($sheet->series === $s)>{{ $s }}</option>@endforeach
                </select></div>
        </div>

        @if ($review)
            <div class="flash err" style="margin-bottom:10px"><strong>{{ count($review) }} questions flagged:</strong>
                @foreach ($review as $q => $why)<a href="#q{{ $q }}">Q{{ $q }}</a> <span class="small">({{ $notes[$why] ?? $why }})</span>@if (! $loop->last), @endif @endforeach
            </div>
        @endif

        <div class="legend">
            <span>Small letter = key answer</span>
            <span><b style="color:var(--ok)">Green number</b> = correct</span>
            <span><b style="color:var(--bad)">Red number</b> = wrong</span>
            <span>– = blank · M = invalid (more than one mark)</span>
        </div>

        <div class="qcols">
            @for ($q = 1; $q <= $exam->total_questions; $q++)
                @php
                    $a = $sheet->answer($q);
                    $k = $key[$q] ?? '';
                    $sel = $a === '' ? '-' : (strlen($a) > 1 ? 'M' : $a);
                    $cls = isset($review[$q]) || isset($review[(string) $q]) ? 'flag' : '';
                    if ($k !== '' && strlen($a) === 1) { $cls .= $a === $k ? ' right' : ' wrong'; }
                    elseif ($k !== '' && strlen($a) > 1) { $cls .= ' wrong'; }
                @endphp
                <div class="q {{ $cls }}" id="q{{ $q }}" @if (strlen($a) > 1) title="Read as {{ $a }}" @endif>
                    <span class="n">{{ $q }}</span>
                    @foreach (['A','B','C','D'] as $o)
                        <label class="opt"><input type="radio" name="answers[{{ $q }}]" value="{{ $o }}" @checked($sel === $o)><span>{{ strtolower($o) }}</span></label>
                    @endforeach
                    <label class="opt x" title="Blank"><input type="radio" name="answers[{{ $q }}]" value="-" @checked($sel === '-')><span>–</span></label>
                    <label class="opt m" title="Invalid: more than one mark"><input type="radio" name="answers[{{ $q }}]" value="M" @checked($sel === 'M')><span>M</span></label>
                    <span class="k">{{ strtolower($k) }}</span>
                </div>
            @endfor
        </div>

        <div class="actions" style="margin-top:18px">
            <button class="btn" type="submit" name="then" value="stay">Save as verified</button>
            @if ($nextReview || $sheet->status === 'review')
                <button class="btn ghost" type="submit" name="then" value="next-review">Save and open next to review</button>
            @endif
        </div>
    </form>
</div>

<div class="panel" style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <span class="muted small" style="margin-right:auto">Other actions</span>
    <form method="post" action="{{ route('admin.coe.omr.sheets.reprocess', $sheet) }}">@csrf<button class="btn ghost sm" type="submit">Read the scan again</button></form>
    <form method="post" action="{{ route('admin.coe.omr.sheets.use-as-key', $sheet) }}" onsubmit="return confirm('Use this sheet\'s marks as the answer key{{ $sheet->series ? ' for series '.$sheet->series : '' }}? The sheet will be removed from the candidate list.')">
        @csrf<button class="btn ghost sm" type="submit">Use as answer key</button></form>
    <form method="post" action="{{ route('admin.coe.omr.sheets.destroy', $sheet) }}" onsubmit="return confirm('Delete this sheet and its scan?')">
        @csrf @method('DELETE')<button class="btn danger sm" type="submit">Delete sheet</button></form>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('scan').addEventListener('click', e => e.currentTarget.classList.toggle('zoom'));
</script>
@endpush
