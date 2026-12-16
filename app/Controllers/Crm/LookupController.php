<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Crm\CustomerSearch;

/**
 * JSON αναζήτηση για τα comboboxes (data-lookup="contacts|companies|deals|products").
 * GET /crm/lookup/{type}?q=...&company_id=...
 */
final class LookupController extends CrmController
{
    public function search(string $type): void
    {
        $q = trim((string) input('q', ''));
        $like = '%' . addcslashes($q, '%_') . '%';
        $tid = $this->tid();
        $out = [];

        switch ($type) {
            case 'contacts':
                if (!can('crm.contacts.view')) {
                    abort(403);
                }
                [$s, $p] = $this->scope('c.owner_id');
                $extra = '';
                $params = [$tid, ...$p, $like, $like];
                if ($co = (int) input('company_id', 0)) {
                    $extra = ' AND c.company_id = ?';
                    $params[] = $co;
                }
                foreach (db()->all(
                    "SELECT c.id, TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS label, c.email, c.company_id, co.name AS company
                     FROM crm_contacts c LEFT JOIN crm_companies co ON co.id = c.company_id AND co.deleted_at IS NULL
                     WHERE c.tenant_id = ? AND c.deleted_at IS NULL AND {$s}
                       AND (CONCAT_WS(' ', c.first_name, c.last_name) LIKE ? OR c.email LIKE ?){$extra}
                     ORDER BY c.first_name LIMIT 15",
                    $params
                ) as $r) {
                    $out[] = ['id' => (int) $r['id'], 'label' => $r['label'], 'sub' => trim(($r['company'] ?? '') . ($r['email'] ? ' · ' . $r['email'] : ''), ' ·'), 'company_id' => $r['company_id'] ? (int) $r['company_id'] : null, 'company' => $r['company']];
                }
                break;

            case 'companies':
                // Προηγμένη αναζήτηση πελάτη: πελάτες, υποκαταστήματα, χώροι (ρυθμίσεις: /crm/search-settings)
                if (!can('crm.companies.view')) {
                    abort(403);
                }
                $cfg = CustomerSearch::config($tid);
                $groups = CustomerSearch::search($tid, $q, fn (string $col) => $this->scope($col), \App\Core\Auth::id(), $cfg);
                foreach ($groups as $g) {
                    foreach ($g['items'] as $it) {
                        $out[] = $it + ['group' => $g['label']];
                    }
                }
                json([
                    'data'   => $out,
                    'min'    => $cfg['min_chars'],
                    'create' => $cfg['create'] && can('crm.companies.create') ? url('/crm/companies/create') : null,
                ]);

            case 'deals':
                if (!can('crm.deals.view')) {
                    abort(403);
                }
                [$s, $p] = $this->scope('d.owner_id');
                foreach (db()->all(
                    "SELECT d.id, d.title, d.amount, d.currency, d.company_id, d.contact_id, co.name AS company FROM crm_deals d LEFT JOIN crm_companies co ON co.id = d.company_id AND co.deleted_at IS NULL
                     WHERE d.tenant_id = ? AND d.deleted_at IS NULL AND {$s} AND d.title LIKE ? ORDER BY d.status = 'open' DESC, d.created_at DESC LIMIT 15",
                    [$tid, ...$p, $like]
                ) as $r) {
                    $out[] = ['id' => (int) $r['id'], 'label' => $r['title'], 'sub' => trim(($r['company'] ?? '') . ' · ' . money($r['amount'], $r['currency']), ' ·'), 'company_id' => $r['company_id'] ? (int) $r['company_id'] : null, 'contact_id' => $r['contact_id'] ? (int) $r['contact_id'] : null];
                }
                break;

            case 'products':
                if (!can_any(['crm.products.view', 'crm.quotes.create', 'crm.invoices.create'])) {
                    abort(403);
                }
                foreach (db()->all(
                    'SELECT id, sku, name, description, unit, price, vat_rate FROM crm_products WHERE tenant_id = ? AND active = 1 AND (name LIKE ? OR sku LIKE ?) ORDER BY name LIMIT 20',
                    [$tid, $like, $like]
                ) as $r) {
                    $out[] = ['id' => (int) $r['id'], 'label' => $r['name'], 'sub' => trim(($r['sku'] ? $r['sku'] . ' · ' : '') . money($r['price'])), 'price' => (float) $r['price'], 'vat_rate' => (float) $r['vat_rate'], 'unit' => $r['unit'], 'description' => $r['description']];
                }
                break;

            default:
                abort(404);
        }
        json(['data' => $out]);
    }
}
