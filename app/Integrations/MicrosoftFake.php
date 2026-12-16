<?php
declare(strict_types=1);

namespace App\Integrations;

/**
 * Ψεύτικες απαντήσεις Microsoft Graph για τοπική ανάπτυξη των σελίδων Email / Ημερολογίου,
 * χωρίς λογαριασμό Microsoft. Ενεργοποιείται ΜΟΝΟ με config app.env = local και microsoft.fake = true.
 * Οι αλλαγές (αναγνωσμένο, μετακίνηση, νέα συνάντηση) κρατιούνται στο session.
 */
final class MicrosoftFake
{
    public static function enabled(): bool
    {
        return config('app.env') === 'local' && (bool) config('microsoft.fake', false);
    }

    public static function graph(string $method, string $path, array $query, ?array $body): array
    {
        $path = (string) strtok($path, '?');
        if ($method === 'POST' && $path === '/$batch') {
            $out = [];
            foreach ($body['requests'] ?? [] as $r) {
                $res = self::graph((string) $r['method'], (string) $r['url'], [], null);
                $out[] = ['id' => $r['id'], 'status' => $res ? 200 : 404, 'body' => $res];
            }
            return ['responses' => $out];
        }
        if (preg_match('#^/me/mailFolders/(\w+)/messages$#', $path, $m)) {
            $list = array_values(array_filter(self::messages(), static fn ($x) => $x['_folder'] === $m[1]));
            if (!empty($query['$search'])) {
                $q = mb_strtolower(trim((string) $query['$search'], '"'));
                $list = array_values(array_filter($list, static fn ($x) => str_contains(mb_strtolower($x['subject'] . ' ' . $x['bodyPreview'] . ' ' . $x['from']['emailAddress']['name']), $q)));
            }
            if (str_contains((string) ($query['$filter'] ?? ''), 'isRead eq false')) {
                $list = array_values(array_filter($list, static fn ($x) => !$x['isRead']));
            }
            if (str_contains((string) ($query['$filter'] ?? ''), 'hasAttachments eq true')) {
                $list = array_values(array_filter($list, static fn ($x) => $x['hasAttachments']));
            }
            return ['value' => array_slice($list, (int) ($query['$skip'] ?? 0), (int) ($query['$top'] ?? 25))];
        }
        if (preg_match('#^/me/mailFolders/(\w+)$#', $path, $m)) {
            $list = array_filter(self::messages(), static fn ($x) => $x['_folder'] === $m[1]);
            return $m[1] === 'archive' && !$list ? [] : ['unreadItemCount' => count(array_filter($list, static fn ($x) => !$x['isRead'])), 'totalItemCount' => count($list)];
        }
        if (preg_match('#^/me/messages/([^/]+)/attachments/([^/]+)$#', $path, $m)) {
            return ['name' => 'Προσφορά-2026.pdf', 'contentType' => 'application/pdf', 'size' => 18, 'contentBytes' => base64_encode("%PDF-1.4\n% demo\n")];
        }
        if (preg_match('#^/me/messages/([^/]+)/attachments$#', $path)) {
            return ['value' => [
                ['id' => 'att1', 'name' => 'Προσφορά-2026.pdf', 'size' => 184320, 'contentType' => 'application/pdf', 'isInline' => false],
                ['id' => 'att2', 'name' => 'Κατόψεις.xlsx', 'size' => 52211, 'contentType' => 'application/vnd.ms-excel', 'isInline' => false],
            ]];
        }
        if (preg_match('#^/me/messages/([^/]+)/(move|reply|replyAll|forward)$#', $path, $m)) {
            if ($m[2] === 'move') {
                self::patch($m[1], ['_folder' => strtolower((string) ($body['destinationId'] ?? 'deleteditems'))]);
            }
            return [];
        }
        if (preg_match('#^/me/messages/([^/]+)$#', $path, $m)) {
            if ($method === 'PATCH') {
                self::patch($m[1], $body ?? []);
                return [];
            }
            foreach (self::messages() as $x) {
                if ($x['id'] === $m[1]) {
                    return $x + ['body' => ['contentType' => 'html', 'content' => self::bodyHtml($x)], 'webLink' => 'https://outlook.office.com/mail/'];
                }
            }
            return [];
        }
        if ($path === '/me/sendMail') {
            return [];
        }
        if ($path === '/me/calendarView') {
            $from = strtotime((string) $query['startDateTime']);
            $to = strtotime((string) $query['endDateTime']);
            return ['value' => array_values(array_filter(self::events(), static function ($e) use ($from, $to) {
                $s = strtotime($e['start']['dateTime']);
                return $s >= $from && $s < $to;
            }))];
        }
        if ($path === '/me/events' && $method === 'POST') {
            $ev = $body + ['id' => 'ev' . bin2hex(random_bytes(4)), 'organizer' => ['emailAddress' => ['name' => 'Εγώ', 'address' => 'me@example.com']], 'isOrganizer' => true, 'webLink' => 'https://outlook.office.com/calendar/', 'showAs' => 'busy', 'isCancelled' => false];
            $_SESSION['fake_events'][] = $ev;
            return $ev;
        }
        if (preg_match('#^/me/events/([^/]+)$#', $path, $m) && $method === 'DELETE') {
            $_SESSION['fake_events_deleted'][$m[1]] = true;
            return [];
        }
        return [];
    }

