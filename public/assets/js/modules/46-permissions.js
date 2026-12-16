/* Πίνακας δικαιωμάτων: φίλτρα, ομάδες που κλείνουν, κάλυψη ανά ρόλο */
(() => {
    const root = document.querySelector('[data-pm]');
    if (!root) return;

    const KEY = 'softify.permissions.filters';
    const table = root.querySelector('#matrix');
    const q = root.querySelector('[data-pm-q]');
    const action = root.querySelector('[data-pm-action]');
    const state = root.querySelector('[data-pm-state]');
    const roleBoxes = [...root.querySelectorAll('[data-pm-role]')];
    const mods = [...root.querySelectorAll('[data-pm-mod]')];
    const rows = [...table.querySelectorAll('tr.pm-perm')];
    const count = root.querySelector('[data-pm-count]');
    const resets = [...root.querySelectorAll('[data-pm-reset]')];
    const empty = table.querySelector('[data-pm-empty]');
    let mod = '';
    let folded = new Set();

    // ---------------------------------------------------------------- κατάσταση
    const save = () => {
        try {
            localStorage.setItem(KEY, JSON.stringify({
                q: q.value, action: action.value, state: state.value, mod,
                hidden: roleBoxes.filter((b) => !b.checked).map((b) => b.value),
                folded: [...folded],
            }));
        } catch (e) { /* ιδιωτική περιήγηση */ }
    };
    const load = () => {
        let s = {};
        try { s = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) { s = {}; }
        if (!q.value && s.q) q.value = s.q;
        if (s.action) action.value = s.action;
        if (s.state) state.value = s.state;
        if (s.mod && mods.some((m) => m.dataset.pmMod === s.mod)) mod = s.mod;
        (s.hidden || []).forEach((id) => { const b = roleBoxes.find((x) => x.value === String(id)); if (b) b.checked = false; });
        folded = new Set(s.folded || []);
    };

    const visibleRoles = () => roleBoxes.filter((b) => b.checked).map((b) => b.value);

    // ---------------------------------------------------------------- στήλες ρόλων
    const applyRoles = () => {
        const vis = new Set(visibleRoles());
        table.querySelectorAll('[data-role-col]').forEach((el) => { el.hidden = !vis.has(el.dataset.roleCol); });
        const label = root.querySelector('[data-pm-roles-label]');
        label.textContent = vis.size === roleBoxes.length ? 'Όλοι οι ρόλοι'
            : vis.size === 0 ? 'Κανένας ρόλος'
            : vis.size === 1 ? roleBoxes.find((b) => b.checked).closest('label').querySelector('.role-chip').textContent
            : `${vis.size} από ${roleBoxes.length} ρόλους`;
    };

    // ---------------------------------------------------------------- φίλτρα γραμμών
    const matches = (tr, vis) => {
        const text = q.value.trim().toLowerCase();
        if (text && !text.split(/\s+/).every((w) => tr.dataset.filterText.includes(w))) return false;
        if (mod && tr.closest('tbody').dataset.module !== mod) return false;
        if (action.value && tr.dataset.action !== action.value) return false;
        const cells = [...tr.querySelectorAll('.cell')].filter((c) => vis.has(c.dataset.role));
        switch (state.value) {
            case 'granted': return cells.some((c) => c.classList.contains('on') || c.classList.contains('inherited'));
            case 'direct': return cells.some((c) => c.classList.contains('on'));
            case 'missing': return !cells.some((c) => c.classList.contains('on') || c.classList.contains('inherited'));
            case 'overrides': return Number(tr.dataset.overrides) > 0;
            case 'custom': return tr.dataset.system === '0';
            default: return true;
        }
    };

    const filtered = () => Boolean(q.value.trim() || action.value || state.value || mod || roleBoxes.some((b) => !b.checked));

    const apply = () => {
        const vis = new Set(visibleRoles());
        const searching = Boolean(q.value.trim() || action.value || state.value);
        let shown = 0;
        const perRes = {};
        const perMod = {};
        rows.forEach((tr) => {
            const ok = matches(tr, vis);
            tr.dataset.match = ok ? '1' : '0';
            if (ok) {
                shown++;
                perRes[tr.dataset.res] = (perRes[tr.dataset.res] || 0) + 1;
                const m = tr.closest('tbody').dataset.module;
                perMod[m] = (perMod[m] || 0) + 1;
            }
        });

        table.querySelectorAll('tbody.pm-mod-body').forEach((tb) => {
            const m = tb.dataset.module;
            const n = perMod[m] || 0;
            tb.hidden = n === 0;
            const modClosed = !searching && folded.has(m);
            const head = tb.querySelector('.pm-mod-row');
            head.querySelector('[data-pm-toggle]').setAttribute('aria-expanded', String(!modClosed));
            head.querySelector('[data-pm-n]').textContent = n;
            tb.querySelectorAll('.pm-res-row').forEach((rr) => {
                const r = rr.dataset.pmRes;
                const rn = perRes[r] || 0;
                rr.hidden = modClosed || rn === 0;
                const resClosed = !searching && folded.has(r);
                rr.querySelector('[data-pm-toggle]').setAttribute('aria-expanded', String(!resClosed));
                rr.querySelector('[data-pm-n]').textContent = rn;
            });
            tb.querySelectorAll('tr.pm-perm').forEach((tr) => {
                tr.hidden = tr.dataset.match !== '1' || modClosed || (!searching && folded.has(tr.dataset.res));
            });
        });

        empty.hidden = shown > 0;
        count.textContent = shown === rows.length ? `${rows.length} δικαιώματα` : `${shown} από ${rows.length} δικαιώματα`;
        resets.forEach((b) => { if (b.closest('[data-pm-empty]') === null) b.hidden = !filtered(); });
        mods.forEach((m) => m.classList.toggle('active', m.dataset.pmMod === mod));
        coverage();
        save();
    };

    // ---------------------------------------------------------------- κάλυψη ομάδων (x/y)
    const coverage = () => {
        const groups = [
            ...[...table.querySelectorAll('.pm-mod-row')].map((row) => [row, row.closest('tbody').querySelectorAll('tr.pm-perm')]),
            ...[...table.querySelectorAll('.pm-res-row')].map((row) => [row, table.querySelectorAll(`tr.pm-perm[data-res="${CSS.escape(row.dataset.pmRes)}"]`)]),
        ];
        groups.forEach(([row, perms]) => {
            const list = [...perms].filter((tr) => tr.dataset.match === '1');
            row.querySelectorAll('[data-cov-role]').forEach((td) => {
                const rid = td.dataset.covRole;
                let have = 0;
                list.forEach((tr) => {
                    const c = tr.querySelector(`.cell[data-role="${rid}"]`);
                    if (c && (c.classList.contains('on') || c.classList.contains('inherited'))) have++;
                });
                const total = list.length;
                td.innerHTML = total ? `<span class="pm-cov-badge ${have === total ? 'full' : have === 0 ? 'none' : 'part'}" title="${have} από ${total} δικαιώματα">${have}/${total}</span>` : '';
            });
        });
    };

    // ---------------------------------------------------------------- συμβάντα
    let t;
    q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(apply, 120); });
    action.addEventListener('change', apply);
    state.addEventListener('change', apply);
    roleBoxes.forEach((b) => b.addEventListener('change', () => { applyRoles(); apply(); }));
    root.querySelectorAll('[data-pm-roles]').forEach((btn) => btn.addEventListener('click', () => {
        roleBoxes.forEach((b) => { b.checked = btn.dataset.pmRoles === 'all'; });
        applyRoles(); apply();
    }));
    mods.forEach((m) => m.addEventListener('click', () => { mod = m.dataset.pmMod; apply(); }));
    resets.forEach((b) => b.addEventListener('click', () => {
        q.value = ''; action.value = ''; state.value = ''; mod = '';
        roleBoxes.forEach((x) => { x.checked = true; });
        applyRoles(); apply();
    }));
    root.querySelectorAll('[data-pm-fold]').forEach((b) => b.addEventListener('click', () => {
        folded = new Set();
        if (b.dataset.pmFold === 'close') {
            table.querySelectorAll('.pm-mod-row').forEach((r) => folded.add(r.dataset.pmGroup));
        }
        apply();
    }));
    table.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-pm-toggle]');
        if (!btn) return;
        const row = btn.closest('tr');
        const key = row.dataset.pmGroup || row.dataset.pmRes;
        if (folded.has(key)) folded.delete(key); else folded.add(key);
        apply();
    });

    // Μετά από αλλαγή κελιού (app.js): ενημέρωση κάλυψης και φίλτρου κατάστασης
    let tc;
    new MutationObserver(() => { clearTimeout(tc); tc = setTimeout(coverage, 60); })
        .observe(table, { subtree: true, attributes: true, attributeFilter: ['class'] });

    load();
    applyRoles();
    apply();
})();
