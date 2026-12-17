<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;

/**
 * Κεντρική λίστα μεταβλητών για τα email των tickets (πρότυπα, πλαίσια email, macros, κανόνες, υπογραφές).
 *
 * Σύνταξη: {{ticket.number}}, με φίλτρα: {{contact.first_name|upper}}, {{ticket.created_at|date}},
 * {{contract.hourly_rate|money}}, {{contact.name|default:"πελάτη"}}. Η παλιά σύνταξη {ticket.number} ισχύει ακόμα.
 *
 * Οι μεταβλητές των βασικών πινάκων (επαφή, εταιρεία, υποκατάστημα, εξοπλισμός, συμβόλαιο) και τα προσαρμοσμένα
 * πεδία (tickets και CRM) διαβάζονται δυναμικά: ένα νέο πεδίο ή μια νέα στήλη εμφανίζεται χωρίς αλλαγή κώδικα.
 * Ευαίσθητες στήλες (κωδικοί, tokens, κλειδιά, κρυπτογραφημένα, εσωτερικά id) δεν εκτίθενται ποτέ.
 *
 * Όλες οι τιμές γίνονται escape (σε HTML)· μόνο οι τιμές τύπου html (π.χ. {{reply.body}}, ήδη καθαρισμένες
 * από τον HtmlSanitizer) μπαίνουν ως έχουν. Δεν εκτελείται ποτέ κώδικας από τη βάση. Άγνωστη μεταβλητή → κενό.
 */
final class Vars
{
    /** Στήλες που δεν εκτίθενται ποτέ (όνομα ή τμήμα του ονόματος) */
    private const DENY = '/(^|_)(id|uuid|password|pass|passwd|hash|salt|secret|secrets|token|tokens|totp|otp|api|apikey|key|keys|encrypted|cipher|iban|ip|session|cookie|lat|lng|deleted|notes|internal)(_|$)/i';
    /** Πρόσθετες στήλες ανά πίνακα που δεν είναι για εμφάνιση σε πελάτη */
    private const DENY_COLS = ['tenant_id', 'created_by', 'owner_id', 'deleted_at', 'updated_at', 'lead_score', 'do_not_contact', 'registry_synced_at', 'alerted_at', 'alert_percent', 'season_months'];
    /** Οι οντότητες που διαβάζονται από πίνακα: ομάδα => [πίνακας, ετικέτα, οντότητα CRM custom fields] */
    private const TABLES = [
        'contact' => ['crm_contacts', 'Επαφή', 'contact'],
        'company' => ['crm_companies', 'Εταιρεία', 'company'],
        'branch'  => ['crm_branches', 'Υποκατάστημα (κεντρικό)', 'branch'],
        'asset'   => ['ticket_assets', 'Εξοπλισμός', null],
        'contract' => ['ticket_contracts', 'Συμβόλαιο / τράπεζα ωρών', null],
    ];
    /** Ελληνικές ετικέτες για συνηθισμένα ονόματα στηλών (οι άγνωστες στήλες παίρνουν το όνομά τους) */
    private const LABELS = [
        'name' => 'Όνομα', 'first_name' => 'Μικρό όνομα', 'last_name' => 'Επώνυμο', 'email' => 'Email', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό',
        'job_title' => 'Θέση', 'address' => 'Διεύθυνση', 'city' => 'Πόλη', 'postal_code' => 'Τ.Κ.', 'region' => 'Περιοχή', 'country' => 'Χώρα',
        'birthday' => 'Γενέθλια', 'lifecycle' => 'Στάδιο', 'trade_name' => 'Διακριτικός τίτλος', 'vat_number' => 'ΑΦΜ', 'tax_office' => 'ΔΟΥ',
        'gemi_number' => 'Αρ. ΓΕΜΗ', 'legal_form' => 'Νομική μορφή', 'kad_code' => 'ΚΑΔ', 'kad_descr' => 'Περιγραφή ΚΑΔ', 'website' => 'Ιστότοπος',
        'description' => 'Περιγραφή', 'employees' => 'Εργαζόμενοι', 'annual_revenue' => 'Ετήσιος τζίρος', 'start_date' => 'Έναρξη', 'stop_date' => 'Διακοπή',
        'registry_status' => 'Κατάσταση ΓΕΜΗ', 'registry_active' => 'Ενεργή στο ΓΕΜΗ', 'code' => 'Κωδικός', 'is_headquarters' => 'Έδρα',
        'opening_hours' => 'Ωράριο', 'start_year' => 'Έτος έναρξης', 'end_year' => 'Έτος λήξης', 'active' => 'Ενεργό', 'kind' => 'Είδος',
        'vendor' => 'Κατασκευαστής', 'model' => 'Μοντέλο', 'serial' => 'Σειριακός', 'asset_tag' => 'Ετικέτα', 'location' => 'Θέση', 'purchased_on' => 'Αγορά',
        'warranty_until' => 'Εγγύηση έως', 'license_seats' => 'Άδειες', 'status' => 'Κατάσταση', 'starts_on' => 'Έναρξη', 'ends_on' => 'Λήξη',
        'hours_included' => 'Ώρες περιόδου', 'period' => 'Περίοδος', 'hourly_rate' => 'Τιμή ώρας', 'overage_rate' => 'Τιμή υπέρβασης', 'coverage' => 'Κάλυψη',
        'on_exhausted' => 'Όταν εξαντληθεί', 'created_at' => 'Ημ. δημιουργίας', 'last_activity_at' => 'Τελευταία δραστηριότητα',
    ];
    private const MONEY_COLS = ['hourly_rate', 'overage_rate', 'annual_revenue'];

