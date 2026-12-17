<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Tenant;
use App\Actions\Context;
use App\Actions\Registry;
use Throwable;

/**
 * Μηχανή αυτοματισμών: ΟΤΑΝ <event> ΚΑΙ <conditions> ΤΟΤΕ <actions>.
 *
 * conditions: [{field, op, value}]  (όλες πρέπει να ισχύουν — AND)
 * actions:    [{type, ...params}]
 */
final class Automations
{
    /** Πεδία διαθέσιμα σε συνθήκες ανά οντότητα: key => [label, type] */
    public const FIELDS = [
        'contact'  => [
            'first_name' => ['Όνομα', 'text'],
            'last_name'  => ['Επώνυμο', 'text'],
            'lifecycle'  => ['Κύκλος ζωής', 'lifecycle'],
            'source_id'  => ['Πηγή', 'list:source'],
            'owner_id'   => ['Υπεύθυνος', 'user'],
            'lead_score' => ['Lead score', 'number'],
            'city'       => ['Πόλη', 'text'],
            'email'      => ['Email', 'text'],
            'job_title'  => ['Θέση', 'text'],
            'phone'      => ['Τηλέφωνο', 'text'],
            'mobile'     => ['Κινητό', 'text'],
            'address'    => ['Διεύθυνση', 'text'],
            'company_id' => ['Πελάτης (κωδικός)', 'number'],
            'do_not_contact' => ['Να μην γίνεται επικοινωνία', 'bool'],
            'birthday'   => ['Γενέθλια', 'text'],
        ],
        'company'  => [
            'name'        => ['Επωνυμία', 'text'],
            'vat_number'  => ['ΑΦΜ', 'text'],
            'legal_form'  => ['Νομική μορφή', 'text'],
            'industry_id' => ['Κλάδος', 'list:industry'],
            'source_id'   => ['Πηγή', 'list:source'],
            'owner_id'    => ['Υπεύθυνος', 'user'],
            'city'        => ['Πόλη', 'text'],
            'employees'   => ['Εργαζόμενοι', 'number'],
            'annual_revenue' => ['Ετήσιος τζίρος', 'number'],
            'postal_code' => ['ΤΚ', 'text'],
            'country'     => ['Χώρα', 'text'],
            'email'       => ['Email', 'text'],
            'phone'       => ['Τηλέφωνο', 'text'],
            'website'     => ['Website', 'text'],
            'kad_code'    => ['ΚΑΔ', 'text'],
            'registry_active' => ['Ενεργή στο μητρώο', 'bool'],
        ],
        'branch'   => [
            'name'            => ['Ονομασία', 'text'],
            'code'            => ['Κωδικός', 'text'],
            'city'            => ['Πόλη', 'text'],
            'postal_code'     => ['ΤΚ', 'text'],
            'is_headquarters' => ['Κεντρικό / έδρα', 'bool'],
            'active'          => ['Ενεργό', 'bool'],
            'company_name'    => ['Πελάτης', 'text'],
            'owner_id'        => ['Υπεύθυνος πελάτη', 'user'],
        ],
        'deal'     => [
            'amount'      => ['Ποσό', 'number'],
            'pipeline_id' => ['Pipeline', 'pipeline'],
            'stage_id'    => ['Στάδιο', 'stage'],
            'owner_id'    => ['Υπεύθυνος', 'user'],
            'priority'    => ['Προτεραιότητα', 'priority'],
            'source_id'   => ['Πηγή', 'list:source'],
            'title'       => ['Τίτλος', 'text'],
            'status'      => ['Κατάσταση (open/won/lost)', 'text'],
            'probability' => ['Πιθανότητα (%)', 'number'],
            'currency'    => ['Νόμισμα', 'text'],
            'expected_close' => ['Αναμ. κλείσιμο', 'text'],
            'company_id'  => ['Πελάτης (κωδικός)', 'number'],
            'contact_id'  => ['Επαφή (κωδικός)', 'number'],
        ],
        'activity' => [
            'type'        => ['Τύπος', 'activity_type'],
            'priority'    => ['Προτεραιότητα', 'priority'],
            'assigned_to' => ['Ανατέθηκε σε', 'user'],
            'subject'     => ['Θέμα', 'text'],
            'body'        => ['Κείμενο', 'text'],
            'company_id'  => ['Πελάτης (κωδικός)', 'number'],
            'deal_id'     => ['Ευκαιρία (κωδικός)', 'number'],
        ],
        'quote'    => [
            'total'     => ['Σύνολο', 'number'],
            'subtotal'  => ['Καθαρό ποσό', 'number'],
            'status'    => ['Κατάσταση', 'text'],
            'number'    => ['Αριθμός', 'text'],
            'company_id' => ['Πελάτης (κωδικός)', 'number'],
            'deal_id'   => ['Ευκαιρία (κωδικός)', 'number'],
        ],
        'invoice'  => [
            'total'     => ['Σύνολο', 'number'],
            'subtotal'  => ['Καθαρό ποσό', 'number'],
            'amount_paid' => ['Πληρωμένο ποσό', 'number'],
            'status'    => ['Κατάσταση', 'text'],
            'number'    => ['Αριθμός', 'text'],
            'company_id' => ['Πελάτης (κωδικός)', 'number'],
            'deal_id'   => ['Ευκαιρία (κωδικός)', 'number'],
        ],
    ];

