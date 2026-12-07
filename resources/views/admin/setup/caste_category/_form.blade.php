@php($isEdit = !empty($caste))
<form method="POST" action="{{ $isEdit ? route('admin.setup.caste_category.update', encrypt($caste->pk)) : route('admin.setup.caste_category.store') }}" id="casteCategoryForm">
    @csrf
    <div class="mb-3">
        <label for="caste_category_category_name" class="ds-form-label">Caste Category Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" id="caste_category_category_name" name="category_name" class="form-control ds-control @error('category_name') is-invalid @enderror" placeholder="Enter caste category name" value="{{ old('category_name', $caste->category_name ?? '') }}" required aria-required="true" @error('category_name') aria-invalid="true" aria-describedby="caste_category_category_name_error" @enderror>
        @error('category_name')
            <div id="caste_category_category_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
        @enderror
    </div>
    <div class="ds-form-footer mt-3">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update' : 'Save' }}</button>
    </div>
</form>