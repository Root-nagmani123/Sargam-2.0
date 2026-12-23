/**
 * Screen inactivity time. A screen opts in through the Blade partial partials/idle_timeout
 * (screen key → minutes in config/idle_timeout.php), which calls
 *
 *   IdleTimeout.start({ screen, minutes, label, warnSeconds, keepAliveSeconds,
 *                       keepAliveUrl, signOutUrl, loginUrl, csrf })
 *
 * Activity = mouse, key, scroll, touch, typing on a tab of this screen (shared through
 * localStorage), or any request the user makes from another page of the app (the server
 * reports it: each ping answers { idle: seconds since the last real activity }).
 *
 * While the screen is open it pings keepAliveUrl every `keepAliveSeconds` with active=1
 * when there was activity since the previous ping, active=0 otherwise. The server
 * (App\Http\Middleware\EnforceIdleLimit) gives this screen `minutes`, and only this
 * screen: an idle ping keeps the session stored but does not count as use, so the other
 * pages still end SESSION_LIFETIME after their last real request. `warnSeconds` before the
 * end a warning counts down ("Stay signed in" or any activity keeps the session). At the end
 * the server is asked once more (activity elsewhere cancels the sign-out); then the screen
 * is covered, the server signs the user out (POST signOutUrl) and, only once it has
 * confirmed, the page and the other open tabs go to the sign-in page. A failed sign-out is
 * retried and never reported as done. If a ping finds the session already gone (computer
 * asleep, signed out elsewhere) the page goes to the sign-in page.
 */
