/* Tab «Δραστηριότητες» πελάτη: φίλτρα, ομαδοποίηση, μαζικές ενέργειες, εξαγωγή CSV, SoftiAI σύνοψη/ανάλυση */
(function () {
    'use strict';
    var root = document.querySelector('[data-ca]');
    if (!root) return;

    var $ = function (s, el) { return (el || root).querySelector(s); };
    var $$ = function (s, el) { return Array.prototype.slice.call((el || root).querySelectorAll(s)); };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || (window.APP || {}).csrf || ''; };
    var toast = function (m, t) { if (window.toast) window.toast(m, t || 'success', 2500); };
    var ask = function (t) { return window.confirmDialog ? window.confirmDialog(t) : Promise.resolve(window.confirm(t)); };
    var KEY = 'softify.company-activities';

    function post(url, data) {
        var fd = new FormData();
        fd.append('_token', csrf());
        Object.keys(data || {}).forEach(function (k) {
            var v = data[k];
            if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); }); else if (v != null) fd.append(k, v);
        });
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': csrf() } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Σφάλμα (' + r.status + ')' }; }).then(function (j) { if (!r.ok || j.ok === false || j.error) throw new Error(j.error || j.message || 'Σφάλμα'); return j; }); });
    }
    function reload(msg) {
        if (msg) sessionStorage.setItem(KEY + '.toast', msg);
        if (location.hash !== '#activity') history.replaceState(null, '', '#activity');
        location.reload();
    }
    var pending = sessionStorage.getItem(KEY + '.toast');
    if (pending) { sessionStorage.removeItem(KEY + '.toast'); setTimeout(function () { toast(pending); }, 200); }

    // ------------------------------------------------------------ φίλτρα
    var list = $('[data-ca-list]');
    var rows = $$('.ca-row', list);
    var state = { q: '', status: '', type: '', assigned: '', contact: '', deal: '', branch: '', period: '', priority: '', group: '', sort: 'smart', view: 'list' };
    try { Object.assign(state, JSON.parse(localStorage.getItem(KEY) || '{}'), { q: '' }); } catch (e) { /* αγνόηση */ }
    var MONTHS = ['Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];
    var STATUS = { overdue: 'Καθυστερημένες', today: 'Σήμερα', upcoming: 'Προγραμματισμένες', done: 'Ολοκληρωμένες', note: 'Σημειώσεις' };
    var TYPE = {};
    $$('[data-ca-f="type"] option').forEach(function (o) { if (o.value) TYPE[o.value] = o.textContent; });
    var PRI = { high: 0, normal: 1, low: 2 };

    function matches(r) {
        var d = r.dataset, now = Date.now() / 1000;
        if (state.q && d.search.indexOf(state.q) === -1) return false;
        if (state.status === 'open' ? ['overdue', 'today', 'upcoming'].indexOf(d.status) === -1 : state.status && d.status !== state.status) return false;
        if (state.type && d.type !== state.type) return false;
        if (state.assigned && d.assigned !== state.assigned) return false;
        if (state.contact && d.contact !== state.contact) return false;
        if (state.deal && d.deal !== state.deal) return false;
        if (state.branch && d.branch !== state.branch) return false;
        if (state.priority && d.priority !== state.priority) return false;
        if (state.period && Math.abs(now - Number(d.ts)) > Number(state.period) * 86400) return false;
        return true;
    }
    function sortKey(a, b) {
        var A = a.dataset, B = b.dataset;
        if (state.sort === 'recent') return B.ts - A.ts;
        if (state.sort === 'oldest') return A.ts - B.ts;
        if (state.sort === 'priority') return (PRI[A.priority] - PRI[B.priority]) || (A.ts - B.ts);
        var rank = { overdue: 0, today: 1, upcoming: 2, done: 3, note: 3 };
        var ra = rank[A.status], rb = rank[B.status];
        if (ra !== rb) return ra - rb;
        return ra < 3 ? (Number(A.due || 9e12) - Number(B.due || 9e12)) : B.ts - A.ts;
    }
    function groupOf(r) {
        var d = r.dataset;
        switch (state.group) {
            case 'month': var dt = new Date(d.ts * 1000); return MONTHS[dt.getMonth()] + ' ' + dt.getFullYear();
            case 'status': return STATUS[d.status] || d.status;
            case 'type': return TYPE[d.type] || d.type;
            case 'contact': return d.contactName || 'Χωρίς επαφή';
            case 'assigned': return d.assignedName || 'Χωρίς υπεύθυνο';
        }
        return '';
    }

    function apply() {
        $$('.ca-group', list).forEach(function (g) { g.remove(); });
        var visible = rows.filter(matches).sort(sortKey);
        if (state.group === 'month' && state.sort === 'smart') visible.sort(function (a, b) { return b.dataset.ts - a.dataset.ts; });
        rows.forEach(function (r) { r.hidden = true; });
        var counts = {}, last = null;
        visible.forEach(function (r) { var g = groupOf(r); counts[g] = (counts[g] || 0) + 1; });
        visible.forEach(function (r) {
            if (state.group) {
                var g = groupOf(r);
                if (g !== last) {
                    var h = document.createElement('li');
                    h.className = 'ca-group';
                    h.innerHTML = '<span>' + esc(g) + '</span><b>' + counts[g] + '</b>';
                    list.appendChild(h);
                    last = g;
                }
            }
            list.appendChild(r);
            r.hidden = false;
        });
        root.classList.toggle('is-timeline', state.view === 'timeline');
        $('[data-ca-count]').textContent = visible.length === rows.length ? rows.length + ' δραστηριότητες' : visible.length + ' από ' + rows.length + ' δραστηριότητες';
        var empty = $('[data-ca-empty]');
        empty.hidden = visible.length > 0;
        var active = ['q', 'status', 'type', 'assigned', 'contact', 'deal', 'branch', 'period', 'priority'].some(function (k) { return state[k]; });
        $('[data-ca-reset]').hidden = !active;
        $$('[data-ca-type-chip]').forEach(function (c) { c.classList.toggle('active', c.dataset.caTypeChip === state.type); });
        try { var s = Object.assign({}, state); delete s.q; localStorage.setItem(KEY, JSON.stringify(s)); } catch (e) { /* αγνόηση */ }
        updateSelection();
    }
    function syncControls() {
        $('[data-ca-q]').value = state.q;
        $$('[data-ca-status] button').forEach(function (b) { b.classList.toggle('active', b.dataset.v === state.status); });
        $$('[data-ca-f]').forEach(function (s) { s.value = state[s.dataset.caF] || ''; if (s.value !== (state[s.dataset.caF] || '')) state[s.dataset.caF] = ''; });
        $('[data-ca-group]').value = state.group;
        $('[data-ca-sort]').value = state.sort;
        $$('[data-ca-view]').forEach(function (b) { b.classList.toggle('active', b.dataset.caView === state.view); });
    }

    var timer;
    $('[data-ca-q]').addEventListener('input', function () { clearTimeout(timer); var v = this.value; timer = setTimeout(function () { state.q = v.trim().toLowerCase(); apply(); }, 150); });
    $('[data-ca-status]').addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; state.status = b.dataset.v; syncControls(); apply(); });
    $$('[data-ca-f]').forEach(function (s) { s.addEventListener('change', function () { state[s.dataset.caF] = s.value; apply(); }); });
    $('[data-ca-group]').addEventListener('change', function () { state.group = this.value; apply(); });
    $('[data-ca-sort]').addEventListener('change', function () { state.sort = this.value; apply(); });
    $$('[data-ca-view]').forEach(function (b) { b.addEventListener('click', function () { state.view = b.dataset.caView; if (state.view === 'timeline' && !state.group) state.group = 'month'; syncControls(); apply(); }); });
    $$('[data-ca-type-chip]').forEach(function (c) { c.addEventListener('click', function () { state.type = state.type === c.dataset.caTypeChip ? '' : c.dataset.caTypeChip; syncControls(); apply(); }); });
    $$('[data-ca-quick]').forEach(function (k) { k.addEventListener('click', function () { state.status = k.dataset.caQuick; syncControls(); apply(); $('.ca-list-card').scrollIntoView({ behavior: 'smooth', block: 'start' }); }); });
    $('[data-ca-reset]').addEventListener('click', function () { ['q', 'status', 'type', 'assigned', 'contact', 'deal', 'branch', 'period', 'priority'].forEach(function (k) { state[k] = ''; }); syncControls(); apply(); });

    // Μακριά κείμενα: άνοιγμα με κλικ
    list.addEventListener('click', function (e) { var t = e.target.closest('[data-ca-text]'); if (t && !e.target.closest('a')) t.classList.toggle('open'); });

    // ------------------------------------------------------------ επιλογή & μαζικές ενέργειες
    var bar = $('[data-ca-bulkbar]');
    function selected() { return rows.filter(function (r) { var c = $('[data-ca-sel]', r); return c && c.checked && !r.hidden; }); }
    function updateSelection() {
        if (!bar) return;
        var sel = selected();
        bar.hidden = sel.length === 0;
        $('[data-ca-selcount]').textContent = sel.length;
        var vis = rows.filter(function (r) { return !r.hidden; });
        var all = $('[data-ca-all]');
        all.checked = sel.length > 0 && sel.length === vis.length;
        all.indeterminate = sel.length > 0 && sel.length < vis.length;
        rows.forEach(function (r) { var c = $('[data-ca-sel]', r); r.classList.toggle('is-selected', !!(c && c.checked)); });
    }
    list.addEventListener('change', function (e) { if (e.target.matches('[data-ca-sel]')) updateSelection(); });
    if (bar) {
        $('[data-ca-all]').addEventListener('change', function () { var on = this.checked; rows.forEach(function (r) { var c = $('[data-ca-sel]', r); if (c && !r.hidden) c.checked = on; }); updateSelection(); });
        var runBulk = function (data, confirmText) {
            var ids = selected().map(function (r) { return r.dataset.id; });
            if (!ids.length) return;
            (confirmText ? ask(confirmText.replace('%n', ids.length)) : Promise.resolve(true)).then(function (ok) {
                if (!ok) return;
                post(root.dataset.bulk, Object.assign({ ids: ids }, data)).then(function (res) { reload(res.message); }).catch(function (err) { toast(err.message, 'error'); });
            });
        };
        $$('[data-ca-bulk]').forEach(function (b) {
            b.addEventListener('click', function () {
                var v = b.dataset.caBulk;
                if (v === 'delete') runBulk({ do: 'delete' }, 'Διαγραφή %n δραστηριοτήτων; Δεν αναιρείται.');
                else if (v.indexOf('postpone_') === 0) runBulk({ do: 'postpone', days: v.split('_')[1] });
                else runBulk({ do: v });
            });
        });
        var assign = $('[data-ca-assign]');
        if (assign) assign.addEventListener('change', function () { if (this.value) runBulk({ do: 'assign', assigned_to: this.value }); this.value = ''; });
    }

    // ------------------------------------------------------------ ενέργειες γραμμής
    list.addEventListener('click', function (e) {
        var row = e.target.closest('.ca-row');
        if (!row) return;
        var id = row.dataset.id, base = root.dataset.base;
        var t;
        if ((t = e.target.closest('[data-ca-toggle]'))) {
            t.disabled = true;
            post(base + '/' + id + '/toggle').then(function (res) { reload(res.message); }).catch(function (err) { t.disabled = false; toast(err.message, 'error'); });
        } else if ((t = e.target.closest('[data-ca-postpone]'))) {
            post(root.dataset.bulk, { ids: [id], do: 'postpone', days: t.dataset.caPostpone }).then(function (res) { reload(res.message); }).catch(function (err) { toast(err.message, 'error'); });
        } else if ((t = e.target.closest('[data-ca-delete]'))) {
            ask('Διαγραφή «' + row.dataset.subject + '»;').then(function (ok) {
                if (ok) post(base + '/' + id + '/delete').then(function (res) { reload(res.message); }).catch(function (err) { toast(err.message, 'error'); });
            });
        } else if ((t = e.target.closest('[data-ca-followup]'))) {
            prefill({ type: row.dataset.type, subject: 'Συνέχεια: ' + row.dataset.subject, contact: row.dataset.contact, deal: row.dataset.deal, days: 7 });
        }
    });

    // ------------------------------------------------------------ φόρμα νέας δραστηριότητας
    var form = $('[data-ca-composer]');
    function localIso(d) { var p = function (n) { return String(n).padStart(2, '0'); }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes()); }
    function setDue(days) {
        var d = new Date(); d.setDate(d.getDate() + Number(days));
        if (Number(days) === 0) { d.setMinutes(0, 0, 0); d.setHours(Math.max(d.getHours() + 1, 9)); } else { d.setHours(10, 0, 0, 0); }
        if (Number(days) > 0 && (d.getDay() === 0 || d.getDay() === 6)) d.setDate(d.getDate() + (d.getDay() === 6 ? 2 : 1));
        form.due_at.value = localIso(d);
    }
    function prefill(o) {
        if (!form) return;
        var tab = $('[data-composer-tab="' + (o.type === 'note' ? 'task' : o.type) + '"]', form);
        if (tab) tab.click();
        form.subject.value = o.subject || '';
        if (o.body != null && form.body) form.body.value = o.body;
        if (form.contact_id && o.contact) form.contact_id.value = o.contact !== '0' ? o.contact : '';
        if (form.deal_id && o.deal) form.deal_id.value = o.deal !== '0' ? o.deal : '';
        if (form.priority && o.priority) form.priority.value = o.priority;
        if (o.due) form.due_at.value = o.due; else if (o.days != null) setDue(o.days);
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(function () { form.subject.focus(); }, 300);
    }
    if (form) {
        $$('[data-ca-due]', form).forEach(function (b) { b.addEventListener('click', function () { setDue(b.dataset.caDue); }); });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var btn = form.querySelector('button[type="submit"], .composer-actions button');
            if (btn) btn.disabled = true;
            var data = {};
            new FormData(form).forEach(function (v, k) { if (k !== '_token') data[k] = v; });
            if (form.querySelector('[data-composer-sched]').hidden) delete data.due_at;
            post(root.dataset.store, data).then(function (res) { reload(res.message || 'Αποθηκεύτηκε'); })
                .catch(function (err) { if (btn) btn.disabled = false; toast(err.message, 'error'); });
        });
    }

    // ------------------------------------------------------------ εξαγωγή CSV (όσα εμφανίζονται)
    $('[data-ca-export]').addEventListener('click', function () {
        var q = function (s) { s = String(s == null ? '' : s); return /[";\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
        var lines = [['Ημερομηνία', 'Τύπος', 'Κατάσταση', 'Θέμα', 'Περιγραφή', 'Αποτέλεσμα', 'Υπεύθυνος', 'Επαφή', 'Προτεραιότητα'].join(';')];
        var PL = { high: 'Υψηλή', normal: 'Κανονική', low: 'Χαμηλή' };
        rows.filter(function (r) { return !r.hidden; }).forEach(function (r) {
            var d = r.dataset;
            lines.push([d.when, TYPE[d.type] || d.type, STATUS[d.status] || d.status, d.subject, d.body, d.outcome, d.assignedName, d.contactName, PL[d.priority] || ''].map(q).join(';'));
        });
        var blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'drastiriotites-' + root.dataset.company + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    });

    // ------------------------------------------------------------ SoftiAI
    var aiOut = $('[data-ca-ai-out]');
    var HEALTH = { strong: ['Ισχυρή', 'good'], good: ['Καλή', 'good'], weak: ['Αδύναμη', 'warn'], at_risk: ['Σε κίνδυνο', 'bad'] };
    var list2 = function (title, items) { return items && items.length ? '<div class="ca-ai-sec"><h5>' + esc(title) + '</h5><ul>' + items.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : ''; };
    function renderSummary(r) {
        return '<p class="ca-ai-lead">' + esc(r.summary) + '</p>'
            + (r.timeline && r.timeline.length ? '<div class="ca-ai-sec"><h5>Χρονολόγιο</h5><ol class="ca-ai-tl">' + r.timeline.map(function (t) { return '<li><time>' + esc(t.date) + '</time><span>' + esc(t.text) + '</span></li>'; }).join('') + '</ol></div>' : '')
            + '<div class="ca-ai-cols">' + list2('Ανοιχτές εκκρεμότητες', r.open_items) + list2('Θέματα που συζητήθηκαν', r.topics) + '</div>';
    }
    function renderAnalysis(r) {
        var h = HEALTH[r.health_label] || ['—', ''];
        var steps = (r.next_steps || []).map(function (s, i) {
            return '<li class="ca-ai-step"><div><strong>' + esc(s.type_label) + ': ' + esc(s.subject) + '</strong>'
                + '<span class="muted small">' + esc(s.reason) + ' · ' + esc(s.due_label) + (s.priority === 'high' ? ' · υψηλή προτεραιότητα' : '') + '</span></div>'
                + (r.can_create ? '<button type="button" class="btn btn-ghost btn-sm" data-ca-ai-step="' + i + '">Προσθήκη</button>' : '') + '</li>';
        }).join('');
        return '<div class="ca-ai-health is-' + h[1] + '"><div class="ca-ai-score"><strong>' + Number(r.health_score) + '</strong><span>/100</span></div>'
            + '<div><span class="ca-ai-label">Υγεία σχέσης: ' + esc(h[0]) + '</span><h4>' + esc(r.headline) + '</h4><p>' + esc(r.summary) + '</p></div></div>'
            + '<div class="ca-ai-cols">' + list2('Μοτίβα', r.patterns) + list2('Κενά και κίνδυνοι', r.risks) + '</div>'
            + (steps ? '<div class="ca-ai-sec"><h5>Προτεινόμενα επόμενα βήματα</h5><ul class="ca-ai-steps">' + steps + '</ul></div>' : '');
    }
    var lastAi = null;
    $$('[data-ca-ai]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!root.dataset.ai) return;
            var mode = b.dataset.caAi;
            $$('[data-ca-ai]').forEach(function (x) { x.disabled = true; });
            aiOut.hidden = false;
            aiOut.innerHTML = '<div class="ai-loading"><span class="spinner"></span> ' + (mode === 'summary' ? 'Το SoftiAI διαβάζει το ιστορικό…' : 'Το SoftiAI αναλύει τις δραστηριότητες…') + '</div>';
            post(root.dataset.ai, { mode: mode }).then(function (r) {
                lastAi = r;
                aiOut.innerHTML = '<div class="ca-ai-title"><span>' + (mode === 'summary' ? 'Σύνοψη δραστηριοτήτων' : 'Ανάλυση δραστηριοτήτων') + '</span><button type="button" class="btn-icon" data-ca-ai-close aria-label="Κλείσιμο">×</button></div>'
                    + (mode === 'summary' ? renderSummary(r) : renderAnalysis(r))
                    + '<p class="muted small ca-ai-note">Δημιουργήθηκε από AI με βάση τις δραστηριότητες που βλέπετε. Ελέγξτε το πριν το χρησιμοποιήσετε.</p>';
            }).catch(function (err) {
                aiOut.innerHTML = '<div class="ca-ai-err">' + esc(err.message) + '</div>';
            }).then(function () { $$('[data-ca-ai]').forEach(function (x) { x.disabled = false; }); });
        });
    });
    if (aiOut) aiOut.addEventListener('click', function (e) {
        if (e.target.closest('[data-ca-ai-close]')) { aiOut.hidden = true; aiOut.innerHTML = ''; return; }
        var s = e.target.closest('[data-ca-ai-step]');
        if (s && lastAi) {
            var st = lastAi.next_steps[Number(s.dataset.caAiStep)];
            prefill({ type: st.type, subject: st.subject, body: st.reason, priority: st.priority, due: st.due_at });
        }
    });

    syncControls();
    apply();
})();
