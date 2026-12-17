/* =====================================================================
   Tickets: επιλογή πολλαπλών υπευθύνων (με κύριο υπεύθυνο) σε φόρμα ή σε ticket
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, esc, toast, $, $$ } = window.CRM;

    const avatar = (m) => `<span class="avatar avatar-sm" style="--av:${esc(m.color)}" aria-hidden="true">${esc(m.ini)}</span>`;

    function init(box) {
        const data = JSON.parse($('[data-tk-asg-data]', box).textContent || '{}');
        const byId = new Map((data.members || []).map((m) => [m.id, m]));
        let sel = (data.selected || []).filter((id) => byId.has(id));
        let primary = data.primary && sel.includes(data.primary) ? data.primary : (sel[0] ?? null);
        const live = box.dataset.mode === 'live';
        const editable = box.dataset.editable === '1';
        const selfOnly = box.dataset.selfOnly === '1';
        const me = data.me;
        const chips = $('[data-tk-asg-chips]', box);
        const inputs = $('[data-tk-asg-inputs]', box);
        let pop = null;
        let busy = false;

        const canTouch = (id) => editable && (!selfOnly || id === me);

        const draw = () => {
            const ordered = [...sel].sort((a, b) => (b === primary) - (a === primary));
            chips.innerHTML = (ordered.length ? ordered.map((id) => {
                const m = byId.get(id);
                const isP = id === primary;
                return `<span class="tk-asg-chip${isP ? ' is-primary' : ''}" data-id="${id}">${avatar(m)}<span class="tk-asg-name">${esc(m.name)}</span>`
                    + (isP && ordered.length > 1 ? '<span class="tk-asg-star" title="Κύριος υπεύθυνος">★</span>' : '')
                    + (!isP && editable && !selfOnly ? `<button type="button" class="tk-asg-btn" data-primary="${id}" title="Ορισμός ως κύριου υπευθύνου" aria-label="Κύριος: ${esc(m.name)}">☆</button>` : '')
                    + (canTouch(id) ? `<button type="button" class="tk-asg-btn" data-remove="${id}" title="Αφαίρεση" aria-label="Αφαίρεση ${esc(m.name)}">×</button>` : '')
                    + '</span>';
            }).join('') : '<span class="muted small">— Κανένας —</span>')
                + (editable ? `<button type="button" class="tk-asg-add" data-tk-asg-open aria-haspopup="listbox">+ ${selfOnly ? (sel.includes(me) ? '' : 'Ανάληψη') : 'Υπεύθυνος'}</button>` : '');
            if (selfOnly && sel.includes(me)) $('[data-tk-asg-open]', chips)?.remove();
            if (inputs) {
                inputs.innerHTML = `<input type="hidden" name="assignee_id" value="${primary ?? ''}">`
                    + sel.map((id) => `<input type="hidden" name="assignee_ids[]" value="${id}">`).join('');
            }
        };

        const save = async (nextSel, nextPrimary) => {
            const prev = [sel, primary];
            sel = nextSel;
            primary = nextSel.length ? (nextPrimary && nextSel.includes(nextPrimary) ? nextPrimary : (nextSel.includes(primary) ? primary : nextSel[0])) : null;
            draw();
            if (!live) return;
            busy = true;
            const body = new URLSearchParams();
            sel.forEach((id) => body.append('ids[]', id));
            body.append('primary', primary ?? '');
            try {
                await api(box.dataset.url, { method: 'POST', body });
                toast('Αποθηκεύτηκε.', 'success');
                setTimeout(() => location.reload(), 400);
            } catch (err) {
                [sel, primary] = prev;
                draw();
                toast(err.message, 'error');
            } finally { busy = false; }
        };

        const closePop = () => { pop?.remove(); pop = null; };
        const openPop = (anchor) => {
            closePop();
            pop = document.createElement('div');
            pop.className = 'tk-asg-pop';
            pop.setAttribute('role', 'dialog');
            pop.innerHTML = '<input type="search" class="input input-sm" placeholder="Αναζήτηση…" aria-label="Αναζήτηση συνεργάτη"><div class="tk-asg-list" role="listbox" aria-multiselectable="true"></div>';
            const list = $('.tk-asg-list', pop);
            const q = $('input', pop);
            const render = () => {
                const s = q.value.trim().toLocaleLowerCase('el');
                const rows = (data.members || []).filter((m) => (!s || m.name.toLocaleLowerCase('el').includes(s)) && (!selfOnly || m.id === me));
                list.innerHTML = rows.length ? rows.map((m) => `<button type="button" class="tk-asg-opt${sel.includes(m.id) ? ' is-on' : ''}" role="option" aria-selected="${sel.includes(m.id)}" data-id="${m.id}">`
                    + `<span class="tk-asg-tick">${sel.includes(m.id) ? '✓' : ''}</span>${avatar(m)}<span>${esc(m.name)}${m.id === me ? ' <span class="muted">(εγώ)</span>' : ''}</span></button>`).join('')
                    : '<div class="muted small tk-asg-empty">Κανένα αποτέλεσμα</div>';
            };
            render();
            q.addEventListener('input', render);
            q.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') { closePop(); anchor.focus(); }
                if (e.key === 'Enter') { e.preventDefault(); $('.tk-asg-opt', list)?.click(); }
            });
            list.addEventListener('click', (e) => {
                const b = e.target.closest('.tk-asg-opt');
                if (!b || busy) return;
                const id = +b.dataset.id;
                save(sel.includes(id) ? sel.filter((x) => x !== id) : [...sel, id], primary);
                if (live) closePop(); else render();
            });
            box.appendChild(pop);
            q.focus();
        };

        box.addEventListener('click', (e) => {
            if (busy) return;
            const open = e.target.closest('[data-tk-asg-open]');
            if (open) {
                if (pop) closePop(); else if (selfOnly) save([...sel, me], primary); else openPop(open);
                return;
            }
            const rm = e.target.closest('[data-remove]');
            if (rm) { const id = +rm.dataset.remove; save(sel.filter((x) => x !== id), primary === id ? null : primary); return; }
            const pr = e.target.closest('[data-primary]');
            if (pr) save(sel, +pr.dataset.primary);
        });
        document.addEventListener('click', (e) => { if (pop && e.target.isConnected && !box.contains(e.target)) closePop(); });
        // για άλλες λειτουργίες της σελίδας (π.χ. πρόταση του SoftiAI στο «Νέο ticket»)
        box.tkAsg = {
            ids: () => [...sel],
            add: (id, asPrimary = false) => { if (byId.has(id) && canTouch(id)) save(sel.includes(id) ? sel : [...sel, id], asPrimary ? id : primary); },
            name: (id) => byId.get(id)?.name || '',
        };
        draw();
    }

    const boot = () => $$('[data-tk-asg]').forEach((b) => { if (!b.dataset.ready) { b.dataset.ready = '1'; init(b); } });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
