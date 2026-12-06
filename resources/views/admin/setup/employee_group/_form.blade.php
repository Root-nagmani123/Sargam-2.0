@php($isEdit = !empty($employeeGroup))
<form method="POST" action="{{ $isEdit ? route('admin.setup.employee_group.update', encrypt($employeeGroup->pk)) : route('admin.setup.employee_group.store') }}" id="employeeGroupForm">
    @csrf
    <div class="mb-3">
        <label for="employee_group_employee_group_name" class="ds-form-label">Employee Group Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" id="employee_group_employee_group_name" name="employee_group_name" class="form-control ds-control @error('employee_group_name') is-invalid @enderror" placeholder="Enter name" value="{{ old('employee_group_name', $employeeGroup->emp_group_name ?? '') }}" required aria-required="true" @error('employee_group_name') aria-invalid="true" aria-describedby="employee_group_employee_group_name_error" @enderror>
        @error('employee_group_name')
            <div id="employee_group_employee_group_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
        @enderror
    </div>
    <div class="ds-form-footer mt-3">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update' : 'Save' }}</button>
    </div>
</form>