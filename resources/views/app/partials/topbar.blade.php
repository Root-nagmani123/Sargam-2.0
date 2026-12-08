{{--
    The app's top bar (public/css/app-chrome.css), on the app's own screens and on every existing
    page shown in the app. Without $title: the web header's brand (emblem | Sargam 2.0).
    With $title: Back, the page title and Home, so an inner page always has a way back.
      $title   string|null   page title (inner pages)
      $search  bool          show the Search button (the app's tabs): opens Modules with its search box
--}}
@php
    $appUnread = (int) ($appUnread ?? notification()->getUnreadCount((int) (Auth::user()->user_id ?? 0), hasRole('Admin') ? 10 : null));
@endphp
<header class="app-topbar" role="banner">
    @isset($title)
    <button type="button" class="app-topbar__btn" data-app-back aria-label="Back"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
    <h1 class="app-topbar__title" data-app-title>{{ $title }}</h1>
    @else
    <a class="app-topbar__brand" href="{{ route('admin.dashboard') }}" aria-label="Sargam 2.0, home">
        <img class="app-topbar__emblem" src="{{ asset('images/ashoka.webp') }}" alt="">
        <span class="app-topbar__divider" aria-hidden="true"></span>
        <img class="app-topbar__logo" src="{{ asset('admin_assets/images/logos/logo.svg') }}" alt="">
    </a>
    <span class="app-topbar__spacer"></span>
    @endisset
    @if ($search ?? false)
    <a class="app-topbar__btn" id="searchBtn" href="{{ route('app.home') }}#search" aria-label="Search modules"><i class="bi bi-search" aria-hidden="true"></i></a>
    @endif
    <a class="app-topbar__btn" id="bellBtn" href="{{ route('app.home') }}#alerts"
        aria-label="{{ $appUnread ? "Notifications, {$appUnread} unread" : 'Notifications' }}">
        <i class="bi bi-bell" aria-hidden="true"></i>
        <span class="app-badge" data-unread-badge @if (! $appUnread) hidden @endif>{{ $appUnread > 99 ? '99+' : $appUnread }}</span>
    </a>
    @isset($title)
    <a class="app-topbar__btn" href="{{ route('admin.dashboard') }}" aria-label="Home"><i class="bi bi-house" aria-hidden="true"></i></a>
    @endisset
</header>