    private static function patch(string $id, array $changes): void
    {
        $_SESSION['fake_mail'][$id] = ($changes + ($_SESSION['fake_mail'][$id] ?? []));
    }

    /** Σταθερή λίστα μηνυμάτων (με αλλαγές από το session) */
    private static function messages(): array
    {
        $people = [
            ['Γιάννης Ζαχαρίου', 'giannis.zacharioy0@aigaiologistics.gr'],
            ['Κωνσταντίνος Μακρής', 'konstantinos.makris1@olymposfoods.gr'],
            ['Ελένη Καραγιάννη', 'eleni.karagianni2@nireides-hotels.gr'],
            ['Info Πρότυπο Ιατρικό', 'info@protypo-iatriko.gr'],
            ['Microsoft 365', 'no-reply@microsoft.com'],
            ['Νίκος Αλεξίου', 'nikos.alexiou@gmail.com'],
            ['Λογιστήριο', 'accounts@softify.gr'],
        ];
        $subjects = [
            ['Επιβεβαίωση συνάντησης Πέμπτη', 'Καλησπέρα, επιβεβαιώνω τη συνάντηση της Πέμπτης στις 11:00 στα γραφεία μας. Θα είναι και ο υπεύθυνος αποθήκης.'],
            ['Προσφορά για συντήρηση 2026', 'Σας στέλνουμε συνημμένη την προσφορά για την ετήσια συντήρηση, όπως συζητήσαμε. Περιμένουμε τα σχόλιά σας.'],
            ['Αλλαγή διεύθυνσης τιμολόγησης', 'Παρακαλώ ενημερώστε τα στοιχεία τιμολόγησης με τη νέα διεύθυνση της έδρας μας από 1/1.'],
            ['Ερώτηση για το νέο υποκατάστημα', 'Θα θέλαμε να εντάξουμε και το νέο υποκατάστημα στη σύμβαση. Ποια είναι τα επόμενα βήματα;'],
            ['Your weekly digest', 'Here is your weekly summary of activity across Microsoft 365.'],
            ['Re: Κατόψεις χώρων', 'Ευχαριστώ για τις κατόψεις. Μία ερώτηση για τον 2ο όροφο: η αίθουσα συνεδριάσεων μετράει στους χώρους;'],
            ['Εκκρεμή τιμολόγια Δεκεμβρίου', 'Υπενθύμιση για τα τιμολόγια που λήγουν μέσα στην εβδομάδα. Λίστα συνημμένη.'],
        ];
        $out = [];
        $now = time();
        for ($i = 0; $i < 34; $i++) {
            [$name, $addr] = $people[$i % count($people)];
            [$subj, $prev] = $subjects[$i % count($subjects)];
            $folder = $i < 26 ? 'inbox' : ($i < 31 ? 'sentitems' : 'drafts');
            $t = $now - ($i * $i * 2700) - 600;
            $id = 'AAMkAGfake' . str_pad((string) $i, 6, '0', STR_PAD_LEFT) . 'xyz';
            $msg = [
                'id' => $id, 'subject' => $i % 9 === 8 ? '' : $subj, 'bodyPreview' => $prev,
                'from' => ['emailAddress' => $folder === 'inbox' ? ['name' => $name, 'address' => $addr] : ['name' => 'Εγώ', 'address' => 'me@softify.gr']],
                'toRecipients' => [['emailAddress' => $folder === 'inbox' ? ['name' => 'Εγώ', 'address' => 'me@softify.gr'] : ['name' => $name, 'address' => $addr]]],
                'ccRecipients' => $i % 5 === 0 ? [['emailAddress' => ['name' => 'Γραμματεία', 'address' => 'office@softify.gr']]] : [],
                'receivedDateTime' => gmdate('Y-m-d\TH:i:s\Z', $t), 'sentDateTime' => gmdate('Y-m-d\TH:i:s\Z', $t),
                'isRead' => $i > 4 && $i % 4 !== 1, 'hasAttachments' => $i % 3 === 1, 'isDraft' => $folder === 'drafts',
                'importance' => $i % 7 === 3 ? 'high' : 'normal', 'flag' => ['flagStatus' => $i % 6 === 2 ? 'flagged' : 'notFlagged'],
                'parentFolderId' => $folder, '_folder' => $folder,
            ];
            $out[] = array_replace($msg, $_SESSION['fake_mail'][$id] ?? []);
        }
        return $out;
    }

