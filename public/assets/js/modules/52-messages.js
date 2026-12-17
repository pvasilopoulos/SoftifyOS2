/* Μηνύματα μεταξύ χρηστών και ομάδων.
   1) Σε κάθε σελίδα: μετρητής αδιάβαστων (topbar + μενού), ειδοποίηση browser και ήχος.
   2) Στη σελίδα /messages: λίστα συνομιλιών, μηνύματα, αποστολή με αρχεία, αντιδράσεις, επεξεργασία/διαγραφή,
      καρφιτσώματα, μέλη, «γράφει…», «διαβάστηκε», παρουσία. Ζωντανή ενημέρωση με polling. */
(function () {
    'use strict';
    var APP = window.APP || { base: '' };
    var BASE = (APP.base || '').replace(/\/$/, '');
    var U = function (p) { return BASE + p; };
    var LS_NOTIFIED = 'softify.msg.notified';
    var LS_SOUND = 'softify.msg.sound';

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function api(path, opts) {
        if (!window.CRM || !window.CRM.api) return Promise.reject(new Error('Δεν φορτώθηκε η εφαρμογή.'));
        return window.CRM.api(U(path), opts || {});
    }
    function toast(msg, type) { if (window.toast) window.toast(msg, type || 'error'); }
    function soundOn() { return localStorage.getItem(LS_SOUND) !== '0'; }

    // Σύντομος ήχος ειδοποίησης (χωρίς αρχείο ήχου)
    var audioCtx = null;
    function beep() {
        if (!soundOn()) return;
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            var o = audioCtx.createOscillator(), g = audioCtx.createGain();
            o.type = 'sine'; o.frequency.value = 880;
            g.gain.setValueAtTime(0.0001, audioCtx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.08, audioCtx.currentTime + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, audioCtx.currentTime + 0.25);
            o.connect(g); g.connect(audioCtx.destination);
            o.start(); o.stop(audioCtx.currentTime + 0.26);
        } catch (e) { /* χωρίς ήχο */ }
    }
    function browserNotify(title, body, channel, messageId) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        try {
            var n = new Notification(title, { body: body, tag: 'softify-msg-' + (channel || 'activity'), silent: true });
            n.onclick = function () { window.focus(); location.href = U(messageId ? '/messages?m=' + messageId : channel ? '/messages?c=' + channel : '/messages'); n.close(); };
        } catch (e) { /* ορισμένοι browsers δεν επιτρέπουν Notification εκτός service worker */ }
    }

    // ------------------------------------------------------------------ μετρητής αδιάβαστων (όλες οι σελίδες)
    function setBadge(total) {
        document.querySelectorAll('[data-msg-badge]').forEach(function (b) {
            var n = b.querySelector('.msg-badge');
            if (!n) { n = document.createElement('span'); n.className = 'msg-badge'; b.appendChild(n); }
            n.textContent = total > 99 ? '99+' : String(total);
            n.hidden = !total;
        });
        document.querySelectorAll('.nav-link[href$="/messages"]').forEach(function (a) {
            var n = a.querySelector('.msg-badge');
            if (!n) { n = document.createElement('span'); n.className = 'msg-badge msg-badge-nav'; a.appendChild(n); }
            n.textContent = total > 99 ? '99+' : String(total);
            n.hidden = !total;
        });
        var t = document.title.replace(/^\(\d+\+?\)\s*/, '');
        document.title = total ? '(' + (total > 99 ? '99+' : total) + ') ' + t : t;
    }

    function startBadge() {
        if (!document.querySelector('[data-msg-badge]') || document.querySelector('[data-msg-app]')) return;
        var timer = null;
        var notified = parseInt(localStorage.getItem(LS_NOTIFIED) || '0', 10) || 0;
        function tick() {
            api('/messages/unread?after=' + notified).then(function (res) {
                setBadge(res.total);
                // Την πρώτη φορά σε αυτόν τον browser δεν ειδοποιεί για παλιά μηνύματα
                if (!notified) { notified = res.max_id; localStorage.setItem(LS_NOTIFIED, String(notified)); return; }
                var fresh = (res.latest || []).filter(function (m) { return m.id > notified; });
                if (fresh.length) {
                    notified = Math.max.apply(null, fresh.map(function (m) { return m.id; }).concat([notified]));
                    localStorage.setItem(LS_NOTIFIED, String(notified));
                    beep();
                    browserNotify(fresh[0].title, fresh[0].text, fresh[0].channel, fresh[0].id);
                }
            }).catch(function () { /* σιωπηλά: θα ξαναδοκιμάσει */ });
        }
        function schedule() { clearInterval(timer); timer = setInterval(tick, document.hidden ? 60000 : 20000); }
        document.addEventListener('visibilitychange', function () { schedule(); if (!document.hidden) tick(); });
        tick(); schedule();
    }

    // ------------------------------------------------------------------ μορφοποίηση μηνυμάτων (ασφαλές υποσύνολο markdown)
    var ME = 0;
    function format(src, names) {
        var blocks = [];
        var s = esc(src || '');
        s = s.replace(/```(?:[a-z0-9]*\n)?([\s\S]*?)```/g, function (_, code) { blocks.push('<pre class="msg-code">' + code.replace(/^\n|\n$/g, '') + '</pre>'); return '\u0000' + (blocks.length - 1) + '\u0000'; });
        var inl = [];
        s = s.replace(/`([^`\n]+)`/g, function (_, c) { inl.push('<code>' + c + '</code>'); return '\u0001' + (inl.length - 1) + '\u0001'; });
        s = s.replace(/&lt;@(\d+)&gt;/g, function (_, id) {
            inl.push('<span class="msg-mention' + (+id === ME ? ' me' : '') + '">@' + esc((names && names[id]) || 'χρήστης') + '</span>');
            return '\u0001' + (inl.length - 1) + '\u0001';
        });
        s = s.replace(/(^|[\s(])(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g, function (_, pre, url) {
            // Ο σύνδεσμος φυλάγεται ώστε η μορφοποίηση (_ * ~) να μην αλλάζει τη διεύθυνση
            inl.push('<a href="' + url + '" target="_blank" rel="noopener noreferrer nofollow">' + url + '</a>');
            return pre + '\u0001' + (inl.length - 1) + '\u0001';
        });
        s = s.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[\s(])_([^_\n]+)_(?=$|[\s).,!?;:])/g, '$1<em>$2</em>')
            .replace(/(^|[\s(])\*([^*\n]+)\*(?=$|[\s).,!?;:])/g, '$1<em>$2</em>')
            .replace(/~~([^~\n]+)~~/g, '<s>$1</s>');
        s = s.split('\n').map(function (line) {
            var m = line.match(/^&gt;\s?(.*)$/);
            return m ? '<span class="msg-quote">' + m[1] + '</span>' : line;
        }).join('\n').replace(/\n/g, '<br>');
        s = s.replace(/\u0001(\d+)\u0001/g, function (_, i) { return inl[+i]; });
        return s.replace(/\u0000(\d+)\u0000/g, function (_, i) { return blocks[+i]; }).replace(/<br>(<pre)/g, '$1').replace(/(<\/pre>)<br>/g, '$1');
    }

    var DAY = new Intl.DateTimeFormat('el-GR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    var TIME = new Intl.DateTimeFormat('el-GR', { hour: '2-digit', minute: '2-digit' });
    var SHORT = new Intl.DateTimeFormat('el-GR', { day: '2-digit', month: '2-digit' });
    function dayLabel(d) {
        var today = new Date(); today.setHours(0, 0, 0, 0);
        var x = new Date(d); x.setHours(0, 0, 0, 0);
        var diff = Math.round((today - x) / 86400000);
        return diff === 0 ? 'Σήμερα' : diff === 1 ? 'Χθες' : DAY.format(d);
    }
    function listTime(s) {
        if (!s) return '';
        var d = new Date(s.replace(' ', 'T'));
        var today = new Date();
        return d.toDateString() === today.toDateString() ? TIME.format(d) : SHORT.format(d);
    }
    function avatar(p, cls) {
        if (!p) return '<span class="msg-av msg-av-sys ' + (cls || '') + '">ℹ</span>';
        return '<span class="msg-av ' + (cls || '') + '" style="--av:' + esc(p.color) + '" title="' + esc(p.name) + '">' + esc(p.initials)
            + (p.presence ? '<i class="msg-dot is-' + esc(p.presence) + '"></i>' : '') + '</span>';
    }
    var PRESENCE = { online: 'Συνδεδεμένος', busy: 'Απασχολημένος', away: 'Εκτός', offline: 'Αποσυνδεδεμένος' };

    // ------------------------------------------------------------------ σελίδα μηνυμάτων
    function startApp(root) {
        var boot = JSON.parse(root.querySelector('[data-msg-boot]').textContent);
        ME = boot.me.id;
        var $ = function (s) { return root.querySelector(s); };
        var list = $('[data-msg-list]'), conv = $('[data-msg-conv]'), placeholder = $('[data-msg-placeholder]');
        var stream = $('[data-msg-stream]'), scroller = $('[data-msg-scroll]'), input = $('[data-msg-input]');
        var fileInput = $('[data-msg-file]'), filesBox = $('[data-msg-files]'), panel = $('[data-msg-panel]');
        var state = {
            channels: [], current: null, messages: {}, order: [], after: 0, since: null, more: false,
            reads: [], editing: null, pending: [], filter: '', polling: null, busy: false, lastTyping: 0, people: null, panel: null,
            notified: parseInt(localStorage.getItem(LS_NOTIFIED) || '0', 10) || 0, first: true,
            thread: null, members: null, activity: { threads: 0, mentions: 0 },
        };

        // ---------------- λίστα συνομιλιών
        function renderList() {
            var f = fold(state.filter);
            var items = state.channels.filter(function (c) { return !f || fold(c.name).indexOf(f) >= 0; });
            var groups = [
                ['channel', 'Κανάλια', items.filter(function (c) { return c.type === 'channel' && !c.archived; })],
                ['group', 'Ομαδικές συνομιλίες', items.filter(function (c) { return c.type === 'group' && !c.archived; })],
                ['dm', 'Προσωπικά', items.filter(function (c) { return c.type === 'dm'; })],
                ['archived', 'Αρχειοθετημένες', items.filter(function (c) { return c.type !== 'dm' && c.archived; })],
            ];
            var html = groups.filter(function (g) { return g[2].length; }).map(function (g) {
                return '<div class="msg-group"><div class="msg-group-h">' + esc(g[1]) + '</div>' + g[2].map(item).join('') + '</div>';
            }).join('');
            list.innerHTML = html || '<div class="msg-empty muted">' + (f ? 'Δεν βρέθηκε συνομιλία.' : 'Δεν υπάρχουν συνομιλίες ακόμη. Ξεκινήστε με «Νέο».') + '</div>';
        }
        function chIcon(c) {
            if (c.type === 'dm') return avatar(c.other, 'msg-av-sm');
            return '<span class="msg-ch-icon">' + (c.type === 'channel' ? (c.private ? '🔒' : '#') : '👥') + '</span>';
        }
        function item(c) {
            var active = state.current === c.id;
            return '<button type="button" class="msg-item' + (active ? ' active' : '') + (c.unread ? ' unread' : '') + (c.muted ? ' muted' : '') + '" data-open="' + c.id + '">'
                + chIcon(c)
                + '<span class="msg-item-body"><span class="msg-item-top"><span class="msg-item-name">' + esc(c.name || 'Ομαδική συνομιλία') + '</span>'
                + '<span class="msg-item-time">' + esc(listTime(c.last_at)) + '</span></span>'
                + '<span class="msg-item-last">' + (c.muted ? '🔕 ' : '') + esc(c.last || c.topic || '') + '</span></span>'
                + (c.mentions ? '<span class="msg-count msg-count-at" title="Σας ανέφεραν">@</span>' : '')
                + (c.unread ? '<span class="msg-count">' + (c.unread > 99 ? '99+' : c.unread) + '</span>' : '')
                + '</button>';
        }
        list.addEventListener('click', function (e) {
            var b = e.target.closest('[data-open]');
            if (b) open(parseInt(b.dataset.open, 10));
        });
        $('[data-msg-filter]').addEventListener('input', function (e) { state.filter = e.target.value.trim(); renderList(); });

        function totalUnread() {
            return state.channels.reduce(function (s, c) { return s + (c.muted || c.archived ? 0 : c.unread); }, 0);
        }

        // ---------------- άνοιγμα συνομιλίας
        function chan() { return state.channels.find(function (c) { return c.id === state.current; }) || null; }
        function open(id, keepView, around, keepPanel) {
            if (!id) return Promise.resolve();
            cancelEdit();
            state.current = id; state.messages = {}; state.order = []; state.after = 0; state.since = null; state.reads = []; state.pending = []; state.members = null;
            renderFiles();
            history.replaceState(null, '', U('/messages?c=' + id));
            placeholder.hidden = true; conv.hidden = false;
            if (!keepView) root.dataset.view = 'conv';
            stream.innerHTML = '<div class="msg-empty muted">Φόρτωση…</div>';
            renderHead();
            renderList();
            if (!keepPanel) closePanel();
            return api('/messages/' + id + '/history' + (around ? '?around=' + around : '')).then(function (res) {
                if (state.current !== id) return;
                stream.innerHTML = '';
                state.more = res.more;
                merge(res.messages);
                renderStream(true);
                poll();
                if (!around) input.focus();
            }).catch(function (err) {
                stream.innerHTML = '<div class="msg-empty muted">' + esc(err.message) + '</div>';
            });
        }
        function renderHead() {
            var c = chan();
            if (!c) return;
            $('[data-msg-title]').textContent = c.name || 'Ομαδική συνομιλία';
            var sub = c.type === 'dm'
                ? (c.other ? PRESENCE[c.other.presence] + (c.other.title ? ' · ' + c.other.title : '') : '')
                : c.members + ' μέλη' + (c.topic ? ' · ' + c.topic : '');
            $('[data-msg-subtitle]').textContent = sub;
            $('[data-msg-head-av]').innerHTML = chIcon(c);
            $('[data-msg-archived]').hidden = !c.archived;
            $('[data-msg-composer]').hidden = c.archived;
        }
        $('[data-msg-back]').addEventListener('click', function () { root.dataset.view = 'list'; });

        // ---------------- μηνύματα
        function merge(msgs) {
            (msgs || []).forEach(function (m) {
                if (!state.messages[m.id]) state.order.push(m.id);
                state.messages[m.id] = m;
                if (m.id > state.after) state.after = m.id;
            });
            state.order.sort(function (a, b) { return a - b; });
        }
        function nearBottom() { return scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 120; }
        function renderStream(toBottom, keepOffset) {
            var stick = toBottom || nearBottom();
            var prevH = scroller.scrollHeight, prevTop = scroller.scrollTop;
            var html = '', lastDay = '', prev = null;
            var c = chan();
            // Ως πού έχουν διαβάσει οι άλλοι: «Διαβάστηκε» στο τελευταίο δικό μου μήνυμα
            var lastMine = 0;
            state.order.forEach(function (id) { var m = state.messages[id]; if (m.mine && !m.deleted) lastMine = id; });
            state.order.forEach(function (id) {
                var m = state.messages[id];
                var d = new Date(m.created_at);
                var day = d.toDateString();
                if (day !== lastDay) { html += '<div class="msg-day"><span>' + esc(dayLabel(d)) + '</span></div>'; lastDay = day; prev = null; }
                if (m.kind === 'system') { html += '<div class="msg-sys">' + esc(m.body) + ' <time>' + TIME.format(d) + '</time></div>'; prev = null; return; }
                var grouped = prev && prev.user && m.user && prev.user.id === m.user.id && (d - new Date(prev.created_at)) < 5 * 60000;
                html += msgHtml(m, grouped, d, id === lastMine ? readLabel(id, c) : '');
                prev = m;
            });
            if (!state.order.length) html = '<div class="msg-empty muted">Δεν υπάρχουν μηνύματα ακόμη. Πείτε ένα γεια! 👋</div>';
            stream.innerHTML = html;
            $('[data-msg-more]').hidden = !state.more;
            if (keepOffset) scroller.scrollTop = scroller.scrollHeight - prevH + prevTop;
            else if (stick) scroller.scrollTop = scroller.scrollHeight;
        }
        function readLabel(id, c) {
            var readers = state.reads.filter(function (r) { return r.last_read_id >= id; });
            if (!readers.length) return '<div class="msg-read">Στάλθηκε</div>';
            if (c && c.type === 'dm') return '<div class="msg-read">✓✓ Διαβάστηκε</div>';
            return '<div class="msg-read">✓✓ Διαβάστηκε από ' + readers.length + (state.reads.length ? '/' + state.reads.length : '') + '</div>';
        }
        function msgHtml(m, grouped, d, read, inThread) {
            var body = m.deleted ? '<span class="msg-deleted">Το μήνυμα διαγράφηκε</span>' : format(m.body, m.names);
            var atts = (m.attachments || []).map(function (a) {
                return a.image
                    ? '<a class="msg-img" href="' + esc(a.url) + '" target="_blank" rel="noopener"><img src="' + esc(a.view) + '" alt="' + esc(a.name) + '" loading="lazy"></a>'
                    : '<a class="msg-att" href="' + esc(a.url) + '"><span class="msg-att-ext">' + esc((a.ext || 'αρχ').slice(0, 4).toUpperCase()) + '</span><span><strong>' + esc(a.name) + '</strong><small>' + esc(a.size) + '</small></span></a>';
            }).join('');
            var reacts = (m.reactions || []).map(function (r) {
                return '<button type="button" class="msg-react' + (r.mine ? ' mine' : '') + '" data-react="' + esc(r.emoji) + '" title="' + esc(r.users.join(', ')) + '">' + r.emoji + ' ' + r.count + '</button>';
            }).join('');
            var tools = m.deleted ? '' : '<div class="msg-tools">'
                + '<button type="button" data-act="react-pick" title="Αντίδραση" aria-label="Αντίδραση">🙂</button>'
                + (!inThread && !m.parent_id ? '<button type="button" data-act="thread" title="Απάντηση σε νήμα" aria-label="Απάντηση σε νήμα">💬</button>' : '')
                + (m.parent_id ? '' : '<button type="button" data-act="pin" title="' + (m.pinned ? 'Ξεκαρφίτσωμα' : 'Καρφίτσωμα') + '" aria-label="Καρφίτσωμα">📌</button>')
                + (boot.task ? '<button type="button" data-act="task" title="Δημιουργία εργασίας" aria-label="Δημιουργία εργασίας">✅</button>' : '')
                + (m.mine ? '<button type="button" data-act="edit" title="Επεξεργασία" aria-label="Επεξεργασία">✏️</button>' : '')
                + (m.mine || canManage() ? '<button type="button" data-act="delete" title="Διαγραφή" aria-label="Διαγραφή">🗑️</button>' : '')
                + '</div>';
            var thread = !inThread && m.reply_count ? '<button type="button" class="msg-thread-link" data-act="thread">'
                + '<span class="msg-thread-avs">' + (m.repliers || []).map(function (p) { return avatar(p, 'msg-av-xs'); }).join('') + '</span>'
                + '<strong>' + m.reply_count + (m.reply_count === 1 ? ' απάντηση' : ' απαντήσεις') + '</strong>'
                + (m.last_reply ? '<span class="muted">' + esc(listTime(m.last_reply)) + '</span>' : '') + '<span class="msg-thread-go">Προβολή νήματος ›</span></button>' : '';
            return '<div class="msg' + (grouped ? ' grouped' : '') + (m.mine ? ' mine' : '') + (m.pinned ? ' pinned' : '') + (m.mentions_me ? ' mention-me' : '') + '" data-id="' + m.id + '">'
                + (grouped ? '<span class="msg-gutter"><time>' + TIME.format(d) + '</time></span>' : avatar(m.user ? Object.assign({}, m.user, { presence: null }) : null))
                + '<div class="msg-content">'
                + (grouped ? '' : '<div class="msg-meta"><strong>' + esc(m.user ? m.user.name : 'Σύστημα') + '</strong><time title="' + esc(d.toLocaleString('el-GR')) + '">' + TIME.format(d) + '</time>' + (m.pinned ? '<span class="msg-pin-tag">📌 καρφιτσωμένο</span>' : '') + '</div>')
                + '<div class="msg-body">' + body + (m.edited && !m.deleted ? ' <span class="msg-edited">(επεξεργάστηκε)</span>' : '') + '</div>'
                + (atts ? '<div class="msg-atts">' + atts + '</div>' : '')
                + (reacts ? '<div class="msg-reacts">' + reacts + '</div>' : '')
                + thread
                + read
                + '</div>' + tools + '</div>';
        }
        function canManage() {
            var c = chan();
            return !!c && c.type !== 'dm' && (c.owner || boot.admin);
        }

        $('[data-msg-more] button').addEventListener('click', function () {
            var first = state.order[0];
            if (!first) return;
            api('/messages/' + state.current + '/history?before=' + first).then(function (res) {
                state.more = res.more;
                merge(res.messages);
                renderStream(false, true);
            }).catch(function (err) { toast(err.message); });
        });

        // ---------------- ενέργειες σε μήνυμα
        stream.addEventListener('click', function (e) { msgClick(e, function (id) { return state.messages[id]; }, false); });
        function msgClick(e, get, inThread) {
            var row = e.target.closest('.msg[data-id]');
            if (!row) return false;
            var id = parseInt(row.dataset.id, 10);
            var m = get(id);
            if (!m) return false;
            var r = e.target.closest('[data-react]');
            if (r) { react(id, r.dataset.react); return true; }
            var a = e.target.closest('[data-act]');
            if (!a) return false;
            if (a.dataset.act === 'react-pick') emojiPicker(a, function (emo) { react(id, emo); }, true);
            else if (a.dataset.act === 'thread') openThread(id);
            else if (a.dataset.act === 'task') taskModal(m);
            else if (a.dataset.act === 'edit' && inThread) editModal(m);
            else if (a.dataset.act === 'pin') api('/messages/msg/' + id + '/pin', { method: 'POST', json: {} }).then(function (res) { toast(res.pinned ? 'Καρφιτσώθηκε.' : 'Ξεκαρφιτσώθηκε.', 'success'); poll(); }).catch(function (err) { toast(err.message); });
            else if (a.dataset.act === 'edit') startEdit(m);
            else if (a.dataset.act === 'delete') {
                window.confirmDialog('Διαγραφή του μηνύματος; Δεν θα εμφανίζεται πλέον σε κανέναν.').then(function (ok) {
                    if (!ok) return;
                    api('/messages/msg/' + id + '/delete', { method: 'POST', json: {} }).then(poll).catch(function (err) { toast(err.message); });
                });
            }
            return true;
        }
        function react(id, emoji) {
            api('/messages/msg/' + id + '/react', { method: 'POST', json: { emoji: emoji } }).then(poll).catch(function (err) { toast(err.message); });
        }

        // ---------------- επιλογή emoji (για αντίδραση ή για εισαγωγή στο κείμενο)
        var picker = null;
        function closePicker() { if (picker) { picker.remove(); picker = null; } }
        function emojiPicker(anchor, onPick, reactions) {
            closePicker();
            var set = reactions ? boot.emojis : boot.emojis.concat(['😀', '😉', '😊', '🤔', '😅', '🙌', '💪', '👌', '☕', '📞', '📅', '⚠️', '❗', '❓', '🚀', '⭐']);
            picker = document.createElement('div');
            picker.className = 'msg-picker';
            picker.innerHTML = set.map(function (x) { return '<button type="button" data-emo="' + x + '">' + x + '</button>'; }).join('');
            document.body.appendChild(picker);
            var r = anchor.getBoundingClientRect();
            var top = r.top - picker.offsetHeight - 6;
            picker.style.top = Math.max(8, top < 8 ? r.bottom + 6 : top) + 'px';
            picker.style.left = Math.max(8, Math.min(window.innerWidth - picker.offsetWidth - 8, r.left - picker.offsetWidth / 2 + r.width / 2)) + 'px';
            picker.addEventListener('click', function (e) {
                var b = e.target.closest('[data-emo]');
                if (b) { onPick(b.dataset.emo); closePicker(); }
            });
        }
        document.addEventListener('click', function (e) {
            if (picker && !picker.contains(e.target) && !e.target.closest('[data-act="react-pick"],[data-msg-emoji]')) closePicker();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closePicker(); if (state.editing) cancelEdit(); } });
        $('[data-msg-emoji]').addEventListener('click', function (e) {
            emojiPicker(e.currentTarget, function (emo) {
                var s = input.selectionStart || input.value.length;
                input.value = input.value.slice(0, s) + emo + input.value.slice(input.selectionEnd || s);
                input.focus(); input.selectionStart = input.selectionEnd = s + emo.length;
                grow();
            }, false);
        });

        // ---------------- @αναφορές: αυτόματη συμπλήρωση στο πεδίο, αποθήκευση ως <@id>
        function membersOfCurrent() {
            var ch = state.current;
            if (state.members && state.members.channel === ch) return Promise.resolve(state.members.list);
            return api('/messages/' + ch + '/info').then(function (r) { state.members = { channel: ch, list: r.members }; return r.members; });
        }
        // Σύγκριση χωρίς τόνους και κεφαλαία (Βήτα = βητα)
        function fold(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
        function mentionize(ta) {
            ta._map = {};
            var pop = null, items = [], sel = 0, start = -1, seq = 0;
            function close() { if (pop) { pop.remove(); pop = null; } start = -1; }
            function draw() {
                if (!pop) {
                    pop = document.createElement('div');
                    pop.className = 'msg-mention-pop';
                    pop.setAttribute('role', 'listbox');
                    document.body.appendChild(pop);
                    pop.addEventListener('mousedown', function (e) {
                        var b = e.target.closest('[data-i]');
                        if (b) { e.preventDefault(); pick(parseInt(b.dataset.i, 10)); }
                    });
                }
                pop.innerHTML = items.map(function (p, i) {
                    return '<button type="button" role="option" data-i="' + i + '"' + (i === sel ? ' class="active" aria-selected="true"' : '') + '>' + avatar(p, 'msg-av-sm') + '<span><strong>' + esc(p.name) + '</strong><small class="muted">' + esc(p.title || PRESENCE[p.presence] || '') + '</small></span></button>';
                }).join('');
                var r = ta.getBoundingClientRect();
                pop.style.left = Math.max(8, r.left) + 'px';
                pop.style.width = Math.min(320, Math.max(220, r.width)) + 'px';
                pop.style.top = Math.max(8, r.top - pop.offsetHeight - 6) + 'px';
            }
            function pick(i) {
                var p = items[i];
                if (!p || start < 0) return close();
                ta._map[p.name] = p.id;
                var pos = ta.selectionStart;
                ta.value = ta.value.slice(0, start) + '@' + p.name + ' ' + ta.value.slice(pos);
                var caret = start + p.name.length + 2;
                close();
                ta.focus();
                ta.selectionStart = ta.selectionEnd = caret;
                ta.dispatchEvent(new Event('input'));
            }
            ta.addEventListener('input', function () {
                var pos = ta.selectionStart;
                var m = ta.value.slice(0, pos).match(/(^|\s)@([^\s@]{0,30})$/);
                if (!m || !state.current) return close();
                start = pos - m[2].length - 1;
                var q = fold(m[2]), my = ++seq;
                membersOfCurrent().then(function (list) {
                    if (my !== seq || start < 0) return;
                    items = list.filter(function (p) {
                        var n = fold(p.name);
                        return p.id !== boot.me.id && n.split(/\s+/).concat([n]).some(function (w) { return w.indexOf(q) === 0; });
                    }).slice(0, 8);
                    if (!items.length) return close();
                    sel = 0;
                    draw();
                }).catch(close);
            });
            // Πριν από τον χειρισμό του Enter για αποστολή (capture στο ίδιο στοιχείο)
            ta.addEventListener('keydown', function (e) {
                if (!pop) return;
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault(); e.stopImmediatePropagation();
                    sel = (sel + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
                    draw();
                } else if (e.key === 'Enter' || e.key === 'Tab') {
                    e.preventDefault(); e.stopImmediatePropagation();
                    pick(sel);
                } else if (e.key === 'Escape') {
                    e.stopImmediatePropagation();
                    close();
                }
            }, true);
            ta.addEventListener('blur', function () { setTimeout(close, 150); });
        }
        // «@Όνομα» → «<@id>» για όσους επιλέχθηκαν από τη λίστα (το μεγαλύτερο όνομα πρώτα)
        function encodeMentions(text, map) {
            Object.keys(map || {}).sort(function (a, b) { return b.length - a.length; }).forEach(function (name) {
                text = text.split('@' + name).join('<@' + map[name] + '>');
            });
            return text;
        }
        function decodeMentions(body, names, ta) {
            return String(body || '').replace(/<@(\d+)>/g, function (_, id) {
                var n = (names && names[id]) || 'χρήστης';
                if (ta) ta._map[n] = parseInt(id, 10);
                return '@' + n;
            });
        }

        // ---------------- σύνθεση
        mentionize(input);
        function grow() { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 180) + 'px'; }
        input.addEventListener('input', function () {
            grow();
            if (Date.now() - state.lastTyping > 3000 && input.value.trim() && state.current && !state.editing) {
                state.lastTyping = Date.now();
                api('/messages/' + state.current + '/typing', { method: 'POST', json: {} }).catch(function () {});
            }
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); submit(); }
            else if (e.key === 'ArrowUp' && !input.value && !state.editing) {
                var mine = state.order.slice().reverse().map(function (i) { return state.messages[i]; }).find(function (m) { return m.mine && !m.deleted && m.kind === 'text'; });
                if (mine) { e.preventDefault(); startEdit(mine); }
            }
        });
        $('[data-msg-composer]').addEventListener('submit', function (e) { e.preventDefault(); submit(); });
        // Όρια συνημμένων (Ρυθμίσεις → Αρχεία & ανεβάσματα)· ο server ελέγχει ξανά
        var UP = boot.upload || { maxBytes: 0, maxFiles: 5, accept: '' };
        if (UP.accept) fileInput.accept = UP.accept;
        function addPending(f) {
            if (state.pending.length >= UP.maxFiles) { toast('Έως ' + UP.maxFiles + ' αρχεία ανά μήνυμα.'); return; }
            if (UP.maxBytes && f.size > UP.maxBytes) { toast('Το «' + f.name + '» ξεπερνά το όριο των ' + Math.round(UP.maxBytes / 1048576) + ' MB.'); return; }
            if (UP.allowed) {
                var m = /\.([a-z0-9]{1,15})$/i.exec(f.name);
                if (!m || UP.allowed.indexOf(m[1].toLowerCase()) < 0) { toast('Ο τύπος του «' + f.name + '» δεν επιτρέπεται στα μηνύματα.'); return; }
            }
            state.pending.push(f);
        }
        fileInput.addEventListener('change', function () {
            Array.prototype.forEach.call(fileInput.files, addPending);
            fileInput.value = '';
            renderFiles();
        });
        // Επικόλληση εικόνας από το πρόχειρο
        input.addEventListener('paste', function (e) {
            var items = (e.clipboardData && e.clipboardData.files) || [];
            if (!items.length || state.editing) return;
            Array.prototype.forEach.call(items, addPending);
            renderFiles();
        });
        // Σύρσιμο αρχείων πάνω στη συνομιλία
        conv.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) { e.preventDefault(); conv.classList.add('drop'); } });
        conv.addEventListener('dragleave', function (e) { if (!conv.contains(e.relatedTarget)) conv.classList.remove('drop'); });
        conv.addEventListener('drop', function (e) {
            if (!e.dataTransfer || !e.dataTransfer.files.length) return;
            e.preventDefault(); conv.classList.remove('drop');
            Array.prototype.forEach.call(e.dataTransfer.files, addPending);
            renderFiles();
        });
        function renderFiles() {
            filesBox.innerHTML = state.pending.map(function (f, i) {
                return '<span class="msg-chip">📎 ' + esc(f.name) + ' <button type="button" data-rm="' + i + '" aria-label="Αφαίρεση">✕</button></span>';
            }).join('');
        }
        filesBox.addEventListener('click', function (e) {
            var b = e.target.closest('[data-rm]');
            if (b) { state.pending.splice(parseInt(b.dataset.rm, 10), 1); renderFiles(); }
        });

        function startEdit(m) {
            state.editing = m.id;
            $('[data-msg-editing]').hidden = false;
            input.value = decodeMentions(m.body, m.names, input);
            grow(); input.focus();
        }
        function cancelEdit() {
            if (!state.editing) return;
            state.editing = null;
            $('[data-msg-editing]').hidden = true;
            input.value = ''; grow();
        }
        $('[data-msg-edit-cancel]').addEventListener('click', cancelEdit);

        function submit() {
            if (state.busy || !state.current) return;
            var body = encodeMentions(input.value.trim(), input._map);
            if (state.editing) {
                var id = state.editing;
                state.busy = true;
                api('/messages/msg/' + id + '/edit', { method: 'POST', json: { body: body } })
                    .then(function () { cancelEdit(); poll(); })
                    .catch(function (err) { toast(err.message); })
                    .finally(function () { state.busy = false; });
                return;
            }
            if (!body && !state.pending.length) return;
            var fd = new FormData();
            fd.append('body', body);
            state.pending.forEach(function (f) { fd.append('files[]', f, f.name); });
            state.busy = true;
            $('[data-msg-send]').disabled = true;
            var ch = state.current;
            api('/messages/' + ch + '/send', { method: 'POST', body: fd }).then(function (res) {
                input.value = ''; grow();
                state.pending = []; renderFiles();
                if (state.current === ch) { merge([res.message]); renderStream(true); }
                poll();
            }).catch(function (err) { toast(err.message); }).finally(function () {
                state.busy = false;
                $('[data-msg-send]').disabled = false;
                input.focus();
            });
        }

        // ---------------- polling
        var inflight = false;
        function poll() {
            if (inflight) return;
            inflight = true;
            var ch = state.current;
            // Διαβάζεται μόνο όταν η συνομιλία φαίνεται πραγματικά (καρτέλα ενεργή, και στο κινητό ανοιχτή)
            var visible = !!ch && !document.hidden && (window.innerWidth > 760 || root.dataset.view === 'conv');
            var th = state.panel === 'thread' && state.thread ? state.thread : null;
            var q = '/messages/poll?read=' + (visible ? '1' : '0')
                + (ch ? '&c=' + ch + '&after=' + state.after + (state.since ? '&since=' + encodeURIComponent(state.since) : '') : '')
                + (th ? '&t=' + th.id + '&tafter=' + th.after : '');
            api(q).then(function (res) {
                var before = {};
                state.channels.forEach(function (c) { before[c.id] = c.unread; });
                state.channels = res.channels || [];
                if (ch && ch === state.current && res.messages) {
                    var had = state.order.length;
                    merge(res.messages);
                    // Η παρουσία στα προσωπικά έρχεται και από τη λίστα
                    state.reads = res.reads || [];
                    state.since = res.now;
                    var changed = res.messages.length || had !== state.order.length;
                    renderStream(false);
                    if (changed) renderPanelIfOpen();
                    var t = res.typing || [];
                    $('[data-msg-typing]').innerHTML = t.length ? '<span class="ai-dots"><i></i><i></i><i></i></span> ' + esc(t.join(', ')) + (t.length > 1 ? ' γράφουν…' : ' γράφει…') : '';
                } else if (!ch) {
                    state.since = res.now;
                }
                if (th && res.thread && state.thread === th) threadUpdate(res.thread);
                var prevAct = state.activity;
                state.activity = res.activity || prevAct;
                renderActivityCount();
                renderList();
                renderHead();
                setBadge(totalUnread() + state.activity.threads);
                notifyNew(before);
                notifyActivity(prevAct, before);
            }).catch(function (err) {
                if (state.current && /δεν βρέθηκε|δεν είστε μέλος/.test(err.message)) {
                    toast(err.message); state.current = null; conv.hidden = true; placeholder.hidden = false; history.replaceState(null, '', U('/messages'));
                }
            }).finally(function () { inflight = false; });
        }
        // Ειδοποίηση για νέα μηνύματα σε άλλες συνομιλίες (ή όταν η καρτέλα είναι στο παρασκήνιο)
        function notifyNew(before) {
            if (state.first) { state.first = false; return; }
            state.channels.forEach(function (c) {
                if (c.muted || c.archived || c.unread <= (before[c.id] || 0)) return;
                if (c.id === state.current && !document.hidden) return;
                beep();
                browserNotify(c.type === 'dm' ? c.name : (c.name || 'Ομαδική συνομιλία'), c.last, c.id);
            });
        }
        function schedule() {
            clearInterval(state.polling);
            state.polling = setInterval(poll, document.hidden ? 30000 : 3000);
        }
        document.addEventListener('visibilitychange', function () { schedule(); if (!document.hidden) poll(); });

        // ---------------- κατάσταση και ειδοποιήσεις
        function myDot() {
            var s = $('[data-msg-status]').value;
            $('[data-msg-mydot]').className = 'msg-dot is-' + (s === 'auto' ? 'online' : s);
        }
        $('[data-msg-status]').addEventListener('change', function (e) {
            api('/messages/status', { method: 'POST', json: { status: e.target.value } }).then(myDot).catch(function (err) { toast(err.message); });
        });
        myDot();
        $('[data-msg-notify]').addEventListener('click', function () {
            var perm = 'Notification' in window ? Notification.permission : 'unsupported';
            var m = modal('<div class="msg-modal-head"><h3>Ειδοποιήσεις</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                + '<label class="check"><input type="checkbox" data-sound ' + (soundOn() ? 'checked' : '') + '><span>Ήχος σε νέο μήνυμα</span></label>'
                + '<p class="muted small">Ειδοποιήσεις browser: ' + (perm === 'granted' ? 'ενεργές.' : perm === 'denied' ? 'έχουν αποκλειστεί από τον browser (αλλάζουν από τις ρυθμίσεις του).' : perm === 'unsupported' ? 'δεν υποστηρίζονται.' : 'ανενεργές.') + '</p>'
                + (perm === 'default' ? '<button type="button" class="btn btn-primary btn-sm" data-ask>Ενεργοποίηση ειδοποιήσεων browser</button>' : '')
                + '<p class="muted small">Οι σιγασμένες συνομιλίες δεν ειδοποιούν και δεν μετρούν στα αδιάβαστα.</p>');
            m.querySelector('[data-sound]').addEventListener('change', function (e) { localStorage.setItem(LS_SOUND, e.target.checked ? '1' : '0'); if (e.target.checked) beep(); });
            var ask = m.querySelector('[data-ask]');
            if (ask) ask.addEventListener('click', function () { Notification.requestPermission().then(function () { m.remove(); }); });
        });

        // ---------------- modal (νέα συνομιλία, μέλη)
        function modal(html, wide) {
            var wrap = document.createElement('div');
            wrap.className = 'msg-modal';
            wrap.innerHTML = '<div class="msg-modal-box card' + (wide ? ' wide' : '') + '" role="dialog" aria-modal="true">' + html + '</div>';
            document.body.appendChild(wrap);
            wrap.addEventListener('click', function (e) { if (e.target === wrap || e.target.closest('[data-close]')) wrap.remove(); });
            var esc2 = function (e) { if (e.key === 'Escape') { wrap.remove(); document.removeEventListener('keydown', esc2); } };
            document.addEventListener('keydown', esc2);
            var f = wrap.querySelector('input:not([type=checkbox]),textarea');
            if (f) setTimeout(function () { f.focus(); }, 30);
            return wrap;
        }
        function loadPeople() {
            return state.people ? Promise.resolve(state.people) : api('/messages/people').then(function (res) { state.people = res; return res; });
        }
        function peoplePicker(people, multi, exclude, outside) {
            exclude = exclude || [];
            var list = people.filter(function (p) { return p.id !== boot.me.id && exclude.indexOf(p.id) < 0; });
            if (!list.length) {
                if (exclude.length) return '<p class="msg-ppl-empty muted">Όλοι οι ενεργοί συνάδελφοι του οργανισμού είναι ήδη μέλη.</p>';
                // Στα μηνύματα εμφανίζονται μόνο τα μέλη του τρέχοντος οργανισμού (όπως και στις αναθέσεις του CRM)
                var html = '<div class="msg-ppl-empty muted">Δεν υπάρχουν άλλα ενεργά μέλη σε αυτόν τον οργανισμό.';
                if (outside && outside.count > 0) {
                    html += ' Υπάρχ' + (outside.count === 1 ? 'ει 1 ενεργός χρήστης που δεν είναι μέλος' : 'ουν ' + outside.count + ' ενεργοί χρήστες που δεν είναι μέλη') + '. Προσθέστε τους από τα μέλη του οργανισμού για να μπορείτε να τους στείλετε μήνυμα.'
                        + '<div><a class="btn btn-sm btn-ghost" href="' + esc(outside.url) + '">Μέλη οργανισμού ›</a></div>';
                } else if (!outside) {
                    html += ' Ζητήστε από τον διαχειριστή του οργανισμού να προσθέσει τους συναδέλφους σας ως μέλη.';
                }
                return html + '</div>';
            }
            return '<div class="msg-search msg-search-in"><input type="search" placeholder="Αναζήτηση συναδέλφου (όνομα ή email)…" data-ppl-filter aria-label="Αναζήτηση συναδέλφου"></div><div class="msg-people" data-ppl>'
                + list.map(function (p) {
                    return '<label class="msg-person" data-name="' + esc(fold(p.name + ' ' + (p.email || '') + ' ' + (p.title || ''))) + '">'
                        + (multi ? '<input type="checkbox" value="' + p.id + '">' : '<input type="radio" name="ppl" value="' + p.id + '">')
                        + avatar(p, 'msg-av-sm') + '<span><strong>' + esc(p.name) + '</strong><small class="muted">' + esc(p.title || PRESENCE[p.presence]) + '</small></span></label>';
                }).join('') + '<p class="msg-ppl-empty muted" data-ppl-none hidden>Δεν βρέθηκε συνάδελφος.</p></div>';
        }
        function wirePeople(m) {
            var f = m.querySelector('[data-ppl-filter]');
            if (f) f.addEventListener('input', function () {
                // Κάθε λέξη πρέπει να ταιριάζει, χωρίς τόνους και κεφαλαία
                var words = fold(f.value).split(/\s+/).filter(Boolean), shown = 0;
                m.querySelectorAll('.msg-person').forEach(function (l) {
                    l.hidden = !words.every(function (w) { return l.dataset.name.indexOf(w) >= 0; });
                    if (!l.hidden) shown++;
                });
                m.querySelector('[data-ppl-none]').hidden = shown > 0;
            });
        }
        function picked(m) { return Array.prototype.map.call(m.querySelectorAll('[data-ppl] input:checked'), function (i) { return parseInt(i.value, 10); }); }

        root.querySelectorAll('[data-msg-new]').forEach(function (b) {
            b.addEventListener('click', function () {
                var kind = b.dataset.msgNew;
                b.closest('[data-dropdown]').classList.remove('open');
                loadPeople().then(function (data) {
                    if (kind === 'browse') return browse(data.browse);
                    var m = modal('<div class="msg-modal-head"><h3>' + (kind === 'dm' ? 'Προσωπικό μήνυμα' : kind === 'group' ? 'Νέα ομαδική συνομιλία' : 'Νέο κανάλι') + '</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                        + (kind !== 'dm' ? '<div class="field"><label>Όνομα' + (kind === 'group' ? ' (προαιρετικό)' : '') + '</label><input class="input" data-name maxlength="80" placeholder="' + (kind === 'channel' ? 'π.χ. πωλήσεις' : 'π.χ. Έργο Αιγαίο') + '"></div>' : '')
                        + (kind === 'channel' ? '<div class="field"><label>Θέμα (προαιρετικό)</label><input class="input" data-topic maxlength="250"></div><label class="check"><input type="checkbox" data-private><span>Ιδιωτικό: μόνο τα μέλη το βλέπουν. Αλλιώς όλοι στον οργανισμό μπορούν να μπουν.</span></label>' : '')
                        + '<div class="field"><label>' + (kind === 'dm' ? 'Συνάδελφος' : 'Μέλη') + '</label>' + peoplePicker(data.people, kind !== 'dm', null, data.outside) + '</div>'
                        + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>' + (kind === 'dm' ? 'Άνοιγμα' : 'Δημιουργία') + '</button></div>');
                    wirePeople(m);
                    if (kind === 'dm' && !m.querySelector('[data-ppl]')) m.querySelector('[data-ok]').disabled = true;
                    m.querySelector('[data-ok]').addEventListener('click', function () {
                        var req = kind === 'dm'
                            ? (function () { var r = m.querySelector('[data-ppl] input:checked'); return r ? api('/messages/dm', { method: 'POST', json: { user_id: parseInt(r.value, 10) } }) : Promise.reject(new Error('Επιλέξτε συνάδελφο.')); })()
                            : api('/messages/create', { method: 'POST', json: {
                                type: kind, name: m.querySelector('[data-name]').value, topic: m.querySelector('[data-topic]') ? m.querySelector('[data-topic]').value : '',
                                private: m.querySelector('[data-private]') && m.querySelector('[data-private]').checked ? '1' : '0', members: picked(m),
                            } });
                        req.then(function (res) { m.remove(); state.people = null; return refreshThen(res.id); }).catch(function (err) { toast(err.message); });
                    });
                    if (kind === 'dm' && m.querySelector('[data-ppl]')) m.querySelector('[data-ppl]').addEventListener('dblclick', function (e) { if (e.target.closest('.msg-person')) m.querySelector('[data-ok]').click(); });
                }).catch(function (err) { toast(err.message); });
            });
        });
        function browse(channels) {
            var m = modal('<div class="msg-modal-head"><h3>Δημόσια κανάλια</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                + (channels.length ? '<div class="msg-browse">' + channels.map(function (c) {
                    return '<div class="msg-browse-row"><span><strong># ' + esc(c.name) + '</strong><small class="muted">' + esc(c.topic || '') + ' · ' + c.members + ' μέλη</small></span><button type="button" class="btn btn-sm btn-primary" data-join="' + c.id + '">Είσοδος</button></div>';
                }).join('') + '</div>' : '<p class="muted">Δεν υπάρχουν άλλα δημόσια κανάλια.</p>'), true);
            m.addEventListener('click', function (e) {
                var b = e.target.closest('[data-join]');
                if (!b) return;
                var id = parseInt(b.dataset.join, 10);
                api('/messages/' + id + '/join', { method: 'POST', json: {} }).then(function () { m.remove(); state.people = null; return refreshThen(id); }).catch(function (err) { toast(err.message); });
            });
        }
        function refreshThen(id) {
            return api('/messages/poll').then(function (res) { state.channels = res.channels; renderList(); open(id); });
        }

        // ---------------- πάνελ λεπτομερειών
        function closePanel() { panel.hidden = true; state.panel = null; state.thread = null; root.classList.remove('has-panel'); panel.classList.remove('is-thread'); }
        function renderPanelIfOpen() { if (state.panel === 'info' || state.panel === 'pins') showPanel(state.panel, true); }
        $('[data-msg-info]').addEventListener('click', function () { state.panel === 'info' ? closePanel() : showPanel('info'); });
        $('[data-msg-pins]').addEventListener('click', function () { state.panel === 'pins' ? closePanel() : showPanel('pins'); });
        function showPanel(kind, quiet) {
            var id = state.current;
            if (!id) return;
            state.panel = kind;
            panel.hidden = false; root.classList.add('has-panel');
            if (!quiet) panel.innerHTML = '<div class="msg-empty muted">Φόρτωση…</div>';
            api('/messages/' + id + '/info').then(function (res) {
                if (state.current !== id || state.panel !== kind) return;
                var c = res.channel;
                var head = '<div class="msg-panel-head"><h3>' + (kind === 'pins' ? 'Καρφιτσωμένα' : 'Λεπτομέρειες') + '</h3><button type="button" class="btn-icon" data-panel-close aria-label="Κλείσιμο">✕</button></div>';
                if (kind === 'pins') {
                    panel.innerHTML = head + (res.pinned.length ? res.pinned.map(function (m) {
                        return '<button type="button" class="msg-pinrow" data-jump="' + m.id + '"><strong>' + esc(m.user ? m.user.name : '') + '</strong><span>' + format(m.body, m.names) + '</span><small class="muted">' + new Date(m.created_at).toLocaleString('el-GR') + '</small></button>';
                    }).join('') : '<p class="muted small">Δεν υπάρχουν καρφιτσωμένα μηνύματα. Πατήστε 📌 σε ένα μήνυμα για να το καρφιτσώσετε.</p>');
                    return;
                }
                var html = head;
                if (c.type !== 'dm') {
                    html += '<div class="msg-sec"><div class="msg-sec-h">Γενικά</div>'
                        + (c.manage ? '<div class="field"><label>Όνομα</label><input class="input" data-c-name maxlength="80" value="' + esc(c.name) + '"></div><div class="field"><label>Θέμα</label><input class="input" data-c-topic maxlength="250" value="' + esc(c.topic) + '"></div>'
                            + (c.type === 'channel' ? '<label class="check"><input type="checkbox" data-c-private ' + (c.private ? 'checked' : '') + '><span>Ιδιωτικό κανάλι</span></label>' : '')
                            + '<button type="button" class="btn btn-sm btn-primary" data-c-save>Αποθήκευση</button>'
                            : '<p><strong>' + esc(c.name || 'Ομαδική συνομιλία') + '</strong></p>' + (c.topic ? '<p class="muted small">' + esc(c.topic) + '</p>' : ''))
                        + '</div>';
                }
                html += '<div class="msg-sec"><div class="msg-sec-h">Μέλη (' + res.members.length + ')' + (c.manage && !c.archived ? '<button type="button" class="btn-link" data-c-add>+ Προσθήκη</button>' : '') + '</div>'
                    + res.members.map(function (p) {
                        return '<div class="msg-member">' + avatar(p, 'msg-av-sm') + '<span><strong>' + esc(p.name) + '</strong><small class="muted">' + (p.role === 'owner' ? 'Διαχειριστής · ' : '') + esc(PRESENCE[p.presence]) + '</small></span>'
                            + (p.id !== boot.me.id ? '<button type="button" class="btn-icon" data-dm="' + p.id + '" title="Προσωπικό μήνυμα" aria-label="Προσωπικό μήνυμα">💬</button>' : '')
                            + (c.manage && p.id !== boot.me.id && c.type !== 'dm' ? '<button type="button" class="btn-icon" data-c-rm="' + p.id + '" title="Αφαίρεση" aria-label="Αφαίρεση">✕</button>' : '')
                            + '</div>';
                    }).join('') + '</div>';
                if (res.files.length) {
                    html += '<div class="msg-sec"><div class="msg-sec-h">Αρχεία</div>' + res.files.slice(0, 20).map(function (a) {
                        return '<a class="msg-filerow" href="' + esc(a.url) + '">📎 <span>' + esc(a.name) + '</span><small class="muted">' + esc(a.size) + '</small></a>';
                    }).join('') + '</div>';
                }
                html += '<div class="msg-sec msg-sec-actions">'
                    + '<button type="button" class="btn btn-sm btn-ghost" data-c-mute>' + (c.muted ? '🔔 Κατάργηση σίγασης' : '🔕 Σίγαση') + '</button>'
                    + (c.type !== 'dm' ? '<button type="button" class="btn btn-sm btn-ghost" data-c-leave>Αποχώρηση</button>' : '')
                    + (c.manage ? '<button type="button" class="btn btn-sm btn-ghost" data-c-archive>' + (c.archived ? 'Επαναφορά από αρχείο' : 'Αρχειοθέτηση') + '</button>' : '')
                    + '</div>';
                panel.innerHTML = html;
                panel.dataset.archived = c.archived ? '1' : '0';
                panel.dataset.muted = c.muted ? '1' : '0';
            }).catch(function (err) { panel.innerHTML = '<div class="msg-empty muted">' + esc(err.message) + '</div>'; });
        }
        panel.addEventListener('click', function (e) {
            var id = state.current, t;
            if (e.target.closest('[data-panel-close]')) return closePanel();
            if (state.panel === 'thread' && state.thread && msgClick(e, function (mid) { var th = state.thread; return th && (th.root.id === mid ? th.root : th.msgs[mid]); }, true)) return;
            if ((t = e.target.closest('[data-go]'))) { var g = t.dataset.go.split(':').map(function (x) { return parseInt(x, 10) || null; }); goTo(g[0], g[1], g[2], g[3]); return; }
            if ((t = e.target.closest('[data-jump]'))) {
                var row = stream.querySelector('.msg[data-id="' + t.dataset.jump + '"]');
                if (row) { row.scrollIntoView({ block: 'center', behavior: 'smooth' }); row.classList.add('flash'); setTimeout(function () { row.classList.remove('flash'); }, 1600); }
                else toast('Το μήνυμα είναι παλαιότερο: πατήστε «Παλαιότερα μηνύματα».', 'info');
                return;
            }
            if ((t = e.target.closest('[data-dm]'))) {
                api('/messages/dm', { method: 'POST', json: { user_id: parseInt(t.dataset.dm, 10) } }).then(function (res) { return refreshThen(res.id); }).catch(function (err) { toast(err.message); });
                return;
            }
            if (e.target.closest('[data-c-save]')) {
                var json = { name: panel.querySelector('[data-c-name]').value, topic: panel.querySelector('[data-c-topic]').value };
                var p = panel.querySelector('[data-c-private]');
                if (p) json.private = p.checked ? '1' : '0';
                api('/messages/' + id + '/update', { method: 'POST', json: json }).then(function () { toast('Αποθηκεύτηκε.', 'success'); poll(); }).catch(function (err) { toast(err.message); });
                return;
            }
            if ((t = e.target.closest('[data-c-rm]'))) {
                window.confirmDialog('Αφαίρεση του μέλους από τη συνομιλία;').then(function (ok) {
                    if (ok) api('/messages/' + id + '/members/' + t.dataset.cRm + '/remove', { method: 'POST', json: {} }).then(function () { showPanel('info', true); poll(); }).catch(function (err) { toast(err.message); });
                });
                return;
            }
            if (e.target.closest('[data-c-add]')) {
                Promise.all([loadPeople(), api('/messages/' + id + '/info')]).then(function (r) {
                    var current = r[1].members.map(function (m) { return m.id; });
                    var m = modal('<div class="msg-modal-head"><h3>Προσθήκη μελών</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                        + peoplePicker(r[0].people, true, current, r[0].outside)
                        + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>Προσθήκη</button></div>');
                    wirePeople(m);
                    if (!m.querySelector('[data-ppl]')) m.querySelector('[data-ok]').disabled = true;
                    m.querySelector('[data-ok]').addEventListener('click', function () {
                        api('/messages/' + id + '/members', { method: 'POST', json: { user_ids: picked(m) } }).then(function () { m.remove(); showPanel('info', true); poll(); }).catch(function (err) { toast(err.message); });
                    });
                }).catch(function (err) { toast(err.message); });
                return;
            }
            if (e.target.closest('[data-c-mute]')) {
                api('/messages/' + id + '/mute', { method: 'POST', json: { muted: panel.dataset.muted === '1' ? '0' : '1' } }).then(function () { showPanel('info', true); poll(); }).catch(function (err) { toast(err.message); });
                return;
            }
            if (e.target.closest('[data-c-leave]')) {
                window.confirmDialog('Αποχώρηση από τη συνομιλία; Δεν θα βλέπετε πλέον τα μηνύματά της.').then(function (ok) {
                    if (!ok) return;
                    api('/messages/' + id + '/leave', { method: 'POST', json: {} }).then(function () {
                        closePanel(); state.current = null; conv.hidden = true; placeholder.hidden = false; root.dataset.view = 'list';
                        history.replaceState(null, '', U('/messages')); poll();
                    }).catch(function (err) { toast(err.message); });
                });
                return;
            }
            if (e.target.closest('[data-c-archive]')) {
                var arch = panel.dataset.archived !== '1';
                window.confirmDialog(arch ? 'Αρχειοθέτηση της συνομιλίας; Δεν θα δέχεται νέα μηνύματα.' : 'Επαναφορά της συνομιλίας από το αρχείο;').then(function (ok) {
                    if (ok) api('/messages/' + id + '/archive', { method: 'POST', json: { archive: arch ? '1' : '0' } }).then(function () { showPanel('info', true); poll(); }).catch(function (err) { toast(err.message); });
                });
            }
        });

        // ---------------- πλαϊνό πάνελ για νήμα, αναζήτηση, αναφορές και σύνοψη
        function panelHead(title, extra) {
            return '<div class="msg-panel-head"><div class="msg-panel-title">' + title + '</div><div class="msg-panel-head-actions">' + (extra || '')
                + '<button type="button" class="btn-icon" data-panel-close aria-label="Κλείσιμο">✕</button></div></div>';
        }
        function sidePanel(kind, title, body, extra) {
            state.panel = kind; state.thread = null;
            panel.classList.toggle('is-thread', kind === 'thread');
            panel.hidden = false; root.classList.add('has-panel');
            panel.innerHTML = panelHead(title, extra) + body;
        }
        function flash(container, id) {
            var row = container.querySelector('.msg[data-id="' + id + '"]');
            if (!row) return;
            row.scrollIntoView({ block: 'center' });
            row.classList.add('flash');
            setTimeout(function () { row.classList.remove('flash'); }, 1800);
        }
        // Μετάβαση σε μήνυμα: άνοιγμα συνομιλίας γύρω από αυτό και, αν είναι απάντηση, του νήματος
        function goTo(ch, msgId, thread, reply) {
            if (!ch) return;
            if (!state.channels.some(function (c) { return c.id === ch; })) { toast('Η συνομιλία δεν είναι διαθέσιμη.'); return; }
            var keep = !thread && window.innerWidth > 1100 && (state.panel === 'search' || state.panel === 'activity');
            var done = function () {
                if (msgId) flash(stream, msgId);
                if (thread) openThread(thread, reply);
            };
            if (state.current === ch && (!msgId || state.messages[msgId])) {
                root.dataset.view = 'conv';
                if (!keep && !thread) closePanel();
                done();
                return;
            }
            open(ch, false, msgId, keep).then(done);
        }

        // ---------------- νήμα
        function openThread(rootId, flashId) {
            var th = { id: rootId, root: null, msgs: {}, order: [], after: 0, following: false, archived: false, channel: state.current };
            sidePanel('thread', 'Νήμα', '<div class="msg-empty muted">Φόρτωση…</div>');
            state.thread = th;
            return api('/messages/thread/' + rootId).then(function (res) {
                if (state.thread !== th) return;
                th.root = res.root; th.following = res.following; th.archived = res.archived; th.channel = res.channel;
                res.replies.forEach(function (m) { th.msgs[m.id] = m; th.order.push(m.id); if (m.id > th.after) th.after = m.id; });
                var c = chan();
                panel.innerHTML = panelHead('Νήμα' + (c ? '<small class="muted">' + esc((c.type === 'channel' ? '# ' : '') + (c.name || 'Ομαδική συνομιλία')) + '</small>' : ''),
                    '<button type="button" class="btn btn-ghost btn-sm" data-th-follow></button>')
                    + '<div class="msg-th-scroll" data-th-scroll><div data-th-list></div></div>'
                    + (th.archived ? '<div class="msg-archived">Η συνομιλία έχει αρχειοθετηθεί.</div>'
                        : '<form class="msg-th-composer" data-th-form><textarea class="input" rows="1" maxlength="' + boot.maxBody + '" placeholder="Απάντηση στο νήμα… (@ για αναφορά)" data-th-input aria-label="Απάντηση στο νήμα"></textarea>'
                        + '<button type="submit" class="btn btn-primary btn-sm" data-th-send aria-label="Αποστολή απάντησης">Αποστολή</button></form>');
                renderFollow();
                renderThreadList(true);
                var ta = panel.querySelector('[data-th-input]');
                if (ta) { mentionize(ta); wireThreadComposer(ta, th); if (!flashId) ta.focus(); }
                if (flashId) flash(panel, flashId);
            }).catch(function (err) {
                if (state.thread === th) panel.innerHTML = panelHead('Νήμα') + '<div class="msg-empty muted">' + esc(err.message) + '</div>';
            });
        }
        function renderFollow() {
            var b = panel.querySelector('[data-th-follow]');
            if (b && state.thread) b.textContent = state.thread.following ? '🔔 Ακολουθείτε' : '🔕 Ακολούθηση';
        }
        function renderThreadList(toBottom) {
            var th = state.thread;
            var box = panel.querySelector('[data-th-scroll]'), list = panel.querySelector('[data-th-list]');
            if (!th || !th.root || !box) return;
            var stick = toBottom || box.scrollHeight - box.scrollTop - box.clientHeight < 80;
            var n = th.order.filter(function (i) { return !th.msgs[i].deleted; }).length;
            var html = msgHtml(th.root, false, new Date(th.root.created_at), '', true)
                + '<div class="msg-th-sep"><span>' + (n ? n + (n === 1 ? ' απάντηση' : ' απαντήσεις') : 'Καμία απάντηση ακόμη') + '</span></div>';
            var prev = null;
            th.order.forEach(function (i) {
                var m = th.msgs[i], d = new Date(m.created_at);
                var grouped = prev && prev.user && m.user && prev.user.id === m.user.id && (d - new Date(prev.created_at)) < 5 * 60000;
                html += msgHtml(m, grouped, d, '', true);
                prev = m;
            });
            list.innerHTML = html;
            if (stick) box.scrollTop = box.scrollHeight;
        }
        function threadUpdate(res) {
            var th = state.thread;
            if (res.gone) { closePanel(); toast('Το νήμα δεν είναι πλέον διαθέσιμο.', 'info'); return; }
            if (!th || res.id !== th.id) return;
            th.root = res.root;
            (res.messages || []).forEach(function (m) {
                if (!th.msgs[m.id]) th.order.push(m.id);
                th.msgs[m.id] = m;
                if (m.id > th.after) th.after = m.id;
            });
            th.order.sort(function (a, b) { return a - b; });
            renderThreadList(false);
        }
        function wireThreadComposer(ta, th) {
            var busy = false;
            function grow2() { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 160) + 'px'; }
            function send() {
                var body = encodeMentions(ta.value.trim(), ta._map);
                if (busy || !body || state.thread !== th) return;
                busy = true;
                var fd = new FormData();
                fd.append('body', body);
                fd.append('parent', th.id);
                api('/messages/' + th.channel + '/send', { method: 'POST', body: fd }).then(function (res) {
                    ta.value = ''; grow2();
                    if (state.thread === th) {
                        if (!th.msgs[res.message.id]) th.order.push(res.message.id);
                        th.msgs[res.message.id] = res.message;
                        th.after = Math.max(th.after, res.message.id);
                        th.following = true;
                        renderFollow();
                        renderThreadList(true);
                    }
                    poll();
                }).catch(function (err) { toast(err.message); }).finally(function () { busy = false; ta.focus(); });
            }
            ta.addEventListener('input', grow2);
            ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
            panel.querySelector('[data-th-form]').addEventListener('submit', function (e) { e.preventDefault(); send(); });
        }
        function editModal(m) {
            var md = modal('<div class="msg-modal-head"><h3>Επεξεργασία μηνύματος</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                + '<textarea class="input" rows="4" maxlength="' + boot.maxBody + '" data-edit-body aria-label="Κείμενο μηνύματος"></textarea>'
                + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>Αποθήκευση</button></div>');
            var ta = md.querySelector('[data-edit-body]');
            mentionize(ta);
            ta.value = decodeMentions(m.body, m.names, ta);
            md.querySelector('[data-ok]').addEventListener('click', function () {
                api('/messages/msg/' + m.id + '/edit', { method: 'POST', json: { body: encodeMentions(ta.value.trim(), ta._map) } })
                    .then(function () { md.remove(); poll(); })
                    .catch(function (err) { toast(err.message); });
            });
        }

        // ---------------- μήνυμα → εργασία CRM
        function taskModal(m) {
            loadPeople().then(function (data) {
                var text = decodeMentions(m.body, m.names).replace(/```[\s\S]*?```/g, ' ').replace(/[*_~`>]/g, '').replace(/\s+/g, ' ').trim();
                var people = [boot.me].concat((data.people || []).filter(function (p) { return p.id !== boot.me.id; }));
                var md = modal('<div class="msg-modal-head"><h3>Νέα εργασία από μήνυμα</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                    + '<div class="field"><label for="msg-t-subject">Θέμα</label><input class="input" id="msg-t-subject" data-t-subject maxlength="190" value="' + esc(text.slice(0, 120)) + '"></div>'
                    + '<div class="msg-task-grid"><div class="field"><label for="msg-t-due">Προθεσμία</label><input class="input" id="msg-t-due" type="date" data-t-due></div>'
                    + '<div class="field"><label for="msg-t-pri">Προτεραιότητα</label><select class="input" id="msg-t-pri" data-t-priority><option value="low">Χαμηλή</option><option value="normal" selected>Κανονική</option><option value="high">Υψηλή</option></select></div></div>'
                    + '<div class="field"><label for="msg-t-user">Ανάθεση σε</label><select class="input" id="msg-t-user" data-t-user>' + people.map(function (p) {
                        return '<option value="' + p.id + '">' + esc(p.name) + (p.id === boot.me.id ? ' (εγώ)' : '') + '</option>';
                    }).join('') + '</select></div>'
                    + '<p class="muted small">Η εργασία θα έχει το κείμενο του μηνύματος και σύνδεσμο προς αυτό.</p>'
                    + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>Δημιουργία εργασίας</button></div>');
                md.querySelector('[data-ok]').addEventListener('click', function (e) {
                    e.currentTarget.disabled = true;
                    var btn = e.currentTarget;
                    api('/messages/msg/' + m.id + '/task', { method: 'POST', json: {
                        subject: md.querySelector('[data-t-subject]').value,
                        due: md.querySelector('[data-t-due]').value,
                        priority: md.querySelector('[data-t-priority]').value,
                        assigned_to: parseInt(md.querySelector('[data-t-user]').value, 10),
                    } }).then(function (res) {
                        md.querySelector('.msg-modal-box').innerHTML = '<div class="msg-modal-head"><h3>✅ Η εργασία δημιουργήθηκε</h3><button type="button" class="btn-icon" data-close aria-label="Κλείσιμο">✕</button></div>'
                            + '<p class="muted">Θα τη βρείτε στις δραστηριότητες και στο ημερολόγιο.</p>'
                            + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Κλείσιμο</button><a class="btn btn-primary" href="' + esc(res.url) + '">Άνοιγμα εργασίας</a></div>';
                    }).catch(function (err) { btn.disabled = false; toast(err.message); });
                });
            }).catch(function (err) { toast(err.message); });
        }

        // ---------------- αναφορές & νήματα
        function actRow(m, opt) {
            opt = opt || {};
            var go = m.channel + ':' + (m.parent_id || m.id) + ':' + (opt.thread || m.parent_id || '') + ':' + (m.parent_id ? m.id : '');
            return '<div class="msg-actrow' + (opt.unread ? ' unread' : '') + '" role="button" tabindex="0" data-go="' + go + '">'
                + avatar(m.user ? Object.assign({}, m.user, { presence: null }) : null, 'msg-av-sm')
                + '<span class="msg-actrow-body"><span class="msg-actrow-top"><strong>' + esc(m.user ? m.user.name : '') + '</strong>'
                + '<span class="muted">' + esc(m.channel_name || '') + (m.parent_id ? ' · νήμα' : '') + '</span><time>' + esc(listTime(m.created_at)) + '</time></span>'
                + '<span class="msg-actrow-text">' + (format(m.body, m.names) || (m.attachments && m.attachments.length ? '📎 ' + esc(m.attachments[0].name) : '')) + '</span>'
                + (opt.note || '') + '</span></div>';
        }
        function renderActivityCount() {
            var n = state.activity.threads + state.activity.mentions;
            var b = $('[data-msg-activity-count]');
            b.hidden = !n;
            b.textContent = n > 99 ? '99+' : String(n);
        }
        function notifyActivity(prev, before) {
            if (!prev) return;
            // Αν ειδοποίησε ήδη νέο μήνυμα σε συνομιλία, όχι δεύτερη φορά
            if (state.channels.some(function (c) { return !c.muted && !c.archived && c.unread > (before[c.id] || 0); })) return;
            if (state.activity.mentions > prev.mentions) { beep(); browserNotify('Σας ανέφεραν σε μήνυμα', 'Δείτε το στις «Αναφορές & νήματα».', null); }
            else if (state.activity.threads > prev.threads && (state.panel !== 'thread' || document.hidden)) { beep(); browserNotify('Νέα απάντηση σε νήμα', 'Δείτε την στις «Αναφορές & νήματα».', null); }
        }
        function showActivity() {
            sidePanel('activity', 'Αναφορές &amp; νήματα', '<div class="msg-empty muted">Φόρτωση…</div>');
            api('/messages/activity').then(function (res) {
                if (state.panel !== 'activity') return;
                panel.innerHTML = panelHead('Αναφορές &amp; νήματα')
                    + '<div class="msg-sec"><div class="msg-sec-h">Νήματα που ακολουθείτε</div>' + (res.threads.length ? res.threads.map(function (m) {
                        return actRow(m, { unread: m.unread, thread: m.id, note: '<span class="msg-actrow-note">💬 ' + m.reply_count + (m.reply_count === 1 ? ' απάντηση' : ' απαντήσεις') + (m.unread ? ' · <strong>' + m.unread + ' νέ' + (m.unread === 1 ? 'α' : 'ες') + '</strong>' : '') + '</span>' });
                    }).join('') : '<p class="muted small">Όταν γράφετε ή απαντάτε σε νήμα, ή σας αναφέρουν σε αυτό, θα εμφανίζεται εδώ.</p>') + '</div>'
                    + '<div class="msg-sec"><div class="msg-sec-h">Αναφορές σε εσάς</div>' + (res.mentions.length ? res.mentions.map(function (m) {
                        return actRow(m, { unread: m.unseen });
                    }).join('') : '<p class="muted small">Δεν σας έχουν αναφέρει ακόμη. Γράψτε @ και όνομα για να αναφέρετε συνάδελφο.</p>') + '</div>';
            }).catch(function (err) { if (state.panel === 'activity') panel.innerHTML = panelHead('Αναφορές &amp; νήματα') + '<div class="msg-empty muted">' + esc(err.message) + '</div>'; });
        }

        // ---------------- αναζήτηση μηνυμάτων
        function showSearch(scoped) {
            var c = chan();
            sidePanel('search', 'Αναζήτηση μηνυμάτων',
                '<div class="msg-sec msg-s-form"><div class="msg-search msg-search-in"><input type="search" data-s-q placeholder="Λέξεις ή όνομα αρχείου…" autocomplete="off" aria-label="Αναζήτηση μηνυμάτων"></div>'
                + '<select class="input" data-s-scope aria-label="Πού να γίνει η αναζήτηση"><option value="">Σε όλες τις συνομιλίες</option>'
                + (c ? '<option value="' + c.id + '"' + (scoped ? ' selected' : '') + '>Μόνο στη: ' + esc((c.type === 'channel' ? '# ' : '') + (c.name || 'Ομαδική συνομιλία')) + '</option>' : '') + '</select></div>'
                + '<div class="msg-s-results" data-s-results><p class="muted small">Γράψτε τουλάχιστον 2 χαρακτήρες.</p></div>');
            var q = panel.querySelector('[data-s-q]'), sc = panel.querySelector('[data-s-scope]'), box = panel.querySelector('[data-s-results]'), timer = null, seq = 0;
            function run() {
                var v = q.value.trim();
                if (v.length < 2) { box.innerHTML = '<p class="muted small">Γράψτε τουλάχιστον 2 χαρακτήρες.</p>'; return; }
                var my = ++seq;
                box.innerHTML = '<p class="muted small">Αναζήτηση…</p>';
                api('/messages/search?q=' + encodeURIComponent(v) + (sc.value ? '&c=' + sc.value : '')).then(function (res) {
                    if (my !== seq || state.panel !== 'search') return;
                    var n = res.results.length;
                    box.innerHTML = n ? '<div class="msg-sec-h">' + (n >= 50 ? 'Τα 50 πιο πρόσφατα αποτελέσματα' : n + (n === 1 ? ' αποτέλεσμα' : ' αποτελέσματα')) + '</div>' + res.results.map(function (m) { return actRow(m); }).join('')
                        : '<p class="muted small">Δεν βρέθηκαν μηνύματα.</p>';
                }).catch(function (err) { if (my === seq) box.innerHTML = '<p class="muted small">' + esc(err.message) + '</p>'; });
            }
            q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 300); });
            sc.addEventListener('change', run);
            setTimeout(function () { q.focus(); }, 30);
        }

        // ---------------- σύνοψη από το SoftiAI
        function showSummary(scope) {
            var id = state.current;
            if (!id) return;
            var title = '✨ Σύνοψη συνομιλίας';
            var scopes = function (active, count) {
                return '<div class="msg-ai-scope"><button type="button" class="msg-chipbtn' + (active === 'unread' ? ' active' : '') + '" data-ai-scope="unread">Αδιάβαστα</button>'
                    + '<button type="button" class="msg-chipbtn' + (active === 'recent' ? ' active' : '') + '" data-ai-scope="recent">Πρόσφατα</button>'
                    + (count ? '<span class="muted small">' + count + ' μηνύματα</span>' : '') + '</div>';
            };
            sidePanel('summary', title, '<div class="msg-sec"><div class="msg-ai-loading"><span class="ai-dots"><i></i><i></i><i></i></span> Το SoftiAI διαβάζει τη συνομιλία…</div></div>');
            api('/messages/' + id + '/summary', { method: 'POST', json: { scope: scope || 'auto' } }).then(function (res) {
                if (state.panel !== 'summary' || state.current !== id) return;
                var s = res.summary || {};
                var list = function (h, arr, fn) {
                    return arr && arr.length ? '<div class="msg-sec"><div class="msg-sec-h">' + h + '</div><ul class="msg-ai-list">' + arr.map(fn || function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : '';
                };
                panel.innerHTML = panelHead(title)
                    + '<div class="msg-sec">' + scopes(res.scope, res.count) + '<p class="msg-ai-summary">' + esc(s.summary || '') + '</p></div>'
                    + list('Βασικά σημεία', s.key_points)
                    + list('Αποφάσεις', s.decisions)
                    + list('Εκκρεμότητες', s.action_items, function (a) { return '<li>' + (a.owner ? '<strong>' + esc(a.owner) + ':</strong> ' : '') + esc(a.task) + '</li>'; })
                    + list('Ανοιχτές ερωτήσεις', s.open_questions)
                    + '<p class="muted small msg-ai-note">Η σύνοψη γίνεται από AI και μπορεί να έχει λάθη. Δεν αποθηκεύεται.</p>';
            }).catch(function (err) {
                if (state.panel === 'summary') panel.innerHTML = panelHead(title) + '<div class="msg-sec">' + scopes(scope) + '<p class="muted">' + esc(err.message) + '</p></div>';
            });
        }

        panel.addEventListener('click', function (e) {
            var t;
            if ((t = e.target.closest('[data-ai-scope]'))) { showSummary(t.dataset.aiScope); return; }
            if (e.target.closest('[data-th-follow]') && state.thread) {
                var th = state.thread;
                api('/messages/thread/' + th.id + '/follow', { method: 'POST', json: { on: th.following ? '0' : '1' } }).then(function (res) {
                    th.following = res.following; renderFollow(); poll();
                    toast(res.following ? 'Θα ειδοποιείστε για νέες απαντήσεις.' : 'Δεν θα ειδοποιείστε πλέον για αυτό το νήμα.', 'success');
                }).catch(function (err) { toast(err.message); });
            }
        });
        panel.addEventListener('keydown', function (e) {
            var t = e.target.closest('[data-go]');
            if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); t.click(); }
        });
        $('[data-msg-activity]').addEventListener('click', function () { state.panel === 'activity' ? closePanel() : showActivity(); });
        $('[data-msg-search-all]').addEventListener('click', function () { showSearch(false); });
        $('[data-msg-search]').addEventListener('click', function () { state.panel === 'search' ? closePanel() : showSearch(true); });
        if ($('[data-msg-ai]')) $('[data-msg-ai]').addEventListener('click', function () { state.panel === 'summary' ? closePanel() : showSummary('auto'); });

        // ---------------- ύψος: γεμίζει το παράθυρο κάτω από τις μπάρες (και πάνω από την κάτω μπάρα στο κινητό)
        function fit() {
            var nav = document.querySelector('.bottom-nav');
            var navH = nav && getComputedStyle(nav).display !== 'none' ? nav.getBoundingClientRect().height : 0;
            var top = root.getBoundingClientRect().top + window.scrollY;
            root.style.height = Math.max(420, window.innerHeight - top - navH - (window.innerWidth <= 760 ? 0 : 20)) + 'px';
        }
        fit();
        window.addEventListener('resize', fit);

        // ---------------- εκκίνηση
        api('/messages/poll').then(function (res) {
            state.channels = res.channels || [];
            state.since = res.now;
            renderList();
            setBadge(totalUnread() + ((res.activity && res.activity.threads) || 0));
            state.first = false;
            state.activity = res.activity || state.activity;
            renderActivityCount();
            var want = boot.channel || 0;
            if (boot.target) goTo(boot.target.channel, boot.target.message, boot.target.thread, boot.target.reply);
            else if (want && state.channels.some(function (c) { return c.id === want; })) open(want);
            else if (window.innerWidth > 760 && state.channels.length) open(state.channels[0].id, true);
            schedule();
        }).catch(function (err) { list.innerHTML = '<div class="msg-empty muted">' + esc(err.message) + '</div>'; });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-msg-app]');
        if (root) startApp(root);
        startBadge();
    });
})();
