<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Gate;
use RuntimeException;

/**
 * Ροές καταστάσεων: επιτρεπτές μεταβάσεις ανά τμήμα / τύπο, με δικαίωμα και προαιρετική έγκριση.
 * Ισχύει το πιο ειδικό σύνολο κανόνων (τμήμα + τύπος → τμήμα → τύπος → γενικοί).
 * Χωρίς κανόνες για ένα ticket επιτρέπονται όλες οι μεταβάσεις. Οι ενέργειες συστήματος (κανόνες, SLA) δεν ελέγχονται.
 */
final class Workflow
{
    public const APPROVALS = [
        ''        => 'Χωρίς έγκριση',
        'manager' => 'Υπεύθυνος τμήματος',
        'lead'    => 'Επικεφαλής τμήματος',
        'user'    => 'Συγκεκριμένος χρήστης',
    ];

    /** Δικαιώματα που μπορεί να απαιτεί μια μετάβαση */
    public const PERMISSIONS = [
        ''                => 'Όποιος αλλάζει την κατάσταση',
        'tickets.manage'  => 'Διαχείριση tickets',
        'tickets.assign'  => 'Ανάθεση tickets',
        'tickets.settings' => 'Ρυθμίσεις tickets',
    ];

    /** ticket_id => to_status_id που εφαρμόζεται μετά από έγκριση (παράκαμψη ελέγχου) */
    private static array $granted = [];

    /** Το ενεργό σύνολο μεταβάσεων για το ticket */
    public static function rulesFor(array $t): array
    {
        $rows = db()->all('SELECT * FROM ticket_transitions WHERE tenant_id = ? AND (department_id IS NULL OR department_id = ?) AND (type_id IS NULL OR type_id = ?) ORDER BY id',
            [$t['tenant_id'], (int) ($t['department_id'] ?? 0), (int) ($t['type_id'] ?? 0)]);
        if (!$rows) {
            return [];
        }
        $rank = static fn ($r) => ($r['department_id'] ? 2 : 0) + ($r['type_id'] ? 1 : 0);
        $best = max(array_map($rank, $rows));
        return array_values(array_filter($rows, static fn ($r) => $rank($r) === $best));
    }

    /** Ο κανόνας που επιτρέπει from → to (null αν δεν υπάρχει)· προτιμά ρητό «από» */
    public static function transition(array $rules, ?int $from, int $to): ?array
    {
        $any = null;
        foreach ($rules as $r) {
            if ((int) $r['to_status_id'] !== $to) {
                continue;
            }
            if ($r['from_status_id'] !== null && (int) $r['from_status_id'] === (int) $from) {
                return $r;
            }
            if ($r['from_status_id'] === null) {
                $any ??= $r;
            }
        }
        return $any;
    }

    /** Επιτρεπτές καταστάσεις από την τρέχουσα (null = όλες) */
    public static function allowed(array $t): ?array
    {
        $rules = self::rulesFor($t);
        if (!$rules) {
            return null;
        }
        $out = [(int) $t['status_id']];
        foreach ($rules as $r) {
            if ($r['from_status_id'] === null || (int) $r['from_status_id'] === (int) $t['status_id']) {
                $out[] = (int) $r['to_status_id'];
            }
        }
        return array_values(array_unique($out));
    }

    /** Ποιος εγκρίνει μια μετάβαση (null αν δεν βρίσκεται) */
    public static function approver(array $rule, array $t): ?int
    {
        $dept = $t['department_id'] ? (int) $t['department_id'] : null;
        return match ((string) $rule['approval']) {
            'user' => $rule['approver_id'] ? (int) $rule['approver_id'] : null,
            'manager' => ($dept ? ((int) db()->value('SELECT manager_id FROM ticket_departments WHERE id = ?', [$dept]) ?: null) : null) ?? (Rules::leads($dept)[0] ?? null),
            'lead' => $dept ? (Rules::leads($dept)[0] ?? null) : null,
            default => null,
        };
    }

