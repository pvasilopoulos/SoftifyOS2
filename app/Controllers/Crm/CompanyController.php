<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Session;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\FieldCatalog;
use App\Crm\ListViews;
use App\Crm\Lists;
use App\Crm\Scope;
use App\Crm\Tags;
use App\Crm\Timeline;

final class CompanyController extends CrmController
{
    private const FIELDS = [
        'name', 'trade_name', 'vat_number', 'tax_office', 'industry_id', 'source_id', 'email', 'phone', 'mobile', 'website', 'address', 'city', 'region_id',
        'postal_code', 'country', 'employees', 'annual_revenue', 'description', 'owner_id',
        'gemi_number', 'legal_form', 'kad_code', 'kad_descr',
    ];

    private const SORTS = [
        'name'       => 'co.name',
        'industry'   => 'ind.label',
        'city'       => 'co.city',
        'revenue'    => 'co.annual_revenue',
        'employees'  => 'co.employees',
        'owner'      => 'u.name',
        'created_at' => 'co.created_at',
    ];

    /** Ταξινόμηση με μετρικές (μόνο όταν φορτώνονται οι μετρικές: advanced/ιεραρχία) */
    private const METRIC_SORTS = [
        'branches' => 'm_branches', 'spaces' => 'm_spaces', 'area' => 'm_area', 'capacity' => 'm_capacity',
        'contacts' => 'm_contacts', 'open' => 'm_open_v', 'weighted' => 'm_weighted', 'won' => 'm_won_v',
        'winrate' => 'm_winrate', 'invoiced' => 'm_invoiced', 'due' => 'm_due', 'last' => 'm_last_done', 'next' => 'm_next_due',
    ];

    private const VIEWS = ['list', 'advanced', 'tree'];

    /** Συνθήκες φίλτρων πεδίων ανά επίπεδο (για φιλτράρισμα υποκαταστημάτων/χώρων στην ιεραρχία) */
    private array $ffLevels = ['co' => [], 'br' => [], 'sp' => []];

    /** Ενεργά φίλτρα πεδίων (κλειδιά καταλόγου) */
    private function ffKeys(): array
    {
        return array_values(array_map(static fn ($k) => substr($k, 3), array_filter($this->lv()['filters'] ?? [], static fn ($k) => str_starts_with($k, 'ff:'))));
    }

    /** Ταξινόμηση σε ενσωματωμένο πεδίο πελάτη του καταλόγου (co.<πεδίο>) */
    private function catalogSort(string $key): ?string
    {
        $f = str_starts_with($key, 'co.') ? FieldCatalog::get($key) : null;
        return $f && !$f['cf'] ? 'co.' . $f['field'] : null;
    }

    /** Ρυθμίσεις ευρετηρίου του τρέχοντος χρήστη (στήλες, φίλτρα, προεπιλογές) */
    private function lv(): array
    {
        return ListViews::forCurrentUser('companies');
    }

    private function filterOn(string $key): bool
    {
        return ListViews::showFilter($this->lv(), $key);
    }

    /** Ταξινόμηση/κατεύθυνση/σελίδα: από το URL ή από τις προεπιλογές του ευρετηρίου */
    private function listing(): array
    {
        $d = $this->lv()['defaults'];
        $sort = isset($_GET['sort']) ? (string) $_GET['sort'] : (string) $d['sort'];
        $dir = isset($_GET['sort']) ? (input('dir') === 'asc' ? 'ASC' : 'DESC') : ($d['dir'] === 'asc' ? 'ASC' : 'DESC');
        $per = $this->filterOn('per_page') && input('per_page') ? (int) input('per_page') : (int) $d['per_page'];
        return [$sort, $dir, $per];
    }