    /** @var array<string, array<string, array{label: string, type: string}>> */
    private static array $cols = [];
    private static ?array $groupsCache = null;
    private static ?int $groupsTid = null;

    public static function flush(): void
    {
        self::$cols = [];
        self::$groupsCache = null;
    }

    // ================================================================== registry

    /**
     * Όλες οι μεταβλητές, ανά ομάδα: [ομάδα => [label, vars => [path => [label, type]]]].
     * type: text | multiline | date | datetime | money | number | url | email | html
     */
    public static function groups(?int $tid = null): array
    {
        $tid ??= (int) Tenant::id();
        if (self::$groupsCache !== null && self::$groupsTid === $tid) {
            return self::$groupsCache;
        }
        $g = [];
        $ticket = [
            'ticket.number' => ['Αριθμός', 'text'], 'ticket.subject' => ['Θέμα', 'text'], 'ticket.status' => ['Κατάσταση', 'text'],
            'ticket.priority' => ['Προτεραιότητα', 'text'], 'ticket.type' => ['Τύπος', 'text'], 'ticket.category' => ['Κατηγορία', 'text'],
            'ticket.assignees' => ['Υπεύθυνοι (όλοι)', 'text'], 'ticket.primary_assignee' => ['Κύριος υπεύθυνος', 'text'],
            'ticket.department' => ['Τμήμα', 'text'], 'ticket.resolution' => ['Αιτία κλεισίματος', 'text'], 'ticket.channel' => ['Κανάλι', 'text'],
            'ticket.requester_name' => ['Όνομα αιτούντος', 'text'], 'ticket.requester_email' => ['Email αιτούντος', 'email'], 'ticket.cc' => ['Κοινοποίηση (CC)', 'text'],
            'ticket.tags' => ['Ετικέτες', 'text'], 'ticket.csat_score' => ['Βαθμός CSAT', 'text'],
            'ticket.created_at' => ['Άνοιξε', 'datetime'], 'ticket.updated_at' => ['Τελευταία ενημέρωση', 'datetime'], 'ticket.resolved_at' => ['Επιλύθηκε', 'datetime'],
            'ticket.closed_at' => ['Έκλεισε', 'datetime'], 'ticket.due_at' => ['Προθεσμία', 'datetime'], 'ticket.first_response_due' => ['SLA πρώτης απάντησης', 'datetime'],
            'ticket.resolution_due' => ['SLA επίλυσης', 'datetime'], 'ticket.sla_status' => ['Κατάσταση SLA', 'text'], 'ticket.time_spent' => ['Χρόνος εργασίας', 'text'],
            'ticket.link' => ['Σύνδεσμος (για συνεργάτες)', 'url'], 'ticket.portal_link' => ['Σύνδεσμος στην πύλη πελατών', 'url'],
        ];
        foreach (Fields::defs($tid, true) as $f) {
            $ticket['ticket.field.' . $f['key']] = [$f['label'] . ' (πεδίο)', $f['type'] === 'date' ? 'date' : ($f['type'] === 'textarea' ? 'multiline' : 'text')];
        }
        $g['ticket'] = ['Ticket', $ticket];
        $g['customer'] = ['Πελάτης (σύντομα)', [
            'customer.name' => ['Όνομα πελάτη (ή «σας»)', 'text'], 'customer.first_name' => ['Μικρό όνομα πελάτη', 'text'], 'customer.email' => ['Email πελάτη', 'email'],
        ]];
        foreach (self::TABLES as $grp => [$table, $label, $crm]) {
            $vars = [];
            if ($grp === 'contact') {
                $vars['contact.name'] = ['Ονοματεπώνυμο', 'text'];
            }
            foreach (self::columns($table) as $col => $c) {
                $vars["$grp.$col"] = [$c['label'], $c['type']];
            }
            if ($grp === 'contract') {
                $vars += ['contract.hours_used' => ['Ώρες που χρησιμοποιήθηκαν (περίοδος)', 'text'], 'contract.hours_left' => ['Υπόλοιπο ωρών', 'text'],
                    'contract.hours_overage' => ['Ώρες υπέρβασης', 'text'], 'contract.usage_percent' => ['Ποσοστό χρήσης', 'text']];
            }
            if ($crm) {
                foreach (self::crmFields($tid, $crm) as $f) {
                    $vars["$grp.custom." . $f['field_key']] = [$f['label'] . ' (πεδίο)', $f['type'] === 'date' ? 'date' : ($f['type'] === 'textarea' ? 'multiline' : ($f['type'] === 'url' ? 'url' : 'text'))];
                }
            }
            $g[$grp] = [$label, $vars];
        }
        $g['agent'] = ['Συνεργάτης (υπεύθυνος / αποστολέας)', [
            'agent.name' => ['Όνομα', 'text'], 'agent.email' => ['Email', 'email'], 'agent.phone' => ['Τηλέφωνο', 'text'], 'agent.job_title' => ['Θέση', 'text'],
            'agent.signature' => ['Υπογραφή', 'html'], 'assignee.name' => ['Υπεύθυνος ticket', 'text'], 'assignee.email' => ['Email υπευθύνου', 'email'],
        ]];
        $g['mailbox'] = ['Mailbox', ['mailbox.address' => ['Διεύθυνση', 'email'], 'mailbox.name' => ['Όνομα αποστολέα', 'text'], 'mailbox.signature' => ['Υπογραφή mailbox', 'html']]];
        $g['reply'] = ['Μήνυμα', [
            'reply.body' => ['Κείμενο μηνύματος', 'html'], 'reply.signature' => ['Υπογραφή (συνεργάτη, mailbox ή τμήματος)', 'html'],
            'reply.author' => ['Συντάκτης', 'text'], 'reply.date' => ['Ημερομηνία', 'datetime'], 'reply.subject' => ['Θέμα email', 'text'],
        ]];
        $g['csat'] = ['Αξιολόγηση & πύλη', ['csat.link' => ['Σύνδεσμος αξιολόγησης', 'url'], 'portal.link' => ['Σύνδεσμος πύλης / σύνδεσης', 'url'], 'portal.home' => ['Αρχική πύλης', 'url']]];
        $g['org'] = ['Οργανισμός', [
            'org.name' => ['Επωνυμία', 'text'], 'org.legal_name' => ['Επωνυμία τιμολόγησης', 'text'], 'org.logo' => ['Λογότυπο (URL)', 'url'],
            'org.color' => ['Χρώμα', 'text'], 'org.email' => ['Email', 'email'], 'org.phone' => ['Τηλέφωνο', 'text'], 'org.address' => ['Διεύθυνση', 'multiline'],
            'org.website' => ['Ιστότοπος', 'url'], 'org.vat' => ['ΑΦΜ', 'text'], 'org.tax_office' => ['ΔΟΥ', 'text'],
        ]];
        $g['system'] = ['Σύστημα', ['system.today' => ['Σημερινή ημερομηνία', 'date'], 'system.now' => ['Ημερομηνία και ώρα', 'datetime'], 'system.year' => ['Έτος', 'text'], 'system.app_url' => ['URL εφαρμογής', 'url']]];

        $out = [];
        foreach ($g as $k => [$label, $vars]) {
            $out[$k] = ['label' => $label, 'vars' => array_map(static fn ($v) => ['label' => $v[0], 'type' => $v[1]], $vars)];
        }
        self::$groupsTid = $tid;
        return self::$groupsCache = $out;
    }