    public const OPERATORS = [
        'eq'        => 'ισούται με',
        'neq'       => 'διαφέρει από',
        'gt'        => 'μεγαλύτερο από',
        'gte'       => 'μεγαλύτερο ή ίσο',
        'lt'        => 'μικρότερο από',
        'lte'       => 'μικρότερο ή ίσο',
        'contains'  => 'περιέχει',
        'empty'     => 'είναι κενό',
        'not_empty' => 'δεν είναι κενό',
        'changed'   => 'άλλαξε',
    ];

    public const ACTIONS = [
        'create_task'    => 'Δημιουργία δραστηριότητας',
        'assign_owner'   => 'Ανάθεση υπευθύνου',
        'add_tag'        => 'Προσθήκη ετικέτας',
        'set_field'      => 'Ενημέρωση πεδίου (οποιουδήποτε, με τύπους)',
        'php'            => 'Ενέργεια προγραμματιστή (PHP)',
        'update_field'   => 'Ενημέρωση πεδίου (απλή)',
        'update_contact' => 'Ενημέρωση συνδεδεμένης επαφής (απλή)',
        'add_note'       => 'Προσθήκη σημείωσης',
        'webhook'        => 'Αποστολή σε URL (webhook)',
        'notify'         => 'Ειδοποίηση χρηστών',
    ];

    /** Πεδία που επιτρέπεται να αλλάξει η ενέργεια update_field */
    public const UPDATABLE = [
        'contact' => ['lifecycle', 'lead_score', 'source_id', 'do_not_contact'],
        'company' => ['industry_id', 'source_id'],
        'deal'    => ['priority', 'probability', 'source_id'],
    ];

    private const TABLES = [
        'contact' => 'crm_contacts', 'company' => 'crm_companies', 'deal' => 'crm_deals',
        'activity' => 'crm_activities', 'quote' => 'crm_documents', 'invoice' => 'crm_documents', 'branch' => 'crm_branches',
    ];

    /** Σε ποιες εγγραφές μπορεί να γράψει το set_field ανά οντότητα συμβάντος: στόχος => στήλη σύνδεσης */
    public const SET_TARGETS = [
        'contact'  => ['self' => null, 'company' => 'company_id'],
        'company'  => ['self' => null],
        'deal'     => ['self' => null, 'company' => 'company_id', 'contact' => 'contact_id', 'branch' => 'branch_id'],
        'branch'   => ['self' => null, 'company' => 'company_id', 'contact' => 'contact_id'],
        'activity' => ['company' => 'company_id', 'contact' => 'contact_id', 'deal' => 'deal_id', 'branch' => 'branch_id'],
        'quote'    => ['company' => 'company_id', 'contact' => 'contact_id', 'deal' => 'deal_id'],
        'invoice'  => ['company' => 'company_id', 'contact' => 'contact_id', 'deal' => 'deal_id'],
    ];

