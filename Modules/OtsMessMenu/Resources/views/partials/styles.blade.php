@include('admin.layouts.partials.select2-assets')
<link rel="stylesheet" href="{{ asset('css/mess-menu-admin.css') }}?v={{ @filemtime(public_path('css/mess-menu-admin.css')) ?: time() }}">
