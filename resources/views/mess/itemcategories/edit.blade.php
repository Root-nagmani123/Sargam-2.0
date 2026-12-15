@extends('admin.layouts.master')
@section('title', 'Edit Item Category')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Item Category" />

    <form method="POST" action="{{ route('admin.mess.itemcategories.update', $itemcategory->id) }}">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Category details</h2>
            @include('mess.itemcategories._form', ['itemcategory' => $itemcategory])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.itemcategories.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection
