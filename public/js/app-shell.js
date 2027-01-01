/*
 * Sargam Android app shell (resources/views/app/shell.blade.php): Modules, Alerts, Profile.
 * Home is the web dashboard itself (admin.dashboard, with app.partials.dashboard-home), so the
 * app shows every card and panel the web does; the Home tab and Back leave the shell for it.
 *
 * Built from the web's own markup (card, list-group, btn, the dashboard hero and stat tiles),
 * so the screens look like the pages the app opens. Data comes from the server for the
 * signed-in user, already permission-filtered:
 *   Modules  app.api.modules (MenuService::getAppMenus)
 *   Alerts   app.api.notifications; read state via the web bell's own endpoints
 * Every tile, menu and notification opens an existing page, which checks access itself.
 */
(function () {
    'use strict';

    var cfg = window.SARGAM_APP;
    var native = window.SargamNative || { isNative: false, onBack: null, exit: function () {}, appInfo: function () { return Promise.resolve(null); } };
    var TABS = ['modules', 'alerts', 'profile'];
    var TIMEOUT_MS = 20000;
    var state = { tab: null, loaded: {}, failed: {}, menus: null, unread: 0 };

    function $(id) { return document.getElementById(id); }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /** A Material Symbols icon, as menus and dashboard cards name them. */
    function ms(name) {
        return '<span class="ms" aria-hidden="true">' + esc(name || 'apps') + '</span>';
    }

    // ---------------------------------------------------------------- requests

    /** JSON from the server. Rejects with {kind: offline|timeout|server, status}. Signed out: to the login page. */
    function request(url, options) {
        options = options || {};
        if (!navigator.onLine) return Promise.reject({ kind: 'offline' });
        var controller = window.AbortController ? new AbortController() : null;
        var timer = controller && window.setTimeout(function () { controller.abort(); }, TIMEOUT_MS);
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        // The page's current token: app-native.js renews it when the session was replaced while away.
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (options.method && options.method !== 'GET') headers['X-CSRF-TOKEN'] = (meta && meta.content) || cfg.csrf;

        return fetch(url, {
            method: options.method || 'GET',
            headers: headers,
            credentials: 'same-origin',
            cache: 'no-store',
            signal: controller ? controller.signal : undefined,
        }).then(function (response) {
            if (response.status === 401 || response.status === 419) {
                window.location.assign(cfg.urls.login);
                return new Promise(function () {}); // leaving the page
            }
            if (!response.ok) throw { kind: 'server', status: response.status };
            return response.json();
        }, function (error) {
            throw { kind: error && error.name === 'AbortError' ? 'timeout' : (navigator.onLine ? 'server' : 'offline') };
        }).finally(function () {
            if (timer) window.clearTimeout(timer);
        });
    }

    var MESSAGES = {
        offline: ['bi-wifi-off', 'No internet connection', 'Please check your connection and try again.'],
        timeout: ['bi-hourglass-split', 'This is taking too long', 'Sargam did not answer in time. Please try again.'],
        server: ['bi-exclamation-triangle', 'Something went wrong', 'Sargam could not load this. Please try again.'],
    };

    function errorState(error, retryTab) {
        var m = MESSAGES[(error && error.kind) || 'server'] || MESSAGES.server;
        return '<div class="app-state app-state--error" role="alert"><i class="bi ' + m[0] + '" aria-hidden="true"></i>' +
            '<p class="app-state__title">' + m[1] + '</p><p class="app-state__text">' + m[2] + '</p>' +
            '<button type="button" class="btn btn-primary" data-retry="' + retryTab + '">Retry</button></div>';
    }

    function emptyState(iconClass, title, text, action) {
        return '<div class="app-state"><i class="bi ' + iconClass + '" aria-hidden="true"></i><p class="app-state__title">' + esc(title) + '</p>' +
            '<p class="app-state__text">' + esc(text) + '</p>' + (action || '') + '</div>';
    }

    function skeletonRows(n) {
        var rows = '';
        for (var i = 0; i < n; i++) rows += '<div class="app-skeleton-row"></div>';
        return '<div class="card shadow-sm rounded-3 border-0 overflow-hidden" aria-hidden="true">' + rows + '</div><p class="visually-hidden" role="status">Loading…</p>';
    }

    // ---------------------------------------------------------------- toast

    var toastTimer = null;
    function toast(message, kind) {
        var el = $('toast');
        el.className = 'app-toast' + (kind === 'error' ? ' app-toast--error' : '');
        el.textContent = message;
        window.requestAnimationFrame(function () { el.classList.add('is-shown'); });
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () { el.classList.remove('is-shown'); }, 3500);
    }

    // ---------------------------------------------------------------- tabs

    function goHome() {
        window.location.assign(cfg.urls.dashboard);
    }

    function show(tab, focus) {
        if (tab === 'search') { show('modules'); $('moduleSearch').focus(); return; } // opens the keyboard
        if (TABS.indexOf(tab) < 0) { goHome(); return; }
        state.tab = tab;
        TABS.forEach(function (t) { $('panel-' + t).hidden = t !== tab; });
        document.querySelectorAll('.app-tabbar__item[data-tab]').forEach(function (item) {
            var on = item.getAttribute('data-tab') === tab;
            if (on) item.setAttribute('aria-current', 'page'); else item.removeAttribute('aria-current');
            item.querySelector('i').className = 'bi ' + item.getAttribute(on ? 'data-icon-active' : 'data-icon');
        });
        var search = $('searchBtn');
        if (search) search.hidden = tab === 'modules';
        // The tab lives in the URL fragment without adding history entries, so coming back
        // from a page (history.back) returns to the same tab.
        window.history.replaceState(null, '', '#' + tab);
        window.scrollTo(0, 0);
        if (!state.loaded[tab]) load(tab);
        if (focus) $('panel-' + tab).focus({ preventScroll: true });
    }

    function load(tab, quiet) {
        if (tab === 'modules') return loadModules(quiet);
        if (tab === 'alerts') return loadAlerts(quiet);
        return Promise.resolve();
    }

    /** A failed load: the panel's error state, or, when it already shows data, a toast. */
    function failed(tab, body, error, quiet) {
        state.failed[tab] = true;
        if (quiet && state.loaded[tab]) toast((MESSAGES[error.kind] || MESSAGES.server)[1], 'error');
        else body.innerHTML = errorState(error, tab);
    }

    // ---------------------------------------------------------------- modules

    function loadModules(quiet) {
        var body = $('modulesBody');
        if (!quiet || !state.loaded.modules) body.innerHTML = skeletonRows(6);
        return request(cfg.urls.modules).then(function (data) {
            state.loaded.modules = true;
            state.failed.modules = false;
            state.menus = data.modules || [];
            renderModules($('moduleSearch').value);
        }, function (error) {
            failed('modules', body, error, quiet);
        });
    }

    function isLink(url) {
        return url && !/#$/.test(url);
    }

    function menuRow(item, child) {
        return '<a class="list-group-item list-group-item-action app-row' + (child ? ' app-row--child' : '') + '" href="' + esc(item.url) + '">' +
            '<span class="app-row__title">' + esc(item.name) + '</span>' +
            '<i class="bi ' + (item.external ? 'bi-box-arrow-up-right' : 'bi-chevron-right') + ' app-row__chevron" aria-hidden="true"></i></a>';
    }

    function renderModules(filter) {
        var body = $('modulesBody');
        var q = (filter || '').trim().toLowerCase();
        var matches = function (text) { return !q || String(text || '').toLowerCase().indexOf(q) !== -1; };
        $('moduleSearchClear').hidden = !q;

        if (!state.menus || !state.menus.length) {
            body.innerHTML = emptyState('bi-grid', 'No modules yet', 'Your account has no modules assigned. Please contact the Computer Section, LBSNAA.');
            return;
        }

        var html = '';
        state.menus.forEach(function (category) {
            var groups = '';
            category.groups.forEach(function (group) {
                var groupHit = matches(group.name);
                var rows = '';
                group.menus.forEach(function (menu) {
                    var children = (menu.children || []).filter(function (c) { return isLink(c.url) && (groupHit || matches(menu.name) || matches(c.name)); });
                    // As the web sidebar (SidebarController::sidebarMenus): a menu with sub-menus only
                    // groups them. Its own address is a placeholder (/master_data, /purchase_order, ...)
                    // that opens "not found", so it is a heading, never a link.
                    var self = !(menu.children || []).length && isLink(menu.url) && (groupHit || matches(menu.name));
                    if (children.length) {
                        rows += '<div class="app-row__heading">' + esc(menu.name) + '</div>';
                        rows += children.map(function (c) { return menuRow(c, true); }).join('');
                    } else if (self) {
                        rows += menuRow(menu, false);
                    }
                });
                if (!rows) return;
                groups += '<details class="app-group"' + (q ? ' open' : '') + '><summary>' +
                    '<span class="app-row__icon">' + ms(group.icon || 'folder') + '</span><span>' + esc(group.name) + '</span></summary>' +
                    '<div class="list-group list-group-flush">' + rows + '</div></details>';
            });
            if (groups) html += '<h2 class="app-section-title">' + esc(category.name) + '</h2><div class="card shadow-sm rounded-3 border-0 overflow-hidden">' + groups + '</div>';
        });

        body.innerHTML = html || emptyState('bi-search', 'No matches', 'No module matches “' + filter.trim() + '”.');
    }

    // ---------------------------------------------------------------- alerts

    function setUnread(count) {
        state.unread = Math.max(0, count | 0);
        document.querySelectorAll('[data-unread-badge]').forEach(function (badge) {
            badge.hidden = state.unread === 0;
            badge.textContent = state.unread > 99 ? '99+' : String(state.unread);
        });
        var bell = $('bellBtn');
        if (bell) bell.setAttribute('aria-label', state.unread ? 'Notifications, ' + state.unread + ' unread' : 'Notifications');
        var tab = document.querySelector('.app-tabbar__item[data-tab="alerts"]');
        if (tab) tab.setAttribute('aria-label', state.unread ? 'Alerts, ' + state.unread + ' unread' : 'Alerts');
        $('markAllRead').hidden = state.unread === 0;
        $('alertsSummary').textContent = state.unread ? state.unread + ' unread' : 'All caught up';
    }

    function loadAlerts(quiet) {
        var body = $('alertsBody');
        var visible = state.tab === 'alerts';
        if (visible && (!quiet || !state.loaded.alerts)) body.innerHTML = skeletonRows(5);
        return request(cfg.urls.notifications).then(function (data) {
            state.loaded.alerts = true;
            state.failed.alerts = false;
            setUnread(data.unread);
            renderAlerts(data.items || []);
        }, function (error) {
            if (visible) failed('alerts', body, error, quiet);
        });
    }

    function renderAlerts(items) {
        if (!items.length) {
            $('alertsBody').innerHTML = emptyState('bi-bell-slash', 'You are all caught up', 'New notifications will appear here.');
            return;
        }
        $('alertsBody').innerHTML = '<div class="card shadow-sm rounded-3 border-0 overflow-hidden"><div class="list-group list-group-flush">' + items.map(function (n) {
            var meta = [n.module, n.when].filter(Boolean).map(esc).join(' · ');
            return '<button type="button" class="list-group-item list-group-item-action app-row app-alert' + (n.is_read ? '' : ' app-alert--unread') + '" data-alert="' + esc(n.id) + '">' +
                '<span class="app-row__title">' +
                '<span class="app-alert__title">' + (n.is_read ? '' : '<span class="app-alert__new">New</span>') + esc(n.title || 'Notification') + '</span>' +
                (n.message ? '<span class="app-alert__message">' + esc(n.message) + '</span>' : '') +
                (meta ? '<span class="app-alert__meta">' + meta + '</span>' : '') +
                '</span></button>';
        }).join('') + '</div></div>';
    }

    function markShownRead(el) {
        el.classList.remove('app-alert--unread');
        var flag = el.querySelector('.app-alert__new');
        if (flag) flag.remove();
    }

    function openAlert(button) {
        var id = button.getAttribute('data-alert');
        var wasUnread = button.classList.contains('app-alert--unread');
        button.disabled = true;
        request(cfg.urls.markRead.replace('__ID__', encodeURIComponent(id)), { method: 'POST' }).then(function (data) {
            button.disabled = false;
            if (wasUnread) {
                markShownRead(button);
                setUnread(state.unread - 1);
            }
            if (data && data.redirect_url) window.location.assign(data.redirect_url);
            else toast('Marked as read');
        }, function (error) {
            button.disabled = false;
            toast((MESSAGES[error.kind] || MESSAGES.server)[1], 'error');
        });
    }

    function markAllRead() {
        var button = $('markAllRead');
        button.disabled = true;
        request(cfg.urls.markAllRead, { method: 'POST' }).then(function () {
            button.disabled = false;
            document.querySelectorAll('.app-alert--unread').forEach(markShownRead);
            setUnread(0);
            toast('All notifications marked as read');
        }, function (error) {
            button.disabled = false;
            toast((MESSAGES[error.kind] || MESSAGES.server)[1], 'error');
        });
    }

    // ---------------------------------------------------------------- pull to refresh

    function setupPullToRefresh() {
        var ptr = $('ptr');
        var startY = null;
        var distance = 0;
        var busy = false;
        var THRESHOLD = 70;

        document.addEventListener('touchstart', function (e) {
            if (busy || state.tab === 'profile' || window.scrollY > 0 || e.touches.length !== 1) { startY = null; return; }
            startY = e.touches[0].clientY;
            distance = 0;
        }, { passive: true });

        document.addEventListener('touchmove', function (e) {
            if (startY === null) return;
            distance = Math.max(0, e.touches[0].clientY - startY);
            if (distance > 0 && window.scrollY <= 0) {
                ptr.classList.add('is-pulling');
                var shift = Math.min(distance / 2, THRESHOLD + 10);
                ptr.style.transform = 'translateY(' + (shift - 90) + 'px) rotate(' + (distance * 2) + 'deg)';
            }
        }, { passive: true });

        document.addEventListener('touchend', function () {
            if (startY === null) return;
            startY = null;
            ptr.classList.remove('is-pulling');
            if (distance / 2 < THRESHOLD) { ptr.style.transform = ''; return; }
            busy = true;
            ptr.style.transform = 'translateY(0)';
            ptr.innerHTML = '<span class="app-spinner"></span>';
            load(state.tab, true).finally(function () {
                busy = false;
                ptr.style.transform = '';
                ptr.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
            });
        });
    }

    // ---------------------------------------------------------------- back button

    function setupBack() {
        // Android Back on the shell: the search text, then Home (the dashboard, which asks before leaving the app).
        native.onBack = function () {
            var search = $('moduleSearch');
            if (state.tab === 'modules' && search.value) { search.value = ''; renderModules(''); return true; }
            window.location.replace(cfg.urls.dashboard);
            return true;
        };
    }

    // ---------------------------------------------------------------- start

    function setNetwork() {
        $('offlineBanner').hidden = navigator.onLine;
    }

    document.addEventListener('click', function (e) {
        var target = e.target.closest('.app-tabbar__item[data-tab], #bellBtn, #searchBtn, [data-retry], [data-alert]');
        if (!target) return;
        // Home is a link to the dashboard: let it go.
        if (target.matches('.app-tabbar__item[data-tab]')) {
            if (target.getAttribute('data-tab') !== 'home') { e.preventDefault(); show(target.getAttribute('data-tab'), true); }
        }
        else if (target.id === 'bellBtn') { e.preventDefault(); show('alerts', true); }
        else if (target.id === 'searchBtn') { e.preventDefault(); show('search'); }
        else if (target.hasAttribute('data-retry')) load(target.getAttribute('data-retry'));
        else if (target.hasAttribute('data-alert')) openAlert(target);
    });

    $('moduleSearch').addEventListener('input', function () { renderModules(this.value); });
    $('moduleSearchClear').addEventListener('click', function () {
        $('moduleSearch').value = '';
        renderModules('');
        $('moduleSearch').focus();
    });
    $('markAllRead').addEventListener('click', markAllRead);
    $('logoutForm').addEventListener('submit', function () {
        var button = this.querySelector('button');
        button.disabled = true;
        button.querySelector('span').textContent = 'Signing out…';
    });

    window.addEventListener('online', function () {
        setNetwork();
        if (state.failed[state.tab]) load(state.tab);
        toast('Back online');
    });
    window.addEventListener('offline', setNetwork);
    // A link to another tab while the shell is open (search button, deep link): only the fragment changes.
    window.addEventListener('hashchange', function () {
        var tab = (window.location.hash || '').slice(1);
        if (tab !== state.tab) show(tab, true);
    });

    // Back in the foreground: refresh what is shown; an ended session goes to the login page.
    window.addEventListener('sargam:resume', function () {
        load(state.tab, true);
        if (state.tab !== 'alerts') loadAlerts(true);
    });
    // Returning to the shell from a page (bfcache): figures and the unread count may have changed.
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) { load(state.tab, true); if (state.tab !== 'alerts') loadAlerts(true); }
    });

    // Profile → Notifications: On/Off, and a way back after refusing the permission prompt.
    function showPushState() {
        if (!native.pushStatus) return;
        native.pushStatus().then(function (status) {
            $('pushRow').hidden = status === null;
            if (status === null) return;
            var state = $('pushState');
            state.textContent = status === 'on' ? 'On' : 'Off · turn on';
            state.classList.toggle('app-row__value--off', status === 'off');
        });
    }
    $('pushRow').addEventListener('click', function () {
        native.turnOnPush().then(function () { window.setTimeout(showPushState, 500); }, function () {
            toast('Open Android Settings → Apps → Sargam → Notifications', 'error');
        });
    });
    window.addEventListener('sargam:resume', showPushState);   // back from Android's settings
    showPushState();

    native.appInfo().then(function (info) {
        if (info && info.version) $('appVersion').textContent = 'Sargam 2.0 · app ' + info.version + ' (' + info.build + ') · LBSNAA';
    });

    setNetwork();
    setupPullToRefresh();
    setupBack();
    // No tab in the address: the page is already on its way to the dashboard (shell.blade.php).
    var startTab = (window.location.hash || '').slice(1);
    if (TABS.indexOf(startTab) < 0 && startTab !== 'search') return;
    show(startTab);
    if (state.tab !== 'alerts') loadAlerts(true); // the unread count
})();