    /** FROM/WHERE με όλα τα φίλτρα της λίστας */
    private function query(): array
    {
        $where = ['co.tenant_id = ?', 'co.deleted_at IS NULL'];
        $params = [$this->tid()];
        [$s, $p] = $this->scope('co.owner_id');
        $where[] = $s;
        array_push($params, ...$p);

        if ($this->filterOn('q') && ($q = trim((string) input('q', ''))) !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $where[] = '(co.name LIKE ? OR co.trade_name LIKE ? OR co.vat_number LIKE ? OR co.email LIKE ? OR co.city LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($this->filterOn('industry') && $ind = (int) input('industry', 0)) {
            $where[] = 'co.industry_id = ?';
            $params[] = $ind;
        }
        if ($this->filterOn('owner') && $owner = input('owner')) {
            if ($owner === 'me') {
                $where[] = 'co.owner_id = ?';
                $params[] = $this->userId();
            } elseif ($owner === 'none') {
                $where[] = 'co.owner_id IS NULL';
            } else {
                $where[] = 'co.owner_id = ?';
                $params[] = (int) $owner;
            }
        }
        if ($this->filterOn('city') && ($city = trim((string) input('city', ''))) !== '') {
            $where[] = 'co.city = ?';
            $params[] = $city;
        }
        if ($this->filterOn('tag') && ($tag = trim((string) input('tag', ''))) !== '') {
            [$ts, $tp] = Tags::filterSql('company', 'co.id', $tag);
            $where[] = $ts;
            array_push($params, ...$tp);
        }

        // Φίλτρα πεδίων (πελάτης, υποκατάστημα, χώρος — και δικά σας πεδία)
        [$fw, $fp, $this->ffLevels] = FieldCatalog::where('co', ['co' => 'co'], $this->ffKeys());
        array_push($where, ...$fw);
        array_push($params, ...$fp);

        $from = 'FROM crm_companies co
                 LEFT JOIN crm_lists ind ON ind.id = co.industry_id AND ind.tenant_id = co.tenant_id
                 LEFT JOIN users u ON u.id = co.owner_id
                 WHERE ' . implode(' AND ', $where);
        return [$from, $params];
    }

    public function index(): void
    {
        // Προβολή: από το URL (και απομνημόνευση) ή η τελευταία που χρησιμοποιήθηκε
        $view = (string) input('view', '');
        if (in_array($view, self::VIEWS, true)) {
            Session::set('crm.companies.view', $view);
        } else {
            $view = (string) Session::get('crm.companies.view', $this->lv()['defaults']['view'] ?? 'list');
            $view = in_array($view, self::VIEWS, true) ? $view : 'list';
        }
        if ($view !== 'list') {
            $this->indexWithMetrics($view);
            return;
        }

        [$from, $params] = $this->query();
        [$sortKey, $dir, $per] = $this->listing();
        $sort = self::SORTS[$sortKey] ?? $this->catalogSort($sortKey) ?? 'co.created_at';

        $page = $this->paginate(
            $from,
            $params,
            'co.*, u.name AS owner_name, u.email AS owner_email',
            "{$sort} {$dir}, co.id DESC",
            $per
        );
        $ids = array_map('intval', array_column($page['items'], 'id'));

        view('crm/companies/index', [
            'title'      => 'Πελάτες',
            'page'       => $page,
            'stats'      => $this->rowStats($ids),
            'tags'       => Tags::forEntities('company', $ids),
            'cfList'     => CustomFields::fields('company'),
            'cfValues'   => CustomFields::valuesFor('company', $ids),
            'allTags'    => Tags::all(),
            'cities'     => $this->cities(),
            'scopeLabel' => Scope::label(),
            'view'       => 'list',
            'lv'         => $this->lv(),
        ]);
    }

    /** Advanced & ιεραρχία: λίστα με συγκεντρωτικές μετρικές ανά πελάτη */
    private function indexWithMetrics(string $view): void
    {
        [$from, $params] = $this->query();
        [$from, $params] = $this->withMetrics($from, $params);
        [$sortKey, $dir, $per] = $this->listing();
        $sort = self::METRIC_SORTS[$sortKey] ?? self::SORTS[$sortKey] ?? $this->catalogSort($sortKey) ?? 'co.name';

        $page = $this->paginate($from, $params, 'co.*, u.name AS owner_name, u.email AS owner_email, ' . self::METRIC_SELECT,
            "{$sort} {$dir}, co.name ASC", $per);
        $ids = array_map('intval', array_column($page['items'], 'id'));

        $data = [
            'title'      => 'Πελάτες',
            'page'       => $page,
            'tags'       => Tags::forEntities('company', $ids),
            'allTags'    => Tags::all(),
            'cities'     => $this->cities(),
            'scopeLabel' => Scope::label(),
            'view'       => $view,
            'lv'         => $this->lv(),
            'lvMeta'     => ListViews::resolve('companies'),
            'totals'     => db()->first('SELECT COUNT(*) AS customers, ' . self::METRIC_TOTALS . " {$from}", $params) ?? [],
        ];
        $data['cfList'] = CustomFields::fields('company');
        $data['cfValues'] = CustomFields::valuesFor('company', $ids);
        if ($view === 'tree') {
            $data['tree'] = $this->branchTree($ids);
            $data['treeFiltered'] = (bool) ($this->ffLevels['br'] || $this->ffLevels['sp']);
        }
        view('crm/companies/index', $data);
    }

