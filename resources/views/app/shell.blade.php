<!DOCTYPE html>
<html lang="en" class="admin-force-light">
<head>
    @include('app.partials.head')
    <title>Sargam 2.0</title>
</head>
@php
    $user = Auth::user();
    $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: ($user->name ?? $user->user_name ?? 'User');
    $roleNames = $user->user_category === 'S' ? 'Officer Trainee' : ($user->getRoleNames()->implode(', ') ?: 'Employee');
    // Same gate as the web account menu (admin.layouts.partials.account-menu-items): only offered when it will open.
    $canEditProfile = \App\Http\Middleware\EnsureMemberRecordAccess::ownedMemberPk() !== null
        || \App\Http\Middleware\EnsureMemberPiiAccess::grantsAccess();
    $appUnread = notification()->getUnreadCount((int) ($user->user_id ?? 0), hasRole('Admin') ? 10 : null);
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    // Built here: Blade's @json cannot take a multi-line array.
    $appConfig = [
        'urls' => [
            'home' => route('app.api.home'),
            'cards' => route('admin.dashboard.cards'),
            'modules' => route('app.api.modules'),
            'notifications' => route('app.api.notifications'),
            'markRead' => route('admin.notifications.mark-read-redirect', ['id' => '__ID__']),
            'markAllRead' => route('admin.notifications.mark-all-read'),
            'login' => route('app.login'),
        ],
        'csrf' => csrf_token(),
    ];
@endphp
<body class="sargam-app-chrome app-shell">
<a class="visually-hidden-focusable app-skip" href="#appMain">Skip to content</a>

@include('app.partials.topbar', ['search' => true, 'appUnread' => $appUnread])

<div class="app-banner" id="offlineBanner" role="status" hidden>
    <i class="bi bi-wifi-off" aria-hidden="true"></i>
    <span>You are offline. What you see may be out of date.</span>
</div>
<div class="app-ptr" id="ptr" aria-hidden="true"><i class="bi bi-arrow-clockwise"></i></div>

