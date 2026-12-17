<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Πολιτικές ασφαλείας πλατφόρμας (ρύθμιση security_policy, JSON):
 * κωδικοί (πολυπλοκότητα, λήξη, ιστορικό), υποχρεωτικό 2FA ανά ρόλο με περίοδο χάριτος,
 * περιορισμοί πρόσβασης ανά ρόλο (IP, ωράριο), λειτουργία συντήρησης και μπάρα ανακοίνωσης.
 */
final class SecurityPolicy
{
    public const DAYS = [1 => 'Δευ', 2 => 'Τρι', 3 => 'Τετ', 4 => 'Πεμ', 5 => 'Παρ', 6 => 'Σαβ', 7 => 'Κυρ'];
    public const LEVELS = ['info' => 'Ενημέρωση', 'warning' => 'Προειδοποίηση', 'danger' => 'Σημαντικό'];

    public const DEFAULTS = [
        'pw_upper'    => false,
        'pw_lower'    => false,
        'pw_symbol'   => false,
        'pw_common'   => true,
        'pw_expiry'   => 0,      // ημέρες (0 = ποτέ)
        'pw_history'  => 0,      // πόσοι προηγούμενοι κωδικοί απαγορεύονται
        'tfa_roles'   => [],     // ονόματα ρόλων με υποχρεωτικό 2FA
        'tfa_grace'   => 7,      // ημέρες χάριτος
        'tfa_since'   => '',     // πότε ενεργοποιήθηκε η απαίτηση (αρχή περιόδου χάριτος)
        'access'      => [],     // [ρόλος => ['ips' => [...], 'days' => [1..7], 'from' => 'HH:MM', 'to' => 'HH:MM']]
        'maintenance' => ['on' => false, 'message' => '', 'until' => '', 'ips' => []],
        'banner'      => ['on' => false, 'text' => '', 'level' => 'info', 'link' => '', 'until' => '', 'id' => ''],
    ];

    /** Πολύ συνηθισμένοι κωδικοί (με γράμματα και αριθμούς, για να περνούν τον βασικό κανόνα) */
    private const COMMON = [
        'password1', 'password12', 'password123', 'passw0rd', 'qwerty123', 'qwerty12', 'abc12345', 'abcd1234',
        'admin123', 'admin1234', 'welcome1', 'welcome123', 'letmein1', 'iloveyou1', 'monkey123', 'dragon123',
        'football1', 'baseball1', 'sunshine1', 'princess1', 'master123', 'superman1', 'trustno1', 'starwars1',
        'q1w2e3r4', '1q2w3e4r', '1qaz2wsx', 'zaq12wsx', 'test1234', 'test12345', 'changeme1', 'softify1', 'softify123',
    ];

    private static ?array $policy = null;
    private static array $roleCache = [];

    // ------------------------------------------------------------------ αποθήκευση

    public static function get(): array
    {
        if (self::$policy !== null) {
            return self::$policy;
        }
        $raw = null;
        try {
            $raw = Settings::get('security_policy');
        } catch (Throwable) {
        }
        $p = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
        $out = self::DEFAULTS;
        foreach (self::DEFAULTS as $k => $def) {
            if (array_key_exists($k, $p)) {
                $out[$k] = is_array($def) && !array_is_list($def) && is_array($p[$k]) ? $p[$k] + $def : $p[$k];
            }
        }
        return self::$policy = $out;
    }

    public static function save(array $p): void
    {
        Settings::set('security_policy', (string) json_encode($p, JSON_UNESCAPED_UNICODE));
        self::$policy = null;
    }

    public static function flush(): void
    {
        self::$policy = null;
        self::$roleCache = [];
    }

    // ------------------------------------------------------------------ κωδικοί

    /** Έλεγχος πολυπλοκότητας: κείμενο σφάλματος ή null */
    public static function passwordError(string $pw): ?string
    {
        $p = self::get();
        $min = max(6, (int) setting('password_min_length', 8));
        $need = ["τουλάχιστον {$min} χαρακτήρες", 'γράμματα', 'αριθμούς'];
        $ok = mb_strlen($pw) >= $min && preg_match('/\pL/u', $pw) && preg_match('/\d/', $pw);
        if ($p['pw_upper']) {
            $need[] = 'κεφαλαίο γράμμα';
            $ok = $ok && preg_match('/\p{Lu}/u', $pw);
        }
        if ($p['pw_lower']) {
            $need[] = 'πεζό γράμμα';
            $ok = $ok && preg_match('/\p{Ll}/u', $pw);
        }
        if ($p['pw_symbol']) {
            $need[] = 'σύμβολο (π.χ. ! ? # @)';
            $ok = $ok && preg_match('/[^\pL\d]/u', $pw);
        }
        if (!$ok) {
            return 'Ο κωδικός χρειάζεται ' . self::join($need) . '.';
        }
        if ($p['pw_common'] && in_array(mb_strtolower($pw), self::COMMON, true)) {
            return 'Ο κωδικός είναι πολύ συνηθισμένος. Διαλέξτε κάτι λιγότερο προβλέψιμο.';
        }
        return null;
    }

