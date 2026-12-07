@extends('admin.layouts.master')
@section('title', 'Edit Mess Vendor')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Vendor" />

    <form method="POST" action="{{ route('admin.mess.vendors.update', $vendor->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Vendor details</h2>
            @include('mess.vendors._form', ['vendor' => $vendor])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.vendors.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection
