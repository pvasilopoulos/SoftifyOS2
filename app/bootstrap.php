<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/helpers.php';

$configFile = BASE_PATH . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Λείπει το config/config.php. Αντιγράψτε το config/config.example.php και τρέξτε: php database/install.php');
}

App\Core\App::boot(require $configFile);
// Ζώνη ώρας από τις ρυθμίσεις της πλατφόρμας (αν έχει οριστεί)
App\Core\Locale::applyTimezone();

if (PHP_SAPI !== 'cli') {
    // Μόνο η προεπισκόπηση κινητού του επεξεργαστή διατάξεων ενσωματώνεται, και μόνο από την ίδια εφαρμογή
    header('X-Frame-Options: ' . (isset($_GET['rl_frame']) ? 'SAMEORIGIN' : 'DENY'));
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    App\Core\Session::start();
}
