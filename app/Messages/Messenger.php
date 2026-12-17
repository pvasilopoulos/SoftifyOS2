<?php
declare(strict_types=1);

namespace App\Messages;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Tenant;
use App\Files\Files;
use RuntimeException;

/**
 * Μηνύματα μεταξύ χρηστών του ίδιου οργανισμού: προσωπικά (dm), ομαδικές συνομιλίες (group) και κανάλια (channel).
 *
 * Κάθε ανάγνωση και εγγραφή περνά από το member(): ο χρήστης βλέπει μόνο συνομιλίες όπου είναι μέλος,
 * μέσα στον τρέχοντα οργανισμό. Τα κείμενα των μηνυμάτων δεν γράφονται ποτέ στην καταγραφή ενεργειών.
 */
final class Messenger
{
    public const MAX_BODY = 4000;
    public const MAX_FILES = 5;
    public const PAGE = 50;
    public const ONLINE_SECONDS = 70;
    public const TYPING_SECONDS = 6;
    public const STATUSES = ['auto' => 'Αυτόματα', 'busy' => 'Απασχολημένος', 'away' => 'Εκτός'];
    /** Αντιδράσεις: σταθερή λίστα, ώστε να μην αποθηκεύεται αυθαίρετο κείμενο */
    public const EMOJIS = ['👍', '❤️', '😂', '🎉', '😮', '😢', '🙏', '👀', '✅', '🔥', '💯', '👏'];
    public const TYPES = ['dm' => 'Προσωπικό', 'group' => 'Ομαδική συνομιλία', 'channel' => 'Κανάλι'];

    public static function tid(): int
    {
        $t = Tenant::id();
        if (!$t) {
            throw new RuntimeException('Επιλέξτε οργανισμό για να χρησιμοποιήσετε τα μηνύματα.');
        }
        return (int) $t;
    }

    public static function uid(): int
    {
        return (int) Auth::id();
    }

    public static function isAdmin(): bool
    {
        return can('org.messages.admin') || Gate::isSuper(self::uid());
    }

    // ------------------------------------------------------------------ άτομα και παρουσία

    /** Ενεργά μέλη του οργανισμού (για επιλογή παραληπτών) */
    public static function people(): array
    {
        $rows = db()->all(
            "SELECT u.id, u.name, u.email, u.job_title, p.status, p.last_seen
             FROM tenant_users tu JOIN users u ON u.id = tu.user_id
             LEFT JOIN msg_presence p ON p.tenant_id = tu.tenant_id AND p.user_id = u.id
             WHERE tu.tenant_id = ? AND u.status = 'active' AND u.deleted_at IS NULL
             ORDER BY u.name",
            [self::tid()]
        );
        return array_map(static fn ($u) => self::person($u), $rows);
    }

    public static function person(array $u): array
    {
        return [
            'id'       => (int) $u['id'],
            'name'     => (string) $u['name'],
            'title'    => (string) ($u['job_title'] ?? ''),
            'initials' => initials((string) $u['name']),
            'color'    => avatar_color((string) ($u['email'] ?? $u['name'])),
            'presence' => self::presenceOf($u['status'] ?? null, $u['last_seen'] ?? null),
        ];
    }

    /** online | busy | away | offline */
    public static function presenceOf(?string $status, ?string $lastSeen): string
    {
        $online = $lastSeen && (time() - strtotime($lastSeen)) <= self::ONLINE_SECONDS;
        if (!$online) {
            return 'offline';
        }
        return in_array($status, ['busy', 'away'], true) ? $status : 'online';
    }

    private static function isMemberOfTenant(int $userId): bool
    {
        return (bool) db()->value(
            "SELECT 1 FROM tenant_users tu JOIN users u ON u.id = tu.user_id
             WHERE tu.tenant_id = ? AND tu.user_id = ? AND u.status = 'active' AND u.deleted_at IS NULL",
            [self::tid(), $userId]
        );
    }

    /** Σημειώνει ότι ο χρήστης είναι συνδεδεμένος (σε κάθε polling) */
    public static function touch(): void
    {
        db()->query(
            'INSERT INTO msg_presence (tenant_id, user_id, last_seen) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)',
            [self::tid(), self::uid(), now()]
        );
    }

    public static function setStatus(string $status): string
    {
        if (!isset(self::STATUSES[$status])) {
            throw new RuntimeException('Άγνωστη κατάσταση.');
        }
        db()->query(
            'INSERT INTO msg_presence (tenant_id, user_id, status, last_seen) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), last_seen = VALUES(last_seen)',
            [self::tid(), self::uid(), $status, now()]
        );
        return $status;
    }

    public static function myStatus(): string
    {
        return (string) (db()->value('SELECT status FROM msg_presence WHERE tenant_id = ? AND user_id = ?', [self::tid(), self::uid()]) ?: 'auto');
    }

    public static function typing(int $channelId): void
    {
        self::member($channelId);
        db()->query(
            'INSERT INTO msg_presence (tenant_id, user_id, last_seen, typing_channel, typing_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen), typing_channel = VALUES(typing_channel), typing_at = VALUES(typing_at)',
            [self::tid(), self::uid(), now(), $channelId, now()]
        );
    }

