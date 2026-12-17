<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Files\Files;
use App\Tickets\ApprovalRequired;
use App\Tickets\Ai;
use App\Tickets\Approvals;
use App\Tickets\Assets;
use App\Tickets\Assignees;
use App\Tickets\Checklist;
use App\Tickets\Contracts;
use App\Tickets\Fields;
use App\Tickets\Links;
use App\Tickets\Lists;
use App\Tickets\Macros;
use App\Tickets\Outbound;
use App\Tickets\Setup;
use App\Tickets\Templates;
use App\Tickets\Tickets;
use App\Tickets\Time;
use App\Tickets\Workflow;
use RuntimeException;

/**
 * Tickets υποστήριξης: ουρές και λίστα, νέο ticket, προβολή με συνομιλία, απαντήσεις και σημειώσεις,
 * αλλαγές πεδίων, μαζικές ενέργειες, ακόλουθοι, συγχώνευση / διαίρεση / σχέσεις, παρουσία (ποιος βλέπει / γράφει).
 */
final class TicketController extends CrmController
{
    /** Ουρές: κλειδί => [ετικέτα, εικονίδιο] */
    public const QUEUES = [
        'mine'       => ['Δικά μου', 'user'],
        'unassigned' => ['Χωρίς υπεύθυνο', 'inbox'],
        'team'       => ['Των τμημάτων μου', 'users'],
        'following'  => ['Ακολουθώ', 'eye'],
        'approvals'  => ['Προς έγκριση', 'check'],
        'overdue'    => ['Εκπρόθεσμα', 'alert'],
        'pending'    => ['Σε αναμονή', 'clock'],
        'open'       => ['Όλα τα ανοιχτά', 'layers'],
        'solved'     => ['Επιλυμένα / κλειστά', 'check'],
        'all'        => ['Όλα', 'list'],
    ];

    public const SORTS = [
        'activity' => ['Τελευταία κίνηση', 't.last_activity_at DESC'],
        'created'  => ['Νεότερα', 't.id DESC'],
        'oldest'   => ['Παλαιότερα', 't.id ASC'],
        'priority' => ['Προτεραιότητα', 'p.weight DESC, t.last_activity_at DESC'],
        'due'      => ['Προθεσμία', 'COALESCE(t.next_response_due, t.resolution_due, t.due_at) IS NULL, COALESCE(t.next_response_due, t.resolution_due, t.due_at) ASC'],
        'customer' => ['Αναμονή πελάτη', 't.last_customer_at IS NULL, t.last_customer_at ASC'],
    ];

    // ================================================================== λίστα

    private function filters(): array
    {
        $q = static fn (string $k) => trim((string) input($k, ''));
        $queue = $q('queue');
        return [
            'queue'      => isset(self::QUEUES[$queue]) ? $queue : 'mine',
            'q'          => mb_substr($q('q'), 0, 120),
            'department' => $q('department'),
            'status'     => $q('status'),
            'priority'   => $q('priority'),
            'type'       => $q('type'),
            'assignee'   => $q('assignee'),
            'channel'    => $q('channel'),
            'company_id' => (int) input('company_id', 0),
            'contact_id' => (int) input('contact_id', 0),
            'sort'       => isset(self::SORTS[$q('sort')]) ? $q('sort') : 'activity',
        ];
    }

    /** @return array{0: string, 1: array} συνθήκη για ουρά */
    private function queueSql(string $queue): array
    {
        $uid = $this->userId();
        $open = "t.status_category IN ('new','open','pending')";
        $depts = array_keys(Tickets::myDepartments());
        $in = $depts ? implode(',', array_map('intval', $depts)) : '0';
        return match ($queue) {
            'mine'       => ["$open AND " . Assignees::sql('t'), [$uid]],
            'unassigned' => ["$open AND t.assignee_id IS NULL AND t.merged_into_id IS NULL", []],
            'team'       => ["$open AND t.department_id IN ($in)", []],
            'following'  => ["$open AND EXISTS (SELECT 1 FROM ticket_followers f WHERE f.ticket_id = t.id AND f.user_id = ?)", [$uid]],
            'approvals'  => ["EXISTS (SELECT 1 FROM ticket_approvals a WHERE a.ticket_id = t.id AND a.approver_id = ? AND a.status = 'pending')", [$uid]],
            'overdue'    => ["$open AND (t.sla_breached > 0 OR COALESCE(t.next_response_due, t.resolution_due, t.due_at) < NOW())", []],
            'pending'    => ["t.status_category = 'pending'", []],
            'open'       => [$open, []],
            'solved'     => ["t.status_category IN ('solved','closed')", []],
            default      => ['1 = 1', []],
        };
    }

