<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use RuntimeException;

/**
 * Χρόνος εργασίας στα tickets (ticket_time_entries).
 * Κάθε καταγραφή μοιράζεται στο συμβόλαιο του ticket (τράπεζα ωρών → υπέρβαση) ή χρεώνεται με την τιμή ώρας του οργανισμού.
 * Το tickets.time_spent_min κρατά το σύνολο για γρήγορη προβολή.
 */
final class Time
{
    public const MAX_MINUTES = 1440;

    /**
     * Νέα καταγραφή. $o: billable (bool|null = κατά τη ρύθμιση / το συμβόλαιο), note, worked_on (Y-m-d), message_id.
     * Επιστρέφει τα id των εγγραφών (δύο όταν μέρος καλύπτεται από την τράπεζα ωρών και μέρος είναι υπέρβαση).
     */
    public static function log(array $t, int $minutes, ?int $uid, array $o = []): array
    {
        $tid = (int) $t['tenant_id'];
        if ($minutes <= 0 || $minutes > self::MAX_MINUTES) {
            throw new RuntimeException('Ο χρόνος πρέπει να είναι από 1 έως ' . self::MAX_MINUTES . ' λεπτά.');
        }
        $day = self::day($o['worked_on'] ?? null);
        $note = isset($o['note']) ? mb_substr(trim((string) $o['note']), 0, 500) ?: null : null;
        $billable = $o['billable'] ?? null;
        $contract = $t['contract_id'] ? Contracts::find((int) $t['contract_id'], $tid) : null;
        if ($contract && !Contracts::isActive($contract, $day)) {
            $contract = null; // εκτός ισχύος: κανονική χρέωση
        }

        if ($billable === false) {
            $parts = [[$minutes, false, '0.00', null]];
        } elseif ($contract) {
            $parts = array_map(static fn ($p) => [$p[0], $p[1], $p[2], (int) $contract['id']], Contracts::split($contract, $minutes, $day, $tid));
        } else {
            $isBillable = $billable ?? Setup::get('billable_default', $tid) === '1';
            $parts = [[$minutes, $isBillable, $isBillable ? Contracts::rate(null, $tid) : '0.00', null]];
        }

        $ids = [];
        foreach ($parts as [$m, $b, $rate, $cid]) {
            $ids[] = db()->insert('ticket_time_entries', [
                'tenant_id' => $tid, 'ticket_id' => (int) $t['id'], 'message_id' => $o['message_id'] ?? null, 'user_id' => $uid,
                'minutes' => $m, 'billable' => $b ? 1 : 0, 'rate' => $rate, 'contract_id' => $cid, 'note' => $note,
                'worked_on' => $day, 'created_at' => now(),
            ]);
        }
        self::refresh((int) $t['id']);
        if (empty($o['message_id'])) {
            Tickets::event((int) $t['id'], 'time_logged', null, null, Contracts::hm($minutes) . ($note ? " · {$note}" : ''), $uid);
        }
        if ($contract) {
            Contracts::checkAlert(Contracts::find((int) $contract['id'], $tid), (int) $t['id']);
        }
        return $ids;
    }

    public static function entries(int $ticketId): array
    {
        return db()->all('SELECT e.*, u.name AS user_name, c.name AS contract_name, d.number AS invoice_number, d.deleted_at AS invoice_deleted, d.status AS invoice_status
            FROM ticket_time_entries e LEFT JOIN users u ON u.id = e.user_id LEFT JOIN ticket_contracts c ON c.id = e.contract_id
            LEFT JOIN crm_documents d ON d.id = e.invoice_id
            WHERE e.ticket_id = ? ORDER BY e.worked_on DESC, e.id DESC', [$ticketId]);
    }

    public static function find(int $id, int $tid): ?array
    {
        return db()->first('SELECT * FROM ticket_time_entries WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Τιμολογημένη εγγραφή (σε τιμολόγιο που δεν διαγράφηκε / ακυρώθηκε) */
    public static function invoiced(array $e): bool
    {
        if (!$e['invoice_id']) {
            return false;
        }
        return (bool) db()->value("SELECT 1 FROM crm_documents WHERE id = ? AND deleted_at IS NULL AND status <> 'cancelled'", [$e['invoice_id']]);
    }

    public static function delete(array $e, ?int $uid): void
    {
        if (self::invoiced($e)) {
            throw new RuntimeException('Ο χρόνος έχει τιμολογηθεί και δεν διαγράφεται.');
        }
        db()->query('DELETE FROM ticket_time_entries WHERE id = ?', [$e['id']]);
        self::refresh((int) $e['ticket_id']);
        Tickets::event((int) $e['ticket_id'], 'time_deleted', null, Contracts::hm((int) $e['minutes']), null, $uid);
        Audit::log('tickets.time_deleted', 'Διαγραφή χρόνου ' . Contracts::hm((int) $e['minutes']) . ' από ticket', 'ticket', (int) $e['ticket_id'], ['entry' => (int) $e['id']], $uid);
    }

    /** Συνολικός χρόνος του ticket από τις καταγραφές */
    public static function refresh(int $ticketId): void
    {
        db()->query('UPDATE tickets SET time_spent_min = (SELECT COALESCE(SUM(minutes), 0) FROM ticket_time_entries WHERE ticket_id = ?) WHERE id = ?', [$ticketId, $ticketId]);
    }

    /** "1:30", "1,5", "90", "1ω 30" → λεπτά */
    public static function parse(string $in): int
    {
        $in = trim(mb_strtolower($in));
        if ($in === '') {
            return 0;
        }
        if (preg_match('/^(\d{1,2}):(\d{1,2})$/', $in, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^(\d+)\s*(ω|h|ώρ\w*)\s*(\d+)?\s*(′|\'|λ|m|min|λεπτ\w*)?$/u', $in, $m)) {
            return (int) $m[1] * 60 + (int) ($m[3] ?? 0);
        }
        if (preg_match('/^\d+[.,]\d+$/', $in)) {
            return (int) round((float) str_replace(',', '.', $in) * 60);
        }
        return ctype_digit($in) ? (int) $in : 0;
    }

    private static function day(?string $d): string
    {
        $ts = $d ? strtotime($d) : false;
        if (!$ts || $ts > time() + 86400) {
            return date('Y-m-d');
        }
        return date('Y-m-d', $ts);
    }
}
