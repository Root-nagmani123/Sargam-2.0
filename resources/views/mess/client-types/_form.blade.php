@php
    /** @var \App\Models\Mess\ClientType|null $clientType */
    $clientType = $clientType ?? null;
    $types = \App\Models\Mess\ClientType::clientTypes();
    $oldType = old('client_type', $clientType ? $clientType->client_type : '');
    $oldName = old('client_name', $clientType ? $clientType->client_name : '');
    $oldStatus = old('status', $clientType ? ($clientType->status ?? 'active') : 'active');
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="ct_client_type" class="ds-form-label">Client Types <span class="ds-req" aria-hidden="true">*</span></label>
        <select name="client_type" id="ct_client_type" class="form-select ds-control @error('client_type') is-invalid @enderror" required aria-required="true" @error('client_type') aria-invalid="true" aria-describedby="ct_client_type_error" @enderror>
            <option value="">Select</option>
            @foreach($types as $value => $label)
                <option value="{{ $value }}" {{ $oldType === $value ? 'selected' : '' }}>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('client_type')<div id="ct_client_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="ct_client_name" class="ds-form-label">Client Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="client_name" id="ct_client_name" class="form-control ds-control @error('client_name') is-invalid @enderror" required aria-required="true" value="{{ $oldName }}" @error('client_name') aria-invalid="true" aria-describedby="ct_client_name_error" @enderror>
        @error('client_name')<div id="ct_client_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="ct_status" class="ds-form-label">Status</label>
        <select name="status" id="ct_status" class="form-select ds-control @error('status') is-invalid @enderror" aria-describedby="ct_status_help @error('status') ct_status_error @enderror">
            <option value="active" {{ $oldStatus === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ $oldStatus === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        <div id="ct_status_help" class="ds-form-help">Default is Active.</div>
        @error('status')<div id="ct_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