<main class="app-main" id="appMain">
    {{-- Home: the web dashboard's hero card and stat tiles (admin.dashboard). --}}
    <section class="app-panel" id="panel-home" tabindex="-1" aria-labelledby="homeTitle">
        <div class="card dashboard-hero-card shadow-sm rounded-3 border-0 mb-3">
            <div class="card-body py-3 px-4">
                <p class="text-body-secondary mb-1 small">{{ $greeting }}, <span class="text-primary fw-semibold">{{ $fullName }}</span></p>
                <div class="d-flex align-items-end justify-content-between gap-2">
                    <h1 class="h3 fw-bold text-dark mb-0" id="homeTitle">Dashboard</h1>
                    <div class="lh-sm text-end flex-none">
                        <div class="text-primary fw-bold tabular-nums lh-1 fs-5" id="appClock">{{ now()->format('H:i') }}</div>
                        <small class="text-body-secondary">{{ now()->format('l, d F Y') }}</small>
                    </div>
                </div>
                <div id="homeHero" aria-live="polite"></div>
            </div>
        </div>
        <div class="app-chips" id="moduleChips" role="group" aria-label="Choose a dashboard" hidden></div>
        <div id="homeBody" aria-live="polite" aria-busy="true"></div>
    </section>

    <section class="app-panel" id="panel-modules" tabindex="-1" aria-labelledby="modulesTitle" hidden>
        <div class="card dashboard-hero-card shadow-sm rounded-3 border-0 mb-3">
            <div class="card-body py-3 px-4">
                <p class="text-body-secondary mb-1 small">Everything you can open</p>
                <h1 class="h3 fw-bold text-dark mb-3" id="modulesTitle">Modules</h1>
                <div class="app-search" role="search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <label class="visually-hidden" for="moduleSearch">Search modules</label>
                    <input type="search" class="form-control" id="moduleSearch" placeholder="Search modules" autocomplete="off" enterkeyhint="search">
                    <button type="button" class="btn btn-link app-search__clear" id="moduleSearchClear" aria-label="Clear search" hidden>
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>
        <div id="modulesBody" aria-live="polite"></div>
    </section>

    <section class="app-panel" id="panel-alerts" tabindex="-1" aria-labelledby="alertsTitle" hidden>
        <div class="card dashboard-hero-card shadow-sm rounded-3 border-0 mb-3">
            <div class="card-body py-3 px-4 d-flex align-items-end justify-content-between gap-2">
                <div>
                    <p class="text-body-secondary mb-1 small" id="alertsSummary">Notifications</p>
                    <h1 class="h3 fw-bold text-dark mb-0" id="alertsTitle">Notifications</h1>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="markAllRead" hidden>
                    <i class="bi bi-check2-all" aria-hidden="true"></i> Mark all read
                </button>
            </div>
        </div>
        <div id="alertsBody" aria-live="polite"></div>
    </section>

    <section class="app-panel" id="panel-profile" tabindex="-1" aria-labelledby="profileTitle" hidden>
        <div class="card dashboard-hero-card shadow-sm rounded-3 border-0 mb-3">
            <div class="card-body py-3 px-4 d-flex align-items-center gap-3">
                <img class="app-avatar" src="{{ get_profile_pic() }}" alt=""
                    onerror="this.onerror=null;this.src='{{ asset('images/dummypic.jpeg') }}';">
                <div class="min-w-0">
                    <h1 class="h4 fw-bold text-dark mb-1 text-truncate" id="profileTitle">{{ $fullName }}</h1>
                    <p class="text-body-secondary small mb-0">{{ $roleNames }}</p>
                </div>
            </div>
        </div>

        <h2 class="app-section-title">Account</h2>
        <div class="card shadow-sm rounded-3 border-0 mb-3">
            <div class="list-group list-group-flush rounded-3">
                @if ($canEditProfile)
                <a class="list-group-item list-group-item-action app-row" href="{{ route('member.profile.edit', $user->user_id ?? 0) }}">
                    <i class="bi bi-person-gear app-row__icon" aria-hidden="true"></i><span class="app-row__title">Edit profile</span><i class="bi bi-chevron-right app-row__chevron" aria-hidden="true"></i>
                </a>
                @endif
                <a class="list-group-item list-group-item-action app-row" href="{{ route('admin.password.change_password') }}">
                    <i class="bi bi-key app-row__icon" aria-hidden="true"></i><span class="app-row__title">Change password</span><i class="bi bi-chevron-right app-row__chevron" aria-hidden="true"></i>
                </a>
                <a class="list-group-item list-group-item-action app-row" href="{{ route('account-deletion.index') }}">
                    <i class="bi bi-person-dash app-row__icon" aria-hidden="true"></i><span class="app-row__title">Account deletion</span><i class="bi bi-chevron-right app-row__chevron" aria-hidden="true"></i>
                </a>
            </div>
        </div>

        <h2 class="app-section-title">Help</h2>
        <div class="card shadow-sm rounded-3 border-0 mb-3">
            <div class="list-group list-group-flush rounded-3">
                <a class="list-group-item list-group-item-action app-row" href="{{ route('support') }}">
                    <i class="bi bi-headset app-row__icon" aria-hidden="true"></i><span class="app-row__title">Support</span><i class="bi bi-chevron-right app-row__chevron" aria-hidden="true"></i>
                </a>
                <a class="list-group-item list-group-item-action app-row" href="{{ route('privacy-policy') }}">
                    <i class="bi bi-file-earmark-lock app-row__icon" aria-hidden="true"></i><span class="app-row__title">Privacy policy</span><i class="bi bi-chevron-right app-row__chevron" aria-hidden="true"></i>
                </a>
            </div>
        </div>

        <form action="{{ route('logout') }}" method="POST" id="logoutForm" class="mb-3">
            @csrf
            <button type="submit" class="btn btn-outline-danger w-100 app-signout">
                <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Sign out</span>
            </button>
        </form>
        <p class="app-footnote" id="appVersion">Sargam 2.0 · LBSNAA</p>
    </section>
</main>

@include('app.partials.tabbar', ['active' => 'home', 'appUnread' => $appUnread])

<div class="app-toast" id="toast" role="status" aria-live="polite" aria-atomic="true"></div>

<dialog class="app-sheet" id="exitSheet" aria-labelledby="exitTitle" aria-describedby="exitText">
    <h2 class="h5 fw-bold mb-1" id="exitTitle">Exit Sargam?</h2>
    <p class="text-body-secondary mb-4" id="exitText">You will stay signed in.</p>
    <div class="app-sheet__actions">
        <button type="button" class="btn btn-outline-primary" id="exitCancel">Cancel</button>
        <button type="button" class="btn btn-primary" id="exitConfirm">Exit</button>
    </div>
</dialog>

<script>
    window.SARGAM_APP = @json($appConfig);
</script>
<script src="{{ asset('js/app-shell.js') }}?v={{ filemtime(public_path('js/app-shell.js')) }}"></script>
</body>
</html>
