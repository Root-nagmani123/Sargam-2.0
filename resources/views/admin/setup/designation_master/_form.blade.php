@php($isEdit = !empty($designation))
<form method="POST" action="{{ $isEdit ? route('admin.setup.designation_master.update', encrypt($designation->pk)) : route('admin.setup.designation_master.store') }}" id="designationMasterForm">
    @csrf
    <div class="mb-3">
        <label for="designation_master_designation_name" class="ds-form-label">Designation Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" id="designation_master_designation_name" name="designation_name" class="form-control ds-control @error('designation_name') is-invalid @enderror" placeholder="Enter designation name" value="{{ old('designation_name', $designation->designation_name ?? '') }}" required aria-required="true" @error('designation_name') aria-invalid="true" aria-describedby="designation_master_designation_name_error" @enderror>
        @error('designation_name')
            <div id="designation_master_designation_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
        @enderror
    </div>
    <div class="ds-form-footer mt-3">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update' : 'Save' }}</button>
    </div>
</form>