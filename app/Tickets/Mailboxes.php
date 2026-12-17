<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Crypto;
use App\Core\Tenant;
use App\Integrations\Microsoft;
use App\Mail\Mailer;
use RuntimeException;
use Throwable;

/**
 * Mailbox τμημάτων: λήψη email (Microsoft 365 με δικαιώματα εφαρμογής ή IMAP) και αποστολή (Graph ή SMTP).
 * Ρυθμίσεις email tickets (tenant settings «tickets_mail_*»), λίστα αποκλεισμού / αποδεκτών αποστολέων.
 */
final class Mailboxes
{
    public const PROVIDERS = ['graph' => 'Microsoft 365 (κοινόχρηστο mailbox)', 'imap' => 'IMAP / SMTP (άλλος πάροχος)'];
    public const SECURE = ['ssl' => 'SSL/TLS', 'tls' => 'STARTTLS', 'none' => 'Χωρίς κρυπτογράφηση'];

    /** κλειδί => [προεπιλογή, ετικέτα, κανόνας] */
    public const SETTINGS = [
        'subject_format'   => ['[#{number}] {subject}', 'Μορφή θέματος', 'required|max:120'],
        'unknown_sender'   => ['create', 'Άγνωστος αποστολέας', 'in:create,suggest,reject'],
        'cc_policy'        => ['keep', 'Παραλήπτες σε CC', 'in:keep,followers,ignore'],
        'ack_enabled'      => ['1', 'Απάντηση παραλαβής', 'in:0,1'],
        'hours_reply'      => ['0', 'Απάντηση εκτός ωραρίου', 'in:0,1'],
        'solved_enabled'   => ['1', 'Email όταν επιλύεται', 'in:0,1'],
        'ignore_auto'      => ['1', 'Αγνόηση αυτόματων email (noreply, auto-reply)', 'in:0,1'],
        'max_per_hour'     => ['20', 'Μέγιστα email ανά αποστολέα την ώρα', 'integer|between:0,1000'],
        'max_attach_mb'    => ['25', 'Μέγιστο μέγεθος συνημμένου (MB)', 'integer|between:1,150'],
        'inline_images'    => ['1', 'Αποθήκευση ενσωματωμένων εικόνων', 'in:0,1'],
        'strip_quotes'     => ['1', 'Αφαίρεση παλιού κειμένου (quoted) από απαντήσεις', 'in:0,1'],
    ];

    private static array $boxCache = [];

    public static function setting(string $key, ?int $tid = null): string
    {
        $def = self::SETTINGS[$key][0] ?? '';
        return (string) (Tenant::setting('tickets_mail_' . $key, $def, $tid) ?? $def);
    }

    // ================================================================== αποστολείς

    /** Ταιριάζει ο αποστολέας με κανόνα (email ή @domain); */
    private static function matches(string $email, string $pattern): bool
    {
        $email = mb_strtolower(trim($email));
        $pattern = mb_strtolower(trim($pattern));
        if ($pattern === '') {
            return false;
        }
        if ($pattern[0] === '@') {
            return str_ends_with($email, $pattern) || str_ends_with($email, '.' . substr($pattern, 1));
        }
        return $email === $pattern;
    }

    /** Στη λίστα αποκλεισμού (και όχι στη λίστα αποδεκτών) */
    public static function blocked(string $email, int $tid): bool
    {
        $rows = db()->all('SELECT pattern, kind FROM ticket_senders WHERE tenant_id = ?', [$tid]);
        foreach ($rows as $r) {
            if ($r['kind'] === 'allow' && self::matches($email, $r['pattern'])) {
                return false;
            }
        }
        foreach ($rows as $r) {
            if ($r['kind'] === 'block' && self::matches($email, $r['pattern'])) {
                return true;
            }
        }
        return false;
    }

