@extends('admin.layouts.master')
@section('title', 'Add Item Category')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Add Item Category" />

    <form method="POST" action="{{ route('admin.mess.itemcategories.store') }}">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Category details</h2>
            @include('mess.itemcategories._form', ['itemcategory' => null])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.itemcategories.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>
@endsection