    private const METRIC_SELECT = 'COALESCE(br.n, 0) AS m_branches, COALESCE(br.act, 0) AS m_branches_active,
        COALESCE(sp.n, 0) AS m_spaces, COALESCE(sp.area, 0) AS m_area, COALESCE(sp.cap, 0) AS m_capacity,
        COALESCE(ct.n, 0) AS m_contacts,
        COALESCE(dl.open_n, 0) AS m_open_n, COALESCE(dl.open_v, 0) AS m_open_v, COALESCE(dl.weighted, 0) AS m_weighted,
        COALESCE(dl.won_n, 0) AS m_won_n, COALESCE(dl.won_v, 0) AS m_won_v, COALESCE(dl.lost_n, 0) AS m_lost_n,
        CASE WHEN COALESCE(dl.won_n, 0) + COALESCE(dl.lost_n, 0) > 0 THEN dl.won_n / (dl.won_n + dl.lost_n) END AS m_winrate,
        COALESCE(dc.invoiced, 0) AS m_invoiced, COALESCE(dc.due, 0) AS m_due, COALESCE(dc.overdue_n, 0) AS m_overdue_n,
        ac.last_done AS m_last_done, ac.next_due AS m_next_due, COALESCE(ac.late, 0) AS m_late';

    private const METRIC_TOTALS = 'SUM(COALESCE(br.n, 0)) AS m_branches, SUM(COALESCE(sp.n, 0)) AS m_spaces,
        SUM(COALESCE(sp.area, 0)) AS m_area, SUM(COALESCE(sp.cap, 0)) AS m_capacity, SUM(COALESCE(ct.n, 0)) AS m_contacts,
        SUM(COALESCE(dl.open_n, 0)) AS m_open_n, SUM(COALESCE(dl.open_v, 0)) AS m_open_v, SUM(COALESCE(dl.weighted, 0)) AS m_weighted,
        SUM(COALESCE(dl.won_n, 0)) AS m_won_n, SUM(COALESCE(dl.won_v, 0)) AS m_won_v, SUM(COALESCE(dl.lost_n, 0)) AS m_lost_n,
        SUM(COALESCE(dc.invoiced, 0)) AS m_invoiced, SUM(COALESCE(dc.due, 0)) AS m_due, SUM(COALESCE(dc.overdue_n, 0)) AS m_overdue_n,
        SUM(co.employees) AS employees, SUM(co.annual_revenue) AS annual_revenue';

