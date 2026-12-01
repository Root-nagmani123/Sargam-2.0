@extends('omr::layout')
@section('title', 'Dashboard')
@section('omr_content')
<div class="head">
    <div><h1>Dashboard</h1><p class="muted">Overview of exams and scanned sheets.</p></div>
    <div class="actions"><a class="btn" href="{{ route('admin.coe.omr.exams.create') }}">New exam</a></div>
</div>

<div class="stats">
    <div class="stat"><b>{{ $totals['exams'] }}</b><span>Exams</span></div>
    <div class="stat"><b>{{ $totals['sheets'] }}</b><span>Sheets uploaded</span></div>
    <div class="stat {{ $totals['review'] ? 'alert' : '' }}"><b>{{ $totals['review'] }}</b><span>Sheets needing review</span></div>
    <div class="stat"><b>{{ $totals['waiting'] }}</b><span>Waiting to be read</span></div>
</div>

@if ($totals['waiting'] > 0)
    <div class="flash err">Sheets are waiting. Make sure the queue worker is running: <code>php artisan queue:work</code></div>
@endif

<div class="grid2">
    <div class="panel">
        <h2 style="margin-bottom:12px">Recent exams</h2>
        @forelse ($exams as $exam)
            <div style="display:flex;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px solid var(--line)">
                <div><a href="{{ route('admin.coe.omr.exams.show', $exam) }}"><strong>{{ $exam->name }}</strong></a>
                    <div class="small muted">@if ($exam->course){{ $exam->course }} · @endif{{ $exam->exam_date?->format('d M Y') ?? 'No date' }} · {{ $exam->sheets_count }} sheets</div></div>
                <div class="small" style="text-align:right">
                    @if ($exam->review_count)<span class="badge b-review">{{ $exam->review_count }} to review</span>@endif
                    @if ($exam->failed_count)<span class="badge b-failed">{{ $exam->failed_count }} failed</span>@endif
                    @if ($exam->waiting_count)<span class="badge b-pending">{{ $exam->waiting_count }} waiting</span>@endif
                </div>
            </div>
        @empty
            <p class="muted">No exams yet. Create one to start uploading scans.</p>
        @endforelse
    </div>
    <div class="panel">
        <h2 style="margin-bottom:12px">How a batch goes through</h2>
        <ol class="steps">
            <li>Create the exam for the course and upload the answer key sheet (or type the key).</li>
            <li>Scan the filled sheets at 150–300 dpi, JPG or PDF, full page with all four corner squares.</li>
            <li>Upload the scans on the exam's upload page. Large files are sent in chunks.</li>
            <li>Open “Needs review” and check every flagged sheet against its scan.</li>
            <li>Export the results CSV or the full data CSV.</li>
        </ol>
    </div>
</div>
@endsection
