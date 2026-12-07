{{--
    Android app only: open files, exports and print views in the phone's browser
    through a short-lived link, so they download instead of landing on the login
    page. The app hands every new window (target="_blank", window.open) to the
    phone's browser, which has no Sargam session. See App\Support\FileLink.

    Include in <head> of every layout that shows authenticated pages.
--}}
@auth
@if (\App\Support\FileLink::isAppWebView(request()))
<script>
(function () {
    'use strict';
    var PATTERN = new RegExp(@json(\App\Support\FileLink::PATTERN), 'i');
    var ENDPOINT = @json(route('file-link.store'));
    var CSRF = @json(csrf_token());
    var nativeOpen = window.open.bind(window);

    /** Same-site file / export / print URL, without its #fragment; null otherwise. */
    function fileUrl(raw) {
        if (!raw) return null;
        var u;
        try { u = new URL(String(raw), window.location.href); } catch (e) { return null; }
        if (u.origin !== window.location.origin || !PATTERN.test(u.pathname + u.search)) return null;
        u.hash = '';
        return u.href;
    }

    // The request finishes well inside the few seconds Chrome keeps the tap's
    // permission to open a window, so the open below is not blocked as a popup.
    function openInBrowser(url) {
        fetch(ENDPOINT, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ url: url })
        })
            .then(function (r) { if (!r.ok) throw new Error('file-link ' + r.status); return r.json(); })
            .then(function (d) { nativeOpen(d.url, '_blank'); })
            .catch(function () { nativeOpen(url, '_blank'); });
    }

    // Callers test the return value (`if (!w) location.href = url`), so hand back a
    // harmless stand-in for the window the browser opens.
    function stubWindow() {
        var noop = function () {};
        return { closed: false, opener: null, close: noop, focus: noop, blur: noop, print: noop };
    }

    window.open = function (url, target) {
        var t = String(target || '_blank').toLowerCase();
        var link = (t === '_self' || t === '_parent' || t === '_top') ? null : fileUrl(url);
        if (!link) return nativeOpen.apply(null, arguments);
        openInBrowser(link);
        return stubWindow();
    };

    // Bubble phase on window, so a page's own click handler runs first and can
    // still cancel the link.
    window.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!a) return;
        if ((a.getAttribute('target') || '').toLowerCase() !== '_blank' && !a.hasAttribute('download')) return;
        var link = fileUrl(a.href);
        if (!link) return;
        e.preventDefault();
        openInBrowser(link);
    });
})();
</script>
@endif
@endauth