    /**
     * Προσθέτει στο FROM συγκεντρωτικούς πίνακες ανά πελάτη (υποκαταστήματα, χώροι, επαφές, ευκαιρίες,
     * τιμολόγια, δραστηριότητες). Οι ευκαιρίες/επαφές/τιμολόγια ακολουθούν την ορατότητα του χρήστη.
     */
    private function withMetrics(string $from, array $params): array
    {
        $tid = $this->tid();
        [$cs, $cp] = $this->scope('owner_id');
        $joins = "
            LEFT JOIN (SELECT company_id, COUNT(*) n, SUM(active) act FROM crm_branches
                       WHERE tenant_id = ? AND deleted_at IS NULL GROUP BY company_id) br ON br.company_id = co.id
            LEFT JOIN (SELECT b.company_id, COUNT(*) n, SUM(s.area_m2) area, SUM(s.capacity) cap FROM crm_spaces s
                       JOIN crm_branches b ON b.id = s.branch_id AND b.deleted_at IS NULL
                       WHERE s.tenant_id = ? AND s.deleted_at IS NULL GROUP BY b.company_id) sp ON sp.company_id = co.id
            LEFT JOIN (SELECT company_id, COUNT(*) n FROM crm_contacts
                       WHERE tenant_id = ? AND deleted_at IS NULL AND company_id IS NOT NULL AND {$cs} GROUP BY company_id) ct ON ct.company_id = co.id
            LEFT JOIN (SELECT company_id,
                              SUM(status = 'open') open_n, SUM(IF(status = 'open', amount, 0)) open_v,
                              SUM(IF(status = 'open', amount * probability / 100, 0)) weighted,
                              SUM(status = 'won') won_n, SUM(IF(status = 'won', amount, 0)) won_v, SUM(status = 'lost') lost_n
                       FROM crm_deals WHERE tenant_id = ? AND deleted_at IS NULL AND company_id IS NOT NULL AND {$cs} GROUP BY company_id) dl ON dl.company_id = co.id
            LEFT JOIN (SELECT company_id,
                              SUM(IF(status NOT IN ('draft', 'cancelled'), total, 0)) invoiced,
                              SUM(IF(status IN ('issued', 'partially_paid', 'overdue'), total - amount_paid, 0)) due,
                              SUM(status = 'overdue' OR (status IN ('issued', 'partially_paid') AND due_date < CURDATE())) overdue_n
                       FROM crm_documents WHERE tenant_id = ? AND type = 'invoice' AND deleted_at IS NULL AND company_id IS NOT NULL AND {$cs} GROUP BY company_id) dc ON dc.company_id = co.id
            LEFT JOIN (SELECT company_id, MAX(done_at) last_done, MIN(IF(done_at IS NULL, due_at, NULL)) next_due,
                              SUM(done_at IS NULL AND due_at < NOW()) late
                       FROM crm_activities WHERE tenant_id = ? AND company_id IS NOT NULL GROUP BY company_id) ac ON ac.company_id = co.id
            WHERE ";
        $pos = strpos($from, 'WHERE '); // το πρώτο (κύριο) WHERE· τα φίλτρα έχουν υποερωτήματα με δικό τους WHERE
        $from = substr($from, 0, $pos) . $joins . substr($from, $pos + 6);
        return [$from, [$tid, $tid, $tid, ...$cp, $tid, ...$cp, $tid, ...$cp, $tid, ...$params]];
    }

    /** Υποκαταστήματα (με σύνολα και χώρους) για τους πελάτες της σελίδας */
    private function branchTree(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $tid = $this->tid();
        $in = Database::in($ids);
        // Με φίλτρα υποκαταστήματος/χώρου εμφανίζονται μόνο όσα ταιριάζουν
        [$bw, $bp] = FieldCatalog::levelWhere($this->ffLevels, 'br', 'b');
        [$sw, $sp] = FieldCatalog::levelWhere($this->ffLevels, 'sp', 's');
        $extra = $bw ? ' AND ' . implode(' AND ', $bw) : '';
        if ($sw) {
            $extra .= ' AND EXISTS (SELECT 1 FROM crm_spaces s WHERE s.branch_id = b.id AND s.deleted_at IS NULL AND ' . implode(' AND ', $sw) . ')';
        }
        $branches = db()->all(
            "SELECT b.*, CONCAT(c.first_name, ' ', c.last_name) AS contact_name FROM crm_branches b
             LEFT JOIN crm_contacts c ON c.id = b.contact_id AND c.deleted_at IS NULL
             WHERE b.tenant_id = ? AND b.deleted_at IS NULL AND b.company_id IN ({$in}){$extra}
             ORDER BY b.is_headquarters DESC, b.active DESC, b.name",
            [$tid, ...$ids, ...$bp, ...($sw ? $sp : [])]
        );
        $spaces = [];
        if ($branches) {
            $bids = array_map(static fn ($b) => (int) $b['id'], $branches);
            foreach (db()->all(
                'SELECT s.* FROM crm_spaces s
                 WHERE s.tenant_id = ? AND s.deleted_at IS NULL AND s.branch_id IN (' . Database::in($bids) . ')'
                 . ($sw ? ' AND ' . implode(' AND ', $sw) : '') . ' ORDER BY s.position, s.name',
                [$tid, ...$bids, ...($sw ? $sp : [])]
            ) as $row) {
                $spaces[(int) $row['branch_id']][] = $row;
            }
            // Τιμές δικών σας πεδίων υποκαταστημάτων και χώρων
            $cfB = CustomFields::valuesFor('branch', $bids);
            $sids = [];
            foreach ($spaces as $list) {
                foreach ($list as $row) {
                    $sids[] = (int) $row['id'];
                }
            }
            $cfS = CustomFields::valuesFor('space', $sids);
            foreach ($branches as &$b) {
                $b['cf'] = $cfB[(int) $b['id']] ?? [];
            }
            unset($b);
            foreach ($spaces as &$list) {
                foreach ($list as &$row) {
                    $row['cf'] = $cfS[(int) $row['id']] ?? [];
                }
                unset($row);
            }
            unset($list);
        }
        $out = [];
        foreach ($branches as $b) {
            $list = $spaces[(int) $b['id']] ?? [];
            $b['stats'] = \App\Crm\Sites::summarize($list);
            $b['spaces'] = $list;
            $out[(int) $b['company_id']][] = $b;
        }
        return $out;
    }

