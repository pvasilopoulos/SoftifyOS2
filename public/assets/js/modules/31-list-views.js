/* Ρυθμίσεις ευρετηρίων: παράκαμψη ενοτήτων, σειρά στηλών (drag & βέλη), όλες/καμία */
(function () {
    'use strict';
    var form = document.querySelector('[data-lv-form]');
    if (!form) return;

    form.querySelectorAll('[data-lv-section]').forEach(function (sec) {
        var ov = sec.querySelector('[data-lv-override]');
        var body = sec.querySelector('.lv-body');
        var inherit = sec.querySelector('[data-lv-inherit]');
        if (ov && body) {
            ov.addEventListener('change', function () {
                body.disabled = !ov.checked;
                if (inherit) inherit.hidden = ov.checked;
            });
        }
        var list = sec.querySelector('[data-lv-sortable]');
        if (!list) return;
        var count = sec.querySelector('[data-lv-count]');
        var recount = function () { if (count) count.textContent = list.querySelectorAll('li[data-key] input:checked').length; };
        list.addEventListener('change', recount);
        var all = sec.querySelector('[data-lv-all]');
        var none = sec.querySelector('[data-lv-none]');
        if (all) all.addEventListener('click', function () { list.querySelectorAll('li[data-key] input').forEach(function (i) { i.checked = true; }); recount(); });
        if (none) none.addEventListener('click', function () { list.querySelectorAll('li[data-key] input').forEach(function (i) { i.checked = false; }); recount(); });

        // βέλη
        list.addEventListener('click', function (e) {
            var up = e.target.closest('[data-lv-up]');
            var down = e.target.closest('[data-lv-down]');
            if (!up && !down) return;
            var li = e.target.closest('li[data-key]');
            if (up) { var prev = li.previousElementSibling; if (prev && prev.dataset.key) list.insertBefore(li, prev); }
            if (down) { var next = li.nextElementSibling; if (next) list.insertBefore(next, li); }
            (up || down).focus();
        });

        // drag & drop
        var dragged = null;
        list.addEventListener('dragstart', function (e) {
            if (body.disabled) { e.preventDefault(); return; }
            dragged = e.target.closest('li[data-key]');
            if (!dragged) return;
            dragged.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', dragged.dataset.key);
        });
        list.addEventListener('dragover', function (e) {
            if (!dragged) return;
            e.preventDefault();
            list.querySelectorAll('.drop-before').forEach(function (x) { x.classList.remove('drop-before'); });
            var li = e.target.closest('li[data-key]');
            if (li && li !== dragged) li.classList.add('drop-before');
        });
        list.addEventListener('drop', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var li = e.target.closest('li[data-key]');
            if (li && li !== dragged) list.insertBefore(dragged, li);
        });
        list.addEventListener('dragend', function () {
            if (dragged) dragged.classList.remove('is-dragging');
            list.querySelectorAll('.drop-before').forEach(function (x) { x.classList.remove('drop-before'); });
            dragged = null;
        });
    });
})();

/* Εμφάνιση ονόματος: πεδία κάτω από το όνομα (παράκαμψη + έως 4 επιλογές) */
(function () {
    'use strict';
    document.querySelectorAll('[data-lv-sub]').forEach(function (fs) {
        var ov = fs.querySelector('[data-lv-override]');
        var body = fs.querySelector('[data-lv-body]');
        var inherit = fs.querySelector('[data-lv-inherit]');
        var MAX = parseInt(fs.dataset.max, 10) || 8;
        var limit = function () {
            var boxes = body.querySelectorAll('input[type=checkbox]');
            var n = body.querySelectorAll('input:checked').length;
            boxes.forEach(function (b) { b.disabled = !b.checked && n >= MAX; });
        };
        ov.addEventListener('change', function () {
            body.hidden = !ov.checked;
            if (inherit) inherit.hidden = ov.checked;
        });
        body.addEventListener('change', limit);
        limit();
    });
})();
