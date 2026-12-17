<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;

/**
 * Πρότυπα email προς τον πελάτη (παραλαβή, εκτός ωραρίου, επίλυση, ερωτηματολόγιο ικανοποίησης, σύνδεσμος πύλης)
 * με πολλά ονομασμένα πρότυπα ανά γεγονός (επιλογή: TemplateMap), μεταβλητές {{ticket.number}}, {{customer.name}} κ.ά. (κοινή λίστα: Vars)
 * και πλαίσιο του Email builder ανά πρότυπο (ή του mailbox / προεπιλογής).
 */
final class Templates
{
    /** κλειδί => [ετικέτα, περιγραφή, θέμα, κείμενο] */
    public const DEFAULTS = [
        'ack' => ['Παραλαβή αιτήματος', 'Στέλνεται όταν ανοίγει νέο ticket από email, φόρμα ή πύλη.',
            'Λάβαμε το αίτημά σας [#{{ticket.number}}]',
            "Καλησπέρα {{customer.name}},\n\nΛάβαμε το αίτημά σας «{{ticket.subject}}» με αριθμό {{ticket.number}}. Θα σας απαντήσουμε το συντομότερο.\n\nΓια να προσθέσετε πληροφορίες, απαντήστε σε αυτό το email.\n\n{{org.name}}"],
        'out_of_hours' => ['Εκτός ωραρίου', 'Στέλνεται αντί για την παραλαβή όταν το αίτημα φτάνει εκτός ωραρίου του τμήματος.',
            'Λάβαμε το αίτημά σας [#{{ticket.number}}]',
            "Καλησπέρα {{customer.name}},\n\nΛάβαμε το αίτημά σας με αριθμό {{ticket.number}}. Αυτή τη στιγμή είμαστε εκτός ωραρίου· θα σας απαντήσουμε στην επόμενη εργάσιμη.\n\n{{org.name}}"],
        'solved' => ['Επίλυση', 'Στέλνεται όταν το ticket επιλύεται.',
            'Το αίτημά σας επιλύθηκε [#{{ticket.number}}]',
            "Καλησπέρα {{customer.name}},\n\nΤο αίτημά σας «{{ticket.subject}}» ({{ticket.number}}) επιλύθηκε. Αν χρειάζεστε κάτι ακόμη, απαντήστε σε αυτό το email και θα ανοίξει ξανά.\n\n{{org.name}}"],
        'csat' => ['Ερωτηματολόγιο ικανοποίησης', 'Στέλνεται μετά την επίλυση, με σύνδεσμο αξιολόγησης.',
            'Πώς σας εξυπηρετήσαμε; [#{{ticket.number}}]',
            "Καλησπέρα {{customer.name}},\n\nΘα θέλαμε τη γνώμη σας για την εξυπηρέτηση στο αίτημα «{{ticket.subject}}».\n\nΑξιολογήστε μας εδώ: {{csat.link}}\n\nΕυχαριστούμε!\n{{org.name}}"],
        'portal_link' => ['Σύνδεσμος πύλης πελατών', 'Στέλνεται όταν ο πελάτης ζητά σύνδεση στην πύλη.',
            'Σύνδεση στην πύλη υποστήριξης',
            "Καλησπέρα,\n\nΠατήστε τον σύνδεσμο για να συνδεθείτε στην πύλη υποστήριξης του {{org.name}}:\n\n{{portal.link}}\n\nΟ σύνδεσμος ισχύει 30 λεπτά. Αν δεν τον ζητήσατε εσείς, αγνοήστε αυτό το email."],
    ];

    public const VARS = [
        '{ticket.number}' => 'Αριθμός ticket', '{ticket.subject}' => 'Θέμα', '{ticket.status}' => 'Κατάσταση', '{ticket.priority}' => 'Προτεραιότητα',
        '{ticket.department}' => 'Τμήμα', '{customer.name}' => 'Όνομα πελάτη', '{company.name}' => 'Εταιρεία πελάτη', '{agent.name}' => 'Υπεύθυνος',
        '{sla.due}' => 'Προθεσμία επίλυσης', '{org.name}' => 'Οργανισμός', '{portal.link}' => 'Σύνδεσμος πύλης', '{survey.link}' => 'Σύνδεσμος αξιολόγησης',
    ];

    /** Πλαίσιο μεταβλητών για ένα ticket· τα $extra δέχονται και την παλιά μορφή κλειδιών ({survey.link}) */
    public static function context(?array $t, array $extra = [], array $opts = []): VarContext
    {
        $vars = [];
        foreach ($extra as $k => $v) {
            $vars[VarContext::alias(trim((string) $k, '{} '))] = $v;
        }
        return Vars::context($t, $opts + ['vars' => $vars]);
    }

