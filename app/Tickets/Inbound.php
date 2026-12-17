<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Crm\HtmlSanitizer;
use App\Files\Files;
use App\Files\UploadPolicy;
use Throwable;

/**
 * Εισερχόμενο email → ticket. Βρίσκει το ticket από In-Reply-To / References / [#αριθμό] στο θέμα,
 * αλλιώς ανοίγει νέο. Προστασία από βρόχους (auto-replies, noreply, δικά μας email, όριο ανά ώρα), λίστα αποκλεισμού,
 * συνημμένα με τους κανόνες ανεβάσματος, ενσωματωμένες εικόνες (cid:), αυτόματη απάντηση παραλαβής.
 */
final class Inbound
{
    /**
     * @param array $mail external_id, message_id, in_reply_to, references[], subject, from [email, name], reply_to, to[], cc[], html, text, attachments[], headers
     * @return string imported | appended | duplicate | blocked | auto | bounce | loop | limit | rejected | error
     */
    public static function process(array $box, array $mail): string
    {
        $tid = (int) $box['tenant_id'];
        $ext = mb_substr((string) ($mail['external_id'] ?? $mail['message_id'] ?? sha1(serialize($mail))), 0, 190);
        if (db()->value('SELECT 1 FROM ticket_mail_seen WHERE mailbox_id = ? AND external_id = ?', [$box['id'], $ext])) {
            return 'duplicate';
        }
        $result = 'error';
        $ticketId = null;
        $detail = null;
        try {
            [$result, $ticketId, $detail] = self::handle($box, $mail, $tid) + [2 => null];
        } catch (Throwable $e) {
            Tickets::log($e);
            $result = 'error';
            $detail = $e->getMessage();
        }
        db()->query('INSERT IGNORE INTO ticket_mail_seen (mailbox_id, external_id, message_id, from_email, subject, ticket_id, result, detail, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $box['id'], $ext, $mail['message_id'] ?? null, mb_substr(mb_strtolower(trim((string) ($mail['from'][0] ?? ''))), 0, 190) ?: null,
            mb_substr(trim((string) ($mail['subject'] ?? '')), 0, 255) ?: null, $ticketId, $result, $detail !== null ? mb_substr((string) $detail, 0, 255) : null, now(),
        ]);
        return $result;
    }

    /** @return array{0: string, 1: ?int} */
    private static function handle(array $box, array $mail, int $tid): array
    {
        [$from, $fromName] = $mail['from'] + ['', ''];
        $from = mb_strtolower(trim((string) $from));
        $replyTo = mb_strtolower(trim((string) ($mail['reply_to'] ?? '')));
        $sender = $replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL) && !self::isOwnAddress($replyTo, $tid) ? $replyTo : $from;
        if (!filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            return ['rejected', null];
        }
        // Βρόχοι: δικό μας mailbox, auto-replies, noreply
        if (self::isOwnAddress($from, $tid)) {
            return ['loop', null];
        }
        // Αναφορά μη παράδοσης (bounce): δεν ανοίγει ticket· σημειώνει την απάντησή μας ως αποτυχημένη
        if (self::isBounce($mail, $from)) {
            return self::bounce($mail, $tid);
        }
        if (Mailboxes::setting('ignore_auto', $tid) === '1' && self::isAutomatic($mail, $from)) {
            return ['auto', null];
        }
        if (Mailboxes::blocked($sender, $tid)) {
            return ['blocked', null];
        }
        $limit = (int) Mailboxes::setting('max_per_hour', $tid);
        if ($limit > 0 && !Mailboxes::allowed($sender, $tid)) {
            $recent = (int) db()->value("SELECT COUNT(*) FROM ticket_messages WHERE tenant_id = ? AND kind = 'customer' AND from_email = ? AND created_at > ?", [$tid, $sender, date('Y-m-d H:i:s', time() - 3600)]);
            if ($recent >= $limit) {
                return ['limit', null];
            }
        }

        $subject = trim((string) ($mail['subject'] ?? ''));
        $ticket = self::findTicket($mail, $subject, $tid);
        $reopenDays = (int) Setup::get('reopen_days', $tid);
        $related = null;
        if ($ticket && $ticket['status_category'] === 'closed' && $reopenDays > 0 && $ticket['closed_at'] && strtotime((string) $ticket['closed_at']) < time() - $reopenDays * 86400) {
            $related = $ticket;
            $ticket = null; // παλιό κλειστό: νέο ticket, σχετικό με το παλιό
        }
        if ($ticket && $ticket['merged_into_id']) {
            $ticket = db()->first('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [$ticket['merged_into_id']]) ?: $ticket;
        }

        $html = self::body($mail, $tid);
        if (trim(strip_tags($html['html'], '<img>')) === '') {
            $html['html'] = '<p><i>(χωρίς κείμενο)</i></p>';
        }
        $cc = self::ccList($mail, $box, $tid);
        if ($ticket) {
            $mid = Tickets::addMessage((int) $ticket['id'], 'customer', $html['html'], [
                'from_email' => $sender, 'from_name' => mb_substr((string) $fromName, 0, 190), 'contact_id' => self::contactFor($sender, $tid),
                'to' => implode(',', array_column($mail['to'] ?? [], 0)), 'cc' => implode(',', array_column($mail['cc'] ?? [], 0)),
                'subject' => $subject, 'message_id' => $mail['message_id'] ?? null, 'in_reply_to' => $mail['in_reply_to'] ?? null,
                'external_id' => $mail['external_id'] ?? null, 'via' => 'email',
            ]);
            self::storeHeaders($mid, $mail, (int) $box['id']);
            self::storeAttachments($ticket, $mid, $mail, $html['cids']);
            if ($cc && Mailboxes::setting('cc_policy', $tid) === 'keep') {
                $all = array_unique(array_merge(array_filter(array_map('trim', explode(',', (string) $ticket['cc_emails']))), $cc));
                $all = array_values(array_diff($all, [$ticket['requester_email']]));
                db()->update('tickets', ['cc_emails' => Tickets::addrList($all)], 'id = ?', [$ticket['id']]);
            }
            return ['appended', (int) $ticket['id']];
        }

        // Νέο ticket
        $contactId = self::contactFor($sender, $tid);
        $policy = Mailboxes::setting('unknown_sender', $tid);
        if (!$contactId && $policy === 'reject' && !Mailboxes::allowed($sender, $tid)) {
            return ['rejected', null];
        }
        if (!$contactId && $policy === 'create') {
            $contactId = self::createContact($sender, (string) $fromName, $tid);
        }
        if (!(int) $box['create_tickets']) {
            return ['rejected', null];
        }
        $id = Tickets::create([
            'subject' => self::cleanSubject($subject), 'department_id' => $box['department_id'], 'contact_id' => $contactId,
            'type_id' => $box['type_id'] ?? null, 'priority_id' => $box['priority_id'] ?? null,
            'requester_email' => $sender, 'requester_name' => $fromName, 'channel' => 'email', 'mailbox_id' => $box['id'],
        ], [
            'html' => $html['html'], 'kind' => 'customer', 'from_email' => $sender, 'from_name' => $fromName,
            'to' => implode(',', array_column($mail['to'] ?? [], 0)), 'cc' => implode(',', array_column($mail['cc'] ?? [], 0)),
            'subject' => $subject, 'message_id' => $mail['message_id'] ?? null, 'in_reply_to' => $mail['in_reply_to'] ?? null,
            'external_id' => $mail['external_id'] ?? null, 'via' => 'email',
        ], null);
        $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$id]);
        $mid = (int) db()->value('SELECT id FROM ticket_messages WHERE ticket_id = ? ORDER BY id LIMIT 1', [$id]);
        if ($mid) {
            self::storeHeaders($mid, $mail, (int) $box['id']);
            self::storeAttachments($t, $mid, $mail, $html['cids']);
        }
        if ($cc && Mailboxes::setting('cc_policy', $tid) === 'keep') {
            db()->update('tickets', ['cc_emails' => Tickets::addrList(array_diff($cc, [$sender]))], 'id = ?', [$id]);
        }
        if ($related) {
            Links::add($id, (int) $related['id'], 'related');
        }
        self::autoReply($t);
        return ['imported', $id];
    }

    /** Απάντηση παραλαβής ή εκτός ωραρίου */
    public static function autoReply(array $t): void
    {
        $tid = (int) $t['tenant_id'];
        if (!empty($t['mailbox_id']) && db()->value("SELECT 1 FROM ticket_mailboxes WHERE id = ? AND tenant_id = ? AND auto_reply = 'off'", [$t['mailbox_id'], $tid])) {
            return; // το mailbox δεν στέλνει απάντηση παραλαβής
        }
        $closed = !Hours::isOpen(Hours::forDepartment($t['department_id'] ? (int) $t['department_id'] : null, $tid));
        if ($closed && Mailboxes::setting('hours_reply', $tid) === '1') {
            Templates::sendAuto('out_of_hours', $t);
        } elseif (Mailboxes::setting('ack_enabled', $tid) === '1') {
            Templates::sendAuto('ack', $t);
        }
    }

    // ================================================================== εύρεση ticket

    public static function findTicket(array $mail, string $subject, int $tid): ?array
    {
        $ids = array_filter(array_merge([$mail['in_reply_to'] ?? null], array_reverse($mail['references'] ?? [])));
        foreach (array_slice(array_unique($ids), 0, 20) as $mid) {
            $t = db()->first('SELECT t.* FROM ticket_messages m JOIN tickets t ON t.id = m.ticket_id AND t.deleted_at IS NULL WHERE m.tenant_id = ? AND m.message_id = ? ORDER BY m.id DESC LIMIT 1', [$tid, $mid]);
            if ($t) {
                return $t;
            }
        }
        // [#T-0042] στο θέμα (ή σκέτο #T-0042)
        if (preg_match_all('/\[#?([\p{L}\p{N}\-_\/.]{2,40})\]|#([\p{L}\p{N}][\p{L}\p{N}\-_\/.]{1,39})/u', $subject, $m)) {
            foreach (array_filter(array_merge($m[1], $m[2])) as $num) {
                $t = db()->first('SELECT * FROM tickets WHERE tenant_id = ? AND number = ? AND deleted_at IS NULL', [$tid, $num]);
                if ($t) {
                    return $t;
                }
            }
        }
        return null;
    }

    public static function cleanSubject(string $s): string
    {
        $s = (string) preg_replace('/^((re|fw|fwd|απ|σχετ|προώθ|tr|aw|wg)\s*(\[\d+\])?\s*:\s*)+/iu', '', trim($s));
        return trim($s) !== '' ? mb_substr(trim($s), 0, 255) : '(χωρίς θέμα)';
    }

    // ================================================================== έλεγχοι

    private static function isOwnAddress(string $email, int $tid): bool
    {
        if (db()->value('SELECT 1 FROM ticket_mailboxes WHERE tenant_id = ? AND address = ?', [$tid, $email])) {
            return true;
        }
        $from = mb_strtolower((string) \App\Core\Settings::get('mail_from_address', ''));
        return $from !== '' && $from === $email;
    }

    public static function isAutomatic(array $mail, string $from): bool
    {
        $h = $mail['headers'] ?? [];
        $get = static fn (string $k) => mb_strtolower(trim((string) ($h[$k][0] ?? '')));
        if (($a = $get('auto-submitted')) !== '' && $a !== 'no') {
            return true;
        }
        if (in_array($get('precedence'), ['bulk', 'junk', 'list', 'auto_reply'], true)) {
            return true;
        }
        if ($get('x-autoreply') !== '' || $get('x-autorespond') !== '') {
            return true;
        }
        // Τα αυτόματα μηνύματα του Exchange (εκτός γραφείου, κανόνες) ζητούν να μην απαντηθούν: All ή OOF / AutoReply
        $suppress = array_map('trim', explode(',', $get('x-auto-response-suppress')));
        if (array_intersect($suppress, ['all', 'oof', 'autoreply'])) {
            return true;
        }
        if (isset($h['list-unsubscribe']) || isset($h['list-id'])) {
            return true;
        }
        $local = strstr($from, '@', true) ?: '';
        if (preg_match('/^(no-?reply|do-?not-?reply|mailer-daemon|postmaster|bounces?|notifications?)([+.\-_]|$)/i', $local)) {
            return true;
        }
        $subject = mb_strtolower((string) ($mail['subject'] ?? ''));
        return (bool) preg_match('/^(auto(matic)? ?reply|out of office|αυτόματη απάντηση|εκτός γραφείου|undeliverable|delivery status notification|mail delivery failed)/u', $subject);
    }

    /** Αναφορά μη παράδοσης: multipart/report, X-Failed-Recipients ή mailer-daemon με αντίστοιχο θέμα */
    public static function isBounce(array $mail, string $from): bool
    {
        $h = $mail['headers'] ?? [];
        $ct = mb_strtolower((string) ($h['content-type'][0] ?? ''));
        if (str_contains($ct, 'multipart/report') && str_contains($ct, 'delivery-status')) {
            return true;
        }
        if (!empty($h['x-failed-recipients'])) {
            return true;
        }
        foreach ($mail['attachments'] ?? [] as $a) {
            if (in_array(mb_strtolower((string) ($a['mime'] ?? '')), ['message/delivery-status', 'message/global-delivery-status'], true)) {
                return true;
            }
        }
        $local = mb_strtolower(strstr($from, '@', true) ?: '');
        $subject = mb_strtolower((string) ($mail['subject'] ?? ''));
        return in_array($local, ['mailer-daemon', 'postmaster', 'microsoftexchange329e71ec88ae4615bbc36ab6ce41109e'], true)
            && (bool) preg_match('/(undeliver|delivery (status|has failed|failure)|returned mail|failure notice|mail delivery|μη παράδοση|δεν (ήταν|είναι) δυνατή η παράδοση)/u', $subject);
    }

    /** Βρίσκει την απάντησή μας που επέστρεψε (In-Reply-To / References / Message-ID μέσα στην αναφορά) και τη σημειώνει ως αποτυχημένη */
    private static function bounce(array $mail, int $tid): array
    {
        $ids = array_filter(array_merge([$mail['in_reply_to'] ?? null], $mail['references'] ?? []));
        $blob = (string) ($mail['text'] ?? '') . ' ' . strip_tags((string) ($mail['html'] ?? ''));
        foreach ($mail['attachments'] ?? [] as $a) {
            if (preg_match('#^(message/|text/rfc822-headers)#i', (string) ($a['mime'] ?? ''))) {
                $blob .= ' ' . substr((string) ($a['data'] ?? ''), 0, 200000);
            }
        }
        if (preg_match_all('/Message-ID:\s*<([^>\s]{3,250})>/i', $blob, $m)) {
            $ids = array_merge($ids, $m[1]);
        }
        $reason = '';
        if (preg_match('/Diagnostic-Code:\s*(?:smtp;\s*)?([^\r\n]{3,200})/i', $blob, $m)) {
            $reason = trim($m[1]);
        } elseif (preg_match('/\b(5\.\d\.\d{1,3}[^\r\n]{0,160})/', $blob, $m)) {
            $reason = trim($m[1]);
        }
        $failed = implode(', ', array_slice(array_map('trim', explode(',', (string) ($mail['headers']['x-failed-recipients'][0] ?? ''))), 0, 5));
        foreach (array_slice(array_unique(array_map([MimeParser::class, 'id'], $ids)), 0, 30) as $mid) {
            if (!$mid) {
                continue;
            }
            $msg = db()->first("SELECT m.id, m.ticket_id FROM ticket_messages m JOIN tickets t ON t.id = m.ticket_id AND t.deleted_at IS NULL
                WHERE m.tenant_id = ? AND m.message_id = ? AND m.kind IN ('reply','forward','system') ORDER BY m.id DESC LIMIT 1", [$tid, $mid]);
            if (!$msg) {
                continue;
            }
            $error = 'Επιστράφηκε από τον διακομιστή του παραλήπτη' . ($failed !== '' ? ' (' . $failed . ')' : '') . ($reason !== '' ? ': ' . $reason : '.');
            db()->update('ticket_messages', ['mail_status' => 'failed', 'mail_error' => mb_substr($error, 0, 480)], 'id = ?', [$msg['id']]);
            Tickets::asSystem(static fn () => Tickets::event((int) $msg['ticket_id'], 'mail_bounced', null, null, mb_substr($error, 0, 255)));
            return ['bounce', (int) $msg['ticket_id'], $error];
        }
        return ['bounce', null, $reason !== '' ? $reason : 'Αναφορά μη παράδοσης χωρίς αντίστοιχο μήνυμα'];
    }

    /** Headers του email (για «Προβολή headers»), χωρίς τα πολύ μεγάλα, έως 32 KB */
    private static function storeHeaders(int $messageId, array $mail, int $boxId): void
    {
        $lines = [];
        $size = 0;
        foreach ($mail['headers'] ?? [] as $name => $values) {
            foreach ((array) $values as $v) {
                $line = $name . ': ' . mb_substr(preg_replace('/[\r\n]+\s*/', ' ', (string) $v) ?? '', 0, 2000);
                $size += strlen($line);
                if ($size > 32768) {
                    break 2;
                }
                $lines[] = $line;
            }
        }
        db()->update('ticket_messages', ['headers' => $lines ? implode("\n", $lines) : null, 'mailbox_id' => $boxId ?: null], 'id = ?', [$messageId]);
    }

    private static function ccList(array $mail, array $box, int $tid): array
    {
        if (Mailboxes::setting('cc_policy', $tid) === 'ignore') {
            return [];
        }
        $out = [];
        foreach (array_merge($mail['cc'] ?? [], $mail['to'] ?? []) as [$a]) {
            $a = mb_strtolower((string) $a);
            if ($a !== '' && $a !== mb_strtolower((string) $box['address']) && !self::isOwnAddress($a, $tid) && filter_var($a, FILTER_VALIDATE_EMAIL)) {
                $out[] = $a;
            }
        }
        return array_values(array_unique($out));
    }

    // ================================================================== επαφές

    public static function contactFor(string $email, int $tid): ?int
    {
        return ((int) db()->value('SELECT id FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$tid, $email])) ?: null;
    }

    /** Νέα επαφή από άγνωστο αποστολέα· εταιρεία από το domain (email ή ιστοσελίδα πελάτη), εκτός από δημόσια domains */
    private static function createContact(string $email, string $name, int $tid): ?int
    {
        $name = trim($name, " \"'");
        $parts = $name !== '' && !str_contains($name, '@') ? preg_split('/\s+/u', $name, 2) : [strstr($email, '@', true) ?: $email];
        $domain = substr((string) strrchr($email, '@'), 1);
        $company = null;
        if ($domain && !in_array($domain, ['gmail.com', 'yahoo.com', 'yahoo.gr', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'otenet.gr', 'windowslive.com', 'hotmail.gr', 'protonmail.com', 'gmx.com'], true)) {
            $company = ((int) db()->value(
                "SELECT id FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL AND (email LIKE ? OR website LIKE ? OR website LIKE ?) ORDER BY id LIMIT 1",
                [$tid, '%@' . $domain, '%://' . $domain . '%', '%://www.' . $domain . '%']
            )) ?: null;
        }
        try {
            $id = db()->insert('crm_contacts', [
                'tenant_id' => $tid, 'first_name' => mb_substr((string) ($parts[0] ?? $email), 0, 100), 'last_name' => isset($parts[1]) ? mb_substr((string) $parts[1], 0, 100) : null,
                'email' => $email, 'company_id' => $company, 'lifecycle' => 'customer', 'created_at' => now(),
            ]);
            \App\Core\Audit::log('crm.contact_created', 'Νέα επαφή από email ticket: ' . $email, 'contact', $id, ['via' => 'tickets.email']);
            return $id;
        } catch (Throwable $e) {
            Tickets::log($e);
            return null;
        }
    }

    // ================================================================== σώμα και συνημμένα

    /** Καθαρό HTML σώμα (χωρίς παλιό κείμενο αν ζητείται) και λίστα cid εικόνων που αναφέρονται */
    public static function body(array $mail, int $tid): array
    {
        $html = (string) ($mail['html'] ?? '');
        if (trim($html) === '') {
            $html = Tickets::textToHtml((string) ($mail['text'] ?? ''));
        }
        // μόνο το σώμα (όχι <head>/<style>)
        if (preg_match('#<body[^>]*>(.*)</body>#is', $html, $m)) {
            $html = $m[1];
        }
        $html = (string) preg_replace('#<(style|script|head)[^>]*>.*?</\1>#is', '', $html);
        if (Mailboxes::setting('strip_quotes', $tid) === '1') {
            $html = self::stripQuoted($html);
        }
        preg_match_all('/cid:([^"\'\s>)]+)/i', $html, $m);
        $cids = array_values(array_unique(array_map(static fn ($c) => trim(rawurldecode($c), '<>'), $m[1])));
        return ['html' => $html, 'cids' => $cids];
    }

    /** Αφαιρεί το παλιό (quoted) κείμενο: Gmail / Outlook / Apple Mail / «Στις … έγραψε:» */
    public static function stripQuoted(string $html): string
    {
        $cut = self::quoteOffset($html);
        return $cut !== null ? substr($html, 0, $cut) : $html;
    }

    /**
     * Για την προβολή: [νέο κείμενο, παλιό κείμενο ή null]. Τα δύο κομμάτια ξαναπερνούν από τον HtmlSanitizer
     * ώστε να κλείνουν σωστά τα στοιχεία που κόπηκαν.
     */
    public static function splitQuoted(string $html): array
    {
        $cut = self::quoteOffset($html);
        if ($cut === null) {
            return [$html, null];
        }
        $max = strlen($html) + 1000;
        $quoted = HtmlSanitizer::clean(substr($html, $cut), $max);
        if (trim(strip_tags($quoted, '<img>')) === '') {
            return [$html, null];
        }
        return [HtmlSanitizer::clean(substr($html, 0, $cut), $max), $quoted];
    }

    /** Θέση όπου αρχίζει το παλιό κείμενο (ή null) */
    private static function quoteOffset(string $html): ?int
    {
        $markers = [
            '#<div[^>]+class="[^"]*gmail_quote[^"]*"#i',
            '#<div[^>]+id="(divRplyFwdMsg|appendonsend)"#i',
            '#<blockquote[^>]+type="cite"#i',
            '#<hr[^>]*>\s*(<div[^>]*>\s*)?<(b|font|span)[^>]*>\s*(From|Από):#iu',
            '#<div[^>]+style="[^"]*border-top:\s*solid\s*\#E1E1E1#i',
            '#(<p[^>]*>|<div[^>]*>|<br\s*/?>)\s*(On|Στις)\s[^<]{6,200}(wrote|έγραψε)\s*:#iu',
            '#-{2,}\s*(Original Message|Αρχικό μήνυμα)\s*-{2,}#iu',
        ];
        $cut = strlen($html);
        foreach ($markers as $re) {
            if (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE) && $m[0][1] > 20 && $m[0][1] < $cut) {
                $cut = $m[0][1];
            }
        }
        return $cut < strlen($html) ? $cut : null;
    }

    private static function storeAttachments(array $t, int $messageId, array $mail, array $usedCids): void
    {
        $tid = (int) $t['tenant_id'];
        $max = (int) Mailboxes::setting('max_attach_mb', $tid) * 1024 * 1024;
        $inline = Mailboxes::setting('inline_images', $tid) === '1';
        $map = [];
        $skipped = [];
        foreach ($mail['attachments'] ?? [] as $a) {
            $data = (string) ($a['data'] ?? '');
            $cid = $a['cid'] ?? null;
            if ($data === '') {
                continue;
            }
            $isInlineImg = $cid && in_array($cid, $usedCids, true) && str_starts_with((string) $a['mime'], 'image/');
            if ($isInlineImg && !$inline) {
                continue;
            }
            // Μικρές εικόνες υπογραφών που δεν χρησιμοποιούνται στο σώμα: παραλείπονται
            if (!empty($a['inline']) && !$isInlineImg && str_starts_with((string) $a['mime'], 'image/') && strlen($data) < 15000) {
                continue;
            }
            if (strlen($data) > $max) {
                $skipped[] = (string) $a['name'] . ' (' . format_bytes(strlen($data)) . ')';
                continue;
            }
            try {
                $meta = self::storeBytes((string) $a['name'], $data, $tid);
            } catch (Throwable $e) {
                $skipped[] = (string) $a['name'] . ': ' . $e->getMessage();
                continue;
            }
            $fid = Tickets::attach($t, $messageId, $meta, null, $isInlineImg ? $cid : null);
            if ($fid && $isInlineImg) {
                $map[$cid] = $fid;
            }
        }
        if ($map) {
            $html = (string) db()->value('SELECT body_html FROM ticket_messages WHERE id = ?', [$messageId]);
            foreach ($map as $cid => $fid) {
                $html = str_ireplace(['cid:' . $cid, 'cid:' . rawurlencode($cid)], url('/tickets/files/' . $fid . '?inline=1'), $html);
            }
            db()->update('ticket_messages', ['body_html' => $html], 'id = ?', [$messageId]);
        }
        if ($skipped) {
            Tickets::event((int) $t['id'], 'attachments_skipped', null, null, mb_substr(implode('; ', $skipped), 0, 255));
        }
    }

    /** Αποθήκευση bytes ως αρχείο (ίδιοι έλεγχοι ασφαλείας με τα ανεβάσματα) */
    public static function storeBytes(string $name, string $data, int $tid): array
    {
        $name = Files::cleanName($name);
        $ext = Files::ext($name);
        if (in_array($ext, Files::blockedExtensions(), true) || preg_match('/\.(php\d?|phtml|phar)\./i', $name)) {
            throw new \RuntimeException('τύπος αρχείου που δεν επιτρέπεται');
        }
        UploadPolicy::check('files', $name, $ext, strlen($data));
        $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($data) ?: 'application/octet-stream');
        if (in_array($mime, ['application/x-php', 'text/x-php', 'application/x-httpd-php', 'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-sharedlib'], true)) {
            throw new \RuntimeException('τύπος αρχείου που δεν επιτρέπεται');
        }
        $rel = 'files/' . $tid . '/' . date('Y/m');
        $dir = UploadPolicy::writeRoot() . '/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('δεν ήταν δυνατή η αποθήκευση');
        }
        $file = bin2hex(random_bytes(16)) . '.bin';
        if (file_put_contents($dir . '/' . $file, $data, LOCK_EX) === false) {
            throw new \RuntimeException('δεν ήταν δυνατή η αποθήκευση');
        }
        @chmod($dir . '/' . $file, 0640);
        return ['name' => $name, 'ext' => $ext, 'mime' => mb_substr($mime, 0, 120), 'size' => strlen($data), 'sha256' => hash('sha256', $data), 'path' => $rel . '/' . $file];
    }
}
