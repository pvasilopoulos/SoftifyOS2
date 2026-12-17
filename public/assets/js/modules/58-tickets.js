/* =====================================================================
   Tickets υποστήριξης: επεξεργαστής κειμένου, λίστα (μαζικές ενέργειες, προβολές),
   προβολή ticket (απάντηση / σημείωση / προώθηση, πεδία, παρουσία, σχέσεις)
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, esc, toast, $, $$ } = window.CRM;
    const APP = window.APP || { base: '' };
    const u = (p) => (APP.base || '') + p;
    const ask = (t) => (window.confirmDialog ? window.confirmDialog(t) : Promise.resolve(window.confirm(t)));

    // ------------------------------------------------------------ επεξεργαστής
    function initEditor(box) {
        const area = $('.tk-rte-area', box);
        const value = $('[data-tk-rte-value]', box);
        const sync = () => {
            const html = area.innerHTML.trim();
            value.value = /^(<br\s*\/?>|<p>\s*<\/p>|<div><br><\/div>)?$/i.test(html) ? '' : html;
        };
        $$('.tk-rte-bar [data-cmd]', box).forEach((b) => b.addEventListener('mousedown', (e) => {
            e.preventDefault();
            const cmd = b.dataset.cmd;
            if (cmd === 'createLink') {
                const url = window.prompt('Διεύθυνση συνδέσμου (https://…)', 'https://');
                if (!url || !/^(https?:|mailto:)/i.test(url)) return;
                document.execCommand('createLink', false, url);
            } else if (cmd === 'formatBlock') {
                document.execCommand('formatBlock', false, b.dataset.arg);
            } else {
                document.execCommand(cmd, false, null);
            }
            sync();
        }));
        area.addEventListener('input', sync);
        // Επικόλληση: εικόνες γίνονται συνημμένα, κείμενο από Word/web μένει (ο server καθαρίζει)
        area.addEventListener('paste', (e) => {
            const files = Array.from(e.clipboardData?.files || []).filter((f) => f.type.startsWith('image/'));
            if (files.length) {
                e.preventDefault();
                const form = box.closest('form');
                form?.dispatchEvent(new CustomEvent('tk:add-files', { detail: files }));
                toast('Η εικόνα προστέθηκε ως συνημμένο.', 'info');
            }
        });
        box.tkEditor = {
            get: () => { sync(); return value.value; },
            set: (html) => { area.innerHTML = html; sync(); },
            insert: (html) => { area.focus(); document.execCommand('insertHTML', false, html); sync(); },
            clear: () => { area.innerHTML = ''; sync(); },
            focus: () => area.focus(),
            area,
        };
        sync();
        return box.tkEditor;
    }
    $$('[data-tk-rte]').forEach(initEditor);

    // ------------------------------------------------------------ συνημμένα φόρμας (με αφαίρεση)
    function initFiles(form) {
        const input = $('[data-tk-files]', form);
        const list = $('[data-tk-file-list]', form);
        if (!input || !list) return null;
        let files = [];
        const render = () => {
            list.innerHTML = files.map((f, i) => `<li>${esc(f.name)} <small class="muted">${Math.max(1, Math.round(f.size / 1024))} KB</small><button type="button" data-i="${i}" aria-label="Αφαίρεση">✕</button></li>`).join('');
            const dt = new DataTransfer();
            files.forEach((f) => dt.items.add(f));
            input.files = dt.files;
        };
        input.addEventListener('change', () => { files = files.concat(Array.from(input.files)); render(); });
        list.addEventListener('click', (e) => { const b = e.target.closest('button[data-i]'); if (b) { files.splice(+b.dataset.i, 1); render(); } });
        form.addEventListener('tk:add-files', (e) => {
            files = files.concat(e.detail.map((f, i) => new File([f], f.name && f.name !== 'image.png' ? f.name : `εικόνα-${Date.now()}-${i}.png`, { type: f.type })));
            render();
        });
        // σύρσιμο αρχείων
        form.addEventListener('dragover', (e) => { if (e.dataTransfer?.types?.includes('Files')) e.preventDefault(); });
        form.addEventListener('drop', (e) => {
            if (!e.dataTransfer?.files?.length) return;
            e.preventDefault();
            files = files.concat(Array.from(e.dataTransfer.files));
            render();
        });
        return { clear: () => { files = []; render(); }, count: () => files.length };
    }
    const createForm = $('[data-tk-create]');
    if (createForm) initFiles(createForm);

    // ------------------------------------------------------------ λίστα: μαζικές ενέργειες
    const bulk = $('[data-tk-bulk]');
    if (bulk) {
        const checks = () => $$('[data-tk-check]');
        const selected = () => checks().filter((c) => c.checked).map((c) => c.value);
        const refresh = () => {
            const n = selected().length;
            bulk.hidden = n === 0;
            $('[data-tk-bulk-count]', bulk).textContent = n;
        };
        $('[data-tk-check-all]')?.addEventListener('change', (e) => { checks().forEach((c) => { c.checked = e.target.checked; }); refresh(); });
        document.addEventListener('change', (e) => { if (e.target.matches('[data-tk-check]')) refresh(); });
        const run = async (action, value, question) => {
            const ids = selected();
            if (!ids.length) return;
            if (question && !(await ask(question))) return;
            const body = new URLSearchParams({ action, value: value === '__none' ? '' : value });
            ids.forEach((i) => body.append('ids[]', i));
            try {
                const r = await api(u('/tickets/bulk'), { method: 'POST', body });
                toast(r.message || 'Έγινε.', r.errors?.length ? 'warning' : 'success');
                if (r.errors?.length) console.warn(r.errors);
                setTimeout(() => location.reload(), 400);
            } catch (err) { toast(err.message, 'error'); }
        };
        $$('[data-tk-bulk-action]', bulk).forEach((s) => s.addEventListener('change', () => { if (s.value) run(s.dataset.tkBulkAction, s.value); s.value = ''; }));
        $$('[data-tk-bulk-do]', bulk).forEach((b) => b.addEventListener('click', () => run(b.dataset.tkBulkDo, b.dataset.value || '', b.dataset.ask)));
    }

    // Αποθήκευση / διαγραφή προβολής
    $('[data-tk-view-save]')?.addEventListener('click', async (e) => {
        const name = window.prompt('Όνομα προβολής (κρατά την ουρά και τα φίλτρα που βλέπετε)');
        if (!name) return;
        const shared = e.currentTarget.dataset.canShare === '1' && window.confirm('Να φαίνεται σε όλη την ομάδα;');
        try {
            await api(u('/tickets/views'), { method: 'POST', body: { name, query: location.search, shared: shared ? '1' : '0' } });
            location.reload();
        } catch (err) { toast(err.message, 'error'); }
    });
    $$('[data-tk-view-delete]').forEach((b) => b.addEventListener('click', async () => {
        if (!(await ask('Να διαγραφεί η προβολή;'))) return;
        try { await api(u('/tickets/views'), { method: 'POST', body: { delete: b.dataset.tkViewDelete } }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    }));

    // ------------------------------------------------------------ πρόσθετα πεδία: ζωντανή εμφάνιση (νέο ticket & ticket)
    function initCustomFields(box, ticketVal) {
        const defs = JSON.parse(box.querySelector('[data-tk-cf-defs]')?.textContent || '{}');
        const wrap = (k) => box.querySelector(`[data-cf-key="${CSS.escape(k)}"]`);
        const cfVal = (k) => {
            const w = wrap(k);
            if (!w) return [];
            const d = defs[k];
            if (d.type === 'multi') return [...w.querySelectorAll('input[type=checkbox]:checked')].map((i) => i.value);
            if (d.type === 'checkbox') return w.querySelector('input[type=checkbox]')?.checked ? ['1'] : [];
            const v = (w.querySelector('input:not([type=hidden]), select, textarea')?.value || '').trim();
            return v === '' ? [] : [v];
        };
        const test = (c) => {
            const f = String(c.f || '');
            const op = String(c.op || '');
            let list;
            if (f.startsWith('cf:')) {
                const k = f.slice(3);
                if (!defs[k]) return false;
                list = cfVal(k);
                if (defs[k].type === 'checkbox') return op === 'yes' ? list.length > 0 : op === 'no' ? list.length === 0 : false;
            } else {
                const v = ticketVal(f);
                list = v === null || v === undefined || String(v) === '' ? [] : [String(v)];
            }
            const lower = list.map((x) => x.toLowerCase());
            const wants = String(c.v || '').split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);
            const hit = (fn) => lower.some((v) => wants.some((w) => fn(v, w)));
            switch (op) {
                case 'empty': return !list.length || (list.length === 1 && list[0] === '0');
                case 'not_empty': return list.length > 0 && !(list.length === 1 && list[0] === '0');
                case 'eq': return hit((v, w) => v === w);
                case 'neq': return !hit((v, w) => v === w);
                case 'contains': return hit((v, w) => v.includes(w));
                case 'not_contains': return !hit((v, w) => v.includes(w));
                case 'starts': return hit((v, w) => v.startsWith(w));
                case 'ends': return hit((v, w) => v.endsWith(w));
                default: return false;
            }
        };
        const refresh = () => {
            // δύο περάσματα: ένα πεδίο μπορεί να εξαρτάται από άλλο που μόλις εμφανίστηκε / κρύφτηκε
            for (let pass = 0; pass < 2; pass++) {
                Object.entries(defs).forEach(([k, d]) => {
                    const w = wrap(k);
                    if (!w) return;
                    const dept = +(ticketVal('department_id') || 0);
                    const type = +(ticketVal('type_id') || 0);
                    const applies = (!d.depts.length || d.depts.includes(dept)) && (!d.types.length || d.types.includes(type));
                    const vis = applies && (d.show || []).every(test);
                    w.hidden = !vis;
                    w.querySelectorAll('input, select, textarea').forEach((i) => { if (box.dataset.tkCf === 'create') i.disabled = !vis; });
                });
            }
        };
        refresh();
        return { refresh, cfVal, defs, wrap };
    }
    const createCf = createForm && $('[data-tk-cf]', createForm);
    if (createCf) {
        const cf = initCustomFields(createCf, (f) => (createForm.querySelector(`[name="${f}"]:checked`) || createForm.querySelector(`[name="${f}"]:not([type=radio])`))?.value ?? null);
        createForm.addEventListener('change', cf.refresh);
        createForm.addEventListener('input', (e) => { if (e.target.closest('[data-tk-cf]')) cf.refresh(); });
    }

    // Νέο ticket: ο εξοπλισμός ακολουθεί τον πελάτη
    const assetSel = createForm && $('[data-tk-assets]', createForm);
    if (assetSel) {
        $('#company_id', createForm)?.addEventListener('change', async (e) => {
            const cid = e.target.value;
            const keep = assetSel.value;
            assetSel.innerHTML = '<option value="">— Κανένας —</option>';
            assetSel.closest('.field').hidden = !cid;
            if (!cid) return;
            try {
                const r = await api(u(`/equipment/for-company?company_id=${encodeURIComponent(cid)}`));
                (r.assets || []).forEach((a) => assetSel.insertAdjacentHTML('beforeend', `<option value="${a.id}"${String(a.id) === keep ? ' selected' : ''}>${esc(a.label)}</option>`));
            } catch (err) { /* χωρίς λίστα εξοπλισμού */ }
        });
    }

    // Χρόνος προς τιμολόγηση: επιλογή όλων και σύνολο ανά πελάτη
    $$('[data-tk-bill]').forEach((form) => {
        const boxes = () => $$('input[name="entries[]"]', form);
        const fmt = new Intl.NumberFormat(document.documentElement.lang || 'el', { style: 'currency', currency: 'EUR' });
        const sum = () => {
            const total = boxes().filter((b) => b.checked).reduce((s, b) => s + (+b.dataset.amount || 0), 0);
            const out = $('[data-tk-bill-total]', form);
            if (out) out.textContent = fmt.format(total);
            const btn = $('.tk-bill-actions button', form);
            if (btn) btn.disabled = !boxes().some((b) => b.checked);
        };
        $('[data-tk-bill-all]', form)?.addEventListener('change', (e) => { boxes().forEach((b) => { b.checked = e.target.checked; }); sum(); });
        form.addEventListener('change', (e) => { if (e.target.name === 'entries[]') sum(); });
        form.addEventListener('submit', (e) => { if (!boxes().some((b) => b.checked)) e.preventDefault(); });
    });

    // ------------------------------------------------------------ προβολή ticket
    const show = $('[data-tk-show]');
    if (!show) return;
    const id = show.dataset.tkShow;
    const base = u(`/tickets/${id}`);
    let lastId = +show.dataset.last || 0;
    const members = JSON.parse($('[data-tk-members]')?.textContent || '[]');

    const post = (path, body) => api(base + path, { method: 'POST', body });

    // Πεδία (αυτόματη αποθήκευση)
    const postRaw = async (path, body) => {
        const res = await fetch(base + path, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(body),
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': (window.APP || {}).csrf } });
        return { ok: res.ok, status: res.status, data: await res.json().catch(() => ({})) };
    };
    $$('[data-tk-field]', show).forEach((el) => el.addEventListener('change', async () => {
        const field = el.dataset.tkField;
        const value = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;
        el.disabled = true;
        try {
            const r = await postRaw('/update', { [field]: value });
            if (r.status === 409 && r.data.approval) {
                // η ροή ζητά έγκριση: προσφέρεται αίτημα
                if (await ask(`${r.data.error} Να σταλεί αίτημα έγκρισης;`)) {
                    const a = await postRaw('/approvals', { to_status_id: r.data.approval.to_status_id });
                    toast(a.ok ? 'Στάλθηκε αίτημα έγκρισης.' : (a.data.error || 'Σφάλμα'), a.ok ? 'success' : 'error');
                }
                setTimeout(() => location.reload(), 600);
                return;
            }
            if (!r.ok) throw new Error(r.data.error || 'Σφάλμα επικοινωνίας');
            toast('Αποθηκεύτηκε.', 'success');
            if (['status_id', 'assignee_id', 'department_id', 'type_id', 'category_id', 'contract_id', 'asset_id'].includes(field)) setTimeout(() => location.reload(), 350);
            else showCf?.refresh();
        } catch (err) {
            toast(err.message, 'error');
            setTimeout(() => location.reload(), 1200);
        } finally { el.disabled = false; }
    }));

    // Πρόσθετα πεδία: ζωντανή εμφάνιση και αυτόματη αποθήκευση
    const showCfBox = $('[data-tk-cf="show"]', show);
    const showCf = showCfBox ? initCustomFields(showCfBox, (f) => $(`[data-tk-field="${f}"]`, show)?.value ?? (show.dataset[{ channel: 'tkChannel' }[f]] ?? null)) : null;
    if (showCfBox) {
        const timers = {};
        const save = async (k) => {
            const d = showCf.defs[k];
            const body = new URLSearchParams();
            const vals = showCf.cfVal(k);
            if (d.type === 'multi') { body.append('cf_present[]', k); vals.forEach((v) => body.append(`cf[${k}][]`, v)); } else body.append(`cf[${k}]`, vals[0] || '');
            try {
                const r = await api(base + '/fields', { method: 'POST', body });
                if (r.changed?.length) toast('Αποθηκεύτηκε.', 'success');
                Object.entries(r.visible || {}).forEach(([key, vis]) => { const w = showCf.wrap(key); if (w) w.hidden = !vis; });
            } catch (err) { toast(err.message, 'error'); }
        };
        showCfBox.addEventListener('change', (e) => {
            const w = e.target.closest('[data-cf-key]');
            if (!w) return;
            showCf.refresh();
            clearTimeout(timers[w.dataset.cfKey]);
            timers[w.dataset.cfKey] = setTimeout(() => save(w.dataset.cfKey), 150);
        });
        showCfBox.addEventListener('input', () => showCf.refresh());
    }

    // Checklist
    const cl = $('[data-tk-checklist]', show);
    if (cl) {
        cl.addEventListener('change', async (e) => {
            const box = e.target.closest('[data-tk-cl-toggle]');
            if (!box) return;
            try {
                const r = await api(u(`/tickets/checklist/${box.dataset.tkClToggle}/toggle`), { method: 'POST', body: { done: box.checked ? '1' : '0' } });
                box.closest('.tk-cl-item')?.classList.toggle('is-done', r.done);
                const [d, n] = r.progress;
                const p = $('[data-tk-cl-progress]', cl);
                if (p) p.textContent = `${d}/${n}`;
                const bar = $('.tk-cl-bar span', cl);
                if (bar) bar.style.width = `${n ? Math.round((d / n) * 100) : 0}%`;
            } catch (err) { box.checked = !box.checked; toast(err.message, 'error'); }
        });
        cl.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-tk-cl-delete]');
            if (!b || !(await ask('Να διαγραφεί το βήμα;'))) return;
            try { await api(u(`/tickets/checklist/${b.dataset.tkClDelete}/delete`), { method: 'POST', body: {} }); b.closest('.tk-cl-item')?.remove(); } catch (err) { toast(err.message, 'error'); }
        });
        $('[data-tk-cl-add]', cl)?.addEventListener('submit', async (e) => {
            e.preventDefault();
            try { await api(base + '/checklist', { method: 'POST', body: new FormData(e.target) }); location.reload(); } catch (err) { toast(err.message, 'error'); }
        });
        $('[data-tk-cl-template]', cl)?.addEventListener('change', async (e) => {
            if (!e.target.value) return;
            try {
                const r = await api(base + '/checklist', { method: 'POST', body: { template_id: e.target.value } });
                toast(r.added ? `Προστέθηκαν ${r.added} βήματα.` : 'Τα βήματα υπάρχουν ήδη.', r.added ? 'success' : 'info');
                if (r.added) setTimeout(() => location.reload(), 400);
            } catch (err) { toast(err.message, 'error'); }
            e.target.value = '';
        });
        const list = $('[data-tk-cl-sortable]', cl);
        if (list) {
            let dragged = null;
            [...list.children].forEach((it) => {
                it.querySelector('.tks-drag')?.addEventListener('mousedown', () => { it.draggable = true; });
                it.addEventListener('dragstart', () => { dragged = it; it.classList.add('dragging'); });
                it.addEventListener('dragend', async () => {
                    it.draggable = false;
                    it.classList.remove('dragging');
                    const body = new URLSearchParams();
                    [...list.children].forEach((r) => body.append('ids[]', r.dataset.id));
                    try { await api(base + '/checklist/sort', { method: 'POST', body }); } catch (err) { toast(err.message, 'error'); }
                });
                it.addEventListener('dragover', (e) => {
                    if (!dragged || dragged === it) return;
                    e.preventDefault();
                    const r = it.getBoundingClientRect();
                    it[e.clientY > r.top + r.height / 2 ? 'after' : 'before'](dragged);
                });
            });
        }
    }

    // SoftiAI: σύνοψη, ταξινόμηση, ερώτηση στη γνώση
    const aiCard = $('[data-tk-ai]', show);
    if (aiCard) {
        const st = JSON.parse($('[data-tk-ai-state]', aiCard).textContent || '{}');
        const out = $('[data-tk-ai-out]', aiCard);
        const sentEl = $('[data-tk-ai-sentiment]', aiCard);
        const when = (s) => (s ? s.replace(/^(\d{4})-(\d\d)-(\d\d) (\d\d:\d\d).*$/, '$3/$2 $4') : '');
        const setSent = (s, label) => { if (!label) return; sentEl.hidden = false; sentEl.className = `tk-sentiment is-${s || ''}`; sentEl.textContent = label; };
        const list = (title, items) => (items?.length ? `<div class="tk-ai-sec"><b>${esc(title)}</b><ul>${items.map((i) => `<li>${esc(i)}</li>`).join('')}</ul></div>` : '');
        const busy = (el) => { el.innerHTML = '<p class="muted small tk-ai-busy">SoftiAI…</p>'; };
        const renderSummary = (r) => {
            out.innerHTML = `<div class="tk-ai-box"><p>${esc(r.summary)}</p>${r.need ? `<p class="small"><b>Ζητά:</b> ${esc(r.need)}</p>` : ''}${list('Έγιναν', r.done)}${list('Εκκρεμούν', r.open)}`
                + `${r.next_step ? `<p class="small"><b>Επόμενο βήμα:</b> ${esc(r.next_step)}</p>` : ''}<div class="muted small">${r.cached ? `Σύνοψη από ${esc(when(r.at))} · ` : ''}<button type="button" class="btn-link small" data-tk-ai-refresh>Ανανέωση</button></div></div>`;
            setSent(r.sentiment, r.sentiment_label);
        };
        const renderClassify = (r) => {
            const ch = Object.entries(r.changes || {});
            out.innerHTML = `<div class="tk-ai-box">${ch.length
                ? `<ul class="tk-ai-changes">${ch.map(([k, c]) => `<li><label class="check small"><input type="checkbox" value="${esc(k)}" data-id="${+c.id}" checked${st.canApply ? '' : ' disabled'}> ${esc(c.field)}: <b>${esc(c.label)}</b></label></li>`).join('')}</ul>`
                : '<p class="small">Τα πεδία του ticket ταιριάζουν ήδη με την ταξινόμηση.</p>'}${r.reason ? `<p class="muted small">${esc(r.reason)}</p>` : ''}`
                + `${ch.length && st.canApply ? '<button type="button" class="btn btn-sm btn-primary" data-tk-ai-apply>Εφαρμογή επιλεγμένων</button>' : ''}</div>`;
            setSent(r.sentiment, r.sentiment_label);
        };
        if (st.classify) renderClassify(st.classify); else if (st.summary) renderSummary(st.summary);
        const run = async (kind, refresh = false) => {
            busy(out);
            $$('[data-tk-ai-run]', aiCard).forEach((b) => { b.disabled = true; });
            try {
                const r = await post(`/ai/${kind}`, { refresh: refresh ? '1' : '0' });
                (kind === 'summary' ? renderSummary : renderClassify)(r);
            } catch (err) {
                out.innerHTML = `<p class="tk-late small">${esc(err.message)}</p>`;
            } finally { $$('[data-tk-ai-run]', aiCard).forEach((b) => { b.disabled = false; }); }
        };
        aiCard.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-tk-ai-run]');
            if (b) { run(b.dataset.tkAiRun); return; }
            if (e.target.closest('[data-tk-ai-refresh]')) { run('summary', true); return; }
            const apply = e.target.closest('[data-tk-ai-apply]');
            if (!apply) return;
            apply.disabled = true;
            const picked = $$('.tk-ai-changes input:checked', aiCard);
            for (const box of picked) {
                const r = await postRaw('/update', { [box.value]: box.dataset.id });
                if (!r.ok) { toast(r.data.error || 'Σφάλμα', 'error'); break; }
            }
            location.reload();
        });
        $('[data-tk-ai-ask]', aiCard).addEventListener('submit', async (e) => {
            e.preventDefault();
            const ans = $('[data-tk-ai-answer]', aiCard);
            const q = e.target.question;
            busy(ans);
            try {
                const r = await post('/ai/ask', { question: q.value });
                ans.innerHTML = `<div class="tk-ai-box${r.found ? '' : ' is-muted'}"><p>${esc(r.answer).replace(/\n/g, '<br>')}</p>${r.sources?.length
                    ? `<div class="small tk-ai-sources">${r.sources.map((s) => `<a href="${esc(s.url)}" target="_blank" rel="noopener">${esc(s.label)}</a>`).join('')}</div>` : ''}</div>`;
            } catch (err) {
                ans.innerHTML = `<p class="tk-late small">${esc(err.message)}</p>`;
            }
        });
    }

    // Χρόνος εργασίας
    const timeCard = $('[data-tk-time]', show);
    if (timeCard) {
        $('[data-tk-time-add]', timeCard)?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = $('button', e.target);
            btn.disabled = true;
            try { await api(base + '/time', { method: 'POST', body: new FormData(e.target) }); toast('Καταγράφηκε.', 'success'); setTimeout(() => location.reload(), 350); } catch (err) { toast(err.message, 'error'); btn.disabled = false; }
        });
        timeCard.addEventListener('click', async (e) => {
            const del = e.target.closest('[data-tk-time-del]');
            if (!del || !(await ask('Να διαγραφεί η καταγραφή χρόνου;'))) return;
            try { await api(u(`/tickets/time/${del.dataset.tkTimeDel}/delete`), { method: 'POST', body: {} }); location.reload(); } catch (err) { toast(err.message, 'error'); }
        });
    }

    // Εγκρίσεις
    const ap = $('[data-tk-approvals]', show);
    if (ap) {
        $('[data-tk-ap-request]', ap)?.addEventListener('submit', async (e) => {
            e.preventDefault();
            try { await api(base + '/approvals', { method: 'POST', body: new FormData(e.target) }); toast('Στάλθηκε αίτημα έγκρισης.', 'success'); setTimeout(() => location.reload(), 400); } catch (err) { toast(err.message, 'error'); }
        });
        ap.addEventListener('click', async (e) => {
            const d = e.target.closest('[data-tk-ap-decide]');
            const c = e.target.closest('[data-tk-ap-cancel]');
            if (d) {
                const approve = d.dataset.decision === 'approve';
                const comment = window.prompt(approve ? 'Σχόλιο έγκρισης (προαιρετικό)' : 'Αιτία απόρριψης (προαιρετικό)', '');
                if (comment === null) return;
                try {
                    const r = await api(u(`/tickets/approvals/${d.dataset.tkApDecide}/decide`), { method: 'POST', body: { decision: approve ? 'approve' : 'reject', comment } });
                    toast(r.warning || (approve ? 'Εγκρίθηκε.' : 'Απορρίφθηκε.'), r.warning ? 'warning' : 'success', r.warning ? 8000 : 4500);
                    setTimeout(() => location.reload(), r.warning ? 1500 : 400);
                } catch (err) { toast(err.message, 'error'); }
            } else if (c) {
                if (!(await ask('Να ακυρωθεί το αίτημα έγκρισης;'))) return;
                try { await api(u(`/tickets/approvals/${c.dataset.tkApCancel}/cancel`), { method: 'POST', body: {} }); location.reload(); } catch (err) { toast(err.message, 'error'); }
            }
        });
    }
    $('[data-tk-take]')?.addEventListener('click', async () => {
        try { await post('/update', { assignee_id: $('[data-tk-take]').dataset.uid }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    });
    $('[data-tk-edit-subject]')?.addEventListener('click', async () => {
        const cur = $('[data-tk-subject]').textContent;
        const subject = window.prompt('Θέμα', cur);
        if (!subject || subject === cur) return;
        try { await post('/update', { subject }); $('[data-tk-subject]').textContent = subject; toast('Αποθηκεύτηκε.', 'success'); } catch (err) { toast(err.message, 'error'); }
    });
    $('[data-tk-save-customer]')?.addEventListener('click', async () => {
        try {
            await post('/update', { company_id: $('#tk-company-pick').value, contact_id: $('#tk-contact-pick').value });
            location.reload();
        } catch (err) { toast(err.message, 'error'); }
    });

    // Ακόλουθοι
    $('[data-tk-follow]')?.addEventListener('click', async (e) => {
        const on = e.currentTarget.dataset.tkFollow !== '1';
        try { await post('/follow', { on: on ? '1' : '0' }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    });
    $$('[data-tk-unfollow]').forEach((b) => b.addEventListener('click', async () => {
        try { await post('/follow', { on: '0', user_id: b.dataset.tkUnfollow }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    }));
    $('[data-tk-add-follower]')?.addEventListener('change', async (e) => {
        if (!e.target.value) return;
        try { await post('/follow', { on: '1', user_id: e.target.value }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    });

    // Αποστολή ξανά / τώρα / ακύρωση
    $$('[data-tk-resend]').forEach((b) => b.addEventListener('click', async () => {
        b.disabled = true;
        try {
            const r = await api(u(`/tickets/messages/${b.dataset.tkResend}/resend`), { method: 'POST', body: b.dataset.cancel ? { cancel: '1' } : {} });
            toast(r.message, 'success');
            setTimeout(() => location.reload(), 500);
        } catch (err) { toast(err.message, 'error'); b.disabled = false; }
    }));

    // Σημειώσεις: διόρθωση / διαγραφή
    $$('[data-tk-note-delete]').forEach((b) => b.addEventListener('click', async () => {
        if (!(await ask('Να διαγραφεί η σημείωση;'))) return;
        try { await api(u(`/tickets/messages/${b.dataset.tkNoteDelete}/edit`), { method: 'POST', body: { delete: '1' } }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    }));
    $$('[data-tk-note-edit]').forEach((b) => b.addEventListener('click', () => {
        const art = $(`#m${b.dataset.tkNoteEdit}`);
        const body = $('[data-tk-body]', art);
        if (art.querySelector('.tk-rte')) return;
        const wrap = document.createElement('div');
        wrap.className = 'tk-rte';
        wrap.style.margin = '0 14px 14px';
        wrap.innerHTML = '<div class="tk-rte-area" contenteditable="true"></div><div class="tk-composer-foot" style="padding:6px"><span class="spacer"></span><button type="button" class="btn btn-ghost btn-sm" data-c>Άκυρο</button><button type="button" class="btn btn-primary btn-sm" data-s>Αποθήκευση</button></div>';
        const area = $('.tk-rte-area', wrap);
        area.innerHTML = body.innerHTML;
        body.hidden = true;
        art.appendChild(wrap);
        area.focus();
        $('[data-c]', wrap).addEventListener('click', () => { wrap.remove(); body.hidden = false; });
        $('[data-s]', wrap).addEventListener('click', async () => {
            try {
                const r = await api(u(`/tickets/messages/${b.dataset.tkNoteEdit}/edit`), { method: 'POST', body: { body: area.innerHTML } });
                body.innerHTML = r.html; wrap.remove(); body.hidden = false;
                toast('Αποθηκεύτηκε.', 'success');
            } catch (err) { toast(err.message, 'error'); }
        });
    }));
    $$('[data-tk-copy-link]').forEach((a) => a.addEventListener('click', (e) => {
        e.preventDefault();
        const link = location.href.split('#')[0] + a.getAttribute('href');
        navigator.clipboard?.writeText(link).then(() => toast('Ο σύνδεσμος αντιγράφηκε.', 'success'));
        history.replaceState(null, '', a.getAttribute('href'));
    }));

    // ------------------------------------------------------------ επιλογή ticket (συγχώνευση / σύνδεση / διαίρεση)
    const pick = $('#tk-pick-modal');
    let pickMode = null;
    const openPick = (mode) => {
        pickMode = mode;
        $('[data-tk-pick-title]', pick).textContent = mode === 'merge' ? 'Συγχώνευση σε άλλο ticket' : 'Σύνδεση με ticket';
        $('[data-tk-pick-hint]', pick).textContent = mode === 'merge'
            ? 'Τα μηνύματα, τα συνημμένα, οι ακόλουθοι και ο χρόνος περνούν στο ticket που θα επιλέξετε· αυτό κλείνει.'
            : 'Η σύνδεση φαίνεται και στα δύο tickets.';
        $('[data-tk-link-kind]', pick).hidden = mode !== 'link';
        $('[data-tk-pick-id]', pick).value = '';
        $('[data-lookup-input]', pick).value = '';
        pick.hidden = false;
        $('[data-lookup-input]', pick).focus();
    };
    $('[data-tk-merge-open]')?.addEventListener('click', () => openPick('merge'));
    $('[data-tk-link-open]')?.addEventListener('click', () => openPick('link'));
    $('[data-tk-pick-cancel]', pick)?.addEventListener('click', () => { pick.hidden = true; });
    $('[data-tk-pick-form]', pick)?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const other = $('[data-tk-pick-id]', pick).value;
        if (!other) { toast('Επιλέξτε ticket από τη λίστα.', 'error'); return; }
        try {
            if (pickMode === 'merge') {
                if (!(await ask('Η συγχώνευση δεν αναιρείται εύκολα. Συνέχεια;'))) return;
                const r = await post('/merge', { target_id: other });
                location.href = r.url;
            } else {
                await post('/link', { other_id: other, kind: $('[data-tk-link-kind]', pick).value });
                location.reload();
            }
        } catch (err) { toast(err.message, 'error'); }
    });
    $$('[data-tk-unlink]').forEach((b) => b.addEventListener('click', async () => {
        try { await post('/link', { other: b.dataset.tkUnlink, remove: '1' }); location.reload(); } catch (err) { toast(err.message, 'error'); }
    }));
    $$('[data-tk-split]').forEach((b) => b.addEventListener('click', async () => {
        const subject = window.prompt('Θέμα του νέου ticket (το μήνυμα και τα συνημμένα του μεταφέρονται εκεί)');
        if (subject === null) return;
        try { const r = await post('/split', { message_id: b.dataset.tkSplit, subject }); location.href = r.url; } catch (err) { toast(err.message, 'error'); }
    }));

    // ------------------------------------------------------------ αντίστροφη μέτρηση SLA
    const fmt = (s) => {
        const neg = s < 0; s = Math.abs(s);
        const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
        const txt = d ? `${d}η ${h}ω` : h ? `${h}ω ${m}′` : `${m}′`;
        return neg ? `πριν ${txt} (εκπρόθεσμο)` : `σε ${txt}`;
    };
    const tick = () => $$('[data-tk-countdown]').forEach((el) => {
        const left = +el.dataset.tkCountdown - Math.floor(Date.now() / 1000);
        el.title = el.title || el.textContent;
        el.textContent = fmt(left);
        el.classList.toggle('tk-countdown-late', left < 0);
        el.classList.toggle('tk-countdown-soon', left >= 0 && left < 3600);
    });
    tick();
    setInterval(tick, 30000);

    // ------------------------------------------------------------ συνθέτης
    const form = $('[data-tk-composer]');
    if (form) {
        const editorBox = $('[data-tk-rte]', form);
        const editor = editorBox.tkEditor || initEditor(editorBox);
        const files = initFiles(form);
        const kindInput = form.querySelector('input[name="kind"]');
        const toInput = form.querySelector('input[name="to"]');
        const ccInput = form.querySelector('input[name="cc"]');
        const sendLabel = $('[data-tk-send-label]', form);
        const DRAFT = `softify.tk.draft.${id}`;
        const setKind = (k) => {
            kindInput.value = k;
            $$('[data-tk-kind]', form).forEach((b) => b.classList.toggle('active', b.dataset.tkKind === k));
            $('[data-tk-addr]', form).hidden = k === 'note';
            $('[data-tk-note-hint]', form).hidden = k !== 'note';
            $('[data-tk-schedule]', form).hidden = k === 'note';
            form.classList.toggle('is-note', k === 'note');
            sendLabel.textContent = k === 'note' ? 'Προσθήκη σημείωσης' : k === 'forward' ? 'Προώθηση' : 'Αποστολή';
            if (k === 'forward') { toInput.value = ''; ccInput.value = ''; toInput.focus(); } else if (k === 'reply') { toInput.value = toInput.dataset.default; ccInput.value = ccInput.dataset.default; }
            if (k === 'reply' && !toInput.value) toast('Το ticket δεν έχει email αιτούντος: συμπληρώστε παραλήπτη ή γράψτε σημείωση.', 'info');
        };
        $$('[data-tk-kind]', form).forEach((b) => b.addEventListener('click', () => setKind(b.dataset.tkKind)));
        if ($('[data-tk-kind="reply"]', form).dataset.noemail) setKind('note');
        $$('[data-tk-show-row]', form).forEach((b) => b.addEventListener('click', () => { const r = $(`[data-tk-${b.dataset.tkShowRow}-row]`, form); r.hidden = false; $('input', r).focus(); }));

        // Πρόχειρο (τοπικά)
        try { const d = JSON.parse(localStorage.getItem(DRAFT) || 'null'); if (d?.html) { editor.set(d.html); if (d.kind) setKind(d.kind); } } catch (e) { /* */ }
        let draftT;
        editor.area.addEventListener('input', () => { clearTimeout(draftT); draftT = setTimeout(() => localStorage.setItem(DRAFT, JSON.stringify({ html: editor.get(), kind: kindInput.value })), 600); });

        // Macros: το κείμενο μπαίνει στον συνθέτη, οι ενέργειες εφαρμόζονται αμέσως στο ticket
        const macroSel = $('[data-tk-macro]', form);
        if (macroSel) macroSel.addEventListener('change', async () => {
            const mid = macroSel.value;
            if (!mid) return;
            macroSel.disabled = true;
            try {
                const r = await post('/macro', { macro_id: mid });
                if (r.html) editor.insert(r.html);
                Object.entries(r.fields || {}).forEach(([k, v]) => {
                    const el = document.querySelector(`[data-tk-field="${k}"]`);
                    if (el && el.type !== 'checkbox') el.value = v ?? '';
                });
                toast(r.changes?.length ? 'Εφαρμόστηκε το macro και ενημερώθηκαν τα πεδία.' : 'Εφαρμόστηκε το macro.', 'success');
            } catch (err) {
                toast(err.message, 'error');
            } finally {
                macroSel.value = '';
                macroSel.disabled = false;
            }
        });

        // SoftiAI: πρόταση απάντησης (μπαίνει μόνο ως πρόχειρο στον συνθέτη)
        const aiDraft = $('[data-tk-ai-draft]', form);
        if (aiDraft) $('[data-tk-ai-draft-go]', aiDraft).addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const info = $('[data-tk-ai-draft-info]', aiDraft);
            btn.disabled = true;
            info.hidden = false;
            info.textContent = 'Το SoftiAI γράφει…';
            try {
                const r = await post('/ai/reply', { instruction: $('[data-tk-ai-instruction]', aiDraft).value, tone: $('[data-tk-ai-tone]', aiDraft).value });
                if (editor.get() && !(await ask('Ο συνθέτης έχει ήδη κείμενο. Να αντικατασταθεί με την πρόταση;'))) { info.hidden = true; return; }
                if (kindInput.value === 'note' && !$('[data-tk-kind="reply"]', form).dataset.noemail) setKind('reply');
                editor.set(r.html);
                editor.area.dispatchEvent(new Event('input'));
                const parts = [];
                if (r.needs_info?.length) parts.push('<b>Λείπουν:</b> ' + r.needs_info.map(esc).join(' · '));
                if (r.sources?.length) parts.push('<b>Πηγές:</b> ' + r.sources.map((s) => `<a href="${esc(s.url)}" target="_blank" rel="noopener">${esc(s.label)}</a>`).join(' · '));
                info.innerHTML = parts.join('<br>') || 'Η πρόταση μπήκε στον συνθέτη.';
                info.hidden = !parts.length;
                if (!parts.length) aiDraft.open = false;
                toast('Η πρόταση μπήκε στον συνθέτη: ελέγξτε τη πριν την αποστολή.', 'success');
                editor.focus();
            } catch (err) {
                info.hidden = true;
                toast(err.message, 'error');
            } finally { btn.disabled = false; }
        });

        // Γνωσιακή βάση: σύνδεσμος σε άρθρο που βλέπει ο πελάτης
        const kb = $('[data-tk-kb]', form);
        if (kb) {
            const q = $('[data-tk-kb-q]', kb);
            const list = $('[data-tk-kb-list]', kb);
            let timer = 0;
            const load = async () => {
                try {
                    const r = await api(u('/kb/lookup?q=' + encodeURIComponent(q.value.trim())));
                    list.innerHTML = r.items.length
                        ? r.items.map((a, i) => `<button type="button" class="tk-kb-item" data-i="${i}"><b>${esc(a.title)}</b>${a.visibility === 'portal' ? ' <small class="muted">· πελάτες πύλης</small>' : ''}<span>${esc(a.excerpt || '')}</span></button>`).join('')
                        : '<p class="muted small">Δεν βρέθηκαν δημοσιευμένα άρθρα.</p>';
                    $$('[data-i]', list).forEach((b) => b.addEventListener('click', () => {
                        const a = r.items[+b.dataset.i];
                        editor.insert(`<a href="${esc(a.url)}">${esc(a.title)}</a>&nbsp;`);
                        kb.open = false;
                    }));
                } catch (err) { toast(err.message, 'error'); }
            };
            kb.addEventListener('toggle', () => { if (kb.open) { load(); q.focus(); } });
            q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
        }

        // Παράθεση μηνύματος
        $$('[data-tk-quote]').forEach((b) => b.addEventListener('click', () => {
            const art = $(`#m${b.dataset.tkQuote}`);
            const who = $('.tk-msg-who b', art)?.textContent || '';
            editor.insert(`<blockquote><b>${esc(who)}:</b><br>${$('[data-tk-body]', art).innerHTML}</blockquote><p><br></p>`);
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }));

        // @αναφορές στις σημειώσεις
        let menu = null;
        const closeMenu = () => { menu?.remove(); menu = null; };
        editor.area.addEventListener('keyup', (e) => {
            if (kindInput.value !== 'note' || ['ArrowDown', 'ArrowUp', 'Enter', 'Escape'].includes(e.key)) return;
            const sel = window.getSelection();
            if (!sel.rangeCount) return;
            const node = sel.anchorNode;
            const text = node?.nodeType === 3 ? node.textContent.slice(0, sel.anchorOffset) : '';
            const m = text.match(/(?:^|\s)@([\p{L}\p{N}._-]{0,30})$/u);
            if (!m) { closeMenu(); return; }
            const q = m[1].toLowerCase();
            const found = members.filter((p) => p.name.toLowerCase().includes(q)).slice(0, 8);
            if (!found.length) { closeMenu(); return; }
            const rect = sel.getRangeAt(0).getBoundingClientRect();
            closeMenu();
            menu = document.createElement('div');
            menu.className = 'tk-mention-menu';
            menu.style.left = `${rect.left}px`;
            menu.style.top = `${rect.bottom + 4}px`;
            menu.innerHTML = found.map((p, i) => `<button type="button" class="${i ? '' : 'active'}" data-name="${esc(p.name)}">${esc(p.name)}</button>`).join('');
            document.body.appendChild(menu);
            const choose = (name) => {
                const range = document.createRange();
                range.setStart(node, sel.anchorOffset - m[1].length - 1);
                range.setEnd(node, sel.anchorOffset);
                range.deleteContents();
                const tag = document.createElement('span');
                tag.className = 'tk-mention';
                tag.textContent = `@${name}`;
                range.insertNode(tag);
                const space = document.createTextNode(' ');
                tag.after(space);
                sel.collapse(space, 1);
                closeMenu();
                editor.get();
            };
            menu.addEventListener('mousedown', (ev) => { ev.preventDefault(); const b = ev.target.closest('button'); if (b) choose(b.dataset.name); });
            menu.choose = choose;
        });
        editor.area.addEventListener('keydown', (e) => {
            if (menu) {
                const items = $$('button', menu);
                const i = items.findIndex((b) => b.classList.contains('active'));
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    items[i]?.classList.remove('active');
                    items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].classList.add('active');
                } else if (e.key === 'Enter' || e.key === 'Tab') {
                    e.preventDefault();
                    menu.choose(items[i].dataset.name);
                } else if (e.key === 'Escape') closeMenu();
                return;
            }
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); }
        });
        editor.area.addEventListener('blur', () => setTimeout(closeMenu, 150));

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const html = editor.get();
            if (!html && !files?.count()) { toast('Γράψτε ένα μήνυμα.', 'error'); editor.focus(); return; }
            const time = form.querySelector('input[name="time_spent"]');
            if (time?.dataset.required && kindInput.value !== 'note' && !(+time.value > 0)) { toast('Συμπληρώστε τον χρόνο εργασίας.', 'error'); time.focus(); return; }
            const btn = $('[data-tk-send]', form);
            btn.disabled = true;
            try {
                const r = await api(form.action, { method: 'POST', body: new FormData(form) });
                localStorage.removeItem(DRAFT);
                toast(r.message, r.mail_status === 'failed' ? 'warning' : 'success');
                editor.clear();
                files?.clear();
                setTimeout(() => location.reload(), r.mail_status === 'failed' ? 1800 : 400);
            } catch (err) {
                toast(err.message, 'error');
                btn.disabled = false;
            }
        });

        // ------------------------------------------------------------ αποστολή με κατάσταση / προεπισκόπηση
        $$('[data-tk-send-as]', form).forEach((b) => b.addEventListener('click', () => {
            const sel = form.querySelector('select[name="status_id"]');
            if (sel) sel.value = b.dataset.tkSendAs;
            form.requestSubmit($('[data-tk-send]', form));
        }));
        $('[data-tk-preview]', form)?.addEventListener('click', async () => {
            const html = editor.get();
            if (kindInput.value === 'note') { toast('Οι εσωτερικές σημειώσεις δεν στέλνονται με email.', 'info'); return; }
            if (!html) { toast('Γράψτε πρώτα το μήνυμα.', 'error'); editor.focus(); return; }
            const val = (n) => form.querySelector(`[name="${n}"]`)?.value || '';
            try {
                const r = await post('/preview', { body: html, kind: kindInput.value, to: val('to'), cc: val('cc'), bcc: val('bcc') });
                const dlg = document.createElement('dialog');
                dlg.className = 'tk-dialog tk-preview';
                dlg.innerHTML = `<header><h3>Προεπισκόπηση email</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></header>
                    <dl class="tk-preview-meta"></dl><iframe sandbox title="Σώμα email"></iframe>
                    <footer><span class="muted small">Τα συνημμένα του συντάκτη επισυνάπτονται κατά την αποστολή.</span><span class="spacer"></span><button type="button" class="btn btn-ghost" data-close>Κλείσιμο</button></footer>`;
                const meta = $('.tk-preview-meta', dlg);
                [['Από', r.from], ['Μέσω', r.via], ['Προς', r.to], ['Κοιν.', r.cc], ['Κρυφή κοιν.', r.bcc], ['Θέμα', r.subject]].forEach(([k, v]) => {
                    if (!v) return;
                    const dt = document.createElement('dt'); dt.textContent = k;
                    const dd = document.createElement('dd'); dd.textContent = v;
                    meta.append(dt, dd);
                });
                // το σώμα σε iframe χωρίς scripts (sandbox): εμφανίζεται όπως σε πρόγραμμα email
                $('iframe', dlg).srcdoc = `<!doctype html><meta charset="utf-8"><body style="margin:16px;background:#fff">${r.html}</body>`;
                document.body.append(dlg);
                $$('[data-close]', dlg).forEach((c) => c.addEventListener('click', () => dlg.close()));
                dlg.addEventListener('close', () => dlg.remove());
                dlg.showModal();
            } catch (err) { toast(err.message, 'error'); }
        });

        // ------------------------------------------------------------ παρουσία (ανίχνευση σύγκρουσης)
        let typing = false;
        let typingT;
        editor.area.addEventListener('input', () => { typing = true; clearTimeout(typingT); typingT = setTimeout(() => { typing = false; }, 8000); });
        const presenceBox = $('[data-tk-presence]');
        const collision = $('[data-tk-collision]', form);
        const banner = $('[data-tk-new]');
        const beat = async () => {
            if (document.hidden) return;
            try {
                const r = await post('/presence', { typing: typing ? '1' : '0', last: String(lastId) });
                presenceBox.innerHTML = r.others.length
                    ? `${r.others.map((o) => `<span class="tk-chip${o.typing ? ' is-typing' : ''}" title="${o.typing ? 'Γράφει απάντηση' : 'Βλέπει το ticket'}">${esc(o.name)}${o.typing ? ' ✎' : ''}</span>`).join('')}`
                    : '';
                const writers = r.others.filter((o) => o.typing);
                collision.hidden = !writers.length;
                collision.textContent = writers.length ? `Προσοχή: ${writers.map((o) => o.name).join(', ')} γράφει ήδη απάντηση σε αυτό το ticket.` : '';
                if (r.new.length) {
                    banner.hidden = false;
                    $('[data-tk-new-text]', banner).textContent = r.new.length === 1
                        ? `Νέο μήνυμα από ${r.new[0].author || 'σύστημα'}.`
                        : `${r.new.length} νέα μηνύματα.`;
                }
            } catch (err) { /* σιωπηλά */ }
        };
        beat();
        setInterval(beat, 15000);
        $('[data-tk-reload]')?.addEventListener('click', () => location.reload());
        window.addEventListener('pagehide', () => {
            const body = new URLSearchParams({ leave: '1', _token: APP.csrf || '' });
            navigator.sendBeacon?.(`${base}/presence`, body);
        });
    }
})();

