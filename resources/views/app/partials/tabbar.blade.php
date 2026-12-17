{{--
    The app's bottom bar (public/css/app-chrome.css), on every page in the app. Home is the web
    dashboard (admin.dashboard); the other tabs link into the app shell, where
    public/js/app-shell.js switches them without reloading.
      $active   home|modules|alerts|profile|null   the current tab (null on an existing page)
--}}
@php
    $appUnread = (int) ($appUnread ?? 0);
    $appTabs = [
        'home' => ['Home', 'bi-house', 'bi-house-fill'],
        'modules' => ['Modules', 'bi-grid', 'bi-grid-fill'],
        'alerts' => ['Alerts', 'bi-bell', 'bi-bell-fill'],
        'profile' => ['Profile', 'bi-person', 'bi-person-fill'],
    ];
@endphp
<nav class="app-tabbar" aria-label="Main">
    @foreach ($appTabs as $tab => [$label, $icon, $iconActive])
    <a class="app-tabbar__item" href="{{ $tab === 'home' ? route('admin.dashboard') : route('app.home').'#'.$tab }}" data-tab="{{ $tab }}"
        data-icon="{{ $icon }}" data-icon-active="{{ $iconActive }}"
        @if (($active ?? null) === $tab) aria-current="page" @endif>
        <i class="bi {{ ($active ?? null) === $tab ? $iconActive : $icon }}" aria-hidden="true"></i>
        <span>{{ $label }}</span>
        @if ($tab === 'alerts')
        <span class="app-badge" data-unread-badge @if (! $appUnread) hidden @endif>{{ $appUnread > 99 ? '99+' : $appUnread }}</span>
        @endif
    </a>
    @endforeach
</nav>
