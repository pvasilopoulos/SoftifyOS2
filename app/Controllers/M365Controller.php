<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Integrations\Microsoft;
use App\Integrations\NotConnected;
use RuntimeException;

/**
 * Connector Microsoft 365: ο χρήστης συνδέει τον δικό του λογαριασμό και βλέπει / στέλνει email
 * και διαχειρίζεται το ημερολόγιο Outlook μέσα από την εφαρμογή (Microsoft Graph, delegated).
 */
final class M365Controller extends Controller
{
    public const FOLDERS = [
        'inbox'        => ['Εισερχόμενα', 'mail'],
        'sentitems'    => ['Απεσταλμένα', 'send'],
        'drafts'       => ['Πρόχειρα', 'edit'],
        'archive'      => ['Αρχείο', 'database'],
        'deleteditems' => ['Διαγραμμένα', 'trash'],
    ];
    private const PER_PAGE = 25;

    /** Φίλτρα λίστας email: κλειδί => [ετικέτα, συνθήκη $filter του Graph] */
    public const FILTERS = [
        'unread'      => ['Μη αναγνωσμένα', 'isRead eq false'],
        'flagged'     => ['Με σημαία', "flag/flagStatus eq 'flagged'"],
        'attachments' => ['Με συνημμένα', 'hasAttachments eq true'],
    ];

    // ------------------------------------------------------------------ σύνδεση

