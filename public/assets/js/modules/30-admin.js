/* =====================================================================
   CRM admin: παραμετροποίηση (drag & drop, inline αποθήκευση, modals),
   builder αυτοματισμών, επιλογή συμβάντων webhooks.
   Εξαρτάται από window.CRM (00-crm-core.js).
   ===================================================================== */
(() => {
    'use strict';
    const CRM = window.CRM;
    if (!CRM) return;
    const { api, esc, $, $$, toast } = CRM;

    const svg = (path) => `<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${path}</svg>`;
    const ICONS = {
        trash: svg('<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'),
        up: svg('<polyline points="18 15 12 9 6 15"/>'),
        down: svg('<polyline points="6 9 12 15 18 9"/>'),
    };

    // =================================================================
    // Drag & drop ταξινόμηση (native HTML5 DnD + πληκτρολόγιο)
    //   <ul data-sortable data-sort-url=".." data-sort-extra='{"list":"source"}'>
    //     <li data-sort-id="5"><span data-drag-handle>…</span>…</li>
    // =================================================================
    function initSortable(list) {
        let dragging = null;
        let before = '';
        const items = () => Array.from(list.children).filter((el) => el.matches('[data-sort-id]'));
        const order = () => items().map((el) => el.dataset.sortId).join(',');

        const save = async (previous) => {
            const extra = list.dataset.sortExtra ? JSON.parse(list.dataset.sortExtra) : {};
            list.classList.add('is-saving');
            try {
                const res = await api(list.dataset.sortUrl, { method: 'POST', json: { ...extra, order: items().map((el) => +el.dataset.sortId) } });
                toast(res.message || 'Η σειρά αποθηκεύτηκε.', 'success');
            } catch (err) {
                toast(err.message, 'error');
                // επαναφορά
                const map = new Map(items().map((el) => [el.dataset.sortId, el]));
                previous.split(',').forEach((id) => { if (map.has(id)) list.appendChild(map.get(id)); });
            } finally {
                list.classList.remove('is-saving');
            }
        };

        const afterElement = (y) => {
            let closest = null, offset = -Infinity;
            items().forEach((el) => {
                if (el === dragging) return;
                const box = el.getBoundingClientRect();
                const d = y - box.top - box.height / 2;
                if (d < 0 && d > offset) { offset = d; closest = el; }
            });
            return closest;
        };

        list.addEventListener('mousedown', (e) => {
            const handle = e.target.closest('[data-drag-handle]');
            const item = handle && handle.closest('[data-sort-id]');
            if (item && item.parentElement === list) item.draggable = true;
        });
        list.addEventListener('dragstart', (e) => {
            const item = e.target.closest ? e.target.closest('[data-sort-id]') : null;
            if (!item || item.parentElement !== list || !item.draggable) return;
            dragging = item;
            before = order();
            item.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', item.dataset.sortId);
        });
        list.addEventListener('dragover', (e) => {
            if (!dragging) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            const after = afterElement(e.clientY);
            if (after === null) list.appendChild(dragging);
            else if (after !== dragging.nextElementSibling) list.insertBefore(dragging, after);
        });
        list.addEventListener('drop', (e) => { if (dragging) e.preventDefault(); });
        list.addEventListener('dragend', () => {
            if (!dragging) return;
            dragging.classList.remove('is-dragging');
            dragging.draggable = false;
            dragging = null;
            if (order() !== before) save(before);
        });
        document.addEventListener('mouseup', () => items().forEach((el) => { if (el !== dragging) el.draggable = false; }));

        // Πληκτρολόγιο: εστίαση στη λαβή + ↑/↓
        let kbTimer = null, kbBefore = null;
        items().forEach((el) => {
            const h = el.querySelector('[data-drag-handle]');
            if (!h) return;
            h.tabIndex = 0;
            h.setAttribute('role', 'button');
            h.setAttribute('aria-label', 'Μετακίνηση (βέλη πάνω/κάτω)');
        });
        list.addEventListener('keydown', (e) => {
            const h = e.target.closest('[data-drag-handle]');
            if (!h || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
            const item = h.closest('[data-sort-id]');
            e.preventDefault();
            if (kbBefore === null) kbBefore = order();
            if (e.key === 'ArrowUp' && item.previousElementSibling?.matches('[data-sort-id]')) list.insertBefore(item, item.previousElementSibling);
            if (e.key === 'ArrowDown' && item.nextElementSibling?.matches('[data-sort-id]')) list.insertBefore(item.nextElementSibling, item);
            h.focus();
            clearTimeout(kbTimer);
            kbTimer = setTimeout(() => { const prev = kbBefore; kbBefore = null; if (order() !== prev) save(prev); }, 700);
        });
    }
    $$('[data-sortable]').forEach(initSortable);

    // =================================================================
    // Inline αποθήκευση: <form data-inline-save> αποθηκεύεται σε κάθε αλλαγή
    // =================================================================
    function initInlineSave(form) {
        let busy = false, again = false, timer = null;
        const submit = async () => {
            if (!form.checkValidity()) { form.reportValidity(); return; }
            if (busy) { again = true; return; }
            busy = true;
            form.classList.remove('is-saved', 'is-error');
            form.classList.add('is-saving');
            try {
                await api(form.action, { method: 'POST', body: new FormData(form) });
                form.classList.add('is-saved');
                clearTimeout(timer);
                timer = setTimeout(() => form.classList.remove('is-saved'), 1400);
            } catch (err) {
                form.classList.add('is-error');
                toast(err.message, 'error');
            } finally {
                form.classList.remove('is-saving');
                busy = false;
                if (again) { again = false; submit(); }
            }
        };
        form.addEventListener('change', submit);
        form.addEventListener('submit', (e) => { e.preventDefault(); submit(); });
        form.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && e.target.matches('input:not([type=color])')) { e.preventDefault(); e.target.blur(); }
        });
        // Ζωντανή προεπισκόπηση χρώματος / ονόματος
        form.addEventListener('input', (e) => {
            const host = form.closest('[style*="--c"]');
            if (e.target.type === 'color' && host) host.style.setProperty('--c', e.target.value);
            const preview = form.closest('tr')?.querySelector('[data-tag-preview]');
            if (preview) {
                if (e.target.name === 'color') preview.style.setProperty('--c', e.target.value);
                if (e.target.name === 'name') preview.textContent = e.target.value;
            }
        });
        const kind = form.querySelector('select[name=kind]');
        kind?.addEventListener('change', () => { kind.className = kind.className.replace(/\bkind-\w+/, '') + ' kind-' + kind.value; });
    }
    $$('form[data-inline-save]').forEach(initInlineSave);

    // =================================================================
    // AJAX φόρμες (modals) με εμφάνιση σφαλμάτων πεδίων
    // =================================================================
    function clearErrors(form) {
        $$('[data-error-for]', form).forEach((el) => { el.hidden = true; el.textContent = ''; });
        $$('.is-invalid', form).forEach((el) => el.classList.remove('is-invalid'));
        const box = $('[data-form-error]', form);
        if (box) { box.hidden = true; box.textContent = ''; }
    }
    document.addEventListener('submit', async (e) => {
        const form = e.target.closest('form[data-ajax-form]');
        if (!form || e.defaultPrevented) return;
        e.preventDefault();
        clearErrors(form);
        const btn = e.submitter || $('button:not([type=button])', form);
        if (btn) btn.disabled = true;
        try {
            const res = await api(form.action, { method: 'POST', body: new FormData(form) });
            if (form.dataset.afterHash) location.hash = form.dataset.afterHash;
            if (res.message) sessionStorage.setItem('adm-toast', res.message);
            location.reload();
        } catch (err) {
            const errors = err.data?.errors || {};
            let unplaced = [];
            Object.entries(errors).forEach(([k, msg]) => {
                const slot = $(`[data-error-for="${CSS.escape(k)}"]`, form);
                const input = form.elements[k];
                if (input && input.classList) input.classList.add('is-invalid');
                if (slot) { slot.textContent = msg; slot.hidden = false; } else unplaced.push(msg);
            });
            if (!Object.keys(errors).length) unplaced = [err.message];
            const box = $('[data-form-error]', form);
            if (unplaced.length) {
                if (box) { box.textContent = unplaced.join(' '); box.hidden = false; } else toast(unplaced.join(' '), 'error');
            }
        } finally {
            if (btn) btn.disabled = false;
        }
    });
    const pending = sessionStorage.getItem('adm-toast');
    if (pending) { sessionStorage.removeItem('adm-toast'); setTimeout(() => toast(pending, 'success'), 200); }

    // =================================================================
    // Υπο-καρτέλες (με προαιρετικό hash prefix, π.χ. #fields-deal)
    // =================================================================
    $$('[data-subtabs-scope]').forEach((scope) => {
        const own = (el) => el.closest('[data-subtabs-scope]') === scope;
        const buttons = $$('[data-subtab]', scope).filter(own);
        const panels = $$('[data-subpanel]', scope).filter(own);
        const prefix = scope.dataset.subtabsPrefix;
        const activate = (name, push) => {
            const btn = buttons.find((b) => b.dataset.subtab === name) || buttons[0];
            if (!btn) return;
            buttons.forEach((b) => b.classList.toggle('active', b === btn));
            panels.forEach((p) => { p.hidden = p.dataset.subpanel !== btn.dataset.subtab; });
            scope.dataset.active = btn.dataset.subtab;
            if (push && prefix) history.replaceState(null, '', '#' + prefix + '-' + btn.dataset.subtab);
        };
        buttons.forEach((b) => b.addEventListener('click', () => activate(b.dataset.subtab, true)));
        let initial = null;
        if (prefix) {
            const m = location.hash.match(new RegExp('^#' + prefix + '-([\\w-]+)$'));
            if (m) {
                initial = m[1];
                const main = document.querySelector(`[data-tabs] [data-tab="${prefix}"]`);
                if (main) { main.click(); history.replaceState(null, '', '#' + prefix + '-' + initial); }
            }
        }
        activate(initial, false);
    });

    // =================================================================
    // Προσαρμοσμένα πεδία: modal δημιουργίας / επεξεργασίας
    // =================================================================
    const GR = { α: 'a', β: 'v', γ: 'g', δ: 'd', ε: 'e', ζ: 'z', η: 'i', θ: 'th', ι: 'i', κ: 'k', λ: 'l', μ: 'm', ν: 'n', ξ: 'x', ο: 'o', π: 'p', ρ: 'r', σ: 's', ς: 's', τ: 't', υ: 'y', φ: 'f', χ: 'ch', ψ: 'ps', ω: 'o' };
    const toKey = (text) => {
        let k = String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[α-ω]/g, (c) => GR[c] || '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        if (k && !/^[a-z]/.test(k)) k = 'f_' + k;
        return k.slice(0, 50);
    };

    const fieldModal = $('#field-modal');
    if (fieldModal) {
        const form = $('[data-field-form]', fieldModal);
        const key = $('[data-fm-key]', form);
        const type = $('[data-fm-type]', form);
        const opts = $('[data-fm-options]', form);
        const entityLabels = {};
        $$('[data-subtab]', document.querySelector('[data-subtabs-prefix="fields"]') || document).forEach((b) => { entityLabels[b.dataset.subtab] = b.firstChild.textContent.trim(); });
        let editing = false, keyTouched = false;

        const syncType = () => {
            const show = ['select', 'multiselect'].includes(type.value);
            opts.hidden = !show;
            form.elements.options.required = show;
        };
        type.addEventListener('change', syncType);
        key.addEventListener('input', () => { keyTouched = key.value !== ''; });
        form.elements.label.addEventListener('input', () => {
            if (!editing && !keyTouched) key.value = toKey(form.elements.label.value);
        });

        const open = (data) => {
            editing = !!data.action;
            keyTouched = false;
            clearErrors(form);
            form.action = data.action || form.dataset.createAction;
            form.dataset.afterHash = 'fields-' + data.entity;
            $('[data-fm-entity]', form).value = data.entity;
            $('[data-fm-title]', form).textContent = editing ? 'Επεξεργασία πεδίου' : 'Νέο πεδίο';
            $('[data-fm-subtitle]', form).textContent = 'Οντότητα: ' + (entityLabels[data.entity] || data.entity);
            form.elements.label.value = data.label || '';
            key.value = data.field_key || '';
            key.readOnly = editing;
            $('[data-fm-key-help]', form).textContent = editing ? 'Το κλειδί δεν αλλάζει μετά τη δημιουργία.' : 'Χρησιμοποιείται στο API / webhooks. Δεν αλλάζει μετά τη δημιουργία.';
            type.value = data.type || 'text';
            $('[data-fm-type-help]', form).hidden = !editing;
            form.elements.options.value = data.options || '';
            form.elements.help.value = data.help || '';
            form.querySelector('input[type=checkbox][name=required]').checked = !!+data.required;
            form.querySelector('input[type=checkbox][name=show_in_list]').checked = !!+data.show_in_list;
            form.querySelector('input[type=checkbox][name=active]').checked = data.active === undefined ? true : !!+data.active;
            syncType();
            fieldModal.hidden = false;
            form.elements.label.focus();
        };
        document.addEventListener('click', (e) => {
            const edit = e.target.closest('[data-field-edit]');
            if (edit) { open(JSON.parse(edit.dataset.fieldEdit)); return; }
            if (e.target.closest('[data-field-new]')) {
                const scope = document.querySelector('[data-subtabs-prefix="fields"]');
                open({ entity: scope?.dataset.active || 'contact' });
            }
        });
    }

    // =================================================================
    // Διαγραφή σταδίου (με μεταφορά ευκαιριών)
    // =================================================================
    const KIND_LABELS = { open: 'ανοιχτό', won: 'κερδισμένο', lost: 'χαμένο' };
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-stage-delete]');
        if (!b) return;
        const d = JSON.parse(b.dataset.stageDelete);
        const modal = $('#stage-delete');
        const form = $('[data-stage-delete-form]', modal);
        const wrap = $('[data-sd-target-wrap]', modal);
        const sel = $('[data-sd-target]', modal);
        form.action = d.action;
        $('[data-sd-name]', modal).textContent = d.name;
        if (d.deals > 0) {
            $('[data-sd-info]', modal).textContent = `Το στάδιο έχει ${d.deals} ευκαιρίες (μαζί με τις διαγραμμένες). Επιλέξτε σε ποιο στάδιο θα μεταφερθούν.`;
            sel.innerHTML = d.siblings.map((s) => `<option value="${s.id}">${esc(s.name)} · ${KIND_LABELS[s.kind] || s.kind}</option>`).join('');
            sel.required = true;
            wrap.hidden = false;
        } else {
            $('[data-sd-info]', modal).textContent = 'Το στάδιο δεν έχει ευκαιρίες. Η διαγραφή είναι οριστική.';
            sel.innerHTML = '';
            sel.required = false;
            wrap.hidden = true;
        }
        modal.hidden = false;
    });

    // =================================================================
    // Συγχώνευση ετικετών
    // =================================================================
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-tag-merge]');
        if (!b) return;
        const d = JSON.parse(b.dataset.tagMerge);
        const modal = $('#tag-merge');
        const form = $('[data-tag-merge-form]', modal);
        const sel = $('[data-tm-target]', modal);
        form.action = d.action;
        $$('[data-tm-name]', modal).forEach((el) => { el.textContent = d.name; });
        let first = null;
        Array.from(sel.options).forEach((o) => {
            const self = +o.value === +d.id;
            o.disabled = self;
            o.hidden = self;
            if (!self && !first) first = o;
        });
        if (first) sel.value = first.value;
        modal.hidden = false;
    });

    // =================================================================
    // Διακόπτες ενεργοποίησης (AJAX)
    // =================================================================
    $$('form[data-ajax-switch]').forEach((form) => {
        const box = $('input[type=checkbox]', form);
        box?.addEventListener('change', async () => {
            const wanted = box.checked;
            box.disabled = true;
            try {
                const res = await api(form.action, { method: 'POST', body: new FormData(form) });
                box.checked = !!res.active;
                form.closest('tr')?.classList.toggle('adm-inactive', !res.active);
                toast(res.message, 'success');
            } catch (err) {
                box.checked = !wanted;
                toast(err.message, 'error');
            } finally {
                box.disabled = false;
            }
        });
    });

    // =================================================================
    // Ομάδες: επικεφαλής μόνο για μέλη
    // =================================================================
    $$('form[data-team-form]').forEach((form) => {
        const count = $('[data-member-count]', form);
        const sync = () => {
            let n = 0;
            $$('.adm-member', form).forEach((row) => {
                const m = $('[data-member]', row), l = $('[data-lead]', row);
                row.classList.toggle('is-in', m.checked);
                l.disabled = !m.checked;
                if (!m.checked) l.checked = false;
                if (m.checked) n++;
            });
            if (count) count.textContent = n + (n === 1 ? ' μέλος' : ' μέλη');
        };
        form.addEventListener('change', sync);
        sync();
    });

    // =================================================================
    // Webhooks: επιλογή συμβάντων, εμφάνιση secret
    // =================================================================
    $$('[data-events-picker]').forEach((picker) => {
        const all = $('[data-events-all]', picker);
        const groups = $('.adm-event-groups', picker);
        const events = $$('[data-event]', picker);
        const count = $('[data-events-count]', picker);
        const sync = () => {
            groups.classList.toggle('is-disabled', all.checked);
            events.forEach((ev) => { ev.disabled = all.checked; });
            $$('[data-events-group]', picker).forEach((g) => {
                const t = $('[data-events-group-toggle]', g);
                const evs = $$('[data-event]', g);
                const n = evs.filter((x) => x.checked).length;
                t.checked = n > 0 && n === evs.length;
                t.indeterminate = n > 0 && n < evs.length;
                t.disabled = all.checked;
            });
            const n = events.filter((x) => x.checked).length;
            count.textContent = all.checked ? 'Όλα τα συμβάντα' : `${n} από ${events.length} επιλεγμένα`;
        };
        picker.addEventListener('change', (e) => {
            const t = e.target.closest('[data-events-group-toggle]');
            if (t) $$('[data-event]', t.closest('[data-events-group]')).forEach((x) => { x.checked = t.checked; });
            sync();
        });
        sync();
    });

    $$('[data-reveal]').forEach((b) => b.addEventListener('click', () => {
        const input = b.parentElement.querySelector('[data-secret]');
        if (input) input.type = input.type === 'password' ? 'text' : 'password';
    }));

    // =================================================================
    // Builder αυτοματισμών
    // =================================================================
    const builder = $('[data-automation-builder]');
    if (builder) initBuilder(builder);

    function initBuilder(form) {
        const meta = JSON.parse($('[data-builder-meta]', form).textContent);
        const initial = JSON.parse($('[data-builder-initial]', form).textContent);
        const trigger = $('[data-trigger]', form);
        const condBox = $('[data-conditions]', form);
        const actBox = $('[data-actions]', form);
        const condEmpty = $('[data-conditions-empty]', form);
        const actType = $('[data-action-type]', form);
        const NO_VALUE = ['empty', 'not_empty', 'changed'];
        const DEFAULT_ACTIONS = ['create_task', 'add_note', 'webhook'];

        const entity = () => (meta.events[trigger.value] || {}).entity || 'deal';
        const allowedActions = () => meta.entityActions[entity()] || DEFAULT_ACTIONS;
        const rows = (box) => Array.from(box.children).filter((r) => typeof r.read === 'function');

        // ---------- μικρά helpers για controls
        const mk = (tag, attrs = {}) => {
            const el = document.createElement(tag);
            Object.entries(attrs).forEach(([k, v]) => { if (v !== undefined && v !== null) el.setAttribute(k, v); });
            return el;
        };
        const input = (value, attrs = {}) => { const el = mk('input', { class: 'input input-sm', ...attrs }); el.value = value ?? ''; return el; };
        const textarea = (value, attrs = {}) => { const el = mk('textarea', { class: 'input', rows: 2, ...attrs }); el.value = value ?? ''; return el; };
        const select = (options, value, placeholder) => {
            const el = mk('select', { class: 'input input-sm' });
            let html = placeholder !== undefined ? `<option value="">${esc(placeholder)}</option>` : '';
            let group = null;
            options.forEach((o) => {
                if ((o.group || null) !== group) {
                    if (group !== null) html += '</optgroup>';
                    group = o.group || null;
                    if (group !== null) html += `<optgroup label="${esc(group)}">`;
                }
                html += `<option value="${esc(o.id)}">${esc(o.label)}</option>`;
            });
            if (group !== null) html += '</optgroup>';
            el.innerHTML = html;
            if (value !== undefined && value !== null && Array.from(el.options).some((o) => o.value === String(value))) el.value = String(value);
            return el;
        };
        const valueWidget = (type, value, forUpdate = false) => {
            if (meta.options[type]) return select(meta.options[type], value, forUpdate && type.startsWith('list:') ? '— Κενό —' : '— Επιλέξτε —');
            if (type === 'number') return input(value, forUpdate ? { type: 'number', min: 0, max: 100, step: 1, placeholder: '0–100' } : { type: 'number', step: 'any', placeholder: 'Αριθμός' });
            return input(value, { maxlength: 190, placeholder: 'Τιμή' });
        };
        const tools = (row, box) => {
            const t = mk('div', { class: 'adm-row-tools' });
            if (box === actBox) {
                t.innerHTML = `<button type="button" class="btn-icon" data-up title="Πάνω">${ICONS.up}</button><button type="button" class="btn-icon" data-down title="Κάτω">${ICONS.down}</button>`;
            }
            t.insertAdjacentHTML('beforeend', `<button type="button" class="btn-icon danger" data-remove title="Αφαίρεση">${ICONS.trash}</button>`);
            t.addEventListener('click', (e) => {
                if (e.target.closest('[data-remove]')) { row.remove(); syncEmpty(); }
                if (e.target.closest('[data-up]') && row.previousElementSibling) box.insertBefore(row, row.previousElementSibling);
                if (e.target.closest('[data-down]') && row.nextElementSibling) box.insertBefore(row.nextElementSibling, row);
            });
            return t;
        };
        const syncEmpty = () => { condEmpty.hidden = rows(condBox).length > 0; };

        // ---------- συνθήκη
        function condRow(c = {}) {
            const fields = meta.fields[entity()] || {};
            const row = mk('div', { class: 'adm-row is-cond' });
            row.innerHTML = '<span class="adm-row-tag">ΑΝ</span>';
            const body = mk('div', { class: 'adm-row-body' });
            const fieldSel = select(Object.entries(fields).map(([k, [label]]) => ({ id: k, label })), c.field);
            const opSel = mk('select', { class: 'input input-sm' });
            let valueEl = null;
            const fType = () => (fields[fieldSel.value] || [null, 'text'])[1];
            const renderOps = (wanted) => {
                const ops = meta.typeOperators[fType()] || meta.typeOperators['*'];
                opSel.innerHTML = ops.map((o) => `<option value="${o}">${esc(meta.operators[o])}</option>`).join('');
                if (wanted && ops.includes(wanted)) opSel.value = wanted;
            };
            const syncValue = () => { valueEl.hidden = NO_VALUE.includes(opSel.value); };
            const renderValue = (v) => {
                const nv = valueWidget(fType(), v);
                if (valueEl) valueEl.replaceWith(nv); else body.appendChild(nv);
                valueEl = nv;
                syncValue();
            };
            fieldSel.addEventListener('change', () => { renderOps(opSel.value); renderValue(''); });
            opSel.addEventListener('change', syncValue);
            body.append(fieldSel, opSel);
            renderOps(c.op || 'eq');
            renderValue(c.value ?? '');
            row.append(body, tools(row, condBox));
            row.read = () => ({ field: fieldSel.value, op: opSel.value, value: valueEl.hidden ? '' : valueEl.value });
            return row;
        }

        // ---------- ενέργεια
        function actRow(a) {
            const type = a.type;
            const row = mk('div', { class: 'adm-row is-action' });
            row.dataset.type = type;
            row.innerHTML = '<span class="adm-row-tag">ΤΟΤΕ</span>';
            const body = mk('div', { class: 'adm-row-body' });
            body.innerHTML = `<div class="adm-row-title">${esc(meta.actions[type] || type)}</div>`;
            const params = mk('div', { class: 'adm-params' });
            body.appendChild(params);
            const field = (label, control, opts = {}) => {
                const f = mk('div', { class: 'field' + (opts.wide ? ' wide' : '') });
                f.innerHTML = `<label>${esc(label)}</label>`;
                f.appendChild(control);
                if (opts.hint) f.insertAdjacentHTML('beforeend', `<div class="adm-param-hint">${opts.hint}</div>`);
                params.appendChild(f);
                return control;
            };
            const placeholderHint = 'Μεταβλητές (κλικ για εισαγωγή): <code>{title}</code> <code>{name}</code> <code>{amount}</code> <code>{company_name}</code>';
            const withPlaceholders = (control) => {
                control.closest('.field')?.addEventListener('click', (e) => {
                    const code = e.target.closest('.adm-param-hint code');
                    if (!code) return;
                    const pos = control.selectionStart ?? control.value.length;
                    control.value = control.value.slice(0, pos) + code.textContent + control.value.slice(control.selectionEnd ?? pos);
                    control.focus();
                });
            };

            switch (type) {
                case 'create_task': {
                    const subject = field('Θέμα', input(a.subject, { maxlength: 190, placeholder: 'π.χ. Κλήση γνωριμίας: {name}' }), { wide: true, hint: placeholderHint });
                    withPlaceholders(subject);
                    const days = field('Προθεσμία σε ημέρες', input(a.days ?? 1, { type: 'number', min: -365, max: 365, step: 1 }), { hint: '0 = σήμερα' });
                    const time = field('Ώρα', input(a.time || '10:00', { type: 'time' }));
                    const assign = field('Ανάθεση σε', select([
                        { id: 'owner', label: 'Υπεύθυνο της εγγραφής' },
                        { id: 'creator', label: 'Χρήστη που προκάλεσε το συμβάν' },
                        ...meta.options.user.map((u) => ({ id: 'user:' + u.id, label: u.label, group: 'Συγκεκριμένο μέλος' })),
                    ], a.assign || 'owner'));
                    const prio = field('Προτεραιότητα', select(meta.options.priority, a.priority || 'normal'));
                    const kind = field('Τύπος', select(meta.options.activity_type.filter((o) => o.id !== 'note'), a.activity_type || 'task'));
                    const desc = field('Περιγραφή (προαιρετικά)', textarea(a.body, { maxlength: 2000 }), { wide: true });
                    row.read = () => ({ type, subject: subject.value, days: days.value, time: time.value, assign: assign.value, priority: prio.value, activity_type: kind.value, body: desc.value });
                    break;
                }
                case 'assign_owner': {
                    const mode = field('Τρόπος', select([{ id: 'user', label: 'Σε συγκεκριμένο μέλος' }, { id: 'round_robin', label: 'Κυκλικά (round-robin)' }], a.mode || 'user'));
                    const user = field('Μέλος', select(meta.options.user, a.user_id, '— Επιλέξτε —'));
                    const team = field('Ομάδα', select([{ id: '0', label: 'Όλα τα μέλη του οργανισμού' }, ...meta.options.team], String(a.team_id ?? 0)));
                    const sync = () => {
                        user.closest('.field').hidden = mode.value !== 'user';
                        team.closest('.field').hidden = mode.value !== 'round_robin';
                    };
                    mode.addEventListener('change', sync);
                    sync();
                    row.read = () => (mode.value === 'user' ? { type, mode: 'user', user_id: user.value } : { type, mode: 'round_robin', team_id: team.value });
                    break;
                }
                case 'add_tag': {
                    const tag = field('Ετικέτα', input(a.tag, { maxlength: 50, placeholder: 'π.χ. VIP' }));
                    row.read = () => ({ type, tag: tag.value });
                    break;
                }
                case 'update_field':
                case 'update_contact': {
                    const target = type === 'update_contact' ? 'contact' : entity();
                    const names = (meta.updatable[target] || []).map((f) => ({ id: f, label: (meta.updatableTypes[f] || [f])[0] }));
                    const fieldSel = field('Πεδίο', select(names, a.field));
                    let valueEl = null;
                    const holder = mk('div', { class: 'field' });
                    holder.innerHTML = '<label>Νέα τιμή</label>';
                    params.appendChild(holder);
                    const render = (v) => {
                        const nv = valueWidget((meta.updatableTypes[fieldSel.value] || [null, 'text'])[1], v, true);
                        if (valueEl) valueEl.replaceWith(nv); else holder.appendChild(nv);
                        valueEl = nv;
                    };
                    fieldSel.addEventListener('change', () => render(''));
                    render(a.value ?? '');
                    if (type === 'update_contact') params.insertAdjacentHTML('beforeend', '<div class="adm-param-hint field wide">Ενημερώνει την επαφή του συμβάντος (ή τη συνδεδεμένη επαφή της ευκαιρίας / δραστηριότητας / εγγράφου).</div>');
                    row.read = () => ({ type, field: fieldSel.value, value: valueEl.value });
                    break;
                }
                case 'notify': {
                    // Παραλήπτες: πολλαπλή επιλογή (υπεύθυνος, όποιος το προκάλεσε, όλα τα μέλη, ομάδες, συγκεκριμένα μέλη)
                    const opts = [
                        { id: 'owner', label: 'Υπεύθυνος της εγγραφής' },
                        { id: 'creator', label: 'Χρήστης που προκάλεσε το συμβάν' },
                        { id: 'all', label: 'Όλα τα μέλη του οργανισμού' },
                        ...meta.options.team.map((t) => ({ id: 'team:' + t.id, label: t.label, group: 'Ομάδα' })),
                        ...meta.options.user.map((u) => ({ id: 'user:' + u.id, label: u.label, group: 'Συγκεκριμένο μέλος' })),
                    ];
                    const to = select(opts, null);
                    to.multiple = true;
                    to.size = Math.min(8, opts.length + 2);
                    const chosen = Array.isArray(a.to) ? a.to : ['owner'];
                    Array.from(to.options).forEach((o) => { o.selected = chosen.includes(o.value); });
                    field('Παραλήπτες', to, { hint: 'Ctrl/⌘ + κλικ για πολλούς. Δεν ειδοποιείται όποιος δεν είναι ενεργό μέλος.' });
                    const prio = field('Σημασία', select([{ id: 'normal', label: 'Κανονική' }, { id: 'high', label: 'Υψηλή' }], a.priority || 'normal'));
                    const title = field('Τίτλος', input(a.title, { maxlength: 200, placeholder: 'π.χ. Νέα ευκαιρία: {title}' }), { wide: true, hint: placeholderHint });
                    withPlaceholders(title);
                    const body = field('Κείμενο (προαιρετικά)', textarea(a.body, { maxlength: 600 }), { wide: true });
                    row.read = () => ({ type, to: Array.from(to.selectedOptions).map((o) => o.value), title: title.value, body: body.value, priority: prio.value });
                    break;
                }
                case 'add_note': {
                    const subject = field('Θέμα', input(a.subject, { maxlength: 190, placeholder: 'Σημείωση αυτοματισμού' }), { wide: true, hint: placeholderHint });
                    withPlaceholders(subject);
                    const text = field('Κείμενο', textarea(a.body, { maxlength: 5000, rows: 3 }), { wide: true });
                    row.read = () => ({ type, subject: subject.value, body: text.value });
                    break;
                }
                case 'set_field': {
                    const targets = meta.setTargets[entity()] || {};
                    const tgtSel = field('Εγγραφή', select(Object.entries(targets).map(([k, t]) => ({ id: k, label: t.label })), a.target || Object.keys(targets)[0]));
                    const fieldHolder = mk('div', { class: 'field' });
                    fieldHolder.innerHTML = '<label>Πεδίο</label>';
                    params.appendChild(fieldHolder);
                    let fieldSel = null;
                    const value = field('Νέα τιμή', input(a.value, { maxlength: 1000, placeholder: 'Τιμή, {μεταβλητή} ή =τύπος', 'data-au-text': '1' }), { wide: true, hint: 'Σταθερή τιμή, κείμενο με <code>{μεταβλητές}</code> ή τύπος που ξεκινά με <code>=</code>, π.χ. <code>=add_days(today(), 30)</code>. Κενό = καθαρισμός πεδίου.' });
                    const pick = mk('select', { class: 'input input-sm au-pick' });
                    value.closest('.field').appendChild(pick);
                    pick.addEventListener('change', () => { if (pick.value !== '') { value.value = pick.value; pick.value = ''; } });
                    const fieldDef = () => ((targets[tgtSel.value] || {}).fields || []).find((f) => f.id === (fieldSel && fieldSel.value)) || null;
                    const syncPick = () => {
                        const f = fieldDef();
                        let opts = null;
                        if (f) {
                            if (f.options && f.options.length) opts = f.options.map((o) => ({ id: String(o), label: String(o) }));
                            else if (f.type === 'cf:checkbox' || f.type === 'bool') opts = meta.options.bool;
                            else if (meta.options[f.type]) opts = meta.options[f.type];
                            else if (f.type === 'date' || f.type === 'cf:date') opts = [{ id: '=today()', label: 'Σήμερα' }, { id: '=add_days(today(), 7)', label: 'Σε 7 ημέρες' }, { id: '=add_days(today(), 30)', label: 'Σε 30 ημέρες' }, { id: '=add_months(today(), 12)', label: 'Σε 1 έτος' }];
                        }
                        pick.hidden = !opts;
                        if (opts) pick.innerHTML = '<option value="">Γρήγορη επιλογή τιμής…</option>' + opts.map((o) => `<option value="${esc(o.id)}">${esc(o.label)}</option>`).join('');
                    };
                    const renderFields = (wanted) => {
                        const list = (targets[tgtSel.value] || {}).fields || [];
                        const nf = select(list, wanted, '— Επιλέξτε πεδίο —');
                        if (fieldSel) fieldSel.replaceWith(nf); else fieldHolder.appendChild(nf);
                        fieldSel = nf;
                        fieldSel.addEventListener('change', syncPick);
                        syncPick();
                    };
                    tgtSel.addEventListener('change', () => renderFields(''));
                    renderFields(a.field);
                    row.read = () => ({ type, target: tgtSel.value, field: fieldSel.value, value: value.value });
                    break;
                }
                case 'php': {
                    const avail = Object.entries(meta.php || {}).filter(([, p]) => p.entities.includes(entity()));
                    if (!avail.length) {
                        params.innerHTML = '<div class="adm-param-hint field wide">Δεν υπάρχει ενέργεια PHP (app/Actions) για αυτό το είδος εγγραφής.</div>';
                        row.read = () => ({ type, key: '' });
                        break;
                    }
                    const keySel = field('Ενέργεια', select(avail.map(([k, p]) => ({ id: k, label: p.label })), a.key || avail[0][0]), { wide: true });
                    const desc = mk('div', { class: 'adm-param-hint field wide' });
                    params.appendChild(desc);
                    const inp = field('Κείμενο εισόδου (προαιρετικό)', input(a.input, { maxlength: 1000, placeholder: 'π.χ. βάρος=2 τεμάχια=1 ή {μεταβλητή}', 'data-au-text': '1' }), { wide: true });
                    const mapBox = mk('div', { class: 'field wide au-map' });
                    params.appendChild(mapBox);
                    const dests = [];
                    Object.entries(meta.setTargets[entity()] || {}).forEach(([tk, t]) => t.fields.forEach((f) => dests.push({ id: tk + '|' + f.id, label: f.label, group: t.label })));
                    const map = Object.assign({}, a.map || {});
                    const renderMap = () => {
                        const p = meta.php[keySel.value] || {};
                        desc.textContent = p.description || '';
                        const outs = Object.entries(p.outputs || {});
                        mapBox.innerHTML = outs.length ? '<label>Αποθήκευση αποτελεσμάτων σε πεδία</label>' : '';
                        mapBox.hidden = !outs.length;
                        outs.forEach(([ok, ol]) => {
                            const line = mk('div', { class: 'au-map-row' });
                            line.innerHTML = `<span><code>{php.${esc(ok)}}</code> ${esc(ol)}</span>`;
                            const sel = select(dests, map[ok], '— να μην αποθηκευτεί —');
                            sel.dataset.out = ok;
                            sel.addEventListener('change', () => { map[ok] = sel.value; });
                            line.appendChild(sel);
                            mapBox.appendChild(line);
                        });
                    };
                    keySel.addEventListener('change', () => { Object.keys(map).forEach((k) => delete map[k]); renderMap(); });
                    renderMap();
                    row.read = () => {
                        const m = {};
                        $$('select[data-out]', mapBox).forEach((x) => { if (x.value) m[x.dataset.out] = x.value; });
                        return { type, key: keySel.value, input: inp.value, map: m };
                    };
                    break;
                }
                case 'webhook': {
                    const url = field('URL', input(a.url, { type: 'url', maxlength: 500, placeholder: 'https://example.com/hook' }), { wide: true, hint: 'Απλό POST JSON με τα δεδομένα του συμβάντος (χωρίς υπογραφή). Για υπογεγραμμένες αποστολές χρησιμοποιήστε τα Webhooks.' });
                    row.read = () => ({ type, url: url.value });
                    break;
                }
                default:
                    row.read = () => a;
            }
            row.append(body, tools(row, actBox));
            return row;
        }

        // ---------- πάνελ μεταβλητών (ομάδες, αναζήτηση, εισαγωγή στο πεδίο που επεξεργάζεστε)
        const varsCard = $('[data-au-vars]');
        let lastText = null;
        form.addEventListener('focusin', (e) => {
            if (e.target.matches('input[data-au-text], textarea, .adm-row input:not([type=number]):not([type=time]):not([type=url])')) lastText = e.target;
        });
        function renderVars() {
            if (!varsCard) return;
            const groups = (meta.vars || {})[entity()] || [];
            $('[data-au-vars-entity]', varsCard).textContent = meta.entityLabels[entity()] || '';
            const q = ($('[data-au-vars-q]', varsCard).value || '').trim().toLowerCase();
            const html = groups.map(([label, ic, items], gi) => {
                const list = items.filter(([k, l]) => !q || k.toLowerCase().includes(q) || String(l).toLowerCase().includes(q));
                if (!list.length) return '';
                return `<details class="au-vars-group" ${gi === 0 || q ? 'open' : ''}><summary>${esc(label)} <span class="muted">${list.length}</span></summary><ul>`
                    + list.map(([k, l]) => `<li><button type="button" data-au-var="${esc(k)}" title="Εισαγωγή {${esc(k)}}"><code>{${esc(k)}}</code><span>${esc(l)}</span></button></li>`).join('')
                    + '</ul></details>';
            }).join('');
            $('[data-au-vars-list]', varsCard).innerHTML = html || '<p class="muted">Δεν βρέθηκαν μεταβλητές.</p>';
            const fl = $('[data-au-funcs]', varsCard);
            if (fl && !fl.childElementCount) {
                fl.innerHTML = '<p class="muted">Συναρτήσεις:</p><ul class="au-funcs">' + Object.entries(meta.funcs || {}).map(([k, d]) => `<li><button type="button" data-au-fn="${esc(k)}"><code>${esc(k)}()</code></button> <span class="muted">${esc(String(d).replace(/^[^→]*→?\s*/, (m) => m.includes('→') ? '→ ' : ''))}</span></li>`).join('') + '</ul>';
            }
        }
        if (varsCard) {
            $('[data-au-vars-q]', varsCard).addEventListener('input', renderVars);
            varsCard.addEventListener('mousedown', (e) => { if (e.target.closest('[data-au-var], [data-au-fn]')) e.preventDefault(); });
            varsCard.addEventListener('click', (e) => {
                const b = e.target.closest('[data-au-var], [data-au-fn]');
                if (!b) return;
                const text = b.dataset.auVar ? '{' + b.dataset.auVar + '}' : b.dataset.auFn + '()';
                if (lastText && document.body.contains(lastText)) {
                    const pos = lastText.selectionStart ?? lastText.value.length;
                    lastText.value = lastText.value.slice(0, pos) + text + lastText.value.slice(lastText.selectionEnd ?? pos);
                    lastText.focus();
                    const np = pos + text.length - (b.dataset.auFn ? 1 : 0);
                    try { lastText.setSelectionRange(np, np); } catch (err) { /* type χωρίς επιλογή */ }
                } else if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(() => toast('Αντιγράφηκε: ' + text, 'success'));
                }
            });
        }

        // ---------- επιλογές ενεργειών ανά οντότητα
        const renderActionTypes = () => {
            actType.innerHTML = allowedActions().filter((t) => !(meta.legacyActions || []).includes(t)).map((t) => `<option value="${t}">${esc(meta.actions[t] || t)}</option>`).join('');
            renderVars();
        };

        // ---------- αλλαγή trigger: διατήρηση ό,τι ταιριάζει στη νέα οντότητα
        let currentEntity = entity();
        trigger.addEventListener('change', () => {
            const next = entity();
            renderActionTypes();
            if (next === currentEntity) return;
            const fields = meta.fields[next] || {};
            const conds = rows(condBox).map((r) => r.read());
            const keptC = conds.filter((c) => fields[c.field]);
            const acts = rows(actBox).map((r) => r.read());
            const keptA = acts.filter((x) => allowedActions().includes(x.type)
                && (x.type !== 'update_field' || (meta.updatable[next] || []).includes(x.field))
                && (x.type !== 'set_field' || ((meta.setTargets[next] || {})[x.target] || { fields: [] }).fields.some((f) => f.id === x.field))
                && (x.type !== 'php' || ((meta.php || {})[x.key] || { entities: [] }).entities.includes(next)));
            condBox.innerHTML = '';
            actBox.innerHTML = '';
            keptC.forEach((c) => condBox.appendChild(condRow(c)));
            keptA.forEach((x) => actBox.appendChild(actRow(x)));
            const dropped = (conds.length - keptC.length) + (acts.length - keptA.length);
            if (dropped) toast(`Αφαιρέθηκαν ${dropped} συνθήκες/ενέργειες που δεν ισχύουν για το νέο συμβάν.`, 'warning');
            currentEntity = next;
            syncEmpty();
        });

        $('[data-add-condition]', form).addEventListener('click', () => {
            if (!Object.keys(meta.fields[entity()] || {}).length) { toast('Δεν υπάρχουν πεδία συνθηκών για αυτό το συμβάν.', 'warning'); return; }
            const r = condRow();
            condBox.appendChild(r);
            syncEmpty();
            r.querySelector('select')?.focus();
        });
        $('[data-add-action]', form).addEventListener('click', () => {
            const r = actRow({ type: actType.value });
            actBox.appendChild(r);
            r.querySelector('input, select')?.focus();
        });

        form.addEventListener('submit', (e) => {
            const actions = rows(actBox).map((r) => r.read());
            $('[data-conditions-json]', form).value = JSON.stringify(rows(condBox).map((r) => r.read()));
            $('[data-actions-json]', form).value = JSON.stringify(actions);
            if (!actions.length) {
                e.preventDefault();
                toast('Προσθέστε τουλάχιστον μία ενέργεια.', 'error');
            }
        });

        renderActionTypes();
        (initial.conditions || []).forEach((c) => condBox.appendChild(condRow(c)));
        (initial.actions || []).forEach((a) => { if (meta.actions[a.type]) actBox.appendChild(actRow(a)); });
        syncEmpty();
    }
})();
