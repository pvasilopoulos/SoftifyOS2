<?php
/**
 * Εφαρμόζει το database/search.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_search.php
 * Για όλες τις αλλαγές μαζί: php database/migrate.php
 */
declare(strict_types=1);

$argv = [$argv[0] ?? 'migrate.php', 'search.sql'];
require __DIR__ . '/migrate.php';
