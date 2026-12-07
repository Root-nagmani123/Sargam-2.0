/*
 * Stacked list tables on phones.
 *
 * Labels every cell of a .programme-dt-table with its column header
 * (data-label) and marks the table .ds-stack; sargam-app.css then turns each
 * row into a labelled card below 576px. Wider screens are untouched.
 *
 * Re-labels whenever the table's rows or header change (DataTables draws,
 * paging, column show/hide, rows added by page scripts), via one
 * MutationObserver per table.
 *
 * Skipped, because they already handle narrow screens their own way:
 *   - DataTables scrollX tables (header lives in a separate cloned table)
 *   - DataTables Responsive tables (columns collapse into a child row)
 *   - multi-row headers with colspans (no 1:1 header per cell)
 * Opt out on any table or ancestor with data-ds-stack="false".
 */
(function () {
    'use strict';

    // Once per page: the Android app loads it again for layouts whose footer does not.
    if (window.__dsTableStack) return;
    window.__dsTableStack = true;

    // The Android app stacks every list table (public/js/app-pages.js sets this first).
    var SELECTOR = window.DS_STACK_SELECTOR || 'table.programme-dt-table';
    var APP = !!window.DS_STACK_SELECTOR;

    /** The header the cells belong to: the table's own, or (app only) the scrollX clone's. */
    function headerOf(table) {
        if (table.tHead && table.tHead.rows.length) return table.tHead;
        var scroll = APP && table.closest('.dataTables_scroll');
        var clone = scroll && scroll.querySelector('.dataTables_scrollHead table');
        return clone && clone.tHead;
    }

    function headerLabels(table) {
        var head = headerOf(table);
        var rows = head ? head.rows : [];
        if (!rows.length) return null;
        var cells = rows[rows.length - 1].cells;
        var labels = [];
        for (var i = 0; i < cells.length; i++) {
            if (cells[i].colSpan > 1) return null;
            labels.push(cells[i].textContent.replace(/\s+/g, ' ').trim());
        }
        return labels;
    }

    function skipped(table) {
        return !!(table.closest('[data-ds-stack="false"]')
            // The web leaves scrollX tables alone; the app stacks them with the clone's labels.
            || (!APP && table.closest('.dataTables_scroll'))
            || table.closest('.dataTables_scrollHead, .dataTables_scrollFoot, .fc')
            // DataTables Responsive collapses columns into child rows on the web; the app shows
            // every column in the card instead (app-pages.css unhides them).
            || (!APP && table.classList.contains('dtr-inline'))
            || (!APP && table.classList.contains('dtr-column')));
    }

    function label(table) {
        var labels = skipped(table) ? null : headerLabels(table);
        if (!labels) {
            table.classList.remove('ds-stack');
            // scrollX clones the header into its own table, class and all.
            var scroll = table.closest('.dataTables_scroll');
            if (scroll) {
                var clones = scroll.querySelectorAll('table.ds-stack');
                for (var k = 0; k < clones.length; k++) clones[k].classList.remove('ds-stack');
            }
            return;
        }
        table.classList.add('ds-stack');
        for (var b = 0; b < table.tBodies.length; b++) {
            var rows = table.tBodies[b].rows;
            for (var r = 0; r < rows.length; r++) {
                var col = 0;
                for (var c = 0; c < rows[r].cells.length; c++) {
                    var td = rows[r].cells[c];
                    // A cell spanning columns is an empty-state or group row: no label.
                    var text = td.colSpan > 1 ? '' : labels[col];
                    if (text) td.setAttribute('data-label', text);
                    else td.removeAttribute('data-label');
                    col += td.colSpan;
                }
            }
        }
    }

    function watch(table) {
        // DataTables' header/footer clones: never stacked, and labelling one would unstack its table.
        if (table.__dsStackWatched || table.closest('.dataTables_scrollHead, .dataTables_scrollFoot')) return;
        table.__dsStackWatched = true;
        label(table);
        var queued = false;
        // Only attributes change during labelling, so childList cannot loop.
        new MutationObserver(function () {
            if (queued) return;
            queued = true;
            requestAnimationFrame(function () { queued = false; label(table); });
        }).observe(table, { childList: true, subtree: true });
    }

    // A table wider than its box must be scrollable from the keyboard too (WCAG 2.1.1):
    // make the overflowing wrapper focusable and name it.
    function focusableScrollRegions() {
        var boxes = document.querySelectorAll('.table-responsive, .dataTables_scrollBody');
        for (var i = 0; i < boxes.length; i++) {
            var box = boxes[i];
            var overflows = box.scrollWidth > box.clientWidth + 1;
            if (overflows && !box.hasAttribute('tabindex')) {
                box.setAttribute('tabindex', '0');
                box.setAttribute('role', 'region');
                box.setAttribute('aria-label', 'Scrollable table');
                box.setAttribute('data-ds-scroll-region', '');
            } else if (!overflows && box.hasAttribute('data-ds-scroll-region')) {
                box.removeAttribute('tabindex');
                box.removeAttribute('role');
                box.removeAttribute('aria-label');
                box.removeAttribute('data-ds-scroll-region');
            }
        }
    }

    var regionsQueued = false;
    function queueRegions() {
        if (regionsQueued) return;
        regionsQueued = true;
        requestAnimationFrame(function () { regionsQueued = false; focusableScrollRegions(); });
    }

    function scan() {
        var tables = document.querySelectorAll(SELECTOR);
        for (var i = 0; i < tables.length; i++) watch(tables[i]);
        queueRegions();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan);
    else scan();
    window.addEventListener('load', queueRegions);
    window.addEventListener('resize', queueRegions);
    if (window.jQuery) window.jQuery(document).on('draw.dt', queueRegions);
    // DataTables can wrap or flag a table at init without touching its rows.
    if (window.jQuery) window.jQuery(document).on('init.dt', function (e, settings) {
        if (settings && settings.nTable && settings.nTable.matches(SELECTOR)) {
            watch(settings.nTable);
            label(settings.nTable);
        }
    });
})();
