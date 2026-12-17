<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use App\Crm\Events;
use App\Notifications\Notifier;
use RuntimeException;

/**
 * Πολλαπλοί υπεύθυνοι ticket (πίνακας ticket_assignees).
 *
 * Αμετάβλητο: tickets.assignee_id = ο κύριος υπεύθυνος, και υπάρχουν γραμμές στο ticket_assignees μόνο όταν υπάρχει κύριος.
 * Έτσι ο παλιός κώδικας που αλλάζει το assignee_id (αυτόματη ανάθεση, απουσίες, κανόνες) αντικαθιστά τον κύριο
 * και κρατά τους υπόλοιπους· το assignee_id = null αφαιρεί όλους.
 */
final class Assignees
{
    /** @var array<int, list<array{id:int, name:string, email:?string, is_primary:bool}>> */
    private static array $cache = [];

    /** true όσο το set() αλλάζει το assignee_id (ο συγχρονισμός του update() δεν πειράζει τις γραμμές) */
    private static bool $setting = false;

    /** Υπεύθυνοι ticket, ο κύριος πρώτος */
    public static function users(int $ticketId): array
    {
        return self::map([$ticketId])[$ticketId] ?? [];
    }

    /** @return list<int> */
    public static function ids(int $ticketId): array
    {
        return array_column(self::users($ticketId), 'id');
    }

    /** Υπεύθυνοι για πολλά tickets: [ticket_id => λίστα] (για λίστες, αναφορές) */
    public static function map(array $ticketIds): array
    {
        $ticketIds = array_values(array_unique(array_filter(array_map('intval', $ticketIds))));
        $need = array_values(array_diff($ticketIds, array_keys(self::$cache)));
        if ($need) {
            foreach ($need as $id) {
                self::$cache[$id] = [];
            }
            foreach (array_chunk($need, 500) as $chunk) {
                $in = implode(',', $chunk);
                foreach (db()->all("SELECT a.ticket_id, a.is_primary, u.id, u.name, u.email FROM ticket_assignees a JOIN users u ON u.id = a.user_id
                    WHERE a.ticket_id IN ($in) ORDER BY a.is_primary DESC, a.assigned_at, u.name") as $r) {
                    self::$cache[(int) $r['ticket_id']][] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'email' => $r['email'], 'is_primary' => (bool) $r['is_primary']];
                }
            }
        }
        return array_intersect_key(self::$cache, array_flip($ticketIds));
    }

    public static function has(array $t, int $uid): bool
    {
        if (!$uid) {
            return false;
        }
        if ((int) ($t['assignee_id'] ?? 0) === $uid) {
            return true;
        }
        return in_array($uid, self::ids((int) $t['id']), true);
    }

    /** SQL: ο χρήστης (1 παράμετρος) είναι ένας από τους υπευθύνους του ticket με alias $alias */
    public static function sql(string $alias = 't'): string
    {
        return "EXISTS (SELECT 1 FROM ticket_assignees ta_x WHERE ta_x.ticket_id = {$alias}.id AND ta_x.user_id = ?)";
    }

    /** Ονόματα, ο κύριος πρώτος: «Άννα, Γιώργος» */
    public static function names(int $ticketId): string
    {
        return implode(', ', array_column(self::users($ticketId), 'name'));
    }

