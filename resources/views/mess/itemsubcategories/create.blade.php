@extends('admin.layouts.master')
@section('title', 'Add Subcategory Item')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Add Subcategory Item" />

    <form method="POST" action="{{ route('admin.mess.itemsubcategories.store') }}" id="createItemSubcategoryPageForm">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Item details</h2>
            @include('mess.itemsubcategories._form', ['itemsubcategory' => null, 'categories' => $categories])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.itemsubcategories.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit" id="createItemSubcategoryPageSubmitBtn">Save</button>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('createItemSubcategoryPageForm');
    var btn = document.getElementById('createItemSubcategoryPageSubmitBtn');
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
