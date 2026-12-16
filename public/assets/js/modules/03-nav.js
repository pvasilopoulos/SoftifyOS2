/*
 * Πλευρικό μενού χωρίς κύλιση + γρήγορη δημιουργία από το κάτω μενού.
 *
 * Ομάδες: ο χρήστης ανοίγει/κλείνει (αποθηκεύεται). Αν το μενού δεν χωρά στο ύψος της οθόνης,
 * κλείνουν αυτόματα (χωρίς να αποθηκευτεί) οι ομάδες που δεν χρησιμοποιούνται, από κάτω προς τα πάνω·
 * η ομάδα της τρέχουσας σελίδας και αυτή που μόλις ανοίξατε μένουν ανοιχτές.
 */
(function () {
    'use strict';
    var nav = document.querySelector('[data-nav]');
    var KEY = 'navGroups';

    if (nav) {
        var groups = Array.prototype.slice.call(nav.querySelectorAll('[data-nav-group]'));
        var saved = {};
        try { saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { saved = {}; }
        var lastOpened = null;

        var setOpen = function (g, open) {
            g.classList.toggle('is-collapsed', !open);
            var b = g.querySelector('[data-nav-group-toggle]');
            if (b) b.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        var overflowing = function () { return nav.scrollHeight > nav.clientHeight + 1; };

        var fit = function () {
            // 1. ό,τι επέλεξε ο χρήστης (προεπιλογή: ανοιχτό)
            groups.forEach(function (g) { setOpen(g, saved[g.dataset.navGroup] !== false); });
            if (!nav.clientHeight) return; // κρυφό (π.χ. mobile με κλειστό μενού)
            // 2. αν δεν χωρά: κλείσε ομάδες από κάτω προς τα πάνω (όχι την ενεργή/μόλις ανοιγμένη)
            for (var i = groups.length - 1; i >= 0 && overflowing(); i--) {
                var g = groups[i];
                if (g.classList.contains('has-active') || g.dataset.navGroup === lastOpened || g.classList.contains('is-collapsed')) continue;
                setOpen(g, false);
            }
            // 3. ακόμη δεν χωρά: και η ενεργή ομάδα δείχνει μόνο την τρέχουσα σελίδα
            for (var j = groups.length - 1; j >= 0 && overflowing(); j--) {
                if (groups[j].dataset.navGroup !== lastOpened && !groups[j].classList.contains('is-collapsed')) setOpen(groups[j], false);
            }
        };

        nav.addEventListener('click', function (e) {
            var b = e.target.closest('[data-nav-group-toggle]');
            if (!b) return;
            var g = b.closest('[data-nav-group]');
            var open = g.classList.contains('is-collapsed');
            saved[g.dataset.navGroup] = open;
            lastOpened = open ? g.dataset.navGroup : null;
            try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (err) { /* */ }
            fit();
            if (open) {
                var first = g.querySelector('.nav-link');
                if (first && first.scrollIntoView) first.scrollIntoView({ block: 'nearest' });
            }
        });

        var t = null;
        window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(fit, 120); });
        // Το μενού αλλάζει ύψος/μορφή όταν ανοίγει ως overlay ή γίνεται rail
        new MutationObserver(function () { requestAnimationFrame(fit); })
            .observe(document.body, { attributes: true, attributeFilter: ['class'] });
        new MutationObserver(function () { requestAnimationFrame(fit); })
            .observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        fit();
        window.SoftifyNav = { fit: fit };
    }

    // ------------------------------------------------------------ γρήγορη δημιουργία
    var qc = document.getElementById('quick-create');
    var openers = document.querySelectorAll('[data-quick-create]');
    if (qc && openers.length) {
        var show = function (on) {
            qc.hidden = !on;
            openers.forEach(function (b) { b.setAttribute('aria-expanded', on ? 'true' : 'false'); });
            if (on) { var a = qc.querySelector('a'); if (a) a.focus(); }
        };
        openers.forEach(function (b) {
            b.addEventListener('click', function (e) { e.stopPropagation(); show(qc.hidden); });
        });
        qc.querySelector('[data-quick-create-close]').addEventListener('click', function () { show(false); openers[0].focus(); });
        document.addEventListener('click', function (e) { if (!qc.hidden && !qc.contains(e.target)) show(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !qc.hidden) { show(false); openers[0].focus(); } });
    }
})();
