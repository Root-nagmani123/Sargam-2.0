{{-- Expects: $record (EcmChoiceLink row), $url (update route). Opens #ecmLinkModal filled with this row. --}}
<button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 js-ecm-link-edit"
        data-url="{{ $url }}"
        data-id="{{ $record->id }}"
        data-name="{{ $record->name }}"
        data-slug="{{ $record->slug }}"
        data-group-type="{{ $record->group_type_pk }}"
        data-course="{{ $record->course_pk }}"
        data-course-name="{{ $record->course_name }}"
        data-alert-title="{{ $record->alert_title }}"
        data-title="{{ $record->title }}"
        data-subtitle="{{ $record->subtitle }}"
        data-icon="{{ $record->iconUrl() }}"
        data-can-update="{{ (int) $record->can_update }}"
        data-selection-mode="{{ $record->selection_mode }}"
        data-allow-repeat="{{ (int) $record->allow_repeat }}"
        data-status="{{ $record->status }}"
        title="Edit {{ $record->displayName() }}">
    <i class="bi bi-pencil-square" aria-hidden="true"></i>
    <span>Edit</span>
</button>
