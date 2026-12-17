<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Tenant;
use App\Crm\Events;
use App\Crm\HtmlSanitizer;
use App\Files\Files;
use App\Notifications\Notifier;
use RuntimeException;
use Throwable;

/**
 * Tickets: ορατότητα, δημιουργία, αλλαγές πεδίων, μηνύματα, συνημμένα, ακόλουθοι, ιστορικό.
 *
 * Ορατότητα: με tickets.view_all όλα· αλλιώς τα tickets των τμημάτων του χρήστη (και των υπο-ομάδων όπου είναι υπεύθυνος),
 * των τμημάτων με ορατότητα «όλοι», όσα του έχουν ανατεθεί, όσα άνοιξε ή ακολουθεί, και όσα δεν έχουν τμήμα.
 * Τα εμπιστευτικά: μόνο με tickets.confidential ή όταν ο χρήστης είναι υπεύθυνος / δημιουργός / ακόλουθος.
 */
final class Tickets
{
    /** Πεδία που αλλάζουν από την πλαϊνή στήλη / μαζικές ενέργειες: πεδίο => [ετικέτα, λίστα] */
    public const FIELDS = [
        'status_id'     => ['Κατάσταση', 'statuses'],
        'priority_id'   => ['Προτεραιότητα', 'priorities'],
        'type_id'       => ['Τύπος', 'types'],
        'department_id' => ['Τμήμα', 'departments'],
        'category_id'   => ['Κατηγορία', 'categories'],
        'resolution_id' => ['Αιτία επίλυσης', 'resolutions'],
        'assignee_id'   => ['Υπεύθυνος', null],
        'company_id'    => ['Πελάτης', null],
        'contact_id'    => ['Επαφή', null],
        'subject'       => ['Θέμα', null],
        'due_at'        => ['Προθεσμία', null],
        'confidential'  => ['Εμπιστευτικό', null],
        'requester_email' => ['Email αιτούντος', null],
        'requester_name'  => ['Όνομα αιτούντος', null],
        'parent_id'     => ['Γονικό ticket', null],
        'problem_id'    => ['Πρόβλημα', null],
        'contract_id'   => ['Συμβόλαιο', null],
        'asset_id'      => ['Εξοπλισμός', null],
        'tags'          => ['Ετικέτες', null],
    ];

    private static array $deptCache = [];
    private static bool $booted = false;

    /** Ενέργειες συστήματος (κανόνες, SLA): χωρίς σιωπηρό χρήστη στο ιστορικό και στα μηνύματα */
    private static int $systemDepth = 0;

    public static function asSystem(callable $fn): mixed
    {
        self::$systemDepth++;
        try {
            return $fn();
        } finally {
            self::$systemDepth--;
        }
    }

    public static function currentUser(): ?int
    {
        return !self::$systemDepth && Auth::id() ? (int) Auth::id() : null;
    }

    /** Καταχώριση των hooks των ενοτήτων (μία φορά) */
    public static function boot(): void
    {
        if (!self::$booted) {
            self::$booted = true;
            Hooks::register();
        }
    }

    // ================================================================== ορατότητα

    /** Τμήματα όπου ο χρήστης είναι μέλος (και υπο-ομάδες τμημάτων όπου είναι υπεύθυνος) */
    public static function myDepartments(?int $uid = null): array
    {
        $uid ??= (int) Auth::id();
        $tid = (int) Tenant::id();
        $key = "$tid|$uid";
        if (isset(self::$deptCache[$key])) {
            return self::$deptCache[$key];
        }
        $rows = db()->all('SELECT m.department_id, m.role FROM ticket_department_members m JOIN ticket_departments d ON d.id = m.department_id AND d.tenant_id = ? WHERE m.user_id = ?', [$tid, $uid]);
        $ids = array_map('intval', array_column($rows, 'department_id'));
        $leads = array_map('intval', array_column(array_filter($rows, static fn ($r) => $r['role'] === 'lead'), 'department_id'));
        foreach (db()->all('SELECT id FROM ticket_departments WHERE tenant_id = ? AND manager_id = ?', [$tid, $uid]) as $r) {
            $ids[] = $leads[] = (int) $r['id'];
        }
        // Υπο-ομάδες (ένα επίπεδο αρκεί για τη συνηθισμένη δομή· δύο για σιγουριά)
        for ($i = 0; $i < 2 && $leads; $i++) {
            $in = implode(',', array_map('intval', $leads));
            $leads = array_map('intval', array_column(db()->all("SELECT id FROM ticket_departments WHERE tenant_id = ? AND parent_id IN ($in)", [$tid]), 'id'));
            $ids = array_merge($ids, $leads);
        }
        return self::$deptCache[$key] = array_values(array_unique($ids));
    }

    public static function isMember(int $departmentId, ?int $uid = null): bool
    {
        return in_array($departmentId, self::myDepartments($uid), true);
    }

    /** Τμήματα που βλέπει ο χρήστης (για φίλτρα και επιλογές) */
    public static function visibleDepartments(): array
    {
        $all = Lists::get('departments');
        if (can('tickets.view_all')) {
            return $all;
        }
        $mine = self::myDepartments();
        return array_filter($all, static fn ($d) => $d['visibility'] === 'all' || in_array((int) $d['id'], $mine, true));
    }

    /** WHERE για τα ορατά tickets: [sql, params] (με alias t) */
    public static function visibleSql(string $t = 't'): array
    {
        $tid = (int) Tenant::id();
        $uid = (int) Auth::id();
        $sql = "{$t}.tenant_id = ? AND {$t}.deleted_at IS NULL";
        $p = [$tid];
        $mineSql = "({$t}.assignee_id = ? OR {$t}.created_by = ? OR EXISTS (SELECT 1 FROM ticket_followers tf WHERE tf.ticket_id = {$t}.id AND tf.user_id = ?)"
            . " OR EXISTS (SELECT 1 FROM ticket_assignees tas WHERE tas.ticket_id = {$t}.id AND tas.user_id = ?))";
        if (!can('tickets.view_all')) {
            $depts = array_keys(self::visibleDepartments());
            $in = $depts ? implode(',', array_map('intval', $depts)) : '0';
            $sql .= " AND ({$t}.department_id IS NULL OR {$t}.department_id IN ($in) OR $mineSql)";
            array_push($p, $uid, $uid, $uid, $uid);
        }
        if (!can('tickets.confidential')) {
            $sql .= " AND ({$t}.confidential = 0 OR $mineSql)";
            array_push($p, $uid, $uid, $uid, $uid);
        }
        return [$sql, $p];
    }

