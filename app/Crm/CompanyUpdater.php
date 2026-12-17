<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Audit;
use App\Core\Validator;
use App\Integrations\Registry;

/**
 * Αλλαγή βασικών στοιχείων πελάτη εκτός φόρμας (π.χ. πρόταση του SoftiAI που επιβεβαιώνει ο χρήστης).
 * Ίδιοι κανόνες και κανονικοποίηση με τη φόρμα πελάτη, ίδια καταγραφή (audit) και γεγονότα (αυτοματισμοί / webhooks).
 */
final class CompanyUpdater
{
    /** πεδίο => [ετικέτα, κανόνας] — μόνο απλά πεδία κειμένου (όχι υπεύθυνος, λίστες, custom fields) */
    public const FIELDS = [
        'name'           => ['Επωνυμία', 'required|max:190'],
        'trade_name'     => ['Διακριτικός τίτλος', 'nullable|max:190'],
        'vat_number'     => ['ΑΦΜ', 'nullable|max:30'],
        'tax_office'     => ['ΔΟΥ', 'nullable|max:100'],
        'email'          => ['Email', 'nullable|email|max:190'],
        'phone'          => ['Τηλέφωνο', 'nullable|max:40'],
        'mobile'         => ['Κινητό', 'nullable|max:40'],
        'website'        => ['Ιστοσελίδα', 'nullable|url|max:190'],
        'address'        => ['Διεύθυνση', 'nullable|max:190'],
        'city'           => ['Πόλη', 'nullable|max:100'],
        'postal_code'    => ['Τ.Κ.', 'nullable|max:20'],
        'country'        => ['Χώρα', 'nullable|max:80'],
        'employees'      => ['Εργαζόμενοι', 'nullable|between:0,10000000'],
        'annual_revenue' => ['Ετήσιος τζίρος', 'nullable|numeric|max:20'],
        'description'    => ['Περιγραφή', 'nullable|max:10000'],
        'gemi_number'    => ['Αρ. ΓΕΜΗ', 'nullable|max:20'],
        'legal_form'     => ['Νομική μορφή', 'nullable|max:150'],
        'kad_code'       => ['ΚΑΔ', 'nullable|max:20'],
        'kad_descr'      => ['Περιγραφή ΚΑΔ', 'nullable|max:255'],
    ];

    /**
     * Έλεγχος και κανονικοποίηση νέων τιμών σε σχέση με τις τρέχουσες.
     * @return array{changes: array<string, array{from: ?string, to: ?string}>, errors: array<string, string>, warnings: string[]}
     */
    public static function prepare(array $company, array $in): array
    {
        $in = array_intersect_key($in, self::FIELDS);
        $values = [];
        foreach ($in as $k => $v) {
            if (!is_scalar($v) && $v !== null) {
                return ['changes' => [], 'errors' => [$k => 'Μη έγκυρη τιμή.'], 'warnings' => []];
            }
            $values[$k] = $v === null ? '' : trim((string) $v);
        }
        if (isset($values['website']) && $values['website'] !== '' && !preg_match('#^https?://#i', $values['website'])) {
            $values['website'] = 'https://' . $values['website'];
        }
        $rules = array_map(static fn ($f) => $f[1], array_intersect_key(self::FIELDS, $values));
        $v = new Validator($values, $rules);
        if ($v->fails()) {
            return ['changes' => [], 'errors' => $v->errors(), 'warnings' => []];
        }

        $data = [];
        foreach ($values as $k => $val) {
            $data[$k] = $val === '' ? null : $val;
        }
        if (array_key_exists('vat_number', $data) && $data['vat_number'] !== null) {
            $data['vat_number'] = preg_replace('/\s+/', '', mb_strtoupper($data['vat_number']));
        }
        if (array_key_exists('email', $data) && $data['email'] !== null) {
            $data['email'] = mb_strtolower($data['email']);
        }
        if (array_key_exists('gemi_number', $data)) {
            $data['gemi_number'] = preg_replace('/\D/', '', (string) $data['gemi_number']) ?: null;
        }
        if (array_key_exists('employees', $data) && $data['employees'] !== null) {
            $data['employees'] = (string) (int) $data['employees'];
        }
        if (array_key_exists('annual_revenue', $data) && $data['annual_revenue'] !== null) {
            $data['annual_revenue'] = number_format(max(0, parse_decimal($data['annual_revenue'])), 2, '.', '');
        }

        $changes = [];
        foreach ($data as $k => $to) {
            $from = $company[$k] ?? null;
            $from = $from === null || $from === '' ? null : (string) $from;
            if ($from !== $to) {
                $changes[$k] = ['from' => $from, 'to' => $to];
            }
        }

        $warnings = [];
        $vat = $changes['vat_number']['to'] ?? null;
        if ($vat !== null) {
            $digits = Registry::cleanAfm($vat);
            if (preg_match('/^\d{9}$/', $digits) && !Registry::validAfm($digits)) {
                $warnings[] = "Ο ΑΦΜ {$vat} δεν περνά τον έλεγχο ψηφίου ελέγχου: ελέγξτε ότι είναι σωστός.";
            }
            $dup = db()->first(
                'SELECT id, name FROM crm_companies WHERE tenant_id = ? AND vat_number = ? AND deleted_at IS NULL AND id <> ? LIMIT 1',
                [(int) $company['tenant_id'], $vat, (int) $company['id']]
            );
            if ($dup) {
                $warnings[] = "Υπάρχει ήδη πελάτης με ΑΦΜ {$vat}: {$dup['name']}.";
            }
        }
        return ['changes' => $changes, 'errors' => [], 'warnings' => $warnings];
    }

    /**
     * Εφαρμογή αλλαγών (ο έλεγχος δικαιωμάτων / ορατότητας γίνεται από τον καλούντα).
     * @param array<string, ?string> $data πεδίο => νέα τιμή (από το prepare)
     * @return array αλλαγές πεδίων (για την καταγραφή)
     */
    public static function apply(array $company, array $data, string $via): array
    {
        $data = array_intersect_key($data, self::FIELDS);
        if (!$data) {
            return [];
        }
        $cid = (int) $company['id'];
        $tid = (int) $company['tenant_id'];
        db()->update('crm_companies', $data, 'id = ? AND tenant_id = ?', [$cid, $tid]);
        $changes = Audit::diff($company, $data, array_keys($data));
        if ($changes) {
            $name = (string) ($data['name'] ?? $company['name']);
            Audit::log('crm.company_updated', "Ενημέρωση πελάτη: {$name}", 'company', $cid, ['changes' => $changes, 'via' => $via]);
            Events::emit('company.updated', 'company', $cid, self::payload($cid, $tid), $changes);
        }
        return $changes;
    }

    /** Ίδιο σχήμα με το payload των γεγονότων της φόρμας πελάτη */
    public static function payload(int $id, int $tid): array
    {
        $co = db()->first(
            'SELECT co.*, u.name AS owner_name, u.email AS owner_email FROM crm_companies co
             LEFT JOIN users u ON u.id = co.owner_id
             WHERE co.id = ? AND co.tenant_id = ?',
            [$id, $tid]
        ) ?? [];
        $co['industry'] = Lists::label($co['industry_id'] ?? null);
        $co['source'] = Lists::label($co['source_id'] ?? null);
        $co['tags'] = Tags::names('company', $id);
        $co['custom'] = CustomFields::values('company', $id);
        return $co;
    }
}
