<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Crypto;
use App\Core\Modules;
use App\Core\Session;
use App\Core\Tenant;
use Throwable;

/**
 * Δημόσιο κέντρο υποστήριξης ενός οργανισμού (/help/{slug}): γνωσιακή βάση, πύλη πελατών, φόρμες ιστοσελίδας.
 *
 * Σύνδεση πελάτη χωρίς κωδικό: σύνδεσμος μιας χρήσης στο email (30 λεπτά, μόνο το hash στη βάση).
 * Ο πελάτης βλέπει τα αιτήματα με το email του (ή των επαφών του / της εταιρείας του, αν επιτρέπεται),
 * χωρίς εσωτερικές σημειώσεις και χωρίς προγραμματισμένες απαντήσεις που δεν έχουν σταλεί.
 */
final class Portal
{
    public const SESSION_HOURS = 12;
    public const LINK_MINUTES = 30;

    // ================================================================== οργανισμός

    /** Ο οργανισμός της δημόσιας σελίδας (ενεργός, με ενεργή την ενότητα tickets). Ορίζεται ως τρέχων για το αίτημα. */
    public static function tenant(string $slug): ?array
    {
        $t = db()->first("SELECT * FROM tenants WHERE slug = ? AND status = 'active' AND deleted_at IS NULL", [$slug]);
        if (!$t || !Modules::enabled('tickets', (int) $t['id'])) {
            return null;
        }
        Tenant::set($t);
        return $t;
    }

    public static function base(array $tenant): string
    {
        return '/help/' . rawurlencode((string) $tenant['slug']);
    }

    /**
     * Απόλυτο URL για email. Χρησιμοποιεί το app_url· χωρίς αυτό, μόνο αν το Host του αιτήματος είναι ο server
     * (ώστε ένα πλαστό Host header να μη στείλει σύνδεσμο σύνδεσης σε ξένο domain).
     */
    public static function absolute(string $path): ?string
    {
        $base = rtrim((string) setting('app_url', ''), '/');
        if ($base !== '') {
            return $base . $path;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $server = strtolower((string) ($_SERVER['SERVER_NAME'] ?? ''));
        // όνομα χωρίς θύρα (και χωρίς [] για IPv6, π.χ. [::1]:8000)
        $hostName = preg_match('/^\[([^\]]+)\](?::\d+)?$/', $host, $m) ? $m[1] : (string) preg_replace('/:\d+$/', '', $host);
        if (PHP_SAPI === 'cli' || $host === '' || ($server !== '' && $hostName !== trim($server, '[]') && !in_array($hostName, ['localhost', '127.0.0.1', '::1'], true))) {
            return null;
        }
        $scheme = is_https() ? 'https' : 'http';
        return $scheme . '://' . $host . \App\Core\App::$basePath . $path;
    }

    // ================================================================== όρια αιτημάτων

    /** true αν επιτρέπεται (και καταγράφει το αίτημα), false αν ξεπεράστηκε το όριο στο χρονικό παράθυρο */
    public static function throttle(string $bucket, int $max, int $seconds): bool
    {
        $key = substr($bucket, 0, 20) . ':' . sha1($bucket);
        $since = date('Y-m-d H:i:s', time() - $seconds);
        if ((int) db()->value('SELECT COUNT(*) FROM ticket_public_hits WHERE bucket = ? AND created_at >= ?', [$key, $since]) >= $max) {
            return false;
        }
        db()->insert('ticket_public_hits', ['bucket' => $key, 'created_at' => now()]);
        if (random_int(1, 50) === 1) {
            db()->query('DELETE FROM ticket_public_hits WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        }
        return true;
    }

    public static function ipKey(): string
    {
        return request_ip();
    }

    // ================================================================== σύνδεση πελάτη

    /** Μπορεί το email να συνδεθεί; (επαφή του CRM ή, αν επιτρέπεται, όποιος έχει ανοίξει αίτημα) */
    public static function canLogin(string $email, int $tid): bool
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || Setup::get('portal_enabled', $tid) !== '1' || Mailboxes::blocked($email, $tid)) {
            return false;
        }
        if (db()->value('SELECT 1 FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL LIMIT 1', [$tid, $email])) {
            return true;
        }
        return Setup::get('portal_access', $tid) === 'requesters'
            && (bool) db()->value('SELECT 1 FROM tickets WHERE tenant_id = ? AND requester_email = ? AND deleted_at IS NULL LIMIT 1', [$tid, $email]);
    }

    /** Νέος σύνδεσμος σύνδεσης: επιστρέφει το token (μόνο το hash αποθηκεύεται) */
    public static function issueToken(string $email, int $tid): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        db()->insert('ticket_portal_tokens', [
            'tenant_id' => $tid, 'email' => mb_strtolower($email), 'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + self::LINK_MINUTES * 60), 'ip' => request_ip(), 'created_at' => now(),
        ]);
        return $token;
    }

