@extends('omr::layout')
@section('title', 'Exams')
@section('omr_content')
<div class="head">
    <div><h1>Exams &amp; results</h1><p class="muted">Each exam has its own answer key, marking scheme and scanned sheets.</p></div>
    <div class="actions"><a class="btn" href="{{ route('admin.coe.omr.exams.create') }}">New exam</a></div>
</div>
<div class="table-wrap">
    <table>
        <thead><tr><th>Exam</th><th>Course</th><th>Date</th><th class="num">Questions</th><th class="num">Marking</th><th class="num">Sheets</th><th>Key</th><th></th></tr></thead>
        <tbody>
        @forelse ($exams as $exam)
            <tr>
                <td><a href="{{ route('admin.coe.omr.exams.show', $exam) }}"><strong>{{ $exam->name }}</strong></a>
                    @if ($exam->subject_name || $exam->component_name)<div class="small muted">{{ collect([$exam->examination_drive_id ? 'Drive '.$exam->examination_drive_id : null, $exam->subject_name, $exam->component_name, $exam->topic() !== '' ? 'Topic: '.$exam->topic() : null])->filter()->implode(' · ') }}</div>@endif</td>
                <td>{{ $exam->course ?: '—' }}</td>
                <td>{{ $exam->exam_date?->format('d M Y') ?? '—' }}</td>
                <td class="num">{{ $exam->total_questions }}</td>
                <td class="num">+{{ rtrim(rtrim(number_format($exam->marks_correct, 2), '0'), '.') }} / −{{ rtrim(rtrim(number_format($exam->marks_wrong, 2), '0'), '.') }}</td>
                <td class="num">{{ $exam->sheets_count }}</td>
                <td>@if ($exam->answer_key)<span class="badge b-verified">{{ $exam->keyedCount() }} keyed</span>@else<span class="badge b-review">No key</span>@endif</td>
                <td style="text-align:right">
                    <a class="btn ghost sm" href="{{ route('admin.coe.omr.exams.upload', $exam) }}">Upload</a>
                    <a class="btn ghost sm" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Results</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">No exams yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div style="margin-top:14px">{{ $exams->links('omr::partials.pagination') }}</div>
@endsection
