/**
 * COE question-paper grids — shared client-side DataTable wiring.
 *
 * Used by every coe-* listing (My Question Paper, Question Paper, …) so the
 * toolbar, exports and column picker behave identically. Page chrome comes from
 * the global datatable-global-ui.js (search slot + footer); this only adds what
 * those pages have in common on top of it.
 *
 *   var dt = CoeGrid.init({
 *       table: '#qpTable',
 *       title: 'My Question Paper',            // export title + filename
 *       order: [[5, 'asc']],
 *       noSort: [0, 10],                      // S. No. + Action
 *       exclude: [10],                        // columns never exported
 *       filters: { '#qpFilterDrive': 3 },     // select -> column index
 *       rowFilters: { '#sel': 'service' },    // select -> <tr data-*> (no column needed)
 *       snoCol: 0,                            // S. No. column (default 0)
 *       rowCheck: '.qp-row-check',            // optional: export only ticked rows, if any
 *       keep: ['#qpFilterOwn'],               // optional: filters the page handles itself, for reload()
 *       reset: '#qpResetFilters',
 *       download: '#qpDownloadBtn', print: '#qpPrintBtn',
 *       pdf: '#qpDownloadPdf',                // optional: PDF of the same rows/columns
 *       csv: '#qpDownloadCsv',                // optional: CSV of the same rows/columns
 *       (Print is LBSNAA-branded when the page includes admin.coe.partials.print_brand.)
 *       searchToggle: '#qpSearchToggle', searchSlot: '#qpDtSearch',
 *       colvisGrid: '#qpColumnToggleGrid', colvisKey: 'coeMyQuestionPaper:hiddenColumns:v1',
 *       empty: { title: '…', text: '…' }
 *   });
 *
 *   CoeGrid.reload();                         // after an action on a row: reload, filters kept
 */