    public static function allowed(string $email, int $tid): bool
    {
        foreach (db()->all("SELECT pattern FROM ticket_senders WHERE tenant_id = ? AND kind = 'allow'", [$tid]) as $r) {
            if (self::matches($email, $r['pattern'])) {
                return true;
            }
        }
        return false;
    }

    // ================================================================== mailbox

    public static function find(int $id, ?int $tid = null): ?array
    {
        return db()->first('SELECT * FROM ticket_mailboxes WHERE id = ? AND tenant_id = ?', [$id, $tid ?? (int) Tenant::id()]);
    }

    /** Mailbox αποστολής για ένα ticket: εκείνο από το οποίο ήρθε, αλλιώς του τμήματος */
    public static function forTicket(array $t): ?array
    {
        $key = $t['tenant_id'] . '|' . $t['mailbox_id'] . '|' . $t['department_id'];
        if (array_key_exists($key, self::$boxCache)) {
            return self::$boxCache[$key];
        }
        $box = null;
        if ($t['mailbox_id']) {
            $box = db()->first('SELECT * FROM ticket_mailboxes WHERE id = ? AND tenant_id = ? AND active = 1', [$t['mailbox_id'], $t['tenant_id']]);
        }
        if (!$box && $t['department_id']) {
            $box = db()->first('SELECT * FROM ticket_mailboxes WHERE tenant_id = ? AND department_id = ? AND active = 1 ORDER BY id LIMIT 1', [$t['tenant_id'], $t['department_id']]);
        }
        return self::$boxCache[$key] = $box ?: null;
    }

    /** [διεύθυνση, όνομα] αποστολέα */
    public static function fromFor(array $t, ?array $box): array
    {
        $dept = $t['department_id'] ? Lists::one('departments', $t['department_id']) : null;
        if ($box) {
            return [(string) $box['address'], (string) ($box['name'] ?: ($dept['email_name'] ?? '') ?: (Tenant::current()['name'] ?? ''))];
        }
        $c = Mailer::config();
        $addr = $c['mail_from_address'];
        if ($c['mail_driver'] === 'microsoft' && $addr === '') {
            $addr = (string) (db()->value('SELECT email FROM users WHERE id = ?', [(int) $c['mail_ms_user']]) ?: '');
        }
        if ($addr === '') {
            throw new RuntimeException('Δεν έχει οριστεί διεύθυνση αποστολέα (Ρυθμίσεις → Email).');
        }
        return [$addr, (string) (($dept['email_name'] ?? '') ?: $c['mail_from_name'])];
    }

    public static function smtpConfig(array $box): array
    {
        return [
            'host' => (string) $box['smtp_host'], 'port' => (int) ($box['smtp_port'] ?: 587), 'encryption' => (string) ($box['smtp_secure'] ?: 'tls'),
            'username' => (string) ($box['smtp_user'] ?: $box['imap_user']), 'password' => (string) Crypto::decrypt((string) ($box['smtp_pass'] ?: $box['imap_pass'])),
            'from' => (string) $box['address'],
        ];
    }

    // ================================================================== Microsoft Graph