    private static function bodyHtml(array $m): string
    {
        $p = htmlspecialchars((string) $m['bodyPreview'], ENT_QUOTES);
        return '<div style="font-family:Segoe UI,sans-serif"><p>Καλησπέρα σας,</p><p>' . $p . '</p>'
            . '<p>Παραμένουμε στη διάθεσή σας για οποιαδήποτε διευκρίνιση.</p><p>Με εκτίμηση,<br><b>' . htmlspecialchars((string) $m['from']['emailAddress']['name'], ENT_QUOTES) . '</b></p>'
            . '<table style="border-collapse:collapse;margin-top:12px"><tr><td style="border:1px solid #ddd;padding:6px">Είδος</td><td style="border:1px solid #ddd;padding:6px">Ποσό</td></tr>'
            . '<tr><td style="border:1px solid #ddd;padding:6px">Συντήρηση</td><td style="border:1px solid #ddd;padding:6px">1.250,00 €</td></tr></table>'
            . '<script>alert(1)</script></div>';
    }

    private static function events(): array
    {
        $monday = strtotime('monday this week');
        $tz = date_default_timezone_get();
        $mk = static function (string $id, string $subj, int $day, string $from, string $to, array $extra = []) use ($monday, $tz) {
            $d = date('Y-m-d', strtotime("+{$day} days", $monday));
            return $extra + [
                'id' => $id, 'subject' => $subj, 'isAllDay' => false, 'isCancelled' => false, 'showAs' => 'busy', 'isOrganizer' => true,
                'start' => ['dateTime' => "{$d}T{$from}:00.0000000", 'timeZone' => $tz], 'end' => ['dateTime' => "{$d}T{$to}:00.0000000", 'timeZone' => $tz],
                'location' => ['displayName' => ''], 'organizer' => ['emailAddress' => ['name' => 'Εγώ', 'address' => 'me@softify.gr']],
                'attendees' => [], 'webLink' => 'https://outlook.office.com/calendar/', 'onlineMeeting' => null, 'bodyPreview' => '', 'categories' => [],
            ];
        };
        $list = [];
        foreach ([-7, 0, 7] as $w) {
            $list[] = $mk("w{$w}a", 'Εβδομαδιαία ενημέρωση ομάδας', $w + 0, '09:30', '10:15', ['onlineMeeting' => ['joinUrl' => 'https://teams.microsoft.com/l/meetup-join/demo'], 'attendees' => [['emailAddress' => ['name' => 'Μαρία Π.', 'address' => 'maria@softify.gr'], 'status' => ['response' => 'accepted']], ['emailAddress' => ['name' => 'Γιώργος Ν.', 'address' => 'giorgos@softify.gr'], 'status' => ['response' => 'tentativelyAccepted']]]]);
            $list[] = $mk("w{$w}b", 'Επίσκεψη Αιγαίο Logistics', $w + 1, '11:00', '12:30', ['location' => ['displayName' => 'Λ. Συγγρού 120, Αθήνα'], 'bodyPreview' => 'Αυτοψία αποθήκης και νέου υποκαταστήματος.', 'categories' => ['Πελάτες']]);
            $list[] = $mk("w{$w}c", 'Κλήση με Ολυμπος Τρόφιμα', $w + 1, '12:00', '12:30', ['showAs' => 'tentative']);
            $list[] = $mk("w{$w}d", 'Παρουσίαση προσφοράς', $w + 2, '15:00', '16:30', ['responseStatus' => ['response' => 'notResponded'], 'onlineMeeting' => ['joinUrl' => 'https://teams.microsoft.com/l/meetup-join/demo2'], 'isOrganizer' => false, 'organizer' => ['emailAddress' => ['name' => 'Ελένη Καραγιάννη', 'address' => 'eleni.karagianni2@nireides-hotels.gr']]]);
            $list[] = $mk("w{$w}e", 'Ημέρα εκπαίδευσης', $w + 3, '00:00', '00:00', ['isAllDay' => true, 'showAs' => 'oof', 'end' => ['dateTime' => date('Y-m-d', strtotime('+' . ($w + 4) . ' days', $monday)) . 'T00:00:00.0000000', 'timeZone' => $tz]]);
            $list[] = $mk("w{$w}f", 'Ακυρώθηκε: Demo νέου πελάτη', $w + 4, '10:00', '11:00', ['isCancelled' => true]);
            $list[] = $mk("w{$w}g", 'Προετοιμασία προσφοράς', $w + 4, '08:00', '09:00', ['showAs' => 'free']);
        }
        foreach ($_SESSION['fake_events'] ?? [] as $e) {
            $list[] = $e;
        }
        $list = array_values(array_filter($list, static fn ($e) => empty($_SESSION['fake_events_deleted'][$e['id']])));
        usort($list, static fn ($a, $b) => strcmp($a['start']['dateTime'], $b['start']['dateTime']));
        return $list;
    }
}