    /** @deprecated Παλιός πίνακας τιμών· χρησιμοποιήστε context() / Vars::render */
    public static function vars(array $t, ?int $agentId = null, array $extra = []): array
    {
        $agentId ??= $t['assignee_id'] ? (int) $t['assignee_id'] : null;
        $customer = $t['requester_name'] ?: ($t['contact_id'] ? (string) db()->value("SELECT CONCAT_WS(' ', first_name, last_name) FROM crm_contacts WHERE id = ?", [$t['contact_id']]) : '');
        // οι τιμές του $extra (π.χ. {survey.link}) υπερισχύουν των κενών προεπιλογών
        return array_replace([
            '{ticket.number}' => (string) $t['number'], '{ticket.subject}' => (string) $t['subject'],
            '{ticket.status}' => Lists::name('statuses', $t['status_id'], ''), '{ticket.priority}' => Lists::name('priorities', $t['priority_id'], ''),
            '{ticket.department}' => Lists::name('departments', $t['department_id'], ''),
            '{customer.name}' => trim($customer) !== '' ? trim($customer) : 'σας',
            '{company.name}' => $t['company_id'] ? (string) db()->value('SELECT name FROM crm_companies WHERE id = ?', [$t['company_id']]) : '',
            '{agent.name}' => $agentId ? (string) db()->value('SELECT name FROM users WHERE id = ?', [$agentId]) : '',
            '{sla.due}' => !empty($t['resolution_due']) ? format_date((string) $t['resolution_due']) : '',
            '{org.name}' => (string) (db()->value('SELECT name FROM tenants WHERE id = ?', [$t['tenant_id']]) ?: ''),
            '{portal.link}' => '', '{survey.link}' => '',
        ], $extra);
    }

    /** Το πρότυπο που ισχύει χωρίς ticket (π.χ. σύνδεσμος πύλης): τμήμα → προεπιλογή. null = κανένα email. */
    public static function get(string $key, ?int $departmentId = null, string $lang = 'el', ?int $tid = null): ?array
    {
        $tid ??= (int) Tenant::id();
        $r = TemplateMap::resolve($key, ['tenant_id' => $tid, 'department_id' => $departmentId, 'language' => $lang], $tid);
        return $r['send'] ? self::source($key, $r['template']) : null;
    }

    /** Θέμα και κείμενο: του προτύπου ή το ενσωματωμένο */
    private static function source(string $key, ?array $tpl): ?array
    {
        if ($tpl) {
            return ['subject' => (string) $tpl['subject'], 'body' => (string) $tpl['body']];
        }
        $d = self::DEFAULTS[$key] ?? null;
        return $d ? ['subject' => $d[2], 'body' => $d[3]] : null;
    }

    /** [θέμα, html] με αντικατάσταση μεταβλητών (το κείμενο του προτύπου μένει απλό κείμενο) */
    public static function render(string $key, array $t, array $extra = []): ?array
    {
        $c = self::compose($key, $t, $extra);
        return $c['send'] ? [$c['subject'], $c['html']] : null;
    }

    /**
     * Τι θα φύγει για ένα γεγονός, μέσω του «Ποιο πρότυπο φεύγει» (TemplateMap):
     * ['send', 'template' (γραμμή ή null = ενσωματωμένο), 'label' (πού βρέθηκε), 'steps', 'layout', 'subject', 'html' (περιεχόμενο), 'full' (με πλαίσιο)].
     * $t μπορεί να είναι ψευδο-ticket χωρίς id (π.χ. σύνδεσμος πύλης).
     */
    public static function compose(string $key, array $t, array $extra = [], ?int $tid = null): array
    {
        $tid ??= (int) ($t['tenant_id'] ?? 0) ?: (int) Tenant::id();
        return self::build($key, TemplateMap::resolve($key, $t, $tid), $t, $extra, $tid);
    }

    /** Όπως compose(), αλλά με συγκεκριμένο πρότυπο (π.χ. ενέργεια αυτοματισμού «Email στον πελάτη από πρότυπο») */
    public static function composeWith(array $tpl, array $t, array $extra = []): array
    {
        $tid = (int) $t['tenant_id'];
        $tpl = TemplateMap::variant($tpl, (string) ($t['language'] ?? '') ?: 'el', $tid);
        $res = ['send' => true, 'template' => $tpl, 'scope' => 'action', 'ref' => '', 'label' => 'Ενέργεια αυτοματισμού', 'steps' => []];
        return self::build((string) $tpl['key'], $res, $t, $extra, $tid);
    }

    private static function build(string $key, array $res, array $t, array $extra, int $tid): array
    {
        $out = $res + ['layout' => null, 'subject' => null, 'html' => null, 'full' => null];
        $src = $res['send'] ? self::source($key, $res['template']) : null;
        if (!$src) {
            $out['send'] = false;
            return $out;
        }
        $real = array_key_exists('number', $t) ? $t : null; // ψευδο-ticket (π.χ. σύνδεσμος πύλης): χωρίς στοιχεία ticket
        $ctx = self::context($real, $extra, ['tid' => $tid]);
        [$out['subject'], $out['html']] = self::format($src, $ctx);
        $layoutId = (int) ($res['template']['layout_id'] ?? 0);
        $out['layout'] = ($layoutId ? EmailLayouts::find($layoutId, $tid) : null) ?? EmailLayouts::forTicket($t + ['tenant_id' => $tid, 'mailbox_id' => null], $tid);
        $out['full'] = EmailLayouts::wrap($out['layout'], $out['html'], $ctx, $out['subject'], false);
        return $out;
    }

