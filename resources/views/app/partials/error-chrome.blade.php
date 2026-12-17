{{--
    Android app only: the app's bars on a standalone error page (resources/views/errors/*), so a
    403 or 404 reached from the app still has Back, Home and the bottom bar. Include right after
    <body>. Touches neither the database nor the session (a 500 may mean either is down): the
    unread count is not shown here.
      $title   the error's name, for the top bar
--}}
@if (\App\Support\SargamApp::isApp())
<script>document.body.classList.add('sargam-app-chrome'); window.SARGAM_NO_RESTORE = true; /* never reopen an error page (app-native.js) */</script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
@include('partials.app-chrome')
<style>
    /* The error page centres its card in the body: the bars sit over it, fixed. */
    body.sargam-app-chrome { padding-top: 60px !important; }
    body.sargam-app-chrome .app-topbar { position: fixed; left: 0; right: 0; top: 0; }
</style>
@include('app.partials.topbar', ['title' => $title ?? 'Sargam', 'appUnread' => 0])
@include('app.partials.tabbar', ['active' => null, 'appUnread' => 0])
@endif
