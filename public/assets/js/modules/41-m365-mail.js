/* Microsoft 365 · Email: άνοιγμα μηνύματος στο παράθυρο ανάγνωσης, πλήκτρα, γρήγορες ενέργειες */
(function () {
    'use strict';
    var root = document.querySelector('[data-mx]');
    var composer = document.querySelector('[data-mx-composer]');

    // Ύψος ώστε οι στήλες να γεμίζουν την οθόνη (κάτω από topbar / καρτέλες)
    function fit() {
        if (!root) return;
        root.style.setProperty('--mx-top', Math.max(0, root.getBoundingClientRect().top + window.scrollY) + 'px');
    }

    function autogrow(t) { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight, 180) + 'px'; }
    document.addEventListener('input', function (e) { if (e.target.matches && e.target.matches('[data-mx-autogrow]')) autogrow(e.target); });

    // Ctrl/⌘ + Enter = αποστολή (σύνταξη και γρήγορη απάντηση)
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !(e.ctrlKey || e.metaKey)) return;
        var f = e.target.closest && e.target.closest('[data-mx-composer], [data-mx-quick]');
        if (f) { e.preventDefault(); f.requestSubmit ? f.requestSubmit() : f.submit(); }
    });
    // Αποτροπή διπλής αποστολής
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f.matches('[data-mx-composer], [data-mx-quick]')) return;
        if (f.dataset.sending) { e.preventDefault(); return; }
        f.dataset.sending = '1';
        f.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; b.classList.add('is-loading'); });
    });

    if (composer) {
        var ccBtn = composer.querySelector('[data-mx-cc]');
        var ccRow = composer.querySelector('[data-mx-cc-row]');
        if (ccBtn && ccRow) {
            if (!ccRow.hidden) ccBtn.hidden = true;
            ccBtn.addEventListener('click', function () { ccRow.hidden = false; ccBtn.hidden = true; ccRow.querySelector('input').focus(); });
        }
    }

    if (!root) return;
    fit();
    window.addEventListener('resize', fit);

    var pane = root.querySelector('[data-mx-pane]');
    var paneUrl = root.dataset.paneUrl;
    var folder = root.dataset.folder;
    var listMode = !!root.querySelector('[data-mx-items]');
    var narrow = function () { return window.matchMedia('(max-width: 760px)').matches; };
    var ctrl = null;

    function items() { return Array.prototype.slice.call(root.querySelectorAll('[data-mx-item]')); }
    function current() { return root.querySelector('[data-mx-item].active'); }

    function select(a, push) {
        if (!a || !pane || !paneUrl) return;
        items().forEach(function (x) { x.classList.toggle('active', x === a); });
        if (a.classList.contains('unread')) bump(-1);
        a.classList.remove('unread');
        var dot = a.querySelector('.mx-dot');
        if (dot) dot.remove();
        root.classList.add('has-pane');
        pane.classList.add('is-loading');
        if (ctrl) ctrl.abort();
        ctrl = window.AbortController ? new AbortController() : null;
        var id = a.dataset.mxItem;
        fetch(paneUrl + (paneUrl.indexOf('?') === -1 ? '?' : '&') + new URLSearchParams({ id: id, folder: folder, pane: '1' }), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: ctrl ? ctrl.signal : undefined, credentials: 'same-origin'
        })
            .then(function (r) {
                if (r.status === 401) { location.href = a.dataset.deep; return null; }
                return r.text();
            })
            .then(function (html) {
                if (html === null) return;
                pane.innerHTML = html;
                pane.classList.remove('is-loading');
                pane.scrollTop = 0;
                var s = pane.querySelector('.mx-read-scroll');
                if (s) s.scrollTop = 0;
                if (window.AppAI && window.AppAI.mount) window.AppAI.mount(pane);
            })
            .catch(function (err) { if (!err || err.name !== 'AbortError') location.href = a.href; });
        if (push !== false) history.replaceState({ mx: id }, '', a.dataset.deep);
        if (narrow()) window.scrollTo(0, 0);
    }

    // Μετρητής μη αναγνωσμένων του φακέλου: −1 όταν ανοίγει μη αναγνωσμένο, +1 με «μη αναγνωσμένο»
    function bump(d) {
        var b = root.querySelector('[data-mx-count="' + folder + '"]');
        if (!b) return;
        var n = Math.max(0, (parseInt(b.textContent, 10) || 0) + d);
        b.textContent = String(n);
        b.hidden = n === 0;
    }

    root.addEventListener('click', function (e) {
        if (!listMode) return;
        var a = e.target.closest('[data-mx-item]');
        if (a && e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            select(a);
            return;
        }
        var back = e.target.closest('[data-mx-close]');
        if (back && narrow()) {
            e.preventDefault();
            root.classList.remove('has-pane');
            items().forEach(function (x) { x.classList.remove('active'); });
            history.replaceState(null, '', back.href);
        }
    });

    // Ενέργειες (αρχειοθέτηση, διαγραφή, σημαία, μη αναγνωσμένο) χωρίς ανανέωση σελίδας
    root.addEventListener('submit', function (e) {
        var f = e.target.closest('[data-mx-act]');
        if (!f || !listMode) return;
        e.preventDefault();
        var act = f.dataset.mxAct;
        var btn = f.querySelector('button');
        btn.disabled = true;
        fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                btn.disabled = false;
                if (!j.ok) { window.toast && window.toast(j.error || 'Σφάλμα.', 'error'); return; }
                var id = f.querySelector('[name="id"]').value;
                var a = root.querySelector('[data-mx-item="' + CSS.escape(id) + '"]');
                if (act === 'archive' || act === 'delete') {
                    var next = null;
                    if (a) {
                        var all = items(), i = all.indexOf(a);
                        next = all[i + 1] || all[i - 1] || null;
                        var li = a.closest('li'); li.style.transition = 'opacity .2s'; li.style.opacity = '0';
                        setTimeout(function () { var ul = li.parentNode; li.remove(); if (ul && !ul.children.length && ul.previousElementSibling) { ul.previousElementSibling.remove(); ul.remove(); } }, 200);
                    }
                    window.toast && window.toast(j.message, 'success');
                    if (next && !narrow()) select(next);
                    else { root.classList.remove('has-pane'); pane.innerHTML = '<div class="mx-pane-empty"><h3>Επιλέξτε ένα μήνυμα</h3></div>'; history.replaceState(null, '', location.pathname + '?folder=' + encodeURIComponent(folder)); }
                } else if (act === 'unread') {
                    if (a && !a.classList.contains('unread')) { a.classList.add('unread'); bump(1); }
                    window.toast && window.toast('Σημειώθηκε ως μη αναγνωσμένο.', 'success');
                } else {
                    var on = act === 'flag';
                    f.querySelector('[name="do"]').value = on ? 'unflag' : 'flag';
                    f.dataset.mxAct = on ? 'unflag' : 'flag';
                    btn.classList.toggle('is-flagged', on);
                    btn.title = on ? 'Αφαίρεση σημαίας' : 'Σημαία';
                    if (a) {
                        var tags = a.querySelector('.mx-tags');
                        var fl = a.querySelector('.mx-flag');
                        if (on && !fl) {
                            if (!tags) { tags = document.createElement('span'); tags.className = 'mx-tags'; a.querySelector('.mx-item-main').appendChild(tags); }
                            tags.insertAdjacentHTML('beforeend', '<span class="mx-ic mx-flag" title="Με σημαία">⚑</span>');
                        } else if (!on && fl) fl.remove();
                    }
                }
            })
            .catch(function () { btn.disabled = false; f.submit(); });
    });

    // Πλήκτρα: J/K ή ↓/↑ μετακίνηση, Enter άνοιγμα, R απάντηση, E αρχειοθέτηση, # διαγραφή, / αναζήτηση
    document.addEventListener('keydown', function (e) {
        if (!listMode || e.ctrlKey || e.metaKey || e.altKey) return;
        var t = e.target;
        if (t.closest && t.closest('input, textarea, select, [contenteditable], dialog')) {
            if (e.key === 'Escape' && t.matches('[data-mx-search]')) t.blur();
            return;
        }
        var all = items(), cur = current(), i = cur ? all.indexOf(cur) : -1;
        var k = e.key;
        if (k === 'j' || k === 'ArrowDown') { e.preventDefault(); var n = all[Math.min(all.length - 1, i + 1)]; if (n) { select(n); n.scrollIntoView({ block: 'nearest' }); } }
        else if (k === 'k' || k === 'ArrowUp') { e.preventDefault(); var p = all[Math.max(0, i - 1)]; if (p) { select(p); p.scrollIntoView({ block: 'nearest' }); } }
        else if (k === '/') { var s = root.querySelector('[data-mx-search]'); if (s) { e.preventDefault(); s.focus(); s.select(); } }
        else if (k === 'r' && cur) { var r = pane.querySelector('[data-mx-quick] textarea'); if (r) { e.preventDefault(); r.focus(); } }
        else if ((k === 'e' || k === '#') && cur) { var f = pane.querySelector('[data-mx-act="' + (k === 'e' ? 'archive' : 'delete') + '"]'); if (f) { e.preventDefault(); f.requestSubmit ? f.requestSubmit() : f.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true })); } }
        else if (k === 'Escape' && narrow() && root.classList.contains('has-pane')) { root.classList.remove('has-pane'); }
    });

    var active = current();
    if (active) active.scrollIntoView({ block: 'nearest' });
})();