    /** Μήνυμα Graph από κανονική μορφή */
    public static function graphMessage(array $m): array
    {
        $rcpt = static fn (array $list) => array_map(static fn ($a) => ['emailAddress' => ['address' => $a]], $list);
        $msg = [
            'subject' => $m['subject'],
            'body' => ['contentType' => 'HTML', 'content' => $m['html']],
            'toRecipients' => $rcpt($m['to']),
            'ccRecipients' => $rcpt($m['cc'] ?? []),
            'bccRecipients' => $rcpt($m['bcc'] ?? []),
        ];
        if (!empty($m['reply_to'])) {
            $msg['replyTo'] = $rcpt([$m['reply_to']]);
        }
        $att = [];
        foreach ($m['attachments'] ?? [] as [$name, $mime, $data]) {
            if (strlen($data) > 3 * 1024 * 1024) {
                throw new RuntimeException("Το συνημμένο «{$name}» είναι πάνω από 3 MB: το Microsoft 365 το δέχεται μόνο με άλλο τρόπο αποστολής. Στείλτε σύνδεσμο ή μικρότερο αρχείο.");
            }
            $att[] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $name, 'contentType' => $mime, 'contentBytes' => base64_encode($data)];
        }
        if ($att) {
            $msg['attachments'] = $att;
        }
        return $msg;
    }

    /** Αποστολή από κοινόχρηστο mailbox: ως απάντηση στο τελευταίο εισερχόμενο (κρατά το thread) ή νέο μήνυμα */
    public static function graphSend(array $box, array $m): void
    {
        $user = '/users/' . rawurlencode((string) $box['address']);
        if (self::fake()) {
            self::fakeOutbox($box, $m);
            return;
        }
        $draft = null;
        if (!empty($m['reply_to_external'])) {
            try {
                $draft = Microsoft::appGraph('POST', $user . '/messages/' . rawurlencode((string) $m['reply_to_external']) . '/createReply', [], []);
            } catch (Throwable) {
                $draft = null; // το αρχικό μήνυμα διαγράφηκε ή μετακινήθηκε
            }
        }
        $msg = self::graphMessage($m);
        $attachments = $msg['attachments'] ?? [];
        unset($msg['attachments']);
        if ($draft) {
            Microsoft::appGraph('PATCH', $user . '/messages/' . rawurlencode((string) $draft['id']), [], $msg);
        } else {
            $draft = Microsoft::appGraph('POST', $user . '/messages', [], $msg);
        }
        foreach ($attachments as $a) {
            Microsoft::appGraph('POST', $user . '/messages/' . rawurlencode((string) $draft['id']) . '/attachments', [], $a);
        }
        Microsoft::appGraph('POST', $user . '/messages/' . rawurlencode((string) $draft['id']) . '/send', [], []);
    }

    /** Αδιάβαστα email του mailbox σε κανονική μορφή */
    public static function graphFetch(array $box, int $limit = 25): array
    {
        $user = '/users/' . rawurlencode((string) $box['address']);
        $list = self::fake() ? self::fakeInbox($box) : (Microsoft::appGraph('GET', $user . '/mailFolders/inbox/messages', [
            '$filter' => 'isRead eq false', '$top' => $limit, '$orderby' => 'receivedDateTime asc',
            '$select' => 'id,internetMessageId,subject,from,replyTo,toRecipients,ccRecipients,receivedDateTime,body,hasAttachments,internetMessageHeaders,conversationId',
        ], null, ['Prefer: outlook.body-content-type="html"'])['value'] ?? []);
        $out = [];
        foreach ($list as $g) {
            $headers = [];
            foreach ($g['internetMessageHeaders'] ?? [] as $h) {
                $headers[strtolower((string) $h['name'])][] = (string) $h['value'];
            }
            $atts = [];
            if (!empty($g['hasAttachments']) && !self::fake()) {
                foreach (Microsoft::appGraph('GET', $user . '/messages/' . rawurlencode((string) $g['id']) . '/attachments')['value'] ?? [] as $a) {
                    if (($a['@odata.type'] ?? '') !== '#microsoft.graph.fileAttachment' || empty($a['contentBytes'])) {
                        continue;
                    }
                    $atts[] = ['name' => (string) $a['name'], 'mime' => (string) ($a['contentType'] ?? 'application/octet-stream'), 'data' => (string) base64_decode((string) $a['contentBytes']),
                        'cid' => isset($a['contentId']) ? MimeParser::id((string) $a['contentId']) : null, 'inline' => !empty($a['isInline'])];
                }
            } elseif (self::fake()) {
                $atts = array_map(static fn ($a) => $a + ['data' => base64_decode((string) ($a['contentBytes'] ?? ''))], $g['_attachments'] ?? []);
            }
            $addr = static fn ($r) => [mb_strtolower((string) ($r['emailAddress']['address'] ?? '')), (string) ($r['emailAddress']['name'] ?? '')];
            $refs = preg_split('/\s+/', trim((string) ($headers['references'][0] ?? ''))) ?: [];
            $body = (string) ($g['body']['content'] ?? '');
            $isHtml = strtolower((string) ($g['body']['contentType'] ?? 'html')) === 'html';
            $out[] = [
                'external_id' => (string) $g['id'],
                'message_id'  => MimeParser::id((string) ($g['internetMessageId'] ?? '')),
                'in_reply_to' => MimeParser::id((string) ($headers['in-reply-to'][0] ?? '')),
                'references'  => array_values(array_filter(array_map([MimeParser::class, 'id'], $refs))),
                'subject'     => (string) ($g['subject'] ?? ''),
                'from'        => $addr($g['from'] ?? []),
                'reply_to'    => isset($g['replyTo'][0]) ? $addr($g['replyTo'][0])[0] : null,
                'to'          => array_map($addr, $g['toRecipients'] ?? []),
                'cc'          => array_map($addr, $g['ccRecipients'] ?? []),
                'date'        => !empty($g['receivedDateTime']) ? date('Y-m-d H:i:s', (int) strtotime((string) $g['receivedDateTime'])) : null,
                'html'        => $isHtml ? $body : '',
                'text'        => $isHtml ? '' : $body,
                'attachments' => $atts,
                'headers'     => $headers,
                'thread'      => (string) ($g['conversationId'] ?? ''),
            ];
        }
        return $out;
    }

    private static function graphMarkRead(array $box, string $id): void
    {
        if (self::fake()) {
            self::fakeMarkRead($box, $id);
            return;
        }
        Microsoft::appGraph('PATCH', '/users/' . rawurlencode((string) $box['address']) . '/messages/' . rawurlencode($id), [], ['isRead' => true]);
    }

    // ================================================================== IMAP

    private static function imapOpen(array $box): Imap
    {
        $imap = new Imap((string) $box['imap_host'], (int) ($box['imap_port'] ?: 993), (string) ($box['imap_secure'] ?: 'ssl'));
        $imap->connect((string) $box['imap_user'], (string) Crypto::decrypt((string) $box['imap_pass']));
        $imap->select((string) ($box['imap_folder'] ?: 'INBOX'));
        return $imap;
    }

    // ================================================================== λήψη

    /**
     * Ελέγχει ένα mailbox και εισάγει τα νέα email. Επιστρέφει [εισήχθησαν, αγνοήθηκαν].
     */
    public static function poll(array $box): array
    {
        $tid = (int) $box['tenant_id'];
        $imported = 0;
        $skipped = 0;
        $error = null;
        try {
            if ($box['provider'] === 'graph') {
                foreach (self::graphFetch($box) as $mail) {
                    $r = Inbound::process($box, $mail);
                    $r === 'imported' || $r === 'appended' ? $imported++ : $skipped++;
                    if ($box['after_import'] !== 'keep') {
                        self::graphMarkRead($box, $mail['external_id']);
                    }
                }
            } else {
                $imap = self::imapOpen($box);
                try {
                    foreach ($imap->unseen(25) as $uid) {
                        $mail = MimeParser::parse($imap->fetch($uid, ((int) self::setting('max_attach_mb', $tid) + 10) * 1024 * 1024));
                        $mail['external_id'] = 'uid:' . $uid . ':' . substr(sha1((string) ($mail['message_id'] ?? $uid)), 0, 12);
                        $r = Inbound::process($box, $mail);
                        $r === 'imported' || $r === 'appended' ? $imported++ : $skipped++;
                        if ($box['after_import'] !== 'keep') {
                            $imap->markSeen($uid);
                        }
                    }
                } finally {
                    $imap->logout();
                }
            }
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 480);
        }
        db()->update('ticket_mailboxes', [
            'last_polled_at' => now(), 'last_error' => $error, 'imported' => (int) $box['imported'] + $imported,
        ] + ($error ? [] : ['last_ok_at' => now()]), 'id = ?', [$box['id']]);
        if ($error) {
            throw new RuntimeException($error);
        }
        return [$imported, $skipped];
    }

    /** Όλα τα ενεργά mailbox που ήρθε η ώρα τους (cron) */
    public static function pollDue(): array
    {
        $done = [];
        foreach (db()->all('SELECT * FROM ticket_mailboxes WHERE active = 1 ORDER BY last_polled_at IS NOT NULL, last_polled_at') as $box) {
            if ($box['last_polled_at'] && strtotime((string) $box['last_polled_at']) > time() - max(1, (int) $box['poll_minutes']) * 60 + 20) {
                continue;
            }
            $tenant = db()->first('SELECT * FROM tenants WHERE id = ?', [$box['tenant_id']]);
            if (!$tenant || !\App\Core\Modules::enabled('tickets', (int) $box['tenant_id'])) {
                continue;
            }
            Tenant::set($tenant);
            Lists::flush();
            try {
                $done[$box['address']] = self::poll($box);
            } catch (Throwable $e) {
                $done[$box['address']] = $e->getMessage();
            }
        }
        return $done;
    }

    /** Κατάσταση για την κάρτα: off | never | error | stale | ok */
    public static function health(array $box): string
    {
        if (!(int) $box['active']) {
            return 'off';
        }
        if ($box['last_error']) {
            return 'error';
        }
        if (!$box['last_ok_at']) {
            return 'never';
        }
        // καθυστέρηση: δεν έχει γίνει επιτυχής έλεγχος εδώ και 5 κύκλους (τουλάχιστον 15 λεπτά)
        $late = max(15, (int) $box['poll_minutes'] * 5) * 60;
        return strtotime((string) $box['last_ok_at']) < time() - $late ? 'stale' : 'ok';
    }

    /**
     * Αριθμοί ανά mailbox: εισερχόμενα σήμερα / 7 ημέρες, πόσα αγνοήθηκαν, εξερχόμενα και αποτυχίες 7 ημερών.
     * @return array<int, array{in_today: int, in_week: int, skipped_week: int, out_week: int, failed_week: int}>
     */
    public static function stats(int $tid): array
    {
        $out = [];
        $today = date('Y-m-d 00:00:00');
        $week = date('Y-m-d H:i:s', time() - 7 * 86400);
        $blank = ['in_today' => 0, 'in_week' => 0, 'skipped_week' => 0, 'out_week' => 0, 'failed_week' => 0];
        foreach (db()->all(
            "SELECT s.mailbox_id, SUM(s.created_at >= ? AND s.result IN ('imported','appended')) AS in_today,
                    SUM(s.result IN ('imported','appended')) AS in_week, SUM(s.result NOT IN ('imported','appended')) AS skipped_week
             FROM ticket_mail_seen s JOIN ticket_mailboxes b ON b.id = s.mailbox_id AND b.tenant_id = ?
             WHERE s.created_at >= ? GROUP BY s.mailbox_id",
            [$today, $tid, $week]
        ) as $r) {
            $out[(int) $r['mailbox_id']] = ['in_today' => (int) $r['in_today'], 'in_week' => (int) $r['in_week'], 'skipped_week' => (int) $r['skipped_week']] + $blank;
        }
        foreach (db()->all(
            "SELECT mailbox_id, SUM(mail_status = 'sent') AS out_week, SUM(mail_status = 'failed') AS failed_week
             FROM ticket_messages WHERE tenant_id = ? AND mailbox_id IS NOT NULL AND mail_status IN ('sent','failed') AND created_at >= ? GROUP BY mailbox_id",
            [$tid, $week]
        ) as $r) {
            $id = (int) $r['mailbox_id'];
            $out[$id] = ['out_week' => (int) $r['out_week'], 'failed_week' => (int) $r['failed_week']] + ($out[$id] ?? $blank);
        }
        return $out;
    }

    /** Υπογραφή του mailbox (απλό κείμενο, όπως και οι υπογραφές τμημάτων / agents) */
    public static function signature(?array $box): string
    {
        return $box ? trim((string) ($box['signature'] ?? '')) : '';
    }

    /** Έλεγχος σύνδεσης (κουμπί «Δοκιμή»): επιστρέφει περιγραφή ή πετά σφάλμα */
    public static function test(array $box): string
    {
        if ($box['provider'] === 'graph') {
            if (self::fake()) {
                return 'Ψεύτικη λειτουργία Microsoft 365: ' . count(self::fakeInbox($box)) . ' αδιάβαστα στο δοκιμαστικό mailbox.';
            }
            $f = Microsoft::appGraph('GET', '/users/' . rawurlencode((string) $box['address']) . '/mailFolders/inbox', ['$select' => 'unreadItemCount,totalItemCount']);
            return 'Σύνδεση εντάξει: ' . (int) ($f['unreadItemCount'] ?? 0) . ' αδιάβαστα από ' . (int) ($f['totalItemCount'] ?? 0) . ' email στα εισερχόμενα.';
        }
        $imap = self::imapOpen($box);
        try {
            $n = count($imap->unseen(1000));
        } finally {
            $imap->logout();
        }
        $c = self::smtpConfig($box);
        if ($c['host'] !== '') {
            $smtp = new \App\Mail\Smtp($c['host'], $c['port'], $c['encryption'], 15);
            try {
                $smtp->connect();
                if ($c['username'] !== '') {
                    $smtp->auth($c['username'], $c['password']);
                }
            } finally {
                $smtp->quit();
            }
        }
        return "Σύνδεση IMAP εντάξει: {$n} αδιάβαστα." . ($c['host'] !== '' ? ' Σύνδεση SMTP εντάξει.' : ' Δεν έχει οριστεί SMTP: οι απαντήσεις φεύγουν από τις γενικές ρυθμίσεις email.');
    }

    // ================================================================== ψεύτικη λειτουργία (τοπική ανάπτυξη)

    /** Με microsoft.fake: τα κοινόχρηστα mailbox διαβάζουν από storage/tickets-fake-mailbox.json και γράφουν στο mail.log */
    public static function fake(): bool
    {
        return \App\Integrations\MicrosoftFake::enabled();
    }

    private static function fakeFile(): string
    {
        return BASE_PATH . '/storage/tickets-fake-mailbox.json';
    }

    private static function fakeInbox(array $box): array
    {
        $all = json_decode((string) @file_get_contents(self::fakeFile()), true);
        $list = is_array($all) ? ($all[mb_strtolower((string) $box['address'])] ?? []) : [];
        return array_values(array_filter($list, static fn ($m) => empty($m['isRead'])));
    }

    private static function fakeMarkRead(array $box, string $id): void
    {
        $all = json_decode((string) @file_get_contents(self::fakeFile()), true) ?: [];
        $a = mb_strtolower((string) $box['address']);
        foreach ($all[$a] ?? [] as $i => $m) {
            if (($m['id'] ?? '') === $id) {
                $all[$a][$i]['isRead'] = true;
            }
        }
        file_put_contents(self::fakeFile(), json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private static function fakeOutbox(array $box, array $m): void
    {
        $entry = '[' . date('c') . "] (Microsoft 365, ψεύτικο) From: {$box['address']}\nTo: " . implode(', ', $m['to']) . ($m['cc'] ? "\nCc: " . implode(', ', $m['cc']) : '')
            . "\nSubject: {$m['subject']}" . (!empty($m['reply_to_external']) ? "\n(απάντηση στο {$m['reply_to_external']})" : '')
            . ($m['attachments'] ? "\nΣυνημμένα: " . implode(', ', array_column($m['attachments'], 0)) : '') . "\n\n{$m['text']}\n\n" . str_repeat('-', 60) . "\n";
        @file_put_contents(BASE_PATH . '/storage/logs/mail.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
