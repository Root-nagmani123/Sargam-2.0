@php($isEdit = !empty($department))
<form method="POST" action="{{ $isEdit ? route('admin.setup.department_master.update', encrypt($department->pk)) : route('admin.setup.department_master.store') }}" id="departmentMasterForm">
    @csrf
    <div class="mb-3">
        <label for="department_master_department_name" class="ds-form-label">Department Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" id="department_master_department_name" name="department_name" class="form-control ds-control @error('department_name') is-invalid @enderror" placeholder="Enter department name" value="{{ old('department_name', $department->department_name ?? '') }}" required aria-required="true" @error('department_name') aria-invalid="true" aria-describedby="department_master_department_name_error" @enderror>
        @error('department_name')
            <div id="department_master_department_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
        @enderror
    </div>
    <div class="ds-form-footer mt-3">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update' : 'Save' }}</button>
    </div>
</form>