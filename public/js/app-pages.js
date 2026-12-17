/*
 * Sargam Android app: existing pages shown inside the app (body.sargam-app-chrome).
 * Loaded by app.partials.inner-page-end, in the app only, with public/css/app-pages.css.
 *
 * Filter blocks (the house list design's Filters row, and any block named "filter" holding
 * two or more fields) fold behind one "Filters" button showing how many are set, so a
 * list starts with its rows rather than a screen of selects. The fields stay where they
 * were, with their own scripts; only the block is hidden and shown.
 * List tables become labelled cards through table-stack.js (DS_STACK_SELECTOR, set by
 * partials/app-chrome). DataTables lists load more rows as the user scrolls, in place of
 * page numbers.
 */
(function () {
    'use strict';

    var FIELDS = 'select, input:not([type=hidden]):not([type=button]):not([type=submit]):not([type=reset])';
    var uid = 0;

    function activeCount(block) {
        var n = 0;
        block.querySelectorAll(FIELDS).forEach(function (field) {
            if (field.closest('.dataTables_filter')) return;
            if (field.type === 'checkbox' || field.type === 'radio') { if (field.checked && field.defaultChecked !== field.checked) n++; return; }
            if (field.tagName === 'SELECT') {
                var values = Array.prototype.filter.call(field.selectedOptions || [], function (o) { return o.value !== '' && o.index > 0; });
                if (values.length) n++;
                return;
            }
            if (String(field.value || '').trim() !== '') n++;
        });
        return n;
    }

    function fold(block) {
        if (block.__appFolded) return;
        block.__appFolded = true;
        block.id = block.id || 'appFilters' + (++uid);
        block.classList.add('app-filters-block');

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'btn app-filters-toggle';
        toggle.setAttribute('aria-controls', block.id);
        toggle.setAttribute('aria-expanded', 'false');
        toggle.innerHTML = '<i class="bi bi-funnel" aria-hidden="true"></i><span>Filters</span>' +
            '<span class="app-filters-count" hidden></span><i class="bi bi-chevron-down" aria-hidden="true"></i>';
        block.parentNode.insertBefore(toggle, block);
        // Search stays in view, above the button: the same element, so the page's search still works.
        block.querySelectorAll('.programme-dt-search, .dataTables_filter').forEach(function (search) {
            search.classList.add('app-search-slot');
            block.parentNode.insertBefore(search, toggle);
        });
        block.hidden = true;

        var count = toggle.querySelector('.app-filters-count');
        function update() {
            var n = activeCount(block);
            count.hidden = n === 0;
            count.textContent = String(n);
            toggle.setAttribute('aria-label', n ? 'Filters, ' + n + ' set' : 'Filters');
        }
        toggle.addEventListener('click', function () {
            var open = block.hidden;
            block.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                var first = block.querySelector(FIELDS);
                if (first) first.focus({ preventScroll: true });
            }
        });
        block.addEventListener('change', update);
        block.addEventListener('input', update);
        block.addEventListener('click', function () { window.setTimeout(update, 0); }); // Reset buttons
        update();
    }

    function blocks() {
        var found = [];
        // The house list design (docs/new-design-index-page.md): the "Filters" label's row.
        document.querySelectorAll('.programme-dt-filters-label').forEach(function (label) {
            if (label.parentElement) found.push(label.parentElement);
        });
        // Any other block named after filters with two or more fields, outside tables and pop-ups.
        document.querySelectorAll('[class*="filter" i], [id*="filter" i]').forEach(function (el) {
            if (el.matches('select, input, button, label, a, option, .dataTables_filter, .app-filters-toggle')) return;
            if (el.closest('table, .modal, .dataTables_wrapper, .app-topbar, .app-tabbar, .dropdown-menu')) return;
            if (el.querySelector('table, .dataTables_wrapper')) return;
            if (el.querySelectorAll(FIELDS).length < 2) return;
            found.push(el);
        });
        // The outermost of nested candidates only.
        return found.filter(function (el, i) {
            return found.indexOf(el) === i && !found.some(function (other) { return other !== el && other.contains(el); });
        });
    }

    // ------------------------------------------------------------------ lazy loading
    // DataTables lists load more rows as the user scrolls instead of showing page numbers.
    // Lists paged by Laravel's paginator keep their page numbers (styled in app-pages.css):
    // their pages wire row buttons when they load, so rows fetched later would not work.

    function statusLine(after) {
        var status = document.createElement('div');
        status.className = 'app-list-status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        after.parentNode.insertBefore(status, after.nextSibling);
        return status;
    }

    function setStatus(status, busy, text) {
        status.hidden = !text && !busy;
        status.innerHTML = (busy ? '<span class="app-list-spinner" aria-hidden="true"></span>' : '') + '<span></span>';
        status.lastChild.textContent = busy ? 'Loading more…' : text;
    }

    /** Calls more() whenever the status line comes within 400px of the screen. */
    function whenNear(status, more) {
        var near = function () {
            var r = status.getBoundingClientRect();
            return r.top < window.innerHeight + 400 && r.bottom > -400 && !status.hidden;
        };
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                if (entries.some(function (e) { return e.isIntersecting; })) more();
            }, { rootMargin: '0px 0px 400px 0px' }).observe(status);
        }
        // Capture: pages scroll an inner box (.page-wrapper), and scroll events do not bubble.
        document.addEventListener('scroll', function () { if (near()) more(); }, { passive: true, capture: true });
        return near;
    }

    function lazyDataTable(api) {
        var settings = api.settings()[0];
        if (!settings || settings.__appLazy || !settings.oFeatures.bPaginate || settings.oScroller) return;
        if (api.page.len() < 0) return; // already "All"
        settings.__appLazy = true;

        var table = api.table().node();
        var wrapper = api.table().container();
        // Hide the paging controls wherever the page put them (DataTables' own, or the house footer).
        var box = table.closest('.card') || table.closest('.programme-dt-panel') || wrapper.parentElement;
        box.classList.add('app-lazy');
        wrapper.classList.add('app-lazy');

        // Append mode: each "more" draws the next page at the table's own page length (the
        // only lengths a server-side endpoint accepts, NormalisesDataTablesRequest), then puts
        // the rows already shown back above it. No page uses DataTables' row API on a row
        // element, so rows kept this way lose nothing.
        var tbody = table.tBodies[0];
        var busy = false;
        var pending = null; // the rows on screen before the next page was asked for
        var status = statusLine(wrapper);

        function shownRows() {
            return Array.prototype.filter.call(tbody.rows, function (r) { return !r.querySelector('td.dataTables_empty'); });
        }
        function update() {
            var total = api.page.info().recordsDisplay;
            var shown = Math.min(shownRows().length, total);
            if (!total) setStatus(status, false, '');
            else setStatus(status, busy, shown < total ? 'Showing ' + shown + ' of ' + total : (total === 1 ? '1 item' : 'All ' + total + ' shown'));
            return { shown: shown, total: total };
        }
        function more() {
            var info = api.page.info();
            if (busy || info.page >= info.pages - 1) return;
            busy = true;
            pending = shownRows();
            update();
            api.page('next').draw('page');
        }
        var near = whenNear(status, more);
        // A failed page load fires no draw: step back so the next scroll asks for it again.
        api.on('xhr', function (e, s, json) {
            if (json || !pending) return;
            pending = null;
            busy = false;
            api.page('previous');
            update();
        });
        api.on('draw', function () {
            if (pending) {
                // Our own next page: the earlier rows go back above it, in order.
                var first = tbody.firstChild;
                pending.forEach(function (row) { tbody.insertBefore(row, first); });
                pending = null;
            } else if (api.page() !== 0) {
                // Any other redraw (search, sort, filter, reload) of a later page: start again
                // from the top, so the list is always rows 1..n.
                api.page(0).draw(false);
                return;
            }
            busy = false;
            update();
            // Short rows can leave the line on screen: keep filling until it is not.
            window.requestAnimationFrame(function () { if (near()) more(); });
        });
        if (api.page() !== 0) api.page(0).draw(false);
        update();
    }

    function lazyDataTables() {
        var $ = window.jQuery;
        if (!$ || !$.fn || !$.fn.dataTable) return;
        $.fn.dataTable.tables().forEach(function (node) { lazyDataTable($(node).DataTable()); });
        // Tables a page initialises later (document-ready handlers run after this file).
        $(document).on('init.dt', function (e, settings) {
            if (e.namespace !== 'dt') return;
            lazyDataTable(new $.fn.dataTable.Api(settings));
        });
    }

    function run() {
        if (!document.body.classList.contains('sargam-app-chrome')) return;
        blocks().forEach(fold);
        lazyDataTables();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
    else run();
})();
