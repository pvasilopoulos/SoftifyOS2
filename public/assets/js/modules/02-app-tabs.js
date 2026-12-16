/*
 * Καρτέλες εφαρμογής (multi-tab) και άνοιγμα εγγραφών.
 *
 * - Κάθε σελίδα που ανοίγετε ζει σε μια καρτέλα· η πλοήγηση μέσα σε μια καρτέλα αλλάζει το URL της.
 * - Οι καρτέλες αποθηκεύονται στο localStorage ανά χρήστη/οργανισμό· η ενεργή καρτέλα ανά παράθυρο (sessionStorage).
 * - Καρφίτσωμα, αναδιάταξη (drag), κλείσιμο (×, μεσαίο κλικ, Alt+W), εναλλαγή (Alt+1…9), μενού με δεξί κλικ.
 * - Οι σύνδεσμοι προς εγγραφές ανοίγουν σύμφωνα με τη ρύθμιση «Άνοιγμα εγγραφών» (ίδια / νέα καρτέλα εφαρμογής / browser).
 */
(function () {
    'use strict';
    var P = (window.APP && APP.navPrefs) || null;
    // προεπισκόπηση μέσα σε iframe (π.χ. διάταξη σε κινητό): δεν αγγίζει τις καρτέλες του χρήστη
    if (!P || window.self !== window.top) return;

    var RECORD_RE = /\/(crm\/(contacts|companies|branches|deals|quotes|invoices|products|activities)|users|roles|tenants)\/\d+(?:[/?#]|$)/;
    var NOT_RECORD_RE = /\/(edit|print|pdf|export|delete)(?:[/?#]|$)/;
    var ACTIVE_KEY = P.store + '.active';
    var PENDING_KEY = P.store + '.pending';
    var SESSION_KEY = P.store + '.session';
    var bar = document.getElementById('app-tabs');
    var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var here = function () { return location.pathname + location.search + location.hash; };
    var path = function (u) { try { var x = new URL(u, location.href); return x.pathname + x.search + x.hash; } catch (e) { return u; } };
    var uid = function () { return 't' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); };

    // ------------------------------------------------------------ κατάσταση
    function load() {
        try { var s = JSON.parse(localStorage.getItem(P.store) || 'null'); if (s && Array.isArray(s.tabs)) return s; } catch (e) { /* χαλασμένο */ }
        return { tabs: [] };
    }
    function save() { try { localStorage.setItem(P.store, JSON.stringify(state)); } catch (e) { /* γεμάτο */ } }
    var state = load();

    // «Διατήρηση μετά την αποσύνδεση» = όχι → νέα σύνδεση, καθαρές καρτέλες
    if (localStorage.getItem(SESSION_KEY) !== P.session) {
        if (!P.restore) state = { tabs: [] };
        localStorage.setItem(SESSION_KEY, P.session);
    }

    function pageTitle() {
        var h1 = document.querySelector('.content .page-header h1, .content h1');
        var t = (document.title || '').split(' · ')[0].trim();
        return (t || (h1 && h1.textContent.trim()) || 'Σελίδα').slice(0, 80);
    }
    function pageIcon(url) {
        var p = path(url).split(/[?#]/)[0], best = null, len = -1;
        document.querySelectorAll('.sidebar .nav-link').forEach(function (a) {
            var h = path(a.getAttribute('href')).split(/[?#]/)[0];
            var ok = h === '/' ? p === '/' : (p === h || p.indexOf(h + '/') === 0);
            if (ok && h.length > len) { best = a; len = h.length; }
        });
        var svg = best && best.querySelector('svg');
        return svg ? svg.outerHTML : '';
    }
    function find(id) { for (var i = 0; i < state.tabs.length; i++) if (state.tabs[i].id === id) return state.tabs[i]; return null; }
    function idx(id) { for (var i = 0; i < state.tabs.length; i++) if (state.tabs[i].id === id) return i; return -1; }
    function sortPinned() {
        state.tabs.sort(function (a, b) { return (b.pinned ? 1 : 0) - (a.pinned ? 1 : 0); });
    }
    function enforceMax(keepId) {
        var max = P.max_tabs || 10, closed = 0;
        while (state.tabs.length > max) {
            var cand = state.tabs.filter(function (t) { return !t.pinned && t.id !== keepId; })
                .sort(function (a, b) { return (a.used || 0) - (b.used || 0); })[0];
            if (!cand) break;
            state.tabs.splice(idx(cand.id), 1);
            closed++;
        }
        if (closed && window.toast) toast('Έκλεισε ' + (closed === 1 ? '1 παλιά καρτέλα' : closed + ' παλιές καρτέλες') + ' (όριο ' + max + ').', 'info');
    }

    // ------------------------------------------------------------ η τρέχουσα σελίδα σε καρτέλα
    var activeId = sessionStorage.getItem(ACTIVE_KEY);
    var pending = null;
    try { pending = JSON.parse(sessionStorage.getItem(PENDING_KEY) || 'null'); } catch (e) { pending = null; }
    sessionStorage.removeItem(PENDING_KEY);

    var current = here();
    var tab = null;
    if (P.tabs) {
        if (pending && path(pending.url).split('#')[0] === current.split('#')[0]) {
            // άνοιγμα σε νέα καρτέλα της εφαρμογής
            tab = { id: uid(), url: current, title: pageTitle(), icon: pageIcon(current), used: Date.now() };
            var after = idx(pending.from);
            state.tabs.splice(after >= 0 ? after + 1 : state.tabs.length, 0, tab);
        } else if (activeId && find(activeId)) {
            tab = find(activeId);
        } else {
            tab = state.tabs.filter(function (t) { return t.url === current; })[0] || null;
            if (!tab) {
                tab = { id: uid(), url: current, title: pageTitle(), icon: pageIcon(current), used: Date.now() };
                state.tabs.push(tab);
            }
        }
        // ενημέρωση της ενεργής καρτέλας με τη σελίδα που φορτώθηκε
        var restoreScroll = tab.url === current && typeof tab.scroll === 'number' && tab.restore;
        tab.url = current;
        tab.title = pageTitle();
        tab.icon = pageIcon(current) || tab.icon;
        tab.used = Date.now();
        delete tab.restore;
        activeId = tab.id;
        sessionStorage.setItem(ACTIVE_KEY, activeId);
        sortPinned();
        enforceMax(activeId);
        save();
        if (restoreScroll) requestAnimationFrame(function () { window.scrollTo(0, tab.scroll); });
    }

    // κράτα τη θέση κύλισης της ενεργής καρτέλας
    window.addEventListener('pagehide', function () {
        if (!P.tabs) return;
        var s = load(), t = null;
        for (var i = 0; i < s.tabs.length; i++) if (s.tabs[i].id === activeId) t = s.tabs[i];
        if (t) { t.scroll = window.scrollY; state = s; save(); }
    });

    // ------------------------------------------------------------ μη αποθηκευμένες αλλαγές
    var dirty = false;
    document.addEventListener('input', function (e) {
        var f = e.target.closest && e.target.closest('form');
        if (f && (f.getAttribute('method') || '').toLowerCase() === 'post' && !f.closest('[data-app-tabs]')) dirty = true;
    }, true);
    document.addEventListener('submit', function () { dirty = false; }, true);
    function confirmLeave() {
        if (!dirty) return Promise.resolve(true);
        var msg = 'Υπάρχουν αλλαγές που δεν αποθηκεύτηκαν σε αυτή τη σελίδα. Να φύγετε χωρίς αποθήκευση;';
        return window.confirmDialog ? confirmDialog(msg) : Promise.resolve(window.confirm(msg));
    }

    // ------------------------------------------------------------ ενέργειες
    function activate(id) {
        if (id === activeId) return;
        var t = find(id);
        if (!t) return;
        confirmLeave().then(function (ok) {
            if (!ok) return;
            t.restore = true;
            t.used = Date.now();
            var cur = find(activeId);
            if (cur) cur.scroll = window.scrollY;
            save();
            sessionStorage.setItem(ACTIVE_KEY, id);
            dirty = false;
            location.href = t.url;
        });
    }
    function openInAppTab(url) {
        if (!P.tabs) { location.href = url; return; }
        var cur = find(activeId);
        if (cur) { cur.scroll = window.scrollY; save(); }
        sessionStorage.setItem(PENDING_KEY, JSON.stringify({ url: url, from: activeId }));
        location.href = url;
    }
    function close(id) {
        var i = idx(id);
        if (i < 0) return;
        var wasActive = id === activeId;
        if (wasActive) {
            confirmLeave().then(function (ok) {
                if (!ok) return;
                state.tabs.splice(i, 1);
                var next = state.tabs[i] || state.tabs[i - 1];
                save();
                dirty = false;
                if (next) { sessionStorage.setItem(ACTIVE_KEY, next.id); next.restore = true; save(); location.href = next.url; }
                else { sessionStorage.removeItem(ACTIVE_KEY); location.href = P.home; }
            });
            return;
        }
        state.tabs.splice(i, 1);
        save();
        render();
    }
    function closeMany(filter) {
        var keep = state.tabs.filter(function (t, i) { return !filter(t, i); });
        state.tabs = keep;
        save();
        render();
    }
    function togglePin(id) {
        var t = find(id);
        if (!t) return;
        t.pinned = !t.pinned;
        sortPinned();
        save();
        render();
    }
    function duplicate(id) {
        var t = find(id);
        if (t) openInAppTab(t.url);
    }

    // ------------------------------------------------------------ απόδοση
    function render() {
        if (!bar) return;
        if (!P.tabs) { bar.hidden = true; document.documentElement.classList.remove('has-app-tabs'); return; }
        bar.hidden = false;
        document.documentElement.classList.add('has-app-tabs');
        var html = '<div class="at-strip" role="tablist" aria-label="Ανοιχτές καρτέλες">';
        state.tabs.forEach(function (t, i) {
            var on = t.id === activeId;
            html += '<div class="at-tab' + (on ? ' is-active' : '') + (t.pinned ? ' is-pinned' : '') + '" role="tab" aria-selected="' + on + '" tabindex="' + (on ? 0 : -1) + '"'
                + ' draggable="true" data-tab="' + esc(t.id) + '" title="' + esc(t.title) + (i < 9 ? ' (Alt+' + (i + 1) + ')' : '') + '">'
                + '<span class="at-num" aria-hidden="true">' + (i + 1) + '</span><span class="at-icon">' + (t.icon || '') + '</span>'
                + (t.pinned ? '' : '<span class="at-title">' + esc(t.title) + '</span>')
                + (t.pinned ? '' : '<button type="button" class="at-close" data-tab-close="' + esc(t.id) + '" aria-label="Κλείσιμο «' + esc(t.title) + '»" tabindex="-1">×</button>')
                + '</div>';
        });
        html += '</div>'
            + '<button type="button" class="at-btn at-new" data-tab-new title="Νέα καρτέλα" aria-label="Νέα καρτέλα">+</button>'
            + '<button type="button" class="at-btn at-more" data-tab-menu aria-haspopup="true" aria-expanded="false" title="Όλες οι καρτέλες & ρυθμίσεις">'
            + '<span class="at-count">' + state.tabs.length + '</span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg></button>';
        bar.innerHTML = html;
        var act = bar.querySelector('.at-tab.is-active');
        if (act && act.scrollIntoView) act.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }

    // ------------------------------------------------------------ αναδυόμενα μενού
    var pop = null;
    function closePop() { if (pop) { pop.remove(); pop = null; } var m = bar && bar.querySelector('[data-tab-menu]'); if (m) m.setAttribute('aria-expanded', 'false'); }
    function openPop(html, x, y, alignRight) {
        closePop();
        pop = document.createElement('div');
        pop.className = 'at-pop';
        pop.setAttribute('role', 'menu');
        pop.innerHTML = html;
        document.body.appendChild(pop);
        var r = pop.getBoundingClientRect();
        var left = alignRight ? x - r.width : x;
        left = Math.max(8, Math.min(left, window.innerWidth - r.width - 8));
        var top = Math.min(y, window.innerHeight - r.height - 8);
        pop.style.left = left + 'px';
        pop.style.top = Math.max(8, top) + 'px';
        var first = pop.querySelector('button, a, input');
        if (first) first.focus();
    }
    function tabMenu(id, x, y) {
        var t = find(id), i = idx(id);
        if (!t) return;
        var h = '<button type="button" data-act="pin" data-id="' + esc(id) + '">' + (t.pinned ? 'Ξεκαρφίτσωμα' : 'Καρφίτσωμα') + '</button>'
            + '<button type="button" data-act="dup" data-id="' + esc(id) + '">Διπλασιασμός καρτέλας</button>'
            + '<button type="button" data-act="window" data-id="' + esc(id) + '">Άνοιγμα σε νέο παράθυρο</button>'
            + '<button type="button" data-act="copy" data-id="' + esc(id) + '">Αντιγραφή συνδέσμου</button><hr>'
            + '<button type="button" data-act="close" data-id="' + esc(id) + '">Κλείσιμο <kbd>Alt W</kbd></button>'
            + '<button type="button" data-act="others" data-id="' + esc(id) + '"' + (state.tabs.length < 2 ? ' disabled' : '') + '>Κλείσιμο των άλλων</button>'
            + '<button type="button" data-act="right" data-id="' + esc(id) + '"' + (i >= state.tabs.length - 1 ? ' disabled' : '') + '>Κλείσιμο προς τα δεξιά</button>';
        openPop(h, x, y, false);
    }
    function allMenu(btn) {
        var r = btn.getBoundingClientRect();
        var locked = function (k) { return (P.lock || []).indexOf(k) !== -1; };
        var h = '<div class="at-pop-head">Ανοιχτές καρτέλες <span class="count">' + state.tabs.length + '/' + P.max_tabs + '</span></div><div class="at-pop-list">';
        state.tabs.forEach(function (t, i) {
            h += '<div class="at-pop-row' + (t.id === activeId ? ' is-active' : '') + '">'
                + '<button type="button" data-act="go" data-id="' + esc(t.id) + '"><span class="at-icon">' + (t.icon || '') + '</span><span class="at-pop-title">' + (t.pinned ? '📌 ' : '') + esc(t.title) + '</span>' + (i < 9 ? '<kbd>Alt ' + (i + 1) + '</kbd>' : '') + '</button>'
                + '<button type="button" class="at-pop-x" data-act="close" data-id="' + esc(t.id) + '" aria-label="Κλείσιμο">×</button></div>';
        });
        h += '</div>';
        if (state.tabs.length > 1) h += '<button type="button" data-act="others" data-id="' + esc(activeId) + '">Κλείσιμο όλων εκτός από την τρέχουσα</button>';
        h += '<hr><div class="at-pop-head">Άνοιγμα εγγραφών</div>';
        var opts = [['same', 'Στην ίδια καρτέλα'], ['app_tab', 'Σε νέα καρτέλα της εφαρμογής'], ['browser_tab', 'Σε νέα καρτέλα του browser']];
        opts.forEach(function (o) {
            h += '<label class="at-pop-radio"><input type="radio" name="at-record-open" value="' + o[0] + '"' + (P.record_open === o[0] ? ' checked' : '')
                + (locked('record_open') || !P.personal ? ' disabled' : '') + '> ' + o[1] + '</label>';
        });
        if (locked('record_open')) h += '<p class="at-pop-note">🔒 Ορίζεται από τον διαχειριστή.</p>';
        h += '<label class="at-pop-radio at-pop-switch"><input type="checkbox" data-act="toggle-tabs" checked' + (locked('tabs') || !P.personal ? ' disabled' : '') + '> Γραμμή καρτελών</label>';
        h += '<p class="at-pop-note">Alt + κλικ σε σύνδεσμο: νέα καρτέλα εφαρμογής · Ctrl/⌘ + κλικ: νέα καρτέλα browser</p>';
        if (P.adminUrl) h += '<a href="' + esc(P.adminUrl) + '">Ρυθμίσεις για οργανισμό, ρόλους, χρήστες →</a>';
        openPop(h, r.right, r.bottom + 6, true);
        btn.setAttribute('aria-expanded', 'true');
    }
    function savePersonal(body) {
        if (!P.saveUrl || !window.CRM) return Promise.resolve(null);
        return CRM.api(P.saveUrl, { method: 'POST', json: body }).then(function (res) {
            if (res && res.prefs) { var keep = { store: P.store }; P = Object.assign({}, res.prefs, keep); APP.navPrefs = P; }
            return res;
        }).catch(function (e) { if (window.toast) toast(e.message || 'Δεν αποθηκεύτηκε.', 'error'); return null; });
    }

    document.addEventListener('click', function (e) {
        if (pop && !pop.contains(e.target) && !(e.target.closest && e.target.closest('[data-tab-menu]'))) closePop();
        if (!pop || !pop.contains(e.target)) return;
        var b = e.target.closest('[data-act]');
        if (!b || b.disabled) return;
        var id = b.dataset.id, act = b.dataset.act, t = find(id);
        if (act === 'toggle-tabs') {
            savePersonal({ tabs: b.checked }).then(function (r) { if (r) { closePop(); render(); syncToggle(); toast(P.tabs ? 'Η γραμμή καρτελών ενεργοποιήθηκε.' : 'Η γραμμή καρτελών απενεργοποιήθηκε· την ξανανοίγετε από το μενού του χρήστη (επάνω δεξιά).', 'info'); } });
            return;
        }
        closePop();
        if (act === 'go') activate(id);
        else if (act === 'pin') togglePin(id);
        else if (act === 'dup') duplicate(id);
        else if (act === 'window' && t) window.open(t.url, '_blank', 'noopener');
        else if (act === 'copy' && t && navigator.clipboard) navigator.clipboard.writeText(location.origin + t.url).then(function () { toast('Ο σύνδεσμος αντιγράφηκε.', 'success'); });
        else if (act === 'close') close(id);
        else if (act === 'others') closeMany(function (x) { return x.id !== id && !x.pinned; });
        else if (act === 'right') { var i = idx(id); closeMany(function (x, j) { return j > i && !x.pinned; }); }
    });
    document.addEventListener('change', function (e) {
        if (!pop || !pop.contains(e.target) || e.target.name !== 'at-record-open') return;
        savePersonal({ record_open: e.target.value }).then(function (r) { if (r) toast('Οι εγγραφές θα ανοίγουν: ' + e.target.parentNode.textContent.trim().toLowerCase() + '.', 'success'); });
    });
    document.addEventListener('keydown', function (e) {
        if (pop && e.key === 'Escape') { closePop(); return; }
        if (!P.tabs || !e.altKey || e.ctrlKey || e.metaKey) return;
        if (/^[1-9]$/.test(e.key)) {
            var t = state.tabs[+e.key - 1];
            if (t) { e.preventDefault(); activate(t.id); }
        } else if (e.key === 'w' || e.key === 'W' || e.key === 'ς') {
            e.preventDefault();
            close(activeId);
        }
    });

    if (bar) {
        bar.addEventListener('click', function (e) {
            var x = e.target.closest('[data-tab-close]');
            if (x) { e.stopPropagation(); close(x.dataset.tabClose); return; }
            if (e.target.closest('[data-tab-new]')) { openInAppTab(P.home); return; }
            var m = e.target.closest('[data-tab-menu]');
            if (m) { e.stopPropagation(); if (pop) closePop(); else allMenu(m); return; }
            var t = e.target.closest('[data-tab]');
            if (t) activate(t.dataset.tab);
        });
        bar.addEventListener('auxclick', function (e) {
            var t = e.target.closest('[data-tab]');
            if (t && e.button === 1) { e.preventDefault(); close(t.dataset.tab); }
        });
        bar.addEventListener('mousedown', function (e) { if (e.button === 1 && e.target.closest('[data-tab]')) e.preventDefault(); });
        bar.addEventListener('contextmenu', function (e) {
            var t = e.target.closest('[data-tab]');
            if (!t) return;
            e.preventDefault();
            tabMenu(t.dataset.tab, e.clientX, e.clientY);
        });
        bar.addEventListener('keydown', function (e) {
            var t = e.target.closest('[data-tab]');
            if (!t) return;
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); activate(t.dataset.tab); }
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                var tabs = Array.prototype.slice.call(bar.querySelectorAll('[data-tab]'));
                var n = tabs[tabs.indexOf(t) + (e.key === 'ArrowRight' ? 1 : -1)];
                if (n) n.focus();
            }
            if (e.key === 'Delete') close(t.dataset.tab);
            if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); var r = t.getBoundingClientRect(); tabMenu(t.dataset.tab, r.left, r.bottom + 4); }
        });
        // αναδιάταξη με drag & drop
        var dragId = null;
        bar.addEventListener('dragstart', function (e) {
            var t = e.target.closest('[data-tab]');
            if (!t) return;
            dragId = t.dataset.tab;
            t.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', dragId);
        });
        bar.addEventListener('dragover', function (e) {
            if (!dragId) return;
            e.preventDefault();
            bar.querySelectorAll('.drop-before').forEach(function (x) { x.classList.remove('drop-before'); });
            var t = e.target.closest('[data-tab]');
            if (t && t.dataset.tab !== dragId) t.classList.add('drop-before');
        });
        bar.addEventListener('drop', function (e) {
            if (!dragId) return;
            e.preventDefault();
            var t = e.target.closest('[data-tab]');
            var from = idx(dragId);
            if (from < 0) return;
            var moved = state.tabs.splice(from, 1)[0];
            var to = t ? idx(t.dataset.tab) : state.tabs.length;
            if (to < 0) to = state.tabs.length;
            var target = t ? find(t.dataset.tab) : null;
            if (target && target.pinned !== moved.pinned) moved.pinned = target.pinned;
            state.tabs.splice(to, 0, moved);
            sortPinned();
            save();
            render();
        });
        bar.addEventListener('dragend', function () { dragId = null; render(); });
        // κύλιση της λωρίδας με τη ροδέλα
        bar.addEventListener('wheel', function (e) {
            var s = bar.querySelector('.at-strip');
            if (s && Math.abs(e.deltaY) > Math.abs(e.deltaX) && s.scrollWidth > s.clientWidth) { s.scrollLeft += e.deltaY; e.preventDefault(); }
        }, { passive: false });
    }

    // συγχρονισμός με άλλα παράθυρα του ίδιου χρήστη
    window.addEventListener('storage', function (e) {
        if (e.key !== P.store) return;
        var s = load();
        if (!s.tabs.some(function (t) { return t.id === activeId; })) {
            // η καρτέλα μας έκλεισε από άλλο παράθυρο: την ξανακρατάμε
            var me = find(activeId);
            if (me) s.tabs.push(me);
        }
        state = s;
        render();
    });

    // ------------------------------------------------------------ σύνδεσμοι προς εγγραφές
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.target || a.hasAttribute('download') || a.hasAttribute('data-no-tab')) return;
        if (!a.closest('.content') || a.closest('[data-app-tabs], .at-pop, .dropdown-menu, .pagination')) return;
        var url = a.getAttribute('href');
        if (!url || url.charAt(0) === '#' || /^(mailto|tel|javascript):/i.test(url)) return;
        var p = path(a.href);
        if (new URL(a.href, location.href).origin !== location.origin) return;
        if (!RECORD_RE.test(p) || NOT_RECORD_RE.test(p)) return;
        if (e.ctrlKey || e.metaKey || e.shiftKey) return; // ο browser ξέρει τι να κάνει
        // ίδια εγγραφή με διαφορετικό #: απλή μετακίνηση μέσα στη σελίδα
        if (p.split('#')[0] === here().split('#')[0]) return;
        var mode = e.altKey ? 'app_tab' : P.record_open;
        if (mode === 'browser_tab') { e.preventDefault(); window.open(a.href, '_blank', 'noopener'); return; }
        if (mode === 'app_tab' && P.tabs) { e.preventDefault(); openInAppTab(p); }
    }, true);

    // Ενεργοποίηση/απενεργοποίηση από το μενού χρήστη (ορατό και όταν η γραμμή είναι κρυφή)
    function syncToggle() {
        document.querySelectorAll('[data-app-tabs-toggle]').forEach(function (b) {
            var locked = (P.lock || []).indexOf('tabs') !== -1 || !P.personal;
            b.hidden = locked;
            var l = b.querySelector('[data-label]');
            if (l) l.textContent = P.tabs ? 'Απόκρυψη καρτελών εφαρμογής' : 'Εμφάνιση καρτελών εφαρμογής';
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-app-tabs-toggle]');
        if (!b) return;
        e.preventDefault();
        var on = !P.tabs;
        savePersonal({ tabs: on }).then(function (r) {
            if (!r) return;
            if (on && !find(activeId)) { var t = { id: uid(), url: here(), title: pageTitle(), icon: pageIcon(here()), used: Date.now() }; state.tabs.push(t); activeId = t.id; sessionStorage.setItem(ACTIVE_KEY, activeId); save(); }
            render(); syncToggle();
            toast(on ? 'Η γραμμή καρτελών ενεργοποιήθηκε.' : 'Η γραμμή καρτελών απενεργοποιήθηκε.', 'success');
        });
    });
    syncToggle();

    // Εκθέτουμε API για άλλα modules (π.χ. «άνοιγμα σε νέα καρτέλα» από μενού)
    window.SoftifyTabs = { open: openInAppTab, close: close, state: function () { return state; } };
    render();
})();