    /** Αυτόματο email μέσα στο πλαίσιο email (Email builder) του mailbox / οργανισμού, χωρίς υπογραφή συνεργάτη */
    public static function wrap(?array $t, string $html, string $subject, array $extra = [], ?int $tid = null, ?array $layout = null): string
    {
        $tid ??= (int) ($t['tenant_id'] ?? 0);
        return EmailLayouts::wrap($layout ?? EmailLayouts::forTicket($t, $tid), $html, self::context($t, $extra, ['tid' => $tid]), $subject, false);
    }

    /** [θέμα, html] προτύπου με τις τιμές των μεταβλητών (και για email χωρίς ticket, π.χ. σύνδεσμος πύλης) */
    public static function format(array $tpl, VarContext $ctx): array
    {
        $subject = trim((string) preg_replace('/[\r\n]+/', ' ', Vars::render((string) $tpl['subject'], $ctx, false)));
        return [$subject, Vars::textToHtml((string) $tpl['body'], $ctx)];
    }

    /**
     * Αυτόματο email προς τον αιτούντα (δεν μετρά ως απάντηση για το SLA). Καταγράφεται ως μήνυμα συστήματος, με το πρότυπο που χρησιμοποιήθηκε.
     * Το πρότυπο επιλέγεται από το «Ποιο πρότυπο φεύγει»· «κανένα email» = δεν στέλνεται τίποτα.
     */
    public static function sendAuto(string $key, array $t, array $extra = []): bool
    {
        if (!$t['requester_email'] || Mailboxes::blocked((string) $t['requester_email'], (int) $t['tenant_id'])) {
            return false;
        }
        $c = self::compose($key, $t, $extra);
        return $c['send'] && self::deliver($t, $c, 'auto:' . $key);
    }

    /** Email από συγκεκριμένο πρότυπο (ενέργεια αυτοματισμού). RuntimeException αν δεν μπορεί να σταλεί. */
    public static function sendTemplate(int $templateId, array $t): bool
    {
        $tpl = TemplateMap::templates((int) $t['tenant_id'])[$templateId] ?? throw new \RuntimeException('το πρότυπο δεν υπάρχει πια');
        if (!$t['requester_email'] || $t['channel'] === 'internal') {
            throw new \RuntimeException('το ticket δεν έχει email πελάτη');
        }
        if (Mailboxes::blocked((string) $t['requester_email'], (int) $t['tenant_id'])) {
            throw new \RuntimeException('ο παραλήπτης είναι αποκλεισμένος');
        }
        return self::deliver($t, self::composeWith($tpl, $t), 'rule:' . $tpl['key']);
    }

    private static function deliver(array $t, array $c, string $via): bool
    {
        [$subject, $html] = [(string) $c['subject'], (string) $c['html']];
        $box = Mailboxes::forTicket($t);
        $error = null;
        $messageId = null;
        try {
            $from = Mailboxes::fromFor($t, $box);
            $messageId = Mime::newId(substr((string) strrchr($from[0], '@'), 1) ?: 'localhost', 'tka' . $t['id']);
            $lastIn = db()->first("SELECT message_id, external_id FROM ticket_messages WHERE ticket_id = ? AND kind = 'customer' ORDER BY id DESC LIMIT 1", [$t['id']]);
            Outbound::send($box, [
                'from' => $from, 'to' => [(string) $t['requester_email']], 'cc' => [], 'bcc' => [],
                'subject' => $subject, 'html' => $c['full'], 'text' => EmailLayouts::toText((string) $c['full']),
                'message_id' => $messageId, 'in_reply_to' => $lastIn['message_id'] ?? null, 'references' => array_filter([$lastIn['message_id'] ?? null]),
                'reply_to' => $box['address'] ?? null, 'attachments' => [], 'auto' => true, 'reply_to_external' => null,
            ], (int) $t['tenant_id']);
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 480);
        }
        db()->insert('ticket_messages', [
            'tenant_id' => $t['tenant_id'], 'ticket_id' => $t['id'], 'kind' => 'system', 'to_list' => $t['requester_email'], 'subject' => mb_substr($subject, 0, 255),
            'body_html' => $html, 'body_text' => Tickets::toText($html), 'message_id' => $error ? null : $messageId, 'mail_status' => $error ? 'failed' : 'sent',
            'mail_error' => $error, 'sent_at' => $error ? null : now(), 'via' => $via, 'template_id' => isset($c['template']['id']) ? (int) $c['template']['id'] : null,
            'mailbox_id' => $box ? (int) $box['id'] : null, 'created_at' => now(),
        ]);
        return $error === null;
    }
}
