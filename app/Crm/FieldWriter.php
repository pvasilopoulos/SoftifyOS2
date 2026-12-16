<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;
use RuntimeException;

/**
 * Εγγραφή τιμής σε οποιοδήποτε επιτρεπτό πεδίο εγγραφής (ενσωματωμένο ή «δικό σας»),
 * με έλεγχο τύπου. Το χρησιμοποιούν οι αυτοματισμοί, τα κουμπιά ενεργειών και οι ενέργειες PHP.
 *
 * Κλειδιά: στήλη (π.χ. «city», «owner_id») ή «cf.<field_key>» για τα δικά σας πεδία.
 */
final class FieldWriter
{
    public const TABLES = ['company' => 'crm_companies', 'contact' => 'crm_contacts', 'deal' => 'crm_deals', 'branch' => 'crm_branches'];

    public const ENTITY_LABELS = ['company' => 'Πελάτης', 'contact' => 'Επαφή', 'deal' => 'Ευκαιρία', 'branch' => 'Υποκατάστημα'];

    /** στήλη => [ετικέτα, τύπος] — μόνο όσα έχει νόημα να αλλάζουν αυτόματα */
    private const BUILTIN = [
        'company' => [
            'name' => ['Επωνυμία', 'text!'], 'trade_name' => ['Διακριτικός τίτλος', 'text'], 'email' => ['Email', 'email'],
            'phone' => ['Τηλέφωνο', 'phone'], 'mobile' => ['Κινητό', 'phone'], 'website' => ['Website', 'url'],
            'address' => ['Διεύθυνση', 'text'], 'city' => ['Πόλη', 'text'], 'postal_code' => ['ΤΚ', 'text'], 'country' => ['Χώρα', 'text'],
            'employees' => ['Εργαζόμενοι', 'int'], 'annual_revenue' => ['Ετήσιος τζίρος', 'money'], 'description' => ['Περιγραφή', 'textarea'],
            'industry_id' => ['Κλάδος', 'list:industry'], 'source_id' => ['Πηγή', 'list:source'], 'owner_id' => ['Υπεύθυνος', 'user'],
        ],
        'contact' => [
            'first_name' => ['Όνομα', 'text!'], 'last_name' => ['Επώνυμο', 'text'], 'job_title' => ['Θέση', 'text'],
            'email' => ['Email', 'email'], 'phone' => ['Τηλέφωνο', 'phone'], 'mobile' => ['Κινητό', 'phone'],
            'address' => ['Διεύθυνση', 'text'], 'city' => ['Πόλη', 'text'], 'birthday' => ['Γενέθλια', 'date'],
            'lifecycle' => ['Κύκλος ζωής', 'lifecycle'], 'lead_score' => ['Lead score', 'int'], 'source_id' => ['Πηγή', 'list:source'],
            'owner_id' => ['Υπεύθυνος', 'user'], 'do_not_contact' => ['Να μην γίνεται επικοινωνία', 'bool'], 'notes' => ['Σημειώσεις', 'textarea'],
        ],
        'deal' => [
            'title' => ['Τίτλος', 'text!'], 'amount' => ['Ποσό', 'money'], 'probability' => ['Πιθανότητα (%)', 'percent'],
            'expected_close' => ['Αναμ. κλείσιμο', 'date'], 'priority' => ['Προτεραιότητα', 'priority'], 'source_id' => ['Πηγή', 'list:source'],
            'owner_id' => ['Υπεύθυνος', 'user'], 'description' => ['Περιγραφή', 'textarea'],
        ],
        'branch' => [
            'name' => ['Ονομασία', 'text!'], 'trade_name' => ['Διακριτικός τίτλος', 'text'], 'code' => ['Κωδικός', 'text'],
            'address' => ['Διεύθυνση', 'text'], 'city' => ['Πόλη', 'text'], 'postal_code' => ['ΤΚ', 'text'],
            'phone' => ['Τηλέφωνο', 'phone'], 'email' => ['Email', 'email'], 'opening_hours' => ['Ωράριο', 'text'],
            'notes' => ['Σημειώσεις', 'textarea'], 'active' => ['Ενεργό', 'bool'],
        ],
    ];

    /**
     * Πεδία που μπορούν να γραφτούν: κλειδί => [label, type, options?]
     * @return array<string, array{label: string, type: string, options?: array}>
     */
    public static function targets(string $entity): array
    {
        $out = [];
        foreach (self::BUILTIN[$entity] ?? [] as $k => [$label, $type]) {
            $out[$k] = ['label' => $label, 'type' => rtrim($type, '!')];
        }
        if (isset(self::TABLES[$entity])) {
            foreach (CustomFields::fields($entity) as $f) {
                $out['cf.' . $f['field_key']] = ['label' => $f['label'], 'type' => 'cf:' . $f['type'], 'options' => $f['options'], 'custom' => true];
            }
        }
        return $out;
    }

