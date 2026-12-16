/*
 * Φίλτρα λιστών: τα <select> της γραμμής φίλτρων γίνονται dropdown με γρήγορη αναζήτηση.
 * Το αρχικό <select> μένει (κρυφό) μέσα στη φόρμα και δέχεται την τιμή, οπότε η υποβολή
 * και το data-autosubmit δουλεύουν όπως πριν.
 */
(function () {
    'use strict';
    var CHEV = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
    var XI = '<svg class="icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
    var SI = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
    var CHECK = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
    var norm = function (s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    var openPop = null;
    var uid = 0;

    function enhance(sel) {
        if (sel.dataset.fsel || sel.multiple) return;
        sel.dataset.fsel = '1';
        var id = 'fsel-' + (++uid);
        var wrap = document.createElement('div');
        wrap.className = 'fsel' + (sel.classList.contains('input-narrow') ? ' fsel-narrow' : '');
        sel.parentNode.insertBefore(wrap, sel);
        wrap.appendChild(sel);
        sel.classList.add('fsel-native');
        sel.tabIndex = -1;
        sel.setAttribute('aria-hidden', 'true');

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'fsel-btn';
        btn.setAttribute('aria-haspopup', 'listbox');
        btn.setAttribute('aria-expanded', 'false');
        if (sel.title) btn.title = sel.title;
        wrap.appendChild(btn);

        var placeholderIdx = sel.options.length && sel.options[0].value === '' ? 0 : -1;
        var clearable = placeholderIdx === 0 && !sel.matches('[name="per_page"]');

        function render() {
            var o = sel.options[sel.selectedIndex];
            var on = !!o && sel.selectedIndex !== placeholderIdx && o.value !== '';
            wrap.classList.toggle('is-set', on && clearable);
            btn.innerHTML = '<span class="fsel-label">' + esc(o ? o.text : '') + '</span>'
                + (on && clearable ? '<span class="fsel-clear" role="button" aria-label="Καθαρισμός" title="Καθαρισμός">' + XI + '</span>' : CHEV);
        }
        render();

        function choose(idx) {
            if (idx !== sel.selectedIndex) {
                sel.selectedIndex = idx;
                render();
                sel.dispatchEvent(new Event('change', { bubbles: true }));
            }
            close();
        }

        var pop, search, list, items = [], act = -1;
        function build() {
            pop = document.createElement('div');
            pop.className = 'fsel-pop';
            pop.id = id;
            var many = sel.options.length > 7;
            pop.innerHTML = (many ? '<div class="fsel-search">' + SI + '<input type="text" class="fsel-q" placeholder="Αναζήτηση…" autocomplete="off" aria-label="Αναζήτηση επιλογών"></div>' : '')
                + '<ul class="fsel-list" role="listbox"></ul><p class="fsel-empty" hidden>Δεν βρέθηκε επιλογή.</p>';
            search = pop.querySelector('.fsel-q');
            list = pop.querySelector('.fsel-list');
            list.innerHTML = Array.prototype.map.call(sel.options, function (o, i) {
                return '<li role="option" data-i="' + i + '" class="' + (i === placeholderIdx ? 'is-all' : '') + '">'
                    + '<span>' + esc(o.text) + '</span><i>' + CHECK + '</i></li>';
            }).join('');
            items = Array.prototype.slice.call(list.children);
            items.forEach(function (li) { li._n = norm(li.textContent); });
            document.body.appendChild(pop);
            list.addEventListener('mousedown', function (e) { e.preventDefault(); });
            list.addEventListener('click', function (e) {
                var li = e.target.closest('li');
                if (li) choose(+li.dataset.i);
            });
            list.addEventListener('mousemove', function (e) {
                var li = e.target.closest('li');
                if (li && !li.hidden) setAct(items.indexOf(li), false);
            });
            if (search) {
                search.addEventListener('input', filter);
                search.addEventListener('keydown', keys);
            }
            pop.addEventListener('keydown', function (e) { if (!search) keys(e); });
        }
        function visible() { return items.filter(function (li) { return !li.hidden; }); }
        function setAct(i, scroll) {
            items.forEach(function (li) { li.classList.remove('is-act'); });
            act = i;
            if (i >= 0 && items[i]) {
                items[i].classList.add('is-act');
                if (scroll) items[i].scrollIntoView({ block: 'nearest' });
            }
        }
        function filter() {
            var words = norm(search.value).split(/\s+/).filter(Boolean);
            items.forEach(function (li, i) {
                li.hidden = words.length > 0 && (i === placeholderIdx || !words.every(function (w) { return li._n.indexOf(w) !== -1; }));
            });
            var v = visible();
            pop.querySelector('.fsel-empty').hidden = v.length > 0;
            setAct(v.length ? items.indexOf(v[0]) : -1, true);
        }
        function keys(e) {
            var v = visible(), pos = v.indexOf(items[act]);
            if (e.key === 'ArrowDown') { e.preventDefault(); setAct(items.indexOf(v[Math.min(v.length - 1, pos + 1)]), true); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setAct(items.indexOf(v[Math.max(0, pos - 1)]), true); }
            else if (e.key === 'Enter') { e.preventDefault(); if (act >= 0) choose(act); }
            else if (e.key === 'Escape') { e.preventDefault(); close(); btn.focus(); }
            else if (e.key === 'Tab') close();
        }
        function place() {
            var r = btn.getBoundingClientRect();
            var w = Math.max(r.width, 220);
            var vw = document.documentElement.clientWidth;
            var left = Math.min(r.left, vw - w - 8);
            pop.style.width = Math.min(w, vw - 16) + 'px';
            pop.style.left = Math.max(8, left) + 'px';
            var below = window.innerHeight - r.bottom;
            var h = Math.min(pop.scrollHeight, 340);
            if (below < h + 12 && r.top > below) { pop.style.top = ''; pop.style.bottom = (window.innerHeight - r.top + 4) + 'px'; }
            else { pop.style.bottom = ''; pop.style.top = (r.bottom + 4) + 'px'; }
        }
        function open() {
            if (openPop) openPop.close();
            if (!pop) build();
            items.forEach(function (li, i) { li.hidden = false; li.classList.toggle('is-sel', i === sel.selectedIndex); });
            pop.querySelector('.fsel-empty').hidden = true;
            if (search) search.value = '';
            pop.hidden = false;
            place();
            setAct(sel.selectedIndex, true);
            btn.setAttribute('aria-expanded', 'true');
            wrap.classList.add('is-open');
            openPop = { close: close, pop: pop, btn: btn, place: place };
            if (search) search.focus(); else { pop.tabIndex = -1; pop.focus(); }
        }
        function close() {
            if (!pop || pop.hidden) return;
            pop.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
            wrap.classList.remove('is-open');
            if (openPop && openPop.pop === pop) openPop = null;
        }
        btn.addEventListener('click', function (e) {
            if (e.target.closest('.fsel-clear')) { e.stopPropagation(); choose(placeholderIdx); return; }
            if (pop && !pop.hidden) close(); else open();
        });
        btn.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey)) {
                e.preventDefault();
                open();
                if (search && e.key.length === 1) { search.value = e.key; filter(); }
            }
        });
        // Αλλαγές από άλλο κώδικα (π.χ. καθαρισμός chips) → ενημέρωση ετικέτας
        sel.addEventListener('change', render);
    }

    document.addEventListener('mousedown', function (e) {
        if (openPop && !openPop.pop.contains(e.target) && !openPop.btn.contains(e.target)) openPop.close();
    });
    window.addEventListener('resize', function () { if (openPop) openPop.close(); });
    document.addEventListener('scroll', function (e) {
        if (openPop && !openPop.pop.contains(e.target)) openPop.place();
    }, true);

    function init(root) {
        (root || document).querySelectorAll('.toolbar select:not([multiple]), .ff-bar select:not([multiple])').forEach(enhance);
    }
    init();
    window.SoftifyFilterSelect = { init: init };
})();
