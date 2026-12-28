@extends('omr::layout')
@section('title', 'Exams')
@push('styles')
@include('admin.layouts.partials.select2-assets')
@endpush
@section('omr_content')
<div class="head">
    <div><h1>Exams &amp; results</h1><p class="muted">Each exam has its own answer key, marking scheme and scanned sheets.</p></div>
    <div class="actions"><a class="btn" href="{{ route('admin.coe.omr.exams.create') }}">New exam</a></div>
</div>
@php $filtered = request()->anyFilled(['q', 'course_master_pk', 'key']); @endphp
<form method="get" action="{{ route('admin.coe.omr.exams.index') }}" class="panel" autocomplete="off"
      style="margin-bottom:14px;padding:12px 14px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">
    <input type="search" name="q" value="{{ request('q') }}" aria-label="Search exams"
           placeholder="Search exam, course, subject, component or drive" style="flex:1 1 260px;min-width:200px">
    @if ($courses->isNotEmpty())
        <div style="flex:0 1 280px;min-width:200px">
            <select name="course_master_pk" id="exam_course_filter" aria-label="Filter by course" data-placeholder="All courses">
                <option value="">All courses</option>
                @foreach ($courses as $c)
                    <option value="{{ $c->pk }}" @selected((string) request('course_master_pk') === (string) $c->pk)>{{ $c->label() }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <select name="key" aria-label="Filter by answer key" style="flex:0 0 auto;width:auto" onchange="this.form.submit()">
        <option value="">All keys</option>
        <option value="yes" @selected(request('key') === 'yes')>Keyed</option>
        <option value="no" @selected(request('key') === 'no')>No key</option>
    </select>
    <button class="btn sm" type="submit">Search</button>
    @if ($filtered)<a class="btn ghost sm" href="{{ route('admin.coe.omr.exams.index') }}">Reset</a>@endif
</form>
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
            <tr><td colspan="8" class="muted">{{ $filtered ? 'No exams match your search.' : 'No exams yet.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div style="margin-top:14px">{{ $exams->links('omr::partials.pagination') }}</div>
@endsection
@push('scripts')
<script>
// Searchable course filter, started on ready (after admin_assets/js/custom.js), as in the exam form.
if (window.jQuery && window.jQuery.fn.select2) {
    window.jQuery(function ($) {
        const sel = $('#exam_course_filter');
        if (!sel.length) return;
        sel.select2({ width: '100%', placeholder: sel.data('placeholder'), allowClear: true });
        sel.on('change', function () { this.form.submit(); });
    });
}
</script>
@endpush
