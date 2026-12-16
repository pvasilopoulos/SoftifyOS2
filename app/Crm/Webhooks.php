<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Εξερχόμενα webhooks.
 *
 * Κάθε αποστολή είναι POST application/json με headers:
 *   X-Softify-Event:      deal.won
 *   X-Softify-Delivery:   <uuid>
 *   X-Softify-Timestamp:  <unix>
 *   X-Softify-Signature:  sha256=<hex HMAC-SHA256 του "timestamp.body" με το secret>
 *
 * Οι αποστολές γίνονται μετά την απάντηση στον browser (shutdown), ώστε να μην καθυστερεί η εφαρμογή.
 * Μετά από 20 συνεχόμενες αποτυχίες το webhook απενεργοποιείται.
 */
final class Webhooks
{
    private static array $queue = [];
    private static bool $registered = false;

    public static function dispatch(string $event, array $payload): void
    {
        $hooks = db()->all('SELECT * FROM crm_webhooks WHERE tenant_id = ? AND active = 1', [Tenant::id()]);
        foreach ($hooks as $h) {
            $events = json_decode((string) $h['events'], true) ?: [];
            if (in_array('*', $events, true) || in_array($event, $events, true)) {
                self::$queue[] = [$h, $event, $payload];
            }
        }
        if (self::$queue && !self::$registered) {
            self::$registered = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    public static function flush(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        while ($item = array_shift(self::$queue)) {
            [$hook, $event, $payload] = $item;
            try {
                self::deliver($hook, $event, $payload);
            } catch (\Throwable) {
                // συνεχίζουμε με τα υπόλοιπα
            }
        }
    }

    /** Άμεση αποστολή + καταγραφή. Επιστρέφει τη γραμμή delivery. */
    public static function deliver(array $hook, string $event, array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = (string) time();
        $headers = [
            'X-Softify-Event'     => $event,
            'X-Softify-Delivery'  => uuid4(),
            'X-Softify-Timestamp' => $ts,
            'X-Softify-Signature' => 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, (string) $hook['secret']),
        ];
        $res = self::send((string) $hook['url'], $body, $headers);
        $ok = $res['status'] >= 200 && $res['status'] < 300;

        $id = db()->insert('crm_webhook_deliveries', [
            'webhook_id'  => $hook['id'],
            'event'       => $event,
            'payload'     => $body,
            'status_code' => $res['status'] ?: null,
            'response'    => mb_substr($res['body'], 0, 1000),
            'error'       => $res['error'] ? mb_substr($res['error'], 0, 255) : null,
            'duration_ms' => $res['ms'],
            'created_at'  => now(),
        ]);
        db()->query(
            'UPDATE crm_webhooks SET last_status = ?, last_sent_at = ?, failure_count = ?, active = IF(? >= 20, 0, active) WHERE id = ?',
            [$res['status'] ?: 0, now(), $ok ? 0 : (int) $hook['failure_count'] + 1, $ok ? 0 : (int) $hook['failure_count'] + 1, $hook['id']]
        );
        // Διατήρηση των 200 τελευταίων αποστολών ανά webhook
        db()->query(
            'DELETE FROM crm_webhook_deliveries WHERE webhook_id = ? AND id < (SELECT m FROM (SELECT MIN(id) AS m FROM (SELECT id FROM crm_webhook_deliveries WHERE webhook_id = ? ORDER BY id DESC LIMIT 200) x) y)',
            [$hook['id'], $hook['id']]
        );
        return ['id' => $id, 'ok' => $ok] + $res;
    }

    /** Απλό POST JSON (για την ενέργεια αυτοματισμού "webhook") */
    public static function post(string $url, array $payload): array
    {
        return self::send($url, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), []);
    }

    /** @return array{status:int, body:string, error:?string, ms:int} */
    public static function send(string $url, string $body, array $headers): array
    {
        $start = microtime(true);
        if ($err = self::urlError($url)) {
            return ['status' => 0, 'body' => '', 'error' => $err, 'ms' => 0];
        }
        $lines = ['Content-Type: application/json', 'User-Agent: SoftifyOS-Webhooks/1.0'];
        foreach ($headers as $k => $v) {
            $lines[] = "{$k}: {$v}";
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $lines,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ]);
            $resp = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = $resp === false ? curl_error($ch) : null;
            curl_close($ch);
            return ['status' => $status, 'body' => (string) ($resp ?: ''), 'error' => $error, 'ms' => (int) round((microtime(true) - $start) * 1000)];
        }

        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $lines), 'content' => $body,
            'timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0,
        ]]);
        $resp = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1];
            }
        }
        return ['status' => $status, 'body' => (string) ($resp ?: ''), 'error' => $resp === false ? 'Αποτυχία σύνδεσης' : null, 'ms' => (int) round((microtime(true) - $start) * 1000)];
    }

    /**
     * Προστασία SSRF: μόνο http/https, και όχι ιδιωτικές/εσωτερικές διευθύνσεις
     * εκτός αν η ρύθμιση πλατφόρμας webhooks_allow_private = 1 (π.χ. τοπική ανάπτυξη).
     */
    public static function urlError(string $url): ?string
    {
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return 'Μη έγκυρο URL (μόνο http/https)';
        }
        if (setting('webhooks_allow_private', '0') === '1') {
            return null;
        }
        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return 'Δεν βρέθηκε ο διακομιστής';
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'Δεν επιτρέπονται εσωτερικές/ιδιωτικές διευθύνσεις';
            }
        }
        return null;
    }
}
