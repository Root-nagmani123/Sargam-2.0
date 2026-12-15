@extends('admin.layouts.master')
@section('title', 'Add Sub Store')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Add Sub Store" />

    <form method="POST" action="{{ route('admin.mess.sub-stores.store') }}">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Sub store details</h2>
            @include('mess.sub-stores._form', ['subStore' => null])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.sub-stores.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>
@endsection
