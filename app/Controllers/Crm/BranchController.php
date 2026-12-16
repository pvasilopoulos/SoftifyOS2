<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\FieldCatalog;
use App\Crm\ListViews;
use App\Crm\Lists;
use App\Crm\Scope;

/**
 * Υποκαταστήματα πελατών και χώροι ανά υποκατάστημα.
 * Ορατότητα: ό,τι ισχύει για τον πελάτη (υπεύθυνος του πελάτη / Scope).
 * Δικαιώματα: crm.companies.view για προβολή, crm.companies.edit για αλλαγές.
 */
final class BranchController extends CrmController
{
    private const BRANCH_RULES = [
        'name'            => 'required|max:150',
        'trade_name'      => 'nullable|max:150',
        'code'            => 'nullable|max:40',
        'is_headquarters' => 'nullable|in:1',
        'address'         => 'nullable|max:190',
        'city'            => 'nullable|max:100',
        'postal_code'     => 'nullable|max:20',
        'region_id'       => 'nullable|integer',
        'country'         => 'nullable|max:80',
        'phone'           => 'nullable|max:40',
        'email'           => 'nullable|email|max:190',
        'contact_id'      => 'nullable|integer',
        'opening_hours'   => 'nullable|max:190',
        'notes'           => 'nullable|max:5000',
        'active'          => 'nullable|in:1',
    ] + self::OPS_RULES;

    /** Λειτουργία & σύμβαση: κοινά πεδία υποκαταστήματος και χώρου */
    private const OPS_RULES = [
        'season_months'     => 'nullable|between:1,12',
        'fee_schedule_id'   => 'nullable|integer',
        'start_year'        => 'nullable|between:1900,2100',
        'end_year'          => 'nullable|between:1900,2100',
        'ongoing_status_id' => 'nullable|integer',
        'drive_id'          => 'nullable|integer',
    ];

    private const SPACE_RULES = [
        'name'     => 'required|max:150',
        'trade_name' => 'nullable|max:150',
        'code'     => 'nullable|max:40',
        'type_id'  => 'nullable|integer',
        'floor'    => 'nullable|max:20',
        'area_m2'  => 'nullable|numeric',
        'capacity' => 'nullable|between:0,1000000',
        'notes'    => 'nullable|max:5000',
        'active'   => 'nullable|in:1',
    ] + self::OPS_RULES;

    // ------------------------------------------------------------------ Λίστα όλων των υποκαταστημάτων
    /** Ταξινομήσεις: ειδικές + ενσωματωμένα πεδία υποκαταστήματος/πελάτη του καταλόγου */
    private const SORTS = [
        'company' => 'co.name', 'name' => 'b.name', 'city' => 'b.city', 'spaces' => 'spaces', 'area' => 'area',
        'capacity' => 'capacity', 'created_at' => 'b.created_at',
    ];

