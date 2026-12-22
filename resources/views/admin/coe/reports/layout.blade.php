@extends('admin.layouts.master')

{{-- COE › Reports shell (Figma "COE Reports"): header card, then the page's @section('report').
     Design only: PDF / Excel / Generate buttons ([data-rep-soon]) say so; Print prints .rep-print. --}}

@section('title', $title)

@push('styles')
<link rel="stylesheet" href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('css/coe-reports.css') }}?v={{ @filemtime(public_path('css/coe-reports.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page coe-rep">
    <x-breadcrum :title="$title" :subtitle="$subtitle" :showBack="false"
                 :items="['Setup', 'COE', 'Reports', $crumb ?? $title]">@yield('header_action')</x-breadcrum>

    @yield('report')
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('click', function (e) {
    if (e.target.closest('[data-rep-print]')) {
        window.print();
    } else if (e.target.closest('[data-rep-soon]')) {
        e.preventDefault();
        var msg = 'This report shows sample data for now. Downloads open once it is connected to live COE results.';
        window.Swal ? Swal.fire({ icon: 'info', title: 'Coming soon', text: msg }) : alert(msg);
    }
});
</script>
@endpush
