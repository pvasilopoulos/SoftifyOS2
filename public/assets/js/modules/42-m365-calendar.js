/* Microsoft 365 · Ημερολόγιο Outlook: ωρολόγιο ημέρας/εβδομάδας, μήνας, λεπτομέρειες, δημιουργία/αλλαγή, δραστηριότητες CRM */
(function () {
    'use strict';
    var root = document.querySelector('[data-cx]');
    if (!root) return;
    // Στο κινητό η προεπιλογή είναι η ημέρα
    if (window.innerWidth < 600 && !/[?&]view=/.test(location.search)) { location.replace(root.dataset.base + "?view=day&date=" + root.dataset.date); return; }

    var HOUR = 48; // px ανά ώρα
    var DAYS = ['Κυρ', 'Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ'];
    var DAYS_FULL = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];
    var GEN = ['Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
    var RESP = { accepted: ['✓', 'Αποδέχτηκε'], tentativelyAccepted: ['?', 'Ίσως'], declined: ['✕', 'Απέρριψε'], organizer: ['★', 'Διοργανωτής'], none: ['·', 'Χωρίς απάντηση'], notResponded: ['·', 'Χωρίς απάντηση'] };

    var body = root.querySelector('[data-cx-body]');
    var pop = document.querySelector('[data-cx-pop]');
    var dlg = document.getElementById('ms-event-dialog');
    var view = root.dataset.view;
    var data = JSON.parse((document.getElementById('cx-events') || {}).textContent || '{"events":[],"agenda":[]}');
    var events = data.events || [];
    var crm = [];
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    var hm = function (d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()); };
    function parse(s) { // "Y-m-d H:i[:s]" τοπική ώρα
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(s || '');
        return m ? new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0)) : null;
    }
    function addDays(d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; }
    var from = parse(root.dataset.from), to = parse(root.dataset.to), today = root.dataset.today;
    var days = [];
    for (var d = new Date(from); d < to; d = addDays(d, 1)) days.push(new Date(d));

    // ------------------------------------------------------------ δεδομένα
    function all() {
        var list = events.filter(function (e) { return e.start; }).map(function (e) {
            return Object.assign({}, e, { s: parse(e.start), e: parse(e.end) || parse(e.start) });
        });
        return list.concat(crm);
    }
    function find(id) {
        return all().filter(function (e) { return e.id === id; })[0]
            || (data.agenda || []).filter(function (e) { return e.id === id; }).map(function (e) { return Object.assign({}, e, { s: parse(e.start), e: parse(e.end) }); })[0];
    }
    function cls(e) {
        return 'cx-ev' + (e.crm ? ' is-crm' : ' show-' + (e.showAs || 'busy')) + (e.cancelled ? ' is-cancelled' : '') + (e.done ? ' is-done' : '') + (!e.crm && e.response === 'notResponded' ? ' is-pending' : '');
    }
    function style(e) { return e.crm ? ' style="--c:' + esc(e.color || '#10b981') + '"' : ''; }
    // ολοήμερες / πολυήμερες εμφανίζονται στη γραμμή «Όλη μέρα»
    function isAllDayish(e) { return e.allDay || (e.e - e.s) >= 86400000; }

    // ------------------------------------------------------------ ωρολόγιο (ημέρα / εβδομάδα)
    function layoutDay(list) {
        list.sort(function (a, b) { return a.s - b.s || b.e - a.e; });
        var clusters = [], cur = null, end = 0;
        list.forEach(function (ev) {
            var s = ev._s, en = Math.max(ev._e, ev._s + 20);
            if (!cur || s >= end) { cur = []; clusters.push(cur); end = 0; }
            cur.push(ev); end = Math.max(end, en);
        });
        clusters.forEach(function (c) {
            var cols = [];
            c.forEach(function (ev) {
                var i = 0;
                while (cols[i] !== undefined && cols[i] > ev._s) i++;
                cols[i] = Math.max(ev._e, ev._s + 20);
                ev._col = i;
            });
            c.forEach(function (ev) { ev._cols = cols.length; });
        });
        return list;
    }

    function renderGrid() {
        var items = all();
        var allDayRow = days.map(function (day) {
            var k = ymd(day), next = addDays(day, 1);
            return items.filter(function (e) { return isAllDayish(e) && e.s < next && (e.e > day || (+e.e === +e.s && ymd(e.s) === k)); });
        });
        var hasAllDay = allDayRow.some(function (l) { return l.length; });
        var h = '<div class="cx-grid cx-' + view + '" style="--n:' + days.length + '">';
        h += '<div class="cx-head"><div class="cx-gutter"></div>';
        days.forEach(function (day) {
            var k = ymd(day);
            h += '<a class="cx-dayhead' + (k === today ? ' today' : '') + (day.getDay() === 0 || day.getDay() === 6 ? ' weekend' : '') + '" href="' + root.dataset.base + '?view=day&date=' + k + '">'
                + '<span>' + (view === 'day' ? DAYS_FULL[day.getDay()] : DAYS[day.getDay()]) + '</span><b>' + day.getDate() + '</b></a>';
        });
        h += '</div>';
        if (hasAllDay) {
            h += '<div class="cx-allday"><div class="cx-gutter">Όλη μέρα</div>';
            allDayRow.forEach(function (list) {
                h += '<div class="cx-allday-cell">' + list.map(function (e) {
                    return '<button type="button" class="' + cls(e) + '"' + style(e) + ' data-ev="' + esc(e.id) + '"><b>' + esc(e.subject) + '</b></button>';
                }).join('') + '</div>';
            });
            h += '</div>';
        }
        h += '<div class="cx-scroll" data-cx-scroll><div class="cx-hours">';
        for (var i = 0; i < 24; i++) h += '<div class="cx-hour"><span>' + (i ? pad(i) + ':00' : '') + '</span></div>';
        h += '</div>';
        days.forEach(function (day) {
            var k = ymd(day), next = addDays(day, 1);
            var list = items.filter(function (e) { return !isAllDayish(e) && e.s < next && e.e > day || (!isAllDayish(e) && +e.s === +e.e && ymd(e.s) === k); })
                .map(function (e) {
                    var s = Math.max(0, (e.s - day) / 60000), en = Math.min(1440, (e.e - day) / 60000);
                    return Object.assign({}, e, { _s: s, _e: Math.max(en, s + (e.crm ? 30 : 15)) });
                });
            layoutDay(list);
            h += '<div class="cx-col' + (k === today ? ' today' : '') + (day.getDay() === 0 || day.getDay() === 6 ? ' weekend' : '') + '" data-day="' + k + '">';
            list.forEach(function (e) {
                var top = e._s / 60 * HOUR, height = Math.max(20, (e._e - e._s) / 60 * HOUR - 2);
                var w = 100 / e._cols, left = e._col * w;
                var short = height < 38;
                h += '<button type="button" class="' + cls(e) + (short ? ' is-short' : '') + '"' + style(e) + ' data-ev="' + esc(e.id) + '" style="top:' + top + 'px;height:' + height + 'px;left:calc(' + left + '% + 2px);width:calc(' + w + '% - 4px)' + (e.crm ? ';--c:' + esc(e.color || '#10b981') : '') + '">'
                    + '<b>' + (e.crm ? '<i class="cx-crm-dot"></i>' : '') + esc(e.subject) + '</b>'
                    + '<span>' + hm(e.s) + (e.crm ? '' : '–' + hm(e.e)) + (e.join ? ' · Teams' : (e.location ? ' · ' + esc(e.location) : '')) + '</span></button>';
            });
            h += '</div>';
        });
        h += '<div class="cx-now" data-cx-now hidden><i></i></div></div></div>';
        body.innerHTML = h;
        placeNow();
        var sc = body.querySelector('[data-cx-scroll]');
        var now = new Date();
        var anyToday = days.some(function (d) { return ymd(d) === today; });
        var firstEv = items.filter(function (e) { return !isAllDayish(e) && e.s >= from && e.s < to; }).sort(function (a, b) { return a.s.getHours() * 60 + a.s.getMinutes() - (b.s.getHours() * 60 + b.s.getMinutes()); })[0];
        var hour = anyToday ? now.getHours() - 1.5 : (firstEv ? firstEv.s.getHours() - 0.5 : 7.5);
        sc.scrollTop = Math.max(0, Math.min(hour, 16)) * HOUR;
    }

    function placeNow() {
        var line = body.querySelector('[data-cx-now]');
        if (!line) return;
        var col = body.querySelector('.cx-col.today');
        if (!col) { line.hidden = true; return; }
        var now = new Date();
        line.hidden = false;
        line.style.top = ((now.getHours() * 60 + now.getMinutes()) / 60 * HOUR) + 'px';
        line.style.left = col.offsetLeft + 'px';
        line.style.width = col.offsetWidth + 'px';
    }
    setInterval(placeNow, 60000);
    window.addEventListener('resize', placeNow);

    // ------------------------------------------------------------ μήνας
    function renderMonth() {
        var items = all();
        var month = parse(root.dataset.date).getMonth();
        var h = '<div class="cx-month">';
        ['Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο', 'Κυριακή'].forEach(function (n) { h += '<div class="cx-month-dow"><span class="cx-long">' + n + '</span><span class="cx-short">' + n.slice(0, 3) + '</span></div>'; });
        days.forEach(function (day) {
            var k = ymd(day), next = addDays(day, 1);
            var list = items.filter(function (e) { return e.s < next && (e.e > day || ymd(e.s) === k); })
                .sort(function (a, b) { return (isAllDayish(b) - isAllDayish(a)) || a.s - b.s; });
            h += '<div class="cx-cell' + (day.getMonth() !== month ? ' out' : '') + (k === today ? ' today' : '') + '" data-day="' + k + '">'
                + '<a class="cx-cell-num" href="' + root.dataset.base + '?view=day&date=' + k + '">' + day.getDate() + (day.getDate() === 1 ? ' ' + GEN[day.getMonth()].slice(0, 3) : '') + '</a>';
            list.slice(0, 3).forEach(function (e) {
                var ad = isAllDayish(e);
                h += '<button type="button" class="cx-chip ' + (ad ? cls(e) : 'cx-dotchip' + (e.cancelled ? ' is-cancelled' : '') + (e.crm ? ' is-crm' : '')) + '"' + (e.crm || !ad ? ' style="--c:' + esc(e.crm ? (e.color || '#10b981') : 'var(--primary)') + '"' : '') + ' data-ev="' + esc(e.id) + '">'
                    + (ad ? '' : '<i></i><time>' + hm(e.s) + '</time> ') + '<span>' + esc(e.subject) + '</span></button>';
            });
            if (list.length > 3) h += '<a class="cx-more" href="' + root.dataset.base + '?view=day&date=' + k + '">+' + (list.length - 3) + ' ακόμη</a>';
            h += '</div>';
        });
        body.innerHTML = h + '</div>';
    }

    // ------------------------------------------------------------ λίστα (εβδομάδα στο κινητό)
    var narrow = function () { return window.matchMedia('(max-width: 760px)').matches; };
    function renderList() {
        var items = all();
        var tomorrow = ymd(addDays(parse(today), 1));
        var h = '<div class="cx-list">';
        days.forEach(function (day) {
            var k = ymd(day), next = addDays(day, 1);
            var list = items.filter(function (e) { return e.s < next && (e.e > day || ymd(e.s) === k); })
                .sort(function (a, b) { return (isAllDayish(b) - isAllDayish(a)) || a.s - b.s; });
            var label = k === today ? 'Σήμερα' : (k === tomorrow ? 'Αύριο' : DAYS_FULL[day.getDay()]);
            h += '<section class="cx-list-day' + (k === today ? ' today' : '') + (k < today ? ' past' : '') + '" data-day="' + k + '">'
                + '<a class="cx-list-date" href="' + root.dataset.base + '?view=day&date=' + k + '"><b>' + day.getDate() + '</b><span>' + esc(label) + '<small>' + GEN[day.getMonth()] + '</small></span></a><div class="cx-list-items">';
            if (!list.length) h += '<button type="button" class="cx-list-empty" data-cx-add="' + k + '">Καμία συνάντηση · <u>προσθήκη</u></button>';
            list.forEach(function (e) {
                var t = isAllDayish(e) ? 'Όλη μέρα' : hm(e.s) + (e.crm ? '' : '<small>' + hm(e.e) + '</small>');
                h += '<button type="button" class="cx-list-ev ' + cls(e) + '"' + (e.crm ? ' style="--c:' + esc(e.color || '#10b981') + '"' : '') + ' data-ev="' + esc(e.id) + '">'
                    + '<span class="cx-list-time">' + t + '</span><span class="cx-list-main"><b>' + (e.cancelled ? '<s>' + esc(e.subject) + '</s>' : esc(e.subject)) + '</b>'
                    + (e.crm ? '<small>' + esc(e.type_label || 'Δραστηριότητα CRM') + (e.related ? ' · ' + esc(e.related) : '') + '</small>'
                        : (e.join || e.location ? '<small>' + (e.join ? 'Teams' : esc(e.location)) + '</small>' : '')) + '</span></button>';
            });
            h += '</div></section>';
        });
        body.innerHTML = h + '</div>';
    }

    function render() { (view === 'month' ? renderMonth : (view === 'week' && narrow() ? renderList : renderGrid))(); }
    var wasNarrow = narrow();
    window.addEventListener('resize', function () { if (narrow() !== wasNarrow) { wasNarrow = narrow(); render(); } });

    // ------------------------------------------------------------ λεπτομέρειες
    function when(e) {
        var s = e.s, en = e.e;
        var day = DAYS_FULL[s.getDay()] + ' ' + s.getDate() + ' ' + GEN[s.getMonth()];
        if (e.allDay) {
            var last = addDays(en, -1);
            return ymd(last) > ymd(s) ? day + ' – ' + last.getDate() + ' ' + GEN[last.getMonth()] : day + ' · Όλη μέρα';
        }
        if (e.crm) return day + ' · ' + hm(s) + (e.duration_min ? ' (' + e.duration_min + '′)' : '');
        return day + ' · ' + hm(s) + ' – ' + (ymd(en) !== ymd(s) ? en.getDate() + '/' + (en.getMonth() + 1) + ' ' : '') + hm(en);
    }

    function openPop(e, anchor) {
        if (!e) return;
        var h = '<div class="cx-pop-head' + (e.crm ? ' is-crm' : '') + '"' + (e.crm ? ' style="--c:' + esc(e.color) + '"' : '') + '>'
            + '<h3>' + (e.cancelled ? '<s>' : '') + esc(e.subject) + (e.cancelled ? '</s>' : '') + '</h3>'
            + '<button type="button" class="btn btn-ghost btn-sm btn-icon-only" data-pop-close aria-label="Κλείσιμο">✕</button></div>';
        h += '<div class="cx-pop-body">';
        if (e.cancelled) h += '<div class="cx-pop-warn">Η συνάντηση ακυρώθηκε από τον διοργανωτή.</div>';
        h += '<p class="cx-pop-when">' + esc(when(e)) + '</p>';
        if (e.crm) {
            h += '<p><span class="cx-tag" style="--c:' + esc(e.color) + '">' + esc(e.type_label) + '</span>' + (e.done ? ' <span class="badge badge-success">Ολοκληρώθηκε</span>' : '') + '</p>';
            if (e.related) h += '<p class="small">Σχετίζεται με: <strong>' + esc(e.related) + '</strong></p>';
            if (e.body) h += '<p class="small muted">' + esc(e.body) + '</p>';
            h += '</div><div class="cx-pop-foot">' + (e.url ? '<a class="btn btn-primary btn-sm" href="' + esc(e.url) + '">Άνοιγμα</a>' : '') + (e.edit_url ? '<a class="btn btn-ghost btn-sm" href="' + esc(e.edit_url) + '">Επεξεργασία</a>' : '') + '<span class="muted small">Δραστηριότητα CRM</span></div>';
        } else {
            if (e.join) h += '<a class="btn btn-primary btn-sm cx-join" href="' + esc(e.join) + '" target="_blank" rel="noopener noreferrer">Συμμετοχή στο Teams</a>';
            if (e.location) h += '<p class="cx-pop-row"><span>📍</span>' + esc(e.location) + '</p>';
            if (e.organizer && !e.isOrganizer) h += '<p class="cx-pop-row"><span>👤</span>Διοργανωτής: ' + esc(e.organizer) + '</p>';
            if (e.attendees && e.attendees.length) {
                var acc = e.attendees.filter(function (a) { return a.response === 'accepted'; }).length;
                h += '<details class="cx-att"' + (e.attendees.length <= 4 ? ' open' : '') + '><summary>' + e.attendees.length + ' προσκεκλημένοι · ' + acc + ' αποδέχτηκαν</summary><ul>'
                    + e.attendees.map(function (a) { var r = RESP[a.response] || RESP.none; return '<li title="' + esc(r[1]) + '"><i class="r-' + esc(a.response) + '">' + r[0] + '</i>' + esc(a.name) + '</li>'; }).join('') + '</ul></details>';
            }
            if (e.preview) h += '<p class="cx-pop-desc">' + esc(e.preview) + '</p>';
            h += '</div><div class="cx-pop-foot">';
            if (e.isOrganizer) {
                if (!e.cancelled) h += '<button type="button" class="btn btn-ghost btn-sm" data-pop-edit>Επεξεργασία</button>';
                h += '<button type="button" class="btn btn-ghost btn-sm cx-danger" data-pop-do="delete">Διαγραφή</button>';
            } else if (!e.cancelled) {
                h += '<div class="seg-btns cx-rsvp" role="group" aria-label="Απάντηση">'
                    + [['accept', 'accepted', 'Αποδοχή'], ['tentativelyAccept', 'tentativelyAccepted', 'Ίσως'], ['decline', 'declined', 'Απόρριψη']].map(function (r) {
                        return '<button type="button" data-pop-do="' + r[0] + '" class="' + (e.response === r[1] ? 'active' : '') + '">' + r[2] + '</button>';
                    }).join('') + '</div>';
            }
            if (e.webLink) h += '<a class="btn btn-ghost btn-sm btn-icon-only cx-ol" href="' + esc(e.webLink) + '" target="_blank" rel="noopener noreferrer" title="Άνοιγμα στο Outlook" aria-label="Άνοιγμα στο Outlook">↗</a>';
            h += '</div>';
        }
        pop.innerHTML = h;
        pop.dataset.id = e.id;
        pop.hidden = false;
        position(anchor);
        var c = pop.querySelector('[data-pop-close]');
        if (c) c.focus({ preventScroll: true });
    }
    function position(anchor) {
        var r = anchor.getBoundingClientRect(), pw = pop.offsetWidth, ph = pop.offsetHeight;
        var vw = document.documentElement.clientWidth, vh = window.innerHeight;
        if (vw < 600) { pop.style.left = '8px'; pop.style.top = Math.max(8, vh - ph - 8) + 'px'; return; }
        var left = r.right + 10;
        if (left + pw > vw - 8) left = r.left - pw - 10;
        if (left < 8) left = Math.min(vw - pw - 8, Math.max(8, r.left));
        var top = Math.min(Math.max(8, r.top), vh - ph - 8);
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';
    }
    function closePop() { pop.hidden = true; pop.dataset.id = ''; }

    pop.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-pop-close]')) { closePop(); return; }
        var e = find(pop.dataset.id);
        if (ev.target.closest('[data-pop-edit]')) { closePop(); openDialog(e); return; }
        var b = ev.target.closest('[data-pop-do]');
        if (!b || !e) return;
        var act = b.dataset.popDo;
        if (act === 'delete' && !window.confirm('Διαγραφή της συνάντησης «' + e.subject + '» από το Outlook;' + (e.attendees && e.attendees.length ? ' Οι προσκεκλημένοι θα ενημερωθούν για την ακύρωση.' : ''))) return;
        b.disabled = true;
        var fd = new FormData();
        fd.append('_token', csrf()); fd.append('id', e.id); fd.append('do', act);
        fetch(root.dataset.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-Token': csrf() }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                b.disabled = false;
                if (!j.ok) { window.toast && window.toast(j.error || 'Σφάλμα.', 'error'); return; }
                window.toast && window.toast(j.message, 'success');
                if (act === 'delete') events = events.filter(function (x) { return x.id !== e.id; });
                else events.forEach(function (x) { if (x.id === e.id) x.response = { accept: 'accepted', tentativelyAccept: 'tentativelyAccepted', decline: 'declined' }[act]; });
                closePop();
                render();
            })
            .catch(function () { b.disabled = false; window.toast && window.toast('Δεν ήταν δυνατή η ενέργεια.', 'error'); });
    });

    document.addEventListener('click', function (ev) {
        var t = ev.target.closest('[data-ev], [data-cx-open]');
        if (t && root.contains(t)) {
            ev.preventDefault();
            var id = t.dataset.ev || t.dataset.cxOpen;
            if (!pop.hidden && pop.dataset.id === id) { closePop(); return; }
            openPop(find(id), t);
            return;
        }
        if (!pop.hidden && !pop.contains(ev.target)) closePop();
    });

    // Κλικ σε κενό σημείο: νέα συνάντηση εκείνη την ώρα (μισάωρα) / ημέρα
    body.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-ev], a, button')) return;
        var col = ev.target.closest('.cx-col');
        if (col) {
            var y = ev.clientY - col.getBoundingClientRect().top;
            var min = Math.max(0, Math.min(23 * 60 + 30, Math.floor(y / HOUR * 2) * 30));
            openDialog(null, col.dataset.day, pad(Math.floor(min / 60)) + ':' + pad(min % 60));
            return;
        }
        var cell = ev.target.closest('.cx-cell');
        // στο κινητό το άγγιγμα σε ημέρα του μήνα ανοίγει την ημέρα
        if (cell && narrow()) { location.href = root.dataset.base + '?view=day&date=' + cell.dataset.day; return; }
        if (cell) openDialog(null, cell.dataset.day);
    });
    body.addEventListener('click', function (ev) {
        var add = ev.target.closest('button[data-cx-add]');
        if (add) openDialog(null, add.dataset.cxAdd);
    });

    // Κινητό: σύρσιμο αριστερά / δεξιά = επόμενη / προηγούμενη περίοδος
    var tx = null;
    body.addEventListener('touchstart', function (ev) {
        if (ev.touches.length === 1 && narrow()) tx = { x: ev.touches[0].clientX, y: ev.touches[0].clientY, t: Date.now() };
    }, { passive: true });
    body.addEventListener('touchend', function (ev) {
        if (!tx) return;
        var c = ev.changedTouches[0], dx = c.clientX - tx.x, dy = c.clientY - tx.y, dt = Date.now() - tx.t;
        tx = null;
        if (Math.abs(dx) < 70 || Math.abs(dx) < Math.abs(dy) * 1.8 || dt > 700) return;
        var a = root.querySelector(dx < 0 ? '[data-cx-next]' : '[data-cx-prev]');
        if (a) { body.classList.add(dx < 0 ? 'cx-out-l' : 'cx-out-r'); location.href = a.href; }
    }, { passive: true });

    // ------------------------------------------------------------ φόρμα συνάντησης
    var form = dlg && dlg.querySelector('form');
    function field(n) { return form.querySelector('[name="' + n + '"]'); }
    function plus(time, min) {
        var p = (time || '09:00').split(':'), t = (+p[0]) * 60 + (+p[1]) + min;
        t = Math.min(t, 23 * 60 + 59);
        return pad(Math.floor(t / 60)) + ':' + pad(t % 60);
    }
    function syncAllDay() {
        var on = field('all_day').checked;
        form.querySelector('[data-cx-times]').hidden = on;
        form.querySelector('[data-cx-enddate]').hidden = !on;
        form.querySelector('[data-cx-dur]').hidden = on;
    }
    function openDialog(e, day, time) {
        if (!dlg || !dlg.showModal) return;
        closePop();
        form.reset();
        var editing = !!(e && !e.crm);
        field('id').value = editing ? e.id : '';
        field('subject').value = editing ? e.subject : '';
        field('date').value = editing ? ymd(e.s) : (day || (view === 'day' ? root.dataset.date : today));
        var start = time || (function () { var n = new Date(); n.setMinutes(n.getMinutes() < 30 ? 30 : 60, 0, 0); return hm(n); })();
        field('from').value = editing && !e.allDay ? hm(e.s) : start;
        field('to').value = editing && !e.allDay ? hm(e.e) : plus(start, 60);
        field('all_day').checked = editing && e.allDay;
        field('end_date').value = editing && e.allDay ? ymd(addDays(e.e, -1)) : '';
        field('location').value = editing ? (e.location || '') : '';
        field('attendees').value = editing ? (e.attendees || []).map(function (a) { return a.address; }).filter(Boolean).join(', ') : '';
        field('teams').checked = editing && !!e.join;
        field('body').value = '';
        form.querySelector('[data-cx-edit-note]').hidden = !editing;
        form.querySelector('[data-cx-submit]').textContent = editing ? 'Αποθήκευση αλλαγών' : 'Δημιουργία';
        syncAllDay();
        dlg.showModal();
        field('subject').focus();
    }
    if (form) {
        field('all_day').addEventListener('change', syncAllDay);
        form.querySelector('[data-cx-dur]').addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-min]');
            if (b) field('to').value = plus(field('from').value, +b.dataset.min);
        });
        // Αλλαγή έναρξης: η διάρκεια μένει ίδια
        var lastFrom = null;
        field('from').addEventListener('focus', function () { lastFrom = field('from').value; });
        field('from').addEventListener('change', function () {
            if (!lastFrom) return;
            var a = lastFrom.split(':'), b = field('to').value.split(':');
            var dur = (+b[0] * 60 + +b[1]) - (+a[0] * 60 + +a[1]);
            if (dur > 0) field('to').value = plus(field('from').value, dur);
            lastFrom = field('from').value;
        });
        dlg.querySelectorAll('[data-ms-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
        form.addEventListener('submit', function () { var s = form.querySelector('[data-cx-submit]'); s.disabled = true; s.classList.add('is-loading'); });
        document.querySelectorAll('[data-cx-new]').forEach(function (b) { b.addEventListener('click', function () { openDialog(null); }); });
        if (document.querySelector('[data-cx-reopen]')) {
            syncAllDay();
            form.querySelector('[data-cx-edit-note]').hidden = !field('id').value;
            dlg.showModal();
        }
    }

    // ------------------------------------------------------------ δραστηριότητες CRM
    var layer = root.querySelector('[data-cx-layer="crm"]');
    function loadCrm() {
        if (!layer || !layer.checked || !root.dataset.feed) { crm = []; render(); return; }
        var q = new URLSearchParams({ start: ymd(from), end: ymd(addDays(to, -1)), assignee: 'me' });
        fetch(root.dataset.feed + '?' + q, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : { data: [] }; })
            .then(function (j) {
                crm = (j.data || []).filter(function (a) { return a.due_at && a.type !== 'note'; }).map(function (a) {
                    var s = parse(a.due_at);
                    return {
                        id: 'crm-' + a.id, crm: true, subject: a.subject, s: s, e: new Date(+s + (a.duration_min || 30) * 60000),
                        color: a.color, type_label: a.type_label, related: a.related, body: a.body, done: a.done,
                        url: a.url, edit_url: a.edit_url, duration_min: a.duration_min, allDay: false
                    };
                });
                render();
            })
            .catch(function () { crm = []; render(); });
    }
    if (layer) {
        layer.checked = localStorage.getItem('cx-crm') !== '0';
        layer.addEventListener('change', function () { localStorage.setItem('cx-crm', layer.checked ? '1' : '0'); loadCrm(); });
    }

    // ------------------------------------------------------------ πλήκτρα
    document.addEventListener('keydown', function (ev) {
        if (ev.ctrlKey || ev.metaKey || ev.altKey) return;
        if (ev.key === 'Escape' && !pop.hidden) { closePop(); return; }
        if (ev.target.closest && ev.target.closest('input, textarea, select, dialog, [contenteditable]')) return;
        var go = function (sel) { var a = root.querySelector(sel); if (a) location.href = a.href; };
        var base = root.dataset.base + '?date=' + root.dataset.date + '&view=';
        switch (ev.key) {
            case 'ArrowLeft': case 'p': go('[data-cx-prev]'); break;
            case 'ArrowRight': case 'n': go('[data-cx-next]'); break;
            case 't': location.href = root.dataset.base + '?view=' + view + '&date=' + today; break;
            case 'd': location.href = base + 'day'; break;
            case 'w': location.href = base + 'week'; break;
            case 'm': location.href = base + 'month'; break;
            case 'c': ev.preventDefault(); openDialog(null); break;
        }
    });

    root.style.setProperty("--cx-top", Math.max(0, root.getBoundingClientRect().top + window.scrollY) + "px");
    render();
    loadCrm();
})();
