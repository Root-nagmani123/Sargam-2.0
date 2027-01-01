{{--
    Android app only (App\Support\SargamApp): an existing page shown inside the app.

    The web header, sidebar and mobile tab bar are hidden by the layout (the same rules as
    ?embed=1, admin.layouts.master); the layout puts the app's own bars in their place
    (app.partials.topbar with Back and the page title, app.partials.tabbar), the same bars
    the app's own screens use. public/js/app-native.js handles the phone's Back button, the
    splash screen and deep links. Include in <head>, after app-file-links.
--}}
<link rel="stylesheet" href="{{ asset('css/app-chrome.css') }}?v={{ filemtime(public_path('css/app-chrome.css')) }}">
<script src="{{ asset('js/app-native.js') }}?v={{ filemtime(public_path('js/app-native.js')) }}"
    data-base="{{ url('/') }}/" data-home="{{ route('admin.dashboard') }}"
    @auth data-push="{{ route('app.api.push-token') }}" @endauth></script>
<script>
    // List tables the app shows as labelled cards (table-stack.js reads this; the web stacks
    // .programme-dt-table only). Calendars and DataTables' header clones are excluded there.
    window.DS_STACK_SELECTOR = 'table.table, table.dataTable';

    // The top bar's Back: the previous page, or the app home when there is none.
    document.addEventListener('click', function (event) {
        if (!event.target.closest('[data-app-back]')) return;
        if (window.history.length > 1) window.history.back();
        else window.location.assign(@json(route('admin.dashboard')));
    });
</script>