    /** Μεταβλητές {…} ανά οντότητα συμβάντος, για τη λίστα του builder */
    public const VARS = [
        'contact' => [
            'name' => 'Ονοματεπώνυμο', 'first_name' => 'Όνομα', 'last_name' => 'Επώνυμο', 'job_title' => 'Θέση',
            'email' => 'Email', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό', 'address' => 'Διεύθυνση', 'city' => 'Πόλη',
            'birthday' => 'Γενέθλια', 'lifecycle' => 'Κύκλος ζωής', 'lead_score' => 'Lead score', 'company_name' => 'Πελάτης',
            'company_id' => 'Κωδικός πελάτη', 'owner_name' => 'Υπεύθυνος', 'tags_list' => 'Ετικέτες', 'notes' => 'Σημειώσεις',
            'created_at' => 'Ημ. δημιουργίας',
        ],
        'company' => [
            'name' => 'Επωνυμία', 'trade_name' => 'Διακριτικός τίτλος', 'vat_number' => 'ΑΦΜ', 'tax_office' => 'ΔΟΥ',
            'gemi_number' => 'Αρ. ΓΕΜΗ', 'legal_form' => 'Νομική μορφή', 'kad_code' => 'ΚΑΔ', 'kad_descr' => 'Περιγραφή ΚΑΔ',
            'email' => 'Email', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό', 'website' => 'Website', 'address' => 'Διεύθυνση',
            'city' => 'Πόλη', 'postal_code' => 'ΤΚ', 'country' => 'Χώρα', 'industry' => 'Κλάδος', 'source' => 'Πηγή',
            'employees' => 'Εργαζόμενοι', 'annual_revenue' => 'Ετήσιος τζίρος', 'owner_name' => 'Υπεύθυνος',
            'owner_email' => 'Email υπευθύνου', 'tags_list' => 'Ετικέτες', 'description' => 'Περιγραφή', 'created_at' => 'Ημ. δημιουργίας',
        ],
        'branch' => [
            'name' => 'Ονομασία', 'trade_name' => 'Διακριτικός τίτλος', 'code' => 'Κωδικός', 'company_name' => 'Πελάτης',
            'address' => 'Διεύθυνση', 'city' => 'Πόλη', 'postal_code' => 'ΤΚ', 'region' => 'Περιοχή', 'country' => 'Χώρα',
            'phone' => 'Τηλέφωνο', 'email' => 'Email', 'opening_hours' => 'Ωράριο', 'notes' => 'Σημειώσεις',
            'company_id' => 'Κωδικός πελάτη', 'created_at' => 'Ημ. δημιουργίας',
        ],
        'deal' => [
            'title' => 'Τίτλος', 'amount' => 'Ποσό (μορφοποιημένο)', 'currency' => 'Νόμισμα', 'probability' => 'Πιθανότητα',
            'expected_close' => 'Αναμ. κλείσιμο', 'status' => 'Κατάσταση', 'priority' => 'Προτεραιότητα',
            'pipeline_name' => 'Pipeline', 'stage_name' => 'Στάδιο', 'company_name' => 'Πελάτης', 'contact_name' => 'Επαφή',
            'contact_email' => 'Email επαφής', 'owner_name' => 'Υπεύθυνος', 'owner_email' => 'Email υπευθύνου',
            'lost_note' => 'Σημείωση απώλειας', 'description' => 'Περιγραφή', 'tags_list' => 'Ετικέτες',
            'company_id' => 'Κωδικός πελάτη', 'contact_id' => 'Κωδικός επαφής', 'created_at' => 'Ημ. δημιουργίας', 'closed_at' => 'Ημ. κλεισίματος',
        ],
        'activity' => [
            'subject' => 'Θέμα', 'body' => 'Κείμενο', 'type' => 'Τύπος', 'priority' => 'Προτεραιότητα', 'due_at' => 'Προθεσμία',
            'done_at' => 'Ολοκληρώθηκε', 'location' => 'Τοποθεσία', 'company_id' => 'Κωδικός πελάτη', 'contact_id' => 'Κωδικός επαφής',
            'deal_id' => 'Κωδικός ευκαιρίας', 'assigned_to' => 'Ανατέθηκε σε (κωδικός)',
        ],
        'quote' => [
            'number' => 'Αριθμός', 'title' => 'Τίτλος', 'status' => 'Κατάσταση', 'subtotal' => 'Καθαρό ποσό', 'vat_total' => 'ΦΠΑ',
            'total' => 'Σύνολο', 'currency' => 'Νόμισμα', 'issue_date' => 'Ημ. έκδοσης', 'valid_until' => 'Ισχύει έως',
            'company_name' => 'Πελάτης', 'company_email' => 'Email πελάτη', 'contact_name' => 'Επαφή', 'contact_email' => 'Email επαφής',
            'owner_name' => 'Υπεύθυνος', 'items_count' => 'Πλήθος γραμμών',
        ],
        'invoice' => [
            'number' => 'Αριθμός', 'title' => 'Τίτλος', 'status' => 'Κατάσταση', 'subtotal' => 'Καθαρό ποσό', 'vat_total' => 'ΦΠΑ',
            'total' => 'Σύνολο', 'amount_paid' => 'Πληρωμένο', 'currency' => 'Νόμισμα', 'issue_date' => 'Ημ. έκδοσης',
            'due_date' => 'Ημ. λήξης', 'company_name' => 'Πελάτης', 'company_email' => 'Email πελάτη', 'contact_name' => 'Επαφή',
            'contact_email' => 'Email επαφής', 'owner_name' => 'Υπεύθυνος', 'items_count' => 'Πλήθος γραμμών',
        ],
    ];

