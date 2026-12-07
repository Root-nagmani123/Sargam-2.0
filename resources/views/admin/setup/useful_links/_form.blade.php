@php
    /** @var \App\Models\UsefulLink|null $usefulLink */
    $isEdit = isset($usefulLink) && $usefulLink;
    // The listing loads this over AJAX into a modal and supplies its own footer
    // buttons context; create.blade.php / edit.blade.php render it in-page.
    $inModal = $inModal ?? true;
@endphp

{{-- Shared by the modal AND the standalone create/edit pages. Fields use the
     shared .ds-* form layer; .ul-pair-error and .ul-current-file stay on the
     module sheet, scoped to BOTH .ul-modal and .ul-page in useful-links-admin.css
     — see the trap in docs/new-design-index-page.md §3c. --}}
<form method="POST"
      action="{{ $isEdit ? route('admin.setup.useful_links.update', encrypt($usefulLink->id)) : route('admin.setup.useful_links.store') }}"
      id="usefulLinkForm" enctype="multipart/form-data" novalidate
      data-has-existing-file="{{ $isEdit && !empty($usefulLink->file_path) ? '1' : '0' }}">
    @csrf

    <div class="row g-3">
        <div class="col-12">
            <label class="ds-form-label" for="usefulLinkLabel">Label <span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text" name="label" id="usefulLinkLabel" class="form-control ds-control @error('label') is-invalid @enderror"
                   placeholder="e.g. Employee Handbook" maxlength="255" required aria-required="true"
                   value="{{ old('label', $usefulLink->label ?? '') }}"
                   @error('label') aria-invalid="true" aria-describedby="usefulLinkLabel_error" @enderror>
            @error('label')
                <div id="usefulLinkLabel_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>

        {{-- URL and File are a pair: the controller requires one of the two, so
             they sit side by side with a single shared error line under them. --}}
        <div class="col-md-6">
            <label class="ds-form-label" for="usefulLinkUrl">URL</label>
            <input type="url" name="url" id="usefulLinkUrl" class="form-control ds-control @error('url') is-invalid @enderror"
                   placeholder="https://example.com" maxlength="2048"
                   value="{{ old('url', $usefulLink->url ?? '') }}"
                   aria-describedby="usefulLinkPairHelp @error('url') usefulLinkUrl_error @enderror"
                   @error('url') aria-invalid="true" @enderror>
            @error('url')
                <div id="usefulLinkUrl_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label class="ds-form-label" for="usefulLinkFile">File upload</label>
            <input type="file" name="file" id="usefulLinkFile" class="form-control ds-control @error('file') is-invalid @enderror"
                   accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.ppt,.pptx"
                   aria-describedby="usefulLinkFileHelp usefulLinkPairHelp @error('file') usefulLinkFile_error @enderror"
                   @error('file') aria-invalid="true" @enderror>
            <div id="usefulLinkFileHelp" class="ds-form-help">PDF, image, DOC, XLS or PPT — up to 10 MB.</div>
            @error('file')
                <div id="usefulLinkFile_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <span class="ul-pair-error" role="alert">@error('url_or_file'){{ $message }}@enderror</span>
            <div id="usefulLinkPairHelp" class="ds-form-help mt-0">Give a URL, a file, or both — at least one is required.</div>

            @if ($isEdit && !empty($usefulLink->file_path))
                <a href="{{ asset('storage/' . $usefulLink->file_path) }}" class="ul-current-file"
                   target="_blank" rel="noopener">
                    <i class="bi bi-paperclip" aria-hidden="true"></i>{{ basename($usefulLink->file_path) }}
                </a>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="remove_file" id="removeFile" value="1">
                    <label class="form-check-label" for="removeFile">Remove the current file</label>
                </div>
            @endif
        </div>

        <div class="col-md-6">
            <label class="ds-form-label" for="usefulLinkTarget">Opens in <span class="ds-req" aria-hidden="true">*</span></label>
            @php $defaultTargetBlank = $usefulLink->target_blank ?? true; @endphp
            <select name="target_blank" id="usefulLinkTarget" class="form-select ds-control @error('target_blank') is-invalid @enderror"
                    required aria-required="true"
                    @error('target_blank') aria-invalid="true" aria-describedby="usefulLinkTarget_error" @enderror>
                <option value="1" @selected((string) old('target_blank', $defaultTargetBlank ? '1' : '0') === '1')>New Tab</option>
                <option value="0" @selected((string) old('target_blank', $defaultTargetBlank ? '1' : '0') === '0')>Same Tab</option>
            </select>
            @error('target_blank')
                <div id="usefulLinkTarget_error" class="ds-field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="ds-form-footer">
        @if ($inModal)
            <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        @else
            <a href="{{ route('admin.setup.useful_links.index') }}" class="btn ds-btn-cancel">Cancel</a>
        @endif
        <button type="submit" class="btn ds-btn-submit">{{ $isEdit ? 'Update Link' : 'Save Link' }}</button>
    </div>
</form>

{{-- No <script> here on purpose. The listing owns submit handling for the modal
     — it has to close the modal and reload the grid, and its handler is
     delegated on document so it also survives the form being re-loaded. The
     standalone create/edit pages post normally and are validated server-side. --}}
