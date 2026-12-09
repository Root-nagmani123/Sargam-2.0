@extends('admin.layouts.master')
@section('title', 'Create Quick Link')
@section('setup_content')
    <div class="container-fluid">
        <x-breadcrum title="Create Quick Link" :showBack="true" :backUrl="route('admin.setup.quick_links.index')" />

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Link details</h2>
            @include('admin.setup.quick_links._form', ['inModal' => false])
        </div>
    </div>
@endsection
