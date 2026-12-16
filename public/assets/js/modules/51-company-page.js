/* Σελίδα πελάτη: οι δείκτες και τα «Όλες →» ανοίγουν το αντίστοιχο tab· αντιγραφή ΑΦΜ */
(function () {
    'use strict';
    var tabs = document.querySelector('.co-tabs');
    if (!tabs) return;
    document.addEventListener('click', function (e) {
        var go = e.target.closest('[data-co-go]');
        if (go) {
            var btn = tabs.querySelector('[data-tab="' + go.dataset.coGo + '"]');
            if (btn) {
                btn.click();
                tabs.scrollIntoView({ behavior: 'smooth', block: 'start' });
                btn.scrollIntoView({ block: 'nearest', inline: 'center' });
            }
            return;
        }
        var cp = e.target.closest('[data-co-copy]');
        if (cp && navigator.clipboard) {
            navigator.clipboard.writeText(cp.dataset.coCopy).then(function () { if (window.toast) window.toast('Αντιγράφηκε: ' + cp.dataset.coCopy, 'success', 1800); });
        }
    });
})();
