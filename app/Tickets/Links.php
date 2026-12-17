<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use App\Core\Auth;
use RuntimeException;

/**
 * Σχέσεις tickets (σχετικό, διπλό, μπλοκάρει), συγχώνευση και διαίρεση.
 * Γονικό/θυγατρικό και Πρόβλημα → βλάβες είναι στήλες του ticket (parent_id, problem_id).
 */
final class Links
{
    public const KINDS = ['related' => 'Σχετικό', 'duplicate' => 'Διπλό του', 'blocks' => 'Μπλοκάρει', 'blocked_by' => 'Μπλοκάρεται από'];

    public static function add(int $a, int $b, string $kind = 'related'): void
    {
        if ($a === $b || !isset(self::KINDS[$kind])) {
            return;
        }
        $tid = (int) db()->value('SELECT tenant_id FROM tickets WHERE id = ?', [$a]);
        if (!$tid || (int) db()->value('SELECT tenant_id FROM tickets WHERE id = ?', [$b]) !== $tid) {
            return;
        }
        $reverse = ['blocks' => 'blocked_by', 'blocked_by' => 'blocks'][$kind] ?? $kind;
        $uid = Auth::id() ? (int) Auth::id() : null;
        db()->query('INSERT INTO ticket_links (tenant_id, ticket_id, other_id, kind, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE kind = VALUES(kind)', [$tid, $a, $b, $kind, $uid, now()]);
        db()->query('INSERT INTO ticket_links (tenant_id, ticket_id, other_id, kind, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE kind = VALUES(kind)', [$tid, $b, $a, $reverse, $uid, now()]);
    }

    public static function remove(int $a, int $b): void
    {
        db()->query('DELETE FROM ticket_links WHERE (ticket_id = ? AND other_id = ?) OR (ticket_id = ? AND other_id = ?)', [$a, $b, $b, $a]);
    }

    /** Σχετικά tickets (μόνο όσα βλέπει ο χρήστης) */
    public static function of(int $id): array
    {
        $rows = db()->all('SELECT l.kind, t.* FROM ticket_links l JOIN tickets t ON t.id = l.other_id AND t.deleted_at IS NULL WHERE l.ticket_id = ? ORDER BY l.id', [$id]);
        return array_values(array_filter($rows, static fn ($t) => Tickets::canSee($t)));
    }

    /**
     * Συγχώνευση: τα μηνύματα, τα συνημμένα, οι ακόλουθοι και ο χρόνος του $source περνούν στο $target·
     * το $source κλείνει με παραπομπή στο $target.
     */
    public static function merge(array $source, array $target): void
    {
        if ((int) $source['id'] === (int) $target['id']) {
            throw new RuntimeException('Δεν γίνεται συγχώνευση ενός ticket με τον εαυτό του.');
        }
        if ($source['merged_into_id']) {
            throw new RuntimeException('Το ticket έχει ήδη συγχωνευθεί.');
        }
        $sid = (int) $source['id'];
        $tidT = (int) $target['id'];
        db()->query('UPDATE ticket_messages SET ticket_id = ? WHERE ticket_id = ?', [$tidT, $sid]);
        db()->query("UPDATE files SET entity_id = ? WHERE entity_type = 'ticket' AND entity_id = ?", [$tidT, $sid]);
        db()->query('INSERT IGNORE INTO ticket_followers (ticket_id, user_id, created_at) SELECT ?, user_id, created_at FROM ticket_followers WHERE ticket_id = ?', [$tidT, $sid]);
        db()->query('UPDATE ticket_time_entries SET ticket_id = ? WHERE ticket_id = ?', [$tidT, $sid]);
        db()->query('UPDATE tickets SET parent_id = ? WHERE parent_id = ?', [$tidT, $sid]);
        $cc = array_unique(array_filter(array_merge(
            array_map('trim', explode(',', (string) $target['cc_emails'])),
            array_map('trim', explode(',', (string) $source['cc_emails'])),
            $source['requester_email'] && $source['requester_email'] !== $target['requester_email'] ? [$source['requester_email']] : []
        )));
        db()->update('tickets', [
            'time_spent_min' => (int) $target['time_spent_min'] + (int) $source['time_spent_min'],
            'replies' => (int) $target['replies'] + (int) $source['replies'],
            'cc_emails' => Tickets::addrList($cc), 'last_activity_at' => now(), 'updated_at' => now(),
        ], 'id = ?', [$tidT]);
        $closed = Lists::statusFor('closed');
        db()->update('tickets', [
            'merged_into_id' => $tidT, 'status_id' => $closed, 'status_category' => 'closed', 'closed_at' => now(),
            'resolved_at' => $source['resolved_at'] ?: now(), 'time_spent_min' => 0, 'updated_at' => now(),
        ], 'id = ?', [$sid]);
        Tickets::addMessage($sid, 'system', '<p>Συγχωνεύθηκε στο ' . e($target['number']) . '.</p>', ['initial' => true]);
        Tickets::event($sid, 'merged_into', null, null, $target['number']);
        Tickets::event($tidT, 'merged_from', null, null, $source['number']);
        self::add($sid, $tidT, 'duplicate');
        Audit::log('tickets.merged', "Συγχώνευση {$source['number']} → {$target['number']}", 'ticket', $tidT, ['source' => $sid]);
    }

    /** Διαίρεση: ένα μήνυμα (και τα συνημμένα του) γίνεται νέο ticket, σχετικό με το αρχικό */
    public static function split(array $t, int $messageId, string $subject): int
    {
        $m = db()->first('SELECT * FROM ticket_messages WHERE id = ? AND ticket_id = ? AND deleted_at IS NULL', [$messageId, $t['id']]);
        if (!$m || $m['kind'] === 'system') {
            throw new RuntimeException('Το μήνυμα δεν βρέθηκε.');
        }
        $id = Tickets::create([
            'subject' => $subject !== '' ? $subject : $t['subject'], 'department_id' => $t['department_id'], 'type_id' => $t['type_id'],
            'priority_id' => $t['priority_id'], 'category_id' => $t['category_id'], 'company_id' => $t['company_id'], 'contact_id' => $t['contact_id'],
            'requester_email' => $m['from_email'] ?: $t['requester_email'], 'requester_name' => $m['from_name'] ?: $t['requester_name'],
            'channel' => $t['channel'], 'mailbox_id' => $t['mailbox_id'],
        ]);
        db()->update('ticket_messages', ['ticket_id' => $id], 'id = ?', [$messageId]);
        db()->query("UPDATE files f JOIN ticket_message_files mf ON mf.file_id = f.id SET f.entity_id = ? WHERE mf.message_id = ? AND f.entity_type = 'ticket'", [$id, $messageId]);
        self::add($id, (int) $t['id'], 'related');
        Tickets::event((int) $t['id'], 'split', null, null, (string) db()->value('SELECT number FROM tickets WHERE id = ?', [$id]));
        return $id;
    }
}
