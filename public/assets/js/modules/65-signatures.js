/* =====================================================================
   Λήψη υπογραφής σε παραστατικά (και σε κάθε εγγραφή με την κάρτα crm/signatures/_card).
   Πεδίο σχεδίασης με ποντίκι / δάχτυλο / γραφίδα, αναίρεση, μεγάλη οθόνη,
   προσυμπλήρωση στοιχείων ανά ιδιότητα, προαιρετική αποδοχή προσφοράς μετά την υπογραφή.
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, toast, $, $$ } = window.CRM;

    function init(form) {
        const modal = form.closest('.modal');
        // Το modal ζει μέσα στην πλαϊνή στήλη (δικό της stacking context): μεταφορά στο body για να καλύπτει τη σελίδα
        if (modal && modal.parentElement !== document.body) document.body.appendChild(modal);
        const canvas = $('[data-sig-pad]', form);
        const ctx = canvas.getContext('2d');
        const hint = $('[data-sig-hint]', form);
        const undoBtn = $('[data-sig-undo]', form);
        const clearBtn = $('[data-sig-clear]', form);
        const fullBtn = $('[data-sig-full]', form);
        const errBox = $('[data-sig-error]', form);
        const saveBtn = $('[data-sig-save]', form);
        const acceptBox = $('[data-sig-accept]', form);
        const acceptWrap = $('[data-sig-accept-wrap]', form);
        const acceptForm = modal ? $('[data-sig-accept-form]', modal) : null;
        let defaults = {};
        try { defaults = JSON.parse(form.dataset.defaults || '{}'); } catch { defaults = {}; }

        // Γραμμές σε κανονικοποιημένες συντεταγμένες (0..1), ώστε να ξανασχεδιάζονται σε οποιοδήποτε μέγεθος
        let strokes = [];
        let current = null;
        let busy = false;

        const role = () => ($('input[name=role]:checked', form) || {}).value || 'customer';
        const css = () => canvas.getBoundingClientRect();

        function size() {
            const r = css();
            if (!r.width) return;
            const dpr = window.devicePixelRatio || 1;
            canvas.width = Math.round(r.width * dpr);
            canvas.height = Math.round(r.height * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            redraw();
        }

        function drawStroke(c, s, w, h, scale) {
            c.lineCap = 'round'; c.lineJoin = 'round'; c.strokeStyle = '#0f172a';
            if (s.length === 1) {
                c.beginPath(); c.arc(s[0][0] * w, s[0][1] * h, 1.6 * scale, 0, Math.PI * 2); c.fillStyle = '#0f172a'; c.fill();
                return;
            }
            for (let i = 1; i < s.length; i++) {
                const [x0, y0, p0] = s[i - 1], [x1, y1, p1] = s[i];
                c.lineWidth = (1.4 + 1.8 * ((p0 + p1) / 2)) * scale;
                c.beginPath(); c.moveTo(x0 * w, y0 * h); c.lineTo(x1 * w, y1 * h); c.stroke();
            }
        }

        function redraw() {
            const r = css();
            ctx.clearRect(0, 0, r.width, r.height);
            strokes.forEach((s) => drawStroke(ctx, s, r.width, r.height, 1));
            const has = strokes.length > 0;
            hint.hidden = has;
            undoBtn.disabled = !has;
            clearBtn.disabled = !has;
        }

        function point(e) {
            const r = css();
            const p = e.pressure && e.pointerType === 'pen' ? e.pressure : 0.5;
            return [Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)), Math.min(1, Math.max(0, (e.clientY - r.top) / r.height)), p];
        }

        canvas.addEventListener('pointerdown', (e) => {
            if (e.button > 0) return;
            canvas.setPointerCapture(e.pointerId);
            current = [point(e)];
            strokes.push(current);
            redraw();
            e.preventDefault();
        });
        canvas.addEventListener('pointermove', (e) => {
            if (!current) return;
            const evs = e.getCoalescedEvents ? e.getCoalescedEvents() : [e];
            evs.forEach((ev) => current.push(point(ev)));
            redraw();
            e.preventDefault();
        });
        ['pointerup', 'pointercancel'].forEach((ev) => canvas.addEventListener(ev, () => { current = null; }));
        canvas.addEventListener('touchmove', (e) => e.preventDefault(), { passive: false });

        undoBtn.addEventListener('click', () => { strokes.pop(); redraw(); });
        clearBtn.addEventListener('click', () => { strokes = []; redraw(); });
        fullBtn.addEventListener('click', () => {
            const on = form.classList.toggle('is-full');
            fullBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            requestAnimationFrame(size);
        });

        // Προσυμπλήρωση ανά ιδιότητα: αλλάζει μόνο πεδία που ο χρήστης δεν έχει πειράξει
        const fields = { name: form.elements.signer_name, title: form.elements.signer_title, email: form.elements.signer_email };
        const filled = {};
        function prefill() {
            const d = defaults[role()] || {};
            Object.entries(fields).forEach(([k, el]) => {
                if (!el) return;
                if (el.value === '' || el.value === filled[k]) { el.value = d[k] || ''; filled[k] = el.value; }
            });
            if (acceptWrap) acceptWrap.hidden = role() !== 'customer';
        }
        $$('input[name=role]', form).forEach((r) => r.addEventListener('change', prefill));

        function reset() {
            strokes = []; current = null;
            form.classList.remove('is-full');
            errBox.hidden = true;
            prefill();
            requestAnimationFrame(size);
        }

        // Το modal ανοίγει από το γενικό data-modal-open: προετοιμασία μόλις γίνει ορατό
        if (modal) {
            new MutationObserver(() => { if (!modal.hidden) reset(); }).observe(modal, { attributes: true, attributeFilter: ['hidden'] });
        }
        window.addEventListener('resize', () => { if (modal && !modal.hidden) size(); });

        function fail(msg, field) {
            errBox.textContent = msg;
            errBox.hidden = false;
            if (field && form.elements[field]) form.elements[field].focus();
        }

        /** Εικόνα PNG με διαφανές φόντο, περικομμένη γύρω από την υπογραφή */
        function exportPng() {
            const r = css();
            const W = 1200, H = Math.max(300, Math.min(1200, Math.round(W * r.height / r.width)));
            let minX = 1, minY = 1, maxX = 0, maxY = 0;
            strokes.forEach((s) => s.forEach(([x, y]) => { minX = Math.min(minX, x); minY = Math.min(minY, y); maxX = Math.max(maxX, x); maxY = Math.max(maxY, y); }));
            const pad = 0.04;
            minX = Math.max(0, minX - pad); minY = Math.max(0, minY - pad); maxX = Math.min(1, maxX + pad); maxY = Math.min(1, maxY + pad);
            const cw = Math.max(120, Math.round((maxX - minX) * W)), ch = Math.max(60, Math.round((maxY - minY) * H));
            const off = document.createElement('canvas');
            off.width = cw; off.height = ch;
            const c = off.getContext('2d');
            c.translate(-minX * W, -minY * H);
            strokes.forEach((s) => drawStroke(c, s, W, H, W / r.width));
            return off.toDataURL('image/png');
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (busy) return;
            errBox.hidden = true;
            if (!fields.name.value.trim()) return fail('Συμπληρώστε το ονοματεπώνυμο του υπογράφοντος.', 'signer_name');
            // Μήκος γραμμής σε pixels οθόνης: αποκλείει την τελεία / το τυχαίο άγγιγμα
            const r = css();
            const ink = strokes.reduce((n, s) => n + s.reduce((m, p, i) => i ? m + Math.hypot((p[0] - s[i - 1][0]) * r.width, (p[1] - s[i - 1][1]) * r.height) : m, 0), 0);
            if (!strokes.length || ink < 40) return fail('Η υπογραφή είναι κενή ή πολύ μικρή. Υπογράψτε στο πλαίσιο.');
            if (!form.elements.consent.checked) return fail('Χρειάζεται η επιβεβαίωση του υπογράφοντος (το τετραγωνάκι πιο πάνω).', 'consent');

            const body = new FormData(form);
            body.set('image', exportPng());
            busy = true; saveBtn.disabled = true;
            try {
                const res = await api(form.dataset.action, { method: 'POST', body });
                toast(res.message || 'Η υπογραφή αποθηκεύτηκε.', 'success');
                if (acceptForm && acceptBox && acceptBox.checked && role() === 'customer') {
                    acceptForm.submit();
                    return;
                }
                location.hash = 'signatures';
                location.reload();
            } catch (err) {
                fail(err.message || 'Η υπογραφή δεν αποθηκεύτηκε.');
                busy = false; saveBtn.disabled = false;
            }
        });
    }

    $$('[data-sig-form]').forEach(init);
})();
