/**
 * COE question papers — read-only paper viewer (See Attachment / View … Paper).
 * Markup: resources/views/admin/coe/partials/paper_viewer_modal.blade.php.
 *
 *   CoePaperViewer.open({ url: '…/original', title: 'QP-3-015 · Counselling', subtitle: 'Original Paper · V1' });
 *   CoePaperViewer.print({ url: '…/original', title: '…' });   // administrator: print, no viewer
 *
 * The server answers { format: 'html' | 'docx', content, watermark }: an editor
 * paper as its cleaned HTML, a Word file as base64 that docx-preview lays out
 * (loaded on first use). The paper is never offered as a file.
 *
 * The same deterrents guard the paper editor (Add / Edit Original Paper,
 * Translate Question Paper) through CoePaperGuard:
 *
 *   CoePaperGuard.guard({ active: fn, shield: fn(on), copyKeys: bool });
 *   CoePaperGuard.keepClipboard(editableEl, function (html) { … insert … });
 *   CoePaperGuard.report('…/hidden', 'left');                  // the paper was covered: logged
 *   el.style.backgroundImage = CoePaperGuard.watermark('Name · ID 12 · 29-10-2026 10:15');
 *
 * These are deterrents: no browser can stop a phone camera or a capture tool
 * outside it. What makes a leak traceable is the viewer's name, ID and time
 * stamped across the whole page.
 */
