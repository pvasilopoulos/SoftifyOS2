<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;
use App\Notifications\Notifier;
use RuntimeException;
use Throwable;

/**
 * Κανόνες δρομολόγησης: συνθήκες πάνω σε ένα ticket και ενέργειες που εφαρμόζονται αυτόματα.
 * Το ίδιο μοντέλο συνθηκών/ενεργειών χρησιμοποιούν οι πολιτικές SLA (συνθήκες), οι κλιμακώσεις και τα macros (ενέργειες).
 *
 * Συνθήκη: ['f' => πεδίο, 'op' => τελεστής, 'v' => τιμή]. Ενέργεια: ['a' => ενέργεια, 'v' => τιμή].
 */
final class Rules
{
    public const EVENTS = [
        'created'        => 'Δημιουργία ticket',
        'customer_reply' => 'Νέο μήνυμα πελάτη',
        'updated'        => 'Αλλαγή ticket',
    ];

    /** Πεδία συνθηκών: κλειδί => [ετικέτα, τύπος (text|list|select|bool), πηγή επιλογών] */
    public const FIELDS = [
        'subject'        => ['Θέμα', 'text', null],
        'body'           => ['Κείμενο μηνύματος', 'text', null],
        'from_email'     => ['Email αποστολέα', 'text', null],
        'from_domain'    => ['Domain αποστολέα', 'text', null],
        'channel'        => ['Κανάλι', 'select', 'channels'],
        'mailbox_id'     => ['Mailbox', 'select', 'mailboxes'],
        'department_id'  => ['Τμήμα', 'list', 'departments'],
        'priority_id'    => ['Προτεραιότητα', 'list', 'priorities'],
        'type_id'        => ['Τύπος', 'list', 'types'],
        'category_id'    => ['Κατηγορία', 'list', 'categories'],
        'status_id'      => ['Κατάσταση', 'list', 'statuses'],
        'assignee_id'    => ['Υπεύθυνος (οποιοσδήποτε)', 'select', 'users'],
        'primary_assignee' => ['Κύριος υπεύθυνος', 'select', 'users'],
        'company_id'     => ['Πελάτης', 'select', 'companies'],
        'has_company'    => ['Γνωστός πελάτης (CRM)', 'bool', null],
        'confidential'   => ['Εμπιστευτικό', 'bool', null],
        'business_hours' => ['Εντός ωραρίου', 'bool', null],
        'changed'        => ['Άλλαξε το πεδίο', 'select', 'changed'],
    ];

