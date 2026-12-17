/**
 * COE inactivity screen-out. A screen opts in through the Blade partial
 * admin/coe/partials/idle_timeout (screen key → minutes in config/coe.php), which calls
 *
 *   CoeIdleTimeout.start({ screen, minutes, label, warnSeconds, signOutUrl, loginUrl, csrf })
 *
 * Activity = mouse, key, scroll, touch, typing, in any tab of the app (the last activity
 * is shared through localStorage, so working in another tab keeps this one open).
 * `warnSeconds` before the end a warning counts down ("Stay signed in" or any activity
 * keeps the session). At the end the screen is covered at once (the paper is no longer
 * visible), the server signs the user out (POST signOutUrl) and the page goes to the
 * sign-in page; the other open tabs follow.
 *
 * The timer runs in the browser only: it deters, it does not replace the server's
 * session lifetime.
 */
(function (window, document) {
    'use strict';

    var LAST_KEY = 'coeIdle:lastActivity';
    var OUT_KEY = 'coeIdle:signedOut';
    var EVENTS = ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart', 'input'];
    var WRITE_EVERY_MS = 2000;
    var running = null;

    function readShared() {
        try {
            var v = parseInt(window.localStorage.getItem(LAST_KEY), 10);
            return isNaN(v) ? 0 : v;
        } catch (e) {
            return 0;
        }
    }

    function writeShared(key, value) {
        try {
            window.localStorage.setItem(key, String(value));
        } catch (e) { /* private mode / storage off: this tab still times out on its own */ }
    }

    function injectStyles() {
        if (document.getElementById('coe-idle-style')) {
            return;
        }
        var css =
            '.coe-idle-backdrop{position:fixed;inset:0;z-index:20000;display:flex;align-items:center;' +
            'justify-content:center;background:rgba(15,23,42,.55);padding:1rem}' +
            '.coe-idle-backdrop[hidden]{display:none}' +
            '.coe-idle-box{background:#fff;border-radius:.75rem;max-width:420px;width:100%;padding:1.5rem;' +
            'box-shadow:0 20px 50px rgba(0,0,0,.25);text-align:center;font-size:.95rem}' +
            '.coe-idle-box h2{font-size:1.15rem;margin:0 0 .5rem;font-weight:600}' +
            '.coe-idle-box p{margin:0 0 1rem;color:#475569}' +
            '.coe-idle-count{font-size:2rem;font-weight:700;color:#b91c1c;margin:.25rem 0 1rem}' +
            '.coe-idle-cover{position:fixed;inset:0;z-index:20001;background:#fff;display:flex;' +
            'align-items:center;justify-content:center;font-size:1.05rem;color:#334155}' +
            '.coe-idle-cover[hidden]{display:none}';
        var style = document.createElement('style');
        style.id = 'coe-idle-style';
        style.textContent = css;
        document.head.appendChild(style);
    }

    function build(opts) {
        injectStyles();

        var warn = document.createElement('div');
        warn.className = 'coe-idle-backdrop';
        warn.hidden = true;
        warn.setAttribute('role', 'alertdialog');
        warn.setAttribute('aria-modal', 'true');
        warn.setAttribute('aria-labelledby', 'coeIdleTitle');
        warn.setAttribute('aria-describedby', 'coeIdleText');
        warn.innerHTML =
            '<div class="coe-idle-box">' +
            '<h2 id="coeIdleTitle">Are you still there?</h2>' +
            '<p id="coeIdleText"></p>' +
            '<div class="coe-idle-count" aria-live="assertive" aria-atomic="true"></div>' +
            '<button type="button" class="btn btn-primary coe-idle-stay">Stay signed in</button>' +
            '</div>';
        warn.querySelector('#coeIdleText').textContent =
            'For security, this screen signs you out after ' + opts.label + ' of inactivity.';

        var cover = document.createElement('div');
        cover.className = 'coe-idle-cover';
        cover.hidden = true;
        cover.setAttribute('role', 'status');
        cover.textContent = 'Signed out after ' + opts.label + ' of inactivity. Redirecting to sign in…';

        document.body.appendChild(warn);
        document.body.appendChild(cover);

        return {
            warn: warn,
            cover: cover,
            count: warn.querySelector('.coe-idle-count'),
            stay: warn.querySelector('.coe-idle-stay')
        };
    }

    function start(options) {
        if (running) {
            return running;
        }
        var opts = options || {};
        var minutes = Number(opts.minutes);
        if (!(minutes > 0) || !opts.signOutUrl) {
            return null;
        }
        opts.label = opts.label || (minutes + ' minutes');
        opts.loginUrl = opts.loginUrl || '/';

        var timeoutMs = Math.round(minutes * 60000);
        var warnMs = Math.min(Math.max(Number(opts.warnSeconds) || 30, 5) * 1000, Math.floor(timeoutMs / 2));
        var ui = build(opts);
        var last = Date.now();
        var lastWrite = 0;
        var warned = false;
        var done = false;
        var timer = null;

        // Tells the page it is being signed out (e.g. the editor drops its "leave page?" prompt).
        function announce() {
            try {
                document.dispatchEvent(new CustomEvent('coe-idle:signed-out', { detail: { screen: opts.screen } }));
            } catch (e) { /* very old browser: the prompt may show, sign-out still happens */ }
        }

        function goToLogin(url) {
            window.location.replace(url || opts.loginUrl);
        }

        function cover() {
            ui.warn.hidden = true;
            ui.cover.hidden = false;
        }

        function hideWarning() {
            warned = false;
            ui.warn.hidden = true;
        }

        function touch() {
            if (done) {
                return;
            }
            last = Date.now();
            if (last - lastWrite >= WRITE_EVERY_MS) {
                lastWrite = last;
                writeShared(LAST_KEY, last);
            }
            if (warned) {
                hideWarning();
            }
        }

        function screenOut() {
            if (done) {
                return;
            }
            done = true;
            window.clearInterval(timer);
            cover();
            announce();
            writeShared(OUT_KEY, Date.now());

            var body = new URLSearchParams();
            body.append('screen', opts.screen || '');
            body.append('_token', opts.csrf || '');

            window.fetch(opts.signOutUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': opts.csrf || ''
                },
                body: body
            }).then(function (res) {
                return res.ok ? res.json() : {};
            }).then(function (data) {
                goToLogin(data && data.redirect);
            }).catch(function () {
                // Session already gone (another tab signed out, expiry): the sign-in page anyway.
                goToLogin();
            });
        }

        function tick() {
            if (done) {
                return;
            }
            var idle = Date.now() - Math.max(last, readShared());
            if (idle >= timeoutMs) {
                screenOut();
                return;
            }
            var left = timeoutMs - idle;
            if (left <= warnMs) {
                warned = true;
                ui.count.textContent = Math.ceil(left / 1000) + 's';
                if (ui.warn.hidden) {
                    ui.warn.hidden = false;
                    ui.stay.focus();
                }
            } else if (warned) {
                hideWarning();
            }
        }

        EVENTS.forEach(function (name) {
            document.addEventListener(name, touch, { capture: true, passive: true });
        });
        ui.stay.addEventListener('click', touch);

        // Another tab signed out: cover this one and follow it.
        window.addEventListener('storage', function (e) {
            if (e.key === OUT_KEY && e.newValue && !done) {
                done = true;
                window.clearInterval(timer);
                cover();
                announce();
                goToLogin();
            }
        });
        // A tab coming back after a long time in the background is checked at once.
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                tick();
            }
        });

        writeShared(LAST_KEY, last);
        timer = window.setInterval(tick, 1000);

        running = { touch: touch, signOut: screenOut, timeoutMs: timeoutMs, warnMs: warnMs };
        return running;
    }

    window.CoeIdleTimeout = { start: start };
})(window, document);
