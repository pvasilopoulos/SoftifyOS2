/* =====================================================================
   CRM core (κοινό για όλες τις ενότητες)
   Εκθέτει: window.CRM = { api, esc, money, debounce, toast }
   ===================================================================== */
(() => {
    'use strict';
    const APP = window.APP || { base: '', csrf: '' };
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const debounce = (fn, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
    // Ποσά με τα διαχωριστικά των ρυθμίσεων «Εμφάνιση & περιοχή» (APP.locale)
    const LOC = APP.locale || { decimal: ',', thousands: '.' };
    const money = (n, cur = 'EUR') => {
        const parts = new Intl.NumberFormat('en-US', { style: 'currency', currency: cur || 'EUR', currencyDisplay: 'narrowSymbol' }).formatToParts(Number(n) || 0);
        let num = '';
        let sym = '';
        let neg = '';
        parts.forEach((p) => {
            if (p.type === 'currency') sym = p.value;
            else if (p.type === 'minusSign') neg = '-';
            else if (p.type === 'group') num += LOC.thousands;
            else if (p.type === 'decimal') num += LOC.decimal;
            else if (p.type === 'integer' || p.type === 'fraction') num += p.value;
        });
        return (cur === 'USD' || cur === 'GBP') ? neg + sym + num : neg + num + ' ' + sym;
    };
    const toast = (m, t = 'info') => (window.toast ? window.toast(m, t) : alert(m));

    async function api(url, { method = 'GET', body, json } = {}) {
        const headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': APP.csrf };
        const opts = { method, headers, credentials: 'same-origin' };
        if (json !== undefined) {
            headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(json);
        } else if (body) {
            opts.body = body instanceof FormData ? body : new URLSearchParams(body);
        }
        const res = await fetch(url, opts);
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const err = new Error(data.error || (data.errors ? Object.values(data.errors)[0] : 'Σφάλμα επικοινωνίας'));
            err.data = data;
            throw err;
        }
        return data;
    }

    window.CRM = { api, esc, money, debounce, toast, $, $$ };

    // ------------------------------------------------ lookup combobox
    function initLookup(box) {
        if (box.dataset.ready) return;
        box.dataset.ready = '1';
        const hidden = $('[data-lookup-value]', box);
        const input = $('[data-lookup-input]', box);
        const menu = $('[data-lookup-menu]', box);
        const clear = $('[data-lookup-clear]', box);
        let items = [], active = -1, seq = 0, chosenLabel = input.value, meta = {}, recentMode = false;
        // Αναζήτηση πελάτη (πελάτες / υποκαταστήματα / χώροι): ομάδες, πρόσφατα, «Νέος πελάτης»
        const customer = /\/lookup\/companies$/.test(box.dataset.lookup);
        const RECENT_KEY = 'softify.lookup.recent.companies';
        const recent = () => { try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); } catch (e) { return []; } };
        const remember = (it) => {
            if (!customer || !it || !it.level) return;
            const key = (x) => x.level + ':' + (x.space_id || x.branch_id || x.contact_id || x.id);
            const list = [it, ...recent().filter((x) => key(x) !== key(it))].slice(0, 6);
            try { localStorage.setItem(RECENT_KEY, JSON.stringify(list)); } catch (e) { /* γεμάτο */ }
        };
        const svg = (d) => `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
        const icons = {
            company: svg('<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/>'),
            branch: svg('<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>'),
            space: svg('<path d="M3 21h18M5 21V3h10v18M15 7h4v14M11 12h.01"/>'),
            contact: svg('<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>'),
        };
        const highlight = (text) => {
            const q = input.value.trim();
            if (!customer || recentMode || !q) return esc(text);
            const strip = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
            const plain = strip(String(text));
            const ranges = [];
            q.split(/\s+/).filter(Boolean).forEach((w) => {
                const t = strip(w);
                let at = plain.indexOf(t);
                while (t && at > -1) { ranges.push([at, at + t.length]); at = plain.indexOf(t, at + t.length); }
            });
            if (!ranges.length) return esc(text);
            // Το NFD-strip κρατά το ίδιο μήκος για ελληνικά/λατινικά με τόνους (ένας συνδυαστικός χαρακτήρας ανά γράμμα αφαιρείται)
            const chars = Array.from(String(text));
            const mark = chars.map(() => false);
            ranges.forEach(([a, b]) => { for (let i = a; i < b && i < mark.length; i++) mark[i] = true; });
            let out = '', open = false;
            chars.forEach((c, i) => {
                if (mark[i] && !open) { out += '<mark>'; open = true; }
                if (!mark[i] && open) { out += '</mark>'; open = false; }
                out += esc(c);
            });
            return out + (open ? '</mark>' : '');
        };

        const close = () => { menu.hidden = true; active = -1; };
        const render = () => {
            menu.hidden = false;
            let html = '', group = null;
            if (customer && recentMode && items.length) html += '<div class="lookup-group">Πρόσφατα</div>';
            items.forEach((it, i) => {
                if (customer && !recentMode && it.group && it.group !== group) {
                    group = it.group;
                    html += `<div class="lookup-group">${esc(group)}</div>`;
                }
                const path = it.path ? `<em class="lookup-path">${highlight(it.path)}</em>` : '';
                html += `<div class="lookup-item${i === active ? ' active' : ''}${it.level ? ' lookup-' + it.level : ''}" data-i="${i}">`
                    + (customer && it.level ? `<i class="lookup-ico" aria-hidden="true">${icons[it.level] || ''}</i>` : '')
                    + `<div class="lookup-text">${path}<span>${highlight(it.label)}</span>${it.sub ? `<small>${highlight(it.sub)}</small>` : ''}</div></div>`;
            });
            if (!items.length) {
                const q = input.value.trim();
                html += customer && q.length < (meta.min || 1)
                    ? `<div class="lookup-empty">Πληκτρολογήστε ${meta.min || 2}+ χαρακτήρες: επωνυμία, διακριτικό τίτλο, ΑΦΜ, υποκατάστημα, χώρο…</div>`
                    : '<div class="lookup-empty">Κανένα αποτέλεσμα</div>';
            }
            if (customer && meta.create && input.value.trim() && !recentMode) {
                const href = meta.create + (meta.create.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(input.value.trim());
                html += `<a class="lookup-create" href="${esc(href)}" target="_blank" rel="noopener">＋ Νέος πελάτης «${esc(input.value.trim())}»</a>`;
            }
            menu.innerHTML = html;
            menu.querySelector('.lookup-item.active')?.scrollIntoView({ block: 'nearest' });
        };
        const choose = (it) => {
            hidden.value = it ? it.id : '';
            input.value = it ? (it.display || it.label) : '';
            remember(it);
            chosenLabel = input.value;
            if (clear) clear.hidden = !it;
            close();
            box.dispatchEvent(new CustomEvent('lookup:change', { bubbles: true, detail: it }));
            hidden.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const search = debounce(async () => {
            const my = ++seq;
            // Χωρίς κείμενο: οι πρόσφατες επιλογές (μόνο αναζήτηση πελάτη)
            if (customer && !input.value.trim()) {
                recentMode = true;
                items = recent();
                active = items.length ? 0 : -1;
                if (items.length) render(); else close();
                return;
            }
            recentMode = false;
            const params = new URLSearchParams({ q: input.value.trim() });
            if (box.dataset.lookupFilter) {
                const filter = JSON.parse(box.dataset.lookupFilter);
                Object.entries(filter).forEach(([k, sel]) => { const el = $(sel); if (el && el.value) params.set(k, el.value); });
            }
            try {
                const res = await api(box.dataset.lookup + '?' + params.toString());
                if (my !== seq) return;
                items = res.data || [];
                meta = { min: res.min, create: res.create };
                active = items.length ? 0 : -1;
                render();
            } catch (e) { /* ignore */ }
        }, customer ? 150 : 200);

        // Πεδίο με επιλεγμένη τιμή: η εστίαση δεν ανοίγει αναζήτηση (μόνο όταν αλλάξει το κείμενο)
        input.addEventListener('focus', () => { if (hidden.value && input.value === chosenLabel) return; search(); });
        input.addEventListener('input', () => { hidden.value = ''; search(); });
        input.addEventListener('keydown', (e) => {
            if (menu.hidden) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(items.length - 1, active + 1); render(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(0, active - 1); render(); }
            if (e.key === 'Enter' && active >= 0) { e.preventDefault(); choose(items[active]); }
            if (e.key === 'Escape') close();
        });
        input.addEventListener('blur', () => setTimeout(() => {
            close();
            if (!hidden.value) { input.value = ''; if (clear) clear.hidden = true; } else { input.value = chosenLabel; }
        }, 150));
        menu.addEventListener('mousedown', (e) => {
            if (e.target.closest('.lookup-create, .lookup-group')) { e.preventDefault(); return; }
            const el = e.target.closest('[data-i]');
            if (el) { e.preventDefault(); choose(items[+el.dataset.i]); }
        });
        clear?.addEventListener('click', () => choose(null));
        box.lookupSet = (it) => choose(it);
    }
    $$('[data-lookup]').forEach(initLookup);
    window.CRM.initLookup = initLookup;

    // ------------------------------------------------ activity composer
    $$('[data-composer]').forEach((form) => {
        const typeInput = $('[data-composer-type]', form);
        const sched = $('[data-composer-sched]', form);
        const label = $('[data-composer-label]', form);
        const subject = $('[data-composer-subject]', form);
        const labels = { note: 'Προσθήκη σημείωσης', call: 'Προγραμματισμός κλήσης', meeting: 'Προγραμματισμός συνάντησης', email: 'Καταγραφή email', task: 'Προσθήκη εργασίας', deadline: 'Προσθήκη προθεσμίας' };
        const placeholders = { note: 'Γράψτε μια σημείωση…', call: 'π.χ. Κλήση για ανανέωση συμβολαίου', meeting: 'π.χ. Παρουσίαση λύσης', email: 'Θέμα email', task: 'Τι πρέπει να γίνει;', deadline: 'π.χ. Υποβολή προσφοράς' };
        $$('[data-composer-tab]', form).forEach((b) => b.addEventListener('click', () => {
            $$('[data-composer-tab]', form).forEach((x) => x.classList.toggle('active', x === b));
            const t = b.dataset.composerTab;
            typeInput.value = t;
            sched.hidden = t === 'note';
            label.textContent = labels[t];
            subject.placeholder = placeholders[t];
            subject.focus();
        }));
    });

    // ------------------------------------------------ AJAX toggle (ολοκλήρωση δραστηριότητας)
    document.addEventListener('submit', async (e) => {
        const form = e.target.closest('[data-ajax-toggle]');
        if (!form) return;
        e.preventDefault();
        const btn = $('button', form);
        btn.disabled = true;
        try {
            const res = await api(form.action, { method: 'POST', body: new FormData(form) });
            btn.classList.toggle('on', res.done);
            form.closest('.activity-item')?.classList.toggle('is-done', res.done);
            toast(res.message, 'success');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    });

    // ------------------------------------------------ bulk bar με δυναμικά πεδία
    $$('[data-bulk-switch]').forEach((sel) => {
        const bar = sel.closest('[data-bulk-bar]') || document;
        const sync = () => $$('[data-bulk-when]', bar).forEach((el) => { el.hidden = el.dataset.bulkWhen !== sel.value; });
        sel.addEventListener('change', sync);
        sync();
    });

    // ------------------------------------------------ range output
    $$('[data-range]').forEach((r) => {
        const out = $(`[data-range-out="${r.id}"]`);
        r.addEventListener('input', () => { if (out) out.textContent = r.value; });
    });

    // ------------------------------------------------ dropzone
    $$('[data-dropzone]').forEach((z) => {
        const input = $('input[type=file]', z);
        const name = $('[data-dropzone-name]', z);
        ['dragenter', 'dragover'].forEach((ev) => z.addEventListener(ev, () => z.classList.add('over')));
        ['dragleave', 'drop'].forEach((ev) => z.addEventListener(ev, () => z.classList.remove('over')));
        input.addEventListener('change', () => { if (input.files[0] && name) name.textContent = input.files[0].name + ' · ' + Math.round(input.files[0].size / 1024) + ' KB'; });
    });

    // ------------------------------------------------ ελληνική μορφή αριθμών σε inputs (data-money)
    $$('input[data-money]').forEach((inp) => {
        inp.addEventListener('blur', () => {
            const v = inp.value.trim();
            if (!v) return;
            const n = v.includes(',') ? parseFloat(v.replace(/\./g, '').replace(',', '.')) : parseFloat(v);
            if (!isNaN(n)) inp.value = n.toLocaleString('el-GR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        });
    });
})();
