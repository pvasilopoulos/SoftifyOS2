<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use Throwable;

/**
 * Εκτέλεση των κανόνων αυτοματισμού: πότε τρέχουν, ιστορικό εκτελέσεων, προστασία από loops, δοκιμή χωρίς αλλαγές
 * και οι χρονικοί κανόνες (cron). Οι συνθήκες και οι ενέργειες είναι στο Rules.
 *
 * Προστασία από loops:
 *  - ένας κανόνας μπορεί να προκαλέσει άλλους (π.χ. αλλάζει τμήμα → «Αλλαγή πεδίου») έως βάθος MAX_DEPTH·
 *  - ο ίδιος κανόνας δεν ξανατρέχει μέσα στην ίδια αλυσίδα·
 *  - το πολύ PER_MINUTE εκτελέσεις ανά ticket ανά λεπτό (οι επόμενες καταγράφονται ως «όριο» και παραλείπονται).
 */
final class Automation
{
    public const MAX_DEPTH = 3;
    public const PER_MINUTE = 20;

    /** Αποτελέσματα εκτέλεσης στο ιστορικό */
    public const STATUSES = ['ok' => 'Εκτελέστηκε', 'error' => 'Με σφάλματα', 'limit' => 'Όριο (παραλείφθηκε)'];

    private static int $depth = 0;

    /** @var array<int, true> κανόνες της τρέχουσας αλυσίδας */
    private static array $chain = [];

    public static function depth(): int
    {
        return self::$depth;
    }

    public static function register(): void
    {
        Cron::$tasks[] = static fn (int $tid): ?string => self::timed($tid);
    }

    /** Εκτελεί τους ενεργούς κανόνες ενός γεγονότος με τη σειρά τους. Επιστρέφει τα ονόματα όσων εφαρμόστηκαν. */
    public static function fire(string $event, array $t, array $ctx = []): array
    {
        if (!isset(Rules::EVENTS[$event]) || in_array($event, Rules::TIMED, true) || self::$depth >= self::MAX_DEPTH || empty($t['id'])) {
            return [];
        }
        $rules = db()->all('SELECT * FROM ticket_rules WHERE tenant_id = ? AND event = ? AND active = 1 ORDER BY sort, id', [(int) $t['tenant_id'], $event]);
        $applied = [];
        foreach ($rules as $r) {
            $res = self::apply($r, $t, $ctx, $event);
            if ($res === null) {
                continue;
            }
            $applied[] = (string) $r['name'];
            if ((int) $r['stop']) {
                break;
            }
        }
        return $applied;
    }

