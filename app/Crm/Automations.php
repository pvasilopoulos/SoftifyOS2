<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Tenant;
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
            'lifecycle'  => ['Κύκλος ζωής', 'lifecycle'],
            'source_id'  => ['Πηγή', 'list:source'],
            'owner_id'   => ['Υπεύθυνος', 'user'],
            'lead_score' => ['Lead score', 'number'],
            'city'       => ['Πόλη', 'text'],
            'email'      => ['Email', 'text'],
            'job_title'  => ['Θέση', 'text'],
        ],
        'company'  => [
            'industry_id' => ['Κλάδος', 'list:industry'],
            'source_id'   => ['Πηγή', 'list:source'],
            'owner_id'    => ['Υπεύθυνος', 'user'],
            'city'        => ['Πόλη', 'text'],
            'employees'   => ['Εργαζόμενοι', 'number'],
        ],
        'deal'     => [
            'amount'      => ['Ποσό', 'number'],
            'pipeline_id' => ['Pipeline', 'pipeline'],
            'stage_id'    => ['Στάδιο', 'stage'],
            'owner_id'    => ['Υπεύθυνος', 'user'],
            'priority'    => ['Προτεραιότητα', 'priority'],
            'source_id'   => ['Πηγή', 'list:source'],
            'title'       => ['Τίτλος', 'text'],
        ],
        'activity' => [
            'type'        => ['Τύπος', 'activity_type'],
            'priority'    => ['Προτεραιότητα', 'priority'],
            'assigned_to' => ['Ανατέθηκε σε', 'user'],
        ],
        'quote'    => [
            'total'  => ['Σύνολο', 'number'],
            'status' => ['Κατάσταση', 'text'],
        ],
        'invoice'  => [
            'total'  => ['Σύνολο', 'number'],
            'status' => ['Κατάσταση', 'text'],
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
        'update_field'   => 'Ενημέρωση πεδίου',
        'update_contact' => 'Ενημέρωση συνδεδεμένης επαφής',
        'add_note'       => 'Προσθήκη σημείωσης',
        'webhook'        => 'Αποστολή σε URL (webhook)',
    ];

    /** Πεδία που επιτρέπεται να αλλάξει η ενέργεια update_field */
    public const UPDATABLE = [
        'contact' => ['lifecycle', 'lead_score', 'source_id', 'do_not_contact'],
        'company' => ['industry_id', 'source_id'],
        'deal'    => ['priority', 'probability', 'source_id'],
    ];

    private const TABLES = [
        'contact' => 'crm_contacts', 'company' => 'crm_companies', 'deal' => 'crm_deals',
        'activity' => 'crm_activities', 'quote' => 'crm_documents', 'invoice' => 'crm_documents',
    ];

    public static function handle(string $event, string $entityType, int $entityId, array $data, array $changes): void
    {
        $tid = Tenant::id();
        $rules = db()->all(
            'SELECT * FROM crm_automations WHERE tenant_id = ? AND trigger_event = ? AND active = 1 ORDER BY id',
            [$tid, $event]
        );
        foreach ($rules as $rule) {
            self::run($rule, $event, $entityType, $entityId, $data, $changes);
        }
    }

    /** Εκτέλεση ενός κανόνα (χρησιμοποιείται και από το "Δοκιμή") */
    public static function run(array $rule, string $event, string $entityType, int $entityId, array $data, array $changes = [], bool $dryRun = false): array
    {
        $conditions = is_array($rule['conditions']) ? $rule['conditions'] : (json_decode((string) $rule['conditions'], true) ?: []);
        $actions = is_array($rule['actions']) ? $rule['actions'] : (json_decode((string) $rule['actions'], true) ?: []);

        foreach ($conditions as $c) {
            if (!self::matches($c, $data, $changes)) {
                $msg = 'Δεν ισχύει: ' . (self::FIELDS[$entityType][$c['field'] ?? '']['0'] ?? ($c['field'] ?? '?')) . ' ' . (self::OPERATORS[$c['op'] ?? ''] ?? '') . ' ' . ($c['value'] ?? '');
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
                $messages[] = $dryRun ? 'Θα εκτελεστεί: ' . (self::ACTIONS[$a['type'] ?? ''] ?? '?') : self::execute($rule, $a, $entityType, $entityId, $data);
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

    private static function execute(array $rule, array $a, string $entityType, int $entityId, array $data): string
    {
        $tid = Tenant::id();
        $type = (string) ($a['type'] ?? '');

        switch ($type) {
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
        return (string) preg_replace_callback('/\{(\w+)\}/u', static function ($m) use ($data) {
            $k = $m[1];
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
