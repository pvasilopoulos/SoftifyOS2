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
        // Στο κινητό νέα εγγραφή ιστορικού, ώστε το «πίσω» της συσκευής να γυρίζει στη λίστα
        if (push !== false) {
            if (narrow() && !(history.state && history.state.mx)) history.pushState({ mx: id, pushed: true }, '', a.dataset.deep);
            else history.replaceState({ mx: id, pushed: !!(history.state && history.state.pushed) }, '', a.dataset.deep);
        }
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
        if (a && a.dataset.swiped) { e.preventDefault(); delete a.dataset.swiped; return; }
        if (a && e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            select(a);
            return;
        }
        var back = e.target.closest('[data-mx-close]');
        if (back && narrow()) {
            e.preventDefault();
            if (history.state && history.state.mx && history.state.pushed) { history.back(); return; }
            closePane();
            history.replaceState(null, '', back.href);
        }
    });
    function closePane() {
        root.classList.remove('has-pane');
        items().forEach(function (x) { x.classList.remove('active'); });
    }
    window.addEventListener('popstate', function (e) {
        if (!listMode) return;
        var id = e.state && e.state.mx;
        if (id) { var a = root.querySelector('[data-mx-item="' + CSS.escape(id) + '"]'); if (a) select(a, false); }
        else if (root.classList.contains('has-pane')) closePane();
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

    // Κινητό: σύρσιμο μηνύματος αριστερά = αρχειοθέτηση, δεξιά = διαγραφή
    var SW = { archive: 'Αρχειοθέτηση', delete: 'Διαγραφή' };
    var sw = null;
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
    function swipeAct(a, what) {
        var li = a.closest('li');
        var fd = new FormData();
        fd.append('_token', csrf()); fd.append('id', a.dataset.mxItem); fd.append('folder', folder); fd.append('do', what);
        if (a.classList.contains('unread')) bump(-1);
        li.style.height = li.offsetHeight + 'px';
        requestAnimationFrame(function () { li.classList.add('mx-gone'); li.style.height = '0px'; });
        setTimeout(function () { var ul = li.parentNode; li.remove(); if (ul && !ul.children.length && ul.previousElementSibling) { ul.previousElementSibling.remove(); ul.remove(); } }, 260);
        fetch(root.dataset.actionUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-Token': csrf() }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) { window.toast && window.toast(j.ok ? j.message : (j.error || 'Σφάλμα.'), j.ok ? 'success' : 'error'); if (!j.ok) location.reload(); })
            .catch(function () { location.reload(); });
    }
    root.addEventListener('touchstart', function (e) {
        if (!listMode || !narrow() || root.classList.contains('has-pane') || e.touches.length !== 1) return;
        var a = e.target.closest('[data-mx-item]');
        if (a) sw = { a: a, li: a.closest('li'), x: e.touches[0].clientX, y: e.touches[0].clientY, dx: 0, dir: '', lock: '' };
    }, { passive: true });
    root.addEventListener('touchmove', function (e) {
        if (!sw) return;
        var x = e.touches[0].clientX - sw.x, y = e.touches[0].clientY - sw.y;
        if (!sw.lock) {
            if (Math.abs(x) < 10 && Math.abs(y) < 10) return;
            sw.lock = Math.abs(x) > Math.abs(y) * 1.2 ? 'x' : 'y';
        }
        if (sw.lock !== 'x') { sw = null; return; }
        sw.dir = (x < 0 ? root.dataset.swipeLeft : root.dataset.swipeRight) || '';
        sw.dx = sw.dir ? x : x * 0.15;
        sw.li.classList.add('mx-swiping');
        sw.li.dataset.side = x < 0 ? 'left' : 'right';
        sw.li.dataset.what = sw.dir;
        sw.li.dataset.label = SW[sw.dir] || '';
        sw.a.style.transform = 'translateX(' + sw.dx + 'px)';
        sw.li.classList.toggle('is-armed', !!sw.dir && Math.abs(sw.dx) > sw.li.offsetWidth * 0.33);
    }, { passive: true });
    function swipeEnd() {
        if (!sw) return;
        var s = sw; sw = null;
        if (Math.abs(s.dx) > 10) s.a.dataset.swiped = '1';
        setTimeout(function () { delete s.a.dataset.swiped; }, 400);
        s.a.style.transition = 'transform .2s ease';
        if (s.li.classList.contains('is-armed')) {
            s.a.style.transform = 'translateX(' + (s.dx < 0 ? '-' : '') + '100%)';
            swipeAct(s.a, s.dir);
        } else {
            s.a.style.transform = '';
            setTimeout(function () { s.a.style.transition = ''; s.li.classList.remove('mx-swiping', 'is-armed'); }, 200);
        }
    }
    root.addEventListener('touchend', swipeEnd);
    root.addEventListener('touchcancel', swipeEnd);

    var active = current();
    if (active) active.scrollIntoView({ block: 'nearest' });
})();
