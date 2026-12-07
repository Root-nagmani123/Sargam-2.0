{{-- Expects: $row (a row of EcmSelectionRepository::listQuery()) --}}
<button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 js-ecm-change"
        data-options-url="{{ route('ecm.selection.options', $row->id) }}"
        data-update-url="{{ route('ecm.selection.update', $row->id) }}"
        data-student="{{ $row->student_name }}"
        title="Change ECM for {{ $row->student_name }}">
    <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
    <span>Change ECM</span>
</button>
