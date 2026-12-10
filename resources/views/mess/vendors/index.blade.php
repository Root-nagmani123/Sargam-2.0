@extends('admin.layouts.master')
@section('title', 'Mess Vendors')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Vendor Master">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#createVendorModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Vendor</span>
        </button>
    </x-breadcrum>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            @endif

            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-4 programme-dt-toolbar">
                <div data-mess-cols-for="vendorsTable"></div>
                <div class="programme-dt-search" data-dt-search-for="vendorsTable"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="vendorsTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>Vendor Name</th>
                                <th>Email</th>
                                <th>Contact Person</th>
                                <th>Phone</th>
                                <th>Address</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3" data-dt-footer-for="vendorsTable"></div>
        </div>
    </div>
</div>

{{-- Create Vendor Modal --}}
<div class="modal fade" id="createVendorModal" tabindex="-1" aria-labelledby="createVendorModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content ds-modal border-0 shadow">
            <form method="POST" action="{{ route('admin.mess.vendors.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="createVendorModalLabel">Add Vendor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="create_vendor_name" class="ds-form-label">Vendor Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="name" id="create_vendor_name" class="form-control ds-control @error('name') is-invalid @enderror" required aria-required="true"
                                value="{{ old('name') }}" pattern="[a-zA-Z0-9\s\-]+" maxlength="255" autocomplete="off" aria-describedby="create_vendor_name_error">
                            <div class="ds-field-error" id="create_vendor_name_error" role="alert">@error('name'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-12">
                            <label for="create_email" class="ds-form-label">Email</label>
                            <input type="email" name="email" id="create_email" class="form-control ds-control @error('email') is-invalid @enderror"
                                value="{{ old('email') }}" maxlength="255" placeholder="Optional" @error('email') aria-invalid="true" aria-describedby="create_email_error" @enderror>
                            @error('email')<div id="create_email_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="create_contact_person" class="ds-form-label">Contact Person <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="contact_person" id="create_contact_person" class="form-control ds-control @error('contact_person') is-invalid @enderror"
                                required aria-required="true" value="{{ old('contact_person') }}" pattern="[a-zA-Z0-9\s\-]+" maxlength="255"
                                autocomplete="off" aria-describedby="create_contact_person_error">
                            <div class="ds-field-error" id="create_contact_person_error" role="alert">@error('contact_person'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_phone" class="ds-form-label">Phone <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="phone" id="create_phone" class="form-control ds-control @error('phone') is-invalid @enderror" required aria-required="true"
                                value="{{ old('phone') }}" inputmode="numeric" pattern="[0-9]{10}" maxlength="10"
                                placeholder="10 digit mobile number" aria-describedby="create_phone_error">
                            <div class="ds-field-error" id="create_phone_error" role="alert">@error('phone'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-12">
                            <label for="create_address" class="ds-form-label">Address <span class="ds-req" aria-hidden="true">*</span></label>
                            <textarea name="address" id="create_address" class="form-control ds-control @error('address') is-invalid @enderror" rows="3" required aria-required="true"
                                maxlength="2000" autocomplete="off"
                                placeholder="Up to 2000 characters" aria-describedby="create_address_error">{{ old('address') }}</textarea>
                            <div class="ds-field-error" id="create_address_error" role="alert">@error('address'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_gst_number" class="ds-form-label">GST Number</label>
                            <input type="text" name="gst_number" id="create_gst_number" class="form-control ds-control @error('gst_number') is-invalid @enderror"
                                value="{{ old('gst_number') }}" maxlength="15" pattern="[A-Za-z0-9]+"
                                placeholder="Letters & numbers, max 15" aria-describedby="create_gst_number_error">
                            <div class="ds-field-error" id="create_gst_number_error" role="alert">@error('gst_number'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_bank_name" class="ds-form-label">Bank Name</label>
                            <input type="text" name="bank_name" id="create_bank_name" class="form-control ds-control @error('bank_name') is-invalid @enderror"
                                value="{{ old('bank_name') }}" maxlength="255" pattern="[a-zA-Z0-9\s\-]+"
                                placeholder="No special characters, max 255" aria-describedby="create_bank_name_error">
                            <div class="ds-field-error" id="create_bank_name_error" role="alert">@error('bank_name'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_ifsc_code" class="ds-form-label">IFSC Code</label>
                            <input type="text" name="ifsc_code" id="create_ifsc_code" class="form-control ds-control @error('ifsc_code') is-invalid @enderror"
                                value="{{ old('ifsc_code') }}" maxlength="11" pattern="[A-Za-z0-9]+"
                                placeholder="Letters & numbers, max 11" aria-describedby="create_ifsc_code_error">
                            <div class="ds-field-error" id="create_ifsc_code_error" role="alert">@error('ifsc_code'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_account_number" class="ds-form-label">Account Number</label>
                            <input type="text" name="account_number" id="create_account_number" class="form-control ds-control @error('account_number') is-invalid @enderror"
                                value="{{ old('account_number') }}" inputmode="numeric" pattern="[0-9]*" maxlength="18"
                                placeholder="Digits only, max 18" aria-describedby="create_account_number_error">
                            <div class="ds-field-error" id="create_account_number_error" role="alert">@error('account_number'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_licence_document" class="ds-form-label">Upload Licence</label>
                            <input type="file" name="licence_document" id="create_licence_document" class="form-control ds-control @error('licence_document') is-invalid @enderror" @error('licence_document') aria-invalid="true" aria-describedby="create_licence_document_error" @enderror>
                            @error('licence_document')<div id="create_licence_document_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="modal-footer ds-form-footer mt-0">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn ds-btn-submit">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- View Vendor Modal --}}
<div class="modal fade" id="viewVendorModal" tabindex="-1" aria-labelledby="viewVendorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="viewVendorModalLabel">Vendor Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-lg-4 bg-body-tertiary">
                <div class="card border-0 shadow-sm overflow-hidden">
                    <div class="card-body p-3 p-lg-4">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="border rounded-3 p-3 bg-light-subtle">
                                    <label class="form-label text-body-secondary small mb-1">Vendor Name</label>
                                    <p class="mb-0 fw-semibold text-body" id="view_vendor_name">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="border rounded-3 p-3 bg-light-subtle">
                                    <label class="form-label text-body-secondary small mb-1">Email</label>
                                    <p class="mb-0 text-body" id="view_vendor_email">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="border rounded-3 p-3 bg-light-subtle h-100">
                                    <label class="form-label text-body-secondary small mb-1">Contact Person</label>
                                    <p class="mb-0 text-body" id="view_vendor_contact_person">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="border rounded-3 p-3 bg-light-subtle h-100">
                                    <label class="form-label text-body-secondary small mb-1">Phone</label>
                                    <p class="mb-0 text-body" id="view_vendor_phone">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="border rounded-3 p-3 bg-light-subtle">
                                    <label class="form-label text-body-secondary small mb-1">Address</label>
                                    <p class="mb-0 text-body" id="view_vendor_address">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="border rounded-3 p-3 bg-light-subtle h-100">
                                    <label class="form-label text-body-secondary small mb-1">GST Number</label>
                                    <p class="mb-0 text-body" id="view_vendor_gst_number">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="border rounded-3 p-3 bg-light-subtle h-100">
                                    <label class="form-label text-body-secondary small mb-1">Bank Name</label>
                                    <p class="mb-0 text-body" id="view_vendor_bank_name">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="border rounded-3 p-3 bg-light-subtle h-100">
                                    <label class="form-label text-body-secondary small mb-1">IFSC Code</label>
                                    <p class="mb-0 text-body" id="view_vendor_ifsc_code">&mdash;</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="border rounded-3 p-3 bg-light-subtle h-100">
                                    <label class="form-label text-body-secondary small mb-1">Account Number</label>
                                    <p class="mb-0 text-body" id="view_vendor_account_number">&mdash;</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Edit Vendor Modal --}}
<style>
    /* Ensure body scroll works with sticky header/footer */
    #editVendorModal .modal-dialog {
        max-height: calc(100vh - 2rem);
        margin: 1rem auto;
    }
    #editVendorModal .modal-content {
        max-height: calc(100vh - 2rem);
        display: flex;
        flex-direction: column;
    }
    #editVendorModal .modal-body {
        overflow-y: auto;
    }
</style>
<div class="modal fade" id="editVendorModal" tabindex="-1" aria-labelledby="editVendorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content ds-modal border-0 shadow overflow-hidden">
            <form id="editVendorForm" method="POST" action="" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="modal-header bg-body position-sticky top-0 z-3">
                    <h5 class="modal-title" id="editVendorModalLabel">Edit Vendor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3 p-lg-4 bg-body-tertiary">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-body p-3 p-lg-4">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="edit_vendor_name" class="ds-form-label">Vendor Name <span class="ds-req" aria-hidden="true">*</span></label>
                                    <input type="text" name="name" id="edit_vendor_name" class="form-control ds-control" required aria-required="true"
                                        pattern="[a-zA-Z0-9\s\-]+" maxlength="255" autocomplete="off" aria-describedby="edit_vendor_name_error">
                                    <div class="ds-field-error" id="edit_vendor_name_error" role="alert"></div>
                                </div>
                                <div class="col-12">
                                    <label for="edit_vendor_email" class="ds-form-label">Email</label>
                                    <input type="email" name="email" id="edit_vendor_email" class="form-control ds-control"
                                        maxlength="255" placeholder="Optional">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_vendor_contact_person" class="ds-form-label">Contact Person <span class="ds-req" aria-hidden="true">*</span></label>
                                    <input type="text" name="contact_person" id="edit_vendor_contact_person"
                                        class="form-control ds-control" required aria-required="true" pattern="[a-zA-Z0-9\s\-]+" maxlength="255"
                                        autocomplete="off" aria-describedby="edit_vendor_contact_person_error">
                                    <div class="ds-field-error" id="edit_vendor_contact_person_error"
                                        role="alert"></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_vendor_phone" class="ds-form-label">Phone <span class="ds-req" aria-hidden="true">*</span></label>
                                    <input type="text" name="phone" id="edit_vendor_phone" class="form-control ds-control" required aria-required="true"
                                        inputmode="numeric" pattern="[0-9]{10}" maxlength="10"
                                        placeholder="10 digit mobile number" aria-describedby="edit_phone_error">
                                    <div class="ds-field-error" id="edit_phone_error" role="alert"></div>
                                </div>
                                <div class="col-12">
                                    <label for="edit_vendor_address" class="ds-form-label">Address <span class="ds-req" aria-hidden="true">*</span></label>
                                    <textarea name="address" id="edit_vendor_address" class="form-control ds-control" rows="3"
                                        required aria-required="true" maxlength="2000" autocomplete="off"
                                        placeholder="Up to 2000 characters" aria-describedby="edit_vendor_address_error"></textarea>
                                    <div class="ds-field-error" id="edit_vendor_address_error" role="alert"></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_vendor_gst_number" class="ds-form-label">GST Number</label>
                                    <input type="text" name="gst_number" id="edit_vendor_gst_number"
                                        class="form-control ds-control" maxlength="15" pattern="[A-Za-z0-9]+"
                                        placeholder="Letters & numbers, max 15" aria-describedby="edit_gst_number_error">
                                    <div class="ds-field-error" id="edit_gst_number_error" role="alert"></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_vendor_bank_name" class="ds-form-label">Bank Name</label>
                                    <input type="text" name="bank_name" id="edit_vendor_bank_name" class="form-control ds-control"
                                        maxlength="255" pattern="[a-zA-Z0-9\s\-]+"
                                        placeholder="No special characters, max 255" aria-describedby="edit_bank_name_error">
                                    <div class="ds-field-error" id="edit_bank_name_error" role="alert"></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_vendor_ifsc_code" class="ds-form-label">IFSC Code</label>
                                    <input type="text" name="ifsc_code" id="edit_vendor_ifsc_code"
                                        class="form-control ds-control text-uppercase" maxlength="11" pattern="[A-Za-z0-9]+"
                                        placeholder="Letters & numbers, max 11" aria-describedby="edit_ifsc_code_error">
                                    <div class="ds-field-error" id="edit_ifsc_code_error" role="alert"></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_vendor_account_number" class="ds-form-label">Account Number</label>
                                    <input type="text" name="account_number" id="edit_vendor_account_number"
                                        class="form-control ds-control" inputmode="numeric" pattern="[0-9]*" maxlength="18"
                                        placeholder="Digits only, max 18" aria-describedby="edit_account_number_error">
                                    <div class="ds-field-error" id="edit_account_number_error" role="alert"></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_licence_document" class="ds-form-label">Upload Licence</label>
                                    <input type="file" name="licence_document" id="edit_licence_document" class="form-control ds-control">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer ds-form-footer mt-0 bg-body border-top pt-3 position-sticky bottom-0 z-3">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn ds-btn-submit">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>
@include('components.mess-master-datatables', [
    'tableId' => 'vendorsTable',
    'searchPlaceholder' => 'Search vendors...',
    'orderColumn' => 0,
    'actionColumnIndex' => 5,
    'infoLabel' => 'vendors',
    'serverSide' => true,
    'ajaxUrlBase' => route('admin.mess.vendors.index'),
])
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Validation rules (must match VendorController)
    var nameRegex = /^[a-zA-Z0-9\s\-]+$/;
    var addressRegex = /^[a-zA-Z0-9\s\-\.\,\r\n]+$/;
    var gstRegex = /^[A-Za-z0-9]*$/;
    var bankNameRegex = /^[a-zA-Z0-9\s\-]*$/;
    var ifscRegex = /^[A-Za-z0-9]*$/;
    var accountNumberRegex = /^[0-9]*$/;
    var nameMessage =
        'Vendor name may only contain letters, numbers, spaces and hyphens. Special characters are not allowed.';
    var contactPersonMessage =
        'Contact person may only contain letters, numbers, spaces and hyphens. Special characters are not allowed.';
    var addressMessage =
        'Address may only contain letters, numbers, spaces, hyphens, commas, periods and new lines. Special characters are not allowed.';
    var gstMessage = 'GST number may only contain letters and numbers. Max 15 characters.';
    var bankNameMessage =
    'Bank name may only contain letters, numbers, spaces and hyphens. Max 255 characters.';
    var ifscMessage = 'IFSC code may only contain letters and numbers. Max 11 characters.';
    var accountNumberMessage = 'Account number must contain only digits. Max 18 digits.';

    function validateName(value, required) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (required && value.length === 0) return {
            valid: false,
            message: 'This field is required.'
        };
        if (value.length === 0) return {
            valid: true
        };
        return nameRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: nameMessage
        };
    }

    function validateContactPerson(value) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (value.length === 0) return {
            valid: false,
            message: 'Contact person is required.'
        };
        return nameRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: contactPersonMessage
        };
    }

    function validateAddress(value) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (value.length === 0) return {
            valid: false,
            message: 'Address is required.'
        };
        if (value.length > 2000) return {
            valid: false,
            message: 'Address cannot exceed 2000 characters.'
        };
        return addressRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: addressMessage
        };
    }

    function validateGst(value) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (value.length === 0) return {
            valid: true
        };
        if (value.length > 15) return {
            valid: false,
            message: 'GST number cannot exceed 15 characters.'
        };
        return gstRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: gstMessage
        };
    }

    function validateBankName(value) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (value.length === 0) return {
            valid: true
        };
        if (value.length > 255) return {
            valid: false,
            message: 'Bank name cannot exceed 255 characters.'
        };
        return bankNameRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: bankNameMessage
        };
    }

    function validateIfsc(value) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (value.length === 0) return {
            valid: true
        };
        if (value.length > 11) return {
            valid: false,
            message: 'IFSC code cannot exceed 11 characters.'
        };
        return ifscRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: ifscMessage
        };
    }

    function validateAccountNumber(value) {
        if (typeof value !== 'string') return {
            valid: true
        };
        value = value.trim();
        if (value.length === 0) return {
            valid: true
        };
        if (value.length > 18) return {
            valid: false,
            message: 'Account number cannot exceed 18 digits.'
        };
        return accountNumberRegex.test(value) ? {
            valid: true
        } : {
            valid: false,
            message: accountNumberMessage
        };
    }

    function showLiveError(inputEl, errorEl, result) {
        if (!inputEl || !errorEl) return;
        if (result.valid) {
            inputEl.classList.remove('is-invalid');
            errorEl.textContent = '';
        } else {
            inputEl.classList.add('is-invalid');
            errorEl.textContent = result.message;
        }
    }

    function attachLiveValidation(inputId, errorId, validateFn) {
        var input = document.getElementById(inputId);
        var errorEl = document.getElementById(errorId);
        if (!input || !errorEl) return;

        function run() {
            showLiveError(input, errorEl, validateFn(input.value));
        }
        input.addEventListener('input', run);
        input.addEventListener('blur', run);
    }

    function normalizeAndValidatePhone(value, required) {
        if (typeof value !== 'string') return {
            valid: !required
        };
        var digits = value.replace(/\D/g, '').slice(0, 10);
        return (function() {
            if (required && digits.length === 0) {
                return {
                    valid: false,
                    message: 'Phone number is required.'
                };
            }
            if (digits.length !== 10) {
                return { valid: false, message: 'Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.' };
            }
            if (!/^[6-9][0-9]{9}$/.test(digits)) {
                return { valid: false, message: 'Phone number must be exactly 10 digits and start with 6, 7, 8, or 9.' };
            }
            return {
                valid: true
            };
        })();
    }

    function attachPhoneField(inputId, errorId, required) {
        var input = document.getElementById(inputId);
        var errorEl = document.getElementById(errorId);
        if (!input || !errorEl) return;

        function run() {
            var raw = input.value || '';
            var cleaned = raw.replace(/\D/g, '').slice(0, 10);
            if (cleaned !== raw) {
                input.value = cleaned;
            }
            var result = normalizeAndValidatePhone(cleaned, required);
            showLiveError(input, errorEl, result);
            return result;
        }

        input.addEventListener('input', run);
        input.addEventListener('blur', run);

        return run;
    }

    // Create modal: real-time validation
    attachLiveValidation('create_vendor_name', 'create_vendor_name_error', function(v) {
        return validateName(v, true);
    });
    attachLiveValidation('create_contact_person', 'create_contact_person_error', validateContactPerson);
    attachLiveValidation('create_address', 'create_address_error', validateAddress);
    var createPhoneValidator = attachPhoneField('create_phone', 'create_phone_error', true);

    // Edit modal: real-time validation
    attachLiveValidation('edit_vendor_name', 'edit_vendor_name_error', function(v) {
        return validateName(v, true);
    });
    attachLiveValidation('edit_vendor_contact_person', 'edit_vendor_contact_person_error',
        validateContactPerson);
    attachLiveValidation('edit_vendor_address', 'edit_vendor_address_error', validateAddress);
    var editPhoneValidator = attachPhoneField('edit_vendor_phone', 'edit_phone_error', true);
    attachLiveValidation('edit_vendor_gst_number', 'edit_gst_number_error', validateGst);
    attachLiveValidation('edit_vendor_bank_name', 'edit_bank_name_error', validateBankName);
    attachLiveValidation('edit_vendor_ifsc_code', 'edit_ifsc_code_error', validateIfsc);
    attachLiveValidation('edit_vendor_account_number', 'edit_account_number_error', validateAccountNumber);

    // Create modal: optional fields live validation
    attachLiveValidation('create_gst_number', 'create_gst_number_error', validateGst);
    attachLiveValidation('create_bank_name', 'create_bank_name_error', validateBankName);
    attachLiveValidation('create_ifsc_code', 'create_ifsc_code_error', validateIfsc);
    attachLiveValidation('create_account_number', 'create_account_number_error', validateAccountNumber);

    function runOptionalValidators(prefix) {
        var inputGst, inputBank, inputIfsc, inputAcc, errGst, errBank, errIfsc, errAcc;
        if (prefix === 'create') {
            inputGst = document.getElementById('create_gst_number');
            inputBank = document.getElementById('create_bank_name');
            inputIfsc = document.getElementById('create_ifsc_code');
            inputAcc = document.getElementById('create_account_number');
            errGst = document.getElementById('create_gst_number_error');
            errBank = document.getElementById('create_bank_name_error');
            errIfsc = document.getElementById('create_ifsc_code_error');
            errAcc = document.getElementById('create_account_number_error');
        } else {
            inputGst = document.getElementById('edit_vendor_gst_number');
            inputBank = document.getElementById('edit_vendor_bank_name');
            inputIfsc = document.getElementById('edit_vendor_ifsc_code');
            inputAcc = document.getElementById('edit_vendor_account_number');
            errGst = document.getElementById('edit_gst_number_error');
            errBank = document.getElementById('edit_bank_name_error');
            errIfsc = document.getElementById('edit_ifsc_code_error');
            errAcc = document.getElementById('edit_account_number_error');
        }
        var rGst = validateGst((inputGst && inputGst.value) || '');
        var rBank = validateBankName((inputBank && inputBank.value) || '');
        var rIfsc = validateIfsc((inputIfsc && inputIfsc.value) || '');
        var rAcc = validateAccountNumber((inputAcc && inputAcc.value) || '');
        if (inputGst && errGst) showLiveError(inputGst, errGst, rGst);
        if (inputBank && errBank) showLiveError(inputBank, errBank, rBank);
        if (inputIfsc && errIfsc) showLiveError(inputIfsc, errIfsc, rIfsc);
        if (inputAcc && errAcc) showLiveError(inputAcc, errAcc, rAcc);
        return rGst.valid && rBank.valid && rIfsc.valid && rAcc.valid;
    }

    // Create form: prevent submit if invalid; prevent double submit
    var createForm = document.querySelector('#createVendorModal form');
    if (createForm) {
        createForm.addEventListener('submit', function(e) {
            var r1 = validateName(document.getElementById('create_vendor_name').value, true);
            var r2 = validateContactPerson(document.getElementById('create_contact_person').value);
            var r3 = validateAddress(document.getElementById('create_address').value);
            var r4 = createPhoneValidator ? createPhoneValidator() : {
                valid: true
            };
            var rOpt = runOptionalValidators('create');
            showLiveError(document.getElementById('create_vendor_name'), document.getElementById('create_vendor_name_error'), r1);
            showLiveError(document.getElementById('create_contact_person'), document.getElementById('create_contact_person_error'), r2);
            showLiveError(document.getElementById('create_address'), document.getElementById('create_address_error'), r3);
            if (!r1.valid || !r2.valid || !r3.valid || !r4.valid || !rOpt) {
                e.preventDefault();
                return;
            }
            var btn = this.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.textContent = 'Saving...';
            }
        });
    }

    // Edit form: prevent submit if invalid; prevent double submit
    var editForm = document.getElementById('editVendorForm');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            var r1 = validateName(document.getElementById('edit_vendor_name').value, true);
            var r2 = validateContactPerson(document.getElementById('edit_vendor_contact_person').value);
            var r3 = validateAddress(document.getElementById('edit_vendor_address').value);
            var r4 = editPhoneValidator ? editPhoneValidator() : {
                valid: true
            };
            var rOpt = runOptionalValidators('edit');
            showLiveError(document.getElementById('edit_vendor_name'), document.getElementById('edit_vendor_name_error'), r1);
            showLiveError(document.getElementById('edit_vendor_contact_person'), document.getElementById('edit_vendor_contact_person_error'), r2);
            showLiveError(document.getElementById('edit_vendor_address'), document.getElementById('edit_vendor_address_error'), r3);
            if (!r1.valid || !r2.valid || !r3.valid || !r4.valid || !rOpt) {
                e.preventDefault();
                return;
            }
            var btn = this.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.textContent = 'Updating...';
            }
        });
    }

    var createVendorModal = document.getElementById('createVendorModal');
    if (createVendorModal) {
        createVendorModal.addEventListener('hidden.bs.modal', function() {
            var form = createVendorModal.querySelector('form');
            if (form) form.reset();
            ['create_vendor_name_error', 'create_contact_person_error', 'create_address_error',
                'create_phone_error', 'create_gst_number_error', 'create_bank_name_error',
                'create_ifsc_code_error', 'create_account_number_error'
            ].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.textContent = '';
            });
            ['create_vendor_name', 'create_contact_person', 'create_address', 'create_phone',
                'create_gst_number', 'create_bank_name', 'create_ifsc_code', 'create_account_number'
            ].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.classList.remove('is-invalid');
            });
        });
        createVendorModal.addEventListener('shown.bs.modal', function() {
            showLiveError(document.getElementById('create_vendor_name'), document.getElementById(
                'create_vendor_name_error'), validateName(document.getElementById(
                'create_vendor_name').value, true));
            showLiveError(document.getElementById('create_contact_person'), document.getElementById(
                'create_contact_person_error'), validateContactPerson(document.getElementById(
                'create_contact_person').value));
            showLiveError(document.getElementById('create_address'), document.getElementById(
                'create_address_error'), validateAddress(document.getElementById(
                'create_address').value));
            if (createPhoneValidator) {
                createPhoneValidator();
            }
        });
    }

    {{-- Edit posts carry _method=PUT; reopening Create with them would turn a failed update into a new record. --}}
    @if($errors->isNotEmpty() && old('_method') !== 'PUT')
    if (createVendorModal) new bootstrap.Modal(createVendorModal).show();
    @endif

    var editVendorModal = document.getElementById('editVendorModal');
    if (editVendorModal) {
        editVendorModal.addEventListener('hidden.bs.modal', function() {
            ['edit_vendor_name_error', 'edit_vendor_contact_person_error', 'edit_vendor_address_error',
                'edit_phone_error', 'edit_gst_number_error', 'edit_bank_name_error',
                'edit_ifsc_code_error', 'edit_account_number_error'
            ].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.textContent = '';
            });
            ['edit_vendor_name', 'edit_vendor_contact_person', 'edit_vendor_address',
                'edit_vendor_phone', 'edit_vendor_gst_number', 'edit_vendor_bank_name',
                'edit_vendor_ifsc_code', 'edit_vendor_account_number'
            ].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.classList.remove('is-invalid');
            });
        });
    }

    document.addEventListener('mousedown', function(e) {
        var viewBtn = e.target.closest('.btn-view-vendor');
        if (viewBtn) {
            e.preventDefault();
            e.stopPropagation();
            var set = function(id, val) {
                var el = document.getElementById(id);
                if (el) el.textContent = val || '—';
            };
            set('view_vendor_name', viewBtn.getAttribute('data-name'));
            set('view_vendor_email', viewBtn.getAttribute('data-email'));
            set('view_vendor_contact_person', viewBtn.getAttribute('data-contact-person'));
            set('view_vendor_phone', viewBtn.getAttribute('data-phone'));
            set('view_vendor_address', viewBtn.getAttribute('data-address'));
            set('view_vendor_gst_number', viewBtn.getAttribute('data-gst-number'));
            set('view_vendor_bank_name', viewBtn.getAttribute('data-bank-name'));
            set('view_vendor_ifsc_code', viewBtn.getAttribute('data-ifsc-code'));
            set('view_vendor_account_number', viewBtn.getAttribute('data-account-number'));
            new bootstrap.Modal(document.getElementById('viewVendorModal')).show();
            return;
        }
        var btn = e.target.closest('.btn-edit-vendor');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        document.getElementById('editVendorForm').action = '{{ url("admin/mess/vendors") }}/' + btn
            .getAttribute('data-id');
        document.getElementById('edit_vendor_name').value = btn.getAttribute('data-name') || '';
        document.getElementById('edit_vendor_email').value = btn.getAttribute('data-email') || '';
        document.getElementById('edit_vendor_contact_person').value = btn.getAttribute(
            'data-contact-person') || '';
        document.getElementById('edit_vendor_phone').value = btn.getAttribute('data-phone') || '';
        document.getElementById('edit_vendor_address').value = btn.getAttribute('data-address') || '';
        document.getElementById('edit_vendor_gst_number').value = btn.getAttribute('data-gst-number') ||
            '';
        document.getElementById('edit_vendor_bank_name').value = btn.getAttribute('data-bank-name') ||
            '';
        document.getElementById('edit_vendor_ifsc_code').value = btn.getAttribute('data-ifsc-code') ||
            '';
        document.getElementById('edit_vendor_account_number').value = btn.getAttribute(
            'data-account-number') || '';
        new bootstrap.Modal(document.getElementById('editVendorModal')).show();
    }, true);
});
</script>
@include('mess.partials.dt-columns-button', ['tableId' => 'vendorsTable'])
@endpush
@endsection