    public function export(): void
    {
        [$from, $params] = $this->query();
        $rows = db()->all("SELECT co.*, u.name AS owner_name {$from} ORDER BY co.name", $params);
        $ids = array_map('intval', array_column($rows, 'id'));
        $fields = CustomFields::fields('company');
        $values = CustomFields::valuesFor('company', $ids);
        $tags = Tags::forEntities('company', $ids);
        $stats = $this->rowStats($ids);
        Audit::log('crm.companies_exported', 'Εξαγωγή ' . count($rows) . ' πελατών');

        $header = ['ID', 'Επωνυμία', 'ΑΦΜ', 'ΔΟΥ', 'Κλάδος', 'Πηγή', 'Email', 'Τηλέφωνο', 'Website', 'Διεύθυνση', 'Πόλη', 'ΤΚ', 'Χώρα',
            'Εργαζόμενοι', 'Ετήσιος τζίρος', 'Επαφές', 'Ανοιχτές ευκαιρίες', 'Υπεύθυνος', 'Ετικέτες', 'Δημιουργία'];
        foreach ($fields as $f) {
            $header[] = $f['label'];
        }
        $this->csv('companies-' . date('Ymd') . '.csv', $header, (function () use ($rows, $fields, $values, $tags, $stats) {
            foreach ($rows as $r) {
                $id = (int) $r['id'];
                $line = [
                    $id, $r['name'], $r['vat_number'], $r['tax_office'], Lists::label($r['industry_id']), Lists::label($r['source_id']),
                    $r['email'], $r['phone'], $r['website'], $r['address'], $r['city'], $r['postal_code'], $r['country'],
                    $r['employees'], $r['annual_revenue'] !== null ? number_el($r['annual_revenue'], 2) : '',
                    $stats[$id]['contacts'] ?? 0, $stats[$id]['open_deals'] ?? 0, $r['owner_name'],
                    implode(', ', array_column($tags[$id] ?? [], 'name')), $r['created_at'],
                ];
                foreach ($fields as $f) {
                    $line[] = CustomFields::plain($f, $values[$id][$f['field_key']] ?? null);
                }
                yield $line;
            }
        })());
    }

    public function create(): void
    {
        // Από την αναζήτηση πελάτη («Νέος πελάτης»): ό,τι γράφτηκε γίνεται επωνυμία ή ΑΦΜ
        $q = mb_substr(trim((string) input('q', '')), 0, 190);
        $prefill = $q === '' ? [] : (preg_match('/^\d{9}$/', preg_replace('/\s+/', '', $q)) ? ['vat_number' => preg_replace('/\s+/', '', $q)] : ['name' => $q]);
        view('crm/companies/form', [
            'title'    => 'Νέος πελάτης',
            'company'  => ['owner_id' => $this->userId(), 'country' => 'Ελλάδα'] + $prefill,
            'cfValues' => [],
            'tagNames' => [],
        ]);
    }

