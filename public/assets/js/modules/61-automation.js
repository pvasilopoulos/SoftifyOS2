/**
 * Αυτοματισμοί tickets: επεξεργαστής «Πότε / Αν / Τότε», ενεργοποίηση με διακόπτη, δοκιμή σε ticket χωρίς αλλαγές.
 * Το σχήμα (γεγονότα, πεδία, τελεστές, ενέργειες, επιλογές) έρχεται από το #tka-schema.
 * Τα κρυφά πεδία (trigger_opts, conditions, actions) ενημερώνονται σε κάθε αλλαγή, ώστε να τα κρατά και η επαναφορά φόρμας μετά από σφάλμα.
 */
(() => {
    const schemaEl = document.getElementById('tka-schema');
    if (!schemaEl || !window.CRM) return;
    const { api, toast, $$ } = window.CRM;
    const S = JSON.parse(schemaEl.textContent || '{}');
    const FIELDS = Object.fromEntries(S.fields.map((f) => [f.k, f]));
    const ACTIONS = Object.fromEntries(S.actions.map((a) => [a.k, a]));
    const EVENTS = Object.fromEntries(S.events.map((e) => [e.k, e]));
    const NO_VALUE = ['empty', 'not_empty', 'yes', 'no'];
    const WEEKDAYS = S.options.weekdays || [];
    const HINTS = {
        created: 'Μόλις δημιουργηθεί ένα ticket (από email, πύλη, φόρμα ή χειροκίνητα), πριν από το SLA και την αυτόματη ανάθεση.',
        updated: 'Σε κάθε αλλαγή πεδίων· χρειάζεται συνθήκη, π.χ. «Άλλαξε το πεδίο».',
        field_changed: 'Όταν αλλάζει το συγκεκριμένο πεδίο· «από» / «σε» κενά = οποιαδήποτε τιμή.',
        customer_reply: 'Σε κάθε νέο μήνυμα του πελάτη μετά το πρώτο (email ή πύλη).',
        agent_reply: 'Όταν συνεργάτης στέλνει απάντηση στον πελάτη (όχι εσωτερική σημείωση).',
        email_in: 'Σε κάθε εισερχόμενο email, και σε αυτό που ανοίγει το ticket.',
        csat_negative: 'Όταν ο πελάτης αξιολογεί με 1–2 στα 5 (ή «μη ικανοποιημένος»).',
        no_reply: 'Ελέγχεται από το cron: ανοιχτά tickets όπου το τελευταίο μήνυμα του πελάτη δεν έχει απάντηση. Μία φορά ανά μήνυμα πελάτη.',
        idle: 'Ελέγχεται από το cron: ανοιχτά ή σε αναμονή tickets χωρίς καμία κίνηση. Ξανά μόνο μετά από νέα κίνηση.',
        pending_days: 'Ελέγχεται από το cron: tickets που παραμένουν σε αναμονή. Ξανά μόνο αν ξαναμπούν σε αναμονή.',
        sla_warning: 'Ελέγχεται από το cron: όταν μια προθεσμία SLA (πρώτη/επόμενη απάντηση, επίλυση) λήγει μέσα στο διάστημα.',
    };

    const el = (tag, attrs = {}, kids = []) => {
        const n = document.createElement(tag);
        Object.entries(attrs).forEach(([k, v]) => { if (k === 'text') n.textContent = v; else if (v !== null && v !== undefined) n.setAttribute(k, v); });
        kids.forEach((c) => c && n.append(c));
        return n;
    };
    const select = (pairs, value, label, cls = 'input input-sm') => {
        const s = el('select', { class: cls, 'aria-label': label });
        pairs.forEach(([v, l]) => s.append(el('option', { value: v, text: l })));
        if (value !== undefined && value !== null && [...s.options].some((o) => o.value === String(value))) s.value = String(value);
        return s;
    };
    const iconBtn = (text, title, fn) => {
        const b = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', title, 'aria-label': title, text });
        b.addEventListener('click', fn);
        return b;
    };
    const parse = (v, d) => { try { return JSON.parse(v || '') ?? d; } catch (e) { return d; } };

    /** Στοιχείο τιμής για έναν τύπο πεδίου· επιστρέφει { node, read() } */
    const valueControl = (type, src, value, onChange) => {
        if (type === 'bool' || type === 'none') return null;
        let node;
        let read;
        if (type === 'weekdays') {
            const sel = String(value || '').split(',');
            node = el('span', { class: 'tka-days' });
            WEEKDAYS.forEach(([k, l]) => {
                const cb = el('input', { type: 'checkbox', value: k });
                cb.checked = sel.includes(k);
                cb.addEventListener('change', onChange);
                node.append(el('label', { class: 'tka-day', title: l }, [cb, el('span', { text: l.slice(0, 3) })]));
            });
            read = () => [...node.querySelectorAll('input:checked')].map((c) => c.value).join(',');
        } else if (type === 'time') {
            const [a, b] = String(value || '09:00-17:00').split('-');
            const from = el('input', { type: 'time', class: 'input input-sm', 'aria-label': 'Από' });
            const to = el('input', { type: 'time', class: 'input input-sm', 'aria-label': 'Έως' });
            from.value = a || '09:00';
            to.value = b || '17:00';
            [from, to].forEach((i) => i.addEventListener('change', onChange));
            node = el('span', { class: 'tka-time' }, [from, el('span', { text: '–' }), to]);
            read = () => `${from.value}-${to.value}`;
        } else if (type === 'textarea') {
            node = el('textarea', { class: 'input input-sm', rows: '3', maxlength: '5000', 'aria-label': 'Κείμενο', placeholder: 'Κείμενο· δεκτές μεταβλητές, π.χ. {{ticket.number}}' });
            node.value = value || '';
            read = () => node.value;
        } else if (type === 'text' || type === 'number' || !S.options[src]) {
            node = el('input', { class: 'input input-sm', type: type === 'number' ? 'number' : 'text', step: type === 'number' ? 'any' : null, maxlength: '500', 'aria-label': 'Τιμή' });
            node.value = value || '';
            read = () => node.value;
        } else {
            node = select(S.options[src], value, 'Τιμή');
            read = () => node.value;
        }
        if (node.tagName !== 'SPAN') { node.addEventListener('input', onChange); node.addEventListener('change', onChange); }
        return { node, read };
    };

    // ------------------------------------------------------------------ Αν: ομάδες συνθηκών
    const condRow = (c, onChange) => {
        const row = el('div', { class: 'tka-row' });
        const fsel = select(S.fields.map((f) => [f.k, f.l]), c.f, 'Πεδίο');
        const opWrap = el('span', { class: 'tka-op' });
        const valWrap = el('span', { class: 'tka-val' });
        let opSel;
        let ctl = null;
        const drawVal = (v) => {
            valWrap.replaceChildren();
            const f = FIELDS[fsel.value];
            ctl = NO_VALUE.includes(opSel.value) ? null : valueControl(opSel.value === 'regex' ? 'text' : f.t, f.s, v, onChange);
            if (ctl) {
                valWrap.append(ctl.node);
                if (opSel.value === 'regex') ctl.node.placeholder = 'π.χ. ^(τιμολόγιο|invoice)\\s*\\d+';
            }
            onChange();
        };
        const drawOps = (op, v) => {
            const f = FIELDS[fsel.value] || S.fields[0];
            opSel = select(Object.entries(S.ops[f.t] || {}), op, 'Τελεστής');
            opSel.addEventListener('change', () => drawVal(''));
            opWrap.replaceChildren(opSel);
            drawVal(v);
        };
        fsel.addEventListener('change', () => drawOps(null, ''));
        row.append(fsel, opWrap, valWrap, iconBtn('✕', 'Αφαίρεση συνθήκης', () => { row.remove(); onChange(); }));
        row.read = () => ({ f: fsel.value, op: opSel.value, v: ctl ? ctl.read() : '' });
        drawOps(c.op, c.v);
        return row;
    };

    const groupBox = (g, onChange, renumber) => {
        const box = el('div', { class: 'tka-group' });
        const match = select([['all', 'όλες οι συνθήκες'], ['any', 'μία από τις συνθήκες']], g.match || 'all', 'Συνδυασμός συνθηκών');
        match.addEventListener('change', onChange);
        const rows = el('div', { class: 'tka-rows' });
        const title = el('b', { class: 'tka-group-title' });
        const head = el('div', { class: 'tka-group-head' }, [title, el('span', { class: 'muted small', text: 'να ισχύουν' }), match,
            iconBtn('✕', 'Αφαίρεση ομάδας', () => { box.remove(); renumber(); onChange(); })]);
        const add = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', text: '+ Συνθήκη' });
        add.addEventListener('click', () => { const r = condRow({ f: 'subject', op: 'contains', v: '' }, onChange); rows.append(r); r.querySelector('select')?.focus(); onChange(); });
        (g.conds || []).forEach((c) => rows.append(condRow(c, onChange)));
        box.append(head, rows, add);
        box.setTitle = (n) => { title.textContent = `Ομάδα ${n}:`; };
        box.read = () => ({ match: match.value, conds: [...rows.children].map((r) => r.read()) });
        return box;
    };

    // ------------------------------------------------------------------ Τότε: ενέργειες
    const actRow = (a, onChange) => {
        const row = el('div', { class: 'tka-row tka-act' });
        const asel = select(S.actions.map((x) => [x.k, x.l]), a.a, 'Ενέργεια');
        const extra = el('span', { class: 'tka-val' });
        let f = null;
        let v = null;
        let x = null;
        const draw = (keep) => {
            const d = ACTIONS[asel.value] || S.actions[0];
            extra.replaceChildren();
            f = d.f ? select(S.options[d.f] || [], keep ? a.f : null, 'Πεδίο') : null;
            if (f) { f.addEventListener('change', onChange); extra.append(f); }
            v = valueControl(d.t, d.s, keep ? a.v : '', onChange);
            if (v) extra.append(v.node);
            if (d.k === 'webhook' && v) v.node.placeholder = 'Ετικέτα για τον παραλήπτη, π.χ. escalation';
            if ((d.k === 'add_tag' || d.k === 'remove_tag') && v) v.node.placeholder = 'π.χ. vip, κλιμάκωση';
            if (d.k === 'set_field' && v) v.node.placeholder = 'Τιμή (δεκτές μεταβλητές)';
            x = d.x ? el('input', { class: 'input input-sm', maxlength: '1000', placeholder: d.x, 'aria-label': d.x }) : null;
            if (x) { x.value = keep ? (a.t || '') : ''; x.addEventListener('input', onChange); extra.append(x); }
            row.classList.toggle('is-wide', d.t === 'textarea');
            onChange();
        };
        asel.addEventListener('change', () => draw(false));
        const up = iconBtn('↑', 'Μετακίνηση πάνω', () => { row.previousElementSibling?.before(row); onChange(); });
        const down = iconBtn('↓', 'Μετακίνηση κάτω', () => { row.nextElementSibling?.after(row); onChange(); });
        row.append(asel, extra, el('span', { class: 'tka-move' }, [up, down]), iconBtn('✕', 'Αφαίρεση ενέργειας', () => { row.remove(); onChange(); }));
        row.read = () => {
            const out = { a: asel.value, v: v ? v.read() : '' };
            if (f) out.f = f.value;
            if (x && x.value.trim()) out.t = x.value;
            return out;
        };
        draw(true);
        return row;
    };

    // ------------------------------------------------------------------ Πότε: ρυθμίσεις γεγονότος
    const changedSource = (field) => ({ status_id: 'statuses', priority_id: 'priorities', department_id: 'departments', type_id: 'types', category_id: 'categories', assignee_id: 'users', company_id: 'companies' }[field]
        || (field.startsWith('cf:') && S.options[field] ? field : null));

    const whenOpts = (form, onChange) => {
        const evSel = form.querySelector('[data-tka-event]');
        const wrap = form.querySelector('[data-tka-when-opts]');
        const hint = form.querySelector('[data-tka-when-hint]');
        const hidden = form.querySelector('[data-tka-opts]');
        let state = parse(hidden.value, {}) || {};
        let read = () => ({});
        const draw = () => {
            wrap.replaceChildren();
            const ev = EVENTS[evSel.value];
            hint.textContent = HINTS[evSel.value] || '';
            if (ev && ev.opts) {
                const [key, [label, min, max, def]] = Object.entries(ev.opts)[0];
                const inp = el('input', { type: 'number', class: 'input input-sm tka-num', min, max, step: '1', 'aria-label': label });
                inp.value = state[key] ?? def;
                inp.addEventListener('input', onChange);
                wrap.append(el('span', { class: 'muted small', text: `${label}:` }), inp);
                read = () => ({ [key]: Number(inp.value) || def });
            } else if (evSel.value === 'field_changed') {
                const fsel = select([['', 'Επιλέξτε πεδίο…'], ...(S.options.changed || [])], state.field || '', 'Πεδίο που αλλάζει');
                const fromW = el('span');
                const toW = el('span');
                let from;
                let to;
                const ctl = (val, label) => {
                    const src = changedSource(fsel.value);
                    if (!fsel.value || fsel.value === 'assignees') return null;
                    const c = src
                        ? select([['', 'οποιαδήποτε τιμή'], ['__empty', '(κενό)'], ...S.options[src]], val, label)
                        : el('input', { class: 'input input-sm', placeholder: 'οποιαδήποτε τιμή', maxlength: '60', 'aria-label': label });
                    if (!src) c.value = val || '';
                    c.addEventListener('change', onChange);
                    c.addEventListener('input', onChange);
                    return c;
                };
                const drawFT = (keep) => {
                    from = ctl(keep ? state.from : '', 'Από');
                    to = ctl(keep ? state.to : '', 'Σε');
                    fromW.replaceChildren(...(from ? [el('span', { class: 'muted small', text: 'από' }), from] : []));
                    toW.replaceChildren(...(to ? [el('span', { class: 'muted small', text: 'σε' }), to] : []));
                    onChange();
                };
                fsel.addEventListener('change', () => drawFT(false));
                wrap.append(fsel, fromW, toW);
                read = () => ({ field: fsel.value, from: from ? from.value : '', to: to ? to.value : '' });
                drawFT(true);
                return;
            } else {
                read = () => ({});
            }
            onChange();
        };
        evSel.addEventListener('change', () => { state = read(); draw(); });
        draw();
        return () => read();
    };

    // ------------------------------------------------------------------ φόρμα κανόνα
    $$('[data-tka-form]').forEach((form) => {
        const treeIn = form.querySelector('[data-tka-tree]');
        const actsIn = form.querySelector('[data-tka-actions]');
        const optsIn = form.querySelector('[data-tka-opts]');
        const groupsEl = form.querySelector('[data-tka-groups]');
        const actsEl = form.querySelector('[data-tka-acts]');
        let ready = false;
        let readOpts = () => ({});
        const topMatch = select([['all', 'όλες οι ομάδες (και)'], ['any', 'τουλάχιστον μία ομάδα (ή)']], 'all', 'Συνδυασμός ομάδων');
        const topRow = el('div', { class: 'tka-top' }, [el('span', { class: 'muted small', text: 'Να ισχύουν' }), topMatch]);
        const groups = el('div', { class: 'tka-groups' });
        const addGroup = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', text: '+ Ομάδα συνθηκών' });
        const empty = el('p', { class: 'muted small tka-empty', text: 'Καμία συνθήκη: εφαρμόζεται σε κάθε ticket του γεγονότος.' });
        const sync = () => {
            if (!ready) return;
            const gs = [...groups.children].map((g) => g.read());
            topRow.hidden = gs.length < 2;
            empty.hidden = gs.some((g) => g.conds.length);
            treeIn.value = JSON.stringify({ match: topMatch.value, groups: gs });
            actsIn.value = JSON.stringify([...actsEl.children].map((r) => r.read()));
            optsIn.value = JSON.stringify(readOpts());
        };
        const renumber = () => [...groups.children].forEach((g, i) => g.setTitle(i + 1));
        const newGroup = (g) => { const box = groupBox(g, sync, renumber); groups.append(box); renumber(); return box; };
        topMatch.addEventListener('change', sync);
        addGroup.addEventListener('click', () => { const b = newGroup({ match: 'all', conds: [{ f: 'subject', op: 'contains', v: '' }] }); b.querySelector('select')?.focus(); sync(); });
        groupsEl.append(topRow, empty, groups, addGroup);

        const tree = parse(treeIn.value, {});
        topMatch.value = tree.match === 'any' ? 'any' : 'all';
        (tree.groups || []).forEach((g) => newGroup(g));
        parse(actsIn.value, []).forEach((a) => actsEl.append(actRow(a, sync)));
        form.querySelector('[data-tka-add-act]').addEventListener('click', () => { const r = actRow({ a: 'add_tag', v: '' }, sync); actsEl.append(r); r.querySelector('select')?.focus(); sync(); });
        readOpts = whenOpts(form, sync);
        ready = true;
        sync();
        form.addEventListener('submit', sync, true);

        // Δοκιμή σε ticket (χωρίς αλλαγές)
        const out = form.querySelector('[data-tka-test-out]');
        const ticketIn = form.querySelector('[data-tka-test-ticket]');
        const runTest = async () => {
            sync();
            const body = new URLSearchParams();
            new FormData(form).forEach((v, k) => { if (typeof v === 'string') body.append(k, v); });
            body.set('ticket', ticketIn.value.trim());
            out.hidden = false;
            out.replaceChildren(el('p', { class: 'muted small', text: 'Έλεγχος…' }));
            try {
                const r = await api(S.test_url, { method: 'POST', body });
                const ok = (b) => el('span', { class: `tka-mark ${b ? 'is-ok' : 'is-no'}`, text: b ? '✓' : '✕', 'aria-label': b ? 'ισχύει' : 'δεν ισχύει' });
                const res = el('div', { class: `tka-result ${r.matched ? 'is-ok' : 'is-no'}` }, [
                    el('b', { text: `${r.ticket.number} · ${r.ticket.subject}` }),
                    el('div', { text: r.matched ? 'Ο κανόνας ΘΑ εφαρμοζόταν τώρα.' : 'Ο κανόνας ΔΕΝ θα εφαρμοζόταν τώρα.' }),
                ]);
                const list = el('div', { class: 'tka-result-groups' });
                if (!r.groups.length) list.append(el('div', { class: 'muted small', text: 'Χωρίς συνθήκες.' }));
                r.groups.forEach((g, i) => {
                    const gEl = el('div', { class: 'tka-result-group' }, [el('div', {}, [ok(g.ok), el('b', { text: ` Ομάδα ${i + 1} (${g.match === 'any' ? 'μία από' : 'όλες'})` })])]);
                    g.conds.forEach((c) => gEl.append(el('div', { class: 'small' }, [ok(c.ok), el('span', { text: ` ${c.text}` }), c.value !== null ? el('span', { class: 'muted', text: ` · τώρα: ${c.value === '' ? '(κενό)' : c.value}` }) : null])));
                    list.append(gEl);
                });
                const acts = el('div', { class: 'small' }, [el('b', { text: r.matched ? 'Θα εκτελούσε: ' : 'Ενέργειες: ' }), el('span', { text: r.actions.join(' · ') || '—' })]);
                out.replaceChildren(res, list, acts, ...r.notes.map((n) => el('p', { class: 'muted small', text: n })));
            } catch (err) {
                out.replaceChildren(el('p', { class: 'tka-err', text: err.message }));
            }
        };
        form.querySelector('[data-tka-test-run]').addEventListener('click', runTest);
        ticketIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); runTest(); } });
    });

    // Διακόπτης ενεργού / ανενεργού
    $$('[data-tka-toggle]').forEach((cb) => cb.addEventListener('change', async () => {
        cb.disabled = true;
        try {
            const r = await api(cb.dataset.tkaToggle, { method: 'POST', body: new URLSearchParams() });
            cb.checked = !!r.active;
            cb.closest('tr')?.classList.toggle('is-off', !r.active);
            const edit = document.getElementById(`tks-rule-${cb.closest('tr')?.dataset.id}`);
            const box = edit?.querySelector('input[name=active]');
            if (box) box.checked = !!r.active;
            toast(r.message, 'success');
        } catch (err) {
            cb.checked = !cb.checked;
            toast(err.message, 'error');
        } finally { cb.disabled = false; }
    }));
})();
