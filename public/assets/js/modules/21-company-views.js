/* Πελάτες: Advanced view (στήλες, συμπαγής) & Ιεραρχία (ανάπτυξη προς τα κάτω) */
(function () {
    'use strict';

    // ================================================================ Advanced
    var grid = document.querySelector('[data-adv-grid]');
    if (grid) {
        var table = grid.querySelector('table');
        var locked = grid.hasAttribute('data-locked');
        var layout = grid.dataset.layout || 'advanced';
        var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-adv-col]'));
        var style = document.createElement('style');
        document.head.appendChild(style);
        // Στήλες από τις ρυθμίσεις ευρετηρίων (οργανισμός → ρόλος → χρήστης)
        var cols = (grid.dataset.configCols || '').split(',').filter(Boolean);

        function apply(list) {
            cols = list;
            var all = boxes.map(function (b) { return b.value; });
            var hidden = all.filter(function (k) { return list.indexOf(k) === -1; });
            style.textContent = hidden.length ? hidden.map(function (k) { return '[data-adv-grid] [data-col="' + k.replace(/"/g, '') + '"]'; }).join(',') + '{display:none}' : '';
            boxes.forEach(function (b) { b.checked = list.indexOf(b.value) !== -1; });
            var c = document.querySelector('[data-adv-cols-count]');
            if (c) c.textContent = list.filter(function (k) { return all.indexOf(k) !== -1; }).length + '/' + all.length;
            if (window.SoftifyResponsive) window.SoftifyResponsive.refresh();
        }

        var timer = null;
        function persist(body) {
            if (!window.CRM || !CRM.api) return Promise.resolve(null);
            return CRM.api(grid.dataset.saveUrl, { method: 'POST', json: body })
                .catch(function (err) { CRM.toast((err && err.message) || 'Οι στήλες δεν αποθηκεύτηκαν.', 'error'); return null; });
        }
        boxes.forEach(function (b) {
            b.addEventListener('change', function () {
                if (locked) return;
                // νέα ορατή στήλη: κρατά τη σειρά του πίνακα
                var order = (grid.dataset.order || '').split(',');
                var list = boxes.filter(function (x) { return x.checked; }).map(function (x) { return x.value; });
                var keep = cols.filter(function (k) { return list.indexOf(k) !== -1; });
                list.forEach(function (k) { if (keep.indexOf(k) === -1) keep.push(k); });
                keep.sort(function (a, z) {
                    var ia = cols.indexOf(a), iz = cols.indexOf(z);
                    if (ia !== -1 && iz !== -1) return ia - iz;
                    return order.indexOf(a) - order.indexOf(z);
                });
                if (!keep.length) { b.checked = true; CRM.toast('Χρειάζεται τουλάχιστον μία στήλη.', 'warning'); return; }
                apply(keep);
                clearTimeout(timer);
                timer = setTimeout(function () { persist({ layout: layout, columns: keep }); }, 400);
            });
        });
        var reset = document.querySelector('[data-adv-cols-reset]');
        if (reset) reset.addEventListener('click', function () {
            persist({ layout: layout, reset: true }).then(function (res) {
                if (res && res.columns) { apply(res.columns); CRM.toast('Επαναφέρθηκαν οι στήλες του ' + (res.source === 'role' ? 'ρόλου' : res.source === 'tenant' ? 'οργανισμού' : 'συστήματος') + '.', 'success'); reset.remove(); }
            });
        });
        var toggle = document.querySelector('[data-adv-cols-toggle]');
        var menu = document.getElementById('adv-cols-menu');
        if (toggle && menu) {
            toggle.addEventListener('click', function (e) {
                e.stopPropagation();
                menu.hidden = !menu.hidden;
                toggle.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            });
            document.addEventListener('click', function (e) {
                if (!menu.hidden && !menu.contains(e.target) && e.target !== toggle) { menu.hidden = true; toggle.setAttribute('aria-expanded', 'false'); }
            });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !menu.hidden) { menu.hidden = true; toggle.focus(); } });
        }

        var dens = document.querySelector('[data-adv-density]');
        if (dens) {
            var setD = function (on) {
                table.classList.toggle('is-compact', on);
                dens.setAttribute('aria-pressed', on ? 'true' : 'false');
                dens.classList.toggle('active', on);
            };
            setD(localStorage.getItem('companiesAdvCompact') === '1');
            dens.addEventListener('click', function () {
                var on = !table.classList.contains('is-compact');
                localStorage.setItem('companiesAdvCompact', on ? '1' : '0');
                setD(on);
            });
        }
        apply(cols);
    }

    // ================================================================ Ιεραρχία
    var tree = document.querySelector('[data-tree]');
    if (!tree) return;
    var SKEY = 'companiesTreeOpen';
    var open = {};
    try { (JSON.parse(sessionStorage.getItem(SKEY) || '[]') || []).forEach(function (k) { open[k] = true; }); } catch (e) { /* */ }

    function rowsOf(node) { return tree.querySelectorAll('tr[data-parent="' + node + '"]'); }
    function setNode(node, isOpen) {
        var btn = tree.querySelector('[data-tree-toggle="' + node + '"]');
        if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        var row = tree.querySelector('tr[data-node="' + node + '"]');
        if (row) row.classList.toggle('is-open', isOpen);
        if (isOpen) open[node] = true; else delete open[node];
        rowsOf(node).forEach(function (r) {
            r.hidden = !isOpen;
            // απόγονοι: εμφανίζονται μόνο αν είναι ανοιχτός και ο ενδιάμεσος κόμβος
            if (r.dataset.node) {
                var childOpen = isOpen && !!open[r.dataset.node];
                rowsOf(r.dataset.node).forEach(function (c) { c.hidden = !childOpen; });
                var cb = tree.querySelector('[data-tree-toggle="' + r.dataset.node + '"]');
                if (cb) cb.setAttribute('aria-expanded', open[r.dataset.node] ? 'true' : 'false');
                r.classList.toggle('is-open', !!open[r.dataset.node]);
            }
        });
    }
    function save() { sessionStorage.setItem(SKEY, JSON.stringify(Object.keys(open))); }

    tree.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-tree-toggle]');
        var node;
        if (btn) {
            node = btn.dataset.treeToggle;
        } else {
            // κλικ σε κενό σημείο γραμμής = ανάπτυξη (όχι σε links/κουμπιά)
            var tr = e.target.closest('tr[data-node]');
            if (!tr || e.target.closest('a, button, input, select, label')) return;
            if (window.getSelection && String(window.getSelection()).length) return;
            node = tr.dataset.node;
            if (!tree.querySelector('[data-tree-toggle="' + node + '"]')) return;
        }
        setNode(node, !open[node]);
        save();
    });

    document.querySelectorAll('[data-tree-expand]').forEach(function (b) {
        b.addEventListener('click', function () {
            var depth = parseInt(b.dataset.treeExpand, 10);
            tree.querySelectorAll('tr.tt-l1[data-node]').forEach(function (r) {
                var c = r.dataset.node;
                if (depth >= 2) rowsOf(c).forEach(function (br) { if (br.dataset.node) open[br.dataset.node] = true; });
                if (depth < 2) rowsOf(c).forEach(function (br) { if (br.dataset.node) delete open[br.dataset.node]; });
                setNode(c, depth >= 1);
            });
            save();
        });
    });

    // Αρχική κατάσταση από την προηγούμενη επίσκεψη
    tree.querySelectorAll('tr.tt-l1[data-node]').forEach(function (r) { if (open[r.dataset.node]) setNode(r.dataset.node, true); });
})();
