<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\ListViews;
use App\Crm\Lists;
use App\Crm\Scope;
use App\Crm\Tags;
use App\Crm\Timeline;

/**
 * Ευκαιρίες πωλήσεων: Kanban ανά pipeline, λίστα, καρτέλα, φόρμα.
 * Κάθε αλλαγή σταδίου (board, καρτέλα, κερδισμένη/χαμένη/επαναφορά) περνά από το moveTo().
 */
final class DealController extends CrmController
{
    /** Πεδία που συγκρίνονται στο diff της ενημέρωσης (το στάδιο έχει δική του ροή) */
    private const FIELDS = ['title', 'company_id', 'branch_id', 'contact_id', 'amount', 'currency', 'probability', 'expected_close', 'source_id', 'priority', 'description', 'owner_id'];

    public const CURRENCIES = ['EUR', 'USD', 'GBP', 'CHF', 'BGN', 'RON'];

    private const SORTS = [
        'title'          => 'd.title',
        'company'        => 'co.name',
        'stage'          => 's.position',
        'amount'         => 'd.amount',
        'expected_close' => 'd.expected_close',
        'owner'          => 'u.name',
        'created_at'     => 'd.created_at',
        'closed_at'      => 'd.closed_at',
    ];

    // ================================================================== Kanban
    public function board(): void
    {
        $pipelines = $this->pipelines();
        $pipeline = $this->resolvePipeline($pipelines, input('pipeline'));
        if (!$pipeline) {
            view('crm/deals/board', ['title' => 'Ευκαιρίες', 'pipeline' => null, 'pipelines' => []]);
            return;
        }
        $pid = (int) $pipeline['id'];
        $stages = $this->stagesFor($pid);
        $openStages = array_values(array_filter($stages, static fn ($s) => $s['kind'] === 'open'));
        $wonStage = $this->firstOfKind($stages, 'won');
        $lostStage = $this->firstOfKind($stages, 'lost');

        $tid = $this->tid();
        $where = ['d.tenant_id = ?', 'd.deleted_at IS NULL', 'd.pipeline_id = ?', "d.status = 'open'"];
        $params = [$tid, $pid];
        [$s, $p] = $this->scope('d.owner_id');
        $where[] = $s;
        array_push($params, ...$p);
        $this->ownerFilter($where, $params);
        if (($q = trim((string) input('q', ''))) !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $where[] = "(d.title LIKE ? OR co.name LIKE ? OR CONCAT_WS(' ', c.first_name, c.last_name) LIKE ?)";
            array_push($params, $like, $like, $like);
        }

        $rows = db()->all(
            "SELECT d.*, co.name AS company_name, TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS contact_name,
                    u.name AS owner_name, u.email AS owner_email
             FROM crm_deals d
             LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
             LEFT JOIN crm_contacts c ON c.id = d.contact_id AND c.tenant_id = d.tenant_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE " . implode(' AND ', $where) . '
             ORDER BY d.position, d.id LIMIT 2000',
            $params
        );
        $tags = Tags::forEntities('deal', array_column($rows, 'id'));

        $columns = [];
        foreach ($openStages as $st) {
            $columns[(int) $st['id']] = ['stage' => $st, 'deals' => [], 'count' => 0, 'total' => 0.0, 'weighted' => 0.0];
        }
        $totals = ['count' => 0, 'total' => 0.0, 'weighted' => 0.0];
        foreach ($rows as $d) {
            $sid = (int) $d['stage_id'];
            if (!isset($columns[$sid])) {
                continue;
            }
            $st = $columns[$sid]['stage'];
            $d['effective_probability'] = $this->probability($d, $st);
            $d['weighted'] = (float) $d['amount'] * $d['effective_probability'] / 100;
            $d['rotting_days'] = $this->rotting($d, $st);
            $d['tags'] = $tags[(int) $d['id']] ?? [];
            $columns[$sid]['deals'][] = $d;
            $columns[$sid]['count']++;
            $columns[$sid]['total'] += (float) $d['amount'];
            $columns[$sid]['weighted'] += $d['weighted'];
            $totals['count']++;
            $totals['total'] += (float) $d['amount'];
            $totals['weighted'] += $d['weighted'];
        }

        // Κερδισμένα του μήνα στο pipeline (με το ίδιο scope)
        $wonMonth = (float) db()->value(
            "SELECT COALESCE(SUM(d.amount), 0) FROM crm_deals d
             WHERE d.tenant_id = ? AND d.pipeline_id = ? AND d.deleted_at IS NULL AND d.status = 'won' AND d.closed_at >= ? AND {$s}",
            [$tid, $pid, date('Y-m-01 00:00:00'), ...$p]
        );

        view('crm/deals/board', [
            'title'       => 'Ευκαιρίες',
            'pipelines'   => $pipelines,
            'pipeline'    => $pipeline,
            'columns'     => $columns,
            'wonStage'    => $wonStage,
            'lostStage'   => $lostStage,
            'totals'      => $totals,
            'wonMonth'    => $wonMonth,
            'lostReasons' => Lists::get('lost_reason'),
            'scopeLabel'  => Scope::label(),
        ]);
    }

