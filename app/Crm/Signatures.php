<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Ψηφιακές υπογραφές σε εγγραφές (crm_signatures).
 *
 * Σήμερα υπογράφονται τα παραστατικά (crm_documents): κάθε τύπος του πίνακα — προσφορά, τιμολόγιο και
 * όποιος προστεθεί αργότερα — δουλεύει χωρίς αλλαγή εδώ, αρκεί να έχει δικαιώματα «crm.{τύπος}s.view».
 * Για νέο είδος εγγραφής (π.χ. δελτίο αποστολής σε άλλο πίνακα) προστίθεται μία καταχώριση στο ENTITIES.
 */
final class Signatures
{
    /** entity_type => [πίνακας, στήλη τύπου ή null, στήλη ιδιοκτήτη] */
    public const ENTITIES = [
        'document' => ['crm_documents', 'type', 'owner_id'],
    ];

    /** Ρόλοι υπογράφοντος: κλειδί => [ετικέτα, σύντομη ετικέτα για το έντυπο] */
    public const ROLES = [
        'customer' => ['Πελάτης', 'Αποδοχή πελάτη'],
        'issuer'   => ['Εκπρόσωπος της εταιρείας', 'Για την εταιρεία'],
        'witness'  => ['Παραλήπτης / μάρτυρας', 'Παραλαβή'],
    ];

    public const MAX_IMAGE = 600 * 1024;

    /** Τίτλος παραστατικού ανά τύπο (για μηνύματα, audit και έντυπο) */
    public static function docLabel(string $type): string
    {
        return ['quote' => 'Προσφορά', 'invoice' => 'Τιμολόγιο'][$type] ?? 'Παραστατικό';
    }

    /** Με άρθρο: [ονομαστική, γενική], π.χ. ['Η προσφορά', 'της προσφοράς'] */
    public static function docArticle(string $type): array
    {
        return ['quote' => ['Η προσφορά', 'της προσφοράς'], 'invoice' => ['Το τιμολόγιο', 'του τιμολογίου']][$type] ?? ['Το παραστατικό', 'του παραστατικού'];
    }

    /** Πρόθεμα δικαιωμάτων του τύπου παραστατικού (crm.quotes / crm.invoices / crm.{τύπος}s) */
    public static function permPrefix(string $type): string
    {
        return 'crm.' . preg_replace('/[^a-z_]/', '', $type) . 's';
    }

    /** Ενεργές (ή και ακυρωμένες) υπογραφές μιας εγγραφής, με τη σειρά υπογραφής */
    public static function forEntity(string $entity, int $id, bool $withVoided = false, ?int $tid = null): array
    {
        $tid ??= (int) Tenant::id();
        return db()->all(
            'SELECT s.*, u.name AS signed_by_name, vu.name AS voided_by_name
             FROM crm_signatures s
             LEFT JOIN users u ON u.id = s.signed_by
             LEFT JOIN users vu ON vu.id = s.voided_by
             WHERE s.tenant_id = ? AND s.entity_type = ? AND s.entity_id = ?' . ($withVoided ? '' : ' AND s.voided_at IS NULL') . '
             ORDER BY s.signed_at, s.id',
            [$tid, $entity, $id]
        );
    }

    /**
     * Αποτύπωμα του περιεχομένου ενός παραστατικού: αριθμός, ημερομηνίες, πελάτης, ποσά και γραμμές.
     * Αν αλλάξει μετά την υπογραφή, η υπογραφή επισημαίνεται ως «πριν από αλλαγές».
     */
    public static function documentHash(array $d): string
    {
        $items = db()->all(
            'SELECT description, quantity, unit, unit_price, discount_pct, vat_rate, line_total FROM crm_document_items WHERE document_id = ? ORDER BY position, id',
            [(int) $d['id']]
        );
        $norm = static fn ($v) => $v === null ? null : (is_numeric($v) ? number_format((float) $v, 3, '.', '') : (string) $v);
        $payload = [
            'type' => $d['type'], 'number' => $d['number'], 'issue_date' => $d['issue_date'], 'due_date' => $d['due_date'],
            'company_id' => $d['company_id'], 'currency' => $d['currency'], 'subtotal' => $norm($d['subtotal']),
            'discount_total' => $norm($d['discount_total']), 'vat_total' => $norm($d['vat_total']), 'total' => $norm($d['total']),
            'items' => array_map(static fn ($i) => array_map($norm, $i), $items),
        ];
        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /** Η υπογραφή αφορά την τρέχουσα μορφή του παραστατικού; */
    public static function matches(array $sig, string $currentHash): bool
    {
        return $sig['doc_hash'] === null || hash_equals((string) $sig['doc_hash'], $currentHash);
    }

    /** Αποθήκευση εικόνας PNG στο storage/signatures/{tenant}/{έτος}/{μήνας}/ — επιστρέφει τη σχετική διαδρομή */
    public static function store(string $bytes, int $tid): string
    {
        $rel = 'signatures/' . $tid . '/' . date('Y/m');
        $dir = BASE_PATH . '/storage/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Δεν ήταν δυνατή η αποθήκευση της υπογραφής.');
        }
        $file = bin2hex(random_bytes(16)) . '.png';
        if (file_put_contents($dir . '/' . $file, $bytes) === false) {
            throw new \RuntimeException('Δεν ήταν δυνατή η αποθήκευση της υπογραφής.');
        }
        return $rel . '/' . $file;
    }

    /** Επικύρωση data URL εικόνας υπογραφής: μόνο PNG, λογικό μέγεθος και διαστάσεις */
    public static function decodePng(string $dataUrl): string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=\s]+)$#', $dataUrl, $m)) {
            throw new \InvalidArgumentException('Μη έγκυρη εικόνα υπογραφής.');
        }
        $bytes = base64_decode($m[1], true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_IMAGE) {
            throw new \InvalidArgumentException('Η εικόνα της υπογραφής είναι πολύ μεγάλη.');
        }
        $info = @getimagesizefromstring($bytes);
        if (($info['mime'] ?? '') !== 'image/png' || $info[0] < 50 || $info[1] < 30 || $info[0] > 4000 || $info[1] > 3000) {
            throw new \InvalidArgumentException('Μη έγκυρη εικόνα υπογραφής.');
        }
        return $bytes;
    }
}
