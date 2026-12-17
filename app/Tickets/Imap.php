<?php
declare(strict_types=1);

namespace App\Tickets;

use RuntimeException;

/** Ελάχιστος πελάτης IMAP (χωρίς την επέκταση imap): SSL/STARTTLS, LOGIN, αδιάβαστα, λήψη, σήμανση ως αναγνωσμένο */
final class Imap
{
    /** @var resource|null */
    private $sock = null;
    private int $tag = 0;

    public function __construct(private string $host, private int $port, private string $secure = 'ssl', private int $timeout = 20)
    {
    }

    public function connect(string $user, string $pass): void
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $remote = ($this->secure === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new RuntimeException("Αποτυχία σύνδεσης IMAP στο {$this->host}:{$this->port} ({$errstr}).");
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;
        $greeting = (string) fgets($sock, 2048);
        if (!str_starts_with($greeting, '* OK')) {
            throw new RuntimeException('Ο διακομιστής IMAP δεν απάντησε σωστά.');
        }
        if ($this->secure === 'tls') {
            $this->command('STARTTLS');
            if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Αποτυχία TLS στο IMAP.');
            }
        }
        $this->command('LOGIN ' . self::quote($user) . ' ' . self::quote($pass), 'Λάθος όνομα χρήστη ή κωδικός IMAP.');
    }

    public function select(string $folder = 'INBOX'): void
    {
        $this->command('SELECT ' . self::quote($folder), 'Ο φάκελος «' . $folder . '» δεν βρέθηκε.');
    }

    /** UIDs αδιάβαστων μηνυμάτων */
    public function unseen(int $limit = 25): array
    {
        $lines = $this->command('UID SEARCH UNSEEN');
        foreach ($lines as $l) {
            if (str_starts_with($l, '* SEARCH')) {
                $ids = array_map('intval', array_filter(explode(' ', trim(substr($l, 8)))));
                sort($ids);
                return array_slice($ids, 0, $limit);
            }
        }
        return [];
    }

    /** Ολόκληρο το μήνυμα (χωρίς να σημειωθεί ως αναγνωσμένο) */
    public function fetch(int $uid, int $maxBytes = 30 * 1024 * 1024): string
    {
        $tag = $this->send("UID FETCH {$uid} (RFC822.SIZE BODY.PEEK[])");
        $raw = '';
        while (($line = fgets($this->sock, 8192)) !== false) {
            if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
                $len = (int) $m[1];
                if ($len > $maxBytes) {
                    throw new RuntimeException('Το email ξεπερνά το μέγιστο μέγεθος.');
                }
                $raw = '';
                while (strlen($raw) < $len) {
                    $chunk = fread($this->sock, min(65536, $len - strlen($raw)));
                    if ($chunk === false || $chunk === '') {
                        throw new RuntimeException('Η λήψη του email διακόπηκε.');
                    }
                    $raw .= $chunk;
                }
                continue;
            }
            if (str_starts_with($line, $tag . ' ')) {
                if (!str_starts_with($line, $tag . ' OK')) {
                    throw new RuntimeException('Αποτυχία λήψης email: ' . trim(substr($line, strlen($tag) + 1)));
                }
                break;
            }
        }
        return $raw;
    }

    public function markSeen(int $uid): void
    {
        $this->command("UID STORE {$uid} +FLAGS (\\Seen)");
    }

    public function logout(): void
    {
        if ($this->sock) {
            @fwrite($this->sock, 'z LOGOUT' . "\r\n");
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    private function send(string $cmd): string
    {
        $tag = 'a' . (++$this->tag);
        fwrite($this->sock, $tag . ' ' . $cmd . "\r\n");
        return $tag;
    }

    /** @return string[] γραμμές απάντησης */
    private function command(string $cmd, ?string $error = null): array
    {
        $tag = $this->send($cmd);
        $lines = [];
        while (($line = fgets($this->sock, 8192)) !== false) {
            if (str_starts_with($line, $tag . ' ')) {
                if (!str_starts_with($line, $tag . ' OK')) {
                    throw new RuntimeException($error ?? ('IMAP: ' . trim(substr($line, strlen($tag) + 1))));
                }
                return $lines;
            }
            $lines[] = rtrim($line, "\r\n");
        }
        throw new RuntimeException('Ο διακομιστής IMAP δεν απάντησε (λήξη χρόνου).');
    }

    private static function quote(string $s): string
    {
        if (preg_match('/[\r\n\0]/', $s)) {
            throw new RuntimeException('Μη έγκυροι χαρακτήρες.');
        }
        return '"' . addcslashes($s, '"\\') . '"';
    }
}
