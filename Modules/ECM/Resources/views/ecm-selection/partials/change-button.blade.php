{{-- Expects: $row (a row of EcmSelectionRepository::listQuery(): one student + course + choice link).
     link=0 marks rows saved before links were recorded. Change and Logs for that row. --}}
@php
    $key = ['student' => $row->student_master_pk, 'course' => $row->course_master_pk, 'link' => (int) $row->choice_link_id];
@endphp
<div class="d-inline-flex gap-1">
    <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 js-ecm-change"
            data-options-url="{{ route('ecm.selection.options', $key) }}"
            data-update-url="{{ route('ecm.selection.update', $key) }}"
            data-student="{{ $row->student_name }}"
            data-course="{{ $row->course_name }}"
            title="Change activities for {{ $row->student_name }}">
        <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
        <span>Change</span>
    </button>
    <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 js-ecm-logs"
            data-logs-url="{{ route('ecm.selection.logs', $key) }}"
            data-student="{{ $row->student_name }}"
            data-course="{{ $row->course_name }}"
            title="Who chose, assigned or changed activities for {{ $row->student_name }}">
        <i class="bi bi-clock-history" aria-hidden="true"></i>
        <span>Logs</span>
    </button>
</div>
