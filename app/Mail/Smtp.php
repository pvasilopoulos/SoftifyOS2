<?php
declare(strict_types=1);

namespace App\Mail;

use RuntimeException;

/** Ελάχιστος πελάτης SMTP: SSL ή STARTTLS, AUTH LOGIN/PLAIN, ένας ή περισσότεροι παραλήπτες */
final class Smtp
{
    /** @var resource|null */
    private $sock = null;

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption,
        private int $timeout = 15
    ) {
    }

    public function connect(): void
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new RuntimeException("Αποτυχία σύνδεσης στο {$this->host}:{$this->port} ({$errstr}).");
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;
        $this->expect(220);
        $ehlo = $this->ehlo();
        if ($this->encryption === 'tls') {
            if (!str_contains(strtoupper($ehlo), 'STARTTLS')) {
                throw new RuntimeException('Ο διακομιστής δεν υποστηρίζει STARTTLS. Δοκιμάστε SSL/TLS ή άλλη θύρα.');
            }
            $this->cmd('STARTTLS', 220);
            if (!@stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Αποτυχία TLS (πιστοποιητικό ή έκδοση TLS).');
            }
            $this->ehlo();
        }
    }

    public function auth(string $user, string $pass): void
    {
        $r = $this->cmd('AUTH LOGIN', [334, 504, 502]);
        if ((int) substr($r, 0, 3) !== 334) {
            $this->cmd('AUTH PLAIN ' . base64_encode("\0{$user}\0{$pass}"), 235, 'Λάθος όνομα χρήστη ή κωδικός SMTP.');
            return;
        }
        $this->cmd(base64_encode($user), 334);
        $this->cmd(base64_encode($pass), 235, 'Λάθος όνομα χρήστη ή κωδικός SMTP.');
    }

    /** @param string|string[] $to */
    public function send(string $from, string|array $to, string $message): void
    {
        $this->cmd('MAIL FROM:<' . $from . '>', 250);
        foreach ((array) $to as $rcpt) {
            if (preg_match('/[\r\n<>]/', (string) $rcpt)) {
                throw new RuntimeException('Μη έγκυρη διεύθυνση παραλήπτη.');
            }
            $this->cmd('RCPT TO:<' . $rcpt . '>', [250, 251]);
        }
        $this->cmd('DATA', 354);
        // dot-stuffing και CRLF
        $message = preg_replace("/(?<!\r)\n/", "\r\n", $message);
        $message = preg_replace('/^\./m', '..', (string) $message);
        fwrite($this->sock, $message . "\r\n.\r\n");
        $this->expect(250);
    }

    public function quit(): void
    {
        if ($this->sock) {
            @fwrite($this->sock, "QUIT\r\n");
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    private function ehlo(): string
    {
        $name = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? gethostname() ?: 'localhost')) ?: 'localhost';
        return $this->cmd('EHLO ' . $name, 250);
    }

    private function cmd(string $line, int|array $expect, ?string $error = null): string
    {
        fwrite($this->sock, $line . "\r\n");
        return $this->expect($expect, $error);
    }

    private function expect(int|array $codes, ?string $error = null): string
    {
        $resp = '';
        while (($line = fgets($this->sock, 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ($resp === '') {
            throw new RuntimeException('Ο διακομιστής SMTP δεν απάντησε (λήξη χρόνου).');
        }
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, (array) $codes, true)) {
            throw new RuntimeException($error ?? ('Απάντηση SMTP: ' . trim(mb_substr($resp, 0, 200))));
        }
        return $resp;
    }
}
