<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Crypto;
use Throwable;

/**
 * Αξιολόγηση εξυπηρέτησης (CSAT): μετά την επίλυση στέλνεται το πρότυπο «csat» με σύνδεσμο αξιολόγησης
 * (αμέσως ή μετά από Χ ώρες από το cron). Μία αξιολόγηση ανά ticket· ο πελάτης μπορεί να την αλλάξει όσο ισχύει ο σύνδεσμος.
 * Η βαθμολογία αποθηκεύεται σε κλίμακα 1–5 (στην κλίμακα 2 επιλογών: 5 = ικανοποιημένος, 1 = όχι).
 */
final class Csat
{
    public const LABELS = [5 => 'Εξαιρετικά', 4 => 'Καλά', 3 => 'Μέτρια', 2 => 'Άσχημα', 1 => 'Πολύ άσχημα'];

    public static function register(): void
    {
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            if (isset($changes['status_id']) && $after['status_category'] === 'solved' && Lists::isOpenCategory((string) $before['status_category'])) {
                self::schedule($after);
            }
        };
        Cron::$tasks[] = static fn (int $tid): ?string => self::sendDue($tid);
    }

    /** Δημιουργία αξιολόγησης για ticket που επιλύθηκε (αν είναι ενεργή η λειτουργία και δεν υπάρχει ήδη) */
    public static function schedule(array $t): ?int
    {
        $tid = (int) $t['tenant_id'];
        if (Setup::get('csat_enabled', $tid) !== '1' || !$t['requester_email'] || $t['channel'] === 'internal'
            || db()->value('SELECT 1 FROM ticket_surveys WHERE ticket_id = ?', [$t['id']]) || Mailboxes::blocked((string) $t['requester_email'], $tid)) {
            return null;
        }
        $delay = (int) Setup::get('csat_delay_hours', $tid);
        $id = db()->insert('ticket_surveys', [
            'tenant_id' => $tid, 'ticket_id' => (int) $t['id'], 'token_hash' => hash('sha256', random_bytes(16)),
            'agent_id' => $t['assignee_id'] ? (int) $t['assignee_id'] : null, 'email' => (string) $t['requester_email'],
            'send_at' => date('Y-m-d H:i:s', time() + $delay * 3600), 'created_at' => now(),
        ]);
        $s = db()->first('SELECT * FROM ticket_surveys WHERE id = ?', [$id]);
        db()->update('ticket_surveys', ['token_hash' => hash('sha256', self::token($s))], 'id = ?', [$id]);
        if ($delay === 0) {
            self::send(db()->first('SELECT * FROM ticket_surveys WHERE id = ?', [$id]));
        }
        return $id;
    }

    /** Token του συνδέσμου (παράγεται από το id και την ώρα δημιουργίας με HMAC· στη βάση μένει μόνο το hash) */
    public static function token(array $s): string
    {
        return $s['id'] . '-' . substr(Crypto::mac($s['id'] . '|' . $s['created_at'] . '|' . $s['ticket_id'], 'ticket-survey'), 0, 32);
    }

    public static function find(string $token, int $tid): ?array
    {
        if (!preg_match('/^\d{1,10}-[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $s = db()->first('SELECT * FROM ticket_surveys WHERE token_hash = ? AND tenant_id = ?', [hash('sha256', $token), $tid]);
        return $s && hash_equals(self::token($s), $token) ? $s : null;
    }

    public static function expired(array $s): bool
    {
        $days = (int) Setup::get('csat_expire_days', (int) $s['tenant_id']);
        return strtotime((string) ($s['sent_at'] ?: $s['created_at'])) < time() - $days * 86400;
    }

    /** Αποστολή του email αξιολόγησης. false αν δεν στάλθηκε (θα ξαναδοκιμάσει το cron) */
    public static function send(array $s): bool
    {
        $t = db()->first('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [$s['ticket_id']]);
        if (!$t || !in_array($t['status_category'], ['solved', 'closed'], true)) {
            // ξανάνοιξε πριν σταλεί: ακυρώνεται και δημιουργείται ξανά στην επόμενη επίλυση
            db()->query('DELETE FROM ticket_surveys WHERE id = ? AND sent_at IS NULL AND answered_at IS NULL', [$s['id']]);
            return false;
        }
        $slug = (string) db()->value('SELECT slug FROM tenants WHERE id = ?', [$t['tenant_id']]);
        $link = Portal::absolute('/help/' . rawurlencode($slug) . '/survey/' . self::token($s));
        if ($link === null) {
            return false;
        }
        // Μία προσπάθεια: αν αποτύχει η αποστολή, το μήνυμα συστήματος στο ticket δείχνει το σφάλμα και ξαναστέλνεται από εκεί
        $ok = Templates::sendAuto('csat', $t, ['{survey.link}' => $link]);
        db()->update('ticket_surveys', ['sent_at' => now()], 'id = ?', [$s['id']]);
        if ($ok) {
            Tickets::asSystem(static fn () => Tickets::event((int) $t['id'], 'csat_sent'));
        }
        return $ok;
    }

    /** Cron: αξιολογήσεις που έφτασε η ώρα τους */
    public static function sendDue(int $tid): ?string
    {
        $n = 0;
        foreach (db()->all('SELECT * FROM ticket_surveys WHERE tenant_id = ? AND sent_at IS NULL AND send_at <= ? ORDER BY id LIMIT 50', [$tid, now()]) as $s) {
            try {
                $n += self::send($s) ? 1 : 0;
            } catch (Throwable $e) {
                Tickets::log($e);
            }
        }
        return $n ? "αξιολογήσεις: {$n}" : null;
    }

    /** Καταχώριση απάντησης. $score: 1–5 (κλίμακα 5) ή 1/5 (κλίμακα 2) */
    public static function answer(array $s, int $score, string $comment): void
    {
        $score = max(1, min(5, $score));
        $comment = mb_substr(trim(str_replace("\r", '', $comment)), 0, 1000);
        $first = !$s['answered_at'];
        db()->update('ticket_surveys', ['score' => $score, 'comment' => $comment !== '' ? $comment : null, 'answered_at' => now()], 'id = ?', [$s['id']]);
        db()->update('tickets', ['csat_score' => $score, 'csat_comment' => $comment !== '' ? $comment : null], 'id = ?', [$s['ticket_id']]);
        if ($first || (int) $s['score'] !== $score) {
            Tickets::asSystem(static fn () => Tickets::event((int) $s['ticket_id'], 'csat', 'csat_score', $s['score'] !== null ? (string) $s['score'] : null, (string) $score));
        }
        // αρνητική αξιολόγηση (1–2 στα 5, ή «μη ικανοποιημένος»): κανόνες αυτοματισμού
        if (($first || (int) $s['score'] !== $score) && $score <= 2 && ($t = db()->first('SELECT * FROM tickets WHERE id = ?', [$s['ticket_id']]))) {
            Tickets::boot();
            Rules::fire('csat_negative', $t);
        }
    }

    public static function label(?int $score, string $scale = '5'): string
    {
        if ($score === null) {
            return '';
        }
        return $scale === '2' ? ($score >= 4 ? 'Ικανοποιημένος' : 'Μη ικανοποιημένος') : (self::LABELS[$score] ?? (string) $score);
    }

    /** Σύνολα περιόδου: στάλθηκαν, απαντήθηκαν, ποσοστό απάντησης, μέσος όρος, % ικανοποιημένων (4–5) */
    public static function stats(int $tid, string $since, ?int $agentId = null): array
    {
        $w = 'tenant_id = ? AND sent_at >= ?' . ($agentId ? ' AND agent_id = ' . $agentId : '');
        $r = db()->first("SELECT COUNT(*) sent, SUM(answered_at IS NOT NULL) answered, AVG(score) avg_score, SUM(score >= 4) happy FROM ticket_surveys WHERE $w", [$tid, $since]);
        $sent = (int) $r['sent'];
        $answered = (int) $r['answered'];
        return [
            'sent' => $sent, 'answered' => $answered,
            'rate' => $sent ? round($answered * 100 / $sent) : null,
            'avg' => $answered ? round((float) $r['avg_score'], 1) : null,
            'csat' => $answered ? round((int) $r['happy'] * 100 / $answered) : null,
        ];
    }

    /** Πρόσφατες απαντήσεις με σχόλιο ή χαμηλή βαθμολογία (για τις ρυθμίσεις / αναφορές) */
    public static function recent(int $tid, int $limit = 10): array
    {
        return db()->all('SELECT s.score, s.comment, s.answered_at, t.id AS ticket_id, t.number, t.subject, u.name AS agent_name FROM ticket_surveys s
            JOIN tickets t ON t.id = s.ticket_id LEFT JOIN users u ON u.id = s.agent_id
            WHERE s.tenant_id = ? AND s.answered_at IS NOT NULL ORDER BY s.answered_at DESC LIMIT ' . max(1, $limit), [$tid]);
    }
}
