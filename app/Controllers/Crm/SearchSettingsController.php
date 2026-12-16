<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Core\Tenant;
use App\Crm\CustomerSearch;

/**
 * Ρυθμίσεις → Αναζήτηση πελάτη: πού και πώς ψάχνει το πεδίο «Πελάτης» (ανά οργανισμό).
 * GET/POST /crm/search-settings  (crm.customize)
 */
final class SearchSettingsController extends CrmController
{
    public function index(): void
    {
        $options = [];
        foreach (CustomerSearch::LEVELS as $lv => $_) {
            $options[$lv] = CustomerSearch::fieldOptions($lv);
        }
        view('crm/search_settings/index', [
            'title'    => 'Αναζήτηση πελάτη',
            'cfg'      => CustomerSearch::config($this->tid()),
            'defaults' => CustomerSearch::normalize([]),
            'options'  => $options,
            'counts'   => db()->first(
                'SELECT (SELECT COUNT(*) FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL) AS company,
                        (SELECT COUNT(*) FROM crm_branches WHERE tenant_id = ? AND deleted_at IS NULL) AS branch,
                        (SELECT COUNT(*) FROM crm_spaces WHERE tenant_id = ? AND deleted_at IS NULL) AS space,
                        (SELECT COUNT(*) FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL) AS contact',
                array_fill(0, 4, $this->tid())
            ),
        ]);
    }

    public function save(): void
    {
        if (input('reset')) {
            $before = CustomerSearch::config($this->tid());
            Tenant::setSetting('customer_search', null);
            Audit::log('crm.search_settings', 'Επαναφορά αναζήτησης πελάτη στις προεπιλογές', 'tenant', $this->tid(), ['before' => $before]);
            Session::toast('success', 'Η αναζήτηση πελάτη επανήλθε στις προεπιλογές.');
            redirect('/crm/search-settings');
        }

        $post = $_POST;
        $in = [
            'levels'    => [],
            'fields'    => is_array($post['fields'] ?? null) ? $post['fields'] : [],
            'subtitle'  => is_array($post['subtitle'] ?? null) ? $post['subtitle'] : [],
            'match'     => (string) ($post['match'] ?? 'contains'),
            'per_group' => (int) ($post['per_group'] ?? 6),
            'min_chars' => (int) ($post['min_chars'] ?? 2),
        ];
        foreach (CustomerSearch::LEVELS as $lv => $_) {
            $in['levels'][$lv] = !empty($post['levels'][$lv]);
            $in['fields'][$lv] = is_array($in['fields'][$lv] ?? null) ? $in['fields'][$lv] : [];
            $in['subtitle'][$lv] = is_array($in['subtitle'][$lv] ?? null) ? $in['subtitle'][$lv] : [];
        }
        // Σειρά: θέση 1..4 ανά επίπεδο
        $pos = is_array($post['position'] ?? null) ? $post['position'] : [];
        $order = array_keys(CustomerSearch::LEVELS);
        usort($order, static fn ($a, $b) => ((int) ($pos[$a] ?? 9)) <=> ((int) ($pos[$b] ?? 9)));
        $in['order'] = $order;
        foreach (['parents', 'greeklish', 'active', 'mine', 'create'] as $flag) {
            $in[$flag] = !empty($post[$flag]);
        }

        $errors = [];
        if (!array_filter($in['levels'])) {
            $errors[] = 'Ενεργοποιήστε τουλάχιστον ένα επίπεδο αναζήτησης.';
        }
        foreach (CustomerSearch::LEVELS as $lv => $label) {
            if ($in['levels'][$lv] && !$in['fields'][$lv]) {
                $errors[] = "Επιλέξτε τουλάχιστον ένα πεδίο για «{$label}».";
            }
        }
        if ($errors) {
            Session::toast('danger', implode(' ', $errors));
            redirect('/crm/search-settings');
        }

        $before = CustomerSearch::config($this->tid());
        $cfg = CustomerSearch::normalize($in);
        $default = CustomerSearch::normalize([]);
        Tenant::setSetting('customer_search', $cfg == $default ? null : json_encode($cfg, JSON_UNESCAPED_UNICODE));
        $changed = $cfg != $before;
        if ($changed) {
            Audit::log('crm.search_settings', 'Αλλαγή ρυθμίσεων αναζήτησης πελάτη', 'tenant', $this->tid(), ['before' => $before, 'after' => $cfg]);
        }
        Session::toast('success', $changed ? 'Οι ρυθμίσεις αναζήτησης αποθηκεύτηκαν.' : 'Δεν υπήρχαν αλλαγές.');
        redirect('/crm/search-settings');
    }
}
