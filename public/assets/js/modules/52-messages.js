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
    function browserNotify(title, body, channel) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        try {
            var n = new Notification(title, { body: body, tag: 'softify-msg-' + channel, silent: true });
            n.onclick = function () { window.focus(); location.href = U('/messages?c=' + channel); n.close(); };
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
                    browserNotify(fresh[0].title, fresh[0].text, fresh[0].channel);
                }
            }).catch(function () { /* σιωπηλά: θα ξαναδοκιμάσει */ });
        }
        function schedule() { clearInterval(timer); timer = setInterval(tick, document.hidden ? 60000 : 20000); }
        document.addEventListener('visibilitychange', function () { schedule(); if (!document.hidden) tick(); });
        tick(); schedule();
    }

    // ------------------------------------------------------------------ μορφοποίηση μηνυμάτων (ασφαλές υποσύνολο markdown)
    function format(src) {
        var blocks = [];
        var s = esc(src || '');
        s = s.replace(/```(?:[a-z0-9]*\n)?([\s\S]*?)```/g, function (_, code) { blocks.push('<pre class="msg-code">' + code.replace(/^\n|\n$/g, '') + '</pre>'); return '\u0000' + (blocks.length - 1) + '\u0000'; });
        var inl = [];
        s = s.replace(/`([^`\n]+)`/g, function (_, c) { inl.push('<code>' + c + '</code>'); return '\u0001' + (inl.length - 1) + '\u0001'; });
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
        var $ = function (s) { return root.querySelector(s); };
        var list = $('[data-msg-list]'), conv = $('[data-msg-conv]'), placeholder = $('[data-msg-placeholder]');
        var stream = $('[data-msg-stream]'), scroller = $('[data-msg-scroll]'), input = $('[data-msg-input]');
        var fileInput = $('[data-msg-file]'), filesBox = $('[data-msg-files]'), panel = $('[data-msg-panel]');
        var state = {
            channels: [], current: null, messages: {}, order: [], after: 0, since: null, more: false,
            reads: [], editing: null, pending: [], filter: '', polling: null, busy: false, lastTyping: 0, people: null, panel: null,
            notified: parseInt(localStorage.getItem(LS_NOTIFIED) || '0', 10) || 0, first: true,
        };

        // ---------------- λίστα συνομιλιών
        function renderList() {
            var f = state.filter.toLowerCase();
            var items = state.channels.filter(function (c) { return !f || c.name.toLowerCase().indexOf(f) >= 0; });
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
        function open(id, keepView) {
            if (!id) return;
            cancelEdit();
            state.current = id; state.messages = {}; state.order = []; state.after = 0; state.since = null; state.reads = []; state.pending = [];
            renderFiles();
            history.replaceState(null, '', U('/messages?c=' + id));
            placeholder.hidden = true; conv.hidden = false;
            if (!keepView) root.dataset.view = 'conv';
            stream.innerHTML = '<div class="msg-empty muted">Φόρτωση…</div>';
            renderHead();
            renderList();
            closePanel();
            api('/messages/' + id + '/history').then(function (res) {
                if (state.current !== id) return;
                stream.innerHTML = '';
                state.more = res.more;
                merge(res.messages);
                renderStream(true);
                poll();
                input.focus();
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
        function msgHtml(m, grouped, d, read) {
            var body = m.deleted ? '<span class="msg-deleted">Το μήνυμα διαγράφηκε</span>' : format(m.body);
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
                + '<button type="button" data-act="pin" title="' + (m.pinned ? 'Ξεκαρφίτσωμα' : 'Καρφίτσωμα') + '" aria-label="Καρφίτσωμα">📌</button>'
                + (m.mine ? '<button type="button" data-act="edit" title="Επεξεργασία" aria-label="Επεξεργασία">✏️</button>' : '')
                + (m.mine || canManage() ? '<button type="button" data-act="delete" title="Διαγραφή" aria-label="Διαγραφή">🗑️</button>' : '')
                + '</div>';
            return '<div class="msg' + (grouped ? ' grouped' : '') + (m.mine ? ' mine' : '') + (m.pinned ? ' pinned' : '') + '" data-id="' + m.id + '">'
                + (grouped ? '<span class="msg-gutter"><time>' + TIME.format(d) + '</time></span>' : avatar(m.user ? Object.assign({}, m.user, { presence: null }) : null))
                + '<div class="msg-content">'
                + (grouped ? '' : '<div class="msg-meta"><strong>' + esc(m.user ? m.user.name : 'Σύστημα') + '</strong><time title="' + esc(d.toLocaleString('el-GR')) + '">' + TIME.format(d) + '</time>' + (m.pinned ? '<span class="msg-pin-tag">📌 καρφιτσωμένο</span>' : '') + '</div>')
                + '<div class="msg-body">' + body + (m.edited && !m.deleted ? ' <span class="msg-edited">(επεξεργάστηκε)</span>' : '') + '</div>'
                + (atts ? '<div class="msg-atts">' + atts + '</div>' : '')
                + (reacts ? '<div class="msg-reacts">' + reacts + '</div>' : '')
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
        stream.addEventListener('click', function (e) {
            var row = e.target.closest('.msg[data-id]');
            if (!row) return;
            var id = parseInt(row.dataset.id, 10);
            var m = state.messages[id];
            var r = e.target.closest('[data-react]');
            if (r) { react(id, r.dataset.react); return; }
            var a = e.target.closest('[data-act]');
            if (!a) return;
            if (a.dataset.act === 'react-pick') emojiPicker(a, function (emo) { react(id, emo); }, true);
            else if (a.dataset.act === 'pin') api('/messages/msg/' + id + '/pin', { method: 'POST', json: {} }).then(function (res) { toast(res.pinned ? 'Καρφιτσώθηκε.' : 'Ξεκαρφιτσώθηκε.', 'success'); poll(); }).catch(function (err) { toast(err.message); });
            else if (a.dataset.act === 'edit') startEdit(m);
            else if (a.dataset.act === 'delete') {
                window.confirmDialog('Διαγραφή του μηνύματος; Δεν θα εμφανίζεται πλέον σε κανέναν.').then(function (ok) {
                    if (!ok) return;
                    api('/messages/msg/' + id + '/delete', { method: 'POST', json: {} }).then(poll).catch(function (err) { toast(err.message); });
                });
            }
        });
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

        // ---------------- σύνθεση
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
        fileInput.addEventListener('change', function () {
            Array.prototype.forEach.call(fileInput.files, function (f) {
                if (state.pending.length >= boot.maxFiles) { toast('Έως ' + boot.maxFiles + ' αρχεία ανά μήνυμα.'); return; }
                if (f.size > boot.maxBytes) { toast('Το «' + f.name + '» είναι πολύ μεγάλο.'); return; }
                state.pending.push(f);
            });
            fileInput.value = '';
            renderFiles();
        });
        // Επικόλληση εικόνας από το πρόχειρο
        input.addEventListener('paste', function (e) {
            var items = (e.clipboardData && e.clipboardData.files) || [];
            if (!items.length || state.editing) return;
            Array.prototype.forEach.call(items, function (f) { if (state.pending.length < boot.maxFiles) state.pending.push(f); });
            renderFiles();
        });
        // Σύρσιμο αρχείων πάνω στη συνομιλία
        conv.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) { e.preventDefault(); conv.classList.add('drop'); } });
        conv.addEventListener('dragleave', function (e) { if (!conv.contains(e.relatedTarget)) conv.classList.remove('drop'); });
        conv.addEventListener('drop', function (e) {
            if (!e.dataTransfer || !e.dataTransfer.files.length) return;
            e.preventDefault(); conv.classList.remove('drop');
            Array.prototype.forEach.call(e.dataTransfer.files, function (f) { if (state.pending.length < boot.maxFiles && f.size <= boot.maxBytes) state.pending.push(f); });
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
            input.value = m.body;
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
            var body = input.value.trim();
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
            var q = '/messages/poll?read=' + (visible ? '1' : '0')
                + (ch ? '&c=' + ch + '&after=' + state.after + (state.since ? '&since=' + encodeURIComponent(state.since) : '') : '');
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
                renderList();
                renderHead();
                setBadge(totalUnread());
                notifyNew(before);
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
        function peoplePicker(people, multi, exclude) {
            exclude = exclude || [];
            return '<div class="msg-search msg-search-in"><input type="search" placeholder="Αναζήτηση συναδέλφου…" data-ppl-filter></div><div class="msg-people" data-ppl>'
                + people.filter(function (p) { return p.id !== boot.me.id && exclude.indexOf(p.id) < 0; }).map(function (p) {
                    return '<label class="msg-person" data-name="' + esc(p.name.toLowerCase()) + '">'
                        + (multi ? '<input type="checkbox" value="' + p.id + '">' : '<input type="radio" name="ppl" value="' + p.id + '">')
                        + avatar(p, 'msg-av-sm') + '<span><strong>' + esc(p.name) + '</strong><small class="muted">' + esc(p.title || PRESENCE[p.presence]) + '</small></span></label>';
                }).join('') + '</div>';
        }
        function wirePeople(m) {
            var f = m.querySelector('[data-ppl-filter]');
            if (f) f.addEventListener('input', function () {
                var q = f.value.trim().toLowerCase();
                m.querySelectorAll('.msg-person').forEach(function (l) { l.hidden = q && l.dataset.name.indexOf(q) < 0; });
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
                        + '<div class="field"><label>' + (kind === 'dm' ? 'Συνάδελφος' : 'Μέλη') + '</label>' + peoplePicker(data.people, kind !== 'dm') + '</div>'
                        + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>' + (kind === 'dm' ? 'Άνοιγμα' : 'Δημιουργία') + '</button></div>');
                    wirePeople(m);
                    m.querySelector('[data-ok]').addEventListener('click', function () {
                        var req = kind === 'dm'
                            ? (function () { var r = m.querySelector('[data-ppl] input:checked'); return r ? api('/messages/dm', { method: 'POST', json: { user_id: parseInt(r.value, 10) } }) : Promise.reject(new Error('Επιλέξτε συνάδελφο.')); })()
                            : api('/messages/create', { method: 'POST', json: {
                                type: kind, name: m.querySelector('[data-name]').value, topic: m.querySelector('[data-topic]') ? m.querySelector('[data-topic]').value : '',
                                private: m.querySelector('[data-private]') && m.querySelector('[data-private]').checked ? '1' : '0', members: picked(m),
                            } });
                        req.then(function (res) { m.remove(); state.people = null; return refreshThen(res.id); }).catch(function (err) { toast(err.message); });
                    });
                    if (kind === 'dm') m.querySelector('[data-ppl]').addEventListener('dblclick', function (e) { if (e.target.closest('.msg-person')) m.querySelector('[data-ok]').click(); });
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
        function closePanel() { panel.hidden = true; state.panel = null; root.classList.remove('has-panel'); }
        function renderPanelIfOpen() { if (state.panel) showPanel(state.panel, true); }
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
                        return '<button type="button" class="msg-pinrow" data-jump="' + m.id + '"><strong>' + esc(m.user ? m.user.name : '') + '</strong><span>' + format(m.body) + '</span><small class="muted">' + new Date(m.created_at).toLocaleString('el-GR') + '</small></button>';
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
                        + peoplePicker(r[0].people, true, current)
                        + '<div class="modal-actions"><button type="button" class="btn btn-ghost" data-close>Άκυρο</button><button type="button" class="btn btn-primary" data-ok>Προσθήκη</button></div>');
                    wirePeople(m);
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
            setBadge(totalUnread());
            state.first = false;
            var want = boot.channel || 0;
            if (want && state.channels.some(function (c) { return c.id === want; })) open(want);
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
