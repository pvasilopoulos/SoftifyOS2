/* =====================================================================
   Εμφάνιση & περιοχή (ζωντανή προεπισκόπηση χρώματος, εικόνων, μορφών)
   και Προτιμήσεις (άμεση εφαρμογή θέματος, πυκνότητας, κίνησης).
   ===================================================================== */
(() => {
    'use strict';
    const root = document.documentElement;

    // ------------------------------------------------------------------ χρώμα → μεταβλητές CSS
    const hex = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
    const mix = (h, t) => '#' + hex(h).map((v) => Math.round(v + ((t >= 0 ? 255 : 0) - v) * Math.abs(t)).toString(16).padStart(2, '0')).join('');
    const lum = (h) => {
        const [r, g, b] = hex(h).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const readable = (h) => 1.05 / (lum(h) + 0.05) >= 3;

    function applyColor(c) {
        let tag = document.getElementById('brand-preview-css');
        if (!c) { if (tag) tag.remove(); return; }
        if (!tag) { tag = document.createElement('style'); tag.id = 'brand-preview-css'; document.head.appendChild(tag); }
        const [r, g, b] = hex(c);
        const light = mix(c, 0.28);
        const [lr, lg, lb] = hex(light);
        tag.textContent = `:root{--primary:${c};--primary-600:${mix(c, -0.16)};--primary-soft:rgba(${r},${g},${b},.1)}`
            + `[data-theme="dark"]{--primary:${light};--primary-600:${c};--primary-soft:rgba(${lr},${lg},${lb},.14)}`;
    }

    // ------------------------------------------------------------------ δείγμα ημερομηνίας / ποσού
    const pad = (n) => String(n).padStart(2, '0');
    function sampleDate(df, tf) {
        const d = new Date(2026, 11, 31, 14, 30);
        const date = (df || 'd/m/Y').replace('d', pad(d.getDate())).replace('m', pad(d.getMonth() + 1)).replace('Y', d.getFullYear());
        const time = tf === 'g:i A' ? '2:30 PM' : '14:30';
        return `${date} ${time}`;
    }
    const NUM = { el: [',', '.'], en: ['.', ','], space: [',', ' '], ch: ['.', "'"] };
    const sampleMoney = (nf) => { const [d, t] = NUM[nf] || NUM.el; return `1${t}234${d}56 €`; };

    document.querySelectorAll('[data-ap-form]').forEach((form) => {
        const isOrg = form.action.endsWith('/organization');
        const loc = (window.APP && APP.locale) || {};
        const fmt = (name, fallback) => form.querySelector(`[data-ap-fmt="${name}"]`)?.value || fallback;
        const refreshSample = () => {
            const nfNow = { ',.': 'el', '.,': 'en', ', ': 'space', ".'": 'ch' }[(loc.decimal || ',') + (loc.thousands || '.')] || 'el';
            const dEl = form.querySelector('[data-ap-sample-date]');
            const mEl = form.querySelector('[data-ap-sample-money]');
            if (dEl) dEl.textContent = sampleDate(fmt('date_format', isOrg ? loc.date : 'd/m/Y'), fmt('time_format', isOrg ? loc.time : 'H:i'));
            if (mEl) mEl.textContent = sampleMoney(fmt('number_format', isOrg ? nfNow : 'el'));
        };
        form.querySelectorAll('[data-ap-fmt]').forEach((s) => s.addEventListener('change', refreshSample));
        refreshSample();

        // Χρώμα: ζωντανή προεπισκόπηση σε όλη τη σελίδα
        const custom = form.querySelector('[data-ap-custom]');
        const customRadio = form.querySelector('[data-ap-custom-radio]');
        const box = form.querySelector('[data-ap-color]');
        const warn = () => {
            const c = form.querySelector('input[name="brand_color"]:checked')?.value || '';
            let w = box.querySelector('.ap-warn');
            const bad = c && !readable(c);
            if (bad && !w) { w = document.createElement('div'); w.className = 'field-error ap-warn'; w.textContent = 'Πολύ ανοιχτό χρώμα: το λευκό κείμενο στα κουμπιά δεν θα διαβάζεται.'; box.appendChild(w); }
            if (!bad && w) w.remove();
            applyColor(c);
        };
        form.addEventListener('change', (e) => { if (e.target.name === 'brand_color') warn(); });
        custom?.addEventListener('input', () => { customRadio.value = custom.value; customRadio.checked = true; warn(); });
        custom?.addEventListener('click', () => { customRadio.checked = true; });

        // Εικόνες: προεπισκόπηση πριν την αποθήκευση
        form.querySelectorAll('[data-ap-image]').forEach((wrap) => {
            const file = wrap.querySelector('[data-ap-file]');
            const prev = wrap.querySelector('[data-ap-preview]');
            const remove = wrap.querySelector('[data-ap-remove]');
            const initial = prev.innerHTML;
            file?.addEventListener('change', () => {
                const f = file.files[0];
                if (!f) { prev.innerHTML = initial; return; }
                if (!/^image\//.test(f.type) && !/\.ico$/i.test(f.name)) { window.toast?.('Επιλέξτε εικόνα.', 'warning'); file.value = ''; return; }
                const img = document.createElement('img');
                img.alt = '';
                img.src = URL.createObjectURL(f);
                prev.replaceChildren(img);
                if (remove) remove.checked = false;
            });
            remove?.addEventListener('change', () => { prev.classList.toggle('is-removed', remove.checked); });
        });
    });


    // ------------------------------------------------------------------ Προτιμήσεις: άμεση εφαρμογή
    const pf = document.querySelector('[data-pf-form]');
    if (pf) {
        pf.addEventListener('change', (e) => {
            const { name, value } = e.target;
            if (name === 'theme') {
                const mode = value === 'light' || value === 'dark' ? value
                    : value === 'system' ? 'auto' : (pf.dataset.pfDefault || 'auto');
                root.dataset.theme = mode === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : mode;
            }
            if (name === 'density') root.classList.toggle('density-compact', value === 'compact');
            if (name === 'motion') root.classList.toggle('reduce-motion', value === 'reduce');
        });
    }
})();
