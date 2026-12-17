<?php
/**
 * SoftifyOS installer (CLI)
 *
 *   php database/install.php                     δημιουργεί βάση, πίνακες και αρχικά δεδομένα
 *   php database/install.php --demo              + δοκιμαστικούς χρήστες και δεδομένα CRM (2 οργανισμοί)
 *   php database/install.php --admin-email=you@example.com --admin-password=Secret123
 *
 * ΠΡΟΣΟΧΗ: διαγράφει και ξαναδημιουργεί όλους τους πίνακες. Σε βάση που έχει ήδη χρήστες
 * σταματά, εκτός αν δοθεί --force. Για ενημέρωση υπάρχουσας βάσης: php database/migrate.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Εκτελέστε το από τη γραμμή εντολών.\n");
}

$root = dirname(__DIR__);
$configFile = $root . '/config/config.php';
if (!is_file($configFile)) {
    copy($root . '/config/config.example.php', $configFile);
    echo "• Δημιουργήθηκε το config/config.php από το example. Ελέγξτε τα στοιχεία της βάσης.\n";
}
$config = require $configFile;
$db = $config['db'];
date_default_timezone_set($config['app']['timezone'] ?? 'UTC');

$opts = getopt('', ['demo', 'admin-email:', 'admin-password:', 'yes', 'force']);

if (!isset($opts['yes'])) {
    echo "Θα (επανα)δημιουργηθούν όλοι οι πίνακες στη βάση '{$db['name']}'. Συνέχεια; [y/N] ";
    $answer = strtolower(trim((string) fgets(STDIN)));
    if ($answer !== 'y' && $answer !== 'yes' && $answer !== 'ν' && $answer !== 'ναι') {
        exit("Ακυρώθηκε.\n");
    }
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], (int) $db['port']),
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    exit("✗ Αποτυχία σύνδεσης στη MySQL: {$e->getMessage()}\n");
}

$name = str_replace('`', '', $db['name']);
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    // Σε hosting (π.χ. Plesk) η βάση δημιουργείται από τον πίνακα ελέγχου και ο χρήστης δεν έχει δικαίωμα CREATE DATABASE
    echo "• Η βάση δεν δημιουργήθηκε από εδώ ({$e->getMessage()}): χρησιμοποιείται η υπάρχουσα.\n";
}
$pdo->exec("USE `{$name}`");

// Προστασία: δεν σβήνεται βάση που χρησιμοποιείται ήδη (για αλλαγές σε υπάρχουσα βάση: php database/migrate.php)
$hasUsers = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'")->fetchColumn() > 0
    && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
if ($hasUsers && !isset($opts['force'])) {
    fwrite(STDERR, "✗ Η βάση '{$name}' έχει ήδη δεδομένα. Για ενημέρωση τρέξτε: php database/migrate.php\n"
        . "  Για να τη σβήσετε και να ξαναγίνει εγκατάσταση από την αρχή, προσθέστε --force.\n");
    exit(1);
}
$pdo->exec("SET time_zone = '" . date('P') . "'");
echo "✓ Βάση '{$name}' έτοιμη\n";

require __DIR__ . '/SqlRunner.php';
$runner = new SqlRunner($pdo);
foreach (['schema.sql', 'crm.sql', 'seed.sql', 'billing.sql', 'microsoft.sql', 'search.sql', 'operations.sql', 'registry.sql', 'field.sql', 'ai.sql', 'audit.sql', 'copilot.sql', 'files.sql', 'views.sql', 'actions.sql', 'dashboards.sql', 'messaging.sql', 'notifications.sql', 'preferences.sql', 'security.sql', 'mail.sql', 'tickets.sql', 'signatures.sql'] as $file) {
    $runner->runFile(__DIR__ . '/' . $file);
    echo "✓ {$file}\n";
}

$email = $opts['admin-email'] ?? null;
$password = $opts['admin-password'] ?? null;
if ($email || $password) {
    $fields = [];
    $params = [];
    if ($email) {
        $fields[] = 'email = ?';
        $params[] = $email;
    }
    if ($password) {
        $fields[] = 'password_hash = ?';
        $fields[] = 'must_change_password = 0';
        $params[] = password_hash($password, PASSWORD_DEFAULT);
    }
    $params[] = 'admin';
    $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE username = ?')->execute($params);
    echo "✓ Ενημερώθηκαν τα στοιχεία του διαχειριστή\n";
}

if (isset($opts['demo'])) {
    $demo = [
        ['Μαρία Παπαδοπούλου', 'maria@demo.local', 'maria', 'admin', 'active', 'Head of Operations'],
        ['Γιώργος Νικολάου', 'giorgos@demo.local', 'giorgos', 'manager', 'active', 'Team Lead'],
        ['Ελένη Γεωργίου', 'eleni@demo.local', 'eleni', 'auditor', 'active', 'Internal Auditor'],
        ['Νίκος Δημητρίου', 'nikos@demo.local', 'nikos', 'user', 'active', 'Developer'],
        ['Κατερίνα Ιωάννου', 'katerina@demo.local', 'katerina', 'user', 'pending', 'Designer'],
        ['Δημήτρης Αλεξίου', 'dimitris@demo.local', 'dimitris', 'user', 'suspended', 'Sales'],
        ['Σοφία Κωνσταντίνου', 'sofia@demo.local', 'sofia', 'manager', 'active', 'Product Manager'],
        ['Αντώνης Μιχαηλίδης', 'antonis@demo.local', 'antonis', 'user', 'active', 'Support'],
    ];
    $hash = password_hash('Demo@12345', PASSWORD_DEFAULT);
    $insert = $pdo->prepare('INSERT INTO users (uuid, name, email, username, password_hash, status, job_title, created_at, last_login_at)
                             VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?, ?)');
    $assign = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE name = ?');
    $attempt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip, success, created_at) VALUES (?, ?, ?, ?)');
    foreach ($demo as $i => [$n, $e, $u, $role, $status, $title]) {
        $created = date('Y-m-d H:i:s', strtotime('-' . (30 - $i * 3) . ' days'));
        $last = $status === 'active' ? date('Y-m-d H:i:s', strtotime('-' . random_int(1, 72) . ' hours')) : null;
        $insert->execute([$n, $e, $u, $hash, $status, $title, $created, $last]);
        $id = (int) $pdo->lastInsertId();
        $assign->execute([$id, $role]);
        if ($role !== 'user') {
            $assign->execute([$id, 'user']);
        }
    }
    // Ιστορικό συνδέσεων για το γράφημα του dashboard
    for ($d = 13; $d >= 0; $d--) {
        $ok = random_int(3, 18);
        $fail = random_int(0, 4);
        for ($k = 0; $k < $ok + $fail; $k++) {
            $at = date('Y-m-d H:i:s', strtotime("-{$d} days") - random_int(0, 80000));
            $attempt->execute(['demo', '127.0.0.1', $k < $ok ? 1 : 0, $at]);
        }
    }
    echo "✓ Δοκιμαστικοί χρήστες (κωδικός: Demo@12345)\n";
}

// ---------------------------------------------------------------- CRM / οργανισμοί
// Φόρτωση της εφαρμογής για να χρησιμοποιηθεί η ίδια λογική δημιουργίας οργανισμού
require_once $root . '/app/bootstrap.php';
if (isset($opts['demo'])) {
    require __DIR__ . '/demo_crm.php';
    demo_crm();
    echo "✓ Δεδομένα CRM: οργανισμοί «Softify Demo Α.Ε.» και «Acme Retail Ι.Κ.Ε.»\n";
} else {
    $adminId = (int) db()->value("SELECT id FROM users WHERE username = 'admin'");
    App\Core\Tenant::create('Ο οργανισμός μου', $adminId ?: null);
    echo "✓ Προεπιλεγμένος οργανισμός «Ο οργανισμός μου» (ιδιοκτήτης: admin)\n";
}
echo "\nΟλοκληρώθηκε! Σύνδεση: " . ($email ?: 'admin@softify.local') . ($password ? '' : ' / Admin@12345') . "\n";
echo "Εκκίνηση: php -S localhost:8000 -t public public/index.php\n";
