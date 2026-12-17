<?php
declare(strict_types=1);

namespace App\Core;

use PDOException;
use Throwable;

final class App
{
    public static array $config = [];
    public static string $basePath = '';
    private static ?Database $db = null;

    public static function boot(array $config): void
    {
        self::$config = $config;
        date_default_timezone_set($config['app']['timezone'] ?? 'UTC');
        mb_internal_encoding('UTF-8');

        $debug = (bool) ($config['app']['debug'] ?? false);
        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');

        // Ο built-in server (php -S) σερβίρει πάντα από τη ρίζα· για URL με κατάληξη (π.χ. .png)
        // βάζει στο SCRIPT_NAME το ίδιο το URL, οπότε δεν πρέπει να υπολογιστεί βάση από αυτό
        if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') {
            $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
            self::$basePath = rtrim($dir, '/.');
        }

        set_exception_handler([self::class, 'handleException']);
    }

    public static function db(): Database
    {
        return self::$db ??= new Database(self::$config['db']);
    }

    public static function debug(): bool
    {
        return (bool) (self::$config['app']['debug'] ?? false);
    }

    public static function handleException(Throwable $e): void
    {
        $logDir = BASE_PATH . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents(
            $logDir . '/app.log',
            sprintf("[%s] %s: %s in %s:%d\n%s\n\n", date('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()),
            FILE_APPEND
        );

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e . PHP_EOL);
            exit(1);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);

        $message = $e instanceof PDOException && str_contains($e->getMessage(), 'SQLSTATE[HY000] [')
            ? 'Δεν ήταν δυνατή η σύνδεση με τη βάση δεδομένων. Ελέγξτε το config/config.php.'
            : 'Παρουσιάστηκε απρόσμενο σφάλμα.';

        if (is_ajax()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message, 'debug' => self::debug() ? $e->getMessage() : null], JSON_UNESCAPED_UNICODE);
            return;
        }

        echo View::render('errors/error', [
            'code'    => 500,
            'title'   => 'Σφάλμα διακομιστή',
            'message' => $message,
            'detail'  => self::debug() ? $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() : null,
        ], null);
    }
}
