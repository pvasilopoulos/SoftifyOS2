<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeZone;
use Throwable;

/**
 * Τοπικές ρυθμίσεις: ζώνη ώρας (πλατφόρμα), μορφή ημερομηνίας, ώρας και αριθμών
 * (πλατφόρμα, με παράκαμψη ανά οργανισμό).
 */
final class Locale
{
    public const DATE_FORMATS = [
        'd/m/Y' => '31/12/2026',
        'd.m.Y' => '31.12.2026',
        'd-m-Y' => '31-12-2026',
        'Y-m-d' => '2026-12-31',
    ];
    public const TIME_FORMATS = [
        'H:i'   => '14:30 (24ωρη)',
        'g:i A' => '2:30 PM (12ωρη)',
    ];
    /** κλειδί => [δεκαδικό, χιλιάδες, παράδειγμα] */
    public const NUMBER_FORMATS = [
        'el'    => [',', '.', '1.234,56'],
        'en'    => ['.', ',', '1,234.56'],
        'space' => [',', ' ', '1 234,56'],
        'ch'    => ['.', "'", "1'234.56"],
    ];
    public const DEFAULTS = ['date_format' => 'd/m/Y', 'time_format' => 'H:i', 'number_format' => 'el'];
    public const KEYS = ['date_format', 'time_format', 'number_format'];

    private static ?array $resolved = null;
    private static ?int $resolvedFor = null;

    /** Ισχύουσες τιμές: οργανισμός → πλατφόρμα → προεπιλογή */
    public static function get(): array
    {
        $tid = (int) (Tenant::id() ?? 0);
        if (self::$resolved !== null && self::$resolvedFor === $tid) {
            return self::$resolved;
        }
        $out = self::DEFAULTS;
        try {
            foreach (self::KEYS as $k) {
                $v = (string) Settings::get($k, '');
                if ($v !== '' && self::valid($k, $v)) {
                    $out[$k] = $v;
                }
                if ($tid) {
                    $t = (string) Tenant::setting($k, '');
                    if ($t !== '' && self::valid($k, $t)) {
                        $out[$k] = $t;
                    }
                }
            }
        } catch (Throwable) {
            // χωρίς βάση (π.χ. εγκατάσταση): προεπιλογές
        }
        self::$resolvedFor = $tid;
        return self::$resolved = $out;
    }

    public static function flush(): void
    {
        self::$resolved = null;
    }

    public static function valid(string $key, string $v): bool
    {
        return match ($key) {
            'date_format'   => isset(self::DATE_FORMATS[$v]),
            'time_format'   => isset(self::TIME_FORMATS[$v]),
            'number_format' => isset(self::NUMBER_FORMATS[$v]),
            'timezone'      => in_array($v, DateTimeZone::listIdentifiers(), true),
            default         => false,
        };
    }

    /** Μετατρέπει τις «ελληνικές» μορφές του κώδικα (d/m/Y, d/m, H:i) στις ρυθμισμένες */
    public static function format(string $format): string
    {
        $l = self::get();
        $date = $l['date_format'];
        $short = str_replace('Y', 'y', $date);
        $dm = match ($date) {
            'Y-m-d' => 'm-d',
            'd.m.Y' => 'd.m',
            'd-m-Y' => 'd-m',
            default => 'd/m',
        };
        $time = $l['time_format'];
        $timeSec = $time === 'H:i' ? 'H:i:s' : 'g:i:s A';
        return strtr($format, ['d/m/Y' => $date, 'd/m/y' => $short, 'd/m' => $dm, 'H:i:s' => $timeSec, 'H:i' => $time]);
    }

    /** [δεκαδικό, χιλιάδες] */
    public static function separators(): array
    {
        $n = self::NUMBER_FORMATS[self::get()['number_format']];
        return [$n[0], $n[1]];
    }

    public static function number(float $v, int $decimals = 2): string
    {
        [$dec, $thou] = self::separators();
        return number_format($v, $decimals, $dec, $thou);
    }

    /** Για το JS (window.APP.locale) */
    public static function client(): array
    {
        $l = self::get();
        [$dec, $thou] = self::separators();
        return ['date' => $l['date_format'], 'time' => $l['time_format'], 'decimal' => $dec, 'thousands' => $thou, 'timezone' => date_default_timezone_get()];
    }

    /** Ζώνη ώρας πλατφόρμας από τις ρυθμίσεις (αλλιώς του config), και για τη σύνδεση της βάσης */
    public static function applyTimezone(): void
    {
        try {
            $tz = (string) Settings::get('timezone', '');
        } catch (Throwable) {
            return;
        }
        if ($tz === '' || !self::valid('timezone', $tz) || $tz === date_default_timezone_get()) {
            return;
        }
        date_default_timezone_set($tz);
        try {
            db()->pdo->exec("SET time_zone = '" . date('P') . "'");
        } catch (Throwable) {
            // η σύνδεση θα ρυθμιστεί όταν ανοίξει
        }
    }

    /** Ζώνες ώρας για επιλογή: Ευρώπη πρώτα */
    public static function timezones(): array
    {
        $all = DateTimeZone::listIdentifiers();
        $eu = array_values(array_filter($all, static fn ($z) => str_starts_with($z, 'Europe/')));
        $rest = array_values(array_filter($all, static fn ($z) => !str_starts_with($z, 'Europe/')));
        return ['Ευρώπη' => $eu, 'Υπόλοιπος κόσμος' => $rest];
    }
}
