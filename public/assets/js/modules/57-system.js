/* Ρυθμίσεις email: εμφάνιση πεδίων ανά τρόπο αποστολής, προτεινόμενη θύρα ανά κρυπτογράφηση */
(() => {
    const form = document.querySelector('[data-mail-form]');
    if (!form) return;
    const sync = () => {
        const d = form.querySelector('[data-mail-driver]:checked')?.value || 'off';
        form.querySelectorAll('[data-mail-show]').forEach((el) => {
            el.hidden = !el.dataset.mailShow.split(',').includes(d);
        });
    };
    form.addEventListener('change', (e) => {
        if (e.target.matches('[data-mail-driver]')) sync();
        if (e.target.matches('[data-mail-enc]')) {
            const port = form.querySelector('#smtp_port');
            const map = { tls: '587', ssl: '465', none: '25' };
            if (port && (!port.value || Object.values(map).includes(port.value))) port.value = map[e.target.value] || port.value;
        }
    });
    sync();
})();