    /** Οργανωμένες ομάδες μεταβλητών για τον builder: [[label, icon, [[key, label], …]], …] */
    public static function varGroups(string $entity): array
    {
        $labels = ['contact' => 'Επαφή', 'company' => 'Πελάτης', 'branch' => 'Υποκατάστημα', 'deal' => 'Ευκαιρία', 'activity' => 'Δραστηριότητα', 'quote' => 'Προσφορά', 'invoice' => 'Τιμολόγιο'];
        $pairs = static fn (array $m) => array_map(static fn ($k, $v) => [$k, $v], array_keys($m), array_values($m));
        $groups = [[$labels[$entity] ?? $entity, 'note', $pairs(['id' => 'Κωδικός εγγραφής'] + (self::VARS[$entity] ?? []))]];
        if (isset(CustomFields::ENTITIES[$entity])) {
            $cf = [];
            foreach (CustomFields::fields($entity) as $f) {
                $cf['cf.' . $f['field_key']] = $f['label'];
            }
            if ($cf) {
                $groups[] = ['Δικά σας πεδία', 'star', $pairs($cf)];
            }
        }
        $groups[] = ['Γενικά', 'clock', $pairs([
            'today' => 'Σήμερα (31/12/2026)', 'today_iso' => 'Σήμερα (2026-12-31, για τύπους)', 'now' => 'Τώρα (ημ. και ώρα)',
            'user.name' => 'Χρήστης που προκάλεσε το συμβάν', 'user.email' => 'Email χρήστη', 'org.name' => 'Οργανισμός',
        ])];
        $php = [];
        foreach (Registry::all() as $key => $act) {
            if (in_array($entity, $act->entities(), true)) {
                foreach (Context::outputs($act) as $k => $l) {
                    $php['php.' . $k] = $l . ' (από «' . $act->label() . '»)';
                }
            }
        }
        if ($php) {
            $groups[] = ['Από ενέργεια PHP (μετά την εκτέλεσή της)', 'code', $pairs($php)];
        }
        return $groups;
    }

    /** Κανόνες που εκτελούνται τώρα: ένας κανόνας δεν ξαναπυροδοτεί τον εαυτό του */
    private static array $running = [];

    /** Πεδία συνθηκών: ενσωματωμένα + «δικά σας» (cf.<key>) */
    public static function fields(string $entity): array
    {
        $out = self::FIELDS[$entity] ?? [];
        if (isset(CustomFields::ENTITIES[$entity])) {
            foreach (CustomFields::fields($entity) as $f) {
                $type = match ($f['type']) {
                    'number' => 'number', 'checkbox' => 'bool', 'select', 'multiselect' => 'cf:' . $entity . '.' . $f['field_key'], default => 'text',
                };
                $out['cf.' . $f['field_key']] = [$f['label'] . ' ★', $type];
            }
        }
        return $out;
    }

    /** Δεδομένα συμβάντος + δικά σας πεδία + γενικές μεταβλητές */
    public static function enrich(string $entityType, int $entityId, array $data): array
    {
        if (isset(CustomFields::ENTITIES[$entityType]) && $entityId) {
            foreach (CustomFields::values($entityType, $entityId) as $k => $v) {
                $data['cf.' . $k] ??= $v;
            }
        }
        if (!isset($data['name']) && isset($data['first_name'])) {
            $data['name'] = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        }
        $data['id'] ??= $entityId;
        if (isset($data['tags']) && is_array($data['tags'])) {
            $data['tags_list'] = implode(', ', $data['tags']);
        }
        if (isset($data['custom']) && is_array($data['custom'])) {
            foreach ($data['custom'] as $k => $v) {
                $data['cf.' . $k] ??= $v;
            }
        }
        $data['today'] = date('d/m/Y');
        $data['today_iso'] = date('Y-m-d');
        $data['now'] = date('d/m/Y H:i');
        $data['user.name'] = (string) (Auth::user()['name'] ?? '');
        $data['user.email'] = (string) (Auth::user()['email'] ?? '');
        $data['org.name'] = (string) (Tenant::current()['name'] ?? '');
        return $data;
    }

    public static function handle(string $event, string $entityType, int $entityId, array $data, array $changes): void
    {
        $tid = Tenant::id();
        $rules = db()->all(
            'SELECT * FROM crm_automations WHERE tenant_id = ? AND trigger_event = ? AND active = 1 ORDER BY id',
            [$tid, $event]
        );
        foreach ($rules as $rule) {
            if (in_array((int) $rule['id'], self::$running, true)) {
                continue;
            }
            self::$running[] = (int) $rule['id'];
            try {
                self::run($rule, $event, $entityType, $entityId, $data, $changes);
            } finally {
                array_pop(self::$running);
            }
        }
    }

