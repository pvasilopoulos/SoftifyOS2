<?php
declare(strict_types=1);

namespace App\Actions;

/**
 * Από πού ξεκίνησε η τρέχουσα ενέργεια PHP. Μέσα στο run() μιας ενέργειας:
 *
 *   Context::source()   // 'button' | 'automation'
 *   Context::event()    // π.χ. 'deal.won' (μόνο από αυτοματισμό)
 *   Context::changes()  // ['amount' => ['from' => 100, 'to' => 200], ...]
 *   Context::rule()     // όνομα κανόνα ή κουμπιού
 *
 * Μια ενέργεια μπορεί να επιστρέψει 'values' => ['κλειδί' => τιμή]· αν δηλώσει και
 * outputs(): array (κλειδί => ετικέτα), οι τιμές γράφονται σε πεδία που ορίζονται στις ρυθμίσεις
 * και είναι διαθέσιμες στις επόμενες ενέργειες ως {php.κλειδί}.
 */
final class Context
{
    private static array $stack = [];

    public static function push(string $source, string $rule, ?string $event = null, array $changes = []): void
    {
        self::$stack[] = compact('source', 'rule', 'event', 'changes');
    }

    public static function pop(): void
    {
        array_pop(self::$stack);
    }

    private static function top(): array
    {
        return self::$stack[count(self::$stack) - 1] ?? ['source' => 'button', 'rule' => '', 'event' => null, 'changes' => []];
    }

    public static function source(): string
    {
        return self::top()['source'];
    }

    public static function event(): ?string
    {
        return self::top()['event'];
    }

    public static function changes(): array
    {
        return self::top()['changes'];
    }

    public static function rule(): string
    {
        return self::top()['rule'];
    }

    /** Έξοδοι που δηλώνει μια ενέργεια (κλειδί => ετικέτα) */
    public static function outputs(RecordAction $a): array
    {
        return method_exists($a, 'outputs') ? (array) $a->outputs() : [];
    }
}
