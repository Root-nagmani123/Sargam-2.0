@extends('admin.layouts.master')
@section('title', 'Add Client Type')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Add Client Type" />

    <form method="POST" action="{{ route('admin.mess.client-types.store') }}">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Client type details</h2>
            @include('mess.client-types._form', ['clientType' => null])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.client-types.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>
@endsection