    /** Όλες οι μεταβλητές σε επίπεδη λίστα: path => [label, type, group] */
    public static function flat(?int $tid = null): array
    {
        $out = [];
        foreach (self::groups($tid) as $gk => $g) {
            foreach ($g['vars'] as $p => $v) {
                $out[$p] = $v + ['group' => $g['label']];
            }
        }
        return $out;
    }

    /** Για τον browser (autocomplete / panel μεταβλητών), με δείγμα τιμής από το $ctx */
    public static function client(?int $tid = null, ?VarContext $ctx = null): array
    {
        $out = [];
        foreach (self::groups($tid) as $gk => $g) {
            $vars = [];
            foreach ($g['vars'] as $p => $v) {
                $sample = $ctx ? $ctx->get($p) : null;
                $sample = $sample === null ? '' : ($v['type'] === 'html' ? trim(strip_tags((string) $sample)) : self::formatDefault((string) $sample, $v['type']));
                $vars[] = ['path' => $p, 'label' => $v['label'], 'type' => $v['type'], 'sample' => mb_substr($sample, 0, 80)];
            }
            $out[] = ['key' => $gk, 'label' => $g['label'], 'vars' => $vars];
        }
        return $out;
    }

    public static function table(string $grp): string
    {
        return self::TABLES[$grp][0] ?? '';
    }