    public static function canSee(array $t): bool
    {
        if ((int) $t['tenant_id'] !== (int) Tenant::id() || $t['deleted_at'] !== null || !can('tickets.view')) {
            return false;
        }
        $uid = (int) Auth::id();
        $mine = Assignees::has($t, $uid) || (int) $t['created_by'] === $uid
            || (bool) db()->value('SELECT 1 FROM ticket_followers WHERE ticket_id = ? AND user_id = ?', [$t['id'], $uid]);
        if ((int) $t['confidential'] === 1 && !can('tickets.confidential') && !$mine) {
            return false;
        }
        if (can('tickets.view_all') || $mine || !$t['department_id']) {
            return true;
        }
        return isset(self::visibleDepartments()[(int) $t['department_id']]);
    }

    /** Ticket που βλέπει ο χρήστης */
    public static function find(int $id): ?array
    {
        $t = db()->first('SELECT * FROM tickets WHERE id = ? AND tenant_id = ?', [$id, (int) Tenant::id()]);
        return $t && self::canSee($t) ? $t : null;
    }

    public static function byNumber(string $number): ?array
    {
        $t = db()->first('SELECT * FROM tickets WHERE tenant_id = ? AND number = ? AND deleted_at IS NULL', [(int) Tenant::id(), $number]);
        return $t && self::canSee($t) ? $t : null;
    }

    // ================================================================== αρίθμηση

    public static function nextNumber(?int $tid = null): string
    {
        $tid ??= (int) Tenant::id();
        $yearly = Setup::get('number_reset', $tid) === 'yearly';
        $year = $yearly ? (int) date('Y') : 0;
        db()->query(
            'INSERT INTO crm_sequences (tenant_id, name, year, value) VALUES (?, ?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)',
            [$tid, 'ticket', $year]
        );
        $n = (int) db()->value('SELECT LAST_INSERT_ID()');
        for ($i = 0; $i < 50; $i++) {
            $num = self::formatNumber(Setup::get('number_format', $tid), $n + $i);
            if (!db()->value('SELECT 1 FROM tickets WHERE tenant_id = ? AND number = ?', [$tid, $num])) {
                if ($i) {
                    db()->query('UPDATE crm_sequences SET value = ? WHERE tenant_id = ? AND name = ? AND year = ?', [$n + $i, $tid, 'ticket', $year]);
                }
                return $num;
            }
        }
        return self::formatNumber('T-{0000}', $n) . '-' . bin2hex(random_bytes(2));
    }

    /** «T-{Y}-{0000}» → T-2026-0042 */
    public static function formatNumber(string $format, int $n): string
    {
        $format = trim($format) !== '' ? $format : 'T-{0000}';
        $out = strtr($format, ['{Y}' => date('Y'), '{y}' => date('y'), '{M}' => date('m')]);
        $out = (string) preg_replace_callback('/\{(0+)\}/', static fn ($m) => str_pad((string) $n, strlen($m[1]), '0', STR_PAD_LEFT), $out, 1, $count);
        if (!$count) {
            $out .= $n;
        }
        return mb_substr((string) preg_replace('/[^\p{L}\p{N}\-_\/.#]/u', '', $out), 0, 40);
    }

    // ================================================================== δημιουργία

