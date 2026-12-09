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
        /**
         * Save a same-site file to the phone's Downloads (MainActivity's Sargam plugin):
         * resolves {uri, name, mimeType}. Null when this app build cannot (an older APK);
         * the promise rejects with code UNAVAILABLE below Android 10.
         */
        download: function (url) {
            return P.Sargam && P.Sargam.download ? P.Sargam.download({ url: url }) : null;
        },
        /** Open a file download() saved, in the phone's app for its type. */
        openDownload: function (file) {
            return P.Sargam.open({ uri: file.uri, mimeType: file.mimeType || '*/*' });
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

    // Push notifications (App\Services\PushService). Only in a build with a Firebase
    // config: without one, registering would fail natively.
    var PUSH_ENDPOINT = script && script.getAttribute('data-push');
    if (P.PushNotifications && P.Sargam && P.Sargam.pushAvailable) {
        P.Sargam.pushAvailable().then(function (result) {
            if (!result || !result.available) return;

            // A tapped push opens the notification's page and marks it read, as the bell does;
            // else its route (the Alerts tab). A cold start delivers the tap here too.
            P.PushNotifications.addListener('pushNotificationActionPerformed', function (action) {
                var data = (action && action.notification && action.notification.data) || {};
                var fallback = function () { if (!api.open(data.route)) window.location.assign(HOME); };
                var meta = document.querySelector('meta[name="csrf-token"]');
                if (!/^\d+$/.test(data.notification_id || '') || !meta) { fallback(); return; }

                fetch(new URL('admin/notifications/mark-read-redirect/' + data.notification_id, BASE).href, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': meta.content, 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(function (r) { return r.json(); })
                    // Not this user's notification (404) still answers with a page: the dashboard.
                    .then(function (d) { if (d && d.redirect_url) window.location.assign(d.redirect_url); else fallback(); })
                    .catch(fallback);
            });
            // In the foreground Android shows nothing: pages refresh as on resume.
            P.PushNotifications.addListener('pushNotificationReceived', function () {
                window.dispatchEvent(new CustomEvent('sargam:resume'));
            });

            if (PUSH_ENDPOINT) registerPush();
        }).catch(function () {});
    }

    /** Ask once (Android 13+ shows the permission prompt), then hand this phone's token to the server. */
    function registerPush() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var csrf = meta ? meta.content : '';
        // Once per sign-in: the CSRF token changes when the session does.
        var key = 'sargam.push:' + csrf;
        try {
            if (window.sessionStorage.getItem(key)) return;
            window.sessionStorage.setItem(key, '1');
        } catch (e) { /* storage unavailable: register on every page, which is harmless */ }

        P.PushNotifications.addListener('registration', function (t) {
            fetch(PUSH_ENDPOINT, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ push_token: t && t.value }),
            }).catch(function () {});
        });
        P.PushNotifications.checkPermissions().then(function (status) {
            return /^prompt/.test(status.receive) ? P.PushNotifications.requestPermissions() : status;
        }).then(function (status) {
            if (status.receive === 'granted') return P.PushNotifications.register();
        }).catch(function () {});
    }
})();
