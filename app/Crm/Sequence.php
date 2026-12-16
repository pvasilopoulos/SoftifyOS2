<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/** Ατομική (race-safe) αρίθμηση εγγράφων ανά οργανισμό και έτος */
final class Sequence
{
    public static function next(string $type, ?int $year = null): string
    {
        $year ??= (int) date('Y');
        $tid = (int) Tenant::id();
        db()->query(
            'INSERT INTO crm_sequences (tenant_id, name, year, value) VALUES (?, ?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)',
            [$tid, $type, $year]
        );
        $n = (int) db()->value('SELECT LAST_INSERT_ID()');
        return self::format($type, $n, $year);
    }

    public static function format(string $type, int $n, ?int $year = null): string
    {
        $year ??= (int) date('Y');
        $prefix = (string) Tenant::setting($type === 'quote' ? 'quote_prefix' : 'invoice_prefix');
        $pad = max(1, min(8, (int) Tenant::setting('number_padding', '4')));
        $prefix = strtr($prefix, ['{Y}' => (string) $year, '{y}' => substr((string) $year, 2), '{M}' => date('m')]);
        return $prefix . str_pad((string) $n, $pad, '0', STR_PAD_LEFT);
    }

    /** Προεπισκόπηση του επόμενου αριθμού χωρίς δέσμευση */
    public static function peek(string $type): string
    {
        $year = (int) date('Y');
        $v = (int) db()->value('SELECT value FROM crm_sequences WHERE tenant_id = ? AND name = ? AND year = ?', [Tenant::id(), $type, $year]);
        return self::format($type, $v + 1, $year);
    }
}
