@php
    /** @var \App\Models\QuickLink|null $quickLink */
    $isEdit = isset($quickLink) && $quickLink;
    // The listing loads this over AJAX into its modal; create.blade.php / edit.blade.php
    // render it in-page with $inModal = false, which swaps Cancel for a link back.
    $inModal = $inModal ?? true;
    $defaultTargetBlank = $quickLink->target_blank ?? true;
@endphp

<form method="POST"
    action="{{ $isEdit ? route('admin.setup.quick_links.update', encrypt($quickLink->id)) : route('admin.setup.quick_links.store') }}"
    id="quickLinkForm">
    @csrf

    <div class="row g-3">
        <div class="col-12">
            <label for="quick_link_label" class="ds-form-label">Label <span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text" id="quick_link_label" name="label" class="form-control ds-control @error('label') is-invalid @enderror"
                placeholder="e.g. E-Office" value="{{ old('label', $quickLink->label ?? '') }}" required aria-required="true" maxlength="255"
                @error('label') aria-invalid="true" aria-describedby="quick_link_label_error" @enderror>
            @error('label')
                <div id="quick_link_label_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <label for="quick_link_url" class="ds-form-label">URL <span class="ds-req" aria-hidden="true">*</span></label>
            <input type="url" id="quick_link_url" name="url" class="form-control ds-control @error('url') is-invalid @enderror"
                placeholder="https://example.com" value="{{ old('url', $quickLink->url ?? '') }}" required aria-required="true" maxlength="2048"
                @error('url') aria-invalid="true" aria-describedby="quick_link_url_error" @enderror>
            @error('url')
                <div id="quick_link_url_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <label for="quick_link_target_blank" class="ds-form-label">Open In <span class="ds-req" aria-hidden="true">*</span></label>
            <select id="quick_link_target_blank" name="target_blank" class="form-select ds-control @error('target_blank') is-invalid @enderror"
                required aria-required="true" @error('target_blank') aria-invalid="true" aria-describedby="quick_link_target_blank_error" @enderror>
                <option value="1" {{ (string) old('target_blank', $defaultTargetBlank ? '1' : '0') === '1' ? 'selected' : '' }}>New Tab</option>
                <option value="0" {{ (string) old('target_blank', $defaultTargetBlank ? '1' : '0') === '0' ? 'selected' : '' }}>Same Tab</option>
            </select>
            @error('target_blank')
                <div id="quick_link_target_blank_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="ds-form-footer">
        @if ($inModal)
            <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        @else
            <a href="{{ route('admin.setup.quick_links.index') }}" class="btn ds-btn-cancel">Cancel</a>
        @endif
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update' : 'Save' }}</button>
    </div>
</form>
