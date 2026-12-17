<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Crypto;
use App\Core\Settings;
use App\Files\Files;
use App\Integrations\Microsoft;
use App\Mail\Mailer;
use App\Mail\Smtp;
use RuntimeException;
use Throwable;

/**
 * Αποστολή απαντήσεων tickets με email: από το mailbox του τμήματος (Microsoft 365 ή SMTP) ή,
 * αν δεν υπάρχει, από τις γενικές ρυθμίσεις email της εφαρμογής. Θέμα με τον αριθμό του ticket και headers
 * In-Reply-To / References, ώστε οι απαντήσεις του πελάτη να επιστρέφουν στο ίδιο ticket.
 */
final class Outbound
{
    /** Θέμα: «Re: [#T-0042] Πρόβλημα με τον εκτυπωτή» (η μορφή ρυθμίζεται) */
    public static function subject(array $t, bool $reply = true): string
    {
        $fmt = Mailboxes::setting('subject_format', (int) $t['tenant_id']);
        $s = strtr($fmt, ['{number}' => $t['number'], '{subject}' => $t['subject']]);
        $s = trim((string) preg_replace('/[\r\n]+/', ' ', $s));
        return $reply && !preg_match('/^(re|απ|ΑΠ):/iu', $s) ? 'Re: ' . $s : $s;
    }

