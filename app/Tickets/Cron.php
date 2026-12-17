<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Modules;
use App\Core\Tenant;
use Throwable;

/**
 * Εργασίες παρασκηνίου των tickets (scripts/cron.php, κάθε 1-5 λεπτά):
 * έλεγχος mailbox, προγραμματισμένες αποστολές, SLA / κλιμακώσεις, επανανάθεση, λήξη απουσιών,
 * αυτόματη επίλυση / κλείσιμο, διαγραφή παλιών (μία φορά την ημέρα).
 */
final class Cron
{
    /** @var list<callable(int): ?string> Εργασίες ανά οργανισμό από τις επόμενες φάσεις (SLA, συμβόλαια…) */
    public static array $tasks = [];

    public static function run(): array
    {
        Tickets::boot();
        $out = [];
        try {
            $polled = Mailboxes::pollDue();
            foreach ($polled as $addr => $r) {
                $out[] = is_array($r) ? "mailbox {$addr}: +{$r[0]}" . ($r[1] ? " (αγνοήθηκαν {$r[1]})" : '') : "mailbox {$addr}: σφάλμα: {$r}";
            }
        } catch (Throwable $e) {
            Tickets::log($e);
        }
        try {
            if ($n = Outbound::sendScheduled()) {
                $out[] = "προγραμματισμένα email: {$n}";
            }
        } catch (Throwable $e) {
            Tickets::log($e);
        }
        $daily = (int) db()->value("SELECT value FROM settings WHERE `key` = 'tickets_daily_at'") < time() - 86400;
        foreach (db()->all('SELECT DISTINCT t.* FROM tenants t JOIN ticket_statuses s ON s.tenant_id = t.id') as $tenant) {
            $tid = (int) $tenant['id'];
            if (!Modules::enabled('tickets', $tid)) {
                continue;
            }
            Tenant::set($tenant);
            Lists::flush();
            Hours::flush();
            try {
                $out = array_merge($out, self::forTenant($tid, $daily));
                foreach (self::$tasks as $task) {
                    if ($line = $task($tid)) {
                        $out[] = $line;
                    }
                }
            } catch (Throwable $e) {
                Tickets::log($e);
                $out[] = "οργανισμός {$tid}: σφάλμα: " . $e->getMessage();
            }
        }
        Tenant::set(null);
        if ($daily) {
            db()->query("INSERT INTO settings (`key`, value) VALUES ('tickets_daily_at', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [(string) time()]);
        }
        return $out;
    }

    private static function forTenant(int $tid, bool $daily): array
    {
        $out = [];
        // Λήξη απουσίας: ο συνεργάτης γίνεται ξανά διαθέσιμος
        db()->query("UPDATE ticket_agents SET status = 'available', away_until = NULL WHERE tenant_id = ? AND status = 'away' AND away_until IS NOT NULL AND away_until <= ?", [$tid, now()]);

        // Επανανάθεση: χωρίς πρώτη απάντηση μετά από Χ λεπτά από την ανάθεση
        foreach (db()->all("SELECT t.* FROM tickets t JOIN ticket_departments d ON d.id = t.department_id AND d.reassign_minutes > 0 AND d.assign_mode <> 'manual'
            WHERE t.tenant_id = ? AND t.deleted_at IS NULL AND t.status_category IN ('new','open') AND t.assignee_id IS NOT NULL AND t.first_responded_at IS NULL
              AND t.assigned_at < DATE_SUB(?, INTERVAL d.reassign_minutes MINUTE) LIMIT 100", [$tid, now()]) as $t) {
            $prev = (int) $t['assignee_id'];
            db()->update('tickets', ['assignee_id' => null], 'id = ?', [$t['id']]);
            $t['assignee_id'] = null;
            $new = Assign::auto($t, [$prev]);
            if (!$new) {
                db()->update('tickets', ['assignee_id' => $prev], 'id = ?', [$t['id']]);
            } else {
                Tickets::event((int) $t['id'], 'reassigned', 'assignee_id', null, 'χωρίς απάντηση', null);
            }
        }

        // Επίλυση όταν ο πελάτης δεν απαντά
        $pendingDays = (int) Setup::get('pending_autoclose_days', $tid);
        $solved = Lists::statusFor('solved');
        if ($pendingDays > 0 && $solved) {
            $n = 0;
            foreach (db()->all("SELECT * FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND status_category = 'pending' AND COALESCE(last_agent_at, updated_at, created_at) < ? LIMIT 200",
                [$tid, date('Y-m-d H:i:s', time() - $pendingDays * 86400)]) as $t) {
                try {
                    Tickets::update($t, ['status_id' => $solved], null, false, true);
                    Tickets::event((int) $t['id'], 'auto_solved', null, null, "χωρίς απάντηση πελάτη {$pendingDays} ημέρες", null);
                    $n++;
                } catch (Throwable) {
                }
            }
            if ($n) {
                $out[] = "αυτόματη επίλυση: {$n}";
            }
        }
        // Οριστικό κλείσιμο επιλυμένων
        $closeDays = (int) Setup::get('autoclose_days', $tid);
        $closed = Lists::statusFor('closed');
        if ($closeDays > 0 && $closed) {
            $n = 0;
            foreach (db()->all("SELECT * FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND status_category = 'solved' AND resolved_at < ? LIMIT 200",
                [$tid, date('Y-m-d H:i:s', time() - $closeDays * 86400)]) as $t) {
                try {
                    Tickets::update($t, ['status_id' => $closed], null, true, true);
                    $n++;
                } catch (Throwable) {
                }
            }
            if ($n) {
                $out[] = "αυτόματο κλείσιμο: {$n}";
            }
        }
        // Διατήρηση: διαγραφή πολύ παλιών κλειστών (μία φορά την ημέρα)
        $months = (int) Setup::get('retention_months', $tid);
        if ($daily && $months > 0) {
            $n = 0;
            foreach (db()->all("SELECT id, number FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND status_category = 'closed' AND closed_at < DATE_SUB(?, INTERVAL ? MONTH) LIMIT 500", [$tid, now(), $months]) as $t) {
                db()->update('tickets', ['deleted_at' => now()], 'id = ?', [$t['id']]);
                db()->query("UPDATE files SET deleted_at = ? WHERE entity_type = 'ticket' AND entity_id = ? AND deleted_at IS NULL", [now(), $t['id']]);
                $n++;
            }
            if ($n) {
                \App\Core\Audit::log('tickets.retention', "Διαγραφή {$n} κλειστών tickets παλαιότερων από {$months} μήνες", null, null, ['count' => $n], null, $tid);
                $out[] = "διατήρηση: διαγράφηκαν {$n}";
            }
        }
        // Παρουσία: καθαρισμός
        if ($daily) {
            db()->query('DELETE FROM ticket_presence WHERE seen_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        }
        return $out;
    }
}
