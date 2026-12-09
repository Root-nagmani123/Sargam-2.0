{{--
    Android app only: show files, exports and print views inside the app.

    The app hands every new window (target="_blank", window.open) to the phone's
    browser, which has no Sargam session, and it cannot show a PDF itself. So in the
    app these links open in a full-screen viewer on top of the current page instead:
      - PDF        rendered with pdf.js (public/vendor/pdfjs)
      - image      shown as is
      - web page   (print views) loaded in a frame
      - other      (Excel, CSV, ZIP) no preview; the Download button is offered
    The viewer's Download button saves the file to the phone's Downloads through the
    app (SargamNative.download, MainActivity's Sargam plugin) and offers to open it.
    Older app builds and Android 9 and below hand it to the phone's browser through a
    short-lived link instead (App\Support\FileLink).

    The phone's Back button closes the viewer. Include in <head> of every layout
    that shows authenticated pages.
--}}
@auth
@if (\App\Support\FileLink::isAppWebView(request()))
<style>
    .app-fv { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 2147483000; display: flex; flex-direction: column; background: #f1f3f5; color: #212529; font: 15px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .app-fv[hidden] { display: none; }
    .app-fv__bar { flex: none; display: flex; align-items: center; gap: 8px; min-height: 56px; padding: 6px 8px; background: #004a93; color: #fff; box-shadow: 0 1px 4px rgba(0, 0, 0, .25); }
    .app-fv__btn { flex: none; display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-width: 44px; min-height: 44px; padding: 0 12px; border: 0; border-radius: 6px; background: transparent; color: inherit; font: inherit; font-weight: 600; cursor: pointer; }
    .app-fv__btn:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    .app-fv__btn--solid { background: #fff; color: #004a93; }
    .app-fv__btn[hidden] { display: none; }
    .app-fv__btn svg { width: 22px; height: 22px; fill: currentColor; }
    .app-fv__title { flex: 1; min-width: 0; margin: 0; font-size: 16px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .app-fv__body { position: relative; flex: 1; min-height: 0; overflow: auto; -webkit-overflow-scrolling: touch; }
    .app-fv__pages { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 8px; }
    .app-fv__pages canvas, .app-fv__pages img { display: block; max-width: 100%; height: auto; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, .2); }
    .app-fv__frame { display: block; width: 100%; height: 100%; border: 0; background: #fff; }
    .app-fv__msg { max-width: 420px; margin: 48px auto; padding: 0 24px; text-align: center; }
    .app-fv__msg p { margin: 0 0 16px; }
    .app-fv__msg .app-fv__btn--solid { background: #004a93; color: #fff; }
    .app-fv__toast { flex: none; display: flex; align-items: center; gap: 8px; min-height: 52px; padding: 4px 8px 4px 16px; background: #212529; color: #fff; }
    .app-fv__toast[hidden] { display: none; }
    .app-fv__toast span { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .app-fv__toast .app-fv__btn { color: #8ab4f8; }
    .app-fv__spinner { width: 36px; height: 36px; margin: 0 auto 12px; border: 4px solid #ced4da; border-top-color: #004a93; border-radius: 50%; animation: app-fv-spin .8s linear infinite; }
    @keyframes app-fv-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .app-fv__spinner { animation-duration: 2.4s; } }
</style>
<script>
(function () {
    'use strict';
    var PATTERN = new RegExp(@json(\App\Support\FileLink::PATTERN), 'i');
    var LINK_ENDPOINT = @json(route('file-link.store'));
    var PDFJS = @json(asset('vendor/pdfjs/pdf.min.js'));
    var PDFJS_WORKER = @json(asset('vendor/pdfjs/pdf.worker.min.js'));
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

    /* ---------- Download: into the phone's Downloads, by the app itself ---------- */

    var saving = false;

    function saveToPhone(url) {
        var native = window.SargamNative;
        var job = native && native.download ? native.download(url) : null;
        if (!job) { saveInBrowser(url); return; }   // an older app build
        if (saving) return;
        saving = true;
        toast('Downloading…');
        job.then(function (file) {
            toast('Saved to Downloads: ' + file.name, function () {
                native.openDownload(file).catch(function () { toast('No app on this phone opens this file.'); });
            });
        }, function (err) {
            if (err && err.code === 'UNAVAILABLE') { toast(null); saveInBrowser(url); return; }   // below Android 10
            toast('The file could not be downloaded. Check your connection and try again.');
        }).then(function () { saving = false; });
    }

    /** A status line at the foot of the viewer, with an optional Open button. null hides it. */
    function toast(text, onOpen) {
        if (!viewer) return;
        var el = viewer.toast;
        window.clearTimeout(el._timer);
        el.hidden = !text;
        if (!text) return;
        el.innerHTML = '<span></span>' + (onOpen ? '<button type="button" class="app-fv__btn">Open</button>' : '');
        el.firstChild.textContent = text;
        if (onOpen) el.lastChild.addEventListener('click', onOpen);
        if (text !== 'Downloading…') el._timer = window.setTimeout(function () { el.hidden = true; }, 8000);
    }

    /* Older app builds and Android 9 and below: a short-lived link in the phone's browser.
       Runs from a tap, and the request finishes well inside the few seconds Chrome
       keeps that tap's permission to open a window, so it is not blocked as a popup. */
    function saveInBrowser(url) {
        fetch(LINK_ENDPOINT, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                // The page's current token (renewed by app-native.js after a session change), else the one rendered.
                'X-CSRF-TOKEN': ((document.querySelector('meta[name="csrf-token"]') || {}).content) || CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ url: url })
        })
            .then(function (r) { if (!r.ok) throw new Error('file-link ' + r.status); return r.json(); })
            .then(function (d) { nativeOpen(d.url, '_blank'); })
            .catch(function () { nativeOpen(url, '_blank'); });
    }

    /* ---------- Viewer ---------- */

    var ICON_BACK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>';
    var ICON_SAVE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20h14v-2H5v2zM19 9h-4V3H9v6H5l7 7 7-7z"/></svg>';

    var viewer = null;     // { root, title, body, save }
    var current = null;    // { url, abort }
    var objectUrl = null;  // image shown, released when the viewer closes
    var returnFocus = null;

    function buildViewer() {
        var root = document.createElement('div');
        root.className = 'app-fv';
        root.hidden = true;
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-labelledby', 'app-fv-title');
        root.innerHTML =
            '<div class="app-fv__bar">' +
                '<button type="button" class="app-fv__btn" data-fv="close" aria-label="Back">' + ICON_BACK + '</button>' +
                '<h2 class="app-fv__title" id="app-fv-title"></h2>' +
                '<button type="button" class="app-fv__btn app-fv__btn--solid" data-fv="save">' + ICON_SAVE + '<span>Download</span></button>' +
            '</div>' +
            '<div class="app-fv__body"></div>' +
            '<div class="app-fv__toast" role="status" aria-live="polite" hidden></div>';
        document.body.appendChild(root);

        root.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-fv]');
            if (!btn || !current) return;
            if (btn.getAttribute('data-fv') === 'close') closeViewer();
            else saveToPhone(current.url);
        });
        root.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeViewer();
        });

        return {
            root: root,
            title: root.querySelector('.app-fv__title'),
            body: root.querySelector('.app-fv__body'),
            save: root.querySelector('[data-fv="save"]'),
            toast: root.querySelector('.app-fv__toast')
        };
    }

    function message(html) {
        viewer.body.innerHTML = '<div class="app-fv__msg">' + html + '</div>';
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function fileName(response, url) {
        var cd = response.headers.get('Content-Disposition') || '';
        var m = /filename\*\s*=\s*(?:UTF-8'')?([^;]+)/i.exec(cd) || /filename\s*=\s*"?([^";]+)"?/i.exec(cd);
        if (m) {
            try { return decodeURIComponent(m[1].trim().replace(/^"|"$/g, '')); } catch (e) { return m[1].trim(); }
        }
        var last = new URL(url).pathname.split('/').filter(Boolean).pop() || 'File';
        try { return decodeURIComponent(last); } catch (e) { return last; }
    }

    function openViewer(url) {
        if (!viewer) viewer = buildViewer();
        if (current && current.abort) current.abort.abort();

        var abort = typeof AbortController === 'function' ? new AbortController() : null;
        current = { url: url, abort: abort };
        returnFocus = document.activeElement;

        viewer.title.textContent = 'Opening…';
        viewer.save.hidden = false;
        message('<div class="app-fv__spinner" aria-hidden="true"></div><p role="status">Opening file…</p>');
        viewer.root.hidden = false;
        document.documentElement.style.overflow = 'hidden';
        viewer.root.querySelector('[data-fv="close"]').focus();

        // Back button: the history entry is popped by closeViewer() or by the phone's Back.
        if (!(history.state && history.state.appFileViewer)) {
            history.pushState({ appFileViewer: true }, '');
        }

        fetch(url, { credentials: 'same-origin', signal: abort ? abort.signal : undefined })
            .then(function (r) {
                if (current === null || current.url !== url) return;
                // Session ended (sent to a login page): reload this page, so the user
                // signs in and comes back here, not to a file the WebView cannot show.
                if (r.redirected && /(^\/$|login)/i.test(new URL(r.url).pathname)) {
                    window.location.reload();
                    return;
                }
                if (!r.ok) throw new Error('HTTP ' + r.status);

                var type = (r.headers.get('Content-Type') || '').toLowerCase();
                var name = fileName(r, url);
                viewer.title.textContent = name;

                if (type.indexOf('application/pdf') === 0 || /\.pdf$/i.test(name)) {
                    return r.arrayBuffer().then(function (data) { return showPdf(data, url); });
                }
                if (type.indexOf('image/') === 0) {
                    return r.blob().then(function (blob) { showImage(blob, name); });
                }
                if (type.indexOf('text/html') === 0) {
                    // A print view or report page: load it in a frame at its own URL,
                    // so its scripts see their real address and query string.
                    if (abort) abort.abort();
                    viewer.title.textContent = 'Print view';
                    viewer.save.hidden = true;
                    showPage(url);
                    return;
                }
                if (abort) abort.abort();
                message('<p><strong>' + escapeHtml(name) + '</strong></p>' +
                    '<p>This file cannot be shown in the app. Download it to open it on your phone.</p>' +
                    '<button type="button" class="app-fv__btn app-fv__btn--solid" data-fv="save">' + ICON_SAVE + '<span>Download</span></button>');
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                if (current === null || current.url !== url) return;
                viewer.title.textContent = 'Could not open';
                message('<p>The file could not be opened in the app. Check your connection and try again, or download it.</p>' +
                    '<button type="button" class="app-fv__btn app-fv__btn--solid" data-fv="save">' + ICON_SAVE + '<span>Download</span></button>');
            });
    }

    function hideViewer() {
        if (!viewer || viewer.root.hidden) return;
        if (current && current.abort) current.abort.abort();
        current = null;
        viewer.root.hidden = true;
        viewer.body.innerHTML = '';   // frees canvases and frames
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        document.documentElement.style.overflow = '';
        if (returnFocus && returnFocus.focus) { try { returnFocus.focus(); } catch (e) { /* gone */ } }
    }

    function closeViewer() {
        if (history.state && history.state.appFileViewer) history.back();   // popstate hides it
        else hideViewer();
    }

    window.addEventListener('popstate', hideViewer);

    function showImage(blob, name) {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(blob);
        var wrap = document.createElement('div');
        wrap.className = 'app-fv__pages';
        var img = document.createElement('img');
        img.alt = name;
        img.src = objectUrl;
        wrap.appendChild(img);
        viewer.body.innerHTML = '';
        viewer.body.appendChild(wrap);
    }

    function showPage(url) {
        var frame = document.createElement('iframe');
        frame.className = 'app-fv__frame';
        frame.title = 'Print view';
        frame.src = url;
        viewer.body.innerHTML = '';
        viewer.body.appendChild(frame);
    }

    var pdfjsLoading = null;
    function loadPdfJs() {
        if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
        if (!pdfjsLoading) {
            // pdf.js 4+ ships only as an ES module (public/vendor/pdfjs/VERSION.txt).
            pdfjsLoading = import(PDFJS).then(function (pdfjsLib) {
                pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS_WORKER;
                window.pdfjsLib = pdfjsLib;
                return pdfjsLib;
            }, function (error) {
                pdfjsLoading = null;
                throw error;
            });
        }
        return pdfjsLoading;
    }

    function showPdf(data, url) {
        return loadPdfJs()
            // Attachments come from other users: keep pdf.js on a release with no open advisory (VERSION.txt).
            // No annotation layer or scripting is loaded, so a PDF's own JavaScript never runs here.
            .then(function (pdfjsLib) { return pdfjsLib.getDocument({ data: new Uint8Array(data) }).promise; })
            .then(function (pdf) {
                if (current === null || current.url !== url) return;
                var wrap = document.createElement('div');
                wrap.className = 'app-fv__pages';
                viewer.body.innerHTML = '';
                viewer.body.appendChild(wrap);

                var cssWidth = Math.max(240, viewer.body.clientWidth - 16);
                var ratio = Math.min(window.devicePixelRatio || 1, 2);

                // Render one page after another: the first page appears at once and
                // a long report does not hold every page in memory while it draws.
                var renderPage = function (n) {
                    if (n > pdf.numPages || current === null || current.url !== url) return null;
                    return pdf.getPage(n).then(function (page) {
                        var base = page.getViewport({ scale: 1 });
                        var viewport = page.getViewport({ scale: (cssWidth / base.width) * ratio });
                        var canvas = document.createElement('canvas');
                        canvas.width = Math.floor(viewport.width);
                        canvas.height = Math.floor(viewport.height);
                        canvas.style.width = Math.floor(viewport.width / ratio) + 'px';
                        canvas.setAttribute('role', 'img');
                        canvas.setAttribute('aria-label', 'Page ' + n + ' of ' + pdf.numPages);
                        wrap.appendChild(canvas);
                        return page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
                    }).then(function () { return renderPage(n + 1); });
                };
                return renderPage(1);
            });
    }

    /* ---------- Hooks: window.open and new-window / download links ---------- */

    // Callers test the return value (`if (!w) location.href = url`), so hand back a
    // harmless stand-in for a window.
    function stubWindow() {
        var noop = function () {};
        return { closed: false, opener: null, close: noop, focus: noop, blur: noop, print: noop };
    }

    window.open = function (url, target) {
        var t = String(target || '_blank').toLowerCase();
        var link = (t === '_self' || t === '_parent' || t === '_top') ? null : fileUrl(url);
        if (!link) return nativeOpen.apply(null, arguments);
        openViewer(link);
        return stubWindow();
    };

    // Bubble phase on window, so a page's own click handler runs first and can
    // still cancel the link.
    window.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || (viewer && viewer.root.contains(a))) return;
        if ((a.getAttribute('target') || '').toLowerCase() !== '_blank' && !a.hasAttribute('download')) return;
        var link = fileUrl(a.href);
        if (!link) return;
        e.preventDefault();
        openViewer(link);
    });
})();
</script>
@endif
@endauth