    // ================================================================== Λίστα
    private function query(): array
    {
        $where = ['d.tenant_id = ?', 'd.deleted_at IS NULL'];
        $params = [$this->tid()];
        [$s, $p] = $this->scope('d.owner_id');
        $where[] = $s;
        array_push($params, ...$p);

        if ($this->filterOn('status') && in_array($status = (string) input('status', ''), ['open', 'won', 'lost'], true)) {
            $where[] = 'd.status = ?';
            $params[] = $status;
        }
        $this->commonFilters($where, $params);

        $from = 'FROM crm_deals d
                 JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
                 JOIN crm_pipelines pl ON pl.id = d.pipeline_id AND pl.tenant_id = d.tenant_id
                 LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
                 LEFT JOIN crm_contacts c ON c.id = d.contact_id AND c.tenant_id = d.tenant_id
                 LEFT JOIN crm_branches dbr ON dbr.id = d.branch_id AND dbr.tenant_id = d.tenant_id
                 LEFT JOIN users u ON u.id = d.owner_id
                 WHERE ' . implode(' AND ', $where);
        return [$from, $params];
    }

    /** Φίλτρα κοινά σε λίστα και μετρήσεις κατάστασης (όλα εκτός από status) */
    private function commonFilters(array &$where, array &$params): void
    {
        if ($this->filterOn('pipeline') && $pl = (int) input('pipeline', 0)) {
            $where[] = 'd.pipeline_id = ?';
            $params[] = $pl;
        }
        if ($this->filterOn('stage') && $st = (int) input('stage', 0)) {
            $where[] = 'd.stage_id = ?';
            $params[] = $st;
        }
        if ($this->filterOn('owner')) {
            $this->ownerFilter($where, $params);
        }
        if ($this->filterOn('close') && ($from = (string) input('close_from', '')) !== '' && strtotime($from)) {
            $where[] = 'd.expected_close >= ?';
            $params[] = date('Y-m-d', strtotime($from));
        }
        if ($this->filterOn('close') && ($to = (string) input('close_to', '')) !== '' && strtotime($to)) {
            $where[] = 'd.expected_close <= ?';
            $params[] = date('Y-m-d', strtotime($to));
        }
        if ($this->filterOn('q') && ($q = trim((string) input('q', ''))) !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $where[] = "(d.title LIKE ? OR co.name LIKE ? OR CONCAT_WS(' ', c.first_name, c.last_name) LIKE ?)";
            array_push($params, $like, $like, $like);
        }
    }

    /** Ρυθμίσεις ευρετηρίου της λίστας ευκαιριών για τον τρέχοντα χρήστη */
    private function lv(): array
    {
        return ListViews::forCurrentUser('deals');
    }

    private function filterOn(string $key): bool
    {
        return ListViews::showFilter($this->lv(), $key);
    }

    public function index(): void
    {
        [$from, $params] = $this->query();
        $lvd = $this->lv()['defaults'];
        $sort = self::SORTS[isset($_GET['sort']) ? (string) $_GET['sort'] : $lvd['sort']] ?? 'd.created_at';
        $dir = (isset($_GET['sort']) ? input('dir') : $lvd['dir']) === 'asc' ? 'ASC' : 'DESC';

        $page = $this->paginate(
            $from,
            $params,
            "d.*, s.name AS stage_name, s.color AS stage_color, s.probability AS stage_probability, s.rotting_days,
             pl.name AS pipeline_name, co.name AS company_name, TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS contact_name,
             u.name AS owner_name, u.email AS owner_email, dbr.name AS branch_name",
            "{$sort} {$dir}, d.id DESC",
            (int) ($this->filterOn('per_page') && input('per_page') ? input('per_page') : $lvd['per_page'])
        );
        foreach ($page['items'] as &$d) {
            $st = ['probability' => $d['stage_probability'], 'rotting_days' => $d['rotting_days']];
            $d['effective_probability'] = $this->probability($d, $st);
            $d['rotting'] = $d['status'] === 'open' ? $this->rotting($d, $st) : 0;
        }
        unset($d);

        // Μετρήσεις/σύνολα ανά κατάσταση με τα ίδια φίλτρα (εκτός από status)
        $where = ['d.tenant_id = ?', 'd.deleted_at IS NULL'];
        $params = [$this->tid()];
        [$s, $p] = $this->scope('d.owner_id');
        $where[] = $s;
        array_push($params, ...$p);
        $this->commonFilters($where, $params);
        $counts = ['' => ['n' => 0, 'v' => 0.0], 'open' => ['n' => 0, 'v' => 0.0], 'won' => ['n' => 0, 'v' => 0.0], 'lost' => ['n' => 0, 'v' => 0.0]];
        foreach (db()->all(
            'SELECT d.status, COUNT(*) n, COALESCE(SUM(d.amount), 0) v FROM crm_deals d
             LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
             LEFT JOIN crm_contacts c ON c.id = d.contact_id AND c.tenant_id = d.tenant_id
             WHERE ' . implode(' AND ', $where) . ' GROUP BY d.status',
            $params
        ) as $r) {
            $counts[$r['status']] = ['n' => (int) $r['n'], 'v' => (float) $r['v']];
            $counts['']['n'] += (int) $r['n'];
            $counts['']['v'] += (float) $r['v'];
        }

        $pipelines = $this->pipelines();
        view('crm/deals/index', [
            'title'      => 'Ευκαιρίες',
            'page'       => $page,
            'counts'     => $counts,
            'tags'       => Tags::forEntities('deal', array_column($page['items'], 'id')),
            'cfList'     => CustomFields::fields('deal'),
            'cfValues'   => CustomFields::valuesFor('deal', array_column($page['items'], 'id')),
            'pipelines'  => $pipelines,
            'stages'     => $this->allStages(),
            'scopeLabel' => Scope::label(),
            'lv'         => $this->lv(),
        ]);
    }

