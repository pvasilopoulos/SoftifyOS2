/* =====================================================================
   SoftifyOS — client
   ===================================================================== */
(() => {
    'use strict';

    const APP = window.APP || { base: '', csrf: '', nav: [], toasts: [] };
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

    // ------------------------------------------------------------- fetch helper
    async function api(url, { method = 'GET', body } = {}) {
        const opts = {
            method,
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': APP.csrf },
            credentials: 'same-origin',
        };
        if (body) {
            opts.body = body instanceof FormData ? body : new URLSearchParams(body);
        }
        const res = await fetch(url, opts);
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || 'Σφάλμα επικοινωνίας');
        return data;
    }

    // ------------------------------------------------------------- toasts
    const toastIcons = { success: '✓', error: '✕', warning: '!', info: 'i' };
    function toast(message, type = 'info', timeout = 4500) {
        const box = $('#toasts');
        if (!box) return;
        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.setAttribute('role', 'status');
        el.innerHTML = `<strong>${toastIcons[type] || ''}</strong><div>${esc(message)}</div><button aria-label="Κλείσιμο">×</button>`;
        const close = () => { el.classList.add('hide'); setTimeout(() => el.remove(), 250); };
        el.querySelector('button').addEventListener('click', close);
        box.appendChild(el);
        if (timeout) setTimeout(close, timeout);
    }
    window.toast = toast;
    window.confirmDialog = (text) => confirmDialog(text);
    (APP.toasts || []).forEach((t, i) => setTimeout(() => toast(t.message, t.type), i * 150));

    // ------------------------------------------------------------- theme
    $$('[data-theme-toggle]').forEach((btn) => btn.addEventListener('click', () => {
        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        localStorage.setItem('theme', next);
        // Συνδεδεμένος χρήστης: η επιλογή αποθηκεύεται στις προτιμήσεις του (όλες οι συσκευές)
        if (APP.themeMode !== undefined) {
            document.documentElement.dataset.themeMode = next;
            api(`${APP.base}/preferences/theme`, { method: 'POST', body: { theme: next } }).catch(() => {});
        }
    }));

    // ------------------------------------------------------------- sidebar (mobile)
    $$('[data-sidebar-toggle]').forEach((b) => b.addEventListener('click', () => document.body.classList.toggle('sidebar-open')));
    $$('[data-sidebar-close]').forEach((b) => b.addEventListener('click', () => document.body.classList.remove('sidebar-open')));

    // ------------------------------------------------------------- dropdowns
    document.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-dropdown-toggle]');
        $$('[data-dropdown].open').forEach((d) => { if (!toggle || d !== toggle.closest('[data-dropdown]')) d.classList.remove('open'); });
        if (toggle) toggle.closest('[data-dropdown]').classList.toggle('open');
    });

    // ------------------------------------------------------------- confirm modal
    const modal = $('#confirm-modal');
    function confirmDialog(text) {
        if (!modal) return Promise.resolve(window.confirm(text));
        return new Promise((resolve) => {
            $('[data-confirm-text]', modal).textContent = text;
            modal.hidden = false;
            const ok = $('[data-confirm-ok]', modal);
            const cancel = $('[data-confirm-cancel]', modal);
            ok.focus();
            const done = (v) => {
                modal.hidden = true;
                ok.removeEventListener('click', onOk);
                cancel.removeEventListener('click', onCancel);
                document.removeEventListener('keydown', onKey);
                resolve(v);
            };
            const onOk = () => done(true);
            const onCancel = () => done(false);
            const onKey = (e) => { if (e.key === 'Escape') done(false); };
            ok.addEventListener('click', onOk);
            cancel.addEventListener('click', onCancel);
            document.addEventListener('keydown', onKey);
        });
    }

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        const submitter = e.submitter;
        const msg = submitter?.dataset.confirm || form.dataset.confirm;
        if (!msg || form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }
        e.preventDefault();
        if (await confirmDialog(msg)) {
            form.dataset.confirmed = '1';
            form.requestSubmit(submitter || undefined);
        }
    });

    // ------------------------------------------------------------- generic modals
    $$('[data-modal-open]').forEach((b) => b.addEventListener('click', () => {
        const m = $(b.dataset.modalOpen);
        if (m) { m.hidden = false; $('input:not([type=hidden])', m)?.focus(); }
    }));
    $$('.modal').forEach((m) => {
        m.addEventListener('click', (e) => { if (e.target === m || e.target.closest('[data-modal-close]')) m.hidden = true; });
    });
    $$('[data-auto-open]').forEach((el) => { const m = $(el.dataset.autoOpen); if (m) m.hidden = false; });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') $$('.modal:not(#confirm-modal)').forEach((m) => { m.hidden = true; });
    });

    // ------------------------------------------------------------- tabs (με hash)
    $$('[data-tabs]').forEach((tabs) => {
        const buttons = $$('[data-tab]', tabs);
        const activate = (name, push) => {
            const btn = buttons.find((b) => b.dataset.tab === name) || buttons[0];
            buttons.forEach((b) => b.classList.toggle('active', b === btn));
            $$('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== btn.dataset.tab; });
            if (push) history.replaceState(null, '', '#' + btn.dataset.tab);
        };
        buttons.forEach((b) => b.addEventListener('click', () => activate(b.dataset.tab, true)));
        activate(location.hash.slice(1), false);
        window.addEventListener('hashchange', () => activate(location.hash.slice(1), false));
    });

    // ------------------------------------------------------------- filters
    $$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
    $$('[data-autosubmit-delay]').forEach((el) => {
        el.addEventListener('input', debounce(() => el.form.submit(), 500));
        if (el.value) { el.focus(); el.setSelectionRange(el.value.length, el.value.length); }
    });

    function filterRows(input) {
        const target = $(input.dataset.filterRows);
        if (!target) return;
        const q = input.value.trim().toLowerCase();
        $$('tbody', target).forEach((tb) => {
            let visible = 0;
            $$('tr[data-filter-text]', tb).forEach((tr) => {
                const show = !q || tr.dataset.filterText.toLowerCase().includes(q);
                tr.hidden = !show;
                if (show) visible++;
            });
            const group = $('.group-row', tb);
            if (group) group.hidden = visible === 0;
        });
    }
    $$('[data-filter-rows]').forEach((input) => {
        input.addEventListener('input', () => filterRows(input));
        if (input.value) filterRows(input);
    });

    $$('[data-filter-list]').forEach((input) => input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        $$(input.dataset.filterList).forEach((el) => { el.hidden = q && !el.dataset.filterText.toLowerCase().includes(q); });
        $$('.perm-group').forEach((g) => { g.hidden = !$$('.perm-item', g).some((i) => !i.hidden); });
    }));

    // ------------------------------------------------------------- bulk selection
    const checkAll = $('[data-check-all]');
    const bulkBar = $('[data-bulk-bar]');
    const updateBulk = () => {
        const items = $$('[data-check-item]');
        const n = items.filter((i) => i.checked).length;
        if (bulkBar) { bulkBar.hidden = n === 0; $('[data-bulk-count]', bulkBar).textContent = n; }
        if (checkAll) { checkAll.checked = n > 0 && n === items.length; checkAll.indeterminate = n > 0 && n < items.length; }
        items.forEach((i) => i.closest('tr')?.classList.toggle('row-selected', i.checked));
    };
    checkAll?.addEventListener('change', () => { $$('[data-check-item]').forEach((i) => { i.checked = checkAll.checked; }); updateBulk(); });
    $$('[data-check-item]').forEach((i) => i.addEventListener('change', updateBulk));
    const bulkAction = $('[data-bulk-action]');
    bulkAction?.addEventListener('change', () => {
        $('[data-bulk-role]').hidden = !['assign_role', 'remove_role'].includes(bulkAction.value);
    });

    // ------------------------------------------------------------- permission matrix
    const matrix = $('[data-matrix]');
    matrix?.addEventListener('click', async (e) => {
        const cell = e.target.closest('.cell');
        if (!cell || cell.disabled || cell.classList.contains('busy')) return;
        const granted = !cell.classList.contains('on');
        cell.classList.add('busy');
        try {
            const res = await api(matrix.dataset.url, {
                method: 'POST',
                body: { role_id: cell.dataset.role, permission_id: cell.dataset.perm, granted: granted ? '1' : '0', _token: APP.csrf },
            });
            cell.classList.toggle('on', granted);
            if (granted) cell.classList.remove('inherited');
            toast(res.message, 'success', 2500);
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            cell.classList.remove('busy');
        }
    });

    // ------------------------------------------------------------- role form helpers
    $$('.perm-group').forEach((group) => {
        const toggle = $('[data-group-toggle]', group);
        const boxes = () => $$('.perm-item input[type=checkbox]:not(:disabled)', group);
        const sync = () => {
            const b = boxes(), n = b.filter((x) => x.checked).length;
            if (toggle) { toggle.checked = b.length > 0 && n === b.length; toggle.indeterminate = n > 0 && n < b.length; }
            updateCounter();
        };
        toggle?.addEventListener('change', () => { boxes().forEach((x) => { x.checked = toggle.checked; }); sync(); });
        boxes().forEach((x) => x.addEventListener('change', sync));
        sync();
    });
    function updateCounter() {
        const el = $('[data-perm-counter]');
        if (!el) return;
        const all = $$('.perm-item input[type=checkbox]');
        el.textContent = `${all.filter((x) => x.checked).length} από ${all.length} επιλεγμένα`;
    }
    updateCounter();

    const slugSource = $('[data-slug-source]');
    const slugTarget = $('[data-slug-target]');
    if (slugSource && slugTarget) {
        const gr = { α: 'a', β: 'v', γ: 'g', δ: 'd', ε: 'e', ζ: 'z', η: 'i', θ: 'th', ι: 'i', κ: 'k', λ: 'l', μ: 'm', ν: 'n', ξ: 'x', ο: 'o', π: 'p', ρ: 'r', σ: 's', ς: 's', τ: 't', υ: 'y', φ: 'f', χ: 'ch', ψ: 'ps', ω: 'o' };
        let touched = slugTarget.value !== '';
        slugTarget.addEventListener('input', () => { touched = true; });
        slugSource.addEventListener('input', () => {
            if (touched) return;
            slugTarget.value = slugSource.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
                .replace(/[α-ω]/g, (c) => gr[c] || '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/^(\d)/, 'r_$1');
        });
    }

    $$('[data-color-presets]').forEach((box) => {
        const input = $(box.dataset.colorPresets);
        $$('[data-color]', box).forEach((b) => b.addEventListener('click', () => { input.value = b.dataset.color; }));
    });

    $$('[data-effect-select]').forEach((sel) => sel.addEventListener('change', () => {
        sel.className = sel.className.replace(/effect-\w+/, '') + ' effect-' + sel.value;
    }));

    // ------------------------------------------------------------- passwords
    $$('[data-password-toggle]').forEach((b) => b.addEventListener('click', () => {
        const input = document.getElementById(b.dataset.passwordToggle);
        input.type = input.type === 'password' ? 'text' : 'password';
    }));

    function strength(pw) {
        let s = 0;
        if (pw.length >= 8) s++;
        if (pw.length >= 12) s++;
        if (/[a-zα-ω]/.test(pw) && /[A-ZΑ-Ω]/.test(pw)) s++;
        if (/\d/.test(pw)) s++;
        if (/[^\w\s]/.test(pw)) s++;
        return Math.min(s, 4);
    }
    const strengthColors = ['#ef4444', '#f97316', '#eab308', '#22c55e', '#10b981'];
    $$('[data-strength]').forEach((input) => {
        const bar = input.closest('.field')?.querySelector('.strength span');
        if (!bar) return;
        input.addEventListener('input', () => {
            const s = input.value ? strength(input.value) : -1;
            bar.style.width = s < 0 ? '0' : ((s + 1) * 20) + '%';
            bar.style.background = strengthColors[Math.max(0, s)];
        });
    });

    $$('[data-generate-password]').forEach((b) => b.addEventListener('click', () => {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*?';
        const arr = new Uint32Array(16);
        crypto.getRandomValues(arr);
        let pw = Array.from(arr, (n) => chars[n % chars.length]).join('');
        pw = pw.slice(0, 12) + 'Ka7!'; // πάντα κεφαλαίο, πεζό, αριθμός και σύμβολο
        const input = b.closest('.input-group').querySelector('input');
        const confirmInput = document.getElementById('password_confirmation');
        input.value = pw;
        input.type = 'text';
        if (confirmInput) confirmInput.value = pw;
        input.dispatchEvent(new Event('input'));
        navigator.clipboard?.writeText(pw).then(() => toast('Ο κωδικός αντιγράφηκε στο πρόχειρο', 'success', 2500));
    }));

    // ------------------------------------------------------------- copy
    $$('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(b.dataset.copy);
            toast('Αντιγράφηκε!', 'success', 2000);
        } catch {
            toast('Η αντιγραφή απέτυχε', 'error');
        }
    }));

    // ------------------------------------------------------------- expandable rows
    $$('[data-toggle-next]').forEach((b) => b.addEventListener('click', () => {
        const row = b.closest('tr').nextElementSibling;
        if (row) { row.hidden = !row.hidden; b.style.transform = row.hidden ? '' : 'rotate(180deg)'; }
    }));

    // ------------------------------------------------------------- counters animation
    $$('[data-count]').forEach((el) => {
        const target = parseInt(el.dataset.count, 10) || 0;
        if (target < 2) return;
        const start = performance.now(), dur = 700;
        const step = (t) => {
            const p = Math.min(1, (t - start) / dur);
            el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('el-GR');
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    });

    // ------------------------------------------------------------- chart (stacked bars, SVG)
    $$('[data-chart]').forEach((el) => {
        const data = JSON.parse(el.dataset.chart || '[]');
        if (!data.length) return;
        const W = 700, H = 240, padL = 30, padB = 26, padT = 10;
        const max = Math.max(4, ...data.map((d) => d.ok + d.fail));
        const nice = Math.ceil(max / 4) * 4;
        const bw = (W - padL) / data.length;
        const y = (v) => H - padB - (v / nice) * (H - padB - padT);
        let svg = `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none">`;
        for (let i = 0; i <= 4; i++) {
            const v = (nice / 4) * i;
            svg += `<line class="grid-line" x1="${padL}" x2="${W}" y1="${y(v)}" y2="${y(v)}"/>`;
            svg += `<text class="axis-label" x="${padL - 6}" y="${y(v) + 3}" text-anchor="end">${v}</text>`;
        }
        data.forEach((d, i) => {
            const x = padL + i * bw + bw * 0.2, w = bw * 0.6;
            const hOk = (H - padB) - y(d.ok), hFail = y(d.ok) - y(d.ok + d.fail);
            svg += `<g data-i="${i}">`;
            svg += `<rect x="${padL + i * bw}" y="${padT}" width="${bw}" height="${H - padB - padT}" fill="transparent"/>`;
            svg += `<rect class="bar-ok" x="${x}" y="${y(d.ok)}" width="${w}" height="${Math.max(0, hOk)}" rx="3"/>`;
            if (d.fail) svg += `<rect class="bar-fail" x="${x}" y="${y(d.ok + d.fail)}" width="${w}" height="${Math.max(0, hFail)}" rx="3"/>`;
            if (i % 2 === 0 || data.length < 10) svg += `<text class="axis-label" x="${x + w / 2}" y="${H - 8}" text-anchor="middle">${esc(d.label.split(' ')[1] || d.label)}</text>`;
            svg += '</g>';
        });
        el.innerHTML = svg + '</svg>';
        const tip = document.createElement('div');
        tip.className = 'chart-tip';
        tip.hidden = true;
        el.appendChild(tip);
        $$('g[data-i]', el).forEach((g) => {
            g.addEventListener('mouseenter', () => {
                const d = data[g.dataset.i];
                tip.innerHTML = `<strong>${esc(d.label)}</strong><br>✓ ${d.ok} επιτυχείς · ✕ ${d.fail} αποτυχ.`;
                const r = g.getBoundingClientRect(), pr = el.getBoundingClientRect();
                tip.style.left = (r.left - pr.left + r.width / 2) + 'px';
                tip.style.top = '20px';
                tip.hidden = false;
            });
            g.addEventListener('mouseleave', () => { tip.hidden = true; });
        });
    });

    // ------------------------------------------------------------- command palette (Ctrl+K)
    const palette = $('#palette');
    if (palette) {
        const input = $('[data-palette-input]', palette);
        const results = $('[data-palette-results]', palette);
        let items = [], active = 0, seq = 0;

        const render = () => {
            if (!items.length) { results.innerHTML = '<div class="palette-empty">Κανένα αποτέλεσμα</div>'; return; }
            results.innerHTML = items.map((it, i) => `
                <a class="palette-item${i === active ? ' active' : ''}" href="${esc(it.url)}" data-i="${i}">
                    <span class="p-type">${esc(it.type)}</span>
                    <span class="p-main"><strong>${esc(it.title)}</strong><small>${esc(it.subtitle || '')}</small></span>
                </a>`).join('');
            results.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
        };
        const search = debounce(async (q) => {
            const my = ++seq;
            const local = APP.nav.filter((n) => !q || (n.title + ' ' + n.subtitle).toLowerCase().includes(q.toLowerCase()));
            items = local;
            active = 0;
            render();
            if (q.length >= 2) {
                try {
                    const res = await api(APP.base + '/api/v1/search?q=' + encodeURIComponent(q));
                    if (my === seq) { items = [...local, ...res.data]; render(); }
                } catch { /* ignore */ }
            }
        }, 180);

        const open = () => { palette.hidden = false; input.value = ''; search(''); input.focus(); };
        const close = () => { palette.hidden = true; };

        $$('[data-palette-open]').forEach((b) => b.addEventListener('click', open));
        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); palette.hidden ? open() : close(); }
            if (palette.hidden) return;
            if (e.key === 'Escape') close();
            if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(items.length - 1, active + 1); render(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(0, active - 1); render(); }
            if (e.key === 'Enter' && items[active]) { e.preventDefault(); location.href = items[active].url; }
        });
        input.addEventListener('input', () => search(input.value.trim()));
        palette.addEventListener('click', (e) => { if (e.target === palette) close(); });
        results.addEventListener('mousemove', (e) => {
            const a = e.target.closest('[data-i]');
            if (a && +a.dataset.i !== active) { active = +a.dataset.i; $$('.palette-item', results).forEach((x, i) => x.classList.toggle('active', i === active)); }
        });
    }
})();
