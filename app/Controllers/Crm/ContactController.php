<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Session;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\ListViews;
use App\Crm\Lists;
use App\Crm\Scope;
use App\Crm\Tags;
use App\Crm\Timeline;

final class ContactController extends CrmController
{
    private const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'mobile', 'job_title', 'company_id', 'lifecycle', 'lead_score', 'source_id', 'address', 'city', 'birthday', 'notes', 'do_not_contact', 'owner_id'];

    private const SORTS = [
        'name'          => 'c.first_name',
        'company'       => 'co.name',
        'lifecycle'     => 'c.lifecycle',
        'lead_score'    => 'c.lead_score',
        'last_activity' => 'c.last_activity_at',
        'created_at'    => 'c.created_at',
    ];

    /** FROM/WHERE με όλα τα φίλτρα της λίστας */
    private function query(): array
    {
        $where = ['c.tenant_id = ?', 'c.deleted_at IS NULL'];
        $params = [$this->tid()];
        [$s, $p] = $this->scope('c.owner_id');
        $where[] = $s;
        array_push($params, ...$p);

        if ($this->filterOn('q') && ($q = trim((string) input('q', ''))) !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $where[] = "(CONCAT_WS(' ', c.first_name, c.last_name) LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.mobile LIKE ? OR co.name LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($this->filterOn('lifecycle') && array_key_exists($lc = (string) input('lifecycle', ''), lifecycle_options())) {
            $where[] = 'c.lifecycle = ?';
            $params[] = $lc;
        }
        if ($this->filterOn('owner') && $owner = input('owner')) {
            if ($owner === 'me') {
                $where[] = 'c.owner_id = ?';
                $params[] = $this->userId();
            } elseif ($owner === 'none') {
                $where[] = 'c.owner_id IS NULL';
            } else {
                $where[] = 'c.owner_id = ?';
                $params[] = (int) $owner;
            }
        }
        if ($this->filterOn('source') && $src = (int) input('source', 0)) {
            $where[] = 'c.source_id = ?';
            $params[] = $src;
        }
        if ($co = (int) input('company', 0)) {
            $where[] = 'c.company_id = ?';
            $params[] = $co;
        }
        if ($this->filterOn('tag') && ($tag = trim((string) input('tag', ''))) !== '') {
            [$ts, $tp] = Tags::filterSql('contact', 'c.id', $tag);
            $where[] = $ts;
            array_push($params, ...$tp);
        }
        if ($this->filterOn('stale') && input('stale') === '1') {
            $where[] = '(c.last_activity_at IS NULL OR c.last_activity_at < ?)';
            $params[] = date('Y-m-d H:i:s', strtotime('-30 days'));
        }

        $from = 'FROM crm_contacts c
                 LEFT JOIN crm_companies co ON co.id = c.company_id AND co.deleted_at IS NULL
                 LEFT JOIN users u ON u.id = c.owner_id
                 WHERE ' . implode(' AND ', $where);
        return [$from, $params];
    }

    /** Ρυθμίσεις ευρετηρίου του τρέχοντος χρήστη */
    private function lv(): array
    {
        return ListViews::forCurrentUser('contacts');
    }

    private function filterOn(string $key): bool
    {
        return ListViews::showFilter($this->lv(), $key);
    }

    public function index(): void
    {
        [$from, $params] = $this->query();
        $d = $this->lv()['defaults'];
        $sortKey = isset($_GET['sort']) ? (string) $_GET['sort'] : (string) $d['sort'];
        $sort = self::SORTS[$sortKey] ?? 'c.created_at';
        $dir = isset($_GET['sort']) ? (input('dir') === 'asc' ? 'ASC' : 'DESC') : ($d['dir'] === 'asc' ? 'ASC' : 'DESC');

        $page = $this->paginate(
            $from,
            $params,
            "c.*, co.name AS company_name, u.name AS owner_name, u.email AS owner_email",
            "{$sort} {$dir}, c.id DESC",
            (int) (input('per_page') ?: $d['per_page'])
        );
        $ids = array_column($page['items'], 'id');

        // Μετρήσεις ανά lifecycle (με ίδιο scope, χωρίς το φίλτρο lifecycle)
        [$s, $p] = $this->scope('owner_id');
        $counts = ['' => 0];
        foreach (db()->all("SELECT lifecycle, COUNT(*) n FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL AND {$s} GROUP BY lifecycle", [$this->tid(), ...$p]) as $r) {
            $counts[$r['lifecycle']] = (int) $r['n'];
            $counts[''] += (int) $r['n'];
        }

        view('crm/contacts/index', [
            'title'      => 'Επαφές',
            'page'       => $page,
            'counts'     => $counts,
            'tags'       => Tags::forEntities('contact', $ids),
            'cfList'     => CustomFields::fields('contact'),
            'cfValues'   => CustomFields::valuesFor('contact', $ids),
            'allTags'    => Tags::all(),
            'scopeLabel' => Scope::label(),
            'lv'         => $this->lv(),
        ]);
    }

    public function export(): void
    {
        [$from, $params] = $this->query();
        $rows = db()->all("SELECT c.*, co.name AS company_name, u.name AS owner_name {$from} ORDER BY c.first_name", $params);
        $fields = CustomFields::fields('contact');
        $values = CustomFields::valuesFor('contact', array_column($rows, 'id'));
        $tags = Tags::forEntities('contact', array_column($rows, 'id'));
        Audit::log('crm.contacts_exported', 'Εξαγωγή ' . count($rows) . ' επαφών');

        $header = ['ID', 'Όνομα', 'Επώνυμο', 'Email', 'Τηλέφωνο', 'Κινητό', 'Θέση', 'Πελάτης', 'Κύκλος ζωής', 'Lead score', 'Πηγή', 'Πόλη', 'Υπεύθυνος', 'Ετικέτες', 'Δημιουργία'];
        foreach ($fields as $f) {
            $header[] = $f['label'];
        }
        $this->csv('contacts-' . date('Ymd') . '.csv', $header, (function () use ($rows, $fields, $values, $tags) {
            foreach ($rows as $r) {
                $line = [
                    $r['id'], $r['first_name'], $r['last_name'], $r['email'], $r['phone'], $r['mobile'], $r['job_title'],
                    $r['company_name'], lifecycle_options()[$r['lifecycle']][0] ?? $r['lifecycle'], $r['lead_score'],
                    Lists::label($r['source_id']), $r['city'], $r['owner_name'],
                    implode(', ', array_column($tags[(int) $r['id']] ?? [], 'name')), $r['created_at'],
                ];
                foreach ($fields as $f) {
                    $line[] = CustomFields::plain($f, $values[(int) $r['id']][$f['field_key']] ?? null);
                }
                yield $line;
            }
        })());
    }

    public function create(): void
    {
        $contact = [
            'lifecycle' => 'lead', 'owner_id' => $this->userId(), 'lead_score' => 0,
            'company_id' => (int) input('company_id', 0) ?: null,
            // προσυμπλήρωση π.χ. από email του Outlook
            'email'      => filter_var((string) input('email', ''), FILTER_VALIDATE_EMAIL) ?: null,
            'first_name' => mb_substr(trim((string) input('first_name', '')), 0, 100) ?: null,
            'last_name'  => mb_substr(trim((string) input('last_name', '')), 0, 100) ?: null,
        ];
        view('crm/contacts/form', [
            'title'     => 'Νέα επαφή',
            'contact'   => $contact,
            'company'   => $contact['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$contact['company_id'], $this->tid()]) : null,
            'cfValues'  => [],
            'tagNames'  => [],
        ]);
    }

    public function store(): void
    {
        $data = $this->validated();
        $data['tenant_id'] = $this->tid();
        $data['created_by'] = $this->userId();
        $data['created_at'] = now();
        if ($dup = $this->duplicate($data['email'])) {
            Session::toast('warning', 'Υπάρχει ήδη επαφή με αυτό το email: ' . $dup['first_name'] . ' ' . $dup['last_name']);
        }
        $id = db()->insert('crm_contacts', $data);
        CustomFields::save('contact', $id, $_POST['cf'] ?? []);
        Tags::sync('contact', $id, (string) input('tags', ''));

        $name = trim($data['first_name'] . ' ' . $data['last_name']);
        Audit::log('crm.contact_created', "Νέα επαφή: {$name}", 'contact', $id);
        Events::emit('contact.created', 'contact', $id, $this->payload($id));

        Session::toast('success', 'Η επαφή δημιουργήθηκε.');
        redirect(input('_next') === 'new' ? '/crm/contacts/create' : "/crm/contacts/{$id}");
    }

    public function show(string $id): void
    {
        $c = $this->findScoped('crm_contacts', (int) $id);
        Audit::view('contact', (int) $c['id'], trim($c['first_name'] . ' ' . $c['last_name']));
        $tid = $this->tid();
        $company = $c['company_id'] ? db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$c['company_id'], $tid]) : null;
        $owner = $c['owner_id'] ? db()->first('SELECT id, name, email FROM users WHERE id = ?', [$c['owner_id']]) : null;

        [$ds, $dp] = $this->scope('d.owner_id');
        $deals = can('crm.deals.view') ? db()->all(
            "SELECT d.*, s.name AS stage_name, s.color AS stage_color, u.name AS owner_name, u.email AS owner_email
             FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.tenant_id = ? AND d.contact_id = ? AND d.deleted_at IS NULL AND {$ds}
             ORDER BY d.status = 'open' DESC, d.created_at DESC",
            [$tid, $c['id'], ...$dp]
        ) : [];
        $documents = can_any(['crm.quotes.view', 'crm.invoices.view']) ? db()->all(
            'SELECT id, type, number, status, total, currency, issue_date FROM crm_documents
             WHERE tenant_id = ? AND contact_id = ? AND deleted_at IS NULL ORDER BY issue_date DESC LIMIT 50',
            [$tid, $c['id']]
        ) : [];
        $documents = array_values(array_filter($documents, static fn ($d) => can("crm.{$d['type']}s.view")));
        $colleagues = $company ? db()->all(
            'SELECT id, first_name, last_name, job_title, email FROM crm_contacts WHERE tenant_id = ? AND company_id = ? AND id <> ? AND deleted_at IS NULL ORDER BY first_name LIMIT 10',
            [$tid, $company['id'], $c['id']]
        ) : [];

        view('crm/contacts/show', [
            'title'      => trim($c['first_name'] . ' ' . $c['last_name']),
            'c'          => $c,
            'company'    => $company,
            'owner'      => $owner,
            'deals'      => $deals,
            'documents'  => $documents,
            'colleagues' => $colleagues,
            'tags'       => Tags::forEntities('contact', [$c['id']])[(int) $c['id']] ?? [],
            'cfFields'   => CustomFields::fields('contact'),
            'cfValues'   => CustomFields::values('contact', (int) $c['id']),
            'timeline'   => can('crm.activities.view') ? Timeline::activities('contact', (int) $c['id']) : ['open' => [], 'done' => []],
            'history'    => Timeline::history('contact', (int) $c['id']),
        ]);
    }

    public function edit(string $id): void
    {
        $c = $this->findScoped('crm_contacts', (int) $id);
        view('crm/contacts/form', [
            'title'    => 'Επεξεργασία επαφής',
            'contact'  => $c,
            'company'  => $c['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$c['company_id'], $this->tid()]) : null,
            'cfValues' => CustomFields::values('contact', (int) $c['id']),
            'tagNames' => Tags::names('contact', (int) $c['id']),
        ]);
    }

    public function update(string $id): void
    {
        $before = $this->findScoped('crm_contacts', (int) $id);
        $data = $this->validated();
        db()->update('crm_contacts', $data, 'id = ? AND tenant_id = ?', [$before['id'], $this->tid()]);
        $changes = Audit::diff($before, $data, self::FIELDS) + CustomFields::save('contact', (int) $before['id'], $_POST['cf'] ?? []);
        Tags::sync('contact', (int) $before['id'], (string) input('tags', ''));

        if ($changes) {
            Audit::log('crm.contact_updated', 'Ενημέρωση επαφής: ' . trim($data['first_name'] . ' ' . $data['last_name']), 'contact', $before['id'], ['changes' => $changes]);
            Events::emit('contact.updated', 'contact', (int) $before['id'], $this->payload((int) $before['id']), $changes);
        }
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect("/crm/contacts/{$before['id']}");
    }

    public function destroy(string $id): void
    {
        $c = $this->findScoped('crm_contacts', (int) $id);
        db()->update('crm_contacts', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        Audit::log('crm.contact_deleted', 'Διαγραφή επαφής: ' . trim($c['first_name'] . ' ' . $c['last_name']), 'contact', $c['id']);
        Events::emit('contact.deleted', 'contact', (int) $c['id'], $c);
        Session::toast('success', 'Η επαφή διαγράφηκε.');
        redirect('/crm/contacts');
    }

    /** Μαζικές ενέργειες: owner, lifecycle, tag, delete */
    public function bulk(): void
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $action = (string) input('action', '');
        if (!$ids) {
            Session::toast('warning', 'Δεν επιλέχθηκαν επαφές.');
            back();
        }
        // Μόνο ορατές επαφές του οργανισμού
        [$s, $p] = $this->scope('owner_id');
        $ids = array_map('intval', array_column(db()->all(
            "SELECT id FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL AND {$s} AND id IN (" . Database::in($ids) . ')',
            [$this->tid(), ...$p, ...$ids]
        ), 'id'));
        $in = Database::in($ids);
        $n = count($ids);

        switch ($action) {
            case 'owner':
                $this->authorize('crm.contacts.edit');
                $owner = $this->memberOrNull(input('owner_id'));
                db()->query("UPDATE crm_contacts SET owner_id = ? WHERE tenant_id = ? AND id IN ({$in})", [$owner, $this->tid(), ...$ids]);
                $msg = "Αλλαγή υπευθύνου σε {$n} επαφές";
                break;
            case 'lifecycle':
                $this->authorize('crm.contacts.edit');
                $lc = (string) input('lifecycle', '');
                if (!array_key_exists($lc, lifecycle_options())) {
                    back();
                }
                db()->query("UPDATE crm_contacts SET lifecycle = ? WHERE tenant_id = ? AND id IN ({$in})", [$lc, $this->tid(), ...$ids]);
                $msg = "Αλλαγή κύκλου ζωής σε {$n} επαφές";
                break;
            case 'tag':
                $this->authorize('crm.contacts.edit');
                $tag = trim((string) input('tag', ''));
                if ($tag === '') {
                    back();
                }
                foreach ($ids as $cid) {
                    Tags::attach('contact', $cid, $tag);
                }
                $msg = "Ετικέτα «{$tag}» σε {$n} επαφές";
                break;
            case 'delete':
                $this->authorize('crm.contacts.delete');
                db()->query("UPDATE crm_contacts SET deleted_at = ? WHERE tenant_id = ? AND id IN ({$in})", [now(), $this->tid(), ...$ids]);
                $msg = "Διαγραφή {$n} επαφών";
                break;
            default:
                back();
        }
        Audit::log('crm.contacts_bulk', $msg, 'contact', null, ['ids' => $ids, 'action' => $action]);
        Session::toast('success', $msg . '.');
        back();
    }

    // ------------------------------------------------------------------ Εισαγωγή CSV
    public function importForm(): void
    {
        view('crm/contacts/import', ['title' => 'Εισαγωγή επαφών', 'result' => Session::getFlash('import_result')]);
    }

    public function import(): void
    {
        $file = $_FILES['file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
            Session::toast('error', 'Επιλέξτε αρχείο CSV έως 5MB.');
            back();
        }
        $content = (string) file_get_contents($file['tmp_name']);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1253');
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        $sep = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $header = array_map(static fn ($h) => mb_strtolower(trim($h)), str_getcsv(array_shift($lines) ?? '', $sep));

        $aliases = [
            'first_name' => ['first_name', 'όνομα', 'first name', 'firstname', 'name'],
            'last_name'  => ['last_name', 'επώνυμο', 'last name', 'lastname', 'surname'],
            'email'      => ['email', 'e-mail', 'mail'],
            'phone'      => ['phone', 'τηλέφωνο', 'τηλ', 'tel'],
            'mobile'     => ['mobile', 'κινητό', 'cell'],
            'job_title'  => ['job_title', 'θέση', 'title', 'position'],
            'company'    => ['company', 'εταιρεία', 'πελάτης', 'organization', 'customer'],
            'city'       => ['city', 'πόλη'],
            'lifecycle'  => ['lifecycle', 'κύκλος ζωής', 'stage'],
            'tags'       => ['tags', 'ετικέτες'],
        ];
        $map = [];
        foreach ($aliases as $field => $names) {
            foreach ($header as $i => $h) {
                if (in_array($h, $names, true)) {
                    $map[$field] = $i;
                    break;
                }
            }
        }
        if (!isset($map['first_name'])) {
            Session::toast('error', 'Δεν βρέθηκε στήλη «Όνομα» / first_name στην πρώτη γραμμή.');
            back();
        }

        $tid = $this->tid();
        $skipDup = !empty($_POST['skip_duplicates']);
        $lcReverse = [];
        foreach (lifecycle_options() as $k => [$label]) {
            $lcReverse[mb_strtolower($label)] = $k;
            $lcReverse[$k] = $k;
        }
        $created = $skipped = 0;
        $errors = [];
        db()->transaction(function () use ($lines, $sep, $map, $tid, $skipDup, $lcReverse, &$created, &$skipped, &$errors) {
            foreach ($lines as $n => $line) {
                if (trim($line) === '') {
                    continue;
                }
                $cols = str_getcsv($line, $sep);
                $get = static fn ($f) => isset($map[$f]) ? trim((string) ($cols[$map[$f]] ?? '')) : '';
                $first = $get('first_name');
                $email = mb_strtolower($get('email'));
                if ($first === '') {
                    $errors[] = 'Γραμμή ' . ($n + 2) . ': χωρίς όνομα';
                    continue;
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Γραμμή ' . ($n + 2) . ": μη έγκυρο email {$email}";
                    $email = '';
                }
                if ($skipDup && $email !== '' && $this->duplicate($email)) {
                    $skipped++;
                    continue;
                }
                $companyId = null;
                if (($cname = $get('company')) !== '') {
                    $companyId = (int) db()->value('SELECT id FROM crm_companies WHERE tenant_id = ? AND name = ? AND deleted_at IS NULL LIMIT 1', [$tid, $cname])
                        ?: db()->insert('crm_companies', ['tenant_id' => $tid, 'name' => mb_substr($cname, 0, 190), 'owner_id' => $this->userId(), 'created_by' => $this->userId(), 'created_at' => now()]);
                }
                $id = db()->insert('crm_contacts', [
                    'tenant_id'  => $tid,
                    'first_name' => mb_substr($first, 0, 100),
                    'last_name'  => mb_substr($get('last_name'), 0, 100) ?: null,
                    'email'      => $email ?: null,
                    'phone'      => mb_substr($get('phone'), 0, 40) ?: null,
                    'mobile'     => mb_substr($get('mobile'), 0, 40) ?: null,
                    'job_title'  => mb_substr($get('job_title'), 0, 100) ?: null,
                    'city'       => mb_substr($get('city'), 0, 100) ?: null,
                    'company_id' => $companyId,
                    'lifecycle'  => $lcReverse[mb_strtolower($get('lifecycle'))] ?? 'lead',
                    'owner_id'   => $this->userId(),
                    'created_by' => $this->userId(),
                    'created_at' => now(),
                ]);
                if (($tags = $get('tags')) !== '') {
                    Tags::sync('contact', $id, $tags);
                }
                $created++;
            }
        });

        Audit::log('crm.contacts_imported', "Εισαγωγή {$created} επαφών από CSV", 'contact', null, ['skipped' => $skipped, 'errors' => count($errors)]);
        Session::flash('import_result', compact('created', 'skipped', 'errors'));
        Session::toast('success', "Εισήχθησαν {$created} επαφές.");
        redirect('/crm/contacts/import');
    }

    // ------------------------------------------------------------------
    private function validated(): array
    {
        $data = $this->validateWithFields([
            'first_name'     => 'required|max:100',
            'last_name'      => 'nullable|max:100',
            'email'          => 'nullable|email|max:190',
            'phone'          => 'nullable|max:40',
            'mobile'         => 'nullable|max:40',
            'job_title'      => 'nullable|max:100',
            'company_id'     => 'nullable|integer',
            'lifecycle'      => 'required|in:' . implode(',', array_keys(lifecycle_options())),
            'lead_score'     => 'nullable|between:0,100',
            'source_id'      => 'nullable|integer',
            'address'        => 'nullable|max:190',
            'city'           => 'nullable|max:100',
            'birthday'       => 'nullable|date',
            'notes'          => 'nullable|max:10000',
            'owner_id'       => 'nullable|integer',
        ], 'contact');
        unset($data['_cf']);

        $data['email'] = $data['email'] ? mb_strtolower($data['email']) : null;
        $data['company_id'] = $this->relatedOrNull('crm_companies', $data['company_id']);
        $data['source_id'] = Lists::valid('source', $data['source_id']);
        $data['owner_id'] = $this->memberOrNull($data['owner_id']);
        $data['lead_score'] = (int) ($data['lead_score'] ?? 0);
        $data['do_not_contact'] = empty($_POST['do_not_contact']) ? 0 : 1;
        return $data;
    }

    private function duplicate(?string $email): ?array
    {
        if (!$email) {
            return null;
        }
        return db()->first('SELECT id, first_name, last_name FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL LIMIT 1', [$this->tid(), mb_strtolower($email)]);
    }

    /** Δεδομένα για αυτοματισμούς/webhooks */
    private function payload(int $id): array
    {
        $c = db()->first(
            'SELECT c.*, co.name AS company_name, u.name AS owner_name FROM crm_contacts c
             LEFT JOIN crm_companies co ON co.id = c.company_id AND co.deleted_at IS NULL LEFT JOIN users u ON u.id = c.owner_id
             WHERE c.id = ? AND c.tenant_id = ?',
            [$id, $this->tid()]
        ) ?? [];
        $c['name'] = trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
        $c['tags'] = Tags::names('contact', $id);
        $c['custom'] = CustomFields::values('contact', $id);
        return $c;
    }
}
