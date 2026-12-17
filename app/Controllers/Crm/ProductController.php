<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\Billing;

/**
 * Τιμοκατάλογος προϊόντων / υπηρεσιών του οργανισμού.
 * Προβολή: crm.products.view · Διαχείριση: crm.products.manage
 */
final class ProductController extends CrmController
{
    private const FIELDS = ['sku', 'name', 'description', 'type', 'unit', 'price', 'cost', 'vat_rate', 'active'];

    private const SORTS = [
        'sku'     => 'p.sku',
        'name'    => 'p.name',
        'type'    => 'p.type',
        'price'   => 'p.price',
        'vat'     => 'p.vat_rate',
        'cost'    => 'p.cost',
        'margin'  => 'margin',
        'created' => 'p.created_at',
    ];

    public static function types(): array
    {
        return [
            'product'      => ['Προϊόν', '#6366f1', 'package'],
            'service'      => ['Υπηρεσία', '#0ea5e9', 'briefcase'],
            'subscription' => ['Συνδρομή', '#8b5cf6', 'refresh'],
        ];
    }

    private function query(bool $withType = true): array
    {
        $where = ['p.tenant_id = ?'];
        $params = [$this->tid()];

        if (($q = trim((string) input('q', ''))) !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($withType && array_key_exists($type = (string) input('type', ''), self::types())) {
            $where[] = 'p.type = ?';
            $params[] = $type;
        }
        $active = (string) input('active', '1');
        if ($active === '1' || $active === '0') {
            $where[] = 'p.active = ?';
            $params[] = (int) $active;
        }
        return ['FROM crm_products p WHERE ' . implode(' AND ', $where), $params];
    }

    public function index(): void
    {
        [$from, $params] = $this->query();
        $sort = self::SORTS[input('sort', '')] ?? 'p.name';
        $dir = input('dir') === 'desc' ? 'DESC' : 'ASC';
        if (!input('sort')) {
            $dir = 'ASC';
        }

        $page = $this->paginate(
            $from,
            $params,
            'p.*, CASE WHEN p.cost IS NOT NULL AND p.price > 0 THEN (p.price - p.cost) / p.price * 100 END AS margin,
             (SELECT COUNT(*) FROM crm_document_items di JOIN crm_documents d ON d.id = di.document_id
               WHERE di.product_id = p.id AND d.tenant_id = p.tenant_id AND d.deleted_at IS NULL) AS usage_count',
            "{$sort} {$dir}, p.id DESC",
            (int) input('per_page', 25)
        );

        [$cFrom, $cParams] = $this->query(false);
        $counts = ['' => 0];
        foreach (db()->all("SELECT p.type, COUNT(*) n {$cFrom} GROUP BY p.type", $cParams) as $r) {
            $counts[$r['type']] = (int) $r['n'];
            $counts[''] += (int) $r['n'];
        }
        $stats = db()->first(
            'SELECT COUNT(*) total, SUM(active = 1) active, AVG(CASE WHEN active = 1 AND cost IS NOT NULL AND price > 0 THEN (price - cost) / price * 100 END) avg_margin
             FROM crm_products WHERE tenant_id = ?',
            [$this->tid()]
        );

        view('crm/products/index', [
            'title'  => ['product' => 'Προϊόντα', 'service' => 'Υπηρεσίες', 'subscription' => 'Συνδρομές'][(string) input('type', '')] ?? 'Προϊόντα & υπηρεσίες',
            'page'   => $page,
            'counts' => $counts,
            'stats'  => $stats,
            'types'  => self::types(),
        ]);
    }

    public function create(): void
    {
        view('crm/products/form', [
            'title'   => 'Νέο προϊόν / υπηρεσία',
            'product' => ['type' => array_key_exists($t = (string) input('type', ''), self::types()) ? $t : 'service', 'unit' => 'τεμ.', 'vat_rate' => tenant_setting('default_vat', '24'), 'active' => 1],
            'types'   => self::types(),
        ]);
    }

    public function store(): void
    {
        $data = $this->validated();
        $data['tenant_id'] = $this->tid();
        $data['created_at'] = now();
        $id = db()->insert('crm_products', $data);
        Audit::log('crm.product_created', "Νέο προϊόν: {$data['name']}", 'product', $id);
        Session::toast('success', 'Το προϊόν δημιουργήθηκε.');
        redirect(input('_next') === 'new' ? '/crm/products/create' : '/crm/products');
    }

    public function edit(string $id): void
    {
        $p = $this->find((int) $id);
        view('crm/products/form', [
            'title'   => 'Επεξεργασία προϊόντος',
            'product' => $p,
            'types'   => self::types(),
            'usage'   => $this->usage((int) $p['id']),
        ]);
    }

    public function update(string $id): void
    {
        $before = $this->find((int) $id);
        $data = $this->validated();
        db()->update('crm_products', $data, 'id = ? AND tenant_id = ?', [$before['id'], $this->tid()]);
        $changes = Audit::diff($before, $data, self::FIELDS);
        if ($changes) {
            Audit::log('crm.product_updated', "Ενημέρωση προϊόντος: {$data['name']}", 'product', $before['id'], ['changes' => $changes]);
        }
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect('/crm/products');
    }

    /** Γρήγορη ενεργοποίηση / απενεργοποίηση (AJAX ή κανονική φόρμα) */
    public function toggle(string $id): void
    {
        $p = $this->find((int) $id);
        $active = $p['active'] ? 0 : 1;
        db()->update('crm_products', ['active' => $active], 'id = ? AND tenant_id = ?', [$p['id'], $this->tid()]);
        $msg = $active ? "Το «{$p['name']}» ενεργοποιήθηκε." : "Το «{$p['name']}» απενεργοποιήθηκε.";
        Audit::log('crm.product_updated', $msg, 'product', $p['id'], ['changes' => ['active' => ['from' => $p['active'], 'to' => $active]]]);
        if (is_ajax()) {
            json(['active' => (bool) $active, 'message' => $msg]);
        }
        Session::toast('success', $msg);
        back();
    }

    /** Διαγραφή: αν χρησιμοποιείται σε έγγραφα → απενεργοποίηση, αλλιώς οριστική διαγραφή */
    public function destroy(string $id): void
    {
        $p = $this->find((int) $id);
        if ($this->usage((int) $p['id']) > 0) {
            db()->update('crm_products', ['active' => 0], 'id = ? AND tenant_id = ?', [$p['id'], $this->tid()]);
            Audit::log('crm.product_deactivated', "Απενεργοποίηση προϊόντος (χρησιμοποιείται σε έγγραφα): {$p['name']}", 'product', $p['id']);
            Session::toast('warning', 'Το προϊόν χρησιμοποιείται σε προσφορές/τιμολόγια, οπότε απενεργοποιήθηκε αντί να διαγραφεί.');
        } else {
            db()->delete('crm_products', 'id = ? AND tenant_id = ?', [$p['id'], $this->tid()]);
            Audit::log('crm.product_deleted', "Διαγραφή προϊόντος: {$p['name']}", 'product', $p['id']);
            Session::toast('success', 'Το προϊόν διαγράφηκε.');
        }
        redirect('/crm/products');
    }

    // ------------------------------------------------------------------
    private function find(int $id): array
    {
        return db()->first('SELECT * FROM crm_products WHERE id = ? AND tenant_id = ?', [$id, $this->tid()])
            ?? abort(404, 'Το προϊόν δεν βρέθηκε.');
    }

    /** Πλήθος γραμμών εγγράφων του οργανισμού που χρησιμοποιούν το προϊόν (και διαγραμμένα έγγραφα: τα items υπάρχουν ακόμα) */
    private function usage(int $productId): int
    {
        return (int) db()->value(
            'SELECT COUNT(*) FROM crm_document_items di JOIN crm_documents d ON d.id = di.document_id
             WHERE di.product_id = ? AND d.tenant_id = ?',
            [$productId, $this->tid()]
        );
    }

    private function validated(): array
    {
        $data = $this->validate([
            'sku'         => 'nullable|max:50',
            'name'        => 'required|max:190',
            'description' => 'nullable|max:5000',
            'type'        => 'required|in:' . implode(',', array_keys(self::types())),
            'unit'        => 'nullable|max:20',
            'price'       => 'required|numeric',
            'cost'        => 'nullable|numeric',
            'vat_choice'  => 'required|in:24,13,6,0,custom',
            'vat_custom'  => 'nullable|numeric',
        ]);

        $errors = [];
        $price = parse_decimal($data['price']);
        if ($price < 0 || $price > Billing::MAX_PRICE) {
            $errors['price'] = 'Η τιμή πρέπει να είναι από 0 έως 999.999.999,99.';
        }
        $cost = $data['cost'] === null ? null : parse_decimal($data['cost']);
        if ($cost !== null && ($cost < 0 || $cost > Billing::MAX_PRICE)) {
            $errors['cost'] = 'Μη έγκυρο κόστος.';
        }
        if ($data['vat_choice'] === 'custom') {
            $vat = $data['vat_custom'] === null ? -1.0 : parse_decimal($data['vat_custom']);
            if ($vat < 0 || $vat > 100) {
                $errors['vat_custom'] = 'Ο συντελεστής ΦΠΑ πρέπει να είναι 0–100%.';
            }
        } else {
            $vat = (float) $data['vat_choice'];
        }
        $sku = $data['sku'];
        if ($sku !== null && db()->value(
            'SELECT 1 FROM crm_products WHERE tenant_id = ? AND sku = ? AND id <> ?',
            [$this->tid(), $sku, (int) ($this->routeId() ?? 0)]
        )) {
            $errors['sku'] = 'Ο κωδικός (SKU) χρησιμοποιείται ήδη.';
        }

        if ($errors) {
            if (is_ajax()) {
                json(['errors' => $errors], 422);
            }
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', 'Ελέγξτε τα πεδία της φόρμας.');
            back();
        }

        return [
            'sku'         => $sku,
            'name'        => $data['name'],
            'description' => $data['description'],
            'type'        => $data['type'],
            'unit'        => $data['unit'] ?? 'τεμ.',
            'price'       => Billing::fix($price, 2),
            'cost'        => $cost === null ? null : Billing::fix($cost, 2),
            'vat_rate'    => Billing::fix($vat, 2),
            'active'      => empty($_POST['active']) ? 0 : 1,
        ];
    }

    /** id από το path σε update (/crm/products/{id}) */
    private function routeId(): ?int
    {
        return preg_match('#^/crm/products/(\d+)$#', current_path(), $m) ? (int) $m[1] : null;
    }
}