    /**
     * Νέο ticket. $d: subject, department_id, type_id, priority_id, category_id, assignee_id, company_id, contact_id,
     * requester_email, requester_name, channel, due_at, confidential, parent_id, problem_id, mailbox_id
     * $first: πρώτο μήνυμα [html, kind (customer|note|reply), files, from_email, from_name, message_id, cc, via]
     */
    public static function create(array $d, ?array $first = null, ?int $actor = null): int
    {
        self::boot();
        $tid = (int) Tenant::id();
        Setup::ensure($tid);
        $actor ??= self::currentUser();
        $email = isset($d['requester_email']) ? mb_strtolower(trim((string) $d['requester_email'])) : null;
        $email = $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        $contactId = !empty($d['contact_id']) ? (int) $d['contact_id'] : null;
        $companyId = !empty($d['company_id']) ? (int) $d['company_id'] : null;
        if (!$contactId && $email) {
            $c = db()->first('SELECT id, company_id FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$tid, $email]);
            if ($c) {
                $contactId = (int) $c['id'];
                $companyId ??= $c['company_id'] ? (int) $c['company_id'] : null;
            }
        }
        if ($contactId && !$companyId) {
            $companyId = ((int) db()->value('SELECT company_id FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$contactId, $tid])) ?: null;
        }
        if (!$companyId && $email) {
            $companyId = ((int) db()->value('SELECT id FROM crm_companies WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL LIMIT 1', [$tid, $email])) ?: null;
        }
        if ($contactId && !$email) {
            $email = ((string) db()->value('SELECT email FROM crm_contacts WHERE id = ?', [$contactId])) ?: null;
        }
        $status = !empty($d['status_id']) ? (int) $d['status_id'] : (Lists::statusFor('new') ?? Lists::defaultId('statuses'));
        $dept = !empty($d['department_id']) ? (int) $d['department_id'] : ((int) Setup::get('default_department', $tid) ?: Lists::defaultId('departments'));
        $row = [
            'tenant_id'       => $tid,
            'number'          => self::nextNumber($tid),
            'subject'         => mb_substr(trim((string) ($d['subject'] ?? '')) ?: '(χωρίς θέμα)', 0, 255),
            'department_id'   => $dept ?: null,
            'type_id'         => !empty($d['type_id']) ? (int) $d['type_id'] : Lists::defaultId('types'),
            'status_id'       => $status,
            'status_category' => Lists::one('statuses', $status)['category'] ?? 'new',
            'status_changed_at' => now(),
            'priority_id'     => !empty($d['priority_id']) ? (int) $d['priority_id'] : Lists::defaultId('priorities'),
            'category_id'     => !empty($d['category_id']) ? (int) $d['category_id'] : null,
            'assignee_id'     => !empty($d['assignee_id']) ? (int) $d['assignee_id'] : null,
            'company_id'      => $companyId,
            'contact_id'      => $contactId,
            'requester_email' => $email,
            'requester_name'  => isset($d['requester_name']) ? mb_substr(trim((string) $d['requester_name']), 0, 190) ?: null : null,
            'channel'         => isset(Lists::CHANNELS[$d['channel'] ?? '']) ? $d['channel'] : 'internal',
            'parent_id'       => !empty($d['parent_id']) ? (int) $d['parent_id'] : null,
            'problem_id'      => !empty($d['problem_id']) ? (int) $d['problem_id'] : null,
            'confidential'    => !empty($d['confidential']) ? 1 : 0,
            'mailbox_id'      => !empty($d['mailbox_id']) ? (int) $d['mailbox_id'] : null,
            'contract_id'     => self::contractFor($tid, $companyId, $d['contract_id'] ?? null),
            'asset_id'        => self::assetFor($tid, $companyId, $d['asset_id'] ?? null),
            'due_at'          => !empty($d['due_at']) ? date('Y-m-d H:i:s', (int) strtotime((string) $d['due_at'])) : null,
            'language'        => $d['language'] ?? null,
            'tags'            => isset($d['tags']) ? self::normalizeTags((string) $d['tags']) : null,
            'cc_emails'       => isset($d['cc_emails']) ? self::addrList($d['cc_emails']) : null,
            'created_by'      => $actor,
            'created_at'      => now(),
            'last_activity_at' => now(),
            'last_customer_at' => ($first['kind'] ?? '') === 'customer' ? now() : null,
            'assigned_at'     => !empty($d['assignee_id']) ? now() : null,
        ];
        $id = db()->insert('tickets', $row);
        Assignees::initial($id, $tid, $row['assignee_id'], (array) ($d['assignee_ids'] ?? []), $actor);
        self::event($id, 'created', null, null, $row['channel'], $actor);
        if ($actor && $row['channel'] === 'internal') {
            self::follow($id, $actor);
        }
        if ($first && trim(strip_tags((string) ($first['html'] ?? ''), '<img>')) !== '') {
            self::addMessage($id, (string) ($first['kind'] ?? 'customer'), (string) $first['html'], $first + ['user_id' => $actor, 'initial' => true]);
        }
        if (!empty($d['fields']) && is_array($d['fields'])) {
            Fields::store($id, $tid, $d['fields']);
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        // Κανόνες δρομολόγησης, SLA, αυτόματη ανάθεση (οι επόμενες φάσεις προσθέτουν εδώ)
        foreach (self::$onCreate as $fn) {
            try {
                $fn($t);
            } catch (Throwable $e) {
                self::log($e);
            }
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        }
        if (!$t['assignee_id']) {
            Assign::auto($t);
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        }
        Audit::log('tickets.created', "Νέο ticket {$t['number']}: {$t['subject']}", 'ticket', $id, ['channel' => $t['channel']], $actor);
        self::notifyNew($t);
        Events::emit('ticket.created', 'ticket', $id, self::payload($t));
        return $id;
    }

    /** Συμβόλαιο νέου ticket: το ζητούμενο αν ανήκει στον πελάτη, αλλιώς το μοναδικό ενεργό του πελάτη */
    private static function contractFor(int $tid, ?int $companyId, mixed $want): ?int
    {
        if ($want && $companyId && (int) db()->value('SELECT company_id FROM ticket_contracts WHERE id = ? AND tenant_id = ?', [(int) $want, $tid]) === $companyId) {
            return (int) $want;
        }
        return Contracts::autoFor($tid, $companyId);
    }

    /** Εξοπλισμός νέου ticket: του ίδιου πελάτη ή χωρίς πελάτη */
    private static function assetFor(int $tid, ?int $companyId, mixed $want): ?int
    {
        if (!$want) {
            return null;
        }
        $a = db()->first('SELECT company_id FROM ticket_assets WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [(int) $want, $tid]);
        return $a && (!$a['company_id'] || (int) $a['company_id'] === $companyId) ? (int) $want : null;
    }

    /** @var list<callable(array): void> Ενέργειες μετά τη δημιουργία (κανόνες, SLA) */
    public static array $onCreate = [];
    /** @var list<callable(array, array, array): void> Ενέργειες μετά από αλλαγή (ticket πριν, μετά, αλλαγές) */
    public static array $onUpdate = [];

    /** Επιπλέον αλλαγές για το επόμενο update() (π.χ. υπεύθυνοι), ώστε κανόνες/webhooks να τις δουν σε ένα γεγονός */
    public static array $pendingChanges = [];
    /** @var list<callable(array, array): void> Ενέργειες μετά από νέο μήνυμα (ticket, μήνυμα) */
    public static array $onMessage = [];

    // ================================================================== αλλαγές

    /**
     * Ελέγχει αν επιτρέπεται η μετάβαση σε κατάσταση επίλυσης/κλεισίματος. null = εντάξει, αλλιώς μήνυμα.
     */
    public static function closeBlocker(array $t, array $changes): ?string
    {
        $status = Lists::one('statuses', $changes['status_id'] ?? $t['status_id']);
        if (!$status || !in_array($status['category'], ['solved', 'closed'], true) || in_array($t['status_category'], ['solved', 'closed'], true)) {
            return null;
        }
        $tid = (int) $t['tenant_id'];
        if (Setup::get('require_resolution', $tid) === '1' && empty($changes['resolution_id'] ?? $t['resolution_id'])) {
            return 'Επιλέξτε αιτία επίλυσης πριν κλείσει το ticket.';
        }
        if (Setup::get('require_category', $tid) === '1' && empty($changes['category_id'] ?? $t['category_id'])) {
            return 'Επιλέξτε κατηγορία πριν κλείσει το ticket.';
        }
        if (Setup::get('require_time_on_close', $tid) === '1' && (int) $t['time_spent_min'] <= 0) {
            return 'Καταγράψτε τον χρόνο εργασίας πριν κλείσει το ticket.';
        }
        if (Setup::get('block_close_children', $tid) === '1') {
            $open = (int) db()->value("SELECT COUNT(*) FROM tickets WHERE parent_id = ? AND deleted_at IS NULL AND status_category IN ('new','open','pending')", [$t['id']]);
            if ($open) {
                return "Υπάρχουν {$open} ανοιχτά θυγατρικά tickets.";
            }
        }
        foreach (self::$closeChecks as $fn) {
            if ($msg = $fn($t, $changes)) {
                return $msg;
            }
        }
        return null;
    }

    /** @var list<callable(array, array): ?string> Επιπλέον έλεγχοι κλεισίματος (checklist, πεδία, εγκρίσεις) */
    public static array $closeChecks = [];

    /** @var list<callable(array, int, ?int): ?string> Έλεγχοι αλλαγής κατάστασης από χρήστη (ροές, εγκρίσεις) */
    public static array $statusChecks = [];

    /**
     * Αλλαγή πεδίων. Επιστρέφει τις αλλαγές [πεδίο => [from, to]].
     * Δεν κάνει έλεγχο δικαιωμάτων (ο καλών)· κάνει έλεγχο εγκυρότητας τιμών.
     */
    public static function update(array $t, array $in, ?int $actor = null, bool $silent = false, bool $system = false): array
    {
        self::boot();
        $actor ??= self::currentUser();
        $tid = (int) $t['tenant_id'];
        $data = [];
        foreach ($in as $k => $v) {
            if (!array_key_exists($k, self::FIELDS)) {
                continue;
            }
            $list = self::FIELDS[$k][1];
            if ($list) {
                $v = $v === '' || $v === null ? null : (int) $v;
                if ($v !== null && !Lists::one($list, $v)) {
                    throw new RuntimeException('Μη έγκυρη τιμή για «' . self::FIELDS[$k][0] . '».');
                }
                if (in_array($k, ['status_id', 'priority_id', 'type_id'], true) && $v === null) {
                    continue;
                }
            } elseif ($k === 'assignee_id') {
                $v = $v ? (int) $v : null;
                if ($v && !db()->value("SELECT 1 FROM tenant_users tu JOIN users u ON u.id = tu.user_id WHERE tu.tenant_id = ? AND tu.user_id = ? AND u.status = 'active' AND u.deleted_at IS NULL", [$tid, $v])) {
                    throw new RuntimeException('Ο χρήστης δεν είναι ενεργό μέλος του οργανισμού.');
                }
            } elseif ($k === 'company_id') {
                $v = $v ? (int) $v : null;
                if ($v && !db()->value('SELECT 1 FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$v, $tid])) {
                    throw new RuntimeException('Ο πελάτης δεν βρέθηκε.');
                }
            } elseif ($k === 'contact_id') {
                $v = $v ? (int) $v : null;
                if ($v && !db()->value('SELECT 1 FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$v, $tid])) {
                    throw new RuntimeException('Η επαφή δεν βρέθηκε.');
                }
            } elseif (in_array($k, ['parent_id', 'problem_id'], true)) {
                $v = $v ? (int) $v : null;
                if ($v && ($v === (int) $t['id'] || !db()->value('SELECT 1 FROM tickets WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$v, $tid]))) {
                    throw new RuntimeException('Το συνδεδεμένο ticket δεν βρέθηκε.');
                }
            } elseif ($k === 'contract_id') {
                $v = $v ? (int) $v : null;
                if ($v) {
                    Contracts::validFor($v, ['company_id' => array_key_exists('company_id', $in) ? $in['company_id'] : $t['company_id']] + $t);
                }
            } elseif ($k === 'asset_id') {
                $v = $v ? (int) $v : null;
                $company = array_key_exists('company_id', $in) ? (int) $in['company_id'] : (int) $t['company_id'];
                $a = $v ? db()->first('SELECT company_id FROM ticket_assets WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$v, $tid]) : null;
                if ($v && (!$a || ($a['company_id'] && (int) $a['company_id'] !== $company))) {
                    throw new RuntimeException($a ? 'Ο εξοπλισμός ανήκει σε άλλον πελάτη.' : 'Ο εξοπλισμός δεν βρέθηκε.');
                }
            } elseif ($k === 'subject') {
                $v = mb_substr(trim((string) $v), 0, 255);
                if ($v === '') {
                    throw new RuntimeException('Το θέμα δεν μπορεί να είναι κενό.');
                }
            } elseif ($k === 'due_at') {
                $v = $v ? date('Y-m-d H:i:s', (int) strtotime((string) $v)) : null;
            } elseif ($k === 'confidential') {
                $v = !empty($v) && $v !== '0' ? 1 : 0;
            } elseif ($k === 'requester_email') {
                $v = $v ? mb_strtolower(trim((string) $v)) : null;
                if ($v && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Μη έγκυρο email αιτούντος.');
                }
            } elseif ($k === 'requester_name') {
                $v = $v ? mb_substr(trim((string) $v), 0, 190) : null;
            } elseif ($k === 'tags') {
                $v = self::normalizeTags((string) $v);
            }
            $old = $t[$k];
            if ((string) $old !== (string) $v) {
                $data[$k] = $v;
            }
        }
        if (!$data) {
            return [];
        }
        if (array_key_exists('category_id', $data) && $data['category_id'] && !array_key_exists('department_id', $data)) {
            // κατηγορία άλλου τμήματος: δεκτή, απλώς δεν φιλτράρεται
        }
        if (isset($data['status_id']) && !$system) {
            // πρώτα οι έλεγχοι κλεισίματος (δεν έχει νόημα αίτημα έγκρισης για ticket που δεν μπορεί να κλείσει),
            // μετά η ροή καταστάσεων / εγκρίσεις (μπορεί να ρίξει ApprovalRequired)
            if ($msg = self::closeBlocker($t, $data)) {
                throw new RuntimeException($msg);
            }
            foreach (self::$statusChecks as $fn) {
                if ($msg = $fn($t, (int) $data['status_id'], $actor)) {
                    throw new RuntimeException($msg);
                }
            }
        }
        $now = now();
        if (isset($data['status_id'])) {
            $cat = Lists::one('statuses', $data['status_id'])['category'];
            $data['status_category'] = $cat;
            if ($cat !== $t['status_category']) {
                $data['status_changed_at'] = $now;
            }
            if ($cat === 'solved' && !$t['resolved_at']) {
                $data['resolved_at'] = $now;
            }
            if ($cat === 'closed') {
                $data['closed_at'] = $now;
                $data['resolved_at'] = $t['resolved_at'] ?: $now;
            }
            if (Lists::isOpenCategory($cat) && !Lists::isOpenCategory($t['status_category'])) {
                $data['resolved_at'] = null;
                $data['closed_at'] = null;
                $data['reopened'] = (int) $t['reopened'] + 1;
            }
        }
        if (array_key_exists('assignee_id', $data)) {
            $data['assigned_at'] = $data['assignee_id'] ? $now : null;
        }
        $data['updated_at'] = $now;
        $data['last_activity_at'] = $now;
        db()->update('tickets', $data, 'id = ? AND tenant_id = ?', [$t['id'], $tid]);
        $after = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]);
        if (array_key_exists('assignee_id', $data)) {
            Assignees::syncPrimary($t, $after, $actor);
        }

        $changes = [];
        foreach (array_keys(self::FIELDS) as $k) {
            if (array_key_exists($k, $data)) {
                $changes[$k] = ['from' => $t[$k], 'to' => $after[$k]];
                self::event((int) $t['id'], 'changed', $k, self::display($k, $t[$k]), self::display($k, $after[$k]), $actor);
            }
        }
        $changes += self::$pendingChanges;
        self::$pendingChanges = [];
        if (!$changes) {
            return [];
        }
        foreach (self::$onUpdate as $fn) {
            try {
                $fn($t, $after, $changes);
            } catch (Throwable $e) {
                self::log($e);
            }
        }
        Audit::log('tickets.updated', "Ενημέρωση ticket {$after['number']}", 'ticket', (int) $t['id'], ['changes' => $changes], $actor);
        if (!$silent) {
            self::notifyChanges($t, $after, $changes, $actor);
        }
        $payload = self::payload($after);
        Events::emit('ticket.updated', 'ticket', (int) $t['id'], $payload, $changes);
        if (isset($changes['assignee_id']) && $after['assignee_id']) {
            Events::emit('ticket.assigned', 'ticket', (int) $t['id'], $payload, $changes);
        }
        if (isset($changes['status_id'])) {
            Events::emit('ticket.status_changed', 'ticket', (int) $t['id'], $payload, $changes);
            if (in_array($after['status_category'], ['solved', 'closed'], true) && Lists::isOpenCategory($t['status_category'])) {
                Events::emit('ticket.solved', 'ticket', (int) $t['id'], $payload, $changes);
            }
            if (Lists::isOpenCategory($after['status_category']) && !Lists::isOpenCategory($t['status_category'])) {
                Events::emit('ticket.reopened', 'ticket', (int) $t['id'], $payload, $changes);
            }
        }
        return $changes;
    }

    /** Τιμή για το ιστορικό (ονόματα αντί για ids) */
    public static function display(string $k, mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        $list = self::FIELDS[$k][1] ?? null;
        if ($list) {
            return Lists::name($list, $v);
        }
        return match ($k) {
            'assignee_id' => (string) (db()->value('SELECT name FROM users WHERE id = ?', [(int) $v]) ?: "#{$v}"),
            'company_id'  => (string) (db()->value('SELECT name FROM crm_companies WHERE id = ?', [(int) $v]) ?: "#{$v}"),
            'contact_id'  => (string) (db()->value("SELECT CONCAT_WS(' ', first_name, last_name) FROM crm_contacts WHERE id = ?", [(int) $v]) ?: "#{$v}"),
            'parent_id', 'problem_id' => (string) (db()->value('SELECT number FROM tickets WHERE id = ?', [(int) $v]) ?: "#{$v}"),
            'contract_id' => (string) (db()->value('SELECT name FROM ticket_contracts WHERE id = ?', [(int) $v]) ?: "#{$v}"),
            'asset_id'    => (string) (db()->value('SELECT name FROM ticket_assets WHERE id = ?', [(int) $v]) ?: "#{$v}"),
            'confidential' => $v ? 'Ναι' : 'Όχι',
            'due_at' => format_date((string) $v),
            default => mb_substr((string) $v, 0, 255),
        };
    }

    // ================================================================== μηνύματα

    /**
     * Νέο μήνυμα στο ticket.
     * kind: reply (απάντηση προς πελάτη, στέλνεται email), note (εσωτερική σημείωση), customer (από τον πελάτη), forward, system
     * $o: user_id, contact_id, from_email, from_name, to, cc, bcc, files (λίστα $_FILES εγγραφών ή έτοιμων [name, ext, mime, size, sha256, path]),
     *     file_ids (υπάρχοντα αρχεία του ticket), message_id, in_reply_to, external_id, time_spent, status (κατάσταση μετά), via, scheduled_at, send (bool)
     */
    public static function addMessage(int $ticketId, string $kind, string $html, array $o = []): int
    {
        self::boot();
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$ticketId]);
        if (!$t) {
            throw new RuntimeException('Το ticket δεν βρέθηκε.');
        }
        $kind = in_array($kind, ['reply', 'note', 'customer', 'forward', 'system'], true) ? $kind : 'note';
        // $o['max']: μεγαλύτερο όριο για κείμενα που γράφει ο συνεργάτης με τον πλήρη editor (πίνακες, εικόνες)
        $html = HtmlSanitizer::clean($html, max(HtmlSanitizer::MAX, min(200000, (int) ($o['max'] ?? 0))));
        $text = self::toText($html);
        $uid = $o['user_id'] ?? (in_array($kind, ['reply', 'note', 'forward'], true) ? self::currentUser() : null);
        $out = in_array($kind, ['reply', 'forward'], true);
        $time = max(0, (int) ($o['time_spent'] ?? 0));
        $scheduled = !empty($o['scheduled_at']) && strtotime((string) $o['scheduled_at']) > time() ? date('Y-m-d H:i:s', (int) strtotime((string) $o['scheduled_at'])) : null;
        $row = [
            'tenant_id'   => (int) $t['tenant_id'],
            'ticket_id'   => $ticketId,
            'kind'        => $kind,
            'user_id'     => $uid,
            'contact_id'  => $o['contact_id'] ?? ($kind === 'customer' ? $t['contact_id'] : null),
            'from_email'  => isset($o['from_email']) ? mb_substr((string) $o['from_email'], 0, 190) : null,
            'from_name'   => isset($o['from_name']) ? mb_substr((string) $o['from_name'], 0, 190) : null,
            'to_list'     => self::addrList($o['to'] ?? ($kind === 'reply' ? (string) $t['requester_email'] : '')),
            'cc_list'     => self::addrList($o['cc'] ?? ''),
            'bcc_list'    => self::addrList($o['bcc'] ?? ''),
            'subject'     => isset($o['subject']) ? mb_substr((string) $o['subject'], 0, 255) : null,
            'body_html'   => $html,
            'body_text'   => $text,
            'message_id'  => isset($o['message_id']) ? mb_substr((string) $o['message_id'], 0, 255) : null,
            'in_reply_to' => isset($o['in_reply_to']) ? mb_substr((string) $o['in_reply_to'], 0, 255) : null,
            'external_id' => isset($o['external_id']) ? mb_substr((string) $o['external_id'], 0, 255) : null,
            'mail_status' => $out && ($o['send'] ?? true) ? ($scheduled ? 'scheduled' : 'queued') : null,
            'scheduled_at' => $scheduled,
            'time_spent_min' => $time,
            'via'         => isset($o['via']) ? mb_substr((string) $o['via'], 0, 30) : null,
            'created_at'  => now(),
        ];
        $mid = db()->insert('ticket_messages', $row);
        foreach ((array) ($o['files'] ?? []) as $f) {
            self::attach($t, $mid, $f, $uid, $o['cids'][$f['name'] ?? ''] ?? null);
        }
        foreach ((array) ($o['file_ids'] ?? []) as $fid) {
            if (db()->value("SELECT 1 FROM files WHERE id = ? AND tenant_id = ? AND entity_type = 'ticket' AND entity_id = ? AND deleted_at IS NULL", [(int) $fid, $t['tenant_id'], $ticketId])) {
                db()->query('INSERT IGNORE INTO ticket_message_files (message_id, file_id) VALUES (?, ?)', [$mid, (int) $fid]);
            }
        }

        // Μετρητές και χρόνοι
        $now = now();
        $upd = ['last_activity_at' => $now, 'updated_at' => $now];
        if ($kind === 'customer') {
            $upd['last_customer_at'] = $now;
        }
        if ($out) {
            $upd['last_agent_at'] = $now;
            $upd['replies'] = (int) $t['replies'] + 1;
            if (!$t['first_responded_at'] && empty($o['initial'])) {
                $upd['first_responded_at'] = $now;
            }
        }
        if ($time) {
            // καταγραφή χρόνου (συμβόλαιο / τράπεζα ωρών / χρέωση) — ενημερώνει και το σύνολο του ticket
            Time::log($t, min($time, Time::MAX_MINUTES), $uid, ['billable' => $o['billable'] ?? null, 'message_id' => $mid]);
            $t['time_spent_min'] = (int) db()->value('SELECT time_spent_min FROM tickets WHERE id = ?', [$ticketId]);
        }
        db()->update('tickets', $upd, 'id = ?', [$ticketId]);
        $t = array_merge($t, $upd);

        // Ανάθεση σε όποιον απαντά πρώτος
        if ($out && $uid && !$t['assignee_id'] && Setup::get('assign_on_reply', (int) $t['tenant_id']) === '1') {
            self::update($t, ['assignee_id' => $uid], $uid, true);
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$ticketId]);
        }
        // Κατάσταση μετά το μήνυμα
        if (empty($o['initial'])) {
            $next = $o['status'] ?? null;
            if (!$next && $out) {
                $rule = Setup::get('status_after_reply', (int) $t['tenant_id']);
                $next = $rule === 'keep' ? null : Lists::statusFor($rule);
            }
            if (!$next && $kind === 'customer') {
                $rule = Setup::get('status_after_customer', (int) $t['tenant_id']);
                $cat = $t['status_category'];
                if ($rule === 'open' && $cat !== 'open' && $cat !== 'new') {
                    $next = Lists::statusFor('open');
                }
            }
            if ($next && (int) $next !== (int) $t['status_id']) {
                try {
                    // αυτόματη κατάσταση (μετά από απάντηση / μήνυμα πελάτη): χωρίς έλεγχο ροής· η επιλογή του χρήστη ελέγχεται
                    self::update($t, ['status_id' => $next], $uid, true, empty($o['status']));
                } catch (RuntimeException $e) {
                    // π.χ. υποχρεωτική αιτία ή ροή: η κατάσταση μένει ως έχει
                }
                $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$ticketId]);
            }
        }

        $msg = db()->first('SELECT * FROM ticket_messages WHERE id = ?', [$mid]);
        if ($row['mail_status'] === 'queued') {
            Outbound::deliver($t, $msg);
            $msg = db()->first('SELECT * FROM ticket_messages WHERE id = ?', [$mid]);
        }
        foreach (self::$onMessage as $fn) {
            try {
                $fn($t, $msg);
            } catch (Throwable $e) {
                self::log($e);
            }
        }
        if (!empty($o['initial']) && $kind === 'note') {
            // σημείωση κατά τη δημιουργία: ειδοποιούνται μόνο όσοι αναφέρονται με @
            self::notifyMentions($t, $msg);
        }
        if (empty($o['initial'])) {
            self::notifyMessage($t, $msg);
            $payload = self::payload($t) + ['message' => ['id' => $mid, 'kind' => $kind, 'text' => mb_substr($text, 0, 2000)]];
            if ($kind === 'customer') {
                Events::emit('ticket.customer_replied', 'ticket', $ticketId, $payload);
            } elseif ($kind === 'reply') {
                Events::emit('ticket.replied', 'ticket', $ticketId, $payload);
            } elseif ($kind === 'note') {
                Events::emit('ticket.note_added', 'ticket', $ticketId, $payload);
            }
            if ($uid && $kind !== 'customer') {
                self::follow($ticketId, $uid);
            }
        }
        return $mid;
    }

    /** Αποθήκευση συνημμένου: $f είναι εγγραφή $_FILES ή έτοιμο αποτέλεσμα αποθήκευσης (με path) */
    public static function attach(array $t, int $messageId, array $f, ?int $uid, ?string $cid = null): ?int
    {
        try {
            $meta = isset($f['path'], $f['sha256']) ? $f : Files::storeUpload($f, 'files');
        } catch (RuntimeException $e) {
            if (isset($f['tmp_name'])) {
                throw $e;
            }
            return null;
        }
        $fid = db()->insert('files', [
            'tenant_id' => (int) $t['tenant_id'], 'entity_type' => 'ticket', 'entity_id' => (int) $t['id'], 'folder' => '',
            'name' => $meta['name'], 'ext' => $meta['ext'], 'mime' => $meta['mime'], 'size' => $meta['size'], 'sha256' => $meta['sha256'],
            'path' => $meta['path'], 'uploaded_by' => $uid, 'created_at' => now(),
        ]);
        db()->insert('ticket_message_files', ['message_id' => $messageId, 'file_id' => $fid, 'inline_cid' => $cid ? mb_substr($cid, 0, 190) : null]);
        return $fid;
    }

    /** Συνημμένα ανά μήνυμα: message_id => [αρχεία] */
    public static function filesFor(array $messageIds): array
    {
        if (!$messageIds) {
            return [];
        }
        $in = implode(',', array_map('intval', $messageIds));
        $out = [];
        foreach (db()->all("SELECT mf.message_id, mf.inline_cid, f.id, f.name, f.ext, f.mime, f.size FROM ticket_message_files mf JOIN files f ON f.id = mf.file_id AND f.deleted_at IS NULL WHERE mf.message_id IN ($in) ORDER BY f.id") as $r) {
            $out[(int) $r['message_id']][] = $r;
        }
        return $out;
    }

    public static function addrList(mixed $v): ?string
    {
        $list = is_array($v) ? $v : preg_split('/[,;\s]+/', (string) $v);
        $ok = [];
        foreach ((array) $list as $a) {
            $a = mb_strtolower(trim((string) $a, " <>\"'"));
            if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) && !preg_match('/[\r\n]/', $a)) {
                $ok[$a] = true;
            }
        }
        return $ok ? mb_substr(implode(', ', array_keys($ok)), 0, 1000) : null;
    }