    /** Εκτέλεση ενός κανόνα (χρησιμοποιείται και από το "Δοκιμή") */
    public static function run(array $rule, string $event, string $entityType, int $entityId, array $data, array $changes = [], bool $dryRun = false): array
    {
        $conditions = is_array($rule['conditions']) ? $rule['conditions'] : (json_decode((string) $rule['conditions'], true) ?: []);
        $actions = is_array($rule['actions']) ? $rule['actions'] : (json_decode((string) $rule['actions'], true) ?: []);
        $data = self::enrich($entityType, $entityId, $data);
        $fields = self::fields($entityType);

        foreach ($conditions as $c) {
            if (!self::matches($c, $data, $changes)) {
                $msg = 'Δεν ισχύει: ' . ($fields[$c['field'] ?? ''][0] ?? ($c['field'] ?? '?')) . ' ' . (self::OPERATORS[$c['op'] ?? ''] ?? '') . ' ' . ($c['value'] ?? '');
                if (!$dryRun) {
                    self::log($rule, $event, $entityType, $entityId, 'skipped', $msg);
                }
                return ['status' => 'skipped', 'messages' => [$msg]];
            }
        }

        $messages = [];
        $status = 'success';
        foreach ($actions as $a) {
            try {
                $messages[] = $dryRun ? self::preview($a, $entityType, $data) : self::execute($rule, $a, $entityType, $entityId, $data, $event, $changes);
            } catch (Throwable $e) {
                $status = 'failed';
                $messages[] = 'Σφάλμα: ' . $e->getMessage();
            }
        }

        if (!$dryRun) {
            db()->query('UPDATE crm_automations SET run_count = run_count + 1, last_run_at = ? WHERE id = ?', [now(), $rule['id']]);
            self::log($rule, $event, $entityType, $entityId, $status, implode(' · ', $messages));
        }
        return ['status' => $status, 'messages' => $messages];
    }

    public static function matches(array $c, array $data, array $changes): bool
    {
        $field = (string) ($c['field'] ?? '');
        $op = (string) ($c['op'] ?? 'eq');
        $expected = (string) ($c['value'] ?? '');
        $actual = $data[$field] ?? null;
        $actualS = (string) ($actual ?? '');

        return match ($op) {
            'eq'        => mb_strtolower($actualS) === mb_strtolower($expected),
            'neq'       => mb_strtolower($actualS) !== mb_strtolower($expected),
            'gt'        => is_numeric($actualS) && (float) $actualS > (float) $expected,
            'gte'       => is_numeric($actualS) && (float) $actualS >= (float) $expected,
            'lt'        => is_numeric($actualS) && (float) $actualS < (float) $expected,
            'lte'       => is_numeric($actualS) && (float) $actualS <= (float) $expected,
            'contains'  => $expected !== '' && mb_stripos($actualS, $expected) !== false,
            'empty'     => $actualS === '',
            'not_empty' => $actualS !== '',
            'changed'   => array_key_exists($field, $changes),
            default     => false,
        };
    }

    /** Τι θα γινόταν (για «Δοκιμή»), χωρίς αλλαγές */
    private static function preview(array $a, string $entityType, array $data): string
    {
        $type = (string) ($a['type'] ?? '');
        if ($type === 'set_field') {
            [$target, $tid] = self::target($a, $entityType, 0, $data);
            $label = FieldWriter::targets($target)[$a['field'] ?? '']['label'] ?? ($a['field'] ?? '?');
            try {
                $v = FieldWriter::preview($target, (string) $a['field'], Formula::value((string) ($a['value'] ?? ''), $data));
                return 'Θα γίνει: ' . (FieldWriter::ENTITY_LABELS[$target] ?? $target) . ' → ' . $label . ' = «' . mb_substr($v, 0, 80) . '»' . ($tid === null ? ' (χωρίς συνδεδεμένη εγγραφή)' : '');
            } catch (Throwable $e) {
                return 'Σφάλμα: ' . $label . ': ' . $e->getMessage();
            }
        }
        if ($type === 'php') {
            $act = Registry::get((string) ($a['key'] ?? ''));
            return 'Θα εκτελεστεί: ' . ($act ? $act->label() : 'άγνωστη ενέργεια PHP');
        }
        return 'Θα εκτελεστεί: ' . (self::ACTIONS[$type] ?? '?');
    }

    /** [οντότητα στόχου, id] για set_field */
    private static function target(array $a, string $entityType, int $entityId, array $data): array
    {
        $target = (string) ($a['target'] ?? 'self');
        $map = self::SET_TARGETS[$entityType] ?? [];
        if (!array_key_exists($target, $map)) {
            throw new \RuntimeException('Μη επιτρεπτός στόχος.');
        }
        if ($target === 'self') {
            return [$entityType, $entityId ?: (int) ($data['id'] ?? 0)];
        }
        $id = (int) ($data[$map[$target]] ?? 0);
        return [$target, $id ?: null];
    }

