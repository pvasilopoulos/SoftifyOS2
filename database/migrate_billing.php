<?php
/**
 * Εφαρμόζει το database/billing.sql σε υπάρχουσα βάση (idempotent).
 *   php database/migrate_billing.php
 * Για όλες τις αλλαγές μαζί: php database/migrate.php
 */
declare(strict_types=1);

$argv = [$argv[0] ?? 'migrate.php', 'billing.sql'];
require __DIR__ . '/migrate.php';
