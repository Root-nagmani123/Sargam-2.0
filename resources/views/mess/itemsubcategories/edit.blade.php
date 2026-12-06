@extends('admin.layouts.master')
@section('title', 'Edit Subcategory Item')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Subcategory Item" />

    <form method="POST" action="{{ route('admin.mess.itemsubcategories.update', $itemsubcategory->id) }}">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Item details</h2>
            <p class="ds-form-help mt-0 mb-3">Item Code: {{ $itemsubcategory->item_code }}</p>
            @include('mess.itemsubcategories._form', ['itemsubcategory' => $itemsubcategory, 'categories' => $categories])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.itemsubcategories.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection
