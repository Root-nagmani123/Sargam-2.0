<div class="modal-header">
    <h5 class="modal-title">{{ isset($cardType) ? 'Edit' : 'Add' }} Card Type</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form id="cardTypeForm" method="POST" action="{{ isset($cardType) ? route('admin.security.idcard_card_type.update', encrypt($cardType->pk)) : route('admin.security.idcard_card_type.store') }}">
    @csrf
    @php
        $secNameMax = (int) ($secCardNameMaxLength ?? 11);
    @endphp
    <div class="modal-body">
        <label for="sec_card_name" class="ds-form-label">Card Type Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text"
               name="sec_card_name"
               id="sec_card_name"
               class="form-control ds-control"
               value="{{ old('sec_card_name', $cardType->sec_card_name ?? '') }}"
               placeholder="Enter card type name (e.g., LBSNAA)"
               maxlength="{{ $secNameMax }}"
               required aria-required="true" aria-describedby="sec_card_name_help">
        <div id="sec_card_name_help" class="ds-form-help">Maximum {{ $secNameMax }} characters (database limit).</div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ isset($cardType) ? 'Update' : 'Save' }}</button>
    </div>
</form>

<script>
$(document).ready(function () {
    $('#cardTypeForm').on('submit', function (e) {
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
                    $('#cardTypeModal').modal('hide');
                    toastr.success(response.action === 'create'
                        ? 'Card Type created successfully'
                        : 'Card Type updated successfully');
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
