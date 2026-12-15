@extends('admin.layouts.master')
@section('title', 'Create New Form')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Create New Form" />

    <form method="POST" action="{{ route('fc-reg.admin.forms.store') }}">
        @csrf

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Form details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="fcCreateFormName" class="ds-form-label">Form Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="form_name" id="fcCreateFormName" class="form-control ds-control @error('form_name') is-invalid @enderror"
                           value="{{ old('form_name') }}" required aria-required="true" placeholder="e.g. Phase 2 Training Feedback"
                           @error('form_name') aria-invalid="true" aria-describedby="fcCreateFormName_error" @enderror>
                    @error('form_name')<div id="fcCreateFormName_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="fcCreateFormSlug" class="ds-form-label">Form Slug <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="form_slug" id="fcCreateFormSlug" class="form-control ds-control @error('form_slug') is-invalid @enderror"
                           value="{{ old('form_slug') }}" required aria-required="true" placeholder="e.g. phase2-training-feedback"
                           aria-describedby="fcCreateFormSlug_help @error('form_slug') fcCreateFormSlug_error @enderror" @error('form_slug') aria-invalid="true" @enderror>
                    <div id="fcCreateFormSlug_help" class="ds-form-help">URL-friendly identifier. Only lowercase letters, numbers, and hyphens.</div>
                    @error('form_slug')<div id="fcCreateFormSlug_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="fcCreateCourseMasterPk" class="ds-form-label">Linked Programme (Course Master) <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="course_master_pk" id="fcCreateCourseMasterPk" class="form-select ds-control @error('course_master_pk') is-invalid @enderror" required aria-required="true"
                            aria-describedby="fcCreateCourseMasterPk_help @error('course_master_pk') fcCreateCourseMasterPk_error @enderror" @error('course_master_pk') aria-invalid="true" @enderror>
                        <option value="">-- Select course / programme --</option>
                        @foreach($courses ?? [] as $pk => $name)
                            <option value="{{ $pk }}" {{ (int) old('course_master_pk') === (int) $pk ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                    <div id="fcCreateCourseMasterPk_help" class="ds-form-help">This form is the registration shell for that programme. Rest of Sargam uses Course Master.</div>
                    @error('course_master_pk')<div id="fcCreateCourseMasterPk_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <label for="fcCreateFormDescription" class="ds-form-label">Description</label>
                    <textarea name="description" id="fcCreateFormDescription" class="form-control ds-control @error('description') is-invalid @enderror"
                              rows="2" placeholder="Brief description of this form"
                              @error('description') aria-invalid="true" aria-describedby="fcCreateFormDescription_error" @enderror>{{ old('description') }}</textarea>
                    @error('description')<div id="fcCreateFormDescription_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Setup</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="fcCreateSourceForm" class="ds-form-label">Clone Steps From</label>
                    <select name="source_form_id" id="fcCreateSourceForm" class="form-select ds-control @error('source_form_id') is-invalid @enderror"
                            aria-describedby="fcCreateSourceForm_help @error('source_form_id') fcCreateSourceForm_error @enderror" @error('source_form_id') aria-invalid="true" @enderror>
                        <option value="">-- Start with empty form --</option>
                        @foreach($sourceForms as $sf)
                            <option value="{{ $sf->id }}" {{ (int)old('source_form_id') === $sf->id ? 'selected' : '' }}>
                                {{ $sf->form_name }} ({{ $sf->steps_count }} steps)
                            </option>
                        @endforeach
                    </select>
                    <div id="fcCreateSourceForm_help" class="ds-form-help">
                        Copy all steps (same tables, same structure) from an existing form. You can then customize labels and add new fields.
                    </div>
                    @error('source_form_id')<div id="fcCreateSourceForm_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    @include('admin.forms.partials.fc-form-icon-picker', [
                        'selectedIcon' => old('icon', 'bi-file-text'),
                        'selectId' => 'fcCreateFormIcon',
                        'labelClass' => 'ds-form-label',
                    ])
                </div>

                <div class="col-md-6">
                    <label for="fcCreateUserIdentifier" class="ds-form-label">User Identifier Column</label>
                    <input type="text" name="user_identifier" id="fcCreateUserIdentifier" class="form-control ds-control @error('user_identifier') is-invalid @enderror"
                           value="{{ old('user_identifier', 'username') }}" placeholder="username"
                           aria-describedby="fcCreateUserIdentifier_help @error('user_identifier') fcCreateUserIdentifier_error @enderror" @error('user_identifier') aria-invalid="true" @enderror>
                    <div id="fcCreateUserIdentifier_help" class="ds-form-help">Column name used to identify user rows in target tables</div>
                    @error('user_identifier')<div id="fcCreateUserIdentifier_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="fcCreateConsolidationTable" class="ds-form-label">Consolidation / Tracking Table</label>
                    <select name="consolidation_table" id="fcCreateConsolidationTable" class="form-select ds-control @error('consolidation_table') is-invalid @enderror"
                            aria-describedby="fcCreateConsolidationTable_help @error('consolidation_table') fcCreateConsolidationTable_error @enderror" @error('consolidation_table') aria-invalid="true" @enderror>
                        <option value="">-- None (no step tracking) --</option>
                        @foreach($tables as $table)
                            <option value="{{ $table }}" {{ old('consolidation_table') === $table ? 'selected' : '' }}>{{ $table }}</option>
                        @endforeach
                    </select>
                    <div id="fcCreateConsolidationTable_help" class="ds-form-help">
                        Existing table to track step completion. Leave blank if not needed.
                    </div>
                    @error('consolidation_table')<div id="fcCreateConsolidationTable_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('fc-reg.admin.forms.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Create Form</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
// Auto-generate slug from form name
document.querySelector('[name="form_name"]').addEventListener('input', function() {
    const slugInput = document.querySelector('[name="form_slug"]');
    if (!slugInput.dataset.manual) {
        slugInput.value = this.value.toLowerCase()
            .replace(/[^a-z0-9\s-]/g, '')
            .replace(/\s+/g, '-')
            .replace(/-+/g, '-')
            .trim();
    }
});
document.querySelector('[name="form_slug"]').addEventListener('input', function() {
    this.dataset.manual = '1';
});
</script>
@endpush
@endsection
