/* =====================================================================
   Email builder (Ρυθμίσεις tickets → Σχεδίαση email) και αυτόματη συμπλήρωση
   μεταβλητών {{…}} σε πρότυπα, macros και πεδία του builder.
   Το HTML του email παράγεται πάντα στον server· εδώ μόνο επεξεργασία της λίστας blocks.
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, toast, $, $$ } = window.CRM;
    const APP = window.APP || { base: '' };
    const u = (p) => (APP.base || '') + p;
    const ask = (t) => (window.confirmDialog ? window.confirmDialog(t) : Promise.resolve(window.confirm(t)));
    const h = (tag, attrs = {}, ...kids) => {
        const el = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') el.className = v;
            else if (k === 'text') el.textContent = v;
            else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
            else el.setAttribute(k, v === true ? '' : v);
        }
        kids.flat().forEach((c) => c !== null && c !== undefined && el.append(c.nodeType ? c : document.createTextNode(String(c))));
        return el;
    };

    // ================================================================ αυτόματη συμπλήρωση μεταβλητών
    let VARS = null; // [{key,label,vars:[{path,label,type,sample}]}]
    const flatVars = () => (VARS || []).flatMap((g) => g.vars.map((v) => ({ ...v, group: g.label })));
    async function loadVars() {
        if (VARS) return VARS;
        try { VARS = (await api(u('/tickets/vars'))).groups || []; } catch { VARS = []; }
        return VARS;
    }

    const ac = { box: null, el: null, items: [], idx: 0, q: '' };
    function acClose() { if (ac.box) ac.box.hidden = true; ac.el = null; }
    function textBeforeCaret(el) {
        if (el.isContentEditable) {
            const sel = window.getSelection();
            if (!sel.rangeCount) return null;
            const r = sel.getRangeAt(0);
            if (!r.collapsed || r.startContainer.nodeType !== 3 || !el.contains(r.startContainer)) return null;
            return { text: r.startContainer.textContent.slice(0, r.startOffset), rect: r.getBoundingClientRect() };
        }
        if (typeof el.selectionStart !== 'number') return null;
        return { text: el.value.slice(0, el.selectionStart), rect: el.getBoundingClientRect(), input: true };
    }
    function acShow(el) {
        const info = textBeforeCaret(el);
        const m = info && info.text.match(/\{\{\s*([a-z0-9_.]*)$/i);
        if (!m) { acClose(); return; }
        const q = m[1].toLowerCase();
        const list = flatVars().filter((v) => !q || v.path.includes(q) || v.label.toLowerCase().includes(q)).slice(0, 8);
        if (!list.length) { acClose(); return; }
        if (!ac.box) {
            ac.box = h('div', { class: 'eb-ac', role: 'listbox' });
            ac.box.addEventListener('mousedown', (e) => {
                const it = e.target.closest('[data-i]');
                if (!it) return;
                e.preventDefault();
                ac.idx = +it.dataset.i;
                acPick();
            });
            document.body.append(ac.box);
        }
        Object.assign(ac, { el, items: list, idx: 0, q: m[0] });
        ac.box.replaceChildren(...list.map((v, i) => h('div', { class: 'eb-ac-item' + (i === 0 ? ' active' : ''), role: 'option', 'data-i': i },
            h('code', { text: `{{${v.path}}}` }), h('span', { text: v.label }), v.sample ? h('small', { text: v.sample }) : null)));
        const r = info.rect;
        const top = (info.input ? r.bottom : r.bottom + 4) + window.scrollY;
        ac.box.style.top = `${top}px`;
        ac.box.style.left = `${Math.min(r.left + window.scrollX, window.scrollX + document.documentElement.clientWidth - 340)}px`;
        ac.box.hidden = false;
    }
    function acPick() {
        const v = ac.items[ac.idx];
        const el = ac.el;
        if (!v || !el) return;
        insertVar(el, `{{${v.path}}}`, ac.q.length);
        acClose();
    }
    /** Εισαγωγή κειμένου στη θέση του κέρσορα (αντικαθιστώντας τους $back χαρακτήρες πριν από αυτόν) */
    function insertVar(el, text, back = 0, range = null) {
        if (el.isContentEditable) {
            el.focus();
            const sel = window.getSelection();
            if (range) { sel.removeAllRanges(); sel.addRange(range); }
            if (!sel.rangeCount || !el.contains(sel.getRangeAt(0).startContainer)) {
                const r = document.createRange(); r.selectNodeContents(el); r.collapse(false); sel.removeAllRanges(); sel.addRange(r);
            }
            const r = sel.getRangeAt(0);
            if (back && r.startContainer.nodeType === 3) r.setStart(r.startContainer, Math.max(0, r.startOffset - back));
            r.deleteContents();
            const node = document.createTextNode(text);
            r.insertNode(node);
            r.setStartAfter(node); r.collapse(true);
            sel.removeAllRanges(); sel.addRange(r);
        } else {
            const start = (el.selectionStart ?? el.value.length) - back;
            const end = el.selectionEnd ?? el.value.length;
            el.value = el.value.slice(0, start) + text + el.value.slice(end);
            el.focus();
            el.selectionStart = el.selectionEnd = start + text.length;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }
    function attachVars(el) {
        if (el.dataset.ebVarsOn) return;
        el.dataset.ebVarsOn = '1';
        el.addEventListener('input', () => { if (VARS) acShow(el); else loadVars().then(() => acShow(el)); });
        el.addEventListener('keydown', (e) => {
            if (ac.el !== el || !ac.box || ac.box.hidden) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                ac.idx = (ac.idx + (e.key === 'ArrowDown' ? 1 : ac.items.length - 1)) % ac.items.length;
                $$('.eb-ac-item', ac.box).forEach((it, i) => it.classList.toggle('active', i === ac.idx));
            } else if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault(); acPick();
            } else if (e.key === 'Escape') {
                e.preventDefault(); acClose();
            }
        });
        el.addEventListener('blur', () => setTimeout(() => { if (ac.el === el) acClose(); }, 150));
    }
    window.TkVars = { attach: attachVars, insert: insertVar, load: loadVars };

    // Πρότυπα / macros: αυτόματη συμπλήρωση και panel μεταβλητών με αναζήτηση
    $$('[data-tk-vars]').forEach(attachVars);
    $$('[data-tk-vars-panel]').forEach(async (panel) => {
        let last = null;
        document.addEventListener('focusin', (e) => { if (e.target.matches?.('[data-tk-vars]')) last = e.target; });
        const list = $('[data-tk-vars-list]', panel);
        const search = $('[data-tk-vars-search]', panel);
        await loadVars();
        const draw = () => renderVarList(list, search.value, (path) => {
            const act = document.activeElement;
            const target = act?.matches?.('[data-tk-vars]') ? act : last;
            if (!target || !document.body.contains(target)) { toast('Πατήστε πρώτα στο πεδίο κειμένου όπου θέλετε τη μεταβλητή.', 'info'); return; }
            insertVar(target, `{{${path}}}`);
        });
        search.addEventListener('input', draw);
        draw();
    });

    function renderVarList(list, q, onPick) {
        q = (q || '').trim().toLowerCase();
        const groups = (VARS || []).map((g) => ({ ...g, vars: g.vars.filter((v) => !q || v.path.includes(q) || v.label.toLowerCase().includes(q) || g.label.toLowerCase().includes(q)) }))
            .filter((g) => g.vars.length);
        list.replaceChildren(...(groups.length ? groups.map((g) => h('details', { class: 'eb-var-group', open: q !== '' || g.key === 'ticket' || g.key === 'customer' },
            h('summary', {}, h('span', { text: g.label }), h('small', { class: 'muted', text: String(g.vars.length) })),
            ...g.vars.map((v) => h('button', { type: 'button', class: 'eb-var', title: v.sample ? `Δείγμα: ${v.sample}` : v.label, onmousedown: (e) => e.preventDefault(), onclick: () => onPick(v.path) },
                h('code', { text: `{{${v.path}}}` }), h('span', { text: v.label }), v.sample ? h('small', { text: v.sample }) : null))))
            : [h('p', { class: 'muted small', text: 'Καμία μεταβλητή.' })]));
    }

    // ================================================================ λίστα πλαισίων
    const dialogs = (scope) => {
        $$('[data-ebl-open]', scope).forEach((b) => b.addEventListener('click', () => {
            const d = $(`[data-ebl-dialog="${b.dataset.eblOpen}"]`, scope);
            d?.showModal();
            $('input:not([type=hidden]):not([type=radio]), select', d)?.focus();
        }));
        $$('[data-ebl-close], [data-eb-dialog-close]', scope).forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
        $$('dialog.eb-dialog', scope).forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
    };
    const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

    (function layoutList() {
        const box = $('[data-ebl]');
        if (!box) return;
        const cfg = JSON.parse($('[data-ebl-data]').textContent);
        dialogs(box);

        // νέο πλαίσιο: το όνομα ακολουθεί το έτοιμο μέχρι να το αλλάξει ο χρήστης· έλεγχος μοναδικότητας
        const nf = $('[data-ebl-new-form]', box);
        if (nf) {
            const nameIn = $('[data-ebl-new-name]', nf);
            const err = $('[data-ebl-new-err]', nf);
            let auto = '';
            const check = debounce(async () => {
                const v = nameIn.value.trim();
                if (!v) { err.textContent = ''; return; }
                try {
                    const r = await api(`${cfg.check}?${new URLSearchParams({ name: v })}`);
                    err.textContent = r.taken ? `Υπάρχει ήδη πλαίσιο «${v}»· το νέο θα πάρει αριθμό, π.χ. «${v} (2)».` : '';
                } catch { err.textContent = ''; }
            }, 350);
            nameIn.addEventListener('input', () => { auto = ''; check(); });
            $$('[data-ebl-preset]', nf).forEach((r) => r.addEventListener('change', () => {
                if (!nameIn.value.trim() || nameIn.value === auto) { nameIn.value = auto = r.dataset.eblPreset; check(); }
            }));
            const first = $('[data-ebl-preset]:checked', nf);
            if (first && !nameIn.value) { nameIn.value = auto = first.dataset.eblPreset; }
        }
        // brand kit: χρώμα ↔ κωδικός
        const kc = $('[data-ebl-kit-color]', box);
        const kh = $('[data-ebl-kit-hex]', box);
        kc?.addEventListener('input', () => { kh.value = kc.value; });
        kh?.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(kh.value)) kc.value = kh.value; });

        const grid = $('[data-ebl-grid]', box);
        if (!grid) return;
        const items = $$('[data-ebl-item]', grid);
        const q = $('[data-ebl-q]', box);
        const f = Object.fromEntries($$('[data-ebl-f]', box).map((s) => [s.dataset.eblF, s]));
        const sort = $('[data-ebl-sort]', box);
        const count = $('[data-ebl-count]', box);
        const empty = $('[data-ebl-empty]', box);
        const LS = 'ebl.prefs';
        let prefs = {};
        try { prefs = JSON.parse(localStorage.getItem(LS) || '{}'); } catch { prefs = {}; }
        if (prefs.sort && sort) sort.value = prefs.sort;
        if (prefs.state && f.state && [...f.state.options].some((o) => o.value === prefs.state)) f.state.value = prefs.state;

        const setView = (v) => {
            grid.classList.toggle('is-list', v === 'list');
            $$('[data-ebl-view]', box).forEach((b) => { b.classList.toggle('active', b.dataset.eblView === v); b.setAttribute('aria-pressed', String(b.dataset.eblView === v)); });
        };
        setView(prefs.view || 'grid');
        $$('[data-ebl-view]', box).forEach((b) => b.addEventListener('click', () => { prefs.view = b.dataset.eblView; setView(prefs.view); save(); }));
        const save = () => { try { localStorage.setItem(LS, JSON.stringify(prefs)); } catch { /* ιδιωτική περιήγηση */ } };

        function apply() {
            const text = (q?.value || '').trim().toLowerCase();
            const st = f.state?.value || 'active';
            const cat = f.cat?.value || '';
            const by = f.by?.value || '';
            let shown = 0;
            items.forEach((it) => {
                const d = it.dataset;
                const arch = d.archived === '1';
                const use = +d.use;
                const okState = { active: !arch, used: !arch && use > 0, unused: !arch && use === 0, default: d.default === '1', archived: arch, all: true }[st] ?? true;
                const ok = okState && (!text || d.search.includes(text)) && (!cat || (cat === '-' ? d.cat === '' : d.cat === cat)) && (!by || d.by === by);
                it.hidden = !ok;
                if (ok) shown++;
            });
            const s = sort?.value || 'default';
            const cmp = {
                default: (a, b) => (+b.dataset.default - +a.dataset.default) || a.dataset.name.localeCompare(b.dataset.name, 'el'),
                name: (a, b) => a.dataset.name.localeCompare(b.dataset.name, 'el'),
                updated: (a, b) => b.dataset.updated.localeCompare(a.dataset.updated),
                created: (a, b) => b.dataset.created.localeCompare(a.dataset.created),
                usage: (a, b) => (+b.dataset.use - +a.dataset.use) || a.dataset.name.localeCompare(b.dataset.name, 'el'),
            }[s];
            items.slice().sort(cmp).forEach((it) => grid.append(it));
            count.textContent = shown === items.length ? `${items.length} πλαίσια` : `${shown} από ${items.length} πλαίσια`;
            empty.hidden = shown > 0;
        }
        q?.addEventListener('input', apply);
        Object.values(f).forEach((s) => s.addEventListener('change', () => { if (s === f.state) { prefs.state = s.value; save(); } apply(); }));
        sort?.addEventListener('change', () => { prefs.sort = sort.value; save(); apply(); });
        $('[data-ebl-reset]', box)?.addEventListener('click', () => {
            if (q) q.value = '';
            Object.values(f).forEach((s) => { s.value = s === f.state ? 'all' : ''; });
            apply();
        });
        // «/» εστιάζει στην αναζήτηση
        document.addEventListener('keydown', (e) => {
            if (e.key === '/' && !e.target.closest('input, textarea, select, [contenteditable]')) { e.preventDefault(); q?.focus(); }
        });
        apply();

        // μετονομασία στη θέση της (με έλεγχο μοναδικότητας)
        items.forEach((it) => {
            const form = $('[data-ebl-rename-form]', it);
            const row = $('.ebl-name-row', it);
            const input = $('input[name=name]', form);
            const err = $('[data-ebl-rename-err]', form);
            const open = () => {
                document.activeElement?.closest('[data-dropdown]')?.classList.remove('open');
                form.hidden = false; row.hidden = true; err.textContent = '';
                input.focus(); input.select();
            };
            const close = () => { form.hidden = true; row.hidden = false; input.value = $('[data-ebl-name-text]', it).textContent; $('[data-ebl-rename]', it)?.focus(); };
            $$('[data-ebl-rename]', it).forEach((b) => b.addEventListener('click', open));
            $('[data-ebl-rename-cancel]', form).addEventListener('click', close);
            input.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.preventDefault(); close(); } });
            input.addEventListener('input', debounce(async () => {
                const v = input.value.trim();
                if (!v) { err.textContent = 'Γράψτε ένα όνομα.'; return; }
                try { const r = await api(`${cfg.check}?${new URLSearchParams({ name: v, id: it.dataset.id })}`); err.textContent = r.taken ? 'Υπάρχει ήδη πλαίσιο με αυτό το όνομα.' : ''; } catch { /* */ }
            }, 300));
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = $('button.btn-primary', form);
                btn.disabled = true;
                try {
                    const r = await api(cfg.rename.replace('{id}', it.dataset.id), { method: 'POST', body: { name: input.value } });
                    $('[data-ebl-name-text]', it).textContent = r.name;
                    it.dataset.name = r.name.toLowerCase();
                    it.dataset.search += ` ${r.name.toLowerCase()}`;
                    $$('[data-ebl-rename]', it).forEach((b) => b.hasAttribute('aria-label') && b.setAttribute('aria-label', `Μετονομασία του «${r.name}»`));
                    close();
                    toast('Το όνομα άλλαξε.', 'success');
                } catch (ex) {
                    err.textContent = ex.message;
                    input.focus();
                } finally { btn.disabled = false; }
            });
        });
    })();

    // ================================================================ builder
    const root = $('[data-eb]');
    if (!root) return;
    const page = $('[data-eb-page]');
    const D = JSON.parse($('[data-eb-data]', root).textContent);
    VARS = D.vars;
    dialogs(page);
    let seq = 0;
    const key = () => `b${++seq}`;
    const strip = (b) => { const { _k, ...rest } = b; return rest; };
    const clone = (o) => JSON.parse(JSON.stringify(o));
    const state = { theme: { ...D.theme }, blocks: D.blocks.map((b) => ({ ...b, _k: key() })) };
    let sel = [];          // επιλεγμένα blocks (κλειδιά)· το τελευταίο είναι το «κύριο»
    let dirty = false;
    let lastField = null;  // τελευταίο πεδίο (για εισαγωγή μεταβλητής από το panel)
    let lastRange = null;
    let ticketId = null;
    let lastIssues = [];
    const list = $('[data-eb-blocks]', root);
    const frame = $('[data-eb-frame]', root);
    const stateEl = $('[data-eb-state]', page);
    const nameEl = $('[data-eb-name]', page);
    const nameErr = $('[data-eb-name-err]', page);
    const propsBox = $('[data-eb-props]', root);
    const propsBody = $('[data-eb-props-body]', root);
    const propsTitle = $('[data-eb-props-title]', root);
    const uiTpl = $('[data-eb-ui-icons]', root);
    const UI = (n) => { const t = uiTpl?.content.querySelector(`[data-i="${n}"] svg`); return t ? t.cloneNode(true) : h('span', { text: '•' }); };
    const primary = () => state.blocks.find((b) => b._k === sel[sel.length - 1]) || null;
    const idxOf = (k) => state.blocks.findIndex((b) => b._k === k);
    const label = (b) => b.label_note || D.types[b.type]?.label || b.type;

    const DEF = {
        header: { logo: 1, logo_url: '', title: '', subtitle: '', align: 'left', style: 'plain' },
        text: { html: '<p>Νέο κείμενο…</p>' },
        button: { label: 'Δείτε το αίτημα', url: '{{ticket.portal_link}}', align: 'left', bg: '' },
        buttons: { items: [{ label: 'Δείτε το αίτημα', url: '{{ticket.portal_link}}', bg: '', style: 'solid' }, { label: 'Βάση γνώσεων', url: '{{portal.home}}', bg: '', style: 'outline' }], align: 'left' },
        image: { src: '', alt: '', href: '', width: 600, align: 'center' },
        columns: { cols: [{ html: '<p>Στήλη 1</p>' }, { html: '<p>Στήλη 2</p>' }] },
        ticket: { title: 'Στοιχεία αιτήματος', rows: D.ticketRows.slice() },
        social: { items: [{ net: 'website', url: '{{org.website}}' }, { net: 'facebook', url: '' }, { net: 'linkedin', url: '' }], align: 'center', style: 'pill' },
        csat: { title: 'Πώς σας φάνηκε η εξυπηρέτηση;', style: 'stars', low: 'Καθόλου καλή', high: 'Εξαιρετική', align: 'center' },
        divider: { color: '' }, spacer: { height: 24 }, html: { html: '' }, footer: { html: '<p>{{org.name}}</p>' }, signature: {}, content: {},
    };

    // ---- κατάσταση αποθήκευσης
    function setDirty(v = true) {
        dirty = v;
        if (v) stateEl.textContent = 'Μη αποθηκευμένες αλλαγές';
        stateEl.classList.toggle('is-dirty', v);
    }
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    // ---- αναίρεση / επανάληψη (στιγμιότυπα του σχεδίου)
    const snap = () => JSON.stringify({ theme: state.theme, blocks: state.blocks.map(strip) });
    const undo = [];
    const redo = [];
    let base = snap();
    let savedSnap = base;   // το σχέδιο όπως είναι αποθηκευμένο
    let metaDirty = false;  // όνομα / περιγραφή / κατηγορία
    let histT = null;
    const undoBtn = $('[data-eb-undo]', page);
    const redoBtn = $('[data-eb-redo]', page);
    function record() {
        clearTimeout(histT);
        histT = null;
        const s = snap();
        if (s === base) return;
        undo.push(base);
        if (undo.length > 100) undo.shift();
        redo.length = 0;
        base = s;
        histButtons();
    }
    const histButtons = () => { undoBtn.disabled = !undo.length; redoBtn.disabled = !redo.length; };
    function travel(from, to) {
        if (histT) record();
        if (!from.length) return;
        to.push(base);
        base = from.pop();
        const s = JSON.parse(base);
        const pi = idxOf(sel[sel.length - 1]);
        state.theme = s.theme;
        state.blocks = s.blocks.map((b) => ({ ...b, _k: key() }));
        const keep = state.blocks[Math.min(pi, state.blocks.length - 1)];
        sel = pi >= 0 && keep ? [keep._k] : [];
        syncTheme();
        if (base === savedSnap && !metaDirty) { setDirty(false); stateEl.textContent = `Έκδοση ${D.version} · χωρίς αλλαγές`; } else setDirty();
        drawAll();
        schedulePreview(150);
        histButtons();
    }
    undoBtn.addEventListener('click', () => travel(undo, redo));
    redoBtn.addEventListener('click', () => travel(redo, undo));

    // ---- περίληψη block στη δομή
    const plain = (html) => { const d = document.createElement('div'); d.innerHTML = html || ''; return d.textContent.trim(); };
    function summary(b) {
        switch (b.type) {
            case 'header': return [b.logo ? 'Λογότυπο' : '', b.title].filter(Boolean).join(' · ') || 'Κεφαλίδα';
            case 'text': case 'footer': case 'html': return plain(b.html).slice(0, 70) || '(κενό)';
            case 'button': return `${b.label} → ${b.url || '(χωρίς σύνδεσμο)'}`;
            case 'buttons': return b.items.map((i) => i.label).join(' · ');
            case 'social': return b.items.map((i) => D.social[i.net] || i.net).join(' · ') || '(κανένα)';
            case 'csat': return { stars: 'Αστέρια', emoji: 'Emoji', numbers: 'Αριθμοί 1-5' }[b.style] + (b.title ? ` · ${b.title}` : '');
            case 'image': return b.alt || b.src || '(χωρίς εικόνα)';
            case 'columns': return `${b.cols.length} στήλες`;
            case 'ticket': return `${b.rows.length} γραμμές`;
            case 'spacer': return `${b.height}px`;
            case 'content': return 'Το κείμενο της απάντησης ή του αυτόματου email';
            case 'signature': return 'Υπογραφή συνεργάτη → mailbox → τμήματος';
            default: return '';
        }
    }

    // ---- πεδία επεξεργασίας
    let fid = 0;
    function field(lbl, input, wide = false, hint = '') {
        const id = input.id || (input.matches?.('input, select, textarea') ? (input.id = `ebf${++fid}`) : null);
        return h('div', { class: 'field' + (wide ? ' span-2' : '') }, h('label', { for: id, text: lbl }), input, hint ? h('span', { class: 'muted small', text: hint }) : null);
    }
    function text(o, k, { vars = true, placeholder = '', max = 1000, onInput = null } = {}) {
        const el = h('input', { class: 'input', value: o[k] ?? '', placeholder, maxlength: max });
        el.addEventListener('input', () => { o[k] = el.value; changed(false); onInput?.(); });
        if (vars) attachVars(el);
        el.addEventListener('focus', () => { lastField = el; });
        return el;
    }
    function select(o, k, opts, { num = false, redraw = true } = {}) {
        const el = h('select', { class: 'input' }, ...Object.entries(opts).map(([v, l]) => h('option', { value: v, text: l, selected: String(o[k] ?? '') === v })));
        el.addEventListener('change', () => { o[k] = num ? +el.value : el.value; changed(redraw); });
        return el;
    }
    function color(o, k, fallback = '#4f46e5', autoLabel = 'Αυτόματο') {
        const auto = h('input', { type: 'checkbox', checked: !o[k] });
        const pick = h('input', { type: 'color', value: o[k] || fallback, disabled: !o[k], 'aria-label': 'Χρώμα' });
        auto.addEventListener('change', () => { pick.disabled = auto.checked; if (auto.checked) delete o[k]; else o[k] = pick.value; if (auto.checked && k !== 'box_bg' && k !== 'box_bg_dark') o[k] = ''; changed(false); });
        pick.addEventListener('input', () => { o[k] = pick.value; changed(false); });
        return h('div', { class: 'eb-color' }, pick, h('label', { class: 'check small' }, auto, ` ${autoLabel}`));
    }
    function withLib(input, onPick) {
        return h('div', { class: 'eb-inline' }, input,
            h('button', { type: 'button', class: 'btn btn-ghost btn-sm', title: 'Βιβλιοθήκη εικόνων', onclick: () => openLibrary((u) => { input.value = u; input.dispatchEvent(new Event('input')); onPick?.(u); }) },
                UI('image'), h('span', { class: 'sr-only', text: 'Βιβλιοθήκη εικόνων' })));
    }
    function rte(obj, k = 'html') {
        const area = h('div', { class: 'eb-rte-area', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': 'Κείμενο' });
        area.innerHTML = obj[k] || '';
        const cmd = (c, arg = null) => (e) => {
            e.preventDefault();
            if (c === 'createLink') {
                const link = window.prompt('Διεύθυνση συνδέσμου (https://… ή {{μεταβλητή}})', 'https://');
                if (!link || !/^(https?:|mailto:|\{\{)/i.test(link)) return;
                document.execCommand('createLink', false, link);
            } else document.execCommand(c, false, arg);
            area.dispatchEvent(new Event('input'));
        };
        const btn = (title, c, kid, arg) => h('button', { type: 'button', title, 'aria-label': title, onmousedown: cmd(c, arg) }, kid);
        const bar = h('div', { class: 'eb-rte-bar', role: 'toolbar', 'aria-label': 'Μορφοποίηση' },
            btn('Έντονα', 'bold', h('b', { text: 'B' })), btn('Πλάγια', 'italic', h('i', { text: 'I' })), btn('Υπογράμμιση', 'underline', h('u', { text: 'U' })),
            btn('Λίστα', 'insertUnorderedList', '•'), btn('Αριθμημένη λίστα', 'insertOrderedList', '1.'),
            btn('Επικεφαλίδα', 'formatBlock', 'H', 'h3'), btn('Παράγραφος', 'formatBlock', '¶', 'p'),
            btn('Σύνδεσμος', 'createLink', '🔗'), btn('Χωρίς μορφοποίηση', 'removeFormat', '⌫'),
            h('button', { type: 'button', class: 'eb-rte-var', title: 'Μεταβλητή', onmousedown: (e) => { e.preventDefault(); insertVar(area, '{{'); } }, '{{ }}'));
        area.addEventListener('input', () => { obj[k] = area.innerHTML; changed(false); });
        area.addEventListener('focus', () => { lastField = area; });
        area.addEventListener('keyup', saveRange);
        area.addEventListener('mouseup', saveRange);
        attachVars(area);
        return h('div', { class: 'eb-rte' }, bar, area);
    }
    function saveRange() {
        const s = window.getSelection();
        if (s.rangeCount) lastRange = s.getRangeAt(0).cloneRange();
    }
    const ALIGN = { left: 'Αριστερά', center: 'Κέντρο', right: 'Δεξιά' };
    // λίστα στοιχείων (κουμπιά, κοινωνικά δίκτυα) με προσθήκη / αφαίρεση
    function itemList(b, max, make, row) {
        const wrap = h('div', { class: 'eb-items span-2' });
        const draw = () => {
            wrap.replaceChildren(...b.items.map((it, i) => h('div', { class: 'eb-item-row' },
                h('div', { class: 'eb-item-fields' }, ...row(it, i)),
                h('div', { class: 'eb-item-tools' },
                    h('button', { type: 'button', class: 'btn-icon', title: 'Πάνω', 'aria-label': 'Μετακίνηση πάνω', disabled: i === 0, onclick: () => { b.items.splice(i - 1, 0, b.items.splice(i, 1)[0]); draw(); changed(); } }, '↑'),
                    h('button', { type: 'button', class: 'btn-icon danger', title: 'Αφαίρεση', 'aria-label': 'Αφαίρεση', disabled: b.items.length <= 1 && b.type === 'buttons', onclick: () => { b.items.splice(i, 1); draw(); changed(); } }, UI('x'))))),
            b.items.length < max ? h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => { b.items.push(make()); draw(); changed(); } }, '+ Προσθήκη') : h('p', { class: 'muted small', text: `Έως ${max}.` }));
        };
        draw();
        return wrap;
    }

    function editor(b) {
        const g = h('div', { class: 'form-grid eb-edit' });
        const add = (...els) => g.append(...els);
        switch (b.type) {
            case 'header': {
                const logo = h('input', { type: 'checkbox', checked: !!b.logo });
                logo.addEventListener('change', () => { b.logo = logo.checked ? 1 : 0; changed(); });
                add(h('label', { class: 'check span-2' }, logo, ' Λογότυπο'),
                    field('Λογότυπο (κενό: του θέματος / brand kit)', withLib(text(b, 'logo_url', { placeholder: 'https://…' })), true),
                    field('Τίτλος', text(b, 'title', { placeholder: 'π.χ. Αίτημα {{ticket.number}}' }), true),
                    field('Υπότιτλος', text(b, 'subtitle'), true),
                    field('Στοίχιση', select(b, 'align', { left: 'Αριστερά', center: 'Κέντρο' })),
                    field('Φόντο', select(b, 'style', { plain: 'Χωρίς', soft: 'Απαλό χρώμα', brand: 'Κύριο χρώμα' })));
                break;
            }
            case 'text': case 'footer':
                add(h('div', { class: 'span-2' }, rte(b)));
                break;
            case 'html': {
                const ta = h('textarea', { class: 'input eb-code', rows: 10, spellcheck: 'false' });
                ta.value = b.html || '';
                ta.addEventListener('input', () => { b.html = ta.value; changed(false); });
                ta.addEventListener('focus', () => { lastField = ta; });
                attachVars(ta);
                add(field('HTML', ta, true, 'Scripts, φόρμες, iframes και επικίνδυνα χαρακτηριστικά αφαιρούνται κατά την αποστολή.'));
                break;
            }
            case 'button':
                add(field('Κείμενο', text(b, 'label')), field('Στοίχιση', select(b, 'align', ALIGN)),
                    field('Σύνδεσμος', text(b, 'url', { placeholder: 'https://… ή {{ticket.portal_link}}' }), true), field('Χρώμα', color(b, 'bg'), true));
                break;
            case 'buttons':
                add(field('Στοίχιση', select(b, 'align', ALIGN), true),
                    itemList(b, 3, () => ({ label: 'Κουμπί', url: 'https://', bg: '', style: 'solid' }), (it) => [
                        field('Κείμενο', text(it, 'label')), field('Στυλ', select(it, 'style', { solid: 'Γεμάτο', outline: 'Περίγραμμα' })),
                        field('Σύνδεσμος', text(it, 'url', { placeholder: 'https://… ή {{μεταβλητή}}' }), true), field('Χρώμα', color(it, 'bg'), true)]));
                break;
            case 'social':
                add(field('Στοίχιση', select(b, 'align', ALIGN)), field('Εμφάνιση', select(b, 'style', { pill: 'Χρωματιστά κουμπιά', text: 'Απλοί σύνδεσμοι' })),
                    itemList(b, 9, () => ({ net: Object.keys(D.social).find((n) => !b.items.some((i) => i.net === n)) || 'website', url: 'https://' }), (it) => [
                        field('Δίκτυο', select(it, 'net', D.social)), field('Σύνδεσμος', text(it, 'url', { placeholder: 'https://…' }))]),
                    h('p', { class: 'muted small span-2', text: 'Δίκτυα χωρίς σύνδεσμο δεν εμφανίζονται.' }));
                break;
            case 'csat':
                add(field('Τίτλος', text(b, 'title'), true),
                    field('Μορφή', select(b, 'style', { stars: '★ Αστέρια', emoji: '🙂 Emoji', numbers: '1-5 Αριθμοί' })), field('Στοίχιση', select(b, 'align', { center: 'Κέντρο', left: 'Αριστερά' })),
                    field('Ετικέτα για το 1', text(b, 'low', { max: 40 })), field('Ετικέτα για το 5', text(b, 'high', { max: 40 })),
                    h('p', { class: 'muted small span-2', text: 'Κάθε επιλογή ανοίγει την έρευνα ικανοποίησης με τον βαθμό συμπληρωμένο. Εμφανίζεται μόνο στα email που έχουν σύνδεσμο έρευνας ({{csat.link}}), π.χ. στο email «Επίλυση».' }));
                break;
            case 'image': {
                const src = text(b, 'src', { vars: false, placeholder: 'https://…/εικόνα.png' });
                const w = h('input', { class: 'input', type: 'number', min: 40, max: 800, value: b.width });
                w.addEventListener('input', () => { b.width = +w.value || 600; changed(false); });
                add(field('Εικόνα (https URL)', withLib(src), true), field('Εναλλακτικό κείμενο (alt)', text(b, 'alt'), true, 'Τι δείχνει η εικόνα· διαβάζεται όταν οι εικόνες είναι κλειστές.'),
                    field('Σύνδεσμος (προαιρετικά)', text(b, 'href'), true), field('Πλάτος (px)', w), field('Στοίχιση', select(b, 'align', ALIGN)));
                break;
            }
            case 'columns': {
                const n = h('select', { class: 'input' }, h('option', { value: '2', text: '2 στήλες', selected: b.cols.length === 2 }), h('option', { value: '3', text: '3 στήλες', selected: b.cols.length === 3 }));
                n.addEventListener('change', () => {
                    const c = +n.value;
                    while (b.cols.length < c) b.cols.push({ html: `<p>Στήλη ${b.cols.length + 1}</p>` });
                    b.cols.length = c;
                    changed(); drawProps();
                });
                add(field('Πλήθος', n, true), ...b.cols.map((c, i) => h('div', { class: 'span-2' }, h('span', { class: 'small muted', text: `Στήλη ${i + 1}` }), rte(c))),
                    h('p', { class: 'muted small span-2', text: 'Στο κινητό οι στήλες μπαίνουν η μία κάτω από την άλλη.' }));
                break;
            }
            case 'ticket': {
                const pool = flatVars().filter((v) => /^(ticket|contract|asset|contact|company|agent|assignee)\./.test(v.path) && v.type !== 'html');
                const chosen = h('div', { class: 'eb-rows' });
                const draw = () => chosen.replaceChildren(...b.rows.map((p, i) => {
                    const v = pool.find((x) => x.path === p);
                    return h('span', { class: 'eb-chip' + (v ? '' : ' is-unknown') }, v ? v.label : p,
                        h('button', { type: 'button', title: 'Αφαίρεση', 'aria-label': `Αφαίρεση ${v ? v.label : p}`, onclick: () => { b.rows.splice(i, 1); draw(); changed(); } }, '×'));
                }));
                const addSel = h('select', { class: 'input' }, h('option', { value: '', text: '+ Προσθήκη γραμμής…' }),
                    ...[...new Set(pool.map((v) => v.group))].map((grp) => h('optgroup', { label: grp }, ...pool.filter((v) => v.group === grp).map((v) => h('option', { value: v.path, text: v.label })))));
                addSel.addEventListener('change', () => { if (addSel.value && !b.rows.includes(addSel.value)) { b.rows.push(addSel.value); draw(); changed(); } addSel.value = ''; });
                draw();
                add(field('Τίτλος', text(b, 'title'), true), h('div', { class: 'span-2' }, chosen), field('Γραμμές', addSel, true, 'Οι γραμμές χωρίς τιμή δεν εμφανίζονται.'));
                break;
            }
            case 'divider':
                add(field('Χρώμα', color(b, 'color'), true));
                break;
            case 'spacer': {
                const r = h('input', { type: 'range', min: 4, max: 120, value: b.height, 'aria-label': 'Ύψος' });
                const out = h('span', { class: 'muted small', text: `${b.height}px` });
                r.addEventListener('input', () => { b.height = +r.value; out.textContent = `${b.height}px`; changed(false); });
                add(field('Ύψος', h('div', { class: 'eb-color' }, r, out), true));
                break;
            }
            case 'content':
                add(h('p', { class: 'muted small span-2', text: 'Το κείμενο της απάντησης του συνεργάτη ή του αυτόματου email (πρότυπα email). Υπάρχει πάντα μία φορά και δεν διαγράφεται.' }));
                break;
            case 'signature':
                add(h('p', { class: 'muted small span-2', text: 'Η υπογραφή του συνεργάτη· αν δεν έχει, του mailbox· αλλιώς του τμήματος. Δεν μπαίνει στα αυτόματα email. Χωρίς αυτό το block, η υπογραφή μπαίνει κάτω από το μήνυμα.' }));
                break;
        }
        return g;
    }

    // ---- εμφάνιση & συνθήκη (κοινά σε όλα τα blocks)
    function appearance(b) {
        const g = h('div', { class: 'form-grid eb-edit' });
        g.append(field('Επιπλέον κενό', select(b, 'pad', { '': 'Χωρίς', s: 'Μικρό', m: 'Μεσαίο', l: 'Μεγάλο' }, { redraw: false }) ));
        if (b.type === 'text' || b.type === 'footer') g.append(field('Στοίχιση κειμένου', select(b, 'talign', { '': 'Αριστερά', center: 'Κέντρο', right: 'Δεξιά' }, { redraw: false })));
        g.append(field('Φόντο block', color(b, 'box_bg', '#f1f5f9', 'Χωρίς'), true),
            field('Φόντο στο σκούρο θέμα', color(b, 'box_bg_dark', '#1f2937', 'Αυτόματο'), true));
        const hm = h('input', { type: 'checkbox', checked: !!b.hide_mobile });
        hm.addEventListener('change', () => { if (hm.checked) b.hide_mobile = 1; else delete b.hide_mobile; changed(); });
        g.append(h('label', { class: 'check span-2' }, hm, ' Απόκρυψη στο κινητό'));
        return g;
    }
    function condition(b) {
        const g = h('div', { class: 'form-grid eb-edit' });
        const on = h('input', { type: 'checkbox', checked: !!b.cond });
        const pool = flatVars().filter((v) => v.type !== 'html');
        const draw = () => {
            g.replaceChildren(h('label', { class: 'check span-2' }, on, ' Εμφάνιση μόνο όταν…'));
            if (!b.cond) return;
            const path = h('select', { class: 'input' }, ...[...new Set(pool.map((v) => v.group))].map((grp) => h('optgroup', { label: grp },
                ...pool.filter((v) => v.group === grp).map((v) => h('option', { value: v.path, text: v.label, selected: v.path === b.cond.path })))));
            path.addEventListener('change', () => { b.cond.path = path.value; changed(); });
            const op = select(b.cond, 'op', D.condOps);
            op.addEventListener('change', draw);
            g.append(field('Μεταβλητή', path, true), field('Συνθήκη', op, !['eq', 'neq', 'contains', 'ncontains'].includes(b.cond.op)));
            if (['eq', 'neq', 'contains', 'ncontains'].includes(b.cond.op)) g.append(field('Τιμή', text(b.cond, 'value', { vars: false, max: 200, placeholder: 'π.χ. Υψηλή' })));
            g.append(h('p', { class: 'muted small span-2', text: 'Συγκρίνεται το κείμενο της μεταβλητής, χωρίς διάκριση πεζών/κεφαλαίων. Αν η συνθήκη δεν ισχύει, το block παραλείπεται.' }));
        };
        on.addEventListener('change', () => {
            if (on.checked) b.cond = { path: 'ticket.priority', op: 'eq', value: '' }; else delete b.cond;
            changed(); draw();
        });
        draw();
        return g;
    }

    function drawProps() {
        const b = primary();
        root.classList.toggle('has-sel', !!b);
        if (!b) {
            propsTitle.textContent = 'Ρυθμίσεις';
            propsBody.replaceChildren(h('div', { class: 'eb-props-empty' },
                h('p', { text: 'Επιλέξτε ένα block από τη δομή ή πατήστε πάνω του στην προεπισκόπηση.' }),
                h('dl', { class: 'eb-keys small' },
                    ...[['↑ ↓', 'επιλογή'], ['Alt + ↑ ↓', 'μετακίνηση'], ['Shift / Ctrl + κλικ', 'πολλαπλή επιλογή'], ['Ctrl + D', 'αντίγραφο'], ['Ctrl + C / V', 'αντιγραφή / επικόλληση'], ['Delete', 'διαγραφή'], ['Ctrl + Z', 'αναίρεση'], ['Ctrl + S', 'αποθήκευση']]
                        .flatMap(([k, v]) => [h('dt', {}, h('kbd', { text: k })), h('dd', { text: v })]))));
            return;
        }
        propsTitle.replaceChildren(ICON(b.type), h('span', { text: D.types[b.type]?.label || b.type }));
        const note = h('input', { class: 'input', value: b.label_note || '', maxlength: 60, placeholder: D.types[b.type]?.label || '' });
        note.addEventListener('input', () => { if (note.value.trim()) b.label_note = note.value; else delete b.label_note; changed(false); });
        const sec = (title, body, open = false, badge = null) => h('details', { class: 'eb-sec', open }, h('summary', {}, h('span', { text: title }), badge), body);
        const issues = lastIssues.filter((x) => x.block === idxOf(b._k));
        propsBody.replaceChildren(
            ...(issues.length ? [h('ul', { class: 'eb-issue-list is-inline' }, ...issues.map(issueItem))] : []),
            h('p', { class: 'muted small eb-props-desc', text: D.types[b.type]?.desc || '' }),
            editor(b),
            b.type !== 'content' ? sec('Εμφάνιση', appearance(b), !!(b.pad || b.box_bg || b.box_bg_dark || b.hide_mobile || b.talign)) : null,
            b.type !== 'content' ? sec('Συνθήκη εμφάνισης', condition(b), !!b.cond, b.cond ? h('span', { class: 'eb-flag', title: 'Έχει συνθήκη' }, UI('filter')) : null) : null,
            sec('Όνομα στη δομή', h('div', { class: 'form-grid eb-edit' }, field('Όνομα (δεν εμφανίζεται στο email)', note, true)), !!b.label_note),
            h('div', { class: 'eb-props-actions' },
                b.type !== 'content' ? h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => duplicate() }, UI('copy'), ' Αντίγραφο') : null,
                b.type !== 'content' ? h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => startSnippet() }, UI('folder-plus'), ' Ως τμήμα') : null,
                b.type !== 'content' ? h('button', { type: 'button', class: 'btn btn-ghost btn-sm danger', onclick: () => removeSel() }, UI('trash'), ' Διαγραφή') : null));
    }

    // ---- δομή (λίστα blocks)
    const iconTpl = $('[data-eb-icons]', root);
    const ICON = (name) => { const t = iconTpl?.content.querySelector(`[data-type="${name}"] svg`); return t ? t.cloneNode(true) : h('span', { class: 'eb-ic-dot' }); };
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-multiselectable', 'true');
    function drawList() {
        const pk = sel[sel.length - 1];
        const bad = new Set(lastIssues.filter((x) => x.block !== null && x.level !== 'info').map((x) => x.block));
        list.replaceChildren(...state.blocks.map((b, i) => {
            const isSel = sel.includes(b._k);
            const li = h('li', { class: 'eb-block' + (isSel ? ' selected' : '') + (b._k === pk ? ' primary' : '') + (b.type === 'content' ? ' is-content' : '') + (bad.has(i) ? ' has-issue' : ''),
                'data-k': b._k, role: 'option', 'aria-selected': String(isSel), tabindex: b._k === (pk || state.blocks[0]?._k) ? '0' : '-1',
                'aria-label': `${label(b)}: ${summary(b)}` },
                h('span', { class: 'eb-handle', draggable: 'true', title: 'Σύρετε για μετακίνηση', 'aria-hidden': 'true' }, '⋮⋮'),
                h('span', { class: 'eb-block-ic', 'aria-hidden': 'true' }, ICON(b.type)),
                h('span', { class: 'eb-block-text' }, h('b', { text: label(b) }), h('span', { class: 'muted small', text: summary(b) })),
                h('span', { class: 'eb-block-flags', 'aria-hidden': 'true' },
                    b.cond ? h('span', { class: 'eb-flag', title: 'Εμφανίζεται υπό συνθήκη' }, UI('filter')) : null,
                    b.hide_mobile ? h('span', { class: 'eb-flag', title: 'Κρυφό στο κινητό' }, UI('eye-off')) : null,
                    bad.has(i) ? h('span', { class: 'eb-flag is-warn', title: 'Έχει προβλήματα (δείτε τους ελέγχους)' }, UI('alert')) : null),
                h('span', { class: 'eb-block-tools' },
                    b.type !== 'content' ? h('button', { type: 'button', class: 'btn-icon', tabindex: '-1', title: 'Αντίγραφο', 'aria-label': 'Αντίγραφο block', 'data-act': 'dup' }, UI('copy')) : null,
                    b.type !== 'content' ? h('button', { type: 'button', class: 'btn-icon danger', tabindex: '-1', title: 'Διαγραφή', 'aria-label': 'Διαγραφή block', 'data-act': 'del' }, UI('trash')) : null));
            return li;
        }));
        const n = sel.length;
        const bar = $('[data-eb-sel-bar]', root);
        bar.hidden = n < 2 && !bar.classList.contains('is-naming');
        $('[data-eb-sel-count]', root).textContent = `${n} επιλεγμένα`;
    }
    function drawAll() { drawList(); drawProps(); markFrame(); }

    function select1(k, { add = false, range = false, focus = true, open = true } = {}) {
        if (range && sel.length) {
            const a = idxOf(sel[sel.length - 1]);
            const z = idxOf(k);
            const [lo, hi] = a < z ? [a, z] : [z, a];
            const keys = state.blocks.slice(lo, hi + 1).map((b) => b._k);
            sel = [...new Set([...sel, ...keys.filter((x) => x !== k)]), k];
        } else if (add) {
            sel = sel.includes(k) ? sel.filter((x) => x !== k) : [...sel, k];
        } else sel = k ? [k] : [];
        drawAll();
        if (open && sel.length) root.classList.add('props-open');
        if (focus) list.querySelector(`[data-k="${sel[sel.length - 1]}"]`)?.focus();
    }
    list.addEventListener('click', (e) => {
        const li = e.target.closest('.eb-block');
        if (!li) return;
        const act = e.target.closest('[data-act]')?.dataset.act;
        if (act === 'dup') { sel = [li.dataset.k]; duplicate(); return; }
        if (act === 'del') { sel = [li.dataset.k]; removeSel(); return; }
        select1(li.dataset.k, { add: e.ctrlKey || e.metaKey, range: e.shiftKey });
    });
    list.addEventListener('keydown', (e) => {
        const li = e.target.closest('.eb-block');
        if (!li || e.target !== li) return;
        const i = idxOf(li.dataset.k);
        const mod = e.ctrlKey || e.metaKey;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const j = i + (e.key === 'ArrowDown' ? 1 : -1);
            if (e.altKey) { move(i, j); return; }
            if (state.blocks[j]) select1(state.blocks[j]._k, { range: e.shiftKey, open: false });
        } else if (e.key === 'Home' || e.key === 'End') {
            e.preventDefault();
            select1(state.blocks[e.key === 'Home' ? 0 : state.blocks.length - 1]._k, { open: false });
        } else if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            if (!sel.includes(li.dataset.k)) select1(li.dataset.k);
            root.classList.add('props-open');
            $('input, select, textarea, [contenteditable]', propsBody)?.focus();
        } else if (e.key === 'Delete' || e.key === 'Backspace') {
            e.preventDefault(); removeSel();
        } else if (mod && e.key.toLowerCase() === 'd') {
            e.preventDefault(); duplicate();
        } else if (mod && e.key.toLowerCase() === 'c') {
            e.preventDefault(); copySel();
        } else if (mod && e.key.toLowerCase() === 'v') {
            e.preventDefault(); paste();
        } else if (mod && e.key.toLowerCase() === 'a') {
            e.preventDefault(); sel = state.blocks.map((b) => b._k); drawAll(); list.querySelector(`[data-k="${li.dataset.k}"]`)?.focus();
        } else if (e.key === 'Escape') {
            sel = []; drawAll();
        }
    });

    function move(from, to) {
        if (to < 0 || to >= state.blocks.length) return;
        const [b] = state.blocks.splice(from, 1);
        state.blocks.splice(to, 0, b);
        changed(true, true);
        list.querySelector(`[data-k="${b._k}"]`)?.focus();
        announce(`${label(b)}: θέση ${to + 1} από ${state.blocks.length}`);
    }
    function insertAfterSel(blocks) {
        const pi = sel.length ? Math.max(...sel.map(idxOf)) : state.blocks.length - 1;
        const fresh = blocks.filter((b) => b.type !== 'content').map((b) => ({ ...clone(strip(b)), _k: key() }));
        if (!fresh.length) return [];
        if (state.blocks.length + fresh.length > 60) { toast('Έως 60 blocks σε ένα πλαίσιο.', 'error'); return []; }
        state.blocks.splice(pi + 1, 0, ...fresh);
        sel = fresh.map((b) => b._k);
        changed(true, true);
        requestAnimationFrame(() => list.querySelector(`[data-k="${sel[sel.length - 1]}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
        return fresh;
    }
    function addBlock(type, at = null) {
        const b = { type, ...clone(DEF[type] || {}), _k: key() };
        if (state.blocks.length >= 60) { toast('Έως 60 blocks σε ένα πλαίσιο.', 'error'); return; }
        const pos = at ?? (sel.length ? Math.max(...sel.map(idxOf)) + 1 : state.blocks.length);
        state.blocks.splice(pos, 0, b);
        sel = [b._k];
        root.classList.add('props-open');
        changed(true, true);
        requestAnimationFrame(() => list.querySelector(`[data-k="${b._k}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
    }
    function duplicate() {
        const blocks = state.blocks.filter((b) => sel.includes(b._k) && b.type !== 'content');
        if (blocks.length) { insertAfterSel(blocks); announce('Αντιγράφηκε.'); }
    }
    function removeSel() {
        const gone = state.blocks.filter((b) => sel.includes(b._k) && b.type !== 'content');
        if (!gone.length) { toast('Το block «Μήνυμα» δεν διαγράφεται.', 'info'); return; }
        const first = Math.min(...gone.map((b) => idxOf(b._k)));
        state.blocks = state.blocks.filter((b) => !gone.includes(b));
        const next = state.blocks[Math.min(first, state.blocks.length - 1)];
        sel = next ? [next._k] : [];
        changed(true, true);
        list.querySelector(`[data-k="${sel[0]}"]`)?.focus();
        toast(gone.length === 1 ? `Διαγράφηκε: ${label(gone[0])} · Ctrl+Z για αναίρεση` : `Διαγράφηκαν ${gone.length} blocks · Ctrl+Z για αναίρεση`, 'info');
    }
    const CLIP = 'eb.clipboard';
    function copySel() {
        const blocks = state.blocks.filter((b) => sel.includes(b._k) && b.type !== 'content').map(strip);
        if (!blocks.length) return;
        try { localStorage.setItem(CLIP, JSON.stringify(blocks)); } catch { /* */ }
        toast(blocks.length === 1 ? 'Αντιγράφηκε· Ctrl+V για επικόλληση (και σε άλλο πλαίσιο).' : `Αντιγράφηκαν ${blocks.length} blocks.`, 'success');
    }
    function paste() {
        let blocks = [];
        try { blocks = JSON.parse(localStorage.getItem(CLIP) || '[]'); } catch { blocks = []; }
        if (!Array.isArray(blocks) || !blocks.length) { toast('Δεν έχει αντιγραφεί κάποιο block.', 'info'); return; }
        insertAfterSel(blocks.filter((b) => b && D.types[b.type]));
    }
    const live = h('div', { class: 'sr-only', 'aria-live': 'polite' });
    root.append(live);
    const announce = (t) => { live.textContent = ''; requestAnimationFrame(() => { live.textContent = t; }); };

    // ---- drag & drop (blocks της δομής και από την παλέτα)
    let drag = null; // {k} ή {type}
    const marker = h('li', { class: 'eb-drop', 'aria-hidden': 'true' });
    list.addEventListener('dragstart', (e) => {
        const li = e.target.closest('.eb-block');
        if (!li || !e.target.classList.contains('eb-handle')) return;
        drag = { k: li.dataset.k };
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', 'block');
        e.dataTransfer.setDragImage(li, 20, 20);
        li.classList.add('dragging');
    });
    $$('[data-eb-add]', root).forEach((p) => {
        p.addEventListener('click', () => addBlock(p.dataset.ebAdd));
        p.addEventListener('dragstart', (e) => { drag = { type: p.dataset.ebAdd }; e.dataTransfer.effectAllowed = 'copy'; e.dataTransfer.setData('text/plain', 'new'); });
    });
    const dropIndex = (y) => {
        const items = $$('.eb-block', list);
        const i = items.findIndex((li) => { const r = li.getBoundingClientRect(); return y < r.top + r.height / 2; });
        return i < 0 ? items.length : i;
    };
    list.addEventListener('dragover', (e) => {
        if (!drag) return;
        e.preventDefault();
        const i = dropIndex(e.clientY);
        const items = $$('.eb-block', list);
        if (i < items.length) list.insertBefore(marker, items[i]); else list.append(marker);
    });
    list.addEventListener('dragleave', (e) => { if (!list.contains(e.relatedTarget)) marker.remove(); });
    list.addEventListener('drop', (e) => {
        if (!drag) return;
        e.preventDefault();
        const i = dropIndex(e.clientY);
        marker.remove();
        if (drag.type) addBlock(drag.type, i);
        else {
            const from = idxOf(drag.k);
            if (from >= 0) { const [b] = state.blocks.splice(from, 1); state.blocks.splice(i > from ? i - 1 : i, 0, b); sel = [b._k]; changed(true, true); }
        }
        drag = null;
    });
    document.addEventListener('dragend', () => { drag = null; marker.remove(); $$('.eb-block.dragging', list).forEach((li) => li.classList.remove('dragging')); });

    // ---- αλλαγές → ιστορικό + προεπισκόπηση
    let pvT = null;
    const schedulePreview = (ms = 450) => { clearTimeout(pvT); pvT = setTimeout(preview, ms); };
    function changed(redraw = true, structural = false) {
        setDirty();
        if (structural) { record(); drawAll(); } else {
            if (redraw) drawList();
            else {
                const b = primary();
                const li = b && list.querySelector(`[data-k="${b._k}"]`);
                if (li) { $('.eb-block-text b', li).textContent = label(b); $('.eb-block-text .small', li).textContent = summary(b); }
            }
            clearTimeout(histT);
            histT = setTimeout(record, 600);
        }
        schedulePreview();
    }
    const payload = (extra = {}) => ({ payload: JSON.stringify({ name: nameEl.value, description: metaIn.description.value, category: metaIn.category.value,
        theme: state.theme, blocks: state.blocks.map(strip), ...extra }) });
    const pvState = $('[data-eb-preview-state]', root);
    let pvSeq = 0;
    let frameScroll = 0;
    async function preview() {
        const my = ++pvSeq;
        pvState.textContent = 'Ενημέρωση…';
        try {
            const r = await api(D.urls.preview, { method: 'POST', body: payload({ dark: $('[data-eb-dark]', root).checked, ticket_id: ticketId }) });
            if (my !== pvSeq) return;
            try { frameScroll = frame.contentWindow?.scrollY || 0; } catch { frameScroll = 0; }
            frame.srcdoc = r.html;
            pvState.textContent = `${Math.ceil((r.size || 0) / 1024)} KB`;
            pvState.title = 'Μέγεθος του email (χωρίς την απάντηση)· το Gmail κόβει πάνω από 102 KB';
            lastIssues = r.issues || [];
            drawIssues();
            drawList();
            if (primary()) { const box = $('.eb-issue-list.is-inline', propsBody); if (box || lastIssues.some((x) => x.block === idxOf(sel[sel.length - 1]))) drawPropsIssues(); }
        } catch (err) {
            if (my === pvSeq) pvState.textContent = err.message;
        }
    }
    function drawPropsIssues() {
        const b = primary();
        if (!b) return;
        $('.eb-issue-list.is-inline', propsBody)?.remove();
        const issues = lastIssues.filter((x) => x.block === idxOf(b._k));
        if (issues.length) propsBody.prepend(h('ul', { class: 'eb-issue-list is-inline' }, ...issues.map(issueItem)));
    }
    // προεπισκόπηση: κλικ επιλέγει το block, το επιλεγμένο τονίζεται
    frame.addEventListener('load', () => {
        let doc;
        try { doc = frame.contentDocument; } catch { return; }
        if (!doc) return;
        const st = doc.createElement('style');
        st.textContent = '[data-eb-i]{cursor:pointer}[data-eb-i]:hover>td{outline:2px dashed rgba(99,102,241,.55);outline-offset:-2px}[data-eb-i].eb-sel>td{outline:2px solid #6366f1;outline-offset:-2px}a{cursor:pointer}';
        doc.head?.append(st);
        doc.addEventListener('click', (e) => {
            e.preventDefault(); // οι σύνδεσμοι δεν ανοίγουν μέσα στην προεπισκόπηση
            const tr = e.target.closest('[data-eb-i]');
            const b = tr && state.blocks[+tr.dataset.ebI];
            if (b) select1(b._k, { add: e.ctrlKey || e.metaKey, range: e.shiftKey, focus: false });
        });
        try { frame.contentWindow.scrollTo(0, frameScroll); } catch { /* */ }
        markFrame();
    });
    function markFrame() {
        let doc;
        try { doc = frame.contentDocument; } catch { return; }
        if (!doc) return;
        const idx = new Set(sel.map(idxOf));
        doc.querySelectorAll('[data-eb-i]').forEach((tr) => tr.classList.toggle('eb-sel', idx.has(+tr.dataset.ebI)));
        const p = doc.querySelector(`[data-eb-i="${idxOf(sel[sel.length - 1])}"]`);
        if (p) {
            const r = p.getBoundingClientRect();
            const vh = frame.contentWindow.innerHeight;
            if (r.top < 0 || r.bottom > vh) p.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    }
    $$('[data-eb-device]', root).forEach((b) => b.addEventListener('click', () => {
        $$('[data-eb-device]', root).forEach((x) => { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', String(x === b)); });
        root.classList.toggle('is-mobile', b.dataset.ebDevice === 'mobile');
    }));
    const zoom = $('[data-eb-zoom]', root);
    zoom.addEventListener('change', () => { frame.style.zoom = zoom.value; });
    $('[data-eb-dark]', root).addEventListener('change', () => preview());

    // ---- έλεγχοι ποιότητας
    const issuesBox = $('[data-eb-issues]', root);
    const issuesBtn = $('[data-eb-issues-btn]', root);
    const LV = { error: 'Σφάλμα', warn: 'Προσοχή', info: 'Συμβουλή' };
    function issueItem(x) {
        const b = x.block !== null ? state.blocks[x.block] : null;
        return h('li', { class: `eb-issue is-${x.level}` }, UI(x.level === 'info' ? 'info' : 'alert'),
            h('span', {}, h('span', { class: 'sr-only', text: `${LV[x.level]}: ` }), x.text),
            b ? h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => select1(b._k) }, label(b)) : null);
    }
    function drawIssues() {
        const n = { error: 0, warn: 0, info: 0 };
        lastIssues.forEach((x) => { n[x.level]++; });
        const worst = n.error ? 'error' : n.warn ? 'warn' : n.info ? 'info' : 'ok';
        issuesBtn.className = `eb-issues-btn is-${worst}`;
        $('[data-eb-issues-label]', issuesBtn).textContent = worst === 'ok' ? '✓ Χωρίς προβλήματα' : [n.error && `${n.error} ${n.error === 1 ? 'σφάλμα' : 'σφάλματα'}`, n.warn && `${n.warn} ${n.warn === 1 ? 'προειδοποίηση' : 'προειδοποιήσεις'}`, n.info && `${n.info} ${n.info === 1 ? 'συμβουλή' : 'συμβουλές'}`].filter(Boolean).join(' · ');
        issuesBox.replaceChildren(h('ul', { class: 'eb-issue-list' }, ...lastIssues.map(issueItem)));
        if (!lastIssues.length) { issuesBox.hidden = true; issuesBtn.setAttribute('aria-expanded', 'false'); }
    }
    issuesBtn.addEventListener('click', () => {
        if (!lastIssues.length) return;
        issuesBox.hidden = !issuesBox.hidden;
        issuesBtn.setAttribute('aria-expanded', String(!issuesBox.hidden));
    });

    // ---- προεπισκόπηση με πραγματικό ticket
    const tq = $('[data-eb-ticket-q]', root);
    const tl = $('[data-eb-ticket-list]', root);
    let tItems = [];
    let tIdx = -1;
    const tClose = () => { tl.hidden = true; tq.setAttribute('aria-expanded', 'false'); };
    const tDraw = () => {
        tl.replaceChildren(...(tItems.length ? tItems.map((t, i) => h('li', { role: 'option', id: `eb-tk-${i}`, class: i === tIdx ? 'active' : '', 'aria-selected': String(i === tIdx), 'data-i': i },
            h('b', { text: t.number }), h('span', { text: t.label.replace(`${t.number} · `, '') }), t.sub ? h('small', { class: 'muted', text: t.sub }) : null))
            : [h('li', { class: 'muted small', text: 'Κανένα ticket.' })]));
        tl.hidden = false;
        tq.setAttribute('aria-expanded', 'true');
        tq.setAttribute('aria-activedescendant', tIdx >= 0 ? `eb-tk-${tIdx}` : '');
    };
    const tPick = (t) => {
        ticketId = t ? t.id : null;
        tq.value = t ? t.label : '';
        tq.classList.toggle('is-set', !!t);
        tClose();
        preview();
    };
    tq.addEventListener('input', debounce(async () => {
        const v = tq.value.trim();
        if (!v) { if (ticketId) tPick(null); tClose(); return; }
        try { tItems = (await api(`${D.urls.tickets}?${new URLSearchParams({ q: v })}`)).data || []; } catch { tItems = []; }
        tIdx = tItems.length ? 0 : -1;
        tDraw();
    }, 250));
    tq.addEventListener('keydown', (e) => {
        if (tl.hidden) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); tIdx = (tIdx + (e.key === 'ArrowDown' ? 1 : tItems.length - 1)) % Math.max(1, tItems.length); tDraw(); }
        else if (e.key === 'Enter') { e.preventDefault(); if (tItems[tIdx]) tPick(tItems[tIdx]); }
        else if (e.key === 'Escape') { e.preventDefault(); tClose(); }
    });
    tl.addEventListener('mousedown', (e) => { const li = e.target.closest('[data-i]'); if (li) { e.preventDefault(); tPick(tItems[+li.dataset.i]); } });
    tq.addEventListener('blur', () => setTimeout(tClose, 150));

    // ---- όνομα / περιγραφή / κατηγορία
    const metaIn = { description: $('[data-eb-meta="description"]', page), category: $('[data-eb-meta="category"]', page) };
    const metaSum = $('[data-eb-meta-summary]', page);
    const drawMeta = () => { metaSum.textContent = [metaIn.category.value.trim(), metaIn.description.value.trim()].filter(Boolean).join(' · ') || 'Προσθήκη περιγραφής και κατηγορίας'; };
    Object.values(metaIn).forEach((el) => el.addEventListener('input', () => { metaDirty = true; setDirty(); drawMeta(); }));
    let nameOk = true;
    const checkName = debounce(async () => {
        const v = nameEl.value.trim();
        if (!v) { nameOk = false; nameErr.textContent = 'Γράψτε ένα όνομα.'; nameEl.setAttribute('aria-invalid', 'true'); return; }
        try {
            const r = await api(`${D.urls.check}?${new URLSearchParams({ name: v, id: D.id })}`);
            nameOk = !r.taken;
            nameErr.textContent = r.taken ? `Υπάρχει ήδη πλαίσιο «${v}». Διαλέξτε άλλο όνομα.` : '';
            nameEl.toggleAttribute('aria-invalid', r.taken);
        } catch { nameOk = true; }
    }, 300);
    nameEl.addEventListener('input', () => { metaDirty = true; setDirty(); checkName(); });
    nameEl.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); nameEl.blur(); } });

    // ---- θέμα
    const fontSel = $('[data-eb-theme="font"]', root);
    Object.entries(D.fonts).forEach(([k, l]) => fontSel.append(h('option', { value: k, text: k === 'kit' ? `${l} (${D.fonts[D.kit.font] || ''})` : l })));
    const widthOut = $('[data-eb-width]', root);
    const themeEls = $$('[data-eb-theme]', root);
    function syncTheme() {
        themeEls.forEach((el) => {
            const k = el.dataset.ebTheme;
            if (el.type === 'checkbox') el.checked = !!state.theme[k];
            else if (el.type === 'color') el.value = state.theme[k] || (k === 'brand' ? (D.kit.brand || '#4f46e5') : '#000000');
            else el.value = state.theme[k] ?? '';
        });
        widthOut.textContent = `${state.theme.width}px`;
    }
    themeEls.forEach((el) => {
        const k = el.dataset.ebTheme;
        if (el.matches('[data-eb-vars]')) attachVars(el);
        el.addEventListener(el.type === 'checkbox' || el.tagName === 'SELECT' ? 'change' : 'input', () => {
            state.theme[k] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : (el.type === 'number' || el.type === 'range' ? +el.value : el.value);
            if (k === 'width') widthOut.textContent = `${el.value}px`;
            changed(false);
        });
    });
    syncTheme();
    $$('[data-eb-theme-clear]', root).forEach((b) => b.addEventListener('click', () => { state.theme[b.dataset.ebThemeClear] = ''; syncTheme(); toast('Χρησιμοποιείται το χρώμα του brand kit / οργανισμού.', 'info'); changed(false); }));
    $$('[data-eb-lib="theme-logo"]', root).forEach((b) => b.addEventListener('click', () => openLibrary((u) => { const i = $('[data-eb-theme="logo"]', root); i.value = u; i.dispatchEvent(new Event('input')); })));

    // ---- βιβλιοθήκη εικόνων
    const lib = $('[data-eb-library]', page);
    function openLibrary(onPick) {
        const grid = $('[data-eb-lib-grid]', lib);
        const imgs = [...new Set([...(D.images || []), ...state.blocks.flatMap((b) => [b.src, b.logo_url]).filter((u) => /^https?:\/\//i.test(u || ''))])];
        grid.replaceChildren(...(imgs.length ? imgs.map((u) => h('button', { type: 'button', class: 'eb-lib-item', title: u, onclick: () => { lib.close(); onPick(u); } },
            h('img', { src: u, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }), h('span', { class: 'small', text: u.replace(/^https?:\/\//, '').slice(0, 48) })))
            : [h('p', { class: 'muted', text: 'Δεν υπάρχουν ακόμα εικόνες στα πλαίσια.' })]));
        lib.showModal();
    }

    // ---- καρτέλες (με πλήκτρα βέλους)
    const tabs = $$('[data-eb-tab]', root);
    const showTab = (t) => {
        tabs.forEach((x) => { x.classList.toggle('active', x === t); x.setAttribute('aria-selected', String(x === t)); x.tabIndex = x === t ? 0 : -1; });
        $$('[data-eb-pane]', root).forEach((p) => { p.hidden = p.dataset.ebPane !== t.dataset.ebTab; });
    };
    tabs.forEach((t, i) => {
        t.addEventListener('click', () => showTab(t));
        t.addEventListener('keydown', (e) => {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            const n = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
            showTab(n); n.focus();
        });
    });

    // ---- panel μεταβλητών
    const varList = $('[data-eb-var-list]', root);
    const varSearch = $('[data-eb-var-search]', root);
    const pickVar = (path) => {
        const act = document.activeElement;
        if (act && act !== document.body && propsBody.contains(act) && (act.isContentEditable || act.matches('input, textarea'))) lastField = act;
        if (!lastField || !document.body.contains(lastField)) { toast('Επιλέξτε ένα block και πατήστε σε ένα πεδίο κειμένου.', 'info'); return; }
        insertVar(lastField, `{{${path}}}`, 0, lastField.isContentEditable ? lastRange : null);
    };
    varSearch.addEventListener('input', () => renderVarList(varList, varSearch.value, pickVar));
    renderVarList(varList, '', pickVar);

    // ---- αποθηκευμένα τμήματα
    const snipList = $('[data-eb-snippets]', root);
    function drawSnippets() {
        $('[data-eb-snip-count]', root).textContent = D.snippets.length || '';
        snipList.replaceChildren(...(D.snippets.length ? D.snippets.map((s) => h('li', {},
            h('span', { class: 'eb-snip-ic', 'aria-hidden': 'true' }, ...s.blocks.slice(0, 4).map((b) => ICON(b.type))),
            h('span', { class: 'eb-snip-name' }, h('b', { text: s.name }), h('span', { class: 'muted small', text: `${s.blocks.length} ${s.blocks.length === 1 ? 'block' : 'blocks'}${s.user ? ' · ' + s.user : ''}` })),
            h('button', { type: 'button', class: 'btn btn-ghost btn-sm', title: 'Εισαγωγή κάτω από το επιλεγμένο', onclick: () => { insertAfterSel(s.blocks); toast(`Μπήκε το τμήμα «${s.name}».`, 'success'); } }, '+ Εισαγωγή'),
            h('button', { type: 'button', class: 'btn-icon danger', title: 'Διαγραφή τμήματος', 'aria-label': `Διαγραφή τμήματος ${s.name}`, onclick: async () => {
                if (!(await ask(`Να διαγραφεί το τμήμα «${s.name}»; Τα πλαίσια που το χρησιμοποιούν ήδη δεν αλλάζουν.`))) return;
                try { D.snippets = (await api(D.urls.snippets, { method: 'POST', body: { payload: JSON.stringify({ delete: s.id }) } })).snippets; drawSnippets(); } catch (err) { toast(err.message, 'error'); }
            } }, UI('trash'))))
            : [h('li', { class: 'muted small', text: 'Κανένα ακόμα.' })]));
    }
    function startSnippet() {
        const blocks = state.blocks.filter((b) => sel.includes(b._k) && b.type !== 'content');
        if (!blocks.length) { toast('Επιλέξτε blocks (εκτός από το «Μήνυμα»).', 'info'); return; }
        const bar = $('[data-eb-sel-bar]', root);
        const slot = $('[data-eb-snip-slot]', root);
        bar.hidden = false;
        bar.classList.add('is-naming');
        const input = h('input', { class: 'input', maxlength: 120, placeholder: 'Όνομα τμήματος', 'aria-label': 'Όνομα τμήματος', value: blocks.length === 1 ? label(blocks[0]) : '' });
        const form = h('form', { class: 'eb-snip-form' }, input,
            h('button', { class: 'btn btn-primary btn-sm' }, 'Αποθήκευση'),
            h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => endSnippet() }, 'Άκυρο'));
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                D.snippets = (await api(D.urls.snippets, { method: 'POST', body: { payload: JSON.stringify({ name: input.value, blocks: blocks.map(strip) }) } })).snippets;
                drawSnippets();
                $('[data-eb-snippets-box]', root).open = true;
                toast(`Το τμήμα «${input.value}» αποθηκεύτηκε· είναι διαθέσιμο σε όλα τα πλαίσια.`, 'success');
                endSnippet();
            } catch (err) { toast(err.message, 'error'); input.focus(); }
        });
        slot.replaceChildren(form);
        input.focus(); input.select();
        showTab(tabs[0]);
    }
    function endSnippet() {
        $('[data-eb-snip-slot]', root).replaceChildren();
        $('[data-eb-sel-bar]', root).classList.remove('is-naming');
        drawList();
    }
    $('[data-eb-snip-save]', root).addEventListener('click', startSnippet);
    $('[data-eb-sel-clear]', root).addEventListener('click', () => { const p = sel[sel.length - 1]; sel = p ? [p] : []; drawAll(); });

    // ---- αποθήκευση / δοκιμαστική αποστολή
    const saveBtn = $('[data-eb-save]', page);
    let savedName = D.name;
    async function save() {
        if (!nameEl.value.trim()) { nameEl.focus(); nameErr.textContent = 'Γράψτε ένα όνομα.'; return false; }
        if (!nameOk) { nameEl.focus(); toast(nameErr.textContent || 'Το όνομα υπάρχει ήδη.', 'error'); return false; }
        if (histT) record();
        saveBtn.disabled = true;
        try {
            const r = await api(D.urls.save, { method: 'POST', body: payload() });
            dirty = false;
            metaDirty = false;
            savedSnap = snap();
            stateEl.classList.remove('is-dirty');
            stateEl.textContent = `Αποθηκεύτηκε · έκδοση ${r.version}`;
            D.version = r.version;
            if (savedName && r.name !== savedName) document.title = document.title.replace(savedName, r.name);
            savedName = r.name;
            nameEl.value = r.name;
            D.versions = r.versions || [];
            drawVersions();
            toast('Το πλαίσιο αποθηκεύτηκε.', 'success');
            return true;
        } catch (err) {
            toast(err.message, 'error');
            if (/όνομα/.test(err.message)) { nameErr.textContent = err.message; nameEl.focus(); }
            return false;
        } finally {
            saveBtn.disabled = false;
        }
    }
    saveBtn.addEventListener('click', save);
    document.addEventListener('keydown', (e) => {
        const mod = e.ctrlKey || e.metaKey;
        const k = e.key.toLowerCase();
        if (mod && k === 's') { e.preventDefault(); save(); return; }
        if (e.target.closest('input, textarea, select, [contenteditable]')) return; // εκεί ισχύει η αναίρεση του πεδίου
        if (mod && k === 'z') { e.preventDefault(); travel(e.shiftKey ? redo : undo, e.shiftKey ? undo : redo); }
        else if (mod && k === 'y') { e.preventDefault(); travel(redo, undo); }
        else if (e.key === 'Escape' && root.classList.contains('props-open')) root.classList.remove('props-open');
    });
    $('[data-eb-props-close]', root).addEventListener('click', () => { root.classList.remove('props-open'); list.querySelector('.eb-block.primary')?.focus(); });
    $('[data-eb-test]', page)?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        if (dirty && !(await ask('Το πλαίσιο έχει μη αποθηκευμένες αλλαγές. Να αποθηκευτεί πριν τη δοκιμή;'))) return;
        if (dirty && !(await save())) return;
        btn.disabled = true;
        try { toast((await api(D.urls.test, { method: 'POST', body: {} })).message, 'success'); } catch (err) { toast(err.message, 'error'); } finally { btn.disabled = false; }
    });

    // ---- ιστορικό εκδόσεων: όνομα, σύγκριση, επαναφορά
    const fmt = (s) => new Date(String(s).replace(' ', 'T')).toLocaleString('el-GR', { dateStyle: 'short', timeStyle: 'short' });
    function drawVersions() {
        const ul = $('[data-eb-versions]', root);
        ul.replaceChildren(...D.versions.map((v) => {
            const cur = +v.version === +D.version;
            const li = h('li', { class: cur ? 'is-current' : '' });
            const draw = (editing = false) => {
                const lbl = editing ? (() => {
                    const i = h('input', { class: 'input', value: v.label || '', maxlength: 120, placeholder: 'π.χ. Πριν τις γιορτές', 'aria-label': `Όνομα έκδοσης ${v.version}` });
                    const done = async (keep) => {
                        if (keep) {
                            try { D.versions = (await api(D.urls.action, { method: 'POST', body: { action: 'label', version_id: v.id, label: i.value, _json: 1 } })).versions; } catch (err) { toast(err.message, 'error'); }
                        }
                        drawVersions();
                    };
                    i.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); done(true); } else if (e.key === 'Escape') { e.preventDefault(); done(false); } });
                    i.addEventListener('blur', () => done(true), { once: true });
                    requestAnimationFrame(() => i.focus());
                    return i;
                })() : null;
                li.replaceChildren(
                    h('div', { class: 'eb-ver-main' },
                        h('b', { text: `Έκδοση ${v.version}` }), cur ? h('span', { class: 'tk-badge', style: '--c:#6366f1', text: 'Τρέχουσα' }) : null,
                        lbl || (v.label ? h('span', { class: 'eb-ver-label', text: v.label }) : null),
                        h('span', { class: 'muted small d-block', text: `${fmt(v.created_at)}${v.user_name ? ' · ' + v.user_name : ''}` })),
                    h('div', { class: 'eb-ver-tools' },
                        h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => draw(true) }, v.label ? 'Μετονομασία' : 'Όνομα'),
                        !cur ? h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: () => compare(v) }, 'Σύγκριση') : null));
            };
            draw();
            return li;
        }));
    }

    // σύγκριση: blocks (LCS) + θέμα + δύο προεπισκοπήσεις
    const cmp = $('[data-eb-compare]', page);
    const THEME_L = { brand: 'Κύριο χρώμα', bg: 'Φόντο', card: 'Φόντο περιεχομένου', text: 'Κείμενο', muted: 'Δευτερεύον κείμενο', button_text: 'Κείμενο κουμπιών', font: 'Γραμματοσειρά', size: 'Μέγεθος κειμένου', width: 'Πλάτος', radius: 'Γωνίες', logo: 'Λογότυπο', dark: 'Σκούρο θέμα' };
    function diff(a, b) {
        const A = a.map((x) => JSON.stringify(x));
        const B = b.map((x) => JSON.stringify(x));
        const L = Array.from({ length: A.length + 1 }, () => new Array(B.length + 1).fill(0));
        for (let i = A.length - 1; i >= 0; i--) for (let j = B.length - 1; j >= 0; j--) L[i][j] = A[i] === B[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]);
        const ops = [];
        let i = 0; let j = 0;
        while (i < A.length || j < B.length) {
            if (i < A.length && j < B.length && A[i] === B[j]) { ops.push({ op: 'same', b: b[j] }); i++; j++; }
            else if (j < B.length && (i === A.length || L[i][j + 1] >= L[i + 1][j])) { ops.push({ op: 'add', b: b[j] }); j++; }
            else { ops.push({ op: 'del', b: a[i] }); i++; }
        }
        // διαγραφή + προσθήκη ίδιου τύπου στη σειρά = αλλαγή
        const out = [];
        for (let k = 0; k < ops.length; k++) {
            const x = ops[k];
            const y = ops[k + 1];
            if (x.op === 'del' && y?.op === 'add' && x.b.type === y.b.type) { out.push({ op: 'chg', b: y.b, old: x.b }); k++; }
            else if (x.op === 'add' && y?.op === 'del' && x.b.type === y.b.type) { out.push({ op: 'chg', b: x.b, old: y.b }); k++; }
            else out.push(x);
        }
        return out;
    }
    async function compare(v) {
        try {
            const old = (await api(D.urls.version + v.id)).version;
            const cur = state.blocks.map(strip);
            const ops = diff(old.blocks, cur);
            const SYM = { add: ['+', 'Προστέθηκε'], del: ['−', 'Αφαιρέθηκε'], chg: ['✎', 'Άλλαξε'] };
            const rows = ops.filter((o) => o.op !== 'same').map((o) => h('li', { class: `is-${o.op}` }, h('span', { class: 'eb-diff-sym', 'aria-hidden': 'true', text: SYM[o.op][0] }),
                h('span', {}, h('b', { text: `${SYM[o.op][1]}: ${label(o.b)}` }), h('span', { class: 'muted small d-block', text: o.op === 'chg' && summary(o.old) !== summary(o.b) ? `${summary(o.old)} → ${summary(o.b)}` : summary(o.b) }))));
            Object.keys(THEME_L).forEach((k) => {
                if (String(old.theme[k] ?? '') !== String(state.theme[k] ?? '')) rows.push(h('li', { class: 'is-chg' }, h('span', { class: 'eb-diff-sym', text: '✎' }),
                    h('span', {}, h('b', { text: `Θέμα: ${THEME_L[k]}` }), h('span', { class: 'muted small d-block', text: `${old.theme[k] || '(αυτόματο)'} → ${state.theme[k] || '(αυτόματο)'}` }))));
            });
            if (old.name !== nameEl.value) rows.unshift(h('li', { class: 'is-chg' }, h('span', { class: 'eb-diff-sym', text: '✎' }), h('span', {}, h('b', { text: 'Όνομα' }), h('span', { class: 'muted small d-block', text: `${old.name} → ${nameEl.value}` }))));
            $('[data-eb-diff]', cmp).replaceChildren(...(rows.length ? rows : [h('li', { class: 'muted', text: 'Καμία διαφορά με το τρέχον σχέδιο.' })]));
            $('[data-eb-cmp-title]', cmp).textContent = `Έκδοση ${v.version}${v.label ? ' «' + v.label + '»' : ''} ↔ τρέχον σχέδιο`;
            $('[data-eb-cmp-old-label]', cmp).textContent = `Έκδοση ${v.version} · ${fmt(v.created_at)}`;
            $('[data-eb-cmp-vid]', cmp).value = v.id;
            cmp.showModal();
            const render = (blocks, theme) => api(D.urls.preview, { method: 'POST', body: { payload: JSON.stringify({ blocks, theme, ticket_id: ticketId }) } }).then((r) => r.html);
            const [ho, hn] = await Promise.all([render(old.blocks, old.theme), render(cur, state.theme)]);
            $('[data-eb-cmp-old]', cmp).srcdoc = ho;
            $('[data-eb-cmp-new]', cmp).srcdoc = hn;
        } catch (err) { toast(err.message, 'error'); }
    }

    drawSnippets();
    drawVersions();
    drawAll();
    histButtons();
    preview();
})();
