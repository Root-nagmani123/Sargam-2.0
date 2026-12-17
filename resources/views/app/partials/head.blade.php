{{-- <head> of the Android app's own pages (app.login, app.shell). They load the web's own fonts,
     theme and dashboard styles (as admin.layouts.pre_header and admin.dashboard do), so they look
     like the pages the app opens; then the app's bars (app-chrome.css) and screens (app-shell.css).
     viewport-fit=cover: the app draws edge to edge and pads with the safe-area insets. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#ffffff">
<meta name="color-scheme" content="light">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="{{ asset('admin_assets/images/logos/favicon.ico') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<x-fonts-sargam />
<link rel="stylesheet" href="{{ asset('admin_assets/css/styles.css') }}">
<link rel="stylesheet" href="{{ asset('css/custom.css') }}?v={{ @filemtime(public_path('css/custom.css')) }}">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="{{ asset('admin_assets/css/material-icons-local.css') }}">
<link rel="stylesheet" href="{{ asset('css/sargam-app.css') }}?v={{ @filemtime(public_path('css/sargam-app.css')) }}">
<link rel="stylesheet" href="{{ asset('css/dashboard-stat-cards.css') }}?v={{ @filemtime(public_path('css/dashboard-stat-cards.css')) }}">
<link rel="stylesheet" href="{{ asset('css/dashboard-main.css') }}?v={{ @filemtime(public_path('css/dashboard-main.css')) }}">
<link rel="stylesheet" href="{{ asset('css/app-chrome.css') }}?v={{ filemtime(public_path('css/app-chrome.css')) }}">
<link rel="stylesheet" href="{{ asset('css/app-shell.css') }}?v={{ filemtime(public_path('css/app-shell.css')) }}">
<script src="{{ asset('js/app-native.js') }}?v={{ filemtime(public_path('js/app-native.js')) }}"
    data-base="{{ url('/') }}/" data-home="{{ route('admin.dashboard') }}"
    @auth data-push="{{ route('app.api.push-token') }}" @endauth></script>