    public static function supports(string $entity): bool
    {
        return isset(self::TABLES[$entity]);
    }

    /** Η εγγραφή μέσα στον οργανισμό (χωρίς έλεγχο δικαιωμάτων χρήστη: για αυτοματισμούς) */
    public static function row(string $entity, int $id): ?array
    {
        $tid = Tenant::id();
        return match ($entity) {
            'contact' => db()->first("SELECT c.*, CONCAT_WS(' ', c.first_name, c.last_name) AS name FROM crm_contacts c WHERE c.id = ? AND c.tenant_id = ? AND c.deleted_at IS NULL", [$id, $tid]),
            'company', 'deal', 'branch' => db()->first('SELECT * FROM ' . self::TABLES[$entity] . ' WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $tid]),
            'activity' => db()->first('SELECT * FROM crm_activities WHERE id = ? AND tenant_id = ?', [$id, $tid]),
            'quote', 'invoice' => db()->first('SELECT * FROM crm_documents WHERE id = ? AND tenant_id = ? AND type = ? AND deleted_at IS NULL', [$id, $tid, $entity]),
            default => null,
        };
    }

    /**
     * Γράφει την τιμή. Επιστρέφει ['label', 'from', 'to', 'changed'].
     * @throws RuntimeException με μήνυμα για τον χρήστη
     */
    public static function write(string $entity, int $id, string $key, string $raw): array
    {
        $targets = self::targets($entity);
        if (!isset($targets[$key])) {
            throw new RuntimeException('Το πεδίο «' . $key . '» δεν μπορεί να αλλάξει αυτόματα.');
        }
        $t = $targets[$key];
        $row = self::row($entity, $id) ?? throw new RuntimeException('Η εγγραφή δεν βρέθηκε.');
        $tid = Tenant::id();

        if (!empty($t['custom'])) {
            $field = null;
            foreach (CustomFields::fields($entity) as $f) {
                if ('cf.' . $f['field_key'] === $key) {
                    $field = $f;
                }
            }
            $value = self::customValue($field, $raw);
            $before = CustomFields::values($entity, $id)[$field['field_key']] ?? null;
            if ($value === '') {
                db()->delete('crm_custom_values', 'field_id = ? AND entity_id = ?', [$field['id'], $id]);
            } else {
                db()->query('INSERT INTO crm_custom_values (field_id, entity_id, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$field['id'], $id, $value]);
            }
            CustomFields::flush();
            $to = $value === '' ? null : $value;
            return ['label' => $t['label'], 'from' => $before, 'to' => $to, 'changed' => (string) $before !== (string) $to];
        }

        $required = str_ends_with(self::BUILTIN[$entity][$key][1], '!');
        $value = self::builtinValue($t['type'], $raw, $t['label']);
        if ($required && ($value === null || $value === '')) {
            throw new RuntimeException("Το πεδίο «{$t['label']}» δεν μπορεί να μείνει κενό.");
        }
        $before = $row[$key] ?? null;
        db()->update(self::TABLES[$entity], [$key => $value, 'updated_at' => now()], 'id = ? AND tenant_id = ?', [$id, $tid]);
        return ['label' => $t['label'], 'from' => $before, 'to' => $value, 'changed' => (string) $before !== (string) $value];
    }

    /** Ελέγχει/μετατρέπει χωρίς να γράψει (για «Δοκιμή») */
    public static function preview(string $entity, string $key, string $raw): string
    {
        $t = self::targets($entity)[$key] ?? throw new RuntimeException('Άγνωστο πεδίο.');
        if (!empty($t['custom'])) {
            foreach (CustomFields::fields($entity) as $f) {
                if ('cf.' . $f['field_key'] === $key) {
                    return self::customValue($f, $raw);
                }
            }
        }
        return (string) self::builtinValue($t['type'], $raw, $t['label']);
    }

    private static function builtinValue(string $type, string $raw, string $label): mixed
    {
        $v = trim($raw);
        $bad = static fn () => throw new RuntimeException("Μη έγκυρη τιμή «" . mb_substr($v, 0, 40) . "» για «{$label}».");
        if ($v === '') {
            return match ($type) {
                'bool' => 0,
                'text', 'textarea' => '',
                default => null,
            };
        }
        switch ($type) {
            case 'text':
                return mb_substr($v, 0, 190);
            case 'textarea':
                return mb_substr($raw, 0, 5000);
            case 'email':
                return filter_var($v, FILTER_VALIDATE_EMAIL) ? mb_strtolower($v) : $bad();
            case 'url':
                return preg_match('~^https?://\S+$~i', $v) ? mb_substr($v, 0, 255) : (preg_match('~^[\w.-]+\.[a-z]{2,}(/\S*)?$~i', $v) ? 'https://' . $v : $bad());
            case 'phone':
                return preg_match('/^[\d\s+().\-\/]{3,40}$/', $v) ? $v : $bad();
            case 'int':
                return is_numeric(str_replace(',', '.', $v)) ? (int) round((float) str_replace(',', '.', $v)) : $bad();
            case 'percent':
                $n = is_numeric(str_replace(',', '.', $v)) ? (int) round((float) str_replace(',', '.', $v)) : $bad();
                return max(0, min(100, $n));
            case 'money':
                return is_numeric(str_replace(',', '.', $v)) ? round((float) str_replace(',', '.', $v), 2) : $bad();
            case 'date':
                return self::date($v) ?? $bad();
            case 'bool':
                return self::bool($v) ?? $bad();
            case 'list:source':
            case 'list:industry':
                $list = substr($type, 5);
                if ($id = Lists::valid($list, $v)) {
                    return $id;
                }
                foreach (Lists::get($list) as $o) {
                    if (mb_strtolower(trim((string) $o['label'])) === mb_strtolower($v)) {
                        return (int) $o['id'];
                    }
                }
                return $bad();
            case 'user':
                foreach (tenant_members() as $m) {
                    if ((string) $m['id'] === $v || mb_strtolower((string) $m['name']) === mb_strtolower($v) || mb_strtolower((string) ($m['email'] ?? '')) === mb_strtolower($v)) {
                        return (int) $m['id'];
                    }
                }
                return $bad();
            case 'lifecycle':
                foreach (lifecycle_options() as $k => $o) {
                    if ($k === $v || mb_strtolower((string) $o[0]) === mb_strtolower($v)) {
                        return $k;
                    }
                }
                return $bad();
            case 'priority':
                $map = ['low' => 'low', 'normal' => 'normal', 'high' => 'high', 'χαμηλή' => 'low', 'κανονική' => 'normal', 'υψηλή' => 'high'];
                return $map[mb_strtolower($v)] ?? $bad();
        }
        return $v;
    }

    private static function customValue(array $f, string $raw): string
    {
        $v = trim($raw);
        if ($v === '') {
            return $f['type'] === 'checkbox' ? '0' : '';
        }
        $bad = static fn () => throw new RuntimeException("Μη έγκυρη τιμή «" . mb_substr($v, 0, 40) . "» για «{$f['label']}».");
        $match = static function (string $x) use ($f): ?string {
            foreach ($f['options'] as $o) {
                if (mb_strtolower((string) $o) === mb_strtolower(trim($x))) {
                    return (string) $o;
                }
            }
            return null;
        };
        return match ($f['type']) {
            'number'      => is_numeric(str_replace(',', '.', $v)) ? (string) (float) str_replace(',', '.', $v) : $bad(),
            'date'        => self::date($v) ?? $bad(),
            'checkbox'    => (string) (self::bool($v) ?? $bad()),
            'email'       => filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : $bad(),
            'url'         => preg_match('~^https?://\S+$~i', $v) ? $v : $bad(),
            'select'      => $match($v) ?? $bad(),
            'multiselect' => implode(',', array_map(static fn ($x) => $match($x) ?? $bad(), array_filter(array_map('trim', explode(',', $v)), 'strlen'))),
            'textarea'    => mb_substr($raw, 0, 5000),
            default       => mb_substr($v, 0, 1000),
        };
    }

    private static function date(string $v): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd-m-Y'] as $fmt) {
            $d = \DateTime::createFromFormat('!' . $fmt, $v);
            if ($d && $d->format($fmt) === $v) {
                return $d->format('Y-m-d');
            }
        }
        return null;
    }

    private static function bool(string $v): ?int
    {
        $v = mb_strtolower(trim($v));
        return match (true) {
            in_array($v, ['1', 'true', 'ναι', 'yes', 'on'], true)  => 1,
            in_array($v, ['0', 'false', 'όχι', 'οχι', 'no', 'off'], true) => 0,
            default => null,
        };
    }
}
