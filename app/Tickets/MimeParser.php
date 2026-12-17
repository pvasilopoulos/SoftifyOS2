<?php
declare(strict_types=1);

namespace App\Tickets;

/**
 * Ανάλυση email (RFC 822 / MIME) από IMAP σε κανονική μορφή για την εισαγωγή tickets:
 * headers, αποστολέας, παραλήπτες, θέμα, Message-ID, In-Reply-To, References, κείμενο, HTML, συνημμένα (και inline με Content-ID).
 */
final class MimeParser
{
    private const MAX_PARTS = 200;

    /** @return array{headers: array, subject: string, from: array, to: array, cc: array, reply_to: ?string, message_id: ?string, in_reply_to: ?string, references: array, date: ?string, text: string, html: string, attachments: array} */
    public static function parse(string $raw): array
    {
        [$headers, $body] = self::split($raw);
        $out = ['text' => '', 'html' => '', 'attachments' => []];
        $count = 0;
        self::walk($headers, $body, $out, $count, 0);
        $from = self::addresses($headers['from'][0] ?? '');
        $refs = preg_split('/\s+/', trim((string) ($headers['references'][0] ?? '')));
        return [
            'headers'     => $headers,
            'subject'     => self::decodeHeader($headers['subject'][0] ?? ''),
            'from'        => $from[0] ?? ['', ''],
            'to'          => self::addresses(implode(',', $headers['to'] ?? [])),
            'cc'          => self::addresses(implode(',', $headers['cc'] ?? [])),
            'reply_to'    => self::addresses($headers['reply-to'][0] ?? '')[0][0] ?? null,
            'message_id'  => self::id($headers['message-id'][0] ?? ''),
            'in_reply_to' => self::id($headers['in-reply-to'][0] ?? ''),
            'references'  => array_values(array_filter(array_map([self::class, 'id'], $refs ?: []))),
            'date'        => isset($headers['date'][0]) && strtotime($headers['date'][0]) ? date('Y-m-d H:i:s', (int) strtotime($headers['date'][0])) : null,
            'text'        => $out['text'],
            'html'        => $out['html'],
            'attachments' => $out['attachments'],
        ];
    }