    /** Εξαργύρωση συνδέσμου: το email του, ή null αν δεν ισχύει (λάθος, ληγμένος, χρησιμοποιημένος, άλλου οργανισμού) */
    public static function consume(string $token, int $tid): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) {
            return null;
        }
        $row = db()->first('SELECT * FROM ticket_portal_tokens WHERE token_hash = ? AND tenant_id = ?', [hash('sha256', $token), $tid]);
        if (!$row || $row['used_at'] || strtotime((string) $row['expires_at']) < time()) {
            return null;
        }
        db()->update('ticket_portal_tokens', ['used_at' => now()], 'id = ? AND used_at IS NULL', [$row['id']]);
        if (!self::canLogin((string) $row['email'], $tid)) {
            return null;
        }
        return (string) $row['email'];
    }

    /**
     * Αίτημα συνδέσμου: στέλνει email μόνο αν το email μπορεί να συνδεθεί. Η απάντηση προς τον χρήστη είναι ίδια σε κάθε περίπτωση.
     */
    public static function requestLink(string $email, array $tenant): void
    {
        $tid = (int) $tenant['id'];
        $email = mb_strtolower(trim($email));
        if (!self::canLogin($email, $tid) || !self::throttle('plink:' . $tid . ':' . $email, 3, 900)) {
            return;
        }
        $link = self::absolute(self::base($tenant) . '/auth/' . self::issueToken($email, $tid));
        if ($link === null) {
            Tickets::log(new \RuntimeException('Πύλη: δεν στάλθηκε σύνδεσμος σύνδεσης γιατί λείπει το app_url (Ρυθμίσεις → Γενικά).'));
            return;
        }
        self::mail('portal_link', $email, $tid, ['{portal.link}' => $link]);
    }

    /** Email προς πελάτη από πρότυπο χωρίς ticket (π.χ. σύνδεσμος πύλης), από το mailbox του προεπιλεγμένου τμήματος */
    public static function mail(string $key, string $email, int $tid, array $vars): bool
    {
        $dept = (int) Setup::get('default_department', $tid) ?: (int) db()->value('SELECT id FROM ticket_departments WHERE tenant_id = ? AND active = 1 ORDER BY sort, id LIMIT 1', [$tid]);
        $tpl = Templates::get($key, $dept ?: null, 'el', $tid);
        if (!$tpl) {
            return false;
        }
        $org = (string) (db()->value('SELECT name FROM tenants WHERE id = ?', [$tid]) ?: '');
        [$subject, $html] = Templates::format($tpl, $vars + ['{org.name}' => $org, '{customer.name}' => '', '{portal.link}' => '', '{survey.link}' => '']);
        $pseudo = ['tenant_id' => $tid, 'mailbox_id' => null, 'department_id' => $dept ?: null];
        try {
            $box = Mailboxes::forTicket($pseudo);
            $from = Mailboxes::fromFor($pseudo, $box);
            Outbound::send($box, [
                'from' => $from, 'to' => [$email], 'cc' => [], 'bcc' => [], 'subject' => $subject,
                'html' => '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;line-height:1.55">' . $html . '</div>', 'text' => Tickets::toText($html),
                'message_id' => Mime::newId(substr((string) strrchr($from[0], '@'), 1) ?: 'localhost', 'tkp' . $tid), 'in_reply_to' => null, 'references' => [],
                'reply_to' => $box['address'] ?? null, 'attachments' => [], 'auto' => true, 'reply_to_external' => null,
            ], $tid);
            return true;
        } catch (Throwable $e) {
            Tickets::log($e);
            return false;
        }
    }

    public static function login(string $email, int $tid): void
    {
        Session::regenerate();
        $_SESSION['portal'][$tid] = ['email' => mb_strtolower($email), 'at' => time()];
    }

    public static function logout(int $tid): void
    {
        unset($_SESSION['portal'][$tid]);
        Session::regenerate();
    }

    /**
     * Ο συνδεδεμένος πελάτης: email, όνομα, επαφές και εταιρείες του. null αν δεν έχει συνδεθεί, έληξε ή δεν επιτρέπεται πια.
     */
    public static function customer(int $tid): ?array
    {
        $s = $_SESSION['portal'][$tid] ?? null;
        if (!is_array($s) || empty($s['email']) || (int) ($s['at'] ?? 0) < time() - self::SESSION_HOURS * 3600) {
            return null;
        }
        if (!self::canLogin((string) $s['email'], $tid)) {
            unset($_SESSION['portal'][$tid]);
            return null;
        }
        $contacts = db()->all('SELECT id, company_id, first_name, last_name FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL', [$tid, $s['email']]);
        $name = $contacts ? trim($contacts[0]['first_name'] . ' ' . $contacts[0]['last_name']) : '';
        if ($name === '') {
            $name = (string) (db()->value('SELECT requester_name FROM tickets WHERE tenant_id = ? AND requester_email = ? AND requester_name IS NOT NULL ORDER BY id DESC LIMIT 1', [$tid, $s['email']]) ?: '');
        }
        return [
            'email' => (string) $s['email'], 'name' => $name,
            'contact_ids' => array_map('intval', array_column($contacts, 'id')),
            'company_ids' => array_values(array_unique(array_filter(array_map('intval', array_column($contacts, 'company_id'))))),
            'contact_id' => $contacts ? (int) $contacts[0]['id'] : null,
        ];
    }

    // ================================================================== αιτήματα του πελάτη

    /** Συνθήκη SQL για τα tickets που βλέπει ο πελάτης */
    public static function ticketSql(array $c, int $tid, string $t = 't'): array
    {
        $or = ["$t.requester_email = ?"];
        $p = [$c['email']];
        if ($c['contact_ids']) {
            $or[] = "$t.contact_id IN (" . implode(',', $c['contact_ids']) . ')';
        }
        if ($c['company_ids'] && Setup::get('portal_company', $tid) === '1') {
            $or[] = "$t.company_id IN (" . implode(',', $c['company_ids']) . ')';
        }
        return ["$t.tenant_id = ? AND $t.deleted_at IS NULL AND $t.merged_into_id IS NULL AND (" . implode(' OR ', $or) . ')', array_merge([$tid], $p)];
    }

    public static function tickets(array $c, int $tid, string $filter = 'open'): array
    {
        [$ws, $wp] = self::ticketSql($c, $tid);
        $cat = $filter === 'closed' ? "('solved','closed')" : "('new','open','pending')";
        return db()->all("SELECT t.id, t.number, t.subject, t.status_id, t.status_category, t.created_at, t.last_activity_at, t.requester_email, t.csat_score
            FROM tickets t WHERE $ws AND t.status_category IN $cat ORDER BY t.last_activity_at DESC, t.id DESC LIMIT 200", $wp);
    }

    public static function ticket(array $c, int $tid, string $number): ?array
    {
        [$ws, $wp] = self::ticketSql($c, $tid);
        return db()->first("SELECT t.* FROM tickets t WHERE $ws AND t.number = ?", array_merge($wp, [$number]));
    }

    /** Μηνύματα που βλέπει ο πελάτης: δικά του και απαντήσεις που στάλθηκαν (όχι σημειώσεις / προωθήσεις / μηνύματα συστήματος) */
    public static function messages(array $t): array
    {
        $rows = db()->all("SELECT m.id, m.kind, m.body_html, m.from_name, m.from_email, m.created_at, u.name AS user_name FROM ticket_messages m LEFT JOIN users u ON u.id = m.user_id
            WHERE m.ticket_id = ? AND m.deleted_at IS NULL AND m.kind IN ('customer','reply') AND (m.scheduled_at IS NULL OR m.sent_at IS NOT NULL) ORDER BY m.id", [$t['id']]);
        $files = Tickets::filesFor(array_map('intval', array_column($rows, 'id')));
        foreach ($rows as &$m) {
            $m['files'] = $files[(int) $m['id']] ?? [];
        }
        return $rows;
    }

    /** Αρχείο ticket που επιτρέπεται να κατεβάσει ο πελάτης (συνημμένο σε ορατό μήνυμα) */
    public static function file(array $c, int $tid, int $fileId): ?array
    {
        $f = db()->first("SELECT f.*, m.ticket_id, m.kind FROM files f JOIN ticket_message_files mf ON mf.file_id = f.id JOIN ticket_messages m ON m.id = mf.message_id
            WHERE f.id = ? AND f.tenant_id = ? AND f.entity_type = 'ticket' AND f.deleted_at IS NULL AND m.deleted_at IS NULL AND m.kind IN ('customer','reply')
              AND (m.scheduled_at IS NULL OR m.sent_at IS NOT NULL)", [$fileId, $tid]);
        if (!$f) {
            return null;
        }
        [$ws, $wp] = self::ticketSql($c, $tid);
        return db()->value("SELECT 1 FROM tickets t WHERE $ws AND t.id = ?", array_merge($wp, [$f['ticket_id']])) ? $f : null;
    }

    /** Απλό κείμενο πελάτη → ασφαλές HTML (χωρίς μορφοποίηση από τον πελάτη) */
    public static function textHtml(string $text): string
    {
        return Tickets::textToHtml(mb_substr(trim(str_replace("\r", '', $text)), 0, 20000));
    }

    /**
     * Ανεβασμένα αρχεία της φόρμας (πεδίο files[]): μέχρι 5, με τους ελέγχους μεγέθους / τύπου των αρχείων της εφαρμογής.
     * @return list<array>
     */
    public static function uploads(string $field = 'files', int $max = 5): array
    {
        $up = $_FILES[$field] ?? null;
        if (!$up || !is_array($up['name'])) {
            return [];
        }
        $out = [];
        foreach ($up['name'] as $i => $name) {
            if (($up['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || $name === '') {
                continue;
            }
            if (count($out) >= $max) {
                throw new \RuntimeException("Μέχρι {$max} αρχεία ανά μήνυμα.");
            }
            $out[] = ['name' => $name, 'type' => $up['type'][$i] ?? '', 'tmp_name' => $up['tmp_name'][$i] ?? '', 'error' => $up['error'][$i] ?? 0, 'size' => $up['size'][$i] ?? 0];
        }
        return $out;
    }

    // ================================================================== φόρμες ιστοσελίδας

    public static function form(string $key): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{20}$/', $key)) {
            return null;
        }
        return db()->first('SELECT * FROM ticket_forms WHERE public_key = ? AND active = 1', [$key]) ?: null;
    }

    public static function newFormKey(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $k = '';
        for ($i = 0; $i < 20; $i++) {
            $k .= $abc[random_int(0, strlen($abc) - 1)];
        }
        return $k;
    }

    /** Υπογεγραμμένο token φόρμας (χρόνος εμφάνισης + HMAC): δεν χρειάζεται cookie, ώστε να δουλεύει και σε iframe άλλου ιστότοπου */
    public static function formToken(array $form): string
    {
        $ts = (string) time();
        return $ts . '.' . substr(Crypto::mac($form['public_key'] . '|' . $ts, 'ticket-form'), 0, 40);
    }

    /** null = εντάξει, αλλιώς λόγος απόρριψης (για καταγραφή· ο χρήστης βλέπει γενικό μήνυμα) */
    public static function checkFormToken(array $form, string $token, int $minSeconds = 3): ?string
    {
        if (!preg_match('/^(\d{10})\.([a-f0-9]{40})$/', $token, $m)) {
            return 'token';
        }
        if (!hash_equals(substr(Crypto::mac($form['public_key'] . '|' . $m[1], 'ticket-form'), 0, 40), $m[2])) {
            return 'token';
        }
        $age = time() - (int) $m[1];
        if ($age < $minSeconds) {
            return 'fast';
        }
        return $age > 86400 ? 'expired' : null;
    }

    /** Επιτρεπόμενοι ιστότοποι για ενσωμάτωση (https://host[:port]), από τη λίστα της φόρμας */
    public static function frameOrigins(array $form): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', (string) $form['allowed_domains']) ?: [] as $d) {
            $d = strtolower(trim($d));
            if ($d === '') {
                continue;
            }
            if (!preg_match('#^https?://#', $d)) {
                $d = 'https://' . $d;
            }
            $p = parse_url($d);
            if (!empty($p['host']) && preg_match('/^[a-z0-9.-]+$/', $p['host'])) {
                $out[] = $p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . (int) $p['port'] : '');
            }
        }
        return array_values(array_unique($out));
    }

    /** Κατηγορίες που επιλέγει ο πελάτης (σημαία «Στην πύλη») */
    public static function categories(int $tid, ?int $department = null): array
    {
        $rows = db()->all('SELECT id, name, department_id, parent_id FROM ticket_categories WHERE tenant_id = ? AND active = 1 AND portal = 1 ORDER BY sort, name', [$tid]);
        return array_values(array_filter($rows, static fn ($r) => !$department || !$r['department_id'] || (int) $r['department_id'] === $department));
    }

    /** Πρόσθετα πεδία της πύλης / φόρμας για νέο αίτημα (σημαία «Στην πύλη»), όπως τα δέχεται το partial tickets/_custom_fields */
    public static function fieldRows(array $pseudo, array $values = []): array
    {
        $rows = [];
        foreach (Fields::defs((int) $pseudo['tenant_id']) as $k => $f) {
            if ((int) $f['portal'] === 1 && Fields::applies($f, $pseudo)) {
                $rows[] = ['f' => $f, 'v' => $values[$k] ?? null, 'visible' => Fields::visible($f, $pseudo, $values)];
            }
        }
        return $rows;
    }

    /**
     * Τιμές πρόσθετων πεδίων από τη φόρμα: μόνο τα πεδία της πύλης. [τιμές, σφάλματα]
     */
    public static function fieldValues(array $pseudo, array $in): array
    {
        $allowed = array_column(array_column(self::fieldRows($pseudo), 'f'), 'key');
        [$vals, $errors] = Fields::fromInput($pseudo, array_intersect_key($in, array_flip($allowed)));
        $vals = array_intersect_key($vals, array_flip($allowed));
        foreach (Fields::missing($pseudo, $vals, 'create') as $k => $label) {
            if (in_array($k, $allowed, true)) {
                $errors['cf_' . $k] = "Συμπληρώστε το «{$label}».";
            }
        }
        return [$vals, $errors];
    }
}
