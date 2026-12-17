<?php
declare(strict_types=1);

namespace App\Tickets;

/**
 * Εξοπλισμός / άδειες πελατών (ticket_assets): σύνδεση με tickets, εγγύηση, ιστορικό βλαβών.
 */
final class Assets
{
    public const KINDS = [
        'computer' => 'Υπολογιστής', 'laptop' => 'Laptop', 'server' => 'Server', 'printer' => 'Εκτυπωτής',
        'network' => 'Δικτυακός εξοπλισμός', 'phone' => 'Τηλέφωνο / κινητό', 'device' => 'Συσκευή',
        'software' => 'Λογισμικό / άδεια', 'service' => 'Υπηρεσία (hosting, domain…)', 'other' => 'Άλλο',
    ];
    public const STATUSES = ['active' => 'Σε χρήση', 'spare' => 'Απόθεμα', 'repair' => 'Σε επισκευή', 'retired' => 'Αποσυρμένο'];

    /** Είδη: τα βασικά + όσα πρόσθεσε ο οργανισμός (ένα ανά γραμμή) */
    public static function kinds(?int $tid = null): array
    {
        $out = self::KINDS;
        foreach (preg_split('/\R/', Setup::get('asset_kinds', $tid)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $out['x:' . mb_substr(mb_strtolower($line), 0, 26)] = mb_substr($line, 0, 60);
            }
        }
        return $out;
    }

    public static function kindLabel(string $kind, ?int $tid = null): string
    {
        return self::kinds($tid)[$kind] ?? (str_starts_with($kind, 'x:') ? mb_convert_case(substr($kind, 2), MB_CASE_TITLE) : $kind);
    }

    public static function find(int $id, int $tid): ?array
    {
        return db()->first('SELECT a.*, co.name AS company_name, TRIM(CONCAT_WS(\' \', ct.first_name, ct.last_name)) AS contact_name, c.name AS contract_name
            FROM ticket_assets a LEFT JOIN crm_companies co ON co.id = a.company_id LEFT JOIN crm_contacts ct ON ct.id = a.contact_id
            LEFT JOIN ticket_contracts c ON c.id = a.contract_id
            WHERE a.id = ? AND a.tenant_id = ? AND a.deleted_at IS NULL', [$id, $tid]);
    }

    public static function forCompany(int $tid, ?int $companyId): array
    {
        if (!$companyId) {
            return [];
        }
        return db()->all("SELECT id, name, kind, serial, asset_tag, status FROM ticket_assets WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL
            ORDER BY status = 'retired', name", [$tid, $companyId]);
    }

    /** Κατάσταση εγγύησης: [κλειδί, ετικέτα] ή null αν δεν έχει */
    public static function warranty(array $a, ?int $tid = null): ?array
    {
        if (!$a['warranty_until']) {
            return null;
        }
        $today = date('Y-m-d');
        if ($a['warranty_until'] < $today) {
            return ['expired', 'Η εγγύηση έληξε'];
        }
        $days = (int) Setup::get('warranty_alert_days', $tid);
        if ($days > 0 && $a['warranty_until'] <= date('Y-m-d', strtotime("+{$days} days"))) {
            return ['soon', 'Η εγγύηση λήγει σύντομα'];
        }
        return ['ok', 'Σε εγγύηση'];
    }

    public static function label(array $a): string
    {
        $extra = array_filter([$a['asset_tag'] ?? null, $a['serial'] ? 'S/N ' . $a['serial'] : null]);
        return $a['name'] . ($extra ? ' · ' . implode(' · ', $extra) : '');
    }

    /** Tickets του εξοπλισμού (νεότερα πρώτα) */
    public static function tickets(int $assetId, int $limit = 50): array
    {
        return db()->all('SELECT id, number, subject, status_id, status_category, created_at, time_spent_min FROM tickets WHERE asset_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT ' . max(1, $limit), [$assetId]);
    }
}