    /** Γράφει πεδίο και ενημερώνει τους αυτοματισμούς της εγγραφής (με όριο βάθους) */
    private static function writeField(string $entity, int $id, string $field, string $value): array
    {
        $r = FieldWriter::write($entity, $id, $field, $value);
        if ($r['changed'] && in_array($entity, ['company', 'contact', 'deal', 'branch'], true)) {
            $row = FieldWriter::row($entity, $id) ?? [];
            Events::emit("{$entity}.updated", $entity, $id, $row, [$field => ['from' => $r['from'], 'to' => $r['to']]]);
        }
        return $r;
    }

    private static function execute(array $rule, array $a, string $entityType, int $entityId, array &$data, string $event = '', array $changes = []): string
    {
        $tid = Tenant::id();
        $type = (string) ($a['type'] ?? '');

        switch ($type) {
            case 'set_field':
                [$target, $id] = self::target($a, $entityType, $entityId, $data);
                if (!$id) {
                    return 'Παραλείφθηκε: δεν υπάρχει συνδεδεμένος/η ' . mb_strtolower(FieldWriter::ENTITY_LABELS[$target] ?? $target);
                }
                $value = Formula::value((string) ($a['value'] ?? ''), $data);
                $r = self::writeField($target, $id, (string) $a['field'], $value);
                if ($target === $entityType && $id === $entityId) {
                    $data[(string) $a['field']] = (string) $r['to'];
                }
                return ($r['changed'] ? '' : 'Χωρίς αλλαγή: ') . $r['label'] . ' = «' . mb_substr((string) $r['to'], 0, 80) . '»';

            case 'php':
                $act = Registry::get((string) ($a['key'] ?? ''));
                if (!$act) {
                    throw new \RuntimeException('Η ενέργεια PHP δεν υπάρχει πια στον κώδικα.');
                }
                if (!in_array($entityType, $act->entities(), true)) {
                    throw new \RuntimeException('Η ενέργεια PHP δεν υποστηρίζει αυτό το είδος εγγραφής.');
                }
                $row = FieldWriter::row($entityType, $entityId) ?? throw new \RuntimeException('Η εγγραφή δεν βρέθηκε.');
                Context::push('automation', (string) $rule['name'], $event, $changes);
                try {
                    $res = $act->run($row, $entityType, Formula::value((string) ($a['input'] ?? ''), $data));
                } finally {
                    Context::pop();
                }
                if (($res['ok'] ?? true) === false) {
                    throw new \RuntimeException((string) ($res['message'] ?? 'Η ενέργεια απέτυχε.'));
                }
                $out = [(string) ($res['message'] ?? 'Ολοκληρώθηκε')];
                foreach ((array) ($res['values'] ?? []) as $k => $v) {
                    if (is_scalar($v) || $v === null) {
                        $data['php.' . $k] = (string) $v;
                    }
                }
                foreach ((array) ($a['map'] ?? []) as $outKey => $dest) {
                    if (!array_key_exists('php.' . $outKey, $data) || !str_contains((string) $dest, '|')) {
                        continue;
                    }
                    [$tgt, $field] = explode('|', (string) $dest, 2);
                    [$ent, $id] = self::target(['target' => $tgt], $entityType, $entityId, $data);
                    if ($id) {
                        $r = self::writeField($ent, $id, $field, $data['php.' . $outKey]);
                        $out[] = $r['label'] . ' = «' . mb_substr((string) $r['to'], 0, 60) . '»';
                    }
                }
                return implode(' · ', $out);

            case 'create_task':
                $days = (int) ($a['days'] ?? 1);
                $due = date('Y-m-d', strtotime(($days >= 0 ? '+' : '') . $days . ' days')) . ' ' . (preg_match('/^\d{2}:\d{2}$/', (string) ($a['time'] ?? '')) ? $a['time'] : '10:00') . ':00';
                $assign = self::resolveUser((string) ($a['assign'] ?? 'owner'), $data);
                $links = self::links($entityType, $entityId, $data);
                $actType = array_key_exists((string) ($a['activity_type'] ?? ''), activity_types()) ? $a['activity_type'] : 'task';
                $id = db()->insert('crm_activities', [
                    'tenant_id'     => $tid,
                    'type'          => $actType,
                    'subject'       => mb_substr(self::template((string) ($a['subject'] ?? 'Εργασία'), $data), 0, 190),
                    'body'          => isset($a['body']) ? self::template((string) $a['body'], $data) : null,
                    'contact_id'    => $links['contact_id'],
                    'company_id'    => $links['company_id'],
                    'deal_id'       => $links['deal_id'],
                    'due_at'        => $due,
                    'priority'      => in_array($a['priority'] ?? '', ['low', 'normal', 'high'], true) ? $a['priority'] : 'normal',
                    'assigned_to'   => $assign,
                    'created_by'    => Auth::id(),
                    'automation_id' => $rule['id'],
                    'created_at'    => now(),
                ]);
                if ($assign && $actType !== 'note') {
                    \App\Notifications\Sources::activityAssigned((int) $assign, (int) $id, ['type' => $actType, 'subject' => self::template((string) ($a['subject'] ?? 'Εργασία'), $data), 'due_at' => $due, 'priority' => $a['priority'] ?? 'normal']);
                }
                return "Δημιουργήθηκε δραστηριότητα #{$id}";

            case 'assign_owner':
                $table = self::table($entityType, ['contact', 'company', 'deal']);
                $userId = ($a['mode'] ?? 'user') === 'round_robin'
                    ? self::roundRobin((int) ($a['team_id'] ?? 0), (int) $rule['id'])
                    : (int) ($a['user_id'] ?? 0);
                if (!$userId || !\App\Core\Tenant::isMember($userId, (int) $tid)) {
                    return 'Παραλείφθηκε: μη έγκυρος χρήστης';
                }
                db()->update($table, ['owner_id' => $userId], 'id = ? AND tenant_id = ?', [$entityId, $tid]);
                return "Ανάθεση στον χρήστη #{$userId}";

            case 'add_tag':
                if (!in_array($entityType, ['contact', 'company', 'deal'], true) || trim((string) ($a['tag'] ?? '')) === '') {
                    return 'Παραλείφθηκε';
                }
                Tags::attach($entityType, $entityId, (string) $a['tag']);
                return "Ετικέτα «{$a['tag']}»";

            case 'update_field':
                $field = (string) ($a['field'] ?? '');
                if (!in_array($field, self::UPDATABLE[$entityType] ?? [], true)) {
                    return 'Παραλείφθηκε: μη επιτρεπτό πεδίο';
                }
                db()->update(self::table($entityType, ['contact', 'company', 'deal']), [$field => self::cast($field, $a['value'] ?? null)], 'id = ? AND tenant_id = ?', [$entityId, $tid]);
                return "Πεδίο {$field} = " . ($a['value'] ?? '');

            case 'update_contact':
                $field = (string) ($a['field'] ?? '');
                $contactId = $entityType === 'contact' ? $entityId : (int) ($data['contact_id'] ?? 0);
                if (!$contactId || !in_array($field, self::UPDATABLE['contact'], true)) {
                    return 'Παραλείφθηκε: χωρίς επαφή';
                }
                db()->update('crm_contacts', [$field => self::cast($field, $a['value'] ?? null)], 'id = ? AND tenant_id = ?', [$contactId, $tid]);
                return "Επαφή #{$contactId}: {$field} = " . ($a['value'] ?? '');

            case 'add_note':
                $links = self::links($entityType, $entityId, $data);
                db()->insert('crm_activities', [
                    'tenant_id'     => $tid,
                    'type'          => 'note',
                    'subject'       => mb_substr(self::template((string) ($a['subject'] ?? 'Σημείωση αυτοματισμού'), $data), 0, 190),
                    'body'          => self::template((string) ($a['body'] ?? ''), $data),
                    'contact_id'    => $links['contact_id'],
                    'company_id'    => $links['company_id'],
                    'deal_id'       => $links['deal_id'],
                    'done_at'       => now(),
                    'created_by'    => Auth::id(),
                    'automation_id' => $rule['id'],
                    'created_at'    => now(),
                ]);
                return 'Προστέθηκε σημείωση';

            case 'notify':
                $users = [];
                foreach ((array) ($a['to'] ?? []) as $who) {
                    $who = (string) $who;
                    if (str_starts_with($who, 'team:')) {
                        $users = array_merge($users, array_map('intval', array_column(db()->all('SELECT m.user_id FROM crm_team_members m JOIN crm_teams t ON t.id = m.team_id WHERE t.id = ? AND t.tenant_id = ?', [(int) substr($who, 5), $tid]), 'user_id')));
                    } elseif ($who === 'all') {
                        $users = array_merge($users, array_map('intval', array_column(tenant_members(), 'id')));
                    } elseif (($u = self::resolveUser($who, $data)) !== null) {
                        $users[] = $u;
                    }
                }
                $users = array_values(array_unique(array_filter($users)));
                if (!$users) {
                    return 'Παραλείφθηκε: κανένας παραλήπτης';
                }
                $n = \App\Notifications\Notifier::asSystem(static fn () => \App\Notifications\Notifier::send($users, 'automations', 'automation', [
                    'title' => mb_substr(self::template((string) ($a['title'] ?? ''), $data), 0, 200) ?: (string) $rule['name'],
                    'body'  => mb_substr(self::template((string) ($a['body'] ?? ''), $data), 0, 600),
                    'url'   => \App\Notifications\Notifier::entityUrl($entityType, $entityId),
                    'icon'  => 'zap',
                    'entity_type' => $entityType,
                    'entity_id'   => $entityId,
                    'priority'    => ($a['priority'] ?? '') === 'high' ? 1 : 0,
                ]));
                return 'Ειδοποιήθηκαν ' . $n . ' χρήστες';

            case 'webhook':
                $url = (string) ($a['url'] ?? '');
                $res = Webhooks::post($url, [
                    'automation' => $rule['name'],
                    'entity_type' => $entityType,
                    'entity_id'  => $entityId,
                    'data'       => $data,
                ]);
                return 'Webhook → HTTP ' . ($res['status'] ?: 'σφάλμα');
        }
        return 'Άγνωστη ενέργεια';
    }

