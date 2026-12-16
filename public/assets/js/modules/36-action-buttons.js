/* =====================================================================
   Κουμπιά ενεργειών
   1) Σελίδα εγγραφής: τα κουμπιά από το boot της διάταξης (B.actions) στην κεφαλίδα, στο μενού «Ενέργειες»
      και σε ενότητες διάταξης ([data-ab-slot]). Σύνδεσμοι/αντιγραφή στη σελίδα, τα υπόλοιπα στον server.
   2) Ρυθμίσεις → Κουμπιά ενεργειών: φόρμα (ενέργεια, πεδία, συνθήκες, μεταβλητές, προεπισκόπηση).
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, esc, toast } = window.CRM;
    const base = (window.APP && window.APP.base) || '';
    const iconSvg = (name) => {
        const t = document.querySelector(`template[data-rl-icons]`);
        const el = t && t.content.querySelector(`[data-icon="${CSS.escape(name || 'zap')}"]`);
        return el ? el.innerHTML : '';
    };

    // ------------------------------------------------------------------ 1) σελίδα εγγραφής
    const bootEl = document.querySelector('script[data-rl-boot]');
    let B = null;
    try { B = bootEl ? JSON.parse(bootEl.textContent) : null; } catch (e) { B = null; }
    const list = (B && B.actions) || [];

    const btnHtml = (a, cls = '') => {
        const inner = `${iconSvg(a.icon)}<span>${esc(a.name)}</span>`;
        const title = a.description ? ` title="${esc(a.description)}"` : '';
        const c = `btn btn-${esc(a.style || 'ghost')} ab-btn ${cls}`;
        if (a.url && !a.confirm) {
            return `<a class="${c}" href="${esc(a.url)}"${a.new_tab ? ' target="_blank" rel="noopener"' : ''}${title} data-ab-id="${a.id}">${inner}</a>`;
        }
        return `<button type="button" class="${c}"${title} data-ab-run="${a.id}">${inner}</button>`;
    };

    function dialog(html, onSubmit) {
        const wrap = document.createElement('div');
        wrap.className = 'ab-modal';
        wrap.innerHTML = `<form class="ab-modal-box card" role="dialog" aria-modal="true">${html}<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Εκτέλεση</button></div></form>`;
        document.body.appendChild(wrap);
        const f = wrap.querySelector('form');
        const close = () => wrap.remove();
        wrap.addEventListener('click', (e) => { if (e.target === wrap || e.target.closest('[data-close]')) close(); });
        wrap.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
        f.addEventListener('submit', (e) => { e.preventDefault(); onSubmit(f, close); });
        (f.querySelector('textarea, input') || f.querySelector('.btn-primary')).focus();
    }

    async function run(a, btn) {
        if (a.url) { // σύνδεσμος με επιβεβαίωση
            if (a.new_tab) window.open(a.url, '_blank', 'noopener'); else location.href = a.url;
            return;
        }
        if (a.text != null) {
            try { await navigator.clipboard.writeText(a.text); toast('Αντιγράφηκε στο πρόχειρο', 'success'); } catch (e) { toast('Δεν ήταν δυνατή η αντιγραφή', 'error'); }
            return;
        }
        btn && btn.classList.add('is-loading');
        btn && (btn.disabled = true);
        try {
            const res = await api(`${base}/crm/action-buttons/${a.id}/run`, { method: 'POST', json: { entity: B.entity, record_id: B.id, input: a._input || '' } });
            toast(res.message || 'Ολοκληρώθηκε', res.ok === false ? 'error' : 'success');
            if (res.url) { location.href = res.url; return; }
            if (res.reload) setTimeout(() => location.reload(), 700);
        } catch (e) {
            toast((e && (e.data && e.data.message || e.message)) || 'Η ενέργεια απέτυχε', 'error');
        } finally {
            if (btn) { btn.classList.remove('is-loading'); btn.disabled = false; }
        }
    }

    function start(a, btn) {
        const needsInput = a.kind === 'server' && a.ask;
        if (!needsInput && !a.confirm) { run(a, btn); return; }
        dialog(`<h3>${iconSvg(a.icon)} ${esc(a.name)}</h3>${a.confirm ? `<p>${esc(a.confirm)}</p>` : ''}${needsInput ? `<div class="field"><label>${esc(a.ask)}</label><textarea class="input" name="input" rows="4" maxlength="4000" required></textarea></div>` : ''}`, (f, close) => {
            const v = f.elements.namedItem('input');
            close();
            run(Object.assign({}, a, { _input: v ? v.value : '' }), btn);
        });
    }

    if (B && list.length) {
        const byId = (id) => list.find((a) => a.id === Number(id));
        document.addEventListener('click', (e) => {
            const b = e.target.closest('[data-ab-run]');
            if (!b) return;
            e.preventDefault();
            const m = b.closest('.ab-menu'); if (m) m.classList.remove('open');
            const a = byId(b.dataset.abRun);
            if (a) start(a, b);
        });

        // κεφαλίδα + μενού «Ενέργειες»
        const head = list.filter((a) => a.placement === 'header');
        const menu = list.filter((a) => a.placement === 'menu');
        const host = document.querySelector('[data-rl-actions]') || document.querySelector('.record-hero-actions') || document.querySelector('.page-header .actions');
        if (host && (head.length || menu.length)) {
            const box = document.createElement('div');
            box.className = 'ab-bar';
            box.innerHTML = head.map((a) => btnHtml(a)).join('') + (menu.length ? `<div class="ab-menu"><button type="button" class="btn btn-ghost ab-menu-btn" aria-haspopup="true">${iconSvg('zap')}<span>Ενέργειες</span><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></button><div class="ab-menu-pop" role="menu">${menu.map((a) => btnHtml(a, 'ab-menu-item')).join('')}</div></div>` : '');
            host.prepend(box);
            const mb = box.querySelector('.ab-menu-btn');
            if (mb) {
                mb.addEventListener('click', () => mb.parentNode.classList.toggle('open'));
                document.addEventListener('click', (e) => { if (!e.target.closest('.ab-menu')) box.querySelector('.ab-menu').classList.remove('open'); });
            }
        }
    }

    // ενότητες διάταξης «Κουμπιά»
    const fillSlot = (slot) => {
        const ids = (slot.dataset.abSlot || '').split(',').filter(Boolean).map(Number);
        const items = ids.length ? ids.map((id) => list.find((a) => a.id === id)).filter(Boolean) : list;
        slot.innerHTML = items.length ? items.map((a) => btnHtml(a)).join('') : '<p class="muted small">Δεν υπάρχουν διαθέσιμα κουμπιά.</p>';
    };
    document.querySelectorAll('[data-ab-slot]').forEach(fillSlot);
    document.addEventListener('ab:fill', (e) => { const s = e.detail && e.detail.querySelector('[data-ab-slot]'); if (s) fillSlot(s); });

    // ------------------------------------------------------------------ 2) φόρμα ρυθμίσεων
    const form = document.querySelector('[data-ab-form]');
    if (!form) return;
    const M = JSON.parse(form.querySelector('[data-ab-meta]').textContent);
    const entitySel = form.querySelector('[data-ab-entity]');
    const ent = () => entitySel.value;
    const LEVEL_ENTS = ['company', 'branch', 'contact', 'deal'];

    // ενέργεια → ορατό πλαίσιο· τα πεδία των κρυφών δεν στέλνονται
    const panes = form.querySelectorAll('[data-ab-pane]');
    const action = () => (form.querySelector('[data-ab-action]:checked') || {}).value;
    const syncPanes = () => panes.forEach((p) => {
        const on = p.dataset.abPane === action();
        p.hidden = !on;
        p.querySelectorAll('input, select, textarea').forEach((i) => { i.disabled = !on; });
    });

    // πεδία για «Αλλαγή πεδίου» και ενέργειες PHP ανά τύπο εγγραφής
    const upd = form.querySelector('[data-ab-upd]');
    const php = form.querySelector('[data-ab-php]');
    const phpDesc = form.querySelector('[data-ab-php-desc]');
    const fillSelects = () => {
        const u = M.updatable[ent()] || {};
        const cur = upd.value || upd.dataset.current;
        upd.innerHTML = Object.keys(u).length ? Object.entries(u).map(([k, l]) => `<option value="${esc(k)}"${k === cur ? ' selected' : ''}>${esc(l)}</option>`).join('') : '<option value="">Δεν υπάρχει για αυτόν τον τύπο</option>';
        const pc = php.value || php.dataset.current;
        const opts = Object.entries(M.php).filter(([, a]) => a.entities.includes(ent()));
        php.innerHTML = opts.length ? opts.map(([k, a]) => `<option value="${esc(k)}"${k === pc ? ' selected' : ''}>${esc(a.label)}</option>`).join('') : '<option value="">Καμία ενέργεια για αυτόν τον τύπο</option>';
        const mapBox = form.querySelector('[data-ab-php-map]');
        let curMap = {};
        try { curMap = JSON.parse(mapBox.dataset.current || '{}') || {}; } catch (e) { curMap = {}; }
        const showDesc = () => {
            const a = M.php[php.value];
            phpDesc.textContent = a ? a.description : '';
            const outs = Object.entries((a && a.outputs) || {});
            mapBox.hidden = !outs.length;
            mapBox.innerHTML = outs.length ? '<label>Αποθήκευση αποτελεσμάτων σε πεδία της εγγραφής</label>' + outs.map(([k, l]) => `<div class="ab-map-row"><span>${esc(l)}</span><select class="input input-sm" name="config[map][${esc(k)}]"><option value="">— να μην αποθηκευτεί —</option>${Object.entries(u).map(([fk, fl]) => `<option value="${esc(fk)}"${curMap[k] === fk ? ' selected' : ''}>${esc(fl)}</option>`).join('')}</select></div>`).join('') : '';
            mapBox.querySelectorAll('select').forEach((x) => { x.disabled = action() !== 'php'; x.addEventListener('change', () => { curMap[x.name.slice(12, -1)] = x.value; }); });
        };
        php.onchange = showDesc; showDesc();
    };

    // μεταβλητές
    let lastTarget = null;
    form.addEventListener('focusin', (e) => { if (e.target.matches('[data-ab-var-target]')) lastTarget = e.target; });
    const varsBox = form.querySelector('[data-ab-vars]');
    const fillVars = () => {
        varsBox.innerHTML = Object.entries(M.vars[ent()] || {}).map(([k, l]) => `<li><button type="button" data-ab-var="${esc(k)}"><code>{{${esc(k)}}}</code><span>${esc(l)}</span></button></li>`).join('');
    };
    varsBox.addEventListener('click', (e) => {
        const b = e.target.closest('[data-ab-var]');
        if (!b) return;
        const t = lastTarget && !lastTarget.disabled ? lastTarget : form.querySelector('[data-ab-pane]:not([hidden]) [data-ab-var-target]');
        if (!t) { toast('Η ενέργεια δεν έχει πεδίο κειμένου για μεταβλητές', 'info'); return; }
        t.focus();
        t.setRangeText(`{{${b.dataset.abVar}}}`, t.selectionStart, t.selectionEnd, 'end');
    });

    // συνθήκες
    const condBox = form.querySelector('[data-ab-conds]');
    const condEmpty = form.querySelector('[data-ab-conds-empty]');
    const matchSel = form.querySelector('[data-ab-match]');
    const condsWrap = form.querySelector('[data-ab-conds-box]');
    const condsNa = form.querySelector('[data-ab-conds-na]');
    matchSel.value = (M.conditions && M.conditions.match) || 'all';
    const condRow = (c = {}) => {
        const fs = M.fields[ent()] || {};
        return `<div class="adm-row ab-cond"><select class="input input-sm" data-cf>${Object.entries(fs).map(([k, l]) => `<option value="${esc(k)}"${k === c.field ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select><select class="input input-sm" data-co>${Object.entries(M.ops).map(([k, l]) => `<option value="${k}"${k === (c.op || 'eq') ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select><input class="input input-sm" data-cv value="${esc(c.value || '')}" placeholder="τιμή"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-cdel title="Αφαίρεση">×</button></div>`;
    };
    const syncConds = () => {
        const has = LEVEL_ENTS.includes(ent());
        condsWrap.hidden = !has; condsNa.hidden = has;
        condEmpty.hidden = condBox.children.length > 0;
        condBox.querySelectorAll('.ab-cond').forEach((r) => { r.querySelector('[data-cv]').hidden = ['empty', 'filled'].includes(r.querySelector('[data-co]').value); });
    };
    (M.conditions.conditions || []).forEach((c) => condBox.insertAdjacentHTML('beforeend', condRow(c)));
    form.querySelector('[data-ab-cond-add]').addEventListener('click', () => { condBox.insertAdjacentHTML('beforeend', condRow()); syncConds(); });
    condBox.addEventListener('click', (e) => { if (e.target.closest('[data-cdel]')) { e.target.closest('.ab-cond').remove(); syncConds(); } });
    condBox.addEventListener('change', syncConds);

    // προεπισκόπηση
    const prev = form.querySelector('[data-ab-prev]');
    const drawPrev = () => {
        const ic = form.querySelector('input[name=icon]:checked');
        prev.className = `btn btn-${form.querySelector('[data-ab-style]').value}`;
        prev.innerHTML = `${ic ? ic.nextElementSibling.innerHTML : ''}<span>${esc(form.querySelector('[data-ab-name]').value || 'Κουμπί')}</span>`;
    };

    entitySel.addEventListener('change', () => {
        condBox.innerHTML = '';
        lastTarget = null;
        fillSelects(); fillVars(); syncConds();
    });
    form.addEventListener('change', (e) => { if (e.target.matches('[data-ab-action]')) syncPanes(); drawPrev(); });
    form.addEventListener('input', drawPrev);
    form.addEventListener('submit', () => {
        // ενεργοποίηση πριν την αποστολή για να σταλεί μόνο το ορατό πλαίσιο
        syncPanes();
        const conds = LEVEL_ENTS.includes(ent()) ? Array.from(condBox.querySelectorAll('.ab-cond')).map((r) => ({ field: r.querySelector('[data-cf]').value, op: r.querySelector('[data-co]').value, value: r.querySelector('[data-cv]').value })) : [];
        form.querySelector('[data-ab-conds-json]').value = JSON.stringify({ match: matchSel.value, conditions: conds });
    });

    fillSelects(); fillVars(); syncConds(); syncPanes(); drawPrev();
})();
