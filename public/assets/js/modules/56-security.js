/* =====================================================================
   Μπάρα ανακοίνωσης (απόκρυψη ανά ανακοίνωση) και σελίδα πολιτικών ασφαλείας.
   ===================================================================== */
(() => {
    'use strict';

    // ------------------------------------------------------------------ μπάρα ανακοίνωσης
    const bar = document.querySelector('[data-app-banner]');
    if (bar) {
        const key = 'softify.banner.dismissed';
        let dismissed = '';
        try { dismissed = localStorage.getItem(key) || ''; } catch (e) { /* ιδιωτική περιήγηση */ }
        if (dismissed !== bar.dataset.appBanner) bar.hidden = false;
        bar.querySelector('[data-app-banner-close]')?.addEventListener('click', () => {
            bar.hidden = true;
            try { localStorage.setItem(key, bar.dataset.appBanner); } catch (e) { /* ιδιωτική περιήγηση */ }
        });
    }

    // ------------------------------------------------------------------ κανόνες πρόσβασης
    document.querySelectorAll('[data-sp-rule]').forEach((card) => {
        const toggle = card.querySelector('[data-sp-toggle]');
        const body = card.querySelector('.sp-access-body');
        const hours = card.querySelector('[data-sp-hours]');
        const hoursBox = card.querySelector('.sp-hours');
        toggle?.addEventListener('change', () => {
            card.classList.toggle('is-on', toggle.checked);
            body.hidden = !toggle.checked;
        });
        hours?.addEventListener('change', () => { hoursBox.hidden = !hours.checked; });
    });

    // ------------------------------------------------------------------ προεπισκόπηση ανακοίνωσης
    const prev = document.querySelector('[data-sp-bprev]');
    if (prev) {
        const text = document.querySelector('[data-sp-btext]');
        const level = document.querySelector('[data-sp-blevel]');
        const box = prev.querySelector('.app-banner');
        const out = prev.querySelector('[data-sp-bprev-text]');
        const sync = () => {
            out.textContent = text.value.trim() || 'Προεπισκόπηση ανακοίνωσης';
            box.className = `app-banner app-banner-${level.value}`;
        };
        text?.addEventListener('input', sync);
        level?.addEventListener('change', sync);
    }
})();