    public static function flush(?int $ticketId = null): void
    {
        if ($ticketId === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$ticketId]);
        }
    }

    // ================================================================== αλλαγές

    /**
     * Ορίζει όλους τους υπευθύνους. $primary: ο κύριος (αν δεν δοθεί: ο τρέχων αν μένει, αλλιώς ο πρώτος της λίστας).
     * Επιστρέφει [added, removed, primary_from, primary_to]· άδειο αν δεν άλλαξε τίποτα.
     */
    public static function set(array $t, array $uids, ?int $primary = null, ?int $actor = null, bool $system = false, bool $silent = false): array
    {
        $tid = (int) $t['tenant_id'];
        $id = (int) $t['id'];
        $actor ??= Tickets::currentUser();
        $uids = array_values(array_unique(array_filter(array_map('intval', $uids))));
        if (count($uids) > 20) {
            throw new RuntimeException('Έως 20 υπεύθυνοι ανά ticket.');
        }
        if ($uids) {
            $valid = array_map('intval', array_column(db()->all('SELECT tu.user_id FROM tenant_users tu JOIN users u ON u.id = tu.user_id AND u.status = \'active\' AND u.deleted_at IS NULL
                WHERE tu.tenant_id = ? AND tu.user_id IN (' . implode(',', $uids) . ')', [$tid]), 'user_id'));
            if ($bad = array_diff($uids, $valid)) {
                throw new RuntimeException('Κάποιος από τους υπευθύνους δεν είναι ενεργό μέλος του οργανισμού.');
            }
        }
        $current = self::ids($id);
        $oldPrimary = $t['assignee_id'] ? (int) $t['assignee_id'] : null;
        $newPrimary = null;
        if ($uids) {
            $newPrimary = $primary && in_array($primary, $uids, true) ? $primary : ($oldPrimary && in_array($oldPrimary, $uids, true) ? $oldPrimary : $uids[0]);
        }
        $added = array_values(array_diff($uids, $current));
        $removed = array_values(array_diff($current, $uids));
        if (!$added && !$removed && $newPrimary === $oldPrimary) {
            return [];
        }
        $now = now();
        if ($removed) {
            db()->query('DELETE FROM ticket_assignees WHERE ticket_id = ? AND user_id IN (' . implode(',', $removed) . ')', [$id]);
        }
        foreach ($added as $u) {
            db()->query('INSERT IGNORE INTO ticket_assignees (ticket_id, tenant_id, user_id, is_primary, assigned_at, assigned_by) VALUES (?, ?, ?, 0, ?, ?)', [$id, $tid, $u, $now, $actor]);
        }
        db()->query('UPDATE ticket_assignees SET is_primary = (user_id <=> ?) WHERE ticket_id = ?', [$newPrimary, $id]);
        self::flush($id);

        $before = self::label($current, $oldPrimary);
        $changes = $added || $removed ? ['assignees' => ['from' => $current, 'to' => $uids]] : [];
        if ($newPrimary !== $oldPrimary) {
            // το update() ενημερώνει assigned_at, ιστορικό, ειδοποίηση κύριου, webhooks και κανόνες (μαζί με την αλλαγή υπευθύνων)
            Tickets::$pendingChanges = $changes;
            self::$setting = true;
            try {
                Tickets::update($t, ['assignee_id' => $newPrimary], $actor, $silent, $system);
            } finally {
                self::$setting = false;
                Tickets::$pendingChanges = [];
            }
        } else {
            db()->update('tickets', ['updated_at' => $now, 'last_activity_at' => $now], 'id = ?', [$id]);
        }
        $after = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        $afterLabel = self::label($uids, $newPrimary);
        if ($added || $removed) {
            Tickets::event($id, 'changed', 'assignees', $before, $afterLabel, $actor);
            Audit::log('tickets.assignees', "Υπεύθυνοι ticket {$after['number']}: " . ($afterLabel ?? '—'), 'ticket', $id,
                ['added' => $added, 'removed' => $removed, 'primary' => $newPrimary], $actor);
            if ($newPrimary === $oldPrimary) {
                foreach (Tickets::$onUpdate as $fn) {
                    try {
                        $fn($t, $after, $changes);
                    } catch (\Throwable $e) {
                        Tickets::log($e);
                    }
                }
                Events::emit('ticket.updated', 'ticket', $id, Tickets::payload($after), $changes);
            }
        }
        // ειδοποίηση στους νέους συν-υπευθύνους (τον νέο κύριο τον ειδοποιεί ήδη το update())
        $notify = array_values(array_diff($added, [(int) $actor, $newPrimary !== $oldPrimary ? (int) $newPrimary : 0]));
        if ($notify && !$silent) {
            Notifier::send($notify, 'tickets', 'ticket.assigned', [
                'url' => Tickets::url($after), 'icon' => 'inbox', 'entity_type' => 'ticket', 'entity_id' => $id,
                'title' => "Σας ανατέθηκε το {$after['number']}", 'body' => $after['subject'],
            ], $tid);
        }
        if ($added && $newPrimary === $oldPrimary) {
            Events::emit('ticket.assigned', 'ticket', $id, Tickets::payload($after), ['assignees' => ['from' => $current, 'to' => $uids]]);
        }
        return ['added' => $added, 'removed' => $removed, 'primary_from' => $oldPrimary, 'primary_to' => $newPrimary];
    }

    public static function add(array $t, array $uids, ?int $actor = null, bool $system = false): array
    {
        return self::set($t, array_merge(self::ids((int) $t['id']), $uids), null, $actor, $system);
    }

    public static function remove(array $t, array $uids, ?int $actor = null, bool $system = false): array
    {
        return self::set($t, array_diff(self::ids((int) $t['id']), array_map('intval', $uids)), null, $actor, $system);
    }

    /** Αντικατάσταση ενός υπευθύνου από άλλον (απουσίες, επανανάθεση): κρατά τη θέση «κύριος» */
    public static function replace(array $t, int $from, ?int $to, ?int $actor = null, bool $system = true): array
    {
        $ids = self::ids((int) $t['id']);
        if (!in_array($from, $ids, true)) {
            return [];
        }
        $wasPrimary = (int) $t['assignee_id'] === $from;
        $new = array_values(array_diff($ids, [$from]));
        if ($to && !in_array($to, $new, true)) {
            $wasPrimary ? array_unshift($new, $to) : $new[] = $to;
        }
        return self::set($t, $new, $wasPrimary ? ($to ?: null) : (int) $t['assignee_id'], $actor, $system);
    }

    /**
     * Καλείται από το Tickets::update() όταν αλλάζει το assignee_id με τον «παλιό» τρόπο:
     * ο νέος κύριος αντικαθιστά τον προηγούμενο· null = κανένας υπεύθυνος.
     */
    public static function syncPrimary(array $before, array $after, ?int $actor): void
    {
        $id = (int) $after['id'];
        self::flush($id);
        if (self::$setting) {
            return;
        }
        $new = $after['assignee_id'] ? (int) $after['assignee_id'] : null;
        $old = $before['assignee_id'] ? (int) $before['assignee_id'] : null;
        if ($new === null) {
            db()->query('DELETE FROM ticket_assignees WHERE ticket_id = ?', [$id]);
            return;
        }
        if ($old) {
            db()->query('DELETE FROM ticket_assignees WHERE ticket_id = ? AND user_id = ?', [$id, $old]);
        }
        db()->query('INSERT INTO ticket_assignees (ticket_id, tenant_id, user_id, is_primary, assigned_at, assigned_by) VALUES (?, ?, ?, 1, ?, ?)
            ON DUPLICATE KEY UPDATE is_primary = 1', [$id, (int) $after['tenant_id'], $new, now(), $actor]);
        db()->query('UPDATE ticket_assignees SET is_primary = (user_id = ?) WHERE ticket_id = ?', [$new, $id]);
    }

    /** Νέο ticket: ο κύριος + οι επιπλέον */
    public static function initial(int $ticketId, int $tid, ?int $primary, array $extra, ?int $actor): void
    {
        if (!$primary) {
            return;
        }
        $now = now();
        foreach (array_values(array_unique(array_merge([$primary], array_map('intval', $extra)))) as $u) {
            if ($u) {
                db()->query('INSERT IGNORE INTO ticket_assignees (ticket_id, tenant_id, user_id, is_primary, assigned_at, assigned_by) VALUES (?, ?, ?, ?, ?, ?)',
                    [$ticketId, $tid, $u, (int) ($u === $primary), $now, $actor]);
            }
        }
        self::flush($ticketId);
    }

    // ================================================================== αναφορές

    /**
     * Μετρήσεις ανά συνεργάτη και σύνολα ομάδας για την περίοδο [from, to) (ημερομηνίες δημιουργίας / επίλυσης).
     * Κάθε υπεύθυνος μετράει: ticket με δύο υπευθύνους μετράει και στους δύο. Στα σύνολα (ομάδα/τμήμα) κάθε ticket μετράει μία φορά.
     * Τα επόμενα reports (φάση 8) χτίζονται πάνω σε αυτό: ανά agent JOIN ticket_assignees, σύνολα COUNT(DISTINCT t.id) χωρίς JOIN.
     * @return array{agents: array<int, array>, team: array}
     */
    public static function stats(int $tid, string $from, string $to, ?int $departmentId = null): array
    {
        $dept = $departmentId ? " AND t.department_id = " . (int) $departmentId : "";
        $metrics = "SUM(t.status_category IN (\x27new\x27,\x27open\x27,\x27pending\x27)) AS open,
            SUM(t.resolved_at >= ? AND t.resolved_at < ?) AS resolved,
            AVG(CASE WHEN t.first_responded_at IS NOT NULL AND t.created_at >= ? AND t.created_at < ? THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.first_responded_at) END) AS avg_first_response_min,
            AVG(CASE WHEN t.resolved_at >= ? AND t.resolved_at < ? THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) AS avg_resolution_min,
            SUM(t.sla_breached > 0 AND ((t.resolved_at >= ? AND t.resolved_at < ?) OR t.status_category IN (\x27new\x27,\x27open\x27,\x27pending\x27))) AS sla_breached,
            SUM(t.sla_policy_id IS NOT NULL AND ((t.resolved_at >= ? AND t.resolved_at < ?) OR t.status_category IN (\x27new\x27,\x27open\x27,\x27pending\x27))) AS sla_total,
            AVG(CASE WHEN t.resolved_at >= ? AND t.resolved_at < ? THEN t.csat_score END) AS csat_avg";
        $p = [$from, $to, $from, $to, $from, $to, $from, $to, $from, $to, $from, $to];
        $where = "t.tenant_id = ? AND t.deleted_at IS NULL AND t.merged_into_id IS NULL{$dept}";
        $agents = [];
        foreach (db()->all("SELECT a.user_id, COUNT(*) AS tickets, {$metrics} FROM ticket_assignees a JOIN tickets t ON t.id = a.ticket_id WHERE {$where} GROUP BY a.user_id", array_merge($p, [$tid])) as $r) {
            $agents[(int) $r["user_id"]] = self::numbers($r);
        }
        $team = db()->first("SELECT COUNT(*) AS tickets, {$metrics} FROM tickets t WHERE {$where} AND t.assignee_id IS NOT NULL", array_merge($p, [$tid])) ?: [];
        return ["agents" => $agents, "team" => self::numbers($team)];
    }

    private static function numbers(array $r): array
    {
        $out = [];
        foreach (["tickets", "open", "resolved", "sla_breached", "sla_total"] as $k) {
            $out[$k] = (int) ($r[$k] ?? 0);
        }
        foreach (["avg_first_response_min", "avg_resolution_min", "csat_avg"] as $k) {
            $out[$k] = isset($r[$k]) && $r[$k] !== null ? round((float) $r[$k], 1) : null;
        }
        return $out;
    }

    /** «Άννα ★, Γιώργος» για το ιστορικό */
    private static function label(array $uids, ?int $primary): ?string
    {
        if (!$uids) {
            return null;
        }
        $names = array_column(db()->all('SELECT id, name FROM users WHERE id IN (' . implode(',', array_map('intval', $uids)) . ')'), 'name', 'id');
        usort($uids, static fn ($a, $b) => ($b === $primary) <=> ($a === $primary));
        return mb_substr(implode(', ', array_map(static fn ($u) => ($names[$u] ?? "#{$u}") . ($u === $primary && count($uids) > 1 ? ' (κύριος)' : ''), $uids)), 0, 255);
    }
}
