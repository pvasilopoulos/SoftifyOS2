/*
 * Κέντρο ρυθμίσεων (/settings): αναζήτηση, πλοήγηση ενοτήτων (scroll-spy), μπάρα αποθήκευσης
 * με αναίρεση, επαναφορά προεπιλογής ανά ρύθμιση, προειδοποίηση για μη αποθηκευμένες αλλαγές.
 */
(function () {
    'use strict';
    var nav = document.querySelector('[data-st-nav]');
    if (!nav) return;

    var sections = Array.prototype.slice.call(document.querySelectorAll('[data-st-section]'));
    var links = Array.prototype.slice.call(nav.querySelectorAll('[data-st-link]'));
    var current = document.querySelector('[data-st-current]');
    var norm = function (s) {
        return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ς/g, 'σ');
    };

    // ------------------------------------------------------------ πλοήγηση ενοτήτων
    var setActive = function (id) {
        links.forEach(function (a) {
            var on = a.dataset.stLink === id;
            a.classList.toggle('active', on);
            if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
            if (on && nav.scrollWidth > nav.clientWidth) a.scrollIntoView({ block: 'nearest', inline: 'center' });
        });
        if (current && document.getElementById(id) && document.getElementById(id).closest('[data-st-form]')) current.value = id;
    };
    // Ενεργή ενότητα: η τελευταία που η κορυφή της πέρασε κάτω από την κεφαλίδα (και τη μπάρα ενοτήτων σε κινητό)
    var spyTick = null;
    var spy = function () {
        spyTick = null;
        var nb = nav.getBoundingClientRect();
        var line = (getComputedStyle(nav).flexDirection === 'row' ? nb.bottom : nb.top) + 24;
        var id = null;
        sections.forEach(function (s) { if (!s.hidden && s.getBoundingClientRect().top <= line) id = s.id; });
        if (innerHeight + scrollY >= document.documentElement.scrollHeight - 4) {
            var vis = sections.filter(function (s) { return !s.hidden; });
            if (vis.length) id = vis[vis.length - 1].id;
        }
        setActive(id || (sections[0] && sections[0].id));
    };
    window.addEventListener('scroll', function () { if (!spyTick) spyTick = setTimeout(spy, 60); }, { passive: true });
    setTimeout(spy, 300);
    nav.addEventListener('click', function (e) {
        var a = e.target.closest('[data-st-link]');
        if (!a) return;
        var el = document.getElementById(a.dataset.stLink);
        if (!el) return;
        e.preventDefault();
        el.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        history.replaceState(null, '', '#' + a.dataset.stLink);
        setActive(a.dataset.stLink);
    });
    // Σύνδεσμοι «Διόρθωση» από τον έλεγχο ασφαλείας: φωτίζουν την ενότητα
    document.addEventListener('click', function (e) {
        var a = e.target.closest('.st-check a[href^="#"]');
        if (!a) return;
        var el = document.getElementById(a.getAttribute('href').slice(1));
        if (!el) return;
        e.preventDefault();
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        el.classList.remove('st-flash'); void el.offsetWidth; el.classList.add('st-flash');
    });
    if (location.hash && document.getElementById(location.hash.slice(1))) setActive(location.hash.slice(1));

    // ------------------------------------------------------------ αναζήτηση
    var search = document.querySelector('[data-st-search]');
    var empty = document.querySelector('[data-st-empty]');
    var filter = function () {
        var q = norm(search.value.trim());
        var any = false;
        sections.forEach(function (sec) {
            var items = sec.querySelectorAll('[data-st-item]');
            var hits = 0;
            items.forEach(function (it) {
                var text = norm((it.dataset.keywords || '') + ' ' + it.textContent);
                var ok = !q || q.split(/\s+/).every(function (w) { return text.indexOf(w) !== -1; });
                it.classList.toggle('st-hidden', !ok);
                it.classList.toggle('st-hit', !!q && ok);
                if (ok) hits++;
            });
            var titleHit = q && norm(sec.querySelector('h2, h3') ? sec.querySelector('h2, h3').textContent : '').indexOf(q) !== -1;
            if (titleHit) items.forEach(function (it) { it.classList.remove('st-hidden'); });
            var show = !q || hits > 0 || titleHit;
            sec.hidden = !show;
            var link = nav.querySelector('[data-st-link="' + sec.id + '"]');
            if (link) link.classList.toggle('st-hidden', !show);
            if (show) any = true;
        });
        if (empty) empty.hidden = any;
    };
    if (search) {
        search.addEventListener('input', filter);
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { search.value = ''; filter(); search.blur(); }
            if (e.key === 'Enter') {
                e.preventDefault();
                var first = document.querySelector('[data-st-section]:not([hidden]) [data-st-item]:not(.st-hidden)');
                if (first) {
                    first.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    var ctl = first.querySelector('input:not([type=hidden]), select, textarea, button');
                    if (first.matches('a, button')) first.focus(); else if (ctl) ctl.focus({ preventScroll: true });
                }
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
            var t = e.target;
            if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
            e.preventDefault();
            search.focus();
        });
    }

    // ------------------------------------------------------------ μενού: σύμπτυξη, φίλτρο, αγαπημένα, πρόσφατα
    (function () {
        var KEY = 'softify.st.nav';
        var st;
        try { st = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) { st = {}; }
        st.closed = st.closed || null; // null = πρώτη επίσκεψη
        st.favs = st.favs || [];
        st.recent = st.recent || [];
        var save = function () { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch (e) { /* ιδιωτική περιήγηση */ } };
        var groups = Array.prototype.slice.call(nav.querySelectorAll('[data-st-group]'));
        var subsOf = function (g) { return g.querySelector('[data-st-subs]'); };
        var setOpen = function (g, open) {
            g.classList.toggle('is-closed', !open);
            var t = g.querySelector('[data-st-tog]');
            if (t) t.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        // πρώτη φορά: ανοιχτή μόνο η ομάδα της τρέχουσας ενότητας (ή η πρώτη)
        if (!st.closed) {
            var first = (location.hash && nav.querySelector('[data-st-group="' + location.hash.slice(1) + '"]')) || groups[0];
            st.closed = groups.filter(function (g) { return g !== first; }).map(function (g) { return g.dataset.stGroup; });
        }
        groups.forEach(function (g) { setOpen(g, st.closed.indexOf(g.dataset.stGroup) === -1); });
        var remember = function () {
            st.closed = groups.filter(function (g) { return g.classList.contains('is-closed'); }).map(function (g) { return g.dataset.stGroup; });
            save();
        };

        var items = Array.prototype.slice.call(nav.querySelectorAll('[data-st-subs] a.st-nav-sub[data-st-key]'));
        var byKey = function (k) { return items.filter(function (a) { return a.dataset.stKey === k; })[0]; };
        var clone = function (a, extra) {
            var c = a.cloneNode(true);
            c.removeAttribute('data-st-page');
            c.classList.add(extra);
            return c;
        };
        var renderExtra = function () {
            var favBox = nav.querySelector('[data-st-favlist]');
            var recBox = nav.querySelector('[data-st-recentlist]');
            favBox.innerHTML = ''; recBox.innerHTML = '';
            st.favs = st.favs.filter(byKey);
            st.favs.forEach(function (k) { favBox.appendChild(clone(byKey(k), 'is-fav')); });
            st.recent.filter(function (k) { return byKey(k) && st.favs.indexOf(k) === -1; }).slice(0, 4).forEach(function (k) { recBox.appendChild(clone(byKey(k), 'is-recent')); });
            nav.querySelector('[data-st-favs]').hidden = !favBox.children.length;
            nav.querySelector('[data-st-recent]').hidden = !recBox.children.length;
            items.forEach(function (a) { a.classList.toggle('is-fav', st.favs.indexOf(a.dataset.stKey) !== -1); });
        };
        renderExtra();

        nav.addEventListener('click', function (e) {
            var star = e.target.closest('[data-st-star]');
            if (star) {
                e.preventDefault(); e.stopPropagation();
                var k = star.closest('a').dataset.stKey;
                var i = st.favs.indexOf(k);
                if (i === -1) st.favs.push(k); else st.favs.splice(i, 1);
                save(); renderExtra();
                return;
            }
            var tog = e.target.closest('[data-st-tog]');
            if (tog) {
                var g = tog.closest('[data-st-group]');
                setOpen(g, g.classList.contains('is-closed'));
                remember();
                return;
            }
            var all = e.target.closest('[data-st-all]');
            if (all) {
                groups.forEach(function (g) { setOpen(g, all.dataset.stAll === 'expand'); });
                remember();
                return;
            }
            var head = e.target.closest('.st-nav-head');
            if (head) { setOpen(head.closest('[data-st-group]'), true); remember(); }
            var sub = e.target.closest('a.st-nav-sub[data-st-key]');
            if (sub) {
                st.recent = [sub.dataset.stKey].concat(st.recent.filter(function (k) { return k !== sub.dataset.stKey; })).slice(0, 8);
                save();
            }
        }, true);

        // φίλτρο μενού: δείχνει μόνο ό,τι ταιριάζει και ανοίγει τις ομάδες του
        var q = nav.querySelector('[data-st-navq]');
        q.addEventListener('input', function () {
            var v = norm(q.value.trim());
            nav.classList.toggle('is-filtering', !!v);
            groups.forEach(function (g) {
                var head = g.querySelector('.st-nav-head, .st-nav-title');
                var headHit = !!v && norm(head ? head.textContent : '').indexOf(v) !== -1;
                var hits = 0;
                g.querySelectorAll('[data-st-subs] > a').forEach(function (a) {
                    var ok = !v || headHit || norm(a.textContent).indexOf(v) !== -1;
                    a.classList.toggle('st-nav-miss', !ok);
                    if (ok) hits++;
                });
                g.classList.toggle('st-nav-miss', !!v && !hits);
                g.classList.toggle('is-forced', !!v && hits > 0);
            });
        });
        q.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { q.value = ''; q.dispatchEvent(new Event('input')); }
            if (e.key === 'Enter') {
                e.preventDefault();
                var a = nav.querySelector('.st-nav-group:not(.st-nav-miss):not([hidden]) [data-st-subs] > a:not(.st-nav-miss)');
                if (a) a.click();
            }
        });
    })();

    // ------------------------------------------------------------ αλλαγές & αποθήκευση
    var form = document.querySelector('[data-st-form]');
    var bar = document.querySelector('[data-st-savebar]');
    if (!form || !bar) return;
    var fields = Array.prototype.slice.call(form.querySelectorAll('input[name]:not([type=hidden]), select[name], textarea[name]'));
    var valueOf = function (el) { return el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value; };
    var initial = {};
    fields.forEach(function (el) { initial[el.name] = valueOf(el); });
    var dirtyCount = 0;
    var submitting = false;

    var refresh = function () {
        dirtyCount = 0;
        fields.forEach(function (el) {
            var changed = valueOf(el) !== initial[el.name];
            var row = el.closest('.st-row');
            if (row) row.classList.toggle('is-dirty', changed);
            if (changed) dirtyCount++;
        });
        bar.hidden = dirtyCount === 0;
        document.body.classList.toggle('st-has-savebar', dirtyCount > 0);
        bar.querySelector('[data-st-dirty-text]').textContent = dirtyCount === 1 ? '1 μη αποθηκευμένη αλλαγή' : dirtyCount + ' μη αποθηκευμένες αλλαγές';
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    bar.querySelector('[data-st-discard]').addEventListener('click', function () {
        fields.forEach(function (el) {
            if (el.type === 'checkbox') el.checked = initial[el.name] === '1'; else el.value = initial[el.name];
        });
        refresh();
        pwHint();
        if (window.toast) window.toast('Οι αλλαγές αναιρέθηκαν.', 'info');
    });
    form.addEventListener('click', function (e) {
        var b = e.target.closest('[data-st-reset]');
        if (!b) return;
        var el = form.querySelector('[name="' + b.dataset.stReset + '"]');
        if (!el) return;
        if (el.type === 'checkbox') el.checked = b.dataset.default === '1'; else el.value = b.dataset.default;
        el.dispatchEvent(new Event('change', { bubbles: true }));
        pwHint();
        el.focus();
    });
    form.addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) {
        if (dirtyCount > 0 && !submitting) { e.preventDefault(); e.returnValue = ''; }
    });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && dirtyCount > 0) {
            e.preventDefault();
            if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }
    });

    // Παράδειγμα κωδικού με το ελάχιστο μήκος
    var pw = form.querySelector('[name="password_min_length"]');
    var pwOut = form.querySelector('[data-st-pw]');
    var pwHint = function () {
        if (!pw || !pwOut) return;
        var n = Math.max(0, Math.min(64, parseInt(pw.value, 10) || 0));
        var strength = n >= 14 ? ['Πολύ ισχυρό', 'ok'] : n >= 10 ? ['Ισχυρό', 'ok'] : n >= 8 ? ['Μέτριο', 'warn'] : ['Αδύναμο', 'bad'];
        pwOut.className = 'st-pw is-' + strength[1];
        pwOut.textContent = strength[0] + ' · ' + '•'.repeat(Math.min(n, 24)) + (n > 24 ? '…' : '');
    };
    if (pw) { pw.addEventListener('input', pwHint); pwHint(); }
    refresh();
})();