    /** {title}, {name}, {amount}, {stage}, {company}, ... */
    public static function template(string $text, array $data): string
    {
        return (string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}|\{([\w.]+)\}/u', static function ($m) use ($data) {
            $k = ($m[1] ?? '') !== '' ? $m[1] : $m[2];
            if ($k === 'name' && !isset($data['name'])) {
                return trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')) ?: ($data['title'] ?? '');
            }
            if ($k === 'amount' && isset($data['amount'])) {
                return money($data['amount'], $data['currency'] ?? null);
            }
            $v = $data[$k] ?? '';
            return is_scalar($v) ? (string) $v : '';
        }, $text);
    }

    private static function resolveUser(string $who, array $data): ?int
    {
        if ($who === 'owner') {
            return isset($data['owner_id']) ? (int) $data['owner_id'] : (isset($data['assigned_to']) ? (int) $data['assigned_to'] : Auth::id());
        }
        if ($who === 'creator') {
            return Auth::id();
        }
        if (str_starts_with($who, 'user:')) {
            $id = (int) substr($who, 5);
            return Tenant::isMember($id, (int) Tenant::id()) ? $id : null;
        }
        return null;
    }

    private static function roundRobin(int $teamId, int $ruleId): ?int
    {
        $tid = (int) Tenant::id();
        $members = $teamId
            ? array_map('intval', array_column(db()->all('SELECT m.user_id FROM crm_team_members m JOIN crm_teams t ON t.id = m.team_id WHERE t.id = ? AND t.tenant_id = ? ORDER BY m.user_id', [$teamId, $tid]), 'user_id'))
            : array_map('intval', array_column(tenant_members(), 'id'));
        if (!$members) {
            return null;
        }
        $key = 'rr_' . $ruleId;
        $last = (int) Tenant::setting($key, '0');
        $next = $members[0];
        foreach ($members as $m) {
            if ($m > $last) {
                $next = $m;
                break;
            }
        }
        Tenant::setSetting($key, (string) $next);
        return $next;
    }

    private static function links(string $entityType, int $entityId, array $data): array
    {
        return [
            'contact_id' => $entityType === 'contact' ? $entityId : (isset($data['contact_id']) ? (int) $data['contact_id'] ?: null : null),
            'company_id' => $entityType === 'company' ? $entityId : (isset($data['company_id']) ? (int) $data['company_id'] ?: null : null),
            'deal_id'    => $entityType === 'deal' ? $entityId : (isset($data['deal_id']) ? (int) $data['deal_id'] ?: null : null),
        ];
    }

    private static function table(string $entityType, array $allowed): string
    {
        if (!in_array($entityType, $allowed, true)) {
            throw new \RuntimeException('Η ενέργεια δεν υποστηρίζεται για αυτή την οντότητα');
        }
        return self::TABLES[$entityType];
    }

    private static function cast(string $field, mixed $value): mixed
    {
        if (in_array($field, ['lead_score', 'probability', 'source_id', 'industry_id', 'do_not_contact'], true)) {
            return $value === '' || $value === null ? null : (int) $value;
        }
        if ($field === 'lifecycle' && !array_key_exists((string) $value, lifecycle_options())) {
            throw new \RuntimeException('Μη έγκυρος κύκλος ζωής');
        }
        if ($field === 'priority' && !in_array($value, ['low', 'normal', 'high'], true)) {
            throw new \RuntimeException('Μη έγκυρη προτεραιότητα');
        }
        return $value;
    }

    private static function log(array $rule, string $event, string $entityType, int $entityId, string $status, string $message): void
    {
        db()->insert('crm_automation_logs', [
            'tenant_id'     => Tenant::id(),
            'automation_id' => $rule['id'],
            'event'         => $event,
            'entity_type'   => $entityType,
            'entity_id'     => $entityId,
            'status'        => $status,
            'message'       => mb_substr($message, 0, 500),
            'created_at'    => now(),
        ]);
        if ($status === 'failed') {
            Audit::log('crm.automation_failed', "Αποτυχία αυτοματισμού «{$rule['name']}»", 'automation', $rule['id'], ['message' => $message]);
        }
    }
}
