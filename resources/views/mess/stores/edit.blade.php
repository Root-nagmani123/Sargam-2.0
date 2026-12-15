@extends('admin.layouts.master')
@section('title', 'Edit Mess Store')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Store" />

    <form method="POST" action="{{ route('admin.mess.stores.update', $store->id) }}">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Store details</h2>
            <p class="ds-form-help mt-0 mb-3">Store Code: {{ $store->store_code }}</p>
            @include('mess.stores._form', ['store' => $store])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.stores.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection
