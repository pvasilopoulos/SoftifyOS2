<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Gate;
use App\Core\Session;
use App\Core\Tenant;
use App\Crm\BillingSettings;
use App\Crm\CustomFields;
use App\Crm\Sequence;

/**
 * Ρυθμίσεις τιμολόγησης (/crm/billing/settings): αρίθμηση, προεπιλογές, κείμενα, ΦΠΑ & μονάδες,
 * τρόποι πληρωμής, κανόνες, δικά σας πεδία και επισκόπηση δικαιωμάτων ανά ρόλο.
 */
final class BillingSettingsController extends CrmController
{
    private const TABS = ['numbering', 'defaults', 'texts', 'vat', 'payments', 'rules', 'fields', 'permissions'];

    public function index(): void
    {
        view('crm/billing/settings', [
            'title'    => 'Ρυθμίσεις τιμολόγησης',
            's'        => BillingSettings::all(),
            'vatRates' => BillingSettings::vatRates(),
            'units'    => BillingSettings::units(),
            'methods'  => BillingSettings::paymentMethods(),
            'next'     => ['quote' => Sequence::peek('quote'), 'invoice' => Sequence::peek('invoice')],
            'seq'      => [
                'quote'   => 1 + (int) db()->value('SELECT value FROM crm_sequences WHERE tenant_id = ? AND name = ? AND year = ?', [$this->tid(), 'quote', (int) date('Y')]),
                'invoice' => 1 + (int) db()->value('SELECT value FROM crm_sequences WHERE tenant_id = ? AND name = ? AND year = ?', [$this->tid(), 'invoice', (int) date('Y')]),
            ],
            'usage'    => db()->first(
                "SELECT SUM(type = 'quote') AS quotes, SUM(type = 'invoice') AS invoices,
                        SUM(type = 'quote' AND status = 'draft') AS quote_drafts, SUM(type = 'invoice' AND status = 'draft') AS invoice_drafts
                 FROM crm_documents WHERE tenant_id = ? AND deleted_at IS NULL",
                [$this->tid()]
            ) ?? [],
            'cf'       => ['quote' => CustomFields::fields('quote', false), 'invoice' => CustomFields::fields('invoice', false)],
            'matrix'   => $this->matrix(),
            'currency' => (string) tenant_setting('currency', 'EUR'),
        ]);
    }

    public function save(): void
    {
        $post = $_POST;
        foreach (BillingSettings::FLAGS as $f) {
            $post[$f] = !empty($post[$f]) ? '1' : '0';
        }
        $post['max_discount_pct'] = str_replace(',', '.', (string) ($post['max_discount_pct'] ?? '0')) ?: '0';
        $post['default_vat'] = str_replace(',', '.', (string) ($post['default_vat'] ?? ''));

        // Λίστες: μία τιμή ανά γραμμή
        $vat = [];
        foreach (BillingSettings::parseLines((string) ($post['vat_rates_text'] ?? ''), 8) as $r) {
            $r = rtrim(str_replace(['%', ','], ['', '.'], $r));
            if (!is_numeric($r) || (float) $r < 0 || (float) $r > 100) {
                $this->back("Μη έγκυρος συντελεστής ΦΠΑ: «{$r}».", 'vat');
            }
            $r = (string) (float) $r;
            if (!in_array($r, $vat, true)) {
                $vat[] = $r;
            }
        }
        if (!$vat) {
            $this->back('Ορίστε τουλάχιστον έναν συντελεστή ΦΠΑ.', 'vat');
        }
        rsort($vat, SORT_NUMERIC);
        $units = BillingSettings::parseLines((string) ($post['units_text'] ?? ''), 20);
        $methods = BillingSettings::parseLines((string) ($post['methods_text'] ?? ''), 50);
        if (!$methods) {
            $this->back('Ορίστε τουλάχιστον έναν τρόπο πληρωμής.', 'payments');
        }
        // Λίστες ίσες με τις προεπιλογές αποθηκεύονται κενές (ακολουθούν τις προεπιλογές)
        $asJson = static fn (array $list, array $default) => $list === $default ? '' : json_encode($list, JSON_UNESCAPED_UNICODE);
        $post['vat_rates'] = $asJson($vat, BillingSettings::DEFAULT_VAT_RATES);
        $post['units'] = $asJson($units ?: BillingSettings::DEFAULT_UNITS, BillingSettings::DEFAULT_UNITS);
        $post['payment_methods'] = $asJson($methods, BillingSettings::DEFAULT_METHODS);
        foreach (['quote_notes', 'invoice_notes', 'quote_terms', 'invoice_terms', 'document_terms'] as $k) {
            $post[$k] = str_replace("\r\n", "\n", (string) ($post[$k] ?? ''));
        }
        if (!in_array((string) (float) $post['default_vat'], $vat, true)) {
            $this->back('Ο προεπιλεγμένος ΦΠΑ πρέπει να είναι ένας από τους συντελεστές.', 'defaults');
        }
        $post['default_vat'] = (string) (float) $post['default_vat'];

        $rules = array_map(static fn ($f) => $f[1], BillingSettings::FIELDS);
        $data = $this->validate($rules, $post);

        $changes = [];
        foreach (array_keys(BillingSettings::FIELDS) as $k) {
            $new = $data[$k] === null ? '' : (string) $data[$k];
            $old = BillingSettings::get($k);
            if ($old !== $new) {
                $changes[$k] = ['from' => $old, 'to' => $new];
                Tenant::setSetting($k, $new);
            }
        }
        if ($changes) {
            Audit::log('crm.billing_settings', 'Αλλαγή ρυθμίσεων τιμολόγησης', 'tenant', Tenant::id(), ['changes' => $changes]);
        }
        Session::toast('success', $changes ? 'Οι ρυθμίσεις τιμολόγησης αποθηκεύτηκαν (' . count($changes) . ' αλλαγ' . (count($changes) === 1 ? 'ή' : 'ές') . ').' : 'Δεν υπήρχαν αλλαγές.');
        redirect('/crm/billing/settings#' . $this->tab());
    }

    /** Ρόλοι οργανισμού × δικαιώματα τιμολόγησης (με wildcards και κληρονομιά ρόλων) */
    private function matrix(): array
    {
        $roles = db()->all("SELECT id, name, label, color, level FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label");
        $grants = [];
        foreach (db()->all(
            "SELECT rp.role_id, p.name FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id WHERE r.scope IN ('tenant', 'global')"
        ) as $g) {
            $grants[(int) $g['role_id']][] = $g['name'];
        }
        $labels = array_column(db()->all("SELECT name, label, description FROM permissions WHERE module = 'billing'"), null, 'name');
        $out = ['roles' => $roles, 'groups' => [], 'labels' => $labels];
        foreach (BillingSettings::PERMISSIONS as $group => $perms) {
            foreach ($perms as $p) {
                foreach ($roles as $r) {
                    $has = false;
                    foreach (Gate::roleChain((int) $r['id']) as $chainRole) {
                        $rid = (int) $chainRole['id'];
                        foreach ($grants[(int) $rid] ?? [] as $pattern) {
                            if (Gate::matches($pattern, $p)) {
                                $has = true;
                                break 2;
                            }
                        }
                    }
                    $out['groups'][$group][$p][(int) $r['id']] = $has;
                }
            }
        }
        return $out;
    }

    private function tab(): string
    {
        $t = (string) ($_POST['_tab'] ?? '');
        return in_array($t, self::TABS, true) ? $t : 'numbering';
    }

    private function back(string $msg, string $tab): never
    {
        Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
        Session::toast('error', $msg);
        redirect('/crm/billing/settings#' . $tab);
    }
}
