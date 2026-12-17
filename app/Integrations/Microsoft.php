<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Crypto;
use App\Core\Session;
use App\Core\Settings;
use RuntimeException;

/**
 * Microsoft identity platform (OAuth 2.0 / OpenID Connect, authorization code + PKCE) και Microsoft Graph.
 *
 * - Σύνδεση με Microsoft: μόνο openid/profile/email, χωρίς αποθήκευση tokens.
 * - Connector Microsoft 365: delegated δικαιώματα Mail / Calendars, refresh token κρυπτογραφημένο στο oauth_accounts.
 *
 * Ρυθμίσεις (πίνακας settings, ms_*): client id, client secret (κρυπτογραφημένο), κατάλογος (tenant), επιλογές σύνδεσης.
 */
final class Microsoft
{
    public const PROVIDER = 'microsoft';
    public const LOGIN_SCOPES = ['openid', 'profile', 'email'];
    public const CONNECTOR_SCOPES = ['openid', 'profile', 'email', 'offline_access', 'User.Read', 'Mail.ReadWrite', 'Mail.Send', 'Calendars.ReadWrite'];
    public const GRAPH = 'https://graph.microsoft.com/v1.0';
    private const AUTHORITY = 'https://login.microsoftonline.com/';
    private const STATE_TTL = 600;

    public const DEFAULTS = [
        'ms_client_id' => '', 'ms_client_secret' => '', 'ms_tenant' => 'organizations', 'ms_redirect_uri' => '',
        'ms_login_enabled' => '0', 'ms_connector_enabled' => '0', 'ms_auto_link' => '1', 'ms_auto_create' => '0',
        'ms_allowed_domains' => '', 'ms_default_role' => 'user',
    ];

    // ------------------------------------------------------------------ ρυθμίσεις

    public static function setting(string $key): string
    {
        return (string) Settings::get($key, self::DEFAULTS[$key] ?? '');
    }

    public static function clientSecret(): string
    {
        return (string) Crypto::decrypt(self::setting('ms_client_secret'));
    }

    public static function configured(): bool
    {
        return self::setting('ms_client_id') !== '' && self::clientSecret() !== '';
    }

    public static function loginEnabled(): bool
    {
        return self::configured() && self::setting('ms_login_enabled') === '1';
    }

    public static function connectorEnabled(): bool
    {
        return MicrosoftFake::enabled() || (self::configured() && self::setting('ms_connector_enabled') === '1');
    }

    /** common / organizations / consumers ή συγκεκριμένος κατάλογος (GUID ή domain) */
    public static function tenant(): string
    {
        $t = trim(self::setting('ms_tenant'));
        return preg_match('/^[A-Za-z0-9.\-]{3,100}$/', $t) ? $t : 'organizations';
    }

    /** Ένας συγκεκριμένος κατάλογος (όχι common / organizations / consumers): οι λογαριασμοί ανήκουν στον οργανισμό σας */
    public static function singleTenant(): bool
    {
        return !in_array(strtolower(self::tenant()), ['common', 'organizations', 'consumers'], true);
    }

    public static function redirectUri(): string
    {
        $fixed = trim(self::setting('ms_redirect_uri'));
        if ($fixed !== '') {
            return $fixed;
        }
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return (is_https() ? 'https' : 'http') . '://' . $host . url('/auth/microsoft/callback');
    }

    /** @return list<string> */
    public static function allowedDomains(): array
    {
        return array_values(array_filter(array_map(
            static fn ($d) => strtolower(trim($d, " \t@")),
            preg_split('/[\s,;]+/', self::setting('ms_allowed_domains')) ?: []
        )));
    }

    public static function domainAllowed(string $email): bool
    {
        $domains = self::allowedDomains();
        if (!$domains) {
            return true;
        }
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
        return $domain !== '' && in_array($domain, $domains, true);
    }

    // ------------------------------------------------------------------ OAuth

