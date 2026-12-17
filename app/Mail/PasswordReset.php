<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * Σύνδεσμοι μίας χρήσης για επαναφορά κωδικού (1 ώρα) και πρόσκληση νέου μέλους (72 ώρες).
 * Στη βάση αποθηκεύεται μόνο το SHA-256 του token.
 */
final class PasswordReset
{
    public const TTL = ['reset' => 60, 'invite' => 72 * 60];

    /** Νέο token (ακυρώνει τα προηγούμενα ανοιχτά του ίδιου σκοπού) */
    public static function create(int $userId, string $purpose = 'reset'): string
    {
        $purpose = isset(self::TTL[$purpose]) ? $purpose : 'reset';
        db()->query('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [now(), $userId, $purpose]);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        db()->insert('password_resets', [
            'user_id'    => $userId,
            'token_hash' => hash('sha256', $token),
            'purpose'    => $purpose,
            'expires_at' => date('Y-m-d H:i:s', time() + self::TTL[$purpose] * 60),
            'ip'         => request_ip(),
            'created_at' => now(),
        ]);
        return $token;
    }

    /** Έγκυρο (αχρησιμοποίητο, μη ληγμένο) token → γραμμή με τον χρήστη, αλλιώς null */
    public static function find(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) {
            return null;
        }
        return db()->first(
            "SELECT pr.id, pr.user_id, pr.purpose, pr.expires_at, u.name, u.email, u.status, u.password_hash
             FROM password_resets pr JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ? AND u.deleted_at IS NULL",
            [hash('sha256', $token), now()]
        );
    }

    public static function consume(int $id): void
    {
        db()->query('UPDATE password_resets SET used_at = ? WHERE id = ?', [now(), $id]);
    }

    /** Όριο αιτημάτων: ανά IP (10/ώρα) και ανά χρήστη (3 ανά 15 λεπτά) */
    public static function throttled(?int $userId): bool
    {
        $ip = (int) db()->value('SELECT COUNT(*) FROM password_resets WHERE ip = ? AND created_at > ?', [request_ip(), date('Y-m-d H:i:s', time() - 3600)]);
        if ($ip >= 10) {
            return true;
        }
        return $userId !== null && (int) db()->value(
            "SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND purpose = 'reset' AND created_at > ?",
            [$userId, date('Y-m-d H:i:s', time() - 900)]
        ) >= 3;
    }

    /** Αποστολή email επαναφοράς / πρόσκλησης. null = στάλθηκε */
    public static function sendLink(array $user, string $purpose, ?string $inviter = null, ?string $org = null): ?string
    {
        $token = self::create((int) $user['id'], $purpose);
        $link = Mailer::absoluteUrl('/reset-password/' . $token);
        if ($purpose === 'invite') {
            $html = Mailer::template(
                'Πρόσκληση στο ' . setting('app_name', 'SoftifyOS'),
                [
                    'Γεια σας ' . e($user['name']) . ',',
                    e($inviter ?? 'Ένας διαχειριστής') . ' σας πρόσθεσε' . ($org ? ' στον οργανισμό <strong>' . e($org) . '</strong>' : '') . '.',
                    'Ορίστε τον κωδικό σας για να συνδεθείτε. Το όνομα χρήστη σας είναι το email <strong>' . e($user['email']) . '</strong>.',
                ],
                'Ορισμός κωδικού',
                $link,
                'Ο σύνδεσμος ισχύει 72 ώρες και μία φορά.'
            );
            return Mailer::send((string) $user['email'], 'Πρόσκληση: ορίστε τον κωδικό σας', $html, null, 'invite');
        }
        $html = Mailer::template(
            'Επαναφορά κωδικού',
            [
                'Γεια σας ' . e($user['name']) . ',',
                'Ζητήθηκε επαναφορά του κωδικού σας. Αν δεν το ζητήσατε εσείς, αγνοήστε αυτό το μήνυμα· ο κωδικός σας δεν αλλάζει.',
            ],
            'Ορισμός νέου κωδικού',
            $link,
            'Ο σύνδεσμος ισχύει 60 λεπτά και μία φορά. Αίτημα από τη διεύθυνση ' . e(request_ip()) . '.'
        );
        return Mailer::send((string) $user['email'], 'Επαναφορά κωδικού', $html, null, 'reset');
    }
}
