@php
    /** @var \App\Models\Mess\ItemSubcategory|null $itemsubcategory */
    $itemsubcategory = $itemsubcategory ?? null;
    $categories = $categories ?? collect();
    $oldCategoryId = old('category_id', $itemsubcategory ? $itemsubcategory->category_id : '');
    $oldItemName = old('item_name', $itemsubcategory ? $itemsubcategory->item_name : '');
    $oldUnitMeasurement = old('unit_measurement', $itemsubcategory ? $itemsubcategory->unit_measurement : '');
    $oldDesc = old('description', $itemsubcategory ? $itemsubcategory->description : '');
    $oldStatus = old('status', $itemsubcategory ? ($itemsubcategory->status ?? 'active') : 'active');
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="isc_category_id" class="ds-form-label">Category <span class="ds-req" aria-hidden="true">*</span></label>
        <select name="category_id" id="isc_category_id" class="form-select ds-control @error('category_id') is-invalid @enderror" required aria-required="true" @error('category_id') aria-invalid="true" aria-describedby="isc_category_id_error" @enderror>
            <option value="">Select Category</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" {{ (string)$oldCategoryId === (string)$cat->id ? 'selected' : '' }}>{{ $cat->category_name }}</option>
            @endforeach
        </select>
        @error('category_id')<div id="isc_category_id_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="isc_item_name" class="ds-form-label">Item Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="item_name" id="isc_item_name" class="form-control ds-control @error('item_name') is-invalid @enderror" required aria-required="true" value="{{ $oldItemName }}"
               pattern="[a-zA-Z0-9\s\-]+"
               title="Only letters, numbers, spaces and hyphens allowed. No special characters."
               aria-describedby="isc_item_name_help @error('item_name') isc_item_name_error @enderror" @error('item_name') aria-invalid="true" @enderror>
        <div id="isc_item_name_help" class="ds-form-help">Letters, numbers, spaces and hyphens only.</div>
        @error('item_name')<div id="isc_item_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="isc_item_code" class="ds-form-label">Item Code</label>
        <input type="text" name="item_code" id="isc_item_code" class="form-control ds-control @error('item_code') is-invalid @enderror" value="{{ old('item_code', $itemsubcategory ? $itemsubcategory->item_code : '') }}" readonly placeholder="Auto-generated on save" aria-describedby="isc_item_code_help @error('item_code') isc_item_code_error @enderror">
        <div id="isc_item_code_help" class="ds-form-help">Auto-generated on save.</div>
        @error('item_code')<div id="isc_item_code_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="isc_unit_measurement" class="ds-form-label">Unit Measurement <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="unit_measurement" id="isc_unit_measurement" class="form-control ds-control @error('unit_measurement') is-invalid @enderror" value="{{ $oldUnitMeasurement }}" placeholder="e.g., kg, liter, piece" required aria-required="true"
               pattern="[a-zA-Z0-9\s\-\/\.]+"
               title="Only letters, numbers, spaces, hyphens, slashes and periods allowed. No special characters."
               aria-describedby="isc_unit_measurement_help @error('unit_measurement') isc_unit_measurement_error @enderror" @error('unit_measurement') aria-invalid="true" @enderror>
        <div id="isc_unit_measurement_help" class="ds-form-help">Letters, numbers, spaces, hyphens, slashes and periods only.</div>
        @error('unit_measurement')<div id="isc_unit_measurement_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="isc_status" class="ds-form-label">Status</label>
        <select name="status" id="isc_status" class="form-select ds-control @error('status') is-invalid @enderror" aria-describedby="isc_status_help @error('status') isc_status_error @enderror">
            <option value="active" {{ $oldStatus === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ $oldStatus === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        <div id="isc_status_help" class="ds-form-help">Default is Active.</div>
        @error('status')<div id="isc_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-12">
        <label for="isc_description" class="ds-form-label">Description</label>
        <textarea name="description" id="isc_description" class="form-control ds-control @error('description') is-invalid @enderror" rows="3" @error('description') aria-invalid="true" aria-describedby="isc_description_error" @enderror>{{ $oldDesc }}</textarea>
        @error('description')<div id="isc_description_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
