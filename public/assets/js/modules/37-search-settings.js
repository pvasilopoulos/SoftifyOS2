/* Ρυθμίσεις → Αναζήτηση πελάτη: εναλλαγή επιπέδων, όριο υποτίτλων, επιλογή ταιριάσματος, δοκιμή */
(function () {
    'use strict';
    var form = document.querySelector('.ss-form');
    if (!form) return;

    form.querySelectorAll('[data-ss-toggle]').forEach(function (cb) {
        cb.addEventListener('change', function () { cb.closest('[data-ss-level]').classList.toggle('is-off', !cb.checked); });
    });

    // Έως 4 στοιχεία κάτω από το όνομα
    form.querySelectorAll('[data-ss-max]').forEach(function (box) {
        var max = +box.dataset.ssMax;
        var sync = function () {
            var boxes = box.querySelectorAll('input[type=checkbox]');
            var n = Array.prototype.filter.call(boxes, function (b) { return b.checked; }).length;
            boxes.forEach(function (b) { b.disabled = !b.checked && n >= max; });
        };
        box.addEventListener('change', sync);
        sync();
    });

    // Segmented radio
    form.querySelectorAll('.segmented input[type=radio]').forEach(function (r) {
        r.addEventListener('change', function () {
            r.closest('.segmented').querySelectorAll('label').forEach(function (l) { l.classList.toggle('active', l.contains(r) && r.checked); });
        });
    });

    // Δοκιμή: τι επιλέχθηκε
    var tryBox = document.querySelector('.ss-try [data-lookup]');
    var picked = document.querySelector('[data-ss-picked]');
    if (tryBox && picked) {
        tryBox.addEventListener('lookup:change', function (e) {
            var it = e.detail;
            var kind = { company: 'Πελάτης', branch: 'Υποκατάστημα', space: 'Χώρος', contact: 'Επαφή' };
            picked.textContent = it ? 'Επιλέχθηκε ' + (kind[it.level] || '') + ' → πελάτης «' + (it.company || it.label) + '»' : '';
        });
    }
})();
