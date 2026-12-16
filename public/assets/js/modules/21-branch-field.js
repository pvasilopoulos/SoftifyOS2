/*
 * Πεδίο «Υποκατάστημα» (branch_field() στο PHP): προσφορές, τιμολόγια, ευκαιρίες, δραστηριότητες.
 * - Αλλαγή πελάτη → φορτώνονται τα υποκαταστήματά του.
 * - Επιλογή υποκαταστήματος ή χώρου από την αναζήτηση πελάτη → το υποκατάστημα επιλέγεται αυτόματα.
 * - Φόρμες που καθαρίζουν / ξαναγεμίζουν (π.χ. modal δραστηριότητας): event 'branch:reset' στο select.
 */
(function () {
    'use strict';
    if (!window.CRM) return;
    var esc = CRM.esc;

    function init(select) {
        if (select.dataset.branchReady) return;
        select.dataset.branchReady = '1';
        var scope = select.closest('form') || document;
        var companyInput = scope.querySelector(select.dataset.companyInput || '#company_id');
        var companyBox = companyInput && companyInput.closest('[data-lookup]');
        if (!companyBox) return;
        var seq = 0;
        var lastCompany = companyInput.value;

        function setOptions(html, enabled) {
            select.innerHTML = html;
            select.disabled = !enabled;
        }

        async function load(companyId, preselect) {
            var my = ++seq;
            if (!companyId) {
                setOptions('<option value="">Επιλέξτε πρώτα πελάτη</option>', false);
                return;
            }
            setOptions('<option value="">Φόρτωση…</option>', false);
            try {
                var res = await CRM.api(select.dataset.branchesUrl.replace('__ID__', encodeURIComponent(companyId)));
                if (my !== seq) return;
                var list = res.data || [];
                if (!list.length) {
                    setOptions('<option value="">Ο πελάτης δεν έχει υποκαταστήματα</option>', false);
                    return;
                }
                setOptions('<option value="">— Χωρίς υποκατάστημα —</option>' + list.map(function (b) {
                    var label = b.name + (b.city ? ' · ' + b.city : '') + (+b.is_headquarters ? ' (κεντρικό)' : '');
                    return '<option value="' + (+b.id) + '"' + (String(b.id) === String(preselect || '') ? ' selected' : '') + '>' + esc(label) + '</option>';
                }).join(''), true);
            } catch (e) {
                if (my === seq) setOptions('<option value="">Δεν φορτώθηκαν τα υποκαταστήματα</option>', false);
            }
        }

        companyBox.addEventListener('lookup:change', function (e) {
            var it = e.detail;
            var cid = it ? String(it.company_id || it.id || '') : '';
            var bid = it && it.branch_id ? it.branch_id : '';
            if (cid === lastCompany && !bid) return;
            lastCompany = cid;
            load(cid, bid);
        });
        select.addEventListener('branch:reset', function () {
            lastCompany = companyInput.value;
            load(companyInput.value, '');
        });
    }

    document.querySelectorAll('[data-branch-select]').forEach(init);
    window.CRM.initBranchField = init;
})();
