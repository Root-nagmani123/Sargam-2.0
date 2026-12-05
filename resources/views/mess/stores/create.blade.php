@extends('admin.layouts.master')
@section('title', 'Add Mess Store')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Add Store" />

    <form method="POST" action="{{ route('admin.mess.stores.store') }}">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Store details</h2>
            @include('mess.stores._form', ['store' => null])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.stores.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>
@endsection