    public function index(): void
    {
        $uid = (int) Auth::id();
        $account = Microsoft::account($uid);
        $summary = null;
        $error = null;
        if (Microsoft::connectorEnabled() && Microsoft::connected($account)) {
            try {
                $summary = [
                    'unread' => can('m365.mail') ? (int) (Microsoft::graph($uid, 'GET', '/me/mailFolders/inbox', ['$select' => 'unreadItemCount'])['unreadItemCount'] ?? 0) : null,
                    'events' => can('m365.calendar') ? $this->events($uid, strtotime('today'), strtotime('+7 days'), 5) : [],
                ];
            } catch (NotConnected $e) {
                $account = Microsoft::account($uid);
                $error = $e->getMessage();
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }
        view('m365/index', [
            'title'     => 'Microsoft 365',
            'account'   => $account,
            'connected' => Microsoft::connected($account),
            'enabled'   => Microsoft::connectorEnabled(),
            'summary'   => $summary,
            'error'     => $error,
        ]);
    }

    public function connect(): void
    {
        if (!Microsoft::connectorEnabled()) {
            Session::toast('error', 'Ο connector Microsoft 365 δεν είναι ενεργός. Επικοινωνήστε με τον διαχειριστή.');
            redirect('/m365');
        }
        $return = (string) input('return', '');
        $account = Microsoft::account((int) Auth::id());
        header('Location: ' . Microsoft::authorizeUrl('connect', Microsoft::CONNECTOR_SCOPES, $return, (string) ($account['email'] ?? '')));
        exit;
    }

    public function disconnect(): void
    {
        $uid = (int) Auth::id();
        $account = Microsoft::account($uid);
        if ($account) {
            if (!empty($_POST['unlink'])) {
                db()->delete('oauth_accounts', 'id = ?', [$account['id']]);
            } else {
                Microsoft::disconnect($uid);
            }
            Audit::log('m365.disconnected', 'Αποσύνδεση λογαριασμού Microsoft 365' . (!empty($_POST['unlink']) ? ' (και από τη σύνδεση με Microsoft)' : ''), 'user', $uid);
        }
        Session::toast('success', 'Ο λογαριασμός Microsoft αποσυνδέθηκε. Μπορείτε να ανακαλέσετε την πρόσβαση και από το myaccount.microsoft.com.');
        redirect('/m365');
    }

    // ------------------------------------------------------------------ email

    public function mail(): void
    {
        $folder = (string) input('folder', 'inbox');
        if (!isset(self::FOLDERS[$folder])) {
            $folder = 'inbox';
        }
        $q = trim(mb_substr((string) input('q', ''), 0, 100));
        $page = max(1, (int) input('page', 1));
        $filter = (string) input('filter', '');
        $filter = isset(self::FILTERS[$filter]) ? $filter : '';
        $selected = (string) input('id', '');
        $selected = self::validId($selected) ? $selected : '';
        $this->guard(function (int $uid) use ($folder, $q, $page, $filter, $selected) {
            $sent = in_array($folder, ['sentitems', 'drafts'], true);
            $dateField = $sent ? 'sentDateTime' : 'receivedDateTime';
            $query = [
                '$select' => 'id,subject,from,toRecipients,receivedDateTime,sentDateTime,isRead,bodyPreview,hasAttachments,isDraft,importance,flag',
                '$top'    => self::PER_PAGE + 1,
            ];
            $headers = [];
            if ($q !== '') {
                // $search δεν συνδυάζεται με $orderby / $skip / $filter· η Microsoft ταξινομεί κατά ημερομηνία
                $query['$search'] = '"' . str_replace('"', '', $q) . '"';
                $headers[] = 'ConsistencyLevel: eventual';
            } else {
                $query['$orderby'] = $dateField . ' desc';
                $query['$skip'] = ($page - 1) * self::PER_PAGE;
                if ($filter !== '') {
                    // Το Graph θέλει το πεδίο ταξινόμησης πρώτο στο $filter όταν φιλτράρεται άλλο πεδίο
                    $query['$filter'] = $dateField . ' ge 1900-01-01T00:00:00Z and ' . self::FILTERS[$filter][1];
                }
            }
            $path = '/me/mailFolders/' . $folder . '/messages';
            try {
                $data = Microsoft::graph($uid, 'GET', $path, $query, null, $headers);
            } catch (NotConnected $e) {
                throw $e;
            } catch (RuntimeException $e) {
                if (!isset($query['$filter'])) {
                    throw $e;
                }
                // Αν ο συνδυασμός φίλτρου/ταξινόμησης δεν γίνει δεκτός: χωρίς ταξινόμηση στο server
                unset($query['$orderby']);
                $query['$filter'] = self::FILTERS[$filter][1];
                $data = Microsoft::graph($uid, 'GET', $path, $query, null, $headers);
                usort($data['value'], static fn ($a, $b) => strcmp((string) ($b[$dateField] ?? ''), (string) ($a[$dateField] ?? '')));
            }
            $messages = $data['value'] ?? [];
            $more = count($messages) > self::PER_PAGE && $q === '';
            $messages = array_slice($messages, 0, self::PER_PAGE);

            $pane = null;
            if ($selected !== '') {
                try {
                    $pane = $this->message($uid, $selected);
                } catch (NotConnected $e) {
                    throw $e;
                } catch (RuntimeException) {
                    $pane = null;
                }
            }
            view('m365/mail', [
                'title'    => self::FOLDERS[$folder][0] . ' · Email',
                'folder'   => $folder,
                'q'        => $q,
                'page'     => $page,
                'filter'   => $filter,
                'more'     => $more,
                'messages' => $messages,
                'unread'   => $this->unreadCounts($uid),
                'crm'      => $this->crmMatches(array_map(static fn ($m) => (string) ($m['from']['emailAddress']['address'] ?? ''), $messages)),
                'pane'     => $pane,
                'selected' => $selected,
            ]);
        });
    }

    /** GET /m365/mail/read?id=…[&pane=1] — πλήρης σελίδα (κινητό) ή μόνο το παράθυρο ανάγνωσης (AJAX) */
    public function read(): void
    {
        $id = (string) input('id', '');
        if (!self::validId($id)) {
            abort(404);
        }
        $asPane = (bool) input('pane');
        $folder = (string) input('folder', 'inbox');
        $folder = isset(self::FOLDERS[$folder]) ? $folder : 'inbox';
        if ($asPane) {
            try {
                echo partial('m365/_pane', $this->message((int) Auth::id(), $id) + ['folder' => $folder]);
            } catch (RuntimeException $e) {
                http_response_code($e instanceof NotConnected ? 401 : 502);
                echo '<div class="ms-pane-empty">' . icon('alert', 28) . '<p>' . e($e->getMessage()) . '</p></div>';
            }
            exit;
        }
        $this->guard(function (int $uid) use ($id, $folder) {
            $data = $this->message($uid, $id);
            view('m365/read', $data + [
                'title'  => ($data['msg']['subject'] ?? '') !== '' ? $data['msg']['subject'] : '(χωρίς θέμα)',
                'folder' => $folder,
                'unread' => [],
            ]);
        });
    }

    /** Μήνυμα + συνημμένα + αντιστοίχιση CRM (και σήμανση ως αναγνωσμένο) */
    private function message(int $uid, string $id): array
    {
        $msg = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($id), [
            '$select' => 'id,subject,from,toRecipients,ccRecipients,receivedDateTime,sentDateTime,isRead,body,hasAttachments,webLink,parentFolderId,isDraft,importance,flag',
        ]);
        if (!$msg) {
            throw new RuntimeException('Το μήνυμα δεν βρέθηκε.');
        }
        if (empty($msg['isRead'])) {
            try {
                Microsoft::graph($uid, 'PATCH', '/me/messages/' . rawurlencode($id), [], ['isRead' => true]);
                $msg['isRead'] = true;
            } catch (RuntimeException) {
                // όχι κρίσιμο
            }
        }
        $attachments = [];
        if (!empty($msg['hasAttachments'])) {
            $attachments = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($id) . '/attachments', ['$select' => 'id,name,size,contentType,isInline'])['value'] ?? [];
            $attachments = array_values(array_filter($attachments, static fn ($a) => empty($a['isInline'])));
        }
        $from = (string) ($msg['from']['emailAddress']['address'] ?? '');
        return ['msg' => $msg, 'attachments' => $attachments, 'crm' => $this->crmMatches([$from])[mb_strtolower($from)] ?? null];
    }

    /** POST /m365/mail/action — read | unread | flag | unflag | archive | delete */
    public function action(): void
    {
        $id = (string) ($_POST['id'] ?? '');
        $do = (string) ($_POST['do'] ?? '');
        $folder = (string) ($_POST['folder'] ?? 'inbox');
        $folder = isset(self::FOLDERS[$folder]) ? $folder : 'inbox';
        if (!self::validId($id) || !in_array($do, ['read', 'unread', 'flag', 'unflag', 'archive', 'delete'], true)) {
            abort(400);
        }
        $uid = (int) Auth::id();
        try {
            $path = '/me/messages/' . rawurlencode($id);
            match ($do) {
                'read', 'unread' => Microsoft::graph($uid, 'PATCH', $path, [], ['isRead' => $do === 'read']),
                'flag', 'unflag' => Microsoft::graph($uid, 'PATCH', $path, [], ['flag' => ['flagStatus' => $do === 'flag' ? 'flagged' : 'notFlagged']]),
                'archive'        => Microsoft::graph($uid, 'POST', $path . '/move', [], ['destinationId' => 'archive']),
                'delete'         => Microsoft::graph($uid, 'POST', $path . '/move', [], ['destinationId' => 'deleteditems']),
            };
        } catch (RuntimeException $e) {
            if (is_ajax()) {
                json(['ok' => false, 'error' => $e->getMessage()], 502);
            }
            Session::toast('error', $e->getMessage());
            redirect('/m365/mail?folder=' . $folder);
        }
        $msg = ['archive' => 'Το μήνυμα αρχειοθετήθηκε.', 'delete' => 'Το μήνυμα μεταφέρθηκε στα Διαγραμμένα.'][$do] ?? null;
        if (is_ajax()) {
            json(['ok' => true, 'message' => $msg]);
        }
        if ($msg) {
            Session::toast('success', $msg);
        }
        redirect('/m365/mail?folder=' . $folder . (in_array($do, ['archive', 'delete'], true) ? '' : '&id=' . rawurlencode($id)));
    }

    /** GET /m365/mail/attachment?id=&att= — λήψη συνημμένου (πάντα ως αρχείο, ποτέ εμφάνιση στη σελίδα) */
    public function attachment(): void
    {
        $id = (string) input('id', '');
        $att = (string) input('att', '');
        if (!self::validId($id) || !self::validId($att, 1)) {
            abort(404);
        }
        $this->guard(function (int $uid) use ($id, $att) {
            $a = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($id) . '/attachments/' . rawurlencode($att));
            if (!isset($a['contentBytes'])) {
                throw new RuntimeException('Αυτό το συνημμένο ανοίγει μόνο από το Outlook.');
            }
            $bytes = (string) base64_decode((string) $a['contentBytes'], true);
            $name = preg_replace('/[\x00-\x1F"\\\\\/]+/', '_', (string) ($a['name'] ?? 'attachment')) ?: 'attachment';
            header('Content-Type: application/octet-stream');
            header('X-Content-Type-Options: nosniff');
            header("Content-Disposition: attachment; filename=\"" . preg_replace('/[^\x20-\x7E]/', '_', $name) . "\"; filename*=UTF-8''" . rawurlencode($name));
            header('Content-Length: ' . strlen($bytes));
            header('Cache-Control: private, no-store');
            Audit::log('m365.attachment_downloaded', 'Λήψη συνημμένου email: ' . $name, null, null, ['size' => strlen($bytes), 'message' => $id]);
            echo $bytes;
            exit;
        });
    }

    public function compose(): void
    {
        $replyId = (string) input('reply', '');
        $forwardId = (string) input('forward', '');
        $mode = $forwardId !== '' ? 'forward' : (input('all') ? 'replyAll' : ($replyId !== '' ? 'reply' : 'new'));
        $refId = $forwardId !== '' ? $forwardId : $replyId;
        $this->guard(function (int $uid) use ($refId, $mode) {
            $original = null;
            if ($refId !== '') {
                if (!self::validId($refId)) {
                    abort(404);
                }
                $original = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($refId), [
                    '$select' => 'id,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,hasAttachments',
                ]);
            }
            view('m365/compose', [
                'title'    => ['forward' => 'Προώθηση', 'reply' => 'Απάντηση', 'replyAll' => 'Απάντηση σε όλους'][$mode] ?? 'Νέο email',
                'original' => $original,
                'mode'     => $mode,
                'to'       => (string) input('to', ''),
                'subject'  => (string) input('subject', ''),
            ]);
        });
    }

    public function send(): void
    {
        $replyId = (string) ($_POST['reply'] ?? '');
        $mode = (string) ($_POST['mode'] ?? 'new');
        $mode = in_array($mode, ['new', 'reply', 'replyAll', 'forward'], true) ? $mode : 'new';
        $body = trim((string) ($_POST['body'] ?? ''));
        $to = $this->recipients((string) ($_POST['to'] ?? ''));
        $cc = $this->recipients((string) ($_POST['cc'] ?? ''));
        $subject = trim(mb_substr((string) ($_POST['subject'] ?? ''), 0, 255));
        $folder = (string) ($_POST['folder'] ?? 'inbox');
        $folder = isset(self::FOLDERS[$folder]) ? $folder : 'inbox';
        $fromPane = !empty($_POST['pane']);

        $errors = [];
        if ($to === null) {
            $errors['to'] = 'Μη έγκυρη διεύθυνση email.';
        }
        if ($cc === null) {
            $errors['cc'] = 'Μη έγκυρη διεύθυνση email.';
        }
        if (($replyId === '' || $mode === 'forward') && !$to) {
            $errors['to'] = 'Συμπληρώστε τουλάχιστον έναν παραλήπτη.';
        }
        if ($replyId === '' && $subject === '') {
            $errors['subject'] = 'Συμπληρώστε θέμα.';
        }
        if ($body === '' && $mode !== 'forward') {
            $errors['body'] = 'Γράψτε το μήνυμα.';
        }
        if ($replyId !== '' && !self::validId($replyId)) {
            abort(404);
        }
        if ($errors) {
            if ($fromPane) {
                Session::toast('error', reset($errors));
                redirect('/m365/mail?folder=' . $folder . '&id=' . rawurlencode($replyId));
            }
            Session::flash('_errors', $errors);
            Session::flash('_old', array_intersect_key($_POST, array_flip(['to', 'cc', 'subject', 'body'])));
            back();
        }

        $this->guard(function (int $uid) use ($replyId, $mode, $body, $to, $cc, $subject, $folder, $fromPane) {
            $rcpt = static fn (array $list) => array_map(static fn ($a) => ['emailAddress' => ['address' => $a]], $list);
            if ($replyId !== '') {
                $payload = ['comment' => $body];
                if ($mode === 'forward') {
                    $payload['toRecipients'] = $rcpt($to);
                } elseif ($to || $cc) {
                    $payload['message'] = array_filter(['toRecipients' => $to ? $rcpt($to) : null, 'ccRecipients' => $cc ? $rcpt($cc) : null]);
                }
                $action = ['replyAll' => 'replyAll', 'forward' => 'forward'][$mode] ?? 'reply';
                Microsoft::graph($uid, 'POST', '/me/messages/' . rawurlencode($replyId) . '/' . $action, [], $payload);
            } else {
                Microsoft::graph($uid, 'POST', '/me/sendMail', [], [
                    'message' => [
                        'subject'      => $subject,
                        'body'         => ['contentType' => 'Text', 'content' => $body],
                        'toRecipients' => $rcpt($to),
                        'ccRecipients' => $rcpt($cc ?? []),
                    ],
                    'saveToSentItems' => true,
                ]);
            }
            Audit::log('m365.mail_sent', 'Αποστολή email μέσω Microsoft 365' . ($subject !== '' ? ": {$subject}" : ''), 'user', $uid, ['to' => implode(', ', $to ?? []), 'mode' => $mode]);
            Session::toast('success', $mode === 'forward' ? 'Το email προωθήθηκε.' : 'Το email στάλθηκε.');
            redirect('/m365/mail?folder=' . $folder . ($fromPane && $replyId !== '' ? '&id=' . rawurlencode($replyId) : ''));
        });
    }

    /** Αναγνωριστικά Graph (base64url με = + / -) */
    private static function validId(string $id, int $min = 10): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_=+\-\/]{' . $min . ',400}$/', $id);
    }

    /**
     * Αντιστοίχιση διευθύνσεων email με επαφές / πελάτες του CRM του τρέχοντος οργανισμού.
     * Πρώτα ακριβές email επαφής ή πελάτη, μετά το domain (όχι για δημόσια domains τύπου gmail).
     * @return array<string, array{type:string, id:int, name:string, url:string, company?:string, company_url?:string}>
     */
    private function crmMatches(array $emails): array
    {
        $tid = \App\Core\Tenant::id();
        $emails = array_values(array_unique(array_filter(array_map(static fn ($e) => mb_strtolower(trim((string) $e)), $emails), static fn ($e) => str_contains($e, '@'))));
        if (!$tid || !$emails || (!can('crm.contacts.view') && !can('crm.companies.view'))) {
            return [];
        }
        $out = [];
        $in = implode(',', array_fill(0, count($emails), '?'));
        if (can('crm.contacts.view')) {
            foreach (db()->all(
                "SELECT ct.id, ct.first_name, ct.last_name, LOWER(ct.email) AS email, co.id AS company_id, co.name AS company_name
                 FROM crm_contacts ct LEFT JOIN crm_companies co ON co.id = ct.company_id AND co.deleted_at IS NULL
                 WHERE ct.tenant_id = ? AND ct.deleted_at IS NULL AND LOWER(ct.email) IN ({$in})",
                [$tid, ...$emails]
            ) as $r) {
                $out[$r['email']] = [
                    'type' => 'contact', 'id' => (int) $r['id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']),
                    'url' => url('/crm/contacts/' . (int) $r['id']),
                ] + ($r['company_id'] && can('crm.companies.view') ? ['company' => $r['company_name'], 'company_url' => url('/crm/companies/' . (int) $r['company_id'])] : []);
            }
        }
        $left = array_values(array_diff($emails, array_keys($out)));
        if ($left && can('crm.companies.view')) {
            $public = ['gmail.com', 'yahoo.com', 'yahoo.gr', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'otenet.gr', 'windowslive.com', 'msn.com', 'protonmail.com', 'microsoft.com'];
            $domains = [];
            foreach ($left as $e) {
                $d = substr($e, strpos($e, '@') + 1);
                if (!in_array($d, $public, true)) {
                    $domains[$d][] = $e;
                }
            }
            $inE = implode(',', array_fill(0, count($left), '?'));
            $rows = db()->all(
                "SELECT id, name, LOWER(email) AS email, LOWER(website) AS website FROM crm_companies
                 WHERE tenant_id = ? AND deleted_at IS NULL AND (LOWER(email) IN ({$inE})" . ($domains ? ' OR ' . implode(' OR ', array_fill(0, count($domains), 'LOWER(email) LIKE ? OR LOWER(website) LIKE ?')) : '') . ')',
                array_merge([$tid], $left, ...array_map(static fn ($d) => ['%@' . $d, '%' . $d . '%'], array_keys($domains)))
            );
            foreach ($left as $e) {
                $d = substr($e, strpos($e, '@') + 1);
                foreach ($rows as $r) {
                    $byDomain = isset($domains[$d]) && ((string) $r['email'] !== '' && str_ends_with((string) $r['email'], '@' . $d) || preg_match('#^(https?://)?(www\.)?' . preg_quote($d, '#') . '(/|$)#', (string) $r['website']));
                    if ($r['email'] === $e || $byDomain) {
                        $out[$e] = ['type' => 'company', 'id' => (int) $r['id'], 'name' => $r['name'], 'url' => url('/crm/companies/' . (int) $r['id'])];
                        break;
                    }
                }
            }
        }
        return $out;
    }

    /** @return list<string>|null null αν κάποια διεύθυνση είναι άκυρη */
    private function recipients(string $raw): ?array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $a) {
            $a = trim($a, " \t<>\"'");
            if ($a === '') {
                continue;
            }
            if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
                return null;
            }
            $out[] = mb_strtolower($a);
        }
        return array_values(array_unique(array_slice($out, 0, 50)));
    }

    // ------------------------------------------------------------------ ημερολόγιο

    public function calendar(): void
    {
        $view = (string) input('view', 'week');
        $view = in_array($view, ['day', 'week', 'month'], true) ? $view : 'week';
        $date = strtotime((string) input('date', (string) input('week', ''))) ?: time();
        $date = strtotime(date('Y-m-d', $date));
        [$from, $to] = match ($view) {
            'day'   => [$date, strtotime('+1 day', $date)],
            'week'  => [$m = strtotime('monday this week', $date), strtotime('+7 days', $m)],
            'month' => [$m = strtotime('monday this week', strtotime(date('Y-m-01', $date))), strtotime('+42 days', $m)],
        };
        $this->guard(function (int $uid) use ($view, $date, $from, $to) {
            // Στην ημέρα φέρνουμε όλη την εβδομάδα: η λωρίδα ημερών του κινητού δείχνει ποιες ημέρες έχουν συναντήσεις
            [$qFrom, $qTo] = $view === 'day' ? [$w = strtotime('monday this week', $date), strtotime('+7 days', $w)] : [$from, $to];
            $events = array_map([$this, 'normalizeEvent'], $this->events($uid, $qFrom, $qTo, 500));
            $now = time();
            $agenda = $now >= $from && $now < $to
                ? array_values(array_filter($events, static fn ($e) => !$e['cancelled'] && strtotime($e['end']) > $now && strtotime($e['start']) < strtotime('+3 days', strtotime('today'))))
                : array_map([$this, 'normalizeEvent'], $this->events($uid, $now, strtotime('+3 days', strtotime('today')), 12));
            view('m365/calendar', [
                'title'  => 'Ημερολόγιο Outlook',
                'view'   => $view,
                'date'   => $date,
                'from'   => $from,
                'to'     => $to,
                'events' => $events,
                'agenda' => array_slice(array_values(array_filter($agenda, static fn ($e) => !$e['cancelled'])), 0, 8),
            ]);
        });
    }

    /** Απλοποιημένη μορφή συνάντησης για την προβολή (ώρες στη ζώνη της εφαρμογής) */
    private function normalizeEvent(array $ev): array
    {
        $t = static fn (?string $dt) => $dt ? date('Y-m-d H:i', strtotime(substr($dt, 0, 19))) : '';
        return [
            'id'         => (string) $ev['id'],
            'subject'    => (string) (($ev['subject'] ?? '') ?: '(χωρίς τίτλο)'),
            'start'      => $t($ev['start']['dateTime'] ?? null),
            'end'        => $t($ev['end']['dateTime'] ?? null),
            'allDay'     => !empty($ev['isAllDay']),
            'location'   => (string) ($ev['location']['displayName'] ?? ''),
            'organizer'  => (string) (($ev['organizer']['emailAddress']['name'] ?? '') ?: ($ev['organizer']['emailAddress']['address'] ?? '')),
            'isOrganizer' => !empty($ev['isOrganizer']),
            'response'   => (string) ($ev['responseStatus']['response'] ?? ''),
            'attendees'  => array_map(static fn ($a) => [
                'name'     => (string) (($a['emailAddress']['name'] ?? '') ?: ($a['emailAddress']['address'] ?? '')),
                'address'  => (string) ($a['emailAddress']['address'] ?? ''),
                'response' => (string) ($a['status']['response'] ?? 'none'),
            ], $ev['attendees'] ?? []),
            'join'       => (string) ($ev['onlineMeeting']['joinUrl'] ?? ''),
            'webLink'    => (string) ($ev['webLink'] ?? ''),
            'showAs'     => (string) ($ev['showAs'] ?? 'busy'),
            'cancelled'  => !empty($ev['isCancelled']),
            'preview'    => mb_substr(trim((string) ($ev['bodyPreview'] ?? '')), 0, 400),
            'categories' => array_values(array_map('strval', $ev['categories'] ?? [])),
        ];
    }

    /** POST /m365/calendar — νέα συνάντηση ή αλλαγή υπάρχουσας (id) */
    public function createEvent(): void
    {
        $data = $this->validate([
            'subject' => 'required|max:255',
            'date'    => 'required|date',
            'from'    => 'max:5',
            'to'      => 'max:5',
            'location' => 'max:255',
            'body'    => 'max:5000',
            'attendees' => 'max:2000',
        ]);
        $id = (string) ($_POST['id'] ?? '');
        if ($id !== '' && !self::validId($id)) {
            abort(404);
        }
        $view = in_array($_POST['view'] ?? '', ['day', 'week', 'month'], true) ? $_POST['view'] : 'week';
        $allDay = !empty($_POST['all_day']);
        $date = date('Y-m-d', strtotime((string) $data['date']));
        $endDate = !empty($_POST['end_date']) && strtotime((string) $_POST['end_date']) ? date('Y-m-d', strtotime((string) $_POST['end_date'])) : $date;
        $from = preg_match('/^\d{2}:\d{2}$/', (string) $data['from']) ? $data['from'] : '09:00';
        $to = preg_match('/^\d{2}:\d{2}$/', (string) $data['to']) ? $data['to'] : '';
        $startTs = strtotime("{$date} {$from}");
        $endTs = $to !== '' ? strtotime("{$endDate} {$to}") : $startTs + 3600;
        $back = static function (array $errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            back();
        };
        if ($allDay && $endDate < $date) {
            $back(['to' => 'Η λήξη πρέπει να είναι μετά την έναρξη.']);
        }
        if (!$allDay && $endTs <= $startTs) {
            $back(['to' => 'Η λήξη πρέπει να είναι μετά την έναρξη.']);
        }
        $attendees = $this->recipients((string) ($data['attendees'] ?? ''));
        if ($attendees === null) {
            $back(['attendees' => 'Μη έγκυρη διεύθυνση email.']);
        }
        $tz = date_default_timezone_get();
        $event = [
            'subject'  => $data['subject'],
            'start'    => ['dateTime' => $allDay ? "{$date}T00:00:00" : date('Y-m-d\TH:i:s', $startTs), 'timeZone' => $tz],
            'end'      => ['dateTime' => $allDay ? date('Y-m-d', strtotime("{$endDate} +1 day")) . 'T00:00:00' : date('Y-m-d\TH:i:s', $endTs), 'timeZone' => $tz],
            'isAllDay' => $allDay,
            'location' => ['displayName' => (string) ($data['location'] ?? '')],
            'attendees' => array_map(static fn ($a) => ['emailAddress' => ['address' => $a], 'type' => 'required'], $attendees),
        ];
        // Στην αλλαγή, κενή περιγραφή = μένει όπως είναι (το Outlook την κρατά σε HTML)
        if ($id === '' || trim((string) ($data['body'] ?? '')) !== '') {
            $event['body'] = ['contentType' => 'Text', 'content' => (string) ($data['body'] ?? '')];
        }
        if (!empty($_POST['teams'])) {
            $event['isOnlineMeeting'] = true;
            $event['onlineMeetingProvider'] = 'teamsForBusiness';
        }
        $this->guard(function (int $uid) use ($event, $date, $id, $view) {
            if ($id !== '') {
                Microsoft::graph($uid, 'PATCH', '/me/events/' . rawurlencode($id), [], $event);
                Audit::log('m365.event_updated', 'Αλλαγή συνάντησης στο ημερολόγιο Outlook: ' . $event['subject'], 'user', $uid);
                Session::toast('success', 'Η συνάντηση ενημερώθηκε.');
            } else {
                Microsoft::graph($uid, 'POST', '/me/events', [], $event);
                Audit::log('m365.event_created', 'Νέα συνάντηση στο ημερολόγιο Outlook: ' . $event['subject'], 'user', $uid);
                Session::toast('success', 'Η συνάντηση δημιουργήθηκε στο ημερολόγιο Outlook.');
            }
            redirect('/m365/calendar?view=' . $view . '&date=' . $date);
        });
    }

    /** POST /m365/calendar/event — respond (accept | tentativelyAccept | decline) ή delete */
    public function eventAction(): void
    {
        $id = (string) ($_POST['id'] ?? '');
        $do = (string) ($_POST['do'] ?? '');
        if (!self::validId($id) || !in_array($do, ['accept', 'tentativelyAccept', 'decline', 'delete'], true)) {
            abort(400);
        }
        $uid = (int) Auth::id();
        try {
            if ($do === 'delete') {
                Microsoft::graph($uid, 'DELETE', '/me/events/' . rawurlencode($id));
            } else {
                Microsoft::graph($uid, 'POST', '/me/events/' . rawurlencode($id) . '/' . $do, [], ['sendResponse' => true]);
            }
        } catch (RuntimeException $e) {
            is_ajax() ? json(['ok' => false, 'error' => $e->getMessage()], 502) : Session::toast('error', $e->getMessage());
            back();
        }
        Audit::log('m365.event_' . ($do === 'delete' ? 'deleted' : 'responded'), $do === 'delete' ? 'Διαγραφή συνάντησης από το ημερολόγιο Outlook' : 'Απάντηση σε πρόσκληση Outlook: ' . $do, 'user', $uid);
        $msg = ['delete' => 'Η συνάντηση διαγράφηκε.', 'accept' => 'Αποδεχτήκατε την πρόσκληση.', 'tentativelyAccept' => 'Απαντήσατε «Ίσως».', 'decline' => 'Απορρίψατε την πρόσκληση.'][$do];
        if (is_ajax()) {
            json(['ok' => true, 'message' => $msg]);
        }
        Session::toast('success', $msg);
        back();
    }

    /** Συναντήσεις σε διάστημα, στη ζώνη ώρας της εφαρμογής */
    private function events(int $uid, int $from, int $to, int $top): array
    {
        return Microsoft::graph($uid, 'GET', '/me/calendarView', [
            'startDateTime' => date('c', $from),
            'endDateTime'   => date('c', $to),
            '$select'       => 'id,subject,start,end,location,isAllDay,organizer,isOrganizer,attendees,responseStatus,webLink,onlineMeeting,isCancelled,showAs,bodyPreview,categories',
            '$orderby'      => 'start/dateTime',
            '$top'          => $top,
        ], null, ['Prefer: outlook.timezone="' . date_default_timezone_get() . '"'])['value'] ?? [];
    }

    // ------------------------------------------------------------------ βοηθητικά

    /** Εκτελεί μια λειτουργία του connector· χωρίς σύνδεση δείχνει την οθόνη σύνδεσης */
    /**
     * Μη αναγνωσμένα ανά φάκελο, με μία κλήση $batch στους γνωστούς φακέλους (inbox, sentitems, …).
     * Το wellKnownName του mailFolder υπάρχει μόνο στο beta του Graph, γι' αυτό ζητείται κάθε φάκελος με το όνομά του.
     * Οι μετρήσεις είναι προαιρετικές: σφάλμα εδώ δεν χαλά τη λίστα των email.
     */
    private function unreadCounts(int $uid): array
    {
        $requests = [];
        foreach (array_keys(self::FOLDERS) as $key) {
            $requests[] = ['id' => $key, 'method' => 'GET', 'url' => '/me/mailFolders/' . $key . '?$select=unreadItemCount'];
        }
        try {
            $res = Microsoft::graph($uid, 'POST', '/$batch', [], ['requests' => $requests]);
        } catch (NotConnected $e) {
            throw $e;
        } catch (RuntimeException) {
            return [];
        }
        $counts = [];
        foreach ($res['responses'] ?? [] as $r) {
            if ((int) ($r['status'] ?? 0) === 200 && isset($r['body']['unreadItemCount'])) {
                $counts[(string) $r['id']] = (int) $r['body']['unreadItemCount'];
            }
        }
        return $counts;
    }

    private function guard(callable $fn): void
    {
        $uid = (int) Auth::id();
        if (!Microsoft::connectorEnabled()) {
            view('m365/connect', ['title' => 'Microsoft 365', 'reason' => 'disabled', 'message' => null]);
            return;
        }
        if (!Microsoft::connected(Microsoft::account($uid))) {
            view('m365/connect', ['title' => 'Microsoft 365', 'reason' => 'connect', 'message' => null]);
            return;
        }
        try {
            $fn($uid);
        } catch (NotConnected $e) {
            view('m365/connect', ['title' => 'Microsoft 365', 'reason' => 'connect', 'message' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                Session::toast('error', $e->getMessage());
                Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
                back();
            }
            view('m365/connect', ['title' => 'Microsoft 365', 'reason' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