    // ------------------------------------------------------------------ συνομιλίες

    /** Η συνομιλία με τη συμμετοχή του χρήστη· αλλιώς σφάλμα (ίδιο μήνυμα για «δεν υπάρχει» και «δεν είστε μέλος») */
    public static function member(int $channelId, bool $allowArchived = true): array
    {
        $row = db()->first(
            'SELECT c.*, m.role AS my_role, m.last_read_id, m.muted FROM msg_channels c
             JOIN msg_members m ON m.channel_id = c.id AND m.user_id = ?
             WHERE c.id = ? AND c.tenant_id = ?',
            [self::uid(), $channelId, self::tid()]
        );
        if (!$row) {
            throw new RuntimeException('Η συνομιλία δεν βρέθηκε ή δεν είστε μέλος.');
        }
        if (!$allowArchived && $row['archived_at']) {
            throw new RuntimeException('Η συνομιλία έχει αρχειοθετηθεί.');
        }
        return $row;
    }

    /** Ο χρήστης διαχειρίζεται τη συνομιλία: δημιουργός (owner) ή διαχειριστής καναλιών */
    public static function canManage(array $ch): bool
    {
        return $ch['type'] !== 'dm' && (($ch['my_role'] ?? '') === 'owner' || self::isAdmin());
    }

    /** Οι συνομιλίες του χρήστη με αδιάβαστα και τελευταίο μήνυμα */
    public static function channels(): array
    {
        $uid = self::uid();
        $rows = db()->all(
            "SELECT c.id, c.type, c.name, c.topic, c.is_private, c.last_message_at, c.archived_at, c.created_at, m.muted, m.last_read_id, m.role AS my_role,
                    (SELECT COUNT(*) FROM msg_messages x WHERE x.channel_id = c.id AND x.id > m.last_read_id AND x.deleted_at IS NULL
                        AND x.kind = 'text' AND (x.user_id IS NULL OR x.user_id <> ?)) AS unread,
                    (SELECT COUNT(*) FROM msg_members y WHERE y.channel_id = c.id) AS members
             FROM msg_channels c JOIN msg_members m ON m.channel_id = c.id AND m.user_id = ?
             WHERE c.tenant_id = ?
             ORDER BY COALESCE(c.last_message_at, c.created_at) DESC",
            [$uid, $uid, self::tid()]
        );
        if (!$rows) {
            return [];
        }
        $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
        // Ο άλλος συμμετέχων στα προσωπικά
        $others = [];
        foreach (db()->all(
            'SELECT m.channel_id, u.id, u.name, u.email, u.job_title, p.status, p.last_seen FROM msg_members m
             JOIN msg_channels c ON c.id = m.channel_id AND c.type = \'dm\'
             JOIN users u ON u.id = m.user_id
             LEFT JOIN msg_presence p ON p.tenant_id = c.tenant_id AND p.user_id = u.id
             WHERE m.channel_id IN (' . Database::in($ids) . ') AND m.user_id <> ?',
            [...$ids, $uid]
        ) as $o) {
            $others[(int) $o['channel_id']] = self::person($o);
        }
        // Τελευταίο μήνυμα κάθε συνομιλίας
        $last = [];
        foreach (db()->all(
            'SELECT x.channel_id, x.body, x.kind, x.deleted_at, x.user_id, u.name FROM msg_messages x
             LEFT JOIN users u ON u.id = x.user_id
             WHERE x.id IN (SELECT MAX(id) FROM msg_messages WHERE channel_id IN (' . Database::in($ids) . ') GROUP BY channel_id)',
            $ids
        ) as $l) {
            $text = $l['deleted_at'] ? 'Το μήνυμα διαγράφηκε' : self::plain((string) $l['body']);
            $who = (int) $l['user_id'] === $uid ? 'Εσείς' : explode(' ', (string) $l['name'])[0];
            $last[(int) $l['channel_id']] = mb_strimwidth(($l['kind'] === 'text' && $l['user_id'] ? $who . ': ' : '') . ($text !== '' ? $text : '📎 Συνημμένο'), 0, 90, '…');
        }
        return array_map(static function ($r) use ($others, $last) {
            $id = (int) $r['id'];
            $other = $others[$id] ?? null;
            return [
                'id'        => $id,
                'type'      => $r['type'],
                'name'      => $r['type'] === 'dm' ? ($other['name'] ?? 'Χρήστης') : (string) $r['name'],
                'topic'     => (string) ($r['topic'] ?? ''),
                'private'   => (bool) $r['is_private'],
                'archived'  => (bool) $r['archived_at'],
                'muted'     => (bool) $r['muted'],
                'unread'    => (int) $r['unread'],
                'members'   => (int) $r['members'],
                'other'     => $other,
                'last'      => $last[$id] ?? '',
                'last_at'   => $r['last_message_at'] ?: $r['created_at'],
                'owner'     => $r['my_role'] === 'owner',
            ];
        }, $rows);
    }