    public function store(): void
    {
        $data = $this->validated();
        $data['tenant_id'] = $this->tid();
        $data['created_by'] = $this->userId();
        $data['created_at'] = now();
        if ($dup = $this->duplicate($data['vat_number'])) {
            Session::toast('warning', "Υπάρχει ήδη πελάτης με ΑΦΜ {$data['vat_number']}: {$dup['name']}");
        }
        $id = db()->insert('crm_companies', $data);
        CustomFields::save('company', $id, $_POST['cf'] ?? []);
        Tags::sync('company', $id, (string) input('tags', ''));

        Audit::log('crm.company_created', "Νέος πελάτης: {$data['name']}", 'company', $id);
        Events::emit('company.created', 'company', $id, $this->payload($id));

        Session::toast('success', 'Ο πελάτης δημιουργήθηκε.');
        redirect(input('_next') === 'new' ? '/crm/companies/create' : "/crm/companies/{$id}");
    }

    public function show(string $id): void
    {
        $co = $this->findScoped('crm_companies', (int) $id);
        Audit::view('company', (int) $co['id'], (string) $co['name']);
        $tid = $this->tid();
        $cid = (int) $co['id'];
        $owner = $co['owner_id'] ? db()->first('SELECT id, name, email FROM users WHERE id = ?', [$co['owner_id']]) : null;

        $contacts = [];
        $contactCount = 0;
        if (can('crm.contacts.view')) {
            [$cs, $cp] = $this->scope('c.owner_id');
            $contacts = db()->all(
                "SELECT c.id, c.first_name, c.last_name, c.email, c.phone, c.mobile, c.job_title, c.lifecycle, c.last_activity_at,
                        u.name AS owner_name, u.email AS owner_email
                 FROM crm_contacts c LEFT JOIN users u ON u.id = c.owner_id
                 WHERE c.tenant_id = ? AND c.company_id = ? AND c.deleted_at IS NULL AND {$cs}
                 ORDER BY c.first_name, c.last_name LIMIT 200",
                [$tid, $cid, ...$cp]
            );
            $contactCount = count($contacts);
        }

        $deals = [];
        if (can('crm.deals.view')) {
            [$ds, $dp] = $this->scope('d.owner_id');
            $deals = db()->all(
                "SELECT d.*, s.name AS stage_name, s.color AS stage_color, u.name AS owner_name, u.email AS owner_email
                 FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id LEFT JOIN users u ON u.id = d.owner_id
                 WHERE d.tenant_id = ? AND d.company_id = ? AND d.deleted_at IS NULL AND {$ds}
                 ORDER BY d.status = 'open' DESC, d.created_at DESC",
                [$tid, $cid, ...$dp]
            );
        }

        $documents = can_any(['crm.quotes.view', 'crm.invoices.view']) ? db()->all(
            'SELECT id, type, number, status, total, currency, issue_date FROM crm_documents
             WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL ORDER BY issue_date DESC LIMIT 50',
            [$tid, $cid]
        ) : [];
        $documents = array_values(array_filter($documents, static fn ($d) => can("crm.{$d['type']}s.view")));

        $sites = \App\Crm\Sites::forCompany($cid);

        view('crm/companies/show', [
            'title'     => $co['name'],
            'sites'     => $sites,
            'branches'  => $sites['branches'],
            'co'        => $co,
            'owner'     => $owner,
            'contacts'  => $contacts,
            'contactCount' => $contactCount,
            'deals'     => $deals,
            'documents' => $documents,
            'tags'      => Tags::forEntities('company', [$cid])[$cid] ?? [],
            'cfFields'  => CustomFields::fields('company'),
            'cfValues'  => CustomFields::values('company', $cid),
            'timeline'  => can('crm.activities.view') ? Timeline::activities('company', $cid) : ['open' => [], 'done' => []],
            'acts'      => can('crm.activities.view') ? \App\Crm\ActivityInsights::forCompany($cid) : null,
            'history'   => Timeline::history('company', $cid, 300),
        ]);
    }

