<?php
declare(strict_types=1);

namespace App\Notifications;

use App\Core\Auth;

/**
 * Από γεγονότα της εφαρμογής σε ειδοποιήσεις: ποιος ειδοποιείται και με τι κείμενο.
 * Ο χρήστης που έκανε την ενέργεια δεν ειδοποιείται (Notifier::send τον εξαιρεί).
 */
final class Sources
{
    public static function event(string $event, string $type, int $id, array $data, array $changes): void
    {
        $actor = self::actorName();
        $by = $actor !== '' ? 'Από ' . $actor : '';
        $title = self::title($type, $data);
        $url = Notifier::entityUrl($type, $id);
        $base = ['url' => $url, 'entity_type' => $type, 'entity_id' => $id];

        switch ($event) {
            // ---------------------------------------------------------- αναθέσεις
            case 'company.created':
            case 'contact.created':
            case 'deal.created':
                if (!empty($data['owner_id'])) {
                    self::assigned((int) $data['owner_id'], $type, $title, $by, $base);
                }
                return;

            case 'company.owner_changed':
            case 'contact.owner_changed':
            case 'deal.owner_changed':
                $to = (int) ($changes['owner_id']['to'] ?? $data['owner_id'] ?? 0);
                if ($to) {
                    self::assigned($to, $type, $title, $by, $base);
                }
                return;

            case 'activity.created':
                if (($data['type'] ?? '') === 'note') {
                    return;
                }
                $to = (int) ($data['assigned_to'] ?? 0);
                if ($to) {
                    self::activityAssigned($to, $id, $data, $by);
                }
                return;

            case 'activity.completed':
                // Ειδοποιείται όποιος τη δημιούργησε (αν δεν είναι ο ίδιος ο υπεύθυνος)
                $creator = (int) ($data['created_by'] ?? 0);
                if ($creator && $creator !== (int) ($data['assigned_to'] ?? 0) && ($data['type'] ?? '') !== 'note') {
                    Notifier::send($creator, 'tasks', 'task.completed', $base + [
                        'title' => 'Ολοκληρώθηκε: ' . $title,
                        'body'  => trim($by . ' · ' . (activity_types()[$data['type'] ?? 'task'][0] ?? 'Εργασία'), ' ·'),
                        'icon'  => 'check-square',
                    ]);
                }
                return;

            // ---------------------------------------------------------- ευκαιρίες
            case 'deal.stage_changed':
                $owner = (int) ($data['owner_id'] ?? 0);
                $stage = (int) ($changes['stage_id']['to'] ?? $data['stage_id'] ?? 0);
                $name = $stage ? (string) db()->value('SELECT name FROM crm_stages WHERE id = ?', [$stage]) : '';
                if ($owner && $name !== '' && ($data['status'] ?? 'open') === 'open') {
                    Notifier::send($owner, 'deals', 'deal.stage', $base + [
                        'title' => $title . ' → ' . $name,
                        'body'  => trim('Νέο στάδιο ευκαιρίας. ' . $by),
                        'icon'  => 'target',
                        'group_key' => 'deal.stage:' . $id,
                    ]);
                }
                return;

            case 'deal.won':
            case 'deal.lost':
                $owner = (int) ($data['owner_id'] ?? 0);
                if ($owner) {
                    $won = $event === 'deal.won';
                    $amount = isset($data['amount']) && (float) $data['amount'] > 0 ? money($data['amount'], $data['currency'] ?? null) : '';
                    Notifier::send($owner, 'deals', $won ? 'deal.won' : 'deal.lost', $base + [
                        'title' => ($won ? 'Κερδήθηκε: ' : 'Χάθηκε: ') . $title,
                        'body'  => trim(implode(' · ', array_filter([$amount, $won ? '' : (string) ($data['lost_reason'] ?? $data['lost_note'] ?? ''), $by]))),
                        'icon'  => $won ? 'check-square' : 'alert',
                        'priority' => $won ? 1 : 0,
                        'group_key' => 'deal.stage:' . $id,
                    ]);
                }
                return;

            // ---------------------------------------------------------- προσφορές & τιμολόγια
            case 'quote.accepted':
            case 'quote.rejected':
            case 'invoice.paid':
            case 'invoice.partially_paid':
                $owner = (int) ($data['owner_id'] ?? 0) ?: (int) ($data['created_by'] ?? 0);
                if (!$owner) {
                    return;
                }
                $labels = [
                    'quote.accepted' => ['Η προσφορά έγινε δεκτή: ', 'check-square', 1],
                    'quote.rejected' => ['Η προσφορά απορρίφθηκε: ', 'alert', 0],
                    'invoice.paid'   => ['Εξοφλήθηκε: ', 'receipt', 1],
                    'invoice.partially_paid' => ['Μερική πληρωμή: ', 'receipt', 0],
                ][$event];
                $amount = $event === 'invoice.partially_paid'
                    ? money($data['amount_paid'] ?? 0, $data['currency'] ?? null) . ' από ' . money($data['total'] ?? 0, $data['currency'] ?? null)
                    : (isset($data['total']) ? money($data['total'], $data['currency'] ?? null) : '');
                Notifier::send($owner, 'billing', str_replace('.', '_', $event), $base + [
                    'title' => $labels[0] . $title,
                    'body'  => trim(implode(' · ', array_filter([$amount, $by]))),
                    'icon'  => $labels[1],
                    'priority' => $labels[2],
                    'group_key' => $type . '.status:' . $id,
                ]);
                return;
        }
    }

