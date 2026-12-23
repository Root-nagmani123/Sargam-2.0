@extends('admin.layouts.master')

{{-- COE › Medal & Prize Management shell: header card, then @section('page'); dialogs in @section('modals').
     Design only (Figma sample data): actions that would save / send / download ([data-rep-soon]) say so;
     Print prints .rep-print (coe-reports.css). Reuses the COE Reports cards, chips, filters and tables. --}}

@section('title', $title)

@push('styles')
<link rel="stylesheet" href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('css/coe-reports.css') }}?v={{ @filemtime(public_path('css/coe-reports.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('css/coe-medal-prize.css') }}?v={{ @filemtime(public_path('css/coe-medal-prize.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page coe-rep coe-mp">
    <x-breadcrum :title="$title" :subtitle="$subtitle" :showBack="false"
                 :items="['Setup', 'COE', 'Medal & Prize Management', $crumb ?? $title]">@yield('header_action')</x-breadcrum>

    @yield('page')
</div>

@yield('modals')
@endsection

@push('scripts')
<script>
document.addEventListener('click', function (e) {
    var el;
    if (e.target.closest('[data-rep-print]')) {
        window.print();
    } else if ((el = e.target.closest('[data-rep-soon]'))) {
        e.preventDefault();
        var msg = 'This page shows sample data for now. Saving, sending and downloads open once Medal & Prize Management is connected to live COE results.';
        window.Swal ? Swal.fire({ icon: 'info', title: 'Coming soon', text: msg }) : alert(msg);
    } else if ((el = e.target.closest('[data-mp-filter]'))) {
        // Tabs over a table: show the rows whose data-by matches ('' = all).
        e.preventDefault();
        var by = el.getAttribute('data-mp-filter');
        el.parentNode.querySelectorAll('[data-mp-filter]').forEach(function (t) {
            t.classList.toggle('is-active', t === el);
        });
        document.querySelectorAll(el.parentNode.getAttribute('data-mp-rows')).forEach(function (row) {
            row.classList.toggle('d-none', by !== '' && row.getAttribute('data-by') !== by);
        });
    }
});
</script>
@endpush
