<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Auth;
use App\Core\Tenant;
use App\Crm\Scope;
use Throwable;

/**
 * Κατάλογος widgets της αρχικής οθόνης. Κάθε widget δηλώνει τα δικαιώματα που χρειάζεται
 * (αρκεί ένα) και ελέγχεται ξανά σε κάθε προβολή: μια διάταξη ρόλου/οργανισμού δεν
 * δίνει ποτέ πρόσβαση σε δεδομένα που ο χρήστης δεν βλέπει.
 *
 * Ρυθμίσεις: [κλειδί => [ετικέτα, τύπος (number|text|textarea|select|tone), προεπιλογή, επιπλέον]]
 */
final class Widgets
{
    public const SIZES = [3 => '¼', 4 => '⅓', 6 => '½', 8 => '⅔', 12 => 'Πλήρες'];

    public const CATEGORIES = ['general' => 'Γενικά', 'crm' => 'Πωλήσεις & CRM', 'support' => 'Υποστήριξη', 'finance' => 'Οικονομικά', 'system' => 'Σύστημα & ασφάλεια'];

    /** κλειδί => [ετικέτα, περιγραφή, εικονίδιο, δικαιώματα (κάποιο), κατηγορία, προεπιλ. μέγεθος, χρειάζεται οργανισμό, ρυθμίσεις] */
    public const ALL = [
        'today'          => ['Η μέρα μου', 'Σήμερα με μια ματιά: εργασίες, καθυστερήσεις, συναντήσεις.', 'calendar', [], 'general', 12, false, []],
        'quick_actions'  => ['Γρήγορες ενέργειες', 'Κουμπιά για νέα εγγραφή (πελάτης, επαφή, ευκαιρία…).', 'plus', [], 'general', 4, true, []],
        'note'           => ['Ανακοίνωση', 'Κείμενο για την ομάδα: οδηγίες, στόχοι, ανακοινώσεις.', 'note', [], 'general', 6, false, [
            'text' => ['Κείμενο', 'textarea', 'Γράψτε εδώ την ανακοίνωση…', 2000],
            'tone' => ['Χρώμα', 'select', 'info', ['info' => 'Μπλε', 'success' => 'Πράσινο', 'warning' => 'Πορτοκαλί', 'danger' => 'Κόκκινο', 'plain' => 'Ουδέτερο']],
        ]],
        'links'          => ['Σύνδεσμοι', 'Χρήσιμοι σύνδεσμοι (ένας ανά γραμμή: Τίτλος | https://…).', 'link', [], 'general', 4, false, [
            'items' => ['Σύνδεσμοι (Τίτλος | URL ανά γραμμή)', 'textarea', "Πελάτες | /crm/companies\nΗμερολόγιο | /crm/calendar", 3000],
        ]],
        'my_tasks'       => ['Οι εργασίες μου', 'Καθυστερημένες, σημερινές και επόμενες δραστηριότητες που σας έχουν ανατεθεί.', 'check-square', ['crm.activities.view'], 'crm', 6, true, [
            'limit' => ['Πλήθος', 'number', 8, [3, 30]], 'days' => ['Επόμενες ημέρες', 'number', 7, [1, 60]],
        ]],
        'agenda'         => ['Πρόγραμμα ημέρας', 'Συναντήσεις και κλήσεις σήμερα (ή αύριο).', 'clock', ['crm.activities.view'], 'crm', 6, true, [
            'day' => ['Ημέρα', 'select', 'today', ['today' => 'Σήμερα', 'tomorrow' => 'Αύριο']],
        ]],
        'crm_kpis'       => ['Δείκτες πωλήσεων', 'Ανοιχτό pipeline, σταθμισμένο, κερδισμένα μήνα, ποσοστό επιτυχίας.', 'bar-chart', ['crm.deals.view'], 'crm', 12, true, []],
        'my_numbers'     => ['Η απόδοσή μου', 'Τα δικά σας νούμερα: κερδισμένα, ανοιχτές ευκαιρίες, ολοκληρωμένες δραστηριότητες.', 'star', ['crm.deals.view', 'crm.activities.view'], 'crm', 4, true, []],
        'funnel'         => ['Pipeline', 'Ανοιχτές ευκαιρίες ανά στάδιο του κύριου pipeline.', 'filter', ['crm.deals.view'], 'crm', 6, true, []],
        'closing_soon'   => ['Κλείνουν σύντομα', 'Ανοιχτές ευκαιρίες με αναμενόμενο κλείσιμο τις επόμενες ημέρες.', 'flag', ['crm.deals.view'], 'crm', 6, true, [
            'days' => ['Ημέρες', 'number', 30, [1, 180]], 'limit' => ['Πλήθος', 'number', 8, [3, 30]],
        ]],
        'recent_deals'   => ['Νέες ευκαιρίες', 'Οι πιο πρόσφατες ευκαιρίες.', 'briefcase', ['crm.deals.view'], 'crm', 6, true, [
            'limit' => ['Πλήθος', 'number', 6, [3, 30]],
        ]],
        'new_leads'      => ['Νέα leads', 'Επαφές σε στάδιο lead των τελευταίων ημερών.', 'users', ['crm.contacts.view'], 'crm', 6, true, [
            'days' => ['Ημέρες', 'number', 30, [1, 365]], 'limit' => ['Πλήθος', 'number', 8, [3, 30]],
        ]],
        'tickets_now'    => ['Tickets με μια ματιά', 'Ανοιχτά, χωρίς υπεύθυνο, εκπρόθεσμα, τα δικά σας και η κίνηση της ημέρας.', 'inbox', ['tickets.view'], 'support', 12, true, []],
        'my_tickets'     => ['Τα tickets μου', 'Ανοιχτά tickets που σας έχουν ανατεθεί, τα πιο επείγοντα πρώτα.', 'inbox', ['tickets.view'], 'support', 6, true, [
            'limit' => ['Πλήθος', 'number', 8, [3, 30]],
        ]],
        'tickets_workload' => ['Φόρτος ομάδας', 'Ανοιχτά tickets ανά υπεύθυνο (κάθε υπεύθυνος μετρά), με τα εκπρόθεσμα.', 'users', ['tickets.reports'], 'support', 6, true, [
            'limit' => ['Πλήθος', 'number', 8, [3, 30]],
        ]],
        'tickets_trend'  => ['Νέα και επιλυμένα tickets', 'Νέα και επιλυμένα tickets ανά ημέρα.', 'bar-chart', ['tickets.reports'], 'support', 8, true, [
            'days' => ['Ημέρες', 'number', 14, [7, 45]],
        ]],
        'unpaid_invoices' => ['Ανεξόφλητα τιμολόγια', 'Υπόλοιπα προς είσπραξη, με τα ληξιπρόθεσμα πρώτα.', 'alert', ['crm.invoices.view'], 'finance', 6, true, [
            'limit' => ['Πλήθος', 'number', 8, [3, 30]],
        ]],
        'revenue'        => ['Τιμολογήσεις ανά μήνα', 'Σύνολο εκδοθέντων τιμολογίων και εισπράξεων ανά μήνα.', 'bar-chart', ['crm.invoices.view'], 'finance', 8, true, [
            'months' => ['Μήνες', 'number', 6, [3, 24]],
        ]],
        'top_customers'  => ['Κορυφαίοι πελάτες', 'Πελάτες με τη μεγαλύτερη τιμολόγηση των τελευταίων 12 μηνών.', 'star', ['crm.invoices.view'], 'finance', 4, true, [
            'limit' => ['Πλήθος', 'number', 6, [3, 20]],
        ]],
        'automation_health' => ['Υγεία αυτοματισμών', 'Αποτυχίες αυτοματισμών και κουμπιών των τελευταίων ημερών.', 'zap', ['crm.customize'], 'system', 4, true, [
            'days' => ['Ημέρες', 'number', 7, [1, 90]],
        ]],
        'users_stats'    => ['Χρήστες', 'Χρήστες, ενεργοί, σε αναμονή, αποτυχημένες συνδέσεις.', 'users', ['dashboard.view'], 'system', 12, false, []],
        'login_chart'    => ['Δραστηριότητα συνδέσεων', 'Επιτυχείς και αποτυχημένες συνδέσεις ανά ημέρα.', 'bar-chart', ['dashboard.view'], 'system', 8, false, []],
        'roles'          => ['Κατανομή ρόλων', 'Χρήστες ανά ρόλο.', 'shield', ['dashboard.view'], 'system', 4, false, []],
        'recent_activity' => ['Πρόσφατη δραστηριότητα', 'Τελευταίες ενέργειες (όλων, με δικαίωμα καταγραφής· αλλιώς οι δικές σας).', 'activity', [], 'system', 6, false, [
            'limit' => ['Πλήθος', 'number', 8, [3, 30]],
        ]],
        'security'       => ['Ασφάλεια λογαριασμού', 'Έλεγχος δύο βημάτων, κωδικός, τελευταία σύνδεση.', 'lock', [], 'system', 6, false, []],
    ];

