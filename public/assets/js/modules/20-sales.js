/* =====================================================================
   CRM · Πωλήσεις: Kanban ευκαιριών (drag & drop + μενού μετακίνησης),
   φόρμα ευκαιρίας (pipeline → στάδιο, επαφή → εταιρεία)
   Απαιτεί: 00-crm-core.js (window.CRM)
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, esc, toast, $, $$ } = window.CRM;

    // ================================================================ Φόρμα ευκαιρίας
    const dealForm = $('[data-deal-form]');
    if (dealForm) {
        const mapEl = $('[data-stage-map]', dealForm);
        let stageMap = {};
        try { stageMap = JSON.parse(mapEl ? mapEl.textContent : '{}') || {}; } catch (e) { stageMap = {}; }
        const pipelineSel = $('[data-pipeline-select]', dealForm);
        const stageSel = $('[data-stage-select]', dealForm);
        const probInput = $('[data-prob-input]', dealForm);
        const kindLabel = { won: ' (κερδισμένη)', lost: ' (χαμένη)' };

        const syncProbability = () => {
            const opt = stageSel?.selectedOptions[0];
            if (probInput) probInput.placeholder = opt ? `Σταδίου: ${opt.dataset.prob}%` : 'Του σταδίου';
        };
        pipelineSel?.addEventListener('change', () => {
            const stages = stageMap[pipelineSel.value] || [];
            stageSel.innerHTML = stages.map((s) =>
                `<option value="${Number(s.id)}" data-prob="${Number(s.probability)}">${esc(s.name)}${kindLabel[s.kind] || ''}</option>`
            ).join('');
            syncProbability();
        });
        stageSel?.addEventListener('change', syncProbability);

        // Επαφή ↔ εταιρεία
        const companyInput = $('#company_id', dealForm);
        const contactInput = $('#contact_id', dealForm);
        const companyBox = companyInput?.closest('[data-lookup]');
        const contactBox = contactInput?.closest('[data-lookup]');
        let contactCompany = null; // εταιρεία της επαφής που επιλέχθηκε σε αυτή τη φόρμα
        contactBox?.addEventListener('lookup:change', (e) => {
            const it = e.detail;
            contactCompany = it && it.company_id ? String(it.company_id) : null;
            if (contactCompany && companyBox?.lookupSet && companyInput.value !== contactCompany) {
                companyBox.lookupSet({ id: it.company_id, label: it.company || '' });
            }
        });
        companyBox?.addEventListener('lookup:change', (e) => {
            const it = e.detail;
            // Άλλαξε η εταιρεία και η επιλεγμένη επαφή ανήκει σε άλλη → καθαρισμός επαφής
            if (it && contactInput?.value && contactCompany && contactCompany !== String(it.id) && contactBox?.lookupSet) {
                contactBox.lookupSet(null);
            }
        });
    }

    // ================================================================ Kanban
    const board = $('[data-kanban]');
    if (!board || board.dataset.canEdit !== '1') return;

    const base = board.dataset.base;
    const currency = board.dataset.currency || 'EUR';
    const cols = $$('[data-stage-col]', board);
    const totalsBar = $('[data-board-totals]');
    const zones = $$('[data-drop-kind]');
    const menu = $('[data-kanban-menu]');
    const lostModal = $('#lost-modal');
    const lostForm = lostModal ? $('[data-lost-form]', lostModal) : null;

    let fmt;
    try {
        const nf = new Intl.NumberFormat('el-GR', { style: 'currency', currency, minimumFractionDigits: 0, maximumFractionDigits: 0 });
        fmt = (n) => nf.format(n);
    } catch (e) {
        fmt = (n) => Math.round(n).toLocaleString('el-GR') + ' ' + currency;
    }

    const cardsOf = (list) => $$('.deal-card', list);
    const colOf = (el) => el?.closest('[data-stage-col]');
    const listOf = (col) => $('[data-stage-list]', col);
    const cardProb = (card, col) => (card.dataset.prob !== '' ? Number(card.dataset.prob) : Number(col.dataset.prob)) || 0;

    /** Επανυπολογισμός συνόλων στηλών/πίνακα από τις κάρτες (μόνο για εμφάνιση) */
    function recalc() {
        let count = 0, total = 0, weighted = 0;
        cols.forEach((col) => {
            const list = listOf(col);
            const cards = cardsOf(list);
            let t = 0, w = 0;
            cards.forEach((c) => {
                const amount = Number(c.dataset.amount) || 0;
                const p = cardProb(c, col);
                t += amount;
                w += amount * p / 100;
                const probEl = $('.deal-card-amount .muted', c);
                if (probEl) probEl.textContent = p + '%';
            });
            $('[data-col-count]', col).textContent = cards.length;
            $('[data-col-total]', col).textContent = fmt(t);
            $('[data-col-weighted]', col).textContent = fmt(w);
            list.classList.toggle('is-empty', cards.length === 0);
            count += cards.length;
            total += t;
            weighted += w;
        });
        if (totalsBar) {
            $('[data-total-count]', totalsBar).textContent = count;
            $('[data-total-amount]', totalsBar).textContent = fmt(total);
            $('[data-total-weighted]', totalsBar).textContent = fmt(weighted);
        }
    }

    const snapshot = (card) => ({ parent: card.parentNode, next: card.nextElementSibling });
    const restore = (card, origin) => {
        if (origin.next && origin.next.parentNode === origin.parent) origin.parent.insertBefore(card, origin.next);
        else origin.parent.appendChild(card);
    };

    /** Μετακίνηση σε ανοιχτή στήλη (η κάρτα έχει ήδη μπει στη νέα θέση) */
    async function commitMove(card, origin) {
        const col = colOf(card);
        const list = card.parentNode;
        if (list === origin.parent && card.nextElementSibling === origin.next) return; // καμία αλλαγή
        const position = cardsOf(list).indexOf(card);
        const changedColumn = colOf(origin.parent) !== col;
        recalc();
        card.classList.add('is-saving');
        try {
            const res = await api(`${base}/${card.dataset.dealId}/move`, {
                method: 'POST',
                json: { stage_id: Number(col.dataset.stageId), position },
            });
            if (changedColumn) toast(res.message || 'Η ευκαιρία μετακινήθηκε.', 'success');
        } catch (err) {
            restore(card, origin);
            recalc();
            toast(err.message, 'error');
        } finally {
            card.classList.remove('is-saving');
        }
    }

    /** Κλείσιμο ως κερδισμένη / χαμένη */
    let pendingLost = null;
    async function closeAs(card, kind, stageId) {
        if (kind === 'lost') {
            if (!lostModal || !lostForm) return;
            pendingLost = { card, stageId };
            lostForm.reset();
            const t = $('[data-lost-title]', lostModal);
            if (t) t.textContent = card.dataset.title || '';
            lostModal.hidden = false;
            ($('select', lostForm) || $('textarea', lostForm))?.focus();
            return;
        }
        await finalize(card, { stage_id: stageId });
    }

    async function finalize(card, payload) {
        const origin = snapshot(card);
        card.classList.add('is-saving');
        card.remove();
        recalc();
        try {
            const res = await api(`${base}/${card.dataset.dealId}/move`, { method: 'POST', json: payload });
            toast(res.message, res.deal && res.deal.status === 'lost' ? 'info' : 'success');
            return true;
        } catch (err) {
            restore(card, origin);
            recalc();
            toast(err.message, 'error');
            return false;
        } finally {
            card.classList.remove('is-saving');
        }
    }

    lostForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!pendingLost) return;
        const btn = $('[data-lost-submit]', lostForm);
        const fd = new FormData(lostForm);
        const { card, stageId } = pendingLost;
        btn.disabled = true;
        lostModal.hidden = true;
        const ok = await finalize(card, {
            stage_id: stageId,
            lost_reason_id: fd.get('lost_reason_id') || null,
            lost_note: fd.get('lost_note') || '',
        });
        btn.disabled = false;
        if (ok) pendingLost = null;
        else lostModal.hidden = false;
    });

    // ------------------------------------------------ HTML5 drag & drop
    let dragged = null;
    let origin = null;
    const placeholder = document.createElement('div');
    placeholder.className = 'kanban-placeholder';

    function cleanupDrag() {
        dragged?.classList.remove('is-dragging');
        placeholder.remove();
        cols.forEach((c) => c.classList.remove('is-over'));
        zones.forEach((z) => z.classList.remove('is-over'));
        document.body.classList.remove('kanban-dragging');
        dragged = null;
        recalc();
    }

    function afterElement(list, y) {
        return cardsOf(list).filter((c) => c !== dragged).find((c) => {
            const r = c.getBoundingClientRect();
            return y < r.top + r.height / 2;
        }) || null;
    }

    board.addEventListener('dragstart', (e) => {
        const card = e.target.closest?.('.deal-card[draggable="true"]');
        if (!card) return;
        closeMenu();
        dragged = card;
        origin = snapshot(card);
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', card.dataset.dealId);
        requestAnimationFrame(() => {
            card.classList.add('is-dragging');
            document.body.classList.add('kanban-dragging');
        });
    });
    board.addEventListener('dragend', cleanupDrag);

    board.addEventListener('dragover', (e) => {
        if (!dragged) return;
        const col = colOf(e.target);
        if (!col) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        cols.forEach((c) => c.classList.toggle('is-over', c === col));
        const list = listOf(col);
        list.classList.remove('is-empty');
        const after = afterElement(list, e.clientY);
        if (after) {
            if (placeholder.nextElementSibling !== after) list.insertBefore(placeholder, after);
        } else if (placeholder.parentNode !== list || placeholder.nextElementSibling) {
            list.appendChild(placeholder);
        }
    });

    board.addEventListener('drop', (e) => {
        if (!dragged) return;
        e.preventDefault();
        const list = placeholder.parentNode;
        const card = dragged;
        const from = origin;
        if (list) list.insertBefore(card, placeholder);
        cleanupDrag();
        if (list) commitMove(card, from);
    });

    zones.forEach((zone) => {
        zone.addEventListener('dragover', (e) => {
            if (!dragged) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            zone.classList.add('is-over');
            placeholder.remove();
            cols.forEach((c) => c.classList.remove('is-over'));
        });
        zone.addEventListener('dragleave', () => zone.classList.remove('is-over'));
        zone.addEventListener('drop', (e) => {
            if (!dragged) return;
            e.preventDefault();
            const card = dragged;
            cleanupDrag();
            closeAs(card, zone.dataset.dropKind, Number(zone.dataset.stageId));
        });
    });

    // ------------------------------------------------ μενού μετακίνησης (κλικ / πληκτρολόγιο)
    let menuCard = null;
    let menuButton = null;
    if (menu) document.body.appendChild(menu);

    function openMenu(btn) {
        if (!menu) return;
        menuCard = btn.closest('.deal-card');
        menuButton = btn;
        const currentStage = colOf(menuCard)?.dataset.stageId;
        $$('[data-menu-stage]', menu).forEach((b) => {
            const current = !b.dataset.menuKind && b.dataset.menuStage === currentStage;
            b.setAttribute('aria-current', current ? 'true' : 'false');
        });
        menu.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        const r = btn.getBoundingClientRect();
        const w = menu.offsetWidth;
        const h = menu.offsetHeight;
        let left = r.right - w + window.scrollX;
        left = Math.max(8 + window.scrollX, Math.min(left, window.scrollX + document.documentElement.clientWidth - w - 8));
        let top = r.bottom + 4 + window.scrollY;
        if (r.bottom + h + 8 > window.innerHeight && r.top - h - 4 > 0) top = r.top - h - 4 + window.scrollY;
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
        ($('[data-menu-stage][aria-current="false"]', menu) || $('button', menu))?.focus();
    }

    function closeMenu(focusBack = false) {
        if (!menu || menu.hidden) return;
        menu.hidden = true;
        menuButton?.setAttribute('aria-expanded', 'false');
        if (focusBack) menuButton?.focus();
        menuCard = null;
        menuButton = null;
    }

    board.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-move-menu]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        if (!menu.hidden && menuButton === btn) closeMenu(true);
        else openMenu(btn);
    });

    menu?.addEventListener('click', (e) => {
        const item = e.target.closest('[data-menu-stage]');
        if (!item || !menuCard) return;
        const card = menuCard;
        const button = menuButton;
        closeMenu();
        if (item.dataset.menuKind) {
            closeAs(card, item.dataset.menuKind, Number(item.dataset.menuStage));
            return;
        }
        const col = cols.find((c) => c.dataset.stageId === item.dataset.menuStage);
        if (!col || colOf(card) === col) { button?.focus(); return; }
        const from = snapshot(card);
        listOf(col).appendChild(card);
        commitMove(card, from).then(() => $('[data-move-menu]', card)?.focus());
    });

    menu?.addEventListener('keydown', (e) => {
        const items = $$('button', menu);
        const i = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
        else if (e.key === 'Home') { e.preventDefault(); items[0].focus(); }
        else if (e.key === 'End') { e.preventDefault(); items[items.length - 1].focus(); }
        else if (e.key === 'Escape') { e.preventDefault(); closeMenu(true); }
        else if (e.key === 'Tab') closeMenu();
    });

    document.addEventListener('click', (e) => {
        if (menu && !menu.hidden && !menu.contains(e.target)) closeMenu();
    });
    window.addEventListener('resize', () => closeMenu());
    board.addEventListener('scroll', () => closeMenu(), { passive: true });
})();
