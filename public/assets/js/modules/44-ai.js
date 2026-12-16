/* AI βοηθός (Claude): σύνοψη / επόμενες ενέργειες πελάτη, σύνοψη και προσχέδιο απάντησης email */
(function () {
    'use strict';

    var APP = window.APP || {};
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || APP.csrf || ''; };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var notify = function (msg, type) { if (window.toast) window.toast(msg, type || 'danger'); else alert(msg); };
    var spark = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>';

    function post(url, data) {
        var fd = new FormData();
        fd.append('_token', csrf());
        Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': csrf() }
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'Μη αναμενόμενη απάντηση (HTTP ' + r.status + ').' }; });
        }).then(function (res) {
            if (!res || res.ok === false) throw new Error((res && res.error) || 'Σφάλμα AI.');
            return res;
        });
    }

    // Κατάσταση «σκέφτεται…» σε κουμπί
    function busy(btn, on) {
        if (!btn) return;
        btn.disabled = on;
        btn.classList.toggle('is-busy', on);
        btn.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function thinking(out, text) {
        out.hidden = false;
        out.innerHTML = '<div class="ai-thinking"><span class="ai-dots"><i></i><i></i><i></i></span> ' + esc(text) + '</div>';
    }

    function list(items) {
        if (!items || !items.length) return '';
        return '<ul>' + items.map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ul>';
    }

    var mood = { positive: ['Θετική σχέση', 'good'], neutral: ['Ουδέτερη σχέση', 'neutral'], negative: ['Χρειάζεται προσοχή', 'bad'] };
    var prio = { high: 'Υψηλή', normal: 'Κανονική', low: 'Χαμηλή' };
    var urg = { high: ['Επείγον', 'bad'], normal: ['Κανονικό', 'neutral'], low: ['Χωρίς βιασύνη', 'good'] };

    // ------------------------------------------------------------ πελάτης
    function company(card) {
        if (card.dataset.aiMounted) return;
        card.dataset.aiMounted = '1';
        var out = card.querySelector('[data-ai-out]');
        card.addEventListener('click', function (ev) {
            var btn = ev.target.closest('[data-ai-do]');
            if (!btn || btn.disabled) return;
            var what = btn.dataset.aiDo;
            busy(btn, true);
            thinking(out, what === 'summary' ? 'Διαβάζω το ιστορικό του πελάτη…' : 'Σκέφτομαι τις επόμενες κινήσεις…');
            post(card.dataset.aiUrl + '/' + what, {})
                .then(function (r) { out.innerHTML = what === 'summary' ? renderSummary(r) : renderNext(r, card); })
                .catch(function (e) { out.innerHTML = '<div class="ai-error">' + esc(e.message) + '</div>'; })
                .then(function () { busy(btn, false); });
        });
    }

    function renderSummary(r) {
        var m = mood[r.sentiment] || mood.neutral;
        return '<div class="ai-result">'
            + '<div class="ai-result-head"><strong>Σύνοψη</strong><span class="ai-pill is-' + m[1] + '">' + esc(m[0]) + '</span></div>'
            + '<p>' + esc(r.summary) + '</p>'
            + (r.highlights && r.highlights.length ? '<div class="ai-cols"><div><h4>Καλό να ξέρετε</h4>' + list(r.highlights) + '</div>' : '<div class="ai-cols">')
            + (r.risks && r.risks.length ? '<div><h4>Εκκρεμότητες</h4>' + list(r.risks) + '</div>' : '') + '</div>'
            + '<p class="ai-note">' + spark + ' Δημιουργήθηκε με AI από τα δεδομένα του CRM — ελέγξτε τα πριν τα χρησιμοποιήσετε.</p>'
            + '</div>';
    }

    function renderNext(r, card) {
        if (!r.actions || !r.actions.length) return '<div class="ai-result"><p>Δεν υπάρχει κάποια πρόταση αυτή τη στιγμή.</p></div>';
        var html = '<div class="ai-result"><div class="ai-result-head"><strong>Προτεινόμενες επόμενες ενέργειες</strong></div><ol class="ai-actions">';
        r.actions.forEach(function (a) {
            html += '<li class="ai-action">'
                + '<div class="ai-action-main"><span class="ai-action-type">' + esc(a.type_label) + '</span> <strong>' + esc(a.subject) + '</strong>'
                + '<small>' + esc(a.reason) + '</small>'
                + '<small class="muted">Έως ' + esc(a.due_label) + ' · Προτεραιότητα: ' + esc(prio[a.priority] || a.priority) + '</small></div>';
            if (r.can_create) {
                html += '<form method="post" action="' + esc(card.dataset.aiActivity) + '" class="ai-action-add">'
                    + '<input type="hidden" name="_token" value="' + esc(csrf()) + '">'
                    + '<input type="hidden" name="type" value="' + esc(a.type) + '">'
                    + '<input type="hidden" name="subject" value="' + esc(a.subject) + '">'
                    + '<input type="hidden" name="body" value="' + esc(a.reason) + '">'
                    + '<input type="hidden" name="due_at" value="' + esc(a.due_at) + '">'
                    + '<input type="hidden" name="priority" value="' + esc(a.priority) + '">'
                    + '<input type="hidden" name="company_id" value="' + esc(r.company_id) + '">'
                    + '<button class="btn btn-ghost btn-sm" type="submit">+ Προγραμματισμός</button></form>';
            }
            html += '</li>';
        });
        return html + '</ol><p class="ai-note">' + spark + ' Προτάσεις AI — προγραμματίστε όσες σας ταιριάζουν.</p></div>';
    }

    // ------------------------------------------------------------ email
    function mail(root) {
        root.querySelectorAll('[data-ai-mail]').forEach(function (host) {
            if (host.dataset.aiMounted) return;
            host.dataset.aiMounted = '1';
            var base = host.dataset.aiMail;
            var id = host.dataset.aiId || host.dataset.mxRead || '';

            var sum = host.querySelector('[data-ai-mail-summary]');
            var out = host.querySelector('[data-ai-out]');
            if (sum && out) {
                sum.addEventListener('click', function () {
                    if (!out.hidden && out.dataset.done) { out.hidden = true; out.dataset.done = ''; return; }
                    busy(sum, true);
                    thinking(out, 'Διαβάζω το μήνυμα…');
                    post(base + '/summary', { id: id }).then(function (r) {
                        var u = urg[r.urgency] || urg.normal;
                        out.dataset.done = '1';
                        out.innerHTML = '<div class="ai-result"><div class="ai-result-head">' + spark + ' <strong>' + esc(r.intent) + '</strong><span class="ai-pill is-' + u[1] + '">' + esc(u[0]) + '</span></div>'
                            + '<p>' + esc(r.summary) + '</p>'
                            + (r.action_items && r.action_items.length ? '<h4>Τι χρειάζεται</h4>' + list(r.action_items) : '') + '</div>';
                    }).catch(function (e) {
                        out.innerHTML = '<div class="ai-error">' + esc(e.message) + '</div>';
                    }).then(function () { busy(sum, false); });
                });
            }

            host.querySelectorAll('[data-ai-draft]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var form = btn.closest('form');
                    var ta = form && form.querySelector('textarea[name="body"]');
                    if (!ta) return;
                    var hintEl = host.querySelector('[data-ai-hint]');
                    // Στη γρήγορη απάντηση ό,τι έχει γραφτεί είναι η οδηγία· στη φόρμα σύνταξης βελτιώνεται ως πρόχειρο
                    var data = { id: id };
                    if (hintEl) { data.hint = hintEl.value; data.draft = ta.value; } else { data.hint = ta.value; }
                    busy(btn, true);
                    var prev = ta.placeholder;
                    ta.placeholder = 'Το AI γράφει την απάντηση…';
                    ta.classList.add('ai-writing');
                    post(base + '/draft', data).then(function (r) {
                        ta.value = r.body || '';
                        ta.dispatchEvent(new Event('input', { bubbles: true }));
                        ta.focus();
                        ta.setSelectionRange(0, 0);
                        ta.scrollTop = 0;
                        if (window.toast) window.toast('Ελέγξτε το προσχέδιο πριν το στείλετε.', 'info', 3000);
                    }).catch(function (e) { notify(e.message); })
                        .then(function () { busy(btn, false); ta.placeholder = prev; ta.classList.remove('ai-writing'); });
                });
            });
        });
    }

    function mount(root) {
        root = root || document;
        root.querySelectorAll('[data-ai-company]').forEach(company);
        mail(root);
    }

    // Αναζήτηση: ένδειξη αναμονής όσο το AI μετατρέπει την ερώτηση σε φίλτρα
    document.addEventListener('submit', function (ev) {
        var f = ev.target.closest && ev.target.closest('[data-ai-search]');
        if (!f) return;
        var b = f.querySelector('button[type="submit"]');
        if (b) { busy(b, true); var l = b.querySelector('.ai-btn-label'); if (l) l.textContent = 'Σκέφτομαι…'; }
    });

    window.AppAI = { mount: mount };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { mount(document); });
    else mount(document);
})();
