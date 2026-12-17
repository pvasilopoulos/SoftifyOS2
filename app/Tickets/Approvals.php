<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use App\Notifications\Notifier;
use RuntimeException;

/**
 * Εγκρίσεις σε tickets: για μετάβαση κατάστασης (από τη ροή) ή ελεύθερες («έγκριση έκπτωσης», «αντικατάσταση συσκευής»).
 * Ο εγκρίνων γίνεται ακόλουθος ώστε να βλέπει το ticket. Η έγκριση μετάβασης εφαρμόζει αμέσως την κατάσταση.
 */
final class Approvals
{
    public const STATUSES = [
        'pending'   => ['Εκκρεμεί', 'clock'],
        'approved'  => ['Εγκρίθηκε', 'check'],
        'rejected'  => ['Απορρίφθηκε', 'x'],
        'cancelled' => ['Ακυρώθηκε', 'x'],
    ];

    public static function forTicket(int $ticketId): array
    {
        return db()->all('SELECT a.*, u.name AS approver_name, r.name AS requester_name FROM ticket_approvals a
            LEFT JOIN users u ON u.id = a.approver_id LEFT JOIN users r ON r.id = a.requested_by WHERE a.ticket_id = ? ORDER BY a.id DESC', [$ticketId]);
    }

    public static function find(int $id, int $tid): ?array
    {
        return db()->first('SELECT * FROM ticket_approvals WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Νέο αίτημα έγκρισης. Επιστρέφει το id. */
    public static function request(array $t, int $approverId, ?int $toStatusId, string $title, int $requester, ?string $comment = null): int
    {
        $tid = (int) $t['tenant_id'];
        if (!db()->value("SELECT 1 FROM tenant_users tu JOIN users u ON u.id = tu.user_id WHERE tu.tenant_id = ? AND tu.user_id = ? AND u.status = 'active' AND u.deleted_at IS NULL", [$tid, $approverId])) {
            throw new RuntimeException('Ο εγκρίνων δεν είναι ενεργό μέλος του οργανισμού.');
        }
        if ($toStatusId !== null) {
            if (!Lists::one('statuses', $toStatusId)) {
                throw new RuntimeException('Μη έγκυρη κατάσταση.');
            }
            $title = 'Μετάβαση σε «' . Lists::name('statuses', $toStatusId) . '»';
            if (db()->value("SELECT 1 FROM ticket_approvals WHERE ticket_id = ? AND to_status_id = ? AND status = 'pending'", [$t['id'], $toStatusId])) {
                throw new RuntimeException('Υπάρχει ήδη εκκρεμές αίτημα έγκρισης για αυτή τη μετάβαση.');
            }
        }
        $title = mb_substr(trim($title), 0, 255);
        if ($title === '') {
            throw new RuntimeException('Γράψτε τι χρειάζεται έγκριση.');
        }
        $id = db()->insert('ticket_approvals', [
            'tenant_id' => $tid, 'ticket_id' => $t['id'], 'to_status_id' => $toStatusId, 'title' => $title, 'approver_id' => $approverId,
            'requested_by' => $requester, 'status' => 'pending', 'comment' => $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 1000) : null, 'created_at' => now(),
        ]);
        Tickets::follow((int) $t['id'], $approverId);
        $name = (string) db()->value('SELECT name FROM users WHERE id = ?', [$approverId]);
        Tickets::event((int) $t['id'], 'approval_requested', null, null, "{$title} ({$name})", $requester);
        Notifier::send([$approverId], 'tickets', 'ticket.approval', [
            'title' => "Αίτημα έγκρισης ({$t['number']}): {$title}", 'body' => $t['subject'], 'url' => Tickets::url($t), 'icon' => 'check',
            'entity_type' => 'ticket', 'entity_id' => (int) $t['id'], 'priority' => 1,
        ], $tid);
        Audit::log('tickets.approval_requested', "Αίτημα έγκρισης στο {$t['number']}: {$title}", 'ticket', (int) $t['id']);
        return $id;
    }

    /**
     * Απόφαση του εγκρίνοντα. Επιστρέφει προειδοποίηση αν η έγκριση δόθηκε αλλά η κατάσταση δεν μπόρεσε να εφαρμοστεί.
     */
    public static function decide(array $a, bool $approve, int $uid, ?string $comment = null): ?string
    {
        if ($a['status'] !== 'pending') {
            throw new RuntimeException('Το αίτημα έχει ήδη απαντηθεί.');
        }
        if ((int) $a['approver_id'] !== $uid) {
            throw new RuntimeException('Μόνο ο εγκρίνων μπορεί να απαντήσει.');
        }
        $status = $approve ? 'approved' : 'rejected';
        db()->update('ticket_approvals', [
            'status' => $status, 'decided_at' => now(),
            'comment' => $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 1000) : $a['comment'],
        ], 'id = ?', [$a['id']]);
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$a['ticket_id']]);
        Tickets::event((int) $t['id'], $approve ? 'approval_approved' : 'approval_rejected', null, null, (string) $a['title'] . ($comment ? ' — ' . mb_substr(trim($comment), 0, 150) : ''), $uid);
        if ($a['requested_by'] && (int) $a['requested_by'] !== $uid) {
            Notifier::send([(int) $a['requested_by']], 'tickets', 'ticket.approval_decided', [
                'title' => ($approve ? 'Εγκρίθηκε' : 'Απορρίφθηκε') . " ({$t['number']}): {$a['title']}", 'body' => $comment ?: $t['subject'], 'url' => Tickets::url($t),
                'icon' => $approve ? 'check' : 'x', 'entity_type' => 'ticket', 'entity_id' => (int) $t['id'],
            ], (int) $t['tenant_id']);
        }
        Audit::log('tickets.approval_' . $status, ($approve ? 'Έγκριση' : 'Απόρριψη') . " στο {$t['number']}: {$a['title']}", 'ticket', (int) $t['id']);
        if ($approve && $a['to_status_id']) {
            try {
                Workflow::applyGranted($t, (int) $a['to_status_id'], $uid);
            } catch (RuntimeException $e) {
                return 'Η έγκριση καταγράφηκε, αλλά η κατάσταση δεν άλλαξε: ' . $e->getMessage();
            }
        }
        return null;
    }

    public static function cancel(array $a, int $uid): void
    {
        if ($a['status'] !== 'pending') {
            throw new RuntimeException('Το αίτημα έχει ήδη απαντηθεί.');
        }
        db()->update('ticket_approvals', ['status' => 'cancelled', 'decided_at' => now()], 'id = ?', [$a['id']]);
        Tickets::event((int) $a['ticket_id'], 'approval_cancelled', null, null, (string) $a['title'], $uid);
    }

    public static function register(): void
    {
        // Ελεύθερες εγκρίσεις σε εκκρεμότητα εμποδίζουν την επίλυση
        Tickets::$closeChecks[] = static function (array $t): ?string {
            $n = (int) db()->value("SELECT COUNT(*) FROM ticket_approvals WHERE ticket_id = ? AND status = 'pending' AND to_status_id IS NULL", [$t['id']]);
            return $n ? "Υπάρχουν {$n} εκκρεμείς εγκρίσεις." : null;
        };
    }
}
