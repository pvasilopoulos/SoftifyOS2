/* Menu builder (/crm/menu): ομάδες, σειρά, ονόματα, εικονίδια, κρυμμένα, δικοί σας σύνδεσμοι, προεπισκόπηση */
(function () {
    const form = document.querySelector('[data-menu-builder]');
    const bootEl = document.getElementById('mb-boot');
    if (!form || !bootEl) return;

    const boot = JSON.parse(bootEl.textContent || '{}');
    const catalog = boot.catalog || {};
    const sections = boot.sections || {};
    const readonly = !!boot.readonly;
    const $ = (sel, root = form) => root.querySelector(sel);
    const groupsEl = $('[data-mb-groups]');
    const hiddenEl = $('[data-mb-hidden]');
    const previewEl = $('[data-mb-preview]');
    const output = $('[data-mb-output]');

    // Εικονίδια από το <template> του server
    const iconTpl = document.getElementById('mb-icon-set');
    const iconHtml = {};
    if (iconTpl) iconTpl.content.querySelectorAll('[data-icon]').forEach((s) => { iconHtml[s.dataset.icon] = s.innerHTML; });
    const ico = (name) => iconHtml[name] || iconHtml.grid || '';
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const uid = () => Math.random().toString(36).slice(2, 10).replace(/[^a-z0-9]/g, 'x');

    // ------------------------------------------------------------ κατάσταση
    let state = normalize(boot.config || { groups: [], hidden: [] });
    const history = [];
    let dirty = false;
    let filter = '';
    let collapsed = new Set();

    function normalize(cfg) {
        const groups = (cfg.groups || []).map((g) => ({
            id: g.id || uid(), label: g.label || 'Ομάδα', icon: g.icon || 'grid',
            items: (g.items || []).filter((it) => it.type === 'link' || catalog[it.key]).map((it) => ({ ...it })),
        }));
        return { groups };
    }
    const placed = () => new Set(state.groups.flatMap((g) => g.items.filter((i) => i.type !== 'link').map((i) => i.key)));
    const hiddenKeys = () => { const p = placed(); return Object.keys(catalog).filter((k) => !p.has(k)); };

    function snapshot() {
        history.push(JSON.stringify(state));
        if (history.length > 50) history.shift();
    }
    function change(fn, rerender = true) {
        snapshot();
        fn();
        dirty = true;
        if (rerender) render(); else { renderPreview(); renderHidden(); sync(); }
    }

    // ------------------------------------------------------------ απόδοση
    function itemLabel(it) {
        if (it.type === 'link') return it.label;
        return it.label || catalog[it.key]?.label || it.key;
    }
    function itemIcon(it) {
        return it.icon || (it.type === 'link' ? 'link' : catalog[it.key]?.icon) || 'grid';
    }

    function render() {
        groupsEl.innerHTML = '';
        if (!state.groups.length) {
            groupsEl.innerHTML = '<div class="mb-empty muted">Δεν υπάρχουν ομάδες. Προσθέστε μία ή φορτώστε την προεπιλογή.</div>';
        }
        state.groups.forEach((g, gi) => groupsEl.appendChild(groupEl(g, gi)));
        renderHidden();
        renderPreview();
        applyFilter();
        sync();
    }

    function btn(action, icon, title, extra = '') {
        return `<button type="button" class="mb-icon-btn" data-act="${action}" title="${esc(title)}" aria-label="${esc(title)}" ${readonly ? 'disabled' : ''} ${extra}>${icon}</button>`;
    }

    function groupEl(g, gi) {
        const el = document.createElement('div');
        el.className = 'mb-group' + (collapsed.has(g.id) ? ' is-collapsed' : '');
        el.dataset.gi = gi;
        el.innerHTML = `
            <div class="mb-group-head" ${readonly ? '' : 'draggable="true"'} data-drag-group>
                <span class="mb-handle" title="Σύρετε για αλλαγή σειράς">${ico('drag')}</span>
                <button type="button" class="mb-ico-pick" data-act="g-icon" title="Εικονίδιο ομάδας" ${readonly ? 'disabled' : ''}>${ico(g.icon)}</button>
                <input class="input mb-label" value="${esc(g.label)}" maxlength="40" data-g-label aria-label="Όνομα ομάδας" ${readonly ? 'disabled' : ''}>
                <span class="count">${g.items.length}</span>
                <span class="mb-actions">
                    ${btn('g-up', '↑', 'Πάνω')}${btn('g-down', '↓', 'Κάτω')}
                    ${btn('g-del', ico('trash'), 'Διαγραφή ομάδας (τα στοιχεία πάνε στα κρυμμένα)')}
                    <button type="button" class="mb-icon-btn mb-collapse" data-act="g-toggle" title="Σύμπτυξη">${ico('chevron')}</button>
                </span>
            </div>
            <ul class="mb-items" data-drop-gi="${gi}"></ul>`;
        const ul = el.querySelector('.mb-items');
        g.items.forEach((it, ii) => ul.appendChild(itemEl(it, gi, ii)));
        if (!g.items.length) ul.innerHTML = '<li class="mb-drop-hint muted small">Σύρετε στοιχεία εδώ</li>';
        return el;
    }

    function itemEl(it, gi, ii) {
        const li = document.createElement('li');
        const c = it.type === 'link' ? null : catalog[it.key];
        li.className = 'mb-item' + (it.type === 'link' ? ' is-link' : '') + (c && !c.allowed ? ' is-denied' : '');
        li.dataset.gi = gi;
        li.dataset.ii = ii;
        li.dataset.search = (itemLabel(it) + ' ' + (c ? c.label + ' ' + c.href + ' ' + c.section : it.url)).toLowerCase();
        if (!readonly) li.draggable = true;
        li.tabIndex = 0;
        const meta = it.type === 'link'
            ? `<input class="input mb-url" value="${esc(it.url)}" maxlength="500" data-i-url placeholder="/crm/… ή https://…" ${readonly ? 'disabled' : ''}>
               <label class="mb-blank small" title="Άνοιγμα σε νέα καρτέλα"><input type="checkbox" data-i-blank ${it.blank ? 'checked' : ''} ${readonly ? 'disabled' : ''}> νέα καρτέλα</label>`
            : `<span class="mb-meta small muted">${esc(c.href)}${c.extra ? ' · <span class="mb-tag">ρυθμίσεις</span>' : ''}${c.perm ? ' · ' + ico('lock') + ' ' + esc(c.perm) : ''}</span>`;
        li.innerHTML = `
            <span class="mb-handle">${ico('drag')}</span>
            <button type="button" class="mb-ico-pick" data-act="i-icon" title="Εικονίδιο" ${readonly ? 'disabled' : ''}>${ico(itemIcon(it))}</button>
            <div class="mb-item-main">
                <input class="input mb-label" value="${esc(it.type === 'link' ? it.label : (it.label || ''))}" placeholder="${esc(c ? c.label : 'Όνομα συνδέσμου')}" maxlength="60" data-i-label aria-label="Όνομα" ${readonly ? 'disabled' : ''}>
                ${meta}
            </div>
            <span class="mb-actions">
                ${btn('i-up', '↑', 'Πάνω')}${btn('i-down', '↓', 'Κάτω')}
                ${it.type === 'link' ? btn('i-del', ico('trash'), 'Διαγραφή συνδέσμου') : btn('i-hide', ico('eye'), 'Απόκρυψη')}
            </span>`;
        return li;
    }

    function renderHidden() {
        const keys = hiddenKeys();
        $('[data-mb-hidden-count]').textContent = keys.length;
        if (!keys.length) {
            hiddenEl.innerHTML = '<li class="muted small">Όλες οι σελίδες είναι στο μενού.</li>';
            return;
        }
        // Ομαδοποίηση ανά ενότητα της εφαρμογής
        const bySection = {};
        keys.forEach((k) => { (bySection[catalog[k].section] ||= []).push(k); });
        const opts = state.groups.map((g, gi) => `<option value="${gi}">${esc(g.label)}</option>`).join('');
        hiddenEl.innerHTML = Object.entries(bySection).map(([sec, ks]) => `
            <li class="mb-hidden-sec">${esc(sec)}</li>
            ${ks.map((k) => `<li class="mb-hidden-item${catalog[k].allowed ? '' : ' is-denied'}" data-key="${esc(k)}" ${readonly ? '' : 'draggable="true"'}>
                <span class="mb-hidden-ico">${ico(catalog[k].icon)}</span>
                <span class="mb-hidden-label">${esc(catalog[k].label)}</span>
                ${readonly || !state.groups.length ? '' : `<select class="input input-sm" data-add-to aria-label="Ομάδα">${opts}</select>
                <button type="button" class="mb-icon-btn" data-act="h-add" title="Προσθήκη στο μενού">${ico('plus')}</button>`}
            </li>`).join('')}`).join('');
    }

    function renderPreview() {
        const permOnly = $('[data-mb-perm-preview]')?.checked || !!boot.readonly || !$('[data-mb-perm-preview]');
        previewEl.innerHTML = state.groups.map((g) => {
            const items = g.items.filter((it) => it.type === 'link' || !permOnly || catalog[it.key]?.allowed);
            if (!items.length) return '';
            return `<div class="mb-pv-group"><div class="mb-pv-head">${ico(g.icon)}<span>${esc(g.label)}</span><span class="count">${items.length}</span></div>
                ${items.map((it) => `<div class="mb-pv-link">${ico(itemIcon(it))}<span>${esc(itemLabel(it))}</span>${it.type === 'link' && it.blank ? ico('external') : ''}</div>`).join('')}</div>`;
        }).join('') || '<p class="muted small">Κενό μενού.</p>';
    }

    function applyFilter() {
        const q = filter.trim().toLowerCase();
        groupsEl.querySelectorAll('.mb-item').forEach((li) => { li.hidden = q !== '' && !li.dataset.search.includes(q); });
        groupsEl.querySelectorAll('.mb-group').forEach((g) => g.classList.toggle('is-filtered-open', q !== ''));
    }

    function sync() {
        const p = placed();
        const out = {
            groups: state.groups.map((g) => ({
                id: g.id, label: g.label, icon: g.icon,
                items: g.items.map((it) => it.type === 'link'
                    ? { type: 'link', id: it.id, label: it.label, icon: it.icon || 'link', url: it.url, blank: !!it.blank }
                    : Object.fromEntries(Object.entries({ key: it.key, label: it.label || '', icon: it.icon && it.icon !== catalog[it.key]?.icon ? it.icon : '' }).filter(([, v]) => v !== ''))),
            })),
            // Κρυμμένες σελίδες της εφαρμογής (οι σελίδες ρυθμίσεων είναι εκτός μενού από προεπιλογή)
            hidden: Object.keys(catalog).filter((k) => !p.has(k) && !catalog[k].extra),
        };
        output.value = JSON.stringify(out);
        const d = $('[data-mb-dirty]');
        if (d) d.hidden = !dirty;
        const u = $('[data-mb-undo]');
        if (u) u.disabled = !history.length;
    }

    // ------------------------------------------------------------ επιλογέας εικονιδίου
    let picker = null;
    function closePicker() { picker?.remove(); picker = null; }
    function openPicker(anchor, current, onPick) {
        closePicker();
        picker = document.createElement('div');
        picker.className = 'mb-picker';
        picker.innerHTML = (boot.icons || []).map((n) => `<button type="button" class="${n === current ? 'active' : ''}" data-pick="${n}" title="${n}">${ico(n)}</button>`).join('');
        document.body.appendChild(picker);
        const r = anchor.getBoundingClientRect();
        picker.style.top = (window.scrollY + r.bottom + 6) + 'px';
        picker.style.left = Math.max(8, Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - picker.offsetWidth - 8)) + 'px';
        picker.addEventListener('click', (e) => {
            const b = e.target.closest('[data-pick]');
            if (b) { onPick(b.dataset.pick); closePicker(); }
        });
    }
    document.addEventListener('click', (e) => { if (picker && !picker.contains(e.target) && !e.target.closest('.mb-ico-pick')) closePicker(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePicker(); });

    // ------------------------------------------------------------ ενέργειες
    function move(arr, from, to) {
        if (to < 0 || to >= arr.length) return false;
        arr.splice(to, 0, arr.splice(from, 1)[0]);
        return true;
    }

    form.addEventListener('click', (e) => {
        const b = e.target.closest('[data-act]');
        if (!b || !form.contains(b)) return;
        const gEl = b.closest('.mb-group');
        const gi = gEl ? +gEl.dataset.gi : -1;
        const li = b.closest('.mb-item');
        const ii = li ? +li.dataset.ii : -1;
        const g = state.groups[gi];
        switch (b.dataset.act) {
            case 'g-toggle':
                collapsed.has(g.id) ? collapsed.delete(g.id) : collapsed.add(g.id);
                gEl.classList.toggle('is-collapsed');
                return;
            case 'g-up': case 'g-down':
                if (gi + (b.dataset.act === 'g-up' ? -1 : 1) < 0 || gi + (b.dataset.act === 'g-up' ? -1 : 1) >= state.groups.length) return;
                return change(() => move(state.groups, gi, gi + (b.dataset.act === 'g-up' ? -1 : 1)));
            case 'g-del':
                if (g.items.some((i) => i.type === 'link') && !confirm('Η ομάδα έχει δικούς σας συνδέσμους που θα διαγραφούν. Συνέχεια;')) return;
                return change(() => state.groups.splice(gi, 1));
            case 'g-icon':
                return openPicker(b, g.icon, (n) => change(() => { g.icon = n; }));
            case 'i-up': case 'i-down': {
                const to = ii + (b.dataset.act === 'i-up' ? -1 : 1);
                if (to < 0 || to >= g.items.length) {
                    // Στο όριο της ομάδας: μεταφορά στην προηγούμενη / επόμενη ομάδα
                    const ngi = gi + (b.dataset.act === 'i-up' ? -1 : 1);
                    if (ngi < 0 || ngi >= state.groups.length) return;
                    return change(() => {
                        const [it] = g.items.splice(ii, 1);
                        b.dataset.act === 'i-up' ? state.groups[ngi].items.push(it) : state.groups[ngi].items.unshift(it);
                    });
                }
                return change(() => move(g.items, ii, to));
            }
            case 'i-hide': case 'i-del':
                return change(() => g.items.splice(ii, 1));
            case 'i-icon':
                return openPicker(b, itemIcon(g.items[ii]), (n) => change(() => { g.items[ii].icon = n; }));
            case 'h-add': {
                const row = b.closest('[data-key]');
                const to = +(row.querySelector('[data-add-to]')?.value ?? 0);
                return change(() => state.groups[to].items.push({ key: row.dataset.key }));
            }
        }
    });

    // Ονόματα / URL: χωρίς πλήρη επανασχεδίαση ώστε να μη χάνεται η εστίαση
    let typingSnap = false;
    form.addEventListener('input', (e) => {
        const t = e.target;
        const gEl = t.closest('.mb-group');
        if (t.matches('[data-mb-search]')) { filter = t.value; applyFilter(); return; }
        if (t.matches('[data-mb-perm-preview]')) { renderPreview(); return; }
        if (!gEl) return;
        const g = state.groups[+gEl.dataset.gi];
        const li = t.closest('.mb-item');
        const it = li ? g.items[+li.dataset.ii] : null;
        if (!typingSnap) { snapshot(); typingSnap = true; }
        if (t.matches('[data-g-label]')) g.label = t.value;
        else if (t.matches('[data-i-label]') && it) it.label = t.value;
        else if (t.matches('[data-i-url]') && it) it.url = t.value.trim();
        else if (t.matches('[data-i-blank]') && it) it.blank = t.checked;
        else return;
        dirty = true;
        renderPreview();
        sync();
    });
    form.addEventListener('focusout', () => { typingSnap = false; });
    form.addEventListener('change', (e) => { if (e.target.matches('[data-mb-lock]')) { dirty = true; sync(); } });

    // Πληκτρολόγιο: Alt+↑↓ σε στοιχείο
    form.addEventListener('keydown', (e) => {
        if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') || readonly) return;
        const li = e.target.closest('.mb-item');
        if (!li) return;
        e.preventDefault();
        const g = state.groups[+li.dataset.gi];
        const it = g.items[+li.dataset.ii];
        li.querySelector(`[data-act="${e.key === 'ArrowUp' ? 'i-up' : 'i-down'}"]`)?.click();
        // εστίαση στο ίδιο στοιχείο μετά την επανασχεδίαση
        state.groups.forEach((gg, gi) => {
            const ii = gg.items.indexOf(it);
            if (ii >= 0) groupsEl.querySelector(`.mb-item[data-gi="${gi}"][data-ii="${ii}"]`)?.focus();
        });
    });

    // Εργαλειοθήκη
    $('[data-mb-add-group]')?.addEventListener('click', () => change(() => {
        const g = { id: uid(), label: 'Νέα ομάδα', icon: 'grid', items: [] };
        state.groups.push(g);
    }));
    $('[data-mb-add-link]')?.addEventListener('click', () => {
        if (!state.groups.length) state.groups.push({ id: uid(), label: 'Σύνδεσμοι', icon: 'link', items: [] });
        change(() => state.groups[state.groups.length - 1].items.push({ type: 'link', id: uid(), label: 'Νέος σύνδεσμος', icon: 'link', url: '/', blank: false }));
        const last = groupsEl.querySelector('.mb-group:last-child .mb-item:last-child [data-i-label]');
        last?.focus();
        last?.select();
    });
    $('[data-mb-collapse]')?.addEventListener('click', () => {
        const all = state.groups.every((g) => collapsed.has(g.id));
        collapsed = all ? new Set() : new Set(state.groups.map((g) => g.id));
        render();
    });
    $('[data-mb-default]')?.addEventListener('click', () => {
        if (!confirm('Φόρτωση του προεπιλεγμένου μενού της εφαρμογής; Οι αλλαγές σας εδώ θα αντικατασταθούν (αναιρείται με «Αναίρεση»).')) return;
        change(() => {
            const groups = {};
            Object.values(catalog).filter((c) => !c.extra).forEach((c) => {
                (groups[c.section] ||= { id: uid(), label: c.section, icon: sections[c.section] || 'grid', items: [] }).items.push({ key: c.href });
            });
            state.groups = Object.values(groups);
        });
    });
    $('[data-mb-undo]')?.addEventListener('click', () => {
        if (!history.length) return;
        state = JSON.parse(history.pop());
        dirty = history.length > 0;
        render();
    });

    // ------------------------------------------------------------ drag & drop
    let drag = null; // {type: 'item'|'group'|'hidden', gi, ii, key}
    form.addEventListener('dragstart', (e) => {
        if (readonly) return;
        const hid = e.target.closest?.('.mb-hidden-item');
        const it = e.target.closest?.('.mb-item');
        const gh = e.target.closest?.('[data-drag-group]');
        if (hid) drag = { type: 'hidden', key: hid.dataset.key };
        else if (it) drag = { type: 'item', gi: +it.dataset.gi, ii: +it.dataset.ii };
        else if (gh) drag = { type: 'group', gi: +gh.closest('.mb-group').dataset.gi };
        else return;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', 'mb');
        (it || hid || gh.closest('.mb-group')).classList.add('is-dragging');
    });
    form.addEventListener('dragend', () => {
        drag = null;
        form.querySelectorAll('.is-dragging, .is-over, .drop-before, .drop-after').forEach((el) => el.classList.remove('is-dragging', 'is-over', 'drop-before', 'drop-after'));
    });
    function dropTarget(e) {
        if (!drag) return null;
        if (drag.type === 'group') {
            const g = e.target.closest('.mb-group');
            return g ? { el: g, gi: +g.dataset.gi, before: e.clientY < g.getBoundingClientRect().top + g.offsetHeight / 2 } : null;
        }
        if (e.target.closest('[data-mb-hidden]')) return drag.type === 'item' ? { hidden: true, el: hiddenEl } : null;
        const li = e.target.closest('.mb-item');
        if (li) return { el: li, gi: +li.dataset.gi, ii: +li.dataset.ii, before: e.clientY < li.getBoundingClientRect().top + li.offsetHeight / 2 };
        const ul = e.target.closest('.mb-group')?.querySelector('[data-drop-gi]');
        return ul ? { el: ul, gi: +ul.dataset.dropGi, ii: state.groups[+ul.dataset.dropGi].items.length, before: true, end: true } : null;
    }
    form.addEventListener('dragover', (e) => {
        const t = dropTarget(e);
        if (!t) return;
        e.preventDefault();
        form.querySelectorAll('.is-over, .drop-before, .drop-after').forEach((el) => el.classList.remove('is-over', 'drop-before', 'drop-after'));
        t.el.classList.add(t.hidden || t.end ? 'is-over' : (t.before ? 'drop-before' : 'drop-after'));
    });
    form.addEventListener('drop', (e) => {
        const t = dropTarget(e);
        const d = drag;
        if (!t || !d) return;
        e.preventDefault();
        change(() => {
            if (d.type === 'group') {
                let to = t.gi + (t.before ? 0 : 1);
                if (d.gi < to) to--;
                move(state.groups, d.gi, to);
                return;
            }
            if (t.hidden) { state.groups[d.gi].items.splice(d.ii, 1); return; }
            let it;
            if (d.type === 'hidden') it = { key: d.key };
            else it = state.groups[d.gi].items.splice(d.ii, 1)[0];
            let to = t.end ? state.groups[t.gi].items.length : t.ii + (t.before ? 0 : 1);
            if (d.type === 'item' && d.gi === t.gi && d.ii < to && !t.end) to--;
            state.groups[t.gi].items.splice(to, 0, it);
        });
    });

    // ------------------------------------------------------------ αποθήκευση
    form.addEventListener('submit', (e) => {
        sync();
        const bad = state.groups.flatMap((g) => g.items).find((it) => it.type === 'link' && !/^(\/(?!\/)|https?:\/\/)/i.test(it.url || ''));
        if (bad && !(e.submitter && e.submitter.getAttribute('formaction'))) {
            e.preventDefault();
            alert(`Ο σύνδεσμος «${bad.label}» χρειάζεται διεύθυνση που ξεκινά με / ή http(s)://`);
            return;
        }
        dirty = false;
    });
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    render();
})();
