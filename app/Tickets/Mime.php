<?php
declare(strict_types=1);

namespace App\Tickets;

use RuntimeException;

/** Δημιουργία μηνύματος MIME (HTML + κείμενο + συνημμένα) με headers για threading */
final class Mime
{
    /**
     * $m: from [email, name], to[], cc[], subject, html, text, message_id, in_reply_to, references[], reply_to, attachments [[name, mime, data]], auto (bool)
     * Το Bcc δεν γράφεται στα headers (μόνο στους παραλήπτες SMTP).
     */
    public static function build(array $m): string
    {
        foreach (['subject', 'message_id', 'in_reply_to', 'reply_to'] as $k) {
            if (isset($m[$k]) && preg_match('/[\r\n]/', (string) $m[$k])) {
                throw new RuntimeException('Μη έγκυρα στοιχεία μηνύματος.');
            }
        }
        $addr = static fn (string $email, string $name = '') => ($name !== '' ? self::encode(str_replace(['"', "\r", "\n"], '', $name)) . ' ' : '') . '<' . $email . '>';
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $addr($m['from'][0], $m['from'][1] ?? ''),
            'To: ' . implode(', ', array_map(static fn ($a) => '<' . $a . '>', $m['to'])),
        ];
        if (!empty($m['cc'])) {
            $headers[] = 'Cc: ' . implode(', ', array_map(static fn ($a) => '<' . $a . '>', $m['cc']));
        }
        if (!empty($m['reply_to'])) {
            $headers[] = 'Reply-To: <' . $m['reply_to'] . '>';
        }
        $headers[] = 'Subject: ' . self::encode((string) $m['subject']);
        $headers[] = 'Message-ID: <' . $m['message_id'] . '>';
        if (!empty($m['in_reply_to'])) {
            $headers[] = 'In-Reply-To: <' . trim((string) $m['in_reply_to'], '<>') . '>';
        }
        if (!empty($m['references'])) {
            $refs = array_slice(array_values(array_filter(array_map(static fn ($r) => trim((string) $r, '<> '), $m['references']), static fn ($r) => $r !== '' && !preg_match('/[\r\n\s<>]/', $r))), -20);
            if ($refs) {
                $headers[] = 'References: ' . implode(' ', array_map(static fn ($r) => '<' . $r . '>', $refs));
            }
        }
        $headers[] = 'MIME-Version: 1.0';
        if (!empty($m['auto'])) {
            $headers[] = 'Auto-Submitted: auto-replied';
            $headers[] = 'X-Auto-Response-Suppress: All';
        }
        $alt = 'a' . bin2hex(random_bytes(10));
        $body = "--{$alt}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode((string) $m['text']))
            . "--{$alt}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode((string) $m['html']))
            . "--{$alt}--\r\n";
        if (empty($m['attachments'])) {
            return implode("\r\n", $headers) . "\r\nContent-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n" . $body;
        }
        $mix = 'm' . bin2hex(random_bytes(10));
        $out = implode("\r\n", $headers) . "\r\nContent-Type: multipart/mixed; boundary=\"{$mix}\"\r\n\r\n"
            . "--{$mix}\r\nContent-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n" . $body;
        foreach ($m['attachments'] as [$name, $mime, $data]) {
            $name = self::encode(str_replace(['"', "\r", "\n"], '', (string) $name));
            $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string) $mime) ? $mime : 'application/octet-stream';
            $out .= "--{$mix}\r\nContent-Type: {$mime}; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode((string) $data));
        }
        return $out . "--{$mix}--\r\n";
    }

    public static function encode(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    public static function newId(string $domain, string $prefix = 'tk'): string
    {
        $domain = preg_replace('/[^a-z0-9.\-]/i', '', $domain) ?: 'localhost';
        return $prefix . '.' . date('YmdHis') . '.' . bin2hex(random_bytes(8)) . '@' . $domain;
    }
}
