/*
 * Question paper sets on Add Question Paper: the browser side of
 * App\Support\COE\PaperSets (keep the two in step).
 *
 * A question table is a template section, table.coe-paper-questions. A question is a
 * row whose first cell is its number ("3."); with keepLinked a row without a number
 * (a subpart) moves with the question above it. A shuffled set is the master with
 * each table's questions in another order (an "order" = one permutation per table),
 * numbered again from the table's own numbers.
 */
window.CoePaperSets = (function () {
    'use strict';

    var LETTERS = 'ABCDEFGH';

    function letter(k) { return LETTERS.charAt(k) || String(k + 1); }

    function parse(html) {
        var root = document.createElement('div');
        root.innerHTML = html || '';
        return root;
    }

    function cellText(cell) {
        return cell ? cell.textContent.replace(/[\s ]+/g, ' ').trim() : '';
    }

    // The question number in the row's first cell, or null.
    function numberOf(row) {
        var m = /^(\d+)\s*[.)]?$/.exec(cellText(row.cells[0]));
        return m ? parseInt(m[1], 10) : null;
    }

    // [[group, …] per table]; a group = the rows that move together.
    function tables(root, keepLinked) {
        var out = [];
        root.querySelectorAll('table.coe-paper-questions').forEach(function (table) {
            var groups = [];
            Array.prototype.forEach.call(table.rows, function (row) {
                if (numberOf(row) !== null || !groups.length || !keepLinked) {
                    groups.push([row]);
                } else {
                    groups[groups.length - 1].push(row);
                }
            });
            out.push(groups);
        });
        return out;
    }

    /* How many groups each question table holds. */
    function groupCounts(html, keepLinked) {
        return tables(parse(html), keepLinked).map(function (g) { return g.length; });
    }

    /* Questions and marks: numbered questions, and the "(2)" in each one's last cell. */
    function stats(html) {
        var questions = 0, marks = 0;
        tables(parse(html), true).forEach(function (groups) {
            groups.forEach(function (group) {
                var head = group[0];
                if (numberOf(head) === null) { return; }
                questions++;
                var m = /\((\d+(?:\.\d+)?)\)/.exec(cellText(head.cells[head.cells.length - 1]));
                if (m) { marks += parseFloat(m[1]); }
            });
        });
        return { questions: questions, marks: Math.round(marks * 100) / 100 };
    }

    function renumber(row, number) {
        var walker = document.createTreeWalker(row.cells[0], NodeFilter.SHOW_TEXT);
        for (var node = walker.nextNode(); node; node = walker.nextNode()) {
            if (/\d+/.test(node.nodeValue)) {
                node.nodeValue = node.nodeValue.replace(/\d+/, String(number));
                return;
            }
        }
    }

    /*
     * The master with each table's questions in `order` ([[group index, …] per table]).
     * Also returns the mapping, set question number → master question number.
     */
    function build(html, order, keepLinked) {
        var root = parse(html), map = [], counter = 0;
        tables(root, keepLinked).forEach(function (groups, t) {
            var perm = order && order[t];
            var numbers = groups.map(function (g) { return numberOf(g[0]); });
            // Each numbered group's place among the master's numbered questions (the answer key's index).
            var numIdx = numbers.map(function (n) { return n === null ? null : counter++; });
            var fits = perm && perm.length === groups.length && groups.length > 1;
            if (!fits) { perm = groups.map(function (g, i) { return i; }); }
            var given = numbers.filter(function (n) { return n !== null; });
            var parent = groups.length ? groups[0][0].parentNode : null;
            if (fits) { groups.forEach(function (g) { g.forEach(function (row) { row.parentNode.removeChild(row); }); }); }
            var n = 0;
            perm.forEach(function (index) {
                var group = groups[index] || [];
                var was = group.length ? numberOf(group[0]) : null;
                if (was !== null && given[n] !== undefined) {
                    if (fits) { renumber(group[0], given[n]); }
                    map.push({ set: given[n], master: was, index: numIdx[index] });
                    n++;
                }
                if (fits) { group.forEach(function (row) { parent.appendChild(row); }); }
            });
        });
        return { html: root.innerHTML, map: map };
    }

    /* Seeded random numbers (mulberry32): the same seed gives the same sets. */
    function rng(seed) {
        return function () {
            seed = (seed + 0x6D2B79F5) | 0;
            var t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
            t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }

    function shuffled(n, rand) {
        var a = [];
        for (var i = 0; i < n; i++) { a.push(i); }
        for (var j = n - 1; j > 0; j--) {
            var k = Math.floor(rand() * (j + 1));
            var t = a[j]; a[j] = a[k]; a[k] = t;
        }
        return a;
    }

    function identity(counts) {
        return counts.map(function (n) { var a = []; for (var i = 0; i < n; i++) { a.push(i); } return a; });
    }

    function fits(order, counts) {
        return Array.isArray(order) && order.length === counts.length && counts.every(function (n, t) {
            var p = order[t];
            if (!Array.isArray(p) || p.length !== n) { return false; }
            var seen = {};
            return p.every(function (i) { return i >= 0 && i < n && !seen[i] && (seen[i] = true); });
        });
    }

    /*
     * Orders for Sets B … up to `count`: each one that still fits the paper is kept, the
     * rest are drawn (seeded), each unlike Set A and the sets before it where possible.
     */
    function orders(counts, count, existing, seed) {
        var rand = rng(seed), out = {}, seen = {};
        seen[JSON.stringify(identity(counts))] = true;
        for (var k = 1; k < count; k++) {
            var L = letter(k), order = existing && existing[L];
            if (!fits(order, counts)) {
                order = identity(counts);
                for (var tries = 0; tries < 50 && seen[JSON.stringify(order)]; tries++) {
                    order = counts.map(function (n) { return shuffled(n, rand); });
                }
            }
            seen[JSON.stringify(order)] = true;
            out[L] = order;
        }
        return out;
    }

    /* How many sets share an order with an earlier one (too few questions to vary). */
    function repeats(counts, all) {
        var seen = {}, n = 0;
        seen[JSON.stringify(identity(counts))] = true;
        Object.keys(all).forEach(function (L) {
            var key = JSON.stringify(all[L]);
            if (seen[key]) { n++; }
            seen[key] = true;
        });
        return n;
    }

    /*
     * The numbered questions of one set's paper, top to bottom: { table, no, text } (text = the
     * second cell's first line), as App\Support\COE\PaperSets::questions().
     */
    function questions(html) {
        var out = [];
        tables(parse(html), false).forEach(function (groups, t) {
            groups.forEach(function (group) {
                var row = group[0], no = numberOf(row);
                if (no === null) { return; }
                out.push({ table: t, no: no, text: row.cells[1] ? firstLine(row.cells[1]) : '' });
            });
        });
        return out;
    }

    function firstLine(cell) {
        var text = '', done = false;
        (function walk(node) {
            for (var c = node.firstChild; c && !done; c = c.nextSibling) {
                if (c.nodeType === 1) {
                    var tag = c.tagName.toLowerCase();
                    if (tag === 'br' || (/^(p|div|li)$/.test(tag) && text.trim() !== '')) {
                        if (text.trim() !== '') { done = true; return; }
                        continue;
                    }
                    walk(c);
                } else if (c.nodeType === 3) {
                    text += c.nodeValue;
                }
            }
        })(cell);
        return text.replace(/[\s\u00a0]+/g, ' ').trim();
    }

    var OPTIONS = ['A', 'B', 'C', 'D'];

    /* Different questions in each set: each set's own paper (PaperSets::split()); [html] without set bands. */
    function split(html) {
        var out = [];
        Array.prototype.forEach.call(parse(html).children, function (el) {
            if (!el.classList.contains('coe-paper-set')) { return; }
            var copy = el.cloneNode(true);
            Array.prototype.slice.call(copy.children).forEach(function (child) {
                if (child.classList.contains('coe-paper-set__label')) { copy.removeChild(child); }
            });
            out.push(copy.innerHTML);
        });
        return out.length ? out : [html];
    }

    function esc(v) {
        return String(v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function cut(text) { return text.length > 90 ? text.slice(0, 89).replace(/\s+$/, '') + '\u2026' : text; }

    /*
     * One set's answer key as a bubble sheet, as AnswerKey::render() draws it: a table per
     * question table, each question with its A-D bubbles, answers[i] filled. With `pick`
     * the bubbles are buttons (data-q = the question's place, data-opt = the option) and a
     * question without an answer is marked.
     */
    function keySheet(qs, answers, pick) {
        var byTable = {}, order = [];
        qs.forEach(function (q, i) {
            if (!byTable[q.table]) { byTable[q.table] = []; order.push(q.table); }
            byTable[q.table].push(i);
        });
        return '<div class="coe-paper-key__sections">' + order.map(function (t, n) {
            return '<table class="coe-paper-key__section"><thead><tr><th colspan="3">Section ' + letter(n) + '</th></tr></thead><tbody>' +
                byTable[t].map(function (i) {
                    var q = qs[i], a = answers[i] || null;
                    var bubbles = OPTIONS.map(function (o) {
                        var on = o === a ? ' is-on' : '';
                        return pick
                            ? '<button type="button" class="coe-key-opt' + on + '" data-q="' + i + '" data-opt="' + o + '" aria-pressed="' + (o === a) + '" aria-label="Question ' + q.no + ': ' + o + '">' + o + '</button>'
                            : '<span class="coe-key-opt' + on + '">' + o + '</span>';
                    }).join('');
                    return '<tr class="coe-paper-key__row' + (pick && !a ? ' is-missing' : '') + '"><td class="coe-paper-key__no">' + q.no + '.</td>' +
                        '<td class="coe-paper-key__q">' + esc(cut(q.text)) + '</td><td class="coe-paper-key__opts">' + bubbles + '</td></tr>';
                }).join('') + '</tbody></table>';
        }).join('') + '</div>';
    }

    return {
        LETTERS: LETTERS,
        OPTIONS: OPTIONS,
        questions: questions,
        keySheet: keySheet,
        split: split,
        letter: letter,
        groupCounts: groupCounts,
        stats: stats,
        build: build,
        orders: orders,
        fits: fits,
        repeats: repeats
    };
})();
