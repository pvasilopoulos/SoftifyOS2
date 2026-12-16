/* =====================================================================
   Αρχική οθόνη: επεξεργασία widgets (σειρά, μέγεθος, ρυθμίσεις, προσθήκη)
   και αποθήκευση για χρήστη / ρόλο / οργανισμό.
   ===================================================================== */
(() => {
    'use strict';
    const base = (window.APP && window.APP.base) || '';
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toast = (m, t) => (window.CRM ? CRM.toast(m, t) : alert(m));
    const ask = (m) => (window.confirmDialog ? confirmDialog(m) : Promise.resolve(window.confirm(m)));

    // «Γρήγορες ενέργειες» → Δραστηριότητα: ανοίγει τη φόρμα νέας δραστηριότητας
    if (location.hash === '#new') {
        const open = $('[data-modal-open="#activity-modal"]');
        if (open) { history.replaceState(null, '', location.pathname + location.search); setTimeout(() => open.click(), 50); }
    }

    // μενού «Προσαρμογή»: κλείσιμο με κλικ έξω / Esc
    const menu = $('[data-dw-menu]');
    if (menu) {
        document.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') menu.open = false; });
    }

    const bar = $('[data-dw-editbar]');
    const grid = $('[data-dw-grid]');
    if (!bar || !grid || !window.CRM) return;

    const lib = JSON.parse($('[data-dw-library]').textContent || '{}');
    const W = lib.widgets || {};
    let dirty = false;
    const touch = () => { dirty = true; bar.classList.add('is-dirty'); };
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    const settingsOf = (el) => { try { return JSON.parse(el.dataset.settings || '{}') || {}; } catch (e) { return {}; } };
    const removeBlank = () => $$('.dw-blank', grid).forEach((b) => b.remove());

    // ------------------------------------------------ μέγεθος / σειρά / αφαίρεση
    grid.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-dw-size]');
        if (!sel) return;
        const card = sel.closest('[data-dw]');
        card.dataset.size = sel.value;
        card.style.setProperty('--span', sel.value);
        touch();
    });
    grid.addEventListener('click', async (e) => {
        const card = e.target.closest('[data-dw]');
        if (!card) return;
        if (e.target.closest('[data-dw-remove]')) {
            card.classList.add('is-leaving');
            setTimeout(() => card.remove(), 160);
            touch();
        } else if (e.target.closest('[data-dw-up]')) {
            const prev = card.previousElementSibling;
            if (prev) { grid.insertBefore(card, prev); touch(); card.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
        } else if (e.target.closest('[data-dw-down]')) {
            const next = card.nextElementSibling;
            if (next) { grid.insertBefore(next, card); touch(); card.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
        } else if (e.target.closest('[data-dw-settings]')) {
            openSettings(card);
        }
    });

    // ------------------------------------------------ drag & drop
    let dragged = null;
    grid.addEventListener('dragstart', (e) => {
        const card = e.target.closest('[data-dw]');
        if (!card) return;
        dragged = card;
        card.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', card.dataset.key);
    });
    grid.addEventListener('dragend', () => {
        if (dragged) dragged.classList.remove('is-dragging');
        $$('.is-drop-before, .is-drop-after', grid).forEach((c) => c.classList.remove('is-drop-before', 'is-drop-after'));
        dragged = null;
    });
    grid.addEventListener('dragover', (e) => {
        if (!dragged) return;
        e.preventDefault();
        const over = e.target.closest('[data-dw]');
        $$('.is-drop-before, .is-drop-after', grid).forEach((c) => c.classList.remove('is-drop-before', 'is-drop-after'));
        if (!over || over === dragged) return;
        const r = over.getBoundingClientRect();
        const after = (e.clientX - r.left) / r.width > 0.5 || e.clientY > r.bottom - 12;
        over.classList.add(after ? 'is-drop-after' : 'is-drop-before');
    });
    grid.addEventListener('drop', (e) => {
        if (!dragged) return;
        e.preventDefault();
        const over = e.target.closest('[data-dw]');
        if (over && over !== dragged) {
            grid.insertBefore(dragged, over.classList.contains('is-drop-after') ? over.nextSibling : over);
            touch();
        }
    });

    // ------------------------------------------------ παράθυρα
    function modal(html, cls = '') {
        const wrap = document.createElement('div');
        wrap.className = 'dw-modal';
        wrap.innerHTML = `<div class="dw-modal-box card ${cls}" role="dialog" aria-modal="true">${html}</div>`;
        document.body.appendChild(wrap);
        const close = () => { wrap.remove(); document.removeEventListener('keydown', onKey); };
        const onKey = (e) => { if (e.key === 'Escape') close(); };
        document.addEventListener('keydown', onKey);
        wrap.addEventListener('click', (e) => { if (e.target === wrap || e.target.closest('[data-close]')) close(); });
        setTimeout(() => $('input, select, textarea, button', wrap)?.focus(), 30);
        return { wrap, close };
    }

    async function render(key, settings) {
        return CRM.api(base + '/dashboard/widget', { method: 'POST', json: { key, settings } });
    }

    function cardHtml(key, size, settings, res) {
        const w = W[key] || {};
        const sizes = Object.entries(lib.sizes || {}).map(([v, l]) => `<option value="${v}"${+v === +size ? ' selected' : ''}>${esc(l)}</option>`).join('');
        const icon = w.svg || '';
        return `<section class="card dw dw--${esc(key)} is-new" data-dw data-key="${esc(key)}" data-size="${size}" style="--span:${size}" data-settings="${esc(JSON.stringify(settings || {}))}" draggable="true">
            <header class="dw-head"><span class="dw-grip" aria-hidden="true">⋮⋮</span><span class="dw-icon">${icon}</span><h3 data-dw-title>${esc(res.title || w.label || key)}</h3>
            <div class="dw-tools"><select data-dw-size aria-label="Μέγεθος" title="Πλάτος">${sizes}</select>
            <button type="button" class="btn-icon" data-dw-up title="Μετακίνηση πάνω" aria-label="Μετακίνηση πάνω">↑</button>
            <button type="button" class="btn-icon" data-dw-down title="Μετακίνηση κάτω" aria-label="Μετακίνηση κάτω">↓</button>
            <button type="button" class="btn-icon" data-dw-settings title="Ρυθμίσεις" aria-label="Ρυθμίσεις">⚙</button>
            <button type="button" class="btn-icon" data-dw-remove title="Αφαίρεση" aria-label="Αφαίρεση">✕</button></div></header>
            <div class="dw-body" data-dw-body>${res.html}</div></section>`;
    }

    // ------------------------------------------------ βιβλιοθήκη widgets
    $('[data-dw-add]', bar).addEventListener('click', () => {
        const used = new Set($$('[data-dw]', grid).map((c) => c.dataset.key));
        const cats = lib.categories || {};
        const groups = Object.keys(cats).map((c) => {
            const items = Object.entries(W).filter(([, w]) => w.category === c);
            if (!items.length) return '';
            return `<section class="dw-lib-group"><h4>${esc(cats[c])}</h4><div class="dw-lib-grid">${items.map(([k, w]) => `
                <button type="button" class="dw-lib-item" data-dw-pick="${esc(k)}" data-search="${esc((w.label + ' ' + w.description).toLowerCase())}">
                    <span class="dw-lib-icon" data-dw-lib-icon="${esc(k)}">${w.svg || ''}</span>
                    <span class="dw-lib-text"><strong>${esc(w.label)}</strong><small>${esc(w.description)}</small>
                    ${used.has(k) ? '<em class="dw-lib-used">Υπάρχει ήδη</em>' : ''}${w.restricted ? '<em class="dw-lib-restricted" title="Εσείς δεν το βλέπετε· θα εμφανιστεί σε όσους έχουν δικαίωμα">Χωρίς δικαίωμα για εσάς</em>' : ''}</span>
                </button>`).join('')}</div></section>`;
        }).join('');
        const m = modal(`<div class="dw-modal-head"><h3>Προσθήκη widget</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>
            <input type="search" class="input dw-lib-search" placeholder="Αναζήτηση widget…" data-dw-lib-search>
            <div class="dw-lib">${groups}</div>`, 'dw-modal-wide');
        $('[data-dw-lib-search]', m.wrap).addEventListener('input', (e) => {
            const q = e.target.value.trim().toLowerCase();
            $$('.dw-lib-item', m.wrap).forEach((b) => { b.hidden = q && !b.dataset.search.includes(q); });
            $$('.dw-lib-group', m.wrap).forEach((g) => { g.hidden = !$$('.dw-lib-item', g).some((b) => !b.hidden); });
        });
        m.wrap.addEventListener('click', async (e) => {
            const pick = e.target.closest('[data-dw-pick]');
            if (!pick) return;
            const key = pick.dataset.dwPick;
            pick.disabled = true;
            try {
                const res = await render(key, {});
                removeBlank();
                grid.insertAdjacentHTML('beforeend', cardHtml(key, W[key].size || 6, res.settings, res));
                const card = grid.lastElementChild;
                if ($('[data-chart]', card)) $('[data-chart]', card).insertAdjacentHTML('beforebegin', '<p class="muted small">Το γράφημα εμφανίζεται μετά την αποθήκευση.</p>');
                m.close();
                card.scrollIntoView({ block: 'center', behavior: 'smooth' });
                touch();
                if (Object.keys(W[key].settings || {}).length) openSettings(card);
            } catch (err) { toast(err.message, 'error'); pick.disabled = false; }
        });
    });

    // ------------------------------------------------ ρυθμίσεις widget
    function field(name, s, val) {
        const v = val ?? s.default;
        const id = 'dw-f-' + name;
        if (s.type === 'select') {
            return `<label for="${id}">${esc(s.label)}</label><select class="input" id="${id}" name="${esc(name)}">${Object.entries(s.extra).map(([k, l]) => `<option value="${esc(k)}"${String(k) === String(v) ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
        }
        if (s.type === 'number') {
            return `<label for="${id}">${esc(s.label)}</label><input class="input" type="number" id="${id}" name="${esc(name)}" min="${s.extra[0]}" max="${s.extra[1]}" value="${esc(v)}">`;
        }
        if (s.type === 'textarea') {
            return `<label for="${id}">${esc(s.label)}</label><textarea class="input" rows="5" id="${id}" name="${esc(name)}" maxlength="${s.extra}">${esc(v)}</textarea>`;
        }
        return `<label for="${id}">${esc(s.label)}</label><input class="input" id="${id}" name="${esc(name)}" maxlength="${s.extra}" value="${esc(v)}">`;
    }

    function openSettings(card) {
        const key = card.dataset.key;
        const w = W[key] || { label: key, settings: {} };
        const cur = settingsOf(card);
        const fields = Object.entries(w.settings || {}).map(([k, s]) => `<div class="dw-field">${field(k, s, cur[k])}</div>`).join('');
        const m = modal(`<form data-dw-settings-form>
            <div class="dw-modal-head"><h3>${esc(w.label)}</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>
            <p class="muted small">${esc(w.description || '')}</p>
            <div class="dw-field"><label for="dw-f-title">Τίτλος</label><input class="input" id="dw-f-title" name="title" maxlength="60" placeholder="${esc(w.label)}" value="${esc(cur.title || '')}"></div>
            ${fields}
            <div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Εφαρμογή</button></div>
        </form>`);
        $('form', m.wrap).addEventListener('submit', async (e) => {
            e.preventDefault();
            const settings = Object.fromEntries(new FormData(e.target).entries());
            const btn = $('.btn-primary', e.target);
            btn.disabled = true;
            try {
                const res = await render(key, settings);
                card.dataset.settings = JSON.stringify(res.settings || {});
                $('[data-dw-title]', card).textContent = res.title;
                $('[data-dw-body]', card).innerHTML = res.html;
                touch();
                m.close();
            } catch (err) { toast(err.message, 'error'); btn.disabled = false; }
        });
    }

    // ------------------------------------------------ αποθήκευση / επαναφορά
    const payload = () => ({
        scope: bar.dataset.scope,
        scope_id: +bar.dataset.scopeId || 0,
        locked: !!$('[data-dw-locked]', bar)?.checked,
        widgets: $$('[data-dw]', grid).map((c) => ({ key: c.dataset.key, size: +c.dataset.size, settings: settingsOf(c) })),
    });
    $('[data-dw-locked]', bar)?.addEventListener('change', touch);

    $('[data-dw-save]', bar).addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        try {
            const res = await CRM.api(base + '/dashboard/layout', { method: 'POST', json: payload() });
            dirty = false;
            toast(res.message || 'Αποθηκεύτηκε', 'success');
            setTimeout(() => { location.href = base + '/'; }, 400);
        } catch (err) { toast(err.message, 'error'); btn.disabled = false; }
    });

    $('[data-dw-reset]', bar)?.addEventListener('click', async () => {
        const msg = bar.dataset.scope === 'user'
            ? 'Να διαγραφεί η δική σας διάταξη; Θα βλέπετε τη διάταξη του ρόλου ή του οργανισμού.'
            : 'Να διαγραφεί αυτή η διάταξη; Θα ισχύει η επόμενη στη σειρά (οργανισμός ή προεπιλογή).';
        if (!(await ask(msg))) return;
        try {
            await CRM.api(base + '/dashboard/layout/reset', { method: 'POST', json: { scope: bar.dataset.scope, scope_id: +bar.dataset.scopeId || 0 } });
            dirty = false;
            location.href = base + '/';
        } catch (err) { toast(err.message, 'error'); }
    });
})();
