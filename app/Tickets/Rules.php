<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;
use App\Crm\Events;
use App\Notifications\Notifier;
use RuntimeException;
use Throwable;

/**
 * Κανόνες αυτοματισμού: συνθήκες πάνω σε ένα ticket και ενέργειες που εφαρμόζονται αυτόματα.
 * Το ίδιο μοντέλο συνθηκών/ενεργειών χρησιμοποιούν οι πολιτικές SLA (συνθήκες), οι κλιμακώσεις, τα πρόσθετα πεδία και τα macros (ενέργειες).
 * Το πότε τρέχουν οι κανόνες, το ιστορικό, η προστασία από loops και η δοκιμή είναι στο Automation.
 *
 * Συνθήκη: ['f' => πεδίο, 'op' => τελεστής, 'v' => τιμή].
 * Δέντρο συνθηκών κανόνα: ['match' => all|any, 'groups' => [['match' => all|any, 'conds' => [συνθήκες]], …]].
 * Ενέργεια: ['a' => ενέργεια, 'v' => τιμή, 'f' => δεύτερη επιλογή, 't' => κείμενο] (τα δύο τελευταία όπου χρειάζονται).
 * Τίποτα από αυτά δεν είναι κώδικας: δεν εκτελείται ποτέ JS ή PHP από τη βάση.
 */
final class Rules
{
    /** Πότε τρέχει ένας κανόνας */
    public const EVENTS = [
        'created'        => 'Δημιουργία ticket',
        'updated'        => 'Ενημέρωση ticket',
        'field_changed'  => 'Αλλαγή πεδίου (από → σε)',
        'customer_reply' => 'Νέο μήνυμα πελάτη',
        'agent_reply'    => 'Απάντηση συνεργάτη',
        'email_in'       => 'Εισερχόμενο email',
        'csat_negative'  => 'Αρνητική αξιολόγηση (CSAT)',
        'no_reply'       => 'Χωρίς απάντηση για Χ ώρες',
        'idle'           => 'Χωρίς καμία κίνηση για Χ ώρες',
        'pending_days'   => 'Σε αναμονή για Χ ημέρες',
        'sla_warning'    => 'Πριν από παραβίαση SLA',
    ];

    /** Χρονικά γεγονότα (ελέγχονται από το cron) */
    public const TIMED = ['no_reply', 'idle', 'pending_days', 'sla_warning'];

    /** Ρυθμίσεις του «Πότε»: γεγονός => [κλειδί => [ετικέτα, ελάχιστο, μέγιστο, προεπιλογή]] */
    public const TRIGGER_OPTS = [
        'no_reply'     => ['hours' => ['Ώρες', 1, 720, 4]],
        'idle'         => ['hours' => ['Ώρες', 1, 720, 24]],
        'pending_days' => ['days' => ['Ημέρες', 1, 90, 5]],
        'sla_warning'  => ['minutes' => ['Λεπτά πριν', 5, 2880, 60]],
    ];

    /** Πεδία συνθηκών: κλειδί => [ετικέτα, τύπος (text|list|select|bool|number|weekdays|time), πηγή επιλογών] */
    public const FIELDS = [
        'subject'        => ['Θέμα', 'text', null],
        'body'           => ['Κείμενο μηνύματος', 'text', null],
        'from_email'     => ['Email αποστολέα', 'text', null],
        'from_domain'    => ['Domain αποστολέα', 'text', null],
        'tags'           => ['Ετικέτες', 'text', null],
        'language'       => ['Γλώσσα', 'text', null],
        'channel'        => ['Κανάλι', 'select', 'channels'],
        'mailbox_id'     => ['Mailbox', 'select', 'mailboxes'],
        'department_id'  => ['Τμήμα', 'list', 'departments'],
        'priority_id'    => ['Προτεραιότητα', 'list', 'priorities'],
        'type_id'        => ['Τύπος', 'list', 'types'],
        'category_id'    => ['Κατηγορία', 'list', 'categories'],
        'status_id'      => ['Κατάσταση', 'list', 'statuses'],
        'assignee_id'    => ['Υπεύθυνος (οποιοσδήποτε)', 'select', 'users'],
        'primary_assignee' => ['Κύριος υπεύθυνος', 'select', 'users'],
        'assignee_count' => ['Πλήθος υπευθύνων', 'number', null],
        'company_id'     => ['Πελάτης', 'select', 'companies'],
        'has_company'    => ['Γνωστός πελάτης (CRM)', 'bool', null],
        'confidential'   => ['Εμπιστευτικό', 'bool', null],
        'sla_breached'   => ['Παραβιασμένο SLA', 'bool', null],
        'business_hours' => ['Εντός ωραρίου', 'bool', null],
        'weekday'        => ['Ημέρα εβδομάδας', 'weekdays', null],
        'time_of_day'    => ['Ώρα', 'time', null],
        'replies'        => ['Πλήθος απαντήσεων', 'number', null],
        'reopened'       => ['Φορές που άνοιξε ξανά', 'number', null],
        'hours_open'     => ['Ώρες από το άνοιγμα', 'number', null],
        'hours_since_customer' => ['Ώρες από το τελευταίο μήνυμα πελάτη', 'number', null],
        'hours_since_agent'    => ['Ώρες από την τελευταία απάντηση', 'number', null],
        'csat_score'     => ['Βαθμός CSAT (1–5)', 'number', null],
        'changed'        => ['Άλλαξε το πεδίο', 'select', 'changed'],
    ];

    /** Τύποι που ξέρει και ο απλός επεξεργαστής (SLA, πρόσθετα πεδία) */
    private const LEGACY_TYPES = ['text', 'list', 'select', 'bool'];

