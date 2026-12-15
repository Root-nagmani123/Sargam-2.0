@extends('admin.layouts.master')
@section('title', 'Add Mess Vendor')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Add Vendor" />

    <form method="POST" action="{{ route('admin.mess.vendors.store') }}" enctype="multipart/form-data" id="createVendorPageForm">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Vendor details</h2>
            @include('mess.vendors._form', ['vendor' => null])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.vendors.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit" id="createVendorPageSubmitBtn">Save</button>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('createVendorPageForm');
    var btn = document.getElementById('createVendorPageSubmitBtn');
    if (form && btn) {
        form.addEventListener('submit', function() {
            if (form.checkValidity() && !btn.disabled) {
                btn.disabled = true;
                btn.textContent = 'Saving...';
            }
        });
    }
});
</script>
@endpush
