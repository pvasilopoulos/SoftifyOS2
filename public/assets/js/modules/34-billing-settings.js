/* Ρυθμίσεις τιμολόγησης: ζωντανή προεπισκόπηση αρίθμησης, μεταβλητές προθέματος, καρτέλα επιστροφής */
(function () {
    const form = document.querySelector('[data-bs-form]');
    if (!form) return;

    const pad = form.querySelector('[data-bs-pad]');
    const now = new Date();
    const vars = { '{Y}': String(now.getFullYear()), '{y}': String(now.getFullYear()).slice(2), '{M}': String(now.getMonth() + 1).padStart(2, '0') };
    let lastPrefix = form.querySelector('[data-bs-prefix="quote"]');

    function preview() {
        const digits = Math.max(1, Math.min(8, parseInt(pad.value, 10) || 1));
        form.querySelectorAll('[data-bs-prefix]').forEach((input) => {
            const out = document.querySelector('[data-bs-preview="' + input.dataset.bsPrefix + '"]');
            if (!out) return;
            let prefix = input.value;
            Object.keys(vars).forEach((k) => { prefix = prefix.split(k).join(vars[k]); });
            const text = prefix + String(out.dataset.seq || 1).padStart(digits, '0');
            if (!out.dataset.initial) out.dataset.initial = out.textContent;
            out.textContent = text;
            out.classList.toggle('is-changed', text !== out.dataset.initial);
        });
    }
    form.querySelectorAll('[data-bs-prefix]').forEach((i) => {
        i.addEventListener('input', preview);
        i.addEventListener('focus', () => { lastPrefix = i; });
    });
    pad.addEventListener('input', preview);

    form.querySelectorAll('[data-bs-token]').forEach((b) => b.addEventListener('click', () => {
        const i = lastPrefix;
        const start = i.selectionStart ?? i.value.length;
        const end = i.selectionEnd ?? i.value.length;
        i.value = i.value.slice(0, start) + b.dataset.bsToken + i.value.slice(end);
        i.focus();
        i.setSelectionRange(start + b.dataset.bsToken.length, start + b.dataset.bsToken.length);
        i.dispatchEvent(new Event('input', { bubbles: true }));
    }));

    // Η καρτέλα στην οποία επιστρέφει η αποθήκευση· στα «Δικαιώματα» δεν υπάρχει τίποτα να αποθηκευτεί
    const tabInput = form.querySelector('[data-bs-tab]');
    const actions = form.querySelector('[data-bs-actions]');
    function syncTab() {
        const tab = (location.hash || '#numbering').slice(1);
        if (tabInput) tabInput.value = tab;
        if (actions) actions.classList.toggle('is-hidden', tab === 'permissions');
    }
    window.addEventListener('hashchange', syncTab);
    document.querySelectorAll('[data-tabs] [data-tab]').forEach((b) => b.addEventListener('click', () => setTimeout(syncTab, 0)));
    syncTab();
})();
