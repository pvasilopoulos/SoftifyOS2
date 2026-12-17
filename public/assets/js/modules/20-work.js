/* =====================================================================
   CRM · Δραστηριότητες, Ημερολόγιο, Dashboard, Αναφορές
   - Γραφήματα SVG (χωρίς βιβλιοθήκες): [data-wchart] → bar (ομαδοποιημένες στήλες) | hbar (οριζόντιες μπάρες)
   - Ημερολόγιο μήνα/εβδομάδας με drag & drop μεταφορά
   ===================================================================== */
(() => {
    'use strict';
    const CRM = window.CRM;
    if (!CRM) return;
    const { $, $$, esc, api } = CRM;
    const toast = (m, t = 'info') => CRM.toast(m, t);

    // ================================================================ μορφοποίηση αριθμών
    const nf = (d = 0) => new Intl.NumberFormat('el-GR', { minimumFractionDigits: 0, maximumFractionDigits: d });
    const curSymbol = (cur) => {
        try {
            const p = new Intl.NumberFormat('el-GR', { style: 'currency', currency: cur || 'EUR' }).formatToParts(0).find((x) => x.type === 'currency');
            return p ? p.value : (cur || '€');
        } catch { return cur || '€'; }
    };
    // dec: δεκαδικά για μη χρηματικές τιμές (π.χ. ώρες)· sfx: μονάδα (π.χ. « ώ»)
    const fmtFull = (v, money, cur, dec = 0, sfx = '') => {
        if (!money) return nf(dec).format(v) + sfx;
        try { return new Intl.NumberFormat('el-GR', { style: 'currency', currency: cur || 'EUR', maximumFractionDigits: 0 }).format(v); } catch { return nf(0).format(v); }
    };
    const fmtShort = (v, money, cur, dec = 0) => {
        const a = Math.abs(v);
        let s;
        if (a >= 1e6) s = nf(1).format(v / 1e6) + 'M';
        else if (a >= 1e4) s = nf(a >= 1e5 ? 0 : 1).format(v / 1e3) + 'K';
        else s = nf(dec).format(v);
        return money ? s + ' ' + curSymbol(cur) : s;
    };
    const niceStep = (raw) => {
        if (!(raw > 0)) return 1;
        const exp = Math.pow(10, Math.floor(Math.log10(raw)));
        const f = raw / exp;
        return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * exp;
    };
    const truncate = (s, n) => (s.length > n ? s.slice(0, Math.max(1, n - 1)) + '…' : s);

    // ================================================================ γραφήματα
    function tipFor(el) {
        let tip = $('.wchart-tip', el);
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'wchart-tip';
            tip.hidden = true;
            el.appendChild(tip);
        }
        return tip;
    }
    function moveTip(el, tip, e) {
        const r = el.getBoundingClientRect();
        let x = e.clientX - r.left;
        const y = e.clientY - r.top;
        tip.hidden = false;
        const w = tip.offsetWidth;
        x = Math.max(w / 2 + 4, Math.min(r.width - w / 2 - 4, x));
        tip.style.left = x + 'px';
        tip.style.top = y + 'px';
    }

    function barChart(el, cfg) {
        const labels = cfg.labels || [];
        const series = cfg.series || [];
        const n = labels.length;
        if (!n || !series.length) { el.innerHTML = '<div class="empty small"><p class="muted">Δεν υπάρχουν δεδομένα.</p></div>'; return; }
        const W = Math.max(260, Math.floor(el.clientWidth));
        const H = parseInt(getComputedStyle(el).getPropertyValue('--h'), 10) || 240;
        const money = !!cfg.money, cur = cfg.currency;
        const dec = cfg.decimals || 0, sfx = cfg.suffix || '';
        const max = Math.max(0, ...series.flatMap((s) => s.values.map(Number)));
        // integer: πλήθη → βήμα άξονα τουλάχιστον 1 (όχι 0,5 tickets)
        const step = cfg.integer ? Math.max(1, niceStep(max / 4 || 1)) : niceStep(max / 4 || 1);
        // δεκαδικά άξονα από το βήμα (2,5 → «2,5», όχι «3»)
        const axisDec = Number.isInteger(step) ? 0 : (Number.isInteger(+(step * 10).toFixed(6)) ? 1 : 2);
        const top = step * Math.max(1, Math.ceil(max / step));
        const ticks = Math.round(top / step);
        const axisW = Math.max(36, 8 + 6.2 * fmtShort(top, money, cur).length);
        const padL = axisW, padR = 6, padT = 10, padB = 26;
        const iw = W - padL - padR, ih = H - padT - padB;
        const y = (v) => padT + ih - (v / top) * ih;
        const band = iw / n;
        const gw = band * (series.length > 1 ? 0.74 : 0.62);
        const bw = Math.min(44, gw / series.length);
        const every = Math.max(1, Math.ceil(n * 46 / iw));

        let svg = `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" role="img" aria-label="${esc(series.map((s) => s.name).join(', '))}">`;
        for (let i = 0; i <= ticks; i++) {
            const v = step * i, yy = y(v);
            svg += `<line class="wc-grid${i === 0 ? ' wc-base' : ''}" x1="${padL}" x2="${W - padR}" y1="${yy}" y2="${yy}"/>`;
            svg += `<text class="wc-axis" x="${padL - 8}" y="${yy + 3.5}" text-anchor="end">${esc(fmtShort(v, money, cur, axisDec))}</text>`;
        }
        labels.forEach((lab, i) => {
            const x0 = padL + i * band;
            const gx = x0 + (band - bw * series.length) / 2;
            svg += `<g class="wc-col" data-i="${i}"><rect class="wc-hit" x="${x0}" y="${padT}" width="${band}" height="${ih}"/>`;
            series.forEach((s, si) => {
                const v = Number(s.values[i]) || 0;
                const h = v > 0 ? Math.max(2, (v / top) * ih) : 0;
                if (h) svg += `<rect class="wc-bar" x="${gx + si * bw + (series.length > 1 ? 1 : 0)}" y="${padT + ih - h}" width="${Math.max(2, bw - (series.length > 1 ? 2 : 0))}" height="${h}" rx="${Math.min(4, bw / 4)}" style="fill:${esc(s.color)};animation-delay:${i * 25}ms"/>`;
            });
            if (i % every === 0) svg += `<text class="wc-axis wc-x" x="${x0 + band / 2}" y="${H - 8}" text-anchor="middle">${esc(lab)}</text>`;
            svg += '</g>';
        });
        el.innerHTML = svg + '</svg>';

        const tip = tipFor(el);
        $$('.wc-col', el).forEach((g) => {
            g.addEventListener('mouseenter', () => {
                const i = +g.dataset.i;
                g.classList.add('active');
                let html = `<strong>${esc(labels[i])}</strong>`;
                series.forEach((s) => {
                    const raw = s.values[i];
                    const txt = raw === null || raw === undefined ? '—' : fmtFull(Number(raw) || 0, money, cur, dec, sfx);
                    html += `<div class="wc-tip-row"><i style="background:${esc(s.color)}"></i>${esc(s.name)}<b>${esc(txt)}</b></div>`;
                });
                if (cfg.extra) html += `<div class="wc-tip-row muted">${esc(cfg.extra.name)}<b>${esc(nf(0).format(cfg.extra.values[i] || 0))}</b></div>`;
                tip.innerHTML = html;
            });
            g.addEventListener('mousemove', (e) => moveTip(el, tip, e));
            g.addEventListener('mouseleave', () => { g.classList.remove('active'); tip.hidden = true; });
        });
    }

    function hbarChart(el, cfg) {
        const items = cfg.items || [];
        if (!items.length) { el.innerHTML = ''; return; }
        const W = Math.max(240, Math.floor(el.clientWidth));
        const money = !!cfg.money, cur = cfg.currency;
        const dec = cfg.decimals || 0, sfx = cfg.suffix || '';
        const rowH = 32, barH = 12;
        const labelW = Math.min(170, Math.round(W * 0.34));
        const valueW = money ? 78 : 48;
        const barW = Math.max(40, W - labelW - valueW - 12);
        const H = items.length * rowH + 2;
        const max = Math.max(1e-9, ...items.map((it) => Number(it.value) || 0));
        const total = items.reduce((a, it) => a + (Number(it.value) || 0), 0);

        let svg = `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" role="img">`;
        items.forEach((it, i) => {
            const v = Number(it.value) || 0;
            const yy = i * rowH + 1;
            const cy = yy + rowH / 2;
            const w = v > 0 ? Math.max(3, (v / max) * barW) : 0;
            svg += `<g class="wc-row" data-i="${i}"><rect class="wc-hit" x="0" y="${yy}" width="${W}" height="${rowH}"/>`;
            svg += `<text class="wc-label" x="0" y="${cy + 4}">${esc(truncate(String(it.label), Math.floor(labelW / 7)))}</text>`;
            svg += `<rect class="wc-track" x="${labelW}" y="${cy - barH / 2}" width="${barW}" height="${barH}" rx="${barH / 2}"/>`;
            if (w) svg += `<rect class="wc-hbar" x="${labelW}" y="${cy - barH / 2}" width="${w}" height="${barH}" rx="${barH / 2}" style="fill:${esc(it.color || 'var(--primary)')};animation-delay:${i * 40}ms"/>`;
            svg += `<text class="wc-value" x="${W}" y="${cy + 4}" text-anchor="end">${esc(fmtShort(v, money, cur, dec) + sfx)}</text></g>`;
        });
        el.innerHTML = svg + '</svg>';

        const tip = tipFor(el);
        $$('.wc-row', el).forEach((g) => {
            g.addEventListener('mouseenter', () => {
                const it = items[+g.dataset.i];
                const v = Number(it.value) || 0;
                g.classList.add('active');
                tip.innerHTML = `<strong>${esc(it.label)}</strong><div class="wc-tip-row"><i style="background:${esc(it.color || 'var(--primary)')}"></i>${esc(fmtFull(v, money, cur, dec, sfx))}<b>${total ? nf(1).format((v / total) * 100) : 0}%</b></div>${it.sub ? `<div class="wc-tip-row muted">${esc(it.sub)}</div>` : ''}`;
            });
            g.addEventListener('mousemove', (e) => moveTip(el, tip, e));
            g.addEventListener('mouseleave', () => { g.classList.remove('active'); tip.hidden = true; });
        });
    }

    function renderChart(el) {
        let cfg = el._wcfg;
        if (!cfg) {
            try { cfg = el._wcfg = JSON.parse(el.dataset.wchart || '{}'); } catch { return; }
        }
        (cfg.type === 'hbar' ? hbarChart : barChart)(el, cfg);
        el._ww = el.clientWidth;
    }
    const charts = $$('[data-wchart]');
    charts.forEach(renderChart);
    if (charts.length && 'ResizeObserver' in window) {
        const ro = new ResizeObserver((entries) => entries.forEach((en) => {
            const el = en.target;
            if (Math.abs((el._ww || 0) - el.clientWidth) > 4) requestAnimationFrame(() => renderChart(el));
        }));
        charts.forEach((c) => ro.observe(c));
    }
    CRM.renderChart = renderChart;

    // ================================================================ αναφορές: φίλτρα
    const rf = $('[data-report-filters]');
    if (rf) {
        $$('[data-report-date]', rf).forEach((inp) => inp.addEventListener('change', () => { $('[data-report-range]', rf).value = 'custom'; }));
    }

    // ================================================================ modal νέας δραστηριότητας
    const actModal = $('#activity-modal');
    function openActivityModal(date) {
        if (!actModal) return;
        const due = $('[data-am-due]', actModal);
        if (date && due) {
            const time = (due.value.split('T')[1] || '09:00').slice(0, 5);
            due.value = `${date}T${time}`;
        }
        actModal.hidden = false;
        setTimeout(() => $('[data-am-subject]', actModal)?.focus(), 30);
    }
    CRM.openActivityModal = openActivityModal;

    // ================================================================ ημερολόγιο
    const cal = $('[data-calendar]');
    if (!cal) return;

    const MONTHS = ['Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];
    const MONTHS_GEN = ['Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
    const DAYS = ['Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο', 'Κυριακή'];
    const DAYS_SHORT = ['Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ', 'Κυρ'];
    const MAX_PER_DAY = 3;

    const canCreate = cal.dataset.canCreate === '1';
    const canEdit = cal.dataset.canEdit === '1';
    const grid = $('[data-cal-grid]', cal);
    const titleEl = $('[data-cal-title]', cal);
    const loading = $('[data-cal-loading]', cal);
    const assigneeSel = $('[data-cal-assignee]', cal);
    const pop = $('[data-cal-pop]');

    const pad = (n) => String(n).padStart(2, '0');
    const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseYmd = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
    const parseDT = (s) => { const [d, t = '00:00:00'] = String(s).split(/[ T]/); const [y, m, dd] = d.split('-').map(Number); const [h, mi] = t.split(':').map(Number); return new Date(y, m - 1, dd, h || 0, mi || 0); };
    const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
    const weekStart = (d) => addDays(d, -((d.getDay() + 6) % 7));
    const hm = (s) => String(s).split(/[ T]/)[1]?.slice(0, 5) || '';
    const todayStr = () => ymd(new Date());

    const qs = new URLSearchParams(location.search);
    const state = {
        view: qs.get('view') === 'week' ? 'week' : 'month',
        cursor: /^\d{4}-\d{2}-\d{2}$/.test(qs.get('d') || '') ? parseYmd(qs.get('d')) : new Date(),
        events: [],
        byDay: {},
        seq: 0,
    };

    function range() {
        if (state.view === 'week') {
            const s = weekStart(state.cursor);
            return { start: s, end: addDays(s, 6), days: 7 };
        }
        const first = new Date(state.cursor.getFullYear(), state.cursor.getMonth(), 1);
        const s = weekStart(first);
        const dim = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
        const weeks = Math.ceil((((first.getDay() + 6) % 7) + dim) / 7);
        return { start: s, end: addDays(s, weeks * 7 - 1), days: weeks * 7, weeks };
    }

    function title() {
        if (state.view === 'month') return `${MONTHS[state.cursor.getMonth()]} ${state.cursor.getFullYear()}`;
        const { start, end } = range();
        return start.getMonth() === end.getMonth()
            ? `${start.getDate()} – ${end.getDate()} ${MONTHS_GEN[end.getMonth()]} ${end.getFullYear()}`
            : `${start.getDate()} ${MONTHS_GEN[start.getMonth()]} – ${end.getDate()} ${MONTHS_GEN[end.getMonth()]} ${end.getFullYear()}`;
    }

    function syncUrl() {
        const p = new URLSearchParams();
        p.set('d', ymd(state.cursor));
        if (state.view === 'week') p.set('view', 'week');
        if (assigneeSel && assigneeSel.value !== 'all') p.set('assignee', assigneeSel.value);
        history.replaceState(null, '', location.pathname + '?' + p.toString());
    }

    function index() {
        state.byDay = {};
        state.events.sort((a, b) => (a.due_at < b.due_at ? -1 : a.due_at > b.due_at ? 1 : a.id - b.id));
        state.events.forEach((ev) => { const k = String(ev.due_at).slice(0, 10); (state.byDay[k] ||= []).push(ev); });
    }

    async function load() {
        const my = ++state.seq;
        const { start, end } = range();
        const p = new URLSearchParams({ start: ymd(start), end: ymd(end) });
        if (assigneeSel) p.set('assignee', assigneeSel.value);
        loading.hidden = false;
        render();
        try {
            const res = await api(cal.dataset.feed + '?' + p.toString());
            if (my !== state.seq) return;
            state.events = res.data || [];
            index();
            render();
        } catch (e) {
            if (my === state.seq) toast(e.message, 'error');
        } finally {
            if (my === state.seq) loading.hidden = true;
        }
    }

    function evHtml(ev, withRelated = false) {
        const time = hm(ev.due_at);
        const drag = canEdit && ev.reschedule_url ? ' draggable="true"' : '';
        return `<div role="button" tabindex="0" class="cal-ev${ev.done ? ' is-done' : ''}${ev.priority === 'high' ? ' is-high' : ''}" data-ev="${ev.id}" style="--c:${esc(ev.color)}"${drag} title="${esc(ev.type_label + ' · ' + ev.subject)}">`
            + `<span class="cal-ev-time">${esc(time === '00:00' ? '' : time)}</span><span class="cal-ev-subj">${esc(ev.subject)}</span>`
            + (withRelated && ev.related ? `<span class="cal-ev-rel">${esc(ev.related)}</span>` : '')
            + '</div>';
    }

    function render() {
        titleEl.textContent = title();
        $$('[data-cal-view]', cal).forEach((b) => b.classList.toggle('active', b.dataset.calView === state.view));
        const { start, days, weeks } = range();
        const today = todayStr();
        const month = state.cursor.getMonth();
        let html = '<div class="cal-head">' + DAYS_SHORT.map((d, i) => `<div class="${i > 4 ? 'is-weekend' : ''}"><span class="full">${DAYS[i]}</span><span class="short">${d}</span></div>`).join('') + '</div>';

        if (state.view === 'month') {
            html += `<div class="cal-month" style="--weeks:${weeks}">`;
            for (let i = 0; i < days; i++) {
                const d = addDays(start, i), k = ymd(d), evs = state.byDay[k] || [];
                const cls = ['cal-day', d.getMonth() !== month ? 'is-other' : '', k === today ? 'is-today' : '', i % 7 > 4 ? 'is-weekend' : '', k < today ? 'is-past' : ''].filter(Boolean).join(' ');
                html += `<div class="${cls}" data-date="${k}"${canCreate ? ' title="Κλικ για νέα δραστηριότητα"' : ''}>`;
                html += `<div class="cal-day-head"><span class="cal-num">${d.getDate()}</span>${evs.length ? `<span class="cal-dots">${evs.slice(0, 4).map((e) => `<i style="background:${esc(e.color)}"></i>`).join('')}</span>` : ''}</div>`;
                html += '<div class="cal-events">' + evs.slice(0, MAX_PER_DAY).map((e) => evHtml(e)).join('');
                if (evs.length > MAX_PER_DAY) html += `<button type="button" class="cal-more" data-more="${k}">+${evs.length - MAX_PER_DAY} ακόμα</button>`;
                html += '</div></div>';
            }
            html += '</div>';
        } else {
            html += '<div class="cal-week">';
            for (let i = 0; i < 7; i++) {
                const d = addDays(start, i), k = ymd(d), evs = state.byDay[k] || [];
                const cls = ['cal-col', k === today ? 'is-today' : '', i > 4 ? 'is-weekend' : '', k < today ? 'is-past' : ''].filter(Boolean).join(' ');
                html += `<div class="${cls}" data-date="${k}">`;
                html += `<div class="cal-col-head"><span class="cal-num">${d.getDate()}</span><small>${DAYS_SHORT[i]} · ${evs.length || '—'}</small></div>`;
                html += '<div class="cal-events">' + evs.map((e) => evHtml(e, true)).join('');
                if (!evs.length && canCreate) html += '<div class="cal-empty-hint">+ Προσθήκη</div>';
                html += '</div></div>';
            }
            html += '</div>';
        }
        grid.innerHTML = html;
        syncUrl();
    }

    // ------------------------------------------------ popover
    const find = (id) => state.events.find((e) => e.id === +id);
    let popAnchor = null;
    function closePop() { if (pop) { pop.hidden = true; pop.innerHTML = ''; } popAnchor = null; }
    function placePop(anchor) {
        const r = anchor.getBoundingClientRect();
        pop.hidden = false;
        const pw = pop.offsetWidth, ph = pop.offsetHeight;
        let left = r.left + r.width / 2 - pw / 2;
        left = Math.max(10, Math.min(window.innerWidth - pw - 10, left));
        let top = r.bottom + 8;
        if (top + ph > window.innerHeight - 10) top = Math.max(10, r.top - ph - 8);
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';
        popAnchor = anchor;
    }
    function showEvent(ev, anchor) {
        if (!pop) return;
        const when = parseDT(ev.due_at);
        const time = hm(ev.due_at);
        const dateStr = `${DAYS[(when.getDay() + 6) % 7]} ${when.getDate()} ${MONTHS_GEN[when.getMonth()]}${time && time !== '00:00' ? ' · ' + time : ''}`;
        const end = ev.duration_min ? new Date(when.getTime() + ev.duration_min * 60000) : null;
        pop.innerHTML = `
            <div class="cal-pop-head" style="--c:${esc(ev.color)}">
                <span class="cal-pop-type">${esc(ev.type_label)}${ev.priority === 'high' ? ' · <span class="text-danger">Υψηλή</span>' : ''}</span>
                <button type="button" class="btn-icon" data-pop-close aria-label="Κλείσιμο">×</button>
            </div>
            <h4 class="${ev.done ? 'is-done' : ''}">${esc(ev.subject)}</h4>
            <ul class="cal-pop-meta">
                <li>🕒 ${esc(dateStr)}${end ? ` – ${pad(end.getHours())}:${pad(end.getMinutes())}` : ''}${ev.duration_min ? ` <span class="muted">(${ev.duration_min}′)</span>` : ''}</li>
                ${ev.assigned_name ? `<li>👤 ${esc(ev.assigned_name)}</li>` : ''}
                ${ev.related ? `<li>🔗 ${ev.url ? `<a href="${esc(ev.url)}">${esc(ev.related)}</a>` : esc(ev.related)}</li>` : ''}
                <li>${ev.done ? '<span class="badge badge-success">Ολοκληρώθηκε</span>' : '<span class="badge badge-muted">Ανοιχτή</span>'}</li>
            </ul>
            ${ev.body ? `<p class="cal-pop-body">${esc(ev.body)}</p>` : ''}
            <div class="cal-pop-actions">
                ${ev.toggle_url ? `<button type="button" class="btn btn-ghost btn-sm" data-pop-toggle="${ev.id}">${ev.done ? 'Άνοιγμα ξανά' : '✓ Ολοκλήρωση'}</button>` : ''}
                ${ev.edit_url ? `<a class="btn btn-ghost btn-sm" href="${esc(ev.edit_url)}">Επεξεργασία</a>` : ''}
                ${ev.url && ev.related ? `<a class="btn btn-primary btn-sm" href="${esc(ev.url)}">Άνοιγμα</a>` : ''}
            </div>`;
        placePop(anchor);
    }
    function showDay(k, anchor) {
        if (!pop) return;
        const d = parseYmd(k);
        const evs = state.byDay[k] || [];
        pop.innerHTML = `<div class="cal-pop-head"><span class="cal-pop-type">${esc(DAYS[(d.getDay() + 6) % 7])} ${d.getDate()} ${esc(MONTHS_GEN[d.getMonth()])}</span><button type="button" class="btn-icon" data-pop-close aria-label="Κλείσιμο">×</button></div>
            <div class="cal-pop-list">${evs.map((e) => evHtml(e, true)).join('')}</div>`;
        placePop(anchor);
    }

    // ------------------------------------------------ αλληλεπιδράσεις
    grid.addEventListener('click', (e) => {
        const evBtn = e.target.closest('[data-ev]');
        if (evBtn) { e.stopPropagation(); const ev = find(evBtn.dataset.ev); if (ev) showEvent(ev, evBtn); return; }
        const more = e.target.closest('[data-more]');
        if (more) { e.stopPropagation(); showDay(more.dataset.more, more); return; }
        const day = e.target.closest('[data-date]');
        if (!day) return;
        // Σε μικρές οθόνες ο μήνας δείχνει μόνο τελείες: το κλικ ανοίγει τη λίστα της ημέρας
        if (state.view === 'month' && (state.byDay[day.dataset.date] || []).length && window.matchMedia('(max-width: 720px)').matches) {
            e.stopPropagation();
            showDay(day.dataset.date, day);
            return;
        }
        if (canCreate && actModal) { closePop(); openActivityModal(day.dataset.date); }
    });

    const kbdClick = (e) => {
        const b = e.target.closest('[data-ev]');
        if (b && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); b.click(); }
    };
    grid.addEventListener('keydown', kbdClick);
    pop?.addEventListener('keydown', kbdClick);

    pop?.addEventListener('click', async (e) => {
        if (e.target.closest('[data-pop-close]')) { closePop(); return; }
        const evBtn = e.target.closest('[data-ev]');
        if (evBtn) { const ev = find(evBtn.dataset.ev); if (ev) showEvent(ev, popAnchor || evBtn); return; }
        const tg = e.target.closest('[data-pop-toggle]');
        if (tg) {
            const ev = find(tg.dataset.popToggle);
            if (!ev) return;
            tg.disabled = true;
            try {
                const res = await api(ev.toggle_url, { method: 'POST', body: new FormData() });
                ev.done = !!res.done;
                toast(res.message, 'success');
                render();
                closePop();
            } catch (err) {
                toast(err.message, 'error');
                tg.disabled = false;
            }
        }
    });
    document.addEventListener('click', (e) => { if (pop && !pop.hidden && !pop.contains(e.target) && !e.target.closest('[data-ev],[data-more]')) closePop(); });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { closePop(); return; }
        if (e.target.closest('input,textarea,select,[contenteditable]') || (actModal && !actModal.hidden) || e.ctrlKey || e.metaKey || e.altKey) return;
        if (e.key === 'ArrowLeft') { e.preventDefault(); nav(-1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); nav(1); }
        if (e.key === 't' || e.key === 'τ') { state.cursor = new Date(); load(); }
    });
    window.addEventListener('resize', closePop);
    window.addEventListener('scroll', closePop, { passive: true });

    function nav(dir) {
        closePop();
        state.cursor = state.view === 'month'
            ? new Date(state.cursor.getFullYear(), state.cursor.getMonth() + dir, 1)
            : addDays(state.cursor, 7 * dir);
        load();
    }
    $('[data-cal-prev]', cal).addEventListener('click', () => nav(-1));
    $('[data-cal-next]', cal).addEventListener('click', () => nav(1));
    $('[data-cal-today]', cal).addEventListener('click', () => { closePop(); state.cursor = new Date(); load(); });
    $$('[data-cal-view]', cal).forEach((b) => b.addEventListener('click', () => {
        if (state.view === b.dataset.calView) return;
        closePop();
        state.view = b.dataset.calView;
        load();
    }));
    assigneeSel?.addEventListener('change', () => { closePop(); load(); });
    $('[data-cal-new]')?.addEventListener('click', () => openActivityModal(null));

    // ------------------------------------------------ drag & drop μεταφορά
    let dragId = null;
    grid.addEventListener('dragstart', (e) => {
        const b = e.target.closest('[data-ev][draggable="true"]');
        if (!b) return;
        dragId = +b.dataset.ev;
        closePop();
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', String(dragId));
        requestAnimationFrame(() => b.classList.add('is-dragging'));
    });
    grid.addEventListener('dragend', () => { dragId = null; $$('.is-dragging, .is-drop', grid).forEach((x) => x.classList.remove('is-dragging', 'is-drop')); });
    grid.addEventListener('dragover', (e) => {
        if (dragId === null) return;
        const day = e.target.closest('[data-date]');
        if (!day) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        $$('.is-drop', grid).forEach((x) => x !== day && x.classList.remove('is-drop'));
        day.classList.add('is-drop');
    });
    grid.addEventListener('dragleave', (e) => {
        const day = e.target.closest('[data-date]');
        if (day && !day.contains(e.relatedTarget)) day.classList.remove('is-drop');
    });
    grid.addEventListener('drop', async (e) => {
        const day = e.target.closest('[data-date]');
        if (!day || dragId === null) return;
        e.preventDefault();
        const ev = find(dragId);
        dragId = null;
        day.classList.remove('is-drop');
        if (!ev || !ev.reschedule_url) return;
        const target = day.dataset.date;
        const old = ev.due_at;
        if (String(old).slice(0, 10) === target) return;
        const time = String(old).split(/[ T]/)[1] || '09:00:00';
        ev.due_at = `${target} ${time}`;
        index();
        render();
        try {
            const res = await api(ev.reschedule_url, { method: 'POST', json: { due_at: `${target} ${time.slice(0, 5)}` } });
            ev.due_at = res.due_at || ev.due_at;
            index();
            render();
            toast(res.message || 'Μεταφέρθηκε', 'success');
        } catch (err) {
            ev.due_at = old;
            index();
            render();
            toast(err.message, 'error');
        }
    });

    // ------------------------------------------------ νέα δραστηριότητα με AJAX (χωρίς reload)
    const form = actModal ? $('[data-activity-form]', actModal) : null;
    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('button:not([type=button])', form);
        btn.disabled = true;
        try {
            const res = await api(form.action, { method: 'POST', body: new FormData(form) });
            toast(res.message || 'Η δραστηριότητα προστέθηκε.', 'success');
            actModal.hidden = true;
            const due = $('[data-am-due]', form)?.value;
            form.reset();
            $$('[data-lookup-clear]', form).forEach((b) => { b.hidden = true; });
            if (due) {
                const d = parseYmd(due.slice(0, 10));
                const { start, end } = range();
                if (d < start || d > end) state.cursor = d;
            }
            load();
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    });

    load();
})();
