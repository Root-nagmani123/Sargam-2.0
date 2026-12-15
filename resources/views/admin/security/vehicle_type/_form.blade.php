<div class="modal-header">
    <h5 class="modal-title">{{ isset($vehicleType) ? 'Edit' : 'Add' }} Vehicle Type</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form id="vehicleTypeForm" method="POST" action="{{ isset($vehicleType) ? route('admin.security.vehicle_type.update', encrypt($vehicleType->pk)) : route('admin.security.vehicle_type.store') }}">
    @csrf
    <div class="modal-body">
        <div class="mb-3">
            <label for="vehicle_type" class="ds-form-label">Vehicle Type <span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text" name="vehicle_type" id="vehicle_type" class="form-control ds-control"
                value="{{ old('vehicle_type', $vehicleType->vehicle_type ?? '') }}"
                placeholder="Enter vehicle type (e.g., Car, Bike, Scooter)" required aria-required="true" maxlength="100"
                aria-describedby="vehicle_type_help">
            <div id="vehicle_type_help" class="ds-form-help">Enter the vehicle type name</div>
        </div>

        <div>
            <label for="description" class="ds-form-label">Description</label>
            <textarea name="description" id="description" class="form-control ds-control" rows="3"
                placeholder="Enter description (optional)" aria-describedby="description_help">{{ old('description', $vehicleType->description ?? '') }}</textarea>
            <div id="description_help" class="ds-form-help">Optional description for the vehicle type</div>
        </div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn ds-btn-submit">{{ isset($vehicleType) ? 'Update' : 'Save' }}</button>
    </div>
</form>

<script>
$(document).ready(function() {
    $('#vehicleTypeForm').on('submit', function(e) {
        e.preventDefault();
        
        const form = $(this);
        const submitBtn = form.find('button[type="submit"]');
        const originalText = submitBtn.html();
        
        submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...');
        
        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.success) {
                    $('#vehicleTypeModal').modal('hide');
                    toastr.success(response.action === 'create' ? 'Vehicle Type created successfully' : 'Vehicle Type updated successfully');
                    setTimeout(() => location.reload(), 1000);
                }
            },
            error: function(xhr) {
                submitBtn.prop('disabled', false).html(originalText);
                
                // 422: show each message under its field; anything else stays a toast.
                if (xhr.status === 422 && window.SargamForm && SargamForm.showResponseErrors(form[0], xhr.responseText)) {
                    return;
                }
                toastr.error(xhr.responseJSON?.message || 'An error occurred');
            }
        });
    });
});
</script>
