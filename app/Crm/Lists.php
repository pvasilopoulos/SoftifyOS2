<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Παραμετρικές λίστες ανά οργανισμό: source (πηγή), industry (κλάδος), lost_reason (λόγος απώλειας),
 * space_type (τύπος χώρου), region (νομός), fee_schedule (αμοιβολόγιο), ongoing_status (status on going),
 * drive (εξόρμηση).
 */
final class Lists
{
    public const TYPES = [
        'source'         => 'Πηγές πελατών',
        'industry'       => 'Κλάδοι',
        'lost_reason'    => 'Λόγοι απώλειας',
        'space_type'     => 'Τύποι χώρων',
        'region'         => 'Νομοί',
        'fee_schedule'   => 'Αμοιβολόγια',
        'ongoing_status' => 'Status on going',
        'drive'          => 'Εξορμήσεις',
    ];

    /** Αρχικές τιμές της λίστας «Νομοί» (οι 51 νομοί) */
    public const REGIONS = [
        'Αιτωλοακαρνανία', 'Αργολίδα', 'Αρκαδία', 'Άρτα', 'Αττική', 'Αχαΐα', 'Βοιωτία', 'Γρεβενά', 'Δράμα', 'Δωδεκάνησα',
        'Έβρος', 'Εύβοια', 'Ευρυτανία', 'Ζάκυνθος', 'Ηλεία', 'Ημαθία', 'Ηράκλειο', 'Θεσπρωτία', 'Θεσσαλονίκη', 'Ιωάννινα',
        'Καβάλα', 'Καρδίτσα', 'Καστοριά', 'Κέρκυρα', 'Κεφαλληνία', 'Κιλκίς', 'Κοζάνη', 'Κορινθία', 'Κυκλάδες', 'Λακωνία',
        'Λάρισα', 'Λασίθι', 'Λέσβος', 'Λευκάδα', 'Μαγνησία', 'Μεσσηνία', 'Ξάνθη', 'Πέλλα', 'Πιερία', 'Πρέβεζα',
        'Ρέθυμνο', 'Ροδόπη', 'Σάμος', 'Σέρρες', 'Τρίκαλα', 'Φθιώτιδα', 'Φλώρινα', 'Φωκίδα', 'Χαλκιδική', 'Χανιά', 'Χίος',
    ];

    private static array $cache = [];

    public static function get(string $list): array
    {
        $tid = (int) Tenant::id();
        return self::$cache[$tid][$list] ??= db()->all(
            'SELECT id, label, color, position FROM crm_lists WHERE tenant_id = ? AND list = ? ORDER BY position, label',
            [$tid, $list]
        );
    }

    /** [id => row] όλων των λιστών του οργανισμού */
    public static function map(): array
    {
        $out = [];
        foreach (array_keys(self::TYPES) as $t) {
            foreach (self::get($t) as $r) {
                $out[(int) $r['id']] = $r;
            }
        }
        return $out;
    }

    public static function label(mixed $id): ?string
    {
        return $id ? (self::map()[(int) $id]['label'] ?? null) : null;
    }

    public static function badge(mixed $id): string
    {
        $r = $id ? (self::map()[(int) $id] ?? null) : null;
        return $r ? color_badge($r['label'], $r['color']) : '<span class="muted">—</span>';
    }

    /** Επαλήθευση ότι το id ανήκει στη λίστα του οργανισμού */
    public static function valid(string $list, mixed $id): ?int
    {
        if (!$id) {
            return null;
        }
        foreach (self::get($list) as $r) {
            if ((int) $r['id'] === (int) $id) {
                return (int) $id;
            }
        }
        return null;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
