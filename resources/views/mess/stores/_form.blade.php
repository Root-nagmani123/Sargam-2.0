@php
    /** @var \App\Models\Mess\Store|null $store */
    $store    = $store ?? null;
    $oldLoc   = old('location', $store->location ?? '');
    $oldName  = old('store_name', $store->store_name ?? '');
    $oldStatus = old('status', $store->status ?? 'active');
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="st_store_name" class="ds-form-label">Store Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="store_name" id="st_store_name" class="form-control ds-control @error('store_name') is-invalid @enderror" required aria-required="true"
               pattern="[a-zA-Z0-9\s\-]+"
               title="Only letters, numbers, spaces and hyphens allowed. No special characters."
               value="{{ $oldName }}" aria-describedby="st_store_name_help @error('store_name') st_store_name_error @enderror" @error('store_name') aria-invalid="true" @enderror>
        <div id="st_store_name_help" class="ds-form-help">Letters, numbers, spaces and hyphens only. No special characters.</div>
        @error('store_name')<div id="st_store_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="st_store_type_display" class="ds-form-label">Store Type</label>
        <input type="hidden" name="store_type" value="{{ \App\Models\Mess\Store::TYPE_MESS }}">
        <input type="text" id="st_store_type_display" class="form-control ds-control" value="MESS" readonly disabled @error('store_type') aria-describedby="st_store_type_error" @enderror>
        @error('store_type')<div id="st_store_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="st_location" class="ds-form-label">Location</label>
        <input type="text" name="location" id="st_location" class="form-control ds-control @error('location') is-invalid @enderror"
               pattern="[a-zA-Z0-9\s\-\.\,]*"
               title="Only letters, numbers, spaces, hyphens, commas and periods allowed. No special characters."
               value="{{ $oldLoc }}" aria-describedby="st_location_help @error('location') st_location_error @enderror" @error('location') aria-invalid="true" @enderror>
        <div id="st_location_help" class="ds-form-help">Letters, numbers, spaces, hyphens, commas and periods only. No special characters.</div>
        @error('location')<div id="st_location_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="st_status" class="ds-form-label">Status</label>
        <select name="status" id="st_status" class="form-select ds-control @error('status') is-invalid @enderror" aria-describedby="st_status_help @error('status') st_status_error @enderror">
            <option value="active" {{ $oldStatus === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ $oldStatus === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        <div id="st_status_help" class="ds-form-help">Default is Active.</div>
        @error('status')<div id="st_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