    /** Δημόσια κανάλια του οργανισμού όπου ο χρήστης δεν είναι μέλος */
    public static function browse(): array
    {
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'topic' => (string) $r['topic'], 'members' => (int) $r['members']], db()->all(
            "SELECT c.id, c.name, c.topic, (SELECT COUNT(*) FROM msg_members y WHERE y.channel_id = c.id) AS members
             FROM msg_channels c
             WHERE c.tenant_id = ? AND c.type = 'channel' AND c.is_private = 0 AND c.archived_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM msg_members m WHERE m.channel_id = c.id AND m.user_id = ?)
             ORDER BY c.name",
            [self::tid(), self::uid()]
        ));
    }

    /** Ανοίγει (ή δημιουργεί) την προσωπική συνομιλία με έναν συνάδελφο */
    public static function openDm(int $otherId): int
    {
        $uid = self::uid();
        if ($otherId === $uid) {
            throw new RuntimeException('Επιλέξτε άλλον χρήστη.');
        }
        if (!self::isMemberOfTenant($otherId)) {
            throw new RuntimeException('Ο χρήστης δεν βρέθηκε στον οργανισμό.');
        }
        $key = min($uid, $otherId) . ':' . max($uid, $otherId);
        $id = (int) db()->value('SELECT id FROM msg_channels WHERE tenant_id = ? AND dm_key = ?', [self::tid(), $key]);
        if ($id) {
            // Αν κάποιος είχε αφαιρεθεί (π.χ. ξαναμπήκε στον οργανισμό), επανέρχεται
            foreach ([$uid, $otherId] as $u) {
                db()->query('INSERT IGNORE INTO msg_members (channel_id, user_id, joined_at) VALUES (?, ?, ?)', [$id, $u, now()]);
            }
            return $id;
        }
        return db()->transaction(function () use ($key, $uid, $otherId) {
            $id = db()->insert('msg_channels', ['tenant_id' => self::tid(), 'type' => 'dm', 'dm_key' => $key, 'is_private' => 1, 'created_by' => $uid, 'created_at' => now()]);
            foreach ([$uid, $otherId] as $u) {
                db()->insert('msg_members', ['channel_id' => $id, 'user_id' => $u, 'role' => 'member', 'joined_at' => now()]);
            }
            return $id;
        });
    }

    /**
     * Νέα ομαδική συνομιλία ή κανάλι. Κανάλια δημιουργεί μόνο ο διαχειριστής καναλιών.
     * @param int[] $memberIds
     */
    public static function create(string $type, string $name, string $topic, bool $private, array $memberIds): int
    {
        if (!in_array($type, ['group', 'channel'], true)) {
            throw new RuntimeException('Άγνωστος τύπος συνομιλίας.');
        }
        if ($type === 'channel' && !self::isAdmin()) {
            throw new RuntimeException('Κανάλια δημιουργεί μόνο ο διαχειριστής καναλιών.');
        }
        $name = self::cleanName($name);
        if ($type === 'channel' && $name === '') {
            throw new RuntimeException('Δώστε όνομα στο κανάλι.');
        }
        $uid = self::uid();
        $members = array_values(array_unique(array_filter(array_map('intval', $memberIds), fn ($m) => $m > 0 && $m !== $uid && self::isMemberOfTenant($m))));
        if ($type === 'group' && count($members) < 1) {
            throw new RuntimeException('Επιλέξτε τουλάχιστον ένα μέλος.');
        }
        if (count($members) > 200) {
            throw new RuntimeException('Πολλά μέλη (μέγιστο 200).');
        }
        if ($type === 'channel' && db()->value("SELECT 1 FROM msg_channels WHERE tenant_id = ? AND type = 'channel' AND name = ? AND archived_at IS NULL", [self::tid(), $name])) {
            throw new RuntimeException('Υπάρχει ήδη κανάλι με αυτό το όνομα.');
        }
        $id = db()->transaction(function () use ($type, $name, $topic, $private, $members, $uid) {
            $id = db()->insert('msg_channels', [
                'tenant_id'  => self::tid(),
                'type'       => $type,
                'name'       => $name !== '' ? $name : null,
                'topic'      => mb_substr(trim($topic), 0, 250) ?: null,
                'is_private' => $type === 'group' || $private ? 1 : 0,
                'created_by' => $uid,
                'created_at' => now(),
            ]);
            db()->insert('msg_members', ['channel_id' => $id, 'user_id' => $uid, 'role' => 'owner', 'joined_at' => now()]);
            foreach ($members as $m) {
                db()->insert('msg_members', ['channel_id' => $id, 'user_id' => $m, 'role' => 'member', 'joined_at' => now()]);
            }
            return $id;
        });
        self::system($id, ($type === 'channel' ? 'Δημιουργήθηκε το κανάλι' : 'Δημιουργήθηκε η συνομιλία') . ' από ' . self::nameOf($uid) . '.');
        Audit::log('messages.create', ($type === 'channel' ? 'Νέο κανάλι' : 'Νέα ομαδική συνομιλία') . ($name !== '' ? ' «' . $name . '»' : ''), 'msg_channel', $id, ['members' => count($members) + 1, 'private' => $type === 'group' || $private]);
        return $id;
    }

    public static function update(int $channelId, array $in): void
    {
        $ch = self::member($channelId, false);
        if (!self::canManage($ch)) {
            throw new RuntimeException('Δεν μπορείτε να αλλάξετε αυτή τη συνομιλία.');
        }
        $data = [];
        if (array_key_exists('name', $in)) {
            $name = self::cleanName((string) $in['name']);
            if ($ch['type'] === 'channel' && $name === '') {
                throw new RuntimeException('Δώστε όνομα στο κανάλι.');
            }
            $data['name'] = $name !== '' ? $name : null;
        }
        if (array_key_exists('topic', $in)) {
            $data['topic'] = mb_substr(trim((string) $in['topic']), 0, 250) ?: null;
        }
        if (array_key_exists('private', $in) && $ch['type'] === 'channel') {
            $data['is_private'] = !empty($in['private']) ? 1 : 0;
        }
        if (!$data) {
            return;
        }
        $changes = Audit::diff(['name' => $ch['name'], 'topic' => $ch['topic'], 'is_private' => $ch['is_private']], $data + ['name' => $ch['name'], 'topic' => $ch['topic'], 'is_private' => $ch['is_private']], array_keys($data));
        db()->update('msg_channels', $data + ['updated_at' => now()], 'id = ?', [$channelId]);
        if (isset($changes['name'])) {
            self::system($channelId, self::nameOf(self::uid()) . ' άλλαξε το όνομα σε «' . ($data['name'] ?? '') . '».');
        }
        if (isset($changes['topic'])) {
            self::system($channelId, self::nameOf(self::uid()) . ' άλλαξε το θέμα.');
        }
        if ($changes) {
            Audit::log('messages.update', 'Αλλαγή συνομιλίας', 'msg_channel', $channelId, ['changes' => $changes]);
        }
    }

    public static function members(int $channelId): array
    {
        $ch = self::member($channelId);
        return array_map(static fn ($r) => self::person($r) + ['role' => $r['role'], 'last_read_id' => (int) $r['last_read_id']], db()->all(
            'SELECT u.id, u.name, u.email, u.job_title, m.role, m.last_read_id, p.status, p.last_seen FROM msg_members m
             JOIN users u ON u.id = m.user_id
             LEFT JOIN msg_presence p ON p.tenant_id = ? AND p.user_id = u.id
             WHERE m.channel_id = ? ORDER BY m.role = \'owner\' DESC, u.name',
            [$ch['tenant_id'], $channelId]
        ));
    }

    /** @param int[] $userIds */
    public static function addMembers(int $channelId, array $userIds): int
    {
        $ch = self::member($channelId, false);
        if (!self::canManage($ch)) {
            throw new RuntimeException('Δεν μπορείτε να προσθέσετε μέλη σε αυτή τη συνομιλία.');
        }
        $added = [];
        foreach (array_unique(array_map('intval', $userIds)) as $u) {
            if ($u > 0 && self::isMemberOfTenant($u)) {
                $ok = db()->query('INSERT IGNORE INTO msg_members (channel_id, user_id, role, joined_at) VALUES (?, ?, \'member\', ?)', [$channelId, $u, now()])->rowCount();
                if ($ok) {
                    $added[] = $u;
                }
            }
        }
        if ($added) {
            self::system($channelId, self::nameOf(self::uid()) . ' πρόσθεσε: ' . implode(', ', array_map([self::class, 'nameOf'], $added)) . '.');
            Audit::log('messages.members', 'Προσθήκη μελών σε συνομιλία', 'msg_channel', $channelId, ['added' => array_map([self::class, 'nameOf'], $added)]);
        }
        return count($added);
    }

    /** Αφαίρεση μέλους (διαχείριση) ή αποχώρηση (ο ίδιος ο χρήστης) */
    public static function removeMember(int $channelId, int $userId): void
    {
        $ch = self::member($channelId);
        $self = $userId === self::uid();
        if ($ch['type'] === 'dm') {
            throw new RuntimeException('Από προσωπική συνομιλία δεν γίνεται αποχώρηση.');
        }
        if (!$self && !self::canManage($ch)) {
            throw new RuntimeException('Δεν μπορείτε να αφαιρέσετε μέλη.');
        }
        $target = db()->first('SELECT role FROM msg_members WHERE channel_id = ? AND user_id = ?', [$channelId, $userId]);
        if (!$target) {
            return;
        }
        db()->delete('msg_members', 'channel_id = ? AND user_id = ?', [$channelId, $userId]);
        // Αν έφυγε ο τελευταίος ιδιοκτήτης, την ευθύνη παίρνει το παλαιότερο μέλος
        if ($target['role'] === 'owner' && !db()->value("SELECT 1 FROM msg_members WHERE channel_id = ? AND role = 'owner'", [$channelId])) {
            db()->query("UPDATE msg_members SET role = 'owner' WHERE channel_id = ? ORDER BY joined_at LIMIT 1", [$channelId]);
        }
        self::system($channelId, $self ? self::nameOf($userId) . ' αποχώρησε.' : self::nameOf(self::uid()) . ' αφαίρεσε τον/την ' . self::nameOf($userId) . '.');
        Audit::log('messages.members', $self ? 'Αποχώρηση από συνομιλία' : 'Αφαίρεση μέλους από συνομιλία', 'msg_channel', $channelId, ['removed' => self::nameOf($userId)]);
    }

    /** Είσοδος σε δημόσιο κανάλι */
    public static function join(int $channelId): void
    {
        $ok = db()->value("SELECT 1 FROM msg_channels WHERE id = ? AND tenant_id = ? AND type = 'channel' AND is_private = 0 AND archived_at IS NULL", [$channelId, self::tid()]);
        if (!$ok) {
            throw new RuntimeException('Το κανάλι δεν βρέθηκε ή είναι ιδιωτικό.');
        }
        if (db()->query("INSERT IGNORE INTO msg_members (channel_id, user_id, role, joined_at) VALUES (?, ?, 'member', ?)", [$channelId, self::uid(), now()])->rowCount()) {
            self::system($channelId, self::nameOf(self::uid()) . ' μπήκε στο κανάλι.');
        }
    }

    public static function archive(int $channelId, bool $archive): void
    {
        $ch = self::member($channelId);
        if (!self::canManage($ch)) {
            throw new RuntimeException('Δεν μπορείτε να αρχειοθετήσετε αυτή τη συνομιλία.');
        }
        db()->update('msg_channels', ['archived_at' => $archive ? now() : null, 'updated_at' => now()], 'id = ?', [$channelId]);
        self::system($channelId, self::nameOf(self::uid()) . ($archive ? ' αρχειοθέτησε τη συνομιλία.' : ' επανέφερε τη συνομιλία.'));
        Audit::log($archive ? 'messages.archive' : 'messages.unarchive', ($archive ? 'Αρχειοθέτηση' : 'Επαναφορά') . ' συνομιλίας', 'msg_channel', $channelId);
    }

    public static function mute(int $channelId, bool $muted): void
    {
        self::member($channelId);
        db()->update('msg_members', ['muted' => $muted ? 1 : 0], 'channel_id = ? AND user_id = ?', [$channelId, self::uid()]);
    }

    public static function markRead(int $channelId, int $messageId): void
    {
        db()->query(
            'UPDATE msg_members SET last_read_id = ? WHERE channel_id = ? AND user_id = ? AND last_read_id < ?',
            [$messageId, $channelId, self::uid(), $messageId]
        );
    }

    // ------------------------------------------------------------------ μηνύματα

    /** Μηνύματα με σειρά αποστολής: τα τελευταία PAGE, ή τα παλαιότερα πριν από ένα id */
    public static function messages(int $channelId, ?int $before = null): array
    {
        self::member($channelId);
        $rows = db()->all(
            'SELECT * FROM (SELECT * FROM msg_messages WHERE channel_id = ?' . ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT ' . (self::PAGE + 1) . ') t ORDER BY id',
            $before ? [$channelId, $before] : [$channelId]
        );
        $more = count($rows) > self::PAGE;
        if ($more) {
            array_shift($rows);
        }
        return ['messages' => self::present($rows), 'more' => $more];
    }

    /** Νέα (id > after) και αλλαγμένα (updated_at > since) μηνύματα για το polling */
    public static function changes(int $channelId, int $after, ?string $since): array
    {
        $rows = db()->all('SELECT * FROM msg_messages WHERE channel_id = ? AND id > ? ORDER BY id LIMIT 200', [$channelId, $after]);
        if ($since !== null && $after > 0) {
            $rows = array_merge(db()->all(
                'SELECT * FROM msg_messages WHERE channel_id = ? AND id <= ? AND updated_at > ? ORDER BY id LIMIT 200',
                [$channelId, $after, $since]
            ), $rows);
        }
        return self::present($rows);
    }

    public static function pinned(int $channelId): array
    {
        self::member($channelId);
        return self::present(db()->all('SELECT * FROM msg_messages WHERE channel_id = ? AND pinned_at IS NOT NULL AND deleted_at IS NULL ORDER BY pinned_at DESC LIMIT 50', [$channelId]));
    }

    public static function files(int $channelId): array
    {
        self::member($channelId);
        return array_map([self::class, 'attachment'], db()->all(
            'SELECT a.*, m.user_id, m.created_at AS sent_at FROM msg_attachments a JOIN msg_messages m ON m.id = a.message_id
             WHERE m.channel_id = ? AND m.deleted_at IS NULL ORDER BY a.id DESC LIMIT 100',
            [$channelId]
        ));
    }

    /**
     * Αποστολή. $uploads: ο πίνακας $_FILES['files'] (πολλαπλά αρχεία).
     */
    public static function send(int $channelId, string $body, array $uploads = []): array
    {
        $ch = self::member($channelId, false);
        $body = self::cleanBody($body);
        $files = self::normalizeUploads($uploads);
        if ($body === '' && !$files) {
            throw new RuntimeException('Γράψτε μήνυμα ή επισυνάψτε αρχείο.');
        }
        if (count($files) > self::MAX_FILES) {
            throw new RuntimeException('Έως ' . self::MAX_FILES . ' αρχεία ανά μήνυμα.');
        }
        // Πρώτα αποθηκεύονται τα αρχεία: αν κάποιο απορριφθεί, δεν στέλνεται τίποτα
        $stored = array_map([Files::class, 'storeUpload'], $files);
        $now = now();
        $id = db()->insert('msg_messages', [
            'tenant_id' => (int) $ch['tenant_id'], 'channel_id' => $channelId, 'user_id' => self::uid(),
            'body' => $body, 'kind' => 'text', 'created_at' => $now, 'updated_at' => self::nowMs(),
        ]);
        foreach ($stored as $s) {
            db()->insert('msg_attachments', ['tenant_id' => (int) $ch['tenant_id'], 'message_id' => $id, 'created_at' => $now] + $s);
        }
        db()->update('msg_channels', ['last_message_at' => $now], 'id = ?', [$channelId]);
        self::markRead($channelId, $id);
        db()->query('UPDATE msg_presence SET typing_channel = NULL WHERE tenant_id = ? AND user_id = ?', [self::tid(), self::uid()]);
        return self::present([db()->first('SELECT * FROM msg_messages WHERE id = ?', [$id])])[0];
    }

    public static function edit(int $messageId, string $body): void
    {
        $m = self::message($messageId);
        if ((int) $m['user_id'] !== self::uid() || $m['kind'] !== 'text') {
            throw new RuntimeException('Μπορείτε να επεξεργαστείτε μόνο δικά σας μηνύματα.');
        }
        $body = self::cleanBody($body);
        if ($body === '' && !db()->value('SELECT 1 FROM msg_attachments WHERE message_id = ?', [$messageId])) {
            throw new RuntimeException('Το μήνυμα δεν μπορεί να είναι κενό.');
        }
        if ($body !== $m['body']) {
            db()->update('msg_messages', ['body' => $body, 'edited_at' => now(), 'updated_at' => self::nowMs()], 'id = ?', [$messageId]);
        }
    }

    public static function delete(int $messageId): void
    {
        $m = self::message($messageId);
        $own = (int) $m['user_id'] === self::uid();
        if (!$own && !self::canManage($m['_channel'])) {
            throw new RuntimeException('Μπορείτε να διαγράψετε μόνο δικά σας μηνύματα.');
        }
        if ($m['kind'] !== 'text') {
            throw new RuntimeException('Τα μηνύματα συστήματος δεν διαγράφονται.');
        }
        db()->update('msg_messages', ['body' => '', 'deleted_at' => now(), 'deleted_by' => self::uid(), 'pinned_at' => null, 'updated_at' => self::nowMs()], 'id = ?', [$messageId]);
        db()->delete('msg_reactions', 'message_id = ?', [$messageId]);
        // Τα αρχεία δεν σερβίρονται πλέον (μένουν στον δίσκο)
        db()->delete('msg_attachments', 'message_id = ?', [$messageId]);
        if (!$own) {
            Audit::log('messages.delete', 'Διαγραφή μηνύματος άλλου χρήστη', 'msg_channel', (int) $m['channel_id'], ['author' => self::nameOf((int) $m['user_id']), 'message_id' => $messageId]);
        }
    }

    public static function react(int $messageId, string $emoji): void
    {
        $m = self::message($messageId);
        if (!in_array($emoji, self::EMOJIS, true)) {
            throw new RuntimeException('Μη διαθέσιμη αντίδραση.');
        }
        if ($m['deleted_at']) {
            throw new RuntimeException('Το μήνυμα διαγράφηκε.');
        }
        $removed = db()->query('DELETE FROM msg_reactions WHERE message_id = ? AND user_id = ? AND emoji = ?', [$messageId, self::uid(), $emoji])->rowCount();
        if (!$removed) {
            db()->insert('msg_reactions', ['message_id' => $messageId, 'user_id' => self::uid(), 'emoji' => $emoji, 'created_at' => now()]);
        }
        db()->update('msg_messages', ['updated_at' => self::nowMs()], 'id = ?', [$messageId]);
    }

    public static function pin(int $messageId): bool
    {
        $m = self::message($messageId);
        if ($m['deleted_at'] || $m['kind'] !== 'text') {
            throw new RuntimeException('Το μήνυμα δεν μπορεί να καρφιτσωθεί.');
        }
        $pin = $m['pinned_at'] === null;
        db()->update('msg_messages', ['pinned_at' => $pin ? now() : null, 'pinned_by' => $pin ? self::uid() : null, 'updated_at' => self::nowMs()], 'id = ?', [$messageId]);
        return $pin;
    }

    /** Συνημμένο για λήψη, μόνο για μέλη της συνομιλίας */
    public static function attachmentFor(int $id): array
    {
        $a = db()->first('SELECT a.*, m.channel_id FROM msg_attachments a JOIN msg_messages m ON m.id = a.message_id WHERE a.id = ? AND a.tenant_id = ? AND m.deleted_at IS NULL', [$id, self::tid()]);
        if (!$a) {
            throw new RuntimeException('Το αρχείο δεν βρέθηκε.');
        }
        self::member((int) $a['channel_id']);
        return $a;
    }

    // ------------------------------------------------------------------ polling

    /**
     * Μία κλήση κάθε λίγα δευτερόλεπτα από τη σελίδα μηνυμάτων: συνομιλίες, νέα/αλλαγμένα μηνύματα της ανοιχτής,
     * ποιος γράφει, ως πού έχει διαβάσει ο καθένας και η παρουσία.
     */
    public static function poll(?int $channelId, int $after, ?string $since, bool $read): array
    {
        self::touch();
        $out = ['now' => self::nowMs(), 'channels' => self::channels()];
        if ($channelId) {
            $ch = self::member($channelId);
            $out['messages'] = self::changes($channelId, $after, $since);
            $max = (int) db()->value('SELECT MAX(id) FROM msg_messages WHERE channel_id = ?', [$channelId]);
            if ($read && $max) {
                self::markRead($channelId, $max);
                foreach ($out['channels'] as &$c) {
                    if ($c['id'] === $channelId) {
                        $c['unread'] = 0;
                    }
                }
                unset($c);
            }
            $out['typing'] = array_map(static fn ($r) => explode(' ', (string) $r['name'])[0], db()->all(
                'SELECT u.name FROM msg_presence p JOIN users u ON u.id = p.user_id
                 JOIN msg_members m ON m.channel_id = p.typing_channel AND m.user_id = p.user_id
                 WHERE p.tenant_id = ? AND p.typing_channel = ? AND p.user_id <> ? AND p.typing_at >= ?',
                [$ch['tenant_id'], $channelId, self::uid(), date('Y-m-d H:i:s', time() - self::TYPING_SECONDS)]
            ));
            $out['reads'] = array_map(static fn ($r) => ['id' => (int) $r['user_id'], 'last_read_id' => (int) $r['last_read_id']], db()->all(
                'SELECT user_id, last_read_id FROM msg_members WHERE channel_id = ? AND user_id <> ?',
                [$channelId, self::uid()]
            ));
            $out['presence'] = array_map(static fn ($r) => ['id' => (int) $r['user_id'], 'presence' => self::presenceOf($r['status'], $r['last_seen'])], db()->all(
                'SELECT m.user_id, p.status, p.last_seen FROM msg_members m LEFT JOIN msg_presence p ON p.tenant_id = ? AND p.user_id = m.user_id WHERE m.channel_id = ?',
                [$ch['tenant_id'], $channelId]
            ));
        }
        return $out;
    }

    /**
     * Για το σήμα αδιάβαστων σε όλες τις σελίδες: σύνολο (εκτός σιγασμένων) και τα νεότερα αδιάβαστα μηνύματα
     * μετά το $after, για ειδοποίηση browser. Δεν επιστρέφει κείμενο από σιγασμένες συνομιλίες.
     */
    public static function unread(int $after): array
    {
        self::touch();
        $uid = self::uid();
        $total = (int) db()->value(
            "SELECT COUNT(*) FROM msg_messages x JOIN msg_members m ON m.channel_id = x.channel_id AND m.user_id = ? AND m.muted = 0
             JOIN msg_channels c ON c.id = x.channel_id AND c.tenant_id = ? AND c.archived_at IS NULL
             WHERE x.id > m.last_read_id AND x.deleted_at IS NULL AND x.kind = 'text' AND x.user_id <> ?",
            [$uid, self::tid(), $uid]
        );
        $latest = db()->all(
            "SELECT x.id, x.channel_id, x.body, c.type, c.name AS channel_name, u.name FROM msg_messages x
             JOIN msg_members m ON m.channel_id = x.channel_id AND m.user_id = ? AND m.muted = 0
             JOIN msg_channels c ON c.id = x.channel_id AND c.tenant_id = ? AND c.archived_at IS NULL
             JOIN users u ON u.id = x.user_id
             WHERE x.id > m.last_read_id AND x.id > ? AND x.deleted_at IS NULL AND x.kind = 'text' AND x.user_id <> ?
             ORDER BY x.id DESC LIMIT 3",
            [$uid, self::tid(), $after, $uid]
        );
        return [
            'total'  => $total,
            'max_id' => (int) db()->value('SELECT COALESCE(MAX(id), 0) FROM msg_messages WHERE tenant_id = ?', [self::tid()]),
            'latest' => array_map(static fn ($r) => [
                'id'      => (int) $r['id'],
                'channel' => (int) $r['channel_id'],
                'title'   => $r['type'] === 'dm' ? (string) $r['name'] : ($r['channel_name'] ?: 'Ομαδική συνομιλία') . ' · ' . explode(' ', (string) $r['name'])[0],
                'text'    => mb_strimwidth(self::plain((string) $r['body']) ?: '📎 Συνημμένο', 0, 120, '…'),
            ], $latest),
        ];
    }

    // ------------------------------------------------------------------ βοηθητικά

    /** Μήνυμα σε συνομιλία όπου ο χρήστης είναι μέλος (με τα στοιχεία της στο _channel) */
    private static function message(int $id): array
    {
        $m = db()->first('SELECT * FROM msg_messages WHERE id = ? AND tenant_id = ?', [$id, self::tid()]);
        if (!$m) {
            throw new RuntimeException('Το μήνυμα δεν βρέθηκε.');
        }
        $m['_channel'] = self::member((int) $m['channel_id'], false);
        return $m;
    }

    private static function system(int $channelId, string $text): void
    {
        $now = now();
        db()->insert('msg_messages', ['tenant_id' => self::tid(), 'channel_id' => $channelId, 'user_id' => null, 'body' => mb_substr($text, 0, 500), 'kind' => 'system', 'created_at' => $now, 'updated_at' => self::nowMs()]);
        db()->update('msg_channels', ['last_message_at' => $now], 'id = ?', [$channelId]);
    }

    public static function nameOf(int $userId): string
    {
        static $cache = [];
        return $cache[$userId] ??= (string) (db()->value('SELECT name FROM users WHERE id = ?', [$userId]) ?: 'Χρήστης');
    }

    private static function nowMs(): string
    {
        $t = microtime(true);
        return date('Y-m-d H:i:s', (int) $t) . sprintf('.%03d', (int) (($t - floor($t)) * 1000));
    }

    private static function cleanName(string $s): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $s)), 0, 80);
    }

    private static function cleanBody(string $s): string
    {
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
        $s = trim($s);
        if (mb_strlen($s) > self::MAX_BODY) {
            throw new RuntimeException('Το μήνυμα είναι πολύ μεγάλο (έως ' . self::MAX_BODY . ' χαρακτήρες).');
        }
        return $s;
    }

    /** Κείμενο χωρίς σύμβολα μορφοποίησης (για προεπισκόπηση και ειδοποιήσεις) */
    private static function plain(string $s): string
    {
        return trim((string) preg_replace(['/```.*?```/su', '/\*\*|~~|`/u', '/\s+/u'], ['[κώδικας]', '', ' '], $s));
    }

    /** $_FILES['files'] με πολλά αρχεία → λίστα από ένα-ένα */
    private static function normalizeUploads(array $up): array
    {
        if (!isset($up['name'])) {
            return [];
        }
        if (!is_array($up['name'])) {
            return ($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$up];
        }
        $out = [];
        foreach ($up['name'] as $i => $_) {
            if (($up['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = ['name' => $up['name'][$i], 'type' => $up['type'][$i] ?? '', 'tmp_name' => $up['tmp_name'][$i], 'error' => $up['error'][$i], 'size' => $up['size'][$i] ?? 0];
        }
        return $out;
    }

    private static function attachment(array $a): array
    {
        $image = str_starts_with((string) $a['mime'], 'image/') && in_array($a['mime'], Files::INLINE, true);
        return [
            'id'    => (int) $a['id'],
            'name'  => (string) $a['name'],
            'size'  => format_bytes((int) $a['size']),
            'ext'   => (string) $a['ext'],
            'image' => $image,
            'url'   => url('/messages/files/' . (int) $a['id']),
            'view'  => $image ? url('/messages/files/' . (int) $a['id'], ['inline' => 1]) : null,
        ];
    }

    /** Μηνύματα για το UI: αποστολέας, αντιδράσεις, συνημμένα */
    private static function present(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $uid = self::uid();
        $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
        $userIds = array_values(array_unique(array_filter(array_map(static fn ($r) => (int) $r['user_id'], $rows))));
        $users = [];
        if ($userIds) {
            foreach (db()->all('SELECT id, name, email, job_title FROM users WHERE id IN (' . Database::in($userIds) . ')', $userIds) as $u) {
                $users[(int) $u['id']] = $u;
            }
        }
        $reactions = [];
        foreach (db()->all(
            'SELECT r.message_id, r.emoji, r.user_id, u.name FROM msg_reactions r JOIN users u ON u.id = r.user_id
             WHERE r.message_id IN (' . Database::in($ids) . ') ORDER BY r.created_at',
            $ids
        ) as $r) {
            $k = &$reactions[(int) $r['message_id']][$r['emoji']];
            $k ??= ['emoji' => $r['emoji'], 'count' => 0, 'mine' => false, 'users' => []];
            $k['count']++;
            $k['mine'] = $k['mine'] || (int) $r['user_id'] === $uid;
            $k['users'][] = (string) $r['name'];
            unset($k);
        }
        $atts = [];
        foreach (db()->all('SELECT * FROM msg_attachments WHERE message_id IN (' . Database::in($ids) . ') ORDER BY id', $ids) as $a) {
            $atts[(int) $a['message_id']][] = self::attachment($a);
        }
        return array_map(static function ($r) use ($users, $reactions, $atts, $uid) {
            $u = $users[(int) $r['user_id']] ?? null;
            return [
                'id'          => (int) $r['id'],
                'kind'        => $r['kind'],
                'user'        => $u ? self::person($u + ['status' => null, 'last_seen' => null]) : null,
                'mine'        => (int) $r['user_id'] === $uid,
                'body'        => $r['deleted_at'] ? '' : (string) $r['body'],
                'deleted'     => (bool) $r['deleted_at'],
                'edited'      => (bool) $r['edited_at'],
                'pinned'      => (bool) $r['pinned_at'],
                'created_at'  => date('c', strtotime((string) $r['created_at'])),
                'reactions'   => array_values($reactions[(int) $r['id']] ?? []),
                'attachments' => $r['deleted_at'] ? [] : ($atts[(int) $r['id']] ?? []),
            ];
        }, $rows);
    }
}