    public function export(): void
    {
        [$from, $params] = $this->query();
        $rows = db()->all(
            "SELECT d.*, s.name AS stage_name, s.probability AS stage_probability, pl.name AS pipeline_name, co.name AS company_name,
                    TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS contact_name, u.name AS owner_name
             {$from} ORDER BY d.created_at DESC",
            $params
        );
        $ids = array_column($rows, 'id');
        $fields = CustomFields::fields('deal');
        $values = CustomFields::valuesFor('deal', $ids);
        $tags = Tags::forEntities('deal', $ids);
        Audit::log('crm.deals_exported', 'Εξαγωγή ' . count($rows) . ' ευκαιριών');

        $statuses = ['open' => 'Ανοιχτή', 'won' => 'Κερδισμένη', 'lost' => 'Χαμένη'];
        $priorities = ['low' => 'Χαμηλή', 'normal' => 'Κανονική', 'high' => 'Υψηλή'];
        $header = ['ID', 'Τίτλος', 'Pipeline', 'Στάδιο', 'Κατάσταση', 'Ποσό', 'Νόμισμα', 'Πιθανότητα %', 'Σταθμισμένη αξία', 'Αναμ. κλείσιμο',
            'Πελάτης', 'Επαφή', 'Υπεύθυνος', 'Πηγή', 'Προτεραιότητα', 'Λόγος απώλειας', 'Ετικέτες', 'Δημιουργία', 'Κλείσιμο'];
        foreach ($fields as $f) {
            $header[] = $f['label'];
        }
        $this->csv('deals-' . date('Ymd') . '.csv', $header, (function () use ($rows, $fields, $values, $tags, $statuses, $priorities) {
            foreach ($rows as $r) {
                $id = (int) $r['id'];
                $prob = $this->probability($r, ['probability' => $r['stage_probability']]);
                $line = [
                    $id, $r['title'], $r['pipeline_name'], $r['stage_name'], $statuses[$r['status']] ?? $r['status'],
                    number_el($r['amount'], 2), $r['currency'], $prob, number_el((float) $r['amount'] * $prob / 100, 2),
                    $r['expected_close'], $r['company_name'], $r['contact_name'], $r['owner_name'], Lists::label($r['source_id']),
                    $priorities[$r['priority']] ?? $r['priority'], Lists::label($r['lost_reason_id']),
                    implode(', ', array_column($tags[$id] ?? [], 'name')), $r['created_at'], $r['closed_at'],
                ];
                foreach ($fields as $f) {
                    $line[] = CustomFields::plain($f, $values[$id][$f['field_key']] ?? null);
                }
                yield $line;
            }
        })());
    }

