/* Race Series Manager: search and filters for results tables. */
(function () {
    'use strict';

    var i18n = window.rsmResultsTable || {};

    function normalize(text) {
        // Lower-case and strip accents so "Παπαδοπουλος" matches "Παπαδόπουλος".
        var s = String(text).toLowerCase();
        if (s.normalize) {
            s = s.normalize('NFD').replace(/[̀-ͯ]/g, '');
        }
        return s.replace(/ς/g, 'σ');
    }

    function format(template, a, b) {
        return String(template || '%1$s / %2$s').replace('%1$s', a).replace('%2$s', b);
    }

    function init(root) {
        var search = root.querySelector('[data-rsm-search]');
        var filters = root.querySelectorAll('[data-rsm-filter]');
        var count = root.querySelector('[data-rsm-count]');
        var empty = root.querySelector('[data-rsm-empty]');
        var rows = Array.prototype.slice.call(root.querySelectorAll('tbody tr'));
        var total = rows.length;

        var index = rows.map(function (row) {
            var cells = Array.prototype.map.call(row.cells, function (c) { return c.textContent; });
            return { row: row, cells: cells, text: normalize(cells.join(' ')) };
        });

        var nf = window.Intl && Intl.NumberFormat ? new Intl.NumberFormat(document.documentElement.lang || undefined) : null;
        function n(v) { return nf ? nf.format(v) : String(v); }

        var timer = null;

        function apply() {
            var terms = search ? normalize(search.value).split(/\s+/).filter(Boolean) : [];
            var active = Array.prototype.map.call(filters, function (sel) {
                return { col: parseInt(sel.getAttribute('data-rsm-filter'), 10), value: sel.value };
            }).filter(function (f) { return f.value !== ''; });

            var shown = 0;
            index.forEach(function (item) {
                var ok = terms.every(function (t) { return item.text.indexOf(t) !== -1; }) &&
                    active.every(function (f) { return item.cells[f.col] === f.value; });
                item.row.hidden = !ok;
                if (ok) { shown++; }
            });

            if (count) { count.textContent = format(i18n.showing, n(shown), n(total)); }
            if (empty) { empty.hidden = shown !== 0; }
        }

        if (search) {
            search.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(apply, total > 2000 ? 200 : 60);
            });
        }
        Array.prototype.forEach.call(filters, function (sel) {
            sel.addEventListener('change', apply);
        });
    }

    function boot() {
        var tables = document.querySelectorAll('.rsm-results-table');
        for (var i = 0; i < tables.length; i++) {
            init(tables[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
