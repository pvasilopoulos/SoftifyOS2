/* ΑΑΔΕ & ΓΕΜΗ: άντληση στη φόρμα πελάτη, πρόοδος μαζικής εργασίας, δοκιμή σύνδεσης */
(function () {
    'use strict';
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };

    // ------------------------------------------------------------ φόρμα πελάτη
    var box = document.querySelector('[data-registry-fetch]');
    if (box) {
        var form = box.closest('form');
        var out = box.querySelector('[data-registry-out]');
        var field = function (name) { return form.querySelector('[name="' + name + '"]'); };
        box.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-registry-src]');
            if (!btn) return;
            var afm = (field('vat_number') || {}).value || '';
            var gemi = (field('gemi_number') || {}).value || '';
            var src = btn.dataset.registrySrc;
            var params = new URLSearchParams({ afm: afm, gemi: gemi });
            (src === 'both' ? ['aade', 'gemi'] : [src]).forEach(function (s) { params.append('sources[]', s); });
            btn.disabled = true;
            out.hidden = false;
            out.innerHTML = '<p class="small muted">Αναζήτηση…</p>';
            fetch(box.dataset.url + '?' + params.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                .then(function (res) { res.ok ? show(res.j) : (out.innerHTML = '<div class="alert alert-danger">' + esc(res.j.error || 'Σφάλμα.') + '</div>'); })
                .catch(function () { out.innerHTML = '<div class="alert alert-danger">Δεν ήταν δυνατή η αναζήτηση.</div>'; })
                .finally(function () { btn.disabled = false; });
        });

        var current = function (name) {
            var el = field(name);
            if (!el) return null;
            if (el.type === 'checkbox') return el.checked ? '1' : '0';
            if (el.tagName === 'SELECT') return el.value ? (el.options[el.selectedIndex] || {}).text : '';
            return el.value;
        };

        var show = function (j) {
            var rows = '';
            Object.keys(j.fields).forEach(function (k) {
                var f = j.fields[k];
                var el = field(k);
                var now = current(k);
                if (!el) return; // πεδίο που δεν υπάρχει στη φόρμα (π.χ. κατάσταση μητρώου): αποθηκεύεται από τη σελίδα «Ενημέρωση από ΑΑΔΕ/ΓΕΜΗ»
                var same = String(now || '').trim().toLowerCase() === String(el.tagName === 'SELECT' ? f.display : f.value).trim().toLowerCase();
                if (same) return;
                rows += '<tr><td><input type="checkbox" data-reg-pick="' + esc(k) + '" ' + (!now ? 'checked' : '') + '></td>'
                    + '<td><strong>' + esc(f.label) + '</strong></td><td class="muted">' + esc(now || '—') + '</td><td>' + esc(f.display) + '</td></tr>';
            });
            var warn = (j.test ? '<div class="alert alert-warning">Δοκιμαστική λειτουργία: ψεύτικα στοιχεία.</div>' : '')
                + Object.keys(j.errors || {}).map(function (s) { return '<div class="alert alert-danger">' + esc(s.toUpperCase()) + ': ' + esc(j.errors[s]) + '</div>'; }).join('');
            if (!rows) {
                out.innerHTML = warn + '<p class="small muted">' + 'Τα πεδία της φόρμας συμφωνούν ήδη με το μητρώο.' + '</p>';
                return;
            }
            out.innerHTML = warn + '<div class="table-wrap"><table class="table reg-diff"><thead><tr><th></th><th>Πεδίο</th><th>Τώρα</th><th>Μητρώο</th></tr></thead><tbody>' + rows + '</tbody></table></div>'
                + '<div class="flex gap" style="justify-content:flex-end;margin-top:8px"><button type="button" class="btn btn-ghost btn-sm" data-reg-close>Κλείσιμο</button>'
                + '<button type="button" class="btn btn-primary btn-sm" data-reg-apply>Συμπλήρωση επιλεγμένων</button></div>'
                + '<p class="small muted" style="margin:6px 0 0">Προεπιλεγμένα είναι τα κενά πεδία. Οι αλλαγές αποθηκεύονται με το κουμπί αποθήκευσης της φόρμας.</p>';
            out.querySelector('[data-reg-close]').onclick = function () { out.hidden = true; };
            out.querySelector('[data-reg-apply]').onclick = function () {
                var n = 0;
                out.querySelectorAll('[data-reg-pick]:checked').forEach(function (c) {
                    var k = c.dataset.regPick, el = field(k), v = j.fields[k].value;
                    if (!el) return;
                    if (el.type === 'checkbox') el.checked = String(v) === '1'; else el.value = v;
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                    el.classList.add('reg-filled');
                    n++;
                });
                out.innerHTML = '<p class="small" style="color:var(--success)">Συμπληρώθηκαν ' + n + ' πεδία· πατήστε Αποθήκευση για να μείνουν.</p>';
            };
        };
    }

    // ------------------------------------------------------------ μαζική εργασία
    var job = document.querySelector('[data-registry-job]');
    if (job && job.dataset.active === '1') {
        var labels = { updated: ['Ενημερώθηκε', 'badge-success'], unchanged: ['Χωρίς αλλαγές', 'badge-muted'], failed: ['Σφάλμα', 'badge-danger'] };
        var statusText = { queued: 'Σε αναμονή', running: 'Σε εξέλιξη', done: 'Ολοκληρώθηκε', cancelled: 'Ακυρώθηκε' };
        var seen = {};
        var set = function (sel, v) { var el = job.querySelector(sel); if (el) el.textContent = v; };
        var tbody = document.querySelector('[data-job-items]');
        var tick = function () {
            var body = new FormData();
            body.append('_token', csrf());
            fetch(job.dataset.stepUrl, { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-Token': csrf() } })
                .then(function (r) { return r.json(); })
                .then(function (s) {
                    var pct = s.total ? Math.floor(s.processed * 100 / s.total) : 0;
                    set('[data-job-processed]', s.processed); set('[data-job-pct]', pct); set('[data-job-updated]', s.updated);
                    set('[data-job-failed]', s.failed); set('[data-job-unchanged]', Math.max(0, s.processed - s.updated - s.failed));
                    set('[data-job-status]', statusText[s.status] || s.status);
                    job.querySelector('[data-job-bar]').style.width = pct + '%';
                    (s.recent || []).slice().reverse().forEach(function (it) {
                        if (seen[it.id] || !tbody) return;
                        seen[it.id] = 1;
                        var l = labels[it.status] || [it.status, 'badge-muted'];
                        var tr = document.createElement('tr');
                        tr.innerHTML = '<td><a href="/crm/companies/' + it.id + '">' + esc(it.name) + '</a></td><td></td><td><span class="badge ' + l[1] + '">' + l[0] + '</span></td>'
                            + '<td class="small">' + (it.changes.length ? esc(it.changes.join(', ')) : '') + (it.message ? '<div class="' + (it.status === 'failed' ? 'text-danger' : 'muted') + '">' + esc(it.message) + '</div>' : '') + '</td>';
                        tbody.insertBefore(tr, tbody.firstChild);
                        var empty = document.querySelector('[data-job-empty]'); if (empty) empty.remove();
                    });
                    if (s.status === 'queued' || s.status === 'running') {
                        setTimeout(tick, s.busy ? 1500 : 200);
                    } else {
                        var hint = job.querySelector('[data-job-hint]'); if (hint) hint.remove();
                        setTimeout(function () { location.reload(); }, 800);
                    }
                })
                .catch(function () { setTimeout(tick, 4000); });
        };
        tick();
    }

    // ------------------------------------------------------------ μαζική ενημέρωση: αλλαγή κατάστασης ελέγχου → νέα μέτρηση/προεπισκόπηση
    var filt = document.querySelector('[data-reg-filters]');
    if (filt) {
        document.querySelectorAll('[data-reg-scope-pick]').forEach(function (r) {
            r.addEventListener('change', function () {
                filt.querySelector('[data-reg-scope]').value = r.value;
                filt.requestSubmit ? filt.requestSubmit() : filt.submit();
            });
        });
    }

    // ------------------------------------------------------------ δοκιμή σύνδεσης
    var test = document.querySelector('[data-registry-test]');
    if (test) {
        test.addEventListener('click', function (e) {
            var b = e.target.closest('[data-registry-test-btn]');
            if (!b) return;
            var o = test.querySelector('[data-registry-test-out]');
            var body = new FormData();
            body.append('_token', csrf());
            body.append('afm', test.querySelector('#rt_afm').value);
            body.append('source', b.dataset.registryTestBtn);
            o.textContent = 'Δοκιμή…';
            fetch('/crm/registry/test', { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-Token': csrf() } })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    o.innerHTML = j.ok ? '<span style="color:var(--success)">✓ Επιτυχία' + (j.test ? ' (δοκιμαστική λειτουργία)' : '') + ': ' + esc(j.name) + '</span>'
                        : '<span class="text-danger">✗ ' + esc(j.error || 'Αποτυχία') + '</span>';
                })
                .catch(function () { o.innerHTML = '<span class="text-danger">✗ Δεν ήταν δυνατή η δοκιμή.</span>'; });
        });
    }
})();