    /** Headers (πεζά ονόματα => λίστα τιμών) και σώμα */
    public static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);
        $head = (string) preg_replace("/\n[ \t]+/", ' ', $head);
        $headers = [];
        foreach (explode("\n", $head) as $line) {
            if (preg_match('/^([\w-]+):\s*(.*)$/', $line, $m)) {
                $headers[strtolower($m[1])][] = trim($m[2]);
            }
        }
        return [$headers, $body];
    }

    private static function walk(array $headers, string $body, array &$out, int &$count, int $depth): void
    {
        if (++$count > self::MAX_PARTS || $depth > 8) {
            return;
        }
        $ct = self::param($headers['content-type'][0] ?? 'text/plain');
        $type = strtolower($ct['value'] ?: 'text/plain');
        if (str_starts_with($type, 'multipart/') && !empty($ct['boundary'])) {
            $parts = explode('--' . $ct['boundary'], $body);
            array_shift($parts);
            foreach ($parts as $p) {
                if (str_starts_with($p, '--')) {
                    break;
                }
                [$h, $b] = self::split(ltrim($p, "\n"));
                self::walk($h, $b, $out, $count, $depth + 1);
            }
            return;
        }
        $data = self::decodeBody($body, strtolower(trim($headers['content-transfer-encoding'][0] ?? '')));
        $disp = self::param($headers['content-disposition'][0] ?? '');
        $name = self::decodeHeader((string) ($disp['filename'] ?? $ct['name'] ?? ''));
        $cid = self::id($headers['content-id'][0] ?? '');
        $isAttachment = strtolower($disp['value']) === 'attachment' || ($name !== '' && !in_array($type, ['text/plain', 'text/html'], true)) || ($cid && !str_starts_with($type, 'text/'));
        if ($type === 'message/rfc822' && !$isAttachment) {
            $isAttachment = true;
            $name = $name ?: 'μήνυμα.eml';
        }
        if (!$isAttachment && ($type === 'text/plain' || $type === 'text/html')) {
            $text = self::charset($data, (string) ($ct['charset'] ?? 'utf-8'));
            if ($type === 'text/html' && $out['html'] === '') {
                $out['html'] = $text;
            } elseif ($type === 'text/plain' && $out['text'] === '') {
                $out['text'] = $text;
            }
            return;
        }
        if ($data === '') {
            return;
        }
        $out['attachments'][] = [
            'name'   => $name !== '' ? $name : ('συνημμένο' . ($cid ? '-' . substr(md5($cid), 0, 6) : '') . self::extFor($type)),
            'mime'   => $type,
            'data'   => $data,
            'cid'    => $cid,
            'inline' => $cid !== null && strtolower($disp['value']) !== 'attachment',
        ];
    }

    private static function decodeBody(string $body, string $enc): string
    {
        return match ($enc) {
            'base64'           => (string) base64_decode((string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $body)),
            'quoted-printable' => quoted_printable_decode(str_replace("\n", "\r\n", $body)),
            default            => $body,
        };
    }

    public static function charset(string $s, string $charset): string
    {
        $charset = strtolower(trim($charset, "\"' "));
        if ($charset === '' || $charset === 'utf-8' || $charset === 'us-ascii') {
            return mb_check_encoding($s, 'UTF-8') ? $s : (string) mb_convert_encoding($s, 'UTF-8', 'ISO-8859-7');
        }
        $map = ['windows-1253' => 'Windows-1253', 'cp1253' => 'Windows-1253', 'iso-8859-7' => 'ISO-8859-7', 'greek' => 'ISO-8859-7'];
        $from = $map[$charset] ?? $charset;
        $r = @iconv($from, 'UTF-8//IGNORE', $s);
        return $r !== false ? $r : (string) mb_convert_encoding($s, 'UTF-8', 'auto');
    }

    /** «text/plain; charset="utf-8"; name=a.pdf» → [value, charset, name, …] */
    public static function param(string $h): array
    {
        $parts = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $h) ?: [];
        $out = ['value' => trim((string) array_shift($parts))];
        $cont = [];
        foreach ($parts as $p) {
            if (!str_contains($p, '=')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode('=', $p, 2));
            $k = strtolower($k);
            $v = trim($v, '"');
            // RFC 2231: filename*=utf-8''%CE%91… και filename*0*=…
            if (preg_match('/^(\w+)\*(\d+)?\*?$/', $k, $m)) {
                $cont[$m[1]][(int) ($m[2] ?? 0)] = $v;
                continue;
            }
            $out[$k] = $v;
        }
        foreach ($cont as $k => $pieces) {
            ksort($pieces);
            $v = implode('', $pieces);
            if (preg_match("/^([\w-]+)'[^']*'(.*)$/", $v, $m)) {
                $v = self::charset(rawurldecode($m[2]), $m[1]);
            } else {
                $v = rawurldecode($v);
            }
            $out[$k] = $v;
        }
        return $out;
    }

    /** =?UTF-8?B?…?= / =?iso-8859-7?Q?…?= */
    public static function decodeHeader(string $s): string
    {
        $s = (string) preg_replace('/\?=\s+=\?/', '?==?', $s);
        $r = (string) preg_replace_callback('/=\?([^?]+)\?([BbQq])\?([^?]*)\?=/', static function ($m) {
            $data = strtoupper($m[2]) === 'B' ? (string) base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));
            return self::charset($data, $m[1]);
        }, $s);
        return trim(mb_check_encoding($r, 'UTF-8') ? $r : self::charset($r, 'iso-8859-7'));
    }

    /** «"Όνομα" <a@b.gr>, c@d.gr» → [[email, όνομα], …] */
    public static function addresses(string $h): array
    {
        $h = self::decodeHeader($h);
        $out = [];
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $h) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(.*)<([^>]+)>\s*$/', $part, $m)) {
                $email = mb_strtolower(trim($m[2]));
                $name = trim(trim($m[1]), "\"' ");
            } else {
                $email = mb_strtolower(trim($part, '<> '));
                $name = '';
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = [$email, $name];
            }
        }
        return $out;
    }

    public static function id(string $s): ?string
    {
        $s = trim($s);
        if (preg_match('/<([^>\s]+)>/', $s, $m)) {
            $s = $m[1];
        }
        $s = trim($s, '<> ');
        return $s !== '' && strlen($s) <= 250 && !preg_match('/[\s\r\n]/', $s) ? $s : null;
    }

    private static function extFor(string $mime): string
    {
        return match ($mime) {
            'image/png' => '.png', 'image/jpeg' => '.jpg', 'image/gif' => '.gif', 'application/pdf' => '.pdf', 'message/rfc822' => '.eml', default => '.bin',
        };
    }
}