    /** Τελεστές ανά τύπο πεδίου */
    public const OPS = [
        'text'   => ['contains' => 'περιέχει', 'not_contains' => 'δεν περιέχει', 'eq' => 'είναι', 'neq' => 'δεν είναι', 'starts' => 'ξεκινά με', 'ends' => 'τελειώνει σε', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό'],
        'list'   => ['eq' => 'είναι', 'neq' => 'δεν είναι', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό'],
        'select' => ['eq' => 'είναι', 'neq' => 'δεν είναι', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό'],
        'bool'   => ['yes' => 'ναι', 'no' => 'όχι'],
    ];

    /** Ενέργειες: κλειδί => [ετικέτα, τύπος τιμής, πηγή επιλογών] */
    public const ACTIONS = [
        'department_id' => ['Μεταφορά σε τμήμα', 'list', 'departments'],
        'priority_id'   => ['Ορισμός προτεραιότητας', 'list', 'priorities'],
        'type_id'       => ['Ορισμός τύπου', 'list', 'types'],
        'category_id'   => ['Ορισμός κατηγορίας', 'list', 'categories'],
        'status_id'     => ['Ορισμός κατάστασης', 'list', 'statuses'],
        'assign'        => ['Ανάθεση σε (κύριος υπεύθυνος)', 'select', 'assignees'],
        'add_assignee'  => ['Προσθήκη υπευθύνου', 'select', 'add_assignees'],
        'remove_assignee' => ['Αφαίρεση υπευθύνου', 'select', 'remove_assignees'],
        'follower'      => ['Προσθήκη ακολούθου', 'select', 'users'],
        'notify'        => ['Ειδοποίηση', 'select', 'recipients'],
        'note'          => ['Εσωτερική σημείωση', 'textarea', null],
        'confidential'  => ['Σήμανση εμπιστευτικού', 'none', null],
    ];

    /** Πεδία που επιτρέπονται στη συνθήκη «Άλλαξε το πεδίο» */
    public const CHANGED = ['status_id' => 'Κατάσταση', 'priority_id' => 'Προτεραιότητα', 'department_id' => 'Τμήμα', 'assignee_id' => 'Κύριος υπεύθυνος', 'assignees' => 'Υπεύθυνοι',
        'type_id' => 'Τύπος', 'category_id' => 'Κατηγορία', 'company_id' => 'Πελάτης'];

    private static bool $running = false;

    // ================================================================== καθαρισμός εισόδου

    /** Κανονικοποίηση συνθηκών από JSON φόρμας (αγνοεί ό,τι δεν αναγνωρίζει) */
    public static function cleanConditions(mixed $raw): array
    {
        $out = [];
        foreach ((array) (is_string($raw) ? (json_decode($raw, true) ?: []) : $raw) as $c) {
            $f = (string) ($c['f'] ?? '');
            $def = self::fieldDef($f);
            if (!$def) {
                continue;
            }
            $type = $def[1];
            $op = (string) ($c['op'] ?? '');
            if (!isset(self::OPS[$type][$op])) {
                continue;
            }
            $v = mb_substr(trim((string) ($c['v'] ?? '')), 0, 500);
            if ($v === '' && !in_array($op, ['empty', 'not_empty', 'yes', 'no'], true)) {
                continue;
            }
            $out[] = ['f' => $f, 'op' => $op, 'v' => $v];
            if (count($out) >= 30) {
                break;
            }
        }
        return $out;
    }

    public static function cleanActions(mixed $raw): array
    {
        $out = [];
        foreach ((array) (is_string($raw) ? (json_decode($raw, true) ?: []) : $raw) as $a) {
            $k = (string) ($a['a'] ?? '');
            if (!isset(self::ACTIONS[$k])) {
                continue;
            }
            $v = trim((string) ($a['v'] ?? ''));
            $v = $k === 'note' ? mb_substr($v, 0, 5000) : mb_substr($v, 0, 60);
            if ($v === '' && self::ACTIONS[$k][1] !== 'none') {
                continue;
            }
            $out[] = ['a' => $k, 'v' => $v];
            if (count($out) >= 20) {
                break;
            }
        }
        return $out;
    }

    // ================================================================== συνθήκες

    /** $ctx: message (γραμμή ticket_messages), changes (από Tickets::update) */
    public static function matches(array $t, array $conds, bool $all = true, array $ctx = []): bool
    {
        if (!$conds) {
            return true;
        }
        foreach ($conds as $c) {
            $ok = self::test($t, $c, $ctx);
            if ($all && !$ok) {
                return false;
            }
            if (!$all && $ok) {
                return true;
            }
        }
        return $all;
    }

    private static function test(array $t, array $c, array $ctx): bool
    {
        $f = (string) ($c['f'] ?? '');
        $op = (string) ($c['op'] ?? '');
        $want = (string) ($c['v'] ?? '');
        if (str_starts_with($f, 'cf:')) {
            return self::fieldDef($f) !== null && Fields::test($t, $ctx['fields'] ?? Fields::values((int) $t['id']), $c);
        }
        if (!isset(self::FIELDS[$f])) {
            return false;
        }
        $type = self::FIELDS[$f][1];
        if ($f === 'changed') {
            $hit = array_key_exists($want, (array) ($ctx['changes'] ?? []));
            return match ($op) { 'eq' => $hit, 'neq' => !$hit, 'empty' => empty($ctx['changes']), 'not_empty' => !empty($ctx['changes']), default => false };
        }
        if ($f === 'assignee_id' && in_array($op, ['eq', 'neq'], true)) {
            // πολλαπλοί υπεύθυνοι: «είναι» = ένας από αυτούς
            $hit = ctype_digit($want) && Assignees::has($t, (int) $want);
            return $op === 'eq' ? $hit : !$hit;
        }
        $val = self::value($t, $f, $ctx);
        if ($type === 'bool') {
            return $op === 'yes' ? (bool) $val : !$val;
        }
        $val = (string) ($val ?? '');
        if ($op === 'empty') {
            return $val === '' || $val === '0';
        }
        if ($op === 'not_empty') {
            return $val !== '' && $val !== '0';
        }
        if ($type !== 'text') {
            return $op === 'eq' ? $val === $want : $val !== $want;
        }
        $hay = mb_strtolower($val);
        // Πολλές τιμές χωρισμένες με κόμμα: αρκεί μία (για «δεν περιέχει/δεν είναι»: καμία)
        $needles = array_values(array_filter(array_map(static fn ($s) => mb_strtolower(trim($s)), explode(',', $want)), static fn ($s) => $s !== ''));
        $any = static function (callable $fn) use ($needles): bool {
            foreach ($needles as $n) {
                if ($fn($n)) {
                    return true;
                }
            }
            return false;
        };
        return match ($op) {
            'contains'     => $any(static fn ($n) => str_contains($hay, $n)),
            'not_contains' => !$any(static fn ($n) => str_contains($hay, $n)),
            'eq'           => $any(static fn ($n) => $hay === $n),
            'neq'          => !$any(static fn ($n) => $hay === $n),
            'starts'       => $any(static fn ($n) => str_starts_with($hay, $n)),
            'ends'         => $any(static fn ($n) => str_ends_with($hay, $n)),
            default        => false,
        };
    }

    /** Ορισμός πεδίου συνθήκης [ετικέτα, τύπος, πηγή]: σταθερά πεδία ή πρόσθετα «cf:κλειδί» */
    private static function fieldDef(string $f): ?array
    {
        if (isset(self::FIELDS[$f])) {
            return self::FIELDS[$f];
        }
        if (str_starts_with($f, 'cf:') && ($d = Fields::defs()[substr($f, 3)] ?? null)) {
            return [$d['label'], Fields::condType($d), $d['opts'] ? $f : null];
        }
        return null;
    }

    /** Όλα τα πεδία συνθηκών, μαζί με τα πρόσθετα */
    public static function allFields(?int $tid = null): array
    {
        $out = self::FIELDS;
        foreach (Fields::defs($tid) as $k => $d) {
            $out['cf:' . $k] = [$d['label'] . ' (πεδίο)', Fields::condType($d), $d['opts'] ? 'cf:' . $k : null];
        }
        return $out;
    }

    private static function value(array $t, string $f, array $ctx): mixed
    {
        switch ($f) {
            case 'body':
                $m = $ctx['message'] ?? db()->first("SELECT body_text FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer' ORDER BY id DESC LIMIT 1", [$t['id']]);
                return (string) ($m['body_text'] ?? '');
            case 'from_email':
                return (string) (($ctx['message']['from_email'] ?? null) ?: $t['requester_email']);
            case 'from_domain':
                $e = (string) (($ctx['message']['from_email'] ?? null) ?: $t['requester_email']);
                return str_contains($e, '@') ? substr((string) strrchr($e, '@'), 1) : '';
            case 'has_company':
                return !empty($t['company_id']);
            case 'confidential':
                return !empty($t['confidential']);
            case 'primary_assignee':
                return $t['assignee_id'] ?? null;
            case 'business_hours':
                return Hours::isOpen(Hours::forDepartment($t['department_id'] ? (int) $t['department_id'] : null, (int) $t['tenant_id']));
            default:
                return $t[$f] ?? null;
        }
    }

    // ================================================================== ενέργειες

    /**
     * Εφαρμογή ενεργειών. $system = true παρακάμπτει τους ελέγχους κλεισίματος (κανόνες, κλιμακώσεις).
     * Επιστρέφει τις αλλαγές πεδίων.
     */
    public static function run(array $t, array $actions, string $source, ?int $actor = null, bool $system = true): array
    {
        $tid = (int) $t['tenant_id'];
        $fields = [];
        $after = [];
        foreach ($actions as $a) {
            $k = (string) ($a['a'] ?? '');
            $v = (string) ($a['v'] ?? '');
            if (isset(Tickets::FIELDS[$k]) && self::ACTIONS[$k][1] === 'list') {
                if (Lists::one(self::ACTIONS[$k][2], (int) $v)) {
                    $fields[$k] = (int) $v;
                }
            } elseif ($k === 'assign') {
                if ($v === 'none') {
                    $fields['assignee_id'] = null;
                } elseif ($v === 'auto' || $v === 'lead') {
                    $after[] = ['assign', $v];
                } elseif (ctype_digit($v)) {
                    $fields['assignee_id'] = (int) $v;
                }
            } elseif ($k === 'confidential') {
                $fields['confidential'] = 1;
            } else {
                $after[] = [$k, $v];
            }
        }
        $changes = [];
        if ($fields) {
            try {
                $changes = Tickets::update($t, $fields, $actor, false, $system);
            } catch (RuntimeException $e) {
                // μη έγκυρη τιμή (π.χ. ανενεργός χρήστης): οι υπόλοιπες ενέργειες εκτελούνται κανονικά
                Tickets::event((int) $t['id'], 'rule_error', null, null, mb_substr($source . ': ' . $e->getMessage(), 0, 190), $actor);
            }
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
        }
        foreach ($after as [$k, $v]) {
            try {
                if ($k === 'assign') {
                    if ($v === 'auto') {
                        db()->update('tickets', ['assignee_id' => null], 'id = ?', [$t['id']]);
                        Assign::auto(array_merge($t, ['assignee_id' => null]), $t['assignee_id'] ? [(int) $t['assignee_id']] : []);
                    } else {
                        $lead = self::leadOf($t);
                        if ($lead) {
                            $changes += Tickets::update($t, ['assignee_id' => $lead], $actor, false, $system);
                        }
                    }
                } elseif ($k === 'add_assignee') {
                    $uid = $v === 'lead' ? self::leadOf($t) : (ctype_digit($v) ? (int) $v : null);
                    if ($uid && self::isMember($uid, $tid)) {
                        Assignees::add($t, [$uid], $actor, $system);
                    }
                } elseif ($k === 'remove_assignee') {
                    if ($v === 'others') {
                        Assignees::set($t, $t['assignee_id'] ? [(int) $t['assignee_id']] : [], null, $actor, $system);
                    } elseif (ctype_digit($v)) {
                        Assignees::remove($t, [(int) $v], $actor, $system);
                    }
                } elseif ($k === 'follower' && ctype_digit($v) && self::isMember((int) $v, $tid)) {
                    Tickets::follow((int) $t['id'], (int) $v);
                } elseif ($k === 'notify') {
                    $who = self::recipients($t, $v);
                    if ($who) {
                        Notifier::send($who, 'tickets', 'ticket.rule', [
                            'title' => "{$t['number']}: {$source}", 'body' => $t['subject'], 'url' => Tickets::url($t), 'icon' => 'zap',
                            'entity_type' => 'ticket', 'entity_id' => (int) $t['id'], 'priority' => 1,
                        ], $tid);
                    }
                } elseif ($k === 'note') {
                    $text = Vars::render((string) $v, Vars::context($t), false);
                    Tickets::addMessage((int) $t['id'], 'note', Tickets::textToHtml($text), ['user_id' => $actor, 'via' => 'rule']);
                }
            } catch (Throwable $e) {
                Tickets::log($e);
            }
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
        }
        return $changes;
    }

    /** Παραλήπτες ειδοποίησης: assignee | leads | department | αριθμός χρήστη */
    public static function recipients(array $t, string $v): array
    {
        $dept = $t['department_id'] ? (int) $t['department_id'] : null;
        $ids = match (true) {
            $v === 'assignee' => $t['assignee_id'] ? (Assignees::ids((int) $t['id']) ?: [(int) $t['assignee_id']]) : self::leads($dept),
            $v === 'leads' => self::leads($dept),
            $v === 'department' => Tickets::departmentMembers($dept),
            ctype_digit($v) => self::isMember((int) $v, (int) $t['tenant_id']) ? [(int) $v] : [],
            default => [],
        };
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Επικεφαλής ομάδας και υπεύθυνος του τμήματος (και του γονικού) */
    public static function leads(?int $dept): array
    {
        if (!$dept) {
            return [];
        }
        $ids = array_map('intval', array_column(db()->all("SELECT user_id FROM ticket_department_members WHERE department_id = ? AND role = 'lead'", [$dept]), 'user_id'));
        $d = db()->first('SELECT manager_id, parent_id FROM ticket_departments WHERE id = ?', [$dept]);
        if ($d && $d['manager_id']) {
            $ids[] = (int) $d['manager_id'];
        }
        if (!$ids && $d && $d['parent_id']) {
            return self::leads((int) $d['parent_id']);
        }
        return array_values(array_unique($ids));
    }

    private static function leadOf(array $t): ?int
    {
        return self::leads($t['department_id'] ? (int) $t['department_id'] : null)[0] ?? null;
    }

    private static function isMember(int $uid, int $tid): bool
    {
        return (bool) db()->value("SELECT 1 FROM tenant_users tu JOIN users u ON u.id = tu.user_id WHERE tu.tenant_id = ? AND tu.user_id = ? AND u.status = 'active' AND u.deleted_at IS NULL", [$tid, $uid]);
    }

    // ================================================================== εκτέλεση κανόνων

    /** Εκτελεί τους ενεργούς κανόνες ενός γεγονότος με τη σειρά τους. Επιστρέφει τα ονόματα όσων εφαρμόστηκαν. */
    public static function fire(string $event, array $t, array $ctx = []): array
    {
        if (self::$running || !isset(self::EVENTS[$event])) {
            return [];
        }
        $tid = (int) $t['tenant_id'];
        $rules = db()->all('SELECT * FROM ticket_rules WHERE tenant_id = ? AND event = ? AND active = 1 ORDER BY sort, id', [$tid, $event]);
        if (!$rules) {
            return [];
        }
        self::$running = true;
        $applied = [];
        try {
            foreach ($rules as $r) {
                $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
                if ($t['deleted_at'] || !self::matches($t, json_decode((string) $r['conditions'], true) ?: [], (bool) $r['match_all'], $ctx)) {
                    continue;
                }
                $actions = json_decode((string) $r['actions'], true) ?: [];
                Tickets::asSystem(static function () use ($t, $r, $actions): void {
                    Tickets::event((int) $t['id'], 'rule', null, null, mb_substr((string) $r['name'], 0, 190));
                    self::run($t, $actions, 'Κανόνας «' . $r['name'] . '»');
                });
                db()->query('UPDATE ticket_rules SET run_count = run_count + 1, last_run_at = ? WHERE id = ?', [now(), $r['id']]);
                $applied[] = (string) $r['name'];
                if ((int) $r['stop']) {
                    break;
                }
            }
        } finally {
            self::$running = false;
        }
        return $applied;
    }

    public static function isRunning(): bool
    {
        return self::$running;
    }

    // ================================================================== επιλογές για τις φόρμες

    /** Επιλογές ανά πηγή, για τους επεξεργαστές συνθηκών/ενεργειών: πηγή => [[τιμή, ετικέτα], …] */
    public static function options(?int $tid = null): array
    {
        $tid ??= (int) Tenant::id();
        $list = static function (string $l): array {
            $o = [];
            foreach (Lists::get($l) as $r) {
                $o[] = [(string) $r['id'], (string) $r['name'] . ((int) ($r['active'] ?? 1) ? '' : ' (ανενεργό)')];
            }
            return $o;
        };
        $users = array_map(static fn ($u) => [(string) $u['id'], (string) $u['name']], tenant_members());
        $cfOpts = [];
        $cfChanged = [];
        foreach (Fields::defs($tid) as $k => $fd) {
            $cfChanged[] = ['cf:' . $k, $fd['label']];
            if ($fd['opts']) {
                $cfOpts['cf:' . $k] = array_map(static fn ($o) => [$o, $o], $fd['opts']);
            }
        }
        return [
            'departments' => $list('departments'), 'priorities' => $list('priorities'), 'types' => $list('types'),
            'categories' => $list('categories'), 'statuses' => $list('statuses'),
            'channels' => array_map(static fn ($k, $v) => [$k, $v[0]], array_keys(Lists::CHANNELS), Lists::CHANNELS),
            'mailboxes' => array_map(static fn ($b) => [(string) $b['id'], (string) $b['address']], db()->all('SELECT id, address FROM ticket_mailboxes WHERE tenant_id = ? ORDER BY address', [$tid])),
            'companies' => array_map(static fn ($c) => [(string) $c['id'], (string) $c['name']], db()->all('SELECT id, name FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY name LIMIT 500', [$tid])),
            'users' => $users,
            'assignees' => array_merge([['auto', 'Αυτόματη ανάθεση τμήματος'], ['lead', 'Επικεφαλής τμήματος'], ['none', 'Κανέναν (αφαίρεση)']], $users),
            'add_assignees' => array_merge([['lead', 'Επικεφαλής τμήματος']], $users),
            'remove_assignees' => array_merge([['others', 'Όλους εκτός από τον κύριο']], $users),
            'recipients' => array_merge([['assignee', 'Υπευθύνους (ή επικεφαλής)'], ['leads', 'Επικεφαλής τμήματος'], ['department', 'Όλο το τμήμα']], $users),
            'changed' => array_merge(array_map(static fn ($k, $v) => [$k, $v], array_keys(self::CHANGED), self::CHANGED), $cfChanged),
        ] + $cfOpts;
    }

    /** Σχήμα για τον επεξεργαστή στο JS */
    public static function schema(?int $tid = null): array
    {
        return [
            'fields' => array_map(static fn ($k, $d) => ['k' => $k, 'l' => $d[0], 't' => $d[1], 's' => $d[2]], array_keys(self::allFields($tid)), self::allFields($tid)),
            'ops' => self::OPS,
            'actions' => array_map(static fn ($k, $d) => ['k' => $k, 'l' => $d[0], 't' => $d[1], 's' => $d[2]], array_keys(self::ACTIONS), self::ACTIONS),
            'options' => self::options($tid),
        ];
    }

    /** Σύντομη περιγραφή για τις λίστες ρυθμίσεων */
    public static function describe(array $conds, array $actions, bool $all = true, ?array $opts = null): array
    {
        $opts ??= self::options();
        $label = static function (?string $src, string $v) use ($opts): string {
            foreach ($opts[$src] ?? [] as [$k, $l]) {
                if ((string) $k === $v) {
                    return $l;
                }
            }
            return $v;
        };
        $c = [];
        foreach ($conds as $x) {
            $d = self::fieldDef((string) $x['f']);
            if (!$d) {
                continue;
            }
            $op = self::OPS[$d[1]][$x['op']] ?? $x['op'];
            $c[] = $d[0] . ' ' . $op . (in_array($x['op'], ['empty', 'not_empty', 'yes', 'no'], true) ? '' : ' «' . $label($d[2], (string) $x['v']) . '»');
        }
        $a = [];
        foreach ($actions as $x) {
            $d = self::ACTIONS[$x['a']] ?? null;
            if (!$d) {
                continue;
            }
            $a[] = $d[0] . ($d[1] === 'none' ? '' : ($d[1] === 'textarea' ? '' : ': ' . $label($d[2], (string) $x['v'])));
        }
        return [$c ? implode($all ? ' και ' : ' ή ', $c) : 'Πάντα', implode(' · ', $a)];
    }
}