(function (window, $) {
    'use strict';

    /* table id => its rowFilters, read by that table's one ext.search function (see init). */
    var ROW_FILTERS = {};

    /* ── Reload after an action on a row (Freeze, Unfreeze, Delete …) ─────────
       Filters, search, sort and page live in the browser only, so a plain reload dropped
       them (tester 2027-01-01: "After freezing applied filter got reset"). reload() notes
       them for this tab and the page's next init() puts them back, once: an ordinary
       visit or refresh still opens clean. */
    var GRIDS = {};            // table selector => { dt, selects } on this page
    var KEPT_MS = 60000;       // a slow reload, not a later visit

    function keptKey(table) {
        return 'coeGrid:kept:' + window.location.pathname + window.location.search + table;
    }

    function reload() {
        Object.keys(GRIDS).forEach(function (table) {
            var dt = GRIDS[table].dt;
            var kept = { at: Date.now(), selects: {}, search: dt.search(), order: dt.order(),
                columns: dt.columns().count(), length: dt.page.len(), page: dt.page() };
            GRIDS[table].selects.forEach(function (sel) {
                var $sel = $(sel);
                if ($sel.val()) { kept.selects[sel] = { value: $sel.val(), text: $sel.find('option:selected').text().trim() }; }
            });
            try { sessionStorage.setItem(keptKey(table), JSON.stringify(kept)); } catch (e) { /* noop */ }
        });
        window.location.reload();
    }

    function takeKept(table) {
        try {
            var kept = JSON.parse(sessionStorage.getItem(keptKey(table)) || 'null');
            sessionStorage.removeItem(keptKey(table));
            return kept && Date.now() - kept.at < KEPT_MS ? kept : null;
        } catch (e) { return null; }
    }

    function putBack(o, dt, kept) {
        Object.keys(kept.selects).forEach(function (sel) {
            var $sel = $(sel);
            var want = kept.selects[sel];
            // The action may have taken its last row away, so the page no longer offers it: it stays applied.
            if (!$sel.find('option').filter(function () { return this.value === want.value; }).length) {
                $sel.append(new Option(want.text, want.value));
            }
            $sel.val(want.value).trigger('change');
        });
        if (kept.search) {
            dt.search(kept.search);
            $(o.searchSlot).removeClass('d-none').find('input').val(kept.search);
            $(o.searchToggle).attr('aria-expanded', 'true');
        }
        if (kept.columns === dt.columns().count()) { dt.order(kept.order); }
        dt.page.len(kept.length).draw();
        var pages = dt.page.info().pages;
        if (kept.page && pages) { dt.page(Math.min(kept.page, pages - 1)).draw('page'); }
    }

    function emptyState(icon, title, text) {
        return '<div class="coe-empty"><i class="bi ' + icon + ' d-block mb-2" aria-hidden="true"></i>' +
            '<h6 class="fw-semibold mb-1">' + title + '</h6>' +
            '<p class="mb-0 small">' + text + '</p></div>';
    }

    // Cell text keeps the markup's whitespace, so allow it around the value.
    function exact(value) {
        return value ? '^\\s*' + $.fn.dataTable.util.escapeRegex(value) + '\\s*$' : '';
    }

    function readHidden(key) {
        try {
            var parsed = JSON.parse(localStorage.getItem(key) || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) { return []; }
    }

    function writeHidden(key, cols) {
        try { localStorage.setItem(key, JSON.stringify(cols)); } catch (e) { /* noop */ }
    }

    function headerText(column) {
        return $(column.header()).text().replace(/\s+/g, ' ').trim();
    }

    /* A filter's Select2. Its list is as wide as its longest option, on one line (tester
       2026-12-04: long course names wrapped to six lines in the box-wide list), at least
       the box's width, and slides left to stay in the window (.coe-filter-dd). */
    function filterSelect($sel) {
        if (!window.DropdownSearch) { return; }
        window.DropdownSearch.init($sel[0], { placeholder: $sel.data('placeholder'), allowClear: false, dropdownAutoWidth: true });
        var $box = function () { return $($sel.data('select2').$dropdown); };   // .select2-container--open
        $sel.on('select2:open', function () {
            $box().css('margin-left', 0).find('.select2-dropdown').addClass('coe-filter-dd');
            setTimeout(function () {
                var dd = $box().find('.select2-dropdown')[0];
                if (!dd) { return; }
                var over = dd.getBoundingClientRect().right - (document.documentElement.clientWidth - 16);
                if (over > 0) { $box().css('margin-left', -over); }
            }, 0);
        });
        $sel.on('select2:closing', function () {
            $box().css('margin-left', '').find('.select2-dropdown').removeClass('coe-filter-dd');
        });
    }

    function init(o) {
        var $table = $(o.table);
        var exclude = o.exclude || [];
        var empty = o.empty || {};

        // Server-side mode (CoeGrid.simpleMasterServerSide): the caller supplies
        // its own ajax/columns/serverSide/processing/createdRow instead of
        // reading rows already in the DOM.
        var serverOpts = {};
        ['ajax', 'columns', 'serverSide', 'processing', 'createdRow', 'searchDelay'].forEach(function (k) {
            if (o[k] !== undefined) { serverOpts[k] = o[k]; }
        });

        /* serverFilters: { '#select': 'param' } — filters a server-side grid sends with
           each page request (and a query export), e.g. a Drive Name with no column. */
        var serverFilters = o.serverFilters || {};
        if (Object.keys(serverFilters).length && serverOpts.ajax) {
            var pageData = serverOpts.ajax.data;
            serverOpts.ajax = $.extend({}, serverOpts.ajax, { data: function (d) {
                if (typeof pageData === 'function') { pageData(d); } else if (pageData) { $.extend(d, pageData); }
                Object.keys(serverFilters).forEach(function (sel) { d[serverFilters[sel]] = $(sel).val() || ''; });
            } });
        }

        var dt = $table.DataTable($.extend({
            order: o.order || [],
            // Every column stays on the row (Status + Action included); the
            // .table-responsive wrapper scrolls sideways on narrow screens instead.
            responsive: false,
            columnDefs: [{ targets: o.noSort || [], orderable: false, searchable: false }],
            language: {
                emptyTable: emptyState('bi-file-earmark-text', empty.title || 'No Question Papers', empty.text || 'Nothing to show yet.'),
                zeroRecords: emptyState('bi-search', empty.zeroTitle || 'No Records Found', 'Nothing matches the filters applied.')
            }
        }, serverOpts));

        // S. No. follows the visible order, not the server order.
        // snoCol: false = the grid has no running-number column.
        var snoCol = o.snoCol === false ? false : (o.snoCol || 0);
        if (snoCol !== false) {
            // Number every filtered row, not just this page's: exports read the cells,
            // and rows past page 1 printed with a blank S. No. A server-side grid only
            // holds the current page, so it numbers from that page's start.
            var serverSide = !!dt.settings()[0].oFeatures.bServerSide;
            dt.on('draw.dt', function () {
                var start = serverSide ? dt.page.info().start : 0;
                dt.column(snoCol, { search: 'applied', order: 'applied', page: serverSide ? 'current' : 'all' }).nodes()
                    .each(function (cell, i) { cell.textContent = start + i + 1; });
            });
            dt.draw(false);
        }

        /* Download (Excel) / Print — the rows and columns on screen. With
           rowCheck (a row checkbox selector), only the ticked rows when any are. */
        var anyTicked = false;
        var exportOptions = {
            columns: function (idx) { return exclude.indexOf(idx) === -1 && dt.column(idx).visible(); },
            rows: o.rowCheck
                ? function (idx, data, node) { return !anyTicked || $(node).find(o.rowCheck).prop('checked'); }
                : null,
            modifier: { search: 'applied', order: 'applied' },
            format: { body: function (data, row, column, node) {
                // An editable cell exports what is typed in it; radios only the one picked (its data-label).
                var $field = $(node).find('input, select, textarea');
                var text = $field.length ? $field.map(function () {
                    if (this.type === 'radio') { return this.checked ? ($(this).data('label') || $(this).val()) : null; }
                    return $(this).val();
                }).get().join(' ') : plainText(node);
                text = String(text).replace(/\s+/g, ' ').trim();
                // A cell left empty (e.g. no radio picked) exports its data-export-empty text instead.
                return text === '' && $(node).attr('data-export-empty') ? $(node).attr('data-export-empty') : text;
            } }
        };
        // A cell's text for export / print: a screen-only bit (.coe-no-export, e.g. "Result locked")
        // is left out, and a sub-line (a block under the value) is set off with " · " instead of
        // running into it ("PRANAY MITTALResult locked").
        function plainText(node) {
            var $c = $(node).clone();
            $c.find('.coe-no-export').remove();
            $c.find('div, p, li, br').before('\u0001');
            return $c.text().split('\u0001')
                .map(function (s) { return s.replace(/\s+/g, ' ').trim(); })
                .filter(Boolean).join(' · ');
        }
        var cellText = exportOptions.format.body;
        // CSV opens in Excel, which runs a cell starting = + - @ as a formula. Quote
        // it the way the server's ExportCellValue does (numbers and "-" excepted).
        var csvOptions = $.extend({}, exportOptions, { format: { body: function (data, row, column, node) {
            var text = cellText(data, row, column, node);
            return /^[=+\-@]/.test(text) && isNaN(Number(text)) && !/^[-–—]+$/.test(text) ? "'" + text : text;
        } } });
        // Buttons' print writes cells as HTML, but cellText is decoded text: escape it,
        // or a stored "<img onerror=…>" runs in the print window.
        var printOptions = $.extend({}, exportOptions, { format: { body: function (data, row, column, node) {
            return $('<div>').text(cellText(data, row, column, node)).html();
        } } });
        var filename = String(o.title || 'export').toLowerCase().replace(/[^a-z0-9]+/g, '-');
        // Read when exporting: a page that reloads its rows in place may change o.title.
        // No title: left undefined as before (Buttons then takes the page's).
        var titleNow = o.title ? function () { return o.title; } : o.title;
        var $brand = $('#coePrintBrand');

        new $.fn.dataTable.Buttons(dt, {
            buttons: [
                { extend: 'excelHtml5', title: titleNow, filename: filename, exportOptions: exportOptions },
                {
                    extend: 'print', title: titleNow, exportOptions: printOptions,
                    autoPrint: !$brand.length,   // branded print prints itself once the logos load
                    // Fit every column on the page: landscape, wrapping cells, and
                    // smaller type as columns grow (wide grids were cut off at the edge).
                    customize: function (win) {
                        if ($brand.length) { brandPrint(win); return; }
                        var $body = $(win.document.body);
                        var cols = $body.find('table thead th').length;
                        var size = cols > 16 ? 7 : cols > 10 ? 8 : 10;
                        $(win.document.head).append('<style>' +
                            '@page { size: ' + (cols > 16 ? 'A3' : 'A4') + ' landscape; margin: 8mm; }' +
                            'body { margin: 0; }' +
                            'table { width: 100% !important; table-layout: fixed; border-collapse: collapse; font-size: ' + size + 'px; }' +
                            'th, td { white-space: normal !important; word-break: break-word; padding: 3px 4px !important; vertical-align: top; }' +
                            'h1 { font-size: 16px; margin: 0 0 8px; }' +
                            '</style>');
                    }
                },
                {
                    extend: 'pdfHtml5', title: titleNow, filename: filename, exportOptions: exportOptions,
                    orientation: 'landscape', pageSize: 'A4',
                    // Wide marks sheets: smaller type and a bigger page as columns grow.
                    customize: function (doc) {
                        var table = (doc.content || []).filter(function (c) { return c.table; })[0];
                        var cols = table ? table.table.body[0].length : 0;
                        var size = cols > 16 ? 6 : cols > 10 ? 7 : 9;
                        doc.pageSize = cols > 16 ? 'A3' : 'A4';
                        doc.defaultStyle.fontSize = size;
                        doc.styles.tableHeader.fontSize = size;
                        if (table) { table.table.widths = Array(cols).fill('*'); }
                    }
                },
                { extend: 'csvHtml5', title: titleNow, filename: filename, exportOptions: csvOptions }
            ]
        });

        /* Branded print: the same LBSNAA header, styles and footer as the masters'
           server Print (admin.master.partials.export_print), around the rows on screen. */
        function printStamp() {
            var d = new Date();
            var p = function (n) { return (n < 10 ? '0' : '') + n; };
            return p(d.getDate()) + '-' + p(d.getMonth() + 1) + '-' + d.getFullYear() + ' ' +
                p(d.getHours() % 12 || 12) + ':' + p(d.getMinutes()) + ' ' + (d.getHours() < 12 ? 'AM' : 'PM');
        }
        function filterLine() {
            var parts = Object.keys(filters).concat(Object.keys(rowFilters), Object.keys(serverFilters)).map(function (sel) {
                var $s = $(sel);
                return $s.val() ? ($s.attr('aria-label') || 'Filter') + ': ' + $s.find('option:selected').text().trim() : null;
            });
            if (dt.search()) { parts.unshift('Search: ' + dt.search()); }
            return parts.filter(Boolean).join('  |  ');
        }
        function brandPrint(win) {
            var doc = win.document;
            var $tpl = $('<div>').html($brand.html());
            var $table = $(doc.body).find('table').first();
            var rows = $table.find('tbody tr').length;
            var line = filterLine();

            $tpl.find('.mst-print-title').text(o.title || '');
            $tpl.find('.mst-print-meta').text('Generated: ' + printStamp())
                .after($('<div class="mst-print-total">').text('Total Records: ' + rows))
                .after(line ? $('<div class="mst-print-filters">').text(line) : null);
            if (!rows) {
                $table.find('tbody').html('<tr><td class="mst-print-empty" colspan="' +
                    $table.find('thead th').length + '">No records to print</td></tr>');
            }

            // Drop the app stylesheets Buttons copied in; they fight the print styles.
            $(doc.head).find('style, link').remove();
            $(doc.head).append($tpl.find('style').remove().prop('outerHTML'));
            $(doc.body).removeClass('dt-print-view').children().not($table).remove();
            $table.attr('class', 'mst-print-table')
                .before($tpl.children().not('.mst-print-foot').map(function () { return this.outerHTML; }).get().join(''))
                .after($tpl.find('.mst-print-foot').prop('outerHTML'));

            var imgs = $(doc.body).find('img').toArray();
            var left = imgs.length;
            var done = function () { if (--left <= 0) { win.focus(); win.print(); } };
            if (!left) { left = 1; done(); }
            imgs.forEach(function (img) {
                if (img.complete) { done(); } else { img.onload = img.onerror = done; }
            });
        }
        function exportWith(button) {
            anyTicked = !!o.rowCheck
                && dt.rows({ search: 'applied' }).nodes().to$().find(o.rowCheck + ':checked').length > 0;
            dt.button(button).trigger();
        }
        /* serverExport: { url: '…/export/__FORMAT__?…', cols: [export key(s) per column index, null = none], always: [keys] }
           — CSV / Excel / PDF come from the server in the Sargam master format
           (ExportsMasterGrid::renderMasterExport: LBSNAA header, filters, total, page
           numbers, audit log). The page posts the rows it shows, in order (each <tr
           data-key>; only the ticked ones when any are), the visible columns and its
           filter line; the server builds every value itself from its own rows. */
        /* serverExport.query (a server-side grid, which holds one page only): posts the
           query instead of row keys (params, serverFilters, search, order), and the
           server exports every row it leaves. serverExport.print: Print is the server's
           too (a new tab that prints itself). */
        function serverExport(format) {
            var se = o.serverExport;
            var keys = [];
            if (!se.query) {
                var $rows = dt.rows({ search: 'applied', order: 'applied' }).nodes().to$();
                if (o.rowCheck && $rows.find(o.rowCheck + ':checked').length) {
                    $rows = $rows.filter(function () { return $(this).find(o.rowCheck).prop('checked'); });
                }
                keys = $rows.map(function () { return $(this).attr('data-key'); }).get().filter(Boolean);
            }
            var cols = (se.always || []).slice();   // e.g. ['sno'] on a grid without an S. No. column
            dt.columns().every(function () {
                var key = se.cols[this.index()];
                if (key && this.visible()) { cols = cols.concat(key); }
            });
            var url = se.url.replace('__FORMAT__', format);
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'cols=' + encodeURIComponent(cols.join(','));
            var $form = $('<form method="POST" class="d-none">').attr('action', url)
                .attr('target', format === 'print' ? '_blank' : '_self')
                .append($('<input type="hidden" name="_token">').val($('meta[name="csrf-token"]').attr('content')))
                .append($('<input type="hidden" name="filters">').val(filterLine()));
            if (se.query) {
                var params = $.extend({}, se.params || {});
                Object.keys(serverFilters).forEach(function (sel) { params[serverFilters[sel]] = $(sel).val() || ''; });
                params['search[value]'] = dt.search();
                var ord = dt.order()[0];
                if (ord) { params['order[0][column]'] = ord[0]; params['order[0][dir]'] = ord[1]; }
                Object.keys(params).forEach(function (k) {
                    $form.append($('<input type="hidden">').attr('name', k).val(params[k]));
                });
            } else {
                // No rows on screen: an empty export, not the whole list.
                $form.append($('<input type="hidden" name="keys">').val(keys.length ? keys.join(',') : '-'));
            }
            $form.appendTo(document.body).trigger('submit').remove();
        }
        var exportBy = o.serverExport ? serverExport : null;
        $(o.download).on('click', function () { exportBy ? exportBy('excel') : exportWith(0); });
        $(o.print).on('click', function () { exportBy && o.serverExport.print ? exportBy('print') : exportWith(1); });
        $(o.pdf).on('click', function () { exportBy ? exportBy('pdf') : exportWith(2); });
        $(o.csv).on('click', function () { exportBy ? exportBy('csv') : exportWith(3); });

        /* Filters. Initialised here rather than through the global data-searchable
           hook: that one runs before admin_assets/js/custom.js, whose unscoped
           $(".select2").select2() then wraps Select2's own container span (it
           carries class "select2") in a second, empty widget that covers the
           placeholder. A page's ready handler runs after custom.js's, so this is
           safe. Select2 fires a jQuery change — hence $().on. */
        var filters = o.filters || {};
        Object.keys(filters).forEach(function (sel) {
            var $sel = $(sel);
            if (!$sel.length) { return; }
            filterSelect($sel);
            $sel.on('change', function () {
                dt.column(filters[sel]).search(exact(this.value), true, false).draw();
            });
        });

        /* Row filters — match a <tr data-*> value, for a filter with no column
           on screen (e.g. Service). Scoped to this table only. */
        var rowFilters = o.rowFilters || {};
        var tableId = $table.attr('id');
        Object.keys(rowFilters).forEach(function (sel) {
            var $sel = $(sel);
            if (!$sel.length) { return; }
            filterSelect($sel);
            $sel.on('change', function () { dt.draw(); });
        });
        if (Object.keys(rowFilters).length) {
            // One search function per table id, reading the row from the table being drawn: a page
            // that rebuilds its grid in place (same id, new table) re-inits without stacking
            // functions that point at the old table.
            var fresh = !ROW_FILTERS[tableId];
            ROW_FILTERS[tableId] = rowFilters;
            if (fresh) {
                $.fn.dataTable.ext.search.push(function (settings, data, index) {
                    if (settings.nTable.id !== tableId) { return true; }
                    var current = ROW_FILTERS[tableId] || {};
                    var row = settings.aoData[index];
                    var node = row && row.nTr;
                    return Object.keys(current).every(function (sel) {
                        var want = $(sel).val();
                        return !want || (node && node.getAttribute('data-' + current[sel]) === want);
                    });
                });
            }
        }

        /* Server filters: a change asks the server for the first page again. */
        Object.keys(serverFilters).forEach(function (sel) {
            var $sel = $(sel);
            if (!$sel.length) { return; }
            filterSelect($sel);
            $sel.on('change', function () { dt.ajax.reload(); });
        });

        var selects = Object.keys(filters).concat(Object.keys(rowFilters), Object.keys(serverFilters));
        $(o.reset).on('click', function () {
            $(selects.join(',')).val('').trigger('change.select2');
            dt.search('').columns().search('').draw();
            $(o.searchSlot).find('input').val('');
        });

        /* Search toggle — the icon reveals DataTables' own filter in the slot. */
        $(o.searchToggle).on('click', function () {
            var $slot = $(o.searchSlot);
            var open = $slot.hasClass('d-none');
            $slot.toggleClass('d-none', !open);
            $(this).attr('aria-expanded', open ? 'true' : 'false');
            if (open) { $slot.find('input').trigger('focus'); }
        });

        /* Column visibility — stored by LABEL, not index, so a column added later
           can't inherit someone else's hidden flag. */
        var $grid = $(o.colvisGrid);
        var hidden = readHidden(o.colvisKey);

        dt.columns().every(function () {
            var title = headerText(this);
            if (title) { this.visible(hidden.indexOf(title) === -1, false); }
        });
        dt.columns.adjust();

        dt.columns().every(function () {
            var index = this.index();
            var title = headerText(this);
            if (!title || !$grid.length) { return; }

            var inputId = $grid.attr('id') + '_' + index;
            var $checkbox = $('<input type="checkbox" class="form-check-input m-0">')
                .attr('id', inputId)
                .prop('checked', hidden.indexOf(title) === -1)
                .on('change', function () {
                    var cols = readHidden(o.colvisKey);
                    var pos = cols.indexOf(title);
                    if (this.checked) { if (pos !== -1) { cols.splice(pos, 1); } }
                    else if (pos === -1) { cols.push(title); }
                    writeHidden(o.colvisKey, cols);
                    dt.column(index).visible(this.checked, false);
                    dt.columns.adjust();
                });

            $('<div class="col-12 col-sm-6 col-md-4"></div>').append(
                $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-0 w-100"></label>')
                    .attr('for', inputId)
                    .append($checkbox)
                    .append($('<span></span>').text(title))
            ).appendTo($grid);
        });

        GRIDS[o.table] = { dt: dt, selects: selects.concat(o.keep || []) };
        var kept = takeKept(o.table);
        // After the page's own ready handler: its filters (o.keep) are bound by then.
        if (kept) { setTimeout(function () { putBack(o, dt, kept); }, 0); }

        return dt;
    }

    /**
     * Upload modal (admin/coe/partials/upload_modal) — .docx dropzone.
     *
     *   CoeGrid.upload({ table: '#t', trigger: '.coe-act--upload',
     *                   meta: function ($row) { return 'FC101 — …'; },
     *                   onSubmit: function ($row, file) { … } });
     *
     * onSubmit may return a promise (e.g. $.ajax): the modal then stays open
     * until it resolves, and stays open on a rejection so the user can retry.
     */
    function upload(o) {
        var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('qpUploadModal'));
        var $submit = $('#qpUploadSubmit');
        var chosenFile = null;
        var $row = null;

        var dz = dropzone({
            root: '#qpUpload',
            accept: /\.docx$/i,
            acceptText: 'Only .docx files are allowed.',
            onChange: function (file) {
                chosenFile = file;
                $submit.prop('disabled', !file);
            }
        });

        $(o.table).on('click', o.trigger, function () {
            $row = $(this).closest('tr');
            $('#qpUploadMeta').text(o.meta ? o.meta($row) : '');
            modal.show();
        });

        $('#qpUploadModal').on('hidden.bs.modal', function () { dz.reset(); $row = null; });

        $('#qpUploadForm').on('submit', function (e) {
            e.preventDefault();
            if (!chosenFile || !$row || $submit.data('busy')) { return; }
            settle(o.onSubmit($row, chosenFile), $submit, function () { modal.hide(); });
        });
    }

    /**
     * Hide now for a plain callback; for a promise, keep the button busy and
     * call done() only once it resolves. A rejection leaves the modal as it was.
     */
    function settle(result, $button, done, failed) {
        if (!result || typeof result.then !== 'function') { done(); return; }
        $button.data('busy', true).prop('disabled', true);
        result.then(function () {
            $button.data('busy', false).prop('disabled', false);
            done();
        }, function (err) {
            $button.data('busy', false).prop('disabled', false);
            if (failed) { failed(err); }
        });
    }

    /**
     * Dropzone (admin/coe/partials/dropzone) — drag & drop or pick one file.
     *
     *   var dz = CoeGrid.dropzone({ root: '#id', accept: /\.(xlsx|xls|csv)$/i,
     *                               acceptText: 'Only …', maxBytes: 5 * 1024 * 1024,
     *                               onChange: function (fileOrNull) { … } });
     *   dz.reset();
     */
    function dropzone(o) {
        var $root = $(o.root);
        var $input = $root.find('.coe-dropzone__input');

        function error(msg) {
            $root.find('.coe-dropzone__error').text(msg || '').toggleClass('d-none', !msg);
            $root.toggleClass('is-invalid', !!msg);
        }

        function choose(file) {
            $root.find('.coe-dropzone__file').addClass('d-none');
            error('');

            if (file && o.accept && !o.accept.test(file.name)) {
                error(o.acceptText || 'This file type is not allowed.');
                file = null;
            } else if (file && o.maxBytes && file.size > o.maxBytes) {
                error('File is larger than ' + Math.round(o.maxBytes / 1048576) + ' MB.');
                file = null;
            }

            if (file) {
                $root.find('.coe-dropzone__name').text(file.name);
                $root.find('.coe-dropzone__file').removeClass('d-none');
            } else {
                $input.val('');
            }
            if (o.onChange) { o.onChange(file || null); }
        }

        $input.on('change', function () { choose(this.files && this.files[0]); });
        $root.find('.coe-dropzone__clear').on('click', function () { choose(null); });

        $root
            .on('dragenter dragover', function (e) { e.preventDefault(); $root.addClass('is-dragover'); })
            .on('dragleave dragend drop', function (e) { e.preventDefault(); $root.removeClass('is-dragover'); })
            .on('drop', function (e) {
                var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
                choose(files && files[0]);
            });

        return { reset: function () { choose(null); } };
    }

    /**
     * Freeze modal (admin/coe/partials/freeze_modal) — OTP boxes + resend timer.
     *
     *   CoeGrid.freeze({ table: '#t', trigger: '.coe-act--freeze', resendSeconds: 60,
     *                   onOpen: function ($row) { … },      // optional: send the OTP
     *                   onResend: function ($row) { … },    // optional: send it again
     *                   onConfirm: function ($row, otp) { … } });
     *
     * Any callback may return a promise. onConfirm's keeps the modal open until it
     * resolves; a rejection with a message string (or {message}) shows it under
     * the boxes, as does a rejected onOpen / onResend.
     */
    function freeze(o) {
        var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('qpFreezeModal'));
        var $boxes = $('#qpFreezeForm .coe-otp__box');
        var length = $boxes.length;
        var resendSeconds = o.resendSeconds || 60;
        var timer = null;
        var $row = null;

        function error(msg) {
            $('#qpOtpError').text(msg || '').toggleClass('d-none', !msg);
            $boxes.toggleClass('is-invalid', !!msg);
        }

        function value() { return $boxes.map(function () { return this.value; }).get().join(''); }

        function stopTimer() {
            if (timer) { clearInterval(timer); timer = null; }
            $('#qpOtpWait').addClass('d-none');
            $('#qpOtpResend').removeClass('d-none');
        }

        function startTimer() {
            var left = resendSeconds;
            var $t = $('#qpOtpTimer');
            var paint = function () {
                $t.text(String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0'));
            };

            stopTimer();
            $('#qpOtpResend').addClass('d-none');
            $('#qpOtpWait').removeClass('d-none');
            paint();

            timer = setInterval(function () {
                left -= 1;
                if (left <= 0) { stopTimer(); return; }
                paint();
            }, 1000);
        }

        function message(err) {
            if (typeof err === 'string') { return err; }
            return (err && err.message) || 'Something went wrong. Please try again.';
        }

        function send(fn) {
            var result = fn ? fn($row) : null;
            if (result && typeof result.then === 'function') {
                result.then(null, function (err) { stopTimer(); error(message(err)); });
            }
        }

        $(o.table).on('click', o.trigger, function () {
            $row = $(this).closest('tr');
            modal.show();
            send(o.onOpen);
        });

        $('#qpFreezeModal')
            .on('shown.bs.modal', function () { $boxes.first().trigger('focus'); })
            .on('hidden.bs.modal', function () { $boxes.val(''); error(''); stopTimer(); $row = null; });

        // One digit per box: advance on input, step back on Backspace, arrows move.
        $boxes.on('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(-1);
            error('');
            if (this.value) { $boxes.eq($boxes.index(this) + 1).trigger('focus'); }
        });

        $boxes.on('keydown', function (e) {
            var i = $boxes.index(this);
            if (e.key === 'Backspace' && !this.value && i > 0) {
                $boxes.eq(i - 1).val('').trigger('focus');
                e.preventDefault();
            } else if (e.key === 'ArrowLeft' && i > 0) {
                $boxes.eq(i - 1).trigger('focus');
            } else if (e.key === 'ArrowRight' && i < length - 1) {
                $boxes.eq(i + 1).trigger('focus');
            }
        });

        // Pasting the whole code into any box fills them all.
        $boxes.on('paste', function (e) {
            var text = ((e.originalEvent.clipboardData || window.clipboardData).getData('text') || '').replace(/\D/g, '');
            if (!text) { return; }
            e.preventDefault();
            $boxes.each(function (i) { this.value = text.charAt(i) || ''; });
            $boxes.eq(Math.min(text.length, length) - 1).trigger('focus');
            error('');
        });

        $('#qpOtpResend').on('click', function () {
            $boxes.val('');
            error('');
            $boxes.first().trigger('focus');
            startTimer();
            send(o.onResend);
        });

        $('#qpFreezeForm').on('submit', function (e) {
            e.preventDefault();
            var $submit = $(this).find('[type="submit"]');
            if ($submit.data('busy')) { return; }
            if (value().length !== length) {
                error('Enter the ' + length + '-digit OTP sent to your phone.');
                $boxes.filter(function () { return !this.value; }).first().trigger('focus');
                return;
            }
            if (!$row) { return; }
            settle(o.onConfirm($row, value()), $submit, function () { modal.hide(); }, function (err) {
                error(message(err));
                $boxes.val('').first().trigger('focus');
            });
        });
    }

    /**
     * Confirm Delete (admin/coe/partials/confirm_delete_modal).
     *
     *   CoeGrid.confirmDelete({ table: '#t', trigger: '.coe-act--del',
     *                          modal: '#qpDeleteModal', confirm: '#qpDeleteConfirm',
     *                          bulkTrigger: '#btn',   // optional: opens it with no row
     *                          onConfirm: function ($rowOrNull) { … } });
     *
     * Exported as CoeGrid.confirm too, for any one-step row confirm with its own
     * modal (e.g. admin/coe/partials/confirm_approval_modal — Send for Approval).
     *
     * onConfirm may return a promise: the confirm button stays busy until it
     * settles, then the modal closes either way (the page reports the outcome).
     */
    function confirmDelete(o) {
        var modalEl = document.querySelector(o.modal || '#qpDeleteModal');
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        var $row = null;

        $(o.table).on('click', o.trigger || '.coe-act--del', function () {
            $row = $(this).closest('tr');
            bulk = false;
            modal.show();
        });
        var bulk = false;
        if (o.bulkTrigger) {
            $(o.bulkTrigger).on('click', function () { $row = null; bulk = true; modal.show(); });
        }
        $(modalEl).on('hidden.bs.modal', function () { $row = null; bulk = false; });
        $(o.confirm || '#qpDeleteConfirm').on('click', function () {
            var $button = $(this);
            if ((!$row && !bulk) || $button.data('busy')) { return; }
            var close = function () { modal.hide(); };
            settle(o.onConfirm($row), $button, close, close);
        });
    }

    /**
     * Activate / Deactivate confirm (admin/coe/partials/confirm_status_modal).
     * The row carries data-coe-active="1|0"; the dialog shows the variant for
     * the change the click would make.
     *
     *   CoeGrid.confirmStatus({ table: '#t', trigger: '.coe-act--toggle',
     *                           onConfirm: function ($row, makeActive) { … } });
     */
    function confirmStatus(o) {
        var el = document.getElementById('coeStatusModal');
        var modal = bootstrap.Modal.getOrCreateInstance(el);
        var $root = $(el).find('.coe-status-confirm');
        var $row = null;
        var makeActive = false;

        var COPY = {
            on: { title: 'Activate this record?', text: 'Are you sure you want to activate this record?',
                  cancel: 'Cancel, Keep it Inactive', ok: 'Yes, Activate' },
            off: { title: 'Deactivate this record?', text: 'Are you sure you want to deactivate this record?',
                   cancel: 'Cancel, Keep it active', ok: 'Yes, Deactivate' }
        };

        $(o.table).on('click', o.trigger || '.coe-act--toggle', function (e) {
            // The switch must not flip until the change is confirmed: cancelling
            // the click (on the input or its label) keeps it where it was.
            e.preventDefault();
            $row = $(this).closest('tr');
            makeActive = $row.attr('data-coe-active') !== '1';
            var c = makeActive ? COPY.on : COPY.off;

            $root.toggleClass('is-activate', makeActive).toggleClass('is-deactivate', !makeActive);
            // The medallion shows the state the record will be IN: on = Activate.
            $root.find('.coe-status-confirm__icon .coe-switch').prop('checked', makeActive);
            $('#coeStatusModalLabel').text(c.title);
            $('#coeStatusModalText').text(c.text);
            $root.find('.coe-status-confirm__cancel').text(c.cancel);
            $root.find('.coe-status-confirm__ok').text(c.ok);
            modal.show();
        });

        $(el).on('hidden.bs.modal', function () { $row = null; });
        $('#coeStatusConfirm').on('click', function () {
            if (!$row) { return; }
            o.onConfirm($row, makeActive);
            modal.hide();
        });
    }

    /**
     * "Name + status" master page (resources/views/admin/coe/simple_master).
     * Everything is addressed through the page's id prefix.
     *
     *   CoeGrid.simpleMaster({ title, entity, prefix, colvisKey, labels, sno, filters, fields });
     *   (the keys are documented at the top of simple_master/index.blade.php)
     *
     * cfg.endpoints = { store, destroy, toggle } (destroy/toggle contain the
     * literal placeholder "__ID__") switches the page from the design-preview,
     * browser-only mock to real AJAX against the Laravel backend: create/update
     * POST cfg.endpoints.store and redraw the row from the JSON response,
     * delete/toggle call their own endpoint, 422 validation errors are mapped
     * back onto the field that caused them. With no cfg.endpoints, behaviour is
     * unchanged (every other COE master is still sample data, in-browser only).
     */
    function simpleMaster(cfg) {
        var P = '#' + cfg.prefix;
        var fields = cfg.fields;
        var L = cfg.labels;
        var noun = cfg.entity.toLowerCase();
        var off = cfg.sno.show ? 1 : 0;                   // columns before the first field
        var COL = { status: off + fields.length, action: off + fields.length + 1 };
        var byKey = {};
        var byName = {};
        fields.forEach(function (f, i) { f.col = off + i; byKey[f.key] = f; byName[f.name] = f; });
        var formFields = (cfg.formOrder || []).map(function (k) { return byKey[k]; });
        var $table = $(P + 'Table');
        var endpoints = cfg.endpoints || null;

        function ajax(opts) {
            return $.ajax($.extend({
                headers: { 'X-CSRF-TOKEN': cfg.csrfToken || '' }
            }, opts));
        }

        /* Status badge + actions — the ONE place each state is drawn. */
        function paintState($row) {
            var active = $row.attr('data-coe-active') === '1';
            $row.find('.coe-cell-status')
                .attr('data-order', active ? 1 : 0)
                .attr('data-search', active ? 'Active' : 'Inactive')
                .html($('<span class="coe-state"></span>')
                    .addClass(active ? 'coe-state--active' : 'coe-state--inactive')
                    .text(active ? 'Active' : 'Inactive'));

            // The toggle caption names the ACTION, not the state (docs §3b).
            $row.find('.coe-cell-actions').html(
                '<div class="coe-act-group" role="group" aria-label="Row actions">' +
                '<button type="button" class="coe-act coe-act--edit">' +
                    '<span class="coe-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>' +
                    '<span class="coe-act__label">Edit</span></button>' +
                // A real switch, checked = Active, in the app's own skin
                // (plain-status-toggle: custom.css styles it, no global script binds it).
                // No .form-check wrapper — it pulls the input off-centre (docs §3b).
                '<label class="coe-act coe-act--toggle ' + (active ? 'is-on' : 'is-off') + '">' +
                    '<span class="coe-act__icon"><input type="checkbox" role="switch" ' +
                        'class="form-check-input plain-status-toggle coe-switch"' + (active ? ' checked' : '') +
                        ' aria-label="' + (active ? 'Deactivate' : 'Activate') + '"></span>' +
                    '<span class="coe-act__label">' + (active ? 'Deactivate' : 'Activate') + '</span></label>' +
                '<button type="button" class="coe-act coe-act--del">' +
                    '<span class="coe-act__icon"><i class="bi bi-trash3" aria-hidden="true"></i></span>' +
                    '<span class="coe-act__label">Delete</span></button>' +
                '</div>'
            );
        }

        $table.find('tbody tr').each(function () { paintState($(this)); });

        // Toolbar filters: "status" or any field key → that column.
        var filters = {};
        (cfg.filters || []).forEach(function (flt) {
            filters[P + 'Filter_' + flt.key] = flt.key === 'status' ? COL.status : byKey[flt.key].col;
        });

        var dt = init({
            table: P + 'Table',
            title: cfg.title,
            snoCol: cfg.sno.show ? 0 : false,
            order: [],                                    // keep the server's order
            noSort: cfg.sno.show ? [0, COL.action] : [COL.action],
            exclude: [COL.action],
            filters: filters,
            reset: P + 'ResetFilters',
            download: P + 'DownloadBtn',
            print: P + 'PrintBtn',
            searchToggle: P + 'SearchToggle',
            searchSlot: P + 'DtSearch',
            colvisGrid: P + 'ColumnToggleGrid',
            colvisKey: cfg.colvisKey,
            empty: { title: 'No ' + cfg.entity + ' Records', zeroTitle: 'No ' + cfg.entity + ' Records Found',
                     text: 'Create the first ' + noun + ' to get started.' }
        });

        function redraw($row) { dt.row($row).invalidate('dom').draw(false); }

        confirmStatus({
            table: P + 'Table',
            onConfirm: function ($row, makeActive) {
                if (!endpoints) {
                    $row.attr('data-coe-active', makeActive ? '1' : '0');
                    paintState($row);
                    redraw($row);
                    Swal.fire({ icon: 'success', title: 'Success',
                        text: cfg.entity + ' ' + (makeActive ? 'activated.' : 'deactivated.') });
                    return;
                }

                ajax({
                    url: endpoints.toggle.replace('__ID__', encodeURIComponent($row.attr('data-coe-id'))),
                    method: 'PATCH',
                    data: { active: makeActive ? 1 : 0 }
                }).done(function () {
                    $row.attr('data-coe-active', makeActive ? '1' : '0');
                    paintState($row);
                    redraw($row);
                    Swal.fire({ icon: 'success', title: 'Success',
                        text: cfg.entity + ' ' + (makeActive ? 'activated.' : 'deactivated.') });
                }).fail(function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Error',
                        text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong.' });
                });
            }
        });

        confirmDelete({
            table: P + 'Table',
            modal: P + 'DeleteModal',
            confirm: P + 'DeleteConfirm',
            onConfirm: function ($row) {
                if (!endpoints) {
                    dt.row($row).remove().draw(false);
                    Swal.fire({ icon: 'success', title: 'Success', text: cfg.entity + ' deleted.' });
                    return;
                }

                ajax({
                    url: endpoints.destroy.replace('__ID__', encodeURIComponent($row.attr('data-coe-id'))),
                    method: 'DELETE'
                }).done(function (res) {
                    dt.row($row).remove().draw(false);
                    Swal.fire({ icon: 'success', title: 'Success', text: (res && res.message) || cfg.entity + ' deleted.' });
                }).fail(function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Error',
                        text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong.' });
                });
            }
        });

        /* Create / Edit */
        var formModal = bootstrap.Modal.getOrCreateInstance(document.querySelector(P + 'FormModal'));
        var $modalBody = $(P + 'FormModal .modal-body');
        var $status = $(P + 'Status');
        var $editing = null;

        function input(f) { return $(P + 'Field_' + f.key); }
        function cell($row, f) { return $row.find('.coe-cell-' + f.key); }
        function cellText($row, f) { return cell($row, f).text().trim(); }

        $status.select2({ width: '100%', dropdownParent: $modalBody });

        /* Select fields. A dependent list (dependsOn) is rebuilt from optionsBy
           whenever its parent changes, and emptied while no parent is chosen. */
        function optionsFor(f) {
            if (!f.dependsOn) { return f.options || []; }
            return (f.optionsBy || {})[input(byKey[f.dependsOn]).val()] || [];
        }

        function fillSelect(f, value) {
            var $sel = input(f).empty().append(new Option(f.placeholder || '', '', false, false));
            optionsFor(f).forEach(function (opt) { $sel.append(new Option(opt, opt)); });
            $sel.val(value && optionsFor(f).indexOf(value) !== -1 ? value : '').trigger('change.select2');
        }

        fields.forEach(function (f) {
            if (f.type !== 'select') { return; }
            input(f).select2({ width: '100%', dropdownParent: $modalBody, placeholder: f.placeholder || '' });
            fillSelect(f, '');
        });
        fields.forEach(function (f) {
            if (!f.dependsOn) { return; }
            input(byKey[f.dependsOn]).on('change', function () { fillSelect(f, ''); });
        });

        function fieldError(f, msg) {
            var $in = input(f), $wrap = $in.parent();
            $wrap.find('.coe-field-error').remove();
            $in.toggleClass('is-invalid', !!msg);
            $wrap.find('.select2-selection').toggleClass('is-invalid', !!msg);
            if (msg) { $('<div class="coe-field-error"></div>').text(msg).appendTo($wrap); }
            return !msg;
        }

        function clearErrors() { fields.forEach(function (f) { fieldError(f, ''); }); }

        // Stored display value: numbers without leading zeros, text with runs of spaces collapsed.
        function readValue(f) {
            var raw = $.trim(input(f).val() || '');
            if (f.type === 'number') { return raw === '' ? '' : String(parseInt(raw, 10)); }
            return raw.replace(/\s+/g, ' ');
        }

        function openForm($row) {
            $editing = $row;
            var isEdit = !!$row;
            $(P + 'FormModalLabel').text(isEdit ? L.editTitle : L.createTitle);
            $(P + 'Submit').text(isEdit ? L.editSubmit : L.createSubmit);
            // Dialog order, so a parent is set before the list that depends on it.
            formFields.forEach(function (f) {
                var v = isEdit ? cellText($row, f) : '';
                if (f.type === 'select') { fillSelect(f, v); } else { input(f).val(v); }
            });
            $status.val(isEdit ? $row.attr('data-coe-active') : '1').trigger('change.select2');
            clearErrors();
            formModal.show();
        }

        $(P + 'CreateBtn').on('click', function () { openForm(null); });
        $table.on('click', '.coe-act--edit', function () { openForm($(this).closest('tr')); });
        $(P + 'FormModal').on('shown.bs.modal', function () {
            if (formFields[0].type !== 'select') { input(formFields[0]).trigger('focus'); }
        });
        fields.forEach(function (f) {
            input(f).on('input change', function () { if ($.trim(this.value || '') !== '') { fieldError(f, ''); } });
        });

        // Same rules as the backend: required, length / range, unique (case-insensitive).
        // uniqueWith scopes uniqueness: a floor name only has to be unique within its building.
        // Skipped in endpoint mode: the server is the single source of truth for
        // uniqueness (full table, not just the current page), and returns its own
        // 422 if this value collides — checking the DOM here would also miss it.
        function validate(f, value, values) {
            var label = f.label.toLowerCase();
            if (value === '') {
                if (!f.required) { return ''; }
                if (f.requiredMsg) { return f.requiredMsg; }
                return (f.type === 'select' ? 'Select the ' : f.type === 'number' ? 'Enter the number of ' : 'Enter the ') + label + '.';
            }
            if (f.type === 'number') {
                var raw = $.trim(input(f).val());
                if (!/^\d+$/.test(raw)) { return 'Enter a whole number.'; }
                var n = parseInt(raw, 10);
                if (f.min != null && n < f.min) { return 'Must be at least ' + f.min + '.'; }
                if (f.max != null && n > f.max) { return 'Must be at most ' + f.max + '.'; }
                return '';
            }
            if (f.type !== 'select' && f.max && value.length > f.max) { return 'Use at most ' + f.max + ' characters.'; }
            if (f.unique && !endpoints) {
                var scope = f.uniqueWith || [];
                var taken = dt.rows().nodes().to$().filter(function () {
                    var $r = $(this);
                    return (!$editing || this !== $editing[0]) &&
                        cellText($r, f).toLowerCase() === value.toLowerCase() &&
                        scope.every(function (k) { return cellText($r, byKey[k]) === values[k]; });
                }).length;
                if (taken) {
                    return 'This ' + label + ' already exists' +
                        (scope.length ? ' in this ' + scope.map(function (k) { return byKey[k].label.toLowerCase().replace(/ name$/, ''); }).join(' / ') : '') + '.';
                }
            }
            return '';
        }

        /* Paint one row's cells from a {values, active} payload shaped like the
           server's row (values keyed by field key, as returned by store()). */
        function paintRow($row, data) {
            fields.forEach(function (f) {
                var v = data.values[f.key] != null ? data.values[f.key] : '';
                var $c = cell($row, f).text(v);
                if (f.type === 'number') { $c.attr('data-order', v || 0); }
            });
            $row.attr('data-coe-active', data.active ? '1' : '0');
            paintState($row);
            redraw($row);
        }

        /* Added as a <tr> node, not a data array: the server rows carry data-order
           (number + status cells), so DataTables reads those columns as
           {display, @data-order} objects, and a plain array row fails with
           "Requested unknown parameter '[object Object]'". */
        function newRowNode(id) {
            var $row = $('<tr></tr>').attr({ 'data-coe-id': id, 'data-coe-active': '1' });
            for (var i = 0; i <= COL.action; i++) { $row.append('<td></td>'); }
            var $cells = $row.children('td');
            fields.forEach(function (f) {
                var $c = $cells.eq(f.col).addClass('coe-cell-' + f.key + (f.align === 'center' ? ' coe-col-center' : ''));
                if (f.type === 'number') { $c.attr('data-order', 0); }
            });
            $cells.eq(COL.status).addClass('coe-col-center coe-cell-status')
                .attr({ 'data-order': 1, 'data-search': 'Active' });
            $cells.eq(COL.action).addClass('coe-cell-actions');
            dt.row.add($row[0]).draw(false);
            return $row;
        }

        function submitViaAjax(values) {
            var wasEdit = !!$editing;
            var payload = { active_inactive: $status.val() === '1' ? 1 : 0 };
            fields.forEach(function (f) { payload[f.name] = values[f.key]; });
            if (wasEdit) { payload.pk = $editing.attr('data-coe-id'); }

            $(P + 'Submit').prop('disabled', true);
            ajax({ url: endpoints.store, method: 'POST', data: payload })
                .done(function (res) {
                    var $row = wasEdit ? $editing : newRowNode(res.row.pk);
                    $row.attr('data-coe-id', res.row.pk);
                    paintRow($row, res.row);
                    formModal.hide();
                    Swal.fire({ icon: 'success', title: 'Success', text: res.message || (cfg.entity + (wasEdit ? ' updated.' : ' created.')) });
                })
                .fail(function (xhr) {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                        var errors = xhr.responseJSON.errors;
                        var firstBad = null;
                        Object.keys(errors).forEach(function (name) {
                            var f = byName[name];
                            if (!f) { return; }
                            fieldError(f, errors[name][0]);
                            firstBad = firstBad || f;
                        });
                        if (firstBad) {
                            if (firstBad.type === 'select') { input(firstBad).select2('open'); } else { input(firstBad).trigger('focus'); }
                        }
                        return;
                    }
                    Swal.fire({ icon: 'error', title: 'Error',
                        text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong.' });
                })
                .always(function () { $(P + 'Submit').prop('disabled', false); });
        }

        $(P + 'Form').on('submit', function (e) {
            e.preventDefault();
            var values = {}, firstBad = null;
            fields.forEach(function (f) { values[f.key] = readValue(f); });
            formFields.forEach(function (f) {
                if (!fieldError(f, validate(f, values[f.key], values)) && !firstBad) { firstBad = f; }
            });
            if (firstBad) {
                if (firstBad.type === 'select') { input(firstBad).select2('open'); } else { input(firstBad).trigger('focus'); }
                return;
            }

            if (endpoints) { submitViaAjax(values); return; }

            var active = $status.val() === '1';
            var $row = $editing;
            if (!$row) {
                var id = 1 + Math.max(0, Math.max.apply(null, dt.rows().nodes().to$().map(function () {
                    return parseInt(this.getAttribute('data-coe-id'), 10) || 0;
                }).get()));
                $row = newRowNode(id);
            }

            fields.forEach(function (f) {
                var $c = cell($row, f).text(values[f.key]);
                if (f.type === 'number') { $c.attr('data-order', values[f.key] || 0); }
            });
            $row.attr('data-coe-active', active ? '1' : '0');
            paintState($row);
            redraw($row);

            var wasEdit = !!$editing;
            formModal.hide();
            Swal.fire({ icon: 'success', title: 'Success',
                text: cfg.entity + (wasEdit ? ' updated.' : ' created.') });
        });

        $(P + 'FormModal').on('hidden.bs.modal', function () { $editing = null; clearErrors(); });

        return dt;
    }

    /**
     * Server-side ("Yajra") variant of simpleMaster() — same markup/CSS and
     * modals (resources/views/admin/coe/examination_type|term/index.blade.php),
     * but rows come from cfg.endpoints.list (a Yajra DataTable::render()
     * route) instead of a server-rendered <tbody>. Every row already carries
     * data-coe-id/data-coe-active via Yajra's setRowAttr (DT_RowAttr), and the
     * status/action cell markup is rendered server-side identically to
     * paintState() below, so a reload always matches the client's own repaint.
     *
     *   CoeGrid.simpleMasterServerSide({ title, entity, prefix, colvisKey,
     *       labels, fields, formOrder, endpoints: {list, store, toggle, destroy},
     *       csrfToken });
     */
    function simpleMasterServerSide(cfg) {
        var P = '#' + cfg.prefix;
        var fields = cfg.fields;
        var L = cfg.labels;
        var noun = cfg.entity.toLowerCase();
        // Grid columns: each form field, followed by any display-only extraColumns
        // placed after it ({key, name, column, after: fieldKey}) - shown and exported,
        // never part of the Add / Edit form.
        var gridCols = [];
        fields.forEach(function (f) {
            gridCols.push(f);
            (cfg.extraColumns || []).forEach(function (x) { if (x.after === f.key) { gridCols.push(x); } });
        });
        var COL = { sno: 0, status: 1 + gridCols.length, action: 2 + gridCols.length };
        var byKey = {};
        var byName = {};
        fields.forEach(function (f, i) { f.col = 1 + i; byKey[f.key] = f; byName[f.name] = f; });
        var formFields = (cfg.formOrder || []).map(function (k) { return byKey[k]; });
        var $table = $(P + 'Table');
        var endpoints = cfg.endpoints;

        function ajax(opts) {
            return $.ajax($.extend({ headers: { 'X-CSRF-TOKEN': cfg.csrfToken || '' } }, opts));
        }

        var columns = [{ data: 'DT_RowIndex', orderable: false, searchable: false, className: 'coe-col-sno' }];
        gridCols.forEach(function (f) {
            // A computed column (a count from another table) is not searchable server-side.
            columns.push({ data: f.name, name: f.name, searchable: !f.computed, orderable: f.orderable !== false,
                className: 'coe-cell-' + f.key + (f.align === 'center' ? ' coe-col-center' : '') });
        });
        columns.push({ data: 'status', orderable: false, searchable: false, className: 'coe-col-center coe-cell-status' });
        columns.push({ data: 'actions', orderable: false, searchable: false, className: 'coe-cell-actions' });

        var dt = init({
            table: P + 'Table',
            title: cfg.title,
            serverSide: true,
            processing: true,
            // Status filter (Active / Inactive) goes to the grid as status_filter.
            ajax: { url: endpoints.list, data: function (d) { d.status_filter = $(P + 'StatusFilter').val() || ''; } },
            columns: columns,
            order: [],
            noSort: [COL.sno, COL.status, COL.action],
            exclude: [COL.action],
            reset: P + 'ResetFilters',
            download: P + 'DownloadBtn',
            print: P + 'PrintBtn',
            searchToggle: P + 'SearchToggle',
            searchSlot: P + 'DtSearch',
            colvisGrid: P + 'ColumnToggleGrid',
            colvisKey: cfg.colvisKey,
            empty: { title: 'No ' + cfg.entity + ' Records', zeroTitle: 'No ' + cfg.entity + ' Records Found',
                     text: 'Create the first ' + noun + ' to get started.' }
        });

        function reload() { dt.ajax.reload(null, false); }

        $(P + 'StatusFilter').on('change', function () { dt.ajax.reload(); });
        $(P + 'ResetFilters').on('click', function () { $(P + 'StatusFilter').val(''); dt.ajax.reload(); });

        /* Export links (CSV / Excel / PDF / Print) follow the grid: search term,
           status filter and visible columns. Column keys match the controller's
           export column defs: sno, each field key, status (Action is never exported). */
        var exportKeys = columns.map(function (c, i) {
            if (i === COL.sno) { return 'sno'; }
            if (i === COL.status) { return 'status'; }
            if (i === COL.action) { return ''; }
            return gridCols[i - 1].key;
        });
        function syncExportLinks() {
            var keys = [], all = exportKeys.filter(Boolean).length;
            dt.columns().every(function () { var k = exportKeys[this.index()]; if (k && this.visible()) { keys.push(k); } });
            $('.coe-export-link').each(function () {
                var parts = this.href.split('?'), params = new URLSearchParams(parts[1] || '');
                ['q', 'status_filter', 'cols'].forEach(function (k) { params.delete(k); });
                if (dt.search()) { params.set('q', dt.search()); }
                if ($(P + 'StatusFilter').val()) { params.set('status_filter', $(P + 'StatusFilter').val()); }
                if (keys.length && keys.length !== all) { params.set('cols', keys.join(',')); }
                var qs = params.toString();
                this.href = parts[0] + (qs ? '?' + qs : '');
            });
        }
        dt.on('draw column-visibility.dt', syncExportLinks);
        syncExportLinks();

        confirmStatus({
            table: P + 'Table',
            onConfirm: function ($row, makeActive) {
                ajax({
                    url: endpoints.toggle.replace('__ID__', encodeURIComponent($row.attr('data-coe-id'))),
                    method: 'PATCH',
                    data: { active: makeActive ? 1 : 0 }
                }).done(function () {
                    reload();
                    Swal.fire({ icon: 'success', title: 'Success',
                        text: cfg.entity + ' ' + (makeActive ? 'activated.' : 'deactivated.') });
                }).fail(function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Error',
                        text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong.' });
                });
            }
        });

        confirmDelete({
            table: P + 'Table',
            modal: P + 'DeleteModal',
            confirm: P + 'DeleteConfirm',
            onConfirm: function ($row) {
                ajax({
                    url: endpoints.destroy.replace('__ID__', encodeURIComponent($row.attr('data-coe-id'))),
                    method: 'DELETE'
                }).done(function (res) {
                    reload();
                    Swal.fire({ icon: 'success', title: 'Success', text: (res && res.message) || cfg.entity + ' deleted.' });
                }).fail(function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Error',
                        text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong.' });
                });
            }
        });

        /* Create / Edit */
        var formModal = bootstrap.Modal.getOrCreateInstance(document.querySelector(P + 'FormModal'));
        var $status = $(P + 'Status');
        var $editing = null;

        function input(f) { return $(P + 'Field_' + f.key); }
        function cell($row, f) { return $row.find('.coe-cell-' + f.key); }
        function cellText($row, f) { return cell($row, f).text().trim(); }

        $status.select2({ width: '100%', dropdownParent: $(P + 'FormModal .modal-body') });
        // Inactive options (data-coe-inactive) are kept aside; openForm puts back only the edited row's own one.
        var inactiveOptions = {};
        fields.forEach(function (f) {
            if (f.type === 'select') {
                inactiveOptions[f.key] = input(f).find('option[data-coe-inactive]').detach();
                input(f).select2({ width: '100%', dropdownParent: $(P + 'FormModal .modal-body') });
            }
        });

        function fieldError(f, msg) {
            var $in = input(f), $wrap = $in.parent();
            $wrap.find('.coe-field-error').remove();
            $in.toggleClass('is-invalid', !!msg);
            $wrap.find('.select2-selection').toggleClass('is-invalid', !!msg);
            if (msg) { $('<div class="coe-field-error"></div>').text(msg).appendTo($wrap); }
            return !msg;
        }

        /* Optional uploads (cfg.uploads): sent as multipart; Edit shows the row's current
           file (data-coe-file-<key> = its URL) and the remove checkbox when there is one. */
        var uploads = cfg.uploads || [];
        var uploadByName = {};
        uploads.forEach(function (u) { uploadByName[u.name] = u; if (u.removeName) { uploadByName[u.removeName] = u; } });
        // An error on one file of a multiple upload comes as name.0, name.1 …
        function uploadFor(name) { return uploadByName[name] || uploadByName[name.replace(/\.\d+$/, '')]; }
        function uploadInput(u) { return $(P + 'Upload_' + u.key); }
        function uploadError(u, msg) {
            var $in = uploadInput(u), $wrap = $in.closest('.coe-upload');
            $wrap.find('.coe-field-error').remove();
            $in.toggleClass('is-invalid', !!msg);
            if (msg) { $('<div class="coe-field-error"></div>').text(msg).insertAfter($in); }
        }
        function resetUploads($row) {
            var any = false;
            uploads.forEach(function (u) {
                uploadInput(u).val('');
                uploadError(u, '');
                var $cur = uploadInput(u).closest('.coe-upload').find('.coe-upload-current'), has = false;
                $cur.find('.coe-upload-link').each(function () {
                    var url = $row ? ($row.attr('data-coe-file-' + $(this).attr('data-coe-current')) || '') : '';
                    $(this).toggleClass('d-none', !url).attr('href', url || '#');
                    has = has || !!url;
                });
                $cur.toggleClass('d-none', !has);
                any = any || has;
            });
            $(P + 'FormModal .coe-upload-remove').toggleClass('d-none', !any)
                .find('input[type=checkbox]').prop('checked', false);
        }

        function clearErrors() { fields.forEach(function (f) { fieldError(f, ''); }); uploads.forEach(function (u) { uploadError(u, ''); }); }

        function readValue(f) { return $.trim(input(f).val() || '').replace(/\s+/g, ' '); }

        function openForm($row) {
            $editing = $row;
            var isEdit = !!$row;
            $(P + 'FormModalLabel').text(isEdit ? L.editTitle : L.createTitle);
            $(P + 'Submit').text(isEdit ? L.editSubmit : L.createSubmit);
            formFields.forEach(function (f) {
                // A select's cell shows a label; its value comes from the row's data-coe-val-<key>.
                if (f.type === 'select') {
                    var value = isEdit ? ($row.attr('data-coe-val-' + f.key) || '') : '';
                    input(f).find('option[data-coe-inactive]').remove();
                    if (value !== '' && inactiveOptions[f.key]) {
                        input(f).append(inactiveOptions[f.key].filter(function () { return this.value === value; }).clone());
                    }
                    input(f).val(value).trigger('change.select2');
                } else if (f.fixed !== undefined) {
                    input(f).val(f.fixed);   // frozen field: always its fixed value
                } else {
                    var text = isEdit ? cellText($row, f) : '';
                    // A number cell may carry a unit (e.g. "40%"); the input takes the number only.
                    if (f.type === 'number') { text = text.replace(/[^\d.\-]/g, ''); }
                    input(f).val(text);
                }
            });
            $status.val(isEdit ? $row.attr('data-coe-active') : '1').trigger('change.select2');
            resetUploads($row);
            clearErrors();
            formModal.show();
        }

        $(P + 'CreateBtn').on('click', function () { openForm(null); });
        $table.on('click', '.coe-act--edit', function () { openForm($(this).closest('tr')); });
        $(P + 'FormModal').on('shown.bs.modal', function () { input(formFields[0]).trigger('focus'); });
        fields.forEach(function (f) {
            input(f).on('input change', function () { if ($.trim(this.value || '') !== '') { fieldError(f, ''); } });
        });

        function validate(f, value) {
            var label = f.label.toLowerCase();
            if (value === '') { return f.required ? (f.type === 'select' ? 'Select the ' : 'Enter the ') + label + '.' : ''; }
            if (f.type === 'number') {
                if (!/^\d+(\.\d{1,2})?$/.test(value)) { return 'Enter a number with at most 2 decimals.'; }
                if (f.maxValue !== undefined && parseFloat(value) > f.maxValue) { return 'Use at most ' + f.maxValue + '.'; }
                return '';
            }
            if (f.max && value.length > f.max) { return 'Use at most ' + f.max + ' characters.'; }
            return '';
        }

        function submitViaAjax(values) {
            var wasEdit = !!$editing;
            var payload = { active_inactive: $status.val() === '1' ? 1 : 0 };
            formFields.forEach(function (f) { payload[f.name] = values[f.key]; });
            if (wasEdit) { payload.pk = $editing.attr('data-coe-id'); }

            $(P + 'Submit').prop('disabled', true);
            var request = { url: endpoints.store, method: 'POST', data: payload };
            if (uploads.length) {
                var fd = new FormData();
                Object.keys(payload).forEach(function (k) { fd.append(k, payload[k] === null || payload[k] === undefined ? '' : payload[k]); });
                uploads.forEach(function (u) {
                    Array.prototype.forEach.call(uploadInput(u)[0].files, function (file, i) {
                        if (u.multiple) { fd.append(u.name + '[]', file); } else if (i === 0) { fd.append(u.name, file); }
                    });
                });
                $(P + 'FormModal .coe-upload-remove input[type=checkbox]:checked').each(function () { fd.append(this.name, '1'); });
                request = { url: endpoints.store, method: 'POST', data: fd, processData: false, contentType: false };
            }
            ajax(request)
                .done(function (res) {
                    reload();
                    formModal.hide();
                    Swal.fire({ icon: 'success', title: 'Success', text: res.message || (cfg.entity + (wasEdit ? ' updated.' : ' created.')) });
                })
                .fail(function (xhr) {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                        var errors = xhr.responseJSON.errors;
                        var firstBad = null, loose = [];
                        Object.keys(errors).forEach(function (name) {
                            if (uploadFor(name)) { uploadError(uploadFor(name), errors[name][0]); return; }
                            var f = byName[name];
                            if (!f) { loose.push(errors[name][0]); return; }
                            fieldError(f, errors[name][0]);
                            firstBad = firstBad || f;
                        });
                        if (firstBad) { input(firstBad).trigger('focus'); }
                        // An error on no field of the form (eg. the room's seating plans) is shown as a message.
                        if (loose.length) { Swal.fire({ icon: 'error', title: 'Error', text: loose.join(' ') }); }
                        return;
                    }
                    Swal.fire({ icon: 'error', title: 'Error',
                        text: (xhr.responseJSON && xhr.responseJSON.message) || 'Something went wrong.' });
                })
                .always(function () { $(P + 'Submit').prop('disabled', false); });
        }

        $(P + 'Form').on('submit', function (e) {
            e.preventDefault();
            var values = {}, firstBad = null;
            fields.forEach(function (f) { values[f.key] = readValue(f); });
            formFields.forEach(function (f) {
                if (!fieldError(f, validate(f, values[f.key])) && !firstBad) { firstBad = f; }
            });
            if (firstBad) { input(firstBad).trigger('focus'); return; }
            submitViaAjax(values);
        });

        $(P + 'FormModal').on('hidden.bs.modal', function () { $editing = null; clearErrors(); });

        return dt;
    }

    window.CoeGrid = {
        simpleMaster: simpleMaster,
        simpleMasterServerSide: simpleMasterServerSide,
        confirmStatus: confirmStatus, init: init, reload: reload, upload: upload, dropzone: dropzone, freeze: freeze, confirmDelete: confirmDelete,
        confirm: confirmDelete };

    /* Toolbar filters (Select2): the box is narrow (150px) but the open list grows to its
       longest option, one line each (tester: "filter dropdown text is appearing multiline").
       Width is set per open: at least the box, at most 420px (coe-admin.css
       .coe-filter-dropdown); a longer option ends in "…" with the full name as its title. */
    $(document).on('select2:open', '.coe-toolbar select', function () {
        var s2 = $(this).data('select2');
        if (!s2 || !s2.$dropdown) { return; }
        var $box = $(this).next('.select2-container');
        s2.$dropdown.addClass('coe-filter-dropdown')
            .find('.select2-dropdown').css('min-width', $box.outerWidth() || 0);
    });
    $(document).on('mouseenter', '.coe-filter-dropdown .select2-results__option', function () {
        if (this.scrollWidth > this.clientWidth) { this.title = $.trim(this.textContent); }
    });
})(window, jQuery);
