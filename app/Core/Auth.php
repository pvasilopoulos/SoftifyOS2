<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private const REMEMBER_COOKIE = 'softify_remember';

    private static ?array $user = null;
    private static bool $resolved = false;
    /** Λόγος άρνησης της τελευταίας προσπάθειας σύνδεσης (πολιτική πρόσβασης) */
    public static ?string $denyReason = null;
    private static bool $viaToken = false;
    private static ?int $tokenTenant = null;

    /** Ο τρέχων (ή impersonated) χρήστης */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;

        $uid = Session::get('uid');
        if ($uid) {
            $row = db()->first('SELECT * FROM user_sessions WHERE id = ?', [self::sessionKey()]);
            $idle = (int) setting('session_idle_minutes', 60);
            $expired = $row && $idle > 0 && strtotime($row['last_activity']) < time() - $idle * 60;

            if (!$row || $row['revoked_at'] !== null || $expired) {
                self::clearSession();
            } else {
                $user = self::findActive((int) $uid);
                if (!$user) {
                    self::clearSession();
                } else {
                    if (time() - strtotime($row['last_activity']) > 60) {
                        db()->query('UPDATE user_sessions SET last_activity = ? WHERE id = ?', [now(), $row['id']]);
                    }
                    return self::$user = $user;
                }
            }
        }

        // Remember me
        if ($user = self::userFromRememberCookie()) {
            self::login($user, true, 'remember');
            return self::$user;
        }

        return null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function viaToken(): bool
    {
        return self::$viaToken;
    }

    /** Οργανισμός στον οποίο είναι δεμένο το API token (αν υπάρχει) */
    public static function tokenTenantId(): ?int
    {
        return self::$tokenTenant;
    }

    /**
     * @return string ok | 2fa | invalid | locked | throttled | pending | suspended
     */
    public static function attempt(string $identifier, string $password, bool $remember): string
    {
        $ip = request_ip();
        $identifier = mb_strtolower(trim($identifier));
        $max = max(1, (int) setting('login_max_attempts', 5));
        $minutes = max(1, (int) setting('lockout_minutes', 15));
        $since = date('Y-m-d H:i:s', time() - $minutes * 60);

        $fails = (int) db()->value(
            'SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND identifier = ? AND ip = ? AND created_at >= ?',
            [$identifier, $ip, $since]
        );
        if ($fails >= $max) {
            return 'throttled';
        }

        $user = db()->first(
            'SELECT * FROM users WHERE (email = ? OR username = ?) AND deleted_at IS NULL LIMIT 1',
            [$identifier, $identifier]
        );

        if ($user && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
            self::recordAttempt($identifier, false);
            return 'locked';
        }

        if (!$user || !password_verify($password, $user['password_hash'])) {
            self::recordAttempt($identifier, false);
            if ($user) {
                $count = (int) $user['failed_logins'] + 1;
                $lock = $count >= $max ? date('Y-m-d H:i:s', time() + $minutes * 60) : null;
                db()->update('users', [
                    'failed_logins' => $lock ? 0 : $count,
                    'locked_until'  => $lock,
                ], 'id = ?', [$user['id']]);
                Audit::log('auth.failed', 'Αποτυχημένη σύνδεση' . ($lock ? ' — ο λογαριασμός κλειδώθηκε' : ''), 'user', $user['id'], ['ip' => $ip], (int) $user['id']);
            }
            return 'invalid';
        }

        if ($user['status'] !== 'active') {
            self::recordAttempt($identifier, false);
            return $user['status'];
        }

        if (($m = SecurityPolicy::maintenance()) && !SecurityPolicy::bypassesMaintenance((int) $user['id'], $ip)) {
            self::recordAttempt($identifier, false);
            return 'maintenance';
        }
        if ($reason = SecurityPolicy::accessDenied((int) $user['id'], $ip)) {
            self::recordAttempt($identifier, false);
            self::$denyReason = $reason;
            Audit::log('auth.restricted', 'Άρνηση σύνδεσης λόγω πολιτικής πρόσβασης', 'user', $user['id'], ['ip' => $ip, 'reason' => $reason], (int) $user['id']);
            return 'restricted';
        }
        // Ληγμένος κωδικός: σύνδεση με υποχρεωτική αλλαγή
        if (SecurityPolicy::passwordExpired($user) && (int) $user['must_change_password'] !== 1) {
            db()->update('users', ['must_change_password' => 1], 'id = ?', [$user['id']]);
            $user['must_change_password'] = 1;
            Session::flash('password_expired', true);
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            db()->update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }

        self::recordAttempt($identifier, true);

        if ((int) $user['totp_enabled'] === 1) {
            Session::regenerate();
            Session::set('2fa_uid', (int) $user['id']);
            Session::set('2fa_remember', $remember);
            Session::set('2fa_at', time());
            return '2fa';
        }

        self::login($user, $remember);
        return 'ok';
    }

    /** Ολοκλήρωση σύνδεσης μετά από επιτυχή 2FA */
    public static function completeTwoFactor(string $code): bool
    {
        $uid = (int) Session::get('2fa_uid', 0);
        if (!$uid || time() - (int) Session::get('2fa_at', 0) > 300) {
            return false;
        }
        $user = self::findActive($uid);
        if (!$user || !$user['totp_secret'] || !Totp::verify($user['totp_secret'], $code)) {
            if ($user) {
                Audit::log('auth.2fa_failed', 'Λάθος κωδικός 2FA', 'user', $uid, [], $uid);
            }
            return false;
        }
        $remember = (bool) Session::get('2fa_remember', false);
        $via = Session::get('2fa_via') === 'microsoft' ? 'microsoft+2fa' : '2fa';
        Session::forget('2fa_uid');
        Session::forget('2fa_remember');
        Session::forget('2fa_at');
        Session::forget('2fa_via');
        self::login($user, $remember, $via);
        return true;
    }

    public static function login(array $user, bool $remember = false, string $via = 'password'): void
    {
        Session::regenerate();
        Session::set('uid', (int) $user['id']);
        Session::forget('impersonator_id');

        db()->insert('user_sessions', [
            'id'            => self::sessionKey(),
            'user_id'       => $user['id'],
            'ip'            => request_ip(),
            'user_agent'    => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            'created_at'    => now(),
            'last_activity' => now(),
        ]);
        db()->update('users', [
            'last_login_at' => now(),
            'last_login_ip' => request_ip(),
            'failed_logins' => 0,
            'locked_until'  => null,
        ], 'id = ?', [$user['id']]);

        if ($remember) {
            self::issueRememberToken((int) $user['id']);
        }

        self::$user = $user;
        self::$resolved = true;

        $labels = ['password' => '', 'remember' => ' (remember me)', '2fa' => ' (με 2FA)', 'microsoft' => ' (με Microsoft)', 'microsoft+2fa' => ' (με Microsoft και 2FA)'];
        Audit::log('auth.login', 'Σύνδεση στο σύστημα' . ($labels[$via] ?? ''), 'user', $user['id']);
        try {
            \App\Notifications\Sources::login((int) $user['id'], (string) request_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        } catch (\Throwable) {
            // η σύνδεση δεν εξαρτάται από τις ειδοποιήσεις
        }
    }

    public static function logout(): void
    {
        if (self::user()) {
            Audit::log('auth.logout', 'Αποσύνδεση');
        }
        self::clearSession();
    }

    /** API: αυθεντικοποίηση με Bearer token */
    public static function loginWithToken(string $plain): bool
    {
        $token = db()->first(
            'SELECT * FROM api_tokens WHERE token_hash = ? AND (expires_at IS NULL OR expires_at > ?)',
            [hash('sha256', $plain), now()]
        );
        if (!$token) {
            return false;
        }
        $user = self::findActive((int) $token['user_id']);
        if (!$user || !Gate::allows((int) $user['id'], 'api.access')) {
            return false;
        }
        db()->query('UPDATE api_tokens SET last_used_at = ? WHERE id = ?', [now(), $token['id']]);
        self::$user = $user;
        self::$resolved = true;
        self::$viaToken = true;
        self::$tokenTenant = $token['tenant_id'] !== null ? (int) $token['tenant_id'] : null;
        Tenant::reset();
        return true;
    }

    // ------------------------------------------------------------------
    // Impersonation
    // ------------------------------------------------------------------
    public static function impersonate(array $target): void
    {
        $real = self::user();
        Audit::log('user.impersonate', "Σύνδεση ως {$target['email']}", 'user', $target['id']);
        Session::set('impersonator_id', (int) $real['id']);
        Session::set('uid', (int) $target['id']);
        Session::forget('tenant_id');
        self::$user = $target;
        Tenant::reset();
    }

    public static function impersonator(): ?array
    {
        $id = Session::get('impersonator_id');
        return $id ? db()->first('SELECT id, name, email FROM users WHERE id = ?', [$id]) : null;
    }

    public static function stopImpersonating(): void
    {
        $original = Session::pull('impersonator_id');
        if ($original) {
            $target = self::user();
            Session::set('uid', (int) $original);
            self::$resolved = false;
            self::$user = null;
            Session::forget('tenant_id');
            Tenant::reset();
            Audit::log('user.impersonate_stop', 'Τέλος σύνδεσης ως ' . ($target['email'] ?? '?'), 'user', $target['id'] ?? null);
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------
    public static function sessionKey(): string
    {
        return hash('sha256', session_id());
    }

    public static function revokeAllSessions(int $userId, ?string $exceptKey = null): int
    {
        $sql = 'UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL';
        $params = [now(), $userId];
        if ($exceptKey) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptKey;
        }
        db()->delete('remember_tokens', 'user_id = ?', [$userId]);
        return db()->query($sql, $params)->rowCount();
    }

    private static function findActive(int $id): ?array
    {
        $u = db()->first('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $u && $u['status'] === 'active' ? $u : null;
    }

    private static function clearSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && session_id() !== '') {
            db()->query('UPDATE user_sessions SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [now(), self::sessionKey()]);
        }
        self::forgetRememberCookie();
        Session::destroy();
        session_id(session_create_id());
        Session::start();
        self::$user = null;
        Tenant::reset();
    }

    private static function recordAttempt(string $identifier, bool $success): void
    {
        db()->insert('login_attempts', [
            'identifier' => mb_substr($identifier, 0, 190),
            'ip'         => request_ip(),
            'success'    => $success ? 1 : 0,
            'created_at' => now(),
        ]);
    }

    private static function issueRememberToken(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $days = (int) config('security.remember_days', 30);
        $expires = time() + $days * 86400;
        db()->insert('remember_tokens', [
            'user_id'    => $userId,
            'selector'   => $selector,
            'token_hash' => hash('sha256', $validator),
            'expires_at' => date('Y-m-d H:i:s', $expires),
        ]);
        setcookie(self::REMEMBER_COOKIE, $selector . ':' . $validator, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function userFromRememberCookie(): ?array
    {
        $cookie = $_COOKIE[self::REMEMBER_COOKIE] ?? '';
        if (!is_string($cookie) || !str_contains($cookie, ':')) {
            return null;
        }
        [$selector, $validator] = explode(':', $cookie, 2);
        $row = db()->first('SELECT * FROM remember_tokens WHERE selector = ?', [$selector]);
        if (!$row || strtotime($row['expires_at']) < time() || !hash_equals($row['token_hash'], hash('sha256', $validator))) {
            self::forgetRememberCookie();
            return null;
        }
        // Token rotation: κάθε token χρησιμοποιείται μία φορά
        db()->delete('remember_tokens', 'id = ?', [$row['id']]);
        $user = self::findActive((int) $row['user_id']);
        if ($user && (int) $user['totp_enabled'] === 1) {
            return null; // Με 2FA απαιτείται πάντα πλήρης σύνδεση
        }
        return $user;
    }

    private static function forgetRememberCookie(): void
    {
        $cookie = $_COOKIE[self::REMEMBER_COOKIE] ?? '';
        if (is_string($cookie) && str_contains($cookie, ':')) {
            db()->delete('remember_tokens', 'selector = ?', [explode(':', $cookie, 2)[0]]);
        }
        if (!headers_sent()) {
            setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
        }
        unset($_COOKIE[self::REMEMBER_COOKIE]);
    }
}