    public function edit(string $id): void
    {
        $co = $this->findScoped('crm_companies', (int) $id);
        view('crm/companies/form', [
            'title'    => 'Επεξεργασία πελάτη',
            'company'  => $co,
            'cfValues' => CustomFields::values('company', (int) $co['id']),
            'tagNames' => Tags::names('company', (int) $co['id']),
        ]);
    }

    public function update(string $id): void
    {
        $before = $this->findScoped('crm_companies', (int) $id);
        $cid = (int) $before['id'];
        $data = $this->validated();
        if ($data['vat_number'] && $data['vat_number'] !== $before['vat_number'] && ($dup = $this->duplicate($data['vat_number'], $cid))) {
            Session::toast('warning', "Υπάρχει ήδη πελάτης με ΑΦΜ {$data['vat_number']}: {$dup['name']}");
        }
        db()->update('crm_companies', $data, 'id = ? AND tenant_id = ?', [$cid, $this->tid()]);
        $changes = Audit::diff($before, $data, self::FIELDS) + CustomFields::save('company', $cid, $_POST['cf'] ?? []);
        $tagsBefore = Tags::names('company', $cid);
        Tags::sync('company', $cid, (string) input('tags', ''));
        $tagsAfter = Tags::names('company', $cid);
        if ($tagsBefore !== $tagsAfter) {
            $changes['tags'] = ['from' => implode(', ', $tagsBefore) ?: null, 'to' => implode(', ', $tagsAfter) ?: null];
        }

        if ($changes) {
            Audit::log('crm.company_updated', "Ενημέρωση πελάτη: {$data['name']}", 'company', $cid, ['changes' => $changes]);
            Events::emit('company.updated', 'company', $cid, $this->payload($cid), $changes);
        }
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect("/crm/companies/{$cid}");
    }

