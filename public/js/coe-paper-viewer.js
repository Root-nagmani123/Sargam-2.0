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
        el.sheet.innerHTML = '';
        el.sheet.className = 'coe-viewer__sheet';
        el.mark.style.backgroundImage = '';
        el.stage.hidden = true;
    }

    function shield(on) {
        el.content.classList.toggle('is-shielded', on);
    }

    function render(res) {
        if (res.format === 'html') {
            el.sheet.classList.add('coe-paper-view');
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
            mark: document.getElementById('coePaperViewerMark')
        };
        modal = bootstrap.Modal.getOrCreateInstance(root);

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

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /**
     * View Question Paper (2026-12-21; admin/coe/paper_view/show): the paper on a page of its own,
     * guarded like the viewer. The server's JSON (the same address the viewer used) adds `sets`
     * (QuestionPaperStorage::viewSets(): letter, questions, marks, html, key per set) and
     * `sets_mode`: a card per set when there are several, Question Paper | Answer Key when a key
     * came (it comes only to whom may see it), and the selected set's paper or key. A Word paper,
     * or an answer without `sets`, is shown whole, as in the viewer.
     *
     *   CoePaperViewer.page({ url: '…/original', keyOnly: false });   // keyOnly: the evaluator, key only
     */
    function page(o) {
        var card = document.getElementById('qpvCard');
        var p = {
            sets: document.getElementById('qpvSets'),
            tabs: document.getElementById('qpvTabs'),
            state: document.getElementById('qpvState'),
            stage: document.getElementById('qpvStage'),
            sheet: document.getElementById('qpvSheet'),
            mark: document.getElementById('qpvMark')
        };
        var data = null;
        var selected = 0;
        var tab = o.keyOnly ? 'key' : 'paper';

        // Printing gives a blank page; nothing on the card can be copied, dragged or right-clicked.
        document.body.classList.add(NO_PRINT);
        ['contextmenu', 'copy', 'cut', 'dragstart', 'selectstart'].forEach(function (type) {
            card.addEventListener(type, function (e) { e.preventDefault(); });
        });
        function cover(on) { card.classList.toggle('is-shielded', !!on); }
        guard({ active: function () { return true; }, shield: cover });
        card.querySelector('.coe-qp-shield').addEventListener('click', function () { cover(false); });

        function say(text) {
            p.state.textContent = text || '';
            p.state.hidden = !text;
        }

        // As the editor's set cards: Set A of a shuffled paper is the master, the card shown reads
        // "Selected preview", the other shuffled sets "Unique question order".
        function note(k) {
            var shuffled = data.sets_mode === 'shuffled';
            if (shuffled && k === 0) { return 'Master Paper'; }
            if (k === selected) { return 'Selected preview'; }
            return shuffled ? 'Unique question order' : 'Own questions';
        }

        function drawCards() {
            p.sets.innerHTML = data.sets.map(function (s, k) {
                var sel = k === selected;
                var line = s.questions
                    ? s.questions + ' questions  •  ' + s.marks + ' marks'
                    : 'No numbered questions';
                return '<div class="col-sm-6 col-xl-3">' +
                    '<button type="button" class="coe-sets-card' + (sel ? ' is-selected' : '') + '" data-qpv-set="' + k + '" aria-pressed="' + sel + '">' +
                    '<span class="coe-sets-card__head"><span class="coe-sets-card__name">Set ' + escapeHtml(s.letter) + '</span>' +
                    '<span class="coe-sets-badge is-ready">Ready</span></span>' +
                    '<span class="coe-sets-card__line">' + line + '</span>' +
                    '<span class="coe-sets-card__note">' + note(k) + '</span></button></div>';
            }).join('');
        }

        function drawSheet() {
            var s = data.sets[selected];
            p.sheet.className = 'coe-viewer__sheet coe-paper-view' + (tab === 'key' ? ' coe-qp-viewpage__key' : '');
            p.sheet.innerHTML = (tab === 'key' ? s.key : s.html) || '';   // cleaned / escaped on the server
            $(p.tabs).find('[data-qpv-tab]').each(function () {
                var on = this.getAttribute('data-qpv-tab') === tab;
                this.classList.toggle('is-active', on);
                this.setAttribute('aria-pressed', String(on));
            });
        }

        $(p.sets).on('click', '[data-qpv-set]', function () {
            selected = parseInt(this.getAttribute('data-qpv-set'), 10) || 0;
            drawCards();
            drawSheet();
        });
        $(p.tabs).on('click', '[data-qpv-tab]', function () {
            tab = this.getAttribute('data-qpv-tab');
            drawSheet();
        });

        $.ajax({ url: o.url, method: 'GET', dataType: 'json', headers: { Accept: 'application/json' } })
            .then(function (res) {
                p.mark.style.backgroundImage = watermark(res.watermark || '');
                p.stage.hidden = false;
                if (res.format === 'html' && res.sets && res.sets.length) {
                    data = res;
                    var hasKey = res.sets.some(function (s) { return !!s.key; });
                    if (o.keyOnly && !hasKey) { return $.Deferred().reject({ status: 404 }).promise(); }
                    p.sets.hidden = res.sets.length < 2;
                    p.tabs.hidden = o.keyOnly || !hasKey;
                    if (!p.sets.hidden) { drawCards(); }
                    drawSheet();
                    return $.when();
                }
                if (res.format === 'html') {
                    p.sheet.className = 'coe-viewer__sheet coe-paper-view';
                    p.sheet.innerHTML = res.content;          // cleaned on the server (PaperHtmlSanitizer)
                    return $.when();
                }
                return docxPreview().then(function () {
                    return window.docx.renderAsync(toBytes(res.content), p.sheet, p.sheet, {
                        className: 'docx',
                        inWrapper: true,
                        breakPages: true,
                        useBase64URL: true,
                        renderComments: false
                    });
                });
            })
            .then(function () { say(''); }, function (xhr) {
                p.stage.hidden = true;
                p.sheet.innerHTML = '';
                var r = (xhr && xhr.responseJSON) || {};
                say(xhr && xhr.status === 403 && r.message ? r.message
                    : xhr && xhr.status === 404 ? 'This question paper is not available.'
                    : 'The question paper could not be shown. Please try again.');
            });
    }

    window.CoePaperViewer = { open: open, print: print, page: page };
    window.CoePaperGuard = { guard: guard, keepClipboard: keepClipboard, watermark: watermark, report: report, NO_PRINT: NO_PRINT };
})(window, document, jQuery);
