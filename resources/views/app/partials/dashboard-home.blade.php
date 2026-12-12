{{--
    Android app only: the web dashboard (admin.dashboard) is the app's Home tab (docs/mobile-app.md),
    so the app shows every card and panel the web does. This adds what the app needs on top:
      - module chips in place of the web header's module tabs, which the app hides;
      - the phone's Back button: a module dashboard goes back to Home, Home asks before leaving the app
        (an open pop-up is closed first, by public/js/app-native.js);
      - a fresh page when the app returns to the foreground after a while, as the figures may have moved.
    Included by admin.dashboard under its hero card.
      $modules   Collection of SidebarCategory   UserController::appDashboardModules()
      $current   ?SidebarCategory                the module shown
--}}
@if ($modules->count() > 1)
<nav class="app-chips" aria-label="Choose a dashboard">
    @foreach ($modules as $m)
    @php $isCurrent = $current && $m->id === $current->id; @endphp
    <a class="btn btn-sm {{ $isCurrent ? 'btn-primary' : 'btn-outline-primary' }}"
        href="{{ $m->slug === 'home' ? route('admin.dashboard') : route('admin.dashboard', ['category' => $m->id]) }}"
        @if ($isCurrent) aria-current="page" @endif>{{ $m->name }}</a>
    @endforeach
</nav>
@endif

<dialog class="app-sheet" id="appExitSheet" aria-labelledby="appExitTitle" aria-describedby="appExitText">
    <h2 class="h5 fw-bold mb-1" id="appExitTitle">Exit Sargam?</h2>
    <p class="text-body-secondary mb-4" id="appExitText">You will stay signed in.</p>
    <div class="app-sheet__actions">
        <button type="button" class="btn btn-outline-primary" id="appExitCancel">Cancel</button>
        <button type="button" class="btn btn-primary" id="appExitConfirm">Exit</button>
    </div>
</dialog>

<script>
    (function () {
        'use strict';
        var native = window.SargamNative;
        if (!native) { return; }
        var sheet = document.getElementById('appExitSheet');
        var homeUrl = @json(route('admin.dashboard'));
        var onHome = @json(! $current || $current->slug === 'home');
        var openedAt = Date.now();

        document.getElementById('appExitCancel').addEventListener('click', function () { sheet.close(); });
        document.getElementById('appExitConfirm').addEventListener('click', function () { native.exit(); });

        function overlayOpen() {
            return !!document.querySelector('.modal.show, .offcanvas.show, dialog[open], .bday-celebration:not([hidden])')
                || !!(window.Swal && typeof window.Swal.isVisible === 'function' && window.Swal.isVisible());
        }

        // Runs before app-native.js's own Back handling; false hands the press back to it (closes the overlay).
        native.onBack = function () {
            if (overlayOpen()) {
                var party = document.querySelector('.bday-celebration:not([hidden]) .bday-celebration__skip');
                if (party) { party.click(); return true; }
                return false;
            }
            if (!onHome) { window.location.replace(homeUrl); return true; }
            if (typeof sheet.showModal === 'function') { sheet.showModal(); } else { native.exit(); }
            return true;
        };

        // Back in the foreground after five minutes or more: reload, so figures and panels are current.
        window.addEventListener('sargam:resume', function () {
            if (Date.now() - openedAt >= 5 * 60 * 1000 && !overlayOpen()) { window.location.reload(); }
        });
    })();
</script>
