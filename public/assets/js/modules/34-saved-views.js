/* =====================================================================
   Αποθηκευμένες προβολές λίστας (γραμμή πάνω από κάθε λίστα)
   Καρτέλες, μενού όλων των προβολών με αναζήτηση, νέα / αποθήκευση / επαναφορά,
   ρυθμίσεις προβολής (όνομα, εικονίδιο, χρώμα, κοινοποίηση, κλείδωμα, προεπιλογή), σειρά με σύρσιμο.
   ===================================================================== */
(() => {
    'use strict';
    const bar = document.querySelector('[data-sv]');
    if (!bar || !window.CRM) return;
    const { api, esc, toast } = window.CRM;
    const $ = (s, r = bar) => r.querySelector(s);
    const $$ = (s, r = bar) => Array.from(r.querySelectorAll(s));
    const base = bar.dataset.base;
    const active = Number(bar.dataset.active || 0);
    const canShare = bar.dataset.canShare === '1';
    let data = { views: [], roles: [], icons: [], colors: [] };
    try { data = JSON.parse($('[data-sv-data]').textContent); } catch (e) { /* κενό */ }
    const byId = (id) => data.views.find((v) => v.id === Number(id));
    const go = (url) => { window.location.href = url; };
    const fail = (err, msg) => toast((err && err.message) || msg, 'error');
    const svg = (d, s = 14) => `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
    const ICON_SVG = {};
    // τα εικονίδια της επιλογής εικονιδίου έρχονται από το DOM (span[data-icon]) για να μην επαναλαμβάνονται εδώ
    const tpl = bar.querySelector('template[data-sv-icons]');
    if (tpl) Array.from(tpl.content.querySelectorAll('[data-icon]')).forEach((el) => { ICON_SVG[el.dataset.icon] = el.innerHTML; });

    // Η ενεργή προβολή ταξιδεύει με τις φόρμες φίλτρων (αλλιώς η υποβολή θα έχανε την προβολή)
    document.querySelectorAll('form.toolbar[method="get"], form.toolbar:not([method])').forEach((form) => {
        if (form.querySelector('input[name="sv"]')) return;
        const h = document.createElement('input');
        h.type = 'hidden'; h.name = 'sv'; h.value = String(active);
        form.appendChild(h);
    });
    // Κάθε σύνδεσμος προς την ίδια λίστα (καθαρισμός, διάταξη, ταξινόμηση, σελίδες) κρατά την ενεργή προβολή
    const listPath = new URL(bar.dataset.listUrl, location.href).pathname;
    const fixLinks = () => document.querySelectorAll('main a[href]').forEach((a) => {
        if (a.closest('[data-sv]')) return;
        let u;
        try { u = new URL(a.href, location.href); } catch (e) { return; }
        if (u.origin !== location.origin || u.pathname !== listPath || u.searchParams.has('sv')) return;
        u.searchParams.set('sv', String(active));
        a.href = u.toString();
    });
    fixLinks();
    setTimeout(fixLinks, 0);

    // ------------------------------------------------------------------ μενού προβολών
    const menuBtn = $('[data-sv-menu]');
    const pop = $('[data-sv-pop]');
    const q = $('[data-sv-q]');
    const openMenu = (on) => {
        pop.hidden = !on;
        menuBtn.setAttribute('aria-expanded', on ? 'true' : 'false');
        bar.classList.toggle('is-open', on);
        if (on) { q.value = ''; filter(); setTimeout(() => q.focus(), 0); }
    };
    menuBtn.addEventListener('click', (e) => { e.stopPropagation(); openMenu(pop.hidden); });
    document.addEventListener('click', (e) => {
        if (!pop.hidden && !e.target.closest('[data-sv-pop]') && !e.target.closest('.sv-actions-menu')) openMenu(false);
        if (!e.target.closest('.sv-actions-menu') && !e.target.closest('[data-sv-actions]')) closeActions();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (document.querySelector('.sv-actions-menu')) { closeActions(); return; }
        if (!pop.hidden) { openMenu(false); menuBtn.focus(); }
    });
    function filter() {
        const t = q.value.trim().toLowerCase();
        let any = false;
        $$('[data-sv-group]').forEach((g) => {
            let n = 0;
            $$('[data-sv-row]', g).forEach((r) => { const ok = !t || r.dataset.search.includes(t); r.hidden = !ok; if (ok) n++; });
            g.hidden = !n;
            any = any || n > 0;
        });
        const none = $('[data-sv-none]');
        if (none) none.hidden = any || !data.views.length;
    }
    q.addEventListener('input', filter);
    q.addEventListener('keydown', (e) => {
        const rows = $$('[data-sv-row]:not([hidden]) .sv-row-main');
        if (e.key === 'Enter' && rows[0]) { e.preventDefault(); go(rows[0].href); }
        if (e.key === 'ArrowDown' && rows[0]) { e.preventDefault(); rows[0].focus(); }
    });
    pop.addEventListener('keydown', (e) => {
        if (!['ArrowDown', 'ArrowUp'].includes(e.key) || e.target === q) return;
        const rows = $$('[data-sv-row]:not([hidden]) .sv-row-main');
        const i = rows.indexOf(e.target);
        if (i < 0) return;
        e.preventDefault();
        const next = rows[i + (e.key === 'ArrowDown' ? 1 : -1)];
        (next || (e.key === 'ArrowUp' ? q : rows[i])).focus();
    });

    // ------------------------------------------------------------------ καρφίτσωμα
    bar.addEventListener('click', async (e) => {
        const pin = e.target.closest('[data-sv-pin]');
        if (pin) {
            e.preventDefault();
            try {
                const r = await api(`${base}/${pin.dataset.svPin}/pin`, { method: 'POST', json: {} });
                toast(r.pinned ? 'Η προβολή μπήκε στις καρτέλες.' : 'Η προβολή βγήκε από τις καρτέλες.', 'success');
                setTimeout(() => location.reload(), 350);
            } catch (err) { fail(err, 'Δεν έγινε η αλλαγή.'); }
            return;
        }
        const act = e.target.closest('[data-sv-actions]');
        if (act) { e.preventDefault(); e.stopPropagation(); showActions(act, byId(act.dataset.svActions)); return; }
        if (e.target.closest('[data-sv-new]')) { e.preventDefault(); openMenu(false); dialog(null); return; }
        const ed = e.target.closest('[data-sv-edit]');
        if (ed) { e.preventDefault(); dialog(byId(ed.dataset.svEdit)); return; }
        const sv = e.target.closest('[data-sv-save]');
        if (sv) {
            e.preventDefault();
            sv.disabled = true;
            try {
                const r = await api(`${base}/${sv.dataset.svSave}/save`, { method: 'POST', json: { qs: location.search } });
                toast('Η προβολή αποθηκεύτηκε.', 'success');
                go(r.url);
            } catch (err) { sv.disabled = false; fail(err, 'Η προβολή δεν αποθηκεύτηκε.'); }
            return;
        }
        const rs = e.target.closest('[data-sv-reset]');
        if (rs) {
            e.preventDefault();
            try { const r = await api(`${base}/${rs.dataset.svReset}/reset`, { method: 'POST', json: {} }); go(r.url); } catch (err) { fail(err, 'Δεν έγινε επαναφορά.'); }
            return;
        }
        if (e.target.closest('[data-sv-link]')) {
            e.preventDefault();
            copy(location.href, 'Ο σύνδεσμος της προβολής αντιγράφηκε.');
        }
    });

    function copy(text, msg) {
        const done = () => toast(msg, 'success');
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, () => prompt('Αντιγραφή:', text));
        else { prompt('Αντιγραφή:', text); }
    }

    // ------------------------------------------------------------------ ενέργειες προβολής
    function closeActions() { document.querySelectorAll('.sv-actions-menu').forEach((m) => m.remove()); }
    function showActions(btn, v) {
        closeActions();
        if (!v) return;
        const items = [
            ['open', 'Άνοιγμα', '<polyline points="9 18 15 12 9 6"/>'],
            v.can_edit && ['edit', 'Ρυθμίσεις…', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>'],
            ['default', v.my_default ? 'Κατάργηση ως προεπιλογή μου' : 'Να ανοίγει πρώτη (προεπιλογή μου)', '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>'],
            ['duplicate', 'Αντιγραφή ως προσωπική', '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>'],
            ['link', 'Αντιγραφή συνδέσμου', '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'],
            v.can_edit && ['delete', 'Διαγραφή', '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'],
        ].filter(Boolean);
        const m = document.createElement('div');
        m.className = 'sv-actions-menu';
        m.setAttribute('role', 'menu');
        m.innerHTML = `<div class="sv-actions-head"><strong>${esc(v.name)}</strong><small>${esc(v.scope_label)}${v.owner ? ' · ' + esc(v.owner) : ''}</small></div>`
            + items.map(([k, l, d]) => `<button type="button" role="menuitem" data-a="${k}" class="${k === 'delete' ? 'is-danger' : ''}">${svg(d)}<span>${esc(l)}</span></button>`).join('');
        document.body.appendChild(m);
        const r = btn.getBoundingClientRect();
        const w = m.offsetWidth, h = m.offsetHeight;
        m.style.left = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w)) + 'px';
        m.style.top = (r.bottom + h + 8 > window.innerHeight ? Math.max(8, r.top - h - 4) : r.bottom + 4) + 'px';
        m.querySelector('button').focus();
        m.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-a]');
            if (!b) return;
            closeActions();
            const a = b.dataset.a;
            try {
                if (a === 'open') go(v.url);
                else if (a === 'edit') { openMenu(false); dialog(v); }
                else if (a === 'link') copy(new URL(v.url, location.href).toString(), 'Ο σύνδεσμος αντιγράφηκε.');
                else if (a === 'default') {
                    const res = await api(`${base}/${v.id}/default`, { method: 'POST', json: {} });
                    toast(res.default ? `Η «${v.name}» θα ανοίγει όταν μπαίνετε στη λίστα.` : 'Καταργήθηκε η προσωπική προεπιλογή.', 'success');
                    setTimeout(() => location.reload(), 400);
                } else if (a === 'duplicate') {
                    const res = await api(`${base}/${v.id}/duplicate`, { method: 'POST', json: {} });
                    go(res.url);
                } else if (a === 'delete') {
                    const shared = v.scope !== 'user' ? ' Είναι κοινή: θα χαθεί για όλους όσοι τη βλέπουν.' : '';
                    if (!window.confirm(`Διαγραφή της προβολής «${v.name}»;${shared}`)) return;
                    const res = await api(`${base}/${v.id}/delete`, { method: 'POST', json: {} });
                    toast('Η προβολή διαγράφηκε.', 'success');
                    go(v.id === active ? res.url : location.href);
                }
            } catch (err) { fail(err, 'Η ενέργεια δεν ολοκληρώθηκε.'); }
        });
        m.addEventListener('keydown', (e) => {
            const bs = Array.from(m.querySelectorAll('button'));
            const i = bs.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') { e.preventDefault(); bs[(i + 1) % bs.length].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); bs[(i - 1 + bs.length) % bs.length].focus(); }
            if (e.key === 'Escape') { closeActions(); btn.focus(); }
        });
    }

    // ------------------------------------------------------------------ διάλογος νέας / ρυθμίσεων προβολής
    function dialog(v) {
        const isNew = !v;
        const cur = v || {};
        const hasDates = /\d{4}-\d{2}-\d{2}/.test(decodeURIComponent(location.search));
        const scopeOpts = [['user', 'Προσωπική', 'Μόνο εγώ'], ...(canShare ? [['role', 'Ρόλου', 'Όσοι έχουν τον ρόλο'], ['tenant', 'Οργανισμού', 'Όλοι στον οργανισμό']] : [])];
        const scope = cur.scope || 'user';
        const iconOf = (k) => ICON_SVG[k] || svg('<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>', 16);
        const m = document.createElement('div');
        m.className = 'modal sv-modal';
        m.innerHTML = `
<form class="modal-box modal-form sv-form" novalidate>
  <div class="sv-form-head">
    <span class="sv-ico sv-ico-lg" data-preview style="--c:${esc(cur.color || data.colors[0])}">${iconOf(cur.icon || 'list')}</span>
    <div><h3>${isNew ? 'Νέα προβολή' : 'Ρυθμίσεις προβολής'}</h3>
    <p class="muted small">${isNew ? 'Αποθηκεύει τις τρέχουσες στήλες, φίλτρα, ταξινόμηση και διάταξη της λίστας.' : esc(cur.scope_label || '')}</p></div>
  </div>
  <div class="field"><label for="sv-name">Όνομα <span class="req">*</span></label>
    <input class="input" id="sv-name" name="name" maxlength="120" required value="${esc(cur.name || '')}" placeholder="π.χ. Ενεργοί πελάτες Αττικής"></div>
  <div class="field"><label for="sv-desc">Περιγραφή</label>
    <input class="input" id="sv-desc" name="description" maxlength="500" value="${esc(cur.description || '')}" placeholder="Προαιρετικά — εμφανίζεται στη λίστα προβολών"></div>
  <div class="sv-form-row">
    <div class="field"><span class="label">Εικονίδιο</span><div class="sv-icons" role="radiogroup" aria-label="Εικονίδιο">
      ${data.icons.map((k) => `<label class="sv-icon-opt" title="${esc(k)}"><input type="radio" name="icon" value="${esc(k)}"${(cur.icon || 'list') === k ? ' checked' : ''}><span>${iconOf(k)}</span></label>`).join('')}
    </div></div>
    <div class="field"><span class="label">Χρώμα</span><div class="sv-colors" role="radiogroup" aria-label="Χρώμα">
      ${data.colors.map((c, i) => `<label class="sv-color-opt" style="--c:${c}"><input type="radio" name="color" value="${c}"${(cur.color || data.colors[0]) === c || (!cur.color && i === 0) ? ' checked' : ''}><span></span></label>`).join('')}
    </div></div>
  </div>
  <div class="field"><span class="label">Ποιος τη βλέπει</span>
    <div class="sv-scopes">${scopeOpts.map(([k, l, d]) => `<label class="sv-scope-opt"><input type="radio" name="scope" value="${k}"${scope === k ? ' checked' : ''}><span><strong>${l}</strong><small>${d}</small></span></label>`).join('')}</div>
    ${!canShare ? '<p class="help">Για κοινές προβολές (ρόλου / οργανισμού) χρειάζεται δικαίωμα προσαρμογής CRM.</p>' : ''}
  </div>
  <div class="field" data-role-field hidden><label for="sv-role">Ρόλος</label>
    <select class="input" id="sv-role" name="role_id">${data.roles.map((r) => `<option value="${r.id}"${cur.scope === 'role' && cur.scope_id === r.id ? ' selected' : ''}>${esc(r.label)}</option>`).join('')}</select></div>
  <div class="sv-checks">
    <label class="check" data-shared-only><input type="checkbox" name="locked"${cur.locked ? ' checked' : ''}> <span><strong>Κλειδωμένη</strong> — οι χρήστες δεν αλλάζουν στήλες/φίλτρα· αποθηκεύουν αλλαγές μόνο ως νέα προβολή</span></label>
    <label class="check"><input type="checkbox" name="is_default"${cur.is_default ? ' checked' : ''}> <span><strong>Προεπιλογή</strong> — <span data-default-hint>ανοίγει όταν μπαίνω στη λίστα</span></span></label>
    ${isNew ? '<label class="check"><input type="checkbox" name="pin" checked> <span><strong>Καρτέλα</strong> — να φαίνεται ως καρτέλα πάνω από τη λίστα</span></label>' : ''}
    ${hasDates || cur.relative ? `<label class="check"><input type="checkbox" name="relative"${cur.relative ? ' checked' : ''}> <span><strong>Κυλιόμενες ημερομηνίες</strong> — οι ημερομηνίες των φίλτρων μετακινούνται με τη σημερινή (π.χ. «τελευταίες 30 ημέρες», «αυτός ο μήνας»)</span></label>` : ''}
  </div>
  <p class="sv-error" data-err hidden></p>
  <div class="modal-actions">
    <button type="button" class="btn btn-ghost" data-close>Άκυρο</button>
    <button class="btn btn-primary" data-submit>${isNew ? 'Αποθήκευση προβολής' : 'Αποθήκευση'}</button>
  </div>
</form>`;
        document.body.appendChild(m);
        const f = m.querySelector('form');
        const close = () => { m.remove(); document.removeEventListener('keydown', onKey); };
        const onKey = (e) => { if (e.key === 'Escape') close(); };
        document.addEventListener('keydown', onKey);
        m.addEventListener('click', (e) => { if (e.target === m || e.target.closest('[data-close]')) close(); });
        const sync = () => {
            const s = f.scope.value || 'user';
            f.querySelector('[data-role-field]').hidden = s !== 'role';
            const lock = f.querySelector('[data-shared-only]');
            lock.hidden = s === 'user';
            f.querySelector('[data-default-hint]').textContent = s === 'user' ? 'ανοίγει όταν μπαίνω στη λίστα' : s === 'role' ? 'ανοίγει για όλους του ρόλου (εκτός αν έχουν δική τους)' : 'ανοίγει για όλους (εκτός αν έχουν δική τους)';
            const pv = f.querySelector('[data-preview]');
            const ic = f.querySelector('input[name=icon]:checked');
            const co = f.querySelector('input[name=color]:checked');
            if (ic) pv.innerHTML = iconOf(ic.value);
            if (co) pv.style.setProperty('--c', co.value);
        };
        f.addEventListener('change', sync);
        sync();
        setTimeout(() => f.name.focus(), 0);
        f.addEventListener('submit', async (e) => {
            e.preventDefault();
            const err = f.querySelector('[data-err]');
            const name = f.name.value.trim();
            if (!name) { err.textContent = 'Δώστε όνομα στην προβολή.'; err.hidden = false; f.name.focus(); return; }
            const body = {
                name, description: f.description.value.trim(),
                icon: (f.querySelector('input[name=icon]:checked') || {}).value || '',
                color: (f.querySelector('input[name=color]:checked') || {}).value || '',
                scope: f.scope.value || 'user', role_id: f.role_id ? Number(f.role_id.value) : 0,
                locked: !!(f.locked && f.locked.checked && f.scope.value !== 'user'),
                is_default: f.is_default.checked,
                relative: !!(f.relative && f.relative.checked),
            };
            if (isNew) { body.qs = location.search; body.sv = active; body.pin = f.pin ? f.pin.checked : true; }
            const btn = f.querySelector('[data-submit]');
            btn.disabled = true;
            try {
                const r = await api(isNew ? base : `${base}/${v.id}`, { method: 'POST', json: body });
                toast(isNew ? 'Η προβολή δημιουργήθηκε.' : 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'success');
                close();
                if (isNew) go(r.url); else location.reload();
            } catch (ex) {
                btn.disabled = false;
                err.textContent = ex.message || 'Δεν αποθηκεύτηκε.';
                err.hidden = false;
            }
        });
    }

    // ------------------------------------------------------------------ σειρά καρτελών με σύρσιμο
    const tabs = $('.sv-tabs');
    let dragEl = null;
    tabs.addEventListener('dragstart', (e) => {
        dragEl = e.target.closest('[data-sv-id]');
        if (!dragEl) return;
        dragEl.classList.add('is-drag');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', dragEl.dataset.svId); } catch (x) { /* IE */ }
    });
    tabs.addEventListener('dragover', (e) => {
        if (!dragEl) return;
        const over = e.target.closest('[data-sv-id]');
        if (!over || over === dragEl) return;
        e.preventDefault();
        const r = over.getBoundingClientRect();
        over.parentNode.insertBefore(dragEl, e.clientX < r.left + r.width / 2 ? over : over.nextSibling);
    });
    tabs.addEventListener('dragend', async () => {
        if (!dragEl) return;
        dragEl.classList.remove('is-drag');
        dragEl = null;
        const ids = $$('.sv-tab[data-sv-id]').map((t) => Number(t.dataset.svId));
        try { await api(`${base}/order`, { method: 'POST', json: { ids } }); } catch (err) { fail(err, 'Η σειρά δεν αποθηκεύτηκε.'); }
    });

    // Η ενεργή καρτέλα πάντα ορατή (κινητό: οριζόντια κύλιση)
    const act = $('.sv-tab.is-active');
    if (act && tabs.scrollWidth > tabs.clientWidth) act.scrollIntoView({ block: 'nearest', inline: 'center' });
})();

/* Σελίδα διαχείρισης προβολών */
(() => {
    'use strict';
    const box = document.querySelector('[data-sv-admin]');
    if (!box || !window.CRM) return;
    const { api, toast } = window.CRM;
    box.addEventListener('click', async (e) => {
        const del = e.target.closest('[data-sv-admin-delete]');
        const def = e.target.closest('[data-sv-admin-default]');
        try {
            if (del) {
                if (!window.confirm(`Διαγραφή της προβολής «${del.dataset.name}»;`)) return;
                await api(`${box.dataset.base}/${del.dataset.svAdminDelete}/delete`, { method: 'POST', json: {} });
                toast('Η προβολή διαγράφηκε.', 'success');
                setTimeout(() => location.reload(), 300);
            } else if (def) {
                await api(`${box.dataset.base}/${def.dataset.svAdminDefault}/scope-default`, { method: 'POST', json: {} });
                location.reload();
            }
        } catch (err) { toast((err && err.message) || 'Η ενέργεια δεν ολοκληρώθηκε.', 'error'); }
    });
})();
