/*
 * Φίλτρα πεδίων: επιλογή πεδίων (προσωπική ρύθμιση, αποθηκεύεται στον λογαριασμό) και καθαρισμός τιμών.
 * Οι τιμές των φίλτρων είναι παράμετροι ff[<πεδίο>] της φόρμας GET της λίστας.
 */
(function () {
    'use strict';
    document.querySelectorAll('[data-ff-bar]').forEach(function (bar) {
        var toggle = bar.querySelector('[data-ff-toggle]');
        var menu = bar.querySelector('.ff-menu');
        var search = bar.querySelector('[data-ff-search]');
        var boxes = Array.prototype.slice.call(bar.querySelectorAll('[data-ff-key]'));

        var open = function (on) {
            menu.hidden = !on;
            toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
            if (on && search) search.focus();
        };
        toggle.addEventListener('click', function (e) { e.stopPropagation(); open(menu.hidden); });
        document.addEventListener('click', function (e) {
            if (!menu.hidden && !menu.contains(e.target) && !toggle.contains(e.target)) open(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !menu.hidden) { open(false); toggle.focus(); }
        });
        // Τα πεδία του μενού δεν υποβάλλονται με τη φόρμα· Enter στην αναζήτηση δεν υποβάλλει
        if (search) {
            search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
            search.addEventListener('input', function () {
                var q = search.value.trim().toLocaleLowerCase('el');
                var any = false;
                bar.querySelectorAll('.ff-menu fieldset').forEach(function (fs) {
                    var shown = 0;
                    fs.querySelectorAll('[data-ff-item]').forEach(function (it) {
                        var hit = !q || it.textContent.toLocaleLowerCase('el').indexOf(q) !== -1 || fs.querySelector('legend').textContent.toLocaleLowerCase('el').indexOf(q) !== -1;
                        it.hidden = !hit;
                        if (hit) shown++;
                    });
                    fs.hidden = !shown;
                    if (shown) any = true;
                });
                bar.querySelector('[data-ff-empty]').hidden = any;
            });
        }

        // URL χωρίς τις τιμές φίλτρων που δεν ισχύουν πια
        var urlWithout = function (keep) {
            var u = new URL(window.location.href);
            Array.from(u.searchParams.keys()).forEach(function (k) {
                var m = k.match(/^ff\[([^\]]+)\]/);
                if (m && (!keep || keep.indexOf('ff:' + m[1]) === -1)) u.searchParams.delete(k);
            });
            u.searchParams.delete('page');
            return u.toString();
        };

        var save = function (body) {
            return CRM.api(bar.dataset.ffSaveUrl, { method: 'POST', json: body })
                .catch(function (err) { CRM.toast((err && err.message) || 'Τα φίλτρα δεν αποθηκεύτηκαν.', 'error'); return null; });
        };
        var apply = bar.querySelector('[data-ff-apply]');
        if (apply) apply.addEventListener('click', function () {
            var keys = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
            apply.disabled = true;
            save({ filters: keys }).then(function (res) {
                apply.disabled = false;
                if (res && res.ok) window.location.href = urlWithout(keys);
            });
        });
        var reset = bar.querySelector('[data-ff-reset]');
        if (reset) reset.addEventListener('click', function () {
            save({ reset_filters: 1 }).then(function (res) {
                if (res && res.ok) window.location.href = urlWithout(res.filters || []);
            });
        });
        var clear = bar.querySelector('[data-ff-clear]');
        if (clear) clear.addEventListener('click', function () { window.location.href = urlWithout(null); });

        // Υποβολή των τιμών: η φόρμα έχει πολλά πεδία και κανένα κουμπί υποβολής, άρα το Enter δεν την υποβάλλει μόνο του.
        // Enter = αναζήτηση· επιλογή σε λίστα/κουτάκι = αναζήτηση· αλλαγή σε κείμενο/αριθμό/ημερομηνία = αναζήτηση όταν η εστίαση φύγει από τα φίλτρα.
        var form = bar.closest('form');
        if (!form) return;
        var isValue = function (el) { return el && el.name && el.name.indexOf('ff[') === 0 && el.closest('.ff-field'); };
        var dirty = false;
        var submit = function () {
            dirty = false;
            var p = form.querySelector('[name="page"]');
            if (p) p.disabled = true;
            if (form.requestSubmit) form.requestSubmit(); else form.submit();
        };
        bar.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && isValue(e.target) && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); submit(); }
        });
        bar.addEventListener('input', function (e) { if (isValue(e.target)) dirty = true; });
        bar.addEventListener('change', function (e) {
            var t = e.target;
            if (!isValue(t)) return;
            dirty = true;
            if (t.tagName === 'SELECT' || t.type === 'checkbox' || t.type === 'radio') submit();
        });
        // Το «×» των πεδίων αναζήτησης καθαρίζει και ξαναψάχνει
        bar.addEventListener('search', function (e) { if (isValue(e.target) && e.target.value === '') submit(); }, true);
        bar.addEventListener('focusout', function (e) {
            if (!dirty || !isValue(e.target)) return;
            setTimeout(function () {
                var a = document.activeElement;
                if (dirty && !(a && isValue(a) && bar.contains(a))) submit();
            }, 0);
        });
    });
})();
