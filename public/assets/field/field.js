/* Εφαρμογή επισκέψεων (PWA): λίστα ημέρας, check-in/out με GPS, σημειώσεις, φωτογραφίες, υπογραφή, ουρά χωρίς σύνδεση */
(function () {
    'use strict';
    var root = document.querySelector('[data-fx]');
    if (!root) return;
    var BASE = root.dataset.base;
    var USER = root.dataset.user;
    var $ = function (s, el) { return (el || document).querySelector(s); };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    var nowIso = function () { var d = new Date(); return ymd(d) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()); };
    var uuid = function () {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 3 | 8)).toString(16); });
    };
    var DAYS = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];
    var GEN = ['Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
    var ICON = {
        nav: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>',
        call: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>',
        pin: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
        cam: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
        pen: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>',
        check: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
        clock: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        ext: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>'
    };

    var csrf = ($('meta[name="csrf-token"]') || {}).content || '';
    var date = ymd(new Date());
    var state = null;          // τελευταία δεδομένα server (+ εκκρεμείς ενέργειες)
    var here = null;           // τελευταία θέση {lat,lng,acc,at}
    var openId = null;         // ανοιχτή κάρτα (key)
    var syncing = false;
    var authLost = false;

    // ------------------------------------------------------------ IndexedDB ουρά
    var dbp = new Promise(function (res, rej) {
        if (!window.indexedDB) { rej(new Error('no idb')); return; }
        var r = indexedDB.open('fx-' + USER, 1);
        r.onupgradeneeded = function () { r.result.createObjectStore('queue', { keyPath: 'seq', autoIncrement: true }); r.result.createObjectStore('cache'); };
        r.onsuccess = function () { res(r.result); };
        r.onerror = function () { rej(r.error); };
    });
    function tx(store, mode, fn) {
        return dbp.then(function (db) {
            return new Promise(function (res, rej) {
                var t = db.transaction(store, mode), s = t.objectStore(store), out = fn(s);
                t.oncomplete = function () { res(out && 'result' in out ? out.result : out); };
                t.onerror = function () { rej(t.error); };
            });
        });
    }
    var queue = {
        all: function () { return tx('queue', 'readonly', function (s) { return s.getAll(); }).catch(function () { return []; }); },
        add: function (op) { return tx('queue', 'readwrite', function (s) { return s.add(op); }); },
        del: function (seq) { return tx('queue', 'readwrite', function (s) { return s.delete(seq); }); }
    };
    var cache = {
        get: function (k) { return tx('cache', 'readonly', function (s) { return s.get(k); }).catch(function () { return null; }); },
        set: function (k, v) { return tx('cache', 'readwrite', function (s) { return s.put(v, k); }).catch(function () {}); }
    };

    // ------------------------------------------------------------ βοηθητικά UI
    var toastEl = $('[data-fx-toast]'), toastT;
    function toast(msg, type) {
        toastEl.textContent = msg;
        toastEl.className = 'fx-toast ' + (type || '');
        toastEl.hidden = false;
        clearTimeout(toastT);
        toastT = setTimeout(function () { toastEl.hidden = true; }, 3200);
    }
    function vibrate() { if (navigator.vibrate) navigator.vibrate(30); }
    function meters(a, b) {
        var R = 6371000, r = Math.PI / 180, dLat = (b.lat - a.lat) * r, dLng = (b.lng - a.lng) * r;
        var x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 2 * R * Math.asin(Math.min(1, Math.sqrt(x)));
    }
    function distLabel(m) { return m < 1000 ? Math.round(m / 10) * 10 + ' μ.' : (m / 1000).toFixed(m < 10000 ? 1 : 0).replace('.', ',') + ' χλμ.'; }
    function hhmm(s) { return s ? s.slice(11, 16) : ''; }
    function mins(a, b) { return Math.max(0, Math.round((parseD(b) - parseD(a)) / 60000)); }
    function parseD(s) { var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(s || ''); return m ? new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)) : new Date(); }
    function durLabel(m) { return m < 60 ? m + '′' : Math.floor(m / 60) + 'ω ' + pad(m % 60) + '′'; }
    function mapsUrl(it) {
        if (it.lat != null) return 'https://www.google.com/maps/dir/?api=1&destination=' + it.lat + ',' + it.lng;
        return 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(it.address || it.company || '');
    }

    function locate(timeout) {
        return new Promise(function (res) {
            if (!navigator.geolocation) { res(null); return; }
            navigator.geolocation.getCurrentPosition(function (p) {
                here = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy), at: Date.now() };
                res(here);
            }, function () { res(here && Date.now() - here.at < 300000 ? here : null); }, { enableHighAccuracy: true, timeout: timeout || 12000, maximumAge: 60000 });
        });
    }

    // ------------------------------------------------------------ κατάσταση & ενέργειες
    function key(it) { return it.id ? 'a' + it.id : 'v' + it.visit.uuid; }
    function list() {
        if (!state) return [];
        var adhoc = (state.adhoc || []).map(function (v) {
            return { id: null, adhoc: true, type: 'meeting', type_label: 'Εκτός προγράμματος', color: '#10b981', subject: v.company || 'Επίσκεψη', company: v.company, branch: v.branch, address: v.address, time: hhmm(v.check_in_at), visit: v };
        });
        return state.items.concat(adhoc).sort(function (a, b) { return (a.time || '99') < (b.time || '99') ? -1 : 1; });
    }
    function findVisit(uuid) {
        var r = null;
        list().forEach(function (it) { if (it.visit && it.visit.uuid === uuid) r = it.visit; });
        return r;
    }
    // Εφαρμογή ενέργειας στην τοπική κατάσταση (άμεσα και πάλι μετά από ανανέωση, μέχρι να σταλεί)
    function apply(op) {
        if (!state || op.date !== state.date) return;
        if (op.op === 'checkin') {
            var v = { uuid: op.uuid, status: 'in', activity_id: op.activity_id || null, check_in_at: op.at, check_out_at: null, notes: '', photos: [], signed: false, signer_name: null, dist: null, pending: true };
            if (op.activity_id) {
                state.items.forEach(function (it) { if (it.id === op.activity_id && !it.visit) it.visit = v; });
            } else if (!(state.adhoc || []).some(function (x) { return x.uuid === op.uuid; })) {
                v.company = op.company; v.branch = op.branch; v.address = op.address; v.company_id = op.company_id; v.branch_id = op.branch_id;
                state.adhoc = (state.adhoc || []).concat([v]);
            }
            return;
        }
        var vis = findVisit(op.visit);
        if (!vis) return;
        vis.pending = true;
        if (op.op === 'notes') vis.notes = op.notes;
        if (op.op === 'checkout') {
            vis.status = 'done'; vis.check_out_at = op.at; vis.notes = op.notes;
            if (op.complete) state.items.forEach(function (it) { if (it.visit === vis) it.done = true; });
        }
        if (op.op === 'photo' && !vis.photos.some(function (p) { return p.uuid === op.uuid; })) vis.photos.push({ uuid: op.uuid, url: op.image, pending: true });
        if (op.op === 'signature') { vis.signed = true; vis.signer_name = op.signer_name; }
    }
    function enqueue(op) {
        op.date = op.date || date;
        apply(op);
        cache.set('day-' + date, stripPending(state));
        render();
        return queue.add(op).then(function () { badge(); sync(); }).catch(function () { toast('Δεν ήταν δυνατή η αποθήκευση στη συσκευή.', 'err'); });
    }
    function stripPending(s) { return s; }

    // ------------------------------------------------------------ συγχρονισμός
    function badge() {
        queue.all().then(function (q) {
            var net = $('[data-fx-net]'), span = net.querySelector('span');
            var off = !navigator.onLine;
            net.className = 'fx-net' + (off ? ' off' : '') + (q.length ? ' pending' : '') + (authLost ? ' err' : '');
            span.textContent = authLost ? 'Σύνδεση;' : (off ? 'Offline' : (q.length ? q.length + ' σε αναμονή' : 'Online'));
            var b = $('[data-fx-banner]');
            if (authLost) { b.hidden = false; b.className = 'fx-banner err'; b.innerHTML = 'Η σύνδεσή σας έληξε. <a href="' + BASE + '/login">Συνδεθείτε ξανά</a> — οι ενέργειές σας είναι αποθηκευμένες στη συσκευή.'; }
            else if (off) { b.hidden = false; b.className = 'fx-banner'; b.textContent = 'Χωρίς σύνδεση. Συνεχίστε κανονικά: οι ενέργειες θα σταλούν μόλις επανέλθει το δίκτυο.'; }
            else b.hidden = true;
        });
    }
    function sync() {
        if (syncing || !navigator.onLine || authLost) return Promise.resolve();
        syncing = true;
        return queue.all().then(function (ops) {
            var step = function (i) {
                if (i >= ops.length) return true;
                var op = ops[i];
                var body = Object.assign({}, op);
                delete body.seq; delete body.date; delete body.company; delete body.branch; delete body.address;
                return fetch(BASE + '/field/sync', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    body: JSON.stringify(body)
                }).then(function (r) {
                    if (r.status === 401 || r.status === 419 || r.redirected) { authLost = true; return false; }
                    return r.json().catch(function () { return { ok: false }; }).then(function (j) {
                        if (j.ok) {
                            if (op.op === 'checkin' && j.dist != null) { var v = findVisit(op.uuid); if (v) v.dist = j.dist; }
                            return queue.del(op.seq).then(function () { return step(i + 1); });
                        }
                        if (j.drop) { toast(j.error || 'Η ενέργεια απορρίφθηκε.', 'err'); return queue.del(op.seq).then(function () { return step(i + 1); }); }
                        return false; // retry αργότερα, με τη σειρά
                    });
                });
            };
            return step(0);
        }).catch(function () { return false; }).then(function (done) {
            syncing = false;
            badge();
            if (done) load(true);
        });
    }

    // ------------------------------------------------------------ φόρτωση ημέρας
    function load(quiet) {
        var d = date;
        var show = function (data) {
            if (d !== date) return;
            state = data;
            return queue.all().then(function (ops) { ops.forEach(apply); render(); });
        };
        if (!quiet && !state) cache.get('day-' + d).then(function (c) { if (c && !state) show(c); });
        return fetch(BASE + '/field/data?date=' + d, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (r.status === 401 || r.redirected) { authLost = true; badge(); throw new Error('auth'); }
                return r.json();
            })
            .then(function (j) {
                authLost = false;
                if (j.csrf) csrf = j.csrf;
                cache.set('day-' + d, j);
                return show(j);
            })
            .catch(function () {
                return cache.get('day-' + d).then(function (c) {
                    if (c) return show(c);
                    if (d === date && !state) { state = { date: d, items: [], adhoc: [] }; render(); }
                });
            })
            .then(badge);
    }

    function setDate(d) {
        date = d;
        state = null;
        openId = null;
        var dd = parseD(d + ' 00:00'), t = ymd(new Date()), tm = ymd(new Date(Date.now() + 864e5)), y = ymd(new Date(Date.now() - 864e5));
        $('[data-fx-date-label]').textContent = d === t ? 'Σήμερα' : d === tm ? 'Αύριο' : d === y ? 'Χθες' : DAYS[dd.getDay()];
        $('[data-fx-date-sub]').textContent = dd.getDate() + ' ' + GEN[dd.getMonth()];
        $('[data-fx-list]').innerHTML = '<div class="fx-skel"></div><div class="fx-skel"></div>';
        load();
    }

    // ------------------------------------------------------------ απόδοση λίστας
    function status(it) {
        if (it.visit && it.visit.status === 'in') return ['in', 'Σε εξέλιξη'];
        if (it.done || (it.visit && it.visit.status === 'done')) return ['done', 'Ολοκληρώθηκε'];
        return ['todo', 'Προγραμματισμένη'];
    }
    function render() {
        if (!state) return;
        var items = list();
        var total = items.length, done = items.filter(function (it) { return status(it)[0] === 'done'; }).length;
        $('[data-fx-done]').textContent = done;
        $('[data-fx-total]').textContent = total;
        $('[data-fx-bar]').style.width = (total ? done / total * 100 : 0) + '%';
        var el = $('[data-fx-list]');
        if (!items.length) {
            el.innerHTML = '<div class="fx-empty"><div class="fx-empty-ic">' + ICON.pin + '</div><h3>Καμία επίσκεψη</h3><p>Δεν υπάρχουν δραστηριότητες για αυτή την ημέρα. Πατήστε «Επίσκεψη» για επίσκεψη εκτός προγράμματος.</p></div>';
            return;
        }
        var active = items.filter(function (it) { return status(it)[0] === 'in'; })[0];
        var nextTodo = items.filter(function (it) { return status(it)[0] === 'todo'; })[0];
        el.innerHTML = items.map(function (it) {
            var st = status(it), v = it.visit;
            var dist = here && it.lat != null ? meters(here, it) : null;
            var h = '<article class="fx-card st-' + st[0] + (it === nextTodo && !active ? ' is-next' : '') + '" style="--c:' + esc(it.color) + '" data-key="' + esc(key(it)) + '">';
            h += '<div class="fx-card-time"><b>' + esc(it.time || '—') + '</b>' + (it.duration ? '<small>' + durLabel(it.duration) + '</small>' : '') + '<i class="fx-rail"></i></div>';
            h += '<div class="fx-card-main" data-open>';
            h += '<div class="fx-card-top"><span class="fx-type">' + esc(it.type_label) + '</span><span class="fx-st">' + (st[0] === 'in' ? '<i class="fx-live"></i>' : st[0] === 'done' ? ICON.check : '') + esc(st[1]) + '</span></div>';
            h += '<h3>' + esc(it.subject) + '</h3>';
            if (it.company) h += '<p class="fx-co">' + esc(it.company) + (it.branch ? ' · ' + esc(it.branch) : '') + '</p>';
            if (it.address) h += '<p class="fx-addr">' + ICON.pin + '<span>' + esc(it.address) + '</span>' + (dist != null ? '<em>' + distLabel(dist) + '</em>' : '') + '</p>';
            if (v && st[0] === 'in') h += '<p class="fx-timer" data-since="' + esc(v.check_in_at) + '">' + ICON.clock + ' Από ' + hhmm(v.check_in_at) + ' · <b>' + durLabel(mins(v.check_in_at, nowIso())) + '</b></p>';
            if (v && st[0] === 'done' && v.check_out_at) h += '<p class="fx-meta">' + hhmm(v.check_in_at) + '–' + hhmm(v.check_out_at) + ' · ' + durLabel(mins(v.check_in_at, v.check_out_at)) + (v.photos.length ? ' · ' + v.photos.length + ' φωτ.' : '') + (v.signed ? ' · υπογράφηκε' : '') + '</p>';
            if (v && v.pending) h += '<p class="fx-pend">Αναμονή αποστολής</p>';
            h += '</div><div class="fx-card-actions">';
            if (it.address || it.lat != null) h += '<a class="fx-act" href="' + esc(mapsUrl(it)) + '" target="_blank" rel="noopener" aria-label="Οδηγίες">' + ICON.nav + '</a>';
            if (it.phone) h += '<a class="fx-act" href="tel:' + esc(String(it.phone).replace(/[^\d+]/g, '')) + '" aria-label="Κλήση">' + ICON.call + '</a>';
            if (st[0] === 'todo' && !it.adhoc) h += '<button type="button" class="fx-act fx-go" data-checkin aria-label="Check-in">Check-in</button>';
            h += '</div></article>';
            return h;
        }).join('');
        if (openId) renderSheet();
    }

    // Χρονόμετρο ενεργών επισκέψεων
    setInterval(function () {
        document.querySelectorAll('[data-since]').forEach(function (p) { var b = p.querySelector('b'); if (b) b.textContent = durLabel(mins(p.dataset.since, nowIso())); });
    }, 30000);

    // ------------------------------------------------------------ λεπτομέρειες
    var sheet = $('[data-fx-sheet]');
    function item(k) { return list().filter(function (it) { return key(it) === k; })[0]; }
    function openSheet(k) { openId = k; renderSheet(); sheet.hidden = false; document.body.classList.add('fx-lock'); history.pushState({ fx: 'sheet' }, ''); }
    function closeSheets() {
        document.querySelectorAll('.fx-sheet').forEach(function (s) { s.hidden = true; });
        openId = null;
        document.body.classList.remove('fx-lock');
    }
    window.addEventListener('popstate', function () { if (!sheet.hidden || !$('[data-fx-places]').hidden || !$('[data-fx-sign]').hidden) closeSheets(); });

    function renderSheet() {
        var it = item(openId);
        if (!it) { closeSheets(); return; }
        // Μετά το check-in μιας επίσκεψης εκτός προγράμματος το κλειδί μένει ίδιο (v + uuid)
        var st = status(it), v = it.visit;
        $('[data-fx-sheet-title]').textContent = it.subject;
        var h = '<section class="fx-sec fx-info" style="--c:' + esc(it.color) + '">';
        h += '<div class="fx-card-top"><span class="fx-type">' + esc(it.type_label) + '</span><span class="fx-st st-' + st[0] + '">' + esc(st[1]) + '</span></div>';
        h += '<p class="fx-when">' + (it.time ? it.time + (it.duration ? ' · ' + durLabel(it.duration) : '') : '') + '</p>';
        if (it.company) h += '<p class="fx-co">' + (it.company_url ? '<a href="' + esc(it.company_url) + '">' + esc(it.company) + '</a>' : esc(it.company)) + (it.branch ? ' · ' + esc(it.branch) : '') + '</p>';
        if (it.address) h += '<p class="fx-addr">' + ICON.pin + '<span>' + esc(it.address) + '</span></p>';
        if (it.hours) h += '<p class="fx-muted">Ωράριο: ' + esc(it.hours) + '</p>';
        if (it.contact) h += '<p class="fx-muted">Επαφή: ' + esc(it.contact) + (it.phone ? ' · <a href="tel:' + esc(String(it.phone).replace(/[^\d+]/g, '')) + '">' + esc(it.phone) + '</a>' : '') + '</p>';
        if (it.body) h += '<p class="fx-desc">' + esc(it.body) + '</p>';
        h += '<div class="fx-row">';
        if (it.address || it.lat != null) h += '<a class="btn btn-ghost" href="' + esc(mapsUrl(it)) + '" target="_blank" rel="noopener">' + ICON.nav + ' Οδηγίες</a>';
        if (it.phone) h += '<a class="btn btn-ghost" href="tel:' + esc(String(it.phone).replace(/[^\d+]/g, '')) + '">' + ICON.call + ' Κλήση</a>';
        h += '</div></section>';

        if (!v) {
            h += '<section class="fx-sec fx-cta"><button type="button" class="btn btn-primary fx-big" data-checkin>' + ICON.pin + ' Check-in στην επίσκεψη</button><p class="fx-muted">Καταγράφεται η ώρα και η θέση σας (GPS) για την επίσκεψη.</p></section>';
        } else {
            h += '<section class="fx-sec"><h4>Επίσκεψη</h4><div class="fx-kv">'
                + '<span>Check-in</span><b>' + hhmm(v.check_in_at) + (v.dist != null ? ' · ' + distLabel(v.dist) + ' από το σημείο' : '') + '</b>'
                + (v.check_out_at ? '<span>Check-out</span><b>' + hhmm(v.check_out_at) + ' · ' + durLabel(mins(v.check_in_at, v.check_out_at)) + '</b>' : '<span>Διάρκεια</span><b data-since="' + esc(v.check_in_at) + '"><b>' + durLabel(mins(v.check_in_at, nowIso())) + '</b></b>')
                + '</div></section>';
            h += '<section class="fx-sec"><h4>Σημειώσεις</h4><textarea class="input fx-notes" rows="4" placeholder="Τι έγινε στην επίσκεψη, επόμενα βήματα…" data-notes ' + (v.status === 'done' ? 'readonly' : '') + '>' + esc(v.notes || '') + '</textarea></section>';
            h += '<section class="fx-sec"><h4>Φωτογραφίες <small>' + v.photos.length + '</small></h4><div class="fx-photos">'
                + v.photos.map(function (p) { return '<a href="' + esc(p.url) + '" target="_blank" rel="noopener" class="fx-ph' + (p.pending ? ' pending' : '') + '"><img src="' + esc(p.url) + '" alt="Φωτογραφία επίσκεψης" loading="lazy"></a>'; }).join('')
                + '<label class="fx-ph fx-ph-add">' + ICON.cam + '<span>Λήψη</span><input type="file" accept="image/*" capture="environment" multiple data-photo hidden></label></div></section>';
            h += '<section class="fx-sec"><h4>Υπογραφή πελάτη</h4>' + (v.signed
                ? '<p class="fx-signed">' + ICON.check + ' Υπογράφηκε' + (v.signer_name ? ' από ' + esc(v.signer_name) : '') + '</p>'
                : '<button type="button" class="btn btn-ghost" data-sign>' + ICON.pen + ' Λήψη υπογραφής</button>') + '</section>';
            if (v.status !== 'done') {
                h += '<section class="fx-sec fx-cta">'
                    + (it.id ? '<label class="check"><input type="checkbox" data-complete checked><span>Σήμανση της δραστηριότητας ως ολοκληρωμένης</span></label>' : '')
                    + '<button type="button" class="btn btn-primary fx-big" data-checkout>' + ICON.check + ' Check-out & ολοκλήρωση</button></section>';
            }
        }
        var body = $('[data-fx-sheet-body]');
        var keepNotes = document.activeElement && document.activeElement.matches && document.activeElement.matches('[data-notes]') ? document.activeElement.value : null;
        body.innerHTML = h;
        if (keepNotes !== null) { var n = body.querySelector('[data-notes]'); if (n) { n.value = keepNotes; n.focus(); } }
    }

    // ------------------------------------------------------------ ενέργειες χρήστη
    function checkin(it) {
        var btns = document.querySelectorAll('[data-checkin]');
        btns.forEach(function (b) { b.disabled = true; b.classList.add('is-loading'); });
        toast('Εντοπισμός θέσης…');
        return locate(10000).then(function (pos) {
            vibrate();
            var op = { op: 'checkin', uuid: uuid(), at: nowIso() };
            if (it.id) op.activity_id = it.id;
            else { op.company_id = it.company_id; op.branch_id = it.branch_id; op.company = it.company; op.branch = it.branch; op.address = it.address; }
            if (pos) { op.lat = pos.lat; op.lng = pos.lng; op.acc = pos.acc; }
            toast(pos ? 'Check-in στις ' + hhmm(op.at) + (pos.acc > 150 ? ' (χαμηλή ακρίβεια GPS)' : '') : 'Check-in χωρίς θέση (δεν δόθηκε άδεια GPS)', pos ? 'ok' : 'warn');
            return enqueue(op).then(function () { return op; });
        });
    }

    root.addEventListener('click', function (e) {
        var card = e.target.closest('.fx-card');
        if (!card) return;
        if (e.target.closest('[data-checkin]')) { e.preventDefault(); var it = item(card.dataset.key); if (it) checkin(it).then(function () { openSheet(card.dataset.key); }); return; }
        if (e.target.closest('a')) return;
        openSheet(card.dataset.key);
    });

    sheet.addEventListener('click', function (e) {
        var it = item(openId);
        if (!it) return;
        if (e.target.closest('[data-checkin]')) { checkin(it); return; }
        if (e.target.closest('[data-sign]')) { openSign(); return; }
        if (e.target.closest('[data-checkout]')) {
            var notes = ($('[data-notes]', sheet) || {}).value || '';
            var complete = !!($('[data-complete]', sheet) || {}).checked;
            if (!notes.trim() && !window.confirm('Ολοκλήρωση χωρίς σημειώσεις;')) return;
            vibrate();
            locate(6000).then(function (pos) {
                var op = { op: 'checkout', visit: it.visit.uuid, at: nowIso(), notes: notes, complete: complete };
                if (pos) { op.lat = pos.lat; op.lng = pos.lng; }
                enqueue(op).then(function () { toast('Η επίσκεψη ολοκληρώθηκε.', 'ok'); });
            });
        }
    });
    // Αυτόματη αποθήκευση σημειώσεων
    var notesT;
    sheet.addEventListener('input', function (e) {
        if (!e.target.matches('[data-notes]')) return;
        var it = item(openId), val = e.target.value;
        clearTimeout(notesT);
        notesT = setTimeout(function () { if (it && it.visit) enqueue({ op: 'notes', visit: it.visit.uuid, notes: val }); }, 1200);
    });
    // Φωτογραφίες: σμίκρυνση στη συσκευή (μέγ. 1600px, JPEG)
    sheet.addEventListener('change', function (e) {
        if (!e.target.matches('[data-photo]')) return;
        var it = item(openId), files = Array.prototype.slice.call(e.target.files || []);
        files.reduce(function (p, f) {
            return p.then(function () {
                return shrink(f, 1600, 0.8).then(function (data) { return enqueue({ op: 'photo', uuid: uuid(), visit: it.visit.uuid, image: data }); });
            });
        }, Promise.resolve()).then(function () { if (files.length) toast(files.length === 1 ? 'Η φωτογραφία προστέθηκε.' : files.length + ' φωτογραφίες προστέθηκαν.', 'ok'); })
            .catch(function () { toast('Δεν ήταν δυνατή η ανάγνωση της εικόνας.', 'err'); });
    });
    function shrink(file, max, q) {
        return new Promise(function (res, rej) {
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () {
                var s = Math.min(1, max / Math.max(img.width, img.height)), c = document.createElement('canvas');
                c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                res(c.toDataURL('image/jpeg', q));
            };
            img.onerror = function () { URL.revokeObjectURL(url); rej(); };
            img.src = url;
        });
    }

    // ------------------------------------------------------------ υπογραφή
    var signSheet = $('[data-fx-sign]'), padEl = $('[data-fx-pad]'), ctx = padEl.getContext('2d'), drawn = false;
    function openSign() {
        signSheet.hidden = false;
        history.pushState({ fx: 'sign' }, '');
        var r = padEl.getBoundingClientRect(), dpr = window.devicePixelRatio || 1;
        padEl.width = r.width * dpr; padEl.height = r.height * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0f172a';
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, r.width, r.height);
        drawn = false;
    }
    var last = null;
    function pt(e) { var r = padEl.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    padEl.addEventListener('pointerdown', function (e) { padEl.setPointerCapture(e.pointerId); last = pt(e); e.preventDefault(); });
    padEl.addEventListener('pointermove', function (e) {
        if (!last) return;
        var p = pt(e);
        ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
        last = p; drawn = true;
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) { padEl.addEventListener(ev, function () { last = null; }); });
    $('[data-fx-pad-clear]').addEventListener('click', function () { openSign(); });
    $('[data-fx-pad-save]').addEventListener('click', function () {
        var it = item(openId);
        if (!drawn) { toast('Ζητήστε από τον πελάτη να υπογράψει στο πλαίσιο.', 'warn'); return; }
        enqueue({ op: 'signature', visit: it.visit.uuid, signer_name: $('[data-fx-signer]').value.trim(), image: padEl.toDataURL('image/png') });
        signSheet.hidden = true;
        $('[data-fx-signer]').value = '';
        toast('Η υπογραφή αποθηκεύτηκε.', 'ok');
    });

    // ------------------------------------------------------------ επίσκεψη εκτός προγράμματος
    var places = $('[data-fx-places]'), pq = $('[data-fx-places-q]'), pl = $('[data-fx-places-list]'), pT, pResults = [];
    $('[data-fx-adhoc]').addEventListener('click', function () {
        places.hidden = false; document.body.classList.add('fx-lock'); history.pushState({ fx: 'places' }, '');
        pq.value = ''; pl.innerHTML = '<li class="fx-muted">Γράψτε τουλάχιστον 2 χαρακτήρες.</li>';
        setTimeout(function () { pq.focus(); }, 50);
        locate(8000);
    });
    pq.addEventListener('input', function () {
        clearTimeout(pT);
        var q = pq.value.trim();
        if (q.length < 2) { pl.innerHTML = '<li class="fx-muted">Γράψτε τουλάχιστον 2 χαρακτήρες.</li>'; return; }
        pT = setTimeout(function () {
            if (!navigator.onLine) { pl.innerHTML = '<li class="fx-muted">Η αναζήτηση χρειάζεται σύνδεση.</li>'; return; }
            fetch(BASE + '/field/places?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    pResults = j.data || [];
                    if (here) pResults.sort(function (a, b) { var da = a.lat != null ? meters(here, a) : 1e9, db = b.lat != null ? meters(here, b) : 1e9; return da - db; });
                    pl.innerHTML = pResults.length ? pResults.map(function (p, i) {
                        var d = here && p.lat != null ? distLabel(meters(here, p)) : '';
                        return '<li><button type="button" data-i="' + i + '"><b>' + esc(p.company) + '</b>' + (p.branch ? '<span>' + esc(p.branch) + '</span>' : '') + (p.address ? '<small>' + esc(p.address) + '</small>' : '') + (d ? '<em>' + d + '</em>' : '') + '</button></li>';
                    }).join('') : '<li class="fx-muted">Δεν βρέθηκε πελάτης.</li>';
                }).catch(function () { pl.innerHTML = '<li class="fx-muted">Σφάλμα αναζήτησης.</li>'; });
        }, 250);
    });
    pl.addEventListener('click', function (e) {
        var b = e.target.closest('[data-i]');
        if (!b) return;
        var p = pResults[+b.dataset.i];
        if (date !== ymd(new Date())) setDate(ymd(new Date()));
        var it = { id: null, adhoc: true, company_id: p.company_id, branch_id: p.branch_id, company: p.company, branch: p.branch, address: p.address };
        places.hidden = true;
        checkin(it).then(function (op) { openSheet('v' + op.uuid); });
    });

    // ------------------------------------------------------------ πλοήγηση ημερών / κλείσιμο
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-fx-close]')) { history.back(); return; }
        var d = e.target.closest('[data-fx-day]');
        if (d) { var x = parseD(date + ' 12:00'); x.setDate(x.getDate() + (+d.dataset.fxDay)); setDate(ymd(x)); return; }
        if (e.target.closest('[data-fx-today]')) setDate(ymd(new Date()));
        if (e.target.closest('[data-fx-net]')) { sync(); load(true); }
    });

    // Σύρσιμο προς τα κάτω για ανανέωση
    var startY = null;
    window.addEventListener('touchstart', function (e) { startY = window.scrollY === 0 && document.body.classList.contains('fx-lock') === false ? e.touches[0].clientY : null; }, { passive: true });
    window.addEventListener('touchend', function (e) {
        if (startY !== null && e.changedTouches[0].clientY - startY > 90) { toast('Ανανέωση…'); sync(); load(true); }
        startY = null;
    }, { passive: true });

    window.addEventListener('online', function () { badge(); sync(); load(true); });
    window.addEventListener('offline', badge);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { sync(); load(true); } });
    setInterval(function () { sync(); }, 30000);

    // Service worker (εγκατάσταση στην αρχική οθόνη, λειτουργία χωρίς σύνδεση)
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(root.dataset.sw, { scope: root.dataset.scope }).catch(function () {});
    }

    setDate(date);
    locate(10000).then(function (p) { if (p) render(); });
    sync();
})();
