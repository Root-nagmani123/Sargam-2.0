@php
    /** @var \App\Models\Mess\ItemCategory|null $itemcategory */
    $itemcategory = $itemcategory ?? null;
    $types = \App\Models\Mess\ItemCategory::categoryTypes();
    $oldType = old('category_type', $itemcategory ? ($itemcategory->category_type ?? 'raw_material') : 'raw_material');
    $oldName = old('category_name', $itemcategory ? $itemcategory->category_name : '');
    $oldDesc = old('description', $itemcategory ? $itemcategory->description : '');
    $oldStatus = old('status', $itemcategory ? ($itemcategory->status ?? 'active') : 'active');
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="ic_category_name" class="ds-form-label">Category Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="category_name" id="ic_category_name" class="form-control ds-control @error('category_name') is-invalid @enderror" required aria-required="true" value="{{ $oldName }}" @error('category_name') aria-invalid="true" aria-describedby="ic_category_name_error" @enderror>
        @error('category_name')<div id="ic_category_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="ic_category_type" class="ds-form-label">Category Type <span class="ds-req" aria-hidden="true">*</span></label>
        <select name="category_type" id="ic_category_type" class="form-select ds-control @error('category_type') is-invalid @enderror" required aria-required="true" @error('category_type') aria-invalid="true" aria-describedby="ic_category_type_error" @enderror>
            <option value="">Select</option>
            @foreach($types as $value => $label)
                <option value="{{ $value }}" {{ $oldType === $value ? 'selected' : '' }}>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('category_type')<div id="ic_category_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="ic_description" class="ds-form-label">Item Category Description</label>
        <textarea name="description" id="ic_description" class="form-control ds-control @error('description') is-invalid @enderror" rows="3" @error('description') aria-invalid="true" aria-describedby="ic_description_error" @enderror>{{ $oldDesc }}</textarea>
        @error('description')<div id="ic_description_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="ic_status" class="ds-form-label">Status</label>
        <select name="status" id="ic_status" class="form-select ds-control @error('status') is-invalid @enderror" aria-describedby="ic_status_help @error('status') ic_status_error @enderror">
            <option value="active" {{ $oldStatus === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ $oldStatus === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        <div id="ic_status_help" class="ds-form-help">Default is Active.</div>
        @error('status')<div id="ic_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
