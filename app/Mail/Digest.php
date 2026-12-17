<?php
declare(strict_types=1);

namespace App\Mail;

use Throwable;

/** Ημερήσια σύνοψη αδιάβαστων ειδοποιήσεων με email (επιλογή χρήστη, στέλνεται από το cron μετά τις 07:00) */
final class Digest
{
    public const HOUR = 7;
    private const MAX_ITEMS = 15;

    public static function enabledFor(int $userId): bool
    {
        try {
            return (bool) db()->value('SELECT email_digest FROM notification_user_settings WHERE user_id = ?', [$userId]);
        } catch (Throwable) {
            return false;
        }
    }

    public static function set(int $userId, bool $on): void
    {
        db()->query(
            'INSERT INTO notification_user_settings (user_id, email_digest, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE email_digest = VALUES(email_digest), updated_at = VALUES(updated_at)',
            [$userId, $on ? 1 : 0, now()]
        );
    }

    /** Αποστολή στους χρήστες που δεν έλαβαν σήμερα. Επιστρέφει πόσα email στάλθηκαν. */
    public static function run(?int $now = null): int
    {
        $now ??= time();
        if (!Mailer::enabled() || (int) date('G', $now) < self::HOUR) {
            return 0;
        }
        $today = date('Y-m-d 00:00:00', $now);
        $users = db()->all(
            "SELECT u.id, u.name, u.email, s.digest_sent_at FROM notification_user_settings s
             JOIN users u ON u.id = s.user_id
             WHERE s.email_digest = 1 AND u.status = 'active' AND u.deleted_at IS NULL AND u.email <> ''
               AND (s.digest_sent_at IS NULL OR s.digest_sent_at < ?)
             LIMIT 200",
            [$today]
        );
        $sent = 0;
        foreach ($users as $u) {
            $since = max(strtotime((string) ($u['digest_sent_at'] ?? '')) ?: 0, $now - 86400);
            db()->query('UPDATE notification_user_settings SET digest_sent_at = ? WHERE user_id = ?', [date('Y-m-d H:i:s', $now), $u['id']]);
            $items = db()->all(
                'SELECT title, body, url, created_at FROM notifications
                 WHERE user_id = ? AND read_at IS NULL AND created_at >= ? ORDER BY priority DESC, id DESC LIMIT ' . (self::MAX_ITEMS + 1),
                [$u['id'], date('Y-m-d H:i:s', $since)]
            );
            if (!$items) {
                continue;
            }
            $more = count($items) > self::MAX_ITEMS;
            $items = array_slice($items, 0, self::MAX_ITEMS);
            $rows = '';
            foreach ($items as $n) {
                $title = e((string) $n['title']);
                if (!empty($n['url']) && str_starts_with((string) $n['url'], '/')) {
                    $title = '<a href="' . e(Mailer::absoluteUrl((string) $n['url'])) . '" style="color:#0f172a">' . $title . '</a>';
                }
                $rows .= '<li style="margin:0 0 10px">' . $title
                    . (!empty($n['body']) ? '<br><span style="color:#64748b;font-size:13.5px">' . e(mb_strimwidth((string) $n['body'], 0, 160, '…')) . '</span>' : '')
                    . '</li>';
            }
            $html = Mailer::template(
                'Η σύνοψή σας',
                [
                    'Γεια σας ' . e($u['name']) . ', έχετε ' . count($items) . ($more ? '+' : '') . ' αδιάβαστες ειδοποιήσεις από το τελευταίο 24ωρο:',
                    '<ul style="padding-left:18px;margin:0">' . $rows . '</ul>',
                ],
                'Άνοιγμα ειδοποιήσεων',
                Mailer::absoluteUrl('/notifications'),
                'Τη σύνοψη τη ζητήσατε εσείς· την απενεργοποιείτε από Ειδοποιήσεις › Ρυθμίσεις.'
            );
            if (Mailer::send((string) $u['email'], 'Σύνοψη ειδοποιήσεων · ' . date('d/m', $now), $html, null, 'digest') === null) {
                $sent++;
            }
        }
        return $sent;
    }
}
