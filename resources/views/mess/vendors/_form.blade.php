@php
    /** @var \App\Models\Mess\Vendor|null $vendor */
    $vendor = $vendor ?? null;
    $oldName = old('name', $vendor->name ?? '');
    $oldEmail = old('email', $vendor->email ?? '');
    $oldContactPerson = old('contact_person', $vendor->contact_person ?? '');
    $oldPhone = old('phone', $vendor->phone ?? '');
    $oldAddress = old('address', $vendor->address ?? '');
    $oldGstNumber = old('gst_number', $vendor->gst_number ?? '');
    $oldBankName = old('bank_name', $vendor->bank_name ?? '');
    $oldIfscCode = old('ifsc_code', $vendor->ifsc_code ?? '');
    $oldAccountNumber = old('account_number', $vendor->account_number ?? '');
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="vnd_name" class="ds-form-label">Vendor Name <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="name" id="vnd_name" class="form-control ds-control @error('name') is-invalid @enderror" required aria-required="true" value="{{ $oldName }}"
               pattern="[a-zA-Z0-9\s\-]+" maxlength="255"
               title="Only letters, numbers, spaces and hyphens allowed. No special characters."
               aria-describedby="vnd_name_help @error('name') vnd_name_error @enderror" @error('name') aria-invalid="true" @enderror>
        <div id="vnd_name_help" class="ds-form-help">Letters, numbers, spaces and hyphens only.</div>
        @error('name')<div id="vnd_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="vnd_email" class="ds-form-label">Email</label>
        <input type="email" name="email" id="vnd_email" class="form-control ds-control @error('email') is-invalid @enderror" value="{{ $oldEmail }}" maxlength="255" placeholder="Optional" @error('email') aria-invalid="true" aria-describedby="vnd_email_error" @enderror>
        @error('email')<div id="vnd_email_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="vnd_contact_person" class="ds-form-label">Contact Person <span class="ds-req" aria-hidden="true">*</span></label>
        <input type="text" name="contact_person" id="vnd_contact_person" class="form-control ds-control @error('contact_person') is-invalid @enderror" required aria-required="true" value="{{ $oldContactPerson }}"
               pattern="[a-zA-Z0-9\s\-]+" maxlength="255"
               title="Only letters, numbers, spaces and hyphens allowed. No special characters."
               aria-describedby="vnd_contact_person_help @error('contact_person') vnd_contact_person_error @enderror" @error('contact_person') aria-invalid="true" @enderror>
        <div id="vnd_contact_person_help" class="ds-form-help">Letters, numbers, spaces and hyphens only.</div>
        @error('contact_person')<div id="vnd_contact_person_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="vendor_phone" class="ds-form-label">Phone <span class="ds-req" aria-hidden="true">*</span></label>
        <input
            type="text"
            name="phone"
            id="vendor_phone"
            class="form-control ds-control @error('phone') is-invalid @enderror"
            required
            aria-required="true"
            aria-describedby="vendor_phone_error"
            value="{{ $oldPhone }}"
            inputmode="numeric"
            pattern="[6-9][0-9]{9}"
            maxlength="10"
            placeholder="10 digit mobile number starting with 6-9">
        <div class="ds-field-error" id="vendor_phone_error" role="alert">@error('phone'){{ $message }}@enderror</div>
    </div>

    <div class="col-12">
        <label for="vnd_address" class="ds-form-label">Address <span class="ds-req" aria-hidden="true">*</span></label>
        <textarea name="address" id="vnd_address" class="form-control ds-control @error('address') is-invalid @enderror" rows="3" required aria-required="true" maxlength="2000" placeholder="Up to 2000 characters" aria-describedby="vnd_address_help @error('address') vnd_address_error @enderror" @error('address') aria-invalid="true" @enderror>{{ $oldAddress }}</textarea>
        <div id="vnd_address_help" class="ds-form-help">Letters, numbers, spaces, hyphens, commas and periods only. No special characters. Maximum 2000 characters.</div>
        @error('address')<div id="vnd_address_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var phoneInput = document.getElementById('vendor_phone');
    var phoneError = document.getElementById('vendor_phone_error');
    if (!phoneInput || !phoneError) return;

    function normalizeAndValidatePhone() {
        var raw = phoneInput.value || '';
        var digitsOnly = raw.replace(/\D/g, '').slice(0, 10);
        if (digitsOnly !== raw) {
            phoneInput.value = digitsOnly;
        }

        if (digitsOnly.length === 0) {
            phoneError.textContent = 'Phone number is required.';
            phoneInput.classList.add('is-invalid');
            return false;
        }

        if (digitsOnly.length !== 10) {
            phoneError.textContent = 'Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.';
            phoneInput.classList.add('is-invalid');
            return false;
        }

        if (!/^[6-9][0-9]{9}$/.test(digitsOnly)) {
            phoneError.textContent = 'Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.';
            phoneInput.classList.add('is-invalid');
            return false;
        }

        phoneError.textContent = '';
        phoneInput.classList.remove('is-invalid');
        return true;
    }

    phoneInput.addEventListener('input', normalizeAndValidatePhone);
    phoneInput.addEventListener('blur', normalizeAndValidatePhone);

    var form = phoneInput.closest('form');
    if (form) {
        form.addEventListener('submit', function (e) {
            if (!normalizeAndValidatePhone()) {
                e.preventDefault();
            }
        });
    }
});
</script>
@endpush

    <div class="col-md-6">
        <label for="vnd_gst_number" class="ds-form-label">GST Number</label>
        <input type="text" name="gst_number" id="vnd_gst_number" class="form-control ds-control @error('gst_number') is-invalid @enderror" value="{{ $oldGstNumber }}" maxlength="15"
               pattern="[A-Za-z0-9]+" title="Letters and numbers only. Max 15 characters." placeholder="Optional"
               aria-describedby="vnd_gst_number_help @error('gst_number') vnd_gst_number_error @enderror" @error('gst_number') aria-invalid="true" @enderror>
        <div id="vnd_gst_number_help" class="ds-form-help">Letters and numbers only. Max 15 characters.</div>
        @error('gst_number')<div id="vnd_gst_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label for="vnd_bank_name" class="ds-form-label">Bank Name</label>
        <input type="text" name="bank_name" id="vnd_bank_name" class="form-control ds-control @error('bank_name') is-invalid @enderror" value="{{ $oldBankName }}" maxlength="255"
               pattern="[a-zA-Z0-9\s\-]+" title="Letters, numbers, spaces and hyphens only." placeholder="Optional"
               aria-describedby="vnd_bank_name_help @error('bank_name') vnd_bank_name_error @enderror" @error('bank_name') aria-invalid="true" @enderror>
        <div id="vnd_bank_name_help" class="ds-form-help">Letters, numbers, spaces and hyphens only. Max 255 characters.</div>
        @error('bank_name')<div id="vnd_bank_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="vnd_ifsc_code" class="ds-form-label">IFSC Code</label>
        <input type="text" name="ifsc_code" id="vnd_ifsc_code" class="form-control ds-control @error('ifsc_code') is-invalid @enderror" value="{{ $oldIfscCode }}" maxlength="11"
               pattern="[A-Za-z0-9]+" title="Letters and numbers only. Max 11 characters." placeholder="Optional"
               aria-describedby="vnd_ifsc_code_help @error('ifsc_code') vnd_ifsc_code_error @enderror" @error('ifsc_code') aria-invalid="true" @enderror>
        <div id="vnd_ifsc_code_help" class="ds-form-help">Letters and numbers only. Max 11 characters.</div>
        @error('ifsc_code')<div id="vnd_ifsc_code_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label for="vnd_account_number" class="ds-form-label">Account Number</label>
        <input type="text" name="account_number" id="vnd_account_number" class="form-control ds-control @error('account_number') is-invalid @enderror" value="{{ $oldAccountNumber }}" maxlength="18"
               inputmode="numeric" pattern="[0-9]*" title="Digits only. Max 18 digits." placeholder="Optional"
               aria-describedby="vnd_account_number_help @error('account_number') vnd_account_number_error @enderror" @error('account_number') aria-invalid="true" @enderror>
        <div id="vnd_account_number_help" class="ds-form-help">Digits only. Max 18 digits.</div>
        @error('account_number')<div id="vnd_account_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="vnd_licence_document" class="ds-form-label">Upload Licence</label>
        <input type="file" name="licence_document" id="vnd_licence_document" class="form-control ds-control @error('licence_document') is-invalid @enderror" @error('licence_document') aria-invalid="true" aria-describedby="vnd_licence_document_error" @enderror>
        @error('licence_document')<div id="vnd_licence_document_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
    </div>
</div>