    /** Ανάθεση πελάτη / επαφής / ευκαιρίας */
    public static function assigned(int $to, string $type, string $title, string $by, array $base): void
    {
        $what = ['company' => 'τον πελάτη', 'contact' => 'την επαφή', 'deal' => 'την ευκαιρία'][$type] ?? 'την εγγραφή';
        Notifier::send($to, 'assignments', 'assigned.' . $type, $base + [
            'title' => 'Σας ανατέθηκε ' . $what . ' «' . $title . '»',
            'body'  => $by,
            'icon'  => 'user-check',
        ]);
    }

    /** Ανάθεση δραστηριότητας (νέα ή αλλαγή υπευθύνου) */
    public static function activityAssigned(int $to, int $id, array $a, ?string $by = null): void
    {
        $by ??= (($n = self::actorName()) !== '' ? 'Από ' . $n : '');
        $kind = activity_types()[$a['type'] ?? 'task'][0] ?? 'Εργασία';
        $due = !empty($a['due_at']) ? 'Προθεσμία ' . date('d/m H:i', strtotime((string) $a['due_at'])) : '';
        Notifier::send($to, 'assignments', 'assigned.activity', [
            'title' => $kind . ' για εσάς: ' . trim((string) ($a['subject'] ?? '')),
            'body'  => trim(implode(' · ', array_filter([$due, $by]))),
            'url'   => Notifier::entityUrl('activity', $id),
            'icon'  => 'check-square',
            'entity_type' => 'activity',
            'entity_id'   => $id,
            'priority'    => ($a['priority'] ?? '') === 'high' ? 1 : 0,
        ]);
    }

    /** @αναφορά σε μήνυμα */
    public static function mention(array $userIds, int $messageId, string $channelLabel, string $snippet): void
    {
        $actor = self::actorName();
        Notifier::send($userIds, 'messages', 'message.mention', [
            'title' => ($actor !== '' ? $actor : 'Κάποιος') . ' σας ανέφερε σε ' . $channelLabel,
            'body'  => mb_substr($snippet, 0, 300),
            'url'   => '/messages?m=' . $messageId,
            'icon'  => 'message',
            'group_key' => 'mention:' . $messageId,
        ]);
    }

    /** Ασφάλεια λογαριασμού: ειδοποιείται ο ίδιος ο χρήστης */
    public static function security(int $userId, string $type, string $title, string $body = ''): void
    {
        Notifier::asSystem(static fn () => Notifier::send($userId, 'security', $type, [
            'title' => $title,
            'body'  => $body,
            'url'   => '/profile#security',
            'icon'  => 'shield',
            'priority' => 1,
        ], null, 0));
    }

    /** Σύνδεση: ειδοποίηση αν η συσκευή (browser) δεν έχει ξαναχρησιμοποιηθεί τους τελευταίους 6 μήνες */
    public static function login(int $userId, string $ip, string $agent): void
    {
        // Σύγκριση με browser + λειτουργικό (όχι ακριβές user agent), ώστε μια ενημέρωση του browser να μη μετρά ως νέα συσκευή
        $me = self::device($agent);
        $seen = 0;
        foreach (db()->all(
            'SELECT user_agent FROM user_sessions WHERE user_id = ? AND created_at >= NOW() - INTERVAL 180 DAY ORDER BY created_at DESC LIMIT 200',
            [$userId]
        ) as $r) {
            $seen += self::device((string) $r['user_agent']) === $me ? 1 : 0;
        }
        $any = (int) db()->value('SELECT COUNT(*) FROM user_sessions WHERE user_id = ?', [$userId]);
        // Η τρέχουσα σύνδεση έχει ήδη καταγραφεί· πρώτη σύνδεση του λογαριασμού = όχι ειδοποίηση
        if ($seen <= 1 && $any > 1) {
            self::security($userId, 'security.new_device', 'Σύνδεση από νέα συσκευή', self::device($agent) . ' · IP ' . $ip . ' · ' . date('d/m H:i') . '. Αν δεν ήσασταν εσείς, αλλάξτε κωδικό.');
        }
    }

    public static function device(string $ua): string
    {
        $b = match (true) {
            str_contains($ua, 'Edg/')     => 'Edge',
            str_contains($ua, 'OPR/')     => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/')  => 'Chrome',
            str_contains($ua, 'Safari/')  => 'Safari',
            default                       => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Windows')  => 'Windows',
            str_contains($ua, 'Android')  => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS')   => 'macOS',
            str_contains($ua, 'Linux')    => 'Linux',
            default                       => '',
        };
        return trim($b . ($os !== '' ? ' σε ' . $os : ''));
    }

    // ------------------------------------------------------------------

    private static function title(string $type, array $data): string
    {
        $t = match ($type) {
            'contact'  => trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')),
            'company', 'branch' => (string) ($data['name'] ?? ''),
            'deal'     => (string) ($data['title'] ?? ''),
            'activity' => (string) ($data['subject'] ?? ''),
            'quote', 'invoice' => (string) (($data['number'] ?? '') ?: ($data['title'] ?? '')),
            default    => '',
        };
        return $t !== '' ? mb_substr($t, 0, 140) : '#' . ($data['id'] ?? '');
    }

    private static function actorName(): string
    {
        $u = Auth::user();
        return $u ? (string) $u['name'] : '';
    }
}