    /**
     * URL σύνδεσης. Η κατάσταση (state, PKCE verifier, nonce) μένει στη συνεδρία.
     * @param string $purpose login | connect
     */
    public static function authorizeUrl(string $purpose, array $scopes, string $return = '', string $loginHint = ''): string
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        Session::set('ms_oauth', [
            'state' => $state, 'verifier' => $verifier, 'nonce' => $nonce, 'purpose' => $purpose,
            'scopes' => $scopes, 'return' => $return, 'at' => time(),
        ]);
        $params = [
            'client_id'             => self::setting('ms_client_id'),
            'response_type'         => 'code',
            'redirect_uri'          => self::redirectUri(),
            'response_mode'         => 'query',
            'scope'                 => implode(' ', $scopes),
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt'                => 'select_account',
        ];
        if ($loginHint !== '') {
            $params['login_hint'] = $loginHint;
        }
        return self::AUTHORITY . rawurlencode(self::tenant()) . '/oauth2/v2.0/authorize?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** Ελέγχει το state της επιστροφής· επιστρέφει την αποθηκευμένη κατάσταση (μία χρήση) */
    public static function consumeState(string $state): ?array
    {
        $saved = Session::get('ms_oauth');
        Session::forget('ms_oauth');
        if (!is_array($saved) || $state === '' || !hash_equals((string) $saved['state'], $state)) {
            return null;
        }
        return time() - (int) $saved['at'] <= self::STATE_TTL ? $saved : null;
    }

    /** Ανταλλαγή code → tokens */
    public static function exchangeCode(string $code, array $saved): array
    {
        return self::tokenRequest([
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => self::redirectUri(),
            'code_verifier' => (string) $saved['verifier'],
            'scope'         => implode(' ', $saved['scopes']),
        ]);
    }

    /**
     * Claims του id_token. Το token ήρθε απευθείας από το token endpoint της Microsoft (TLS, με client secret),
     * οπότε ελέγχονται aud, iss, nonce και λήξη (OpenID Connect Core 3.1.3.7).
     */
    public static function idClaims(array $tokens, string $nonce): array
    {
        $parts = explode('.', (string) ($tokens['id_token'] ?? ''));
        if (count($parts) !== 3) {
            throw new RuntimeException('Η Microsoft δεν επέστρεψε id_token.');
        }
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
        if (!is_array($claims)) {
            throw new RuntimeException('Άκυρο id_token.');
        }
        $tid = (string) ($claims['tid'] ?? '');
        $issOk = preg_match('#^https://login\.microsoftonline\.com/([0-9a-f-]{36})/v2\.0$#', (string) ($claims['iss'] ?? ''), $m) && $m[1] === $tid;
        if (($claims['aud'] ?? '') !== self::setting('ms_client_id') || !$issOk
            || !hash_equals($nonce, (string) ($claims['nonce'] ?? '')) || (int) ($claims['exp'] ?? 0) < time() - 300
            || empty($claims['oid'])) {
            throw new RuntimeException('Το id_token δεν επαληθεύτηκε.');
        }
        if (self::singleTenant() && preg_match('/^[0-9a-f-]{36}$/i', self::tenant()) && strcasecmp($tid, self::tenant()) !== 0) {
            throw new RuntimeException('Ο λογαριασμός δεν ανήκει στον κατάλογο Microsoft του οργανισμού.');
        }
        $claims['_email'] = mb_strtolower((string) ($claims['email'] ?? $claims['preferred_username'] ?? ''));
        return $claims;
    }

    private static function tokenRequest(array $params): array
    {
        $params += ['client_id' => self::setting('ms_client_id'), 'client_secret' => self::clientSecret()];
        [$status, $body] = self::http('POST', self::AUTHORITY . rawurlencode(self::tenant()) . '/oauth2/v2.0/token',
            ['Content-Type: application/x-www-form-urlencoded'], http_build_query($params));
        $data = json_decode($body, true);
        if ($status !== 200 || !is_array($data) || empty($data['access_token'])) {
            $msg = is_array($data) ? (string) ($data['error_description'] ?? $data['error'] ?? '') : '';
            throw new RuntimeException('Η Microsoft απέρριψε το αίτημα' . ($msg !== '' ? ': ' . strtok($msg, "\r\n") : " (HTTP {$status})."));
        }
        return $data;
    }

    // ------------------------------------------------------------------ λογαριασμοί

    public static function account(int $userId): ?array
    {
        return db()->first('SELECT * FROM oauth_accounts WHERE user_id = ? AND provider = ?', [$userId, self::PROVIDER]);
    }

    /** Ο λογαριασμός έχει δώσει δικαιώματα Email / Ημερολογίου */
    public static function connected(?array $account): bool
    {
        return MicrosoftFake::enabled() || ($account !== null && !empty($account['refresh_token']) && !empty($account['scopes']));
    }

