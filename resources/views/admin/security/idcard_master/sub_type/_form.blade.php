<div class="modal-header">
    <h5 class="modal-title">{{ isset($subType) ? 'Edit' : 'Add' }} Sub Type</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form id="subTypeForm" method="POST" action="{{ isset($subType) ? route('admin.security.idcard_sub_type.update', encrypt($subType->pk)) : route('admin.security.idcard_sub_type.store') }}">
    @csrf
    <div class="modal-body">
        <div class="mb-3">
            <label for="sec_id_cardno_master" class="ds-form-label">Card Type <span class="ds-req" aria-hidden="true">*</span></label>
            <select name="sec_id_cardno_master" id="sec_id_cardno_master" class="form-select ds-control" required aria-required="true">
                <option value="">Select Card Type</option>
                @foreach($cardTypes as $id => $name)
                    <option value="{{ $id }}" {{ (string) old('sec_id_cardno_master', $subType->sec_id_cardno_master ?? '') === (string) $id ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label for="card_name" class="ds-form-label">Employee Category <span class="ds-req" aria-hidden="true">*</span></label>
            <select name="card_name" id="card_name" class="form-select ds-control" required aria-required="true">
                @php
                    $sel = old('card_name', $subType->card_name ?? '');
                @endphp
                <option value="">Select Category</option>
                <option value="p" {{ $sel === 'p' ? 'selected' : '' }}>Permanent Employee</option>
                <option value="c" {{ $sel === 'c' ? 'selected' : '' }}>Contractual Employee</option>
            </select>
        </div>

        <div class="mb-3">
            <label for="config_name" class="ds-form-label">Sub Type Name <span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text"
                   name="config_name"
                   id="config_name"
                   class="form-control ds-control"
                   value="{{ old('config_name', $subType->config_name ?? '') }}"
                   placeholder="Enter sub type (e.g., Officer, Staff, Vendor)"
                   maxlength="255"
                   required aria-required="true">
        </div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ isset($subType) ? 'Update' : 'Save' }}</button>
    </div>
</form>

<script>
$(document).ready(function () {
    $('#subTypeForm').on('submit', function (e) {
        e.preventDefault();

        const form = $(this);
        const submitBtn = form.find('button[type="submit"]');
        const originalHtml = submitBtn.html();

        submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...');

        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: form.serialize(),
            success: function (response) {
                if (response.success) {
                    $('#subTypeModal').modal('hide');
                    toastr.success(response.action === 'create'
                        ? 'Sub Type created successfully'
                        : 'Sub Type updated successfully');
                    setTimeout(() => location.reload(), 800);
                }
            },
            error: function (xhr) {
                submitBtn.prop('disabled', false).html(originalHtml);

                // 422: show each message under its field; anything else stays a toast.
                if (xhr.status === 422 && window.SargamForm && SargamForm.showResponseErrors(form[0], xhr.responseText)) {
                    return;
                }
                toastr.error(xhr.responseJSON?.message || 'An error occurred while saving.');
            }
        });
    });
});
</script>