    public function index(): void
    {
        $tid = $this->tid();
        $lv = ListViews::forCurrentUser('branches');
        $on = static fn (string $k) => ListViews::showFilter($lv, $k);
        [$ss, $sp] = $this->scope('co.owner_id');
        $where = ['b.tenant_id = ?', 'b.deleted_at IS NULL', 'co.deleted_at IS NULL', $ss];
        $params = [$tid, ...$sp];

        $q = $on('q') ? trim((string) input('q', '')) : '';
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $where[] = '(b.name LIKE ? OR b.trade_name LIKE ? OR b.code LIKE ? OR b.address LIKE ? OR b.city LIKE ? OR co.name LIKE ? OR co.trade_name LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }
        if ($on('city') && ($city = trim((string) input('city', ''))) !== '') {
            $where[] = 'b.city = ?';
            $params[] = $city;
        }
        if (($cid = (int) input('company', 0)) > 0) {
            $where[] = 'b.company_id = ?';
            $params[] = $cid;
        }
        $status = $on('status') ? (string) input('status', 'active') : 'all';
        if ($status === 'active') {
            $where[] = 'b.active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'b.active = 0';
        }
        // Φίλτρα πεδίων: υποκατάστημα, πελάτης, χώροι (και δικά σας πεδία)
        $ff = array_map(static fn ($k) => substr($k, 3), array_filter($lv['filters'] ?? [], static fn ($k) => str_starts_with($k, 'ff:')));
        [$fw, $fp] = FieldCatalog::where('br', ['br' => 'b', 'co' => 'co'], array_values($ff));
        array_push($where, ...$fw);
        array_push($params, ...$fp);

        // Ταξινόμηση & σελίδα: URL ή προεπιλογές ευρετηρίου
        $d = $lv['defaults'];
        $sortKey = isset($_GET['sort']) ? (string) $_GET['sort'] : (string) $d['sort'];
        $dir = isset($_GET['sort']) ? (input('dir') === 'asc' ? 'ASC' : 'DESC') : ($d['dir'] === 'asc' ? 'ASC' : 'DESC');
        $sort = self::SORTS[$sortKey] ?? null;
        if (!$sort && ($cf = FieldCatalog::get($sortKey)) && !$cf['cf'] && in_array($cf['level'], ['br', 'co'], true)) {
            $sort = ($cf['level'] === 'br' ? 'b.' : 'co.') . $cf['field'];
        }
        $sort ??= 'co.name';
        $per = $on('per_page') && input('per_page') ? (int) input('per_page') : (int) $d['per_page'];

        $page = $this->paginate(
            'FROM crm_branches b JOIN crm_companies co ON co.id = b.company_id AND co.tenant_id = b.tenant_id
             LEFT JOIN crm_contacts c ON c.id = b.contact_id AND c.deleted_at IS NULL
             WHERE ' . implode(' AND ', $where),
            $params,
            "b.*, co.name AS company_name, CONCAT(c.first_name, ' ', c.last_name) AS contact_name,
             (SELECT COUNT(*) FROM crm_spaces s WHERE s.branch_id = b.id AND s.deleted_at IS NULL) AS spaces,
             (SELECT COALESCE(SUM(s.area_m2), 0) FROM crm_spaces s WHERE s.branch_id = b.id AND s.deleted_at IS NULL) AS area,
             (SELECT COALESCE(SUM(s.capacity), 0) FROM crm_spaces s WHERE s.branch_id = b.id AND s.deleted_at IS NULL) AS capacity",
            "{$sort} {$dir}, co.name, b.is_headquarters DESC, b.name",
            $per
        );
        $bids = array_map(static fn ($b) => (int) $b['id'], $page['items']);
        $coIds = array_values(array_unique(array_map(static fn ($b) => (int) $b['company_id'], $page['items'])));
        $companies = [];
        if ($coIds) {
            foreach (db()->all('SELECT * FROM crm_companies WHERE tenant_id = ? AND id IN (' . \App\Core\Database::in($coIds) . ')', [$tid, ...$coIds]) as $co) {
                $companies[(int) $co['id']] = $co;
            }
        }

        view('crm/branches/index', [
            'title'     => 'Υποκαταστήματα',
            'page'      => $page,
            'lv'        => $lv,
            'lvMeta'    => ListViews::resolve('branches'),
            'status'    => $status,
            'companies' => $companies,
            'cfList'    => CustomFields::fields('branch'),
            'cfBranch'  => CustomFields::valuesFor('branch', $bids),
            'cfCompany' => CustomFields::valuesFor('company', $coIds),
            'cities'    => db()->all(
                "SELECT b.city, COUNT(*) c FROM crm_branches b WHERE b.tenant_id = ? AND b.deleted_at IS NULL AND b.city IS NOT NULL AND b.city <> '' GROUP BY b.city ORDER BY b.city",
                [$tid]
            ),
            'company' => $cid > 0 ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$cid, $tid]) : null,
        ]);
    }

    // ------------------------------------------------------------------ Υποκατάστημα
    /** Σελίδα νέου υποκαταστήματος (το πρώτο προσυμπληρώνεται ως «Κεντρικό» με τα στοιχεία του πελάτη) */
    public function create(string $companyId): void
    {
        $co = $this->findScoped('crm_companies', (int) $companyId);
        $first = !db()->value('SELECT 1 FROM crm_branches WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL', [$this->tid(), $co['id']]);
        $branch = $first
            ? ['is_headquarters' => 1, 'name' => 'Κεντρικό', 'address' => $co['address'], 'city' => $co['city'], 'postal_code' => $co['postal_code'],
               'region_id' => $co['region_id'] ?? null, 'phone' => $co['phone'], 'email' => $co['email'], 'country' => $co['country'], 'active' => 1]
            : ['active' => 1, 'country' => $co['country'] ?: 'Ελλάδα', 'region_id' => $co['region_id'] ?? null];
        $this->branchForm('Νέο υποκατάστημα', $branch, $co, []);
    }

    public function edit(string $id): void
    {
        [$b, $co] = $this->branch((int) $id);
        $this->branchForm('Επεξεργασία υποκαταστήματος', $b, $co, CustomFields::values('branch', (int) $b['id']));
    }

    private function branchForm(string $title, array $branch, array $co, array $cfValues): void
    {
        view('crm/branches/form', [
            'title'    => $title . ' · ' . $co['name'],
            'heading'  => $title,
            'branch'   => $branch,
            'co'       => $co,
            'contacts' => $this->companyContacts((int) $co['id']),
            'cfValues' => $cfValues,
        ]);
    }

    public function store(string $companyId): void
    {
        $co = $this->findScoped('crm_companies', (int) $companyId);
        $data = $this->branchData((int) $co['id']);
        $this->checkCustom('branch', "/crm/companies/{$co['id']}#branches");
        $data += ['tenant_id' => $this->tid(), 'company_id' => $co['id'], 'created_by' => $this->userId(), 'created_at' => now()];

        $id = db()->transaction(function () use ($data, $co) {
            if ($data['is_headquarters']) {
                $this->clearHeadquarters((int) $co['id']);
            }
            return db()->insert('crm_branches', $data);
        });
        CustomFields::save('branch', (int) $id, (array) ($_POST['cf'] ?? []));
        Audit::log('crm.branch_created', "Νέο υποκατάστημα «{$data['name']}» στον πελάτη {$co['name']}", 'company', $co['id'], ['branch_id' => $id]);
        Events::emit('branch.created', 'branch', (int) $id, $this->eventPayload((int) $id));
        Session::toast('success', "Το υποκατάστημα «{$data['name']}» δημιουργήθηκε.");
        redirect("/crm/branches/{$id}");
    }

    public function show(string $id): void
    {
        [$b, $co] = $this->branch((int) $id);
        $spaces = db()->all(
            'SELECT s.* FROM crm_spaces s WHERE s.tenant_id = ? AND s.branch_id = ? AND s.deleted_at IS NULL ORDER BY s.position, s.name',
            [$this->tid(), $b['id']]
        );
        $contact = $b['contact_id'] ? db()->first(
            'SELECT id, first_name, last_name, email, phone, mobile, job_title FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL',
            [$b['contact_id'], $this->tid()]
        ) : null;

        $byType = [];
        foreach ($spaces as $s) {
            $k = (int) $s['type_id'];
            $byType[$k] = ($byType[$k] ?? 0) + 1;
        }

        view('crm/branches/show', [
            'title'    => $b['name'] . ' · ' . $co['name'],
            'b'        => $b,
            'co'       => $co,
            'contact'  => $contact,
            'spaces'   => $spaces,
            'byType'   => $byType,
            'stats'    => \App\Crm\Sites::summarize($spaces),
            'contacts' => $this->companyContacts((int) $co['id']),
            'siblings' => db()->all(
                'SELECT id, name, is_headquarters FROM crm_branches WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL ORDER BY is_headquarters DESC, name',
                [$this->tid(), $co['id']]
            ),
            'canEdit'  => can('crm.companies.edit'),
            'cfBranch' => CustomFields::values('branch', (int) $b['id']),
            'cfSpaceFields' => CustomFields::fields('space'),
            'cfSpaces' => CustomFields::valuesFor('space', array_map(static fn ($s) => (int) $s['id'], $spaces)),
        ]);
    }

    public function update(string $id): void
    {
        [$b, $co] = $this->branch((int) $id);
        $data = $this->branchData((int) $co['id']);
        $this->checkCustom('branch', "/crm/branches/{$b['id']}");
        db()->transaction(function () use ($data, $b, $co) {
            if ($data['is_headquarters'] && !$b['is_headquarters']) {
                $this->clearHeadquarters((int) $co['id']);
            }
            db()->update('crm_branches', $data, 'id = ? AND tenant_id = ?', [$b['id'], $this->tid()]);
        });
        $changes = Audit::diff($b, $data, array_keys($data)) + CustomFields::save('branch', (int) $b['id'], (array) ($_POST['cf'] ?? []));
        if ($changes) {
            Audit::log('crm.branch_updated', "Ενημέρωση υποκαταστήματος «{$data['name']}» ({$co['name']})", 'company', $co['id'], ['branch_id' => $b['id'], 'changes' => $changes]);
            Events::emit('branch.updated', 'branch', (int) $b['id'], $this->eventPayload((int) $b['id']), $changes);
        }
        Session::toast('success', 'Το υποκατάστημα αποθηκεύτηκε.');
        redirect("/crm/branches/{$b['id']}");
    }

    public function destroy(string $id): void
    {
        [$b, $co] = $this->branch((int) $id);
        $payload = $this->eventPayload((int) $b['id']);
        $now = now();
        db()->transaction(function () use ($b, $now) {
            db()->update('crm_branches', ['deleted_at' => $now], 'id = ? AND tenant_id = ?', [$b['id'], $this->tid()]);
            db()->query('UPDATE crm_spaces SET deleted_at = ? WHERE tenant_id = ? AND branch_id = ? AND deleted_at IS NULL', [$now, $this->tid(), $b['id']]);
        });
        Events::emit('branch.deleted', 'branch', (int) $b['id'], $payload);
        Audit::log('crm.branch_deleted', "Διαγραφή υποκαταστήματος «{$b['name']}» ({$co['name']})", 'company', $co['id'], ['branch_id' => $b['id']]);
        Session::toast('success', "Το υποκατάστημα «{$b['name']}» και οι χώροι του διαγράφηκαν.");
        redirect("/crm/companies/{$co['id']}#branches");
    }

    // ------------------------------------------------------------------ Χώροι
    /** Δεδομένα υποκαταστήματος για αυτοματισμούς / webhooks */
    private function eventPayload(int $id): array
    {
        $row = db()->first(
            'SELECT b.*, co.name AS company_name, co.owner_id FROM crm_branches b JOIN crm_companies co ON co.id = b.company_id AND co.tenant_id = b.tenant_id WHERE b.id = ? AND b.tenant_id = ?',
            [$id, $this->tid()]
        ) ?? [];
        foreach (CustomFields::values('branch', $id) as $k => $v) {
            $row['cf.' . $k] = $v;
        }
        return $row;
    }

    public function storeSpace(string $branchId): void
    {
        [$b, $co] = $this->branch((int) $branchId);
        $data = $this->spaceData();
        $this->checkCustom('space', "/crm/branches/{$b['id']}#spaces");
        $data += [
            'tenant_id'  => $this->tid(),
            'branch_id'  => $b['id'],
            'position'   => (int) db()->value('SELECT COALESCE(MAX(position), 0) + 1 FROM crm_spaces WHERE branch_id = ?', [$b['id']]),
            'created_by' => $this->userId(),
            'created_at' => now(),
        ];
        $sid = db()->insert('crm_spaces', $data);
        CustomFields::save('space', (int) $sid, (array) ($_POST['cf'] ?? []));
        Audit::log('crm.space_created', "Νέος χώρος «{$data['name']}» στο υποκατάστημα {$b['name']} ({$co['name']})", 'company', $co['id'], ['branch_id' => $b['id'], 'space_id' => $sid]);
        Session::toast('success', "Ο χώρος «{$data['name']}» προστέθηκε.");
        redirect("/crm/branches/{$b['id']}#spaces");
    }

    public function updateSpace(string $id): void
    {
        [$s, $b, $co] = $this->space((int) $id);
        $data = $this->spaceData();
        $this->checkCustom('space', "/crm/branches/{$b['id']}#spaces");
        db()->update('crm_spaces', $data, 'id = ? AND tenant_id = ?', [$s['id'], $this->tid()]);
        $changes = Audit::diff($s, $data, array_keys($data)) + CustomFields::save('space', (int) $s['id'], (array) ($_POST['cf'] ?? []));
        if ($changes) {
            Audit::log('crm.space_updated', "Ενημέρωση χώρου «{$data['name']}» ({$b['name']})", 'company', $co['id'], ['space_id' => $s['id'], 'changes' => $changes]);
        }
        Session::toast('success', 'Ο χώρος αποθηκεύτηκε.');
        redirect("/crm/branches/{$b['id']}#spaces");
    }

    public function destroySpace(string $id): void
    {
        [$s, $b, $co] = $this->space((int) $id);
        db()->update('crm_spaces', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$s['id'], $this->tid()]);
        Audit::log('crm.space_deleted', "Διαγραφή χώρου «{$s['name']}» ({$b['name']})", 'company', $co['id'], ['space_id' => $s['id']]);
        Session::toast('success', "Ο χώρος «{$s['name']}» διαγράφηκε.");
        redirect("/crm/branches/{$b['id']}#spaces");
    }

    /** POST JSON {order: [id, id, ...]} — σειρά χώρων */
    public function reorderSpaces(string $branchId): void
    {
        [$b] = $this->branch((int) $branchId);
        $order = array_values(array_filter(array_map('intval', (array) ($_POST['order'] ?? []))));
        db()->transaction(function () use ($order, $b) {
            foreach ($order as $pos => $sid) {
                db()->query('UPDATE crm_spaces SET position = ? WHERE id = ? AND branch_id = ? AND tenant_id = ?', [$pos, $sid, $b['id'], $this->tid()]);
            }
        });
        json(['ok' => true]);
    }

    /** JSON λίστα υποκαταστημάτων πελάτη (για επιλογές σε άλλες φόρμες) */
    public function forCompany(string $companyId): void
    {
        $co = $this->findScoped('crm_companies', (int) $companyId);
        json(['data' => db()->all(
            'SELECT b.id, b.name, b.city, b.is_headquarters,
                    (SELECT COUNT(*) FROM crm_spaces s WHERE s.branch_id = b.id AND s.deleted_at IS NULL) AS spaces
             FROM crm_branches b WHERE b.tenant_id = ? AND b.company_id = ? AND b.deleted_at IS NULL ORDER BY b.is_headquarters DESC, b.name',
            [$this->tid(), $co['id']]
        )]);
    }

    // ------------------------------------------------------------------
    /** @return array{0: array, 1: array} [υποκατάστημα, πελάτης] — με έλεγχο οργανισμού και ορατότητας */
    private function branch(int $id): array
    {
        $b = db()->first('SELECT * FROM crm_branches WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $this->tid()]);
        $co = $b ? db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$b['company_id'], $this->tid()]) : null;
        if (!$b || !$co || !Scope::canSee($co['owner_id'])) {
            abort(404, 'Το υποκατάστημα δεν βρέθηκε ή δεν έχετε πρόσβαση.');
        }
        return [$b, $co];
    }

    /** @return array{0: array, 1: array, 2: array} [χώρος, υποκατάστημα, πελάτης] */
    private function space(int $id): array
    {
        $s = db()->first('SELECT * FROM crm_spaces WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $this->tid()]) ?? abort(404);
        [$b, $co] = $this->branch((int) $s['branch_id']);
        return [$s, $b, $co];
    }

    private function branchData(int $companyId): array
    {
        $post = $_POST;
        $post['is_headquarters'] = !empty($post['is_headquarters']) ? '1' : null;
        $post['active'] = !empty($post['active']) ? '1' : null;
        $d = $this->validate(self::BRANCH_RULES, $post);

        // Υπεύθυνος επικοινωνίας: μόνο επαφή του ίδιου πελάτη
        $contactId = (int) ($d['contact_id'] ?? 0);
        if ($contactId && !db()->value('SELECT 1 FROM crm_contacts WHERE id = ? AND tenant_id = ? AND company_id = ? AND deleted_at IS NULL', [$contactId, $this->tid(), $companyId])) {
            $contactId = 0;
        }
        return $this->nullIfEmpty([
            'name'            => $d['name'],
            'trade_name'      => $d['trade_name'] ?? null,
            'code'            => $d['code'] ?? null,
            'is_headquarters' => $d['is_headquarters'] ? 1 : 0,
            'address'         => $d['address'] ?? null,
            'city'            => $d['city'] ?? null,
            'postal_code'     => $d['postal_code'] ?? null,
            'region_id'       => Lists::valid('region', $d['region_id'] ?? null),
            'country'         => $d['country'] ?? null,
            'phone'           => $d['phone'] ?? null,
            'email'           => isset($d['email']) && $d['email'] !== null ? mb_strtolower($d['email']) : null,
            'contact_id'      => $contactId ?: null,
            'opening_hours'   => $d['opening_hours'] ?? null,
            'notes'           => $d['notes'] ?? null,
        ]) + $this->opsData($d) + ['is_headquarters' => $d['is_headquarters'] ? 1 : 0, 'active' => $d['active'] ? 1 : 0];
    }

    /** Λειτουργία & σύμβαση: έλεγχος λιστών και ετών (κενό = null, στον χώρο σημαίνει «από υποκατάστημα») */
    private function opsData(array $d): array
    {
        $int = static fn ($v) => ($v ?? '') !== '' ? (int) $v : null;
        $start = $int($d['start_year'] ?? null);
        $end = $int($d['end_year'] ?? null);
        if ($start && $end && $end < $start) {
            $msg = 'Το έτος λήξης δεν μπορεί να είναι πριν το έτος έναρξης.';
            if (is_ajax()) {
                json(['errors' => ['end_year' => $msg]], 422);
            }
            Session::flash('_errors', ['end_year' => $msg]);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', $msg);
            back();
        }
        return [
            'season_months'     => $int($d['season_months'] ?? null),
            'fee_schedule_id'   => Lists::valid('fee_schedule', $d['fee_schedule_id'] ?? null),
            'start_year'        => $start,
            'end_year'          => $end,
            'ongoing_status_id' => Lists::valid('ongoing_status', $d['ongoing_status_id'] ?? null),
            'drive_id'          => Lists::valid('drive', $d['drive_id'] ?? null),
        ];
    }

    private function spaceData(): array
    {
        $post = $_POST;
        $post['active'] = !empty($post['active']) ? '1' : null;
        $d = $this->validate(self::SPACE_RULES, $post);
        $area = ($d['area_m2'] ?? null) !== null && $d['area_m2'] !== '' ? parse_decimal($d['area_m2']) : null;
        return $this->nullIfEmpty([
            'name'     => $d['name'],
            'trade_name' => $d['trade_name'] ?? null,
            'code'     => $d['code'] ?? null,
            'type_id'  => Lists::valid('space_type', $d['type_id'] ?? null),
            'floor'    => $d['floor'] ?? null,
            'area_m2'  => $area !== null ? round(max(0, $area), 2) : null,
            'capacity' => ($d['capacity'] ?? '') !== '' && $d['capacity'] !== null ? (int) $d['capacity'] : null,
            'notes'    => $d['notes'] ?? null,
        ]) + $this->opsData($d) + ['active' => $d['active'] ? 1 : 0];
    }

    /** Επικύρωση δικών σας πεδίων· σε σφάλμα επιστροφή με μήνυμα */
    private function checkCustom(string $entity, string $back): void
    {
        $errors = CustomFields::validate($entity, (array) ($_POST['cf'] ?? []));
        if ($errors) {
            Session::toast('danger', CustomFields::errorText($entity, $errors));
            if ($entity === 'branch') {
                // Η σελίδα φόρμας ξανανοίγει με ό,τι είχε συμπληρωθεί
                Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
                back();
            }
            redirect($back);
        }
    }

    private function clearHeadquarters(int $companyId): void
    {
        db()->query('UPDATE crm_branches SET is_headquarters = 0 WHERE tenant_id = ? AND company_id = ?', [$this->tid(), $companyId]);
    }

    private function companyContacts(int $companyId): array
    {
        return db()->all(
            "SELECT id, CONCAT(first_name, ' ', last_name) AS name, job_title FROM crm_contacts
             WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL ORDER BY first_name, last_name",
            [$this->tid(), $companyId]
        );
    }
}
