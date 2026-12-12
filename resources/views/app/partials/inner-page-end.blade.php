{{--
    Android app only: the end of an existing page shown in the app (admin.layouts.master,
    admin.layouts.timetable). The app's bottom bar ($appTab lights a tab: 'home' on the
    dashboard, which is the app's Home), then the app's page layer, last so it
    follows every page's own CSS: public/css/app-pages.css and public/js/app-pages.js, with
    table-stack.js for layouts whose footer does not load it (it runs once per page).
--}}
@include('app.partials.tabbar', ['active' => $appTab ?? null, 'appUnread' => $appUnread ?? 0])
<link rel="stylesheet" href="{{ asset('css/app-pages.css') }}?v={{ filemtime(public_path('css/app-pages.css')) }}">
<script src="{{ asset('js/table-stack.js') }}?v={{ filemtime(public_path('js/table-stack.js')) }}"></script>
<script src="{{ asset('js/app-pages.js') }}?v={{ filemtime(public_path('js/app-pages.js')) }}"></script>
