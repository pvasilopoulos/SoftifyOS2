/* =====================================================================
   Responsive προβολές: desktop / tablet / mobile
   - <html data-view> + .nav-rail (στενή μπάρα σε tablet ή κατ' επιλογή σε desktop)
   - κουμπί μενού με συμπεριφορά ανά προβολή
   - πίνακες → κάρτες όταν δεν χωράνε (< 1024px)
   - φίλτρα σε αναδιπλούμενο πάνελ στο κινητό
   - tabs: το ενεργό tab ορατό, ένδειξη κύλισης
   ===================================================================== */
(function () {
    'use strict';
    var html = document.documentElement;
    var body = document.body;

    function viewFor(w) { return w <= 640 ? 'mobile' : (w < 1280 ? 'tablet' : 'desktop'); }

    function applyView() {
        var v = viewFor(window.innerWidth);
        var changed = html.dataset.view !== v;
        html.dataset.view = v;
        var rail = v === 'desktop' && localStorage.getItem('navRail') === '1';
        html.classList.toggle('nav-rail', rail);
        if (changed) body.classList.remove('sidebar-open');
        return changed;
    }

    // ---- Κουμπί μενού
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-nav-toggle]');
        if (!btn) return;
        e.preventDefault();
        if (html.dataset.view === 'desktop') {
            var on = !html.classList.contains('nav-rail');
            html.classList.toggle('nav-rail', on);
            localStorage.setItem('navRail', on ? '1' : '0');
            setTimeout(fitTables, 260);
        } else {
            body.classList.toggle('sidebar-open');
        }
    });
    // Κλείσιμο overlay μενού με Escape ή επιλογή link
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') body.classList.remove('sidebar-open'); });
    document.querySelectorAll('.sidebar .nav-link').forEach(function (a) {
        a.addEventListener('click', function () { if (html.dataset.view !== 'desktop') body.classList.remove('sidebar-open'); });
    });

    // ---- Πίνακες → κάρτες
    function prepareTable(table) {
        if (table.dataset.cardsReady) return;
        table.dataset.cardsReady = '1';
        var labels = [];
        var head = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
        if (head) {
            Array.prototype.forEach.call(head.cells, function (th) {
                var span = th.colSpan || 1;
                var text = th.textContent.replace(/\s+/g, ' ').trim();
                for (var i = 0; i < span; i++) labels.push(text);
            });
        }
        Array.prototype.forEach.call(table.tBodies, function (tb) {
            Array.prototype.forEach.call(tb.rows, function (tr) {
                if (tr.cells.length === 1 && (tr.cells[0].colSpan || 1) > 1) { tr.classList.add('row-full'); return; }
                var col = 0, primarySet = false;
                Array.prototype.forEach.call(tr.cells, function (td) {
                    var label = labels[col] || '';
                    col += td.colSpan || 1;
                    td.dataset.label = label;
                    var onlyCheck = td.querySelector('input[type=checkbox]') && td.textContent.trim() === '';
                    var interactive = td.querySelectorAll('button, a, form, input, select').length;
                    if (onlyCheck) { td.classList.add('cell-check'); return; }
                    if (!label && interactive && td.textContent.trim().length < 3) { td.classList.add('cell-actions'); return; }
                    if (td.classList.contains('drag-handle')) { td.classList.add('cell-empty'); return; }
                    if (!primarySet) { td.classList.add('cell-primary'); primarySet = true; return; }
                    var t = td.textContent.trim();
                    if (t === '' && !td.querySelector('img,svg,.badge,.avatar,input,select')) { td.classList.add('cell-empty'); return; }
                    td.classList.add('cell-detail');
                });
                // μόνο ορατά πεδία (οι κρυφές στήλες του μενού «Στήλες» δεν μετρούν)
                var details = Array.prototype.filter.call(tr.querySelectorAll(':scope > td.cell-detail'), function (td) { return getComputedStyle(td).display !== 'none'; }).length;
                if (!details) return;
                var cell = document.createElement('td');
                cell.className = 'cell-toggle';
                cell.innerHTML = '<button type="button" class="card-expand" aria-expanded="false"><span>Λεπτομέρειες</span><small>' + details + ' πεδία</small>' + CHEVRON + '</button>';
                tr.appendChild(cell);
                tr.classList.toggle('is-expanded', expandedPref());
                cell.firstChild.setAttribute('aria-expanded', expandedPref() ? 'true' : 'false');
            });
        });
        // Μπάρα «Ανάπτυξη / Σύμπτυξη όλων» πάνω από τις κάρτες
        var wrap = table.parentElement;
        if (table.querySelector('td.cell-toggle') && !wrap.querySelector(':scope > .cards-bar')) {
            var bar = document.createElement('div');
            bar.className = 'cards-bar';
            bar.innerHTML = '<span>' + table.querySelectorAll('tbody > tr:not(.row-full)').length + ' εγγραφές</span><button type="button" class="btn btn-ghost btn-sm" data-cards-all></button>';
            wrap.insertBefore(bar, table);
            syncBar(wrap);
        }
    }

    var CHEVRON = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
    function expandedPref() { return localStorage.getItem('cardsExpanded') === '1'; }
    function setRow(tr, open) {
        tr.classList.toggle('is-expanded', open);
        var b = tr.querySelector(':scope > td.cell-toggle > button');
        if (b) b.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    function syncBar(wrap) {
        var btn = wrap.querySelector(':scope > .cards-bar [data-cards-all]');
        if (!btn) return;
        var rows = wrap.querySelectorAll('tbody > tr:has(> td.cell-toggle)');
        var open = rows.length > 0 && Array.prototype.every.call(rows, function (r) { return r.classList.contains('is-expanded'); });
        btn.dataset.open = open ? '1' : '0';
        btn.innerHTML = (open ? 'Σύμπτυξη όλων' : 'Ανάπτυξη όλων') + ' ' + CHEVRON;
        btn.classList.toggle('is-open', open);
    }
    document.addEventListener('click', function (e) {
        var one = e.target.closest('.card-expand');
        if (one) {
            e.preventDefault();
            var tr = one.closest('tr');
            setRow(tr, !tr.classList.contains('is-expanded'));
            syncBar(tr.closest('.table-wrap'));
            return;
        }
        var all = e.target.closest('[data-cards-all]');
        if (all) {
            var wrap = all.closest('.table-wrap');
            var open = all.dataset.open !== '1';
            wrap.querySelectorAll('tbody > tr:has(> td.cell-toggle)').forEach(function (r) { setRow(r, open); });
            localStorage.setItem('cardsExpanded', open ? '1' : '0');
            syncBar(wrap);
        }
    });

    function eligibleWraps() {
        return Array.prototype.filter.call(document.querySelectorAll('.table-wrap'), function (w) {
            var t = w.querySelector(':scope > table.table, :scope > table');
            return t && !w.classList.contains('matrix-wrap') && !t.matches('[data-no-cards], .space-table, .matrix') && !w.closest('[data-no-cards], .modal');
        });
    }

    function fitTables() {
        var wraps = eligibleWraps();
        var small = window.innerWidth < 1024;
        // 1. επαναφορά για μέτρηση του φυσικού πλάτους
        wraps.forEach(function (w) { w.classList.remove('as-cards'); });
        if (!small) return;
        var decide = wraps.map(function (w) {
            var t = w.querySelector('table');
            var visible = w.offsetParent !== null;
            if (t.dataset.cards === 'mobile') return visible && window.innerWidth <= 640;
            return visible && (window.innerWidth <= 640 || t.scrollWidth > w.clientWidth + 4);
        });
        // 2. εφαρμογή
        wraps.forEach(function (w, i) {
            if (decide[i]) { prepareTable(w.querySelector('table')); w.classList.add('as-cards'); }
        });
    }

    // ---- Φίλτρα: πάντα ορατή η αναζήτηση· τα υπόλοιπα πίσω από το κουμπί «Φίλτρα» (desktop & κινητό)
    var FILTER_ICON = '<svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>';
    var X_ICON = '<svg class="icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function isOn(el) {
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked;
        if (el.tagName === 'SELECT') return el.value !== '' && el.selectedIndex !== 0;
        return el.value.trim() !== '';
    }
    // Ενεργά φίλτρα → [{label, els}] για τα chips
    function activeFilters(controls) {
        var out = [];
        controls.forEach(function (c) {
            if (c.classList.contains('ff-bar')) {
                c.querySelectorAll('.ff-field').forEach(function (fld) {
                    var els = Array.prototype.filter.call(fld.querySelectorAll('input[name^="ff["], select[name^="ff["]'), function (el) { return el.type !== 'hidden' && isOn(el); });
                    if (!els.length) return;
                    var lab = fld.querySelector('.ff-label');
                    var val = els.map(function (el) { return el.tagName === 'SELECT' ? el.options[el.selectedIndex].text : el.value.trim(); }).join(' – ');
                    out.push({ label: (lab ? lab.textContent.trim().replace(/^.*·\s*/, '') + ': ' : '') + val, els: els });
                });
                return;
            }
            if (c.name === 'per_page' || c.querySelector('[name="per_page"]')) return; // όχι chip για «ανά σελίδα»
            var els = c.matches('select, input') ? [c] : Array.prototype.slice.call(c.querySelectorAll('select, input:not([type=hidden]):not(.fsel-q)'));
            els = els.filter(isOn);
            if (!els.length) return;
            var text;
            if (els[0].type === 'checkbox') text = c.textContent.trim();
            else if (els[0].tagName === 'SELECT') text = els[0].options[els[0].selectedIndex].text;
            else {
                var cap = c.title || (c.matches('label') ? Array.prototype.filter.call(c.childNodes, function (n) { return n.nodeType === 3; }).map(function (n) { return n.textContent.trim(); }).filter(Boolean)[0] || '' : '');
                text = (cap ? cap + ': ' : '') + els.map(function (el) { return el.type === 'date' && el.value ? el.value.split('-').reverse().join('/') : el.value; }).join(' – ');
            }
            out.push({ label: text, els: els });
        });
        return out;
    }
    var FILTER_LABELS = {
        industry: 'Κλάδος', owner: 'Υπεύθυνος', city: 'Πόλη', tag: 'Ετικέτα', per_page: 'Εγγραφές ανά σελίδα', source: 'Πηγή',
        status: 'Κατάσταση', type: 'Τύπος', assignee: 'Ανάθεση', priority: 'Προτεραιότητα', pipeline: 'Pipeline', stage: 'Στάδιο',
        role: 'Ρόλος', twofa: 'Έλεγχος 2 βημάτων', active: 'Κατάσταση', region: 'Νομός', lifecycle: 'Στάδιο πελάτη', stale: 'Επαφή',
        company: 'Πελάτης', from: 'Περίοδος', close_from: 'Αναμενόμενο κλείσιμο', plan: 'Πακέτο', user: 'Χρήστης', action: 'Ενέργεια'
    };
    // «Εγγραφές ανά σελίδα»: κάτω δεξιά, δίπλα στη σελιδοποίηση (μένει μέλος της φόρμας μέσω form="")
    function movePerPage(tb) {
        var sel = tb.querySelector('select[name="per_page"]');
        if (!sel || tb.tagName !== 'FORM') return;
        var scope = tb.closest('.card') || tb.parentNode;
        var pag = scope && scope.querySelector('.pagination');
        if (!pag) return;
        if (!tb.id) tb.id = 'lf-' + Math.random().toString(36).slice(2, 8);
        sel.setAttribute('form', tb.id);
        var node = sel.closest('.fsel') || sel;
        var end = document.createElement('div');
        end.className = 'pagination-end';
        var pages = pag.querySelector('.pages');
        if (pages) end.appendChild(pages);
        var pp = document.createElement('label');
        pp.className = 'per-page';
        pp.innerHTML = '<span>Ανά σελίδα</span>';
        pp.appendChild(node);
        end.appendChild(pp);
        pag.appendChild(end);
        // Η ετικέτα δείχνει μόνο τον αριθμό
        Array.prototype.forEach.call(sel.options, function (o) { o.text = o.text.replace(/\s*\/\s*σελ(ίδα|\.)?/, ''); });
        var lab = node.querySelector && node.querySelector('.fsel-label');
        if (lab && sel.selectedIndex >= 0) lab.textContent = sel.options[sel.selectedIndex].text;
    }
    function setupFilters() {
        document.querySelectorAll('form.toolbar, .toolbar').forEach(function (tb) {
            if (tb.dataset.filtersReady) return;
            movePerPage(tb);
            var controls = Array.prototype.filter.call(tb.children, function (c) {
                return c.matches('select, input:not([type=hidden]):not([type=search]), label, .check, .field, .ff-bar, .fsel') && !c.classList.contains('search-box');
            });
            var ffBar = tb.querySelector(':scope > .ff-bar');
            if (controls.length < 2 && !(controls.length && ffBar)) return;
            tb.dataset.filtersReady = '1';
            // Καθαρό URL: τα κενά φίλτρα δεν στέλνονται (ισχύει και για form.submit())
            if (tb.tagName === 'FORM' && (tb.method || 'get').toLowerCase() === 'get') {
                tb.addEventListener('formdata', function (e) {
                    var empty = [];
                    e.formData.forEach(function (v, k) { if (v === '') empty.push(k); });
                    empty.forEach(function (k) { if (e.formData.getAll(k).every(function (v) { return v === ''; })) e.formData.delete(k); });
                });
            }
            var active = activeFilters(controls);
            var key = 'softify.filters.open:' + location.pathname;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-ghost btn-sm filters-toggle' + (active.length ? ' has-active' : '');
            btn.innerHTML = FILTER_ICON + ' Φίλτρα' + (active.length ? ' <span class="filters-count">' + active.length + '</span>' : '');
            var search = tb.querySelector(':scope > .search-box');
            if (search && search.nextSibling) tb.insertBefore(btn, search.nextSibling); else tb.insertBefore(btn, tb.firstChild);
            // Chips ενεργών φίλτρων (ορατά όταν το πάνελ είναι κλειστό)
            var chips = null;
            if (active.length) {
                chips = document.createElement('div');
                chips.className = 'filter-chips';
                chips.innerHTML = active.map(function (a, i) {
                    return '<button type="button" class="filter-chip" data-fc="' + i + '" title="Αφαίρεση φίλτρου">' + esc(a.label) + X_ICON + '</button>';
                }).join('');
                btn.after(chips);
                // Το «Καθαρισμός» της φόρμας μπαίνει στο τέλος των chips
                var clr = tb.querySelector(':scope > a.btn');
                if (clr) { clr.className = 'link-btn filter-chips-clear'; chips.appendChild(clr); }
                else if (active.length > 1) chips.insertAdjacentHTML('beforeend', '<button type="button" class="link-btn filter-chips-clear" data-fc="all">Καθαρισμός όλων</button>');
                chips.addEventListener('click', function (e) {
                    var b = e.target.closest('[data-fc]');
                    if (!b) return;
                    var list = b.dataset.fc === 'all' ? active : [active[+b.dataset.fc]];
                    list.forEach(function (a) {
                        a.els.forEach(function (el) {
                            if (el.type === 'checkbox' || el.type === 'radio') el.checked = false;
                            else if (el.tagName === 'SELECT') el.selectedIndex = 0;
                            else el.value = '';
                            el.disabled = true; // να μη σταλεί καθόλου
                        });
                    });
                    // Καθαρό URL: δεν στέλνονται κενά πεδία ούτε η σελίδα
                    tb.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select').forEach(function (el) { if (el.value === '') el.disabled = true; });
                    var pg = tb.querySelector('[name="page"]');
                    if (pg) pg.disabled = true;
                    if (tb.tagName === 'FORM') tb.submit();
                });
            }
            // Πάνελ φίλτρων: όλα τα φίλτρα (εκτός της αναζήτησης) σε πλέγμα
            var panel = document.createElement('div');
            panel.className = 'filters-panel';
            (chips || btn).after(panel);
            controls.forEach(function (c) {
                if (c.classList.contains('ff-bar')) { panel.appendChild(c); return; }
                // Κάθε φίλτρο με ετικέτα από πάνω, όπως τα φίλτρα πεδίων
                var el = c.matches('select, input') ? c : c.querySelector('select, input:not([type=hidden])');
                var name = el ? (el.name || '').replace(/\[.*$/, '') : '';
                var text = c.dataset.label || (el && el.dataset.label) || FILTER_LABELS[name] || c.title || (el && el.title) || '';
                var fld = document.createElement('div');
                fld.className = 'ff-field filter-field' + (c.matches('.check, label.check') ? ' is-check' : '') + (c.matches('.date-range, .field-inline') ? ' is-range' : '');
                if (activeFilters([c]).length) fld.classList.add('is-active');
                fld.innerHTML = '<span class="ff-label">' + esc(text || '\u00a0') + '</span>';
                fld.appendChild(c);
                panel.appendChild(fld);
            });
            var open = false;
            try { open = localStorage.getItem(key) === '1'; } catch (e) {}
            var set = function (on, remember) {
                tb.classList.toggle('filters-collapsed', !on);
                btn.setAttribute('aria-expanded', on ? 'true' : 'false');
                if (remember) { try { if (on) localStorage.setItem(key, '1'); else localStorage.removeItem(key); } catch (e) {} }
            };
            tb.classList.add('has-filters');
            set(open, false);
            btn.addEventListener('click', function () { set(tb.classList.contains('filters-collapsed'), true); });
        });
    }

    // ---- Tabs: ενεργό ορατό + ένδειξη ότι κυλάνε
    function setupTabs() {
        document.querySelectorAll('.tabs, .composer-tabs').forEach(function (t) {
            t.classList.toggle('is-scrollable', t.scrollWidth > t.clientWidth + 2);
            var act = t.querySelector('.active, [aria-selected="true"]');
            if (act && t.scrollWidth > t.clientWidth) t.scrollLeft = act.offsetLeft - (t.clientWidth - act.offsetWidth) / 2;
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.tabs > *');
        if (b && b.scrollIntoView) b.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
        // tabs που αποκαλύπτουν πίνακες → επανυπολογισμός
        if (e.target.closest('[data-tab]')) setTimeout(fitTables, 30);
    });

    // ---- Εκκίνηση & αλλαγή μεγέθους
    function refresh() { fitTables(); setupTabs(); }
    applyView();
    setupFilters();
    refresh();
    window.addEventListener('load', refresh);
    var timer;
    window.addEventListener('resize', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { applyView(); refresh(); }, 120);
    });
    window.SoftifyResponsive = { refresh: refresh, view: function () { return html.dataset.view; } };
})();