/* ---------------------------------------------------------- ρυθμίσεις tickets */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, toast, $, $$ } = window.CRM;
    const APP = window.APP || { base: '' };
    const ask = (t) => (window.confirmDialog ? window.confirmDialog(t) : Promise.resolve(window.confirm(t)));

    // Εμφάνιση / απόκρυψη φορμών
    $$('[data-tks-toggle]').forEach((b) => b.addEventListener('click', () => {
        const el = $(b.dataset.tksToggle);
        if (!el) return;
        el.hidden = !el.hidden;
        if (!el.hidden) el.querySelector('input:not([type=hidden]), select, textarea')?.focus();
    }));

    // IMAP πεδία μόνο για IMAP
    $$('[data-tks-provider]').forEach((s) => {
        const sync = () => { const box = s.closest('form').querySelector('[data-tks-imap]'); if (box) box.hidden = s.value !== 'imap'; };
        s.addEventListener('change', sync);
        sync();
    });

    // Headers εισερχόμενου email (κείμενο, χωρίς HTML)
    $$('[data-tk-headers]').forEach((b) => b.addEventListener('click', async () => {
        try {
            const r = await api(`${APP.base || ''}/tickets/messages/${b.dataset.tkHeaders}/headers`);
            const dlg = document.createElement('dialog');
            dlg.className = 'tk-dialog tk-headers';
            dlg.innerHTML = `<header><h3>Headers email</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></header>
                <p class="muted small"></p><pre></pre>
                <footer><button type="button" class="btn btn-ghost" data-copy>Αντιγραφή</button><span class="spacer"></span><button type="button" class="btn btn-ghost" data-close>Κλείσιμο</button></footer>`;
            $('p', dlg).textContent = [r.mailbox && `Mailbox: ${r.mailbox}`, r.message_id && `Message-ID: ${r.message_id}`].filter(Boolean).join(' · ');
            $('pre', dlg).textContent = r.headers || '(δεν αποθηκεύτηκαν headers)';
            $('[data-copy]', dlg).addEventListener('click', async () => { try { await navigator.clipboard.writeText(r.headers); toast('Αντιγράφηκε.', 'success'); } catch { toast('Δεν ήταν δυνατή η αντιγραφή.', 'error'); } });
            document.body.append(dlg);
            $$('[data-close]', dlg).forEach((c) => c.addEventListener('click', () => dlg.close()));
            dlg.addEventListener('close', () => dlg.remove());
            dlg.showModal();
        } catch (err) { toast(err.message, 'error'); }
    }));

    // Αρχείο email: επιλογή αποτυχημένων για επανάληψη
    $$('[data-tk-log]').forEach((f) => {
        const boxes = () => $$('input[name="ids[]"]', f);
        const btn = $('[data-tk-log-retry]', f);
        const sync = () => { if (btn) btn.disabled = !boxes().some((c) => c.checked); };
        $('[data-tk-log-all]', f)?.addEventListener('change', (e) => { boxes().forEach((c) => { c.checked = e.target.checked; }); sync(); });
        boxes().forEach((c) => c.addEventListener('change', sync));
    });

    // Ενέργειες mailbox: δοκιμή, έλεγχος, αφαίρεση
    $$('[data-tks-box]').forEach((b) => b.addEventListener(b.type === 'checkbox' ? 'change' : 'click', async () => {
        if (b.dataset.ask && !(await ask(b.dataset.ask))) return;
        const isSwitch = b.type === 'checkbox';
        const old = b.innerHTML;
        b.disabled = true;
        if (!isSwitch) b.textContent = '…';
        try {
            const r = await api(`${APP.base || ''}/settings/tickets/email/mailboxes/${b.dataset.tksBox}/action`, { method: 'POST', body: { action: b.dataset.action } });
            toast(r.message, 'success');
            if (b.dataset.action !== 'test') setTimeout(() => location.reload(), 900);
        } catch (err) {
            toast(err.message, 'error');
            if (isSwitch) b.checked = !b.checked;
        } finally { b.disabled = false; if (!isSwitch) b.innerHTML = old; }
    }));

    // Ταξινόμηση με σύρσιμο (γραμμές πίνακα ή λίστας)
    $$('[data-tks-sortable]').forEach((list) => {
        const body = list.tagName === 'TABLE' ? list.tBodies[0] : list;
        const items = () => Array.from(body.children).filter((r) => r.dataset.id);
        let dragged = null;
        items().forEach((it) => {
            const handle = it.querySelector('.tks-drag');
            if (!handle) return;
            handle.addEventListener('mousedown', () => { it.draggable = true; });
            it.addEventListener('dragstart', (e) => { dragged = it; it.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; });
            it.addEventListener('dragend', async () => {
                it.draggable = false;
                it.classList.remove('dragging');
                // οι γραμμές επεξεργασίας ακολουθούν τη γραμμή τους
                items().forEach((r) => { const edit = body.querySelector(`#${CSS.escape(r.nextElementSibling?.id || '_')}`); if (edit && edit.classList.contains('tks-edit-row')) r.after(edit); });
                const ids = new URLSearchParams();
                items().forEach((r) => ids.append('ids[]', r.dataset.id));
                try { await api(list.dataset.tksSortable, { method: 'POST', body: ids }); toast('Η σειρά αποθηκεύτηκε.', 'success'); } catch (err) { toast(err.message, 'error'); }
            });
            it.addEventListener('dragover', (e) => {
                if (!dragged || dragged === it) return;
                e.preventDefault();
                const r = it.getBoundingClientRect();
                const after = e.clientY > r.top + r.height / 2;
                const ref = after ? (it.nextElementSibling?.classList.contains('tks-edit-row') ? it.nextElementSibling : it) : it;
                ref[after ? 'after' : 'before'](dragged);
            });
        });
    });

    // Φόρμα με σφάλμα: ξανανοίγει με ό,τι είχε γραφτεί (πριν σχεδιαστούν οι επεξεργαστές)
    const FORM_KEY = 'softify.tks.form';
    if (document.querySelector('[data-tks-errors]')) {
        try {
            const st = JSON.parse(sessionStorage.getItem(FORM_KEY) || 'null');
            const f = st && [...document.querySelectorAll('.tks-main form')].find((x) => x.getAttribute('action') === st.action);
            if (f) {
                [...f.elements].forEach((el) => {
                    if (!el.name || el.name === '_token' || el.type === 'file' || el.tagName === 'BUTTON') return;
                    const v = st.values[el.name] || [];
                    if (el.type === 'checkbox' || el.type === 'radio') el.checked = v.includes(el.value);
                    else if (v.length) el.value = v.length > 1 && el.name.endsWith('[]') ? el.value : v[0];
                });
                for (let c = f.closest('[hidden]'); c; c = c.parentElement?.closest('[hidden]')) c.hidden = false;
                f.querySelector('[data-tks-scope]')?.dispatchEvent(new Event('change'));
                setTimeout(() => f.scrollIntoView({ block: 'center' }), 50);
            }
        } catch (e) { /* */ }
    }
    sessionStorage.removeItem(FORM_KEY);
    document.addEventListener('submit', (e) => {
        const f = e.target;
        if (!(f instanceof HTMLFormElement) || !f.closest('.tks-main') || (f.method || '').toLowerCase() !== 'post') return;
        f.querySelectorAll('[data-tks-builder]').forEach((b) => b.dispatchEvent(new Event('tks:sync')));
        const values = {};
        new FormData(f).forEach((v, k) => { if (k !== '_token' && typeof v === 'string') (values[k] ||= []).push(v); });
        sessionStorage.setItem(FORM_KEY, JSON.stringify({ action: f.getAttribute('action'), values }));
    }, true);

    // Επεξεργαστές συνθηκών / ενεργειών / κλιμακώσεων (κανόνες, SLA, macros)
    const schemaEl = document.getElementById('tks-schema');
    if (schemaEl) {
        const S = JSON.parse(schemaEl.textContent || '{}');
        const el = (tag, attrs = {}, kids = []) => {
            const n = document.createElement(tag);
            Object.entries(attrs).forEach(([k, v]) => { if (k === 'text') n.textContent = v; else n.setAttribute(k, v); });
            kids.forEach((c) => n.append(c));
            return n;
        };
        const select = (pairs, value, label) => {
            const s = el('select', { class: 'input input-sm', 'aria-label': label });
            pairs.forEach(([v, l]) => s.append(el('option', { value: v, text: l })));
            if (value !== undefined && value !== null && [...s.options].some((o) => o.value === String(value))) s.value = String(value);
            return s;
        };
        const removeBtn = (row, sync) => {
            const b = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', title: 'Αφαίρεση', 'aria-label': 'Αφαίρεση', text: '✕' });
            b.addEventListener('click', () => { row.remove(); sync(); });
            return b;
        };
        const valueInput = (type, src, value, label) => {
            if (type === 'none' || type === 'bool') return null;
            if (type === 'textarea') { const t = el('textarea', { class: 'input input-sm', rows: '2', 'aria-label': label, maxlength: '5000', placeholder: 'Κείμενο (δέχεται μεταβλητές, π.χ. {ticket.number})' }); t.value = value || ''; return t; }
            if (type === 'text') { const t = el('input', { class: 'input input-sm', 'aria-label': label, maxlength: '500' }); t.value = value || ''; return t; }
            return select(S.options[src] || [], value, label);
        };

        // Συνθήκες
        const condRow = (c, sync) => {
            const row = el('div', { class: 'tks-brow' });
            const fsel = select(S.fields.map((f) => [f.k, f.l]), c.f, 'Πεδίο');
            const cell = el('span', { class: 'tks-bval' });
            let opSel;
            let val;
            const draw = (keep) => {
                const f = S.fields.find((x) => x.k === fsel.value) || S.fields[0];
                const ops = Object.entries(S.ops[f.t] || {});
                const prevOp = keep ? c.op : opSel?.value;
                opSel = select(ops, prevOp, 'Τελεστής');
                const drawVal = () => {
                    const prev = val ? val.value : (keep ? c.v : '');
                    cell.replaceChildren();
                    val = ['empty', 'not_empty'].includes(opSel.value) ? null : valueInput(f.t, f.s, prev, 'Τιμή');
                    if (val) { cell.append(val); val.addEventListener('input', sync); val.addEventListener('change', sync); }
                    sync();
                };
                opSel.addEventListener('change', () => { keep = false; drawVal(); });
                row.querySelector('.tks-bop')?.replaceChildren(opSel);
                drawVal();
            };
            row.append(fsel, el('span', { class: 'tks-bop' }), cell, removeBtn(row, sync));
            row.read = () => ({ f: fsel.value, op: opSel.value, v: val ? val.value : '' });
            fsel.addEventListener('change', () => { val = null; draw(false); });
            draw(true);
            return row;
        };

        // Ενέργειες
        const actRow = (a, sync) => {
            const row = el('div', { class: 'tks-brow' });
            const asel = select(S.actions.map((x) => [x.k, x.l]), a.a, 'Ενέργεια');
            const cell = el('span', { class: 'tks-bval' });
            let val;
            const draw = (keep) => {
                const d = S.actions.find((x) => x.k === asel.value) || S.actions[0];
                cell.replaceChildren();
                val = valueInput(d.t, d.s, keep ? a.v : '', 'Τιμή');
                if (val) { cell.append(val); val.addEventListener('input', sync); val.addEventListener('change', sync); }
                row.classList.toggle('is-wide', d.t === 'textarea');
                sync();
            };
            asel.addEventListener('change', () => draw(false));
            row.append(asel, cell, removeBtn(row, sync));
            row.read = () => ({ a: asel.value, v: val ? val.value : '' });
            draw(true);
            return row;
        };

        // Κλιμακώσεις SLA: στόχος, πότε, ενέργειες
        const TARGETS = [['first', 'Πρώτη απάντηση'], ['next', 'Επόμενη απάντηση'], ['resolve', 'Επίλυση']];
        const escRow = (x, sync) => {
            const row = el('div', { class: 'tks-esc' });
            const dur = el('input', { class: 'input input-sm', 'aria-label': 'Χρόνος', placeholder: 'π.χ. 30m', maxlength: '20', style: 'width:7em' });
            dur.value = x.after ?? '0';
            const when = select([['before', 'πριν λήξει η προθεσμία'], ['after', 'μετά τη λήξη']], x.when || 'after', 'Πότε');
            const target = select(TARGETS, x.target || 'first', 'Προθεσμία');
            const acts = el('div', { class: 'tks-builder-rows' });
            const add = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', text: '+ Ενέργεια' });
            add.addEventListener('click', () => { acts.append(actRow({ a: 'notify', v: 'assignee' }, sync)); sync(); });
            (x.actions && x.actions.length ? x.actions : [{ a: 'notify', v: 'assignee' }]).forEach((a) => acts.append(actRow(a, sync)));
            [dur, when, target].forEach((i) => { i.addEventListener('input', sync); i.addEventListener('change', sync); });
            const head = el('div', { class: 'tks-brow' }, [dur, when, el('span', { class: 'muted small', text: 'για' }), target, removeBtn(row, sync)]);
            row.append(head, acts, add);
            row.read = () => ({ target: target.value, when: when.value, after: dur.value, actions: [...acts.children].map((r) => r.read()) });
            return row;
        };

        $$('[data-tks-builder]').forEach((b) => {
            const kind = b.dataset.tksBuilder;
            const hidden = b.querySelector('input[type=hidden]');
            const rows = b.querySelector('.tks-builder-rows');
            const empty = b.querySelector('.tks-builder-empty');
            const sync = () => {
                hidden.value = JSON.stringify([...rows.children].map((r) => r.read()));
                if (empty) empty.hidden = rows.children.length > 0;
            };
            const make = kind === 'conditions' ? condRow : kind === 'actions' ? actRow : escRow;
            let initial = [];
            try { initial = JSON.parse(hidden.value || '[]'); } catch (e) { /* */ }
            initial.forEach((v) => rows.append(make(v, sync)));
            b.querySelector('[data-tks-add]').addEventListener('click', () => {
                const blank = kind === 'conditions' ? { f: 'subject', op: 'contains', v: '' } : kind === 'actions' ? { a: 'priority_id', v: '' } : { target: 'first', when: 'before', after: '30m', actions: [] };
                const r = make(blank, sync);
                rows.append(r);
                r.querySelector('select, input')?.focus();
                sync();
            });
            b.closest('form')?.addEventListener('submit', sync);
            b.addEventListener('tks:sync', sync);
            sync();
        });
    }

    // Macros: πεδία ανά εμβέλεια
    $$('[data-tks-scope]').forEach((s) => {
        const f = s.closest('form');
        const sync = () => { f.querySelector('[data-tks-scope-dept]').hidden = s.value !== 'department'; f.querySelector('[data-tks-scope-owner]').hidden = s.value !== 'personal'; };
        s.addEventListener('change', sync);
        sync();
    });

    // Πεδία & ροές: επιλογές μόνο για λίστες, εγκρίνων μόνο για «συγκεκριμένο χρήστη»
    $$('[data-tks-field-type]').forEach((s) => {
        const box = s.closest('form').querySelector('[data-tks-field-options]');
        const sync = () => { box.hidden = !['select', 'multi'].includes(s.value); };
        s.addEventListener('change', sync);
        sync();
    });
    $$('[data-tks-approval]').forEach((s) => {
        const box = s.closest('form').querySelector('[data-tks-approver]');
        const sync = () => { box.hidden = s.value !== 'user'; };
        s.addEventListener('change', sync);
        sync();
    });

    // Προεπισκόπηση μορφής αριθμού
    const fmt = document.querySelector('input[name="number_format"]');
    const sample = $('[data-tk-num-sample]');
    if (fmt && sample) {
        fmt.addEventListener('input', () => {
            const d = new Date();
            sample.textContent = fmt.value.replace(/\{Y\}/g, d.getFullYear()).replace(/\{y\}/g, String(d.getFullYear()).slice(2)).replace(/\{M\}/g, String(d.getMonth() + 1).padStart(2, '0'))
                .replace(/\{(0+)\}/g, (m, z) => '42'.padStart(z.length, '0'));
        });
    }
})();
