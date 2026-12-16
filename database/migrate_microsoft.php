<?php
/**
 * Εφαρμόζει το database/microsoft.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_microsoft.php
 * Για όλες τις αλλαγές μαζί: php database/migrate.php
 */
declare(strict_types=1);

$argv = [$argv[0] ?? 'migrate.php', 'microsoft.sql'];
require __DIR__ . '/migrate.php';
