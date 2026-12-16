/* =====================================================================
   CRM · Προϊόντα, προσφορές & τιμολόγια
   - Επεξεργαστής γραμμών (προσθήκη/αφαίρεση/αναδιάταξη, προϊόντα, ζωντανά σύνολα)
   - Οι υπολογισμοί γίνονται σε ακέραιους (BigInt) με τους ΙΔΙΟΥΣ κανόνες στρογγυλοποίησης
     με τον server (App\Crm\Billing). Ο server όμως ξαναϋπολογίζει πάντα — εδώ είναι μόνο προεπισκόπηση.
   ===================================================================== */
(() => {
    'use strict';
    const CRM = window.CRM || {};
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const esc = CRM.esc || ((s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));
    const toast = (m, t) => (CRM.toast ? CRM.toast(m, t) : alert(m));

    // ------------------------------------------------------------ αριθμοί
    /** Όπως το parse_decimal() της PHP: "1.234,56" ή "1234.56" → "1234.56" (κανονικοποιημένο string) */
    function normalize(raw) {
        let v = String(raw ?? '').trim();
        if (v === '') return '0';
        if (v.includes(',')) v = v.replace(/[.\s]/g, '').replace(',', '.');
        v = v.replace(/[^0-9.\-]/g, '');
        const m = v.match(/^-?\d*(\.\d*)?/);
        return m && m[0] !== '' && m[0] !== '-' && m[0] !== '.' ? m[0] : '0';
    }
    /** Δεκαδικό string → BigInt κλιμακωμένο σε `dec` δεκαδικά, με στρογγυλοποίηση half-up */
    function scaled(raw, dec) {
        const s = normalize(raw);
        const neg = s.startsWith('-');
        const [int = '0', frac = ''] = s.replace('-', '').split('.');
        const digits = (frac + '0'.repeat(dec + 1)).slice(0, dec + 1);
        let n = BigInt((int || '0') + digits.slice(0, dec));
        if (Number(digits[dec]) >= 5) n += 1n;
        return neg ? -n : n;
    }
    const num = (raw) => Number(normalize(raw)) || 0;
    const divRound = (a, b) => (a >= 0n ? (a + b / 2n) / b : -((-a + b / 2n) / b));
    const fmtMoney = (cents, cur) => {
        const v = Number(cents) / 100;
        try { return new Intl.NumberFormat('el-GR', { style: 'currency', currency: cur || 'EUR' }).format(v); }
        catch (e) { return v.toLocaleString('el-GR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (cur || ''); }
    };
    const fmtInput = (n, dec, trim) => {
        const s = Number(n).toLocaleString('el-GR', { minimumFractionDigits: trim ? 0 : dec, maximumFractionDigits: dec, useGrouping: false });
        return s;
    };
    const rateLabel = (basis) => (Number(basis) / 100).toLocaleString('el-GR', { maximumFractionDigits: 2 });

    /**
     * Υπολογισμός γραμμής σε λεπτά (BigInt) — ίδιοι κανόνες με App\Crm\Billing::line()
     *   gross = round(q·p, 2) · net = round(q·p·(100−d)/100, 2) · vat = round(net·v/100, 2)
     */
    function calcLine(q, p, d, v) {
        const qM = scaled(q, 3);    // ποσότητα × 1000
        const pC = scaled(p, 2);    // τιμή σε λεπτά
        const dB = scaled(d, 2);    // έκπτωση × 100
        const vB = scaled(v, 2);    // ΦΠΑ × 100
        const grossE5 = qM * pC;                         // μονάδες 1e-5
        const gross = divRound(grossE5, 1000n);
        const net = divRound(grossE5 * (10000n - dB), 10000000n);
        const vat = divRound(net * vB, 10000n);
        return { gross, net, vat, total: net + vat, discount: gross - net, vB };
    }

    // ------------------------------------------------------------ εκτύπωση
    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-print]')) { e.preventDefault(); window.print(); }
        const fill = e.target.closest('[data-pay-fill]');
        if (fill) {
            const inp = $('#pay-amount');
            if (inp) { inp.value = fill.dataset.payFill; inp.focus(); }
        }
    });

    // ------------------------------------------------------------ προϊόντα: γρήγορη (απ)ενεργοποίηση
    $$('[data-product-toggle]').forEach((form) => {
        const box = $('input[type=checkbox]', form);
        box?.addEventListener('change', async () => {
            if (!CRM.api) { form.submit(); return; }
            box.disabled = true;
            try {
                const res = await CRM.api(form.action, { method: 'POST', body: new FormData(form) });
                box.checked = !!res.active;
                form.closest('tr')?.classList.toggle('is-inactive', !res.active);
                toast(res.message, 'success');
            } catch (err) {
                box.checked = !box.checked;
                toast(err.message, 'error');
            } finally {
                box.disabled = false;
            }
        });
    });

    // ------------------------------------------------------------ προϊόντα: φόρμα (ΦΠΑ, προεπισκόπηση)
    const pForm = $('[data-product-form]');
    if (pForm) {
        const choice = $('[data-vat-choice]', pForm);
        const customWrap = $('[data-vat-custom]', pForm);
        const custom = $('#vat_custom', pForm);
        const price = $('[data-price-input]', pForm);
        const cost = $('[data-cost-input]', pForm);
        const cur = pForm.dataset.currency || 'EUR';
        const update = () => {
            customWrap.hidden = choice.value !== 'custom';
            const vat = choice.value === 'custom' ? num(custom.value) : Number(choice.value);
            const p = num(price.value);
            const r = calcLine('1', normalize(price.value), '0', String(vat));
            $('[data-pv-gross]', pForm).textContent = price.value.trim() ? fmtMoney(r.total, cur) : '—';
            const c = cost.value.trim() === '' ? null : num(cost.value);
            const mEl = $('[data-pv-margin]', pForm);
            if (c === null || p <= 0) { mEl.textContent = '—'; mEl.className = ''; }
            else {
                const m = ((p - c) / p) * 100;
                mEl.textContent = m.toLocaleString('el-GR', { maximumFractionDigits: 1 }) + '%';
                mEl.className = m < 0 ? 'text-danger' : (m < 20 ? 'text-warning' : 'text-success');
            }
        };
        [choice, custom, price, cost].forEach((el) => el && el.addEventListener('input', update));
        choice.addEventListener('change', () => { update(); if (choice.value === 'custom') custom.focus(); });
        update();
    }

    // ------------------------------------------------------------ έγγραφο: επεξεργαστής γραμμών
    const form = $('[data-doc-form]');
    if (!form) return;

    const body = $('[data-items-body]', form);
    const tpl = $('#li-template');
    const currencySel = $('[data-currency-select]', form);
    let seq = 0;
    const currency = () => currencySel?.value || form.dataset.currency || 'EUR';
    const rows = () => $$('[data-item-row]', body);
    const field = (row, name) => $(`[data-li="${name}"]`, row);

    function autogrow(ta) {
        ta.style.height = 'auto';
        ta.style.height = Math.max(38, ta.scrollHeight + 2) + 'px';
    }

    function recalc() {
        const cur = currency();
        let sub = 0n, disc = 0n, vat = 0n, tot = 0n, count = 0;
        const byRate = new Map();
        rows().forEach((row) => {
            const r = calcLine(field(row, 'quantity').value || '1', field(row, 'unit_price').value, field(row, 'discount_pct').value, field(row, 'vat_rate').value);
            const hasContent = field(row, 'description').value.trim() !== '' || r.gross !== 0n || $('[data-lookup-value]', row)?.value;
            $('[data-li-total]', row).textContent = fmtMoney(r.total, cur);
            $('[data-li-net]', row).textContent = r.discount > 0n ? `καθαρό ${fmtMoney(r.net, cur)} (−${fmtMoney(r.discount, cur)})` : `καθαρό ${fmtMoney(r.net, cur)}`;
            if (!hasContent) return;
            count++;
            sub += r.gross; disc += r.discount; vat += r.vat; tot += r.total;
            const k = r.vB.toString();
            const acc = byRate.get(k) || { net: 0n, vat: 0n };
            acc.net += r.net; acc.vat += r.vat;
            byRate.set(k, acc);
        });
        const set = (key, text) => $$(`[data-t="${key}"]`, form).forEach((el) => { el.textContent = text; });
        set('subtotal', fmtMoney(sub, cur));
        set('discount', '−' + fmtMoney(disc, cur));
        set('net', fmtMoney(sub - disc, cur));
        set('vat', fmtMoney(vat, cur));
        set('total', fmtMoney(tot, cur));
        set('count', String(count));
        const vatRows = $('[data-t="vat-rows"]', form);
        if (vatRows) {
            vatRows.innerHTML = [...byRate.entries()]
                .sort((a, b) => Number(b[0]) - Number(a[0]))
                .map(([k, x]) => `<dt>ΦΠΑ ${esc(rateLabel(k))}% <small class="muted">επί ${esc(fmtMoney(x.net, cur))}</small></dt><dd class="money">${esc(fmtMoney(x.vat, cur))}</dd>`)
                .join('');
        }
        syncMoveButtons();
    }

    function syncMoveButtons() {
        const all = rows();
        all.forEach((row, i) => {
            $('[data-li-up]', row).disabled = i === 0;
            $('[data-li-down]', row).disabled = i === all.length - 1;
        });
    }

    function initRow(row) {
        $$('[data-lookup]', row).forEach((b) => CRM.initLookup && CRM.initLookup(b));
        $$('[data-autogrow]', row).forEach(autogrow);
    }

    function addRow(after = null, focus = 'description') {
        const key = 'n' + (++seq) + Date.now().toString(36);
        const t = document.createElement('template');
        t.innerHTML = tpl.innerHTML.replace(/__KEY__/g, key).trim();
        const row = t.content.firstElementChild;
        // ΦΠΑ: ίδιος με την τελευταία γραμμή (συνήθως ίδιος συντελεστής)
        const last = after || rows().at(-1);
        if (last) {
            setVat(row, field(last, 'vat_rate').value);
            const unit = field(last, 'unit').value;
            if (unit) field(row, 'unit').value = unit;
        }
        if (after) after.after(row); else body.appendChild(row);
        initRow(row);
        row.classList.add('flash');
        recalc();
        const target = focus === 'product' ? $('[data-lookup-input]', row) : field(row, focus);
        target?.focus();
        return row;
    }

    function setVat(row, value) {
        const sel = field(row, 'vat_rate');
        const v = Number(normalize(value));
        let opt = Array.from(sel.options).find((o) => Number(o.value) === v);
        if (!opt) {
            opt = new Option(rateLabel(Math.round(v * 100)) + '%', v.toFixed(2));
            sel.add(opt);
        }
        sel.value = opt.value;
    }

    // Αρχικοποίηση υπαρχουσών γραμμών
    rows().forEach((row) => $$('[data-autogrow]', row).forEach(autogrow));
    recalc();

    // Ζωντανός υπολογισμός
    form.addEventListener('input', (e) => {
        if (e.target.matches('[data-autogrow]')) autogrow(e.target);
        if (e.target.closest('[data-item-row]')) recalc();
    });
    form.addEventListener('change', (e) => {
        if (e.target.closest('[data-item-row]') || e.target === currencySel) recalc();
    });

    // Κανονικοποίηση μορφής αριθμών στο blur (ελληνική υποδιαστολή, χωρίς διαχωριστικό χιλιάδων)
    form.addEventListener('focusout', (e) => {
        const inp = e.target;
        if (!inp.matches('[data-li][data-dec]') || inp.value.trim() === '') return;
        const dec = Number(inp.dataset.dec);
        const n = Number(scaled(inp.value, dec)) / 10 ** dec;
        inp.value = inp.dataset.li === 'unit_price' ? fmtInput(n, 2, false) : fmtInput(n, dec, true);
        recalc();
    });

    // Enter σε πεδίο γραμμής → νέα γραμμή (αντί για υποβολή)
    form.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.shiftKey) return;
        const inp = e.target;
        if (inp.matches('[data-item-row] input[data-li]')) {
            e.preventDefault();
            addRow(inp.closest('[data-item-row]'));
        }
    });

    // Κουμπιά γραμμών
    form.addEventListener('click', (e) => {
        const btn = e.target.closest('button');
        if (!btn) return;
        if (btn.matches('[data-li-add]')) { addRow(); return; }
        if (btn.matches('[data-li-add-product]')) { addRow(null, 'product'); return; }
        const row = btn.closest('[data-item-row]');
        if (!row) return;
        if (btn.matches('[data-li-remove]')) {
            if (rows().length === 1) {
                // τελευταία γραμμή: καθαρισμός αντί για διαγραφή
                $$('input:not([type=hidden]), textarea', row).forEach((i) => { if (!i.matches('[data-li="quantity"], [data-li="unit"], [data-li="discount_pct"]')) i.value = ''; });
                const lk = $('[data-lookup]', row);
                if (lk && lk.lookupSet) lk.lookupSet(null);
                field(row, 'quantity').value = '1';
                field(row, 'discount_pct').value = '0';
            } else {
                const next = row.nextElementSibling || row.previousElementSibling;
                row.remove();
                $('[data-li="description"]', next)?.focus();
            }
            recalc();
        } else if (btn.matches('[data-li-up]') && row.previousElementSibling) {
            row.previousElementSibling.before(row);
            recalc();
            btn.focus();
        } else if (btn.matches('[data-li-down]') && row.nextElementSibling) {
            row.nextElementSibling.after(row);
            recalc();
            btn.focus();
        }
    });

    // Επιλογή προϊόντος → συμπλήρωση γραμμής
    form.addEventListener('lookup:change', (e) => {
        const box = e.target.closest('[data-lookup]');
        const row = box?.closest('[data-item-row]');
        if (row) {
            const it = e.detail;
            if (!it) { recalc(); return; }
            const desc = field(row, 'description');
            desc.value = (it.description ? `${it.label}\n${it.description}` : it.label).slice(0, 500);
            autogrow(desc);
            if (it.unit) field(row, 'unit').value = it.unit;
            field(row, 'unit_price').value = fmtInput(Number(it.price) || 0, 2, false);
            setVat(row, String(it.vat_rate ?? 24));
            const qty = field(row, 'quantity');
            if (!qty.value.trim()) qty.value = '1';
            recalc();
            qty.focus();
            qty.select();
            return;
        }
        // Επαφή → συμπλήρωση εταιρείας αν είναι κενή
        if (box && $('[data-lookup-value]', box)?.name === 'contact_id' && e.detail?.company_id) {
            const coBox = $('#company_id', form)?.closest('[data-lookup]');
            if (coBox && !$('#company_id', form).value && coBox.lookupSet) {
                coBox.lookupSet({ id: e.detail.company_id, label: e.detail.company || '' });
            }
        }
        // Αλλαγή εταιρείας → η επαφή πρέπει να ανήκει σε αυτή (καθαρισμός αν άλλαξε)
        if (box && $('[data-lookup-value]', box)?.name === 'company_id') {
            const ctBox = $('#contact_id', form)?.closest('[data-lookup]');
            if (ctBox && ctBox.dataset.companyFor && ctBox.dataset.companyFor !== String(e.detail?.id || '') && $('#contact_id', form).value && ctBox.lookupSet) {
                ctBox.lookupSet(null);
            }
        }
        if (box && $('[data-lookup-value]', box)?.name === 'contact_id') {
            box.dataset.companyFor = String(e.detail?.company_id || '');
        }
    });

    // Drag & drop αναδιάταξη (με τη λαβή)
    let dragging = null;
    body.addEventListener('dragstart', (e) => {
        const handle = e.target.closest('[data-drag-handle]');
        if (!handle) { e.preventDefault(); return; }
        dragging = handle.closest('[data-item-row]');
        dragging.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', dragging.dataset.key || ''); e.dataTransfer.setDragImage(dragging, 20, 20); } catch (err) { /* ignore */ }
    });
    const clearDrop = () => rows().forEach((r) => r.classList.remove('drop-before', 'drop-after'));
    body.addEventListener('dragover', (e) => {
        if (!dragging) return;
        const row = e.target.closest('[data-item-row]');
        if (!row || row === dragging) return;
        e.preventDefault();
        const rect = row.getBoundingClientRect();
        const before = e.clientY < rect.top + rect.height / 2;
        clearDrop();
        row.classList.add(before ? 'drop-before' : 'drop-after');
    });
    body.addEventListener('drop', (e) => {
        if (!dragging) return;
        e.preventDefault();
        const row = e.target.closest('[data-item-row]');
        if (row && row !== dragging) {
            if (row.classList.contains('drop-before')) row.before(dragging); else row.after(dragging);
        }
        clearDrop();
        recalc();
    });
    body.addEventListener('dragend', () => {
        dragging?.classList.remove('is-dragging');
        dragging = null;
        clearDrop();
    });

    // Γρήγορη ημερομηνία λήξης / ισχύος
    $$('[data-quick-days] [data-days]', form).forEach((b) => b.addEventListener('click', () => {
        const issue = $('#issue_date', form).value;
        const base = issue ? new Date(issue + 'T00:00:00') : new Date();
        base.setDate(base.getDate() + Number(b.dataset.days));
        const pad = (n) => String(n).padStart(2, '0');
        $('#due_date', form).value = `${base.getFullYear()}-${pad(base.getMonth() + 1)}-${pad(base.getDate())}`;
    }));

    // Έλεγχος πριν την υποβολή (ο server ελέγχει ξανά)
    form.addEventListener('submit', (e) => {
        const filled = rows().filter((row) => field(row, 'description').value.trim() !== '' || $('[data-lookup-value]', row)?.value);
        if (!filled.length) {
            e.preventDefault();
            toast('Προσθέστε τουλάχιστον μία γραμμή με περιγραφή.', 'error');
            field(rows()[0], 'description')?.focus();
            return;
        }
        const bad = rows().find((row) => {
            const hasPrice = num(field(row, 'unit_price').value) !== 0;
            return hasPrice && field(row, 'description').value.trim() === '' && !$('[data-lookup-value]', row)?.value;
        });
        if (bad) {
            e.preventDefault();
            toast('Κάθε γραμμή με τιμή χρειάζεται περιγραφή.', 'error');
            field(bad, 'description').focus();
            return;
        }
        if (!$('#issue_date', form).value) {
            e.preventDefault();
            toast('Η ημερομηνία έκδοσης είναι υποχρεωτική.', 'error');
            $('#issue_date', form).focus();
        }
    });
})();
