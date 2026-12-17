/* SoftiAI σε κάθε σελίδα: πάνελ συνομιλίας με εργαλεία, γνώση σελίδας, προτάσεις με επιβεβαίωση */
(function () {
    'use strict';

    var panel = document.querySelector('[data-copilot]');
    if (!panel) return;

    var APP = window.APP || {};
    var base = (panel.dataset.base || '').replace(/\/$/, '');
    var url = panel.dataset.url;
    var body = panel.querySelector('[data-cp-body]');
    var welcome = panel.querySelector('[data-cp-welcome]');
    var form = panel.querySelector('[data-cp-form]');
    var text = panel.querySelector('[data-cp-text]');
    var send = panel.querySelector('[data-cp-send]');
    var backdrop = document.querySelector('.cp-backdrop');
    var KEY = 'softify.copilot.conversation';
    var conversation = Number(sessionStorage.getItem(KEY)) || 0;
    var loaded = false;
    var sending = false;

    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || APP.csrf || ''; };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var notify = function (msg, type) { if (window.toast) window.toast(msg, type || 'error'); };

    function request(path, data, method) {
        var opts = { method: method || (data ? 'POST' : 'GET'), credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': csrf() } };
        if (data) {
            var fd = new FormData();
            fd.append('_token', csrf());
            Object.keys(data).forEach(function (k) { if (data[k] != null) fd.append(k, data[k]); });
            opts.body = fd;
        }
        return fetch(path, opts).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'Μη αναμενόμενη απάντηση (HTTP ' + r.status + ').' }; });
        }).then(function (res) {
            if (!res || res.ok === false) throw new Error((res && res.error) || 'Σφάλμα AI.');
            return res;
        });
    }

    // ------------------------------------------------------------ πλαίσιο σελίδας
    var ENTITIES = [
        [/\/crm\/companies\/(\d+)/, 'company', 'Πελάτης'], [/\/crm\/contacts\/(\d+)/, 'contact', 'Επαφή'],
        [/\/crm\/deals\/(\d+)/, 'deal', 'Ευκαιρία'], [/\/crm\/branches\/(\d+)/, 'branch', 'Υποκατάστημα'],
        [/\/crm\/quotes\/(\d+)/, 'quote', 'Προσφορά'], [/\/crm\/invoices\/(\d+)/, 'invoice', 'Τιμολόγιο'],
        [/\/crm\/activities\/(\d+)/, 'activity', 'Δραστηριότητα'],
    ];
    function context() {
        var path = location.pathname.slice(base.length) || '/';
        var title = document.title.split(' · ')[0] || (document.querySelector('main h1') || {}).textContent;
        var ctx = { path: path + location.search, page_title: (title || '').trim() };
        ENTITIES.some(function (e) {
            var m = path.match(e[0]);
            if (m) { ctx.entity_type = e[1]; ctx.entity_id = m[1]; ctx.entity_label = e[2]; }
            return !!m;
        });
        var mailId = /^\/m365\/mail/.test(path) && new URLSearchParams(location.search).get('id');
        if (mailId) { ctx.entity_type = 'email'; ctx.entity_id = mailId; ctx.entity_label = 'Email'; }
        return ctx;
    }

    function suggestions(ctx) {
        if (ctx.entity_type === 'company') return ['Δώσε μου σύνοψη αυτού του πελάτη', 'Τι να κάνω μετά με αυτόν τον πελάτη;', 'Έχει ανεξόφλητα τιμολόγια;', 'Ποιος άλλαξε στοιχεία του πρόσφατα;'];
        if (ctx.entity_type === 'deal') return ['Πώς πάει αυτή η ευκαιρία;', 'Τι λείπει για να κλείσει;', 'Φτιάξε υπενθύμιση για αύριο στις 10:00'];
        if (ctx.entity_type === 'email') return ['Δώσε μου σύνοψη αυτού του email', 'Γράψε μια ευγενική απάντηση', 'Ποιος είναι ο αποστολέας στο CRM;', 'Φτιάξε υπενθύμιση για αυτό το email'];
        if (/^\/m365\/mail/.test(ctx.path)) return ['Ποια αδιάβαστα email έχω;', 'Ποια email είναι από πελάτες μας;', 'Βρες email για προσφορές αυτή την εβδομάδα'];
        if (/^\/m365\/calendar/.test(ctx.path)) return ['Τι έχω αυτή την εβδομάδα;', 'Βρες μου ελεύθερη ώρα για συνάντηση 1 ώρας', 'Προετοίμασέ με για την επόμενη συνάντηση'];
        if (ctx.entity_type === 'contact') return ['Ποιος είναι αυτός ο άνθρωπος και τι έχουμε κάνει μαζί του;', 'Φτιάξε υπενθύμιση να τον πάρω τηλέφωνο'];
        if (/^\/audit/.test(ctx.path)) return ['Τι σημαντικό έγινε σήμερα;', 'Υπάρχουν αποτυχημένες ή ύποπτες συνδέσεις αυτή την εβδομάδα;', 'Ποιος άλλαξε δικαιώματα ή ρυθμίσεις τις τελευταίες 7 ημέρες;'];
        if (/invoices|quotes/.test(ctx.path)) return ['Ποια τιμολόγια είναι ληξιπρόθεσμα;', 'Ποιες προσφορές περιμένουν απάντηση;', 'Πώς πάνε οι εισπράξεις του μήνα;'];
        return ['Τι έχω για σήμερα;', 'Ποιες ευκαιρίες κλείνουν αυτόν τον μήνα;', 'Πελάτες χωρίς επαφή 60 ημέρες', 'Πώς πάνε οι πωλήσεις του μήνα;'];
    }

    function renderContext() {
        var ctx = context();
        panel.querySelector('[data-cp-context]').textContent = ctx.entity_label ? ctx.entity_label + ': ' + ctx.page_title : (ctx.page_title || 'Γενικά');
        var box = panel.querySelector('[data-cp-suggest]');
        box.innerHTML = suggestions(ctx).map(function (s) { return '<button type="button" class="cp-chip">' + esc(s) + '</button>'; }).join('');
    }

    // ------------------------------------------------------------ markdown (ασφαλές υποσύνολο)
    function inline(s) {
        return s
            .replace(/\[([^\]]+)\]\((\/(?!\/)[^)\s]*)\)/g, function (_, t, href) { return '<a href="' + base + href.replace(/"/g, '') + '">' + t + '</a>'; })
            // Πηγές από το διαδίκτυο: μόνο http(s), σε νέα καρτέλα
            .replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, function (_, t, href) { return '<a class="cp-ext" href="' + href.replace(/"/g, '') + '" target="_blank" rel="noopener noreferrer nofollow">' + t + '</a>'; })
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>')
            .replace(/`([^`]+)`/g, '<code>$1</code>');
    }
    function markdown(src) {
        var lines = esc(src || '').split('\n');
        var html = '', list = null;
        var close = function () { if (list) { html += '</' + list + '>'; list = null; } };
        lines.forEach(function (raw) {
            var line = raw.trimEnd();
            var m;
            if ((m = line.match(/^\s*[-*•]\s+(.*)$/))) {
                if (list !== 'ul') { close(); html += '<ul>'; list = 'ul'; }
                html += '<li>' + inline(m[1]) + '</li>';
            } else if ((m = line.match(/^\s*\d+[.)]\s+(.*)$/))) {
                if (list !== 'ol') { close(); html += '<ol>'; list = 'ol'; }
                html += '<li>' + inline(m[1]) + '</li>';
            } else if ((m = line.match(/^#{1,4}\s+(.*)$/))) {
                close(); html += '<h4>' + inline(m[1]) + '</h4>';
            } else if (line.trim() === '') {
                close();
            } else if (/^\|.*\|$/.test(line.trim())) {
                close();
                if (!/^\|[\s:|-]+\|$/.test(line.trim())) {
                    html += '<div class="cp-row">' + line.trim().slice(1, -1).split('|').map(function (c) { return '<span>' + inline(c.trim()) + '</span>'; }).join('') + '</div>';
                }
            } else {
                close(); html += '<p>' + inline(line) + '</p>';
            }
        });
        close();
        return html;
    }

    // ------------------------------------------------------------ μηνύματα
    var TYPE = { call: 'Κλήση', meeting: 'Συνάντηση', email: 'Email', task: 'Εργασία', note: 'Σημείωση' };
    function fmtDate(s) {
        if (!s) return '';
        var d = new Date(s.replace(' ', 'T'));
        return isNaN(d) ? s : d.toLocaleString('el-GR', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    }
    function fmtRange(p) {
        if (p.all_day) return new Date(p.start.replace(' ', 'T')).toLocaleDateString('el-GR', { weekday: 'short', day: '2-digit', month: '2-digit' }) + ' · όλη μέρα';
        var e = new Date(p.end.replace(' ', 'T'));
        return fmtDate(p.start) + '–' + (isNaN(e) ? '' : e.toLocaleTimeString('el-GR', { hour: '2-digit', minute: '2-digit' }));
    }
    function proposalCard(p) {
        if (p.kind === 'email') {
            return '<div class="cp-proposal cp-proposal-mail" data-proposal="' + esc(p.id) + '">'
                + '<div class="cp-proposal-head"><span class="cp-tag strong">' + (p.reply ? (p.reply_all ? 'Απάντηση σε όλους' : 'Απάντηση') : 'Νέο email') + '</span>'
                + (p.reply ? '<span class="muted small">σε «' + esc(p.reply.subject || '(χωρίς θέμα)') + '» · ' + esc(p.reply.from) + '</span>' : '') + '</div>'
                + '<label class="cp-field"><span>Προς</span><input type="text" name="to" value="' + esc((p.to || []).join(', ')) + '"' + (p.reply ? ' placeholder="ο αποστολέας"' : '') + '></label>'
                + '<label class="cp-field"><span>Κοιν.</span><input type="text" name="cc" value="' + esc((p.cc || []).join(', ')) + '"></label>'
                + '<label class="cp-field"><span>Θέμα</span><input type="text" name="subject" maxlength="255" value="' + esc(p.subject) + '"></label>'
                + '<textarea name="body" rows="7" aria-label="Κείμενο email">' + esc(p.body) + '</textarea>'
                + '<div class="cp-proposal-actions"><button type="button" class="btn btn-primary btn-sm" data-cp-accept>Αποστολή</button>'
                + '<button type="button" class="btn btn-ghost btn-sm" data-cp-dismiss>Όχι</button></div></div>';
        }
        if (p.kind === 'event') {
            return '<div class="cp-proposal" data-proposal="' + esc(p.id) + '">'
                + '<div class="cp-proposal-head"><span class="cp-tag strong">Συνάντηση Outlook</span><span class="muted small">' + esc(fmtRange(p)) + '</span>'
                + (p.teams ? '<span class="cp-tag">Teams</span>' : '') + '</div>'
                + '<strong>' + esc(p.subject) + '</strong>'
                + (p.location ? '<p class="small muted">📍 ' + esc(p.location) + '</p>' : '')
                + (p.body ? '<p class="small muted">' + esc(p.body) + '</p>' : '')
                + ((p.attendees || []).length ? '<div class="cp-tags">' + p.attendees.map(function (a) { return '<span class="cp-tag">' + esc(a) + '</span>'; }).join('') + '</div>' : '')
                + '<div class="cp-proposal-actions"><button type="button" class="btn btn-primary btn-sm" data-cp-accept>Προσθήκη στο ημερολόγιο</button>'
                + '<button type="button" class="btn btn-ghost btn-sm" data-cp-dismiss>Όχι</button></div></div>';
        }
        if (p.kind === 'company_update' || p.kind === 'contact_update') {
            var rec = p.company || p.contact || {};
            var rows = Object.keys(p.changes || {}).map(function (k) {
                var c = p.changes[k], from = c.from_label !== undefined ? c.from_label : c.from, to = c.to_label !== undefined ? c.to_label : c.to;
                return '<div class="cp-change"><span class="cp-change-label">' + esc((p.labels || {})[k] || k) + '</span>'
                    + '<span class="cp-change-from">' + (from ? esc(from) : '<i>κενό</i>') + '</span><span class="cp-change-arrow">→</span>'
                    + '<span class="cp-change-to">' + (to ? esc(to) : '<i>κενό</i>') + '</span></div>';
            }).join('');
            return '<div class="cp-proposal" data-proposal="' + esc(p.id) + '">'
                + '<div class="cp-proposal-head"><span class="cp-tag strong">' + (p.kind === 'contact_update' ? 'Αλλαγή επαφής' : 'Αλλαγή πελάτη') + '</span><a class="small" href="' + esc(rec.url) + '">' + esc(rec.label) + '</a></div>'
                + '<div class="cp-changes">' + rows + '</div>'
                + (p.warnings || []).map(function (w) { return '<p class="small cp-warn">⚠ ' + esc(w) + '</p>'; }).join('')
                + '<div class="cp-proposal-actions"><button type="button" class="btn btn-primary btn-sm" data-cp-accept>Αποθήκευση</button>'
                + '<button type="button" class="btn btn-ghost btn-sm" data-cp-dismiss>Όχι</button></div></div>';
        }
        var links = Object.keys(p.links || {}).map(function (k) { return '<span class="cp-tag">' + esc(p.links[k].label) + '</span>'; }).join('');
        return '<div class="cp-proposal" data-proposal="' + esc(p.id) + '">'
            + '<div class="cp-proposal-head"><span class="cp-tag strong">' + esc(TYPE[p.type] || p.type) + '</span>'
            + (p.due_at ? '<span class="muted small">' + esc(fmtDate(p.due_at)) + '</span>' : '')
            + (p.priority === 'high' ? '<span class="cp-tag warn">Υψηλή προτεραιότητα</span>' : '') + '</div>'
            + '<strong>' + esc(p.subject) + '</strong>'
            + (p.body ? '<p class="small muted">' + esc(p.body) + '</p>' : '')
            + (links ? '<div class="cp-tags">' + links + '</div>' : '')
            + '<div class="cp-proposal-actions"><button type="button" class="btn btn-primary btn-sm" data-cp-accept>Δημιουργία</button>'
            + '<button type="button" class="btn btn-ghost btn-sm" data-cp-dismiss>Όχι</button></div></div>';
    }
    function stepsHtml(steps) {
        if (!steps || !steps.length) return '';
        var seen = {};
        return '<div class="cp-steps">' + steps.filter(function (s) { var k = s.label; if (seen[k]) return false; seen[k] = 1; return true; })
            .map(function (s) { return '<span class="cp-step' + (s.error ? ' err' : '') + '">' + esc(s.label) + '</span>'; }).join('') + '</div>';
    }
    function add(role, html) {
        if (welcome) welcome.hidden = true;
        var el = document.createElement('div');
        el.className = 'cp-msg cp-' + role;
        el.innerHTML = html;
        body.appendChild(el);
        body.scrollTop = body.scrollHeight;
        return el;
    }
    function sourcesHtml(list) {
        list = (list || []).filter(function (s) { return /^https?:\/\//i.test(s.url || ''); });
        if (!list.length) return '';
        return '<div class="cp-sources"><div class="cp-sources-h">Πηγές</div>' + list.map(function (s, i) {
            return '<a class="cp-source" href="' + esc(s.url) + '" target="_blank" rel="noopener noreferrer nofollow" title="' + esc(s.url) + '">'
                + '<span class="cp-source-n">' + (i + 1) + '</span><span class="cp-source-t">' + esc(s.title) + '</span><span class="cp-source-h">' + esc(s.host) + '</span></a>';
        }).join('') + '</div>';
    }
    function assistant(m) {
        return stepsHtml(m.steps) + '<div class="cp-text">' + markdown(m.text || m.reply) + '</div>' + sourcesHtml(m.sources) + (m.proposals || []).map(proposalCard).join('');
    }

    function clear() {
        body.querySelectorAll('.cp-msg').forEach(function (n) { n.remove(); });
        if (welcome) welcome.hidden = false;
    }

    function load(id) {
        clear();
        return request(url + '/' + id).then(function (res) {
            conversation = res.id;
            sessionStorage.setItem(KEY, String(res.id));
            res.messages.forEach(function (m) { m.role === 'user' ? add('user', esc(m.text)) : add('assistant', assistant(m)); });
        }).catch(function () { conversation = 0; sessionStorage.removeItem(KEY); });
    }

    var PHASES = ['Σκέφτομαι…', 'Ψάχνω στα δεδομένα…', 'Ψάχνω και στο διαδίκτυο αν χρειάζεται…', 'Συνδυάζω τα αποτελέσματα…', 'Γράφω την απάντηση…'];
    function ask(message) {
        message = (message || '').trim();
        if (!message || sending) return;
        sending = true;
        send.disabled = true;
        add('user', esc(message));
        text.value = '';
        grow();
        var wait = add('assistant', '<div class="ai-thinking"><span class="ai-dots"><i></i><i></i><i></i></span> <span data-phase>' + PHASES[0] + '</span></div>');
        var i = 0;
        var timer = setInterval(function () { i = Math.min(i + 1, PHASES.length - 1); var ph = wait.querySelector('[data-phase]'); if (ph) ph.textContent = PHASES[i]; }, 2500);
        var ctx = context();
        request(url, { message: message, conversation_id: conversation || '', path: ctx.path, page_title: ctx.page_title, entity_type: ctx.entity_type, entity_id: ctx.entity_id })
            .then(function (res) {
                conversation = res.conversation_id;
                sessionStorage.setItem(KEY, String(conversation));
                wait.innerHTML = assistant(res);
            })
            .catch(function (err) {
                wait.classList.add('cp-error');
                wait.innerHTML = '<div class="cp-text"><p>' + esc(err.message) + '</p></div>';
            })
            .finally(function () {
                clearInterval(timer);
                sending = false;
                send.disabled = false;
                body.scrollTop = body.scrollHeight;
                text.focus();
            });
    }

    // ------------------------------------------------------------ άνοιγμα / κλείσιμο
    function open(prefill) {
        renderContext();
        panel.hidden = false;
        backdrop.hidden = false;
        document.documentElement.classList.add('cp-open');
        panel.offsetWidth; // ώστε να γίνει η μετάβαση
        panel.classList.add('is-open');
        var ready = !loaded && conversation ? load(conversation) : Promise.resolve();
        loaded = true;
        // Πρώτα φορτώνεται η προηγούμενη συνομιλία, μετά στέλνεται η νέα ερώτηση
        ready.then(function () { if (prefill) ask(prefill); else setTimeout(function () { text.focus(); }, 150); });
    }
    function close() {
        panel.classList.remove('is-open');
        document.documentElement.classList.remove('cp-open');
        backdrop.hidden = true;
        setTimeout(function () { if (!panel.classList.contains('is-open')) panel.hidden = true; }, 200);
    }
    function grow() { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 160) + 'px'; }

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-copilot-open]')) { e.preventDefault(); panel.hidden ? open() : close(); return; }
        if (e.target.closest('[data-copilot-close]')) { close(); return; }
        var ask1 = e.target.closest('[data-copilot-ask]');
        if (ask1) { e.preventDefault(); open(ask1.dataset.copilotAsk); }
    });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'j' || e.key === 'J')) { e.preventDefault(); panel.hidden ? open() : close(); }
        else if (e.key === 'Escape' && !panel.hidden) close();
    });

    form.addEventListener('submit', function (e) { e.preventDefault(); ask(text.value); });
    text.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(text.value); } });
    text.addEventListener('input', grow);
    panel.querySelector('[data-cp-suggest]').addEventListener('click', function (e) { var c = e.target.closest('.cp-chip'); if (c) ask(c.textContent); });
    panel.querySelector('[data-cp-new]').addEventListener('click', function () {
        conversation = 0; sessionStorage.removeItem(KEY); clear(); renderContext(); text.focus();
    });

    // Ιστορικό
    panel.querySelector('[data-cp-history-btn]').addEventListener('click', function () {
        var box = panel.querySelector('[data-cp-history]');
        request(url + '/conversations').then(function (res) {
            box.innerHTML = res.items.length ? res.items.map(function (c) {
                return '<div class="cp-hist-item"><button type="button" class="cp-hist-open" data-id="' + c.id + '">' + esc(c.title || 'Συνομιλία')
                    + '<small>' + esc(fmtDate(c.updated_at)) + '</small></button><button type="button" class="btn-icon cp-hist-del" data-del="' + c.id + '" aria-label="Διαγραφή συνομιλίας">×</button></div>';
            }).join('') : '<div class="muted small cp-history-empty">Δεν υπάρχουν συνομιλίες ακόμη.</div>';
        }).catch(function (err) { box.innerHTML = '<div class="muted small cp-history-empty">' + esc(err.message) + '</div>'; });
    });
    panel.querySelector('[data-cp-history]').addEventListener('click', function (e) {
        var o = e.target.closest('[data-id]'), d = e.target.closest('[data-del]');
        if (d) {
            e.stopPropagation();
            request(url + '/' + d.dataset.del + '/delete', {}).then(function () {
                d.closest('.cp-hist-item').remove();
                if (Number(d.dataset.del) === conversation) { conversation = 0; sessionStorage.removeItem(KEY); clear(); }
            });
        } else if (o) { load(o.dataset.id); }
    });

    // Προτάσεις
    body.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-cp-accept], [data-cp-dismiss]');
        if (!btn) return;
        var card = btn.closest('[data-proposal]');
        var data = { proposal_id: card.dataset.proposal, do: btn.hasAttribute('data-cp-accept') ? 'accept' : 'dismiss' };
        // Οι διορθώσεις του χρήστη στο email πριν την αποστολή
        card.querySelectorAll('input[name], textarea[name]').forEach(function (f) { data[f.name] = f.value; });
        card.querySelectorAll('button, input, textarea').forEach(function (b) { b.disabled = true; });
        request(url + '/' + conversation + '/proposal', data)
            .then(function (res) {
                card.classList.add('done');
                card.querySelector('.cp-proposal-actions').innerHTML = '<span class="small">' + esc(res.message) + '</span>'
                    + (res.url ? ' <a class="small" href="' + esc(res.url) + '">Άνοιγμα</a>' : '');
                if (window.toast) window.toast(res.message, 'success', 2500);
            })
            .catch(function (err) { notify(err.message); card.querySelectorAll('button, input, textarea').forEach(function (b) { b.disabled = false; }); });
    });

    window.Copilot = { open: open, ask: function (q) { open(q); } };
})();

/* Καταγραφή ενεργειών: ανάλυση με AI και ερωτήσεις μέσω του βοηθού */
(function () {
    'use strict';
    var box = document.querySelector('[data-au-ai]');
    if (!box) return;
    var out = box.querySelector('[data-au-ai-out]');
    var btn = box.querySelector('[data-au-ai-analyze]');
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || (window.APP || {}).csrf || ''; };
    var LEVEL = { high: 'Υψηλή', medium: 'Μέτρια', low: 'Χαμηλή' };

    box.querySelector('[data-au-ai-ask]').addEventListener('submit', function (e) {
        e.preventDefault();
        var q = this.q.value.trim();
        if (!q) return;
        if (window.Copilot) window.Copilot.ask(q + ' (στην καταγραφή ενεργειών)');
        this.q.value = '';
    });

    btn.addEventListener('click', function () {
        btn.disabled = true;
        btn.classList.add('is-busy');
        out.hidden = false;
        out.innerHTML = '<div class="ai-thinking"><span class="ai-dots"><i></i><i></i><i></i></span> Διαβάζω την καταγραφή…</div>';
        var fd = new FormData();
        fd.append('_token', csrf());
        fetch(box.dataset.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': csrf() } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'HTTP ' + r.status }; }); })
            .then(function (res) {
                if (!res.ok) throw new Error(res.error || 'Σφάλμα AI.');
                var h = '<div class="au-ai-head"><strong>' + esc(res.headline) + '</strong><span class="muted small">' + res.total + ' ενέργειες</span></div>'
                    + '<p>' + esc(res.summary) + '</p>';
                if (res.concerns.length) {
                    h += '<h4>Αξίζουν προσοχή</h4><div class="au-ai-concerns">' + res.concerns.map(function (c) {
                        return '<div class="au-ai-concern lvl-' + esc(c.level) + '"><span class="au-ai-lvl">' + esc(LEVEL[c.level] || c.level) + '</span><div><strong>' + esc(c.title) + '</strong><p>' + esc(c.detail) + '</p>'
                            + (c.url ? '<a href="' + esc(c.url) + '">Δες τις ενέργειες →</a>' : '') + '</div></div>';
                    }).join('') + '</div>';
                } else {
                    h += '<p class="au-ai-ok">✓ Δεν βρέθηκε κάτι ανησυχητικό.</p>';
                }
                var cols = '';
                if (res.highlights.length) cols += '<div><h4>Τι έγινε</h4><ul>' + res.highlights.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>';
                if (res.people.length) cols += '<div><h4>Ανά χρήστη</h4><ul>' + res.people.map(function (p) { return '<li><strong>' + esc(p.user) + ':</strong> ' + esc(p.summary) + '</li>'; }).join('') + '</ul></div>';
                if (res.recommendations.length) cols += '<div><h4>Προτάσεις</h4><ul>' + res.recommendations.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>';
                out.innerHTML = h + (cols ? '<div class="au-ai-cols">' + cols + '</div>' : '');
            })
            .catch(function (err) { out.innerHTML = '<p class="text-danger">' + esc(err.message) + '</p>'; })
            .finally(function () { btn.disabled = false; btn.classList.remove('is-busy'); });
    });
})();
