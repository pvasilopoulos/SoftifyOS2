<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            try {
                self::$cache = [];
                foreach (db()->all('SELECT `key`, value FROM settings') as $row) {
                    self::$cache[$row['key']] = $row['value'];
                }
            } catch (Throwable $e) {
                self::$cache = null;
                throw $e;
            }
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        $old = db()->value('SELECT value FROM settings WHERE `key` = ?', [$key]);
        Audit::setting('settings', $key, $old === null || $old === false ? null : (string) $old, $value);
        db()->query(
            'INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, $value]
        );
        self::$cache = null;
    }
}
