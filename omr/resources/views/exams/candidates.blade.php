@extends('omr::layout')
@section('title', 'Candidate list · '.$exam->name)
@section('omr_content')
<div class="head">
    <div><h1>Candidate list</h1>
        <p class="muted">{{ $exam->course ? $exam->course.' · ' : '' }}{{ $exam->name }} — roll number and name of each candidate. Every scanned sheet is named automatically from the roll number bubbled on it.</p></div>
    <div class="actions"><a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Back to results</a></div>
</div>

<div class="grid2">
    <form method="post" action="{{ route('admin.coe.omr.exams.candidates.import', $exam) }}" enctype="multipart/form-data" class="panel">
        @csrf
        <h2 style="margin-bottom:10px">Add candidates</h2>
        <div class="field"><label for="list">Paste from Excel (roll number, name — one per line)</label>
            <textarea id="list" name="list" style="letter-spacing:0;min-height:180px" placeholder="FC101001, Candidate One&#10;PH101002, Candidate Two">{{ old('list') }}</textarea>
            <div class="hint">Copy two columns from Excel and paste: roll number first, then name. A header line is skipped automatically.</div></div>
        <div class="field"><label for="file">Or upload a CSV file</label>
            <input id="file" type="file" name="file" accept=".csv,.txt"></div>
        <div class="field">
            <label class="check"><input type="radio" name="mode" value="add" checked> Add to the list (same roll number updates the name)</label>
            <label class="check"><input type="radio" name="mode" value="replace"> Replace the whole list</label>
        </div>
        <button class="btn" type="submit">Save list and name sheets</button>
    </form>

    <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
            <h2>{{ $candidates->count() }} candidates</h2>
            @if ($candidates->isNotEmpty())
                <form method="post" action="{{ route('admin.coe.omr.exams.candidates.clear', $exam) }}" onsubmit="return confirm('Clear the whole candidate list?')">
                    @csrf @method('DELETE')<button class="btn danger sm" type="submit">Clear list</button></form>
            @endif
        </div>
        @if ($candidates->isEmpty())
            <p class="muted">No candidates yet. Without a list, names come from file names (when the file is named after the candidate) or can be typed on each sheet.</p>
        @else
            <div class="table-wrap" style="max-height:520px">
                <table>
                    <thead><tr><th>Roll number</th><th>Name</th><th>Sheet</th></tr></thead>
                    <tbody>
                    @foreach ($candidates as $c)
                        <tr><td class="mono">{{ $c->roll_number }}</td><td>{{ $c->name }}</td>
                            <td>@if (($scanned[$c->roll_number] ?? 0) > 1)<span class="badge b-review">{{ $scanned[$c->roll_number] }} sheets</span>
                                @elseif ($scanned[$c->roll_number] ?? 0)<span class="badge b-verified">Scanned</span>
                                @else<span class="badge b-pending">Not scanned</span>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
