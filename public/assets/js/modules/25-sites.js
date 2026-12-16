/* Υποκαταστήματα & χώροι: tooltip γραφημάτων, αλλαγή σειράς χώρων (drag & drop) */
(function () {
    'use strict';

    // ---- Tooltip για [data-tip] (ποντίκι, αφή και πληκτρολόγιο)
    var tip = null;
    function showTip(el, x, y) {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'viz-tip';
            tip.setAttribute('role', 'tooltip');
            document.body.appendChild(tip);
        }
        tip.innerHTML = '';
        var b = document.createElement('b');
        b.textContent = el.dataset.tip;
        tip.appendChild(b);
        if (el.dataset.tipLines) tip.appendChild(document.createTextNode(el.dataset.tipLines));
        var r = tip.getBoundingClientRect();
        var left = Math.min(window.innerWidth - r.width - 8, Math.max(8, x - r.width / 2));
        var top = y - r.height - 12;
        if (top < 8) top = y + 16;
        tip.style.left = left + 'px';
        tip.style.top = top + 'px';
        tip.classList.add('show');
    }
    function hideTip() { if (tip) tip.classList.remove('show'); }
    document.addEventListener('pointermove', function (e) {
        var el = e.target.closest && e.target.closest('[data-tip]');
        if (el) showTip(el, e.clientX, e.clientY); else hideTip();
    });
    document.addEventListener('pointerdown', function (e) {
        var el = e.target.closest && e.target.closest('[data-tip]');
        if (el && e.pointerType === 'touch') showTip(el, e.clientX, e.clientY);
    });
    window.addEventListener('scroll', hideTip, { passive: true });

    // ---- Σειρά χώρων
    document.querySelectorAll('[data-space-sort]').forEach(function (table) {
        var tbody = table.tBodies[0];
        var dragged = null;
        tbody.addEventListener('dragstart', function (e) {
            var tr = e.target.closest('tr[data-id]');
            if (!tr) return;
            dragged = tr;
            tr.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', tr.dataset.id);
        });
        tbody.addEventListener('dragover', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var tr = e.target.closest('tr[data-id]');
            tbody.querySelectorAll('.drop-before').forEach(function (r) { r.classList.remove('drop-before'); });
            if (tr && tr !== dragged) tr.classList.add('drop-before');
        });
        tbody.addEventListener('drop', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var tr = e.target.closest('tr[data-id]');
            if (tr && tr !== dragged) {
                tbody.insertBefore(dragged, tr);
                var det = tbody.querySelector('tr[data-detail-for="' + dragged.dataset.id + '"]');
                if (det) tbody.insertBefore(det, dragged.nextSibling);
            }
        });
        tbody.addEventListener('dragend', function () {
            if (!dragged) return;
            dragged.classList.remove('is-dragging');
            tbody.querySelectorAll('.drop-before').forEach(function (r) { r.classList.remove('drop-before'); });
            dragged = null;
            var order = Array.prototype.map.call(tbody.querySelectorAll('tr[data-id]'), function (r) { return r.dataset.id; });
            if (window.CRM && CRM.api) {
                CRM.api(table.dataset.spaceSort, { method: 'POST', json: { order: order } })
                    .then(function () { CRM.toast('Η σειρά των χώρων αποθηκεύτηκε.', 'success'); })
                    .catch(function () { CRM.toast('Η σειρά δεν αποθηκεύτηκε.', 'error'); });
            }
        });
    });
})();

/* Κάρτες υποκαταστημάτων: «Ανάπτυξη / Σύμπτυξη χώρων» για όλες μαζί */
(function () {
    'use strict';
    var btn = document.querySelector('[data-branch-expand-all]');
    if (!btn) return;
    var all = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-branch-spaces]')); };
    var sync = function () {
        var list = all();
        var open = list.length > 0 && list.every(function (d) { return d.open; });
        btn.setAttribute('aria-pressed', open ? 'true' : 'false');
        btn.querySelector('span').textContent = open ? 'Σύμπτυξη χώρων' : 'Ανάπτυξη χώρων';
    };
    btn.addEventListener('click', function () {
        var open = btn.getAttribute('aria-pressed') !== 'true';
        all().forEach(function (d) { d.open = open; });
        sync();
    });
    all().forEach(function (d) { d.addEventListener('toggle', sync); });
})();

/* Σελίδα υποκαταστήματος: expand λεπτομερειών χώρου (γραμμή ή κουμπί) και «Ανάπτυξη όλων» */
(function () {
    'use strict';
    var table = document.querySelector('.space-table');
    if (!table) return;
    var allBtn = document.querySelector('[data-space-expand-all]');
    function setOpen(tr, open) {
        var det = document.getElementById('sp-d-' + tr.dataset.id);
        if (!det) return;
        det.hidden = !open;
        tr.classList.toggle('is-open', open);
        var b = tr.querySelector('.sp-toggle');
        if (b) b.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    function sync() {
        if (!allBtn) return;
        var rows = table.querySelectorAll('tr.sp-row');
        var open = rows.length > 0 && Array.prototype.every.call(rows, function (r) { return r.classList.contains('is-open'); });
        allBtn.setAttribute('aria-pressed', open ? 'true' : 'false');
        allBtn.classList.toggle('is-open', open);
        allBtn.querySelector('span').textContent = open ? 'Σύμπτυξη όλων' : 'Ανάπτυξη όλων';
    }
    table.addEventListener('click', function (e) {
        var tr = e.target.closest('tr.sp-row');
        if (!tr) return;
        var toggle = e.target.closest('.sp-toggle');
        if (!toggle && e.target.closest('a, button, form, input, select, label, .drag-handle')) return;
        if (!toggle && window.getSelection && String(window.getSelection()).length) return;
        setOpen(tr, !tr.classList.contains('is-open'));
        sync();
    });
    if (allBtn) allBtn.addEventListener('click', function () {
        var open = allBtn.getAttribute('aria-pressed') !== 'true';
        table.querySelectorAll('tr.sp-row').forEach(function (r) { setOpen(r, open); });
        sync();
    });
    // Άνοιγμα από link: /crm/branches/{id}#space-{sid}
    var m = location.hash.match(/^#space-(\d+)$/);
    if (m) {
        var tr = table.querySelector('tr.sp-row[data-id="' + m[1] + '"]');
        if (tr) { setOpen(tr, true); sync(); tr.scrollIntoView({ block: 'center' }); }
    }
})();