    /** Τελεστές ανά τύπο πεδίου */
    public const OPS = [
        'text'     => ['contains' => 'περιέχει', 'not_contains' => 'δεν περιέχει', 'eq' => 'είναι', 'neq' => 'δεν είναι', 'starts' => 'ξεκινά με', 'ends' => 'τελειώνει σε', 'regex' => 'ταιριάζει με (regex)', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό'],
        'list'     => ['eq' => 'είναι', 'neq' => 'δεν είναι', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό'],
        'select'   => ['eq' => 'είναι', 'neq' => 'δεν είναι', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό'],
        'bool'     => ['yes' => 'ναι', 'no' => 'όχι'],
        'number'   => ['eq' => '=', 'neq' => '≠', 'gt' => 'μεγαλύτερο από', 'lt' => 'μικρότερο από', 'empty' => 'είναι κενό'],
        'weekdays' => ['in' => 'είναι', 'not_in' => 'δεν είναι'],
        'time'     => ['between' => 'μεταξύ', 'not_between' => 'εκτός'],
    ];

    /** Τελεστές χωρίς τιμή */
    private const NO_VALUE = ['empty', 'not_empty', 'yes', 'no'];

    public const WEEKDAYS = ['1' => 'Δευτέρα', '2' => 'Τρίτη', '3' => 'Τετάρτη', '4' => 'Πέμπτη', '5' => 'Παρασκευή', '6' => 'Σάββατο', '7' => 'Κυριακή'];

    /**
     * Ενέργειες: κλειδί => [ετικέτα, τύπος τιμής, πηγή επιλογών, επιπλέον]
     * επιπλέον: rule = μόνο στους κανόνες (όχι macros / κλιμακώσεις), f = πηγή δεύτερης επιλογής, t = ετικέτα δεύτερου κειμένου
     */
    public const ACTIONS = [
        'department_id' => ['Μεταφορά σε τμήμα', 'list', 'departments', []],
        'priority_id'   => ['Ορισμός προτεραιότητας', 'list', 'priorities', []],
        'type_id'       => ['Ορισμός τύπου', 'list', 'types', []],
        'category_id'   => ['Ορισμός κατηγορίας', 'list', 'categories', []],
        'status_id'     => ['Ορισμός κατάστασης', 'list', 'statuses', []],
        'assign'        => ['Ανάθεση σε (κύριος υπεύθυνος)', 'select', 'assignees', []],
        'add_assignee'  => ['Προσθήκη υπευθύνου', 'select', 'add_assignees', []],
        'remove_assignee' => ['Αφαίρεση υπευθύνου', 'select', 'remove_assignees', []],
        'follower'      => ['Προσθήκη ακολούθου', 'select', 'users', []],
        'add_tag'       => ['Προσθήκη ετικέτας', 'text', null, []],
        'remove_tag'    => ['Αφαίρεση ετικέτας', 'text', null, []],
        'set_field'     => ['Τιμή πρόσθετου πεδίου', 'text', null, ['rule' => true, 'f' => 'cf_fields']],
        'notify'        => ['Ειδοποίηση', 'select', 'recipients', ['t' => 'Μήνυμα (προαιρετικό, με μεταβλητές)']],
        'note'          => ['Εσωτερική σημείωση', 'textarea', null, []],
        'reply'         => ['Email στον πελάτη', 'textarea', null, ['rule' => true]],
        'send_template' => ['Email στον πελάτη από πρότυπο', 'select', 'tpl_send', ['rule' => true]],
        'email_template' => ['Ορισμός προτύπου email', 'select', 'email_templates', []],
        'email_set'     => ['Ορισμός σετ προτύπων email', 'select', 'email_sets', []],
        'macro'         => ['Εφαρμογή macro', 'select', 'macros', ['rule' => true]],
        'confidential'  => ['Σήμανση εμπιστευτικού', 'none', null, []],
        'csat'          => ['Αποστολή αξιολόγησης (CSAT)', 'none', null, ['rule' => true]],
        'close'         => ['Κλείσιμο ticket', 'none', null, ['rule' => true]],
        'merge_duplicates' => ['Συγχώνευση σε παλαιότερο ίδιο ticket του αιτούντος', 'select', 'dup_days', ['rule' => true]],
        'webhook'       => ['Webhook «ticket.automation»', 'text', null, ['rule' => true]],
    ];

    /** Πεδία της συνθήκης «Άλλαξε το πεδίο» και του «Πότε: αλλαγή πεδίου» */
    public const CHANGED = ['status_id' => 'Κατάσταση', 'priority_id' => 'Προτεραιότητα', 'department_id' => 'Τμήμα', 'assignee_id' => 'Κύριος υπεύθυνος', 'assignees' => 'Υπεύθυνοι',
        'type_id' => 'Τύπος', 'category_id' => 'Κατηγορία', 'company_id' => 'Πελάτης', 'tags' => 'Ετικέτες', 'due_at' => 'Προθεσμία', 'confidential' => 'Εμπιστευτικό'];

    /** Σφάλματα της τελευταίας εκτέλεσης ενεργειών */
    public static array $errors = [];

    /** Τι έκανε η τελευταία εκτέλεση ενεργειών (σύντομες φράσεις, για το ιστορικό εκτελέσεων) */
    public static array $done = [];

    // ================================================================== καθαρισμός εισόδου

    /** Κανονικοποίηση λίστας συνθηκών (αγνοεί ό,τι δεν αναγνωρίζει) */
    public static function cleanConditions(mixed $raw): array
    {
        $out = [];
        foreach ((array) (is_string($raw) ? (json_decode($raw, true) ?: []) : $raw) as $c) {
            if (!is_array($c)) {
                continue;
            }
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
            $noValue = in_array($op, self::NO_VALUE, true);
            if ($v === '' && !$noValue) {
                continue;
            }
            if ($op === 'regex' && !self::validRegex($v)) {
                continue;
            }
            if ($type === 'number' && !$noValue && !is_numeric(str_replace(',', '.', $v))) {
                continue;
            }
            if ($type === 'time' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-4]):[0-5]\d$/', $v)) {
                continue;
            }
            if ($type === 'weekdays') {
                $v = implode(',', array_values(array_intersect(array_keys(self::WEEKDAYS), array_map('trim', explode(',', $v)))));
                if ($v === '') {
                    continue;
                }
            }
            $out[] = ['f' => $f, 'op' => $op, 'v' => $noValue ? '' : $v];
            if (count($out) >= 30) {
                break;
            }
        }
        return $out;
    }

    /** Δέντρο συνθηκών κανόνα· δέχεται και την παλιά επίπεδη λίστα (μία ομάδα, με το match_all του κανόνα) */
    public static function cleanTree(mixed $raw, bool $legacyAll = true): array
    {
        $raw = is_string($raw) ? (json_decode($raw, true) ?: []) : $raw;
        if (!is_array($raw)) {
            $raw = [];
        }
        if (array_is_list($raw)) {
            $conds = self::cleanConditions($raw);
            return ['match' => 'all', 'groups' => $conds ? [['match' => $legacyAll ? 'all' : 'any', 'conds' => $conds]] : []];
        }
        $groups = [];
        foreach (array_slice(array_values((array) ($raw['groups'] ?? [])), 0, 10) as $g) {
            $conds = self::cleanConditions(is_array($g) ? ($g['conds'] ?? []) : []);
            if ($conds) {
                $groups[] = ['match' => ($g['match'] ?? 'all') === 'any' ? 'any' : 'all', 'conds' => $conds];
            }
        }
        return ['match' => ($raw['match'] ?? 'all') === 'any' ? 'any' : 'all', 'groups' => $groups];
    }

    /** $forRules = false: μόνο όσες ενέργειες ισχύουν σε macros / κλιμακώσεις */
    public static function cleanActions(mixed $raw, bool $forRules = true): array
    {
        $out = [];
        foreach ((array) (is_string($raw) ? (json_decode($raw, true) ?: []) : $raw) as $a) {
            if (!is_array($a)) {
                continue;
            }
            $k = (string) ($a['a'] ?? '');
            $def = self::ACTIONS[$k] ?? null;
            if (!$def || (!$forRules && !empty($def[3]['rule']))) {
                continue;
            }
            $v = trim((string) ($a['v'] ?? ''));
            $v = $def[1] === 'textarea' ? mb_substr($v, 0, 5000) : mb_substr($v, 0, $def[1] === 'text' ? 200 : 60);
            if ($v === '' && $def[1] !== 'none' && $k !== 'set_field') {
                continue;
            }
            $row = ['a' => $k, 'v' => $def[1] === 'none' ? '' : $v];
            if (!empty($def[3]['f'])) {
                $row['f'] = mb_substr(trim((string) ($a['f'] ?? '')), 0, 80);
                if ($row['f'] === '') {
                    continue;
                }
            }
            if (!empty($def[3]['t']) && trim((string) ($a['t'] ?? '')) !== '') {
                $row['t'] = mb_substr(trim((string) $a['t']), 0, 1000);
            }
            if (in_array($k, ['add_tag', 'remove_tag'], true) && Tickets::normalizeTags($v) === null) {
                continue;
            }
            $out[] = $row;
            if (count($out) >= 20) {
                break;
            }
        }
        return $out;
    }

    /** Ασφαλές regex: έως 200 χαρακτήρες και να μεταγλωττίζεται· τα modifiers ορίζονται από εμάς (i, u) */
    public static function validRegex(string $p): bool
    {
        return $p !== '' && mb_strlen($p) <= 200 && @preg_match(self::regexPattern($p), '') !== false;
    }

    private static function regexPattern(string $p): string
    {
        return '~' . str_replace('~', '\~', $p) . '~iu';
    }

    /** Regex με όρια (backtracking, αναδρομή, μέγεθος κειμένου)· σε σφάλμα ή υπέρβαση: false */
    public static function safeRegex(string $p, string $subject): bool
    {
        if (!self::validRegex($p)) {
            return false;
        }
        $saved = [ini_get('pcre.backtrack_limit'), ini_get('pcre.recursion_limit'), ini_get('pcre.jit')];
        ini_set('pcre.backtrack_limit', '20000');
        ini_set('pcre.recursion_limit', '2000');
        ini_set('pcre.jit', '0');
        try {
            $r = @preg_match(self::regexPattern($p), mb_substr($subject, 0, 20000));
        } finally {
            ini_set('pcre.backtrack_limit', (string) $saved[0]);
            ini_set('pcre.recursion_limit', (string) $saved[1]);
            ini_set('pcre.jit', (string) $saved[2]);
        }
        return $r === 1;
    }

    // ================================================================== συνθήκες

    /** $ctx: message (γραμμή ticket_messages), changes (από Tickets::update), fields (τιμές πρόσθετων πεδίων) */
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

    /** Δέντρο: όλες / μία από τις ομάδες· σε κάθε ομάδα όλες / μία από τις συνθήκες της */
    public static function matchesTree(array $t, array $tree, array $ctx = []): bool
    {
        $groups = $tree['groups'] ?? [];
        if (!$groups) {
            return true;
        }
        $any = ($tree['match'] ?? 'all') === 'any';
        foreach ($groups as $g) {
            $ok = self::matches($t, $g['conds'] ?? [], ($g['match'] ?? 'all') !== 'any', $ctx);
            if ($any && $ok) {
                return true;
            }
            if (!$any && !$ok) {
                return false;
            }
        }
        return !$any;
    }

    public static function test(array $t, array $c, array $ctx): bool
    {
        $f = (string) ($c['f'] ?? '');
        $op = (string) ($c['op'] ?? '');
        $want = (string) ($c['v'] ?? '');
        if (str_starts_with($f, 'cf:')) {
            if (self::fieldDef($f) === null) {
                return false;
            }
            $vals = $ctx['fields'] ?? Fields::values((int) $t['id']);
            return $op === 'regex' ? self::safeRegex($want, (string) ($vals[substr($f, 3)] ?? '')) : Fields::test($t, $vals, $c);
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
        if ($type === 'number') {
            if ($val === null || $val === '') {
                return $op === 'empty';
            }
            $n = (float) $val;
            $w = (float) str_replace(',', '.', $want);
            return match ($op) { 'eq' => abs($n - $w) < 0.0001, 'neq' => abs($n - $w) >= 0.0001, 'gt' => $n > $w, 'lt' => $n < $w, default => false };
        }
        if ($type === 'weekdays') {
            $hit = in_array((string) $val, explode(',', $want), true);
            return $op === 'in' ? $hit : !$hit;
        }
        if ($type === 'time') {
            [$from, $to] = array_pad(explode('-', $want), 2, '');
            $in = $from <= $to ? ($val >= $from && $val < $to) : ($val >= $from || $val < $to);
            return $op === 'between' ? $in : !$in;
        }
        $val = (string) ($val ?? '');
        if ($op === 'empty') {
            return $val === '' || $val === '0';
        }
        if ($op === 'not_empty') {
            return $val !== '' && $val !== '0';
        }
        if ($op === 'regex') {
            return self::safeRegex($want, $val);
        }
        if ($type !== 'text') {
            return $op === 'eq' ? $val === $want : $val !== $want;
        }
        // Πολλές τιμές χωρισμένες με κόμμα: αρκεί μία (για «δεν περιέχει/δεν είναι»: καμία)
        $needles = array_values(array_filter(array_map(static fn ($s) => mb_strtolower(trim($s)), explode(',', $want)), static fn ($s) => $s !== ''));
        // Ετικέτες: σύγκριση ανά ετικέτα, όχι ως ενιαίο κείμενο
        $hays = $f === 'tags' ? array_map(static fn ($s) => mb_strtolower(trim($s)), explode(',', $val)) : [mb_strtolower($val)];
        $any = static function (callable $fn) use ($needles, $hays): bool {
            foreach ($needles as $n) {
                foreach ($hays as $h) {
                    if ($fn($h, $n)) {
                        return true;
                    }
                }
            }
            return false;
        };
        return match ($op) {
            'contains'     => $any(static fn ($h, $n) => str_contains($h, $n)),
            'not_contains' => !$any(static fn ($h, $n) => str_contains($h, $n)),
            'eq'           => $any(static fn ($h, $n) => $h === $n),
            'neq'          => !$any(static fn ($h, $n) => $h === $n),
            'starts'       => $any(static fn ($h, $n) => str_starts_with($h, $n)),
            'ends'         => $any(static fn ($h, $n) => str_ends_with($h, $n)),
            default        => false,
        };
    }

    /** Ορισμός πεδίου συνθήκης [ετικέτα, τύπος, πηγή]: σταθερά πεδία ή πρόσθετα «cf:κλειδί» */
    public static function fieldDef(string $f): ?array
    {
        if (isset(self::FIELDS[$f])) {
            return self::FIELDS[$f];
        }
        if (str_starts_with($f, 'cf:') && ($d = Fields::defs()[substr($f, 3)] ?? null)) {
            return [$d['label'], Fields::condType($d), $d['opts'] ? $f : null];
        }
        return null;
    }

    /** Όλα τα πεδία συνθηκών, μαζί με τα πρόσθετα· $legacy: μόνο όσα ξέρει ο απλός επεξεργαστής */
    public static function allFields(?int $tid = null, bool $legacy = false): array
    {
        $out = $legacy ? array_filter(self::FIELDS, static fn ($d) => in_array($d[1], self::LEGACY_TYPES, true)) : self::FIELDS;
        foreach (Fields::defs($tid) as $k => $d) {
            $out['cf:' . $k] = [$d['label'] . ' (πεδίο)', Fields::condType($d), $d['opts'] ? 'cf:' . $k : null];
        }
        return $out;
    }

    /** Τρέχουσα τιμή πεδίου συνθήκης (χωρίς αλλαγές στη βάση) */
    public static function value(array $t, string $f, array $ctx = []): mixed
    {
        $hours = static fn (?string $at) => $at ? round((time() - (int) strtotime($at)) / 3600, 2) : null;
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
            case 'sla_breached':
                return !empty($t['sla_breached']);
            case 'primary_assignee':
                return $t['assignee_id'] ?? null;
            case 'assignee_count':
                return !empty($t['id']) ? count(Assignees::ids((int) $t['id'])) : 0;
            case 'business_hours':
                return Hours::isOpen(Hours::forDepartment($t['department_id'] ? (int) $t['department_id'] : null, (int) $t['tenant_id']));
            case 'weekday':
                return date('N');
            case 'time_of_day':
                return date('H:i');
            case 'hours_open':
                return $hours($t['created_at'] ?? null);
            case 'hours_since_customer':
                return $hours($t['last_customer_at'] ?? null);
            case 'hours_since_agent':
                return $hours($t['last_agent_at'] ?? null);
            default:
                return $t[$f] ?? null;
        }
    }

    // ================================================================== ενέργειες

    /**
     * Εφαρμογή ενεργειών. $system = true παρακάμπτει τους ελέγχους κλεισίματος (κανόνες, κλιμακώσεις).
     * Επιστρέφει τις αλλαγές πεδίων· τι έγινε και τα σφάλματα μένουν στα self::$done / self::$errors.
     */
    public static function run(array $t, array $actions, string $source, ?int $actor = null, bool $system = true): array
    {
        $fields = [];
        $after = [];
        self::$errors = [];
        self::$done = [];
        foreach ($actions as $a) {
            $k = (string) ($a['a'] ?? '');
            $v = (string) ($a['v'] ?? '');
            if (isset(Tickets::FIELDS[$k]) && (self::ACTIONS[$k][1] ?? '') === 'list') {
                if (Lists::one(self::ACTIONS[$k][2], (int) $v)) {
                    $fields[$k] = (int) $v;
                } else {
                    self::$errors[] = self::ACTIONS[$k][0] . ': η τιμή δεν υπάρχει πια';
                }
            } elseif ($k === 'assign' && ($v === 'none' || ctype_digit($v))) {
                $fields['assignee_id'] = $v === 'none' ? null : (int) $v;
            } elseif ($k === 'confidential') {
                $fields['confidential'] = 1;
            } elseif (isset(self::ACTIONS[$k])) {
                $after[] = $a;
            }
        }
        $changes = [];
        if ($fields) {
            try {
                $changes = Tickets::update($t, $fields, $actor, false, $system);
                foreach ($changes as $c => $ch) {
                    self::$done[] = (Tickets::FIELDS[$c][0] ?? $c) . ': ' . (Tickets::display($c, $ch['to'] ?? null) ?? '—');
                }
            } catch (RuntimeException $e) {
                // μη έγκυρη τιμή (π.χ. ανενεργός χρήστης): οι υπόλοιπες ενέργειες εκτελούνται κανονικά
                self::$errors[] = $e->getMessage();
                Tickets::event((int) $t['id'], 'rule_error', null, null, mb_substr($source . ': ' . $e->getMessage(), 0, 190), $actor);
            }
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
        }
        foreach ($after as $a) {
            if (!empty($t['merged_into_id']) || !empty($t['deleted_at'])) {
                break;
            }
            try {
                self::action($t, $a, $source, $actor, $system, $changes);
            } catch (Throwable $e) {
                if (!$e instanceof RuntimeException) {
                    Tickets::log($e);
                }
                self::$errors[] = (self::ACTIONS[$a['a']][0] ?? $a['a']) . ': ' . $e->getMessage();
                Tickets::event((int) $t['id'], 'rule_error', null, null, mb_substr($source . ': ' . $e->getMessage(), 0, 190), $actor);
            }
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
        }
        return $changes;
    }

    /** Ενέργεια που δεν είναι απλή αλλαγή πεδίου. Σε αποτυχία: RuntimeException με σύντομη εξήγηση. */
    private static function action(array $t, array $a, string $source, ?int $actor, bool $system, array &$changes): void
    {
        $tid = (int) $t['tenant_id'];
        $id = (int) $t['id'];
        $k = (string) $a['a'];
        $v = (string) ($a['v'] ?? '');
        $who = static fn (int $uid) => (string) Tickets::display('assignee_id', $uid);
        switch ($k) {
            case 'assign':
                if ($v === 'auto') {
                    $prev = $t['assignee_id'] ? (int) $t['assignee_id'] : null;
                    db()->update('tickets', ['assignee_id' => null], 'id = ?', [$id]);
                    $uid = Assign::auto(array_merge($t, ['assignee_id' => null]), $prev ? [$prev] : []);
                    if (!$uid) {
                        db()->update('tickets', ['assignee_id' => $prev], 'id = ?', [$id]);
                        throw new RuntimeException('το τμήμα δεν έχει αυτόματη ανάθεση ή διαθέσιμο συνεργάτη');
                    }
                } elseif ($v === 'round_robin' || $v === 'load') {
                    $uid = Assign::choose($t, $v);
                    if (!$uid) {
                        throw new RuntimeException('δεν βρέθηκε διαθέσιμος συνεργάτης στο τμήμα');
                    }
                    $changes += Tickets::update($t, ['assignee_id' => $uid], $actor, false, $system);
                } elseif ($v === 'lead') {
                    $uid = self::leadOf($t);
                    if (!$uid) {
                        throw new RuntimeException('το τμήμα δεν έχει επικεφαλής');
                    }
                    $changes += Tickets::update($t, ['assignee_id' => $uid], $actor, false, $system);
                } else {
                    return;
                }
                self::$done[] = 'Ανάθεση: ' . $who($uid);
                return;
            case 'add_assignee':
                $uid = $v === 'lead' ? self::leadOf($t) : (ctype_digit($v) ? (int) $v : null);
                if (!$uid || !self::isMember($uid, $tid)) {
                    throw new RuntimeException($v === 'lead' ? 'το τμήμα δεν έχει επικεφαλής' : 'ο χρήστης δεν είναι ενεργό μέλος');
                }
                Assignees::add($t, [$uid], $actor, $system);
                self::$done[] = '+ υπεύθυνος ' . $who($uid);
                return;
            case 'remove_assignee':
                if ($v === 'others') {
                    Assignees::set($t, $t['assignee_id'] ? [(int) $t['assignee_id']] : [], null, $actor, $system);
                    self::$done[] = 'Μόνο ο κύριος υπεύθυνος';
                } elseif (ctype_digit($v)) {
                    Assignees::remove($t, [(int) $v], $actor, $system);
                    self::$done[] = '− υπεύθυνος ' . $who((int) $v);
                }
                return;
            case 'follower':
                if (!ctype_digit($v) || !self::isMember((int) $v, $tid)) {
                    throw new RuntimeException('ο χρήστης δεν είναι ενεργό μέλος');
                }
                Tickets::follow($id, (int) $v);
                self::$done[] = 'Ακόλουθος ' . $who((int) $v);
                return;
            case 'add_tag':
            case 'remove_tag':
                $cur = array_values(array_filter(array_map('trim', explode(',', (string) ($t['tags'] ?? '')))));
                $tags = array_values(array_filter(array_map('trim', explode(',', (string) Tickets::normalizeTags($v)))));
                $lower = array_map('mb_strtolower', $tags);
                $next = $k === 'add_tag' ? array_merge($cur, $tags) : array_filter($cur, static fn ($x) => !in_array(mb_strtolower($x), $lower, true));
                $changes += Tickets::update($t, ['tags' => implode(', ', $next)], $actor, true, $system);
                self::$done[] = ($k === 'add_tag' ? '+ ετικέτα ' : '− ετικέτα ') . implode(', ', $tags);
                return;
            case 'set_field':
                $key = str_starts_with((string) ($a['f'] ?? ''), 'cf:') ? substr((string) $a['f'], 3) : '';
                $def = Fields::defs($tid)[$key] ?? null;
                if (!$def) {
                    throw new RuntimeException('το πρόσθετο πεδίο δεν υπάρχει');
                }
                $val = trim(Vars::render($v, Vars::context($t), false));
                if ($def['opts'] && $val !== '' && !in_array($val, $def['opts'], true)) {
                    throw new RuntimeException("μη έγκυρη τιμή για «{$def['label']}»");
                }
                Fields::save($t, [$key => $val === '' ? null : $val], $actor);
                self::$done[] = $def['label'] . ': ' . ($val !== '' ? $val : '—');
                return;
            case 'notify':
                $ids = self::recipients($t, $v);
                if (!$ids) {
                    throw new RuntimeException('δεν βρέθηκαν παραλήπτες');
                }
                $text = trim((string) ($a['t'] ?? '')) !== '' ? trim(Vars::render((string) $a['t'], Vars::context($t), false)) : (string) $t['subject'];
                Notifier::send($ids, 'tickets', 'ticket.rule', [
                    'title' => "{$t['number']}: {$source}", 'body' => mb_substr($text, 0, 500), 'url' => Tickets::url($t), 'icon' => 'zap',
                    'entity_type' => 'ticket', 'entity_id' => $id, 'priority' => 1,
                ], $tid);
                self::$done[] = 'Ειδοποίηση σε ' . count($ids);
                return;
            case 'note':
                Tickets::addMessage($id, 'note', Vars::textToHtml($v, Vars::context($t)), ['user_id' => $actor, 'via' => 'rule']);
                self::$done[] = 'Εσωτερική σημείωση';
                return;
            case 'reply':
                if (!$t['requester_email'] || $t['channel'] === 'internal') {
                    throw new RuntimeException('το ticket δεν έχει email πελάτη');
                }
                Tickets::addMessage($id, 'reply', Vars::textToHtml($v, Vars::context($t)), ['user_id' => $actor, 'via' => 'rule']);
                self::$done[] = 'Email στον πελάτη';
                return;
            case 'send_template':
                $tpl = TemplateMap::templates($tid)[(int) $v] ?? null;
                if (!$tpl) {
                    throw new RuntimeException('το πρότυπο δεν υπάρχει πια');
                }
                if (!Templates::sendTemplate((int) $v, $t)) {
                    throw new RuntimeException('η αποστολή απέτυχε (δείτε το αρχείο email)');
                }
                self::$done[] = 'Email «' . $tpl['name'] . '»';
                return;
            case 'email_template':
                [$ev, $val] = array_pad(explode(':', $v, 2), 2, '');
                if (!in_array($ev, TemplateMap::TICKET_EVENTS, true)) {
                    throw new RuntimeException('άγνωστο γεγονός email');
                }
                $ov = TemplateMap::overrides($t);
                if ($val === 'auto') {
                    unset($ov[$ev]);
                } elseif ($val === 'none') {
                    $ov[$ev] = 0;
                } elseif (ctype_digit($val) && (TemplateMap::templates($tid)[(int) $val]['key'] ?? null) === $ev) {
                    $ov[$ev] = (int) $val;
                } else {
                    throw new RuntimeException('το πρότυπο δεν υπάρχει πια');
                }
                TemplateMap::applyToTicket($t, $ov, $t['email_set_id'] ? (int) $t['email_set_id'] : null, $actor);
                self::$done[] = 'Πρότυπο email · ' . (Templates::DEFAULTS[$ev][0] ?? $ev) . ': ' . TemplateMap::valueName($ov[$ev] ?? null, $tid);
                return;
            case 'email_set':
                $set = $v === 'none' ? null : (ctype_digit($v) ? (int) $v : -1);
                if ($set !== null && !isset(TemplateMap::sets($tid)[$set])) {
                    throw new RuntimeException('το σετ δεν υπάρχει πια');
                }
                TemplateMap::applyToTicket($t, TemplateMap::overrides($t), $set, $actor);
                self::$done[] = 'Σετ προτύπων email: ' . ($set ? TemplateMap::sets($tid)[$set] : '—');
                return;
            case 'macro':
                $m = db()->first("SELECT * FROM ticket_macros WHERE id = ? AND tenant_id = ? AND active = 1 AND scope <> 'personal'", [(int) $v, $tid]);
                if (!$m) {
                    throw new RuntimeException('το macro δεν βρέθηκε ή είναι ανενεργό');
                }
                [$errors, $done] = [self::$errors, self::$done];
                $sub = self::cleanActions(json_decode((string) $m['actions'], true) ?: [], false);
                if ($sub) {
                    $changes += self::run($t, $sub, $source, $actor, $system);
                }
                [$errors, $done] = [array_merge($errors, self::$errors), array_merge($done, self::$done)];
                if (trim((string) $m['body']) !== '') {
                    Tickets::addMessage($id, 'note', Macros::renderBody((string) $m['body'], db()->first('SELECT * FROM tickets WHERE id = ?', [$id]) ?? $t, (int) ($actor ?? 0)), ['user_id' => $actor, 'via' => 'rule']);
                }
                db()->query('UPDATE ticket_macros SET uses = uses + 1 WHERE id = ?', [$m['id']]);
                self::$errors = $errors;
                self::$done = array_merge($done, ['Macro «' . $m['name'] . '»']);
                return;
            case 'csat':
                if (!in_array($t['status_category'], ['solved', 'closed'], true)) {
                    throw new RuntimeException('η αξιολόγηση στέλνεται μόνο σε επιλυμένο ή κλειστό ticket');
                }
                if (!Csat::schedule($t)) {
                    throw new RuntimeException('δεν δημιουργήθηκε αξιολόγηση (ανενεργή, χωρίς email ή υπάρχει ήδη)');
                }
                self::$done[] = 'Αξιολόγηση CSAT';
                return;
            case 'close':
                $closed = Lists::statusFor('closed');
                if (!$closed) {
                    throw new RuntimeException('δεν υπάρχει κατάσταση «Κλειστό»');
                }
                $changes += Tickets::update($t, ['status_id' => $closed], $actor, false, true);
                self::$done[] = 'Κλείσιμο';
                return;
            case 'merge_duplicates':
                $target = self::duplicateOf($t, max(1, min(90, (int) $v ?: 7)));
                if ($target) {
                    Links::merge($t, $target);
                    self::$done[] = 'Συγχώνευση στο ' . $target['number'];
                }
                return;
            case 'webhook':
                Events::emit('ticket.automation', 'ticket', $id, Tickets::payload($t) + ['automation' => ['rule' => $source, 'label' => $v]]);
                self::$done[] = 'Webhook «' . $v . '»';
                return;
        }
    }

    /** Παλαιότερο ανοιχτό ticket του ίδιου αιτούντος με το ίδιο θέμα (χωρίς Re:/Fwd: κτλ.) τις τελευταίες $days ημέρες */
    public static function duplicateOf(array $t, int $days): ?array
    {
        if (!$t['requester_email']) {
            return null;
        }
        $norm = static fn (string $s) => trim(mb_strtolower((string) preg_replace(['/^\s*((re|fw|fwd|απ|σχετ|προωθ)\s*:\s*)+/iu', '/\s+/u'], ['', ' '], $s)));
        $mine = $norm((string) $t['subject']);
        if ($mine === '') {
            return null;
        }
        $rows = db()->all("SELECT * FROM tickets WHERE tenant_id = ? AND id < ? AND requester_email = ? AND deleted_at IS NULL AND merged_into_id IS NULL
            AND status_category IN ('new','open','pending') AND created_at >= ? ORDER BY id LIMIT 50", [$t['tenant_id'], $t['id'], $t['requester_email'], date('Y-m-d H:i:s', time() - $days * 86400)]);
        foreach ($rows as $o) {
            if ($norm((string) $o['subject']) === $mine) {
                return $o;
            }
        }
        return null;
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

    /** Εκτελεί τους ενεργούς κανόνες ενός γεγονότος (βλ. Automation). Επιστρέφει τα ονόματα όσων εφαρμόστηκαν. */
    public static function fire(string $event, array $t, array $ctx = []): array
    {
        $applied = Automation::fire($event, $t, $ctx);
        if ($event === 'updated' && !empty($ctx['changes'])) {
            $now = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
            $applied = array_merge($applied, Automation::fire('field_changed', $now, $ctx));
        }
        return $applied;
    }

    public static function isRunning(): bool
    {
        return Automation::depth() > 0;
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
        $cfFields = [];
        foreach (Fields::defs($tid) as $k => $fd) {
            $cfFields[] = ['cf:' . $k, $fd['label']];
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
            'assignees' => array_merge([['auto', 'Αυτόματη ανάθεση τμήματος'], ['round_robin', 'Εκ περιτροπής (τμήμα)'], ['load', 'Λιγότερο φορτωμένος (τμήμα)'],
                ['lead', 'Επικεφαλής τμήματος'], ['none', 'Κανέναν (αφαίρεση)']], $users),
            'add_assignees' => array_merge([['lead', 'Επικεφαλής τμήματος']], $users),
            'remove_assignees' => array_merge([['others', 'Όλους εκτός από τον κύριο']], $users),
            'recipients' => array_merge([['assignee', 'Υπευθύνους (ή επικεφαλής)'], ['leads', 'Επικεφαλής τμήματος'], ['department', 'Όλο το τμήμα']], $users),
            'changed' => array_merge(array_map(static fn ($k, $v) => [$k, $v], array_keys(self::CHANGED), self::CHANGED), $cfFields),
            'macros' => array_map(static fn ($m) => [(string) $m['id'], (string) $m['name']], db()->all("SELECT id, name FROM ticket_macros WHERE tenant_id = ? AND active = 1 AND scope <> 'personal' ORDER BY name", [$tid])),
            'tpl_send' => TemplateMap::actionOptions($tid, false),
            'email_templates' => TemplateMap::actionOptions($tid, true),
            'email_sets' => array_merge([['none', 'Κανένα σετ (αφαίρεση)']], array_map(static fn ($id, $n) => [(string) $id, (string) $n], array_keys(TemplateMap::sets($tid)), TemplateMap::sets($tid))),
            'cf_fields' => $cfFields,
            'dup_days' => [['1', 'Της τελευταίας ημέρας'], ['3', 'Των τελευταίων 3 ημερών'], ['7', 'Των τελευταίων 7 ημερών'], ['14', 'Των τελευταίων 14 ημερών'], ['30', 'Των τελευταίων 30 ημερών']],
            'weekdays' => array_map(static fn ($k, $v) => [(string) $k, $v], array_keys(self::WEEKDAYS), self::WEEKDAYS),
        ] + $cfOpts;
    }

    /** Σχήμα για τον απλό επεξεργαστή (SLA, πρόσθετα πεδία, macros): χωρίς ό,τι θέλει τον επεξεργαστή κανόνων */
    public static function schema(?int $tid = null): array
    {
        $fields = self::allFields($tid, true);
        $actions = array_filter(self::ACTIONS, static fn ($d) => empty($d[3]['rule']));
        return [
            'fields' => array_map(static fn ($k, $d) => ['k' => $k, 'l' => $d[0], 't' => $d[1], 's' => $d[2]], array_keys($fields), $fields),
            'ops' => array_intersect_key(self::OPS, array_flip(self::LEGACY_TYPES)),
            'actions' => array_map(static fn ($k, $d) => ['k' => $k, 'l' => $d[0], 't' => $d[1], 's' => $d[2]], array_keys($actions), $actions),
            'options' => self::options($tid),
        ];
    }

    /** Σχήμα για τον επεξεργαστή κανόνων αυτοματισμού (όλα τα πεδία και οι ενέργειες) */
    public static function ruleSchema(?int $tid = null): array
    {
        $fields = self::allFields($tid);
        return [
            'events' => array_map(static fn ($k, $l) => ['k' => $k, 'l' => $l, 'timed' => in_array($k, self::TIMED, true), 'opts' => self::TRIGGER_OPTS[$k] ?? null], array_keys(self::EVENTS), self::EVENTS),
            'fields' => array_map(static fn ($k, $d) => ['k' => $k, 'l' => $d[0], 't' => $d[1], 's' => $d[2]], array_keys($fields), $fields),
            'ops' => self::OPS,
            'actions' => array_map(static fn ($k, $d) => ['k' => $k, 'l' => $d[0], 't' => $d[1], 's' => $d[2], 'f' => $d[3]['f'] ?? null, 'x' => $d[3]['t'] ?? null], array_keys(self::ACTIONS), self::ACTIONS),
            'options' => self::options($tid),
        ];
    }

    /** Σύντομη περιγραφή για τις λίστες ρυθμίσεων: [συνθήκες, ενέργειες]. $conds: λίστα ή δέντρο. */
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
        $one = static function (array $x) use ($label): ?string {
            $d = self::fieldDef((string) ($x['f'] ?? ''));
            if (!$d) {
                return null;
            }
            $op = self::OPS[$d[1]][$x['op']] ?? $x['op'];
            if (in_array($x['op'], self::NO_VALUE, true)) {
                return $d[0] . ' ' . $op;
            }
            $v = (string) $x['v'];
            if ($d[1] === 'weekdays') {
                return $d[0] . ' ' . $op . ' «' . implode(', ', array_map(static fn ($n) => self::WEEKDAYS[$n] ?? $n, explode(',', $v))) . '»';
            }
            return $d[0] . ' ' . $op . ' «' . $label($d[2], $v) . '»';
        };
        if ($conds && !array_is_list($conds)) {
            $groups = $conds['groups'] ?? [];
            $parts = [];
            foreach ($groups as $g) {
                $c = array_values(array_filter(array_map($one, $g['conds'] ?? [])));
                if ($c) {
                    $s = implode(($g['match'] ?? 'all') === 'any' ? ' ή ' : ' και ', $c);
                    $parts[] = count($c) > 1 && count($groups) > 1 ? "({$s})" : $s;
                }
            }
            $c = $parts ? implode(($conds['match'] ?? 'all') === 'any' ? ' ή ' : ' και ', $parts) : 'Πάντα';
        } else {
            $list = array_values(array_filter(array_map($one, $conds)));
            $c = $list ? implode($all ? ' και ' : ' ή ', $list) : 'Πάντα';
        }
        $a = [];
        foreach ($actions as $x) {
            $d = self::ACTIONS[$x['a']] ?? null;
            if (!$d) {
                continue;
            }
            $text = $d[0];
            if ($x['a'] === 'set_field') {
                $text .= ' «' . $label('cf_fields', (string) ($x['f'] ?? '')) . '» = ' . ($x['v'] !== '' ? $x['v'] : '—');
            } elseif (!in_array($d[1], ['none', 'textarea'], true)) {
                $text .= ': ' . $label($d[2], (string) $x['v']);
            }
            $a[] = $text;
        }
        return [$c, implode(' · ', $a)];
    }
}
