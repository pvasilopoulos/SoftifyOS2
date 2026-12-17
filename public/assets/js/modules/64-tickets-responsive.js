/* =====================================================================
   Tickets σε κινητό / tablet (< 1280px). Στο desktop δεν αλλάζει τίποτα.
   Τρέχει πριν το 99-responsive.js (που στήνει το πάνελ «Φίλτρα»).
   ===================================================================== */
(function () {
    'use strict';
    var narrow = function (px) { return window.matchMedia('(max-width: ' + px + 'px)').matches; };

    // ---- Λίστα: τα φίλτρα του «Περισσότερα» μπαίνουν στο πάνελ «Φίλτρα» (μία γραμμή αναζήτηση + Φίλτρα)
    var tb = document.querySelector('[data-tk-toolbar]');
    if (tb && narrow(1279)) {
        var more = tb.querySelector(':scope > .tk-more-filters');
        if (more) {
            var body = more.querySelector('.tk-more-body');
            if (body) {
                Array.prototype.slice.call(body.children).forEach(function (c) { tb.insertBefore(c, more); });
                more.remove();
            }
        }
        // Ετικέτα πάνω από κάθε φίλτρο στο πάνελ (από το aria-label του select)
        tb.querySelectorAll(':scope > select, :scope > .fsel').forEach(function (c) {
            var s = c.matches('select') ? c : c.querySelector('select');
            if (s && !c.dataset.label && s.getAttribute('aria-label')) c.dataset.label = s.getAttribute('aria-label');
        });
    }

    function afterSetup() {
        // Φύλλο φίλτρων στο κινητό: τίτλος + «Τέλος», κλείσιμο με tap στο φόντο, κλειστό στο άνοιγμα της σελίδας
        if (tb) {
            var panel = tb.querySelector(':scope > .filters-panel');
            var toggle = tb.querySelector(':scope > .filters-toggle');
            if (panel && toggle) {
                var head = document.createElement('div');
                head.className = 'tk-sheet-head';
                head.innerHTML = '<b>Φίλτρα</b><button type="button" class="btn btn-primary btn-sm" data-tk-sheet-close>Τέλος</button>';
                panel.insertBefore(head, panel.firstChild);
                var close = function () { if (!tb.classList.contains('filters-collapsed')) toggle.click(); };
                head.querySelector('[data-tk-sheet-close]').addEventListener('click', close);
                tb.addEventListener('click', function (e) { if (e.target === tb && narrow(760)) close(); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && narrow(760)) close(); });
                if (narrow(760) && !tb.classList.contains('filters-collapsed')) {
                    tb.classList.add('filters-collapsed');
                    toggle.setAttribute('aria-expanded', 'false');
                }
            }
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', afterSetup); else setTimeout(afterSetup, 0);

    // ---- Ουρές ως chips: το ενεργό ορατό, σκίαση στις άκρες όταν υπάρχει κι άλλο
    var queues = document.querySelector('.tk-queues');
    if (queues) {
        var fade = function () {
            var max = queues.scrollWidth - queues.clientWidth;
            queues.classList.toggle('fade-start', max > 2 && queues.scrollLeft > 2);
            queues.classList.toggle('fade-end', max > 2 && queues.scrollLeft < max - 2);
        };
        var act = queues.querySelector('.tk-queue.active');
        if (act && narrow(860)) queues.scrollLeft = act.offsetLeft - queues.offsetLeft - 16;
        queues.addEventListener('scroll', fade, { passive: true });
        window.addEventListener('resize', fade);
        fade();
    }

    // ---- Κάρτες λίστας: tap σε όλη τη στήλη επιλογής (στόχος 48px)
    document.addEventListener('click', function (e) {
        var td = e.target.closest('.tk-table td.tk-check');
        if (!td || e.target.matches('input') || !narrow(760)) return;
        var cb = td.querySelector('input[type=checkbox]');
        if (cb) cb.click();
    });

    // ---- Settings: επιλογή ενότητας από λίστα
    document.querySelectorAll('[data-tks-jump]').forEach(function (s) {
        s.addEventListener('change', function () { if (s.value) location.href = s.value; });
    });

    // ---- Σελίδα ticket: «Συνομιλία | Στοιχεία»
    var grid = document.querySelector('[data-tk-grid]');
    var sw = document.querySelector('[data-tk-panes]');
    if (grid && sw) {
        var show = function (pane, scroll) {
            grid.classList.toggle('is-side', pane === 'side');
            sw.querySelectorAll('[data-tk-pane]').forEach(function (b) {
                var on = b.dataset.tkPane === pane;
                b.classList.toggle('active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            if (scroll && narrow(900)) {
                var top = sw.getBoundingClientRect().top + window.scrollY - (parseFloat(getComputedStyle(sw).top) || 0);
                if (window.scrollY > top) window.scrollTo(0, top);
            }
        };
        sw.addEventListener('click', function (e) {
            var b = e.target.closest('[data-tk-pane]');
            if (b) show(b.dataset.tkPane, true);
        });
        // Σύνδεσμος σε κάρτα της στήλης (π.χ. #tk-email-tpl) → «Στοιχεία»
        var fromHash = function () {
            var el = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
            if (el && el.closest('.tk-side')) { show('side', false); el.scrollIntoView({ block: 'start' }); }
            else if (el && el.closest('.tk-main')) show('main', false);
        };
        window.addEventListener('hashchange', fromHash);
        fromHash();
    }

    // ---- Συντάκτης: στο κινητό μένει μία γραμμή («Γράψτε…») μέχρι να τον αγγίξετε
    var comp = document.querySelector('[data-tk-composer]');
    if (comp) {
        var area = comp.querySelector('.tk-rte-area');
        var empty = function () {
            return (!area || area.textContent.trim() === '' && !area.querySelector('img'))
                && !comp.querySelector('[data-tk-file-list] li') && !comp.querySelector('details[open]');
        };
        var setMini = function (on) { comp.classList.toggle('is-mini', on && narrow(900)); };
        setMini(true);
        comp.addEventListener('focusin', function () { setMini(false); });
        comp.addEventListener('click', function () { setMini(false); });
        comp.addEventListener('focusout', function () {
            setTimeout(function () {
                if (!comp.contains(document.activeElement) && empty()) setMini(true);
            }, 180);
        });
        comp.addEventListener('submit', function () { setTimeout(function () { if (empty()) setMini(true); }, 400); });
        window.addEventListener('resize', function () { if (!narrow(900)) comp.classList.remove('is-mini'); });
    }
})();
