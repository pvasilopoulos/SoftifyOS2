/* Ιστορικό εγγραφής: φίλτρα (αναζήτηση, είδος, χρήστης, περίοδος), ομαδοποίηση ανά ημέρα, ανάπτυξη πεδίων, CSV */
(function () {
    'use strict';
    document.querySelectorAll('[data-hx]').forEach(function (root) {
        var list = root.querySelector('[data-hx-list]');
        if (!list) return;
        var $ = function (s) { return root.querySelector(s); };
        var items = Array.prototype.slice.call(list.querySelectorAll('.hx-item'));
        var days = Array.prototype.slice.call(list.querySelectorAll('.hx-day'));
        var state = { q: '', kind: '', user: '', period: '', fields: false, views: false };
        var norm = function (s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
        items.forEach(function (it) { it._s = norm(it.dataset.search); });

        function apply() {
            var now = Date.now() / 1000;
            var today = new Date(); today.setHours(0, 0, 0, 0);
            var words = norm(state.q).split(/\s+/).filter(Boolean);
            var shown = 0, perDay = {};
            items.forEach(function (it) {
                var d = it.dataset;
                var ok = (!state.kind || d.kind === state.kind)
                    && (state.views || state.kind === 'view' || d.kind !== 'view')
                    && (!state.user || d.user === state.user)
                    && (!state.fields || +d.fields > 0)
                    && (!state.period || (state.period === '1' ? +d.ts >= today / 1000 : now - d.ts <= state.period * 86400))
                    && words.every(function (w) { return it._s.indexOf(w) !== -1; });
                it.hidden = !ok;
                if (ok) { shown++; perDay[d.day] = (perDay[d.day] || 0) + 1; }
            });
            days.forEach(function (h) { h.hidden = !perDay[h.dataset.hxDay]; h.dataset.count = perDay[h.dataset.hxDay] || ''; });
            $('[data-hx-empty]').hidden = shown > 0;
            $('[data-hx-summary]').textContent = shown === items.length ? items.length + ' καταγραφές' : shown + ' από ' + items.length + ' καταγραφές';
            root.querySelectorAll('[data-hx-kind]').forEach(function (b) { b.classList.toggle('active', b.dataset.hxKind === state.kind); });
        }

        var t;
        $('[data-hx-q]').addEventListener('input', function (e) { clearTimeout(t); t = setTimeout(function () { state.q = e.target.value.trim(); apply(); }, 120); });
        root.addEventListener('click', function (e) {
            var k = e.target.closest('[data-hx-kind]');
            if (k) { state.kind = k.dataset.hxKind; apply(); return; }
            var tg = e.target.closest('[data-hx-toggle]');
            if (tg) {
                var dl = tg.closest('.hx-body').querySelector('.hx-changes');
                var open = tg.getAttribute('aria-expanded') !== 'true';
                tg.setAttribute('aria-expanded', open);
                dl.hidden = !open;
                return;
            }
            if (e.target.closest('[data-hx-expand]')) {
                var btn = e.target.closest('[data-hx-expand]');
                var openAll = btn.dataset.open !== '1';
                btn.dataset.open = openAll ? '1' : '';
                btn.textContent = openAll ? 'Σύμπτυξη όλων' : 'Ανάπτυξη όλων';
                root.querySelectorAll('[data-hx-toggle]').forEach(function (b) { b.setAttribute('aria-expanded', openAll); b.closest('.hx-body').querySelector('.hx-changes').hidden = !openAll; });
                return;
            }
            if (e.target.closest('[data-hx-reset]')) {
                state = { q: '', kind: '', user: '', period: '', fields: false, views: false };
                $('[data-hx-q]').value = '';
                $('[data-hx-user]').value = '';
                $('[data-hx-period]').value = '';
                $('[data-hx-fields]').checked = false;
                if ($('[data-hx-views]')) $('[data-hx-views]').checked = false;
                apply();
                return;
            }
            if (e.target.closest('[data-hx-export]')) exportCsv();
        });
        root.addEventListener('change', function (e) {
            var el = e.target;
            if (el.matches('[data-hx-user]')) state.user = el.value;
            else if (el.matches('[data-hx-period]')) state.period = el.value;
            else if (el.matches('[data-hx-fields]')) state.fields = el.checked;
            else if (el.matches('[data-hx-views]')) state.views = el.checked;
            else return;
            apply();
        });

        function exportCsv() {
            var q = function (v) { v = String(v == null ? '' : v); return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
            var rows = [['Ημερομηνία', 'Χρήστης', 'Είδος', 'Περιγραφή', 'Αλλαγές']];
            items.filter(function (it) { return !it.hidden; }).forEach(function (it) {
                var ch = Array.prototype.map.call(it.querySelectorAll('.hx-changes > div'), function (d) {
                    return d.querySelector('dt').textContent + ': ' + d.querySelector('del').textContent + ' → ' + d.querySelector('ins').textContent;
                }).join(' | ');
                rows.push([it.dataset.when, it.dataset.user, it.querySelector('.hx-kind').textContent, it.dataset.desc, ch]);
            });
            var blob = new Blob(['﻿' + rows.map(function (r) { return r.map(q).join(';'); }).join('\r\n')], { type: 'text/csv;charset=utf-8' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'istoriko-' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
        }
        apply();
    });
})();
