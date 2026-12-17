<?php
declare(strict_types=1);

namespace App\Tickets;

/**
 * Αυτόματη ανάθεση ανά τμήμα: χειροκίνητα (manual), εκ περιτροπής (round_robin), στον λιγότερο φορτωμένο (load),
 * με βάση δεξιότητες (skills, και μετά φόρτο). Σέβεται τη διαθεσιμότητα, τις απουσίες (με αναπληρωτή) και τα όρια ανοιχτών.
 */
final class Assign
{
    public const MODES = [
        'manual'      => 'Χειροκίνητα',
        'round_robin' => 'Εκ περιτροπής',
        'load'        => 'Στον λιγότερο φορτωμένο',
        'skills'      => 'Με βάση δεξιότητες (και φόρτο)',
    ];

    public const STATUSES = ['available' => 'Διαθέσιμος', 'away' => 'Απών', 'off' => 'Εκτός βάρδιας'];

    /** Αναθέτει αν το τμήμα έχει αυτόματη ανάθεση. Επιστρέφει τον χρήστη ή null. */
    public static function auto(array $t, array $exclude = []): ?int
    {
        if ($t['assignee_id'] || !$t['department_id'] || !Lists::isOpenCategory((string) $t['status_category'])) {
            return null;
        }
        $dept = db()->first('SELECT * FROM ticket_departments WHERE id = ? AND tenant_id = ?', [$t['department_id'], $t['tenant_id']]);
        if (!$dept || $dept['assign_mode'] === 'manual' || !(int) $dept['active']) {
            return null;
        }
        $uid = self::pick($dept, $t, $exclude);
        if (!$uid) {
            return null;
        }
        Tickets::update($t, ['assignee_id' => $uid], null);
        db()->update('ticket_departments', ['last_assigned_id' => $uid], 'id = ?', [$dept['id']]);
        Tickets::event((int) $t['id'], 'auto_assigned', 'assignee_id', null, Assign::MODES[$dept['assign_mode']] ?? null, null);
        return $uid;
    }

    /**
     * Επιλογή συνεργάτη του τμήματος με συγκεκριμένο τρόπο (κανόνες αυτοματισμού): round_robin | load.
     * Δεν αναθέτει· για round_robin ενημερώνει τον «τελευταίο» του τμήματος.
     */
    public static function choose(array $t, string $mode): ?int
    {
        if (!$t['department_id']) {
            return null;
        }
        $dept = db()->first('SELECT * FROM ticket_departments WHERE id = ? AND tenant_id = ?', [$t['department_id'], $t['tenant_id']]);
        if (!$dept) {
            return null;
        }
        $uid = self::pick(['assign_mode' => $mode === 'round_robin' ? 'round_robin' : 'load'] + $dept, $t);
        if ($uid && $mode === 'round_robin') {
            db()->update('ticket_departments', ['last_assigned_id' => $uid], 'id = ?', [$dept['id']]);
        }
        return $uid;
    }

    /** Υποψήφιοι: ενεργά μέλη (agents και υπεύθυνοι) που είναι διαθέσιμοι και κάτω από το όριό τους */
    public static function candidates(array $dept): array
    {
        $tid = (int) $dept['tenant_id'];
        $rows = db()->all(
            "SELECT u.id, u.name, a.skills, a.max_open, a.status, a.away_until, a.backup_id, a.shift,
                    (SELECT COUNT(*) FROM ticket_assignees ta JOIN tickets t ON t.id = ta.ticket_id
                      WHERE ta.tenant_id = ? AND ta.user_id = u.id AND t.deleted_at IS NULL AND t.status_category IN ('new','open','pending')) AS open_count
             FROM ticket_department_members m
             JOIN users u ON u.id = m.user_id AND u.status = 'active' AND u.deleted_at IS NULL
             LEFT JOIN ticket_agents a ON a.tenant_id = ? AND a.user_id = u.id
             WHERE m.department_id = ? ORDER BY u.id",
            [$tid, $tid, $dept['id']]
        );
        $out = [];
        foreach ($rows as $r) {
            if (!self::available($r, (bool) $dept['only_available'])) {
                continue;
            }
            $limit = (int) ($r['max_open'] ?: $dept['max_open']);
            if ($limit > 0 && (int) $r['open_count'] >= $limit) {
                continue;
            }
            $out[] = $r;
        }
        return $out;
    }

