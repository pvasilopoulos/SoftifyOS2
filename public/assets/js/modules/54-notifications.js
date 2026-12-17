/* =====================================================================
   Ειδοποιήσεις: κουδούνι στην πάνω μπάρα (όλες οι σελίδες), σελίδα /notifications,
   ρυθμίσεις χρήστη (άδεια browser, δοκιμή) και φόρμα ανακοινώσεων του οργανισμού.
   ===================================================================== */
(() => {
    'use strict';
    const root = document.querySelector('[data-ntf]');
    if (!root || !window.CRM) return;
    const { api, esc } = window.CRM;
    const APP = window.APP || { base: '' };
    const U = (p) => (APP.base || '') + p;
    const uid = root.dataset.ntfUser;
    const APP_ICON = document.querySelector('link[rel="icon"]')?.href || undefined;

    // ------------------------------------------------------------------ βοηθητικά
    const ICONS = {};
    root.querySelectorAll('[data-ntf-icons] [data-i]').forEach((s) => { ICONS[s.dataset.i] = s.innerHTML; });
    const ic = (n) => ICONS[n] || ICONS.bell || '';

    function ago(iso) {
        const d = new Date(iso);
        const s = Math.max(0, (Date.now() - d.getTime()) / 1000);
        if (s < 60) return 'τώρα';
        if (s < 3600) return `πριν ${Math.floor(s / 60)}′`;
        if (s < 86400) return `πριν ${Math.floor(s / 3600)} ώρ.`;
        const y = new Date(); y.setDate(y.getDate() - 1);
        const hm = d.toLocaleTimeString('el-GR', { hour: '2-digit', minute: '2-digit' });
        if (d.toDateString() === y.toDateString()) return `χθες ${hm}`;
        return d.toLocaleDateString('el-GR', { day: 'numeric', month: 'short' }) + ' ' + hm;
    }
    function dayLabel(iso) {
        const d = new Date(iso);
        const t = new Date();
        const y = new Date(); y.setDate(t.getDate() - 1);
        if (d.toDateString() === t.toDateString()) return 'Σήμερα';
        if (d.toDateString() === y.toDateString()) return 'Χθες';
        return d.toLocaleDateString('el-GR', { weekday: 'long', day: 'numeric', month: 'long' });
    }

    /** Μία ειδοποίηση· opts.select = checkbox επιλογής (σελίδα) */
    function itemHtml(n, opts = {}) {
        const cls = ['ntf-item', n.read ? '' : 'unread', n.priority ? 'high' : '', n.url ? 'link' : ''].join(' ');
        const avatar = n.actor
            ? `<span class="ntf-av" style="background:${esc(n.actor.color)}" title="${esc(n.actor.name)}">${esc(n.actor.initials)}</span>`
            : '';
        const acts = n.archived
            ? `<button type="button" data-ntf-act="restore" title="Επαναφορά" aria-label="Επαναφορά">${ic('refresh')}</button>
               <button type="button" data-ntf-act="delete" title="Οριστική διαγραφή" aria-label="Οριστική διαγραφή">${ic('trash')}</button>`
            : `<button type="button" data-ntf-act="${n.read ? 'unread' : 'read'}" title="${n.read ? 'Σήμανση ως αδιάβαστης' : 'Σήμανση ως αναγνωσμένης'}" aria-label="${n.read ? 'Σήμανση ως αδιάβαστης' : 'Σήμανση ως αναγνωσμένης'}">${ic(n.read ? 'eye' : 'check')}</button>
               <button type="button" data-ntf-act="archive" title="Αρχειοθέτηση" aria-label="Αρχειοθέτηση">${ic('archive')}</button>`;
        return `<div class="${cls}" data-id="${n.id}" data-url="${esc(n.url || '')}" ${n.url ? 'role="link" tabindex="0"' : ''}>
            ${opts.select ? `<label class="ntf-sel" title="Επιλογή"><input type="checkbox" data-ntf-pick value="${n.id}" aria-label="Επιλογή"></label>` : ''}
            <span class="ntf-ic ntf-c-${esc(n.category)}">${ic(n.icon)}${avatar}</span>
            <div class="ntf-main">
                <span class="ntf-title">${n.priority ? '<b class="ntf-prio" title="Σημαντική">!</b>' : ''}${esc(n.title)}</span>
                ${n.body ? `<p class="ntf-body">${esc(n.body)}</p>` : ''}
                <small class="ntf-meta">${esc(n.category_label)} · <time datetime="${esc(n.created)}" title="${esc(new Date(n.created).toLocaleString('el-GR'))}">${ago(n.created)}</time></small>
            </div>
            <div class="ntf-acts">${acts}</div>
            ${n.read ? '' : '<span class="ntf-dot" aria-label="Αδιάβαστη"></span>'}
        </div>`;
    }

    const mark = (op, ids, extra = {}) => {
        const body = new URLSearchParams({ op, ...extra });
        if (ids === 'all') body.append('all', '1');
        else ids.forEach((id) => body.append('ids[]', id));
        return api(U('/notifications/mark'), { method: 'POST', body }).then((r) => { setBadge(r.unread); sync(); return r; });
    };

    // ------------------------------------------------------------------ μετρητής
    const badge = root.querySelector('[data-ntf-badge]');
    const baseTitle = document.title.replace(/^\(\d+\+?\)\s*/, '');
    function setBadge(n) {
        n = Number(n) || 0;
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.hidden = !n;
        root.querySelector('[data-ntf-toggle]').setAttribute('aria-label', n ? `Ειδοποιήσεις: ${n} αδιάβαστες` : 'Ειδοποιήσεις');
        const un = root.querySelector('[data-ntf-unread-n]');
        if (un) un.textContent = n ? `(${n > 99 ? '99+' : n})` : '';
        document.title = (n ? `(${n > 99 ? '99+' : n}) ` : '') + baseTitle;
    }

    // ------------------------------------------------------------------ πάνελ κουδουνιού
    const panel = root.querySelector('[data-ntf-panel]');
    const toggle = root.querySelector('[data-ntf-toggle]');
    const list = root.querySelector('[data-ntf-list]');
    let view = 'inbox';

    async function loadPanel() {
        if (!list.children.length) list.innerHTML = '<div class="ntf-empty"><span class="spinner"></span></div>';
        try {
            const r = await api(U(`/notifications/data?view=${view}&limit=15`));
            setBadge(r.unread);
            list.innerHTML = r.items.length
                ? r.items.map((n) => itemHtml(n)).join('')
                : `<div class="ntf-empty">${ic(view === 'unread' ? 'check' : 'bell-off')}<strong>${view === 'unread' ? 'Όλα διαβασμένα' : 'Καμία ειδοποίηση'}</strong><span>${view === 'unread' ? 'Δεν έχετε αδιάβαστες ειδοποιήσεις.' : 'Εδώ θα εμφανίζονται αναθέσεις, υπενθυμίσεις και ανακοινώσεις.'}</span></div>`;
        } catch (e) {
            list.innerHTML = `<div class="ntf-empty">${ic('alert')}<span>${esc(e.message)}</span></div>`;
        }
    }
    function openPanel(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        root.classList.toggle('open', open);
        if (open) loadPanel();
    }
    toggle.addEventListener('click', (e) => { e.stopPropagation(); openPanel(panel.hidden); });
    document.addEventListener('click', (e) => { if (!panel.hidden && !root.contains(e.target)) openPanel(false); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden) { openPanel(false); toggle.focus(); } });
    panel.querySelectorAll('[data-ntf-view]').forEach((b) => b.addEventListener('click', () => {
        panel.querySelectorAll('[data-ntf-view]').forEach((x) => x.classList.toggle('active', x === b));
        view = b.dataset.ntfView;
        list.innerHTML = '';
        loadPanel();
    }));
    panel.querySelector('[data-ntf-readall]').addEventListener('click', () => mark('read', 'all').then(loadPanel).catch((e) => window.CRM.toast(e.message, 'error')));

    /** Κλικ σε ειδοποίηση ή σε ενέργειά της (κοινό για πάνελ και σελίδα) */
    function wireList(container, after) {
        const open = async (item) => {
            const url = item.dataset.url;
            if (item.classList.contains('unread')) await mark('read', [item.dataset.id]).catch(() => {});
            if (url) window.location.href = url;
            else after();
        };
        container.addEventListener('click', (e) => {
            const item = e.target.closest('.ntf-item');
            if (!item || e.target.closest('.ntf-sel')) return;
            const act = e.target.closest('[data-ntf-act]');
            if (act) {
                e.stopPropagation();
                const op = act.dataset.ntfAct;
                const go = () => mark(op, [item.dataset.id]).then(after).catch((er) => window.CRM.toast(er.message, 'error'));
                if (op === 'delete') window.confirmDialog('Να διαγραφεί οριστικά η ειδοποίηση;').then((ok) => ok && go());
                else go();
                return;
            }
            open(item);
        });
        container.addEventListener('keydown', (e) => {
            const item = e.target.closest('.ntf-item');
            if (item && e.target === item && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); open(item); }
        });
    }
    wireList(list, loadPanel);

    // ------------------------------------------------------------------ polling, browser notifications, ήχος
    const LS = `softify.ntf.${uid}`;
    let maxId = -1; // -1 = πρώτο poll: μόνο μετρητής, χωρίς «νέες»
    let timer = null;
    let failures = 0;

    function beep() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            const ctx = new Ctx();
            const o = ctx.createOscillator();
            const g = ctx.createGain();
            o.type = 'sine';
            o.frequency.setValueAtTime(880, ctx.currentTime);
            o.frequency.setValueAtTime(1320, ctx.currentTime + 0.09);
            g.gain.setValueAtTime(0.0001, ctx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.12, ctx.currentTime + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.32);
            o.connect(g).connect(ctx.destination);
            o.start();
            o.stop(ctx.currentTime + 0.34);
            o.onended = () => ctx.close();
        } catch (e) { /* χωρίς ήχο */ }
    }

    /** Μόνο μία καρτέλα ανακοινώνει κάθε νέα ειδοποίηση (ήχος/toast/browser) */
    function claim(id) {
        try {
            const last = Number(localStorage.getItem(LS + '.announced') || 0);
            if (id <= last) return false;
            localStorage.setItem(LS + '.announced', String(id));
            return true;
        } catch (e) { return true; }
    }

    function announce(fresh, r) {
        const top = fresh.reduce((m, n) => Math.max(m, n.id), 0);
        if (!top || !claim(top)) return;
        if (r.sound && !r.quiet) beep();
        fresh.slice(0, 3).reverse().forEach((n) => {
            if (n.browser && 'Notification' in window && Notification.permission === 'granted' && (document.hidden || !document.hasFocus())) {
                try {
                    const bn = new Notification(n.title, { body: n.body || n.category_label, tag: `softify-ntf-${n.id}`, icon: APP_ICON });
                    bn.onclick = () => { window.focus(); mark('read', [n.id]).finally(() => { if (n.url) window.location.href = n.url; }); bn.close(); };
                } catch (e) { /* ορισμένοι browsers θέλουν service worker */ }
            } else if (!document.hidden) {
                window.CRM.toast(n.title, n.priority ? 'warning' : 'info');
            }
        });
    }

    async function poll() {
        clearTimeout(timer);
        try {
            const r = await api(U(`/notifications/poll?after=${maxId}`));
            failures = 0;
            setBadge(r.unread);
            if (maxId >= 0 && r.fresh.length) {
                announce(r.fresh, r);
                if (!panel.hidden) loadPanel();
                document.dispatchEvent(new CustomEvent('ntf:fresh', { detail: r.fresh }));
            }
            maxId = Math.max(maxId, r.max_id);
        } catch (e) {
            failures++;
        }
        const base = document.hidden ? 60000 : 30000;
        timer = setTimeout(poll, Math.min(base * Math.pow(2, Math.min(failures, 4)), 600000));
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    // Άλλη καρτέλα άλλαξε κάτι (π.χ. «όλα αναγνωσμένα»): ενημέρωση μετρητή
    window.addEventListener('storage', (e) => { if (e.key === LS + '.sync') poll(); });
    const sync = () => { try { localStorage.setItem(LS + '.sync', String(Date.now())); } catch (e) { /* */ } };
    const origMark = mark;
    poll();

    // ------------------------------------------------------------------ σελίδα /notifications
    const page = document.querySelector('[data-ntf-page]');
    if (page) {
        const plist = page.querySelector('[data-ntf-plist]');
        const more = page.querySelector('[data-ntf-more]');
        const q = page.querySelector('[data-ntf-q]');
        const selAll = page.querySelector('[data-ntf-selall]');
        const selInfo = page.querySelector('[data-ntf-selinfo]');
        const st = { view: 'inbox', category: '', q: '', before: 0, loading: false };
        const params = new URLSearchParams(location.search);
        if (params.get('category')) st.category = params.get('category');
        if (['unread', 'archived'].includes(params.get('view'))) st.view = params.get('view');

        const picked = () => Array.from(plist.querySelectorAll('[data-ntf-pick]:checked')).map((c) => c.value);
        function refreshBulk() {
            const n = picked().length;
            page.classList.toggle('has-sel', n > 0);
            selInfo.textContent = n ? `${n} επιλεγμένες` : 'Επιλογή όλων';
            const all = plist.querySelectorAll('[data-ntf-pick]');
            selAll.checked = n > 0 && n === all.length;
            selAll.indeterminate = n > 0 && n < all.length;
            page.querySelectorAll('[data-ntf-bulk]').forEach((b) => { b.hidden = !n || !b.dataset.for.split(' ').includes(st.view); });
            page.querySelector('[data-ntf-page-readall]').hidden = n > 0 || st.view === 'archived';
        }
        function setCounts(c) {
            let total = 0;
            page.querySelectorAll('[data-ntf-count]').forEach((el) => {
                const k = el.dataset.ntfCount;
                if (k) { el.textContent = c[k] || ''; total += c[k] || 0; }
            });
            page.querySelector('[data-ntf-count=""]').textContent = total || '';
        }
        function syncUi() {
            page.querySelectorAll('[data-ntf-cat]').forEach((b) => b.classList.toggle('active', b.dataset.ntfCat === st.category));
            page.querySelectorAll('[data-ntf-pview]').forEach((b) => b.classList.toggle('active', b.dataset.ntfPview === st.view));
            const u = new URL(location.href);
            st.category ? u.searchParams.set('category', st.category) : u.searchParams.delete('category');
            st.view !== 'inbox' ? u.searchParams.set('view', st.view) : u.searchParams.delete('view');
            history.replaceState(null, '', u);
        }

        async function load(append = false) {
            if (st.loading) return;
            st.loading = true;
            if (!append) { st.before = 0; plist.innerHTML = '<div class="ntf-empty"><span class="spinner"></span></div>'; }
            try {
                const qs = new URLSearchParams({ view: st.view, category: st.category, q: st.q, before: st.before, limit: 30 });
                const r = await api(U('/notifications/data?' + qs));
                setBadge(r.unread);
                setCounts(r.counts || {});
                if (!append) plist.innerHTML = '';
                let lastDay = append ? plist.dataset.lastDay : '';
                const html = r.items.map((n) => {
                    const d = dayLabel(n.created);
                    const head = d !== lastDay ? `<h4 class="ntfp-day">${esc(d)}</h4>` : '';
                    lastDay = d;
                    return head + itemHtml(n, { select: true });
                }).join('');
                plist.insertAdjacentHTML('beforeend', html);
                plist.dataset.lastDay = lastDay || '';
                if (r.items.length) st.before = r.items[r.items.length - 1].id;
                more.hidden = !r.more;
                if (!plist.querySelector('.ntf-item')) {
                    const msg = st.q ? ['search', 'Δεν βρέθηκαν ειδοποιήσεις', 'Δοκιμάστε άλλη αναζήτηση.']
                        : st.view === 'archived' ? ['archive', 'Το αρχείο είναι άδειο', 'Οι ειδοποιήσεις που αρχειοθετείτε εμφανίζονται εδώ.']
                        : st.view === 'unread' ? ['check', 'Όλα διαβασμένα', 'Δεν έχετε αδιάβαστες ειδοποιήσεις.']
                        : ['bell-off', 'Καμία ειδοποίηση', 'Εδώ θα εμφανίζονται αναθέσεις, υπενθυμίσεις, αλλαγές στις εγγραφές σας και ανακοινώσεις.'];
                    plist.innerHTML = `<div class="ntf-empty big">${ic(msg[0])}<strong>${msg[1]}</strong><span>${msg[2]}</span></div>`;
                }
            } catch (e) {
                plist.innerHTML = `<div class="ntf-empty">${ic('alert')}<span>${esc(e.message)}</span></div>`;
            } finally {
                st.loading = false;
                refreshBulk();
            }
        }

        page.querySelectorAll('[data-ntf-cat]').forEach((b) => b.addEventListener('click', () => { st.category = b.dataset.ntfCat; syncUi(); load(); }));
        page.querySelectorAll('[data-ntf-pview]').forEach((b) => b.addEventListener('click', () => { st.view = b.dataset.ntfPview; syncUi(); load(); }));
        q.addEventListener('input', window.CRM.debounce(() => { st.q = q.value.trim(); load(); }, 300));
        more.addEventListener('click', () => load(true));
        plist.addEventListener('change', (e) => { if (e.target.matches('[data-ntf-pick]')) { e.target.closest('.ntf-item').classList.toggle('picked', e.target.checked); refreshBulk(); } });
        selAll.addEventListener('change', () => {
            plist.querySelectorAll('[data-ntf-pick]').forEach((c) => { c.checked = selAll.checked; c.closest('.ntf-item').classList.toggle('picked', c.checked); });
            refreshBulk();
        });
        page.querySelectorAll('[data-ntf-bulk]').forEach((b) => b.addEventListener('click', async () => {
            const ids = picked();
            if (!ids.length) return;
            if (b.dataset.ntfBulk === 'delete' && !(await window.confirmDialog(`Να διαγραφούν οριστικά ${ids.length} ειδοποιήσεις;`))) return;
            origMark(b.dataset.ntfBulk, ids).then(() => { sync(); load(); }).catch((e) => window.CRM.toast(e.message, 'error'));
        }));
        page.querySelector('[data-ntf-page-readall]').addEventListener('click', () => {
            origMark('read', 'all', st.category ? { category: st.category } : {}).then((r) => {
                window.CRM.toast(r.changed ? `Σημειώθηκαν ${r.changed} ως αναγνωσμένες.` : 'Δεν υπήρχαν αδιάβαστες.', 'success');
                sync(); load();
            }).catch((e) => window.CRM.toast(e.message, 'error'));
        });
        wireList(plist, () => { sync(); load(); });
        document.addEventListener('ntf:fresh', () => { if (!st.before || st.view !== 'archived') load(); });
        syncUi();
        load();
    }

    // ------------------------------------------------------------------ ρυθμίσεις χρήστη: άδεια browser
    const permCard = document.querySelector('[data-ntf-perm-card]');
    if (permCard) {
        const txt = permCard.querySelector('[data-ntf-perm-text]');
        const ask = permCard.querySelector('[data-ntf-perm-ask]');
        const render = () => {
            if (!('Notification' in window)) {
                txt.textContent = 'Ο browser σας δεν υποστηρίζει ειδοποιήσεις. Θα τις βλέπετε μόνο στο κουδούνι.';
                ask.hidden = true;
                return;
            }
            const p = Notification.permission;
            permCard.dataset.state = p;
            txt.textContent = p === 'granted'
                ? 'Ενεργές σε αυτόν τον browser. Εμφανίζονται όταν η εφαρμογή είναι ανοιχτή σε καρτέλα στο παρασκήνιο.'
                : p === 'denied'
                    ? 'Έχουν μπλοκαριστεί για αυτόν τον ιστότοπο. Ενεργοποιήστε τις από το εικονίδιο λουκέτου δίπλα στη διεύθυνση.'
                    : 'Δεν έχουν ενεργοποιηθεί σε αυτόν τον browser.';
            ask.hidden = p !== 'default';
        };
        render();
        ask.addEventListener('click', () => Notification.requestPermission().then(render));
        permCard.querySelector('[data-ntf-test]').addEventListener('click', () => {
            const sound = document.getElementById('ntf_sound');
            if (!sound || sound.checked) beep();
            if ('Notification' in window && Notification.permission === 'granted') {
                try { new Notification('Δοκιμαστική ειδοποίηση', { body: 'Έτσι θα εμφανίζονται οι ειδοποιήσεις του SoftifyOS.', tag: 'softify-ntf-test', icon: APP_ICON }); } catch (e) { /* */ }
            }
            window.CRM.toast('Δοκιμαστική ειδοποίηση: έτσι εμφανίζονται όσο βλέπετε την εφαρμογή.', 'info');
        });
    }

    // ------------------------------------------------------------------ ανακοινώσεις (οργανισμός)
    const annForm = document.querySelector('[data-ann-form]');
    if (annForm) {
        const title = annForm.querySelector('[data-ann-title]');
        const body = annForm.querySelector('[data-ann-body]');
        const pick = annForm.querySelector('[data-ann-pick]');
        const preview = () => {
            annForm.querySelector('[data-ann-ptitle]').textContent = title.value.trim() || 'Τίτλος ανακοίνωσης';
            annForm.querySelector('[data-ann-pbody]').textContent = body.value.trim();
            annForm.querySelector('[data-ann-count]').textContent = body.value.length;
        };
        const aud = () => {
            const some = annForm.querySelector('[data-ann-aud]:checked')?.value === 'some';
            pick.hidden = !some;
        };
        title.addEventListener('input', preview);
        body.addEventListener('input', preview);
        annForm.querySelectorAll('[data-ann-aud]').forEach((r) => r.addEventListener('change', aud));
        annForm.addEventListener('submit', (e) => {
            const some = annForm.querySelector('[data-ann-aud]:checked')?.value === 'some';
            if (some && !pick.querySelector('input:checked')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                window.CRM.toast('Επιλέξτε τουλάχιστον έναν ρόλο, ομάδα ή μέλος.', 'warning');
            }
        }, true);
        preview();
        aud();
    }
})();
