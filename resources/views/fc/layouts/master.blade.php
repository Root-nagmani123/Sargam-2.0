<!doctype html>
<html lang="en">
@php
    // The Android app (App\Support\SargamApp), signed in: the app's own bars around the page.
    $sargamAppChrome = \App\Support\SargamApp::isApp() && Auth::check() && request()->query('embed') !== '1';
@endphp

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') {{ env('APP_TITLE_SUFFIX') }}</title>
    {{-- Point link-preview crawlers (RCS/Google Messages, WhatsApp, email clients) at a
         1x1 transparent placeholder so they don't fall back to scraping the page's own
         <img> tags — on some FC pages that would be the coordinator's signature. --}}
    <meta property="og:image" content="{{ asset('images/blank.png') }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:image" content="{{ asset('images/blank.png') }}">
    @include('fc.layouts.pre_header')
    @include('partials.app-file-links')
    @includeWhen($sargamAppChrome, 'partials.app-chrome')
    @stack('styles')
</head>

<body @class(['sargam-app-chrome app-standalone' => $sargamAppChrome])>
    @if ($sargamAppChrome)
    @php $appUnread = notification()->getUnreadCount((int) (Auth::user()->user_id ?? 0), hasRole('Admin') ? 10 : null); @endphp
    @include('app.partials.topbar', ['title' => trim(\Illuminate\Support\Str::before($__env->yieldContent('title'), '|')) ?: 'Foundation Course', 'appUnread' => $appUnread])
    @endif
    @include('fc.layouts.header')
    @yield('content')
    @include('fc.layouts.footer')
    @stack('scripts')
    @includeWhen($sargamAppChrome, 'app.partials.inner-page-end', ['appUnread' => $appUnread ?? 0])

</body>

</html>
