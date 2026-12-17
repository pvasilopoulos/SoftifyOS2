/* Ρυθμίσεις → Αρχεία & ανεβάσματα: εμφάνιση επιλογών τύπων μόνο όταν «Μόνο συγκεκριμένοι» */
(function () {
    'use strict';
    document.querySelectorAll('[data-up-ctx]').forEach(function (ctx) {
        var only = ctx.querySelector('[data-up-only]');
        if (!only) return;
        var sync = function () {
            var on = ctx.querySelector('[data-up-mode]:checked');
            only.hidden = !on || on.value !== 'only';
        };
        ctx.querySelectorAll('[data-up-mode]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    });
})();
