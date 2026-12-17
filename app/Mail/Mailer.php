<?php
declare(strict_types=1);

namespace App\Mail;

use App\Core\Crypto;
use App\Core\Settings;
use App\Integrations\Microsoft;
use RuntimeException;
use Throwable;

/**
 * Αποστολή email της εφαρμογής (επαναφορά κωδικού, προσκλήσεις, σύνοψη ειδοποιήσεων, δοκιμή).
 * Οδηγοί: off · smtp (SSL/STARTTLS, AUTH LOGIN) · microsoft (Graph /me/sendMail από συνδεδεμένο λογαριασμό) · log (αρχείο, για δοκιμές).
 */
final class Mailer
{
    public const DRIVERS = [
        'off'       => ['Απενεργοποιημένο', 'Η εφαρμογή δεν στέλνει email.'],
        'smtp'      => ['SMTP', 'Οποιοσδήποτε διακομιστής email (Plesk, Gmail, Microsoft 365 SMTP κ.ά.).'],
        'microsoft' => ['Microsoft 365', 'Αποστολή από το γραμματοκιβώτιο ενός συνδεδεμένου λογαριασμού Microsoft.'],
        'log'       => ['Αρχείο (δοκιμές)', 'Τα email γράφονται στο storage/logs/mail.log αντί να σταλούν.'],
    ];
    public const ENCRYPTIONS = ['tls' => 'STARTTLS (θύρα 587)', 'ssl' => 'SSL/TLS (θύρα 465)', 'none' => 'Χωρίς κρυπτογράφηση'];
    public const KEYS = ['mail_driver', 'mail_from_address', 'mail_from_name', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'mail_ms_user', 'app_url'];

    public static function config(): array
    {
        $c = [];
        foreach (self::KEYS as $k) {
            try {
                $c[$k] = (string) Settings::get($k, '');
            } catch (Throwable) {
                $c[$k] = '';
            }
        }
        $c['mail_driver'] = isset(self::DRIVERS[$c['mail_driver']]) ? $c['mail_driver'] : 'off';
        $c['smtp_port'] = $c['smtp_port'] !== '' ? $c['smtp_port'] : '587';
        $c['smtp_encryption'] = isset(self::ENCRYPTIONS[$c['smtp_encryption']]) ? $c['smtp_encryption'] : 'tls';
        $c['mail_from_name'] = $c['mail_from_name'] !== '' ? $c['mail_from_name'] : (string) setting('app_name', 'SoftifyOS');
        return $c;
    }

    public static function enabled(): bool
    {
        $c = self::config();
        return $c['mail_driver'] !== 'off' && ($c['mail_driver'] === 'microsoft' || $c['mail_from_address'] !== '');
    }