    public static function toText(string $html): string
    {
        $html = (string) preg_replace('#<(br|/p|/div|/li|/h\d|/tr)[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }

    /** Απλό κείμενο σε ασφαλές HTML */
    /** Ετικέτες: χωρισμένες με κόμμα, χωρίς διπλές (χωρίς διάκριση πεζών), έως 20 των 40 χαρακτήρων· κενό → null */
    public static function normalizeTags(string $raw): ?string
    {
        $out = [];
        foreach (explode(',', $raw) as $tag) {
            $tag = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $tag)), 0, 40);
            if ($tag !== '' && !isset($out[mb_strtolower($tag)])) {
                $out[mb_strtolower($tag)] = $tag;
            }
        }
        return $out ? mb_substr(implode(', ', array_slice(array_values($out), 0, 20)), 0, 500) : null;
    }

    public static function textToHtml(string $text): string
    {
        return '<p>' . str_replace("\n", '<br>', e(trim($text))) . '</p>';
    }

    // ================================================================== ακόλουθοι / ιστορικό

    public static function follow(int $ticketId, int $uid): void
    {
        db()->query('INSERT IGNORE INTO ticket_followers (ticket_id, user_id, created_at) VALUES (?, ?, ?)', [$ticketId, $uid, now()]);
    }

    public static function unfollow(int $ticketId, int $uid): void
    {
        db()->query('DELETE FROM ticket_followers WHERE ticket_id = ? AND user_id = ?', [$ticketId, $uid]);
    }

    public static function followers(int $ticketId): array
    {
        return array_map('intval', array_column(db()->all('SELECT user_id FROM ticket_followers WHERE ticket_id = ?', [$ticketId]), 'user_id'));
    }

    public static function event(int $ticketId, string $action, ?string $field = null, ?string $from = null, ?string $to = null, ?int $uid = null): void
    {
        db()->insert('ticket_events', [
            'ticket_id' => $ticketId, 'user_id' => $uid ?? self::currentUser(), 'action' => mb_substr($action, 0, 40),
            'field' => $field, 'from_value' => $from !== null ? mb_substr($from, 0, 255) : null, 'to_value' => $to !== null ? mb_substr($to, 0, 255) : null,
            'created_at' => now(),
        ]);
    }

    // ================================================================== ειδοποιήσεις

    public static function url(array|int $t): string
    {
        return '/tickets/' . (is_array($t) ? (int) $t['id'] : $t);
    }

    /** Μέλη ενός τμήματος (ενεργά) */
    public static function departmentMembers(?int $deptId): array
    {
        if (!$deptId) {
            return [];
        }
        return array_map('intval', array_column(db()->all(
            "SELECT m.user_id FROM ticket_department_members m JOIN users u ON u.id = m.user_id AND u.status = 'active' AND u.deleted_at IS NULL WHERE m.department_id = ?",
            [$deptId]
        ), 'user_id'));
    }

    private static function notifyNew(array $t): void
    {
        $base = ['url' => self::url($t), 'icon' => 'inbox', 'entity_type' => 'ticket', 'entity_id' => (int) $t['id']];
        if ($t['assignee_id']) {
            Notifier::send(Assignees::ids((int) $t['id']) ?: [(int) $t['assignee_id']], 'tickets', 'ticket.assigned', $base + ['title' => "Σας ανατέθηκε το {$t['number']}", 'body' => $t['subject']], (int) $t['tenant_id']);
            return;
        }
        $users = self::departmentMembers($t['department_id'] ? (int) $t['department_id'] : null);
        if ($users) {
            Notifier::send($users, 'tickets', 'ticket.new', $base + ['title' => "Νέο ticket {$t['number']} · " . Lists::name('departments', $t['department_id']), 'body' => $t['subject']], (int) $t['tenant_id']);
        }
    }

    private static function notifyChanges(array $before, array $after, array $changes, ?int $actor): void
    {
        $base = ['url' => self::url($after), 'icon' => 'inbox', 'entity_type' => 'ticket', 'entity_id' => (int) $after['id']];
        $tid = (int) $after['tenant_id'];
        if (isset($changes['assignee_id']) && $after['assignee_id'] && (int) $after['assignee_id'] !== (int) $actor) {
            Notifier::send((int) $after['assignee_id'], 'tickets', 'ticket.assigned', $base + ['title' => "Σας ανατέθηκε το {$after['number']}", 'body' => $after['subject']], $tid);
        }
        if (isset($changes['department_id']) && !$after['assignee_id']) {
            $users = self::departmentMembers($after['department_id'] ? (int) $after['department_id'] : null);
            Notifier::send($users, 'tickets', 'ticket.transferred', $base + ['title' => "Το {$after['number']} μεταφέρθηκε στο τμήμα " . Lists::name('departments', $after['department_id']), 'body' => $after['subject']], $tid);
        }
        if (isset($changes['status_id'])) {
            $watch = array_unique(array_diff(array_merge(self::followers((int) $after['id']), Assignees::ids((int) $after['id'])), [(int) $actor]));
            if ($watch) {
                Notifier::send(array_values($watch), 'tickets', 'ticket.status', $base + [
                    'title' => "{$after['number']}: " . Lists::name('statuses', $after['status_id']), 'body' => $after['subject'],
                    'group_key' => 'ticket-status-' . $after['id'],
                ], $tid);
            }
        }
    }

    private static function notifyMessage(array $t, array $m): void
    {
        $base = ['url' => self::url($t) . '#m' . $m['id'], 'icon' => 'inbox', 'entity_type' => 'ticket', 'entity_id' => (int) $t['id']];
        $tid = (int) $t['tenant_id'];
        $actor = $m['user_id'] ? (int) $m['user_id'] : 0;
        $who = array_merge(self::followers((int) $t['id']), Assignees::ids((int) $t['id']));
        if ($m['kind'] === 'customer' && !$who) {
            $who = self::departmentMembers($t['department_id'] ? (int) $t['department_id'] : null);
        }
        $who = array_values(array_unique(array_diff($who, [$actor])));
        $snippet = mb_substr((string) $m['body_text'], 0, 160);
        // Αναφορές @όνομα σε σημειώσεις / απαντήσεις
        $mentioned = self::notifyMentions($t, $m);
        $who = array_values(array_diff($who, $mentioned));
        if (!$who || $m['kind'] === 'system') {
            return;
        }
        $title = match ($m['kind']) {
            'customer' => 'Απάντηση πελάτη στο ' . $t['number'],
            'note'     => 'Νέα σημείωση στο ' . $t['number'],
            default    => 'Νέα απάντηση στο ' . $t['number'],
        };
        Notifier::send($who, 'tickets', 'ticket.' . $m['kind'], $base + ['title' => $title, 'body' => $snippet, 'group_key' => 'ticket-msg-' . $t['id'], 'priority' => $m['kind'] === 'customer' ? 1 : 0], $tid);
    }

    /** Ειδοποίηση όσων αναφέρονται με @ (γίνονται και ακόλουθοι). Επιστρέφει τα ids τους. */
    private static function notifyMentions(array $t, array $m): array
    {
        $tid = (int) $t['tenant_id'];
        $mentioned = self::mentions((string) $m['body_text'], $tid);
        if (!$mentioned) {
            return [];
        }
        $actor = $m['user_id'] ? (int) $m['user_id'] : 0;
        $base = ['url' => self::url($t) . '#m' . $m['id'], 'icon' => 'inbox', 'entity_type' => 'ticket', 'entity_id' => (int) $t['id']];
        Notifier::send(array_values(array_diff($mentioned, [$actor])), 'tickets', 'ticket.mention', $base + ['title' => "Σας ανέφεραν στο {$t['number']}", 'body' => mb_substr((string) $m['body_text'], 0, 160), 'priority' => 1], $tid);
        foreach ($mentioned as $u) {
            self::follow((int) $t['id'], $u);
        }
        return $mentioned;
    }

    /** @όνομα ή @email → ids μελών του οργανισμού */
    public static function mentions(string $text, int $tid): array
    {
        if (!str_contains($text, '@')) {
            return [];
        }
        $ids = [];
        foreach (db()->all("SELECT u.id, u.name, u.email, u.username FROM tenant_users tu JOIN users u ON u.id = tu.user_id AND u.status = 'active' AND u.deleted_at IS NULL WHERE tu.tenant_id = ?", [$tid]) as $u) {
            foreach (array_filter([$u['name'], $u['username'] ?? null, $u['email']]) as $n) {
                if (mb_stripos($text, '@' . $n) !== false) {
                    $ids[] = (int) $u['id'];
                    break;
                }
            }
        }
        return array_values(array_unique($ids));
    }

    // ================================================================== δεδομένα για αυτοματισμούς / webhooks / API

    public static function payload(array $t): array
    {
        return [
            'id' => (int) $t['id'], 'number' => $t['number'], 'subject' => $t['subject'],
            'status' => Lists::name('statuses', $t['status_id'], ''), 'status_category' => $t['status_category'],
            'priority' => Lists::name('priorities', $t['priority_id'], ''), 'type' => Lists::name('types', $t['type_id'], ''),
            'department' => Lists::name('departments', $t['department_id'], ''), 'category' => Lists::name('categories', $t['category_id'], ''),
            'status_id' => $t['status_id'], 'priority_id' => $t['priority_id'], 'type_id' => $t['type_id'], 'department_id' => $t['department_id'],
            'category_id' => $t['category_id'], 'assignee_id' => $t['assignee_id'], 'assignee_ids' => isset($t['id']) ? Assignees::ids((int) $t['id']) : [], 'company_id' => $t['company_id'], 'contact_id' => $t['contact_id'],
            'requester_email' => $t['requester_email'], 'requester_name' => $t['requester_name'], 'channel' => $t['channel'],
            'confidential' => (int) $t['confidential'], 'due_at' => $t['due_at'], 'created_at' => $t['created_at'],
            'resolved_at' => $t['resolved_at'], 'closed_at' => $t['closed_at'], 'url' => url(self::url($t)),
        ];
    }

    public static function log(Throwable $e): void
    {
        @file_put_contents(BASE_PATH . '/storage/logs/app.log', sprintf("[%s] tickets: %s in %s:%d\n", date('c'), $e->getMessage(), $e->getFile(), $e->getLine()), FILE_APPEND);
    }

    public static function flush(): void
    {
        self::$deptCache = [];
    }
}