(function (window, document, $) {
    'use strict';

    var JSZIP = 'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js';
    var DOCX_PREVIEW = 'https://cdn.jsdelivr.net/npm/docx-preview@0.3.5/dist/docx-preview.min.js';

    // With Ctrl (Cmd on a Mac): save, print, view source; copy, cut, select all
    // where the paper is only shown; devtools with Shift.
    var SAVE_KEYS = ['s', 'p', 'u'];
    var COPY_KEYS = ['c', 'x', 'a'];
    var DEVTOOLS_KEYS = ['i', 'j', 'c'];

    // On <body>, printing gives a blank page (coe-admin.css).
    var NO_PRINT = 'coe-paper-guarded';

    // What the system clipboard holds after a copy inside the editor.
    var CLIPBOARD_MARK = '[Question paper text - it can only be pasted inside the paper]';

    var scripts = {};
    var el = null;
    var modal = null;
    var request = null;
    var isOpen = false;
    // View Question Paper's state while a paper with sets is open: {summary, sets, mode, hasKey, selected, tab}.
    var view = null;

    function loadScript(src) {
        if (!scripts[src]) {
            scripts[src] = $.Deferred(function (d) {
                var s = document.createElement('script');
                s.src = src;
                s.onload = function () { d.resolve(); };
                s.onerror = function () { delete scripts[src]; d.reject(); };
                document.head.appendChild(s);
            }).promise();
        }
        return scripts[src];
    }

    function docxPreview() {
        return (window.JSZip ? $.when() : loadScript(JSZIP)).then(function () {
            return window.docx ? $.when() : loadScript(DOCX_PREVIEW);
        });
    }

    function toBytes(base64) {
        var bin = window.atob(base64);
        var out = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) { out[i] = bin.charCodeAt(i); }
        return out.buffer;
    }

    function escapeXml(text) {
        return String(text).replace(/[<>&"']/g, function (c) {
            return { '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&apos;' }[c];
        });
    }

    // One tilted line, tiled over the whole paper (it scrolls with it) - dense and
    // dark enough that a screenshot cannot be cropped or cleaned of it. The tile
    // grows with the text, so a long name is never cut off at its edges.
    function watermark(text) {
        var len = Math.ceil(String(text).length * 8.2);     // ~width of 15px bold Arial
        var w = Math.max(440, Math.ceil(len * 0.92) + 40);  // cos 24°
        var h = Math.max(200, Math.ceil(len * 0.41) + 40);  // sin 24°
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + w + '" height="' + h + '">' +
            '<text x="' + (w / 2) + '" y="' + (h / 2) + '" text-anchor="middle" dominant-baseline="middle" ' +
            'transform="rotate(-24 ' + (w / 2) + ' ' + (h / 2) + ')" ' +
            'font-family="Arial, sans-serif" font-size="15" font-weight="600" fill="#0b2a5b" fill-opacity="0.22">' +
            escapeXml(text) + '</text></svg>';
        return 'url("data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg) + '")';
    }

    function state(text) {
        el.state.textContent = text || '';
        el.state.hidden = !text;
    }

    function clear() {
        if (request) { request.abort(); request = null; }
        view = null;
        el.nav.innerHTML = '';
        el.nav.hidden = true;
        el.sheet.innerHTML = '';
        el.sheet.className = 'coe-viewer__sheet';
        el.mark.style.backgroundImage = '';
        el.stage.hidden = true;
    }

    function shield(on) {
        el.content.classList.toggle('is-shielded', on);
    }

    function esc(text) {
        return String(text == null ? '' : text).replace(/[<>&"']/g, function (c) {
            return { '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /*
     * View Question Paper (Figma, 2026-12-18): the header facts, one card per set and, when the
     * server sent a key (only to whom the faculty ticked, AnswerKeyAccess), Question Paper |
     * Answer Key. The sheet shows the selected set's paper or its key; Set A first.
     */
    function navHtml() {
        var s = view.summary, sets = view.sets, out = '';
        if (s) {
            out += '<dl class="coe-qp-summary">' +
                '<div><dt>Course Name</dt><dd>' + esc(s.course) + '</dd></div>' +
                '<div><dt>Examination Name</dt><dd>' + esc(s.examination) + '</dd></div>' +
                '<div><dt>Term Name</dt><dd>' + esc(s.term) + '</dd></div>' +
                '<div><dt>Total Marks</dt><dd>' + esc(s.max_marks) + '</dd></div></dl>';
        }
        if (sets.length > 1) {
            out += '<div class="row g-3 coe-viewer__cards">';
            sets.forEach(function (set, k) {
                var sel = k === view.selected;
                var marks = s && s.max_marks !== '-' ? s.max_marks + ' marks' : '';
                var line = set.questions ? set.questions + ' questions' + (marks ? '  •  ' + marks : '') : marks;
                var note = view.mode === 'shuffled'
                    ? (k === 0 ? 'Master Paper' : (sel ? 'Selected preview' : 'Unique question order'))
                    : (sel ? 'Selected preview' : '');
                out += '<div class="col-sm-6 col-xl-3">' +
                    '<button type="button" class="coe-sets-card' + (sel ? ' is-selected' : '') + '" data-viewer-set="' + k + '" aria-pressed="' + sel + '">' +
                    '<span class="coe-sets-card__head"><span class="coe-sets-card__name">Set ' + esc(set.letter) + '</span>' +
                    '<span class="coe-sets-badge is-ready">Ready</span></span>' +
                    (line ? '<span class="coe-sets-card__line">' + esc(line) + '</span>' : '') +
                    (note ? '<span class="coe-sets-card__note">' + note + '</span>' : '') + '</button></div>';
            });
            out += '</div>';
        }
        if (view.hasKey) {
            out += '<div class="coe-qp-tabs" role="group" aria-label="Question paper or answer key">' +
                '<button type="button" data-viewer-tab="paper" class="' + (view.tab === 'paper' ? 'is-active' : '') + '" aria-pressed="' + (view.tab === 'paper') + '">Question Paper</button>' +
                '<button type="button" data-viewer-tab="key" class="' + (view.tab === 'key' ? 'is-active' : '') + '" aria-pressed="' + (view.tab === 'key') + '">Answer Key</button></div>';
        }
        return out;
    }

    function showView() {
        var set = view.sets[view.selected];
        var key = view.tab === 'key';
        el.nav.innerHTML = navHtml();
        el.nav.hidden = el.nav.innerHTML === '';
        el.sheet.classList.toggle('is-key', key);
        // Both cleaned / built on the server (PaperHtmlSanitizer, AnswerKey: every text escaped).
        el.sheet.innerHTML = key ? (set.key || '<p class="coe-viewer__state">No answer key for this set.</p>') : set.html;
    }

    function render(res) {
        if (res.format === 'html') {
            el.sheet.classList.add('coe-paper-view');
            if (res.sets && res.sets.length) {
                view = {
                    summary: res.summary || null,
                    sets: res.sets,
                    mode: res.mode || null,
                    hasKey: res.sets.some(function (s) { return !!s.key; }),
                    selected: 0,
                    tab: 'paper'
                };
                showView();
                return $.when();
            }
            el.sheet.innerHTML = res.content;          // cleaned on the server (PaperHtmlSanitizer)
            return $.when();
        }
        return docxPreview().then(function () {
            return window.docx.renderAsync(toBytes(res.content), el.sheet, el.sheet, {
                className: 'docx',
                inWrapper: true,
                breakPages: true,
                useBase64URL: true,
                renderComments: false
            });
        });
    }

    function open(o) {
        setup();
        clear();
        shield(false);
        el.title.textContent = o.title || 'Question Paper';
        el.sub.textContent = o.subtitle || '';
        state('Loading the question paper…');
        modal.show();

        var current = request = $.ajax({ url: o.url, method: 'GET', dataType: 'json', headers: { Accept: 'application/json' } });
        current
            .then(function (res) {
                if (request !== current) { return $.Deferred().reject().promise(); }
                el.mark.style.backgroundImage = watermark(res.watermark || '');
                el.stage.hidden = false;
                return render(res);
            })
            .then(function () {
                if (request === current) { state(''); request = null; }
            }, function (xhr) {
                if (request !== current || (xhr && xhr.statusText === 'abort')) { return; }
                request = null;
                clear();
                state(xhr && xhr.status === 404
                    ? 'This question paper is not available.'
                    : 'The question paper could not be shown. Please try again.');
            });
    }

    // The page's coe-admin.css: the paper styles (.coe-paper-view) for the print copy.
    function paperCss() {
        var link = document.querySelector('link[href*="coe-admin.css"]');
        return link ? link.href : null;
    }

    /**
     * Print … Paper (COE administrator): the paper laid out in a hidden frame and
     * handed to the browser's print dialog - no file, and no watermark on the
     * printed exam paper. Resolves once the dialog has been opened.
     *
     *   CoePaperViewer.print({ url: '…/original', title: 'QP-3-015 · Counselling' });
     */
    function print(o) {
        var frame = null;

        function remove() {
            if (frame && frame.parentNode) { frame.parentNode.removeChild(frame); }
        }

        return $.ajax({ url: o.url, method: 'GET', dataType: 'json', headers: { Accept: 'application/json' } })
            .then(function (res) {
                frame = document.createElement('iframe');
                frame.setAttribute('aria-hidden', 'true');
                frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
                document.body.appendChild(frame);

                var doc = frame.contentDocument;
                doc.open();
                doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title></title>' +
                    '<style>@page{margin:14mm}body{margin:0;background:#fff;' +
                    '-webkit-print-color-adjust:exact;print-color-adjust:exact}</style></head><body></body></html>');
                doc.close();
                doc.title = o.title || 'Question Paper';    // the browser prints it in the page header

                if (res.format === 'html') {
                    var css = paperCss();
                    var styled = $.Deferred();
                    if (css) {
                        var link = doc.createElement('link');
                        link.rel = 'stylesheet';
                        link.href = css;
                        link.onload = link.onerror = function () { styled.resolve(); };
                        doc.head.appendChild(link);
                    } else {
                        styled.resolve();
                    }
                    var sheet = doc.createElement('div');
                    sheet.className = 'coe-paper-view';
                    sheet.innerHTML = res.content;          // cleaned on the server (PaperHtmlSanitizer)
                    doc.body.appendChild(sheet);
                    return styled.promise();
                }
                return docxPreview().then(function () {
                    return window.docx.renderAsync(toBytes(res.content), doc.body, doc.head, {
                        className: 'docx',
                        inWrapper: false,
                        breakPages: true,
                        useBase64URL: true,
                        renderComments: false
                    });
                });
            })
            .then(function () {
                var win = frame.contentWindow;
                win.addEventListener('afterprint', remove);
                setTimeout(remove, 60000);                  // a browser that never reports afterprint
                win.focus();
                win.print();
            }, function (err) {
                remove();
                return $.Deferred().reject(err && err.status === 404
                    ? 'This question paper is not available.'
                    : 'The question paper could not be printed. Please try again.').promise();
            });
    }

    /**
     * Screen-capture deterrents for a paper on screen, while o.active() says so:
     * o.shield(true, reason) covers it whenever this window is not the one in use
     * (Win+Shift+S, Snipping Tool, Alt+Tab, another tab: 'left') or PrintScreen
     * is pressed ('printscreen'), and o.shield(false) uncovers it on return; save
     * / print / source / devtools keys are swallowed, and copy keys too unless
     * o.copyKeys.
     *
     * A capture tool that takes PrintScreen for itself (Lightshot, ShareX) shoots
     * before the page hears of it - only the 'left' that follows is seen, which
     * is why the editor reports every cover (report()).
     */
    function guard(o) {
        function blocks(e) {
            var key = (e.key || '').toLowerCase();
            var ctrl = e.ctrlKey || e.metaKey;
            return key === 'printscreen' || key === 'f12'
                || (ctrl && e.shiftKey && DEVTOOLS_KEYS.indexOf(key) !== -1)
                || (ctrl && SAVE_KEYS.indexOf(key) !== -1)
                || (ctrl && !o.copyKeys && COPY_KEYS.indexOf(key) !== -1);
        }

        // Capture phase, so nothing on the page sees these first.
        document.addEventListener('keydown', function (e) {
            if (!o.active() || !blocks(e)) { return; }
            e.preventDefault();
            e.stopPropagation();
            if ((e.key || '').toLowerCase() === 'printscreen') { o.shield(true, 'printscreen'); }
        }, true);
        // Windows takes the PrintScreen shot on key down and only reports key up:
        // empty the clipboard and keep the paper covered until the user returns.
        document.addEventListener('keyup', function (e) {
            if (!o.active() || (e.key || '').toLowerCase() !== 'printscreen') { return; }
            o.shield(true, 'printscreen');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText('').catch(function () {});
            }
        }, true);

        window.addEventListener('blur', function () { if (o.active()) { o.shield(true, 'left'); } });
        window.addEventListener('focus', function () { o.shield(false); });
        document.addEventListener('visibilitychange', function () {
            if (o.active() && document.hidden) { o.shield(true, 'left'); }
        });
    }

    /**
     * Tell the server the paper was covered (reason: 'left' | 'printscreen') for
     * the Question Paper Management Logs. A beacon still goes out while the tab
     * is being hidden; nothing is shown if it fails.
     */
    function report(url, reason) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var data = new FormData();
        data.append('_token', meta ? meta.content : '');
        data.append('reason', reason);
        if (navigator.sendBeacon && navigator.sendBeacon(url, data)) { return; }
        $.ajax({ url: url, method: 'POST', data: data, processData: false, contentType: false });
    }

    /**
     * Copy and cut inside `el` (the editor) stay inside the page: the system
     * clipboard only gets CLIPBOARD_MARK, and pasting that back into `el` calls
     * insert(html) with what was copied. Pasting from outside (Word) still works.
     * Dragging text out is blocked.
     */
    function keepClipboard(el, insert) {
        var held = null;

        function take(e, cut) {
            var sel = window.getSelection();
            if (!sel || sel.isCollapsed || !sel.rangeCount) { return; }
            var box = document.createElement('div');
            box.appendChild(sel.getRangeAt(0).cloneContents());
            held = box.innerHTML;
            e.preventDefault();
            if (e.clipboardData) { e.clipboardData.setData('text/plain', CLIPBOARD_MARK); }
            if (cut) { document.execCommand('delete'); }
        }

        el.addEventListener('copy', function (e) { take(e, false); });
        el.addEventListener('cut', function (e) { take(e, true); });
        el.addEventListener('paste', function (e) {
            var text = e.clipboardData ? e.clipboardData.getData('text/plain') : '';
            if (held !== null && text === CLIPBOARD_MARK) {
                e.preventDefault();
                insert(held);
            }
        }, true);
        el.addEventListener('dragstart', function (e) { e.preventDefault(); });
    }

    function setup() {
        if (el) { return; }
        var root = document.getElementById('coePaperViewer');
        el = {
            root: root,
            content: root.querySelector('.coe-viewer'),
            title: document.getElementById('coePaperViewerTitle'),
            sub: document.getElementById('coePaperViewerSub'),
            state: document.getElementById('coePaperViewerState'),
            stage: document.getElementById('coePaperViewerStage'),
            sheet: document.getElementById('coePaperViewerSheet'),
            mark: document.getElementById('coePaperViewerMark'),
            nav: document.getElementById('coePaperViewerNav')
        };
        modal = bootstrap.Modal.getOrCreateInstance(root);

        // A set card or Question Paper | Answer Key: show that set / tab.
        el.nav.addEventListener('click', function (e) {
            if (!view) { return; }
            var card = e.target.closest('[data-viewer-set]');
            var tab = e.target.closest('[data-viewer-tab]');
            if (card) { view.selected = Number(card.getAttribute('data-viewer-set')); }
            else if (tab) { view.tab = tab.getAttribute('data-viewer-tab'); }
            else { return; }
            showView();
        });

        root.addEventListener('show.bs.modal', function () {
            isOpen = true;
            document.body.classList.add(NO_PRINT);
        });
        // Nothing of the paper stays in the page once it is closed.
        root.addEventListener('hidden.bs.modal', function () {
            isOpen = false;
            document.body.classList.remove(NO_PRINT);
            clear();
            state('');
        });

        ['contextmenu', 'copy', 'cut', 'dragstart', 'selectstart'].forEach(function (type) {
            root.addEventListener(type, function (e) { e.preventDefault(); });
        });

        guard({ active: function () { return isOpen; }, shield: shield });
        el.content.addEventListener('click', function () { shield(false); });
    }

    window.CoePaperViewer = { open: open, print: print };
    window.CoePaperGuard = { guard: guard, keepClipboard: keepClipboard, watermark: watermark, report: report, NO_PRINT: NO_PRINT };
})(window, document, jQuery);
