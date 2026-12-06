{{-- Action column of the Registration forms grid (index.blade.php), parent and child rows alike.
     The switch keeps .toggle-visible-switch: the page script owns that AJAX call. --}}
<div class="ds-act-group" role="group" aria-label="Row actions">
    <a href="{{ route('forms.courseList', $form->id) }}" class="ds-act ds-act--view" title="Submissions list">
        <span class="ds-act__icon"><i class="bi bi-list-check" aria-hidden="true"></i></span>
        <span class="ds-act__label">Entries</span>
    </a>
    <a href="{{ route('forms.show', $form->id) }}" class="ds-act ds-act--view" title="Preview form">
        <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
        <span class="ds-act__label">Preview</span>
    </a>
    <a href="{{ route('forms.fc_edit', $form->id) }}" class="ds-act ds-act--edit" title="Edit form fields">
        <span class="ds-act__icon"><i class="bi bi-ui-checks" aria-hidden="true"></i></span>
        <span class="ds-act__label">Fields</span>
    </a>
    <a href="{{ route('forms.edit', $form->id) }}" class="ds-act ds-act--edit" title="Edit form">
        <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
        <span class="ds-act__label">Edit</span>
    </a>
    <label class="ds-act ds-act--toggle">
        <span class="ds-act__icon">
            <input class="form-check-input toggle-visible-switch" type="checkbox" role="switch"
                data-id="{{ $form->id }}" @checked($form->visible)>
        </span>
        <span class="ds-act__label">{{ $form->visible ? 'Deactivate' : 'Activate' }}</span>
    </label>
</div>