(function (window, document) {
    'use strict';

    var LAST_KEY = 'idleTimeout:lastActivity';
    var OUT_KEY = 'idleTimeout:signedOut';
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
        } catch (e) { /* private mode / storage off: this tab still works on its own */ }
    }

    function injectStyles() {
        if (document.getElementById('idle-timeout-style')) {
            return;
        }
        var css =
            '.idle-to-backdrop{position:fixed;inset:0;z-index:20000;display:flex;align-items:center;' +
            'justify-content:center;background:rgba(15,23,42,.55);padding:1rem}' +
            '.idle-to-backdrop[hidden]{display:none}' +
            '.idle-to-box{background:#fff;border-radius:.75rem;max-width:420px;width:100%;padding:1.5rem;' +
            'box-shadow:0 20px 50px rgba(0,0,0,.25);text-align:center;font-size:.95rem}' +
            '.idle-to-box h2{font-size:1.15rem;margin:0 0 .5rem;font-weight:600}' +
            '.idle-to-box p{margin:0 0 1rem;color:#475569}' +
            '.idle-to-count{font-size:2rem;font-weight:700;color:#b91c1c;margin:.25rem 0 1rem}' +
            '.idle-to-cover{position:fixed;inset:0;z-index:20001;background:#fff;display:flex;' +
            'align-items:center;justify-content:center;font-size:1.05rem;color:#334155}' +
            '.idle-to-cover[hidden]{display:none}';
        var style = document.createElement('style');
        style.id = 'idle-timeout-style';
        style.textContent = css;
        document.head.appendChild(style);
    }

    function build(opts) {
        injectStyles();

        var warn = document.createElement('div');
        warn.className = 'idle-to-backdrop';
        warn.hidden = true;
        warn.setAttribute('role', 'alertdialog');
        warn.setAttribute('aria-modal', 'true');
        warn.setAttribute('aria-labelledby', 'idleToTitle');
        warn.setAttribute('aria-describedby', 'idleToText');
        warn.innerHTML =
            '<div class="idle-to-box">' +
            '<h2 id="idleToTitle">Are you still there?</h2>' +
            '<p id="idleToText"></p>' +
            '<div class="idle-to-count" aria-live="assertive" aria-atomic="true"></div>' +
            '<button type="button" class="btn btn-primary idle-to-stay">Stay signed in</button>' +
            '</div>';
        warn.querySelector('#idleToText').textContent =
            'For security, this screen signs you out after ' + opts.label + ' of inactivity.';

        var cover = document.createElement('div');
        cover.className = 'idle-to-cover';
        cover.hidden = true;
        cover.setAttribute('role', 'status');
        cover.textContent = 'You have been signed out. Redirecting to sign in…';

        document.body.appendChild(warn);
        document.body.appendChild(cover);

        return {
            warn: warn,
            cover: cover,
            count: warn.querySelector('.idle-to-count'),
            stay: warn.querySelector('.idle-to-stay')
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
        var warnMs = Math.min(Math.max(Number(opts.warnSeconds) || 60, 5) * 1000, Math.floor(timeoutMs / 2));
        var pingMs = Math.max(Number(opts.keepAliveSeconds) || 300, 30) * 1000;
        var ui = build(opts);
        var last = Date.now();
        var lastWrite = 0;
        var lastPing = Date.now();
        var serverLast = 0;       // last real activity anywhere, as the server last reported it
        var pinging = false;
        var confirming = false;
        var signOutTries = 0;
        var warned = false;
        var done = false;
        var timer = null;

        // Tells the page it is being signed out (a page can drop its "leave page?" prompt).
        function announce() {
            try {
                document.dispatchEvent(new CustomEvent('idle-timeout:signed-out', { detail: { screen: opts.screen } }));
            } catch (e) { /* very old browser */ }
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

        function stop() {
            done = true;
            window.clearInterval(timer);
            cover();
            announce();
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

        function lastActivity() {
            return Math.max(last, readShared(), serverLast);
        }

        function post(url, extra) {
            var body = new URLSearchParams();
            body.append('screen', opts.screen || '');
            if (extra) {
                Object.keys(extra).forEach(function (k) { body.append(k, extra[k]); });
            }
            body.append('_token', opts.csrf || '');

            return window.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': opts.csrf || ''
                },
                body: body
            });
        }

        // Keeps the session stored and reports activity since the previous ping (active=1);
        // the answer carries the server's idle time. A 401 / 419 means the session has ended.
        // then(result): result is true when the server answered, false otherwise.
        function keepAlive() {
            if (done || pinging || !opts.keepAliveUrl) {
                return Promise.resolve(false);
            }
            pinging = true;
            var sentAt = Date.now();
            // Only this screen's own activity: the server already knows the other pages' requests.
            var active = Math.max(last, readShared()) > lastPing ? '1' : '0';
            lastPing = sentAt;

            return post(opts.keepAliveUrl, { active: active }).then(function (res) {
                pinging = false;
                if (res.status === 401 || res.status === 419) {
                    if (!done) {
                        stop();
                        writeShared(OUT_KEY, Date.now());
                        goToLogin();
                    }
                    return false;
                }
                if (!res.ok) {
                    return false;
                }
                return res.json().then(function (data) {
                    var idle = Number(data && data.idle);
                    if (idle >= 0) {
                        serverLast = Math.max(serverLast, sentAt - idle * 1000);
                    }
                    return true;
                });
            }).catch(function () {
                pinging = false; // offline for a moment: the next ping tries again
                return false;
            });
        }

        // The other tabs follow only once the server has really ended the session.
        function signedOut(url) {
            writeShared(OUT_KEY, Date.now());
            goToLogin(url);
        }

        function signOut() {
            if (done && !signOutTries) {
                return;
            }
            if (!done) {
                stop();
            }
            signOutTries++;

            post(opts.signOutUrl).then(function (res) {
                if (res.status === 401 || res.status === 419) {
                    signedOut(); // already signed out on the server
                    return;
                }
                if (!res.ok) {
                    throw new Error('sign-out ' + res.status);
                }
                return res.json().then(function (data) {
                    signedOut(data && data.redirect);
                });
            }).catch(function () {
                // Not confirmed: never claim it. Keep the screen covered and try again.
                ui.cover.textContent = signOutTries >= 3
                    ? 'Could not reach the server to sign you out. Retrying… If this continues, close the browser.'
                    : 'Signing you out…';
                window.setTimeout(signOut, 15000);
            });
        }

        // Activity on another page may have reached the server since the last ping:
        // ask once before signing out.
        function confirmAndSignOut() {
            if (confirming || done || pinging) {
                return; // a ping is on its way: the next tick asks again
            }
            confirming = true;
            keepAlive().then(function (answered) {
                confirming = false;
                if (done) {
                    return;
                }
                if (answered && Date.now() - lastActivity() < timeoutMs) {
                    tick(); // still in use elsewhere: carry on
                    return;
                }
                signOut();
            });
        }

        function tick() {
            if (done) {
                return;
            }
            var idle = Date.now() - lastActivity();
            if (idle >= timeoutMs) {
                confirmAndSignOut();
                return;
            }
            if (Date.now() - lastPing >= pingMs) {
                keepAlive();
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
                stop();
                goToLogin();
            }
        });
        // A tab coming back (or the computer waking up) is checked at once.
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                tick();
                if (!done && Date.now() - lastPing >= 30000) {
                    keepAlive();
                }
            }
        });

        writeShared(LAST_KEY, last);
        timer = window.setInterval(tick, 1000);

        running = { touch: touch, signOut: signOut, keepAlive: keepAlive, timeoutMs: timeoutMs, warnMs: warnMs, pingMs: pingMs };
        return running;
    }

    window.IdleTimeout = { start: start };
})(window, document);
