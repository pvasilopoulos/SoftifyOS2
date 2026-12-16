<?php
/**
 * Εφαρμόζει το database/operations.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_operations.php
 */
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

$sql = (string) file_get_contents(__DIR__ . '/operations.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (preg_split('/;\s*$/m', $sql) as $statement) {
    if (trim($statement) !== '') {
        db()->query($statement);
    }
}
echo "✓ operations.sql\n";
