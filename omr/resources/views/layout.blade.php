{{--
    Added for Sargam (replaces the OMR app's own shell, sidebar and sign-in box): the OMR pages
    inside Sargam's layout. Pages fill @section('omr_content'). omr-scoped.css styles only what is
    inside .omr-app, so Sargam's header and sidebar keep their look.
--}}
@extends('admin.layouts.master')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<link rel="stylesheet" href="{{ route('admin.coe.omr.asset', 'css/omr-scoped.css') }}?v={{ @filemtime(base_path('omr/public/css/omr-scoped.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="OMR Evaluation" :showBack="false"
                 :items="['Setup', 'COE', 'Result Management', 'OMR Evaluation']">
    </x-breadcrum>

    <nav class="coe-tabs mb-3" aria-label="OMR Evaluation">
        <a href="{{ route('admin.coe.omr.dashboard') }}"
           class="coe-tab {{ request()->routeIs('admin.coe.omr.dashboard') ? 'is-active' : '' }}">Dashboard</a>
        <a href="{{ route('admin.coe.omr.exams.index') }}"
           class="coe-tab {{ request()->routeIs('admin.coe.omr.exams.*', 'admin.coe.omr.sheets.*') && ! request()->routeIs('admin.coe.omr.exams.create') ? 'is-active' : '' }}">Exams &amp; results</a>
        <a href="{{ route('admin.coe.omr.exams.create') }}"
           class="coe-tab {{ request()->routeIs('admin.coe.omr.exams.create') ? 'is-active' : '' }}">New exam</a>
    </nav>

    <div class="omr-app">
        @if (session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
        @if (session('err'))<div class="flash err">{{ session('err') }}</div>@endif
        @if ($errors->any())
            <div class="errors"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        @yield('omr_content')
    </div>
</div>
@endsection
