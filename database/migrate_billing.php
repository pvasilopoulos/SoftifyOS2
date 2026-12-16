<?php
/**
 * Εφαρμόζει το database/billing.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_billing.php
 */
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

$sql = (string) file_get_contents(__DIR__ . '/billing.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (preg_split('/;\s*$/m', $sql) as $statement) {
    if (trim($statement) !== '') {
        db()->query($statement);
    }
}
echo "✓ billing.sql\n";
