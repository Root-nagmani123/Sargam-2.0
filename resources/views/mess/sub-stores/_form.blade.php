@php
    /** @var \App\Models\Mess\SubStore|null $subStore */
    $subStore = $subStore ?? null;
    $oldSubStoreName = old('sub_store_name', $subStore ? $subStore->sub_store_name : '');
    $oldStatus = old('status', $subStore ? ($subStore->status ?? 'active') : 'active');
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="sst_sub_store_name" class="ds-form-label">Sub Store Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="sub_store_name" id="sst_sub_store_name" class="form-control ds-control @error('sub_store_name') is-invalid @enderror" required aria-required="true" value="{{ $oldSubStoreName }}" @error('sub_store_name') aria-invalid="true" aria-describedby="sst_sub_store_name_error" @enderror>
        @error('sub_store_name')<div id="sst_sub_store_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="sst_status" class="ds-form-label">Status</label>
        <select name="status" id="sst_status" class="form-select ds-control @error('status') is-invalid @enderror" aria-describedby="sst_status_help @error('status') sst_status_error @enderror">
            <option value="active" {{ $oldStatus === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ $oldStatus === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        <div id="sst_status_help" class="ds-form-help">Default is Active.</div>
        @error('status')<div id="sst_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