    /**
     * Αποστολή. Επιστρέφει null αν στάλθηκε, αλλιώς το σφάλμα (καταγράφεται στο mail_log).
     * $html: πλήρες HTML σώμα· $text: απλό κείμενο (δημιουργείται από το HTML αν λείπει).
     */
    public static function send(string $to, string $subject, string $html, ?string $text = null, string $kind = 'other'): ?string
    {
        $c = self::config();
        $to = trim($to);
        $error = null;
        try {
            if ($c['mail_driver'] === 'off') {
                throw new RuntimeException('Η αποστολή email είναι απενεργοποιημένη.');
            }
            if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to)) {
                throw new RuntimeException('Μη έγκυρη διεύθυνση παραλήπτη.');
            }
            $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));
            $text ??= self::toText($html);
            match ($c['mail_driver']) {
                'smtp'      => self::viaSmtp($c, $to, $subject, $html, $text),
                'microsoft' => self::viaMicrosoft($c, $to, $subject, $html),
                'log'       => self::viaLog($c, $to, $subject, $text),
            };
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 480);
        }
        try {
            db()->insert('mail_log', [
                'to_address' => mb_substr($to, 0, 190), 'subject' => mb_substr($subject, 0, 200), 'kind' => $kind,
                'driver' => $c['mail_driver'], 'status' => $error ? 'failed' : 'sent', 'error' => $error, 'created_at' => now(),
            ]);
        } catch (Throwable) {
        }
        return $error;
    }

    /** Τυποποιημένο email: τίτλος, παράγραφοι, προαιρετικό κουμπί */
    public static function template(string $title, array $paragraphs, ?string $buttonLabel = null, ?string $buttonUrl = null, string $footer = ''): string
    {
        $app = e((string) setting('app_name', 'SoftifyOS'));
        $color = \App\Core\Branding::color(0);
        $body = '';
        foreach ($paragraphs as $p) {
            $body .= '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#334155">' . $p . '</p>';
        }
        $button = $buttonLabel && $buttonUrl
            ? '<p style="margin:22px 0"><a href="' . e($buttonUrl) . '" style="display:inline-block;background:' . $color . ';color:#fff;text-decoration:none;font-weight:600;padding:11px 22px;border-radius:9px">' . e($buttonLabel) . '</a></p>'
              . '<p style="margin:0 0 14px;font-size:12.5px;color:#64748b">Αν το κουμπί δεν λειτουργεί, αντιγράψτε τη διεύθυνση:<br><span style="word-break:break-all">' . e($buttonUrl) . '</span></p>'
            : '';
        return '<!DOCTYPE html><html lang="el"><body style="margin:0;background:#f1f5f9;font-family:Segoe UI,Arial,sans-serif">'
            . '<div style="max-width:560px;margin:0 auto;padding:28px 16px">'
            . '<div style="font-weight:800;font-size:18px;color:' . $color . ';margin:0 0 14px">' . $app . '</div>'
            . '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:26px">'
            . '<h1 style="margin:0 0 16px;font-size:20px;color:#0f172a">' . e($title) . '</h1>' . $body . $button . '</div>'
            . '<p style="font-size:12px;color:#94a3b8;margin:14px 4px">' . ($footer !== '' ? $footer : 'Αυτόματο μήνυμα από το ' . $app . '.') . '</p>'
            . '</div></body></html>';
    }

    /** Απόλυτο URL για σύνδεσμο σε email */
    public static function absoluteUrl(string $path): string
    {
        $base = rtrim((string) setting('app_url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . \App\Core\App::$basePath;
        }
        return $base . $path;
    }

    public static function toText(string $html): string
    {
        $html = preg_replace('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html);
        $html = preg_replace('#<(br|/p|/h1|/div)[^>]*>#i', "\n", (string) $html);
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8'));
    }

    // ------------------------------------------------------------------ οδηγοί

    private static function viaLog(array $c, string $to, string $subject, string $text): void
    {
        $dir = BASE_PATH . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $entry = '[' . date('c') . "] To: {$to}\nFrom: {$c['mail_from_name']} <{$c['mail_from_address']}>\nSubject: {$subject}\n\n{$text}\n\n" . str_repeat('-', 60) . "\n";
        if (@file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Δεν γράφτηκε το storage/logs/mail.log.');
        }
    }

    private static function viaMicrosoft(array $c, string $to, string $subject, string $html): void
    {
        $uid = (int) $c['mail_ms_user'];
        if (!$uid) {
            throw new RuntimeException('Δεν έχει οριστεί λογαριασμός Microsoft αποστολής.');
        }
        Microsoft::graph($uid, 'POST', '/me/sendMail', [], [
            'message' => [
                'subject'      => $subject,
                'body'         => ['contentType' => 'HTML', 'content' => $html],
                'toRecipients' => [['emailAddress' => ['address' => $to]]],
            ],
            'saveToSentItems' => false,
        ]);
    }

    private static function viaSmtp(array $c, string $to, string $subject, string $html, string $text): void
    {
        if ($c['smtp_host'] === '' || $c['mail_from_address'] === '') {
            throw new RuntimeException('Συμπληρώστε διακομιστή SMTP και διεύθυνση αποστολέα.');
        }
        $smtp = new Smtp($c['smtp_host'], (int) $c['smtp_port'], $c['smtp_encryption'], 15);
        try {
            $smtp->connect();
            if ($c['smtp_username'] !== '') {
                $smtp->auth($c['smtp_username'], (string) Crypto::decrypt($c['smtp_password']));
            }
            $smtp->send($c['mail_from_address'], $to, self::mime($c, $to, $subject, $html, $text));
        } finally {
            $smtp->quit();
        }
    }

    private static function mime(array $c, string $to, string $subject, string $html, string $text): string
    {
        $enc = static fn (string $s) => preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
        $boundary = 'b' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($c['mail_from_address'], '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $enc(str_replace(['"', "\r", "\n"], '', $c['mail_from_name'])) . ' <' . $c['mail_from_address'] . '>',
            'To: <' . $to . '>',
            'Subject: ' . $enc($subject),
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        return implode("\r\n", $headers) . "\r\n\r\n"
            . "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "\r\n"
            . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n"
            . "--{$boundary}--\r\n";
    }
}
