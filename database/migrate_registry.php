<?php
/**
 * Εφαρμόζει το database/registry.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_registry.php
 * Για όλες τις αλλαγές μαζί: php database/migrate.php
 */
declare(strict_types=1);

$argv = [$argv[0] ?? 'migrate.php', 'registry.sql'];
require __DIR__ . '/migrate.php';