    /** Αποστολή ενός μηνύματος (reply / forward). Ενημερώνει mail_status, message_id, sent_at. */
    public static function deliver(array $t, array $msg): bool
    {
        $error = null;
        $messageId = null;
        $box = Mailboxes::forTicket($t); // και για τα αποτυχημένα: φαίνονται στο mailbox τους
        try {
            $to = array_values(array_filter(array_map('trim', explode(',', (string) $msg['to_list']))));
            $cc = array_values(array_filter(array_map('trim', explode(',', (string) $msg['cc_list']))));
            $bcc = array_values(array_filter(array_map('trim', explode(',', (string) $msg['bcc_list']))));
            if (!$to) {
                throw new RuntimeException('Δεν υπάρχει παραλήπτης (email αιτούντος).');
            }
            foreach (array_merge($to, $cc, $bcc) as $a) {
                if (Mailboxes::blocked($a, (int) $t['tenant_id'])) {
                    throw new RuntimeException("Η διεύθυνση {$a} είναι στη λίστα αποκλεισμού.");
                }
            }
            $from = Mailboxes::fromFor($t, $box);
            $domain = substr((string) strrchr($from[0], '@'), 1) ?: 'localhost';
            $messageId = Mime::newId($domain, 'tk' . $t['id']);
            $refs = array_column(db()->all("SELECT message_id FROM ticket_messages WHERE ticket_id = ? AND message_id IS NOT NULL AND id <> ? ORDER BY id", [$t['id'], $msg['id']]), 'message_id');
            $lastIn = db()->first("SELECT message_id, external_id FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1", [$t['id']]);
            $html = self::html($t, $msg);
            $mail = [
                'from' => $from, 'to' => $to, 'cc' => $cc, 'bcc' => $bcc,
                'subject' => $msg['subject'] ?: self::subject($t, $msg['kind'] === 'reply' && (int) $t['replies'] + (int) db()->value("SELECT COUNT(*) FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer'", [$t['id']]) > 1),
                'html' => $html, 'text' => Tickets::toText($html),
                'message_id' => $messageId, 'in_reply_to' => $lastIn['message_id'] ?? null, 'references' => $refs,
                'reply_to' => $box['address'] ?? null,
                'attachments' => self::attachments((int) $msg['id']),
                'reply_to_external' => $lastIn['external_id'] ?? null,
            ];
            self::send($box, $mail, (int) $t['tenant_id']);
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 480);
        }
        db()->update('ticket_messages', [
            'mail_status' => $error ? 'failed' : 'sent', 'mail_error' => $error, 'sent_at' => $error ? null : now(),
            'message_id' => $error ? $msg['message_id'] : $messageId, 'mailbox_id' => $box ? (int) $box['id'] : null,
        ], 'id = ?', [$msg['id']]);
        try {
            db()->insert('mail_log', [
                'to_address' => mb_substr((string) $msg['to_list'], 0, 190), 'subject' => mb_substr((string) ($msg['subject'] ?: $t['subject']), 0, 200), 'kind' => 'ticket',
                'driver' => $box ? $box['provider'] : (string) Settings::get('mail_driver', 'off'), 'status' => $error ? 'failed' : 'sent', 'error' => $error, 'created_at' => now(),
            ]);
        } catch (Throwable) {
        }
        if ($error) {
            Tickets::event((int) $t['id'], 'mail_failed', null, null, $error);
        }
        return $error === null;
    }

    /** Σώμα: κείμενο + υπογραφή (του agent, αλλιώς του mailbox, αλλιώς του τμήματος) */
    public static function html(array $t, array $msg): string
    {
        $sig = '';
        if ($msg['user_id']) {
            $sig = (string) (db()->value('SELECT signature FROM ticket_agents WHERE tenant_id = ? AND user_id = ?', [$t['tenant_id'], $msg['user_id']]) ?? '');
        }
        if (trim(strip_tags($sig)) === '') {
            $sig = Mailboxes::signature(Mailboxes::forTicket($t));
        }
        if (trim(strip_tags($sig)) === '' && $t['department_id']) {
            $sig = (string) (Lists::one('departments', $t['department_id'])['signature'] ?? '');
        }
        $vars = Templates::vars($t, $msg['user_id'] ? (int) $msg['user_id'] : null);
        $sig = trim($sig) !== '' ? '<div style="margin-top:16px;color:#475569">' . nl2br(e(strtr(strip_tags($sig), $vars)), false) . '</div>' : '';
        return '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;line-height:1.55;color:#0f172a">' . $msg['body_html'] . $sig . '</div>';
    }

    /**
     * Προεπισκόπηση πριν την αποστολή: αποστολέας, παραλήπτες, θέμα και το τελικό HTML (με υπογραφή), χωρίς αποστολή.
     * Το σώμα περνά από τον HtmlSanitizer όπως και κατά την αποθήκευση.
     */
    public static function preview(array $t, string $bodyHtml, int $userId, string $kind = 'reply', array $to = [], array $cc = [], array $bcc = []): array
    {
        $box = Mailboxes::forTicket($t);
        try {
            $from = Mailboxes::fromFor($t, $box);
            $fromText = ($from[1] !== '' ? $from[1] . ' <' . $from[0] . '>' : $from[0]);
        } catch (Throwable $e) {
            $fromText = $e->getMessage();
        }
        $to = $to ?: array_filter([(string) $t['requester_email']]);
        if ($kind === 'reply' && !$cc && $t['cc_emails']) {
            $cc = array_filter(array_map('trim', explode(',', (string) $t['cc_emails'])));
        }
        $body = \App\Crm\HtmlSanitizer::clean($bodyHtml, 500000);
        $customer = (int) db()->value("SELECT COUNT(*) FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer'", [$t['id']]);
        return [
            'from' => $fromText, 'via' => $box ? ($box['provider'] === 'graph' ? 'Microsoft 365' : 'IMAP / SMTP') . ' · ' . $box['address'] : 'Γενικές ρυθμίσεις email',
            'to' => implode(', ', $to), 'cc' => implode(', ', $cc), 'bcc' => implode(', ', $bcc),
            'subject' => self::subject($t, $kind === 'reply' && (int) $t['replies'] + $customer > 1),
            'html' => self::html($t, ['user_id' => $userId, 'body_html' => $body]),
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    public static function attachments(int $messageId): array
    {
        $out = [];
        $total = 0;
        foreach (db()->all('SELECT f.name, f.mime, f.path, f.size FROM ticket_message_files mf JOIN files f ON f.id = mf.file_id AND f.deleted_at IS NULL WHERE mf.message_id = ?', [$messageId]) as $f) {
            $total += (int) $f['size'];
            if ($total > 25 * 1024 * 1024) {
                throw new RuntimeException('Τα συνημμένα ξεπερνούν τα 25 MB που δέχονται οι περισσότεροι διακομιστές email.');
            }
            $data = @file_get_contents(Files::absPath((string) $f['path']));
            if ($data !== false) {
                $out[] = [(string) $f['name'], (string) $f['mime'], $data];
            }
        }
        return $out;
    }

    /** Μεταφορά: mailbox (graph / smtp) ή γενικές ρυθμίσεις email */
    public static function send(?array $box, array $m, int $tid): void
    {
        $provider = $box['provider'] ?? null;
        if ($provider === 'imap' && trim((string) $box['smtp_host']) === '') {
            $provider = null; // IMAP χωρίς SMTP: αποστολή από τις γενικές ρυθμίσεις
        }
        if ($provider === 'graph') {
            Mailboxes::graphSend($box, $m);
            return;
        }
        if ($provider === 'imap') {
            $c = Mailboxes::smtpConfig($box);
        } else {
            $c = Mailer::config();
            if ($c['mail_driver'] === 'off') {
                throw new RuntimeException('Η αποστολή email είναι απενεργοποιημένη (Ρυθμίσεις → Email) και το τμήμα δεν έχει mailbox.');
            }
            if ($c['mail_driver'] === 'log') {
                self::log($m);
                return;
            }
            if ($c['mail_driver'] === 'microsoft') {
                self::viaUserGraph((int) $c['mail_ms_user'], $m);
                return;
            }
            $c = ['host' => $c['smtp_host'], 'port' => (int) $c['smtp_port'], 'encryption' => $c['smtp_encryption'], 'username' => $c['smtp_username'],
                'password' => (string) Crypto::decrypt($c['smtp_password']), 'from' => $c['mail_from_address']];
        }
        if ($c['host'] === '' || $c['from'] === '') {
            throw new RuntimeException('Λείπουν τα στοιχεία SMTP.');
        }
        $smtp = new Smtp($c['host'], $c['port'], $c['encryption'], 20);
        try {
            $smtp->connect();
            if ($c['username'] !== '') {
                $smtp->auth($c['username'], $c['password']);
            }
            $smtp->send($c['from'], array_merge($m['to'], $m['cc'], $m['bcc']), Mime::build($m));
        } finally {
            $smtp->quit();
        }
    }

    /** Γενικός λογαριασμός Microsoft της εφαρμογής (Ρυθμίσεις → Email → Microsoft 365) */
    private static function viaUserGraph(int $uid, array $m): void
    {
        if (!$uid) {
            throw new RuntimeException('Δεν έχει οριστεί λογαριασμός Microsoft αποστολής.');
        }
        Microsoft::graph($uid, 'POST', '/me/sendMail', [], ['message' => Mailboxes::graphMessage($m), 'saveToSentItems' => true]);
    }

    private static function log(array $m): void
    {
        $dir = BASE_PATH . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $entry = '[' . date('c') . '] To: ' . implode(', ', $m['to']) . ($m['cc'] ? "\nCc: " . implode(', ', $m['cc']) : '')
            . "\nFrom: {$m['from'][1]} <{$m['from'][0]}>\nSubject: {$m['subject']}\nMessage-ID: <{$m['message_id']}>"
            . ($m['in_reply_to'] ? "\nIn-Reply-To: <{$m['in_reply_to']}>" : '')
            . ($m['attachments'] ? "\nΣυνημμένα: " . implode(', ', array_column($m['attachments'], 0)) : '')
            . "\n\n{$m['text']}\n\n" . str_repeat('-', 60) . "\n";
        if (@file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Δεν γράφτηκε το storage/logs/mail.log.');
        }
    }

    /** Προγραμματισμένες απαντήσεις που έφτασε η ώρα τους (cron) */
    public static function sendScheduled(): int
    {
        $n = 0;
        foreach (db()->all("SELECT * FROM ticket_messages WHERE mail_status = 'scheduled' AND scheduled_at <= ? AND deleted_at IS NULL ORDER BY id LIMIT 50", [now()]) as $msg) {
            $t = db()->first('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [$msg['ticket_id']]);
            if (!$t) {
                continue;
            }
            \App\Core\Tenant::set(db()->first('SELECT * FROM tenants WHERE id = ?', [$t['tenant_id']]));
            $n += self::deliver($t, $msg) ? 1 : 0;
        }
        return $n;
    }
}
