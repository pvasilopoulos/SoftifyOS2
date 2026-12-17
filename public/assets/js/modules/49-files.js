/* Διαχείριση αρχείων: tab «Αρχεία» σε κάθε εγγραφή και κεντρική σελίδα /files */
(function () {
    'use strict';
    var roots = document.querySelectorAll('[data-fb]');
    if (!roots.length) return;

    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || (window.APP || {}).csrf || ''; };
    var toast = function (m, t) { if (m && window.toast) window.toast(m, t || 'success', 3000); };
    var ask = function (t) { return window.confirmDialog ? window.confirmDialog(t) : Promise.resolve(window.confirm(t)); };
    var HEADERS = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };
    var KIND_ICON = { pdf: 'file', image: 'image', doc: 'file', sheet: 'columns', slide: 'layers', arch: 'package', media: 'video', email: 'mail', other: 'paperclip' };
    var KIND_LABEL = { pdf: 'PDF', image: 'Εικόνα', doc: 'Έγγραφο', sheet: 'Φύλλο', slide: 'Παρουσίαση', arch: 'Συμπιεσμένο', media: 'Πολυμέσα', email: 'Email', other: 'Αρχείο' };

    function size(b) {
        var u = ['B', 'KB', 'MB', 'GB'], i = 0;
        while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
        return (i ? b.toLocaleString('el-GR', { maximumFractionDigits: b < 10 ? 1 : 0 }) : b) + ' ' + u[i];
    }
    function when(s) {
        if (!s) return '';
        var d = new Date(s.replace(' ', 'T')), now = new Date(), diff = (now - d) / 1000;
        if (diff < 60) return 'μόλις τώρα';
        if (diff < 3600) return 'πριν ' + Math.floor(diff / 60) + ' λεπ.';
        if (diff < 86400 && d.getDate() === now.getDate()) return 'σήμερα ' + d.toLocaleTimeString('el-GR', { hour: '2-digit', minute: '2-digit' });
        return d.toLocaleDateString('el-GR', { day: '2-digit', month: '2-digit', year: 'numeric' }) + ' ' + d.toLocaleTimeString('el-GR', { hour: '2-digit', minute: '2-digit' });
    }
    function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }

    function request(method, url, data) {
        var opt = { method: method, credentials: 'same-origin', headers: Object.assign({ 'X-CSRF-Token': csrf() }, HEADERS) };
        if (data) {
            var fd = data instanceof FormData ? data : new FormData();
            if (!(data instanceof FormData)) {
                Object.keys(data).forEach(function (k) {
                    var v = data[k];
                    if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); }); else if (v != null) fd.append(k, v);
                });
            }
            fd.append('_token', csrf());
            opt.body = fd;
        }
        return fetch(url, opt).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'Σφάλμα διακομιστή (' + r.status + ')' }; })
                .then(function (j) { if (!r.ok || j.ok === false) throw new Error(j.error || j.message || 'Σφάλμα'); return j; });
        });
    }

    // ------------------------------------------------------------------ modal
    function modal(html, cls) {
        var m = document.createElement('div');
        m.className = 'modal fb-modal';
        m.innerHTML = '<div class="modal-box modal-form ' + (cls || '') + '" role="dialog" aria-modal="true">' + html + '</div>';
        document.body.appendChild(m);
        var prev = document.activeElement;
        function close() { m.remove(); document.removeEventListener('keydown', onKey, true); if (prev && prev.focus) prev.focus(); }
        function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } }
        document.addEventListener('keydown', onKey, true);
        m.addEventListener('mousedown', function (e) { if (e.target === m) close(); });
        m.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', close); });
        var f = m.querySelector('input:not([type=hidden]), textarea, select, button');
        if (f) setTimeout(function () { f.focus(); if (f.select && f.type === 'text') f.select(); }, 30);
        m.close = close;
        return m;
    }
    function prompt(title, label, value, okText) {
        return new Promise(function (resolve) {
            var m = modal('<h3>' + esc(title) + '</h3><label class="field"><span>' + esc(label) + '</span><input type="text" class="input" value="' + esc(value || '') + '" maxlength="190"></label>' +
                '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>' + esc(okText || 'OK') + '</button></div>');
            var inp = m.querySelector('input');
            var ok = function () { var v = inp.value.trim(); m.close(); resolve(v); };
            m.querySelector('[data-ok]').addEventListener('click', ok);
            inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); ok(); } });
            m.querySelector('[data-close]').addEventListener('click', function () { resolve(null); });
        });
    }

    // ------------------------------------------------------------------ component
    function FileBrowser(root) {
        var $ = function (s) { return root.querySelector(s); };
        var $$ = function (s, el) { return Array.prototype.slice.call((el || root).querySelectorAll(s)); };
        var base = root.dataset.base;
        var type = root.dataset.type, id = root.dataset.id, all = root.dataset.all === '1';
        var maxBytes = parseInt(root.dataset.max, 10) || 0;
        // Επιτρεπόμενοι τύποι (Ρυθμίσεις → Αρχεία & ανεβάσματα)· κενό = όλοι. Ο server ελέγχει ξανά.
        var accept = (root.dataset.accept || '').split(',').filter(Boolean);
        if (accept.length) $$('[data-fb-input]').forEach(function (i) { i.accept = accept.join(','); });
        function typeOk(name) { if (!accept.length) return true; var m = /\.([a-z0-9]{1,15})$/i.exec(name); return !!m && accept.indexOf('.' + m[1].toLowerCase()) >= 0; }
        var ICONS = {};
        $$('[data-fb-icons] [data-i]').forEach(function (s) { ICONS[s.dataset.i] = s.innerHTML; });
        var ic = function (n) { return ICONS[n] || ''; };
        var KEY = 'softify.files.' + (all ? 'all' : type);
        var state = { cwd: '', q: '', kind: '', entity: '', user: '', period: '', sort: 'date', view: 'list', starred: false, trash: false };
        try { var saved = JSON.parse(localStorage.getItem('softify.files.view') || '{}'); if (saved.view) state.view = saved.view; if (saved.sort) state.sort = saved.sort; } catch (e) { /* */ }
        var data = { files: [], folders: [], can: {} };
        var sel = new Set();
        var visible = [];
        var body = $('[data-fb-body]');

        function persist() { localStorage.setItem('softify.files.view', JSON.stringify({ view: state.view, sort: state.sort })); }

        function load() {
            var q = all ? '' : 'type=' + encodeURIComponent(type) + '&id=' + encodeURIComponent(id);
            if (state.trash) q += (q ? '&' : '') + 'trash=1';
            return request('GET', base + '/data' + (q ? '?' + q : '')).then(function (j) {
                data = j;
                var known = new Set(j.files.map(function (f) { return f.id; }));
                sel.forEach(function (x) { if (!known.has(x)) sel.delete(x); });
                $('[data-fb-upload]').hidden = !j.can.upload || all || state.trash;
                $('[data-fb-newfolder]').hidden = !j.can.upload || all || state.trash;
                $('[data-fb-trash]').hidden = !j.can.delete;
                if (!state.trash && !all) updateCount(j.files.length);
                render();
            }).catch(function (e) { body.innerHTML = '<div class="empty small"><p class="muted">' + esc(e.message) + '</p></div>'; });
        }
        function updateCount(n) {
            document.querySelectorAll('[data-fb-count="' + type + ':' + id + '"]').forEach(function (el) { el.textContent = n; el.hidden = !n; });
        }

        // ---------------------------------------------------------- φιλτράρισμα
        function matches(f) {
            if (state.kind && f.kind !== state.kind) return false;
            if (state.starred && !f.starred) return false;
            if (state.entity && (!f.entity || f.entity.type !== state.entity)) return false;
            if (state.user && f.uploader !== state.user) return false;
            if (state.period) {
                var d = new Date(f.updated_at.replace(' ', 'T'));
                if ((Date.now() - d) / 864e5 > +state.period) return false;
            }
            if (state.q) {
                var hay = norm([f.name, f.description, f.tags.join(' '), f.folder, f.uploader, f.entity ? f.entity.label : ''].join(' '));
                if (!norm(state.q).split(/\s+/).every(function (w) { return hay.indexOf(w) !== -1; })) return false;
            }
            return true;
        }
        function sorter(a, b) {
            switch (state.sort) {
                case 'name': return a.name.localeCompare(b.name, 'el', { numeric: true });
                case 'size': return b.size - a.size;
                case 'type': return (a.kind + a.ext).localeCompare(b.kind + b.ext) || a.name.localeCompare(b.name, 'el');
                case 'date_asc': return a.updated_at < b.updated_at ? -1 : 1;
                default: return a.updated_at < b.updated_at ? 1 : -1;
            }
        }
        var flat = function () { return all || state.trash || !!state.q || !!state.kind || state.starred || !!state.period; };

        // ---------------------------------------------------------- render
        function render() {
            var files = data.files.filter(matches);
            var folders = [];
            if (!flat()) {
                files = files.filter(function (f) { return f.folder === state.cwd; });
                var prefix = state.cwd ? state.cwd + '/' : '';
                folders = data.folders.filter(function (p) { return p.indexOf(prefix) === 0 && p.length > prefix.length && p.slice(prefix.length).indexOf('/') === -1; });
            }
            files.sort(sorter);
            visible = files;
            renderPath();
            var total = files.reduce(function (s, f) { return s + f.size; }, 0);
            $('[data-fb-summary]').textContent = state.trash
                ? 'Κάδος: ' + files.length + ' αρχεία · ' + size(total) + '. Τα αρχεία στον κάδο μπορούν να επαναφερθούν ή να διαγραφούν οριστικά.'
                : files.length + (files.length === 1 ? ' αρχείο' : ' αρχεία') + ' · ' + size(total) + (data.limited ? ' · εμφανίζονται τα 1.000 πιο πρόσφατα' : '');
            root.classList.toggle('fb-grid', state.view === 'grid');
            root.classList.toggle('fb-in-trash', state.trash);
            $$('[data-fb-view]').forEach(function (b) { b.classList.toggle('active', b.dataset.fbView === state.view); });
            $('[data-fb-trash]').classList.toggle('active', state.trash);
            $('[data-fb-trash] span').textContent = state.trash ? 'Πίσω στα αρχεία' : 'Κάδος';

            if (!files.length && !folders.length) {
                var empty = state.trash ? 'Ο κάδος είναι άδειος.'
                    : data.files.length || state.cwd ? 'Κανένα αρχείο με αυτά τα φίλτρα' + (state.cwd ? ' σε αυτόν τον φάκελο' : '') + '.'
                    : 'Δεν υπάρχουν αρχεία ακόμη.';
                var canUp = data.can.upload && !all && !state.trash;
                body.innerHTML = '<div class="fb-empty">' + ic(state.trash ? 'trash' : 'folder') + '<p>' + esc(empty) + '</p>' +
                    (canUp ? '<p class="muted small">Σύρετε αρχεία εδώ, επικολλήστε (Ctrl+V) ή πατήστε «Ανέβασμα».</p>' : '') + '</div>';
                renderBulk();
                return;
            }
            var head = state.view === 'list'
                ? '<div class="fb-head"><label class="fb-check"><input type="checkbox" data-fb-all aria-label="Επιλογή όλων"></label><span>Όνομα</span>' +
                  (all ? '<span class="fb-col-ent">Εγγραφή</span>' : '') + '<span class="fb-col-size">Μέγεθος</span><span class="fb-col-by">Από</span><span class="fb-col-date">' + (state.trash ? 'Διαγράφηκε' : 'Τροποποίηση') + '</span><span></span></div>'
                : '';
            body.innerHTML = head + '<ul class="fb-items">' + folders.map(folderItem).join('') + files.map(fileItem).join('') + '</ul>';
            renderBulk();
        }

        function renderPath() {
            var el = $('[data-fb-path]');
            if (all || state.trash || flat()) {
                el.innerHTML = flat() && !all && !state.trash ? '<span class="muted small">' + ic('search') + ' Αποτελέσματα σε όλους τους φακέλους</span>' : '';
                el.hidden = !el.innerHTML;
                return;
            }
            el.hidden = false;
            var parts = state.cwd ? state.cwd.split('/') : [];
            var html = '<button type="button" class="fb-crumb" data-fb-cd="" data-fb-dropfolder="">' + ic('folder') + ' Αρχεία</button>';
            parts.forEach(function (p, i) {
                var path = parts.slice(0, i + 1).join('/');
                html += '<span class="fb-sep">/</span><button type="button" class="fb-crumb" data-fb-cd="' + esc(path) + '" data-fb-dropfolder="' + esc(path) + '">' + esc(p) + '</button>';
            });
            el.innerHTML = html;
        }

        function folderItem(p) {
            var name = p.split('/').pop();
            var prefix = p + '/';
            var count = data.files.filter(function (f) { return f.folder === p || f.folder.indexOf(prefix) === 0; }).length;
            var acts = data.can.edit
                ? '<div class="fb-acts"><button type="button" class="btn-icon" data-fb-frename="' + esc(p) + '" title="Μετονομασία">' + ic('edit') + '</button>' +
                  '<button type="button" class="btn-icon" data-fb-fdelete="' + esc(p) + '" title="Διαγραφή φακέλου">' + ic('trash') + '</button></div>'
                : '';
            return '<li class="fb-item fb-folder" data-fb-cd="' + esc(p) + '" data-fb-dropfolder="' + esc(p) + '" tabindex="0">' +
                '<span class="fb-check"></span><span class="fb-icon k-folder">' + ic('folder') + '</span>' +
                '<span class="fb-main"><span class="fb-name">' + esc(name) + '</span><span class="fb-sub muted">' + count + (count === 1 ? ' αρχείο' : ' αρχεία') + '</span></span>' +
                (all ? '<span class="fb-col-ent"></span>' : '') + '<span class="fb-col-size muted">—</span><span class="fb-col-by"></span><span class="fb-col-date"></span>' + acts + '</li>';
        }

        function fileItem(f) {
            var thumb = f.image && state.view === 'grid'
                ? '<span class="fb-thumb"><img loading="lazy" alt="" src="' + base + '/' + f.id + '/preview"></span>'
                : '<span class="fb-icon k-' + f.kind + '">' + ic(KIND_ICON[f.kind] || 'file') + '<b>' + esc(f.ext || '?') + '</b></span>';
            var tags = f.tags.map(function (t) { return '<span class="fb-tag" data-fb-tagq="' + esc(t) + '">' + esc(t) + '</span>'; }).join('');
            var sub = [];
            if (flat() && f.folder && !all) sub.push(ic('folder') + ' ' + esc(f.folder));
            if (f.version > 1) sub.push('<span class="fb-ver" data-fb-act="versions" title="Ιστορικό εκδόσεων">v' + f.version + '</span>');
            if (f.description) sub.push('<span class="fb-desc" title="' + esc(f.description) + '">' + esc(f.description) + '</span>');
            var ent = all ? '<span class="fb-col-ent">' + (f.entity ? '<a href="' + esc(f.entity.url) + (f.entity.type === 'org' ? '' : '#files') + '" class="fb-ent">' + ic(f.entity.icon) + '<span><small>' + esc(f.entity.type_label) + '</small>' + esc(f.entity.label) + '</span></a>' : '') + '</span>' : '';
            var acts = state.trash
                ? '<button type="button" class="btn-icon" data-fb-act="restore" title="Επαναφορά">' + ic('refresh') + '</button>' +
                  '<button type="button" class="btn-icon danger" data-fb-act="purge" title="Οριστική διαγραφή">' + ic('trash') + '</button>'
                : (f.inline ? '<button type="button" class="btn-icon" data-fb-act="preview" title="Προεπισκόπηση">' + ic('eye') + '</button>' : '') +
                  '<a class="btn-icon" href="' + base + '/' + f.id + '/download" title="Λήψη" data-fb-dl>' + ic('download') + '</a>' +
                  '<div class="dropdown fb-more"><button type="button" class="btn-icon" data-fb-menu title="Περισσότερα" aria-haspopup="true">' + ic('more') + '</button>' +
                  '<div class="dropdown-menu">' +
                  '<button type="button" data-fb-act="details">' + ic('edit') + ' Λεπτομέρειες & επεξεργασία</button>' +
                  (data.can.upload ? '<button type="button" data-fb-act="version">' + ic('upload') + ' Ανέβασμα νέας έκδοσης</button>' : '') +
                  '<button type="button" data-fb-act="versions">' + ic('clock') + ' Ιστορικό εκδόσεων</button>' +
                  '<button type="button" data-fb-act="copylink">' + ic('link') + ' Αντιγραφή συνδέσμου</button>' +
                  (data.can.delete ? '<button type="button" class="danger" data-fb-act="delete">' + ic('trash') + ' Μεταφορά στον κάδο</button>' : '') +
                  '</div></div>';
            return '<li class="fb-item fb-file' + (sel.has(f.id) ? ' is-selected' : '') + '" data-fid="' + f.id + '"' + (data.can.edit && !all && !state.trash ? ' draggable="true"' : '') + '>' +
                '<label class="fb-check"><input type="checkbox" data-fb-sel' + (sel.has(f.id) ? ' checked' : '') + ' aria-label="Επιλογή"></label>' + thumb +
                '<span class="fb-main"><span class="fb-name-row">' +
                '<button type="button" class="fb-name" data-fb-act="' + (state.trash ? 'details' : f.inline ? 'preview' : 'details') + '" title="' + esc(f.name) + '">' + esc(f.name) + '</button>' +
                '<button type="button" class="fb-star' + (f.starred ? ' on' : '') + '" data-fb-act="star" title="' + (f.starred ? 'Αφαίρεση αστεριού' : 'Αστέρι') + '">' + ic('star') + '</button></span>' +
                '<span class="fb-sub muted">' + sub.join('<i>·</i>') + tags + '<span class="fb-meta-m">' + size(f.size) + ' · ' + esc(when(f.updated_at)) + '</span></span></span>' +
                ent + '<span class="fb-col-size muted">' + size(f.size) + '</span>' +
                '<span class="fb-col-by muted">' + esc(f.uploader || '—') + '</span>' +
                '<span class="fb-col-date muted" title="Ανέβηκε ' + esc(f.created_at) + '">' + esc(when(state.trash ? f.deleted_at : f.updated_at)) + '</span>' +
                '<div class="fb-acts">' + acts + '</div></li>';
        }

        function renderBulk() {
            var bar = $('[data-fb-bulk]');
            bar.hidden = !sel.size;
            $('[data-fb-selcount]').textContent = sel.size + ' επιλεγμένα';
            $$('[data-fb-bulk-do]', bar).forEach(function (b) {
                var d = b.dataset.fbBulkDo, need = b.dataset.need;
                var trashOnly = d === 'restore' || d === 'purge';
                b.hidden = (need && !data.can[need]) || (state.trash ? !trashOnly : trashOnly) || ((d === 'move') && all);
            });
            var a = $('[data-fb-all]');
            if (a) {
                var ids = visible.map(function (f) { return f.id; });
                var n = ids.filter(function (x) { return sel.has(x); }).length;
                a.checked = n && n === ids.length;
                a.indeterminate = n > 0 && n < ids.length;
            }
        }

        var byId = function (fid) { return data.files.find(function (f) { return f.id === +fid; }); };

        // ---------------------------------------------------------- ανέβασμα
        var queue = [], busy = false, done = 0, failed = [];
        function upload(fileList, folder, replaceId) {
            if (!data.can.upload) return;
            Array.prototype.forEach.call(fileList, function (file) {
                if (maxBytes && file.size > maxBytes) { failed.push(file.name + ': μεγαλύτερο από ' + size(maxBytes)); return; }
                if (file.size && !typeOk(file.name)) { failed.push(file.name + ': ο τύπος δεν επιτρέπεται'); return; }
                if (!file.size && !file.type) { failed.push(file.name + ': οι φάκελοι δεν ανεβαίνουν, επιλέξτε τα αρχεία τους'); return; }
                queue.push({ file: file, folder: folder == null ? state.cwd : folder, replace: replaceId || null });
            });
            if (!busy) next();
            else showProgress(0);
            if (!queue.length && !busy && failed.length) finish();
        }
        function showProgress(pct, name) {
            var p = $('[data-fb-progress]');
            p.hidden = false;
            var totalN = done + queue.length + (busy ? 1 : 0);
            $('[data-fb-progress-text]').textContent = 'Ανέβασμα ' + Math.min(done + 1, totalN) + ' από ' + totalN + (name ? ': ' + name : '') + ' · ' + Math.round(pct) + '%';
            $('[data-fb-progress-bar]').style.width = Math.round(((done + pct / 100) / Math.max(totalN, 1)) * 100) + '%';
        }
        function next() {
            var job = queue.shift();
            if (!job) { busy = false; finish(); return; }
            busy = true;
            var fd = new FormData();
            fd.append('_token', csrf());
            fd.append('files[]', job.file, job.file.name);
            if (job.replace) fd.append('replace', job.replace);
            else { fd.append('type', type); fd.append('id', id); fd.append('folder', job.folder); }
            var xhr = new XMLHttpRequest();
            xhr.open('POST', base + '/upload');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-Token', csrf());
            xhr.upload.onprogress = function (e) { if (e.lengthComputable) showProgress(e.loaded / e.total * 100, job.file.name); };
            xhr.onload = function () {
                var j = {};
                try { j = JSON.parse(xhr.responseText); } catch (e) { j = { ok: false, error: xhr.status === 413 ? 'Πολύ μεγάλο αρχείο για τον διακομιστή' : 'Σφάλμα (' + xhr.status + ')' }; }
                if (xhr.status >= 400 || j.ok === false) { var er = j.error || 'σφάλμα'; failed.push(er.indexOf(job.file.name) === 0 ? er : job.file.name + ': ' + er); }
                else { done++; if (j.message && /Προσοχή/.test(j.message)) toast(j.message, 'warning'); }
                next();
            };
            xhr.onerror = function () { failed.push(job.file.name + ': σφάλμα δικτύου'); next(); };
            showProgress(0, job.file.name);
            xhr.send(fd);
        }
        function finish() {
            $('[data-fb-progress]').hidden = true;
            if (done) toast(done === 1 ? 'Ανέβηκε 1 αρχείο.' : 'Ανέβηκαν ' + done + ' αρχεία.');
            if (failed.length) {
                var m = modal('<h3>Κάποια αρχεία δεν ανέβηκαν</h3><ul class="fb-errlist">' + failed.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' +
                    '<div class="modal-actions"><button type="button" class="btn btn-primary" data-close>OK</button></div>');
                void m;
            }
            done = 0; failed = [];
            load();
        }

        // ---------------------------------------------------------- ενέργειες
        function act(name, f, el) {
            switch (name) {
                case 'preview': return preview(f);
                case 'details': return details(f);
                case 'versions': return versions(f);
                case 'version': {
                    var inp = document.createElement('input');
                    inp.type = 'file';
                    inp.addEventListener('change', function () { if (inp.files.length) upload([inp.files[0]], null, f.id); });
                    inp.click();
                    return;
                }
                case 'star':
                    f.starred = !f.starred;
                    el.classList.toggle('on', f.starred);
                    return request('POST', base + '/' + f.id + '/update', { starred: f.starred ? '1' : '0' }).catch(function (e) { toast(e.message, 'error'); f.starred = !f.starred; render(); });
                case 'copylink':
                    var link = location.origin + base + '/' + f.id + '/download';
                    (navigator.clipboard ? navigator.clipboard.writeText(link) : Promise.reject()).then(function () { toast('Ο σύνδεσμος αντιγράφηκε (ανοίγει μόνο για χρήστες με πρόσβαση).'); }, function () { window.prompt('Σύνδεσμος', link); });
                    return;
                case 'delete':
                    return ask('Μεταφορά του «' + f.name + '» στον κάδο;').then(function (ok) {
                        if (ok) request('POST', base + '/' + f.id + '/delete', {}).then(function (j) { toast(j.message); load(); }, function (e) { toast(e.message, 'error'); });
                    });
                case 'restore': return bulk('restore', [f.id]);
                case 'purge': return bulk('purge', [f.id]);
            }
        }

        function bulk(doIt, ids, extra) {
            ids = ids || Array.from(sel);
            if (!ids.length) return;
            if (doIt === 'zip') {
                window.location.href = base + '/zip?' + ids.map(function (x) { return 'ids[]=' + x; }).join('&');
                return;
            }
            var go = function () {
                return request('POST', base + '/bulk', Object.assign({ do: doIt, ids: ids }, extra || {})).then(function (j) {
                    toast(j.message);
                    if (!/star/.test(doIt)) sel.clear();
                    load();
                }, function (e) { toast(e.message, 'error'); });
            };
            if (doIt === 'purge') return ask('Οριστική διαγραφή ' + ids.length + (ids.length === 1 ? ' αρχείου' : ' αρχείων') + ' μαζί με όλες τις εκδόσεις; Δεν αναιρείται.').then(function (ok) { if (ok) go(); });
            if (doIt === 'delete') return ask('Μεταφορά ' + ids.length + (ids.length === 1 ? ' αρχείου' : ' αρχείων') + ' στον κάδο;').then(function (ok) { if (ok) go(); });
            if (doIt === 'move') return chooseFolder(ids.length).then(function (p) { if (p != null) { extra = { folder: p }; return request('POST', base + '/bulk', { do: 'move', ids: ids, folder: p }).then(function (j) { toast(j.message); sel.clear(); load(); }, function (e) { toast(e.message, 'error'); }); } });
            if (doIt === 'tag') return prompt('Προσθήκη ετικέτας', 'Ετικέτες (χωρισμένες με κόμμα)', '', 'Προσθήκη').then(function (t) { if (t) { request('POST', base + '/bulk', { do: 'tag', ids: ids, tags: t }).then(function (j) { toast(j.message); load(); }, function (e) { toast(e.message, 'error'); }); } });
            return go();
        }

        function chooseFolder(n) {
            return new Promise(function (resolve) {
                var opts = ['<option value="">Αρχικός φάκελος</option>'].concat(data.folders.map(function (p) { return '<option value="' + esc(p) + '">' + esc(p.replace(/\//g, ' / ')) + '</option>'; }));
                var m = modal('<h3>Μετακίνηση ' + n + (n === 1 ? ' αρχείου' : ' αρχείων') + '</h3>' +
                    '<label class="field"><span>Φάκελος</span><select class="input">' + opts.join('') + '</select></label>' +
                    '<label class="field"><span>ή νέος φάκελος</span><input type="text" class="input" placeholder="π.χ. Συμβάσεις/2026" maxlength="190"></label>' +
                    '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>Μετακίνηση</button></div>');
                m.querySelector('select').value = state.cwd;
                m.querySelector('[data-ok]').addEventListener('click', function () {
                    var nw = m.querySelector('input').value.trim();
                    m.close();
                    resolve(nw || m.querySelector('select').value);
                });
                m.querySelector('[data-close]').addEventListener('click', function () { resolve(null); });
            });
        }

        function details(f) {
            var ro = !data.can.edit || state.trash;
            var dis = ro ? ' disabled' : '';
            var baseName = f.ext && f.name.toLowerCase().endsWith('.' + f.ext) ? f.name.slice(0, -(f.ext.length + 1)) : f.name;
            var folders = ['<option value="">Αρχικός φάκελος</option>'].concat(data.folders.map(function (p) { return '<option value="' + esc(p) + '"' + (p === f.folder ? ' selected' : '') + '>' + esc(p.replace(/\//g, ' / ')) + '</option>'; }));
            var m = modal(
                '<div class="fb-det-head"><span class="fb-icon k-' + f.kind + '">' + ic(KIND_ICON[f.kind] || 'file') + '<b>' + esc(f.ext || '?') + '</b></span>' +
                '<div><h3>' + esc(f.name) + '</h3><p class="muted small">' + esc(KIND_LABEL[f.kind]) + ' · ' + size(f.size) + ' · v' + f.version + ' · ' + f.downloads + ' λήψεις</p></div>' +
                '<button type="button" class="btn-icon" data-close title="Κλείσιμο">' + ic('x') + '</button></div>' +
                (f.image ? '<img class="fb-det-img" alt="" src="' + base + '/' + f.id + '/preview">' : '') +
                '<label class="field"><span>Όνομα</span><div class="fb-namefield"><input type="text" class="input" name="name" value="' + esc(baseName) + '" maxlength="190"' + dis + '>' + (f.ext ? '<span>.' + esc(f.ext) + '</span>' : '') + '</div></label>' +
                (all ? '' : '<label class="field"><span>Φάκελος</span><select class="input" name="folder"' + dis + '>' + folders.join('') + '</select></label>') +
                '<label class="field"><span>Περιγραφή</span><textarea class="input" name="description" rows="3" maxlength="1000"' + dis + '>' + esc(f.description) + '</textarea></label>' +
                '<label class="field"><span>Ετικέτες</span><input type="text" class="input" name="tags" value="' + esc(f.tags.join(', ')) + '" placeholder="π.χ. σύμβαση, υπογεγραμμένο"' + dis + '></label>' +
                '<dl class="fb-det-meta">' +
                '<dt>Ανέβηκε</dt><dd>' + esc(when(f.created_at)) + (f.uploader ? ' από ' + esc(f.uploader) : '') + '</dd>' +
                '<dt>Τελευταία αλλαγή</dt><dd>' + esc(when(f.updated_at)) + '</dd>' +
                '<dt>Τύπος</dt><dd>' + esc(f.mime) + '</dd>' +
                (f.entity ? '<dt>Εγγραφή</dt><dd><a href="' + esc(f.entity.url) + '">' + esc(f.entity.type_label + ': ' + f.entity.label) + '</a></dd>' : '') +
                '</dl>' +
                '<div class="modal-actions">' +
                (state.trash ? '' : '<a class="btn btn-ghost" href="' + base + '/' + f.id + '/download">' + ic('download') + ' Λήψη</a>') +
                '<button type="button" class="btn btn-ghost" data-close>' + (ro ? 'Κλείσιμο' : 'Άκυρο') + '</button>' +
                (ro ? '' : '<button type="button" class="btn btn-primary" data-ok>Αποθήκευση</button>') + '</div>', 'fb-det');
            var ok = m.querySelector('[data-ok]');
            if (ok) ok.addEventListener('click', function () {
                var payload = {};
                m.querySelectorAll('[name]').forEach(function (el) { payload[el.name] = el.value; });
                if (f.ext) payload.name = payload.name.trim() + '.' + f.ext;
                ok.disabled = true;
                request('POST', base + '/' + f.id + '/update', payload).then(function (j) { m.close(); toast(j.message || 'Αποθηκεύτηκε.'); load(); }, function (e) { ok.disabled = false; toast(e.message, 'error'); });
            });
        }

        function versions(f) {
            var m = modal('<div class="fb-det-head"><div><h3>Ιστορικό εκδόσεων</h3><p class="muted small">' + esc(f.name) + '</p></div><button type="button" class="btn-icon" data-close>' + ic('x') + '</button></div><div data-v><div class="fb-loading muted"><span class="spinner"></span> Φόρτωση…</div></div>' +
                (data.can.upload ? '<div class="modal-actions"><button type="button" class="btn btn-primary" data-newver>' + ic('upload') + ' Νέα έκδοση</button></div>' : ''), 'fb-versions');
            var nv = m.querySelector('[data-newver]');
            if (nv) nv.addEventListener('click', function () { m.close(); act('version', f); });
            request('GET', base + '/' + f.id + '/versions').then(function (j) {
                var row = function (v, cur) {
                    return '<li class="fb-vrow' + (cur ? ' is-current' : '') + '"><span class="fb-vbadge">v' + v.version + '</span><div><strong>' + esc(v.name) + '</strong><span class="muted small">' +
                        esc(when(v.at)) + (v.by ? ' · ' + esc(v.by) : '') + ' · ' + esc(v.size_label) + '</span></div>' +
                        (cur ? '<span class="badge">Τρέχουσα</span>' : '<a class="btn-icon" title="Λήψη" href="' + base + '/' + f.id + '/versions/' + v.version + '">' + ic('download') + '</a>' +
                            (data.can.edit ? '<button type="button" class="btn btn-ghost btn-sm" data-restore="' + v.version + '">Επαναφορά</button>' : '')) + '</li>';
                };
                m.querySelector('[data-v]').innerHTML = '<ul class="fb-vlist">' + row(j.current, true) + j.versions.map(function (v) { return row(v, false); }).join('') + '</ul>' +
                    (j.versions.length ? '' : '<p class="muted small">Δεν υπάρχουν προηγούμενες εκδόσεις. Ανεβάστε νέα έκδοση για να κρατηθεί ιστορικό.</p>');
                m.querySelectorAll('[data-restore]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        ask('Επαναφορά της v' + b.dataset.restore + ' ως τρέχουσας; Η σημερινή έκδοση θα κρατηθεί στο ιστορικό.').then(function (ok) {
                            if (ok) request('POST', base + '/' + f.id + '/versions/' + b.dataset.restore + '/restore', {}).then(function (r) { m.close(); toast(r.message); load(); }, function (e) { toast(e.message, 'error'); });
                        });
                    });
                });
            }, function (e) { m.querySelector('[data-v]').innerHTML = '<p class="ca-ai-err">' + esc(e.message) + '</p>'; });
        }

        function preview(f) {
            var list = visible.filter(function (x) { return x.inline; });
            var idx = Math.max(0, list.findIndex(function (x) { return x.id === f.id; }));
            var m = modal('<div class="fb-pv-head"><strong data-pv-name></strong><span class="muted small" data-pv-meta></span><span class="fb-pv-nav">' +
                '<button type="button" class="btn-icon" data-pv-prev title="Προηγούμενο (←)">' + ic('chevron') + '</button><span class="muted small" data-pv-pos></span>' +
                '<button type="button" class="btn-icon fb-next" data-pv-next title="Επόμενο (→)">' + ic('chevron') + '</button></span>' +
                '<a class="btn-icon" data-pv-dl title="Λήψη">' + ic('download') + '</a><button type="button" class="btn-icon" data-close title="Κλείσιμο (Esc)">' + ic('x') + '</button></div>' +
                '<div class="fb-pv-body" data-pv-body></div>', 'fb-preview');
            function show() {
                var x = list[idx];
                var url = base + '/' + x.id + '/preview';
                m.querySelector('[data-pv-name]').textContent = x.name;
                m.querySelector('[data-pv-meta]').textContent = size(x.size) + ' · ' + when(x.updated_at);
                m.querySelector('[data-pv-pos]').textContent = list.length > 1 ? (idx + 1) + ' / ' + list.length : '';
                m.querySelector('[data-pv-dl]').href = base + '/' + x.id + '/download';
                m.querySelector('[data-pv-prev]').hidden = m.querySelector('[data-pv-next]').hidden = list.length < 2;
                var b = m.querySelector('[data-pv-body]');
                if (x.image) b.innerHTML = '<img alt="' + esc(x.name) + '" src="' + url + '">';
                else if (/^video\//.test(x.mime)) b.innerHTML = '<video controls src="' + url + '"></video>';
                else if (/^audio\//.test(x.mime)) b.innerHTML = '<audio controls src="' + url + '"></audio>';
                else b.innerHTML = '<iframe title="' + esc(x.name) + '" src="' + url + '"></iframe>';
            }
            var go = function (d) { idx = (idx + d + list.length) % list.length; show(); };
            m.querySelector('[data-pv-prev]').addEventListener('click', function () { go(-1); });
            m.querySelector('[data-pv-next]').addEventListener('click', function () { go(1); });
            m.addEventListener('keydown', function (e) { if (e.key === 'ArrowLeft') go(-1); if (e.key === 'ArrowRight') go(1); });
            m.tabIndex = -1;
            m.focus();
            show();
        }

        // ---------------------------------------------------------- συμβάντα
        root.addEventListener('click', function (e) {
            var t = e.target;
            var menuBtn = t.closest('[data-fb-menu]');
            var own = menuBtn && menuBtn.parentNode;
            closeMenus(own);
            if (own) { own.classList.toggle('open'); e.stopPropagation(); return; }

            var tq = t.closest('[data-fb-tagq]');
            if (tq) { state.q = tq.dataset.fbTagq; $('[data-fb-q]').value = state.q; render(); return; }
            var a = t.closest('[data-fb-act]');
            if (a) {
                var item = a.closest('[data-fid]');
                var f = item && byId(item.dataset.fid);
                if (f) { e.preventDefault(); closeMenus(); act(a.dataset.fbAct, f, a); }
                return;
            }
            var fr = t.closest('[data-fb-frename]');
            if (fr) {
                e.stopPropagation();
                var old = fr.dataset.fbFrename;
                prompt('Μετονομασία φακέλου', 'Διαδρομή φακέλου', old, 'Μετονομασία').then(function (p) {
                    if (p && p !== old) request('POST', base + '/folder', { type: type, id: id, rename_from: old, path: p }).then(function (j) { toast(j.message); load(); }, function (er) { toast(er.message, 'error'); });
                });
                return;
            }
            var fd = t.closest('[data-fb-fdelete]');
            if (fd) {
                e.stopPropagation();
                ask('Διαγραφή του φακέλου «' + fd.dataset.fbFdelete + '»; Τα αρχεία του θα μεταφερθούν ένα επίπεδο πάνω.').then(function (ok) {
                    if (ok) request('POST', base + '/folder', { type: type, id: id, delete: fd.dataset.fbFdelete }).then(function (j) { toast(j.message); load(); }, function (er) { toast(er.message, 'error'); });
                });
                return;
            }
            var cd = t.closest('[data-fb-cd]');
            if (cd && !t.closest('.fb-acts')) { state.cwd = cd.dataset.fbCd; sel.clear(); render(); return; }
            var bd = t.closest('[data-fb-bulk-do]');
            if (bd) { bulk(bd.dataset.fbBulkDo); return; }
            if (t.closest('[data-fb-bulk-clear]')) { sel.clear(); render(); return; }
            var v = t.closest('[data-fb-view]');
            if (v) { state.view = v.dataset.fbView; persist(); render(); return; }
            if (t.closest('[data-fb-starred]')) { state.starred = !state.starred; $('[data-fb-starred]').classList.toggle('active', state.starred); $('[data-fb-starred]').setAttribute('aria-pressed', state.starred); render(); return; }
            if (t.closest('[data-fb-trash]')) { state.trash = !state.trash; sel.clear(); body.innerHTML = '<div class="fb-loading muted"><span class="spinner"></span> Φόρτωση…</div>'; load(); return; }
            if (t.closest('[data-fb-newfolder]')) {
                prompt('Νέος φάκελος', state.cwd ? 'Μέσα στο «' + state.cwd + '»' : 'Όνομα φακέλου', '', 'Δημιουργία').then(function (p) {
                    if (!p) return;
                    var path = (state.cwd ? state.cwd + '/' : '') + p.replace(/^\/+/, '');
                    request('POST', base + '/folder', { type: type, id: id, path: path }).then(function (j) { toast(j.message); load(); }, function (er) { toast(er.message, 'error'); });
                });
            }
        });
        document.addEventListener('click', function (e) { if (!e.target.closest('.fb-more')) closeMenus(); });
        function closeMenus(except) { $$('.fb-more.open').forEach(function (d) { if (d !== except) d.classList.remove('open'); }); }
        root.addEventListener('keydown', function (e) {
            if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.fb-folder')) { e.preventDefault(); state.cwd = e.target.dataset.fbCd; render(); }
        });
        root.addEventListener('change', function (e) {
            var t = e.target;
            if (t.matches('[data-fb-sel]')) {
                var fid = +t.closest('[data-fid]').dataset.fid;
                if (t.checked) sel.add(fid); else sel.delete(fid);
                t.closest('.fb-item').classList.toggle('is-selected', t.checked);
                renderBulk();
            } else if (t.matches('[data-fb-all]')) {
                visible.forEach(function (f) { if (t.checked) sel.add(f.id); else sel.delete(f.id); });
                render();
            } else if (t.matches('[data-fb-input]')) {
                upload(t.files);
                t.value = '';
            } else if (t.matches('[data-fb-kind]')) { state.kind = t.value; render(); }
            else if (t.matches('[data-fb-entity]')) { state.entity = t.value; render(); }
            else if (t.matches('[data-fb-user]')) { state.user = t.value; render(); }
            else if (t.matches('[data-fb-period]')) { state.period = t.value; render(); }
            else if (t.matches('[data-fb-sort]')) { state.sort = t.value; persist(); render(); }
        });
        var qt;
        $('[data-fb-q]').addEventListener('input', function (e) { clearTimeout(qt); qt = setTimeout(function () { state.q = e.target.value.trim(); render(); }, 150); });
        $('[data-fb-sort]').value = state.sort;

        // drag & drop: αρχεία από τον υπολογιστή → ανέβασμα· γραμμές αρχείων → φάκελο (μετακίνηση)
        var drop = $('[data-fb-drop]'), depth = 0;
        var isFiles = function (e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1; };
        root.addEventListener('dragstart', function (e) {
            var it = e.target.closest && e.target.closest('.fb-file[draggable]');
            if (!it) return;
            var fid = +it.dataset.fid;
            var ids = sel.has(fid) ? Array.from(sel) : [fid];
            e.dataTransfer.setData('text/x-fb-ids', ids.join(','));
            e.dataTransfer.effectAllowed = 'move';
            root.classList.add('fb-dragging');
        });
        root.addEventListener('dragend', function () { root.classList.remove('fb-dragging'); $$('.fb-drop-target').forEach(function (x) { x.classList.remove('fb-drop-target'); }); });
        root.addEventListener('dragenter', function (e) {
            if (isFiles(e) && data.can.upload && !all && !state.trash) {
                depth++;
                drop.hidden = false;
                $('[data-fb-drop-where]').textContent = state.cwd ? 'στον φάκελο «' + state.cwd + '»' : '';
            }
        });
        root.addEventListener('dragleave', function (e) { if (isFiles(e) && --depth <= 0) { depth = 0; drop.hidden = true; } });
        root.addEventListener('dragover', function (e) {
            var target = e.target.closest && e.target.closest('[data-fb-dropfolder]');
            if (isFiles(e) && data.can.upload && !all && !state.trash) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; }
            else if (target && root.classList.contains('fb-dragging')) {
                e.preventDefault();
                $$('.fb-drop-target').forEach(function (x) { if (x !== target) x.classList.remove('fb-drop-target'); });
                target.classList.add('fb-drop-target');
            }
        });
        root.addEventListener('drop', function (e) {
            var target = e.target.closest && e.target.closest('[data-fb-dropfolder]');
            var ids = e.dataTransfer.getData('text/x-fb-ids');
            if (ids && target) {
                e.preventDefault();
                var folder = target.dataset.fbDropfolder;
                request('POST', base + '/bulk', { do: 'move', ids: ids.split(','), folder: folder }).then(function (j) { toast(j.message); sel.clear(); load(); }, function (er) { toast(er.message, 'error'); });
                return;
            }
            if (isFiles(e)) {
                e.preventDefault();
                depth = 0; drop.hidden = true;
                if (data.can.upload && !all && !state.trash) upload(e.dataTransfer.files, target ? target.dataset.fbDropfolder : null);
            }
        });
        // Επικόλληση (Ctrl+V) εικόνας/αρχείων όταν το component είναι ορατό
        document.addEventListener('paste', function (e) {
            if (!root.offsetParent || all || state.trash || !data.can.upload) return;
            if (e.target.closest && e.target.closest('input, textarea, [contenteditable]')) return;
            var files = Array.prototype.slice.call((e.clipboardData && e.clipboardData.files) || []);
            if (!files.length) return;
            e.preventDefault();
            var stamp = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');
            upload(files.map(function (f, i) {
                if (f.name && f.name !== 'image.png') return f;
                var ext = (f.type.split('/')[1] || 'bin').replace('jpeg', 'jpg');
                return new File([f], 'Επικόλληση ' + stamp + (i ? '-' + i : '') + '.' + ext, { type: f.type });
            }));
        });

        load();
    }

    Array.prototype.forEach.call(roots, FileBrowser);
})();
