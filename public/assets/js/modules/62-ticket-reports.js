/* =====================================================================
   Tickets · Αναφορές
   - «Γράφημα / Πίνακας» σε κάθε κάρτα ([data-tkr-card])
   - Καρτέλες κατανομής με πληκτρολόγιο (←/→/Home/End)
   - Γραφήματα [data-wchart] που προστίθενται αργότερα (π.χ. widgets αρχικής) σχεδιάζονται αυτόματα
   ===================================================================== */
(() => {
    'use strict';
    const CRM = window.CRM;
    if (!CRM) return;
    const { $, $$ } = CRM;

    const redraw = (root) => {
        if (!CRM.renderChart) return;
        $$('[data-wchart]', root).forEach((el) => { if (el.offsetParent !== null) CRM.renderChart(el); });
    };

    // ---------------------------------------------------------------- Γράφημα / Πίνακας
    const setView = (card, view) => {
        $$('[data-tkr-view]', card).forEach((b) => {
            const on = b.dataset.tkrView === view;
            b.classList.toggle('active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        $$('[data-tkr-chart]', card).forEach((el) => { el.hidden = view !== 'chart'; });
        $$('[data-tkr-table]', card).forEach((el) => { el.hidden = view !== 'table'; });
        card.dataset.tkrMode = view;
        if (view === 'chart') redraw(card);
    };
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-tkr-view]');
        if (!b) return;
        const card = b.closest('[data-tkr-card]');
        if (card) setView(card, b.dataset.tkrView);
    });

    // ---------------------------------------------------------------- καρτέλες κατανομής
    const selectTab = (box, tab, focus) => {
        const tabs = $$('[data-tkr-tab]', box);
        tabs.forEach((t) => {
            const on = t === tab;
            t.classList.toggle('active', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
        });
        $$('[data-tkr-pane]', box).forEach((p) => { p.hidden = p.dataset.tkrPane !== tab.dataset.tkrTab; });
        if (focus) tab.focus();
        const card = tab.closest('[data-tkr-card]');
        if (card) setView(card, card.dataset.tkrMode || 'chart');
    };
    document.addEventListener('click', (e) => {
        const tab = e.target.closest('[data-tkr-tab]');
        if (tab) selectTab(tab.closest('[data-tkr-tabs]'), tab, false);
    });
    document.addEventListener('keydown', (e) => {
        const tab = e.target.closest('[data-tkr-tab]');
        if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
        const box = tab.closest('[data-tkr-tabs]');
        const tabs = $$('[data-tkr-tab]', box);
        const i = tabs.indexOf(tab);
        const next = e.key === 'Home' ? 0 : e.key === 'End' ? tabs.length - 1 : (i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        e.preventDefault();
        selectTab(box, tabs[next], true);
    });

    // ---------------------------------------------------------------- γραφήματα που προστίθενται αργότερα
    if ('MutationObserver' in window) {
        new MutationObserver((muts) => {
            if (!CRM.renderChart) return;
            muts.forEach((m) => m.addedNodes.forEach((n) => {
                if (n.nodeType !== 1) return;
                const els = n.matches('[data-wchart]') ? [n] : $$('[data-wchart]', n);
                els.forEach((el) => { if (!el._wcfg) CRM.renderChart(el); });
            }));
        }).observe(document.body, { childList: true, subtree: true });
    }

    // Αρχική κατάσταση: όλες οι κάρτες σε «Γράφημα»
    $$('[data-tkr-card]').forEach((card) => { card.dataset.tkrMode = 'chart'; });
    if ($('[data-tkr-card]')) window.addEventListener('beforeprint', () => $$('[data-tkr-card]').forEach((c) => setView(c, 'table')));
})();
