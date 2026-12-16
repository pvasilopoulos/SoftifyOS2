<?php
/**
 * Εφαρμόζει το database/operations.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_operations.php
 * Για όλες τις αλλαγές μαζί: php database/migrate.php
 */
declare(strict_types=1);

$argv = [$argv[0] ?? 'migrate.php', 'operations.sql'];
require __DIR__ . '/migrate.php';
