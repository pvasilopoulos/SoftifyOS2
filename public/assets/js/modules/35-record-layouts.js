/* =====================================================================
   Διατάξεις σελίδας εγγραφής (Record Layouts)
   1) Εφαρμογή: καρτέλες (σειρά, όνομα, εικονίδιο, κρυφές, δικές μας), ενότητες σε ζώνες (σειρά, μετακίνηση
      σε άλλη καρτέλα, τίτλος, κρυφή, κλειστή), δικές μας ενότητες (πεδία, κείμενο), KPI κεφαλίδας.
   2) Επιλογή διάταξης (αυτόματη / βασική / αποθηκευμένες).
   3) Επεξεργαστής «Προσαρμογή διάταξης»: σύρσιμο, ↑↓, μετακίνηση, μετονομασία, απόκρυψη, νέες καρτέλες
      και ενότητες, προεπισκόπηση κινητού, Αποθήκευση / Αποθήκευση ως νέα / Ακύρωση, κανόνες αυτόματης επιλογής.
   Η σελίδα δηλώνει: <script data-rl-boot> (RecordLayouts::boot), [data-tabs] + [data-panel],
   [data-rl-zone] (στήλες ενοτήτων), [data-rl-kpis] (KPI), [data-rl-actions] (θέση κουμπιών).
   ===================================================================== */
