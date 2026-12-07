/*
 * Sargam Android app: native glue for every page shown in the app (docs/mobile-app.md).
 * Loaded by the app's own pages (resources/views/app/partials/head.blade.php) and, in the
 * app only, by existing pages (resources/views/partials/app-chrome.blade.php).
 *
 * The app loads pages from the server, and Android injects window.Capacitor.Plugins.*
 * into each of them, so no bundle is needed. In a normal browser this file only marks
 * the icon font as ready and does nothing else.
 *
 * <script data-base="<site root>/" data-home="<site root>/app">
 */
(function () {
    'use strict';

    var script = document.currentScript;
    var BASE = (script && script.getAttribute('data-base')) || (window.location.origin + '/');
    var HOME = (script && script.getAttribute('data-home')) || new URL('app', BASE).href;
    var Cap = window.Capacitor;
    var isNative = !!(Cap && typeof Cap.isNativePlatform === 'function' && Cap.isNativePlatform());
    var P = (Cap && Cap.Plugins) || {};

    function ready(fn) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
        else fn();
    }

    /** The site URL for a same-site path such as "/app#alerts"; null for anything else. */
    function siteUrl(path) {
        if (typeof path !== 'string' || path.charAt(0) !== '/' || /^\/[\/\\]/.test(path)) return null;
        var url;
        try { url = new URL(path.slice(1), BASE); } catch (e) { return null; }
        return url.origin === new URL(BASE).origin ? url.href : null;
    }

    var api = window.SargamNative = {
        isNative: isNative,
        home: HOME,
        /** Set by a page to handle Back itself (sheet, search, tabs); return true when handled. */
        onBack: null,
        /** Go to a same-site path. The server still checks sign-in and permissions there. */
        open: function (path) {
            var url = siteUrl(path);
            if (url) window.location.assign(url);
            return !!url;
        },
        exit: function () {
            if (P.App) P.App.exitApp();
        },
        /** {version, build} of the installed app, or null in a browser. */
        appInfo: function () {
            return P.App && P.App.getInfo ? P.App.getInfo().catch(function () { return null; }) : Promise.resolve(null);
        },
    };

    // Icons (Material Symbols): shown once the font has loaded, so names never flash as text.
    // Not tied to icons present at load: the app shell draws most of its icons later.
    ready(function () {
        var done = function () { document.documentElement.classList.add('fonts-ready'); };
        if (document.fonts && document.fonts.load) {
            document.fonts.load('24px "Material Symbols Rounded"').then(done, done);
            window.setTimeout(done, 3000);
        } else {
            done();
        }
    });

    if (!isNative) return;

    // The splash stays up until the first page has rendered (capped in capacitor.config.js).
    ready(function () {
        if (P.SplashScreen) P.SplashScreen.hide();
    });

    /** Close whatever overlay a page has open: SweetAlert, Bootstrap modal/offcanvas, <dialog>. */
    function closeOverlay() {
        if (window.Swal && typeof window.Swal.isVisible === 'function' && window.Swal.isVisible()) {
            window.Swal.close();
            return true;
        }
        var el = document.querySelector('.modal.show, .offcanvas.show');
        if (el) {
            var bs = window.bootstrap;
            var Kind = bs && (el.classList.contains('modal') ? bs.Modal : bs.Offcanvas);
            var instance = Kind && Kind.getInstance(el);
            if (instance) { instance.hide(); return true; }
            if (window.jQuery && window.jQuery.fn.modal) { window.jQuery(el).modal('hide'); return true; }
        }
        var dialog = document.querySelector('dialog[open]');
        if (dialog) { dialog.close(); return true; }
        return false;
    }

    /** sargam://open/<path> opens <site>/<path>; any other sargam:// link opens the app home. */
    function openDeepLink(raw) {
        var url;
        try { url = new URL(raw); } catch (e) { return; }
        if (url.protocol !== 'sargam:') return;
        if (url.host !== 'open' || !api.open(url.pathname + url.search + url.hash)) {
            window.location.assign(HOME);
        }
    }

    if (P.App) {
        // Android Back: the page's own handler, then overlays, then history, then app home.
        // Only the home screen itself may leave the app (it asks first).
        P.App.addListener('backButton', function (event) {
            if (typeof api.onBack === 'function' && api.onBack(event)) return;
            if (closeOverlay()) return;
            if (event && event.canGoBack) { window.history.back(); return; }
            window.location.assign(HOME);
        });

        P.App.addListener('appUrlOpen', function (event) { openDeepLink(event && event.url); });

        // A cold start from a link: handled once per app run, not on every page load.
        try {
            if (!window.sessionStorage.getItem('sargam.launchHandled')) {
                window.sessionStorage.setItem('sargam.launchHandled', '1');
                P.App.getLaunchUrl().then(function (result) {
                    if (result && result.url) openDeepLink(result.url);
                }).catch(function () {});
            }
        } catch (e) { /* storage unavailable: skip cold-start links */ }

        // Pages refresh what they show when the app comes back to the foreground.
        P.App.addListener('resume', function () {
            window.dispatchEvent(new CustomEvent('sargam:resume'));
        });
    }
})();
