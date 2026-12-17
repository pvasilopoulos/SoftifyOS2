<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Audit;
use App\Core\Validator;

/**
 * Αλλαγή βασικών στοιχείων επαφής εκτός φόρμας (π.χ. πρόταση του SoftiAI που επιβεβαιώνει ο χρήστης).
 * Ίδιοι κανόνες και κανονικοποίηση με τη φόρμα επαφής, ίδια καταγραφή και γεγονότα.
 */
final class ContactUpdater
{
    /** πεδίο => [ετικέτα, κανόνας] — όχι υπεύθυνος, πηγή, βαθμολογία, ετικέτες, custom fields */
    public const FIELDS = [
        'first_name'     => ['Όνομα', 'required|max:100'],
        'last_name'      => ['Επώνυμο', 'nullable|max:100'],
        'email'          => ['Email', 'nullable|email|max:190'],
        'phone'          => ['Τηλέφωνο', 'nullable|max:40'],
        'mobile'         => ['Κινητό', 'nullable|max:40'],
        'job_title'      => ['Θέση', 'nullable|max:100'],
        'company_id'     => ['Πελάτης (εταιρεία)', 'nullable|integer'],
        'lifecycle'      => ['Στάδιο', 'nullable|in:lead,prospect,customer,partner,inactive'],
        'address'        => ['Διεύθυνση', 'nullable|max:190'],
        'city'           => ['Πόλη', 'nullable|max:100'],
        'birthday'       => ['Γενέθλια', 'nullable|date'],
        'do_not_contact' => ['Να μην ενοχλείται', 'nullable|in:0,1'],
    ];

    /**
     * @return array{changes: array<string, array{from: ?string, to: ?string, from_label?: ?string, to_label?: ?string}>, errors: array<string, string>, warnings: string[]}
     */
    public static function prepare(array $contact, array $in): array
    {
        $in = array_intersect_key($in, self::FIELDS);
        $values = [];
        foreach ($in as $k => $v) {
            if (is_bool($v)) {
                $v = $v ? '1' : '0';
            }
            if (!is_scalar($v) && $v !== null) {
                return ['changes' => [], 'errors' => [$k => 'Μη έγκυρη τιμή.'], 'warnings' => []];
            }
            $values[$k] = $v === null ? '' : trim((string) $v);
        }
        if (isset($values['do_not_contact'])) {
            $values['do_not_contact'] = in_array(mb_strtolower($values['do_not_contact']), ['1', 'true', 'ναι', 'yes'], true) ? '1' : '0';
        }
        if (isset($values['lifecycle']) && $values['lifecycle'] === '') {
            unset($values['lifecycle']); // υποχρεωτικό στη φόρμα: δεν σβήνεται
        }
        $rules = array_map(static fn ($f) => $f[1], array_intersect_key(self::FIELDS, $values));
        $v = new Validator($values, $rules);
        if ($v->fails()) {
            return ['changes' => [], 'errors' => $v->errors(), 'warnings' => []];
        }

        $tid = (int) $contact['tenant_id'];
        $data = [];
        foreach ($values as $k => $val) {
            $data[$k] = $val === '' ? null : $val;
        }
        if (array_key_exists('email', $data) && $data['email'] !== null) {
            $data['email'] = mb_strtolower($data['email']);
        }
        if (array_key_exists('birthday', $data) && $data['birthday'] !== null) {
            $data['birthday'] = date('Y-m-d', (int) strtotime($data['birthday']));
        }
        if (array_key_exists('company_id', $data) && $data['company_id'] !== null) {
            $ok = db()->value('SELECT 1 FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [(int) $data['company_id'], $tid]);
            if (!$ok) {
                return ['changes' => [], 'errors' => ['company_id' => 'Ο πελάτης δεν βρέθηκε.'], 'warnings' => []];
            }
            $data['company_id'] = (string) (int) $data['company_id'];
        }

        $changes = [];
        foreach ($data as $k => $to) {
            $from = $contact[$k] ?? null;
            $from = $from === null || $from === '' ? null : (string) $from;
            if ($k === 'do_not_contact') {
                $from = (string) (int) $from;
            }
            if ($from !== $to) {
                $changes[$k] = ['from' => $from, 'to' => $to] + self::labels($k, $from, $to, $tid);
            }
        }

        $warnings = [];
        $email = $changes['email']['to'] ?? null;
        if ($email !== null) {
            $dup = db()->first(
                'SELECT first_name, last_name FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL AND id <> ? LIMIT 1',
                [$tid, $email, (int) $contact['id']]
            );
            if ($dup) {
                $warnings[] = "Υπάρχει ήδη επαφή με email {$email}: " . trim($dup['first_name'] . ' ' . $dup['last_name']) . '.';
            }
        }
        return ['changes' => $changes, 'errors' => [], 'warnings' => $warnings];
    }

    /** Αναγνώσιμες τιμές για πεδία με κωδικούς (εταιρεία, στάδιο, ναι/όχι, ημερομηνία) */
    private static function labels(string $k, ?string $from, ?string $to, int $tid): array
    {
        $fn = match ($k) {
            'company_id'     => static fn (?string $v) => $v === null ? null : (string) (db()->value('SELECT name FROM crm_companies WHERE id = ? AND tenant_id = ?', [(int) $v, $tid]) ?: "#{$v}"),
            'lifecycle'      => static fn (?string $v) => $v === null ? null : (lifecycle_options()[$v][0] ?? $v),
            'do_not_contact' => static fn (?string $v) => $v === '1' ? 'Ναι' : 'Όχι',
            'birthday'       => static fn (?string $v) => $v === null ? null : date('d/m/Y', (int) strtotime($v)),
            default          => null,
        };
        return $fn ? ['from_label' => $fn($from), 'to_label' => $fn($to)] : [];
    }

    /** Εφαρμογή (ο έλεγχος δικαιωμάτων / ορατότητας γίνεται από τον καλούντα) */
    public static function apply(array $contact, array $data, string $via): array
    {
        $data = array_intersect_key($data, self::FIELDS);
        if (array_key_exists('do_not_contact', $data)) {
            $data['do_not_contact'] = (int) $data['do_not_contact'];
        }
        if (!$data) {
            return [];
        }
        $id = (int) $contact['id'];
        $tid = (int) $contact['tenant_id'];
        db()->update('crm_contacts', $data, 'id = ? AND tenant_id = ?', [$id, $tid]);
        $changes = Audit::diff($contact, $data, array_keys($data));
        if ($changes) {
            $name = trim((string) ($data['first_name'] ?? $contact['first_name']) . ' ' . (string) (array_key_exists('last_name', $data) ? $data['last_name'] : $contact['last_name']));
            Audit::log('crm.contact_updated', "Ενημέρωση επαφής: {$name}", 'contact', $id, ['changes' => $changes, 'via' => $via]);
            Events::emit('contact.updated', 'contact', $id, self::payload($id, $tid), $changes);
        }
        return $changes;
    }

    /** Ίδιο σχήμα με το payload των γεγονότων της φόρμας επαφής */
    public static function payload(int $id, int $tid): array
    {
        $c = db()->first(
            'SELECT c.*, co.name AS company_name, u.name AS owner_name FROM crm_contacts c
             LEFT JOIN crm_companies co ON co.id = c.company_id AND co.deleted_at IS NULL LEFT JOIN users u ON u.id = c.owner_id
             WHERE c.id = ? AND c.tenant_id = ?',
            [$id, $tid]
        ) ?? [];
        $c['name'] = trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
        $c['tags'] = Tags::names('contact', $id);
        $c['custom'] = CustomFields::values('contact', $id);
        return $c;
    }
}