    /**
     * Εφαρμογή ενός κανόνα σε ένα ticket, αν ταιριάζει. null: δεν ταίριαξε / παραλείφθηκε.
     * Επιστρέφει [τι έγινε, σφάλματα].
     */
    public static function apply(array $r, array $t, array $ctx, string $event): ?array
    {
        $rid = (int) $r['id'];
        if (isset(self::$chain[$rid])) {
            return null;
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
        if ($t['deleted_at'] || $t['merged_into_id']) {
            return null;
        }
        if (!self::triggerMatches($r, $event, $ctx) || !Rules::matchesTree($t, Rules::cleanTree((string) $r['conditions'], (bool) $r['match_all']), $ctx)) {
            return null;
        }
        $tid = (int) $t['tenant_id'];
        $recent = (int) db()->value("SELECT COUNT(*) FROM ticket_rule_runs WHERE ticket_id = ? AND status <> 'limit' AND created_at >= ?", [$t['id'], date('Y-m-d H:i:s', time() - 60)]);
        if ($recent >= self::PER_MINUTE) {
            self::log($r, $t, $event, 'limit', null, 'Πάνω από ' . self::PER_MINUTE . ' εκτελέσεις κανόνων στο ticket μέσα σε ένα λεπτό.');
            return null;
        }
        $actions = Rules::cleanActions((string) $r['actions']);
        $name = mb_substr((string) $r['name'], 0, 150);
        self::$depth++;
        self::$chain[$rid] = true;
        $done = [];
        $errors = [];
        try {
            Tickets::asSystem(static function () use ($t, $name, $actions, &$done, &$errors): void {
                Tickets::event((int) $t['id'], 'rule', null, null, $name);
                Rules::run($t, $actions, 'Αυτοματισμός: ' . $name);
                $done = Rules::$done;
                $errors = Rules::$errors;
            });
        } catch (Throwable $e) {
            Tickets::log($e);
            $errors[] = $e->getMessage();
        } finally {
            self::$depth--;
            unset(self::$chain[$rid]);
        }
        $summary = $done ? implode(' · ', $done) : 'Καμία αλλαγή';
        self::log($r, $t, $event, $errors ? 'error' : 'ok', $summary, $errors ? implode(' · ', $errors) : null);
        db()->query('UPDATE ticket_rules SET run_count = run_count + 1, last_run_at = ?' . ($errors ? ', error_count = error_count + 1, last_error = ?' : '') . ' WHERE id = ?',
            $errors ? [now(), mb_substr(implode(' · ', $errors), 0, 250), $rid] : [now(), $rid]);
        Audit::log('tickets.automation', "Αυτοματισμός: {$name} στο {$t['number']}", 'ticket', (int) $t['id'],
            ['rule_id' => $rid, 'event' => $event, 'done' => $done, 'errors' => $errors], null, $tid);
        return [$done, $errors];
    }

    /** Ρυθμίσεις του «Πότε» (πεδίο από → σε, ώρες…) */
    public static function opts(array $r): array
    {
        $o = $r['trigger_opts'] ?? null;
        return is_array($o) ? $o : (json_decode((string) $o, true) ?: []);
    }

    /** Για «Αλλαγή πεδίου»: άλλαξε το πεδίο και ταιριάζουν το «από» / «σε» (κενό = οποιαδήποτε τιμή) */
    private static function triggerMatches(array $r, string $event, array $ctx): bool
    {
        if ($event !== 'field_changed') {
            return true;
        }
        $o = self::opts($r);
        $ch = $ctx['changes'][$o['field'] ?? ''] ?? null;
        if ($ch === null) {
            return false;
        }
        foreach (['from', 'to'] as $k) {
            $want = (string) ($o[$k] ?? '');
            if ($want === '') {
                continue;
            }
            $have = (string) ($ch[$k] ?? '');
            if ($want === '__empty' ? $have !== '' : $have !== $want) {
                return false;
            }
        }
        return true;
    }

    private static function log(array $r, array $t, string $event, string $status, ?string $summary, ?string $error): void
    {
        db()->insert('ticket_rule_runs', [
            'tenant_id' => (int) $t['tenant_id'], 'rule_id' => (int) $r['id'], 'ticket_id' => (int) $t['id'], 'event' => $event, 'status' => $status,
            'summary' => $summary !== null ? mb_substr($summary, 0, 500) : null, 'error' => $error !== null ? mb_substr($error, 0, 255) : null,
            'depth' => self::$depth, 'created_at' => now(),
        ]);
    }

    // ================================================================== δοκιμή (χωρίς αλλαγές)

    /**
     * Τι θα έκανε ο κανόνας σε ένα ticket τώρα: αποτέλεσμα κάθε συνθήκης και οι ενέργειες. Δεν αλλάζει τίποτα.
     * $r: ο κανόνας όπως είναι στη φόρμα (event, trigger_opts, conditions δέντρο, actions).
     */
    public static function dryRun(array $r, array $t): array
    {
        $tree = Rules::cleanTree($r['conditions'] ?? [], (bool) ($r['match_all'] ?? true));
        $ctx = ['message' => db()->first("SELECT * FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer' ORDER BY id DESC LIMIT 1", [$t['id']])];
        $opts = Rules::options((int) $t['tenant_id']);
        $groups = [];
        foreach ($tree['groups'] as $g) {
            $conds = [];
            foreach ($g['conds'] as $c) {
                [$text] = Rules::describe([$c], [], true, $opts);
                $val = str_starts_with($c['f'], 'cf:') || $c['f'] === 'changed' ? null : Rules::value($t, $c['f'], $ctx);
                $conds[] = ['text' => $text, 'ok' => Rules::test($t, $c, $ctx), 'value' => is_bool($val) ? ($val ? 'ναι' : 'όχι') : ($val === null ? null : mb_substr((string) $val, 0, 80))];
            }
            $groups[] = ['match' => $g['match'], 'ok' => Rules::matches($t, $g['conds'], $g['match'] !== 'any', $ctx), 'conds' => $conds];
        }
        $event = (string) ($r['event'] ?? 'created');
        $notes = [];
        if ($t['deleted_at'] || $t['merged_into_id']) {
            $notes[] = 'Το ticket είναι διαγραμμένο ή συγχωνευμένο: οι κανόνες δεν εφαρμόζονται.';
        }
        if (in_array($event, Rules::TIMED, true)) {
            $due = self::timedDue($event, self::opts($r), (int) $t['tenant_id'], (int) $t['id']);
            $notes[] = $due ? 'Το ticket πληροί τώρα τη χρονική συνθήκη του «Πότε».' : 'Το ticket δεν πληροί τώρα τη χρονική συνθήκη του «Πότε» (θα ελεγχθεί ξανά από το cron).';
        } elseif ($event === 'field_changed') {
            $notes[] = 'Το «Αλλαγή πεδίου» ελέγχεται τη στιγμή της αλλαγής· εδώ δοκιμάζονται μόνο οι συνθήκες.';
        }
        $actions = [];
        foreach (Rules::cleanActions($r['actions'] ?? []) as $a) {
            [, $text] = Rules::describe([], [$a], true, $opts);
            $actions[] = $text;
        }
        return [
            'ticket' => ['id' => (int) $t['id'], 'number' => $t['number'], 'subject' => $t['subject']],
            'matched' => Rules::matchesTree($t, $tree, $ctx) && !$t['deleted_at'] && !$t['merged_into_id'],
            'tree_match' => $tree['match'], 'groups' => $groups, 'actions' => $actions, 'notes' => $notes,
        ];
    }

    // ================================================================== χρονικοί κανόνες

    /** Από το cron: κάθε χρονικός κανόνας μία φορά ανά ticket για κάθε «αφετηρία» (π.χ. το τελευταίο μήνυμα πελάτη) */
    public static function timed(int $tid): ?string
    {
        db()->query('DELETE FROM ticket_rule_runs WHERE tenant_id = ? AND created_at < ? LIMIT 2000', [$tid, date('Y-m-d H:i:s', time() - 90 * 86400)]);
        $rules = db()->all('SELECT * FROM ticket_rules WHERE tenant_id = ? AND active = 1 AND event IN (' . implode(',', array_fill(0, count(Rules::TIMED), '?')) . ') ORDER BY sort, id',
            array_merge([$tid], Rules::TIMED));
        $n = 0;
        foreach ($rules as $r) {
            foreach (self::timedDue((string) $r['event'], self::opts($r), $tid) as $row) {
                $anchor = (string) $row['anchor'];
                $prev = db()->value('SELECT anchor FROM ticket_rule_fired WHERE rule_id = ? AND ticket_id = ?', [$r['id'], $row['id']]);
                if ($prev !== null && (string) $prev === $anchor) {
                    continue;
                }
                db()->query('INSERT INTO ticket_rule_fired (rule_id, ticket_id, anchor, fired_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE anchor = VALUES(anchor), fired_at = VALUES(fired_at)',
                    [$r['id'], $row['id'], $anchor, now()]);
                $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$row['id']]);
                if ($t && self::apply($r, $t, [], (string) $r['event']) !== null) {
                    $n++;
                }
            }
        }
        return $n ? "χρονικοί κανόνες: {$n}" : null;
    }

    /**
     * Tickets που πληρούν τώρα τη χρονική συνθήκη: [[id, anchor], …]. Το anchor αλλάζει όταν «ξαναρχίζει» ο χρόνος
     * (νέο μήνυμα, νέα κίνηση, νέα προθεσμία), ώστε ο κανόνας να μπορεί να ξανατρέξει στο ίδιο ticket.
     */
    public static function timedDue(string $event, array $o, int $tid, ?int $ticketId = null): array
    {
        $def = Rules::TRIGGER_OPTS[$event] ?? null;
        if (!$def) {
            return [];
        }
        $key = array_key_first($def);
        $n = max($def[$key][1], min($def[$key][2], (int) ($o[$key] ?? $def[$key][3])));
        $only = $ticketId ? ' AND id = ' . $ticketId : '';
        $base = "tenant_id = ? AND deleted_at IS NULL AND merged_into_id IS NULL{$only}";
        $ago = static fn (int $sec) => date('Y-m-d H:i:s', time() - $sec);
        return match ($event) {
            'no_reply' => db()->all("SELECT id, last_customer_at AS anchor FROM tickets WHERE {$base} AND status_category IN ('new','open')
                AND last_customer_at IS NOT NULL AND (last_agent_at IS NULL OR last_agent_at < last_customer_at) AND last_customer_at <= ? ORDER BY last_customer_at LIMIT 200", [$tid, $ago($n * 3600)]),
            'idle' => db()->all("SELECT id, last_activity_at AS anchor FROM tickets WHERE {$base} AND status_category IN ('new','open','pending')
                AND last_activity_at IS NOT NULL AND last_activity_at <= ? ORDER BY last_activity_at LIMIT 200", [$tid, $ago($n * 3600)]),
            'pending_days' => db()->all("SELECT id, status_changed_at AS anchor FROM tickets WHERE {$base} AND status_category = 'pending'
                AND status_changed_at IS NOT NULL AND status_changed_at <= ? ORDER BY status_changed_at LIMIT 200", [$tid, $ago($n * 86400)]),
            'sla_warning' => db()->all("SELECT id, CONCAT_WS('|', IF(first_responded_at IS NULL, first_response_due, NULL), next_response_due, IF(resolved_at IS NULL, resolution_due, NULL)) AS anchor
                FROM tickets WHERE {$base} AND status_category IN ('new','open') AND sla_paused_at IS NULL AND sla_breached = 0 AND (
                    (first_responded_at IS NULL AND first_response_due BETWEEN ? AND ?) OR next_response_due BETWEEN ? AND ? OR (resolved_at IS NULL AND resolution_due BETWEEN ? AND ?))
                LIMIT 200", [$tid, now(), $later = date('Y-m-d H:i:s', time() + $n * 60), now(), $later, now(), $later]),
            default => [],
        };
    }

    // ================================================================== έτοιμα πρότυπα

    /** Έτοιμα πρότυπα κανόνων (ενέργειες χωρίς αναφορές σε συγκεκριμένα id) */
    public static function templates(): array
    {
        $g = static fn (array $conds, string $m = 'all') => ['match' => 'all', 'groups' => [['match' => $m, 'conds' => $conds]]];
        return [
            'vip' => ['name' => 'Σημαντικός πελάτης: ειδοποίηση επικεφαλής', 'event' => 'created',
                'conditions' => $g([['f' => 'has_company', 'op' => 'yes', 'v' => ''], ['f' => 'subject', 'op' => 'contains', 'v' => 'επείγον, urgent, σταμάτησε, δεν λειτουργεί']]),
                'actions' => [['a' => 'add_tag', 'v' => 'επείγον'], ['a' => 'notify', 'v' => 'leads', 't' => 'Επείγον από {{ticket.company}}: {{ticket.subject}}']]],
            'after_hours' => ['name' => 'Εκτός ωραρίου: αυτόματη απάντηση', 'event' => 'email_in',
                'conditions' => $g([['f' => 'business_hours', 'op' => 'no', 'v' => '']]),
                'actions' => [['a' => 'reply', 'v' => "Γεια σας {{ticket.requester_name}},\n\nλάβαμε το μήνυμά σας εκτός ωραρίου. Θα σας απαντήσουμε την επόμενη εργάσιμη.\n\nΑριθμός αιτήματος: {{ticket.number}}"], ['a' => 'add_tag', 'v' => 'εκτός ωραρίου']]],
            'no_reply' => ['name' => 'Χωρίς απάντηση 4 ώρες: κλιμάκωση', 'event' => 'no_reply', 'trigger_opts' => ['hours' => 4],
                'conditions' => $g([]), 'actions' => [['a' => 'notify', 'v' => 'leads', 't' => 'Το {{ticket.number}} περιμένει απάντηση πάνω από 4 ώρες.'], ['a' => 'add_tag', 'v' => 'κλιμάκωση']]],
            'pending_close' => ['name' => 'Σε αναμονή 7 ημέρες: κλείσιμο', 'event' => 'pending_days', 'trigger_opts' => ['days' => 7],
                'conditions' => $g([]), 'actions' => [['a' => 'reply', 'v' => "Γεια σας {{ticket.requester_name}},\n\nκλείνουμε το αίτημα {{ticket.number}} καθώς δεν λάβαμε απάντηση. Αν χρειάζεστε κάτι ακόμα, απαντήστε σε αυτό το email."], ['a' => 'close', 'v' => '']]],
            'csat_bad' => ['name' => 'Αρνητική αξιολόγηση: επανεξέταση', 'event' => 'csat_negative',
                'conditions' => $g([]), 'actions' => [['a' => 'add_tag', 'v' => 'αρνητικό csat'], ['a' => 'add_assignee', 'v' => 'lead'], ['a' => 'note', 'v' => 'Ο πελάτης έδωσε {{ticket.csat_score}}/5. Χρειάζεται επανεξέταση από τον επικεφαλής.']]],
            'duplicates' => ['name' => 'Διπλότυπα του ίδιου αιτούντος: συγχώνευση', 'event' => 'created',
                'conditions' => $g([['f' => 'channel', 'op' => 'eq', 'v' => 'email']]), 'actions' => [['a' => 'merge_duplicates', 'v' => '3']]],
            'sla_risk' => ['name' => 'Κίνδυνος SLA σε 30΄: ειδοποίηση υπευθύνων', 'event' => 'sla_warning', 'trigger_opts' => ['minutes' => 30],
                'conditions' => $g([]), 'actions' => [['a' => 'notify', 'v' => 'assignee', 't' => 'Το SLA του {{ticket.number}} λήγει σε λιγότερο από 30 λεπτά.']]],
            'unassigned' => ['name' => 'Χωρίς υπεύθυνο: ανάθεση στον λιγότερο φορτωμένο', 'event' => 'created',
                'conditions' => $g([['f' => 'primary_assignee', 'op' => 'empty', 'v' => ''], ['f' => 'department_id', 'op' => 'not_empty', 'v' => '']]),
                'actions' => [['a' => 'assign', 'v' => 'load']]],
        ];
    }
}
