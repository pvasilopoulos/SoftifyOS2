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

    // ================================================================ builder
    const root = $('[data-eb]');
    if (!root) return;
    const D = JSON.parse($('[data-eb-data]', root).textContent);
    VARS = D.vars;
    let seq = 0;
    const key = () => `b${++seq}`;
    const state = { name: D.name, theme: { ...D.theme }, blocks: D.blocks.map((b) => ({ ...b, _k: key() })) };
    let open = null;      // ανοιχτό block
    let dirty = false;
    let lastField = null; // τελευταίο πεδίο (για εισαγωγή μεταβλητής από το panel)
    let lastRange = null;
    const list = $('[data-eb-blocks]', root);
    const frame = $('[data-eb-frame]', root);
    const stateEl = $('[data-eb-state]');
    const nameEl = $('[data-eb-name]');

    const DEF = {
        header: { logo: 1, logo_url: '', title: '', subtitle: '', align: 'left', style: 'plain' },
        text: { html: '<p>Νέο κείμενο…</p>' },
        button: { label: 'Δείτε το αίτημα', url: '{{ticket.portal_link}}', align: 'left', bg: '' },
        image: { src: '', alt: '', href: '', width: 600, align: 'center' },
        columns: { cols: [{ html: '<p>Στήλη 1</p>' }, { html: '<p>Στήλη 2</p>' }] },
        ticket: { title: 'Στοιχεία αιτήματος', rows: D.ticketRows.slice() },
        divider: { color: '' }, spacer: { height: 24 }, html: { html: '' }, footer: { html: '<p>{{org.name}}</p>' }, signature: {}, content: {},
    };

    function setDirty(v = true) {
        dirty = v;
        stateEl.textContent = v ? 'Μη αποθηκευμένες αλλαγές' : stateEl.textContent;
        stateEl.classList.toggle('is-dirty', v);
    }
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    const plain = (html) => { const d = document.createElement('div'); d.innerHTML = html || ''; return d.textContent.trim(); };
    function summary(b) {
        switch (b.type) {
            case 'header': return [b.logo ? 'Λογότυπο' : '', b.title].filter(Boolean).join(' · ') || 'Κεφαλίδα';
            case 'text': case 'footer': case 'html': return plain(b.html).slice(0, 70) || '(κενό)';
            case 'button': return `${b.label} → ${b.url || '(χωρίς σύνδεσμο)'}`;
            case 'image': return b.src || '(χωρίς εικόνα)';
            case 'columns': return `${b.cols.length} στήλες`;
            case 'ticket': return `${b.rows.length} γραμμές`;
            case 'spacer': return `${b.height}px`;
            case 'content': return 'Εδώ μπαίνει το κείμενο της απάντησης ή του αυτόματου email';
            case 'signature': return 'Υπογραφή συνεργάτη → mailbox → τμήματος';
            default: return '';
        }
    }

    // ---- πεδία επεξεργασίας
    function field(label, input, wide = false) {
        return h('div', { class: 'field' + (wide ? ' span-2' : '') }, h('label', { text: label }), input);
    }
    function text(b, k, { vars = true, placeholder = '' } = {}) {
        const el = h('input', { class: 'input', value: b[k] ?? '', placeholder, maxlength: 1000 });
        el.addEventListener('input', () => { b[k] = el.value; changed(b, false); });
        if (vars) attachVars(el);
        el.addEventListener('focus', () => { lastField = el; });
        return el;
    }
    function select(b, k, opts, num = false) {
        const el = h('select', { class: 'input' }, ...Object.entries(opts).map(([v, l]) => h('option', { value: v, text: l, selected: String(b[k]) === v })));
        el.addEventListener('change', () => { b[k] = num ? +el.value : el.value; changed(b); });
        return el;
    }
    function color(b, k) {
        const auto = h('input', { type: 'checkbox', checked: !b[k] });
        const pick = h('input', { type: 'color', value: b[k] || '#4f46e5', disabled: !b[k] });
        auto.addEventListener('change', () => { pick.disabled = auto.checked; b[k] = auto.checked ? '' : pick.value; changed(b); });
        pick.addEventListener('input', () => { b[k] = pick.value; changed(b, false); });
        return h('div', { class: 'eb-color' }, pick, h('label', { class: 'check small' }, auto, ' Αυτόματο'));
    }
    function rte(obj, k = 'html') {
        const area = h('div', { class: 'eb-rte-area', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true' });
        area.innerHTML = obj[k] || '';
        const cmd = (c, arg = null) => (e) => {
            e.preventDefault();
            if (c === 'createLink') {
                const url = window.prompt('Διεύθυνση συνδέσμου (https://… ή {{μεταβλητή}})', 'https://');
                if (!url || !/^(https?:|mailto:|\{\{)/i.test(url)) return;
                document.execCommand('createLink', false, url);
            } else document.execCommand(c, false, arg);
            area.dispatchEvent(new Event('input'));
        };
        const bar = h('div', { class: 'eb-rte-bar' },
            h('button', { type: 'button', title: 'Έντονα', onmousedown: cmd('bold') }, h('b', { text: 'B' })),
            h('button', { type: 'button', title: 'Πλάγια', onmousedown: cmd('italic') }, h('i', { text: 'I' })),
            h('button', { type: 'button', title: 'Υπογράμμιση', onmousedown: cmd('underline') }, h('u', { text: 'U' })),
            h('button', { type: 'button', title: 'Λίστα', onmousedown: cmd('insertUnorderedList') }, '•'),
            h('button', { type: 'button', title: 'Σύνδεσμος', onmousedown: cmd('createLink') }, '🔗'),
            h('button', { type: 'button', title: 'Χωρίς μορφοποίηση', onmousedown: cmd('removeFormat') }, '⌫'),
            h('button', { type: 'button', class: 'eb-rte-var', title: 'Μεταβλητή', onmousedown: (e) => { e.preventDefault(); insertVar(area, '{{'); } }, '{{ }}'));
        area.addEventListener('input', () => { obj[k] = area.innerHTML; changed(null, false); });
        area.addEventListener('focus', () => { lastField = area; });
        area.addEventListener('keyup', saveRange);
        area.addEventListener('mouseup', saveRange);
        attachVars(area);
        return h('div', { class: 'eb-rte' }, bar, area);
    }
    function saveRange() {
        const sel = window.getSelection();
        if (sel.rangeCount) lastRange = sel.getRangeAt(0).cloneRange();
    }

    function editor(b) {
        const g = h('div', { class: 'form-grid eb-edit' });
        const add = (...els) => g.append(...els);
        switch (b.type) {
            case 'header':
                add(h('label', { class: 'check span-2' }, (() => { const c = h('input', { type: 'checkbox', checked: !!b.logo }); c.addEventListener('change', () => { b.logo = c.checked ? 1 : 0; changed(b); }); return c; })(), ' Λογότυπο'),
                    field('Λογότυπο (https URL, κενό: του θέματος / οργανισμού)', text(b, 'logo_url', { placeholder: 'https://…' }), true),
                    field('Τίτλος', text(b, 'title', { placeholder: 'π.χ. Αίτημα {{ticket.number}}' }), true),
                    field('Υπότιτλος', text(b, 'subtitle'), true),
                    field('Στοίχιση', select(b, 'align', { left: 'Αριστερά', center: 'Κέντρο' })),
                    field('Φόντο', select(b, 'style', { plain: 'Χωρίς', soft: 'Απαλό χρώμα', brand: 'Χρώμα οργανισμού' })));
                break;
            case 'text': case 'footer':
                add(h('div', { class: 'span-2' }, rte(b)));
                break;
            case 'html': {
                const ta = h('textarea', { class: 'input eb-code', rows: 8, spellcheck: 'false' });
                ta.value = b.html || '';
                ta.addEventListener('input', () => { b.html = ta.value; changed(b, false); });
                ta.addEventListener('focus', () => { lastField = ta; });
                attachVars(ta);
                add(field('HTML (scripts, φόρμες και επικίνδυνα στοιχεία αφαιρούνται)', ta, true));
                break;
            }
            case 'button':
                add(field('Κείμενο', text(b, 'label')), field('Στοίχιση', select(b, 'align', { left: 'Αριστερά', center: 'Κέντρο', right: 'Δεξιά' })),
                    field('Σύνδεσμος', text(b, 'url', { placeholder: 'https://… ή {{ticket.portal_link}}' }), true), field('Χρώμα', color(b, 'bg'), true));
                break;
            case 'image':
                add(field('Εικόνα (https URL)', text(b, 'src', { vars: false, placeholder: 'https://…/εικόνα.png' }), true), field('Εναλλακτικό κείμενο', text(b, 'alt'), true),
                    field('Σύνδεσμος (προαιρετικά)', text(b, 'href'), true),
                    field('Πλάτος (px)', (() => { const i = h('input', { class: 'input', type: 'number', min: 40, max: 800, value: b.width }); i.addEventListener('input', () => { b.width = +i.value || 600; changed(b, false); }); return i; })()),
                    field('Στοίχιση', select(b, 'align', { left: 'Αριστερά', center: 'Κέντρο', right: 'Δεξιά' })));
                break;
            case 'columns': {
                const n = h('select', { class: 'input' }, h('option', { value: '2', text: '2 στήλες', selected: b.cols.length === 2 }), h('option', { value: '3', text: '3 στήλες', selected: b.cols.length === 3 }));
                n.addEventListener('change', () => {
                    const c = +n.value;
                    while (b.cols.length < c) b.cols.push({ html: `<p>Στήλη ${b.cols.length + 1}</p>` });
                    b.cols.length = c;
                    changed(b);
                });
                add(field('Πλήθος', n), ...b.cols.map((c, i) => h('div', { class: 'span-2' }, h('label', { class: 'small muted', text: `Στήλη ${i + 1}` }), rte(c))));
                break;
            }
            case 'ticket': {
                const pool = flatVars().filter((v) => /^(ticket|contract|asset|contact|company|agent|assignee)\./.test(v.path) && v.type !== 'html');
                const chosen = h('div', { class: 'eb-rows' });
                const draw = () => chosen.replaceChildren(...b.rows.map((p, i) => {
                    const v = pool.find((x) => x.path === p);
                    return h('span', { class: 'eb-chip' + (v ? '' : ' is-unknown') }, v ? v.label : p,
                        h('button', { type: 'button', title: 'Αφαίρεση', 'aria-label': `Αφαίρεση ${v ? v.label : p}`, onclick: () => { b.rows.splice(i, 1); draw(); changed(b, false); } }, '×'));
                }));
                const addSel = h('select', { class: 'input' }, h('option', { value: '', text: '+ Προσθήκη γραμμής…' }),
                    ...[...new Set(pool.map((v) => v.group))].map((grp) => h('optgroup', { label: grp }, ...pool.filter((v) => v.group === grp).map((v) => h('option', { value: v.path, text: v.label })))));
                addSel.addEventListener('change', () => { if (addSel.value && !b.rows.includes(addSel.value)) { b.rows.push(addSel.value); draw(); changed(b, false); } addSel.value = ''; });
                draw();
                add(field('Τίτλος', text(b, 'title'), true), h('div', { class: 'span-2' }, chosen), field('Γραμμές', addSel, true),
                    h('p', { class: 'muted small span-2', text: 'Οι γραμμές χωρίς τιμή δεν εμφανίζονται.' }));
                break;
            }
            case 'divider':
                add(field('Χρώμα', color(b, 'color'), true));
                break;
            case 'spacer': {
                const r = h('input', { type: 'range', min: 4, max: 120, value: b.height });
                const out = h('span', { class: 'muted small', text: `${b.height}px` });
                r.addEventListener('input', () => { b.height = +r.value; out.textContent = `${b.height}px`; changed(b, false); });
                add(field('Ύψος', h('div', { class: 'eb-color' }, r, out), true));
                break;
            }
            case 'content':
                add(h('p', { class: 'muted small span-2', text: 'Το κείμενο της απάντησης του συνεργάτη ή του αυτόματου email (πρότυπα email). Υπάρχει πάντα μία φορά.' }));
                break;
            case 'signature':
                add(h('p', { class: 'muted small span-2', text: 'Η υπογραφή του συνεργάτη· αν δεν έχει, του mailbox· αλλιώς του τμήματος. Δεν μπαίνει στα αυτόματα email. Χωρίς αυτό το block, η υπογραφή μπαίνει κάτω από το μήνυμα.' }));
                break;
        }
        return g;
    }

    // ---- λίστα blocks
    const iconTpl = $('[data-eb-icons]', root);
    const ICON = (name) => { const t = iconTpl?.content.querySelector(`[data-type="${name}"] svg`); return t ? t.cloneNode(true) : h('span', { class: 'eb-ic-dot' }); };
    function draw() {
        list.replaceChildren(...state.blocks.map((b, i) => {
            const isOpen = open === b._k;
            const li = h('li', { class: 'eb-block' + (isOpen ? ' open' : '') + (b.type === 'content' ? ' is-content' : ''), 'data-k': b._k });
            const head = h('div', { class: 'eb-block-head' },
                h('span', { class: 'eb-handle', draggable: 'true', title: 'Σύρετε για μετακίνηση', 'aria-hidden': 'true' }, '⋮⋮'),
                h('button', { type: 'button', class: 'eb-block-title', 'aria-expanded': String(isOpen), onclick: () => { open = isOpen ? null : b._k; draw(); } },
                    ICON(b.type), h('b', { text: D.types[b.type]?.label || b.type }), h('span', { class: 'muted small', text: summary(b) })),
                h('span', { class: 'eb-block-tools' },
                    h('button', { type: 'button', class: 'btn-icon', title: 'Πάνω', 'aria-label': 'Μετακίνηση πάνω', disabled: i === 0, onclick: () => move(i, i - 1) }, '↑'),
                    h('button', { type: 'button', class: 'btn-icon', title: 'Κάτω', 'aria-label': 'Μετακίνηση κάτω', disabled: i === state.blocks.length - 1, onclick: () => move(i, i + 1) }, '↓'),
                    b.type !== 'content' ? h('button', { type: 'button', class: 'btn-icon', title: 'Αντιγραφή', 'aria-label': 'Αντιγραφή block', onclick: () => { const c = JSON.parse(JSON.stringify(b)); c._k = key(); state.blocks.splice(i + 1, 0, c); open = c._k; changed(); } }, '⧉') : null,
                    b.type !== 'content' ? h('button', { type: 'button', class: 'btn-icon danger', title: 'Διαγραφή', 'aria-label': 'Διαγραφή block', onclick: () => { state.blocks.splice(i, 1); changed(); } }, '✕') : null));
            li.append(head);
            if (isOpen) li.append(editor(b));
            return li;
        }));
    }
    function move(from, to) {
        if (to < 0 || to >= state.blocks.length) return;
        const [b] = state.blocks.splice(from, 1);
        state.blocks.splice(to, 0, b);
        changed();
    }
    function addBlock(type, at = state.blocks.length) {
        const b = { type, ...JSON.parse(JSON.stringify(DEF[type] || {})), _k: key() };
        state.blocks.splice(at, 0, b);
        open = b._k;
        changed();
        requestAnimationFrame(() => list.querySelector(`[data-k="${b._k}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
    }

    // ---- drag & drop (blocks της λίστας και από την παλέτα)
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
            const from = state.blocks.findIndex((b) => b._k === drag.k);
            if (from >= 0) { const [b] = state.blocks.splice(from, 1); state.blocks.splice(i > from ? i - 1 : i, 0, b); changed(); }
        }
        drag = null;
    });
    document.addEventListener('dragend', () => { drag = null; marker.remove(); $$('.eb-block.dragging', list).forEach((li) => li.classList.remove('dragging')); });

    // ---- αλλαγές → προεπισκόπηση
    let pvT = null;
    function changed(b = null, redraw = true) {
        setDirty();
        if (redraw) draw();
        else if (b) { const s = list.querySelector(`[data-k="${b._k}"] .eb-block-title .small`); if (s) s.textContent = summary(b); }
        clearTimeout(pvT);
        pvT = setTimeout(preview, 450);
    }
    const payload = (extra = {}) => ({ payload: JSON.stringify({ name: nameEl.value, theme: state.theme, blocks: state.blocks.map(({ _k, ...b }) => b), ...extra }) });
    const pvState = $('[data-eb-preview-state]', root);
    const unk = $('[data-eb-unknown]', root);
    let pvSeq = 0;
    async function preview() {
        const my = ++pvSeq;
        pvState.textContent = 'Ενημέρωση…';
        try {
            const r = await api(D.urls.preview, { method: 'POST', body: payload({ dark: $('[data-eb-dark]', root).checked }) });
            if (my !== pvSeq) return;
            frame.srcdoc = r.html;
            pvState.textContent = '';
            const bad = [...new Set(r.unknown || [])];
            unk.hidden = !bad.length;
            unk.replaceChildren(...(bad.length ? [h('b', { text: 'Άγνωστες μεταβλητές (θα μείνουν κενές): ' }), ...bad.map((p) => h('code', { text: `{{${p}}}` }))] : []));
            $$('.eb-block', list).forEach((li) => {
                const b = state.blocks.find((x) => x._k === li.dataset.k);
                const json = b ? JSON.stringify(b) : '';
                li.classList.toggle('has-unknown', bad.some((p) => json.includes(p)));
            });
        } catch (err) {
            if (my === pvSeq) pvState.textContent = err.message;
        }
    }
    $$('[data-eb-device]', root).forEach((b) => b.addEventListener('click', () => {
        $$('[data-eb-device]', root).forEach((x) => x.classList.toggle('active', x === b));
        root.classList.toggle('is-mobile', b.dataset.ebDevice === 'mobile');
    }));
    $('[data-eb-dark]', root).addEventListener('change', preview);
    nameEl.addEventListener('input', () => setDirty());

    // ---- θέμα
    const fontSel = $('[data-eb-theme="font"]', root);
    Object.entries(D.fonts).forEach(([k, l]) => fontSel.append(h('option', { value: k, text: l })));
    const widthOut = $('[data-eb-width]', root);
    $$('[data-eb-theme]', root).forEach((el) => {
        const k = el.dataset.ebTheme;
        if (el.type === 'checkbox') el.checked = !!state.theme[k];
        else if (el.type === 'color') el.value = state.theme[k] || '#4f46e5';
        else el.value = state.theme[k] ?? '';
        if (k === 'width') widthOut.textContent = `${state.theme.width}px`;
        if (el.matches('[data-eb-vars]')) attachVars(el);
        el.addEventListener(el.type === 'checkbox' || el.tagName === 'SELECT' ? 'change' : 'input', () => {
            state.theme[k] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : (el.type === 'number' || el.type === 'range' ? +el.value : el.value);
            if (k === 'width') widthOut.textContent = `${el.value}px`;
            changed(null, false);
        });
    });
    $$('[data-eb-theme-clear]', root).forEach((b) => b.addEventListener('click', () => { state.theme[b.dataset.ebThemeClear] = ''; toast('Χρησιμοποιείται το χρώμα του οργανισμού.', 'info'); changed(null, false); }));

    // ---- καρτέλες
    $$('[data-eb-tab]', root).forEach((t) => t.addEventListener('click', () => {
        $$('[data-eb-tab]', root).forEach((x) => { x.classList.toggle('active', x === t); x.setAttribute('aria-selected', String(x === t)); });
        $$('[data-eb-pane]', root).forEach((p) => { p.hidden = p.dataset.ebPane !== t.dataset.ebTab; });
    }));

    // ---- panel μεταβλητών
    const varList = $('[data-eb-var-list]', root);
    const varSearch = $('[data-eb-var-search]', root);
    const pickVar = (path) => {
        const act = document.activeElement;
        if (act && act !== document.body && list.contains(act) && (act.isContentEditable || act.matches('input, textarea'))) lastField = act;
        if (!lastField || !document.body.contains(lastField)) { toast('Ανοίξτε ένα block και πατήστε σε ένα πεδίο κειμένου.', 'info'); return; }
        insertVar(lastField, `{{${path}}}`, 0, lastField.isContentEditable ? lastRange : null);
    };
    varSearch.addEventListener('input', () => renderVarList(varList, varSearch.value, pickVar));
    renderVarList(varList, '', pickVar);

    // ---- αποθήκευση / δοκιμαστική αποστολή
    const saveBtn = $('[data-eb-save]');
    async function save() {
        saveBtn.disabled = true;
        try {
            const r = await api(D.urls.save, { method: 'POST', body: payload() });
            dirty = false;
            stateEl.classList.remove('is-dirty');
            stateEl.textContent = `Αποθηκεύτηκε · έκδοση ${r.version}`;
            drawVersions(r.versions || [], r.version);
            toast('Το πλαίσιο αποθηκεύτηκε.', 'success');
            return true;
        } catch (err) {
            toast(err.message, 'error');
            return false;
        } finally {
            saveBtn.disabled = false;
        }
    }
    saveBtn.addEventListener('click', save);
    document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(); } });
    $('[data-eb-test]')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        if (dirty && !(await ask('Το πλαίσιο έχει μη αποθηκευμένες αλλαγές. Να αποθηκευτεί πριν τη δοκιμή;'))) return;
        if (dirty && !(await save())) return;
        btn.disabled = true;
        try { toast((await api(D.urls.test, { method: 'POST', body: {} })).message, 'success'); } catch (err) { toast(err.message, 'error'); } finally { btn.disabled = false; }
    });
    function drawVersions(rows, current) {
        const ul = $('[data-eb-versions]', root);
        ul.replaceChildren(...rows.map((v) => h('li', {},
            h('span', {}, h('b', { text: `Έκδοση ${v.version}` }), h('span', { class: 'muted small d-block', text: `${new Date(v.created_at.replace(' ', 'T')).toLocaleString('el-GR', { dateStyle: 'short', timeStyle: 'short' })}${v.user_name ? ' · ' + v.user_name : ''}` })),
            +v.version === +current ? h('span', { class: 'tk-badge', style: '--c:#6366f1', text: 'Τρέχουσα' })
                : h('form', { method: 'post', action: D.urls.save + '/action' },
                    h('input', { type: 'hidden', name: '_token', value: APP.csrf || '' }), h('input', { type: 'hidden', name: 'version_id', value: v.id }),
                    h('button', { class: 'btn btn-ghost btn-sm', name: 'action', value: 'restore', 'data-confirm': `Να επανέλθει η έκδοση ${v.version};` }, 'Επαναφορά')))));
    }

    draw();
    preview();
})();
