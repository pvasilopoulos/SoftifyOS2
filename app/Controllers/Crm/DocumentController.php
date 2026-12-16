<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Crm\Billing;
use App\Crm\BillingSettings;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\ListViews;
use App\Crm\Scope;
use App\Crm\Sequence;
use App\Crm\Timeline;

/**
 * Προσφορές (/crm/quotes) και τιμολόγια (/crm/invoices) — κοινός πίνακας crm_documents.
 * Ο τύπος προκύπτει από το path του route· κάθε query φιλτράρει με tenant_id ΚΑΙ type.
 */
final class DocumentController extends CrmController
{
    private string $type;   // quote | invoice
    private string $base;   // /crm/quotes | /crm/invoices
    private string $perm;   // crm.quotes | crm.invoices

    private const HEADER_FIELDS = ['company_id', 'branch_id', 'contact_id', 'deal_id', 'title', 'issue_date', 'due_date', 'currency', 'notes', 'terms', 'owner_id', 'subtotal', 'discount_total', 'vat_total', 'total'];

    private const SORTS = [
        'number'   => 'd.number',
        'issued'   => 'd.issue_date',
        'due'      => 'd.due_date',
        'total'    => 'd.total',
        'company'  => 'co.name',
        'status'   => 'd.status',
        'balance'  => '(d.total - d.amount_paid)',
        'created'  => 'd.created_at',
    ];

    /** Επιτρεπτές μεταβάσεις: action => [από καταστάσεις, νέα κατάσταση] */
    private const TRANSITIONS = [
        'quote' => [
            'send'   => [['draft'], 'sent'],
            'accept' => [['draft', 'sent', 'expired'], 'accepted'],
            'reject' => [['draft', 'sent', 'expired'], 'rejected'],
            'draft'  => [['sent', 'accepted', 'rejected', 'expired'], 'draft'],
        ],
        'invoice' => [
            'issue'  => [['draft'], 'issued'],
            'cancel' => [['issued', 'overdue'], 'cancelled'],
        ],
    ];

    public function __construct()
    {
        $this->type = preg_match('#^/crm/invoices(/|$)#', current_path()) ? 'invoice' : 'quote';
        $this->base = '/crm/' . $this->type . 's';
        $this->perm = 'crm.' . $this->type . 's';
    }

