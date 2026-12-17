<?php
/**
 * Ενημέρωση υπάρχουσας βάσης στην τρέχουσα έκδοση. Τρέχει όσες φορές χρειαστεί (idempotent),
 * σε MariaDB και MySQL 8. Τρέξτε το μετά από κάθε deploy, π.χ. στο Plesk:
 *   php database/migrate.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Εκτελέστε το από τη γραμμή εντολών.\n");
}

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/SqlRunner.php';

/** Αρχεία που εφαρμόζονται σε υπάρχουσα βάση, με τη σειρά (τα νέα μπαίνουν στο τέλος) */
const MIGRATIONS = ['billing.sql', 'microsoft.sql', 'search.sql', 'operations.sql', 'registry.sql', 'field.sql', 'ai.sql', 'audit.sql', 'copilot.sql', 'files.sql', 'views.sql', 'actions.sql', 'dashboards.sql', 'messaging.sql', 'notifications.sql', 'preferences.sql', 'security.sql', 'mail.sql', 'tickets.sql', 'signatures.sql'];

$only = array_slice($argv, 1);
$runner = new SqlRunner(db()->pdo);
try {
    foreach (MIGRATIONS as $file) {
        if ($only && !in_array($file, $only, true)) {
            continue;
        }
        $n = $runner->runFile(__DIR__ . '/' . $file);
        echo "✓ {$file} ({$n} εντολές)\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, '✗ ' . ($file ?? '') . ': ' . $e->getMessage() . "\n");
    exit(1);
}
echo "✓ Η βάση είναι ενημερωμένη.\n";
