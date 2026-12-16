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
        $this->guard(function (int $uid) use ($folder, $q, $page) {
            $query = [
                '$select' => 'id,subject,from,toRecipients,receivedDateTime,sentDateTime,isRead,bodyPreview,hasAttachments,isDraft,importance',
                '$top'    => self::PER_PAGE + 1,
            ];
            $headers = [];
            if ($q !== '') {
                // $search δεν συνδυάζεται με $orderby / $skip· η Microsoft ταξινομεί κατά ημερομηνία
                $query['$search'] = '"' . str_replace('"', '', $q) . '"';
                $headers[] = 'ConsistencyLevel: eventual';
            } else {
                $query['$orderby'] = ($folder === 'sentitems' || $folder === 'drafts' ? 'sentDateTime' : 'receivedDateTime') . ' desc';
                $query['$skip'] = ($page - 1) * self::PER_PAGE;
            }
            $data = Microsoft::graph($uid, 'GET', '/me/mailFolders/' . $folder . '/messages', $query, null, $headers);
            $messages = $data['value'] ?? [];
            $more = count($messages) > self::PER_PAGE && $q === '';
            $counts = $this->unreadCounts($uid);
            view('m365/mail', [
                'title'    => self::FOLDERS[$folder][0] . ' · Email',
                'folder'   => $folder,
                'q'        => $q,
                'page'     => $page,
                'more'     => $more,
                'messages' => array_slice($messages, 0, self::PER_PAGE),
                'unread'   => $counts,
            ]);
        });
    }

    public function read(): void
    {
        $id = (string) input('id', '');
        if (!preg_match('/^[A-Za-z0-9_=+\-\/]{10,400}$/', $id)) {
            abort(404);
        }
        $this->guard(function (int $uid) use ($id) {
            $msg = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($id), [
                '$select' => 'id,subject,from,toRecipients,ccRecipients,receivedDateTime,sentDateTime,isRead,body,hasAttachments,webLink,parentFolderId,isDraft',
            ]);
            if (empty($msg['isRead'])) {
                try {
                    Microsoft::graph($uid, 'PATCH', '/me/messages/' . rawurlencode($id), [], ['isRead' => true]);
                } catch (RuntimeException) {
                    // όχι κρίσιμο
                }
            }
            $attachments = [];
            if (!empty($msg['hasAttachments'])) {
                $attachments = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($id) . '/attachments', ['$select' => 'name,size,contentType,isInline'])['value'] ?? [];
                $attachments = array_values(array_filter($attachments, static fn ($a) => empty($a['isInline'])));
            }
            view('m365/read', [
                'title'       => ($msg['subject'] ?? '') !== '' ? $msg['subject'] : '(χωρίς θέμα)',
                'msg'         => $msg,
                'attachments' => $attachments,
                'back'        => (string) input('folder', 'inbox'),
            ]);
        });
    }

    public function compose(): void
    {
        $replyId = (string) input('reply', '');
        $mode = input('all') ? 'replyAll' : ($replyId !== '' ? 'reply' : 'new');
        $this->guard(function (int $uid) use ($replyId, $mode) {
            $original = null;
            if ($replyId !== '') {
                if (!preg_match('/^[A-Za-z0-9_=+\-\/]{10,400}$/', $replyId)) {
                    abort(404);
                }
                $original = Microsoft::graph($uid, 'GET', '/me/messages/' . rawurlencode($replyId), [
                    '$select' => 'id,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview',
                ]);
            }
            view('m365/compose', [
                'title'    => $original ? 'Απάντηση' : 'Νέο email',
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
        $body = trim((string) ($_POST['body'] ?? ''));
        $to = $this->recipients((string) ($_POST['to'] ?? ''));
        $cc = $this->recipients((string) ($_POST['cc'] ?? ''));
        $subject = trim(mb_substr((string) ($_POST['subject'] ?? ''), 0, 255));

        $errors = [];
        if ($to === null) {
            $errors['to'] = 'Μη έγκυρη διεύθυνση email.';
        }
        if ($cc === null) {
            $errors['cc'] = 'Μη έγκυρη διεύθυνση email.';
        }
        if ($replyId === '' && !$to) {
            $errors['to'] = 'Συμπληρώστε τουλάχιστον έναν παραλήπτη.';
        }
        if ($replyId === '' && $subject === '') {
            $errors['subject'] = 'Συμπληρώστε θέμα.';
        }
        if ($body === '') {
            $errors['body'] = 'Γράψτε το μήνυμα.';
        }
        if ($replyId !== '' && !preg_match('/^[A-Za-z0-9_=+\-\/]{10,400}$/', $replyId)) {
            abort(404);
        }
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', array_intersect_key($_POST, array_flip(['to', 'cc', 'subject', 'body'])));
            back();
        }

        $this->guard(function (int $uid) use ($replyId, $mode, $body, $to, $cc, $subject) {
            $rcpt = static fn (array $list) => array_map(static fn ($a) => ['emailAddress' => ['address' => $a]], $list);
            if ($replyId !== '') {
                $payload = ['comment' => $body];
                if ($to || $cc) {
                    $payload['message'] = array_filter(['toRecipients' => $to ? $rcpt($to) : null, 'ccRecipients' => $cc ? $rcpt($cc) : null]);
                }
                Microsoft::graph($uid, 'POST', '/me/messages/' . rawurlencode($replyId) . '/' . ($mode === 'replyAll' ? 'replyAll' : 'reply'), [], $payload);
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
            Audit::log('m365.mail_sent', 'Αποστολή email μέσω Microsoft 365' . ($subject !== '' ? ": {$subject}" : ''), 'user', $uid, ['to' => implode(', ', $to ?? [])]);
            Session::toast('success', 'Το email στάλθηκε.');
            redirect('/m365/mail');
        });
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
        $start = strtotime((string) input('week', '')) ?: time();
        $monday = strtotime('monday this week', $start);
        $this->guard(function (int $uid) use ($monday) {
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $days[date('Y-m-d', strtotime("+{$i} days", $monday))] = [];
            }
            foreach ($this->events($uid, $monday, strtotime('+7 days', $monday), 250) as $ev) {
                $d = substr((string) $ev['start']['dateTime'], 0, 10);
                if (isset($days[$d])) {
                    $days[$d][] = $ev;
                }
            }
            view('m365/calendar', [
                'title'  => 'Ημερολόγιο Outlook',
                'monday' => $monday,
                'days'   => $days,
            ]);
        });
    }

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
        $allDay = !empty($_POST['all_day']);
        $date = date('Y-m-d', strtotime((string) $data['date']));
        $from = preg_match('/^\d{2}:\d{2}$/', (string) $data['from']) ? $data['from'] : '09:00';
        $to = preg_match('/^\d{2}:\d{2}$/', (string) $data['to']) ? $data['to'] : '';
        $startTs = strtotime("{$date} {$from}");
        $endTs = $to !== '' ? strtotime("{$date} {$to}") : $startTs + 3600;
        if (!$allDay && $endTs <= $startTs) {
            Session::flash('_errors', ['to' => 'Η λήξη πρέπει να είναι μετά την έναρξη.']);
            Session::flash('_old', $_POST);
            back();
        }
        $attendees = $this->recipients((string) ($data['attendees'] ?? ''));
        if ($attendees === null) {
            Session::flash('_errors', ['attendees' => 'Μη έγκυρη διεύθυνση email.']);
            Session::flash('_old', $_POST);
            back();
        }
        $tz = date_default_timezone_get();
        $event = [
            'subject'  => $data['subject'],
            'body'     => ['contentType' => 'Text', 'content' => (string) ($data['body'] ?? '')],
            'start'    => ['dateTime' => $allDay ? "{$date}T00:00:00" : date('Y-m-d\TH:i:s', $startTs), 'timeZone' => $tz],
            'end'      => ['dateTime' => $allDay ? date('Y-m-d', strtotime("{$date} +1 day")) . 'T00:00:00' : date('Y-m-d\TH:i:s', $endTs), 'timeZone' => $tz],
            'isAllDay' => $allDay,
            'location' => ['displayName' => (string) ($data['location'] ?? '')],
            'attendees' => array_map(static fn ($a) => ['emailAddress' => ['address' => $a], 'type' => 'required'], $attendees),
        ];
        if (!empty($_POST['teams'])) {
            $event['isOnlineMeeting'] = true;
            $event['onlineMeetingProvider'] = 'teamsForBusiness';
        }
        $this->guard(function (int $uid) use ($event, $date) {
            Microsoft::graph($uid, 'POST', '/me/events', [], $event);
            Audit::log('m365.event_created', 'Νέα συνάντηση στο ημερολόγιο Outlook: ' . $event['subject'], 'user', $uid);
            Session::toast('success', 'Η συνάντηση δημιουργήθηκε στο ημερολόγιο Outlook.');
            redirect('/m365/calendar?week=' . $date);
        });
    }

    /** Συναντήσεις σε διάστημα, στη ζώνη ώρας της εφαρμογής */
    private function events(int $uid, int $from, int $to, int $top): array
    {
        return Microsoft::graph($uid, 'GET', '/me/calendarView', [
            'startDateTime' => date('c', $from),
            'endDateTime'   => date('c', $to),
            '$select'       => 'id,subject,start,end,location,isAllDay,organizer,webLink,onlineMeeting,isCancelled,showAs',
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