    /** Περιγραφή των κανόνων (για βοήθεια κάτω από τα πεδία κωδικού) */
    public static function passwordHint(): string
    {
        $p = self::get();
        $min = max(6, (int) setting('password_min_length', 8));
        $extra = [];
        if ($p['pw_upper']) {
            $extra[] = 'κεφαλαίο';
        }
        if ($p['pw_lower']) {
            $extra[] = 'πεζό';
        }
        if ($p['pw_symbol']) {
            $extra[] = 'σύμβολο';
        }
        return "Τουλάχιστον {$min} χαρακτήρες, με γράμματα και αριθμούς" . ($extra ? ', ' . self::join($extra) : '') . '.';
    }

    /** Ο κωδικός έχει χρησιμοποιηθεί πρόσφατα από τον χρήστη; (τρέχων + ιστορικό) */
    public static function reused(int $userId, string $pw): bool
    {
        $n = (int) self::get()['pw_history'];
        if ($n <= 0) {
            return false;
        }
        $hashes = [];
        try {
            $hashes = array_column(db()->all(
                'SELECT password_hash FROM user_password_history WHERE user_id = ? ORDER BY id DESC LIMIT ' . $n,
                [$userId]
            ), 'password_hash');
        } catch (Throwable) {
        }
        $cur = db()->value('SELECT password_hash FROM users WHERE id = ?', [$userId]);
        if ($cur) {
            $hashes[] = (string) $cur;
        }
        foreach ($hashes as $h) {
            if (password_verify($pw, $h)) {
                return true;
            }
        }
        return false;
    }

    /** Καταγραφή νέου κωδικού στο ιστορικό (κρατάμε έως 24) */
    public static function remember(int $userId, string $hash): void
    {
        try {
            db()->insert('user_password_history', ['user_id' => $userId, 'password_hash' => $hash, 'created_at' => now()]);
            $keep = db()->value('SELECT id FROM user_password_history WHERE user_id = ? ORDER BY id DESC LIMIT 1 OFFSET 23', [$userId]);
            if ($keep) {
                db()->query('DELETE FROM user_password_history WHERE user_id = ? AND id < ?', [$userId, $keep]);
            }
        } catch (Throwable) {
            // πριν από τη μετάβαση της βάσης
        }
    }

    /** Έχει λήξει ο κωδικός; (μόνο για σύνδεση με κωδικό) */
    public static function passwordExpired(array $user): bool
    {
        $days = (int) self::get()['pw_expiry'];
        if ($days <= 0) {
            return false;
        }
        $since = $user['password_changed_at'] ?: $user['created_at'];
        return $since && strtotime((string) $since) < time() - $days * 86400;
    }

    // ------------------------------------------------------------------ ρόλοι

    /** Ονόματα ρόλων του χρήστη: γενικοί + ρόλοι σε οργανισμούς */
    public static function roles(int $userId): array
    {
        if (isset(self::$roleCache[$userId])) {
            return self::$roleCache[$userId];
        }
        $names = array_column(db()->all(
            'SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id = ? AND (ur.expires_at IS NULL OR ur.expires_at > ?)',
            [$userId, now()]
        ), 'name');
        try {
            $names = array_merge($names, array_column(db()->all(
                'SELECT r.name FROM tenant_users tu JOIN roles r ON r.id = tu.role_id WHERE tu.user_id = ?',
                [$userId]
            ), 'name'));
        } catch (Throwable) {
        }
        return self::$roleCache[$userId] = array_values(array_unique($names));
    }

    private static function isSuper(int $userId): bool
    {
        return in_array('super_admin', self::roles($userId), true);
    }

    // ------------------------------------------------------------------ 2FA

    /** Πρέπει ο χρήστης να έχει 2FA; */
    public static function requiresTwoFactor(int $userId): bool
    {
        $roles = self::get()['tfa_roles'];
        return $roles && array_intersect($roles, self::roles($userId));
    }

    /** Προθεσμία ενεργοποίησης 2FA (timestamp) ή null αν δεν απαιτείται / έχει ήδη */
    public static function twoFactorDeadline(array $user): ?int
    {
        if ((int) $user['totp_enabled'] === 1 || !self::requiresTwoFactor((int) $user['id'])) {
            return null;
        }
        $p = self::get();
        $start = max(strtotime((string) ($p['tfa_since'] ?: 'now')), strtotime((string) $user['created_at']));
        return $start + max(0, (int) $p['tfa_grace']) * 86400;
    }

    // ------------------------------------------------------------------ πρόσβαση (IP / ωράριο)

