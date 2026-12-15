@php($isEdit = !empty($employeeType))
<form method="POST" action="{{ $isEdit ? route('admin.setup.employee_type.update', encrypt($employeeType->pk)) : route('admin.setup.employee_type.store') }}" id="employeeTypeForm">
    @csrf
    <div class="mb-3">
        <label for="employee_type_employee_type_name" class="ds-form-label">Employee Type Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" id="employee_type_employee_type_name" name="employee_type_name" class="form-control ds-control @error('employee_type_name') is-invalid @enderror" placeholder="Enter name" value="{{ old('employee_type_name', $employeeType->category_type_name ?? '') }}" required aria-required="true" @error('employee_type_name') aria-invalid="true" aria-describedby="employee_type_employee_type_name_error" @enderror>
        @error('employee_type_name')
            <div id="employee_type_employee_type_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
        @enderror
    </div>
    <div class="ds-form-footer mt-3">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update' : 'Save' }}</button>
    </div>
</form>