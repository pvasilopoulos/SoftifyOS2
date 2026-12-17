<?php
/**
 * Προγραμματισμένες εργασίες της εφαρμογής. Στο Plesk: Websites & Domains → Scheduled Tasks →
 * «Run a PHP script», διαδρομή scripts/cron.php, κάθε 5 λεπτά (π.χ. cron  * / 5 * * * *).
 *
 *   php scripts/cron.php
 *
 * Τι κάνει:
 *  - υπενθυμίσεις δραστηριοτήτων που λήγουν σε λίγο ή έληξαν (για όλους τους οργανισμούς)
 *  - καθαρισμό παλιών ειδοποιήσεων (μία φορά την ημέρα)
 * Χωρίς cron, οι υπενθυμίσεις δημιουργούνται όταν κάποιος χρήστης έχει ανοιχτή την εφαρμογή.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

use App\Notifications\Notifier;

$lock = fopen(BASE_PATH . '/storage/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Τρέχει ήδη.\n";
    exit(0);
}

$started = microtime(true);
try {
    $sent = Notifier::sweep(null);
    echo date('c') . " υπενθυμίσεις: {$sent}\n";

    $lastPrune = (int) db()->value("SELECT value FROM settings WHERE `key` = 'notifications_pruned_at'");
    if ($lastPrune < time() - 86400) {
        $pruned = Notifier::prune();
        db()->query("INSERT INTO settings (`key`, value) VALUES ('notifications_pruned_at', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [(string) time()]);
        echo date('c') . " καθαρισμός παλιών ειδοποιήσεων: {$pruned}\n";
    }
    foreach (\App\Tickets\Cron::run() as $line) {
        echo date('c') . " tickets: {$line}\n";
    }
    $digests = \App\Mail\Digest::run();
    if ($digests) {
        echo date('c') . " σύνοψη ειδοποιήσεων με email: {$digests}\n";
    }
    db()->query("INSERT INTO settings (`key`, value) VALUES ('notifications_cron_at', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [(string) time()]);
} catch (Throwable $e) {
    Notifier::log($e);
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
printf("ok (%.2fs)\n", microtime(true) - $started);