    // ================================================================== λίστα
    private function query(bool $withStatus = true): array
    {
        $where = ['d.tenant_id = ?', 'd.type = ?', 'd.deleted_at IS NULL'];
        $params = [$this->tid(), $this->type];
        [$s, $p] = $this->scope('d.owner_id');
        $where[] = $s;
        array_push($params, ...$p);

        if ($withStatus && $this->filterOn('status') && array_key_exists($st = (string) input('status', ''), document_statuses($this->type))) {
            $where[] = 'd.status = ?';
            $params[] = $st;
        }
        if ($this->filterOn('q') && ($q = trim((string) input('q', ''))) !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(d.number LIKE ? OR d.title LIKE ? OR co.name LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($this->filterOn('owner') && $owner = input('owner')) {
            if ($owner === 'me') {
                $where[] = 'd.owner_id = ?';
                $params[] = $this->userId();
            } elseif ($owner === 'none') {
                $where[] = 'd.owner_id IS NULL';
            } else {
                $where[] = 'd.owner_id = ?';
                $params[] = (int) $owner;
            }
        }
        if ($co = (int) input('company', 0)) {
            $where[] = 'd.company_id = ?';
            $params[] = $co;
        }
        if ($this->filterOn('dates') && $from = $this->dateInput('from')) {
            $where[] = 'd.issue_date >= ?';
            $params[] = $from;
        }
        if ($this->filterOn('dates') && $to = $this->dateInput('to')) {
            $where[] = 'd.issue_date <= ?';
            $params[] = $to;
        }

        $from = 'FROM crm_documents d
                 LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
                 LEFT JOIN crm_contacts ct ON ct.id = d.contact_id AND ct.tenant_id = d.tenant_id
                 LEFT JOIN users u ON u.id = d.owner_id
                 LEFT JOIN crm_deals dl ON dl.id = d.deal_id AND dl.tenant_id = d.tenant_id
                 WHERE ' . implode(' AND ', $where);
        return [$from, $params];
    }

    public function index(): void
    {
        $this->refreshOverdue();
        [$from, $params] = $this->query();
        $lvd = $this->lv()['defaults'];
        $sort = self::SORTS[isset($_GET['sort']) ? (string) $_GET['sort'] : $lvd['sort']] ?? 'd.issue_date';
        $dir = (isset($_GET['sort']) ? input('dir') : $lvd['dir']) === 'asc' ? 'ASC' : 'DESC';

        $page = $this->paginate(
            $from,
            $params,
            "d.*, co.name AS company_name, TRIM(CONCAT(COALESCE(ct.first_name, ''), ' ', COALESCE(ct.last_name, ''))) AS contact_name,
             u.name AS owner_name, u.email AS owner_email, dl.title AS deal_title",
            "{$sort} {$dir}, d.id DESC",
            (int) ($this->filterOn('per_page') && input('per_page') ? input('per_page') : $lvd['per_page'])
        );

        // Μετρήσεις ανά κατάσταση (ίδια φίλτρα, χωρίς το φίλτρο κατάστασης)
        [$cFrom, $cParams] = $this->query(false);
        $counts = ['' => 0];
        foreach (db()->all("SELECT d.status, COUNT(*) n {$cFrom} GROUP BY d.status", $cParams) as $r) {
            $counts[$r['status']] = (int) $r['n'];
            $counts[''] += (int) $r['n'];
        }

        view('crm/documents/index', [
            'title'      => $this->type === 'quote' ? 'Προσφορές' : 'Τιμολόγια',
            'type'       => $this->type,
            'base'       => $this->base,
            'perm'       => $this->perm,
            'page'       => $page,
            'counts'     => $counts,
            'summary'    => $this->summary(),
            'scopeLabel' => Scope::label(),
            'lv'         => $this->lv(),
        ]);
    }

    /** Ρυθμίσεις ευρετηρίου (quotes | invoices) για τον τρέχοντα χρήστη */
    private function lv(): array
    {
        return ListViews::forCurrentUser($this->type . 's');
    }

    private function filterOn(string $key): bool
    {
        return ListViews::showFilter($this->lv(), $key);
    }

    /** Κάρτες σύνοψης (όλα τα ορατά έγγραφα του τύπου, ανεξαρτήτως φίλτρων) */
    private function summary(): array
    {
        [$s, $p] = $this->scope('owner_id');
        $base = "FROM crm_documents WHERE tenant_id = ? AND type = ? AND deleted_at IS NULL AND {$s}";
        $params = [$this->tid(), $this->type, ...$p];

        if ($this->type === 'quote') {
            $r = db()->first(
                "SELECT
                    SUM(CASE WHEN status IN ('draft','sent') THEN total ELSE 0 END) open_value,
                    SUM(status IN ('draft','sent')) open_count,
                    SUM(CASE WHEN status = 'accepted' THEN total ELSE 0 END) accepted_value,
                    SUM(status = 'accepted') accepted_count,
                    SUM(status = 'rejected') rejected_count,
                    SUM(status = 'expired') expired_count
                 {$base}",
                $params
            ) ?? [];
            $decided = (int) $r['accepted_count'] + (int) $r['rejected_count'] + (int) $r['expired_count'];
            $r['rate'] = $decided > 0 ? round((int) $r['accepted_count'] / $decided * 100) : null;
            return $r;
        }

        $monthStart = date('Y-m-01 00:00:00');
        return db()->first(
            "SELECT
                SUM(CASE WHEN status NOT IN ('draft','cancelled') THEN total ELSE 0 END) issued_value,
                SUM(status NOT IN ('draft','cancelled')) issued_count,
                SUM(CASE WHEN status IN ('issued','partially_paid','overdue') THEN total - amount_paid ELSE 0 END) outstanding_value,
                SUM(status IN ('issued','partially_paid','overdue')) outstanding_count,
                SUM(CASE WHEN status = 'overdue' THEN total - amount_paid ELSE 0 END) overdue_value,
                SUM(status = 'overdue') overdue_count,
                SUM(CASE WHEN status = 'paid' AND paid_at >= ? THEN total ELSE 0 END) paid_month_value,
                SUM(status = 'paid' AND paid_at >= ?) paid_month_count
             {$base}",
            [$monthStart, $monthStart, ...$params]
        ) ?? [];
    }

    public function export(): void
    {
        $this->refreshOverdue();
        [$from, $params] = $this->query();
        $rows = db()->all(
            "SELECT d.*, co.name AS company_name, co.vat_number AS company_vat,
                    TRIM(CONCAT(COALESCE(ct.first_name, ''), ' ', COALESCE(ct.last_name, ''))) AS contact_name, u.name AS owner_name
             {$from} ORDER BY d.issue_date DESC, d.id DESC",
            $params
        );
        Audit::log("crm.{$this->type}s_exported", 'Εξαγωγή ' . count($rows) . ($this->type === 'quote' ? ' προσφορών' : ' τιμολογίων'), $this->type);

        $statuses = document_statuses($this->type);
        $header = ['Αριθμός', 'Κατάσταση', 'Τίτλος', 'Πελάτης', 'ΑΦΜ', 'Επαφή', 'Ημ/νία έκδοσης', $this->type === 'quote' ? 'Ισχύει έως' : 'Λήξη', 'Νόμισμα', 'Υποσύνολο', 'Έκπτωση', 'Καθαρή αξία', 'ΦΠΑ', 'Σύνολο'];
        if ($this->type === 'invoice') {
            array_push($header, 'Εξοφλημένο', 'Υπόλοιπο', 'Ημ/νία εξόφλησης');
        }
        $header[] = 'Υπεύθυνος';
        $num = static fn ($v) => number_format((float) $v, 2, ',', '');

        $this->csv("{$this->type}s-" . date('Ymd') . '.csv', $header, (function () use ($rows, $statuses, $num) {
            foreach ($rows as $r) {
                $line = [
                    $r['number'], $statuses[$r['status']][0] ?? $r['status'], $r['title'], $r['company_name'], $r['company_vat'],
                    $r['contact_name'], $r['issue_date'], $r['due_date'], $r['currency'],
                    $num($r['subtotal']), $num($r['discount_total']), $num(Billing::fromCents(Billing::cents($r['subtotal']) - Billing::cents($r['discount_total']))),
                    $num($r['vat_total']), $num($r['total']),
                ];
                if ($this->type === 'invoice') {
                    array_push($line, $num($r['amount_paid']), $num(Billing::balance($r['total'], $r['amount_paid'])), $r['paid_at']);
                }
                $line[] = $r['owner_name'];
                yield $line;
            }
        })());
    }

    // ================================================================== δημιουργία
    public function create(): void
    {
        $tid = $this->tid();
        $doc = [
            'type'       => $this->type,
            'owner_id'   => $this->userId(),
            'issue_date' => date('Y-m-d'),
            'due_date'   => $this->defaultDue(date('Y-m-d')),
            'currency'   => tenant_setting('currency', 'EUR'),
            'terms'      => BillingSettings::terms($this->type),
            'notes'      => BillingSettings::notes($this->type),
            'company_id' => $this->relatedOrNull('crm_companies', input('company_id')),
            'branch_id'  => (int) input('branch_id', 0) ?: null,
            'contact_id' => $this->relatedOrNull('crm_contacts', input('contact_id')),
            'deal_id'    => $this->relatedOrNull('crm_deals', input('deal_id')),
        ];
        $items = [];
        if ($doc['deal_id']) {
            $deal = db()->first('SELECT id, title, amount, currency, company_id, contact_id FROM crm_deals WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$doc['deal_id'], $tid]);
            if ($deal) {
                $doc['company_id'] ??= $deal['company_id'] ? (int) $deal['company_id'] : null;
                $doc['contact_id'] ??= $deal['contact_id'] ? (int) $deal['contact_id'] : null;
                $doc['currency'] = $deal['currency'] ?: $doc['currency'];
                $doc['title'] = $deal['title'];
                $items[] = [
                    'product_id' => null, 'description' => $deal['title'], 'unit' => BillingSettings::defaultUnit(), 'quantity' => '1',
                    'unit_price' => $deal['amount'], 'discount_pct' => '0', 'vat_rate' => BillingSettings::get('default_vat'),
                ];
            } else {
                $doc['deal_id'] = null;
            }
        }
        if ($doc['contact_id'] && !$doc['company_id']) {
            $co = db()->value('SELECT company_id FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$doc['contact_id'], $tid]);
            $doc['company_id'] = $co ? (int) $co : null;
        }
        $doc['branch_id'] = $this->branchOf($doc['company_id'], $doc['branch_id']);

        $this->form($doc, $items, $this->type === 'quote' ? 'Νέα προσφορά' : 'Νέο τιμολόγιο');
    }

    public function store(): void
    {
        [$data, $calc] = $this->validated();
        $tid = $this->tid();
        $uid = $this->userId();

        $id = db()->transaction(function () use ($data, $calc, $tid, $uid) {
            $number = Sequence::next($this->type, (int) substr($data['issue_date'], 0, 4));
            $id = db()->insert('crm_documents', $data + [
                'tenant_id'  => $tid,
                'uuid'       => uuid4(),
                'type'       => $this->type,
                'number'     => $number,
                'status'     => 'draft',
                'created_by' => $uid,
                'created_at' => now(),
            ]);
            $this->saveItems($id, $calc['items']);
            CustomFields::save($this->type, $id, (array) ($_POST['cf'] ?? []));
            return $id;
        });

        $payload = $this->payload($id);
        $what = $this->type === 'quote' ? 'Νέα προσφορά' : 'Νέο τιμολόγιο';
        Audit::log("crm.{$this->type}_created", "{$what}: {$payload['number']}", $this->type, $id, ['total' => $data['total']]);
        Events::emit("{$this->type}.created", $this->type, $id, $payload);

        Session::toast('success', ($this->type === 'quote' ? 'Η προσφορά ' : 'Το τιμολόγιο ') . $payload['number'] . ' δημιουργήθηκε.');
        redirect("{$this->base}/{$id}");
    }

    // ================================================================== προβολή
    public function show(string $id): void
    {
        $this->refreshOverdue();
        $d = $this->find((int) $id);
        $tid = $this->tid();

        $items = $this->items((int) $d['id']);
        $company = $d['company_id'] ? db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ?', [$d['company_id'], $tid]) : null;
        $contact = $d['contact_id'] ? db()->first('SELECT * FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$d['contact_id'], $tid]) : null;
        $deal = $d['deal_id'] ? db()->first(
            'SELECT d.id, d.title, d.status, d.amount, d.currency, d.owner_id, s.name AS stage_name, s.color AS stage_color
             FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
             WHERE d.id = ? AND d.tenant_id = ? AND d.deleted_at IS NULL',
            [$d['deal_id'], $tid]
        ) : null;
        $owner = $d['owner_id'] ? db()->first('SELECT id, name, email FROM users WHERE id = ?', [$d['owner_id']]) : null;

        // Συνδεδεμένα έγγραφα: πηγή (προσφορά) και τιμολόγια που προέκυψαν από αυτή
        $source = $d['source_id'] ? db()->first(
            "SELECT id, type, number, status FROM crm_documents WHERE id = ? AND tenant_id = ? AND type = 'quote' AND deleted_at IS NULL",
            [$d['source_id'], $tid]
        ) : null;
        $derived = $this->type === 'quote' ? db()->all(
            "SELECT id, type, number, status, total, currency, issue_date FROM crm_documents
             WHERE tenant_id = ? AND type = 'invoice' AND source_id = ? AND deleted_at IS NULL ORDER BY id",
            [$tid, $d['id']]
        ) : [];

        $payments = $this->type === 'invoice' ? db()->all(
            "SELECT l.meta, l.created_at, u.name AS user_name FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id
             WHERE l.tenant_id = ? AND l.entity_type = 'invoice' AND l.entity_id = ? AND l.action = 'crm.invoice_payment'
             ORDER BY l.id DESC",
            [$tid, (string) $d['id']]
        ) : [];

        $company_settings = [];
        foreach (['company_name', 'company_vat', 'company_tax_office', 'company_address', 'company_phone', 'company_email', 'company_website', 'company_iban', 'document_footer'] as $k) {
            $company_settings[$k] = (string) tenant_setting($k, '');
        }
        if ($company_settings['company_name'] === '') {
            $company_settings['company_name'] = (string) (tenant()['name'] ?? '');
        }

        view('crm/documents/show', [
            'title'      => ($this->type === 'quote' ? 'Προσφορά ' : 'Τιμολόγιο ') . $d['number'],
            'type'       => $this->type,
            'base'       => $this->base,
            'perm'       => $this->perm,
            'd'          => $d,
            'items'      => $items,
            'breakdown'  => Billing::breakdown($items),
            'company'    => $company,
            'branch'     => $d['branch_id'] ? db()->first('SELECT id, name, trade_name, code, address, city, postal_code FROM crm_branches WHERE id = ? AND tenant_id = ?', [$d['branch_id'], $tid]) : null,
            'contact'    => $contact,
            'deal'       => $deal,
            'owner'      => $owner,
            'source'     => $source,
            'derived'    => $derived,
            'payments'   => $payments,
            'org'        => $company_settings,
            'tenantRow'  => tenant(),
            'history'    => Timeline::history($this->type, (int) $d['id']),
            'cfFields'   => CustomFields::fields($this->type),
            'cfValues'   => CustomFields::values($this->type, (int) $d['id']),
            'methods'    => BillingSettings::paymentMethods(),
            'winDefault' => BillingSettings::flag('quote_win_deal_default'),
            'showIban'   => BillingSettings::flag('print_show_iban'),
            'canEditDoc' => $this->editable($d),
        ]);
    }

    // ================================================================== επεξεργασία
    public function edit(string $id): void
    {
        $d = $this->find((int) $id);
        if (!$this->editable($d)) {
            Session::toast('warning', $this->type === 'quote'
                ? (BillingSettings::flag('quote_edit_sent')
                    ? 'Επεξεργάζονται μόνο πρόχειρες ή απεσταλμένες προσφορές. Επαναφέρετε την προσφορά σε «Πρόχειρη» πρώτα.'
                    : 'Επεξεργάζονται μόνο πρόχειρες προσφορές. Επαναφέρετε την προσφορά σε «Πρόχειρη» πρώτα.')
                : 'Επεξεργάζονται μόνο πρόχειρα τιμολόγια.');
            redirect("{$this->base}/{$d['id']}");
        }
        $this->form($d, $this->items((int) $d['id']), ($this->type === 'quote' ? 'Επεξεργασία προσφοράς ' : 'Επεξεργασία τιμολογίου ') . $d['number']);
    }

    public function update(string $id): void
    {
        $before = $this->find((int) $id);
        if (!$this->editable($before)) {
            Session::toast('error', 'Το έγγραφο δεν μπορεί πλέον να επεξεργαστεί.');
            redirect("{$this->base}/{$before['id']}");
        }
        [$data, $calc] = $this->validated();
        if ($before['status'] === 'sent') {
            $data['status'] = 'draft';
        }

        db()->transaction(function () use ($before, $data, $calc) {
            db()->update('crm_documents', $data, 'id = ? AND tenant_id = ? AND type = ?', [$before['id'], $this->tid(), $this->type]);
            // Τα items ανήκουν σε έγγραφο που μόλις ελέγχθηκε για tenant/type/scope
            db()->delete('crm_document_items', 'document_id = ?', [$before['id']]);
            $this->saveItems((int) $before['id'], $calc['items']);
        });

        $changes = Audit::diff($before, $data, isset($data['status']) ? [...self::HEADER_FIELDS, 'status'] : self::HEADER_FIELDS)
            + CustomFields::save($this->type, (int) $before['id'], (array) ($_POST['cf'] ?? []));
        Audit::log("crm.{$this->type}_updated", ($this->type === 'quote' ? 'Ενημέρωση προσφοράς ' : 'Ενημέρωση τιμολογίου ') . $before['number'], $this->type, $before['id'], ['changes' => $changes, 'items' => count($calc['items'])]);
        Session::toast('success', ($data['status'] ?? null) === 'draft' && $before['status'] === 'sent'
            ? 'Οι αλλαγές αποθηκεύτηκαν· η προσφορά επανήλθε σε «Πρόχειρη».'
            : 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect("{$this->base}/{$before['id']}");
    }

    public function destroy(string $id): void
    {
        $d = $this->find((int) $id);
        if ($d['status'] !== 'draft') {
            Session::toast('error', 'Διαγράφονται μόνο πρόχειρα έγγραφα.');
            redirect("{$this->base}/{$d['id']}");
        }
        db()->update('crm_documents', ['deleted_at' => now()], 'id = ? AND tenant_id = ? AND type = ?', [$d['id'], $this->tid(), $this->type]);
        Audit::log("crm.{$this->type}_deleted", ($this->type === 'quote' ? 'Διαγραφή προσφοράς ' : 'Διαγραφή τιμολογίου ') . $d['number'], $this->type, $d['id']);
        Session::toast('success', 'Το έγγραφο ' . $d['number'] . ' διαγράφηκε.');
        redirect($this->base);
    }

    // ================================================================== καταστάσεις
    public function status(string $id): void
    {
        $d = $this->find((int) $id);
        $action = (string) input('action', '');
        $rule = self::TRANSITIONS[$this->type][$action] ?? null;
        if (!$rule) {
            abort(400, 'Μη έγκυρη ενέργεια.');
        }
        // Δικαίωμα ανά ενέργεια (όχι γενικό «επεξεργασία»)
        $need = ['send' => 'crm.quotes.send', 'draft' => 'crm.quotes.send', 'accept' => 'crm.quotes.approve', 'reject' => 'crm.quotes.approve',
                 'issue' => 'crm.invoices.issue', 'cancel' => 'crm.invoices.cancel'][$action];
        if (!can($need)) {
            abort(403, 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.');
        }
        [$from, $to] = $rule;
        if ($action === 'issue' && BillingSettings::flag('invoice_issue_requires_items') && Billing::cents($d['total']) <= 0) {
            Session::toast('error', 'Δεν εκδίδεται τιμολόγιο με μηδενικό σύνολο. Προσθέστε γραμμές πρώτα.');
            redirect("{$this->base}/{$d['id']}");
        }
        if ($action === 'issue' && BillingSettings::flag('require_company') && !$d['company_id']) {
            Session::toast('error', 'Ορίστε πελάτη στο τιμολόγιο πριν την έκδοση.');
            redirect("{$this->base}/{$d['id']}");
        }
        if (!in_array($d['status'], $from, true)) {
            Session::toast('error', 'Η ενέργεια δεν επιτρέπεται στην τρέχουσα κατάσταση («' . (document_statuses($this->type)[$d['status']][0] ?? $d['status']) . '»).');
            redirect("{$this->base}/{$d['id']}");
        }

        $update = ['status' => $to];
        if (in_array($action, ['send', 'issue'], true)) {
            $update['sent_at'] = now();
        }
        if ($action === 'draft') {
            $update['sent_at'] = null;
        }
        db()->update('crm_documents', $update, 'id = ? AND tenant_id = ? AND type = ?', [$d['id'], $this->tid(), $this->type]);
        if ($action === 'issue') {
            $this->refreshOverdue();
        }

        $labels = [
            'send'   => ['sent', 'Αποστολή προσφοράς', 'Η προσφορά σημειώθηκε ως απεσταλμένη.'],
            'accept' => ['accepted', 'Αποδοχή προσφοράς', 'Η προσφορά σημειώθηκε ως αποδεκτή.'],
            'reject' => ['rejected', 'Απόρριψη προσφοράς', 'Η προσφορά σημειώθηκε ως απορριφθείσα.'],
            'draft'  => [null, 'Επαναφορά σε πρόχειρη', 'Η προσφορά επανήλθε σε «Πρόχειρη».'],
            'issue'  => ['issued', 'Έκδοση τιμολογίου', 'Το τιμολόγιο εκδόθηκε.'],
            'cancel' => ['cancelled', 'Ακύρωση τιμολογίου', 'Το τιμολόγιο ακυρώθηκε.'],
        ];
        [$event, $desc, $msg] = $labels[$action];
        $changes = ['status' => ['from' => $d['status'], 'to' => $to]];
        Audit::log("crm.{$this->type}_" . ($event ?? 'reverted'), "{$desc}: {$d['number']}", $this->type, $d['id'], ['changes' => $changes]);
        if ($event) {
            Events::emit("{$this->type}.{$event}", $this->type, (int) $d['id'], $this->payload((int) $d['id']), $changes);
        }

        // Αποδοχή προσφοράς → προαιρετικά η ευκαιρία κερδίζεται
        if ($action === 'accept' && !empty($_POST['mark_deal_won']) && $d['deal_id']) {
            if ($this->winDeal((int) $d['deal_id'], $d)) {
                $msg .= ' Η ευκαιρία σημειώθηκε ως κερδισμένη.';
            }
        }

        Session::toast('success', $msg);
        redirect("{$this->base}/{$d['id']}");
    }

    /** Μετακίνηση ευκαιρίας στο στάδιο «κερδισμένη» του pipeline της */
    private function winDeal(int $dealId, array $quote): bool
    {
        if (!can('crm.deals.edit')) {
            return false;
        }
        $tid = $this->tid();
        $deal = db()->first('SELECT * FROM crm_deals WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$dealId, $tid]);
        if (!$deal || $deal['status'] !== 'open' || !Scope::canSee($deal['owner_id'])) {
            return false;
        }
        $stage = db()->first(
            "SELECT id, name FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'won' ORDER BY position LIMIT 1",
            [$tid, $deal['pipeline_id']]
        );
        if (!$stage) {
            Session::toast('warning', 'Το pipeline της ευκαιρίας δεν έχει στάδιο «κερδισμένη».');
            return false;
        }
        $now = now();
        db()->update('crm_deals', [
            'stage_id' => $stage['id'], 'status' => 'won', 'closed_at' => $now, 'stage_changed_at' => $now,
        ], 'id = ? AND tenant_id = ?', [$deal['id'], $tid]);

        $changes = [
            'stage_id' => ['from' => $deal['stage_id'], 'to' => $stage['id']],
            'status'   => ['from' => $deal['status'], 'to' => 'won'],
        ];
        $payload = db()->first(
            "SELECT d.*, s.name AS stage_name, p.name AS pipeline_name, co.name AS company_name,
                    TRIM(CONCAT(COALESCE(ct.first_name, ''), ' ', COALESCE(ct.last_name, ''))) AS contact_name, u.name AS owner_name
             FROM crm_deals d
             JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
             JOIN crm_pipelines p ON p.id = d.pipeline_id AND p.tenant_id = d.tenant_id
             LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
             LEFT JOIN crm_contacts ct ON ct.id = d.contact_id AND ct.tenant_id = d.tenant_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.id = ? AND d.tenant_id = ?",
            [$deal['id'], $tid]
        ) ?? $deal;
        $payload['quote'] = ['id' => (int) $quote['id'], 'number' => $quote['number'], 'total' => (float) $quote['total']];

        Audit::log('crm.deal_won', "Ευκαιρία κερδήθηκε (αποδοχή προσφοράς {$quote['number']}): {$deal['title']}", 'deal', $deal['id'], ['changes' => $changes]);
        Events::emit('deal.stage_changed', 'deal', (int) $deal['id'], $payload, ['stage_id' => $changes['stage_id']]);
        Events::emit('deal.won', 'deal', (int) $deal['id'], $payload, $changes);
        return true;
    }

    /** Καταχώριση πληρωμής τιμολογίου */
    public function payment(string $id): void
    {
        $d = $this->find((int) $id);
        if ($this->type !== 'invoice' || !in_array($d['status'], ['issued', 'partially_paid', 'overdue'], true)) {
            Session::toast('error', 'Πληρωμές καταχωρούνται μόνο σε εκδοθέντα, μη εξοφλημένα τιμολόγια.');
            redirect("{$this->base}/{$d['id']}");
        }
        $v = $this->validate([
            'amount' => 'required|numeric',
            'paid_on' => 'required|date',
            'method' => 'nullable|max:50|in:' . implode(',', BillingSettings::paymentMethods()),
            'note'   => 'nullable|max:255',
        ]);
        $amount = Billing::cents(Billing::fix(parse_decimal($v['amount']), 2));
        $balance = Billing::cents(Billing::balance($d['total'], $d['amount_paid']));
        $paidOn = date('Y-m-d', (int) strtotime($v['paid_on']));
        $errors = [];
        if ($amount <= 0) {
            $errors['amount'] = 'Το ποσό πρέπει να είναι θετικό.';
        } elseif ($amount > $balance) {
            $errors['amount'] = 'Το ποσό ξεπερνά το υπόλοιπο (' . money(Billing::fromCents($balance), $d['currency']) . ').';
        }
        if ($paidOn > date('Y-m-d')) {
            $errors['paid_on'] = 'Η ημερομηνία πληρωμής δεν μπορεί να είναι μελλοντική.';
        }
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', reset($errors));
            redirect("{$this->base}/{$d['id']}?payment=1");
        }

        $newPaid = Billing::cents($d['amount_paid']) + $amount;
        $full = $newPaid >= Billing::cents($d['total']);
        $update = ['amount_paid' => Billing::fromCents($newPaid)];
        if ($full) {
            $update['status'] = 'paid';
            $update['paid_at'] = $paidOn . ' ' . date('H:i:s');
        } else {
            $update['status'] = $d['due_date'] && $d['due_date'] < date('Y-m-d') ? 'overdue' : 'partially_paid';
        }
        db()->update('crm_documents', $update, 'id = ? AND tenant_id = ? AND type = ?', [$d['id'], $this->tid(), 'invoice']);

        $amountStr = Billing::fromCents($amount);
        Audit::log('crm.invoice_payment', 'Πληρωμή ' . money($amountStr, $d['currency']) . " στο τιμολόγιο {$d['number']}", 'invoice', $d['id'], [
            'amount'  => $amountStr,
            'paid_on' => $paidOn,
            'method'  => $v['method'],
            'note'    => $v['note'],
            'balance' => Billing::balance($d['total'], $update['amount_paid']),
            'changes' => ['status' => ['from' => $d['status'], 'to' => $update['status']], 'amount_paid' => ['from' => $d['amount_paid'], 'to' => $update['amount_paid']]],
        ]);
        if ($full) {
            Audit::log('crm.invoice_paid', "Εξόφληση τιμολογίου {$d['number']}", 'invoice', $d['id']);
            Events::emit('invoice.paid', 'invoice', (int) $d['id'], $this->payload((int) $d['id']), ['status' => ['from' => $d['status'], 'to' => 'paid']]);
        }
        Session::toast('success', $full ? 'Το τιμολόγιο εξοφλήθηκε πλήρως.' : 'Η πληρωμή καταχωρήθηκε.');
        redirect("{$this->base}/{$d['id']}");
    }

    // ================================================================== αντιγραφή / μετατροπή
    public function duplicate(string $id): void
    {
        $src = $this->find((int) $id);
        $newId = $this->copy($src, $this->type, [
            'title'  => $src['title'],
            'notes'  => $src['notes'],
            'terms'  => $src['terms'],
        ]);
        $number = db()->value('SELECT number FROM crm_documents WHERE id = ? AND tenant_id = ?', [$newId, $this->tid()]);
        Session::toast('success', "Δημιουργήθηκε αντίγραφο: {$number}.");
        redirect("{$this->base}/{$newId}/edit");
    }

    /** Προσφορά (απεσταλμένη/αποδεκτή) → νέο πρόχειρο τιμολόγιο */
    public function convert(string $id): void
    {
        if ($this->type !== 'quote' || !can('crm.quotes.view')) {
            abort(404);
        }
        if (!can('crm.invoices.create')) {
            abort(403, 'Χρειάζεται και το δικαίωμα δημιουργίας τιμολογίων.');
        }
        $q = $this->find((int) $id);
        if (!in_array($q['status'], ['sent', 'accepted'], true)) {
            Session::toast('error', 'Μετατρέπονται σε τιμολόγιο μόνο απεσταλμένες ή αποδεκτές προσφορές.');
            redirect("/crm/quotes/{$q['id']}");
        }
        $newId = $this->copy($q, 'invoice', [
            'title'     => mb_substr("Από προσφορά {$q['number']}", 0, 190),
            'notes'     => BillingSettings::notes('invoice') ?: $q['notes'],
            'terms'     => BillingSettings::terms('invoice') ?: $q['terms'],
            'source_id' => (int) $q['id'],
        ]);
        Audit::log('crm.quote_converted', "Μετατροπή προσφοράς {$q['number']} σε τιμολόγιο", 'quote', $q['id'], ['invoice_id' => $newId]);
        Session::toast('success', 'Δημιουργήθηκε πρόχειρο τιμολόγιο από την προσφορά.');
        redirect("/crm/invoices/{$newId}");
    }

    /** Νέο πρόχειρο έγγραφο ($type) με τις γραμμές του $src (υπολογίζονται ξανά) */
    private function copy(array $src, string $type, array $extra): int
    {
        $tid = $this->tid();
        $calc = Billing::calculate(array_map(static fn ($i) => [
            'product_id'   => $i['product_id'],
            'description'  => $i['description'],
            'unit'         => $i['unit'],
            'quantity'     => $i['quantity'],
            'unit_price'   => $i['unit_price'],
            'discount_pct' => $i['discount_pct'],
            'vat_rate'     => $i['vat_rate'],
        ], $this->items((int) $src['id'])));
        $today = date('Y-m-d');
        $uid = $this->userId();

        $id = db()->transaction(function () use ($src, $type, $extra, $calc, $tid, $today, $uid) {
            $id = db()->insert('crm_documents', [
                'tenant_id'      => $tid,
                'uuid'           => uuid4(),
                'type'           => $type,
                'number'         => Sequence::next($type, (int) date('Y')),
                'status'         => 'draft',
                'company_id'     => $src['company_id'],
                'branch_id'      => $src['branch_id'] ?? null,
                'contact_id'     => $src['contact_id'],
                'deal_id'        => $src['deal_id'],
                'source_id'      => $extra['source_id'] ?? null,
                'title'          => $extra['title'],
                'issue_date'     => $today,
                'due_date'       => $this->defaultDue($today, $type),
                'currency'       => $src['currency'],
                'subtotal'       => $calc['subtotal'],
                'discount_total' => $calc['discount_total'],
                'vat_total'      => $calc['vat_total'],
                'total'          => $calc['total'],
                'notes'          => $extra['notes'],
                'terms'          => $extra['terms'],
                'owner_id'       => $this->memberOrNull($src['owner_id']) ?? $uid,
                'created_by'     => $uid,
                'created_at'     => now(),
            ]);
            $this->saveItems($id, $calc['items']);
            return $id;
        });

        $payload = $this->payload($id);
        Audit::log("crm.{$type}_created", ($type === 'quote' ? 'Νέα προσφορά ' : 'Νέο τιμολόγιο ') . $payload['number'] . " (από {$src['number']})", $type, $id, ['source' => $src['number']]);
        Events::emit("{$type}.created", $type, $id, $payload);
        return $id;
    }

    // ================================================================== βοηθητικά
    /** Έγγραφο του οργανισμού, του σωστού τύπου, ορατό στον χρήστη — αλλιώς 404 */
    private function find(int $id): array
    {
        $d = $this->findScoped('crm_documents', $id);
        if ($d['type'] !== $this->type) {
            abort(404, 'Το έγγραφο δεν βρέθηκε.');
        }
        return $d;
    }

    /** Γραμμές εγγράφου — ΜΟΝΟ μέσω γονέα που ελέγχθηκε για tenant (join για διπλή ασφάλεια) */
    private function items(int $documentId): array
    {
        return db()->all(
            'SELECT di.*, p.sku AS product_sku FROM crm_document_items di
             JOIN crm_documents d ON d.id = di.document_id AND d.tenant_id = ?
             LEFT JOIN crm_products p ON p.id = di.product_id AND p.tenant_id = d.tenant_id
             WHERE di.document_id = ? ORDER BY di.position, di.id',
            [$this->tid(), $documentId]
        );
    }

    private function saveItems(int $documentId, array $items): void
    {
        foreach ($items as $i => $it) {
            db()->insert('crm_document_items', [
                'document_id'  => $documentId,
                'product_id'   => $it['product_id'] ?: null,
                'description'  => $it['description'],
                'quantity'     => $it['quantity'],
                'unit'         => $it['unit'] ?? null,
                'unit_price'   => $it['unit_price'],
                'discount_pct' => $it['discount_pct'],
                'vat_rate'     => $it['vat_rate'],
                'line_net'     => $it['line_net'],
                'line_vat'     => $it['line_vat'],
                'line_total'   => $it['line_total'],
                'position'     => $i,
            ]);
        }
    }

    private function editable(array $d): bool
    {
        return $d['status'] === 'draft'
            || ($this->type === 'quote' && $d['status'] === 'sent' && BillingSettings::flag('quote_edit_sent'));
    }

    private function defaultDue(string $issue, ?string $type = null): string
    {
        $type ??= $this->type;
        $days = max(0, min(3650, (int) BillingSettings::get($type === 'quote' ? 'quote_validity_days' : 'invoice_due_days')));
        return date('Y-m-d', (int) strtotime("{$issue} +{$days} days"));
    }

    private function dateInput(string $key): ?string
    {
        $v = trim((string) input($key, ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    }

    /**
     * Lazy ενημέρωση καταστάσεων ανά οργανισμό:
     * τιμολόγια issued/partially_paid με παρελθούσα λήξη → overdue,
     * απεσταλμένες προσφορές με παρελθούσα ισχύ → expired (αν το επιτρέπουν οι ρυθμίσεις).
     */
    private function refreshOverdue(): void
    {
        if ($this->type !== 'invoice') {
            if (BillingSettings::flag('quote_auto_expire')) {
                db()->query(
                    "UPDATE crm_documents SET status = 'expired'
                     WHERE tenant_id = ? AND type = 'quote' AND status = 'sent'
                       AND due_date IS NOT NULL AND due_date < ? AND deleted_at IS NULL",
                    [$this->tid(), date('Y-m-d')]
                );
            }
            return;
        }
        db()->query(
            "UPDATE crm_documents SET status = 'overdue'
             WHERE tenant_id = ? AND type = 'invoice' AND status IN ('issued','partially_paid')
               AND due_date IS NOT NULL AND due_date < ? AND deleted_at IS NULL",
            [$this->tid(), date('Y-m-d')]
        );
    }

    /** Κοινή φόρμα δημιουργίας/επεξεργασίας */
    private function form(array $doc, array $items, string $title): void
    {
        $tid = $this->tid();
        $oldItems = old('items', null);
        if (is_array($oldItems)) {
            $items = array_values(array_filter($oldItems, 'is_array'));
        }
        $productIds = array_values(array_filter(array_map(static fn ($i) => (int) ($i['product_id'] ?? 0), $items)));
        $productNames = $productIds ? array_column(db()->all(
            'SELECT id, name FROM crm_products WHERE tenant_id = ? AND id IN (' . Database::in($productIds) . ')',
            [$tid, ...$productIds]
        ), 'name', 'id') : [];

        $companyId = (int) old('company_id', $doc['company_id'] ?? 0);
        $branchId = (int) old('branch_id', $doc['branch_id'] ?? 0);
        $contactId = (int) old('contact_id', $doc['contact_id'] ?? 0);
        $dealId = (int) old('deal_id', $doc['deal_id'] ?? 0);

        view('crm/documents/form', [
            'title'        => $title,
            'type'         => $this->type,
            'base'         => $this->base,
            'doc'          => $doc,
            'items'        => $items,
            'productNames' => $productNames,
            'company'      => $companyId ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$companyId, $tid]) : null,
            'branchId'     => $branchId,
            'branches'     => $companyId ? $this->companyBranches($companyId) : [],
            'contact'      => $contactId ? db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name FROM crm_contacts WHERE id = ? AND tenant_id = ?", [$contactId, $tid]) : null,
            'deal'         => $dealId ? db()->first('SELECT id, title AS name FROM crm_deals WHERE id = ? AND tenant_id = ?', [$dealId, $tid]) : null,
            'nextNumber'   => empty($doc['id']) ? Sequence::peek($this->type) : null,
            'vatRates'     => BillingSettings::vatRates(),
            'units'        => BillingSettings::units(),
            'defaultUnit'  => BillingSettings::defaultUnit(),
            'maxDiscount'  => BillingSettings::maxDiscount(),
            'requireCompany' => BillingSettings::flag('require_company'),
            'cfHtml'       => CustomFields::formHtml($this->type, is_array(old('cf', null)) ? (array) old('cf') : (empty($doc['id']) ? [] : CustomFields::values($this->type, (int) $doc['id']))),
        ]);
    }

    /**
     * Επικύρωση κεφαλίδας + γραμμών, επαλήθευση συσχετίσεων, υπολογισμός συνόλων στον server.
     * @return array{0: array, 1: array}  [στήλες crm_documents, αποτέλεσμα Billing::calculate]
     */
    private function validated(): array
    {
        $v = new Validator($_POST, [
            'company_id' => 'nullable|integer',
            'branch_id'  => 'nullable|integer',
            'contact_id' => 'nullable|integer',
            'deal_id'    => 'nullable|integer',
            'title'      => 'nullable|max:190',
            'issue_date' => 'required|date',
            'due_date'   => 'nullable|date',
            'currency'   => 'required|in:' . implode(',', array_keys(Billing::CURRENCIES)),
            'notes'      => 'nullable|max:10000',
            'terms'      => 'nullable|max:10000',
            'owner_id'   => 'nullable|integer',
        ]);
        $v->fails();
        $errors = $v->errors();
        $data = $v->validated();

        // Προϊόντα: μόνο του οργανισμού
        $rows = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
        $pids = array_values(array_unique(array_filter(array_map(static fn ($r) => is_array($r) ? (int) ($r['product_id'] ?? 0) : 0, $rows))));
        $products = [];
        if ($pids) {
            foreach (db()->all('SELECT id, name, unit FROM crm_products WHERE tenant_id = ? AND id IN (' . Database::in($pids) . ')', [$this->tid(), ...$pids]) as $p) {
                $products[(int) $p['id']] = $p;
            }
        }
        [$lines, $itemErrors] = Billing::parseItems($rows, $products);
        if ($itemErrors) {
            $errors['items'] = implode(' ', array_slice($itemErrors, 0, 5));
        }

        // Κανόνες ρυθμίσεων τιμολόγησης
        if (BillingSettings::flag('require_company') && !(int) ($data['company_id'] ?? 0)) {
            $errors['company_id'] = 'Ο πελάτης είναι υποχρεωτικός.';
        }
        if (($max = BillingSettings::maxDiscount()) !== null) {
            foreach ($lines as $n => $line) {
                if ((float) $line['discount_pct'] > $max) {
                    $errors['items'] = 'Γραμμή ' . ($n + 1) . ': η έκπτωση ξεπερνά το μέγιστο επιτρεπτό ' . rtrim(rtrim(number_format($max, 2, ',', ''), '0'), ',') . '%.';
                    break;
                }
            }
        }
        $errors += CustomFields::validate($this->type, (array) ($_POST['cf'] ?? []));

        $issue = $data['issue_date'] ? date('Y-m-d', (int) strtotime($data['issue_date'])) : null;
        $due = $data['due_date'] ? date('Y-m-d', (int) strtotime($data['due_date'])) : null;
        if ($issue && $due && $due < $issue) {
            $errors['due_date'] = $this->type === 'quote' ? 'Η ισχύς πρέπει να είναι μετά την ημ/νία έκδοσης.' : 'Η λήξη πρέπει να είναι μετά την ημ/νία έκδοσης.';
        }

        if ($errors) {
            if (is_ajax()) {
                json(['errors' => $errors], 422);
            }
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            $cfErr = array_filter($errors, static fn ($k) => str_starts_with((string) $k, 'cf.'), ARRAY_FILTER_USE_KEY);
            Session::toast('error', $errors['items'] ?? ($cfErr ? CustomFields::errorText($this->type, $cfErr) : 'Ελέγξτε τα πεδία της φόρμας.'));
            back();
        }

        $calc = Billing::calculate($lines);
        $companyId = $this->relatedOrNull('crm_companies', $data['company_id']);
        $contactId = $this->relatedOrNull('crm_contacts', $data['contact_id']);
        $dealId = $this->relatedOrNull('crm_deals', $data['deal_id']);

        return [[
            'company_id'     => $companyId,
            'branch_id'      => $this->branchOf($companyId, $data['branch_id'] ?? null),
            'contact_id'     => $contactId,
            'deal_id'        => $dealId,
            'title'          => $data['title'],
            'issue_date'     => $issue,
            'due_date'       => $due,
            'currency'       => $data['currency'],
            'subtotal'       => $calc['subtotal'],
            'discount_total' => $calc['discount_total'],
            'vat_total'      => $calc['vat_total'],
            'total'          => $calc['total'],
            'notes'          => $data['notes'],
            'terms'          => $data['terms'],
            'owner_id'       => $this->memberOrNull($data['owner_id']),
        ], $calc];
    }

    /** Δεδομένα για αυτοματισμούς / webhooks */
    private function payload(int $id): array
    {
        $tid = $this->tid();
        $d = db()->first(
            "SELECT d.*, co.name AS company_name, co.email AS company_email,
                    TRIM(CONCAT(COALESCE(ct.first_name, ''), ' ', COALESCE(ct.last_name, ''))) AS contact_name, ct.email AS contact_email,
                    u.name AS owner_name,
                    (SELECT COUNT(*) FROM crm_document_items di WHERE di.document_id = d.id) AS items_count
             FROM crm_documents d
             LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
             LEFT JOIN crm_contacts ct ON ct.id = d.contact_id AND ct.tenant_id = d.tenant_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.id = ? AND d.tenant_id = ?",
            [$id, $tid]
        ) ?? [];
        $d['items_count'] = (int) ($d['items_count'] ?? 0);
        $d['balance'] = (float) Billing::balance($d['total'] ?? 0, $d['amount_paid'] ?? 0);
        $d['name'] = $d['number'] ?? '';
        $d['url'] = url("/crm/{$this->typeOf($d)}s/{$id}");
        return $d;
    }

    private function typeOf(array $d): string
    {
        return ($d['type'] ?? $this->type) === 'invoice' ? 'invoice' : 'quote';
    }
}
