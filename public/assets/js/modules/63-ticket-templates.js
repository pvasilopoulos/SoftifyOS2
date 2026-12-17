/* «Ποιο πρότυπο φεύγει»: χρώμα κελιού ανά τιμή και φίλτρο «Μόνο γραμμές με ανάθεση» */
(() => {
    const paint = (sel) => {
        sel.classList.remove('is-set', 'is-none', 'is-inherit');
        sel.classList.add(sel.value === '' ? 'is-inherit' : (sel.value === 'none' ? 'is-none' : 'is-set'));
        const tr = sel.closest('tr');
        if (tr && !tr.classList.contains('tkt-group')) {
            const any = [...tr.querySelectorAll('[data-tkt-cell]')].some((s) => s.value !== '');
            tr.classList.toggle('has-set', any);
            tr.classList.toggle('is-empty', !any);
        }
    };
    document.addEventListener('change', (e) => {
        const sel = e.target.closest?.('[data-tkt-cell]');
        if (sel) paint(sel);
        const only = e.target.closest?.('[data-tkt-only-set]');
        if (only) only.closest('form')?.classList.toggle('only-set', only.checked);
    });
})();