    /** Λόγος άρνησης πρόσβασης ή null. Ο Super Admin εξαιρείται πάντα (για να μην κλειδωθεί κανείς έξω). */
    public static function accessDenied(int $userId, ?string $ip = null, ?int $time = null, ?array $rules = null): ?string
    {
        $rules ??= self::get()['access'];
        if (!$rules || self::isSuper($userId)) {
            return null;
        }
        $ip ??= request_ip();
        $time ??= time();
        foreach (self::roles($userId) as $role) {
            $r = $rules[$role] ?? null;
            if (!$r) {
                continue;
            }
            if (!empty($r['ips']) && !self::ipAllowed($ip, $r['ips'])) {
                return 'Η σύνδεση από αυτή τη διεύθυνση δικτύου δεν επιτρέπεται για τον ρόλο σας.';
            }
            if (!empty($r['days']) && !self::inHours($r, $time)) {
                return 'Η πρόσβαση επιτρέπεται μόνο ' . self::hoursLabel($r) . '.';
            }
        }
        return null;
    }

    public static function inHours(array $r, int $time): bool
    {
        $day = (int) date('N', $time);
        $hm = date('H:i', $time);
        $from = (string) ($r['from'] ?? '00:00');
        $to = (string) ($r['to'] ?? '23:59');
        if (!in_array($day, array_map('intval', (array) $r['days']), true)) {
            return false;
        }
        return $from <= $to ? ($hm >= $from && $hm <= $to) : ($hm >= $from || $hm <= $to);
    }

    public static function hoursLabel(array $r): string
    {
        $days = array_map('intval', (array) ($r['days'] ?? []));
        sort($days);
        $names = array_map(static fn ($d) => self::DAYS[$d] ?? '', $days);
        $label = $days === [1, 2, 3, 4, 5] ? 'Δευτέρα έως Παρασκευή' : ($days === range(1, 7) ? 'κάθε μέρα' : implode(', ', $names));
        return $label . ' ' . ($r['from'] ?? '00:00') . '–' . ($r['to'] ?? '23:59');
    }

    /** Η IP ανήκει σε μία από τις διευθύνσεις / CIDR; (IPv4 και IPv6) */
    public static function ipAllowed(string $ip, array $list): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($list as $entry) {
            [$net, $bits] = array_pad(explode('/', trim((string) $entry), 2), 2, null);
            $nb = @inet_pton((string) $net);
            if ($nb === false || strlen($nb) !== strlen($bin)) {
                continue;
            }
            $max = strlen($bin) * 8;
            $bits = $bits === null || $bits === '' ? $max : max(0, min($max, (int) $bits));
            $bytes = intdiv($bits, 8);
            $rem = $bits % 8;
            if (substr($bin, 0, $bytes) !== substr($nb, 0, $bytes)) {
                continue;
            }
            if ($rem === 0 || ((ord($bin[$bytes]) ^ ord($nb[$bytes])) & (0xFF << (8 - $rem)) & 0xFF) === 0) {
                return true;
            }
        }
        return false;
    }

    /** Έγκυρη IP ή CIDR; */
    public static function validCidr(string $entry): bool
    {
        [$net, $bits] = array_pad(explode('/', trim($entry), 2), 2, null);
        $bin = @inet_pton((string) $net);
        if ($bin === false) {
            return false;
        }
        return $bits === null || (ctype_digit($bits) && (int) $bits <= strlen($bin) * 8);
    }

    // ------------------------------------------------------------------ συντήρηση & ανακοίνωση

    /** Είναι ενεργή η λειτουργία συντήρησης; (λήγει αυτόματα στο «έως») */
    public static function maintenance(): ?array
    {
        $m = self::get()['maintenance'];
        if (empty($m['on'])) {
            return null;
        }
        if (!empty($m['until']) && strtotime((string) $m['until']) < time()) {
            return null;
        }
        return $m;
    }

    /** Ο χρήστης περνά τη συντήρηση; (super admin, δικαίωμα επεξεργασίας ρυθμίσεων ή επιτρεπόμενη IP) */
    public static function bypassesMaintenance(?int $userId, ?string $ip = null): bool
    {
        $m = self::get()['maintenance'];
        if (!empty($m['ips']) && self::ipAllowed($ip ?? request_ip(), (array) $m['ips'])) {
            return true;
        }
        return $userId !== null && (self::isSuper($userId) || Gate::allowsGlobal($userId, 'settings.edit'));
    }

    /** Ενεργή ανακοίνωση για την πάνω μπάρα ή null */
    public static function banner(): ?array
    {
        $b = self::get()['banner'];
        if (empty($b['on']) || trim((string) $b['text']) === '') {
            return null;
        }
        if (!empty($b['until']) && strtotime((string) $b['until']) < time()) {
            return null;
        }
        return $b;
    }

    private static function join(array $parts): string
    {
        if (count($parts) < 2) {
            return (string) ($parts[0] ?? '');
        }
        $last = array_pop($parts);
        return implode(', ', $parts) . ' και ' . $last;
    }
}