    public static function exists(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    /** Μπορεί ο τρέχων χρήστης να δει το widget; */
    public static function allowed(string $key): bool
    {
        $w = self::ALL[$key] ?? null;
        if (!$w) {
            return false;
        }
        if ($w[6] && !Tenant::id()) {
            return false;
        }
        return !$w[3] || can_any($w[3]);
    }

    /** Τα widgets που βλέπει ο χρήστης, για τη Βιβλιοθήκη */
    public static function library(): array
    {
        $out = [];
        foreach (self::ALL as $k => $w) {
            if (self::allowed($k)) {
                $out[$k] = ['label' => $w[0], 'description' => $w[1], 'icon' => $w[2], 'svg' => icon($w[2], 15), 'category' => $w[4], 'size' => $w[5], 'settings' => self::schema($k)];
            }
        }
        return $out;
    }

    public static function schema(string $key): array
    {
        $out = [];
        foreach (self::ALL[$key][7] ?? [] as $k => [$label, $type, $default, $extra]) {
            $out[$k] = ['label' => $label, 'type' => $type, 'default' => $default, 'extra' => $extra];
        }
        return $out;
    }

    /** Καθαρισμός ρυθμίσεων ενός widget */
    public static function cleanSettings(string $key, mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        $title = trim((string) ($in['title'] ?? ''));
        if ($title !== '') {
            $out['title'] = mb_substr($title, 0, 60);
        }
        foreach (self::schema($key) as $k => $s) {
            if (!array_key_exists($k, $in)) {
                continue;
            }
            $v = $in[$k];
            switch ($s['type']) {
                case 'number':
                    [$min, $max] = $s['extra'];
                    $out[$k] = max($min, min($max, (int) $v));
                    break;
                case 'select':
                    if (isset($s['extra'][(string) $v])) {
                        $out[$k] = (string) $v;
                    }
                    break;
                default:
                    $out[$k] = mb_substr(str_replace("\r", '', (string) $v), 0, (int) $s['extra']);
            }
        }
        return $out;
    }

    public static function title(array $w): string
    {
        return (string) (($w['settings']['title'] ?? '') ?: (self::ALL[$w['key']][0] ?? $w['key']));
    }

    /** HTML του σώματος ενός widget· ποτέ εξαίρεση προς τα έξω */
    public static function render(array $w): string
    {
        $key = $w['key'];
        if (!self::allowed($key)) {
            return '<p class="muted small">Δεν έχετε πρόσβαση σε αυτό το widget.</p>';
        }
        $s = ($w['settings'] ?? []) + array_map(static fn ($x) => $x['default'], self::schema($key));
        try {
            return self::$key($s);
        } catch (Throwable $e) {
            @file_put_contents(BASE_PATH . '/storage/logs/app.log', sprintf("[%s] dashboard widget %s: %s\n", date('c'), $key, $e->getMessage()), FILE_APPEND);
            return '<p class="muted small">Το widget δεν φορτώθηκε.</p>';
        }
    }

    // ------------------------------------------------------------------ βοηθητικά

    private static function uid(): int
    {
        return (int) Auth::id();
    }

    private static function empty(string $text, string $icon = 'check'): string
    {
        return '<div class="dw-empty">' . icon($icon, 22) . '<span>' . e($text) . '</span></div>';
    }

    private static function kpi(string $label, string $value, string $icon, string $color, ?string $sub = null, ?string $href = null): string
    {
        $tag = $href ? 'a href="' . e($href) . '"' : 'div';
        return "<{$tag} class=\"dw-kpi\" style=\"--c:{$color}\"><span class=\"dw-kpi-icon\">" . icon($icon, 18) . '</span><span><strong>' . $value . '</strong><small>' . e($label) . '</small>' . ($sub !== null ? '<em>' . $sub . '</em>' : '') . '</span></' . ($href ? 'a' : 'div') . '>';
    }

    /** Ένωση μη κενών τιμών με « · » (το trim() κόβει bytes ελληνικών) */
    private static function join(?string ...$parts): string
    {
        return implode(' · ', array_filter(array_map('trim', array_map('strval', $parts)), 'strlen'));
    }

    private static function list(array $items): string
    {
        return '<ul class="dw-list">' . implode('', $items) . '</ul>';
    }

    private static function item(string $title, string $meta, ?string $href = null, string $right = '', string $lead = ''): string
    {
        $t = $href ? '<a href="' . e($href) . '">' . e($title) . '</a>' : e($title);
        return '<li>' . $lead . '<div class="dw-li-main"><strong>' . $t . '</strong><small>' . $meta . '</small></div>' . ($right !== '' ? '<div class="dw-li-right">' . $right . '</div>' : '') . '</li>';
    }

    private static function actUrl(int $id): string
    {
        return can('crm.activities.edit') ? url('/crm/activities/' . $id . '/edit') : url('/crm/activities', ['tab' => 'all']);
    }

    /** Δραστηριότητες: μόνο όσα βλέπει ο χρήστης */
    private static function actScope(): array
    {
        return Scope::sql('a.assigned_to', 'a.created_by');
    }

    // ------------------------------------------------------------------ widgets

    private static function today(array $s): string
    {
        $out = '<div class="dw-today"><div class="dw-today-date"><strong>' . e(self::weekday()) . '</strong><span>' . date('d/m/Y') . '</span></div><div class="dw-kpis">';
        if (Tenant::id() && can('crm.activities.view')) {
            $uid = self::uid();
            $r = db()->first(
                "SELECT COUNT(CASE WHEN due_at < ? THEN 1 END) overdue,
                        COUNT(CASE WHEN due_at >= ? AND due_at < ? THEN 1 END) today,
                        COUNT(CASE WHEN due_at >= ? AND due_at < ? AND type IN ('meeting', 'call') THEN 1 END) meetings
                 FROM crm_activities WHERE tenant_id = ? AND assigned_to = ? AND done_at IS NULL AND type <> 'note'",
                [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day')), date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day')), Tenant::id(), $uid]
            );
            $done = (int) db()->value("SELECT COUNT(*) FROM crm_activities WHERE tenant_id = ? AND assigned_to = ? AND done_at >= ?", [Tenant::id(), $uid, date('Y-m-d 00:00:00')]);
            $out .= self::kpi('Καθυστερημένες', (string) (int) $r['overdue'], 'alert', '#ef4444', null, url('/crm/activities', ['tab' => 'overdue', 'assignee' => 'me']))
                . self::kpi('Για σήμερα', (string) (int) $r['today'], 'check-square', '#f59e0b', null, url('/crm/activities', ['tab' => 'today', 'assignee' => 'me']))
                . self::kpi('Συναντήσεις / κλήσεις', (string) (int) $r['meetings'], 'users', '#8b5cf6', null, url('/crm/calendar'))
                . self::kpi('Ολοκληρώθηκαν σήμερα', (string) $done, 'check', '#10b981');
        } else {
            $out .= self::kpi('Τελευταία σύνδεση', e(format_date(Auth::user()['last_login_at'] ?? null)), 'clock', '#6366f1');
        }
        return $out . '</div></div>';
    }

    private static function weekday(): string
    {
        return ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'][(int) date('w')];
    }

    private static function quick_actions(array $s): string
    {
        $all = [
            ['crm.companies.create', '/crm/companies/create', 'building', 'Πελάτης'],
            ['crm.contacts.create', '/crm/contacts/create', 'user-plus', 'Επαφή'],
            ['crm.deals.create', '/crm/deals/create', 'briefcase', 'Ευκαιρία'],
            ['crm.activities.create', '/crm/activities#new', 'check-square', 'Δραστηριότητα'],
            ['crm.quotes.create', '/crm/quotes/create', 'file', 'Προσφορά'],
            ['crm.invoices.create', '/crm/invoices/create', 'receipt', 'Τιμολόγιο'],
        ];
        $btns = '';
        foreach ($all as [$perm, $href, $ic, $label]) {
            if (can($perm)) {
                $btns .= '<a class="dw-qa" href="' . e(url($href)) . '">' . icon($ic, 18) . '<span>' . e($label) . '</span></a>';
            }
        }
        return $btns ? '<div class="dw-qas">' . $btns . '</div>' : self::empty('Δεν έχετε δικαίωμα δημιουργίας εγγραφών.', 'lock');
    }

    private static function note(array $s): string
    {
        $tone = in_array($s['tone'], ['info', 'success', 'warning', 'danger', 'plain'], true) ? $s['tone'] : 'info';
        return '<div class="dw-note dw-tone-' . $tone . '">' . nl2br(e((string) $s['text'])) . '</div>';
    }

    private static function links(array $s): string
    {
        $items = [];
        foreach (preg_split('/\n/', (string) $s['items']) as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            if (count($parts) !== 2 || $parts[0] === '') {
                continue;
            }
            $href = $parts[1];
            if (!preg_match('~^(https?://[^\s]+|/(?![/\\\\])[^\s]*)$~i', $href)) {
                continue;
            }
            $ext = str_starts_with($href, 'http');
            $items[] = '<li><a href="' . e($ext ? $href : url($href)) . '"' . ($ext ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . icon($ext ? 'external' : 'link', 14) . ' ' . e($parts[0]) . '</a></li>';
        }
        return $items ? '<ul class="dw-links">' . implode('', $items) . '</ul>' : self::empty('Προσθέστε συνδέσμους από τις ρυθμίσεις του widget.', 'link');
    }

    private static function my_tasks(array $s): string
    {
        $rows = db()->all(
            "SELECT a.id, a.type, a.subject, a.due_at, a.priority, co.name company_name
             FROM crm_activities a LEFT JOIN crm_companies co ON co.id = a.company_id AND co.tenant_id = a.tenant_id
             WHERE a.tenant_id = ? AND a.assigned_to = ? AND a.done_at IS NULL AND a.type <> 'note' AND (a.due_at IS NULL OR a.due_at < ?)
             ORDER BY a.due_at IS NULL, a.due_at LIMIT " . (int) $s['limit'],
            [Tenant::id(), self::uid(), date('Y-m-d 23:59:59', strtotime('+' . (int) $s['days'] . ' days'))]
        );
        if (!$rows) {
            return self::empty('Καμία εκκρεμότητα. Μπράβο!');
        }
        return self::list(array_map(static fn ($a) => self::item(
            (string) $a['subject'],
            due_label($a['due_at']) . ($a['company_name'] ? ' · ' . e($a['company_name']) : ''),
            self::actUrl((int) $a['id']),
            priority_badge($a['priority']),
            '<span class="dw-li-icon">' . activity_icon((string) $a['type'], 15) . '</span>'
        ), $rows)) . '<a class="dw-more" href="' . e(url('/crm/activities', ['tab' => 'all', 'assignee' => 'me'])) . '">Όλες οι δραστηριότητες →</a>';
    }

    private static function agenda(array $s): string
    {
        $day = $s['day'] === 'tomorrow' ? strtotime('+1 day') : time();
        [$sc, $sp] = self::actScope();
        $rows = db()->all(
            "SELECT a.id, a.type, a.subject, a.due_at, a.duration_min, co.name company_name, u.name user_name
             FROM crm_activities a LEFT JOIN crm_companies co ON co.id = a.company_id AND co.tenant_id = a.tenant_id
             LEFT JOIN users u ON u.id = a.assigned_to
             WHERE a.tenant_id = ? AND a.type IN ('meeting', 'call', 'deadline') AND a.due_at >= ? AND a.due_at < ? AND {$sc}
             ORDER BY a.due_at LIMIT 20",
            [Tenant::id(), date('Y-m-d 00:00:00', $day), date('Y-m-d 00:00:00', $day + 86400), ...$sp]
        );
        if (!$rows) {
            return self::empty($s['day'] === 'tomorrow' ? 'Τίποτα προγραμματισμένο για αύριο.' : 'Τίποτα προγραμματισμένο για σήμερα.', 'calendar');
        }
        return '<ol class="dw-agenda">' . implode('', array_map(static fn ($a) => '<li><time>' . date('H:i', strtotime((string) $a['due_at'])) . '</time><span class="dw-li-icon">' . activity_icon((string) $a['type'], 14) . '</span><div><a href="' . e(self::actUrl((int) $a['id'])) . '">' . e($a['subject']) . '</a><small>' . e(self::join($a['company_name'] ?? null, $a['user_name'] ?? null)) . ($a['duration_min'] ? ' · ' . (int) $a['duration_min'] . '′' : '') . '</small></div></li>', $rows)) . '</ol>';
    }

    private static function dealBase(): array
    {
        [$ds, $dp] = Scope::sql('d.owner_id');
        return ["FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id WHERE d.tenant_id = ? AND d.deleted_at IS NULL AND {$ds}", [Tenant::id(), ...$dp]];
    }

    private static function crm_kpis(array $s): string
    {
        [$base, $bp] = self::dealBase();
        $m0 = date('Y-m-01 00:00:00');
        $l0 = date('Y-m-01 00:00:00', strtotime('first day of last month'));
        $open = db()->first("SELECT COUNT(*) n, COALESCE(SUM(d.amount), 0) total, COALESCE(SUM(d.amount * COALESCE(d.probability, s.probability) / 100), 0) w {$base} AND d.status = 'open'", $bp);
        $won = db()->first("SELECT COALESCE(SUM(CASE WHEN d.closed_at >= ? THEN d.amount END), 0) tm, COALESCE(SUM(CASE WHEN d.closed_at < ? THEN d.amount END), 0) lm, COUNT(CASE WHEN d.closed_at >= ? THEN 1 END) n {$base} AND d.status = 'won' AND d.closed_at >= ?", [$m0, $m0, $m0, ...$bp, $l0]);
        $rate = db()->first("SELECT COUNT(CASE WHEN d.status = 'won' THEN 1 END) w, COUNT(*) c {$base} AND d.status IN ('won', 'lost') AND d.closed_at >= ?", [...$bp, date('Y-m-d H:i:s', strtotime('-90 days'))]);
        $chg = (float) $won['lm'] > 0 ? round(((float) $won['tm'] - (float) $won['lm']) / (float) $won['lm'] * 100) : null;
        $trend = $chg === null ? '' : '<span class="trend ' . ($chg >= 0 ? 'up' : 'down') . '">' . ($chg >= 0 ? '+' : '') . $chg . '% από προηγ. μήνα</span>';
        return '<div class="dw-kpis">'
            . self::kpi('Ανοιχτό pipeline · ' . (int) $open['n'] . ' ευκαιρίες', e(money_short($open['total'])), 'briefcase', '#6366f1', null, url('/crm/deals'))
            . self::kpi('Σταθμισμένο (με πιθανότητα)', e(money_short($open['w'])), 'bar-chart', '#0ea5e9')
            . self::kpi('Κερδισμένα μήνα · ' . (int) $won['n'], e(money_short($won['tm'])), 'star', '#10b981', $trend)
            . self::kpi('Ποσοστό επιτυχίας 90ημ.', (int) $rate['c'] ? round((int) $rate['w'] / (int) $rate['c'] * 100) . '%' : '—', 'target', '#f59e0b', (int) $rate['c'] ? (int) $rate['w'] . ' / ' . (int) $rate['c'] . ' κλεισμένες' : null)
            . '</div>';
    }

    private static function my_numbers(array $s): string
    {
        $tid = Tenant::id();
        $uid = self::uid();
        $out = '<div class="dw-kpis dw-kpis-stack">';
        if (can('crm.deals.view')) {
            $d = db()->first("SELECT COUNT(CASE WHEN status = 'open' THEN 1 END) open_n, COALESCE(SUM(CASE WHEN status = 'open' THEN amount END), 0) open_v,
                                     COALESCE(SUM(CASE WHEN status = 'won' AND closed_at >= ? THEN amount END), 0) won_v
                              FROM crm_deals WHERE tenant_id = ? AND owner_id = ? AND deleted_at IS NULL", [date('Y-m-01 00:00:00'), $tid, $uid]);
            $out .= self::kpi('Κερδισμένα μήνα', e(money_short($d['won_v'])), 'star', '#10b981')
                . self::kpi('Οι ανοιχτές μου ευκαιρίες · ' . (int) $d['open_n'], e(money_short($d['open_v'])), 'briefcase', '#6366f1', null, url('/crm/deals', ['owner' => $uid]));
        }
        if (can('crm.activities.view')) {
            $n = (int) db()->value('SELECT COUNT(*) FROM crm_activities WHERE tenant_id = ? AND assigned_to = ? AND done_at >= ?', [$tid, $uid, date('Y-m-d 00:00:00', strtotime('monday this week'))]);
            $out .= self::kpi('Ολοκληρωμένες αυτή την εβδομάδα', (string) $n, 'check', '#f59e0b');
        }
        return $out . '</div>';
    }

    private static function funnel(array $s): string
    {
        $tid = Tenant::id();
        $p = db()->first('SELECT id, name FROM crm_pipelines WHERE tenant_id = ? ORDER BY is_default DESC, position, id LIMIT 1', [$tid]);
        if (!$p) {
            return self::empty('Δεν υπάρχει pipeline.', 'filter');
        }
        [$ds, $dp] = Scope::sql('d.owner_id');
        $rows = db()->all(
            "SELECT s.id, s.name, s.color, COUNT(d.id) n, COALESCE(SUM(d.amount), 0) total FROM crm_stages s
             LEFT JOIN crm_deals d ON d.stage_id = s.id AND d.tenant_id = s.tenant_id AND d.deleted_at IS NULL AND d.status = 'open' AND {$ds}
             WHERE s.tenant_id = ? AND s.pipeline_id = ? AND s.kind = 'open' GROUP BY s.id, s.name, s.color, s.position ORDER BY s.position, s.id",
            [...$dp, $tid, $p['id']]
        );
        $max = max([1, ...array_map(static fn ($r) => (float) $r['total'], $rows)]);
        $html = '<p class="muted small">' . e($p['name']) . '</p><div class="bars">';
        foreach ($rows as $r) {
            $c = e($r['color'] ?: '#6366f1');
            $html .= '<div class="bar-row"><div class="bar-label"><span class="swatch" style="background:' . $c . '"></span>' . e($r['name']) . '</div><div class="bar-track"><div class="bar-fill" style="width:' . round((float) $r['total'] / $max * 100) . '%;background:' . $c . '"></div></div><div class="bar-value" title="' . (int) $r['n'] . ' ευκαιρίες">' . e(money_short($r['total'])) . '</div></div>';
        }
        return $html . '</div>';
    }

    private static function closing_soon(array $s): string
    {
        [$base, $bp] = self::dealBase();
        $rows = db()->all(
            "SELECT d.id, d.title, d.amount, d.currency, d.expected_close, s.name stage_name, co.name company_name {$base}
             AND d.status = 'open' AND d.expected_close IS NOT NULL AND d.expected_close <= ?
             ORDER BY d.expected_close LIMIT " . (int) $s['limit'],
            [...$bp, date('Y-m-d', strtotime('+' . (int) $s['days'] . ' days'))]
        );
        return $rows ? self::dealList($rows) : self::empty('Καμία ευκαιρία δεν κλείνει σύντομα.', 'flag');
    }

    private static function dealList(array $rows): string
    {
        return self::list(array_map(static fn ($d) => self::item(
            (string) $d['title'],
            e(self::join($d['company_name'] ?? null, $d['stage_name'] ?? null)) . (!empty($d['expected_close']) ? ' · ' . (strtotime((string) $d['expected_close']) < strtotime('today') ? '<span class="text-danger">έληξε ' . e(format_date($d['expected_close'], 'd/m')) . '</span>' : e(format_date($d['expected_close'], 'd/m'))) : ''),
            url('/crm/deals/' . $d['id']),
            '<strong>' . e(money_short($d['amount'], $d['currency'] ?? null)) . '</strong>'
        ), $rows));
    }

    private static function recent_deals(array $s): string
    {
        [$base, $bp] = self::dealBase();
        $rows = db()->all("SELECT d.id, d.title, d.amount, d.currency, d.expected_close, s.name stage_name, co.name company_name {$base} ORDER BY d.created_at DESC LIMIT " . (int) $s['limit'], $bp);
        return $rows ? self::dealList($rows) : self::empty('Δεν υπάρχουν ευκαιρίες ακόμη.', 'briefcase');
    }

    private static function new_leads(array $s): string
    {
        [$sc, $sp] = Scope::sql('c.owner_id');
        $rows = db()->all(
            "SELECT c.id, c.first_name, c.last_name, c.email, c.created_at, co.name company_name FROM crm_contacts c
             LEFT JOIN crm_companies co ON co.id = c.company_id AND co.tenant_id = c.tenant_id
             WHERE c.tenant_id = ? AND c.deleted_at IS NULL AND c.lifecycle = 'lead' AND c.created_at >= ? AND {$sc}
             ORDER BY c.created_at DESC LIMIT " . (int) $s['limit'],
            [Tenant::id(), date('Y-m-d H:i:s', strtotime('-' . (int) $s['days'] . ' days')), ...$sp]
        );
        if (!$rows) {
            return self::empty('Κανένα νέο lead.', 'users');
        }
        return self::list(array_map(static fn ($c) => self::item(
            trim($c['first_name'] . ' ' . $c['last_name']),
            e(self::join($c['company_name'] ?? null, $c['email'] ?? null)),
            url('/crm/contacts/' . $c['id']),
            '<small class="muted">' . e(time_ago($c['created_at'])) . '</small>'
        ), $rows));
    }

    private static function invScope(): array
    {
        return Scope::sql('d.owner_id');
    }

    private static function unpaid_invoices(array $s): string
    {
        [$sc, $sp] = self::invScope();
        $where = "FROM crm_documents d LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
                  WHERE d.tenant_id = ? AND d.type = 'invoice' AND d.deleted_at IS NULL AND d.status NOT IN ('paid', 'cancelled', 'draft') AND d.total - d.amount_paid > 0.005 AND {$sc}";
        $p = [Tenant::id(), ...$sp];
        $sum = db()->first("SELECT COUNT(*) n, COALESCE(SUM(d.total - d.amount_paid), 0) due, COALESCE(SUM(CASE WHEN d.due_date < ? THEN d.total - d.amount_paid END), 0) overdue {$where}", [date('Y-m-d'), ...$p]);
        $rows = db()->all("SELECT d.id, d.number, d.total, d.amount_paid, d.currency, d.due_date, co.name company_name {$where} ORDER BY d.due_date IS NULL, d.due_date LIMIT " . (int) $s['limit'], $p);
        if (!$rows) {
            return self::empty('Όλα τα τιμολόγια είναι εξοφλημένα.');
        }
        return '<div class="dw-kpis">' . self::kpi('Προς είσπραξη · ' . (int) $sum['n'], e(money_short($sum['due'])), 'receipt', '#6366f1') . self::kpi('Ληξιπρόθεσμα', e(money_short($sum['overdue'])), 'alert', '#ef4444') . '</div>'
            . self::list(array_map(static fn ($d) => self::item(
                (string) ($d['number'] ?: '#' . $d['id']),
                e($d['company_name'] ?? '') . ($d['due_date'] ? ' · ' . (strtotime((string) $d['due_date']) < strtotime('today') ? '<span class="text-danger">λήξη ' . e(format_date($d['due_date'], 'd/m/Y')) . '</span>' : 'λήξη ' . e(format_date($d['due_date'], 'd/m/Y'))) : ''),
                url('/crm/invoices/' . $d['id']),
                '<strong>' . e(money((float) $d['total'] - (float) $d['amount_paid'], $d['currency'])) . '</strong>'
            ), $rows));
    }

    // ------------------------------------------------------------------ υποστήριξη (tickets)

    private static function tickets_now(array $s): string
    {
        $n = \App\Tickets\Reports::snapshot(self::uid());
        $q = static fn (string $queue): string => url('/tickets', ['queue' => $queue]);
        return '<div class="dw-kpis">'
            . self::kpi('Ανοιχτά', number_el($n['open_now'] ?? 0), 'inbox', 'var(--tkr-open)', null, $q('open'))
            . self::kpi('Δικά μου', number_el($n['mine'] ?? 0), 'user', 'var(--tkr-new)', null, $q('mine'))
            . self::kpi('Χωρίς υπεύθυνο', number_el($n['unassigned'] ?? 0), 'users', 'var(--tkr-time)', null, $q('unassigned'))
            . self::kpi('Εκπρόθεσμα / εκτός SLA', number_el($n['overdue'] ?? 0), 'alert', ($n['overdue'] ?? 0) ? 'var(--danger)' : 'var(--muted)', null, $q('overdue'))
            . self::kpi('Σήμερα', number_el($n['today_new'] ?? 0) . ' <small class="muted">νέα</small>', 'calendar', 'var(--tkr-resolved)', number_el($n['today_resolved'] ?? 0) . ' επιλύθηκαν')
            . '</div>';
    }

    private static function my_tickets(array $s): string
    {
        [$w, $p] = \App\Tickets\Tickets::visibleSql('t');
        $rows = db()->all(
            "SELECT t.id, t.number, t.subject, t.priority_id, t.sla_breached, COALESCE(t.next_response_due, t.resolution_due, t.due_at) AS due, co.name AS company_name
             FROM tickets t LEFT JOIN crm_companies co ON co.id = t.company_id LEFT JOIN ticket_priorities pr ON pr.id = t.priority_id
             WHERE {$w} AND t.merged_into_id IS NULL AND t.status_category IN ('new','open','pending') AND " . \App\Tickets\Assignees::sql('t') . "
             ORDER BY t.sla_breached DESC, (COALESCE(t.next_response_due, t.resolution_due, t.due_at) IS NULL), COALESCE(t.next_response_due, t.resolution_due, t.due_at), pr.weight DESC, t.id DESC
             LIMIT " . (int) $s['limit'],
            [...$p, self::uid()]
        );
        if (!$rows) {
            return self::empty('Κανένα ανοιχτό ticket δεν σας έχει ανατεθεί.', 'check');
        }
        return self::list(array_map(static function ($t) {
            $late = (int) $t['sla_breached'] > 0 || ($t['due'] && strtotime((string) $t['due']) < time());
            $due = $t['due'] ? ($late ? '<span class="text-danger">' . icon('alert', 12) . ' έληξε ' . e(format_date($t['due'], 'd/m H:i')) . '</span>' : 'έως ' . e(format_date($t['due'], 'd/m H:i'))) : ($late ? '<span class="text-danger">εκτός SLA</span>' : '');
            $meta = e(self::join($t['number'], \App\Tickets\Lists::name('priorities', $t['priority_id'], ''), $t['company_name'] ?? null));
            return self::item((string) $t['subject'], $meta . ($due !== '' ? ' · ' . $due : ''), url('/tickets/' . $t['id']));
        }, $rows));
    }

    private static function tickets_workload(array $s): string
    {
        $rows = array_slice(\App\Tickets\Reports::workload(), 0, (int) $s['limit']);
        if (!$rows) {
            return self::empty('Κανένα ανοιχτό ticket με υπεύθυνο.', 'check');
        }
        $max = max(1, ...array_column($rows, 'open'));
        $html = '<ul class="dw-tk-bars" aria-label="Ανοιχτά tickets ανά υπεύθυνο">';
        foreach ($rows as $r) {
            $html .= '<li><a class="dw-tk-name" href="' . e(url('/tickets', ['queue' => 'open', 'assignee' => $r['user_id']])) . '">' . e($r['name']) . '</a>'
                . '<span class="dw-tk-track" aria-hidden="true"><i style="width:' . round(100 * $r['open'] / $max, 1) . '%"></i></span>'
                . '<span><b>' . number_el($r['open']) . '</b>' . ($r['late'] ? '<small title="Εκπρόθεσμα / εκτός SLA">' . icon('alert', 11) . ' ' . number_el($r['late']) . '</small>' : '') . '</span></li>';
        }
        return $html . '</ul>';
    }

    private static function tickets_trend(array $s): string
    {
        $days = (int) $s['days'];
        $f = \App\Tickets\Reports::filters(['range' => 'custom', 'from' => date('Y-m-d', strtotime('-' . ($days - 1) . ' days')), 'to' => date('Y-m-d')]);
        $t = \App\Tickets\Reports::trend($f);
        $cfg = ['type' => 'bar', 'integer' => true, 'labels' => $t['labels'], 'series' => [
            ['name' => 'Νέα', 'color' => 'var(--tkr-new)', 'values' => $t['created']],
            ['name' => 'Επιλυμένα', 'color' => 'var(--tkr-resolved)', 'values' => $t['resolved']],
        ]];
        return '<div class="wchart" style="--h:200px" data-wchart="' . e(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '" aria-label="Νέα και επιλυμένα tickets ανά ημέρα"></div>'
            . '<div class="legend dw-legend"><span><i style="background:var(--tkr-new)"></i> Νέα ' . number_el(array_sum($t['created'])) . '</span><span><i style="background:var(--tkr-resolved)"></i> Επιλυμένα ' . number_el(array_sum($t['resolved'])) . '</span>'
            . (can('tickets.reports') ? '<a href="' . e(url('/tickets/reports')) . '">Αναφορές</a>' : '') . '</div>';
    }

    private static function revenue(array $s): string
    {
        [$sc, $sp] = self::invScope();
        $months = (int) $s['months'];
        $from = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
        $rows = db()->all(
            "SELECT DATE_FORMAT(d.issue_date, '%Y-%m') m, COALESCE(SUM(d.total), 0) total, COALESCE(SUM(d.amount_paid), 0) paid
             FROM crm_documents d WHERE d.tenant_id = ? AND d.type = 'invoice' AND d.deleted_at IS NULL AND d.status NOT IN ('draft', 'cancelled') AND d.issue_date >= ? AND {$sc}
             GROUP BY m",
            [Tenant::id(), $from, ...$sp]
        );
        $by = array_column($rows, null, 'm');
        $data = [];
        $names = ['Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μάι', 'Ιούν', 'Ιούλ', 'Αύγ', 'Σεπ', 'Οκτ', 'Νοέ', 'Δεκ'];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ts = strtotime(date('Y-m-01') . " -{$i} months");
            $k = date('Y-m', $ts);
            $data[] = ['label' => $names[(int) date('n', $ts) - 1] . ' ' . date('y', $ts), 'total' => (float) ($by[$k]['total'] ?? 0), 'paid' => (float) ($by[$k]['paid'] ?? 0)];
        }
        $max = max([1, ...array_column($data, 'total')]);
        $html = '<div class="dw-cols" role="img" aria-label="Τιμολογήσεις ανά μήνα">';
        foreach ($data as $d) {
            $html .= '<div class="dw-col" title="' . e($d['label'] . ': ' . money($d['total']) . ' · εισπράχθηκαν ' . money($d['paid'])) . '"><div class="dw-col-bars"><span class="dw-col-total" style="height:' . round($d['total'] / $max * 100) . '%"></span><span class="dw-col-paid" style="height:' . round($d['paid'] / $max * 100) . '%"></span></div><small>' . e($d['label']) . '</small></div>';
        }
        $tot = array_sum(array_column($data, 'total'));
        $paid = array_sum(array_column($data, 'paid'));
        return $html . '</div><div class="legend dw-legend"><span><i style="background:var(--primary)"></i> Τιμολογήθηκαν ' . e(money_short($tot)) . '</span><span><i style="background:var(--success, #10b981)"></i> Εισπράχθηκαν ' . e(money_short($paid)) . '</span></div>';
    }

    private static function top_customers(array $s): string
    {
        [$sc, $sp] = self::invScope();
        $rows = db()->all(
            "SELECT co.id, co.name, SUM(d.total) total FROM crm_documents d JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id AND co.deleted_at IS NULL
             WHERE d.tenant_id = ? AND d.type = 'invoice' AND d.deleted_at IS NULL AND d.status NOT IN ('draft', 'cancelled') AND d.issue_date >= ? AND {$sc}
             GROUP BY co.id, co.name ORDER BY total DESC LIMIT " . (int) $s['limit'],
            [Tenant::id(), date('Y-m-d', strtotime('-12 months')), ...$sp]
        );
        if (!$rows) {
            return self::empty('Δεν υπάρχουν τιμολογήσεις τους τελευταίους 12 μήνες.', 'star');
        }
        $max = max(1, (float) $rows[0]['total']);
        $html = '<div class="bars">';
        foreach ($rows as $i => $r) {
            $html .= '<div class="bar-row"><div class="bar-label"><span class="dw-rank">' . ($i + 1) . '</span><a href="' . e(url('/crm/companies/' . $r['id'])) . '">' . e($r['name']) . '</a></div><div class="bar-track"><div class="bar-fill" style="width:' . round((float) $r['total'] / $max * 100) . '%"></div></div><div class="bar-value">' . e(money_short($r['total'])) . '</div></div>';
        }
        return $html . '</div>';
    }

    private static function automation_health(array $s): string
    {
        $tid = Tenant::id();
        $since = date('Y-m-d H:i:s', strtotime('-' . (int) $s['days'] . ' days'));
        $a = db()->first("SELECT COUNT(*) n, COUNT(CASE WHEN status = 'failed' THEN 1 END) f FROM crm_automation_logs WHERE tenant_id = ? AND created_at >= ?", [$tid, $since]);
        $b = ['n' => 0, 'f' => 0];
        try {
            $b = db()->first("SELECT COUNT(*) n, COUNT(CASE WHEN status <> 'success' THEN 1 END) f FROM crm_action_runs WHERE tenant_id = ? AND created_at >= ?", [$tid, $since]);
        } catch (Throwable) {
        }
        $last = db()->all(
            "SELECT l.message, l.created_at, a.name, a.id FROM crm_automation_logs l JOIN crm_automations a ON a.id = l.automation_id
             WHERE l.tenant_id = ? AND l.status = 'failed' AND l.created_at >= ? ORDER BY l.id DESC LIMIT 4",
            [$tid, $since]
        );
        $html = '<div class="dw-kpis dw-kpis-stack">'
            . self::kpi('Εκτελέσεις αυτοματισμών', (string) (int) $a['n'], 'zap', '#6366f1', (int) $a['f'] ? '<span class="text-danger">' . (int) $a['f'] . ' αποτυχίες</span>' : 'χωρίς αποτυχίες', url('/crm/automations'))
            . self::kpi('Πατήματα κουμπιών', (string) (int) $b['n'], 'layout', '#0ea5e9', (int) $b['f'] ? '<span class="text-danger">' . (int) $b['f'] . ' αποτυχίες</span>' : 'χωρίς αποτυχίες', url('/crm/action-buttons'))
            . '</div>';
        if ($last) {
            $html .= self::list(array_map(static fn ($l) => self::item((string) $l['name'], e(mb_substr((string) $l['message'], 0, 90)) . ' · ' . e(time_ago($l['created_at'])), url('/crm/automations/' . $l['id'] . '/logs')), $last));
        }
        return $html;
    }

    private static function systemStats(): array
    {
        static $st = null;
        return $st ??= db()->first(
            "SELECT (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL) total,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'active') active,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'pending') pending,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'suspended') suspended,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND created_at >= ?) new_month,
                    (SELECT COUNT(*) FROM roles) roles, (SELECT COUNT(*) FROM permissions) permissions,
                    (SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE revoked_at IS NULL AND last_activity >= ?) online,
                    (SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND created_at >= ?) failed_24h",
            [date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-15 minutes')), date('Y-m-d H:i:s', strtotime('-24 hours'))]
        );
    }

    private static function users_stats(array $s): string
    {
        $st = self::systemStats();
        $link = static fn (array $q = []) => can('users.view') ? url('/users', $q) : null;
        return '<div class="dw-kpis">'
            . self::kpi('Χρήστες', '<span data-count="' . (int) $st['total'] . '">' . (int) $st['total'] . '</span>', 'users', '#6366f1', '<span class="trend up">+' . (int) $st['new_month'] . ' / 30ημ.</span>', $link())
            . self::kpi('Ενεργοί', (string) (int) $st['active'], 'user-check', '#10b981', '<span class="online-dot"></span> ' . (int) $st['online'] . ' online', $link(['status' => 'active']))
            . self::kpi('Σε αναμονή έγκρισης', (string) (int) $st['pending'], 'clock', '#f59e0b', null, $link(['status' => 'pending']))
            . self::kpi('Αποτυχημένες συνδέσεις 24ώρου', (string) (int) $st['failed_24h'], 'alert', '#ef4444', null, can('audit.view') ? url('/audit', ['action' => 'auth.failed']) : null)
            . '</div>';
    }

    private static function login_chart(array $s): string
    {
        $rows = db()->all('SELECT DATE(created_at) d, SUM(success = 1) ok, SUM(success = 0) fail FROM login_attempts WHERE created_at >= ? GROUP BY DATE(created_at)', [date('Y-m-d 00:00:00', strtotime('-13 days'))]);
        $by = array_column($rows, null, 'd');
        $days = ['Κυρ', 'Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ'];
        $chart = [];
        for ($i = 13; $i >= 0; $i--) {
            $ts = strtotime("-{$i} days");
            $d = date('Y-m-d', $ts);
            $chart[] = ['label' => $days[(int) date('w', $ts)] . ' ' . date('j/n', $ts), 'ok' => (int) ($by[$d]['ok'] ?? 0), 'fail' => (int) ($by[$d]['fail'] ?? 0)];
        }
        return '<div class="legend dw-legend"><span><i style="background:var(--primary)"></i> Επιτυχείς</span><span><i style="background:var(--danger)"></i> Αποτυχημένες</span></div><div class="chart" data-chart=\'' . e(json_encode($chart, JSON_UNESCAPED_UNICODE)) . '\'></div>';
    }

    private static function roles(array $s): string
    {
        $st = self::systemStats();
        $rows = db()->all(
            'SELECT r.label, r.color, COUNT(u.id) total FROM roles r
             LEFT JOIN user_roles ur ON ur.role_id = r.id AND (ur.expires_at IS NULL OR ur.expires_at > ?)
             LEFT JOIN users u ON u.id = ur.user_id AND u.deleted_at IS NULL GROUP BY r.id ORDER BY r.level DESC',
            [now()]
        );
        $max = max([1, ...array_map('intval', array_column($rows, 'total'))]);
        $html = '<div class="bars">';
        foreach ($rows as $r) {
            $html .= '<div class="bar-row"><div class="bar-label"><span class="swatch" style="background:' . e($r['color']) . '"></span>' . e($r['label']) . '</div><div class="bar-track"><div class="bar-fill" style="width:' . round($r['total'] / $max * 100) . '%;background:' . e($r['color']) . '"></div></div><div class="bar-value">' . (int) $r['total'] . '</div></div>';
        }
        return $html . '</div><div class="mini-stats"><div><strong>' . (int) $st['roles'] . '</strong><span>Ρόλοι</span></div><div><strong>' . (int) $st['permissions'] . '</strong><span>Δικαιώματα</span></div><div><strong>' . (int) $st['suspended'] . '</strong><span>Σε αναστολή</span></div></div>';
    }

    private static function recent_activity(array $s): string
    {
        $all = can('audit.view');
        $rows = db()->all(
            'SELECT a.*, u.name user_name, u.email user_email FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id'
            . ($all ? '' : ' WHERE a.user_id = ' . self::uid()) . ' ORDER BY a.id DESC LIMIT ' . (int) $s['limit']
        );
        return partial('partials/timeline', ['items' => $rows, 'showUser' => $all]) . ($all ? '<a class="dw-more" href="' . e(url('/audit')) . '">Όλη η καταγραφή →</a>' : '');
    }

    private static function security(array $s): string
    {
        $me = Auth::user();
        $checks = [
            ['Έλεγχος δύο βημάτων', (bool) $me['totp_enabled'], $me['totp_enabled'] ? 'Ενεργός' : 'Συνιστάται η ενεργοποίηση'],
            ['Κωδικός πρόσβασης', !$me['must_change_password'], $me['password_changed_at'] ? 'Αλλαγή ' . time_ago($me['password_changed_at']) : 'Δεν έχει αλλάξει ποτέ'],
            ['Τελευταία σύνδεση', true, format_date($me['last_login_at']) . ' · ' . ($me['last_login_ip'] ?? '')],
        ];
        $score = (int) round(count(array_filter(array_column($checks, 1))) / count($checks) * 100);
        $html = '<div class="score"><div class="score-ring" style="--p:' . $score . '"><span>' . $score . '%</span></div><div><strong>Βαθμός ασφάλειας</strong><p class="muted small">Βελτιώστε τον ενεργοποιώντας όλα τα μέτρα προστασίας.</p></div></div><ul class="checklist">';
        foreach ($checks as [$label, $ok, $hint]) {
            $html .= '<li class="' . ($ok ? 'ok' : 'warn') . '"><span class="check-icon">' . icon($ok ? 'check' : 'alert', 14) . '</span><div><strong>' . e($label) . '</strong><small>' . e($hint) . '</small></div></li>';
        }
        return $html . '</ul><a class="btn btn-ghost btn-block" href="' . e(url('/profile#security')) . '">' . icon('lock', 16) . ' Ρυθμίσεις ασφαλείας</a>';
    }
}