    /** Αποθήκευση / ενημέρωση της σύνδεσης χρήστη ↔ λογαριασμού Microsoft */
    public static function saveAccount(int $userId, array $claims, ?array $tokens): void
    {
        $row = [
            'provider_tenant' => (string) ($claims['tid'] ?? ''),
            'email'           => $claims['_email'] ?: null,
            'name'            => mb_substr((string) ($claims['name'] ?? ''), 0, 190) ?: null,
        ];
        if ($tokens !== null) {
            $row += [
                'access_token'     => Crypto::encrypt((string) $tokens['access_token']),
                'refresh_token'    => Crypto::encrypt((string) ($tokens['refresh_token'] ?? '')) ?: null,
                'token_expires_at' => date('Y-m-d H:i:s', time() + (int) ($tokens['expires_in'] ?? 3600) - 60),
                'scopes'           => mb_substr((string) ($tokens['scope'] ?? ''), 0, 500),
                'last_error'       => null,
                'connected_at'     => now(),
            ];
        }
        $existing = self::account($userId);
        if ($existing) {
            db()->update('oauth_accounts', $row + ['provider_uid' => (string) $claims['oid']], 'id = ?', [$existing['id']]);
        } else {
            db()->insert('oauth_accounts', $row + [
                'user_id' => $userId, 'provider' => self::PROVIDER, 'provider_uid' => (string) $claims['oid'], 'created_at' => now(),
            ]);
        }
    }

    /** Αποσύνδεση του connector: σβήνει τα tokens (η σύνδεση με Microsoft για login μένει) */
    public static function disconnect(int $userId): void
    {
        db()->update('oauth_accounts', [
            'access_token' => null, 'refresh_token' => null, 'token_expires_at' => null, 'scopes' => null, 'connected_at' => null,
        ], 'user_id = ? AND provider = ?', [$userId, self::PROVIDER]);
    }