    private function listSql(array $f, bool $withQueue = true): array
    {
        [$sql, $p] = Tickets::visibleSql('t');
        if ($withQueue) {
            [$qs, $qp] = $this->queueSql($f['queue']);
            $sql .= " AND $qs";
            $p = array_merge($p, $qp);
        }
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $sql .= ' AND (t.number LIKE ? OR t.subject LIKE ? OR t.requester_email LIKE ? OR t.requester_name LIKE ? OR co.name LIKE ?'
                . ' OR EXISTS (SELECT 1 FROM ticket_messages sm WHERE sm.ticket_id = t.id AND sm.deleted_at IS NULL AND sm.body_text LIKE ?))';
            array_push($p, $like, $like, $like, $like, $like, $like);
        }
        foreach (['department' => 'department_id', 'status' => 'status_id', 'priority' => 'priority_id', 'type' => 'type_id'] as $k => $col) {
            if (ctype_digit($f[$k])) {
                $sql .= " AND t.$col = ?";
                $p[] = (int) $f[$k];
            }
        }
        if ($f['assignee'] === 'none') {
            $sql .= ' AND t.assignee_id IS NULL';
        } elseif ($f['assignee'] === 'me' || ctype_digit($f['assignee'])) {
            $sql .= ' AND ' . Assignees::sql('t');
            $p[] = $f['assignee'] === 'me' ? $this->userId() : (int) $f['assignee'];
        }
        if (isset(Lists::CHANNELS[$f['channel']])) {
            $sql .= ' AND t.channel = ?';
            $p[] = $f['channel'];
        }
        if ($f['company_id']) {
            $sql .= ' AND t.company_id = ?';
            $p[] = $f['company_id'];
        }
        if ($f['contact_id']) {
            $sql .= ' AND t.contact_id = ?';
            $p[] = $f['contact_id'];
        }
        return [$sql, $p];
    }

    public function index(): void
    {
        $this->authorize('tickets.view');
        Setup::ensure($this->tid());
        $f = $this->filters();
        [$where, $params] = $this->listSql($f);
        $from = 'FROM tickets t LEFT JOIN crm_companies co ON co.id = t.company_id LEFT JOIN ticket_priorities p ON p.id = t.priority_id'
            . ' LEFT JOIN users u ON u.id = t.assignee_id WHERE ' . $where;
        $page = $this->paginate($from, $params, 't.*, co.name AS company_name, u.name AS assignee_name, p.weight', self::SORTS[$f['sort']][1], (int) input('per', 25));

        // Μετρητές ουρών (με τα ίδια φίλτρα εκτός από την ουρά)
        $counts = [];
        [$base, $bp] = $this->listSql($f, false);
        foreach (array_keys(self::QUEUES) as $k) {
            if (in_array($k, ['solved', 'all'], true)) {
                continue;
            }
            [$qs, $qp] = $this->queueSql($k);
            $counts[$k] = (int) db()->value("SELECT COUNT(*) FROM tickets t LEFT JOIN crm_companies co ON co.id = t.company_id WHERE $base AND $qs", array_merge($bp, $qp));
        }
        $views = db()->all('SELECT * FROM ticket_views WHERE tenant_id = ? AND (user_id = ? OR shared = 1) ORDER BY sort, name', [$this->tid(), $this->userId()]);
        $assignees = Assignees::map(array_column($page['items'], 'id'));
        view('tickets/index', ['title' => 'Tickets', 'page' => $page, 'filters' => $f, 'counts' => $counts, 'views' => $views, 'assignees' => $assignees]);
    }

    /** Αποθήκευση / διαγραφή προβολής λίστας */
    public function saveView(): void
    {
        $this->authorize('tickets.view');
        if ($del = (int) input('delete', 0)) {
            db()->query('DELETE FROM ticket_views WHERE id = ? AND tenant_id = ? AND (user_id = ? OR ?)', [$del, $this->tid(), $this->userId(), can('tickets.settings') ? 1 : 0]);
            json(['ok' => true]);
        }
        $name = trim((string) input('name', ''));
        $query = (string) input('query', '');
        if ($name === '' || mb_strlen($name) > 80) {
            json(['error' => 'Δώστε όνομα (έως 80 χαρακτήρες).'], 422);
        }
        parse_str(ltrim($query, '?'), $qs);
        $qs = array_intersect_key($qs, array_flip(['queue', 'q', 'department', 'status', 'priority', 'type', 'assignee', 'channel', 'sort']));
        $id = db()->insert('ticket_views', [
            'tenant_id' => $this->tid(), 'user_id' => $this->userId(), 'name' => $name, 'query' => http_build_query($qs),
            'shared' => input('shared') === '1' && can('tickets.manage') ? 1 : 0, 'created_at' => now(),
        ]);
        json(['ok' => true, 'id' => $id]);
    }

    public function export(): void
    {
        $this->authorize('tickets.reports');
        $f = $this->filters();
        [$where, $params] = $this->listSql($f);
        $rows = db()->all("SELECT t.*, co.name AS company_name, COALESCE((SELECT GROUP_CONCAT(au.name ORDER BY ax.is_primary DESC, au.name SEPARATOR ', ') FROM ticket_assignees ax JOIN users au ON au.id = ax.user_id WHERE ax.ticket_id = t.id), u.name) AS assignee_name FROM tickets t LEFT JOIN crm_companies co ON co.id = t.company_id
            LEFT JOIN users u ON u.id = t.assignee_id LEFT JOIN ticket_priorities p ON p.id = t.priority_id WHERE $where ORDER BY " . self::SORTS[$f['sort']][1] . ' LIMIT 20000', $params);
        Audit::log('tickets.exported', 'Εξαγωγή tickets (' . count($rows) . ')', null, null, ['queue' => $f['queue']]);
        $this->csv('tickets-' . date('Ymd-Hi') . '.csv',
            ['Αριθμός', 'Θέμα', 'Κατάσταση', 'Προτεραιότητα', 'Τύπος', 'Τμήμα', 'Κατηγορία', 'Υπεύθυνοι', 'Πελάτης', 'Αιτών', 'Κανάλι', 'Δημιουργία', 'Πρώτη απάντηση', 'Επίλυση', 'Απαντήσεις', 'Χρόνος (λεπτά)', 'SLA παραβιάστηκε', 'CSAT'],
            (static function () use ($rows) {
                foreach ($rows as $t) {
                    yield [$t['number'], $t['subject'], Lists::name('statuses', $t['status_id'], ''), Lists::name('priorities', $t['priority_id'], ''), Lists::name('types', $t['type_id'], ''),
                        Lists::name('departments', $t['department_id'], ''), Lists::name('categories', $t['category_id'], ''), $t['assignee_name'], $t['company_name'],
                        trim(($t['requester_name'] ?? '') . ' <' . ($t['requester_email'] ?? '') . '>', ' <>'), Lists::CHANNELS[$t['channel']][0] ?? $t['channel'],
                        $t['created_at'], $t['first_responded_at'], $t['resolved_at'], $t['replies'], $t['time_spent_min'], $t['sla_breached'] ? 'Ναι' : '', $t['csat_score']];
                }
            })());
    }

    // ================================================================== δημιουργία

    public function create(): void
    {
        $this->authorize('tickets.create');
        Setup::ensure($this->tid());
        $prefill = ['company_id' => (int) input('company_id', 0), 'contact_id' => (int) input('contact_id', 0), 'parent_id' => (int) input('parent_id', 0)];
        $company = $prefill['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$prefill['company_id'], $this->tid()]) : null;
        $contact = $prefill['contact_id'] ? db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name, email, company_id FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [$prefill['contact_id'], $this->tid()]) : null;
        if ($contact && !$company && $contact['company_id']) {
            $company = db()->first('SELECT id, name FROM crm_companies WHERE id = ?', [$contact['company_id']]);
        }
        $parent = $prefill['parent_id'] ? Tickets::find($prefill['parent_id']) : null;
        $asset = (int) input('asset_id', 0) ? Assets::find((int) input('asset_id', 0), $this->tid()) : null;
        if ($asset && !$company && $asset['company_id']) {
            $company = ['id' => (int) $asset['company_id'], 'name' => $asset['company_name']];
        }
        view('tickets/create', ['title' => 'Νέο ticket', 'company' => $company, 'contact' => $contact, 'parent' => $parent, 'asset' => $asset]);
    }

    public function store(): void
    {
        $this->authorize('tickets.create');
        $data = $this->validate([
            'subject'         => 'required|max:255',
            'department_id'   => 'nullable|integer',
            'type_id'         => 'nullable|integer',
            'priority_id'     => 'nullable|integer',
            'category_id'     => 'nullable|integer',
            'assignee_id'     => 'nullable|integer',
            'company_id'      => 'nullable|integer',
            'contact_id'      => 'nullable|integer',
            'requester_email' => 'nullable|email|max:190',
            'requester_name'  => 'nullable|max:190',
            'channel'         => 'nullable|in:' . implode(',', array_keys(Lists::CHANNELS)),
            'due_at'          => 'nullable|date',
            'parent_id'       => 'nullable|integer',
            'asset_id'        => 'nullable|integer',
            'contract_id'     => 'nullable|integer',
            'tags'            => 'nullable|max:500',
            'cc_emails'       => 'nullable|max:1000',
            'body'            => 'nullable|max:500000',
        ]);
        $tid = $this->tid();
        if (Setup::get('require_customer', $tid) === '1' && empty($data['company_id']) && empty($data['contact_id']) && empty($data['requester_email'])) {
            $this->fail(['company_id' => 'Επιλέξτε πελάτη, επαφή ή email αιτούντος.']);
        }
        if (Setup::get('require_category', $tid) === '1' && empty($data['category_id'])) {
            $this->fail(['category_id' => 'Επιλέξτε κατηγορία.']);
        }
        foreach (['company_id' => 'crm_companies', 'contact_id' => 'crm_contacts'] as $k => $table) {
            if (!empty($data[$k]) && !db()->value("SELECT 1 FROM {$table} WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [(int) $data[$k], $tid])) {
                $data[$k] = null;
            }
        }
        $memberIds = array_map('intval', array_column(tenant_members(), 'id'));
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('assignee_ids', [])))));
        if (!empty($data['assignee_id']) && !in_array((int) $data['assignee_id'], $ids, true)) {
            array_unshift($ids, (int) $data['assignee_id']);
        }
        // χωρίς δικαίωμα ανάθεσης: μόνο ο εαυτός του
        $ids = array_values(array_filter($ids, fn ($u) => in_array($u, $memberIds, true) && (can('tickets.assign') || $u === $this->userId())));
        $data['assignee_id'] = !empty($data['assignee_id']) && in_array((int) $data['assignee_id'], $ids, true) ? (int) $data['assignee_id'] : ($ids[0] ?? null);
        $data['assignee_ids'] = $ids;
        if (!empty($data['parent_id']) && !Tickets::find((int) $data['parent_id'])) {
            $data['parent_id'] = null;
        }
        // Πρόσθετα πεδία: εμβέλεια και συνθήκες με βάση τις τιμές της φόρμας
        $pseudo = ['id' => 0, 'tenant_id' => $tid, 'status_id' => Lists::defaultId('statuses'), 'channel' => $data['channel'] ?? 'phone'] + $data;
        [$cf, $cfErrors] = Fields::fromInput($pseudo, (array) input('cf', []));
        if ($cfErrors) {
            $this->fail($cfErrors);
        }
        if ($missing = Fields::missing($pseudo, $cf, 'create')) {
            $this->fail(array_combine(array_map(static fn ($k) => 'cf_' . $k, array_keys($missing)), array_map(static fn ($l) => "Το «{$l}» είναι υποχρεωτικό.", $missing)));
        }
        $data['fields'] = array_filter($cf, static fn ($v, $k) => $v !== null && Fields::visible(Fields::defs($tid)[$k], $pseudo, $cf), ARRAY_FILTER_USE_BOTH);
        $data['confidential'] = input('confidential') === '1' && can('tickets.confidential');
        if (!empty($data['cc_emails'])) {
            foreach (preg_split('/[,;\s]+/', (string) $data['cc_emails']) ?: [] as $a) {
                if (trim($a, " <>\"'") !== '' && !filter_var(trim($a, " <>\"'"), FILTER_VALIDATE_EMAIL)) {
                    $this->fail(['cc_emails' => 'Μη έγκυρο email στους κοινοποιούμενους: ' . $a]);
                }
            }
        }
        $kind = input('first_kind') === 'note' ? 'note' : 'customer';
        // Εικόνες μέσα στο κείμενο: στο HTML υπάρχει {{inline.κλειδί}} και το αρχείο ανεβαίνει ως συνημμένο «inline-κλειδί.ext»
        $cids = [];
        foreach ((array) ($_FILES['files']['name'] ?? []) as $fname) {
            if (preg_match('/^inline-([a-z0-9]{6,20})\.(png|jpe?g|gif|webp)$/i', (string) $fname, $fm) && str_contains((string) ($data['body'] ?? ''), '{{inline.' . strtolower($fm[1]) . '}}')) {
                $cids[(string) $fname] = 'inline.' . strtolower($fm[1]);
            }
        }
        $first = trim(strip_tags((string) ($data['body'] ?? ''), '<img>')) !== '' || !empty($_FILES['files']['name'][0])
            ? ['html' => ($data['body'] ?? '') ?: '<p></p>', 'kind' => $kind, 'files' => $this->uploads(), 'send' => false, 'cids' => $cids, 'max' => 100000,
               'from_email' => $kind === 'customer' ? ($data['requester_email'] ?? null) : null, 'from_name' => $kind === 'customer' ? ($data['requester_name'] ?? null) : null]
            : null;
        try {
            $id = Tickets::create($data, $first);
        } catch (RuntimeException $e) {
            $this->fail(['subject' => $e->getMessage()]);
        }
        if ($cids) {
            $this->inlineImages($id);
        }
        // Ακόλουθοι (συνάδελφοι που ενημερώνονται)
        $memberIds ??= [];
        foreach (array_unique(array_map('intval', (array) input('follower_ids', []))) as $fu) {
            if (in_array($fu, $memberIds, true)) {
                Tickets::follow($id, $fu);
            }
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        // Email παραλαβής (κατά «Ποιο πρότυπο φεύγει»), μόνο αν ζητήθηκε
        $ack = null;
        if (input('send_ack') === '1' && $t['requester_email'] && $t['channel'] !== 'internal') {
            try {
                $ack = Templates::sendAuto('ack', $t);
            } catch (\Throwable) {
                $ack = false;
            }
        }
        $msg = 'Δημιουργήθηκε το ticket ' . $t['number'] . '.' . ($ack === true ? ' Στάλθηκε email παραλαβής.' : ($ack === false ? ' Το email παραλαβής δεν στάλθηκε.' : ''));
        $next = input('after') === 'new' ? url('/tickets/create') : url(Tickets::url($id));
        if (is_ajax()) {
            json(['ok' => true, 'id' => $id, 'number' => $t['number'], 'url' => url(Tickets::url($id)), 'next' => $next, 'message' => $msg]);
        }
        Session::toast($ack === false ? 'warning' : 'success', $msg);
        redirect(input('after') === 'new' ? '/tickets/create' : Tickets::url($id));
    }

    /** {{inline.κλειδί}} στο πρώτο μήνυμα → σύνδεσμος του αρχείου που ανέβηκε (δεν εμφανίζεται στα συνημμένα) */
    private function inlineImages(int $ticketId): void
    {
        $m = db()->first('SELECT id, body_html FROM ticket_messages WHERE ticket_id = ? ORDER BY id LIMIT 1', [$ticketId]);
        if (!$m) {
            return;
        }
        $html = (string) $m['body_html'];
        foreach (db()->all('SELECT file_id, inline_cid FROM ticket_message_files WHERE message_id = ? AND inline_cid LIKE ?', [$m['id'], 'inline.%']) as $f) {
            $html = str_replace('{{' . $f['inline_cid'] . '}}', url('/tickets/files/' . (int) $f['file_id'] . '?inline=1'), $html);
        }
        // ό,τι έμεινε (π.χ. αρχείο που απορρίφθηκε) φεύγει
        $html = (string) preg_replace('/<img[^>]*\{\{inline\.[a-z0-9]+\}\}[^>]*>/i', '', $html);
        if ($html !== $m['body_html']) {
            db()->update('ticket_messages', ['body_html' => $html], 'id = ?', [$m['id']]);
        }
    }

    private function fail(array $errors): never
    {
        if (is_ajax()) {
            json(['errors' => $errors], 422);
        }
        Session::flash('_errors', $errors);
        Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
        Session::toast('error', reset($errors));
        back();
    }

    /** Τα ανεβασμένα αρχεία της φόρμας ως λίστα εγγραφών $_FILES */
    private function uploads(string $key = 'files'): array
    {
        $f = $_FILES[$key] ?? null;
        if (!$f || !is_array($f['name'])) {
            return $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? [$f] : [];
        }
        $out = [];
        foreach ($f['name'] as $i => $name) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        if (count($out) > 20) {
            throw new RuntimeException('Έως 20 αρχεία ανά μήνυμα.');
        }
        return $out;
    }

    // ================================================================== προβολή

    private function ticket(string $id): array
    {
        $this->authorize('tickets.view');
        $t = ctype_digit($id) ? Tickets::find((int) $id) : null;
        if (!$t) {
            abort(404, 'Το ticket δεν βρέθηκε ή δεν έχετε πρόσβαση.');
        }
        return $t;
    }

    public function show(string $id): void
    {
        $t = $this->ticket($id);
        if ($t['merged_into_id'] && input('stay') !== '1') {
            Session::toast('info', 'Το ticket ' . $t['number'] . ' έχει συγχωνευθεί σε αυτό.');
            redirect(Tickets::url((int) $t['merged_into_id']));
        }
        $tid = $this->tid();
        $messages = db()->all('SELECT m.*, u.name AS user_name, u.email AS user_email FROM ticket_messages m LEFT JOIN users u ON u.id = m.user_id
            WHERE m.ticket_id = ? AND m.deleted_at IS NULL ORDER BY m.id', [$t['id']]);
        $files = Tickets::filesFor(array_column($messages, 'id'));
        $events = db()->all('SELECT e.*, u.name AS user_name FROM ticket_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.ticket_id = ? ORDER BY e.id', [$t['id']]);
        $company = $t['company_id'] ? db()->first('SELECT id, name, email, phone, vat_number FROM crm_companies WHERE id = ? AND tenant_id = ?', [$t['company_id'], $tid]) : null;
        $contact = $t['contact_id'] ? db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name, email, phone, mobile, job_title FROM crm_contacts WHERE id = ? AND tenant_id = ?", [$t['contact_id'], $tid]) : null;
        $followers = db()->all('SELECT u.id, u.name, u.email FROM ticket_followers f JOIN users u ON u.id = f.user_id WHERE f.ticket_id = ? ORDER BY u.name', [$t['id']]);
        $history = [];
        if ($t['requester_email'] || $t['company_id']) {
            [$vs, $vp] = Tickets::visibleSql('x');
            $history = db()->all("SELECT x.id, x.number, x.subject, x.status_id, x.created_at FROM tickets x WHERE $vs AND x.id <> ? AND ("
                . ($t['company_id'] ? 'x.company_id = ?' : 'x.requester_email = ?') . ') ORDER BY x.id DESC LIMIT 8', array_merge($vp, [$t['id'], $t['company_id'] ?: $t['requester_email']]));
        }
        $children = db()->all('SELECT id, number, subject, status_id, status_category, assignee_id FROM tickets WHERE (parent_id = ? OR problem_id = ?) AND deleted_at IS NULL ORDER BY id', [$t['id'], $t['id']]);
        $parent = $t['parent_id'] ? Tickets::find((int) $t['parent_id']) : null;
        $problem = $t['problem_id'] ? Tickets::find((int) $t['problem_id']) : null;
        $this->touchPresence((int) $t['id'], false);
        view('tickets/show', [
            'title' => $t['number'] . ' · ' . $t['subject'], 't' => $t, 'messages' => $messages, 'files' => $files, 'events' => $events,
            'company' => $company, 'contact' => $contact, 'followers' => $followers, 'history' => $history, 'children' => $children,
            'parent' => $parent, 'problem' => $problem, 'links' => Links::of((int) $t['id']),
            'customFields' => Fields::forTicket($t), 'approvals' => Approvals::forTicket((int) $t['id']), 'checklist' => Checklist::items((int) $t['id']),
            'checklistTemplates' => Checklist::templates($tid), 'allowedStatuses' => Workflow::allowed($t),
            'timeEntries' => Time::entries((int) $t['id']), 'contract' => $t['contract_id'] ? Contracts::find((int) $t['contract_id'], $tid) : null,
            'contracts' => Contracts::forCompany($tid, $t['company_id'] ? (int) $t['company_id'] : null), 'assets' => Assets::forCompany($tid, $t['company_id'] ? (int) $t['company_id'] : null),
            'asset' => $t['asset_id'] ? Assets::find((int) $t['asset_id'], $tid) : null,
            'ai' => Ai::available() ? Ai::forPage($t) : null, 'following' => in_array($this->userId(), array_map('intval', array_column($followers, 'id')), true),
        ]);
    }

    // ================================================================== μηνύματα

    public function reply(string $id): void
    {
        $t = $this->ticket($id);
        $kind = (string) input('kind', 'reply');
        if (!in_array($kind, ['reply', 'note', 'forward'], true)) {
            json(['error' => 'Μη έγκυρος τύπος μηνύματος.'], 422);
        }
        $this->authorize('tickets.reply');
        $html = (string) input('body', '');
        if (mb_strlen($html) > 500000) {
            json(['error' => 'Το μήνυμα είναι πολύ μεγάλο.'], 422);
        }
        try {
            $files = $this->uploads();
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        if (trim(strip_tags($html, '<img>')) === '' && !$files) {
            json(['error' => 'Γράψτε ένα μήνυμα.'], 422);
        }
        $to = Tickets::addrList((string) input('to', ''));
        $cc = Tickets::addrList((string) input('cc', ''));
        $bcc = Tickets::addrList((string) input('bcc', ''));
        if ($kind === 'reply' && !$to) {
            $to = $t['requester_email'];
        }
        if ($kind !== 'note' && !$to) {
            json(['error' => $kind === 'forward' ? 'Συμπληρώστε τον παραλήπτη της προώθησης.' : 'Το ticket δεν έχει email αιτούντος: συμπληρώστε παραλήπτη ή γράψτε εσωτερική σημείωση.'], 422);
        }
        $time = Time::parse((string) input('time_spent', ''));
        $tracking = Setup::get('time_tracking', $this->tid());
        if ($tracking === 'required' && $kind !== 'note' && $time <= 0) {
            json(['error' => 'Συμπληρώστε τον χρόνο εργασίας.'], 422);
        }
        $status = (string) input('status_id', '');
        $o = [
            'to' => $kind === 'note' ? '' : $to, 'cc' => $kind === 'note' ? '' : $cc, 'bcc' => $kind === 'note' ? '' : $bcc,
            'files' => $files, 'time_spent' => $tracking === 'off' ? 0 : max(0, min(1440, $time)),
            'scheduled_at' => $kind !== 'note' ? (string) input('scheduled_at', '') : '',
            'status' => ctype_digit($status) && Lists::one('statuses', (int) $status) ? (int) $status : null,
            'subject' => $kind === 'forward' ? 'Fwd: ' . $t['subject'] : null,
            'file_ids' => $kind === 'forward' ? array_map('intval', (array) input('forward_files', [])) : [],
            'billable' => input('billable') === null ? null : input('billable') === '1',
        ];
        try {
            $mid = Tickets::addMessage((int) $t['id'], $kind, $html, $o);
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        if ($kind === 'reply' && $cc) {
            $all = array_unique(array_filter(array_merge(array_map('trim', explode(',', (string) $t['cc_emails'])), array_map('trim', explode(',', $cc)))));
            db()->update('tickets', ['cc_emails' => Tickets::addrList($all)], 'id = ?', [$t['id']]);
        }
        db()->query('DELETE FROM ticket_presence WHERE ticket_id = ? AND user_id = ?', [$t['id'], $this->userId()]);
        $m = db()->first('SELECT mail_status, mail_error FROM ticket_messages WHERE id = ?', [$mid]);
        json(['ok' => true, 'id' => $mid, 'mail_status' => $m['mail_status'], 'mail_error' => $m['mail_error'],
            'message' => match ($m['mail_status']) {
                'failed' => 'Το μήνυμα αποθηκεύτηκε αλλά το email δεν στάλθηκε: ' . $m['mail_error'],
                'scheduled' => 'Το μήνυμα θα σταλεί στις ' . format_date((string) $o['scheduled_at']) . '.',
                'sent' => 'Η απάντηση στάλθηκε.',
                default => $kind === 'note' ? 'Η σημείωση προστέθηκε.' : 'Το μήνυμα αποθηκεύτηκε.',
            }]);
    }

    /** Νέα προσπάθεια αποστολής μηνύματος που απέτυχε (ή άμεση αποστολή προγραμματισμένου) */
    public function resend(string $id): void
    {
        $this->authorize('tickets.reply');
        $m = db()->first("SELECT * FROM ticket_messages WHERE id = ? AND tenant_id = ? AND kind IN ('reply','forward') AND mail_status IN ('failed','scheduled') AND deleted_at IS NULL", [(int) $id, $this->tid()]);
        $t = $m ? Tickets::find((int) $m['ticket_id']) : null;
        if (!$t) {
            json(['error' => 'Το μήνυμα δεν βρέθηκε.'], 404);
        }
        if (input('cancel') === '1' && $m['mail_status'] === 'scheduled') {
            db()->update('ticket_messages', ['mail_status' => 'cancelled', 'scheduled_at' => null], 'id = ?', [$m['id']]);
            Tickets::event((int) $t['id'], 'send_cancelled');
            json(['ok' => true, 'message' => 'Η προγραμματισμένη αποστολή ακυρώθηκε (το μήνυμα έμεινε ως σημείωση στο ιστορικό).']);
        }
        Outbound::deliver($t, $m);
        $m = db()->first('SELECT mail_status, mail_error FROM ticket_messages WHERE id = ?', [$m['id']]);
        json($m['mail_status'] === 'sent' ? ['ok' => true, 'message' => 'Στάλθηκε.'] : ['error' => 'Δεν στάλθηκε: ' . $m['mail_error']], $m['mail_status'] === 'sent' ? 200 : 422);
    }

    /** Προεπισκόπηση email πριν την αποστολή (χωρίς αποστολή ή αποθήκευση) */
    public function preview(string $id): void
    {
        $this->authorize('tickets.reply');
        $t = Tickets::find((int) $id) ?? abort(404);
        $kind = input('kind') === 'forward' ? 'forward' : 'reply';
        $split = static fn (?string $v) => $v ? array_values(array_filter(array_map('trim', explode(',', $v)))) : [];
        json(['ok' => true] + Outbound::preview($t, (string) input('body', ''), $this->userId(), $kind,
            $split(Tickets::addrList((string) input('to', ''))), $split(Tickets::addrList((string) input('cc', ''))), $split(Tickets::addrList((string) input('bcc', '')))));
    }

    /** Headers εισερχόμενου email (κείμενο· εμφανίζεται με textContent) */
    public function headers(string $id): void
    {
        $m = db()->first("SELECT id, ticket_id, headers, message_id, external_id, mailbox_id FROM ticket_messages WHERE id = ? AND tenant_id = ? AND kind = 'customer' AND deleted_at IS NULL", [(int) $id, $this->tid()]);
        if (!$m || !Tickets::find((int) $m['ticket_id'])) {
            json(['error' => 'Το μήνυμα δεν βρέθηκε.'], 404);
        }
        $box = $m['mailbox_id'] ? db()->value('SELECT address FROM ticket_mailboxes WHERE id = ?', [$m['mailbox_id']]) : null;
        json(['ok' => true, 'headers' => (string) ($m['headers'] ?? ''), 'message_id' => (string) $m['message_id'], 'mailbox' => (string) ($box ?: '')]);
    }

    /** Διόρθωση εσωτερικής σημείωσης (μόνο από τον συντάκτη ή με tickets.manage) */
    public function editMessage(string $id): void
    {
        $m = db()->first("SELECT * FROM ticket_messages WHERE id = ? AND tenant_id = ? AND kind = 'note' AND deleted_at IS NULL", [(int) $id, $this->tid()]);
        $t = $m ? Tickets::find((int) $m['ticket_id']) : null;
        if (!$t || ((int) $m['user_id'] !== $this->userId() && !can('tickets.manage'))) {
            json(['error' => 'Δεν επιτρέπεται.'], 403);
        }
        if (input('delete') === '1') {
            db()->update('ticket_messages', ['deleted_at' => now()], 'id = ?', [$m['id']]);
            Tickets::event((int) $t['id'], 'note_deleted');
            json(['ok' => true]);
        }
        $html = \App\Crm\HtmlSanitizer::clean((string) input('body', ''));
        if (trim(strip_tags($html, '<img>')) === '') {
            json(['error' => 'Η σημείωση είναι κενή.'], 422);
        }
        db()->update('ticket_messages', ['body_html' => $html, 'body_text' => Tickets::toText($html), 'edited_at' => now()], 'id = ?', [$m['id']]);
        json(['ok' => true, 'html' => $html]);
    }

    public function file(string $id): void
    {
        $this->authorize('tickets.view');
        $f = db()->first("SELECT * FROM files WHERE id = ? AND tenant_id = ? AND entity_type = 'ticket' AND deleted_at IS NULL", [(int) $id, $this->tid()]);
        if (!$f || !Tickets::find((int) $f['entity_id'])) {
            abort(404, 'Το αρχείο δεν βρέθηκε.');
        }
        Files::send((string) $f['path'], (string) $f['name'], (string) $f['mime'], input('inline', '') === '1');
    }

    // ================================================================== αλλαγές

    public function update(string $id): void
    {
        $t = $this->ticket($id);
        $in = array_intersect_key($_POST, Tickets::FIELDS);
        if (!$in) {
            json(['error' => 'Καμία αλλαγή.'], 422);
        }
        if (!can('tickets.manage')) {
            // Χωρίς διαχείριση: κατάσταση / προτεραιότητα / κατηγορία / αιτία στα δικά του ή χωρίς υπεύθυνο, ανάθεση στον εαυτό του
            $mine = !$t['assignee_id'] || Assignees::has($t, $this->userId());
            foreach (array_keys($in) as $k) {
                $ok = match ($k) {
                    'assignee_id' => can('tickets.assign') || (string) $in[$k] === (string) $this->userId() || ($in[$k] === '' && (int) $t['assignee_id'] === $this->userId()),
                    'status_id', 'priority_id', 'category_id', 'resolution_id', 'type_id' => $mine && can('tickets.reply'),
                    'department_id' => can('tickets.assign'),
                    'contract_id', 'asset_id' => can('tickets.reply'),
                    'confidential' => can('tickets.confidential'),
                    default => false,
                };
                if (!$ok) {
                    json(['error' => 'Δεν έχετε δικαίωμα να αλλάξετε «' . Tickets::FIELDS[$k][0] . '».'], 403);
                }
            }
        }
        if (isset($in['assignee_id']) && $in['assignee_id'] !== '' && !in_array((int) $in['assignee_id'], array_map('intval', array_column(tenant_members(), 'id')), true)) {
            json(['error' => 'Ο χρήστης δεν είναι μέλος του οργανισμού.'], 422);
        }
        foreach (['company_id' => 'crm_companies', 'contact_id' => 'crm_contacts'] as $k => $table) {
            if (!empty($in[$k]) && !db()->value("SELECT 1 FROM {$table} WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [(int) $in[$k], $this->tid()])) {
                json(['error' => 'Μη έγκυρη εγγραφή.'], 422);
            }
        }
        foreach (['parent_id', 'problem_id'] as $k) {
            if (!empty($in[$k]) && ((int) $in[$k] === (int) $t['id'] || !Tickets::find((int) $in[$k]))) {
                json(['error' => 'Μη έγκυρο ticket.'], 422);
            }
        }
        try {
            $changes = Tickets::update($t, $in);
        } catch (ApprovalRequired $e) {
            json(['error' => $e->getMessage(), 'approval' => ['to_status_id' => $e->toStatusId, 'approver_id' => $e->approverId]], 409);
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]);
        json(['ok' => true, 'changes' => array_keys($changes), 'status_category' => $t['status_category'], 'assignee_id' => $t['assignee_id']]);
    }

    /**
     * Υπεύθυνοι ticket: ids[] (όλοι) και primary. Με δικαίωμα ανάθεσης: οποιοιδήποτε·
     * αλλιώς ο χρήστης μπορεί μόνο να προσθέσει / αφαιρέσει τον εαυτό του.
     */
    public function assignees(string $id): void
    {
        $t = $this->ticket($id);
        $uid = $this->userId();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('ids', [])))));
        $primary = (int) input('primary', 0) ?: null;
        $current = Assignees::ids((int) $t['id']);
        if (!can('tickets.assign') && !can('tickets.manage')) {
            $diff = array_merge(array_diff($ids, $current), array_diff($current, $ids));
            $primaryChange = $primary && $primary !== (int) $t['assignee_id'] && in_array($primary, $ids, true);
            if (!can('tickets.reply') || array_diff($diff, [$uid]) || ($primaryChange && $primary !== $uid && $t['assignee_id'] && (int) $t['assignee_id'] !== $uid)) {
                json(['error' => 'Μπορείτε να προσθέσετε ή να αφαιρέσετε μόνο τον εαυτό σας.'], 403);
            }
        }
        try {
            Assignees::set($t, $ids, $primary, $uid);
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]);
        json(['ok' => true, 'assignees' => Assignees::users((int) $t['id']), 'assignee_id' => $t['assignee_id']]);
    }

    /** Εφαρμογή macro: επιστρέφει το κείμενο για τον συνθέτη και τις νέες τιμές των πεδίων */
    public function macro(string $id): void
    {
        $t = $this->ticket($id);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα απάντησης.'], 403);
        }
        $m = Macros::find((int) input('macro_id'), $t, $this->userId());
        if (!$m) {
            json(['error' => 'Το macro δεν βρέθηκε.'], 404);
        }
        try {
            [$html, $changes] = Macros::apply($m, $t, $this->userId());
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]);
        $fields = array_intersect_key($t, array_flip(['status_id', 'priority_id', 'type_id', 'department_id', 'category_id', 'assignee_id', 'confidential']));
        json(['ok' => true, 'html' => $html, 'changes' => array_keys($changes), 'fields' => $fields]);
    }

    public function bulk(): void
    {
        $this->authorize('tickets.view');
        $ids = array_slice(array_unique(array_map('intval', (array) input('ids', []))), 0, 500);
        $action = (string) input('action', '');
        $value = (string) input('value', '');
        if (!$ids) {
            json(['error' => 'Δεν επιλέχθηκαν tickets.'], 422);
        }
        $field = ['assign' => 'assignee_id', 'status' => 'status_id', 'priority' => 'priority_id', 'department' => 'department_id', 'type' => 'type_id', 'category' => 'category_id'][$action] ?? null;
        $perm = match ($action) {
            'assign', 'assign_add', 'assign_remove', 'department' => 'tickets.assign',
            'delete' => 'tickets.manage',
            'merge' => 'tickets.manage',
            default => 'tickets.reply',
        };
        $self = $value === (string) $this->userId() && can('tickets.reply');
        if (!can($perm) && !(in_array($action, ['assign_add', 'assign_remove'], true) && $self)) {
            json(['error' => 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'], 403);
        }
        if (in_array($action, ['assign', 'assign_add', 'assign_remove'], true) && $value !== '' && !in_array((int) $value, array_map('intval', array_column(tenant_members(), 'id')), true)) {
            json(['error' => 'Μη έγκυρος χρήστης.'], 422);
        }
        $done = 0;
        $errors = [];
        $tickets = array_values(array_filter(array_map(static fn ($i) => Tickets::find($i), $ids)));
        if ($action === 'merge') {
            if (count($tickets) < 2) {
                json(['error' => 'Επιλέξτε τουλάχιστον δύο tickets.'], 422);
            }
            usort($tickets, static fn ($a, $b) => $a['id'] <=> $b['id']);
            $target = array_shift($tickets);
            foreach ($tickets as $s) {
                try {
                    Links::merge($s, Tickets::find((int) $target['id']));
                    $done++;
                } catch (RuntimeException $e) {
                    $errors[] = $s['number'] . ': ' . $e->getMessage();
                }
            }
            json(['ok' => true, 'done' => $done, 'errors' => $errors, 'message' => "Συγχωνεύθηκαν {$done} tickets στο {$target['number']}."]);
        }
        foreach ($tickets as $t) {
            try {
                if ($action === 'delete') {
                    db()->update('tickets', ['deleted_at' => now()], 'id = ?', [$t['id']]);
                    Audit::log('tickets.deleted', "Διαγραφή ticket {$t['number']}", 'ticket', (int) $t['id']);
                } elseif ($action === 'follow') {
                    Tickets::follow((int) $t['id'], $this->userId());
                } elseif ($action === 'assign') {
                    // αντικατάσταση: ο επιλεγμένος γίνεται ο μόνος υπεύθυνος (κενό = κανένας)
                    Assignees::set($t, $value === '' ? [] : [(int) $value], $value === '' ? null : (int) $value);
                } elseif ($action === 'assign_add' && $value !== '') {
                    Assignees::add($t, [(int) $value]);
                } elseif ($action === 'assign_remove' && $value !== '') {
                    Assignees::remove($t, [(int) $value]);
                } elseif ($field) {
                    Tickets::update($t, [$field => $value]);
                } else {
                    json(['error' => 'Άγνωστη ενέργεια.'], 422);
                }
                $done++;
            } catch (RuntimeException $e) {
                $errors[] = $t['number'] . ': ' . $e->getMessage();
            }
        }
        json(['ok' => true, 'done' => $done, 'errors' => $errors, 'message' => "Ενημερώθηκαν {$done} tickets." . ($errors ? ' ' . count($errors) . ' δεν άλλαξαν.' : '')]);
    }

    public function follow(string $id): void
    {
        $t = $this->ticket($id);
        $uid = (int) input('user_id', 0) ?: $this->userId();
        if ($uid !== $this->userId() && !can('tickets.assign')) {
            json(['error' => 'Δεν επιτρέπεται.'], 403);
        }
        if ($uid !== $this->userId() && !in_array($uid, array_map('intval', array_column(tenant_members(), 'id')), true)) {
            json(['error' => 'Μη έγκυρος χρήστης.'], 422);
        }
        $on = input('on', '1') === '1';
        $on ? Tickets::follow((int) $t['id'], $uid) : Tickets::unfollow((int) $t['id'], $uid);
        json(['ok' => true, 'following' => $on]);
    }

    public function destroy(string $id): void
    {
        $this->authorize('tickets.manage');
        $t = $this->ticket($id);
        db()->update('tickets', ['deleted_at' => now()], 'id = ?', [$t['id']]);
        Audit::log('tickets.deleted', "Διαγραφή ticket {$t['number']}", 'ticket', (int) $t['id']);
        Session::toast('success', 'Το ticket ' . $t['number'] . ' διαγράφηκε.');
        redirect('/tickets');
    }

    // ================================================================== σχέσεις

    public function merge(string $id): void
    {
        $this->authorize('tickets.manage');
        $t = $this->ticket($id);
        $target = Tickets::byNumber(trim((string) input('target', ''))) ?? (ctype_digit((string) input('target_id', '')) ? Tickets::find((int) input('target_id')) : null);
        if (!$target) {
            json(['error' => 'Δεν βρέθηκε το ticket προορισμού.'], 422);
        }
        try {
            Links::merge($t, $target);
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true, 'url' => url(Tickets::url($target))]);
    }

    public function split(string $id): void
    {
        $this->authorize('tickets.manage');
        $t = $this->ticket($id);
        try {
            $new = Links::split($t, (int) input('message_id', 0), trim((string) input('subject', '')));
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true, 'url' => url(Tickets::url($new))]);
    }

    public function link(string $id): void
    {
        $this->authorize('tickets.reply');
        $t = $this->ticket($id);
        $other = Tickets::byNumber(trim((string) input('other', ''))) ?? (ctype_digit((string) input('other_id', '')) ? Tickets::find((int) input('other_id')) : null);
        if (!$other) {
            json(['error' => 'Δεν βρέθηκε το ticket.'], 422);
        }
        if (input('remove') === '1') {
            Links::remove((int) $t['id'], (int) $other['id']);
        } else {
            Links::add((int) $t['id'], (int) $other['id'], (string) input('kind', 'related'));
            Tickets::event((int) $t['id'], 'linked', null, null, $other['number']);
        }
        json(['ok' => true]);
    }

    /** Αναζήτηση tickets (συγχώνευση, σχέσεις, γονικό) */
    public function lookup(): void
    {
        $this->authorize('tickets.view');
        $q = trim((string) input('q', ''));
        [$sql, $p] = Tickets::visibleSql('t');
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' AND (t.number LIKE ? OR t.subject LIKE ?)';
            array_push($p, $like, $like);
        }
        if ($ex = (int) input('exclude', 0)) {
            $sql .= ' AND t.id <> ?';
            $p[] = $ex;
        }
        $rows = db()->all("SELECT t.id, t.number, t.subject, t.status_id FROM tickets t WHERE $sql AND t.merged_into_id IS NULL ORDER BY t.id DESC LIMIT 15", $p);
        json(['data' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'label' => $r['number'] . ' · ' . $r['subject'], 'sub' => Lists::name('statuses', $r['status_id'], ''), 'number' => $r['number']], $rows)]);
    }

    // ================================================================== παρουσία

    private function touchPresence(int $ticketId, bool $typing): void
    {
        db()->query('INSERT INTO ticket_presence (ticket_id, user_id, typing, seen_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE typing = VALUES(typing), seen_at = VALUES(seen_at)',
            [$ticketId, $this->userId(), $typing ? 1 : 0, now()]);
    }

    /** Heartbeat κάθε ~15″: ποιοι άλλοι βλέπουν / γράφουν και αν ήρθαν νέα μηνύματα */
    public function presence(string $id): void
    {
        $t = $this->ticket($id);
        if (input('leave') === '1') {
            db()->query('DELETE FROM ticket_presence WHERE ticket_id = ? AND user_id = ?', [$t['id'], $this->userId()]);
            json(['ok' => true]);
        }
        $this->touchPresence((int) $t['id'], input('typing') === '1');
        if (random_int(1, 50) === 1) {
            db()->query('DELETE FROM ticket_presence WHERE seen_at < ?', [date('Y-m-d H:i:s', time() - 3600)]);
        }
        $others = db()->all('SELECT u.id, u.name, p.typing FROM ticket_presence p JOIN users u ON u.id = p.user_id WHERE p.ticket_id = ? AND p.user_id <> ? AND p.seen_at > ? ORDER BY u.name',
            [$t['id'], $this->userId(), date('Y-m-d H:i:s', time() - 45)]);
        $last = (int) input('last', 0);
        $new = db()->all('SELECT m.id, m.kind, COALESCE(u.name, m.from_name, m.from_email) AS author FROM ticket_messages m LEFT JOIN users u ON u.id = m.user_id
            WHERE m.ticket_id = ? AND m.id > ? AND m.deleted_at IS NULL AND (m.user_id IS NULL OR m.user_id <> ?) ORDER BY m.id', [$t['id'], $last, $this->userId()]);
        json(['others' => array_map(static fn ($o) => ['id' => (int) $o['id'], 'name' => $o['name'], 'typing' => (bool) $o['typing']], $others), 'new' => $new,
            'updated_at' => $t['updated_at']]);
    }

    /** Για τις καρτέλες πελάτη / επαφής: tickets του πελάτη */
    public static function forCustomer(string $col, int $id, int $limit = 20): array
    {
        if (!can('tickets.view') || !in_array($col, ['company_id', 'contact_id'], true)) {
            return [];
        }
        [$sql, $p] = Tickets::visibleSql('t');
        $p[] = $id;
        return db()->all("SELECT t.id, t.number, t.subject, t.status_id, t.status_category, t.priority_id, t.assignee_id, t.last_activity_at, t.created_at, u.name AS assignee_name
            FROM tickets t LEFT JOIN users u ON u.id = t.assignee_id WHERE $sql AND t.$col = ? AND t.merged_into_id IS NULL ORDER BY t.status_category IN ('solved','closed'), t.last_activity_at DESC LIMIT " . max(1, $limit), $p);
    }

}
