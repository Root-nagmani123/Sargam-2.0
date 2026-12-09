{{-- Expects: $record (model using Concerns\HasStatus), $name (display name), $url (update route).
     Optional: $groupType (course_group_type_master.pk) for pages whose modal has the Group Type field.
     Opens the page's form modal (partials.form-modal) filled with this row. --}}
<button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 js-ecm-edit"
        data-url="{{ $url }}"
        data-name="{{ $name }}"
        data-group-type="{{ $groupType ?? '' }}"
        data-status="{{ $record->status }}"
        title="Edit {{ $name }}">
    <i class="bi bi-pencil-square" aria-hidden="true"></i>
    <span>Edit</span>
</button>
