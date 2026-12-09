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

    // Android's font size: the WebView scales every font by it, but not boxes sized in px or em
    // (em resolves against the unscaled size). CSS reads the factor as var(--app-text-zoom).
    (function () {
        var probe = document.createElement('span');
        probe.style.cssText = 'position:absolute;visibility:hidden;font-size:100px';
        document.documentElement.appendChild(probe);
        var zoom = parseFloat(window.getComputedStyle(probe).fontSize) / 100;
        probe.remove();
        document.documentElement.style.setProperty('--app-text-zoom', zoom > 0 ? String(zoom) : '1');
    })();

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
            // Not on a page that is already redirecting (the /app entry sends Home on): the start-up
            // would be marked handled there and lost when that page is replaced.
            if (!window.SARGAM_REDIRECTING && !window.sessionStorage.getItem('sargam.launchHandled')) {
                window.sessionStorage.setItem('sargam.launchHandled', '1');
                P.App.getLaunchUrl().then(function (result) {
                    if (result && result.url) openDeepLink(result.url);
                    else restoreLastPage();
                }).catch(function () {});
            }
        } catch (e) { /* storage unavailable: skip cold-start links */ }

        // Pages refresh what they show when the app comes back to the foreground.
        // After the CSRF token is current (renewCsrf), so the page's own requests reuse that session.
        P.App.addListener('resume', function () {
            renewCsrf().then(function () { window.dispatchEvent(new CustomEvent('sargam:resume')); });
        });
    }

    // Android often closes an app in the background (the camera, another app, low memory); the
    // next start then begins at Home. Within an hour it reopens the page the user was on instead.
    // Only signed-in pages (data-push is rendered @auth), not error pages or the file viewer's
    // frame; the sign-in page forgets it, so the next person never lands on someone else's page.
    var LAST_PAGE = 'sargam.lastPage';
    var RESTORE_MINUTES = 60;
    var pushTapped = false;
    var signedIn = !!(script && script.hasAttribute('data-push'));
    var lastPage = null;   // read before this page records itself: on a cold start this page is Home
    try {
        lastPage = JSON.parse(window.localStorage.getItem(LAST_PAGE) || 'null');
        if (window.top === window && !window.SARGAM_NO_RESTORE) {
            if (!signedIn) window.localStorage.removeItem(LAST_PAGE);
            else {
                var remember = function () {
                    window.localStorage.setItem(LAST_PAGE, JSON.stringify({ url: window.location.href, at: Date.now() }));
                };
                remember();
                // The time it was left, not opened: the clock starts when the app goes to the background.
                document.addEventListener('visibilitychange', function () { if (document.hidden) remember(); });
            }
        }
    } catch (e) { /* storage unavailable: always start at Home */ }

    /** A cold start landed on Home (the dashboard): go back to the last page if it is recent. */
    function restoreLastPage() {
        // A tapped notification also starts the app, and wins (its listener may run a moment later).
        window.setTimeout(function () {
            if (pushTapped || !signedIn) return;
            var last = lastPage;
            var home = new URL(HOME, BASE);
            var here = new URL(window.location.href);
            if (!last || !last.url || Date.now() - last.at > RESTORE_MINUTES * 60000) return;
            if (here.pathname !== home.pathname || here.search) return;   // not Home: the user is already somewhere
            var saved = new URL(last.url, BASE);
            var url = siteUrl(saved.pathname + saved.search + saved.hash);   // same site only
            if (url && url !== here.href) window.location.replace(url);
        }, 500);
    }

    // A page kept open while its session ended (the remembered sign-in then starts a new one)
    // still holds the old CSRF token: its next form or AJAX post would fail with 419 Page
    // Expired. Back in the foreground, take the session's current token everywhere a page keeps
    // it. It runs before the page's own resume requests: run together, each would start its own
    // session and the token could belong to one the cookie no longer names. At most 3 s.
    function renewCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (!meta) return Promise.resolve();
        var renew = fetch(new URL('app/api/csrf', BASE).href, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d || !d.token || d.token === meta.content) return;
                meta.content = d.token;
                document.querySelectorAll('input[name="_token"]').forEach(function (input) { input.value = d.token; });
                var jq = window.jQuery;
                if (jq && jq.ajaxSettings && jq.ajaxSettings.headers && jq.ajaxSettings.headers['X-CSRF-TOKEN']) {
                    jq.ajaxSettings.headers['X-CSRF-TOKEN'] = d.token;
                }
            })
            .catch(function () {});
        return Promise.race([renew, new Promise(function (done) { window.setTimeout(done, 3000); })]);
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
                pushTapped = true;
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

            if (PUSH_ENDPOINT) {
                registerPush(false);
                // Notifications turned on in Android's settings while away: register on return.
                if (P.App) P.App.addListener('resume', function () { registerPush(false); });
            }
        }).catch(function () {});
    }

    // Profile's Notifications row (app-shell.js). Null: this build has no push.
    api.pushStatus = function () {
        if (!PUSH_ENDPOINT || !P.PushNotifications || !P.Sargam || !P.Sargam.notificationsEnabled) return Promise.resolve(null);
        return P.Sargam.pushAvailable().then(function (r) {
            if (!r || !r.available) return null;
            return P.Sargam.notificationsEnabled().then(function (s) { return s.enabled ? 'on' : 'off'; });
        }).catch(function () { return null; });
    };
    // Off: Android's prompt while it may still be shown, else the app's notification settings.
    // On: the settings, to change them.
    api.turnOnPush = function () {
        return P.PushNotifications.checkPermissions().then(function (s) {
            if (/^prompt/.test(s.receive)) return registerPush(true);
            return P.Sargam.openNotificationSettings();
        });
    };

    var tokenSent = 'sargam.pushSent:' + ((document.querySelector('meta[name="csrf-token"]') || {}).content || '');
    var listening = false;

    /**
     * Hand this phone's token to the server once per sign-in (the CSRF token changes with the
     * session). Android 13+ shows its permission prompt by itself only the first time; after
     * a refusal only the user's tap on Notifications (askAgain) asks again.
     */
    function registerPush(askAgain) {
        try {
            if (!askAgain && window.sessionStorage.getItem(tokenSent)) return Promise.resolve();
        } catch (e) { /* storage unavailable: register on every page, which is harmless */ }

        if (!listening) {
            listening = true;
            P.PushNotifications.addListener('registration', function (t) {
                var meta = document.querySelector('meta[name="csrf-token"]');
                fetch(PUSH_ENDPOINT, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': meta ? meta.content : '', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ push_token: t && t.value }),
                }).then(function (r) {
                    if (r.ok) { try { window.sessionStorage.setItem(tokenSent, '1'); } catch (e) { /* see above */ } }
                }).catch(function () {});
            });
        }
        return P.PushNotifications.checkPermissions().then(function (status) {
            var ask = status.receive === 'prompt' || (askAgain && status.receive === 'prompt-with-rationale');
            return ask ? P.PushNotifications.requestPermissions() : status;
        }).then(function (status) {
            if (status.receive === 'granted') return P.PushNotifications.register();
        }).catch(function () {});
    }
})();