    /** Έγκυρο access token του χρήστη (ανανεώνεται αυτόματα) */
    public static function accessToken(int $userId): string
    {
        $acc = self::account($userId);
        if (!self::connected($acc)) {
            throw new NotConnected('Ο λογαριασμός Microsoft 365 δεν είναι συνδεδεμένος.');
        }
        $access = Crypto::decrypt($acc['access_token']);
        if ($access && $acc['token_expires_at'] && strtotime($acc['token_expires_at']) > time()) {
            return $access;
        }
        $refresh = Crypto::decrypt($acc['refresh_token']);
        if (!$refresh) {
            self::disconnect($userId);
            throw new NotConnected('Η σύνδεση με το Microsoft 365 έληξε. Συνδεθείτε ξανά.');
        }
        try {
            $tokens = self::tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh, 'scope' => implode(' ', self::CONNECTOR_SCOPES)]);
        } catch (RuntimeException $e) {
            db()->update('oauth_accounts', ['last_error' => mb_substr($e->getMessage(), 0, 255)], 'id = ?', [$acc['id']]);
            if (str_contains($e->getMessage(), 'invalid_grant') || str_contains($e->getMessage(), 'AADSTS')) {
                self::disconnect($userId);
                throw new NotConnected('Η σύνδεση με το Microsoft 365 έληξε ή ανακλήθηκε. Συνδεθείτε ξανά.');
            }
            throw $e;
        }
        db()->update('oauth_accounts', [
            'access_token'     => Crypto::encrypt((string) $tokens['access_token']),
            'refresh_token'    => Crypto::encrypt((string) ($tokens['refresh_token'] ?? $refresh)),
            'token_expires_at' => date('Y-m-d H:i:s', time() + (int) ($tokens['expires_in'] ?? 3600) - 60),
            'last_error'       => null,
        ], 'id = ?', [$acc['id']]);
        return (string) $tokens['access_token'];
    }

    // ------------------------------------------------------------------ Graph

    /**
     * Κλήση στο Microsoft Graph εκ μέρους του χρήστη.
     * @param string $path π.χ. /me/messages (σχετικό στο v1.0)
     */
    public static function graph(int $userId, string $method, string $path, array $query = [], ?array $body = null, array $headers = []): array
    {
        if (MicrosoftFake::enabled()) {
            return MicrosoftFake::graph($method, $path, $query, $body);
        }
        $url = self::GRAPH . $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $headers[] = 'Authorization: Bearer ' . self::accessToken($userId);
        $headers[] = 'Accept: application/json';
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        [$status, $raw] = self::http($method, $url, $headers, $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
        $data = $raw !== '' ? json_decode($raw, true) : [];
        if ($status === 401) {
            self::disconnect($userId);
            throw new NotConnected('Η Microsoft απέρριψε τη σύνδεση. Συνδεθείτε ξανά.');
        }
        if ($status >= 400) {
            $msg = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            throw new RuntimeException('Microsoft 365: ' . ($msg !== '' ? $msg : "σφάλμα HTTP {$status}"));
        }
        return is_array($data) ? $data : [];
    }

    // ------------------------------------------------------------------ δικαιώματα εφαρμογής (κοινόχρηστα mailbox tickets)

    /**
     * Token εφαρμογής (client credentials) για Microsoft Graph: χρειάζεται συγκεκριμένο κατάλογο (όχι common/organizations)
     * και application permissions Mail.ReadWrite + Mail.Send με admin consent στο Azure.
     */
    public static function appToken(bool $fresh = false): string
    {
        if (!self::configured()) {
            throw new RuntimeException('Δεν έχει ρυθμιστεί η εφαρμογή Microsoft (Ρυθμίσεις → Microsoft 365).');
        }
        if (!self::singleTenant()) {
            throw new RuntimeException('Για κοινόχρηστα mailbox ορίστε στο Ρυθμίσεις → Microsoft 365 τον κατάλογο (Directory / tenant ID) αντί για «organizations».');
        }
        // Το token κρατιέται κρυπτογραφημένο εκτός ιστορικού ρυθμίσεων (δεν είναι ρύθμιση)
        $cached = json_decode((string) Crypto::decrypt((string) db()->value("SELECT value FROM settings WHERE `key` = 'ms_app_token'")), true);
        if (!$fresh && is_array($cached) && ($cached['exp'] ?? 0) > time() + 120 && ($cached['client'] ?? '') === self::setting('ms_client_id')) {
            return (string) $cached['token'];
        }
        $data = self::tokenRequest(['grant_type' => 'client_credentials', 'scope' => 'https://graph.microsoft.com/.default']);
        db()->query("INSERT INTO settings (`key`, value) VALUES ('ms_app_token', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [Crypto::encrypt((string) json_encode([
            'token' => $data['access_token'], 'exp' => time() + (int) ($data['expires_in'] ?? 3600), 'client' => self::setting('ms_client_id'),
        ]))]);
        return (string) $data['access_token'];
    }

    /** Κλήση Graph με τα δικαιώματα της εφαρμογής (π.χ. /users/support@…/messages) */
    public static function appGraph(string $method, string $path, array $query = [], ?array $body = null, array $headers = []): array
    {
        $url = self::GRAPH . $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        for ($try = 0; $try < 2; $try++) {
            $h = array_merge($headers, ['Authorization: Bearer ' . self::appToken($try > 0), 'Accept: application/json']);
            if ($body !== null) {
                $h[] = 'Content-Type: application/json';
            }
            [$status, $raw] = self::http($method, $url, $h, $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
            // 401: έληξε το token. 403: ίσως token παλιότερο από το admin consent (δεν έχει ακόμα τους ρόλους) → ξανά με νέο token
            if ($status !== 401 && $status !== 403) {
                break;
            }
        }
        $data = $raw !== '' ? json_decode($raw, true) : [];
        if ($status >= 400) {
            $msg = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            if ($status === 403) {
                $msg = 'Η εφαρμογή δεν έχει δικαίωμα πρόσβασης στο mailbox (χρειάζονται Mail.ReadWrite και Mail.Send ως application permissions με admin consent· μετά το consent η Microsoft μπορεί να θέλει λίγα λεπτά, και τυχόν Application Access Policy του Exchange πρέπει να περιλαμβάνει το mailbox). ' . $msg;
            }
            throw new RuntimeException('Microsoft 365: ' . ($msg !== '' ? trim($msg) : "σφάλμα HTTP {$status}"));
        }
        return is_array($data) ? $data : [];
    }

    /** @return array{0: int, 1: string} */
    private static function http(string $method, string $url, array $headers, ?string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        // Windows χωρίς curl.cainfo: πιστοποιητικά από το store του συστήματος (ο έλεγχος TLS μένει ενεργός)
        if (PHP_OS_FAMILY === 'Windows' && !ini_get('curl.cainfo') && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Δεν ήταν δυνατή η επικοινωνία με τη Microsoft: ' . $error);
        }
        return [$status, (string) $raw];
    }
}