(() => {
    'use strict';
    const bootEl = document.querySelector('script[data-rl-boot]');
    if (!bootEl || !window.CRM) return;
    const { api, esc, toast } = window.CRM;
    let B;
    try { B = JSON.parse(bootEl.textContent); } catch (e) { return; }
    const root = bootEl.closest('main') || document.body;
    const $ = (s, r = root) => r.querySelector(s);
    const $$ = (s, r = root) => Array.from(r.querySelectorAll(s));
    const uid = (p) => p + Math.random().toString(36).slice(2, 8);
    const SPRITES = {};
    const tpl = document.querySelector('template[data-rl-icons]');
    if (tpl) Array.from(tpl.content.querySelectorAll('[data-icon]')).forEach((el) => { SPRITES[el.dataset.icon] = el.innerHTML; });
    const svg = (d, s = 14) => `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
    const I = {
        drag: svg('<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>'),
        up: svg('<polyline points="18 15 12 9 6 15"/>'), down: svg('<polyline points="6 9 12 15 18 9"/>'),
        eye: svg('<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>'),
        eyeOff: svg('<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'),
        edit: svg('<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>'),
        fold: svg('<polyline points="4 14 10 14 10 20"/><polyline points="20 10 14 10 14 4"/><line x1="14" y1="10" x2="21" y2="3"/><line x1="3" y1="21" x2="10" y2="14"/>'),
        trash: svg('<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'),
        plus: svg('<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>'),
        move: svg('<polyline points="5 9 2 12 5 15"/><polyline points="9 5 12 2 15 5"/><polyline points="15 19 12 22 9 19"/><polyline points="19 9 22 12 19 15"/><line x1="2" y1="12" x2="22" y2="12"/><line x1="12" y1="2" x2="12" y2="22"/>'),
        gear: svg('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>'),
        layout: svg('<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/>'),
        phone: svg('<rect x="7" y="2" width="10" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>'),
        desktop: svg('<rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>'),
        star: svg('<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>'),
        check: svg('<polyline points="20 6 9 17 4 12"/>'), lock: svg('<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'),
        chevron: svg('<polyline points="6 9 12 15 18 9"/>', 13), more: svg('<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>'),
        x: svg('<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>'),
        undo: svg('<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>'),
        redo: svg('<path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/>'),
        tree: svg('<rect x="3" y="3" width="7" height="5" rx="1"/><rect x="14" y="10" width="7" height="5" rx="1"/><rect x="14" y="17" width="7" height="4" rx="1"/><path d="M6.5 8v9.5H14M6.5 12.5H14"/>'),
        zap: svg('<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>', 11),
        download: svg('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>'),
        copy: svg('<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>'),
        layers: svg('<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>'),
        upload: svg('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>'),
    };
    const icon = (name) => SPRITES[name] || I.layout;

    // ------------------------------------------------------------------ ανάγνωση της σελίδας
    const tabsEl = $('[data-tabs]');
    const panelParent = () => ($('[data-panel]') || {}).parentNode;
    const buttons = () => (tabsEl ? Array.from(tabsEl.children).filter((b) => b.matches('[data-tab]')) : []);
    const panelOf = (k) => $(`[data-panel="${CSS.escape(k)}"]`);
    const norm = (s) => String(s || '').replace(/\d+/g, '').replace(/[«»"'·:()]/g, '').replace(/\s+/g, ' ').trim().slice(0, 60);
    const isCard = (el) => el.nodeType === 1 && !el.matches('script, template, style, [data-rl-ui]');

    // ζώνες: δηλωμένες + καρτέλες χωρίς δηλωμένες ζώνες (η ίδια η καρτέλα είναι ζώνη, εκτός αν είναι κάρτα)
    function initZones() {
        $$('[data-panel]').forEach((p) => {
            if (!p.dataset.rlZone && !p.querySelector('[data-rl-zone]') && !p.classList.contains('card')) p.dataset.rlZone = p.dataset.panel;
        });
        $$('[data-rl-zone]').forEach((z) => {
            const seen = {};
            Array.from(z.children).filter(isCard).forEach((c, i) => {
                if (c.dataset.rlKey) return;
                const h = c.querySelector('.card-header h3, .card-header h2, h3, h2');
                let k = c.dataset.rlCard || c.id || (h ? norm(h.textContent) : '') || ('#' + i);
                k = z.dataset.rlZone + '/' + k;
                if (seen[k]) k += '#' + i;
                seen[k] = 1;
                c.dataset.rlKey = k;
                const t = c.dataset.rlName || (h ? h.textContent.replace(/\s+/g, ' ').trim() : '');
                c.dataset.rlTitle = t;
            });
        });
    }
    const zones = () => $$('[data-rl-zone]');
    const cards = () => $$('[data-rl-key]');
    const cardByKey = (k) => $(`[data-rl-key="${CSS.escape(k)}"]`);
    const zoneTab = (z) => { const p = z.closest('[data-panel]'); return p ? p.dataset.panel : null; };
    const kpiBox = $('[data-rl-kpis]');
    const kpis = () => (kpiBox ? Array.from(kpiBox.children).filter(isCard) : []);

    function initTabs() {
        buttons().forEach((b) => {
            if (b.dataset.rlLabel !== undefined) return;
            b.dataset.rlLabel = labelText(b);
        });
        kpis().forEach((k, i) => { if (!k.dataset.rlKpi) k.dataset.rlKpi = norm((k.querySelector('span') || k).textContent) || ('#' + i); });
    }
    function labelNode(b) {
        return Array.from(b.childNodes).find((n) => n.nodeType === 3 && n.textContent.trim()) || null;
    }
    function labelText(b) { const n = labelNode(b); return n ? n.textContent.trim() : ''; }
    function setLabel(b, text) {
        let n = labelNode(b);
        if (!n) { n = document.createTextNode(''); const after = b.querySelector('svg'); after ? after.after(n) : b.prepend(n); }
        n.textContent = ' ' + text + ' ';
    }
    function setTabIcon(b, name) {
        const old = b.querySelector(':scope > svg');
        const tmp = document.createElement('span');
        tmp.innerHTML = icon(name);
        const s = tmp.firstElementChild;
        if (!s) return;
        s.setAttribute('width', '15'); s.setAttribute('height', '15');
        old ? old.replaceWith(s) : b.prepend(s);
        b.dataset.rlIcon = name;
    }

    // ------------------------------------------------------------------ ενεργοποίηση καρτελών (για όλες, και τις δικές μας)
    let current = null;
    function activate(name, push) {
        const bs = buttons();
        const usable = bs.filter((b) => !b.classList.contains('rl-removed') && (!(b.classList.contains('rl-is-hidden') || b.classList.contains('rl-cond-off')) || root.classList.contains('rl-editing')));
        const btn = usable.find((b) => b.dataset.tab === name) || usable[0] || bs[0];
        if (!btn) return;
        current = btn.dataset.tab;
        bs.forEach((b) => b.classList.toggle('active', b === btn));
        $$('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== current; });
        if (push) { history.replaceState(null, '', '#' + current); btn.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
    }
    if (tabsEl) {
        tabsEl.addEventListener('click', (e) => {
            const b = e.target.closest('[data-tab]');
            if (!b || b.parentNode !== tabsEl || e.target.closest('[data-rl-ui]')) return;
            e.stopPropagation();
            activate(b.dataset.tab, true);
        }, true);
        window.addEventListener('hashchange', () => activate(location.hash.slice(1), false));
    }

    // ------------------------------------------------------------------ δικές μας καρτέλες / ενότητες
    function makeTab(t) {
        const b = document.createElement('button');
        b.type = 'button';
        b.dataset.tab = t.key;
        b.dataset.rlCustom = '1';
        b.dataset.rlLabel = t.label || 'Νέα καρτέλα';
        b.innerHTML = icon(t.icon || 'layers') + ' ' + esc(t.label || 'Νέα καρτέλα') + ' ';
        b.dataset.rlIcon = t.icon || 'layers';
        tabsEl.appendChild(b);
        const p = document.createElement('div');
        p.dataset.panel = t.key;
        p.dataset.rlCustom = '1';
        p.className = 'rl-tabbody';
        p.hidden = true;
        (panelParent() || tabsEl.parentNode).appendChild(p);
        syncRows(p, rowsCfg(t));
        return b;
    }
    // ---- περιοχές (γραμμές) μέσα στις δικές μας καρτέλες: η καθεμία με 1–4 στήλες, πλάτος στηλών και προαιρετικό τίτλο
    const regions = (p) => (p ? Array.from(p.querySelectorAll(':scope > .rl-region')) : []);
    const gridOf = (s) => s.querySelector(':scope > .rl-panel');
    const rowsCfg = (t) => (Array.isArray(t.rows) && t.rows.length ? t.rows : [{ id: '', columns: t.columns || 1, ratio: t.ratio || '' }]);
    const rowOf = (s) => { const g = gridOf(s); const r = { id: s.dataset.rlRow || '', columns: Number(g.dataset.rlColumns || 1) }; if (g.dataset.rlRatio) r.ratio = g.dataset.rlRatio; if (s.dataset.rlTitle) r.title = s.dataset.rlTitle; return r; };
    function makeRegion(p, r, before) {
        const s = document.createElement('section');
        s.className = 'rl-region';
        s.dataset.rlRow = r.id || '';
        const h = document.createElement('h4');
        h.className = 'rl-region-title';
        const g = document.createElement('div');
        g.dataset.rlBase = p.dataset.panel + (r.id ? '.' + r.id : '');
        s.append(h, g);
        p.insertBefore(s, before || p.querySelector(':scope > .rl-add-region'));
        setRegionTitle(s, r.title || '');
        setColumns(g, r.columns || 1);
        setRatio(g, r.ratio);
        return s;
    }
    function setRegionTitle(s, t) {
        s.dataset.rlTitle = t || '';
        const h = s.querySelector(':scope > .rl-region-title');
        h.textContent = t || '';
        h.hidden = !t;
    }
    // εφαρμόζει τη λίστα περιοχών: δημιουργεί / ενημερώνει / ταξινομεί, και όσες περισσεύουν φεύγουν (οι ενότητές τους πάνε στην πρώτη)
    function syncRows(p, rows) {
        const have = regions(p);
        const keep = [];
        rows.forEach((r) => {
            let s = have.find((x) => x.dataset.rlRow === (r.id || ''));
            if (!s) s = makeRegion(p, r);
            else { setRegionTitle(s, r.title || ''); setColumns(gridOf(s), r.columns || 1); setRatio(gridOf(s), r.ratio); }
            p.insertBefore(s, p.querySelector(':scope > .rl-add-region'));
            keep.push(s);
        });
        have.filter((s) => !keep.includes(s)).forEach((s) => removeRegion(s, keep[0]));
        regions(p).forEach(refreshRegionBar);
    }
    function removeRegion(s, to) {
        const target = to ? gridOf(to).querySelector('[data-rl-zone]') : null;
        Array.from(s.querySelectorAll('[data-rl-key]')).forEach((c) => {
            if (c.dataset.rlType || !target) c.remove();
            else target.insertBefore(c, target.querySelector(':scope > .rl-add'));
        });
        s.remove();
    }
    function setColumns(g, n) {
        const key = g.dataset.rlBase;
        g.className = 'rl-panel rl-cols-' + n;
        g.dataset.rlColumns = String(n);
        for (let i = 1; i <= 4; i++) {
            let z = g.querySelector(`:scope > [data-rl-zone="${CSS.escape(key + '.c' + i)}"]`);
            if (i <= n && !z) {
                z = document.createElement('div'); z.className = 'stack rl-col'; z.dataset.rlZone = key + '.c' + i; g.appendChild(z);
                if (root.classList.contains('rl-editing')) decorateZone(z);
            }
            if (i > n && z) {
                const first = g.querySelector(`[data-rl-zone="${CSS.escape(key + '.c1')}"]`);
                Array.from(z.children).filter((c) => c.dataset.rlKey).forEach((c) => first.insertBefore(c, first.querySelector(':scope > .rl-add')));
                z.remove();
            }
        }
        if (g.dataset.rlRatio && !((B.ratios || {})[n] || []).includes(g.dataset.rlRatio)) setRatio(g, '');
    }
    function setRatio(g, r) {
        const n = Number(g.dataset.rlColumns || 1);
        if (r && ((B.ratios || {})[n] || []).includes(r)) {
            g.dataset.rlRatio = r;
            g.style.setProperty('--rl-grid', r.split('-').map((x) => `minmax(0, ${x}fr)`).join(' '));
        } else { delete g.dataset.rlRatio; g.style.removeProperty('--rl-grid'); }
    }
    const RATIO_NAME = { '1-1': 'Ίσες', '2-1': 'Φαρδιά + στενή', '1-2': 'Στενή + φαρδιά', '3-1': 'Πολύ φαρδιά + στενή', '1-3': 'Στενή + πολύ φαρδιά', '1-1-1': 'Ίσες', '2-1-1': 'Φαρδιά αριστερά', '1-2-1': 'Φαρδιά στη μέση', '1-1-2': 'Φαρδιά δεξιά' };
    const ratioOpts = (n, cur) => ((B.ratios || {})[n] || []).map((r) => `<label class="rl-ratio" title="${esc(RATIO_NAME[r] || r)}"><input type="radio" name="ratio" value="${r}"${cur === r ? ' checked' : ''}><span>${r.split('-').map((x) => `<i style="flex:${x}"></i>`).join('')}</span></label>`).join('');
    // σχέδια για γρήγορη νέα περιοχή
    const QUICK_ROWS = [[1, ''], [2, '1-1'], [2, '2-1'], [2, '1-2'], [3, '1-1-1'], [4, '']];
    const rowIcon = (n, r) => `<span class="rl-mini">${(r ? r.split('-') : Array(n).fill('1')).map((x) => `<i style="flex:${x}"></i>`).join('')}</span>`;
    function refreshRegionBar(s) {
        const b = s.querySelector(':scope > .rl-region-bar');
        if (!b) return;
        const all = regions(s.parentNode);
        const i = all.indexOf(s);
        const g = gridOf(s);
        const n = Number(g.dataset.rlColumns || 1);
        const own = s.querySelectorAll('[data-rl-key]').length;
        b.innerHTML = `<span class="rl-region-name">${I.layout}<strong>${esc(s.dataset.rlTitle || 'Περιοχή ' + (i + 1))}</strong><small>${own === 1 ? '1 ενότητα' : own + ' ενότητες'}</small></span>`
            + `<span class="rl-seg rl-region-cols" title="Στήλες">${[1, 2, 3, 4].map((k) => `<button type="button" data-rcols="${k}" class="${k === n ? 'is-on' : ''}" title="${k} ${k === 1 ? 'στήλη' : 'στήλες'}">${rowIcon(k, '')}</button>`).join('')}</span>`
            + `<button type="button" data-ract="up" title="Πάνω"${i === 0 ? ' disabled' : ''}>${I.up}</button><button type="button" data-ract="down" title="Κάτω"${i === all.length - 1 ? ' disabled' : ''}>${I.down}</button>`
            + `<button type="button" data-ract="config" title="Τίτλος και πλάτος στηλών">${I.gear}</button>`
            + `<button type="button" data-ract="dup" title="Αντίγραφο περιοχής">${I.copy}</button>`
            + `<button type="button" data-ract="delete" class="rl-danger" title="Διαγραφή περιοχής"${all.length < 2 ? ' disabled' : ''}>${I.trash}</button>`;
    }
    function decorateRegions(p) {
        if (!p || !p.dataset.rlCustom) return;
        regions(p).forEach((s) => {
            if (!s.querySelector(':scope > .rl-region-bar')) {
                const b = document.createElement('div');
                b.className = 'rl-region-bar';
                b.dataset.rlUi = '1';
                s.prepend(b);
            }
            refreshRegionBar(s);
        });
        if (!p.querySelector(':scope > .rl-add-region')) {
            const a = document.createElement('div');
            a.className = 'rl-add-region';
            a.dataset.rlUi = '1';
            a.innerHTML = `<span>${I.plus} Νέα περιοχή</span>${QUICK_ROWS.map(([n, r]) => `<button type="button" data-qrow="${n}|${r}" title="${n} ${n === 1 ? 'στήλη' : 'στήλες'}${r && RATIO_NAME[r] ? ' · ' + RATIO_NAME[r] : ''}">${rowIcon(n, r)}</button>`).join('')}`;
            p.appendChild(a);
        }
    }
    function regionDialog(s) {
        const g = gridOf(s);
        const n = Number(g.dataset.rlColumns || 1);
        modal(`<h3>Ρυθμίσεις περιοχής</h3>
<div class="field"><label>Τίτλος <small class="muted">(προαιρετικός, φαίνεται πάνω από την περιοχή)</small></label><input class="input" name="rtitle" maxlength="80" value="${esc(s.dataset.rlTitle || '')}" placeholder="π.χ. Οικονομικά"></div>
<div class="rl-row"><div class="field"><span class="label">Στήλες</span><div class="rl-seg rl-seg-lg">${[1, 2, 3, 4].map((k) => `<label><input type="radio" name="columns" value="${k}"${n === k ? ' checked' : ''}><span>${k}</span></label>`).join('')}</div></div>
<div class="field" data-ratio-box><span class="label">Πλάτος στηλών</span><div class="rl-ratios" data-ratios></div></div></div>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Εφαρμογή</button></div>`, (f, close) => {
            const cur = () => Number((f.querySelector('input[name=columns]:checked') || {}).value || 1);
            const draw = (keep) => { const list = (B.ratios || {})[cur()] || []; f.querySelector('[data-ratio-box]').hidden = !list.length; f.querySelector('[data-ratios]').innerHTML = ratioOpts(cur(), list.includes(keep) ? keep : list[0]); };
            draw(g.dataset.rlRatio || '');
            f.addEventListener('change', (e) => { if (e.target.name === 'columns') draw(null); });
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                setRegionTitle(s, f.elements.namedItem('rtitle').value.trim());
                setColumns(g, cur());
                setRatio(g, (f.querySelector('input[name=ratio]:checked') || {}).value || '');
                regions(s.parentNode).forEach(refreshRegionBar);
                touch(); close(); flash(s);
            });
        });
    }
    function onRegion(e) {
        const q = e.target.closest('[data-qrow]');
        if (q) {
            e.preventDefault();
            const p = q.closest('[data-panel]');
            const [n, r] = q.dataset.qrow.split('|');
            const s = makeRegion(p, { id: uid('r'), columns: Number(n), ratio: r });
            decorateRegions(p);
            gridOf(s).querySelectorAll('[data-rl-zone]').forEach(decorateZone);
            touch(); flash(s);
            return true;
        }
        const b = e.target.closest('.rl-region-bar button');
        if (!b) return false;
        e.preventDefault();
        const s = b.closest('.rl-region');
        const p = s.parentNode;
        if (b.dataset.rcols) { setColumns(gridOf(s), Number(b.dataset.rcols)); setRatio(gridOf(s), gridOf(s).dataset.rlRatio || ''); }
        const a = b.dataset.ract;
        if (a === 'up' && s.previousElementSibling) p.insertBefore(s, s.previousElementSibling);
        if (a === 'down' && s.nextElementSibling && s.nextElementSibling.classList.contains('rl-region')) p.insertBefore(s.nextElementSibling, s);
        if (a === 'config') { regionDialog(s); return true; }
        if (a === 'dup') {
            const r = rowOf(s);
            const ns = makeRegion(p, { ...r, id: uid('r'), title: r.title ? r.title + ' (αντίγραφο)' : '' }, s.nextSibling);
            const zs = Array.from(gridOf(s).querySelectorAll('[data-rl-zone]'));
            const nzs = Array.from(gridOf(ns).querySelectorAll('[data-rl-zone]'));
            let skipped = 0;
            zs.forEach((z, i) => Array.from(z.children).filter((c) => c.dataset.rlKey).forEach((c) => {
                if (!c.dataset.rlType) { skipped++; return; }
                const nc = makeCard(uid('x'), JSON.parse(JSON.stringify(c._def)));
                setMeta(nc, c._meta || {});
                nzs[i].appendChild(nc);
            }));
            decorateRegions(p);
            nzs.forEach((z) => { decorateZone(z); z.appendChild(z.querySelector(':scope > .rl-add')); Array.from(z.children).filter((c) => c.dataset.rlKey).forEach(decorateCard); });
            if (skipped) toast(`${skipped} ενότητες της σελίδας δεν αντιγράφονται (υπάρχουν μία φορά).`, 'info');
            flash(ns);
        }
        if (a === 'delete') {
            const all = regions(p);
            if (all.length < 2) return true;
            const cs = Array.from(s.querySelectorAll('[data-rl-key]'));
            const own = cs.filter((c) => c.dataset.rlType).length;
            const page = cs.length - own;
            if (cs.length && !window.confirm(`Διαγραφή της περιοχής «${s.dataset.rlTitle || 'Περιοχή ' + (all.indexOf(s) + 1)}»;${own ? ` Διαγράφονται ${own === 1 ? 'η δική σας ενότητα' : `οι ${own} δικές σας ενότητες`} της.` : ''}${page ? ` ${page === 1 ? 'Η ενότητα της σελίδας μεταφέρεται' : `Οι ${page} ενότητες της σελίδας μεταφέρονται`} στην πρώτη περιοχή.` : ''} (Ctrl+Z για αναίρεση)`)) return true;
            removeRegion(s, all.find((x) => x !== s));
        }
        regions(p).forEach(refreshRegionBar);
        touch();
        return true;
    }
    function setTabMeta(b, m) {
        b._meta = { when: m && m.when && m.when.conditions && m.when.conditions.length ? m.when : null };
        b.classList.toggle('rl-cond', !!b._meta.when);
        b.classList.toggle('rl-cond-off', !!b._meta.when && !matches(b._meta.when));
    }
    function makeCard(key, c) {
        const el = document.createElement('div');
        el.className = 'card rl-custom-card';
        el.dataset.rlKey = key;
        el.dataset.rlType = c.type;
        fillCard(el, c);
        return el;
    }
    const TYPE_META = { fields: ['Πεδία', 'list'], text: ['Σημείωση', 'file'], links: ['Σύνδεσμοι', 'paperclip'], related: ['Σχετικές εγγραφές', 'layers'], html: ['HTML', 'code'], actions: ['Κουμπιά ενεργειών', 'zap'] };
    const relOf = (k) => (B.rels || []).find((r) => r.key === k);
    const relCache = {};
    function loadRelated(el, c) {
        const body = el.querySelector('.card-body');
        const k = `${c.rel}|${c.filter}|${c.limit}`;
        const draw = (d) => {
            const cnt = el.querySelector('.rl-rel-count');
            if (cnt) cnt.textContent = d.total ? String(d.total) : '';
            if (!d.rows.length) { body.innerHTML = '<p class="muted small rl-rel-empty">Δεν υπάρχουν εγγραφές.</p>'; return; }
            body.innerHTML = `<ul class="rl-rel">${d.rows.map((r) => { const inner = `<span class="rl-rel-ic">${icon(r.icon)}</span><span class="rl-rel-main"><strong>${esc(r.title)}</strong>${r.sub ? `<small>${esc(r.sub)}</small>` : ''}</span>${r.right ? `<span class="rl-rel-right">${esc(r.right)}</span>` : ''}`; return `<li class="${r.tone ? 'is-' + r.tone : ''}">${r.url ? `<a href="${esc(r.url)}">${inner}</a>` : `<div>${inner}</div>`}</li>`; }).join('')}</ul>${d.total > d.rows.length ? `<p class="muted small rl-rel-more">και ${d.total - d.rows.length} ακόμη</p>` : ''}`;
        };
        if (relCache[k]) { draw(relCache[k]); return; }
        body.innerHTML = '<p class="muted small rl-rel-empty">Φόρτωση…</p>';
        if (!B.id) return;
        const u = `${B.base}/related?id=${B.id}&rel=${encodeURIComponent(c.rel)}&filter=${encodeURIComponent(c.filter || 'all')}&limit=${Number(c.limit) || 10}`;
        fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => (r.ok ? r.json() : Promise.reject(r)))
            .then((d) => { relCache[k] = d; draw(d); })
            .catch(() => { body.innerHTML = '<p class="muted small rl-rel-empty">Δεν φορτώθηκαν οι εγγραφές.</p>'; });
    }
    const isEmptyVal = (v) => !v || (/class="muted">—</.test(v) && v.length < 40);
    const safeUrl = (u) => (/^(https?:\/\/[^\s<>"]+|\/(?!\/)[^\s<>"]*)$/i.test(u) ? u : '');
    // λίγο markdown: **έντονα**, [κείμενο](url), γραμμές «- » ως λίστα
    function mdLite(t) {
        const inline = (x) => esc(x)
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (m, l, u) => { const su = safeUrl(u.replace(/&amp;/g, '&')); return su ? `<a href="${esc(su)}"${/^https?:/i.test(su) ? ' target="_blank" rel="noopener"' : ''}>${l}</a>` : m; });
        const out = [];
        let list = null;
        String(t || '').split('\n').forEach((line) => {
            const m = line.match(/^\s*[-•]\s+(.*)$/);
            if (m) { if (!list) { list = []; out.push(list); } list.push(inline(m[1])); return; }
            list = null;
            out.push(inline(line));
        });
        return out.map((x) => (Array.isArray(x) ? `<ul>${x.map((li) => `<li>${li}</li>`).join('')}</ul>` : (x ? `<p>${x}</p>` : ''))).join('');
    }
    // ---- ενότητα HTML: μεταβλητές {{πεδίο}} (κείμενο) / {{{πεδίο}}} (με μορφοποίηση) και καθάρισμα (ίδιοι κανόνες με το App\Crm\HtmlSanitizer)
    const H_TAGS = {
        div: [], span: [], p: [], br: [], hr: [], strong: [], b: [], em: [], i: [], u: [], s: [], small: [], mark: [], sub: [], sup: [], abbr: [], time: ['datetime'],
        h1: [], h2: [], h3: [], h4: [], h5: [], h6: [], ul: [], ol: ['start'], li: [], dl: [], dt: [], dd: [],
        table: [], thead: [], tbody: [], tfoot: [], tr: [], caption: [], th: ['colspan', 'rowspan', 'align', 'width'], td: ['colspan', 'rowspan', 'align', 'width'],
        a: ['href', 'target'], img: ['src', 'alt', 'width', 'height'], blockquote: [], pre: [], code: [], figure: [], figcaption: [],
        section: [], header: [], footer: [], article: [], details: ['open'], summary: [],
    };
    const H_DROP = new Set(['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'option',
        'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'head', 'title', 'audio', 'video', 'source', 'canvas', 'dialog']);
    function htmlUrl(u, img) {
        u = String(u || '').trim();
        if (!u) return false;
        if (/^tel:[0-9+()\-\s]+$/i.test(u)) return !img;
        if (/[\x00-\x20<>"'\\]/.test(u)) return false;
        if (/^(https?:\/\/|\/(?!\/))/i.test(u)) return true;
        if (img) return /^data:image\/(png|jpe?g|gif|webp);base64,[a-z0-9+/=]+$/i.test(u);
        return /^(mailto:\S+|#[\w-]*)$/i.test(u);
    }
    function htmlStyle(css) {
        return String(css || '').split(';').map((d) => {
            const i = d.indexOf(':');
            if (i < 0) return '';
            const p = d.slice(0, i).trim().toLowerCase();
            const v = d.slice(i + 1).trim();
            if (!/^-?[a-z][a-z-]{0,40}$/.test(p) || !v || v.length > 300) return '';
            if (/(url\s*\(|expression|javascript|vbscript|@import|behavior|binding|\\|<|>|\/\*)/i.test(v)) return '';
            if (p === 'position' && !['relative', 'static', 'sticky'].includes(v.toLowerCase())) return '';
            if (['behavior', '-moz-binding', 'content'].includes(p)) return '';
            return `${p}: ${v}`;
        }).filter(Boolean).join('; ');
    }
    function htmlWalk(node) {
        Array.from(node.childNodes).forEach((ch) => {
            if (ch.nodeType === 3) return;
            if (ch.nodeType !== 1) { ch.remove(); return; }
            const tag = ch.localName;
            if (H_DROP.has(tag) || ch.namespaceURI !== 'http://www.w3.org/1999/xhtml') { ch.remove(); return; }
            if (!Object.prototype.hasOwnProperty.call(H_TAGS, tag)) { htmlWalk(ch); ch.replaceWith(...ch.childNodes); return; }
            const allowed = ['class', 'style', 'title', ...H_TAGS[tag]];
            Array.from(ch.attributes).forEach((a) => {
                const n = a.name.toLowerCase();
                let v = a.value;
                let keep = allowed.includes(n);
                if (keep && n === 'style') { v = htmlStyle(v); keep = !!v; }
                else if (keep && n === 'href') keep = htmlUrl(v, false);
                else if (keep && n === 'src') keep = htmlUrl(v, true);
                else if (keep && n === 'target') v = '_blank';
                else if (keep && ['colspan', 'rowspan', 'start', 'width', 'height'].includes(n)) keep = /^\d{1,4}%?$/.test(v.trim());
                else if (keep && n === 'align') keep = ['left', 'right', 'center'].includes(v.toLowerCase());
                else if (keep && n === 'class') { v = v.replace(/[^\w\- ]/g, '').trim(); keep = !!v; }
                ch.removeAttribute(a.name);
                if (keep) ch.setAttribute(n, v.slice(0, 2000));
            });
            if (tag === 'a' && ch.getAttribute('target') === '_blank') ch.setAttribute('rel', 'noopener noreferrer');
            htmlWalk(ch);
        });
    }
    function cleanHtml(html) {
        const t = document.createElement('template');
        t.innerHTML = String(html || '').slice(0, 20000);
        htmlWalk(t.content);
        const d = document.createElement('div');
        d.appendChild(t.content);
        return d.innerHTML;
    }
    const varText = (k) => {
        if (B.texts && Object.prototype.hasOwnProperty.call(B.texts, k)) return B.texts[k];
        if (B.vars && Object.prototype.hasOwnProperty.call(B.vars, k)) return B.vars[k];
        return '';
    };
    function fillVars(html) {
        return String(html || '')
            .replace(/\{\{\{\s*([a-z0-9_.]+)\s*\}\}\}/gi, (m, k) => (B.values && Object.prototype.hasOwnProperty.call(B.values, k) && !isEmptyVal(B.values[k]) ? B.values[k] : esc(varText(k))))
            .replace(/\{\{\s*([a-z0-9_.]+)\s*\}\}/gi, (m, k) => esc(varText(k)));
    }
    const renderHtml = (src) => cleanHtml(fillVars(src));
    function htmlTemplates() {
        const fs = B.fields.slice(0, 6);
        const f1 = fs[0] ? fs[0].key : 'user.name';
        const f2 = fs[1] ? fs[1].key : 'today';
        return [
            ['Κάρτα με επικεφαλίδα', `<div style="display: flex; gap: 14px; align-items: center">
  <div style="width: 46px; height: 46px; border-radius: 12px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 700">★</div>
  <div>
    <h3 style="margin: 0">{{${f1}}}</h3>
    <p class="muted" style="margin: 2px 0 0">{{${f2}}}</p>
  </div>
</div>`],
            ['Πίνακας στοιχείων', `<table style="width: 100%; border-collapse: collapse">
${(fs.length ? fs : [{ key: 'user.name', label: 'Χρήστης' }, { key: 'today', label: 'Σήμερα' }]).map((x) => `  <tr><th align="left" style="padding: 6px 8px; border-bottom: 1px solid #e5e7eb; color: #64748b; font-weight: 500">${esc(x.label)}</th><td style="padding: 6px 8px; border-bottom: 1px solid #e5e7eb">{{{${x.key}}}}</td></tr>`).join('\n')}
</table>`],
            ['Banner ειδοποίησης', `<div style="padding: 14px 16px; border-radius: 12px; background: linear-gradient(90deg, #fef3c7, #fde68a); color: #78350f">
  <strong>Προσοχή:</strong> ελέγξτε τα στοιχεία πριν από κάθε νέα προσφορά.
  <small style="display: block; margin-top: 4px; opacity: .8">Ενημερώθηκε από {{user.name}} · {{today}}</small>
</div>`],
            ['Κουμπιά ενεργειών', `<p style="margin: 0 0 10px">Γρήγορες ενέργειες για <strong>{{${f1}}}</strong>:</p>
<div style="display: flex; gap: 8px; flex-wrap: wrap">
  <a class="btn btn-primary btn-sm" href="/crm/deals">Ευκαιρίες</a>
  <a class="btn btn-ghost btn-sm" href="/crm/activities">Δραστηριότητες</a>
  <a class="btn btn-ghost btn-sm" href="/crm/quotes">Προσφορές</a>
</div>`],
            ['Δύο στήλες', `<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px">
  <div><h4 style="margin: 0 0 6px">Αριστερά</h4><p style="margin: 0">Κείμενο…</p></div>
  <div><h4 style="margin: 0 0 6px">Δεξιά</h4><p style="margin: 0">Κείμενο…</p></div>
</div>`],
        ];
    }
    function fillCard(el, c) {
        el._def = c;
        const title = c.title || (TYPE_META[c.type] || TYPE_META.text)[0];
        el.dataset.rlTitle = title;
        let body;
        if (c.type === 'fields') {
            const style = c.style || 'grid';
            const items = (c.fields || []).map((k) => {
                const fd = B.fields.find((x) => x.key === k);
                if (!fd) return '';
                const v = B.values[k];
                if (c.hide_empty && isEmptyVal(v)) return '';
                return `<div><dt>${esc(fd.label)}</dt><dd>${v || '<span class="muted">—</span>'}</dd></div>`;
            }).join('');
            body = items ? `<dl class="rl-fields rl-fields-${c.columns || 2} rl-fs-${style}">${items}</dl>` : `<p class="muted small">${(c.fields || []).length ? 'Όλα τα πεδία είναι κενά.' : 'Δεν επιλέχθηκαν πεδία.'}</p>`;
        } else if (c.type === 'related') {
            body = '';
        } else if (c.type === 'html') {
            body = `<div class="rl-html">${renderHtml(c.html) || '<p class="muted small">Κενή ενότητα HTML.</p>'}</div>`;
        } else if (c.type === 'actions') {
            body = `<div class="ab-slot ab-slot-${c.layout === 'stack' ? 'stack' : 'row'}" data-ab-slot="${esc((c.buttons || []).join(','))}"></div>`;
        } else if (c.type === 'links') {
            const ls = (c.links || []).filter((l) => safeUrl(l.url));
            body = ls.length ? `<ul class="rl-links">${ls.map((l) => `<li><a href="${esc(l.url)}"${/^https?:/i.test(l.url) ? ' target="_blank" rel="noopener"' : ''}>${icon(/^https?:/i.test(l.url) ? 'paperclip' : 'layers')}<span>${esc(l.label || l.url)}</span></a></li>`).join('')}</ul>` : '<p class="muted small">Δεν υπάρχουν σύνδεσμοι.</p>';
        } else {
            body = `<div class="rl-text rl-tone-${c.tone || 'plain'}">${mdLite(c.text)}</div>`;
        }
        const ric = c.type === 'related' && relOf(c.rel) ? relOf(c.rel).icon : null;
        el.innerHTML = `<div class="card-header"><h3>${icon(c.icon || ric || (TYPE_META[c.type] || TYPE_META.text)[1])} ${esc(title)}${c.type === 'related' ? ' <span class="count rl-rel-count"></span>' : ''}</h3></div><div class="card-body">${body}</div>`;
        el.classList.toggle('rl-bare', c.type === 'html' && !!c.bare);
        if (c.type === 'related') loadRelated(el, c);
        if (c.type === 'actions') document.dispatchEvent(new CustomEvent('ab:fill', { detail: el }));
    }
    // χρώμα και συνθήκη εμφάνισης (για όλες τις ενότητες)
    function setMeta(el, m) {
        el._meta = { accent: m.accent || '', when: m.when && m.when.conditions && m.when.conditions.length ? m.when : null };
        el.classList.toggle('rl-accent', !!el._meta.accent);
        if (el._meta.accent) el.style.setProperty('--rl-accent', el._meta.accent); else el.style.removeProperty('--rl-accent');
        el.classList.toggle('rl-cond', !!el._meta.when);
        el.classList.toggle('rl-cond-off', !!el._meta.when && !matches(el._meta.when));
    }
    function test(c, v) {
        const want = String(c.value || '').trim();
        v = v == null ? '' : String(v).trim();
        const num = (x) => x !== '' && !isNaN(Number(x));
        switch (c.op) {
            case 'empty': return v === '';
            case 'filled': return v !== '';
            case 'ne': return v.toLowerCase() !== want.toLowerCase();
            case 'contains': return want !== '' && v.toLowerCase().includes(want.toLowerCase());
            case 'gt': return num(v) && num(want) ? Number(v) > Number(want) : v > want;
            case 'lt': return num(v) && num(want) ? Number(v) < Number(want) : v < want;
            default: return v.toLowerCase() === want.toLowerCase();
        }
    }
    function matches(r) {
        const cs = (r && r.conditions) || [];
        if (!cs.length) return true;
        const all = r.match === 'all';
        for (const c of cs) {
            const ok = (B.raw || {}).hasOwnProperty(c.field) && test(c, B.raw[c.field]);
            if (ok && !all) return true;
            if (!ok && all) return false;
        }
        return all;
    }
    function setCardTitle(c, text) {
        const h = c.querySelector('.card-header h3, .card-header h2, h3, h2');
        if (!h) return;
        const n = Array.from(h.childNodes).find((x) => x.nodeType === 3 && x.textContent.trim());
        if (n) n.textContent = ' ' + text; else h.append(' ' + text);
    }

    // ------------------------------------------------------------------ εφαρμογή διάταξης
    function apply(cfg) {
        if (!cfg) return;
        // καρτέλες
        if (tabsEl && Array.isArray(cfg.tabs)) {
            cfg.tabs.forEach((t) => { if (t.custom && !tabsEl.querySelector(`[data-tab="${CSS.escape(t.key)}"]`)) makeTab(t); });
            const order = cfg.tabs.map((t) => t.key);
            const bs = buttons();
            const sorted = [...order.map((k) => bs.find((b) => b.dataset.tab === k)).filter(Boolean), ...bs.filter((b) => !order.includes(b.dataset.tab))];
            sorted.forEach((b) => tabsEl.appendChild(b));
            cfg.tabs.forEach((t) => {
                const b = tabsEl.querySelector(`:scope > [data-tab="${CSS.escape(t.key)}"]`);
                if (!b) return;
                if (t.label) setLabel(b, t.label);
                if (t.icon) setTabIcon(b, t.icon);
                b.classList.toggle('rl-is-hidden', !!t.hidden);
                b.classList.toggle('rl-removed', !!t.removed);
                if (t.custom) { b.dataset.rlLabel = t.label || b.dataset.rlLabel; const p = panelOf(t.key); if (p) syncRows(p, rowsCfg(t)); }
                setTabMeta(b, t);
            });
        }
        // δικές μας ενότητες (δημιουργούνται στη ζώνη τους παρακάτω)
        const cardsCfg = cfg.cards || {};
        const pool = {};
        Object.entries(cardsCfg).forEach(([k, c]) => { if (c.type && !cardByKey(k)) pool[k] = makeCard(k, c); });
        // ζώνες
        const zcfg = cfg.zones || {};
        const placed = new Set(Object.values(zcfg).flat());
        Object.entries(zcfg).forEach(([zk, keys]) => {
            const z = $(`[data-rl-zone="${CSS.escape(zk)}"]`);
            if (!z) return;
            const els = keys.map((k) => cardByKey(k) || pool[k]).filter(Boolean);
            const rest = Array.from(z.children).filter((c) => isCard(c) && c.dataset.rlKey && !placed.has(c.dataset.rlKey));
            [...els, ...rest].forEach((c) => z.appendChild(c));
        });
        // ενότητες χωρίς ζώνη που υπάρχει (π.χ. η καρτέλα τους χάθηκε) → στην πρώτη ζώνη
        Object.values(pool).forEach((c) => { if (!c.parentNode) { const z = zones()[0]; if (z) z.appendChild(c); } });
        Object.entries(cardsCfg).forEach(([k, c]) => {
            const el = cardByKey(k);
            if (!el) return;
            if (c.title && !c.type) setCardTitle(el, c.title);
            if (c.title) el.dataset.rlTitleSet = c.title;
            el.classList.toggle('rl-is-hidden', !!c.hidden);
            el.classList.toggle('rl-removed', !!c.removed);
            setCollapsed(el, !!c.collapsed);
            setMeta(el, c);
        });
        // KPI
        if (kpiBox && cfg.kpis) {
            const ks = kpis();
            const order = cfg.kpis.order || [];
            [...order.map((k) => ks.find((x) => x.dataset.rlKpi === k)).filter(Boolean), ...ks.filter((x) => !order.includes(x.dataset.rlKpi))].forEach((x) => kpiBox.appendChild(x));
            ks.forEach((x) => x.classList.toggle('rl-is-hidden', (cfg.kpis.hidden || []).includes(x.dataset.rlKpi)));
        }
        root.classList.toggle('rl-compact', cfg.density === 'compact');
        defaultTab = cfg.default_tab || null;
    }
    function setCollapsed(el, on) {
        el.classList.toggle('rl-collapsed', on);
        el.dataset.rlCollapsible = on ? '1' : (el.dataset.rlCollapsible || '');
        const head = el.querySelector(':scope > .card-header');
        if (!head) return;
        let t = head.querySelector('[data-rl-fold]');
        if (!on && t) t.remove();
        if (on && !t) {
            t = document.createElement('button');
            t.type = 'button'; t.className = 'rl-fold'; t.dataset.rlFold = '1'; t.dataset.rlUi = '1';
            t.title = 'Άνοιγμα / κλείσιμο ενότητας';
            t.innerHTML = I.chevron;
            head.appendChild(t);
        }
    }
    root.addEventListener('click', (e) => {
        const t = e.target.closest('[data-rl-fold]');
        if (!t || root.classList.contains('rl-editing')) return;
        e.preventDefault();
        t.closest('[data-rl-key]').classList.toggle('rl-open');
    });

    // ------------------------------------------------------------------ εκκίνηση
    let defaultTab = null;
    initZones();
    initTabs();
    const orig = {
        zones: zones().map((z) => [z, Array.from(z.children).filter((c) => c.dataset.rlKey)]),
        tabs: buttons().map((b) => { const sv = b.querySelector(':scope > svg'); b._iconHtml = sv ? sv.outerHTML : ''; return b; }),
        kpis: kpis(),
    };
    let previewCfg = null;
    if (window.self !== window.top && String(window.name).startsWith('rl-preview:')) {
        try { previewCfg = JSON.parse(window.name.slice(11)); } catch (e) { /* */ }
        document.documentElement.classList.add('rl-in-preview');
    }
    try { apply(previewCfg || (B.active ? B.active.config : null)); } catch (err) { console.error('Διάταξη σελίδας:', err); }
    if (tabsEl) activate(location.hash.slice(1) || defaultTab || '', false);
    root.classList.remove('rl-pending');

    // ------------------------------------------------------------------ κουμπιά διάταξης
    if (previewCfg) return;
    const host = $('[data-rl-actions]') || $('.record-hero-actions') || $('.page-header .actions');
    if (!host) return;
    const box = document.createElement('div');
    box.className = 'rl-picker';
    box.dataset.rlUi = '1';
    const activeName = B.active ? B.active.name : 'Βασική';
    box.innerHTML = `<button type="button" class="btn btn-ghost rl-picker-btn" data-rl-menu aria-haspopup="true" aria-expanded="false" title="Διάταξη σελίδας: ${esc(activeName)}${B.locked ? ' (κλειδωμένη)' : ''}">${I.layout}<span class="rl-picker-name">${esc(activeName)}</span>${B.locked ? I.lock : I.chevron}</button>`;
    host.prepend(box);
    const canCustomize = !B.locked || B.can_share;

    let pop = null;
    function closePop() { if (pop) { pop.remove(); pop = null; box.querySelector('[data-rl-menu]').setAttribute('aria-expanded', 'false'); } }
    document.addEventListener('click', (e) => { if (pop && !pop.contains(e.target) && !e.target.closest('[data-rl-menu]')) closePop(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePop(); });
    box.querySelector('[data-rl-menu]').addEventListener('click', (e) => {
        e.stopPropagation();
        if (pop) { closePop(); return; }
        const reasons = { rule: 'αυτόματα από κανόνα', default: 'προεπιλογή', choice: 'δική σας επιλογή', locked: 'κλειδωμένη από τον διαχειριστή', preview: 'προεπισκόπηση', builtin: 'βασική' };
        const groups = { user: 'Προσωπικές', role: 'Ρόλου', tenant: 'Οργανισμού' };
        const activeId = B.active ? B.active.id : 0;
        let rows = '';
        if (!B.locked || B.can_share) {
            rows += `<button type="button" class="rl-pop-row${B.choice === 'auto' ? ' is-on' : ''}" data-choice="auto"><span class="rl-pop-check">${B.choice === 'auto' ? I.check : ''}</span><span><strong>Αυτόματη</strong><small>κανόνες, μετά προεπιλογή ρόλου / οργανισμού</small></span></button>`;
            rows += `<button type="button" class="rl-pop-row${B.choice === 0 ? ' is-on' : ''}" data-choice="0"><span class="rl-pop-check">${B.choice === 0 ? I.check : ''}</span><span><strong>Βασική</strong><small>η σελίδα όπως σχεδιάστηκε</small></span></button>`;
            Object.entries(groups).forEach(([g, gl]) => {
                const ls = B.layouts.filter((l) => l.scope === g);
                if (!ls.length) return;
                rows += `<div class="rl-pop-group">${gl}</div>`;
                ls.forEach((l) => {
                    const flags = [l.is_default ? 'προεπιλογή' : '', l.locked ? 'κλειδωμένη' : '', l.rules && l.rules.conditions ? 'με κανόνες' : ''].filter(Boolean).join(' · ');
                    rows += `<div class="rl-pop-item"><button type="button" class="rl-pop-row${l.id === activeId ? ' is-active' : ''}" data-choice="${l.id}"><span class="rl-pop-check">${B.choice === l.id ? I.check : ''}</span><span><strong>${esc(l.name)}</strong><small>${esc(l.scope_label)}${flags ? ' · ' + flags : ''}</small></span></button>`
                        + (l.can_edit ? `<button type="button" class="rl-pop-icon" data-settings="${l.id}" title="Ρυθμίσεις">${I.gear}</button><button type="button" class="rl-pop-icon" data-delete="${l.id}" title="Διαγραφή">${I.trash}</button>` : '') + '</div>';
                });
            });
        }
        pop = document.createElement('div');
        pop.className = 'rl-pop';
        pop.innerHTML = `<div class="rl-pop-head"><strong>Διάταξη σελίδας</strong><small>Τώρα: ${esc(activeName)} · ${esc(reasons[B.reason] || '')}</small></div><div class="rl-pop-body">${rows}</div>`
            + (canCustomize ? `<div class="rl-pop-foot"><button type="button" class="btn btn-primary btn-sm" data-edit>${I.edit} Προσαρμογή διάταξης</button>${B.can_share ? `<a class="link-btn" href="${esc(B.base.replace(/\/[^/]+$/, ''))}?entity=${esc(B.entity)}">${I.gear} Διαχείριση</a>` : ''}</div>` : '<div class="rl-pop-foot"><span class="muted small">Η διάταξη ορίζεται από τον διαχειριστή.</span></div>');
        document.body.appendChild(pop);
        const r = box.getBoundingClientRect();
        pop.style.top = Math.min(r.bottom + 6, window.innerHeight - pop.offsetHeight - 8) + 'px';
        pop.style.left = Math.max(8, Math.min(window.innerWidth - pop.offsetWidth - 8, r.right - pop.offsetWidth)) + 'px';
        box.querySelector('[data-rl-menu]').setAttribute('aria-expanded', 'true');
        pop.addEventListener('click', async (ev) => {
            const ch = ev.target.closest('[data-choice]');
            const st = ev.target.closest('[data-settings]');
            const dl = ev.target.closest('[data-delete]');
            try {
                if (ch) {
                    const v = ch.dataset.choice === 'auto' ? 'auto' : Number(ch.dataset.choice);
                    await api(B.base + '/select', { method: 'POST', json: { choice: v } });
                    reload();
                } else if (st) {
                    closePop(); metaDialog(B.layouts.find((l) => l.id === Number(st.dataset.settings)), null);
                } else if (dl) {
                    const l = B.layouts.find((x) => x.id === Number(dl.dataset.delete));
                    if (!window.confirm(`Διαγραφή της διάταξης «${l.name}»;${l.scope !== 'user' ? ' Είναι κοινή: θα χαθεί για όλους.' : ''}`)) return;
                    await api(`${B.base}/${l.id}/delete`, { method: 'POST', json: {} });
                    toast('Η διάταξη διαγράφηκε.', 'success');
                    reload();
                } else if (ev.target.closest('[data-edit]')) {
                    closePop(); startEdit();
                }
            } catch (err) { toast(err.message || 'Η ενέργεια δεν ολοκληρώθηκε.', 'error'); }
        });
    });
    const reload = () => { const u = new URL(location.href); u.searchParams.delete('rl'); u.searchParams.delete('rl_edit'); location.href = u.toString(); };

    // ================================================================== ΕΠΕΞΕΡΓΑΣΤΗΣ
    let bar = null;
    let dragEl = null;
    function startEdit() {
        if (root.classList.contains('rl-editing')) return;
        root.classList.add('rl-editing');
        document.body.classList.add('rl-editing-body');
        bar = document.createElement('div');
        bar.className = 'rl-bar';
        bar.dataset.rlUi = '1';
        const target = B.active && B.active.can_edit ? `«${esc(B.active.name)}»` : 'νέα διάταξη';
        bar.innerHTML = `
<div class="rl-bar-main">
  <span class="rl-bar-title">${I.edit}<span><strong>Προσαρμογή διάταξης</strong><small>Σύρετε ενότητες και καρτέλες · αλλαγές σε ${target}</small></span></span>
  <div class="rl-bar-tools">
    <span class="rl-undo"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-undo title="Αναίρεση (Ctrl+Z)" disabled>${I.undo}</button><button type="button" class="btn btn-ghost btn-sm btn-icon" data-redo title="Επανάληψη (Ctrl+Y)" disabled>${I.redo}</button></span>
    <button type="button" class="btn btn-ghost btn-sm" data-outline title="Δομή σελίδας: όλες οι καρτέλες και ενότητες">${I.tree} <span>Δομή</span></button>
    <button type="button" class="btn btn-ghost btn-sm" data-library title="Βιβλιοθήκη: νέες ενότητες και ό,τι αφαιρέσατε από τη σελίδα">${I.layers} <span>Βιβλιοθήκη</span></button>
    <button type="button" class="btn btn-ghost btn-sm" data-tabs-mgr title="Καρτέλες: νέα, σειρά, μετονομασία, απόκρυψη, συνθήκες, αντιγραφή">${I.layout} <span>Καρτέλες</span></button>
    <button type="button" class="btn btn-ghost btn-sm" data-add-tab title="Νέα καρτέλα">${I.plus} <span>Νέα καρτέλα</span></button>
    <button type="button" class="btn btn-ghost btn-sm" data-dev="mobile" title="Προεπισκόπηση σε κινητό">${I.phone} <span>Κινητό</span></button>
    <label class="rl-density" title="Πυκνότητα"><input type="checkbox" data-density${root.classList.contains('rl-compact') ? ' checked' : ''}> <span>Συμπαγής</span></label>
    <button type="button" class="btn btn-ghost btn-sm btn-icon" data-more title="Περισσότερα: φόρτωση, εισαγωγή, εξαγωγή">${I.more}</button>
  </div>
  <div class="rl-bar-actions">
    <button type="button" class="btn btn-ghost btn-sm" data-cancel>Ακύρωση</button>
    ${B.active && B.active.can_edit ? `<button type="button" class="btn btn-ghost btn-sm" data-save-as>Αποθήκευση ως νέα</button><button type="button" class="btn btn-primary btn-sm" data-save>${I.check} Αποθήκευση</button>` : `<button type="button" class="btn btn-primary btn-sm" data-save-as>${I.check} Αποθήκευση ως νέα</button>`}
  </div>
</div>`;
        document.body.appendChild(bar);
        decorate();
        bar.addEventListener('click', onBar);
        bar.querySelector('[data-density]').addEventListener('change', (e) => { root.classList.toggle('rl-compact', e.target.checked); touch(); });
        window.addEventListener('beforeunload', guard);
        document.addEventListener('keydown', onKeys);
        hist = [snap()]; hpos = 0; refresh();
    }
    const guard = (e) => { if (root.classList.contains('rl-editing') && dirty) { e.preventDefault(); e.returnValue = ''; } };
    let dirty = false;
    // ---- ιστορικό αλλαγών (αναίρεση / επανάληψη): στιγμιότυπα της διάταξης
    let hist = [];
    let hpos = -1;
    const snap = () => JSON.stringify(serialize());
    function touch() {
        if (!bar) { dirty = true; return; }
        $$('.rl-region').forEach(refreshRegionBar);
        tabNewBtn();
        const sn = snap();
        if (sn === hist[hpos]) { if (outline) renderOutline(); return; }
        hist = hist.slice(0, hpos + 1);
        hist.push(sn);
        if (hist.length > 100) hist.shift();
        hpos = hist.length - 1;
        dirty = true;
        refresh();
    }
    function step(d) {
        const n = hpos + d;
        if (n < 0 || n >= hist.length) return;
        hpos = n;
        restore(JSON.parse(hist[hpos]));
        dirty = hpos > 0;
        refresh();
        toast(d < 0 ? 'Αναίρεση.' : 'Επανάληψη.', 'info');
    }
    function refresh() {
        if (!bar) return;
        bar.querySelector('[data-undo]').disabled = hpos <= 0;
        bar.querySelector('[data-redo]').disabled = hpos >= hist.length - 1;
        bar.querySelector('[data-density]').checked = root.classList.contains('rl-compact');
        if (outline) renderOutline();
    }
    function onKeys(e) {
        if (!root.classList.contains('rl-editing') || document.querySelector('.rl-modal')) return;
        const mod = e.ctrlKey || e.metaKey;
        if (!mod) return;
        const k = e.key.toLowerCase();
        if (k === 's') { e.preventDefault(); if (bar.querySelector('[data-save]')) save(); else metaDialog(null, serialize()); return; }
        if (e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"]')) return;
        if (k === 'z' && !e.shiftKey) { e.preventDefault(); step(-1); } else if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); step(1); }
    }

    // ---- επαναφορά της σελίδας στην αρχική της μορφή και εφαρμογή μιας διάταξης (αναίρεση, φόρτωση, εισαγωγή)
    function restore(cfg) {
        const editing = root.classList.contains('rl-editing');
        cards().filter((c) => c.dataset.rlType).forEach((c) => c.remove());
        orig.zones.forEach(([z, list]) => list.forEach((c) => z.insertBefore(c, z.querySelector(':scope > .rl-add'))));
        cards().forEach((c) => {
            c.classList.remove('rl-is-hidden', 'rl-open', 'rl-removed');
            setCollapsed(c, false);
            if (c.dataset.rlTitleSet) { delete c.dataset.rlTitleSet; setCardTitle(c, c.dataset.rlTitle); }
            setMeta(c, {});
        });
        if (tabsEl) {
            $$('[data-panel][data-rl-custom]').forEach((p) => p.remove());
            buttons().filter((b) => b.dataset.rlCustom).forEach((b) => b.remove());
            orig.tabs.forEach((b) => {
                tabsEl.appendChild(b);
                if (b.dataset.rlLabel) setLabel(b, b.dataset.rlLabel);
                const old = b.querySelector(':scope > svg');
                if (b._iconHtml) { const t = document.createElement('span'); t.innerHTML = b._iconHtml; old ? old.replaceWith(t.firstChild) : b.prepend(t.firstChild); }
                delete b.dataset.rlIcon;
                b.classList.remove('rl-is-hidden', 'rl-is-default', 'rl-removed');
                setTabMeta(b, null);
            });
        }
        if (kpiBox) orig.kpis.forEach((k) => { kpiBox.appendChild(k); k.classList.remove('rl-is-hidden'); const t = k.querySelector('[data-rl-kpitoggle]'); if (t) t.remove(); });
        root.classList.remove('rl-compact');
        defaultTab = null;
        apply(cfg || {});
        if (editing) {
            cards().forEach((c) => { const b0 = c.querySelector(':scope > .rl-card-bar'); if (b0) b0.remove(); });
            decorate();
        }
        if (tabsEl) activate(buttons().some((b) => b.dataset.tab === current) ? current : (defaultTab || ''), false);
    }
    function redecorate(c) { const b0 = c.querySelector(':scope > .rl-card-bar'); if (b0) b0.remove(); decorateCard(c); }

    // ---- πάνελ «Δομή»: όλες οι καρτέλες, στήλες και ενότητες σε δέντρο
    let outline = null;
    function toggleOutline(on) {
        const btn = bar.querySelector('[data-outline]');
        if (!on) { if (outline) outline.remove(); outline = null; document.body.classList.remove('rl-outline-open'); btn.classList.remove('is-on'); return; }
        outline = document.createElement('aside');
        outline.className = 'rl-outline';
        outline.dataset.rlUi = '1';
        document.body.appendChild(outline);
        document.body.classList.add('rl-outline-open');
        btn.classList.add('is-on');
        outline.addEventListener('click', onOutline);
        renderOutline();
    }
    function renderOutline() {
        if (!outline) return;
        const flags = (c) => [c.classList.contains('rl-collapsed') ? '<i title="Κλειστή στο άνοιγμα">κλειστή</i>' : '', c._meta && c._meta.when ? `<i class="rl-o-cond" title="Εμφάνιση υπό συνθήκη">${I.zap} συνθήκη</i>` : '', c.dataset.rlType ? '<i>δική σας</i>' : ''].join('');
        const zcards = (z) => {
            const cs = Array.from(z.children).filter((c) => c.dataset.rlKey && !c.classList.contains('rl-removed'));
            return cs.length ? cs.map((c) => `<div class="rl-o-card${c.classList.contains('rl-is-hidden') ? ' is-off' : ''}"${c._meta && c._meta.accent ? ` style="--c:${c._meta.accent}"` : ''}><button type="button" class="rl-o-go" data-go-card="${esc(c.dataset.rlKey)}"><span class="rl-o-dot"></span><span class="rl-o-t">${esc(cardTitle(c))}</span>${flags(c)}</button><button type="button" class="rl-o-eye" data-eye-card="${esc(c.dataset.rlKey)}" title="${c.classList.contains('rl-is-hidden') ? 'Εμφάνιση' : 'Απόκρυψη'}">${c.classList.contains('rl-is-hidden') ? I.eyeOff : I.eye}</button></div>`).join('') : '<div class="rl-o-empty">Καμία ενότητα</div>';
        };
        let h = '';
        zones().filter((z) => !zoneTab(z)).forEach((z) => { h += `<div class="rl-o-sec"><div class="rl-o-zone">${esc(z.dataset.rlZoneLabel || 'Επάνω μέρος')}</div>${zcards(z)}</div>`; });
        buttons().filter((b) => !b.classList.contains('rl-removed')).forEach((b) => {
            const k = b.dataset.tab;
            const off = b.classList.contains('rl-is-hidden');
            const sv = b.querySelector(':scope > svg');
            h += `<div class="rl-o-sec${off ? ' is-off' : ''}"><div class="rl-o-tab${k === current ? ' is-cur' : ''}"><button type="button" class="rl-o-go" data-go-tab="${esc(k)}">${sv ? sv.outerHTML : ''}<span class="rl-o-t">${esc(labelText(b))}</span>${k === defaultTab ? '<i>πρώτη</i>' : ''}${b._meta && b._meta.when ? `<i class="rl-o-cond">${I.zap} συνθήκη</i>` : ''}${b.dataset.rlCustom ? '<i>δική σας</i>' : ''}</button><button type="button" class="rl-o-eye" data-eye-tab="${esc(k)}" title="${off ? 'Εμφάνιση' : 'Απόκρυψη'} καρτέλας">${off ? I.eyeOff : I.eye}</button></div>`;
            const zs = zonesOfTab(k);
            zs.forEach((z, i) => { if (zs.length > 1) h += `<div class="rl-o-zone">${esc(z.dataset.rlZoneLabel || (zs.length === 2 ? (i ? 'πλαϊνή στήλη' : 'κύρια στήλη') : 'στήλη ' + (i + 1)))}</div>`; h += zcards(z); });
            if (!zs.length) h += '<div class="rl-o-empty">Περιεχόμενο της σελίδας (χωρίς ενότητες)</div>';
            h += '</div>';
        });
        const hidden = cards().filter((c) => c.classList.contains('rl-is-hidden')).length;
        const sc = outline.querySelector('.rl-o-body') ? outline.querySelector('.rl-o-body').scrollTop : 0;
        outline.innerHTML = `<div class="rl-o-head"><span><strong>${I.tree} Δομή σελίδας</strong><small>${buttons().length} καρτέλες · ${cards().length} ενότητες${hidden ? ` · ${hidden} κρυφές` : ''}</small></span><button type="button" class="btn btn-ghost btn-sm btn-icon" data-o-close title="Κλείσιμο">${I.x}</button></div><div class="rl-o-body">${h}</div><p class="rl-o-help">Κλικ για μετάβαση · Ctrl+Z αναίρεση · Ctrl+S αποθήκευση</p>`;
        outline.querySelector('.rl-o-body').scrollTop = sc;
    }
    function onOutline(e) {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.matches('[data-o-close]')) { toggleOutline(false); return; }
        if (b.dataset.goTab) { activate(b.dataset.goTab, true); renderOutline(); return; }
        if (b.dataset.eyeTab) { const t = buttons().find((x) => x.dataset.tab === b.dataset.eyeTab); if (t) { t.classList.toggle('rl-is-hidden'); touch(); } return; }
        const key = b.dataset.goCard || b.dataset.eyeCard;
        const c = key && cardByKey(key);
        if (!c) return;
        if (b.dataset.eyeCard) { const hb = c.querySelector('.rl-card-bar [data-act=hide]'); if (hb) hb.click(); return; }
        const t = zoneTab(c.parentNode);
        if (t && t !== current) activate(t, true);
        flash(c);
        renderOutline();
    }

    // ---- μενού «Περισσότερα»: ξεκίνημα από τη βασική, φόρτωση από άλλη διάταξη, εισαγωγή / εξαγωγή
    let morePop = null;
    function closeMore() { if (morePop) { morePop.remove(); morePop = null; } }
    document.addEventListener('click', (e) => { if (morePop && !morePop.contains(e.target) && !e.target.closest('[data-more]')) closeMore(); });
    function moreMenu(btn) {
        if (morePop) { closeMore(); return; }
        const others = B.layouts.filter((l) => l.config && (!B.active || l.id !== B.active.id));
        morePop = document.createElement('div');
        morePop.className = 'rl-pop rl-more-pop';
        morePop.dataset.rlUi = '1';
        morePop.innerHTML = `<div class="rl-pop-body">
<button type="button" class="rl-pop-row" data-m="scratch"><span class="rl-pop-check">${I.plus}</span><span><strong>Ξεκίνημα από το μηδέν</strong><small>κενή σελίδα· ό,τι υπήρχε μένει στη Βιβλιοθήκη</small></span></button>
<button type="button" class="rl-pop-row" data-m="blank"><span class="rl-pop-check">${I.x}</span><span><strong>Ξεκίνημα από τη βασική</strong><small>καθαρίζει όλες τις αλλαγές (αναιρείται)</small></span></button>
${others.length ? `<button type="button" class="rl-pop-row" data-m="load"><span class="rl-pop-check">${I.layout}</span><span><strong>Φόρτωση από άλλη διάταξη…</strong><small>ως βάση για αυτή που επεξεργάζεστε</small></span></button>` : ''}
<button type="button" class="rl-pop-row" data-m="export"><span class="rl-pop-check">${I.download}</span><span><strong>Εξαγωγή</strong><small>αρχείο JSON για αντίγραφο ή άλλον οργανισμό</small></span></button>
<button type="button" class="rl-pop-row" data-m="import"><span class="rl-pop-check">${I.upload}</span><span><strong>Εισαγωγή…</strong><small>από αρχείο ή επικόλληση JSON</small></span></button>
</div>`;
        document.body.appendChild(morePop);
        const r = btn.getBoundingClientRect();
        morePop.style.left = Math.max(8, Math.min(window.innerWidth - morePop.offsetWidth - 8, r.right - morePop.offsetWidth)) + 'px';
        morePop.style.top = Math.max(8, r.top - morePop.offsetHeight - 8) + 'px';
        morePop.addEventListener('click', (e) => {
            const it = e.target.closest('[data-m]');
            if (!it) return;
            closeMore();
            const m = it.dataset.m;
            if (m === 'scratch') fromScratch();
            if (m === 'blank') { restore({}); touch(); toast('Η σελίδα γύρισε στη βασική μορφή. Ctrl+Z για αναίρεση.', 'info'); }
            if (m === 'load') loadDialog(others);
            if (m === 'export') {
                const blob = new Blob([JSON.stringify({ softify_layout: 1, entity: B.entity, name: B.active ? B.active.name : 'Διάταξη', config: serialize() }, null, 2)], { type: 'application/json' });
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = `diataxi-${B.entity}-${new Date().toISOString().slice(0, 10)}.json`;
                document.body.appendChild(a); a.click(); a.remove();
                setTimeout(() => URL.revokeObjectURL(a.href), 2000);
            }
            if (m === 'import') importDialog();
        });
    }
    function loadDialog(list) {
        modal(`<h3>Φόρτωση από άλλη διάταξη</h3><p class="muted small">Η διάταξη που διαλέγετε μπαίνει στη σελίδα ως βάση. Δεν αλλάζει τίποτα μέχρι να αποθηκεύσετε.</p>
<div class="field"><label>Διάταξη</label><select class="input" name="lid">${list.map((l) => `<option value="${l.id}">${esc(l.name)} · ${esc(l.scope_label)}</option>`).join('')}</select></div>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Φόρτωση</button></div>`, (f, close) => {
            f.addEventListener('submit', (e) => { e.preventDefault(); const l = list.find((x) => x.id === Number(f.lid.value)); restore(l.config); touch(); close(); toast(`Φορτώθηκε η «${l.name}».`, 'success'); });
        });
    }
    function importDialog() {
        modal(`<h3>Εισαγωγή διάταξης</h3><p class="muted small">Από αρχείο που εξαγάγατε (από αυτόν ή άλλον οργανισμό). Ενότητες και πεδία που δεν υπάρχουν εδώ αγνοούνται.</p>
<div class="field"><label>Αρχείο</label><input class="input" type="file" accept="application/json,.json" data-file></div>
<div class="field"><label>ή επικόλληση</label><textarea class="input mono" name="json" rows="7" placeholder='{"config": {...}}'></textarea></div>
<p class="sv-error" data-err hidden></p>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Εισαγωγή</button></div>`, (f, close) => {
            f.querySelector('[data-file]').addEventListener('change', (e) => { const file = e.target.files[0]; if (!file) return; if (file.size > 500000) { err(f, 'Το αρχείο είναι πολύ μεγάλο.'); return; } const rd = new FileReader(); rd.onload = () => { f.json.value = String(rd.result); }; rd.readAsText(file); });
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                let d;
                try { d = JSON.parse(f.json.value); } catch (x) { err(f, 'Δεν είναι έγκυρο JSON.'); return; }
                const cfg = d && d.config ? d.config : d;
                if (!cfg || typeof cfg !== 'object' || (!cfg.tabs && !cfg.zones && !cfg.cards)) { err(f, 'Δεν βρέθηκε διάταξη στο αρχείο.'); return; }
                if (d.entity && d.entity !== B.entity && !window.confirm(`Η διάταξη είναι για άλλο τύπο εγγραφής (${d.entity}). Εισαγωγή παρ' όλα αυτά;`)) return;
                try { restore(cfg); } catch (x) { err(f, 'Η διάταξη δεν μπόρεσε να εφαρμοστεί.'); restore(JSON.parse(hist[hpos])); return; }
                touch(); close(); toast('Η διάταξη εισήχθη. Αποθηκεύστε για να μείνει.', 'success');
            });
        });
    }


    function onBar(e) {
        const dev = e.target.closest('[data-dev]');
        if (dev) { if (dev.dataset.dev === 'mobile') phonePreview(); return; }
        if (e.target.closest('[data-add-tab]')) { tabDialog(null); return; }
        if (e.target.closest('[data-tabs-mgr]')) { if (tabsEl) tabManager(); else toast('Αυτή η σελίδα δεν έχει καρτέλες· προσθέστε ενότητες στις στήλες της.', 'info'); return; }
        if (e.target.closest('[data-undo]')) { step(-1); return; }
        if (e.target.closest('[data-redo]')) { step(1); return; }
        if (e.target.closest('[data-outline]')) { toggleOutline(!outline); return; }
        if (e.target.closest('[data-library]')) { libraryDialog(); return; }
        const mb = e.target.closest('[data-more]');
        if (mb) { e.stopPropagation(); moreMenu(mb); return; }
        if (e.target.closest('[data-cancel]')) { if (!dirty || window.confirm('Ακύρωση των αλλαγών στη διάταξη;')) { dirty = false; location.reload(); } return; }
        if (e.target.closest('[data-reset]')) {
            if (!window.confirm('Να εμφανιστεί η βασική διάταξη της σελίδας; (οι αποθηκευμένες διατάξεις δεν αλλάζουν)')) return;
            api(B.base + '/select', { method: 'POST', json: { choice: 0 } }).then(() => { dirty = false; reload(); }, (err) => toast(err.message, 'error'));
            return;
        }
        if (e.target.closest('[data-save]')) { save(); return; }
        if (e.target.closest('[data-save-as]')) { metaDialog(null, serialize()); }
    }

    // ---- προεπισκόπηση κινητού: η ίδια σελίδα σε iframe 390px με τη διάταξη που επεξεργάζεστε (χωρίς αποθήκευση)
    function phonePreview() {
        const u = new URL(location.href);
        u.searchParams.delete('rl_edit');
        u.searchParams.set('rl_frame', '1');
        u.hash = current || '';
        const ov = document.createElement('div');
        ov.className = 'rl-phone-ov';
        ov.dataset.rlUi = '1';
        ov.innerHTML = `<div class="rl-phone"><div class="rl-phone-head"><strong>${I.phone} Προεπισκόπηση κινητού</strong><small>Με τις αλλαγές που δεν έχουν αποθηκευτεί ακόμη</small><button type="button" class="btn btn-ghost btn-sm btn-icon" data-close title="Κλείσιμο">${I.x}</button></div><iframe title="Προεπισκόπηση κινητού"></iframe></div>`;
        const fr = ov.querySelector('iframe');
        fr.name = 'rl-preview:' + JSON.stringify(serialize());
        fr.src = u.toString();
        document.body.appendChild(ov);
        const close = () => { ov.remove(); document.removeEventListener('keydown', onKey); };
        const onKey = (e) => { if (e.key === 'Escape') close(); };
        document.addEventListener('keydown', onKey);
        ov.addEventListener('click', (e) => { if (e.target === ov || e.target.closest('[data-close]')) close(); });
    }

    // ---- διακόσμηση στοιχείων στη λειτουργία επεξεργασίας
    function decorate() {
        cards().forEach(decorateCard);
        zones().forEach(decorateZone);
        buttons().forEach(decorateTab);
        tabNewBtn();
        $$('[data-panel][data-rl-custom]').forEach(decorateRegions);
        kpis().forEach(decorateKpi);
        bindDnD();
    }
    function cardTitle(c) { return c.dataset.rlTitleSet || c.dataset.rlTitle || 'Ενότητα'; }
    function decorateCard(c) {
        if (c.querySelector(':scope > .rl-card-bar')) return;
        c.classList.add('rl-card');
        const custom = !!c.dataset.rlType;
        const b = document.createElement('div');
        b.className = 'rl-card-bar';
        b.dataset.rlUi = '1';
        b.innerHTML = `<button type="button" class="rl-handle" data-act="drag" title="Σύρετε για μετακίνηση" draggable="false">${I.drag}</button>`
            + `<span class="rl-card-name">${esc(cardTitle(c))}</span>`
            + (c._meta && c._meta.when ? `<span class="rl-cond-badge" title="Φαίνεται μόνο σε εγγραφές που ταιριάζουν${c.classList.contains('rl-cond-off') ? ' — όχι σε αυτή' : ''}">${I.zap}${c.classList.contains('rl-cond-off') ? 'δεν ισχύει εδώ' : 'συνθήκη'}</span>` : '')
            + `<button type="button" data-act="up" title="Πάνω">${I.up}</button><button type="button" data-act="down" title="Κάτω">${I.down}</button>`
            + `<button type="button" data-act="move" title="Μετακίνηση σε άλλη καρτέλα / στήλη">${I.move}</button>`
            + `<button type="button" data-act="config" title="Ρυθμίσεις ενότητας: τίτλος, χρώμα, συνθήκη">${I.gear}</button>`
            + `<button type="button" data-act="fold" class="${c.classList.contains('rl-collapsed') ? 'is-on' : ''}" title="Κλειστή όταν ανοίγει η σελίδα">${I.fold}</button>`
            + `<button type="button" data-act="hide" class="${c.classList.contains('rl-is-hidden') ? 'is-on' : ''}" title="Απόκρυψη">${c.classList.contains('rl-is-hidden') ? I.eyeOff : I.eye}</button>`
            + (custom ? `<button type="button" data-act="dup" title="Αντίγραφο ενότητας">${I.copy}</button>` : '')
            + `<button type="button" data-act="delete" title="${custom ? 'Διαγραφή ενότητας' : 'Αφαίρεση από τη διάταξη (επαναφορά από τη Βιβλιοθήκη)'}">${I.trash}</button>`;
        c.prepend(b);
    }
    function decorateZone(z) {
        z.classList.add('rl-zone');
        if (z.querySelector(':scope > .rl-add')) return;
        const a = document.createElement('button');
        a.type = 'button';
        a.className = 'rl-add';
        a.dataset.rlUi = '1';
        a.innerHTML = `${I.plus} Προσθήκη ενότητας`;
        z.appendChild(a);
    }
    function decorateTab(b) {
        b.draggable = true;
        if (b.querySelector('[data-rl-tabcfg]')) return;
        const g = document.createElement('span');
        g.className = 'rl-tab-cfg';
        g.dataset.rlUi = '1';
        g.dataset.rlTabcfg = '1';
        g.setAttribute('role', 'button');
        g.title = 'Ρυθμίσεις καρτέλας';
        g.innerHTML = I.gear;
        b.appendChild(g);
        b.classList.toggle('rl-is-default', b.dataset.tab === defaultTab);
    }
    // «+ Νέα καρτέλα» πάντα τελευταίο στη γραμμή καρτελών
    function tabNewBtn() {
        if (!tabsEl || !root.classList.contains('rl-editing')) return;
        let n = tabsEl.querySelector(':scope > .rl-tab-new');
        if (!n) {
            n = document.createElement('button');
            n.type = 'button';
            n.className = 'rl-tab-new';
            n.dataset.rlUi = '1';
            n.title = 'Νέα καρτέλα';
            n.innerHTML = I.plus + '<span>Νέα καρτέλα</span>';
        }
        tabsEl.appendChild(n);
    }
    function decorateKpi(k) {
        k.classList.add('rl-kpi');
        k.draggable = true;
        if (k.querySelector('[data-rl-kpitoggle]')) return;
        const t = document.createElement('span');
        t.className = 'rl-kpi-toggle';
        t.dataset.rlUi = '1';
        t.dataset.rlKpitoggle = '1';
        t.setAttribute('role', 'button');
        t.title = 'Εμφάνιση / απόκρυψη';
        t.innerHTML = k.classList.contains('rl-is-hidden') ? I.eyeOff : I.eye;
        k.appendChild(t);
    }

    // ---- ενέργειες στις ενότητες / καρτέλες / KPI
    root.addEventListener('click', (e) => {
        if (!root.classList.contains('rl-editing')) return;
        if (e.target.closest('.rl-tab-new')) { e.preventDefault(); e.stopPropagation(); tabDialog(null); return; }
        const kt = e.target.closest('[data-rl-kpitoggle]');
        if (kt) {
            e.preventDefault(); e.stopPropagation();
            const k = kt.closest('.rl-kpi');
            k.classList.toggle('rl-is-hidden');
            kt.innerHTML = k.classList.contains('rl-is-hidden') ? I.eyeOff : I.eye;
            touch();
            return;
        }
        if (e.target.closest('.rl-kpi')) { e.preventDefault(); e.stopPropagation(); return; }
        const link = e.target.closest('a[href]');
        if (link && link.closest('[data-rl-key], [data-rl-kpis]') && !link.closest('[data-rl-ui]')) { e.preventDefault(); return; }
        if (e.target.closest('.rl-region-bar, .rl-add-region') && onRegion(e)) { e.stopPropagation(); return; }
        const tc = e.target.closest('[data-rl-tabcfg]');
        if (tc) { e.preventDefault(); e.stopPropagation(); tabDialog(tc.closest('[data-tab]')); return; }
        const add = e.target.closest('.rl-add');
        if (add) { e.preventDefault(); cardDialog(add.parentNode, null); return; }
        const act = e.target.closest('.rl-card-bar [data-act]');
        if (act) {
            e.preventDefault();
            const c = act.closest('[data-rl-key]');
            const a = act.dataset.act;
            const z = c.parentNode;
            const sib = Array.from(z.children).filter((x) => x.dataset.rlKey);
            const i = sib.indexOf(c);
            if (a === 'up' && i > 0) { z.insertBefore(c, sib[i - 1]); touch(); flash(c); }
            if (a === 'down' && i < sib.length - 1) { z.insertBefore(sib[i + 1], c); touch(); flash(c); }
            if (a === 'hide') { c.classList.toggle('rl-is-hidden'); act.classList.toggle('is-on'); act.innerHTML = c.classList.contains('rl-is-hidden') ? I.eyeOff : I.eye; touch(); }
            if (a === 'fold') { setCollapsed(c, !c.classList.contains('rl-collapsed')); act.classList.toggle('is-on', c.classList.contains('rl-collapsed')); touch(); }
            if (a === 'rename') {
                const v = window.prompt('Τίτλος ενότητας (κενό = ο αρχικός):', cardTitle(c));
                if (v === null) return;
                const t = v.trim();
                if (t && t !== c.dataset.rlTitle) { c.dataset.rlTitleSet = t; setCardTitle(c, t); } else { delete c.dataset.rlTitleSet; setCardTitle(c, c.dataset.rlTitle); }
                c.querySelector('.rl-card-name').textContent = cardTitle(c);
                touch();
            }
            if (a === 'config') { if (c.dataset.rlType) cardDialog(z, c); else cardMetaDialog(c); }
            if (a === 'delete') {
                if (c.dataset.rlType) { if (window.confirm(`Διαγραφή της ενότητας «${cardTitle(c)}»; (Ctrl+Z για αναίρεση)`)) { c.remove(); touch(); } }
                else { c.classList.add('rl-removed'); touch(); toast(`Η «${cardTitle(c)}» αφαιρέθηκε. Επαναφορά από τη Βιβλιοθήκη.`, 'info'); }
                const rg = z.closest('.rl-region'); if (rg) refreshRegionBar(rg);
            }
            if (a === 'dup') {
                const nc = makeCard(uid('x'), JSON.parse(JSON.stringify(c._def)));
                setMeta(nc, c._meta || {});
                z.insertBefore(nc, c.nextSibling);
                decorateCard(nc); flash(nc); touch();
            }
            if (a === 'move') moveDialog(c);
        }
    }, true);
    function flash(el) { el.classList.add('rl-flash'); setTimeout(() => el.classList.remove('rl-flash'), 500); el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }

    // ---- σύρσιμο: ενότητες σε ζώνες ή πάνω σε καρτέλα, καρτέλες, KPI
    function bindDnD() {
        if (root.dataset.rlDnd) return;
        root.dataset.rlDnd = '1';
        root.addEventListener('pointerdown', (e) => {
            const h = e.target.closest('.rl-handle');
            if (h) { const c = h.closest('[data-rl-key]'); c.draggable = true; }
        });
        root.addEventListener('dragstart', (e) => {
            if (!root.classList.contains('rl-editing')) return;
            const el = e.target.closest && (e.target.closest('[data-rl-key][draggable="true"]') || e.target.closest('[data-tabs] > [data-tab]') || e.target.closest('.rl-kpi'));
            if (!el) return;
            dragEl = el;
            el.classList.add('rl-dragging');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', 'rl'); } catch (x) { /* */ }
        });
        root.addEventListener('dragover', (e) => {
            if (!dragEl) return;
            if (dragEl.dataset.rlKey) {
                const tab = e.target.closest('[data-tabs] > [data-tab]');
                $$('.rl-drop-tab').forEach((t) => t !== tab && t.classList.remove('rl-drop-tab'));
                if (tab) { e.preventDefault(); tab.classList.add('rl-drop-tab'); return; }
                const z = e.target.closest('[data-rl-zone]');
                if (!z || z.contains(dragEl) && z !== dragEl.parentNode) return;
                e.preventDefault();
                const after = Array.from(z.children).filter((c) => c.dataset.rlKey && c !== dragEl).find((c) => { const r = c.getBoundingClientRect(); return e.clientY < r.top + r.height / 2; });
                const addBtn = z.querySelector(':scope > .rl-add');
                if (after) z.insertBefore(dragEl, after); else z.insertBefore(dragEl, addBtn);
            } else if (dragEl.matches('[data-tab]')) {
                const over = e.target.closest('[data-tabs] > [data-tab]');
                if (!over || over === dragEl) return;
                e.preventDefault();
                const r = over.getBoundingClientRect();
                tabsEl.insertBefore(dragEl, e.clientX < r.left + r.width / 2 ? over : over.nextSibling);
            } else if (dragEl.classList.contains('rl-kpi')) {
                const over = e.target.closest('.rl-kpi');
                if (!over || over === dragEl) return;
                e.preventDefault();
                const r = over.getBoundingClientRect();
                kpiBox.insertBefore(dragEl, e.clientX < r.left + r.width / 2 ? over : over.nextSibling);
            }
        });
        root.addEventListener('drop', (e) => {
            if (!dragEl) return;
            e.preventDefault();
            const tab = e.target.closest('[data-tabs] > [data-tab]');
            if (dragEl.dataset.rlKey && tab) {
                const z = zonesOfTab(tab.dataset.tab)[0];
                if (z) { z.insertBefore(dragEl, z.querySelector(':scope > .rl-add')); toast(`Η ενότητα μεταφέρθηκε στην καρτέλα «${labelText(tab)}».`, 'success'); }
                else toast('Αυτή η καρτέλα δεν δέχεται ενότητες.', 'warning');
            }
        });
        root.addEventListener('dragend', () => {
            if (!dragEl) return;
            dragEl.classList.remove('rl-dragging');
            if (dragEl.dataset.rlKey) dragEl.draggable = false;
            dragEl = null;
            $$('.rl-drop-tab').forEach((t) => t.classList.remove('rl-drop-tab'));
            touch();
        });
    }
    function zonesOfTab(k) {
        const p = panelOf(k);
        if (!p) return [];
        return p.dataset.rlZone ? [p] : Array.from(p.querySelectorAll('[data-rl-zone]'));
    }
    function zoneLabel(z) {
        const rg = z.closest('.rl-region');
        if (rg) {
            const t = zoneTab(z);
            const b = buttons().find((x) => x.dataset.tab === t);
            const all = regions(rg.parentNode);
            const g = gridOf(rg);
            const zs = Array.from(g.querySelectorAll(':scope > [data-rl-zone]'));
            return (b ? labelText(b) : '') + (all.length > 1 || rg.dataset.rlTitle ? ' · ' + (rg.dataset.rlTitle || 'Περιοχή ' + (all.indexOf(rg) + 1)) : '') + (zs.length > 1 ? ' · στήλη ' + (zs.indexOf(z) + 1) : '');
        }
        const t = zoneTab(z);
        const b = t ? tabsEl.querySelector(`:scope > [data-tab="${CSS.escape(t)}"]`) : null;
        const tl = b ? labelText(b) : (z.dataset.rlZoneLabel || 'Επάνω μέρος');
        const all = t ? zonesOfTab(t) : [z];
        if (all.length < 2) return tl;
        const i = all.indexOf(z);
        return tl + ' · ' + (z.dataset.rlZoneLabel || (all.length === 2 ? (i === 0 ? 'κύρια στήλη' : 'πλαϊνή στήλη') : 'στήλη ' + (i + 1)));
    }

    // ---- σειριοποίηση από τη σελίδα
    function serialize() {
        const cfg = { v: 1, tabs: [], zones: {}, cards: {}, density: root.classList.contains('rl-compact') ? 'compact' : 'comfortable' };
        buttons().forEach((b) => {
            const t = { key: b.dataset.tab };
            const lbl = labelText(b);
            if (b.dataset.rlCustom) { const p = panelOf(b.dataset.tab); t.custom = true; t.label = lbl; t.rows = regions(p).map(rowOf); t.columns = t.rows.length ? t.rows[0].columns : 1; if (t.rows.length && t.rows[0].ratio) t.ratio = t.rows[0].ratio; }
            if (b._meta && b._meta.when) t.when = b._meta.when;
            else if (lbl && lbl !== b.dataset.rlLabel) t.label = lbl;
            if (b.dataset.rlIcon) t.icon = b.dataset.rlIcon;
            if (b.classList.contains('rl-is-hidden')) t.hidden = true;
            if (b.classList.contains('rl-removed')) t.removed = true;
            cfg.tabs.push(t);
        });
        if (defaultTab) cfg.default_tab = defaultTab;
        zones().forEach((z) => { cfg.zones[z.dataset.rlZone] = Array.from(z.children).filter((c) => c.dataset.rlKey).map((c) => c.dataset.rlKey); });
        cards().forEach((c) => {
            const m = {};
            if (c.dataset.rlType) Object.assign(m, c._def || {}, { type: c.dataset.rlType });
            if (c.dataset.rlTitleSet) m.title = c.dataset.rlTitleSet;
            if (c.classList.contains('rl-is-hidden')) m.hidden = true;
            if (c.classList.contains('rl-collapsed')) m.collapsed = true;
            if (c.classList.contains('rl-removed')) m.removed = true;
            if (c._meta && c._meta.accent) m.accent = c._meta.accent;
            if (c._meta && c._meta.when) m.when = c._meta.when;
            if (Object.keys(m).length) cfg.cards[c.dataset.rlKey] = m;
        });
        if (kpiBox) cfg.kpis = { order: kpis().map((k) => k.dataset.rlKpi), hidden: kpis().filter((k) => k.classList.contains('rl-is-hidden')).map((k) => k.dataset.rlKpi) };
        return cfg;
    }
    async function save() {
        const btn = bar.querySelector('[data-save]');
        btn.disabled = true;
        try {
            await api(`${B.base}/${B.active.id}`, { method: 'POST', json: { config: serialize() } });
            dirty = false;
            toast('Η διάταξη αποθηκεύτηκε.', 'success');
            setTimeout(reload, 300);
        } catch (err) { btn.disabled = false; toast(err.message || 'Η διάταξη δεν αποθηκεύτηκε.', 'error'); }
    }

    // ================================================================== διάλογοι
    function modal(html, onReady) {
        const m = document.createElement('div');
        m.className = 'modal rl-modal';
        m.dataset.rlUi = '1';
        m.innerHTML = `<form class="modal-box modal-form" novalidate>${html}</form>`;
        document.body.appendChild(m);
        const close = () => { m.remove(); document.removeEventListener('keydown', onKey); };
        const onKey = (e) => { const all = document.querySelectorAll('.rl-modal'); if (e.key === 'Escape' && all[all.length - 1] === m) close(); };
        document.addEventListener('keydown', onKey);
        m.addEventListener('click', (e) => { if (e.target === m || (e.target.closest('[data-close]') && e.target.closest('.rl-modal') === m)) close(); });
        const f = m.querySelector('form');
        onReady(f, close);
        setTimeout(() => { const i = f.querySelector('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, select'); if (i) i.focus(); }, 0);
        return m;
    }
    const iconPicker = (name, cur) => `<div class="rl-icons">${B.icons.map((k) => `<label class="rl-icon-opt" title="${esc(k)}"><input type="radio" name="${name}" value="${esc(k)}"${cur === k ? ' checked' : ''}><span>${icon(k)}</span></label>`).join('')}</div>`;
    const err = (f, msg) => { const e = f.querySelector('[data-err]'); e.textContent = msg; e.hidden = !msg; };

    // ---- καρτέλα (νέα ή ρυθμίσεις): όνομα, εικονίδιο, στήλες και αναλογία, πρώτη, κρυφή, συνθήκη
    function tabDialog(btn, done) {
        const isNew = !btn;
        const custom = isNew || !!btn.dataset.rlCustom;
        const key = btn ? btn.dataset.tab : uid('t');
        const p = btn ? panelOf(key) : null;
        const cols = 2;
        const ratio = '2-1';
        const w = btn && btn._meta ? btn._meta.when : null;
        modal(`
<h3>${isNew ? 'Νέα καρτέλα' : 'Ρυθμίσεις καρτέλας'}</h3>
<div class="field"><label>Όνομα</label><input class="input" name="label" maxlength="60" value="${esc(btn ? labelText(btn) : '')}" placeholder="${esc(btn ? btn.dataset.rlLabel : 'π.χ. Τεχνικά στοιχεία')}"></div>
<div class="field"><span class="label">Εικονίδιο</span>${iconPicker('icon', btn ? btn.dataset.rlIcon || '' : 'layers')}</div>
${!isNew && custom ? `<p class="help">${I.layout} Τις στήλες τις ρυθμίζετε σε κάθε <strong>περιοχή</strong> της καρτέλας (μπάρα πάνω από την περιοχή) και προσθέτετε νέες με «Νέα περιοχή».</p>` : ''}${isNew ? `<div class="rl-row"><div class="field"><span class="label">Στήλες πρώτης περιοχής</span><div class="rl-seg rl-seg-lg">${[1, 2, 3, 4].map((n) => `<label><input type="radio" name="columns" value="${n}"${cols === n ? ' checked' : ''}><span>${n}</span></label>`).join('')}</div></div>
<div class="field" data-ratio-box><span class="label">Πλάτος στηλών</span><div class="rl-ratios" data-ratios></div></div></div>` : ''}
<div class="rl-checks">
  <label class="check"><input type="checkbox" name="is_default"${defaultTab === key ? ' checked' : ''}> <span><strong>Ανοίγει πρώτη</strong> όταν μπαίνετε στη σελίδα</span></label>
  ${isNew ? '' : `<label class="check"><input type="checkbox" name="is_hidden"${btn.classList.contains('rl-is-hidden') ? ' checked' : ''}> <span><strong>Κρυφή</strong> καρτέλα</span></label>`}
</div>
${B.fields.length ? `<details class="rl-rules"${w ? ' open' : ''}><summary><strong>${I.zap} Εμφάνιση υπό συνθήκη</strong> <small class="muted">η καρτέλα φαίνεται μόνο σε εγγραφές που ταιριάζουν</small></summary>
<div class="rl-rules-head">Φαίνεται όταν ισχύει <select class="input input-sm" name="wmatch"><option value="all"${!w || w.match === 'all' ? ' selected' : ''}>όλες</option><option value="any"${w && w.match === 'any' ? ' selected' : ''}>οποιαδήποτε</option></select> από τις συνθήκες:</div>
<div data-wrules>${((w && w.conditions) || []).map(condRow).join('')}</div>
<button type="button" class="btn btn-ghost btn-sm" data-wadd>${I.plus} Συνθήκη</button></details>` : ''}
<p class="sv-error" data-err hidden></p>
<div class="modal-actions">${!isNew ? `<button type="button" class="btn btn-ghost rl-danger" data-del>${I.trash} ${custom ? 'Διαγραφή' : 'Αφαίρεση'}</button>` : ''}${!isNew && !custom ? '<button type="button" class="btn btn-ghost" data-restore>Αρχικό όνομα</button>' : ''}${!isNew ? '<span class="rl-spacer"></span>' : ''}<button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">${isNew ? 'Προσθήκη' : 'Εφαρμογή'}</button></div>`, (f, close) => {
            bindCommon(f);
            const box = f.querySelector('[data-ratios]');
            const curCols = () => Number((f.querySelector('input[name=columns]:checked') || {}).value || 1);
            const drawRatios = (keep) => {
                if (!box) return;
                const n = curCols();
                const list = (B.ratios || {})[n] || [];
                f.querySelector('[data-ratio-box]').hidden = !list.length;
                box.innerHTML = ratioOpts(n, list.includes(keep) ? keep : list[0]);
            };
            drawRatios(ratio);
            f.addEventListener('change', (e) => { if (e.target.name === 'columns') drawRatios(null); });
            const del = f.querySelector('[data-del]');
            if (del) del.addEventListener('click', () => {
                if (custom && !window.confirm(tabDeleteText(btn))) return;
                if (!removeTab(btn)) return;
                touch(); close(); if (done) done();
            });
            const rs = f.querySelector('[data-restore]');
            if (rs) rs.addEventListener('click', () => { f.elements.namedItem('label').value = btn.dataset.rlLabel; });
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                const label = f.elements.namedItem('label').value.trim();
                const ic = (f.querySelector('input[name=icon]:checked') || {}).value;
                if (isNew && !label) { err(f, 'Δώστε όνομα στην καρτέλα.'); return; }
                const rt = (f.querySelector('input[name=ratio]:checked') || {}).value || '';
                let b = btn;
                if (isNew) {
                    b = makeTab({ key, label, icon: ic || 'layers', rows: [{ id: '', columns: curCols(), ratio: rt }] });
                    decorateTab(b);
                    decorateRegions(panelOf(key));
                    zonesOfTab(key).forEach(decorateZone);
                    activate(key, true);
                } else {
                    setLabel(b, label || b.dataset.rlLabel);
                    if (ic) setTabIcon(b, ic);
                    b.classList.toggle('rl-is-hidden', f.elements.namedItem('is_hidden').checked);
                }
                setTabMeta(b, { when: readCommon(f).when });
                if (f.elements.namedItem('is_default').checked) defaultTab = key; else if (defaultTab === key) defaultTab = null;
                buttons().forEach((x) => x.classList.toggle('rl-is-default', x.dataset.tab === defaultTab));
                touch(); close(); if (done) done();
            });
        });
    }
    function tabDeleteText(btn) {
        const cs = Array.from((panelOf(btn.dataset.tab) || document.createElement('i')).querySelectorAll('[data-rl-key]'));
        const own = cs.filter((c) => c.dataset.rlType).length;
        const page = cs.length - own;
        return `Διαγραφή της καρτέλας «${labelText(btn)}»;${own ? ` Διαγράφονται και ${own === 1 ? 'η δική σας ενότητα' : `οι ${own} δικές σας ενότητες`} της.` : ''}${page ? ` ${page === 1 ? 'Η ενότητα της σελίδας μεταφέρεται' : `Οι ${page} ενότητες της σελίδας μεταφέρονται`} σε άλλη καρτέλα.` : ''} (Ctrl+Z για αναίρεση)`;
    }
    function deleteTab(btn) {
        const key = btn.dataset.tab;
        const p = panelOf(key);
        const other = buttons().find((b) => b !== btn && !b.dataset.rlCustom) || buttons().find((b) => b !== btn);
        const first = other ? zonesOfTab(other.dataset.tab)[0] : zones()[0];
        if (p) Array.from(p.querySelectorAll('[data-rl-key]')).forEach((c) => { if (c.dataset.rlType) c.remove(); else if (first) first.insertBefore(c, first.querySelector(':scope > .rl-add')); });
        if (p) p.remove();
        btn.remove();
        if (defaultTab === key) defaultTab = null;
        if (current === key) activate(buttons()[0].dataset.tab, true);
    }
    // αντίγραφο δικής μας καρτέλας: ίδιες ρυθμίσεις και αντίγραφα των δικών μας ενοτήτων της
    function duplicateTab(btn) {
        const p = panelOf(btn.dataset.tab);
        const key = uid('t');
        const nb = makeTab({ key, label: labelText(btn) + ' (αντίγραφο)', icon: btn.dataset.rlIcon || 'layers', rows: regions(p).map(rowOf) });
        tabsEl.insertBefore(nb, btn.nextSibling);
        setTabMeta(nb, btn._meta || null);
        decorateTab(nb);
        decorateRegions(panelOf(key));
        let skipped = 0;
        zonesOfTab(btn.dataset.tab).forEach((z, i) => {
            const nz = zonesOfTab(key)[i];
            decorateZone(nz);
            Array.from(z.children).filter((c) => c.dataset.rlKey).forEach((c) => {
                if (!c.dataset.rlType) { skipped++; return; }
                const nc = makeCard(uid('x'), JSON.parse(JSON.stringify(c._def)));
                setMeta(nc, c._meta || {});
                if (c.classList.contains('rl-is-hidden')) nc.classList.add('rl-is-hidden');
                setCollapsed(nc, c.classList.contains('rl-collapsed'));
                nz.insertBefore(nc, nz.querySelector(':scope > .rl-add'));
                decorateCard(nc);
            });
        });
        regions(panelOf(key)).forEach(refreshRegionBar);
        touch();
        toast(skipped ? `Δημιουργήθηκε αντίγραφο. ${skipped} ενότητες της σελίδας δεν αντιγράφονται (υπάρχουν μία φορά)· μεταφέρετέ τις αν θέλετε.` : 'Δημιουργήθηκε αντίγραφο της καρτέλας.', 'success');
        return nb;
    }
    // ---- «Βιβλιοθήκη»: νέες ενότητες, ενότητες και καρτέλες της σελίδας που αφαιρέσατε (επαναφορά σε όποια στήλη θέλετε)
    const isGone = (c) => c.classList.contains('rl-removed') || c.classList.contains('rl-is-hidden') || !!(c.closest('[data-panel]') && (buttons().find((b) => b.dataset.tab === c.closest('[data-panel]').dataset.panel) || { classList: { contains: () => false } }).classList.contains('rl-removed'));
    const liveZones = () => zones().filter((z) => { const t = zoneTab(z); if (!t) return true; const b = buttons().find((x) => x.dataset.tab === t); return !b || !b.classList.contains('rl-removed'); });
    function libraryDialog(targetZone) {
        const zs = liveZones();
        const def = targetZone || zonesOfTab(current).find((z) => zs.includes(z)) || zs[0];
        const types = [...(B.fields.length ? [['fields', 'list', 'Πεδία', 'επιλεγμένα πεδία της εγγραφής']] : []), ...((B.rels || []).length ? [['related', 'layers', 'Σχετικές εγγραφές', 'επαφές, ευκαιρίες, τιμολόγια…']] : []), ['text', 'file', 'Κείμενο', 'σημείωση ή οδηγίες'], ['links', 'paperclip', 'Σύνδεσμοι', 'χρήσιμοι σύνδεσμοι'], ['html', 'code', 'HTML', 'δικό σας σχέδιο'], ['actions', 'zap', 'Κουμπιά', 'κουμπιά ενεργειών']];
        modal(`<h3>${I.layers || I.layout} Βιβλιοθήκη</h3>
<div class="field"><label>Προσθήκη σε</label><select class="input" name="target">${zs.map((z, i) => `<option value="${i}"${z === def ? ' selected' : ''}>${esc(zoneLabel(z))}</option>`).join('')}</select></div>
<div class="rl-lib-sec"><span class="label">Νέα ενότητα</span><div class="rl-lib-types">${types.map(([k, ic, l, d]) => `<button type="button" data-lnew="${k}">${icon(ic)}<strong>${l}</strong><small>${d}</small></button>`).join('')}</div></div>
<div data-lib-list></div>
<div class="modal-actions"><button type="button" class="btn btn-primary" data-close>Τέλος</button></div>`, (f, close) => {
            const target = () => zs[Number(f.elements.namedItem('target').value)] || zs[0];
            const draw = () => {
                const gone = cards().filter((c) => !c.dataset.rlType && isGone(c));
                const tabsGone = buttons().filter((b) => b.classList.contains('rl-removed'));
                const where = (c) => (c.classList.contains('rl-removed') ? 'αφαιρέθηκε' : c.classList.contains('rl-is-hidden') ? 'κρυφή · ' + zoneLabel(c.parentNode) : 'σε καρτέλα που αφαιρέθηκε');
                f.querySelector('[data-lib-list]').innerHTML = (gone.length ? `<div class="rl-lib-sec"><span class="label">Ενότητες της σελίδας <small class="muted">(${gone.length})</small></span><div class="rl-lib-list">${gone.map((c) => `<div class="rl-lib-row"><span><strong>${esc(cardTitle(c))}</strong><small>${esc(where(c))}</small></span><button type="button" class="btn btn-ghost btn-sm" data-lcard="${esc(c.dataset.rlKey)}">${I.plus} Προσθήκη</button></div>`).join('')}</div></div>` : '')
                    + (tabsGone.length ? `<div class="rl-lib-sec"><span class="label">Καρτέλες που αφαιρέσατε</span><div class="rl-lib-list">${tabsGone.map((b) => `<div class="rl-lib-row"><span><strong>${esc(labelText(b))}</strong><small>${zonesOfTab(b.dataset.tab).reduce((n, z) => n + z.querySelectorAll('[data-rl-key]').length, 0)} ενότητες</small></span><button type="button" class="btn btn-ghost btn-sm" data-ltab="${esc(b.dataset.tab)}">${I.undo} Επαναφορά</button></div>`).join('')}</div></div>` : '')
                    + (!gone.length && !tabsGone.length ? '<p class="muted small">Όλες οι ενότητες και οι καρτέλες της σελίδας είναι στη διάταξη. Ό,τι αφαιρείτε (κάδος) εμφανίζεται εδώ για επαναφορά.</p>' : '');
            };
            draw();
            f.addEventListener('click', (e) => {
                const b = e.target.closest('button');
                if (!b) return;
                if (b.dataset.lnew) { const z = target(); close(); const t = zoneTab(z); if (t && t !== current) activate(t, true); cardDialog(z, null, b.dataset.lnew); return; }
                if (b.dataset.lcard) {
                    const c = cardByKey(b.dataset.lcard);
                    const z = target();
                    c.classList.remove('rl-removed', 'rl-is-hidden');
                    z.insertBefore(c, z.querySelector(':scope > .rl-add'));
                    redecorate(c);
                    const t = zoneTab(z); if (t && t !== current) activate(t, true);
                    touch(); draw(); flash(c);
                    toast(`Η «${cardTitle(c)}» μπήκε στο «${zoneLabel(z)}».`, 'success');
                }
                if (b.dataset.ltab) {
                    const t = buttons().find((x) => x.dataset.tab === b.dataset.ltab);
                    t.classList.remove('rl-removed');
                    touch(); draw(); activate(t.dataset.tab, true);
                    // ανανέωση λίστας στόχων
                    close(); libraryDialog();
                }
            });
        });
    }
    function removeTab(b) {
        const left = buttons().filter((x) => x !== b && !x.classList.contains('rl-removed'));
        if (!left.length) { toast('Πρέπει να μείνει τουλάχιστον μία καρτέλα. Φτιάξτε πρώτα μια νέα.', 'warning'); return false; }
        if (b.dataset.rlCustom) { deleteTab(b); return true; }
        b.classList.add('rl-removed');
        if (defaultTab === b.dataset.tab) defaultTab = null;
        if (current === b.dataset.tab) activate(left[0].dataset.tab, true);
        toast(`Η καρτέλα «${labelText(b)}» αφαιρέθηκε. Επαναφορά από τη Βιβλιοθήκη.`, 'info');
        return true;
    }
    // ---- από το μηδέν: όλα τα στοιχεία της σελίδας φεύγουν (μένουν στη Βιβλιοθήκη) και ξεκινάτε με μία κενή καρτέλα
    function fromScratch() {
        if (!window.confirm('Ξεκίνημα από το μηδέν; Όλες οι καρτέλες και ενότητες της σελίδας αφαιρούνται (μένουν στη Βιβλιοθήκη για επαναφορά) και ξεκινάτε με μία κενή καρτέλα. Ctrl+Z για αναίρεση.')) return;
        restore({});
        cards().forEach((c) => { if (!c.dataset.rlType) c.classList.add('rl-removed'); });
        kpis().forEach((k) => { k.classList.add('rl-is-hidden'); const t = k.querySelector('[data-rl-kpitoggle]'); if (t) t.innerHTML = I.eyeOff; });
        if (tabsEl) {
            buttons().forEach((b) => b.classList.add('rl-removed'));
            const key = uid('t');
            const b = makeTab({ key, label: 'Κύρια', icon: 'star', rows: [{ id: '', columns: 2, ratio: '2-1' }] });
            decorateTab(b);
            decorateRegions(panelOf(key));
            zonesOfTab(key).forEach(decorateZone);
            defaultTab = key;
            buttons().forEach((x) => x.classList.toggle('rl-is-default', x.dataset.tab === defaultTab));
            activate(key, true);
        }
        touch();
        toast('Κενή σελίδα. Προσθέστε περιοχές και ενότητες· τα στοιχεία της σελίδας είναι στη Βιβλιοθήκη.', 'success');
    }
    // ---- διαχείριση καρτελών: όλες μαζί, σειρά, απόκρυψη, πρώτη, ρυθμίσεις, αντιγραφή, διαγραφή, νέα
    function tabManager() {
        modal(`<h3>Καρτέλες σελίδας</h3><p class="muted small">Σειρά με τα βελάκια ή σύροντας τις καρτέλες στη σελίδα. Ο κάδος αφαιρεί τις καρτέλες της σελίδας (επαναφορά από τη Βιβλιοθήκη) και διαγράφει τις δικές σας.</p>
<div class="rl-tm" data-tm></div>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-tm-new>${I.plus} Νέα καρτέλα</button><span class="rl-spacer"></span><button type="button" class="btn btn-primary" data-close>Τέλος</button></div>`, (f) => {
            const list = f.querySelector('[data-tm]');
            const draw = () => {
                const bs = buttons().filter((b) => !b.classList.contains('rl-removed'));
                const gone = buttons().length - bs.length;
                list.innerHTML = bs.map((b, i) => {
                    const p = panelOf(b.dataset.tab);
                    const n = p ? p.querySelectorAll('[data-rl-key]').length : 0;
                    const off = b.classList.contains('rl-is-hidden');
                    const sv = b.querySelector(':scope > svg');
                    const tags = [b.dataset.tab === defaultTab ? '<i class="is-first">πρώτη</i>' : '', b._meta && b._meta.when ? `<i class="is-cond">${I.zap} συνθήκη</i>` : '', b.dataset.rlCustom ? `<i>δική σας · ${regions(p).length === 1 ? '1 περιοχή' : regions(p).length + ' περιοχές'}</i>` : '', off ? '<i>κρυφή</i>' : ''].join('');
                    return `<div class="rl-tm-row${off ? ' is-off' : ''}" data-k="${esc(b.dataset.tab)}">
<span class="rl-tm-move"><button type="button" data-tm-up title="Πάνω"${i === 0 ? ' disabled' : ''}>${I.up}</button><button type="button" data-tm-down title="Κάτω"${i === bs.length - 1 ? ' disabled' : ''}>${I.down}</button></span>
<span class="rl-tm-ic">${sv ? sv.outerHTML : ''}</span>
<span class="rl-tm-main"><strong>${esc(labelText(b))}</strong><small>${n === 1 ? '1 ενότητα' : `${n} ενότητες`} ${tags}</small></span>
<span class="rl-tm-acts"><button type="button" data-tm-first title="${b.dataset.tab === defaultTab ? 'Ανοίγει πρώτη' : 'Να ανοίγει πρώτη'}" class="${b.dataset.tab === defaultTab ? 'is-on' : ''}">${I.star}</button><button type="button" data-tm-eye title="${off ? 'Εμφάνιση' : 'Απόκρυψη'}">${off ? I.eyeOff : I.eye}</button><button type="button" data-tm-cfg title="Ρυθμίσεις">${I.gear}</button>${b.dataset.rlCustom ? `<button type="button" data-tm-dup title="Αντίγραφο">${I.copy}</button>` : ''}<button type="button" data-tm-del title="${b.dataset.rlCustom ? 'Διαγραφή' : 'Αφαίρεση (επαναφορά από τη Βιβλιοθήκη)'}" class="rl-danger">${I.trash}</button></span></div>`;
                }).join('') + (gone ? `<button type="button" class="rl-tm-gone" data-tm-lib>${I.layers} ${gone === 1 ? '1 καρτέλα αφαιρέθηκε' : gone + ' καρτέλες αφαιρέθηκαν'} · επαναφορά από τη Βιβλιοθήκη</button>` : '');
            };
            draw();
            f.addEventListener('click', (e) => {
                const b = e.target.closest('button');
                if (!b) return;
                if (b.matches('[data-tm-new]')) { tabDialog(null, draw); return; }
                if (b.matches('[data-tm-lib]')) { f.querySelector('[data-close]').click(); libraryDialog(); return; }
                const row = b.closest('[data-k]');
                if (!row) return;
                const t = buttons().find((x) => x.dataset.tab === row.dataset.k);
                if (!t) return;
                if (b.matches('[data-tm-up]') && t.previousElementSibling) { tabsEl.insertBefore(t, t.previousElementSibling); touch(); }
                else if (b.matches('[data-tm-down]') && t.nextElementSibling) { tabsEl.insertBefore(t.nextElementSibling, t); touch(); }
                else if (b.matches('[data-tm-eye]')) { t.classList.toggle('rl-is-hidden'); touch(); }
                else if (b.matches('[data-tm-first]')) { defaultTab = defaultTab === t.dataset.tab ? null : t.dataset.tab; buttons().forEach((x) => x.classList.toggle('rl-is-default', x.dataset.tab === defaultTab)); touch(); }
                else if (b.matches('[data-tm-cfg]')) { tabDialog(t, draw); return; }
                else if (b.matches('[data-tm-dup]')) duplicateTab(t);
                else if (b.matches('[data-tm-del]')) {
                    if (t.dataset.rlCustom && !window.confirm(tabDeleteText(t))) return;
                    if (removeTab(t)) touch();
                }
                draw();
            });
        });
    }

    // ---- μετακίνηση ενότητας σε άλλη ζώνη (χωρίς σύρσιμο — κινητό / πληκτρολόγιο)
    function moveDialog(c) {
        const zs = zones();
        modal(`
<h3>Μετακίνηση ενότητας</h3><p class="muted small">«${esc(cardTitle(c))}»</p>
<div class="field"><label>Πού</label><select class="input" name="zone">${zs.map((z, i) => `<option value="${i}"${z === c.parentNode ? ' selected' : ''}>${esc(zoneLabel(z))}</option>`).join('')}</select></div>
<div class="field"><label>Θέση</label><select class="input" name="pos"><option value="end">Στο τέλος</option><option value="start">Στην αρχή</option></select></div>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Μετακίνηση</button></div>`, (f, close) => {
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                const z = zs[Number(f.zone.value)];
                if (f.pos.value === 'start') z.insertBefore(c, Array.from(z.children).find((x) => x.dataset.rlKey) || z.querySelector(':scope > .rl-add'));
                else z.insertBefore(c, z.querySelector(':scope > .rl-add'));
                const t = zoneTab(z);
                if (t) activate(t, true);
                flash(c); touch(); close();
            });
        });
    }

    // ---- κοινά: χρώμα και εμφάνιση υπό συνθήκη
    const condRow = (r = {}) => `<div class="rl-rule"><select class="input input-sm" name="rf">${B.fields.map((x) => `<option value="${esc(x.key)}"${r.field === x.key ? ' selected' : ''}>${esc(x.label)}</option>`).join('')}</select>`
        + `<select class="input input-sm" name="ro">${Object.entries(B.ops).map(([k, v]) => `<option value="${k}"${(r.op || 'eq') === k ? ' selected' : ''}>${esc(v)}</option>`).join('')}</select>`
        + `<input class="input input-sm" name="rv" value="${esc(r.value || '')}" placeholder="τιμή"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-rdel title="Αφαίρεση">${I.x}</button></div>`;
    function commonHtml(m) {
        const w = m.when || null;
        return `<div class="rl-common"><div class="field"><span class="label">Χρώμα ενότητας</span><div class="rl-accents"><label class="rl-acc-opt" title="Χωρίς"><input type="radio" name="accent" value=""${!m.accent ? ' checked' : ''}><span class="rl-acc-none"></span></label>${(B.accents || []).map((c) => `<label class="rl-acc-opt"><input type="radio" name="accent" value="${c}"${m.accent === c ? ' checked' : ''}><span style="--c:${c}"></span></label>`).join('')}</div></div>
${B.fields.length ? `<details class="rl-rules"${w ? ' open' : ''}><summary><strong>${I.zap} Εμφάνιση υπό συνθήκη</strong> <small class="muted">η ενότητα φαίνεται μόνο σε εγγραφές που ταιριάζουν</small></summary>
<div class="rl-rules-head">Φαίνεται όταν ισχύει <select class="input input-sm" name="wmatch"><option value="all"${!w || w.match === 'all' ? ' selected' : ''}>όλες</option><option value="any"${w && w.match === 'any' ? ' selected' : ''}>οποιαδήποτε</option></select> από τις συνθήκες:</div>
<div data-wrules>${((w && w.conditions) || []).map(condRow).join('')}</div>
<button type="button" class="btn btn-ghost btn-sm" data-wadd>${I.plus} Συνθήκη</button>
<p class="help">Για λίστες τιμών (κλάδος, πηγή…) η τιμή είναι ο αριθμός της επιλογής· για υπεύθυνο, ο αριθμός χρήστη. Στον επεξεργαστή φαίνονται όλες οι ενότητες.</p></details>` : ''}</div>`;
    }
    function bindCommon(f) {
        f.addEventListener('click', (e) => {
            if (e.target.closest('[data-wadd]')) f.querySelector('[data-wrules]').insertAdjacentHTML('beforeend', condRow());
            const d = e.target.closest('[data-rdel]');
            if (d) d.closest('.rl-rule').remove();
        });
    }
    function readCommon(f) {
        const accent = (f.querySelector('input[name=accent]:checked') || {}).value || '';
        const box = f.querySelector('[data-wrules]');
        const conditions = box ? Array.from(box.querySelectorAll('.rl-rule')).map((r) => ({ field: r.querySelector('[name=rf]').value, op: r.querySelector('[name=ro]').value, value: r.querySelector('[name=rv]').value.trim() })) : [];
        return { accent, when: conditions.length ? { match: f.elements.namedItem('wmatch').value, conditions } : null };
    }

    // ---- ρυθμίσεις ενότητας της σελίδας (τίτλος, χρώμα, συνθήκη)
    function cardMetaDialog(c) {
        modal(`<h3>Ρυθμίσεις ενότητας</h3>
<div class="field"><label>Τίτλος</label><input class="input" name="ctitle" maxlength="80" value="${esc(cardTitle(c))}" placeholder="${esc(c.dataset.rlTitle || '')}"><p class="help">Κενό = ο αρχικός τίτλος «${esc(c.dataset.rlTitle || '')}»</p></div>
${commonHtml(c._meta || {})}
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">Εφαρμογή</button></div>`, (f, close) => {
            bindCommon(f);
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                const t = f.elements.namedItem('ctitle').value.trim();
                if (t && t !== c.dataset.rlTitle) { c.dataset.rlTitleSet = t; setCardTitle(c, t); } else if (c.dataset.rlTitleSet) { delete c.dataset.rlTitleSet; setCardTitle(c, c.dataset.rlTitle); }
                setMeta(c, readCommon(f));
                redecorate(c); flash(c); touch(); close();
            });
        });
    }

    // ---- νέα / ρυθμίσεις δικής μας ενότητας (πεδία, κείμενο, σύνδεσμοι), και επαναφορά κρυφών
    function cardDialog(zone, card, preType) {
        const def = card ? (card._def || {}) : {};
        const hasFields = B.fields.length > 0;
        const type = card ? card.dataset.rlType : (preType || (hasFields ? 'fields' : 'text'));
        const hidden = cards().filter((c) => c.classList.contains('rl-is-hidden'));
        const rels = B.rels || [];
        const types = [...(hasFields ? [['fields', 'list', 'Πεδία']] : []), ...(rels.length ? [['related', 'layers', 'Σχετικές']] : []), ['text', 'file', 'Κείμενο'], ['links', 'paperclip', 'Σύνδεσμοι'], ['html', 'code', 'HTML'], ['actions', 'zap', 'Κουμπιά']];
        const sel = (def.fields || []).filter((k) => B.fields.some((x) => x.key === k));
        const lab = (k) => (B.fields.find((x) => x.key === k) || {}).label || k;
        const seg = (name, opts, cur) => `<div class="rl-seg">${opts.map(([v, l]) => `<label><input type="radio" name="${name}" value="${v}"${String(cur) === String(v) ? ' checked' : ''}><span>${l}</span></label>`).join('')}</div>`;
        const linkRow = (l = {}) => `<div class="rl-link-row"><input class="input input-sm" name="ll" maxlength="80" placeholder="Κείμενο" value="${esc(l.label || '')}"><input class="input input-sm" name="lu" maxlength="500" placeholder="https://… ή /crm/…" value="${esc(l.url || '')}"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-ldel title="Αφαίρεση">${I.x}</button></div>`;
        modal(`
<h3>${card ? 'Ρυθμίσεις ενότητας' : 'Προσθήκη ενότητας'}</h3>
${card ? '' : `<div class="rl-seg rl-seg-lg rl-types">${types.map(([k, ic, l]) => `<label><input type="radio" name="type" value="${k}"${type === k ? ' checked' : ''}><span>${icon(ic)} ${l}</span></label>`).join('')}${hidden.length ? `<label><input type="radio" name="type" value="restore"><span>${I.eye} Κρυφές (${hidden.length})</span></label>` : ''}</div>`}
<div class="field" data-not-restore><label>Τίτλος</label><input class="input" name="ctitle" maxlength="80" value="${esc(def.title || '')}" placeholder="π.χ. Οικονομικά στοιχεία"></div>
<div data-pane="fields" hidden>
  <div class="rl-fpick">
    <div><span class="label">Επιλεγμένα <small class="muted" data-count></small></span><ol class="rl-picked" data-picked></ol></div>
    <div><span class="label">Διαθέσιμα</span><input class="input input-sm" type="search" placeholder="Αναζήτηση πεδίου…" data-fq><div class="rl-avail" data-avail></div></div>
  </div>
  <div class="rl-row">
    <div class="field"><span class="label">Εμφάνιση</span>${seg('style', [['grid', 'Πλέγμα'], ['list', 'Γραμμές'], ['highlight', 'Έμφαση']], def.style || 'grid')}</div>
    <div class="field"><span class="label">Στήλες</span>${seg('columns', [[1, '1'], [2, '2'], [3, '3'], [4, '4']], def.columns || 2)}</div>
  </div>
  <label class="check"><input type="checkbox" name="hide_empty"${def.hide_empty ? ' checked' : ''}> <span>Να μη φαίνονται τα κενά πεδία</span></label>
</div>
<div data-pane="text" hidden>
  <div class="field"><label>Κείμενο</label><textarea class="input" name="text" rows="6" maxlength="4000" placeholder="Σημειώσεις, οδηγίες, διαδικασίες για όσους βλέπουν τη διάταξη">${esc(def.text || '')}</textarea><p class="help">**έντονα** · [σύνδεσμος](https://…) · γραμμές που αρχίζουν με «- » γίνονται λίστα</p></div>
  <div class="field"><span class="label">Τόνος</span>${seg('tone', [['plain', 'Απλό'], ['info', 'Πληροφορία'], ['success', 'Θετικό'], ['warning', 'Προσοχή'], ['danger', 'Κρίσιμο']], def.tone || 'plain')}</div>
</div>
<div data-pane="related" hidden>
  <div class="rl-row">
    <div class="field"><label>Τι να δείχνει</label><select class="input" name="rel">${rels.map((r) => `<option value="${r.key}"${def.rel === r.key ? ' selected' : ''}>${esc(r.label)}</option>`).join('')}</select></div>
    <div class="field"><label>Φίλτρο</label><select class="input" name="rfilter"></select></div>
  </div>
  <div class="field"><span class="label">Πόσες γραμμές</span>${seg('limit', [[5, '5'], [10, '10'], [20, '20'], [50, '50']], def.limit || 10)}</div>
  <p class="help">Η λίστα ακολουθεί τα δικαιώματα του κάθε χρήστη: βλέπει μόνο ό,τι θα έβλεπε και στις λίστες.</p>
</div>
<div data-pane="html" hidden>
  <div class="rl-html-ed">
    <div class="rl-html-src">
      <div class="rl-html-tools">
        <select class="input input-sm" data-tpl><option value="">Πρότυπα…</option>${htmlTemplates().map(([l], i) => `<option value="${i}">${esc(l)}</option>`).join('')}</select>
        <select class="input input-sm" data-var><option value="">+ Μεταβλητή…</option>${B.fields.length ? `<optgroup label="Πεδία εγγραφής">${B.fields.map((x) => `<option value="${esc(x.key)}">${esc(x.label)}</option>`).join('')}</optgroup>` : ''}<optgroup label="Γενικά"><option value="user.name">Όνομα χρήστη</option><option value="today">Σημερινή ημερομηνία</option><option value="record.url">Διεύθυνση εγγραφής</option></optgroup></select>
        <label class="check rl-html-fmt" title="Με μορφοποίηση: π.χ. χρωματιστές ετικέτες, συνδέσμους email/τηλεφώνου"><input type="checkbox" data-fmt> <span>μορφοποιημένη</span></label>
      </div>
      <textarea class="input rl-code" name="html" rows="16" maxlength="20000" spellcheck="false" placeholder="<h3>{{…}}</h3>">${esc(def.html || '')}</textarea>
      <p class="help"><code>{{πεδίο}}</code> = η τιμή ως κείμενο · <code>{{{πεδίο}}}</code> = με μορφοποίηση. Scripts, iframes, φόρμες και <code>on…=</code> αφαιρούνται αυτόματα.</p>
    </div>
    <div class="rl-html-prev"><span class="label">Προεπισκόπηση <small class="muted">με τα στοιχεία αυτής της εγγραφής</small></span><div class="rl-html-prev-box"><div class="rl-html" data-prev></div></div><p class="help" data-stripped hidden></p></div>
  </div>
  <label class="check"><input type="checkbox" name="bare"${def.bare ? ' checked' : ''}> <span><strong>Χωρίς πλαίσιο και τίτλο</strong>, π.χ. για banner</span></label>
</div>
<div data-pane="actions" hidden>
  ${(B.actions || []).length ? `<span class="label">Ποια κουμπιά <small class="muted">(κανένα επιλεγμένο = όλα)</small></span><div class="rl-field-list">${B.actions.map((a) => `<label class="check"><input type="checkbox" name="ab" value="${a.id}"${(def.buttons || []).includes(a.id) ? ' checked' : ''}> <span>${esc(a.name)}</span></label>`).join('')}</div>` : '<p class="muted small">Δεν υπάρχουν ακόμη κουμπιά για αυτόν τον τύπο εγγραφής.</p>'}
  <div class="field"><span class="label">Διάταξη</span>${seg('ablayout', [['row', 'Σε σειρά'], ['stack', 'Το ένα κάτω από το άλλο']], def.layout || 'row')}</div>
  <p class="help">Τα κουμπιά φτιάχνονται στις <a href="${esc((window.APP && APP.base) || '')}/crm/action-buttons?entity=${esc(B.entity)}" target="_blank" rel="noopener">Ρυθμίσεις → Κουμπιά ενεργειών</a>. Κάθε χρήστης βλέπει μόνο όσα του επιτρέπονται.</p>
</div>
<div data-pane="links" hidden>
  <div data-links>${(def.links && def.links.length ? def.links : [{}]).map(linkRow).join('')}</div>
  <button type="button" class="btn btn-ghost btn-sm" data-ladd>${I.plus} Σύνδεσμος</button>
  <p class="help">Εξωτερικοί (https://…) ανοίγουν σε νέα καρτέλα· εσωτερικοί όπως /crm/deals στην ίδια.</p>
</div>
<div data-pane="restore" hidden><div class="rl-field-list">${hidden.map((c) => `<label class="check"><input type="checkbox" name="r" value="${esc(c.dataset.rlKey)}"> <span>${esc(cardTitle(c))} <small class="muted">${esc(zoneLabel(c.parentNode))}</small></span></label>`).join('')}</div><p class="help">Οι ενότητες εμφανίζονται ξανά και μεταφέρονται εδώ.</p></div>
<div data-not-restore>${commonHtml(card ? card._meta || {} : {})}</div>
<p class="sv-error" data-err hidden></p>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">${card ? 'Εφαρμογή' : 'Προσθήκη'}</button></div>`, (f, close) => {
            bindCommon(f);
            const picked = f.querySelector('[data-picked]');
            const avail = f.querySelector('[data-avail]');
            const fq = f.querySelector('[data-fq]');
            const renderPick = () => {
                picked.innerHTML = sel.map((k, i) => `<li><span class="rl-pk-n">${i + 1}</span><span class="rl-pk-l">${esc(lab(k))}</span><button type="button" data-fup="${i}"${i === 0 ? ' disabled' : ''} title="Πάνω">${I.up}</button><button type="button" data-fdown="${i}"${i === sel.length - 1 ? ' disabled' : ''} title="Κάτω">${I.down}</button><button type="button" data-frm="${i}" title="Αφαίρεση">${I.x}</button></li>`).join('') || '<li class="rl-picked-empty">Διαλέξτε πεδία από τα διαθέσιμα</li>';
                const t = fq.value.trim().toLowerCase();
                avail.innerHTML = B.fields.filter((x) => !sel.includes(x.key) && (!t || x.label.toLowerCase().includes(t))).map((x) => `<button type="button" data-fadd="${esc(x.key)}">${I.plus}<span>${esc(x.label)}</span>${x.cf ? '<small>δικό σας</small>' : ''}</button>`).join('') || '<p class="muted small">Κανένα πεδίο.</p>';
                f.querySelector('[data-count]').textContent = sel.length ? `(${sel.length})` : '';
            };
            if (hasFields) { renderPick(); fq.addEventListener('input', renderPick); }
            const relSel = f.elements.namedItem('rel');
            const fillFilters = () => {
                if (!relSel) return;
                const r = relOf(relSel.value);
                const fs0 = f.elements.namedItem('rfilter');
                fs0.innerHTML = Object.entries(r.filters).map(([k, l]) => `<option value="${k}"${def.rel === r.key && def.filter === k ? ' selected' : ''}>${esc(l)}</option>`).join('');
            };
            if (relSel) { fillFilters(); relSel.addEventListener('change', fillFilters); }
            const code = f.elements.namedItem('html');
            const prev = f.querySelector('[data-prev]');
            const stripped = f.querySelector('[data-stripped]');
            let pt = 0;
            const drawPrev = () => {
                prev.innerHTML = renderHtml(code.value) || '<p class="muted small">Γράψτε HTML ή διαλέξτε πρότυπο.</p>';
                // πόσα στοιχεία αφαιρέθηκαν (για να ξέρει ο χρήστης γιατί κάτι δεν φαίνεται)
                const t = document.createElement('template'); t.innerHTML = code.value;
                const before = t.content.querySelectorAll('*').length;
                const t2 = document.createElement('template'); t2.innerHTML = cleanHtml(code.value);
                const lost = before - t2.content.querySelectorAll('*').length;
                stripped.hidden = lost <= 0;
                stripped.textContent = lost > 0 ? `${lost} στοιχεία δεν επιτρέπονται και δεν θα εμφανιστούν (π.χ. script, iframe, φόρμες).` : '';
            };
            code.addEventListener('input', () => { clearTimeout(pt); pt = setTimeout(drawPrev, 120); });
            code.addEventListener('keydown', (e) => {
                if (e.key !== 'Tab' || e.shiftKey) return;
                e.preventDefault();
                code.setRangeText('  ', code.selectionStart, code.selectionEnd, 'end');
                drawPrev();
            });
            const insertAtCursor = (txt) => { code.focus(); code.setRangeText(txt, code.selectionStart, code.selectionEnd, 'end'); drawPrev(); };
            f.querySelector('[data-var]').addEventListener('change', (e) => {
                const k = e.target.value; e.target.value = '';
                if (k) insertAtCursor(f.querySelector('[data-fmt]').checked && B.fields.some((x) => x.key === k) ? `{{{${k}}}}` : `{{${k}}}`);
            });
            f.querySelector('[data-tpl]').addEventListener('change', (e) => {
                const i = e.target.value; e.target.value = '';
                if (i === '') return;
                if (code.value.trim() && !window.confirm('Να αντικατασταθεί το τρέχον HTML με το πρότυπο;')) return;
                code.value = htmlTemplates()[Number(i)][1];
                drawPrev();
            });
            drawPrev();
            f.addEventListener('click', (e) => {
                const b = e.target.closest('button');
                if (!b) return;
                if (b.dataset.fadd) { sel.push(b.dataset.fadd); renderPick(); }
                else if (b.dataset.fup !== undefined) { const i = Number(b.dataset.fup); [sel[i - 1], sel[i]] = [sel[i], sel[i - 1]]; renderPick(); }
                else if (b.dataset.fdown !== undefined) { const i = Number(b.dataset.fdown); [sel[i + 1], sel[i]] = [sel[i], sel[i + 1]]; renderPick(); }
                else if (b.dataset.frm !== undefined) { sel.splice(Number(b.dataset.frm), 1); renderPick(); }
                else if (b.matches('[data-ladd]')) f.querySelector('[data-links]').insertAdjacentHTML('beforeend', linkRow());
                else if (b.matches('[data-ldel]')) b.closest('.rl-link-row').remove();
            });
            const panes = () => {
                const t = card ? type : ((f.querySelector('input[name=type]:checked') || {}).value || type);
                f.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== t; });
                f.querySelectorAll('[data-not-restore]').forEach((p) => { p.hidden = t === 'restore'; });
                f.classList.toggle('rl-wide', t === 'html');
                return t;
            };
            f.addEventListener('change', (e) => { if (e.target.name === 'type') panes(); });
            panes();
            const radio = (n, d) => (f.querySelector(`input[name=${n}]:checked`) || {}).value || d;
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                const t = panes();
                if (t === 'restore') {
                    const keys = Array.from(f.querySelectorAll('input[name=r]:checked')).map((i) => i.value);
                    if (!keys.length) { err(f, 'Επιλέξτε ενότητες.'); return; }
                    keys.forEach((k) => { const c = cardByKey(k); c.classList.remove('rl-is-hidden'); redecorate(c); zone.insertBefore(c, zone.querySelector(':scope > .rl-add')); flash(c); });
                    touch(); close(); return;
                }
                let title = f.elements.namedItem('ctitle').value.trim() || TYPE_META[t][0];
                let d;
                if (t === 'related') {
                    const r = relOf(f.elements.namedItem('rel').value);
                    const flt = f.elements.namedItem('rfilter').value;
                    if (!f.elements.namedItem('ctitle').value.trim()) title = r.label + (Object.keys(r.filters).length > 1 ? ' · ' + r.filters[flt] : '');
                    d = { type: 'related', title, rel: r.key, filter: flt, limit: Number(radio('limit', 10)) };
                } else if (t === 'fields') {
                    if (!sel.length) { err(f, 'Επιλέξτε τουλάχιστον ένα πεδίο.'); return; }
                    d = { type: 'fields', title, fields: sel.slice(), columns: Number(radio('columns', 2)), style: radio('style', 'grid'), hide_empty: f.elements.namedItem('hide_empty').checked };
                } else if (t === 'html') {
                    const src = f.elements.namedItem('html').value;
                    if (!src.trim()) { err(f, 'Γράψτε HTML ή διαλέξτε πρότυπο.'); return; }
                    if (src.length > 20000) { err(f, 'Το HTML ξεπερνά τους 20.000 χαρακτήρες.'); return; }
                    d = { type: 'html', title, html: src, bare: f.elements.namedItem('bare').checked };
                } else if (t === 'actions') {
                    d = { type: 'actions', title, buttons: Array.from(f.querySelectorAll('input[name=ab]:checked')).map((i) => Number(i.value)), layout: radio('ablayout', 'row') };
                } else if (t === 'links') {
                    const links = Array.from(f.querySelectorAll('.rl-link-row')).map((r) => ({ label: r.querySelector('[name=ll]').value.trim(), url: r.querySelector('[name=lu]').value.trim() })).filter((l) => l.url);
                    const bad = links.find((l) => !safeUrl(l.url));
                    if (bad) { err(f, `Μη έγκυρος σύνδεσμος: «${bad.url}». Χρησιμοποιήστε https://… ή /διαδρομή.`); return; }
                    if (!links.length) { err(f, 'Προσθέστε τουλάχιστον έναν σύνδεσμο.'); return; }
                    d = { type: 'links', title, links };
                } else {
                    const tx = f.elements.namedItem('text').value;
                    if (!tx.trim()) { err(f, 'Γράψτε κείμενο.'); return; }
                    d = { type: 'text', title, text: tx, tone: radio('tone', 'plain') };
                }
                const meta = readCommon(f);
                let c = card;
                if (c) {
                    const coll = c.classList.contains('rl-collapsed');
                    fillCard(c, d);
                    setCollapsed(c, false); setCollapsed(c, coll);
                } else {
                    c = makeCard(uid('x'), d);
                    zone.insertBefore(c, zone.querySelector(':scope > .rl-add'));
                }
                setMeta(c, meta);
                redecorate(c);
                const rg = c.closest('.rl-region'); if (rg) refreshRegionBar(rg);
                flash(c);
                touch(); close();
            });
        });
    }

    // ---- αποθήκευση ως νέα / ρυθμίσεις διάταξης (όνομα, ποιος τη βλέπει, κλείδωμα, προεπιλογή, κανόνες)
    function metaDialog(l, config) {
        const isNew = !l;
        const cur = l || {};
        const scope = cur.scope || 'user';
        const scopes = [['user', 'Προσωπική', 'Μόνο εγώ'], ...(B.can_share ? [['role', 'Ρόλου', 'Όσοι έχουν τον ρόλο'], ['tenant', 'Οργανισμού', 'Όλοι στον οργανισμό']] : [])];
        const rules = (cur.rules && cur.rules.conditions) || [];
        const ruleRow = (r = {}) => `<div class="rl-rule"><select class="input input-sm" name="rf">${B.fields.map((x) => `<option value="${esc(x.key)}"${r.field === x.key ? ' selected' : ''}>${esc(x.label)}</option>`).join('')}</select>`
            + `<select class="input input-sm" name="ro">${Object.entries(B.ops).map(([k, v]) => `<option value="${k}"${(r.op || 'eq') === k ? ' selected' : ''}>${esc(v)}</option>`).join('')}</select>`
            + `<input class="input input-sm" name="rv" value="${esc(r.value || '')}" placeholder="τιμή"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-rdel title="Αφαίρεση">${I.x}</button></div>`;
        modal(`
<h3>${isNew ? 'Αποθήκευση διάταξης' : 'Ρυθμίσεις διάταξης'}</h3>
<p class="muted small">${isNew ? `Αποθηκεύει την τρέχουσα διάταξη της σελίδας «${esc(B.label)}» για όλες τις εγγραφές.` : esc(cur.scope_label || '')}</p>
<div class="field"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" maxlength="120" required value="${esc(cur.name || '')}" placeholder="π.χ. Πωλήσεις, Τεχνικό τμήμα, Σύντομη"></div>
<div class="field"><label>Περιγραφή</label><input class="input" name="description" maxlength="500" value="${esc(cur.description || '')}" placeholder="Προαιρετικά"></div>
<div class="field"><span class="label">Ποιος τη βλέπει</span><div class="sv-scopes">${scopes.map(([k, t, d]) => `<label class="sv-scope-opt"><input type="radio" name="scope" value="${k}"${scope === k ? ' checked' : ''}><span><strong>${t}</strong><small>${d}</small></span></label>`).join('')}</div></div>
<div class="field" data-role hidden><label>Ρόλος</label><select class="input" name="role_id">${B.roles.map((r) => `<option value="${r.id}"${cur.scope === 'role' && cur.scope_id === r.id ? ' selected' : ''}>${esc(r.label)}</option>`).join('')}</select></div>
<div class="rl-checks">
  <label class="check"><input type="checkbox" name="is_default"${cur.is_default ? ' checked' : ''}> <span><strong>Προεπιλογή</strong> — <span data-dh></span></span></label>
  <label class="check" data-lock><input type="checkbox" name="locked"${cur.locked ? ' checked' : ''}> <span><strong>Κλειδωμένη</strong> — ως προεπιλογή επιβάλλεται: οι χρήστες δεν αλλάζουν διάταξη</span></label>
</div>
${B.fields.length ? `<details class="rl-rules"${rules.length ? ' open' : ''}><summary><strong>Αυτόματη επιλογή με κανόνες</strong> <small class="muted">π.χ. όταν ο κλάδος είναι «Υγεία»</small></summary>
  <div class="rl-rules-head">Εφαρμόζεται όταν ισχύει <select class="input input-sm" name="match"><option value="any"${(cur.rules && cur.rules.match) !== 'all' ? ' selected' : ''}>οποιοσδήποτε</option><option value="all"${cur.rules && cur.rules.match === 'all' ? ' selected' : ''}>όλοι</option></select> από τους κανόνες:</div>
  <div data-rules>${rules.map(ruleRow).join('')}</div>
  <button type="button" class="btn btn-ghost btn-sm" data-radd>${I.plus} Κανόνας</button>
  <p class="help">Για λίστες τιμών (κλάδος, πηγή…) η τιμή είναι ο αριθμός της επιλογής· για υπεύθυνο, ο αριθμός χρήστη. Η επιλογή του χρήστη υπερισχύει.</p>
</details>` : ''}
<p class="sv-error" data-err hidden></p>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">${isNew ? 'Αποθήκευση' : 'Εφαρμογή'}</button></div>`, (f, close) => {
            const sync = () => {
                const s = (f.querySelector('input[name=scope]:checked') || {}).value || 'user';
                f.querySelector('[data-role]').hidden = s !== 'role';
                f.querySelector('[data-lock]').hidden = s === 'user';
                f.querySelector('[data-dh]').textContent = s === 'user' ? 'τη βλέπω όταν ανοίγω εγγραφές' : s === 'role' ? 'για όλους του ρόλου (εκτός αν έχουν δική τους)' : 'για όλους (εκτός αν έχουν δική τους)';
            };
            f.addEventListener('change', sync); sync();
            const rl = f.querySelector('[data-rules]');
            f.addEventListener('click', (e) => {
                if (e.target.closest('[data-radd]')) rl.insertAdjacentHTML('beforeend', ruleRow());
                const d = e.target.closest('[data-rdel]');
                if (d) d.closest('.rl-rule').remove();
            });
            f.addEventListener('submit', async (e) => {
                e.preventDefault();
                const nameEl = f.elements.namedItem('name');
                const name = nameEl.value.trim();
                if (!name) { err(f, 'Δώστε όνομα στη διάταξη.'); nameEl.focus(); return; }
                const s = (f.querySelector('input[name=scope]:checked') || {}).value || 'user';
                const body = { name, description: f.description.value.trim(), scope: s, role_id: f.role_id ? Number(f.role_id.value) : 0, is_default: f.is_default.checked, locked: s !== 'user' && f.locked.checked };
                if (rl) body.rules = { match: f.match.value, conditions: Array.from(rl.querySelectorAll('.rl-rule')).map((r) => ({ field: r.querySelector('[name=rf]').value, op: r.querySelector('[name=ro]').value, value: r.querySelector('[name=rv]').value })) };
                if (config) body.config = config;
                const btn = f.querySelector('.btn-primary');
                btn.disabled = true;
                try {
                    await api(isNew ? B.base : `${B.base}/${l.id}`, { method: 'POST', json: body });
                    dirty = false;
                    toast(isNew ? 'Η διάταξη αποθηκεύτηκε.' : 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'success');
                    close();
                    setTimeout(reload, 300);
                } catch (ex) { btn.disabled = false; err(f, ex.message || 'Δεν αποθηκεύτηκε.'); }
            });
        });
    }

    // άνοιγμα επεξεργαστή από σύνδεσμο (?rl_edit=1)
    if (new URLSearchParams(location.search).has('rl_edit') && canCustomize) startEdit();
})();

/* Σελίδα διαχείρισης διατάξεων */
(() => {
    'use strict';
    const box = document.querySelector('[data-rl-admin]');
    if (!box || !window.CRM) return;
    const { api, toast } = window.CRM;
    box.addEventListener('click', async (e) => {
        const del = e.target.closest('[data-rl-admin-delete]');
        const def = e.target.closest('[data-rl-admin-default]');
        try {
            if (del) {
                if (!window.confirm(`Διαγραφή της διάταξης «${del.dataset.name}»;`)) return;
                await api(`${box.dataset.base}/${del.dataset.rlAdminDelete}/delete`, { method: 'POST', json: {} });
                toast('Η διάταξη διαγράφηκε.', 'success');
                setTimeout(() => location.reload(), 300);
            } else if (def) {
                await api(`${box.dataset.base}/${def.dataset.rlAdminDefault}/default`, { method: 'POST', json: {} });
                location.reload();
            }
        } catch (err) { toast((err && err.message) || 'Η ενέργεια δεν ολοκληρώθηκε.', 'error'); }
    });
})();
