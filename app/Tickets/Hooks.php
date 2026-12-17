<?php
declare(strict_types=1);

namespace App\Tickets;

/**
 * Σύνδεση των ενοτήτων των tickets στα σημεία επέκτασης του πυρήνα (Tickets::$onCreate, $onUpdate, $onMessage, $closeChecks, Cron::$tasks).
 * Καλείται μία φορά ανά αίτημα από το Tickets::boot().
 */
final class Hooks
{
    public static function register(): void
    {
        // Email προς τον πελάτη όταν επιλύεται
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            if (isset($changes['status_id']) && $after['status_category'] === 'solved' && Lists::isOpenCategory((string) $before['status_category'])
                && $after['requester_email'] && $after['channel'] !== 'internal' && Mailboxes::setting('solved_enabled', (int) $after['tenant_id']) === '1') {
                Templates::sendAuto('solved', $after);
            }
        };
        // Κανόνες δρομολόγησης πρώτα (αλλάζουν τμήμα/προτεραιότητα), μετά το SLA που τα χρησιμοποιεί
        Tickets::$onCreate[] = static fn (array $t) => Rules::fire('created', $t);
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            Rules::fire('updated', $after, ['changes' => $changes]);
        };
        Tickets::$onMessage[] = static function (array $t, array $m): void {
            if ($m['kind'] === 'customer') {
                // το πρώτο μήνυμα ανήκει στη δημιουργία· «νέο μήνυμα πελάτη» είναι τα επόμενα
                if ((int) db()->value("SELECT COUNT(*) FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer'", [$t['id']]) > 1) {
                    Rules::fire('customer_reply', $t, ['message' => $m]);
                }
                // κάθε εισερχόμενο email, και το πρώτο
                if (($m['via'] ?? '') === 'email') {
                    Rules::fire('email_in', $t, ['message' => $m]);
                }
            } elseif ($m['kind'] === 'reply' && ($m['via'] ?? '') !== 'rule') {
                Rules::fire('agent_reply', $t, ['message' => $m]);
            }
        };
        Automation::register();
        Sla::register();
        // Φάση 4: πρόσθετα πεδία, ροές, εγκρίσεις, checklist, μπλοκαρίσματα
        Fields::register();
        Workflow::register();
        Approvals::register();
        Checklist::register();
        // Φάση 5: συμβόλαια (λήξη, αλλαγή πελάτη)
        Contracts::register();
        Ai::register();
        // Φάση 7: αξιολογήσεις μετά την επίλυση
        Csat::register();
        Tickets::$closeChecks[] = static function (array $t): ?string {
            if (Setup::get('block_close_blocked', (int) $t['tenant_id']) !== '1') {
                return null;
            }
            $n = db()->value("SELECT GROUP_CONCAT(o.number SEPARATOR ', ') FROM ticket_links l JOIN tickets o ON o.id = l.other_id AND o.deleted_at IS NULL
                WHERE l.ticket_id = ? AND l.kind = 'blocked_by' AND o.status_category IN ('new','open','pending')", [$t['id']]);
            return $n ? "Μπλοκάρεται από ανοιχτά tickets: {$n}." : null;
        };
        foreach (self::$extra as $fn) {
            $fn();
        }
    }

    /** @var list<callable(): void> Καταχωρίσεις των επόμενων φάσεων (SLA, κανόνες, πεδία, συμβόλαια, AI) */
    public static array $extra = [];
}