    /** Διαθέσιμος: όχι «απών» (εκτός αν έληξε η απουσία) και, αν ζητείται, μέσα στη βάρδια του */
    public static function available(array $a, bool $strict = false): bool
    {
        $status = $a['status'] ?? 'available';
        if ($status === 'away' && (empty($a['away_until']) || strtotime((string) $a['away_until']) > time())) {
            return false;
        }
        if ($status === 'off') {
            return false;
        }
        if ($strict && !empty($a['shift'])) {
            return self::inShift((string) $a['shift']);
        }
        return true;
    }

    /** Βάρδια JSON: {"1": ["09:00","17:00"], ...} (1 = Δευτέρα … 7 = Κυριακή) */
    public static function inShift(string $json, ?int $ts = null): bool
    {
        $s = json_decode($json, true);
        if (!is_array($s) || !$s) {
            return true;
        }
        $ts ??= time();
        $day = $s[(string) date('N', $ts)] ?? null;
        if (!is_array($day) || count($day) < 2) {
            return false;
        }
        $now = date('H:i', $ts);
        return $now >= $day[0] && $now < $day[1];
    }

    private static function pick(array $dept, array $t, array $exclude = []): ?int
    {
        $c = array_values(array_filter(self::candidates($dept), static fn ($r) => !in_array((int) $r['id'], array_map('intval', $exclude), true)));
        if (!$c) {
            return null;
        }
        if ($dept['assign_mode'] === 'skills') {
            $needles = array_filter(array_map('mb_strtolower', [
                Lists::name('categories', $t['category_id'], ''), Lists::name('types', $t['type_id'], ''), (string) $t['language'],
            ]));
            $skilled = array_values(array_filter($c, static function ($r) use ($needles) {
                $skills = array_filter(array_map(static fn ($s) => mb_strtolower(trim($s)), explode(',', (string) $r['skills'])));
                return (bool) array_intersect($skills, $needles);
            }));
            $c = $skilled ?: $c;
        }
        if ($dept['assign_mode'] === 'round_robin') {
            $last = (int) $dept['last_assigned_id'];
            foreach ($c as $r) {
                if ((int) $r['id'] > $last) {
                    return (int) $r['id'];
                }
            }
            return (int) $c[0]['id'];
        }
        usort($c, static fn ($a, $b) => [(int) $a['open_count'], (int) $a['id']] <=> [(int) $b['open_count'], (int) $b['id']]);
        return (int) $c[0]['id'];
    }

    /** Ρυθμίσεις agent (με προεπιλογές) */
    public static function agent(int $uid, ?int $tid = null): array
    {
        $tid ??= (int) \App\Core\Tenant::id();
        return db()->first('SELECT * FROM ticket_agents WHERE tenant_id = ? AND user_id = ?', [$tid, $uid])
            ?? ['tenant_id' => $tid, 'user_id' => $uid, 'skills' => '', 'max_open' => 0, 'status' => 'available', 'away_until' => null, 'backup_id' => null, 'shift' => null, 'signature' => null];
    }

    /**
     * Απουσία: σε όσα ανοιχτά tickets είναι υπεύθυνος (κύριος ή όχι), τη θέση του παίρνει ο αναπληρωτής του.
     * Χωρίς αναπληρωτή απλώς αφαιρείται· αν δεν μείνει κανείς υπεύθυνος, το ticket ξαναμπαίνει στην αυτόματη ανάθεση.
     * @return int πόσα tickets άλλαξαν
     */
    public static function handOver(int $uid, ?int $backup, ?int $tid = null): int
    {
        $tid ??= (int) \App\Core\Tenant::id();
        $backup = $backup && $backup !== $uid ? $backup : null;
        $n = 0;
        foreach (db()->all("SELECT t.* FROM tickets t WHERE t.tenant_id = ? AND t.deleted_at IS NULL AND t.status_category IN ('new','open')
            AND (t.assignee_id = ? OR EXISTS (SELECT 1 FROM ticket_assignees a WHERE a.ticket_id = t.id AND a.user_id = ?))", [$tid, $uid, $uid]) as $t) {
            if (Assignees::ids((int) $t['id'])) {
                Assignees::replace($t, $uid, $backup, null, true);
            } else {
                Tickets::update($t, ['assignee_id' => $backup], null);
            }
            $after = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]);
            if (!$after['assignee_id']) {
                self::auto($after);
            }
            $n++;
        }
        return $n;
    }
}