    /**
     * Έλεγχος μιας αλλαγής κατάστασης από χρήστη. null = επιτρέπεται.
     * Ρίχνει ApprovalRequired όταν χρειάζεται έγκριση άλλου.
     */
    public static function check(array $t, int $to, ?int $actor): ?string
    {
        if ((self::$granted[(int) $t['id']] ?? null) === $to || (int) $t['status_id'] === $to) {
            return null;
        }
        $rules = self::rulesFor($t);
        if (!$rules) {
            return null;
        }
        $rule = self::transition($rules, $t['status_id'] ? (int) $t['status_id'] : null, $to);
        $toName = Lists::name('statuses', $to, '');
        if (!$rule) {
            return 'Η ροή του ticket δεν επιτρέπει μετάβαση από «' . Lists::name('statuses', $t['status_id'], '—') . "» σε «{$toName}».";
        }
        if ($rule['permission'] && (!$actor || !Gate::allows($actor, (string) $rule['permission']))) {
            return "Η μετάβαση σε «{$toName}» απαιτεί δικαίωμα «" . (self::PERMISSIONS[$rule['permission']] ?? $rule['permission']) . '».';
        }
        if ($rule['approval']) {
            $who = self::approver($rule, $t);
            if (!$who) {
                return "Η μετάβαση σε «{$toName}» απαιτεί έγκριση, αλλά δεν έχει οριστεί εγκρίνων (υπεύθυνος / επικεφαλής τμήματος).";
            }
            if ($who !== $actor) {
                $name = (string) db()->value('SELECT name FROM users WHERE id = ?', [$who]);
                throw new ApprovalRequired($to, $who, "Η μετάβαση σε «{$toName}» απαιτεί έγκριση από {$name}.");
            }
        }
        return null;
    }

    /** Εφαρμογή κατάστασης μετά από έγκριση (χωρίς νέο έλεγχο ροής· οι έλεγχοι κλεισίματος ισχύουν) */
    public static function applyGranted(array $t, int $to, int $actor): array
    {
        self::$granted[(int) $t['id']] = $to;
        try {
            return Tickets::update($t, ['status_id' => $to], $actor);
        } finally {
            unset(self::$granted[(int) $t['id']]);
        }
    }

    public static function register(): void
    {
        Tickets::$statusChecks[] = static fn (array $t, int $to, ?int $actor): ?string => self::check($t, $to, $actor);
    }

    /** Περιγραφή κανόνα για τη σελίδα ρυθμίσεων */
    public static function describe(array $r): string
    {
        $from = $r['from_status_id'] ? Lists::name('statuses', $r['from_status_id'], '?') : 'οποιαδήποτε';
        $s = $from . ' → ' . Lists::name('statuses', $r['to_status_id'], '?');
        if ($r['permission']) {
            $s .= ' · δικαίωμα: ' . (self::PERMISSIONS[$r['permission']] ?? $r['permission']);
        }
        if ($r['approval']) {
            $s .= ' · έγκριση: ' . ($r['approval'] === 'user' ? (string) db()->value('SELECT name FROM users WHERE id = ?', [$r['approver_id']]) : self::APPROVALS[$r['approval']] ?? '');
        }
        return $s;
    }

    /** Έλεγχος ορθότητας κανόνα από τη φόρμα ρυθμίσεων */
    public static function validate(array $r): void
    {
        if (!Lists::one('statuses', (int) $r['to_status_id'])) {
            throw new RuntimeException('Επιλέξτε κατάσταση προορισμού.');
        }
        if ($r['from_status_id'] && (int) $r['from_status_id'] === (int) $r['to_status_id']) {
            throw new RuntimeException('Η κατάσταση αφετηρίας και προορισμού είναι ίδιες.');
        }
        if ($r['approval'] === 'user' && !$r['approver_id']) {
            throw new RuntimeException('Επιλέξτε τον χρήστη που εγκρίνει.');
        }
    }
}
