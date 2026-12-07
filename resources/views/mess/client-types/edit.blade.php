@extends('admin.layouts.master')
@section('title', 'Edit Client Type')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Client Type" />

    <form method="POST" action="{{ route('admin.mess.client-types.update', $clientType->id) }}">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Client type details</h2>
            @include('mess.client-types._form', ['clientType' => $clientType])
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.client-types.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection
