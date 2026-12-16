/*
 * «Πίσω» σε κάθε επίπεδο της εφαρμογής.
 *
 * - Κάθε σελίδα (εκτός του πίνακα ελέγχου) έχει σύνδεσμο «‹ …» πάνω από τον τίτλο· όσες έχουν ήδη .back-link τον κρατούν.
 * - Προορισμός: η σελίδα από την οποία ήρθατε, με τα φίλτρα της, ανά καρτέλα εφαρμογής (ιστορικό στο sessionStorage).
 *   Φόρμες δημιουργίας / επεξεργασίας παραλείπονται, ώστε μετά την αποθήκευση το «Πίσω» να μη γυρίζει στη φόρμα.
 * - Χωρίς ιστορικό: η λογική «γονική» σελίδα (εγγραφή → λίστα, επεξεργασία → εγγραφή, σελίδα ρυθμίσεων → Ρυθμίσεις).
 */
(function () {
    'use strict';
    var APP = window.APP || {};
    var base = (APP.base || '').replace(/\/$/, '');
    var strip = function (p) { return base && p.indexOf(base) === 0 ? p.slice(base.length) || '/' : p; };
    var full = function (p) { return base + p; };
    var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

    var path = strip(location.pathname);
    var cur = path + location.search;
    if (path === '/' || path === '/login' || path.indexOf('/organizations/select') === 0) return;

    var content = document.querySelector('main.content');
    // Σελίδες σφάλματος: έχουν δικό τους «Πίσω» και δεν μπαίνουν στο ιστορικό
    if (!content || content.querySelector('.error-page')) return;

    // Γνωστές σελίδες (μενού + ρυθμίσεις) από το command palette: path → {title, settings}
    var pages = {};
    (APP.nav || []).forEach(function (n) {
        try {
            var p = strip(new URL(n.url, location.href).pathname);
            if (!pages[p]) pages[p] = { title: n.title, settings: n.subtitle === 'Ρυθμίσεις' };
        } catch (e) { /* άκυρο url */ }
    });

    function pageTitle() {
        var h = content.querySelector('.page-header h1, h1');
        return h ? h.textContent.replace(/\s+/g, ' ').trim().slice(0, 60) : (document.title.split('·')[0] || '').trim();
    }
    var isForm = function (p) { return /\/(create|edit|new|import)(\/|$|\?)/.test(p); };

    // ------------------------------------------------------------ ιστορικό ανά καρτέλα εφαρμογής
    var tabId = '';
    try { tabId = (APP.navPrefs && sessionStorage.getItem(APP.navPrefs.store + '.active')) || ''; } catch (e) { /* */ }
    var KEY = 'softify.trail.' + (tabId || 'main');
    var trail = [];
    try { trail = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { trail = []; }
    if (!Array.isArray(trail)) trail = [];

    // Επίσκεψη ξανά σε σελίδα του πρόσφατου ιστορικού (π.χ. «Πίσω») → το ιστορικό κόβεται εκεί
    var found = -1;
    for (var i = trail.length - 1; i >= Math.max(0, trail.length - 15); i--) {
        if (trail[i].u === cur) { found = i; break; }
    }
    if (found >= 0) trail = trail.slice(0, found + 1);
    else trail.push({ u: cur, t: '' });
    trail[trail.length - 1].t = pageTitle();
    if (trail.length > 40) trail = trail.slice(-40);
    try { sessionStorage.setItem(KEY, JSON.stringify(trail)); } catch (e) { /* γεμάτο */ }

    // ------------------------------------------------------------ προορισμός
    function fromTrail() {
        for (var j = trail.length - 2; j >= 0; j--) {
            var u = trail[j].u;
            var up = u.split('?')[0];
            if (up === path || isForm(up) || up.indexOf(path + '/') === 0) continue;
            return { href: full(u), label: trail[j].t || (pages[up] && pages[up].title) || 'Πίσω' };
        }
        return null;
    }

    function parent() {
        if (pages[path] && pages[path].settings) return { href: full('/settings'), label: 'Ρυθμίσεις' };
        if (path === '/settings' || path === '/profile') return { href: full('/'), label: 'Πίνακας ελέγχου' };
        var segs = path.split('/').filter(Boolean);
        while (segs.length > 1) {
            segs.pop();
            var p = '/' + segs.join('/');
            if (pages[p]) return { href: full(p), label: pages[p].title };
            if (/^\d+$/.test(segs[segs.length - 1])) return { href: full(p), label: 'Πίσω' };
        }
        return { href: full('/'), label: 'Πίνακας ελέγχου' };
    }

    var target = fromTrail() || parent();

    // ------------------------------------------------------------ σύνδεσμος
    var existing = content.querySelector('.back-link');
    if (existing) {
        // Ο σύνδεσμος της σελίδας κρατά τη θέση του· αν ήρθατε από αλλού, γυρίζει εκεί
        if (fromTrail()) {
            existing.href = target.href;
            existing.innerHTML = existing.innerHTML.replace(/[^>]*$/, ' ' + esc(target.label));
            existing.title = 'Πίσω: ' + target.label;
        }
        return;
    }

    var icon = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>';
    var a = document.createElement('a');
    a.className = 'back-link back-link-auto';
    a.href = target.href;
    a.title = 'Πίσω: ' + target.label;
    a.innerHTML = icon + ' ' + esc(target.label);

    var holder = content.querySelector('.page-header > div:first-child');
    if (holder && holder.querySelector('h1')) holder.insertBefore(a, holder.firstChild);
    else content.insertBefore(a, content.firstChild);
})();
