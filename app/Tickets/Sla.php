<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Crm\Events;
use App\Notifications\Notifier;
use Throwable;

/**
 * SLA: προθεσμίες πρώτης απάντησης, επόμενης απάντησης και επίλυσης ανά προτεραιότητα,
 * σε εργάσιμο ή συνεχή χρόνο, με παύση σε καταστάσεις αναμονής, παραβιάσεις και κλιμακώσεις.
 *
 * Στόχοι πολιτικής (targets): {"<priority_id>|*": {"first": λεπτά, "next": λεπτά, "resolve": λεπτά}}
 * Κλιμακώσεις (escalations): [{"target": first|next|resolve, "minutes": ±λεπτά από την προθεσμία, "actions": [...]}]
 */
final class Sla
{
    public const TARGETS = ['first' => 'Πρώτη απάντηση', 'next' => 'Επόμενη απάντηση', 'resolve' => 'Επίλυση'];

    /** Bit ανά στόχο στο tickets.sla_breached */
    public const BITS = ['first' => 1, 'next' => 2, 'resolve' => 4];

    private const DUE = ['first' => 'first_response_due', 'next' => 'next_response_due', 'resolve' => 'resolution_due'];

    public static function register(): void
    {
        Tickets::$onCreate[] = static fn (array $t) => Tickets::asSystem(static fn () => self::apply($t));
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            if (array_intersect_key($changes, array_flip(['priority_id', 'department_id', 'type_id', 'category_id', 'company_id', 'contact_id', 'contract_id']))) {
                self::apply($after);
                $after = db()->first('SELECT * FROM tickets WHERE id = ?', [$after['id']]) ?? $after;
            }
            if (isset($changes['status_id'])) {
                self::onStatus($before, $after);
            }
        };
        Tickets::$onMessage[] = static fn (array $t, array $m) => self::onMessage($t, $m);
        Cron::$tasks[] = static fn (int $tid): ?string => self::check($tid);
    }

    // ================================================================== πολιτική και προθεσμίες

    public static function policyFor(array $t): ?array
    {
        // το SLA του συμβολαίου υπερισχύει των γενικών πολιτικών
        if (!empty($t['contract_id'])) {
            $p = db()->first('SELECT p.* FROM ticket_contracts c JOIN ticket_sla_policies p ON p.id = c.sla_policy_id AND p.active = 1 AND p.tenant_id = c.tenant_id
                WHERE c.id = ? AND c.status = \'active\'', [$t['contract_id']]);
            if ($p) {
                return $p;
            }
        }
        foreach (db()->all('SELECT * FROM ticket_sla_policies WHERE tenant_id = ? AND active = 1 AND is_ola = 0 ORDER BY sort, id', [$t['tenant_id']]) as $p) {
            if (Rules::matches($t, json_decode((string) $p['conditions'], true) ?: [], true)) {
                return $p;
            }
        }
        return null;
    }

    /** Στόχοι (λεπτά) για την προτεραιότητα του ticket: [first, next, resolve] (0 = χωρίς στόχο) */
    public static function targets(array $p, ?int $priorityId): array
    {
        $all = json_decode((string) $p['targets'], true) ?: [];
        // η γραμμή της προτεραιότητας υπερισχύει ανά στόχο· ό,τι λείπει έρχεται από την προεπιλογή
        $row = (array) ($all[(string) $priorityId] ?? []) + (array) ($all['*'] ?? []);
        $m = static fn (string $k) => max(0, (int) ($row[$k] ?? 0));
        return ['first' => $m('first'), 'next' => $m('next'), 'resolve' => $m('resolve')];
    }

    /** Ωράριο που μετρά για την πολιτική (null = συνεχής χρόνος) */
    public static function hours(array $p, array $t): ?array
    {
        if (!(int) $p['business_hours']) {
            return null;
        }
        return ($p['hours_id'] ? Hours::find((int) $p['hours_id'], (int) $t['tenant_id']) : null)
            ?? Hours::forDepartment($t['department_id'] ? (int) $t['department_id'] : null, (int) $t['tenant_id']);
    }

    /**
     * Υπολογίζει (ξανά) πολιτική και προθεσμίες. Ο χρόνος που πέρασε σε παύση προστίθεται στις προθεσμίες.
     */
    public static function apply(array $t): void
    {
        if (!Lists::isOpenCategory((string) $t['status_category'])) {
            return;
        }
        $p = self::policyFor($t);
        if (!$p) {
            if ($t['sla_policy_id']) {
                db()->update('tickets', ['sla_policy_id' => null, 'first_response_due' => null, 'next_response_due' => null, 'resolution_due' => null], 'id = ?', [$t['id']]);
                Tickets::event((int) $t['id'], 'sla_policy', null, null, 'Χωρίς SLA');
            }
            return;
        }
        $tg = self::targets($p, $t['priority_id'] ? (int) $t['priority_id'] : null);
        $h = self::hours($p, $t);
        $created = (int) strtotime((string) $t['created_at']);
        $paused = self::pausedSeconds((int) $t['id']);
        $due = static function (int $from, int $min) use ($h, $paused): ?string {
            if ($min <= 0) {
                return null;
            }
            return date('Y-m-d H:i:s', Hours::addMinutes($h, $from, $min + intdiv($paused, 60)));
        };
        $row = [
            'sla_policy_id'      => (int) $p['id'],
            'first_response_due' => $t['first_responded_at'] ? $t['first_response_due'] : $due($created, $tg['first']),
            'resolution_due'     => $due($created, $tg['resolve']),
        ];
        // Επόμενη απάντηση: μόνο όταν ο πελάτης περιμένει (μετά την πρώτη απάντηση)
        $waiting = $t['first_responded_at'] && $t['last_customer_at'] && (!$t['last_agent_at'] || $t['last_customer_at'] > $t['last_agent_at']);
        $row['next_response_due'] = $waiting && $tg['next'] ? date('Y-m-d H:i:s', Hours::addMinutes($h, (int) strtotime((string) $t['last_customer_at']), $tg['next'])) : null;
        if ($t['sla_paused_at']) {
            // σε παύση: οι προθεσμίες μετατίθενται όταν συνεχιστεί
            unset($row['first_response_due'], $row['resolution_due'], $row['next_response_due']);
        }
        db()->update('tickets', $row, 'id = ?', [$t['id']]);
        if ((int) $t['sla_policy_id'] !== (int) $p['id']) {
            Tickets::event((int) $t['id'], 'sla_policy', null, null, mb_substr((string) $p['name'], 0, 190));
        }
    }

    /** Συνολικός χρόνος σε παύση (δευτερόλεπτα), από το ιστορικό του ticket */
    private static function pausedSeconds(int $ticketId): int
    {
        return (int) db()->value("SELECT COALESCE(SUM(CAST(to_value AS UNSIGNED)), 0) FROM ticket_events WHERE ticket_id = ? AND action = 'sla_resumed'", [$ticketId]);
    }

    private static function pauses(array $t): bool
    {
        $s = Lists::one('statuses', $t['status_id']);
        return $s && (int) ($s['pauses_sla'] ?? 0) === 1 && Lists::isOpenCategory((string) $t['status_category']);
    }

    private static function onStatus(array $before, array $after): void
    {
        if (!$after['sla_policy_id']) {
            if (Lists::isOpenCategory((string) $after['status_category']) && !Lists::isOpenCategory((string) $before['status_category'])) {
                self::apply($after); // επανάνοιγμα: ίσως ταιριάζει τώρα πολιτική
            }
            return;
        }
        $pause = self::pauses($after);
        if ($pause && !$after['sla_paused_at']) {
            db()->update('tickets', ['sla_paused_at' => now()], 'id = ?', [$after['id']]);
            Tickets::event((int) $after['id'], 'sla_paused', null, null, Lists::name('statuses', $after['status_id']));
            return;
        }
        if (!$pause && $after['sla_paused_at']) {
            self::resume($after);
        }
        if (Lists::isOpenCategory((string) $after['status_category']) && !Lists::isOpenCategory((string) $before['status_category'])) {
            // Επανάνοιγμα: νέα προθεσμία επόμενης απάντησης
            self::apply(db()->first('SELECT * FROM tickets WHERE id = ?', [$after['id']]) ?? $after);
        }
    }

    /** Συνέχιση μετά από παύση: οι ανοιχτές προθεσμίες μετατίθενται κατά τον (εργάσιμο) χρόνο της παύσης */
    private static function resume(array $t): void
    {
        $p = db()->first('SELECT * FROM ticket_sla_policies WHERE id = ?', [$t['sla_policy_id']]);
        $h = $p ? self::hours($p, $t) : null;
        $from = (int) strtotime((string) $t['sla_paused_at']);
        $now = time();
        $shift = Hours::seconds($h, $from, $now);
        $row = ['sla_paused_at' => null];
        foreach (self::DUE as $k => $col) {
            if (!$t[$col] || ($k === 'first' && $t['first_responded_at'])) {
                continue;
            }
            $due = (int) strtotime((string) $t[$col]);
            if ($due <= $from) {
                continue; // είχε ήδη παραβιαστεί πριν την παύση
            }
            $left = Hours::seconds($h, $from, $due);
            $row[$col] = date('Y-m-d H:i:s', Hours::addMinutes($h, $now, (int) ceil($left / 60)));
        }
        db()->update('tickets', $row, 'id = ?', [$t['id']]);
        Tickets::event((int) $t['id'], 'sla_resumed', null, null, (string) $shift);
    }

    private static function onMessage(array $t, array $m): void
    {
        if (!$t['sla_policy_id'] || !empty($m['via']) && str_starts_with((string) $m['via'], 'auto:')) {
            return;
        }
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
        if (in_array($m['kind'], ['reply', 'forward'], true)) {
            $row = ['next_response_due' => null];
            // καθυστερημένη πρώτη απάντηση: καταγραφή παραβίασης αμέσως
            if ($t['first_response_due'] && $t['first_responded_at'] && $t['first_responded_at'] === $m['created_at'] && $t['first_responded_at'] > $t['first_response_due'] && !((int) $t['sla_breached'] & self::BITS['first'])) {
                self::breach($t, 'first');
            }
            db()->update('tickets', $row, 'id = ?', [$t['id']]);
            return;
        }
        if ($m['kind'] === 'customer' && $t['first_responded_at'] && !$t['next_response_due'] && Lists::isOpenCategory((string) $t['status_category']) && !$t['sla_paused_at']) {
            $p = db()->first('SELECT * FROM ticket_sla_policies WHERE id = ?', [$t['sla_policy_id']]);
            $min = $p ? self::targets($p, $t['priority_id'] ? (int) $t['priority_id'] : null)['next'] : 0;
            if ($min) {
                db()->update('tickets', ['next_response_due' => date('Y-m-d H:i:s', Hours::addMinutes(self::hours($p, $t), time(), $min))], 'id = ?', [$t['id']]);
            }
        }
    }

    // ================================================================== έλεγχος (cron)

    /** Παραβιάσεις και κλιμακώσεις για τα ανοιχτά tickets ενός οργανισμού */
    public static function check(int $tid): ?string
    {
        return Tickets::asSystem(static fn () => self::runCheck($tid));
    }

    private static function runCheck(int $tid): ?string
    {
        $now = time();
        $breaches = 0;
        $escalations = 0;
        $policies = [];
        foreach (db()->all('SELECT * FROM ticket_sla_policies WHERE tenant_id = ?', [$tid]) as $p) {
            $policies[(int) $p['id']] = $p;
        }
        if (!$policies) {
            return null;
        }
        $rows = db()->all("SELECT * FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND sla_policy_id IS NOT NULL AND sla_paused_at IS NULL
            AND status_category IN ('new','open','pending') AND merged_into_id IS NULL ORDER BY id LIMIT 2000", [$tid]);
        foreach ($rows as $t) {
            try {
                foreach (self::active($t) as $k => $due) {
                    if ($due < $now && !((int) $t['sla_breached'] & self::BITS[$k])) {
                        self::breach($t, $k);
                        $t['sla_breached'] = (int) $t['sla_breached'] | self::BITS[$k];
                        $breaches++;
                    }
                }
                $p = $policies[(int) $t['sla_policy_id']] ?? null;
                if ($p && $p['active']) {
                    $escalations += self::escalate($t, $p, $now);
                }
            } catch (Throwable $e) {
                Tickets::log($e);
            }
        }
        return $breaches || $escalations ? "SLA οργανισμού {$tid}: {$breaches} παραβιάσεις, {$escalations} κλιμακώσεις" : null;
    }

    /** Προθεσμίες που τρέχουν: στόχος => timestamp */
    public static function active(array $t): array
    {
        $out = [];
        if ($t['first_response_due'] && !$t['first_responded_at']) {
            $out['first'] = (int) strtotime((string) $t['first_response_due']);
        }
        if ($t['next_response_due']) {
            $out['next'] = (int) strtotime((string) $t['next_response_due']);
        }
        if ($t['resolution_due'] && !$t['resolved_at']) {
            $out['resolve'] = (int) strtotime((string) $t['resolution_due']);
        }
        return $out;
    }

    private static function breach(array $t, string $k): void
    {
        db()->query('UPDATE tickets SET sla_breached = sla_breached | ? WHERE id = ?', [self::BITS[$k], $t['id']]);
        Tickets::event((int) $t['id'], 'sla_breached', null, null, self::TARGETS[$k]);
        $who = Rules::recipients($t, 'assignee');
        if ($who) {
            Notifier::send($who, 'tickets', 'ticket.sla_breached', [
                'title' => "Παραβίαση SLA ({$t['number']}): " . self::TARGETS[$k], 'body' => $t['subject'], 'url' => Tickets::url($t), 'icon' => 'alert',
                'entity_type' => 'ticket', 'entity_id' => (int) $t['id'], 'priority' => 1,
            ], (int) $t['tenant_id']);
        }
        Events::emit('ticket.sla_breached', 'ticket', (int) $t['id'], Tickets::payload($t) + ['sla_target' => $k]);
    }

    /** Εκτελεί τις κλιμακώσεις της πολιτικής που έφτασαν (μία φορά ανά προθεσμία) */
    private static function escalate(array $t, array $p, int $now): int
    {
        $list = json_decode((string) $p['escalations'], true) ?: [];
        if (!$list) {
            return 0;
        }
        $active = self::active($t);
        $n = 0;
        foreach ($list as $i => $esc) {
            $k = (string) ($esc['target'] ?? '');
            if (!isset($active[$k])) {
                continue;
            }
            $min = (int) ($esc['minutes'] ?? 0);
            if ($now < $active[$k] + $min * 60) {
                continue;
            }
            // ένα βήμα ανά κλιμάκωση και προθεσμία (νέα προθεσμία επόμενης απάντησης = νέα κλιμάκωση)
            $step = 'e' . $i . $k[0] . $active[$k];
            if (db()->value('SELECT 1 FROM ticket_sla_log WHERE ticket_id = ? AND step = ?', [$t['id'], $step])) {
                continue;
            }
            db()->query('INSERT IGNORE INTO ticket_sla_log (ticket_id, step, created_at) VALUES (?, ?, ?)', [$t['id'], $step, now()]);
            $label = self::TARGETS[$k] . ($min < 0 ? ', ' . self::span(-$min) . ' πριν τη λήξη' : ($min > 0 ? ', ' . self::span($min) . ' μετά τη λήξη' : ''));
            Tickets::event((int) $t['id'], $min < 0 ? 'sla_warning' : 'sla_escalated', null, null, mb_substr($label, 0, 190));
            db()->query('UPDATE tickets SET escalation_level = GREATEST(escalation_level, ?) WHERE id = ?', [min(255, $i + 1), $t['id']]);
            Rules::run($t, Rules::cleanActions($esc['actions'] ?? [], false), ($min < 0 ? 'Κίνδυνος SLA: ' : 'Κλιμάκωση SLA: ') . $label);
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t;
            $n++;
        }
        return $n;
    }

    /** «2 ώρες 30 λεπτά» */
    public static function span(int $min): string
    {
        $d = intdiv($min, 1440);
        $h = intdiv($min % 1440, 60);
        $m = $min % 60;
        $p = [];
        if ($d) {
            $p[] = $d . ($d === 1 ? ' ημέρα' : ' ημέρες');
        }
        if ($h) {
            $p[] = $h . ($h === 1 ? ' ώρα' : ' ώρες');
        }
        if ($m || !$p) {
            $p[] = $m . ' λεπτά';
        }
        return implode(' ', $p);
    }
}
