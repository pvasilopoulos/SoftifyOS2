<?php
declare(strict_types=1);

namespace App\Notifications;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Tenant;
use RuntimeException;

/** Ανακοινώσεις του οργανισμού προς όλα τα μέλη, ρόλους, ομάδες ή συγκεκριμένα μέλη */
final class Announcements
{
    /** @return array{id:int, recipients:int} */
    public static function send(string $title, string $body, string $url, bool $high, array $audience): array
    {
        $tid = (int) Tenant::id();
        $title = mb_substr(trim($title), 0, 200);
        if ($title === '') {
            throw new RuntimeException('Γράψτε τίτλο ανακοίνωσης.');
        }
        $url = trim($url);
        $safe = $url !== '' ? Notifier::safeUrl($url) : null;
        if ($url !== '' && $safe === null) {
            throw new RuntimeException('Ο σύνδεσμος πρέπει να είναι σελίδα της εφαρμογής (π.χ. /crm/deals).');
        }
        $aud = self::cleanAudience($audience);
        $users = self::resolve($aud);
        if (!$users) {
            throw new RuntimeException('Δεν βρέθηκαν ενεργά μέλη για τους παραλήπτες που επιλέξατε.');
        }
        $id = (int) db()->insert('notification_announcements', [
            'tenant_id'  => $tid,
            'title'      => $title,
            'body'       => mb_substr(trim($body), 0, 600) ?: null,
            'url'        => $safe,
            'priority'   => $high ? 1 : 0,
            'audience'   => (string) json_encode($aud, JSON_UNESCAPED_UNICODE),
            'created_by' => Auth::id(),
            'created_at' => now(),
        ]);
        // Η ανακοίνωση φτάνει και σε όποιον την έστειλε, αν ανήκει στους παραλήπτες (για να βλέπει τι στάλθηκε)
        $n = Notifier::asSystem(static fn () => Notifier::send($users, 'announcements', 'announcement', [
            'title' => $title,
            'body'  => $body,
            'url'   => $safe,
            'icon'  => 'megaphone',
            'priority' => $high ? 1 : 0,
            'announcement_id' => $id,
        ], $tid));
        db()->update('notification_announcements', ['recipients' => $n], 'id = ?', [$id]);
        Audit::log('notifications.announcement', 'Ανακοίνωση «' . $title . '» σε ' . $n . ' μέλη', null, null, ['audience' => $aud, 'announcement_id' => $id]);
        return ['id' => $id, 'recipients' => $n];
    }

    /** Ανάκληση: αφαιρείται από όσους δεν την έχουν αρχειοθετήσει */
    public static function revoke(int $id): int
    {
        $a = db()->first('SELECT * FROM notification_announcements WHERE id = ? AND tenant_id = ?', [$id, (int) Tenant::id()]);
        if (!$a) {
            throw new RuntimeException('Η ανακοίνωση δεν βρέθηκε.');
        }
        $n = db()->query('DELETE FROM notifications WHERE announcement_id = ? AND tenant_id = ?', [$id, (int) Tenant::id()])->rowCount();
        db()->query('DELETE FROM notification_announcements WHERE id = ?', [$id]);
        Audit::log('notifications.announcement_revoked', 'Ανάκληση ανακοίνωσης «' . $a['title'] . '»', null, null, ['announcement_id' => $id, 'removed' => $n]);
        return $n;
    }

    public static function recent(int $limit = 20): array
    {
        return db()->all(
            'SELECT a.*, u.name AS author,
                    (SELECT COUNT(*) FROM notifications n WHERE n.announcement_id = a.id AND n.read_at IS NOT NULL) AS read_count
             FROM notification_announcements a LEFT JOIN users u ON u.id = a.created_by
             WHERE a.tenant_id = ? ORDER BY a.id DESC LIMIT ' . max(1, min(100, $limit)),
            [(int) Tenant::id()]
        );
    }

    public static function cleanAudience(array $in): array
    {
        if (!empty($in['all'])) {
            return ['all' => true];
        }
        $ints = static fn ($v) => array_values(array_unique(array_filter(array_map('intval', (array) $v))));
        return ['roles' => $ints($in['roles'] ?? []), 'teams' => $ints($in['teams'] ?? []), 'users' => $ints($in['users'] ?? [])];
    }

    /** Ενεργά μέλη του οργανισμού που ταιριάζουν στο κοινό */
    public static function resolve(array $aud): array
    {
        $tid = (int) Tenant::id();
        if (!empty($aud['all'])) {
            return array_map('intval', array_column(tenant_members(), 'id'));
        }
        $ids = [];
        if ($aud['roles']) {
            $in = implode(',', array_fill(0, count($aud['roles']), '?'));
            $ids = array_merge($ids, array_column(db()->all("SELECT user_id FROM tenant_users WHERE tenant_id = ? AND role_id IN ($in)", [$tid, ...$aud['roles']]), 'user_id'));
        }
        if ($aud['teams']) {
            $in = implode(',', array_fill(0, count($aud['teams']), '?'));
            $ids = array_merge($ids, array_column(db()->all("SELECT m.user_id FROM crm_team_members m JOIN crm_teams t ON t.id = m.team_id WHERE t.tenant_id = ? AND t.id IN ($in)", [$tid, ...$aud['teams']]), 'user_id'));
        }
        $ids = array_merge($ids, $aud['users']);
        $members = array_map('intval', array_column(tenant_members(), 'id'));
        return array_values(array_intersect(array_unique(array_map('intval', $ids)), $members));
    }

    public static function describe(array $aud, array $roles, array $teams, array $users): string
    {
        if (!empty($aud['all'])) {
            return 'Όλα τα μέλη';
        }
        $parts = [];
        foreach ($aud['roles'] ?? [] as $r) {
            $parts[] = $roles[$r] ?? 'ρόλος';
        }
        foreach ($aud['teams'] ?? [] as $t) {
            $parts[] = 'ομάδα ' . ($teams[$t] ?? '');
        }
        foreach ($aud['users'] ?? [] as $u) {
            $parts[] = $users[$u] ?? 'μέλος';
        }
        return implode(', ', $parts) ?: '—';
    }
}
