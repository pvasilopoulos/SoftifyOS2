<?php
declare(strict_types=1);

namespace App\Actions;

/**
 * Βρίσκει τις ενέργειες προγραμματιστή: κάθε app/Actions/*Action.php με κλάση RecordAction.
 * Κλειδί = όνομα αρχείου χωρίς «Action», σε snake_case (CompanySummaryAction → company_summary).
 */
final class Registry
{
    /** @var array<string, RecordAction>|null */
    private static ?array $all = null;

    /** @return array<string, RecordAction> */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        self::$all = [];
        foreach (glob(__DIR__ . '/*Action.php') ?: [] as $file) {
            $base = basename($file, '.php');
            if ($base === 'RecordAction') {
                continue;
            }
            $class = __NAMESPACE__ . '\\' . $base;
            if (class_exists($class) && is_subclass_of($class, RecordAction::class)) {
                $key = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', substr($base, 0, -6)));
                self::$all[$key] = new $class();
            }
        }
        ksort(self::$all);
        return self::$all;
    }

    public static function get(string $key): ?RecordAction
    {
        return self::all()[$key] ?? null;
    }
}
