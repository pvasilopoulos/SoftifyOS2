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
        const usable = bs.filter((b) => !b.classList.contains('rl-is-hidden') || root.classList.contains('rl-editing'));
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
        p.hidden = true;
        (panelParent() || tabsEl.parentNode).appendChild(p);
        setColumns(p, t.columns || 1);
        return b;
    }
    function setColumns(p, n) {
        const key = p.dataset.panel;
        p.className = 'rl-panel rl-cols-' + n;
        p.dataset.rlColumns = String(n);
        for (let i = 1; i <= 3; i++) {
            let z = p.querySelector(`:scope > [data-rl-zone="${CSS.escape(key + '.c' + i)}"]`);
            if (i <= n && !z) { z = document.createElement('div'); z.className = 'stack rl-col'; z.dataset.rlZone = key + '.c' + i; p.appendChild(z); }
            if (i > n && z) {
                const first = p.querySelector(`[data-rl-zone="${CSS.escape(key + '.c1')}"]`);
                Array.from(z.children).filter(isCard).forEach((c) => first.appendChild(c));
                z.remove();
            }
        }
    }
    function makeCard(key, c) {
        const el = document.createElement('div');
        el.className = 'card rl-custom-card';
        el.dataset.rlKey = key;
        el.dataset.rlType = c.type;
        fillCard(el, c);
        return el;
    }
    function fillCard(el, c) {
        el._def = c;
        const title = c.title || (c.type === 'fields' ? 'Πεδία' : 'Σημείωση');
        el.dataset.rlTitle = title;
        let body;
        if (c.type === 'fields') {
            const items = (c.fields || []).map((k) => {
                const f = B.fields.find((x) => x.key === k);
                if (!f) return '';
                const v = B.values[k] || '<span class="muted">—</span>';
                if (c.hide_empty && /class="muted">—</.test(v) && v.length < 40) return '';
                return `<div><dt>${esc(f.label)}</dt><dd>${v}</dd></div>`;
            }).join('');
            body = items ? `<dl class="rl-fields rl-fields-${c.columns || 2}">${items}</dl>` : '<p class="muted small">Δεν επιλέχθηκαν πεδία.</p>';
        } else {
            body = `<div class="rl-text">${esc(c.text || '').replace(/\n/g, '<br>')}</div>`;
        }
        el.innerHTML = `<div class="card-header"><h3>${icon(c.icon || (c.type === 'fields' ? 'list' : 'file'))} ${esc(title)}</h3></div><div class="card-body">${body}</div>`;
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
                if (t.custom) { b.dataset.rlLabel = t.label || b.dataset.rlLabel; const p = panelOf(t.key); if (p) setColumns(p, t.columns || 1); }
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
            setCollapsed(el, !!c.collapsed);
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
    const original = { tabs: buttons().map((b) => b.dataset.tab) };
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
    <button type="button" class="btn btn-ghost btn-sm" data-dev="mobile" title="Προεπισκόπηση σε κινητό">${I.phone} <span>Κινητό</span></button>
    <button type="button" class="btn btn-ghost btn-sm" data-add-tab>${I.plus} <span>Καρτέλα</span></button>
    <label class="rl-density" title="Πυκνότητα"><input type="checkbox" data-density${root.classList.contains('rl-compact') ? ' checked' : ''}> <span>Συμπαγής</span></label>
    <button type="button" class="btn btn-ghost btn-sm" data-reset title="Επιστροφή στη βασική διάταξη της σελίδας">${I.x} <span>Βασική</span></button>
  </div>
  <div class="rl-bar-actions">
    <button type="button" class="btn btn-ghost btn-sm" data-cancel>Ακύρωση</button>
    ${B.active && B.active.can_edit ? `<button type="button" class="btn btn-ghost btn-sm" data-save-as>Αποθήκευση ως νέα</button><button type="button" class="btn btn-primary btn-sm" data-save>${I.check} Αποθήκευση</button>` : `<button type="button" class="btn btn-primary btn-sm" data-save-as>${I.check} Αποθήκευση ως νέα</button>`}
  </div>
</div>`;
        document.body.appendChild(bar);
        decorate();
        bar.addEventListener('click', onBar);
        bar.querySelector('[data-density]').addEventListener('change', (e) => root.classList.toggle('rl-compact', e.target.checked));
        window.addEventListener('beforeunload', guard);
    }
    const guard = (e) => { if (root.classList.contains('rl-editing') && dirty) { e.preventDefault(); e.returnValue = ''; } };
    let dirty = false;
    const touch = () => { dirty = true; };

    function onBar(e) {
        const dev = e.target.closest('[data-dev]');
        if (dev) { if (dev.dataset.dev === 'mobile') phonePreview(); return; }
        if (e.target.closest('[data-add-tab]')) { tabDialog(null); return; }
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
            + `<button type="button" data-act="up" title="Πάνω">${I.up}</button><button type="button" data-act="down" title="Κάτω">${I.down}</button>`
            + `<button type="button" data-act="move" title="Μετακίνηση σε άλλη καρτέλα / στήλη">${I.move}</button>`
            + `<button type="button" data-act="${custom ? 'config' : 'rename'}" title="${custom ? 'Ρυθμίσεις ενότητας' : 'Μετονομασία'}">${custom ? I.gear : I.edit}</button>`
            + `<button type="button" data-act="fold" class="${c.classList.contains('rl-collapsed') ? 'is-on' : ''}" title="Κλειστή όταν ανοίγει η σελίδα">${I.fold}</button>`
            + `<button type="button" data-act="hide" class="${c.classList.contains('rl-is-hidden') ? 'is-on' : ''}" title="Απόκρυψη">${c.classList.contains('rl-is-hidden') ? I.eyeOff : I.eye}</button>`
            + (custom ? `<button type="button" data-act="delete" title="Διαγραφή ενότητας">${I.trash}</button>` : '');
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
            if (a === 'config') cardDialog(z, c);
            if (a === 'delete' && window.confirm(`Διαγραφή της ενότητας «${cardTitle(c)}»;`)) { c.remove(); touch(); }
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
            if (b.dataset.rlCustom) { t.custom = true; t.label = lbl; t.columns = Number((panelOf(b.dataset.tab) || {}).dataset?.rlColumns || 1); }
            else if (lbl && lbl !== b.dataset.rlLabel) t.label = lbl;
            if (b.dataset.rlIcon) t.icon = b.dataset.rlIcon;
            if (b.classList.contains('rl-is-hidden')) t.hidden = true;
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
        const onKey = (e) => { if (e.key === 'Escape') close(); };
        document.addEventListener('keydown', onKey);
        m.addEventListener('click', (e) => { if (e.target === m || e.target.closest('[data-close]')) close(); });
        const f = m.querySelector('form');
        onReady(f, close);
        setTimeout(() => { const i = f.querySelector('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, select'); if (i) i.focus(); }, 0);
        return m;
    }
    const iconPicker = (name, cur) => `<div class="rl-icons">${B.icons.map((k) => `<label class="rl-icon-opt" title="${esc(k)}"><input type="radio" name="${name}" value="${esc(k)}"${cur === k ? ' checked' : ''}><span>${icon(k)}</span></label>`).join('')}</div>`;
    const err = (f, msg) => { const e = f.querySelector('[data-err]'); e.textContent = msg; e.hidden = !msg; };

    // ---- καρτέλα (νέα ή ρυθμίσεις)
    function tabDialog(btn) {
        const isNew = !btn;
        const custom = isNew || !!btn.dataset.rlCustom;
        const key = btn ? btn.dataset.tab : uid('t');
        const p = btn ? panelOf(key) : null;
        const cols = p ? Number(p.dataset.rlColumns || 1) : 1;
        modal(`
<h3>${isNew ? 'Νέα καρτέλα' : 'Ρυθμίσεις καρτέλας'}</h3>
<div class="field"><label>Όνομα</label><input class="input" name="label" maxlength="60" value="${esc(btn ? labelText(btn) : '')}" placeholder="${esc(btn ? btn.dataset.rlLabel : 'π.χ. Τεχνικά στοιχεία')}"></div>
<div class="field"><span class="label">Εικονίδιο</span>${iconPicker('icon', btn ? btn.dataset.rlIcon || '' : 'layers')}</div>
${custom ? `<div class="field"><span class="label">Στήλες ενοτήτων</span><div class="rl-seg rl-seg-lg">${[1, 2, 3].map((n) => `<label><input type="radio" name="columns" value="${n}"${cols === n ? ' checked' : ''}><span>${n}</span></label>`).join('')}</div></div>` : ''}
<div class="rl-checks">
  <label class="check"><input type="checkbox" name="is_default"${defaultTab === key ? ' checked' : ''}> <span><strong>Ανοίγει πρώτη</strong> όταν μπαίνετε στη σελίδα</span></label>
  ${isNew ? '' : `<label class="check"><input type="checkbox" name="is_hidden"${btn.classList.contains('rl-is-hidden') ? ' checked' : ''}> <span><strong>Κρυφή</strong> καρτέλα</span></label>`}
</div>
<p class="sv-error" data-err hidden></p>
<div class="modal-actions">${!isNew && custom ? `<button type="button" class="btn btn-ghost rl-danger" data-del>${I.trash} Διαγραφή</button><span class="rl-spacer"></span>` : ''}${!isNew && !custom ? '<button type="button" class="btn btn-ghost" data-restore>Αρχικό όνομα</button><span class="rl-spacer"></span>' : ''}<button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">${isNew ? 'Προσθήκη' : 'Εφαρμογή'}</button></div>`, (f, close) => {
            const del = f.querySelector('[data-del]');
            if (del) del.addEventListener('click', () => {
                const n = p ? p.querySelectorAll('[data-rl-key]').length : 0;
                if (!window.confirm(`Διαγραφή της καρτέλας «${labelText(btn)}»;${n ? ` Οι ${n} ενότητές της μεταφέρονται στην πρώτη καρτέλα.` : ''}`)) return;
                const first = zonesOfTab(buttons().find((b) => b !== btn).dataset.tab)[0];
                if (p) Array.from(p.querySelectorAll('[data-rl-key]')).forEach((c) => first && first.insertBefore(c, first.querySelector(':scope > .rl-add')));
                if (p) p.remove();
                btn.remove();
                if (defaultTab === key) defaultTab = null;
                activate(buttons()[0].dataset.tab, true);
                touch(); close();
            });
            const rs = f.querySelector('[data-restore]');
            if (rs) rs.addEventListener('click', () => { f.label.value = btn.dataset.rlLabel; });
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                const label = f.label.value.trim();
                const ic = (f.querySelector('input[name=icon]:checked') || {}).value;
                if (isNew && !label) { err(f, 'Δώστε όνομα στην καρτέλα.'); return; }
                let b = btn;
                if (isNew) {
                    b = makeTab({ key, label, icon: ic || 'layers', columns: Number((f.querySelector('input[name=columns]:checked') || {}).value || 1) });
                    decorateTab(b);
                    zonesOfTab(key).forEach(decorateZone);
                    activate(key, true);
                } else {
                    setLabel(b, label || b.dataset.rlLabel);
                    if (ic) setTabIcon(b, ic);
                    if (custom) { setColumns(p, Number((f.querySelector('input[name=columns]:checked') || {}).value || 1)); zonesOfTab(key).forEach(decorateZone); }
                    b.classList.toggle('rl-is-hidden', f.elements.namedItem('is_hidden').checked);
                }
                if (f.is_default.checked) defaultTab = key; else if (defaultTab === key) defaultTab = null;
                buttons().forEach((x) => x.classList.toggle('rl-is-default', x.dataset.tab === defaultTab));
                touch(); close();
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

    // ---- νέα / ρυθμίσεις δικής μας ενότητας, και επαναφορά κρυφών
    function cardDialog(zone, card) {
        const def = card ? (card._def || {}) : {};
        const type = card ? card.dataset.rlType : 'fields';
        const hidden = cards().filter((c) => c.classList.contains('rl-is-hidden'));
        const hasFields = B.fields.length > 0;
        modal(`
<h3>${card ? 'Ρυθμίσεις ενότητας' : 'Προσθήκη ενότητας'}</h3>
${card ? '' : `<div class="rl-seg rl-seg-lg rl-types">
  ${hasFields ? `<label><input type="radio" name="type" value="fields"${type === 'fields' ? ' checked' : ''}><span>${icon('list')} Πεδία</span></label>` : ''}
  <label><input type="radio" name="type" value="text"${!hasFields ? ' checked' : ''}><span>${icon('file')} Κείμενο</span></label>
  ${hidden.length ? `<label><input type="radio" name="type" value="restore"><span>${I.eye} Κρυφές (${hidden.length})</span></label>` : ''}
</div>`}
<div data-pane="fields"${type === 'fields' && hasFields ? '' : ' hidden'}>
  <div class="field"><label>Τίτλος</label><input class="input" name="ftitle" maxlength="80" value="${esc(def.title || '')}" placeholder="π.χ. Οικονομικά στοιχεία"></div>
  <div class="field"><span class="label">Πεδία <small class="muted" data-count></small></span>
    <input class="input input-sm" type="search" placeholder="Αναζήτηση πεδίου…" data-fq>
    <div class="rl-field-list">${B.fields.map((x) => `<label class="check" data-fl="${esc(x.label.toLowerCase())}"><input type="checkbox" name="f" value="${esc(x.key)}"${(def.fields || []).includes(x.key) ? ' checked' : ''}> <span>${esc(x.label)}${x.cf ? ' <small class="muted">δικό σας</small>' : ''}</span></label>`).join('')}</div>
  </div>
  <div class="rl-row"><div class="field"><span class="label">Στήλες</span><div class="rl-seg">${[1, 2, 3].map((n) => `<label><input type="radio" name="columns" value="${n}"${(def.columns || 2) === n ? ' checked' : ''}><span>${n}</span></label>`).join('')}</div></div>
  <label class="check"><input type="checkbox" name="hide_empty"${def.hide_empty ? ' checked' : ''}> <span>Να μη φαίνονται τα κενά πεδία</span></label></div>
</div>
<div data-pane="text"${type === 'text' || !hasFields ? '' : ' hidden'}>
  <div class="field"><label>Τίτλος</label><input class="input" name="ttitle" maxlength="80" value="${esc(type === 'text' ? def.title || '' : '')}" placeholder="π.χ. Οδηγίες εξυπηρέτησης"></div>
  <div class="field"><label>Κείμενο</label><textarea class="input" name="text" rows="6" maxlength="4000" placeholder="Σημειώσεις, οδηγίες, διαδικασίες για όσους βλέπουν τη διάταξη">${esc(def.text || '')}</textarea></div>
</div>
<div data-pane="restore" hidden><div class="rl-field-list">${hidden.map((c) => `<label class="check"><input type="checkbox" name="r" value="${esc(c.dataset.rlKey)}"> <span>${esc(cardTitle(c))} <small class="muted">${esc(zoneLabel(c.parentNode))}</small></span></label>`).join('')}</div><p class="help">Οι ενότητες εμφανίζονται ξανά και μεταφέρονται εδώ.</p></div>
<p class="sv-error" data-err hidden></p>
<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button class="btn btn-primary">${card ? 'Εφαρμογή' : 'Προσθήκη'}</button></div>`, (f, close) => {
            const panes = () => { const t = card ? type : ((f.querySelector('input[name=type]:checked') || {}).value || 'text'); f.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== t; }); return t; };
            f.addEventListener('change', panes);
            panes();
            const cnt = () => { const n = f.querySelectorAll('input[name=f]:checked').length; const c = f.querySelector('[data-count]'); if (c) c.textContent = n ? `(${n})` : ''; };
            f.addEventListener('change', cnt); cnt();
            const fq = f.querySelector('[data-fq]');
            if (fq) fq.addEventListener('input', () => { const t = fq.value.trim().toLowerCase(); f.querySelectorAll('[data-fl]').forEach((l) => { l.hidden = t && !l.dataset.fl.includes(t); }); });
            f.addEventListener('submit', (e) => {
                e.preventDefault();
                const t = panes();
                if (t === 'restore') {
                    const keys = Array.from(f.querySelectorAll('input[name=r]:checked')).map((i) => i.value);
                    if (!keys.length) { err(f, 'Επιλέξτε ενότητες.'); return; }
                    keys.forEach((k) => { const c = cardByKey(k); c.classList.remove('rl-is-hidden'); const hb = c.querySelector('[data-act=hide]'); if (hb) { hb.classList.remove('is-on'); hb.innerHTML = I.eye; } zone.insertBefore(c, zone.querySelector(':scope > .rl-add')); flash(c); });
                    touch(); close(); return;
                }
                let d;
                if (t === 'fields') {
                    const fields = Array.from(f.querySelectorAll('input[name=f]:checked')).map((i) => i.value);
                    if (!fields.length) { err(f, 'Επιλέξτε τουλάχιστον ένα πεδίο.'); return; }
                    d = { type: 'fields', title: f.elements.namedItem('ftitle').value.trim() || 'Πεδία', fields, columns: Number((f.querySelector('input[name=columns]:checked') || {}).value || 2), hide_empty: f.hide_empty.checked };
                } else {
                    if (!f.text.value.trim()) { err(f, 'Γράψτε κείμενο.'); return; }
                    d = { type: 'text', title: f.ttitle.value.trim() || 'Σημείωση', text: f.text.value };
                }
                if (card) {
                    const bar0 = card.querySelector(':scope > .rl-card-bar');
                    fillCard(card, d);
                    if (bar0) card.prepend(bar0);
                    card.querySelector('.rl-card-name').textContent = cardTitle(card);
                    flash(card);
                } else {
                    const c = makeCard(uid('x'), d);
                    zone.insertBefore(c, zone.querySelector(':scope > .rl-add'));
                    decorateCard(c);
                    flash(c);
                }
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