    // ================================================================== Φόρμα
    public function create(): void
    {
        $tid = $this->tid();
        $pipelines = $this->pipelines();
        if (!$pipelines) {
            Session::toast('error', 'Δεν υπάρχει pipeline. Δημιουργήστε ένα από τις ρυθμίσεις CRM.');
            redirect('/crm/deals');
        }
        $pipeline = $this->resolvePipeline($pipelines, input('pipeline'));
        $stages = $this->stagesFor((int) $pipeline['id']);
        $stageId = (int) input('stage', 0);
        $stage = null;
        foreach ($stages as $s) {
            if ($s['kind'] === 'open' && ($stageId === 0 || (int) $s['id'] === $stageId)) {
                $stage = $s;
                break;
            }
        }

        $contact = ($cid = (int) input('contact_id', 0))
            ? db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name, company_id FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [$cid, $tid])
            : null;
        $companyId = (int) input('company_id', 0) ?: (int) ($contact['company_id'] ?? 0);
        $company = $companyId ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$companyId, $tid]) : null;

        $deal = [
            'pipeline_id' => (int) $pipeline['id'],
            'stage_id'    => $stage ? (int) $stage['id'] : null,
            'currency'    => tenant_setting('currency', 'EUR'),
            'priority'    => 'normal',
            'owner_id'    => $this->userId(),
            'contact_id'  => $contact['id'] ?? null,
            'company_id'  => $company['id'] ?? null,
            'branch_id'   => $this->branchOf(isset($company['id']) ? (int) $company['id'] : null, input('branch_id')),
            'title'       => $company ? $company['name'] . ' — ' : '',
        ];
        $this->form('Νέα ευκαιρία', $deal, $pipelines, $company, $contact, [], []);
    }

    public function store(): void
    {
        [$data, $stage] = $this->validated(null);
        $tid = $this->tid();
        $data['tenant_id'] = $tid;
        $data['status'] = 'open';
        $data['stage_changed_at'] = now();
        $data['position'] = (int) db()->value(
            'SELECT COALESCE(MAX(position), -1) + 1 FROM crm_deals WHERE tenant_id = ? AND stage_id = ? AND deleted_at IS NULL',
            [$tid, $stage['id']]
        );
        $data['created_by'] = $this->userId();
        $data['created_at'] = now();
        $id = db()->insert('crm_deals', $data);
        CustomFields::save('deal', $id, $_POST['cf'] ?? []);
        Tags::sync('deal', $id, (string) input('tags', ''));

        Audit::log('crm.deal_created', "Νέα ευκαιρία: {$data['title']} (" . money($data['amount'], $data['currency']) . ')', 'deal', $id);
        Events::emit('deal.created', 'deal', $id, $this->payload($id));

        Session::toast('success', 'Η ευκαιρία δημιουργήθηκε.');
        redirect(input('_next') === 'new' ? '/crm/deals/create?pipeline=' . $data['pipeline_id'] : "/crm/deals/{$id}");
    }

    public function edit(string $id): void
    {
        $d = $this->findScoped('crm_deals', (int) $id);
        $tid = $this->tid();
        $company = $d['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$d['company_id'], $tid]) : null;
        $contact = $d['contact_id'] ? db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name, company_id FROM crm_contacts WHERE id = ? AND tenant_id = ?", [$d['contact_id'], $tid]) : null;
        $this->form('Επεξεργασία ευκαιρίας', $d, $this->pipelines(), $company, $contact, CustomFields::values('deal', (int) $d['id']), Tags::names('deal', (int) $d['id']));
    }

    private function form(string $title, array $deal, array $pipelines, ?array $company, ?array $contact, array $cfValues, array $tagNames): void
    {
        // Στάδια ανά pipeline για το εξαρτώμενο select (μόνο ανοιχτά + το τρέχον, αν είναι κλειστό)
        $map = [];
        foreach ($this->allStages() as $s) {
            if ($s['kind'] !== 'open' && (int) $s['id'] !== (int) ($deal['stage_id'] ?? 0)) {
                continue;
            }
            $map[(int) $s['pipeline_id']][] = [
                'id' => (int) $s['id'], 'name' => $s['name'], 'kind' => $s['kind'], 'probability' => (int) $s['probability'], 'color' => $s['color'],
            ];
        }
        view('crm/deals/form', [
            'title'     => $title,
            'deal'      => $deal,
            'pipelines' => $pipelines,
            'stageMap'  => $map,
            'company'   => $company,
            'branchId'  => (int) old('branch_id', $deal['branch_id'] ?? 0),
            'branches'  => !empty($company['id']) ? $this->companyBranches((int) $company['id']) : [],
            'contact'   => $contact,
            'cfValues'  => $cfValues,
            'tagNames'  => $tagNames,
        ]);
    }

    public function update(string $id): void
    {
        $before = $this->findScoped('crm_deals', (int) $id);
        $did = (int) $before['id'];
        [$data, $stage] = $this->validated($before);
        unset($data['pipeline_id'], $data['stage_id']);

        db()->update('crm_deals', $data, 'id = ? AND tenant_id = ?', [$did, $this->tid()]);
        $changes = Audit::diff($before, $data, self::FIELDS) + CustomFields::save('deal', $did, $_POST['cf'] ?? []);
        $tagsBefore = Tags::names('deal', $did);
        Tags::sync('deal', $did, (string) input('tags', ''));
        $tagsAfter = Tags::names('deal', $did);
        if ($tagsBefore !== $tagsAfter) {
            $changes['tags'] = ['from' => implode(', ', $tagsBefore) ?: null, 'to' => implode(', ', $tagsAfter) ?: null];
        }
        if ($changes) {
            Audit::log('crm.deal_updated', "Ενημέρωση ευκαιρίας: {$data['title']}", 'deal', $did, ['changes' => $changes]);
            Events::emit('deal.updated', 'deal', $did, $this->payload($did), $changes);
        }

        // Αλλαγή σταδίου/pipeline από τη φόρμα → κοινή ροή μετακίνησης
        if ((int) $stage['id'] !== (int) $before['stage_id']) {
            $fresh = db()->first('SELECT * FROM crm_deals WHERE id = ? AND tenant_id = ?', [$did, $this->tid()]);
            $this->moveTo($fresh, $stage, null);
        }
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect("/crm/deals/{$did}");
    }

    // ================================================================== Καρτέλα
    public function show(string $id): void
    {
        $d = $this->findScoped('crm_deals', (int) $id);
        Audit::view('deal', (int) $d['id'], (string) $d['title']);
        $tid = $this->tid();
        $did = (int) $d['id'];
        $pipeline = db()->first('SELECT * FROM crm_pipelines WHERE id = ? AND tenant_id = ?', [$d['pipeline_id'], $tid]);
        $stages = $this->stagesFor((int) $d['pipeline_id']);
        $stage = null;
        foreach ($stages as $s) {
            if ((int) $s['id'] === (int) $d['stage_id']) {
                $stage = $s;
            }
        }
        $stage ??= ['id' => $d['stage_id'], 'name' => '—', 'color' => '#94a3b8', 'probability' => 0, 'kind' => $d['status'], 'rotting_days' => null];

        $company = $d['company_id'] ? db()->first('SELECT id, name, email, phone, city FROM crm_companies WHERE id = ? AND tenant_id = ?', [$d['company_id'], $tid]) : null;
        $branch = !empty($d['branch_id']) ? db()->first('SELECT id, name, trade_name, city FROM crm_branches WHERE id = ? AND tenant_id = ?', [$d['branch_id'], $tid]) : null;
        $contact = $d['contact_id'] ? db()->first('SELECT id, first_name, last_name, email, phone, mobile, job_title FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$d['contact_id'], $tid]) : null;
        $owner = $d['owner_id'] ? db()->first('SELECT id, name, email FROM users WHERE id = ?', [$d['owner_id']]) : null;

        $documents = can_any(['crm.quotes.view', 'crm.invoices.view']) ? db()->all(
            'SELECT id, type, number, status, total, currency, issue_date FROM crm_documents
             WHERE tenant_id = ? AND deal_id = ? AND deleted_at IS NULL ORDER BY issue_date DESC LIMIT 50',
            [$tid, $did]
        ) : [];
        $documents = array_values(array_filter($documents, static fn ($x) => can("crm.{$x['type']}s.view")));

        $prob = $this->probability($d, $stage);
        $since = $d['stage_changed_at'] ?: $d['created_at'];
        view('crm/deals/show', [
            'title'       => $d['title'],
            'd'           => $d,
            'pipeline'    => $pipeline,
            'stages'      => $stages,
            'stage'       => $stage,
            'company'     => $company,
            'branch'      => $branch,
            'contact'     => $contact,
            'owner'       => $owner,
            'probability' => $prob,
            'weighted'    => (float) $d['amount'] * $prob / 100,
            'ageDays'     => $this->daysSince($d['created_at']),
            'stageDays'   => $this->daysSince($since),
            'rotting'     => $d['status'] === 'open' ? $this->rotting($d, $stage) : 0,
            'documents'   => $documents,
            'lostReasons' => Lists::get('lost_reason'),
            'tags'        => Tags::forEntities('deal', [$did])[$did] ?? [],
            'cfFields'    => CustomFields::fields('deal'),
            'cfValues'    => CustomFields::values('deal', $did),
            'timeline'    => can('crm.activities.view') ? Timeline::activities('deal', $did) : ['open' => [], 'done' => []],
            'history'     => Timeline::history('deal', $did),
        ]);
    }

    public function destroy(string $id): void
    {
        $d = $this->findScoped('crm_deals', (int) $id);
        $payload = $this->payload((int) $d['id']);
        db()->update('crm_deals', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$d['id'], $this->tid()]);
        Audit::log('crm.deal_deleted', "Διαγραφή ευκαιρίας: {$d['title']}", 'deal', $d['id']);
        Events::emit('deal.deleted', 'deal', (int) $d['id'], $payload);
        Session::toast('success', 'Η ευκαιρία διαγράφηκε.');
        redirect('/crm/deals');
    }

    // ================================================================== Μετακινήσεις
    /** POST /crm/deals/{id}/move  {stage_id, position?, lost_reason_id?, lost_note?} (JSON ή φόρμα) */
    public function move(string $id): void
    {
        $deal = $this->findScoped('crm_deals', (int) $id);
        $stage = $this->stageOf((int) input('stage_id', 0), (int) $deal['pipeline_id']);
        if (!$stage) {
            $this->fail('Μη έγκυρο στάδιο για αυτό το pipeline.');
        }
        $pos = input('position');
        $position = $pos === null || $pos === '' ? null : max(0, (int) $pos);
        [$reason, $note] = $stage['kind'] === 'lost' ? $this->lostInput() : [null, null];

        $this->respondMoved($this->moveTo($deal, $stage, $position, $reason, $note));
    }

    public function won(string $id): void
    {
        $deal = $this->findScoped('crm_deals', (int) $id);
        $stage = $this->firstOfKind($this->stagesFor((int) $deal['pipeline_id']), 'won');
        if (!$stage) {
            $this->fail('Το pipeline δεν έχει στάδιο «Κερδισμένη».');
        }
        $this->respondMoved($this->moveTo($deal, $stage, null));
    }

    public function lost(string $id): void
    {
        $deal = $this->findScoped('crm_deals', (int) $id);
        $stage = $this->firstOfKind($this->stagesFor((int) $deal['pipeline_id']), 'lost');
        if (!$stage) {
            $this->fail('Το pipeline δεν έχει στάδιο «Χαμένη».');
        }
        [$reason, $note] = $this->lostInput();
        $this->respondMoved($this->moveTo($deal, $stage, null, $reason, $note));
    }

    public function reopen(string $id): void
    {
        $deal = $this->findScoped('crm_deals', (int) $id);
        $stage = $this->firstOfKind($this->stagesFor((int) $deal['pipeline_id']), 'open');
        if (!$stage) {
            $this->fail('Το pipeline δεν έχει ανοιχτά στάδια.');
        }
        $this->respondMoved($this->moveTo($deal, $stage, null));
    }

    /**
     * Η ΜΟΝΑΔΙΚΗ ροή αλλαγής σταδίου: κατάσταση, ημερομηνίες, λόγος απώλειας, σειρά στη στήλη,
     * audit log και events (deal.stage_changed / deal.won / deal.lost).
     * $stage έχει ήδη ελεγχθεί ότι ανήκει στον οργανισμό.
     */
    private function moveTo(array $deal, array $stage, ?int $position, ?int $lostReasonId = null, ?string $lostNote = null): array
    {
        $tid = $this->tid();
        $did = (int) $deal['id'];
        $fromStage = $this->stageOf((int) $deal['stage_id']);
        $stageChanged = (int) $deal['stage_id'] !== (int) $stage['id'];
        $kind = $stage['kind'];

        $set = ['stage_id' => (int) $stage['id'], 'pipeline_id' => (int) $stage['pipeline_id'], 'status' => $kind];
        if ($stageChanged) {
            $set['stage_changed_at'] = now();
        }
        if ($kind === 'open') {
            $set += ['closed_at' => null, 'lost_reason_id' => null, 'lost_note' => null];
        } else {
            $set['closed_at'] = $deal['status'] === $kind && $deal['closed_at'] ? $deal['closed_at'] : now();
            $set['lost_reason_id'] = $kind === 'lost' ? $lostReasonId : null;
            $set['lost_note'] = $kind === 'lost' ? $lostNote : null;
        }

        db()->transaction(function () use ($tid, $did, $stage, $position, &$set) {
            // Νέα σειρά στη στήλη προορισμού
            $siblings = db()->all(
                'SELECT id, position FROM crm_deals WHERE tenant_id = ? AND stage_id = ? AND deleted_at IS NULL AND id <> ? ORDER BY position, id',
                [$tid, $stage['id'], $did]
            );
            $index = $position === null ? count($siblings) : min($position, count($siblings));
            array_splice($siblings, $index, 0, [['id' => $did, 'position' => null]]);
            foreach ($siblings as $i => $row) {
                if ((int) $row['id'] === $did) {
                    $set['position'] = $i;
                } elseif ((int) $row['position'] !== $i) {
                    db()->update('crm_deals', ['position' => $i], 'id = ? AND tenant_id = ?', [$row['id'], $tid]);
                }
            }
            db()->update('crm_deals', $set, 'id = ? AND tenant_id = ?', [$did, $tid]);
        });

        $statusChanged = $deal['status'] !== $kind;
        $fromName = $fromStage['name'] ?? '—';
        $changes = [];
        if ($stageChanged) {
            $changes['stage_id'] = ['from' => (int) $deal['stage_id'], 'to' => (int) $stage['id']];
        }
        if ($statusChanged) {
            $changes['status'] = ['from' => $deal['status'], 'to' => $kind];
        }
        if ($kind === 'lost' && ((int) $deal['lost_reason_id'] !== (int) $lostReasonId || (string) $deal['lost_note'] !== (string) $lostNote)) {
            $changes['lost_reason_id'] = ['from' => $deal['lost_reason_id'], 'to' => $lostReasonId];
        }

        if ($changes) {
            $statusLabels = ['open' => 'Ανοιχτή', 'won' => 'Κερδισμένη', 'lost' => 'Χαμένη'];
            $auditChanges = [];
            if ($stageChanged) {
                $auditChanges['stage_id'] = ['from' => $fromName, 'to' => $stage['name']];
            }
            if ($statusChanged) {
                $auditChanges['status'] = ['from' => $statusLabels[$deal['status']] ?? $deal['status'], 'to' => $statusLabels[$kind]];
            }
            if (isset($changes['lost_reason_id'])) {
                $auditChanges['lost_reason'] = ['from' => Lists::label($deal['lost_reason_id']), 'to' => Lists::label($lostReasonId) ?? ($lostNote ?: null)];
            }
            $desc = match (true) {
                $statusChanged && $kind === 'won'  => "Η ευκαιρία κερδήθηκε: {$deal['title']}",
                $statusChanged && $kind === 'lost' => "Η ευκαιρία χάθηκε: {$deal['title']}" . (($r = Lists::label($lostReasonId)) ? " ({$r})" : ''),
                $statusChanged                     => "Επαναφορά ευκαιρίας: {$deal['title']} → {$stage['name']}",
                default                            => "Αλλαγή σταδίου: {$deal['title']} ({$fromName} → {$stage['name']})",
            };
            Audit::log('crm.deal_stage_changed', $desc, 'deal', $did, ['changes' => $auditChanges]);

            $payload = $this->payload($did) + ['from_stage_id' => (int) $deal['stage_id'], 'from_stage_name' => $fromName, 'to_stage_name' => $stage['name']];
            if ($stageChanged) {
                Events::emit('deal.stage_changed', 'deal', $did, $payload, $changes);
            }
            if ($statusChanged && $kind === 'won') {
                Events::emit('deal.won', 'deal', $did, $payload, $changes);
            } elseif ($statusChanged && $kind === 'lost') {
                Events::emit('deal.lost', 'deal', $did, $payload, $changes);
            }
        }

        return [
            'id'             => $did,
            'stage_id'       => (int) $stage['id'],
            'stage_name'     => $stage['name'],
            'stage_color'    => $stage['color'],
            'status'         => $kind,
            'position'       => $set['position'] ?? null,
            'probability'    => $this->probability($deal, $stage),
            'changed'        => (bool) $changes,
            'status_changed' => $statusChanged,
        ];
    }

    private function respondMoved(array $r): never
    {
        $msg = match (true) {
            $r['status_changed'] && $r['status'] === 'won'  => 'Συγχαρητήρια! Η ευκαιρία κερδήθηκε.',
            $r['status_changed'] && $r['status'] === 'lost' => 'Η ευκαιρία σημειώθηκε ως χαμένη.',
            $r['status_changed']                            => "Η ευκαιρία άνοιξε ξανά στο στάδιο «{$r['stage_name']}».",
            $r['changed']                                   => "Μετακινήθηκε στο στάδιο «{$r['stage_name']}».",
            default                                         => 'Η σειρά ενημερώθηκε.',
        };
        if (is_ajax()) {
            json(['ok' => true, 'message' => $msg, 'deal' => $r]);
        }
        Session::toast($r['status'] === 'lost' && $r['status_changed'] ? 'info' : 'success', $msg);
        redirect("/crm/deals/{$r['id']}");
    }

    /** Λόγος απώλειας (υποχρεωτικός όταν ο οργανισμός έχει ορίσει λόγους) + σημείωση */
    private function lostInput(): array
    {
        $reason = Lists::valid('lost_reason', input('lost_reason_id'));
        if (!$reason && Lists::get('lost_reason')) {
            $this->fail('Επιλέξτε λόγο απώλειας.', 'lost_reason_id');
        }
        $note = trim((string) input('lost_note', ''));
        return [$reason, $note !== '' ? mb_substr($note, 0, 255) : null];
    }

    /** Σφάλμα: JSON 422 για AJAX, αλλιώς toast + πίσω */
    private function fail(string $message, ?string $field = null): never
    {
        if (is_ajax()) {
            json(['error' => $message] + ($field ? ['errors' => [$field => $message]] : []), 422);
        }
        if ($field) {
            Session::flash('_errors', [$field => $message]);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
        }
        Session::toast('error', $message);
        back();
    }

    // ================================================================== Βοηθητικά
    /** @return array{0: array, 1: array} [δεδομένα για τη βάση, στάδιο] */
    private function validated(?array $current): array
    {
        $data = $this->validateWithFields([
            'title'          => 'required|max:190',
            'pipeline_id'    => 'required|integer',
            'stage_id'       => 'required|integer',
            'amount'         => 'nullable|numeric|max:20',
            'currency'       => 'nullable|in:' . implode(',', self::CURRENCIES),
            'expected_close' => 'nullable|date',
            'probability'    => 'nullable|between:0,100',
            'company_id'     => 'nullable|integer',
            'branch_id'      => 'nullable|integer',
            'contact_id'     => 'nullable|integer',
            'owner_id'       => 'nullable|integer',
            'source_id'      => 'nullable|integer',
            'priority'       => 'required|in:low,normal,high',
            'description'    => 'nullable|max:10000',
        ], 'deal');
        unset($data['_cf']);

        // Pipeline και στάδιο του οργανισμού, συμβατά μεταξύ τους
        $stage = $this->stageOf((int) $data['stage_id'], (int) $data['pipeline_id']);
        if (!$stage) {
            $this->fail('Το στάδιο δεν ανήκει στο επιλεγμένο pipeline.', 'stage_id');
        }
        if ($stage['kind'] !== 'open' && (!$current || (int) $current['stage_id'] !== (int) $stage['id'])) {
            $this->fail('Για να κλείσετε την ευκαιρία χρησιμοποιήστε τα κουμπιά «Κερδισμένη» / «Χαμένη».', 'stage_id');
        }

        $tid = $this->tid();
        $data['contact_id'] = $this->liveOrNull('crm_contacts', $data['contact_id']);
        $data['company_id'] = $this->liveOrNull('crm_companies', $data['company_id']);
        if ($data['contact_id'] && !$data['company_id']) {
            $data['company_id'] = ((int) db()->value('SELECT company_id FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$data['contact_id'], $tid])) ?: null;
        }
        $data['branch_id'] = $this->branchOf($data['company_id'], $data['branch_id'] ?? null);
        $data['owner_id'] = $this->memberOrNull($data['owner_id']);
        $data['source_id'] = Lists::valid('source', $data['source_id']);
        // Ποσό ως string 2 δεκαδικών (σύγκριση με DECIMAL στο diff)
        $data['amount'] = number_format(max(0, parse_decimal($data['amount'] ?? '')), 2, '.', '');
        $data['currency'] = $data['currency'] ?: (tenant_setting('currency', 'EUR') ?: 'EUR');
        $data['probability'] = $data['probability'] !== null ? (int) $data['probability'] : null;
        $data['expected_close'] = $data['expected_close'] ? date('Y-m-d', strtotime($data['expected_close'])) : null;
        $data['pipeline_id'] = (int) $stage['pipeline_id'];
        $data['stage_id'] = (int) $stage['id'];
        return [$data, $stage];
    }

    /** Συσχετισμένη εγγραφή του οργανισμού που δεν έχει διαγραφεί */
    private function liveOrNull(string $table, mixed $id): ?int
    {
        $id = (int) $id;
        return $id > 0 && db()->value("SELECT 1 FROM `{$table}` WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [$id, $this->tid()]) ? $id : null;
    }

    private function ownerFilter(array &$where, array &$params): void
    {
        $owner = input('owner');
        if ($owner === 'me') {
            $where[] = 'd.owner_id = ?';
            $params[] = $this->userId();
        } elseif ($owner === 'none') {
            $where[] = 'd.owner_id IS NULL';
        } elseif ($owner !== null && $owner !== '' && $owner !== 'all') {
            $where[] = 'd.owner_id = ?';
            $params[] = (int) $owner;
        }
    }

    private function pipelines(): array
    {
        return db()->all('SELECT * FROM crm_pipelines WHERE tenant_id = ? ORDER BY position, name', [$this->tid()]);
    }

    /** Επιλεγμένο (αν ανήκει στον οργανισμό) → προεπιλεγμένο → πρώτο */
    private function resolvePipeline(array $pipelines, mixed $id): ?array
    {
        $byId = array_column($pipelines, null, 'id');
        if ($id && isset($byId[(int) $id])) {
            return $byId[(int) $id];
        }
        foreach ($pipelines as $p) {
            if ((int) $p['is_default'] === 1) {
                return $p;
            }
        }
        return $pipelines[0] ?? null;
    }

    private function stagesFor(int $pipelineId): array
    {
        return db()->all('SELECT * FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ? ORDER BY position, id', [$this->tid(), $pipelineId]);
    }

    private function allStages(): array
    {
        return db()->all(
            'SELECT s.* FROM crm_stages s JOIN crm_pipelines p ON p.id = s.pipeline_id AND p.tenant_id = s.tenant_id
             WHERE s.tenant_id = ? ORDER BY p.position, p.name, s.position, s.id',
            [$this->tid()]
        );
    }

    /** Στάδιο του οργανισμού (προαιρετικά: συγκεκριμένου pipeline) */
    private function stageOf(int $stageId, ?int $pipelineId = null): ?array
    {
        if ($stageId <= 0) {
            return null;
        }
        $sql = 'SELECT s.* FROM crm_stages s JOIN crm_pipelines p ON p.id = s.pipeline_id AND p.tenant_id = s.tenant_id WHERE s.id = ? AND s.tenant_id = ?';
        $params = [$stageId, $this->tid()];
        if ($pipelineId !== null) {
            $sql .= ' AND s.pipeline_id = ?';
            $params[] = $pipelineId;
        }
        return db()->first($sql, $params);
    }

    private function firstOfKind(array $stages, string $kind): ?array
    {
        foreach ($stages as $s) {
            if ($s['kind'] === $kind) {
                return $s;
            }
        }
        return null;
    }

    /** Πιθανότητα: override της ευκαιρίας ή του σταδίου */
    private function probability(array $deal, array $stage): int
    {
        $p = $deal['probability'] ?? null;
        return (int) ($p !== null && $p !== '' ? $p : ($stage['probability'] ?? 0));
    }

    /** Ημέρες αδράνειας αν η ευκαιρία «σαπίζει» στο στάδιο, αλλιώς 0 */
    private function rotting(array $deal, array $stage): int
    {
        $limit = isset($stage['rotting_days']) && $stage['rotting_days'] !== null && $stage['rotting_days'] !== ''
            ? (int) $stage['rotting_days']
            : (int) tenant_setting('deal_rotting_days', '14');
        if ($limit <= 0) {
            return 0;
        }
        $days = $this->daysSince($deal['stage_changed_at'] ?: $deal['created_at']);
        return $days > $limit ? $days : 0;
    }

    private function daysSince(?string $date): int
    {
        return $date ? max(0, (int) floor((time() - strtotime($date)) / 86400)) : 0;
    }

    /** Δεδομένα για αυτοματισμούς/webhooks */
    private function payload(int $id): array
    {
        $d = db()->first(
            "SELECT d.*, co.name AS company_name, TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS contact_name,
                    c.email AS contact_email, u.name AS owner_name, u.email AS owner_email,
                    s.name AS stage_name, s.kind AS stage_kind, s.probability AS stage_probability, pl.name AS pipeline_name
             FROM crm_deals d
             LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
             LEFT JOIN crm_contacts c ON c.id = d.contact_id AND c.tenant_id = d.tenant_id
             LEFT JOIN users u ON u.id = d.owner_id
             LEFT JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
             LEFT JOIN crm_pipelines pl ON pl.id = d.pipeline_id AND pl.tenant_id = d.tenant_id
             WHERE d.id = ? AND d.tenant_id = ?",
            [$id, $this->tid()]
        ) ?? [];
        if ($d) {
            $d['effective_probability'] = $this->probability($d, ['probability' => $d['stage_probability']]);
            $d['source'] = Lists::label($d['source_id']);
            $d['lost_reason'] = Lists::label($d['lost_reason_id']);
        }
        $d['tags'] = Tags::names('deal', $id);
        $d['custom'] = CustomFields::values('deal', $id);
        return $d;
    }
}