    /** Στήλες πίνακα κατάλληλες για εμφάνιση (με denylist), διαβασμένες από τη βάση */
    public static function columns(string $table): array
    {
        if (isset(self::$cols[$table])) {
            return self::$cols[$table];
        }
        $out = [];
        try {
            $rows = db()->all('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '`');
        } catch (\Throwable) {
            $rows = [];
        }
        foreach ($rows as $r) {
            $c = (string) $r['Field'];
            if (preg_match(self::DENY, $c) || in_array($c, self::DENY_COLS, true) || str_ends_with($c, '_id') || $c === 'id') {
                continue;
            }
            $t = strtolower((string) $r['Type']);
            $type = match (true) {
                str_starts_with($t, 'datetime') || str_starts_with($t, 'timestamp') => 'datetime',
                str_starts_with($t, 'date') => 'date',
                in_array($c, self::MONEY_COLS, true) => 'money',
                str_starts_with($t, 'decimal') || str_contains($t, 'int') => 'number',
                str_contains($t, 'text') => 'multiline',
                $c === 'email' => 'email',
                $c === 'website' => 'url',
                default => 'text',
            };
            $out[$c] = ['label' => self::LABELS[$c] ?? ucfirst(str_replace('_', ' ', $c)), 'type' => $type];
        }
        return self::$cols[$table] = $out;
    }

    private static function crmFields(int $tid, string $entity): array
    {
        try {
            return db()->all('SELECT id, field_key, label, type FROM crm_custom_fields WHERE tenant_id = ? AND entity = ? AND active = 1 ORDER BY position, id', [$tid, $entity]);
        } catch (\Throwable) {
            return [];
        }
    }

    // ================================================================== αντικατάσταση

    /** Πλαίσιο τιμών για ένα ticket (οι τιμές διαβάζονται μόνο όταν χρειαστούν) */
    public static function context(?array $t, array $opts = []): VarContext
    {
        return new VarContext($t, $opts);
    }

    /**
     * Αντικατάσταση μεταβλητών σε κείμενο. $html: escape των τιμών (εκτός τύπου html)· αλλιώς απλό κείμενο.
     * Οι άγνωστες μεταβλητές {{...}} γίνονται κενό και επιστρέφονται στο $unknown.
     */
    public static function render(string $text, VarContext $ctx, bool $html = true, ?array &$unknown = null): string
    {
        $unknown ??= [];
        $known = self::flat($ctx->tid());
        $out = (string) preg_replace_callback('/\{\{\s*([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\s*((?:\|\s*[a-z_]+(?:\s*:\s*(?:"[^"{}]*"|\'[^\'{}]*\'|[^|}\s]+))?\s*)*)\}\}/i',
            static function (array $m) use ($ctx, $html, $known, &$unknown): string {
                $path = strtolower($m[1]);
                $type = $known[$path]['type'] ?? null;
                if ($type === null && !$ctx->has($path)) {
                    $unknown[] = $path;
                    return self::apply(null, 'text', trim($m[2]), $html); // κενό (ή η τιμή του default)
                }
                return self::apply($ctx->get($path), $type ?? $ctx->typeOf($path), trim($m[2]), $html);
            }, $text);
        // παλιά σύνταξη {ticket.number}: αντικαθίσταται μόνο αν η μεταβλητή είναι γνωστή (αλλιώς μένει ως κείμενο)
        return (string) preg_replace_callback('/(?<!\{)\{([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\}(?!\})/i', static function (array $m) use ($ctx, $html, $known): string {
            $path = VarContext::alias(strtolower($m[1]));
            if (!isset($known[$path]) && !$ctx->has($path)) {
                return $m[0];
            }
            return self::apply($ctx->get($path), $known[$path]['type'] ?? $ctx->typeOf($path), '', $html);
        }, $out);
    }

    /**
     * Απλό κείμενο προτύπου (πρότυπα email, macros) → HTML: το κείμενο γίνεται escape, οι μεταβλητές αντικαθίστανται
     * (με escape κι αυτές), οι κενές γραμμές χωρίζουν παραγράφους και οι σύνδεσμοι γίνονται κλικ.
     */
    public static function textToHtml(string $text, VarContext $ctx, ?array &$unknown = null): string
    {
        $html = '';
        foreach (preg_split("/\n{2,}/", trim(str_replace("\r", '', $text))) ?: [] as $p) {
            if (trim($p) === '') {
                continue;
            }
            $html .= '<p>' . str_replace("\n", '<br>', self::renderText($p, $ctx, $unknown)) . '</p>';
        }
        return $html;
    }

    /** Ένα κομμάτι απλού κειμένου με μεταβλητές → ασφαλές HTML (χωρίς αλλαγή γραμμών) */
    public static function renderText(string $text, VarContext $ctx, ?array &$unknown = null): string
    {
        $tokens = [];
        $marked = (string) preg_replace_callback('/\{\{.*?\}\}|(?<!\{)\{[a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+\}(?!\})/i', static function (array $m) use (&$tokens): string {
            $tokens[] = $m[0];
            return "\x01" . (count($tokens) - 1) . "\x02";
        }, $text);
        $out = self::linkify(e($marked));
        return (string) preg_replace_callback("/\x01(\\d+)\x02/", function (array $m) use ($tokens, $ctx, &$unknown): string {
            $v = self::render($tokens[(int) $m[1]], $ctx, true, $unknown);
            // σύνδεσμοι από μεταβλητές (π.χ. {{csat.link}}) γίνονται κλικ
            return preg_match('#^https?://[^\s<>"\']+$#', $v) ? '<a href="' . $v . '">' . $v . '</a>' : $v;
        }, $out);
    }

    /** Σύνδεσμοι σε ήδη escaped κείμενο */
    public static function linkify(string $escaped): string
    {
        return (string) preg_replace('#(?<![="\'>/])(https?://[^\s<"\'\x01]+)#', '<a href="$1">$1</a>', $escaped);
    }

    /** Άγνωστες μεταβλητές {{...}} σε ένα κείμενο (για επισήμανση στον builder) */
    public static function unknown(string $text, ?int $tid = null): array
    {
        $known = self::flat($tid);
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)/i', $text, $m);
        return array_values(array_unique(array_filter(array_map('strtolower', $m[1]), static fn ($p) => !isset($known[$p]) && !isset($known[VarContext::alias($p)]))));
    }

    private static function apply(mixed $v, string $type, string $filters, bool $html): string
    {
        $v = $v === null ? '' : (string) $v;
        $fmt = false;
        $fs = [];
        if ($filters !== '') {
            preg_match_all('/\|\s*([a-z_]+)(?:\s*:\s*("[^"]*"|\'[^\']*\'|[^|]+))?/i', $filters, $mm, PREG_SET_ORDER);
            foreach ($mm as $f) {
                $fs[] = [strtolower($f[1]), isset($f[2]) ? trim(trim($f[2]), '"\'') : null];
            }
        }
        foreach ($fs as [$name, $arg]) {
            if (in_array($name, ['date', 'datetime', 'time', 'money', 'number'], true)) {
                $fmt = true;
            }
        }
        if (!$fmt) {
            $v = self::formatDefault($v, $type);
        }
        foreach ($fs as [$name, $arg]) {
            $v = match ($name) {
                'date' => $v !== '' && strtotime($v) ? date($arg && preg_match('/^[dDjmnMFYyHiGs\/.\- :]+$/', $arg) ? $arg : 'd/m/Y', (int) strtotime($v)) : $v,
                'datetime' => $v !== '' && strtotime($v) ? date('d/m/Y H:i', (int) strtotime($v)) : $v,
                'time' => $v !== '' && strtotime($v) ? date('H:i', (int) strtotime($v)) : $v,
                'money' => is_numeric($v) ? number_format((float) $v, 2, ',', '.') . ' €' : $v,
                'number' => is_numeric($v) ? number_format((float) $v, max(0, min(6, (int) $arg)), ',', '.') : $v,
                'upper' => mb_strtoupper(self::noAccents($v)),
                'lower' => mb_strtolower($v),
                'title' => mb_convert_case($v, MB_CASE_TITLE),
                'trim' => trim($v),
                'truncate' => mb_strlen($v) > max(1, (int) $arg ?: 80) ? rtrim(mb_substr($v, 0, max(1, (int) $arg ?: 80))) . '…' : $v,
                'default' => trim(strip_tags($v)) === '' ? (string) $arg : $v,
                'striptags', 'text' => trim(html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                default => $v, // άγνωστο φίλτρο: αγνοείται
            };
            if (in_array($name, ['striptags', 'text'], true)) {
                $type = 'text';
            }
        }
        if (!$html) {
            return $type === 'html' ? trim(html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : $v;
        }
        if ($type === 'html') {
            return $v;
        }
        return $type === 'multiline' ? str_replace(["\r\n", "\n"], '<br>', e($v)) : e($v);
    }

    /** Προεπιλεγμένη μορφή ανά τύπο (ημερομηνίες ελληνικά, ποσά σε €) */
    public static function formatDefault(string $v, string $type): string
    {
        if ($v === '') {
            return '';
        }
        return match ($type) {
            'date' => strtotime($v) ? date('d/m/Y', (int) strtotime($v)) : $v,
            'datetime' => strtotime($v) ? date('d/m/Y H:i', (int) strtotime($v)) : $v,
            'money' => is_numeric($v) ? number_format((float) $v, 2, ',', '.') . ' €' : $v,
            'number' => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') : $v,
            default => $v,
        };
    }

    /** Τα ελληνικά κεφαλαία γράφονται χωρίς τόνους */
    private static function noAccents(string $v): string
    {
        return strtr($v, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ΐ' => 'ϊ', 'ΰ' => 'ϋ',
            'Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ώ' => 'Ω']);
    }

    /** Δείγμα ticket για προεπισκόπηση: το πιο πρόσφατο του οργανισμού, αλλιώς εικονικό */
    public static function sample(int $tid): array
    {
        $t = db()->first('SELECT * FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND confidential = 0 ORDER BY id DESC LIMIT 1', [$tid]);
        return $t ?: [
            'id' => 0, 'tenant_id' => $tid, 'number' => 'T-0042', 'subject' => 'Δεν εκτυπώνει ο εκτυπωτής του λογιστηρίου', 'department_id' => null, 'type_id' => null,
            'status_id' => null, 'priority_id' => null, 'category_id' => null, 'resolution_id' => null, 'assignee_id' => null, 'company_id' => null, 'contact_id' => null,
            'requester_email' => 'maria@example.com', 'requester_name' => 'Μαρία Παπαδοπούλου', 'channel' => 'email', 'mailbox_id' => null, 'contract_id' => null,
            'asset_id' => null, 'language' => 'el', 'cc_emails' => null, 'created_at' => date('Y-m-d H:i:s', time() - 7200), 'updated_at' => now(),
            'resolution_due' => date('Y-m-d H:i:s', time() + 86400), 'first_response_due' => date('Y-m-d H:i:s', time() + 3600), 'due_at' => null,
            'resolved_at' => null, 'closed_at' => null, 'sla_breached' => 0, 'time_spent_min' => 45, 'confidential' => 0, '_sample' => true,
        ];
    }
}