    public function destroy(string $id): void
    {
        $co = $this->findScoped('crm_companies', (int) $id);
        $payload = $this->payload((int) $co['id']);
        db()->update('crm_companies', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$co['id'], $this->tid()]);
        Audit::log('crm.company_deleted', "Διαγραφή πελάτη: {$co['name']}", 'company', $co['id']);
        Events::emit('company.deleted', 'company', (int) $co['id'], $payload);
        Session::toast('success', 'Ο πελάτης διαγράφηκε.');
        redirect('/crm/companies');
    }

    // ------------------------------------------------------------------
    private function validated(): array
    {
        // Website χωρίς πρωτόκολλο → https://
        $site = trim((string) ($_POST['website'] ?? ''));
        if ($site !== '' && !preg_match('#^https?://#i', $site)) {
            $_POST['website'] = 'https://' . $site;
        }
        $data = $this->validateWithFields([
            'name'           => 'required|max:190',
            'trade_name'     => 'nullable|max:190',
            'vat_number'     => 'nullable|max:30',
            'tax_office'     => 'nullable|max:100',
            'industry_id'    => 'nullable|integer',
            'source_id'      => 'nullable|integer',
            'email'          => 'nullable|email|max:190',
            'phone'          => 'nullable|max:40',
            'mobile'         => 'nullable|max:40',
            'website'        => 'nullable|url|max:190',
            'address'        => 'nullable|max:190',
            'city'           => 'nullable|max:100',
            'region_id'      => 'nullable|integer',
            'postal_code'    => 'nullable|max:20',
            'country'        => 'nullable|max:80',
            'employees'      => 'nullable|between:0,10000000',
            'annual_revenue' => 'nullable|numeric|max:20',
            'description'    => 'nullable|max:10000',
            'owner_id'       => 'nullable|integer',
            'gemi_number'    => 'nullable|max:20',
            'legal_form'     => 'nullable|max:150',
            'kad_code'       => 'nullable|max:20',
            'kad_descr'      => 'nullable|max:255',
        ], 'company');
        unset($data['_cf']);
        $data['gemi_number'] = preg_replace('/\D/', '', (string) $data['gemi_number']) ?: null;

        $data['vat_number'] = $data['vat_number'] ? preg_replace('/\s+/', '', mb_strtoupper($data['vat_number'])) : null;
        $data['email'] = $data['email'] ? mb_strtolower($data['email']) : null;
        $data['industry_id'] = Lists::valid('industry', $data['industry_id']);
        $data['source_id'] = Lists::valid('source', $data['source_id']);
        $data['region_id'] = Lists::valid('region', $data['region_id'] ?? null);
        $data['owner_id'] = $this->memberOrNull($data['owner_id']);
        $data['employees'] = $data['employees'] !== null ? (int) $data['employees'] : null;
        // Ως string με 2 δεκαδικά, ώστε το diff να συγκρίνει με την τιμή DECIMAL της βάσης
        $data['annual_revenue'] = $data['annual_revenue'] !== null ? number_format(max(0, parse_decimal($data['annual_revenue'])), 2, '.', '') : null;
        return $data;
    }

    private function duplicate(?string $vat, ?int $exceptId = null): ?array
    {
        if (!$vat) {
            return null;
        }
        return db()->first(
            'SELECT id, name FROM crm_companies WHERE tenant_id = ? AND vat_number = ? AND deleted_at IS NULL AND id <> ? LIMIT 1',
            [$this->tid(), $vat, $exceptId ?? 0]
        );
    }

    /**
     * Μετρήσεις ανά εταιρεία (επαφές, ανοιχτές ευκαιρίες & αξία) με το ίδιο scope ορατότητας.
     * @return array<int, array{contacts: int, open_deals: int, open_value: float}>
     */
    private function rowStats(array $ids): array
    {
        $ids = array_values(array_filter($ids));
        if (!$ids) {
            return [];
        }
        $tid = $this->tid();
        $in = Database::in($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['contacts' => 0, 'open_deals' => 0, 'open_value' => 0.0];
        }
        [$cs, $cp] = $this->scope('owner_id');
        foreach (db()->all(
            "SELECT company_id, COUNT(*) n FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL AND {$cs} AND company_id IN ({$in}) GROUP BY company_id",
            [$tid, ...$cp, ...$ids]
        ) as $r) {
            $out[(int) $r['company_id']]['contacts'] = (int) $r['n'];
        }
        foreach (db()->all(
            "SELECT company_id, COUNT(*) n, COALESCE(SUM(amount), 0) v FROM crm_deals
             WHERE tenant_id = ? AND deleted_at IS NULL AND status = 'open' AND {$cs} AND company_id IN ({$in}) GROUP BY company_id",
            [$tid, ...$cp, ...$ids]
        ) as $r) {
            $out[(int) $r['company_id']]['open_deals'] = (int) $r['n'];
            $out[(int) $r['company_id']]['open_value'] = (float) $r['v'];
        }
        return $out;
    }

    /** Πόλεις για το φίλτρο */
    /**
     * Τα φίλτρα της λίστας πελατών (από το τρέχον $_GET) για χρήση από άλλες σελίδες, π.χ. μαζική ενημέρωση ΑΑΔΕ/ΓΕΜΗ.
     * @return array{0: string, 1: array, 2: array} FROM/WHERE, παράμετροι, δεδομένα της φόρμας φίλτρων
     */
    public function filterQuery(): array
    {
        [$from, $params] = $this->query();
        return [$from, $params, ['lv' => $this->lv(), 'cities' => $this->cities(), 'allTags' => Tags::all()]];
    }

    private function cities(): array
    {
        [$s, $p] = $this->scope('owner_id');
        return array_column(db()->all(
            "SELECT DISTINCT city FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL AND city IS NOT NULL AND city <> '' AND {$s} ORDER BY city LIMIT 300",
            [$this->tid(), ...$p]
        ), 'city');
    }

    /** Δεδομένα για αυτοματισμούς/webhooks */
    private function payload(int $id): array
    {
        $co = db()->first(
            'SELECT co.*, u.name AS owner_name, u.email AS owner_email FROM crm_companies co
             LEFT JOIN users u ON u.id = co.owner_id
             WHERE co.id = ? AND co.tenant_id = ?',
            [$id, $this->tid()]
        ) ?? [];
        $co['industry'] = Lists::label($co['industry_id'] ?? null);
        $co['source'] = Lists::label($co['source_id'] ?? null);
        $co['tags'] = Tags::names('company', $id);
        $co['custom'] = CustomFields::values('company', $id);
        return $co;
    }
}
