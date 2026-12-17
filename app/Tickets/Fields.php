<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;
use RuntimeException;

/**
 * Πρόσθετα πεδία tickets: τύποι, εμβέλεια (τμήματα / τύποι), συνθήκες εμφάνισης, υποχρεωτικότητα
 * στη δημιουργία ή πριν την επίλυση. Οι τιμές αποθηκεύονται ως κείμενο (πολλαπλή επιλογή: JSON πίνακας).
 * Στις συνθήκες (εμφάνισης, κανόνων) ένα πεδίο αναφέρεται ως «cf:κλειδί».
 */
final class Fields
{
    public const TYPES = [
        'text'     => 'Κείμενο',
        'textarea' => 'Κείμενο πολλών γραμμών',
        'number'   => 'Αριθμός',
        'date'     => 'Ημερομηνία',
        'select'   => 'Λίστα επιλογών',
        'multi'    => 'Πολλαπλή επιλογή',
        'checkbox' => 'Ναι / Όχι',
        'url'      => 'Σύνδεσμος',
        'email'    => 'Email',
    ];

    public const REQUIRED = [
        'none'   => 'Προαιρετικό',
        'create' => 'Στη δημιουργία',
        'close'  => 'Πριν την επίλυση',
        'always' => 'Στη δημιουργία και πριν την επίλυση',
    ];

    /** Πεδία του ticket που μπορούν να ελέγχουν την εμφάνιση: κλειδί => [ετικέτα, τύπος, πηγή] */
    public const SHOW_FIELDS = [
        'department_id' => ['Τμήμα', 'list', 'departments'],
        'type_id'       => ['Τύπος', 'list', 'types'],
        'priority_id'   => ['Προτεραιότητα', 'list', 'priorities'],
        'category_id'   => ['Κατηγορία', 'list', 'categories'],
        'status_id'     => ['Κατάσταση', 'list', 'statuses'],
        'channel'       => ['Κανάλι', 'select', 'channels'],
    ];

    private static array $cache = [];

    // ================================================================== ορισμοί

    /** Ορισμοί πεδίων του οργανισμού, ανά κλειδί, με τη σειρά τους */
    public static function defs(?int $tid = null, bool $activeOnly = true): array
    {
        $tid ??= (int) Tenant::id();
        if (!isset(self::$cache[$tid])) {
            self::$cache[$tid] = [];
            foreach (db()->all('SELECT * FROM ticket_fields WHERE tenant_id = ? ORDER BY sort, id', [$tid]) as $f) {
                $f['opts'] = self::parseOptions((string) $f['options']);
                $f['show'] = json_decode((string) $f['show_if'], true) ?: [];
                $f['depts'] = self::ids((string) $f['department_ids']);
                $f['types'] = self::ids((string) $f['type_ids']);
                self::$cache[$tid][$f['key']] = $f;
            }
        }
        return $activeOnly ? array_filter(self::$cache[$tid], static fn ($f) => (int) $f['active'] === 1) : self::$cache[$tid];
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function parseOptions(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
            $line = mb_substr(trim($line), 0, 120);
            if ($line !== '' && !in_array($line, $out, true)) {
                $out[] = $line;
            }
        }
        return array_slice($out, 0, 200);
    }

    public static function ids(string $csv): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)))));
    }

    /** Κλειδί από ετικέτα (λατινικά, μικρά, _) */
    public static function slug(string $label): string
    {
        $map = ['α' => 'a', 'ά' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'έ' => 'e', 'ζ' => 'z', 'η' => 'i', 'ή' => 'i', 'θ' => 'th', 'ι' => 'i', 'ί' => 'i', 'ϊ' => 'i', 'ΐ' => 'i',
            'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'ό' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'ύ' => 'y', 'ϋ' => 'y', 'ΰ' => 'y',
            'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o', 'ώ' => 'o'];
        $s = strtr(mb_strtolower(trim($label)), $map);
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '_', $s), '_');
        return mb_substr($s !== '' ? $s : 'field', 0, 50);
    }

    // ================================================================== εμβέλεια & εμφάνιση

    /** Ισχύει για το τμήμα / τύπο του ticket; */
    public static function applies(array $f, array $t): bool
    {
        if ($f['depts'] && !in_array((int) ($t['department_id'] ?? 0), $f['depts'], true)) {
            return false;
        }
        return !$f['types'] || in_array((int) ($t['type_id'] ?? 0), $f['types'], true);
    }

    /** Εμφανίζεται; (εμβέλεια + όλες οι συνθήκες) */
    public static function visible(array $f, array $t, array $values): bool
    {
        if (!self::applies($f, $t)) {
            return false;
        }
        foreach ($f['show'] as $c) {
            if (!self::test($t, $values, $c)) {
                return false;
            }
        }
        return true;
    }

    /** Έλεγχος μίας συνθήκης {f, op, v} με τιμές ticket και πρόσθετων πεδίων */
    public static function test(array $t, array $values, array $c): bool
    {
        $f = (string) ($c['f'] ?? '');
        $op = (string) ($c['op'] ?? '');
        $want = (string) ($c['v'] ?? '');
        if (str_starts_with($f, 'cf:')) {
            $def = self::defs((int) ($t['tenant_id'] ?? Tenant::id()))[substr($f, 3)] ?? null;
            if (!$def) {
                return false;
            }
            $raw = $values[$def['key']] ?? null;
            $list = $def['type'] === 'multi' ? self::multi($raw) : ($raw === null || $raw === '' ? [] : [(string) $raw]);
            if ($def['type'] === 'checkbox') {
                $on = ($raw ?? '') === '1';
                return $op === 'yes' ? $on : ($op === 'no' ? !$on : false);
            }
        } else {
            $list = isset($t[$f]) && $t[$f] !== null && (string) $t[$f] !== '' ? [(string) $t[$f]] : [];
        }
        $lower = array_map('mb_strtolower', $list);
        $wants = array_values(array_filter(array_map(static fn ($s) => mb_strtolower(trim($s)), explode(',', $want)), static fn ($s) => $s !== ''));
        $hit = static function (callable $fn) use ($lower, $wants): bool {
            foreach ($lower as $v) {
                foreach ($wants as $w) {
                    if ($fn($v, $w)) {
                        return true;
                    }
                }
            }
            return false;
        };
        return match ($op) {
            'empty'        => !$list || $list === ['0'],
            'not_empty'    => $list && $list !== ['0'],
            'eq'           => $hit(static fn ($v, $w) => $v === $w),
            'neq'          => !$hit(static fn ($v, $w) => $v === $w),
            'contains'     => $hit(static fn ($v, $w) => str_contains($v, $w)),
            'not_contains' => !$hit(static fn ($v, $w) => str_contains($v, $w)),
            'starts'       => $hit(static fn ($v, $w) => str_starts_with($v, $w)),
            'ends'         => $hit(static fn ($v, $w) => str_ends_with($v, $w)),
            default        => false,
        };
    }

    /** Τύπος συνθήκης ενός πεδίου (για τους τελεστές του επεξεργαστή) */
    public static function condType(array $f): string
    {
        return match ($f['type']) {
            'select', 'multi' => 'select',
            'checkbox' => 'bool',
            default => 'text',
        };
    }

    // ================================================================== τιμές

    public static function multi(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $a = json_decode((string) $raw, true);
        return is_array($a) ? array_values(array_map('strval', $a)) : [(string) $raw];
    }

    /** Τιμές ticket: κλειδί => κείμενο */
    public static function values(int $ticketId): array
    {
        $out = [];
        foreach (db()->all('SELECT f.`key`, v.value FROM ticket_field_values v JOIN ticket_fields f ON f.id = v.field_id WHERE v.ticket_id = ?', [$ticketId]) as $r) {
            $out[$r['key']] = $r['value'];
        }
        return $out;
    }

    /**
     * Κανονικοποίηση τιμής από φόρμα. null = κενό. RuntimeException για μη έγκυρη τιμή.
     */
    public static function clean(array $f, mixed $raw): ?string
    {
        $label = '«' . $f['label'] . '»';
        if ($f['type'] === 'multi') {
            $vals = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : [$raw])), static fn ($v) => $v !== ''));
            foreach ($vals as $v) {
                if (!in_array($v, $f['opts'], true)) {
                    throw new RuntimeException("Μη έγκυρη επιλογή για {$label}.");
                }
            }
            return $vals ? json_encode(array_values(array_unique($vals)), JSON_UNESCAPED_UNICODE) : null;
        }
        if (is_array($raw)) {
            throw new RuntimeException("Μη έγκυρη τιμή για {$label}.");
        }
        $v = trim((string) ($raw ?? ''));
        if ($f['type'] === 'checkbox') {
            return $v === '1' || $v === 'on' || $v === 'true' ? '1' : null;
        }
        if ($v === '') {
            return null;
        }
        switch ($f['type']) {
            case 'number':
                $n = str_replace([' ', ','], ['', '.'], $v);
                if (!is_numeric($n)) {
                    throw new RuntimeException("Το {$label} πρέπει να είναι αριθμός.");
                }
                return (string) (0 + $n);
            case 'date':
                $ts = strtotime($v);
                if ($ts === false) {
                    throw new RuntimeException("Μη έγκυρη ημερομηνία για {$label}.");
                }
                return date('Y-m-d', $ts);
            case 'select':
                if (!in_array($v, $f['opts'], true)) {
                    throw new RuntimeException("Μη έγκυρη επιλογή για {$label}.");
                }
                return $v;
            case 'url':
                if (!preg_match('~^https?://~i', $v)) {
                    $v = 'https://' . $v;
                }
                if (!filter_var($v, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException("Μη έγκυρος σύνδεσμος για {$label}.");
                }
                return mb_substr($v, 0, 1000);
            case 'email':
                if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException("Μη έγκυρο email για {$label}.");
                }
                return mb_strtolower($v);
            case 'textarea':
                return mb_substr($v, 0, 5000);
            default:
                return mb_substr($v, 0, 500);
        }
    }

    /** Τιμή για εμφάνιση */
    public static function display(array $f, ?string $v): string
    {
        if ($v === null || $v === '') {
            return $f['type'] === 'checkbox' ? 'Όχι' : '';
        }
        return match ($f['type']) {
            'checkbox' => $v === '1' ? 'Ναι' : 'Όχι',
            'multi' => implode(', ', self::multi($v)),
            'date' => date('d/m/Y', (int) strtotime($v)),
            default => $v,
        };
    }

    /**
     * Κανονικοποίηση όλων των τιμών μιας φόρμας (cf[κλειδί]) για τα πεδία που ισχύουν.
     * @return array{0: array<string, ?string>, 1: array<string, string>} [τιμές, σφάλματα]
     */
    public static function fromInput(array $t, array $in): array
    {
        $vals = [];
        $errors = [];
        foreach (self::defs((int) $t['tenant_id']) as $k => $f) {
            if (!self::applies($f, $t) || (!array_key_exists($k, $in) && $f['type'] !== 'checkbox' && $f['type'] !== 'multi')) {
                continue;
            }
            try {
                $vals[$k] = self::clean($f, $in[$k] ?? null);
            } catch (RuntimeException $e) {
                $errors['cf_' . $k] = $e->getMessage();
            }
        }
        return [$vals, $errors];
    }

    /** Υποχρεωτικά πεδία που λείπουν (ορατά μόνο) στο στάδιο create|close */
    public static function missing(array $t, array $values, string $stage): array
    {
        $out = [];
        foreach (self::defs((int) $t['tenant_id']) as $k => $f) {
            $need = $f['required'] === 'always' || $f['required'] === $stage;
            if (!$need || !self::visible($f, $t, $values)) {
                continue;
            }
            $v = $values[$k] ?? null;
            if ($v === null || $v === '' || ($f['type'] === 'multi' && !self::multi($v)) || ($f['type'] === 'checkbox' && $v !== '1')) {
                $out[$k] = $f['label'];
            }
        }
        return $out;
    }

    /** Εγγραφή τιμών χωρίς ιστορικό (δημιουργία ticket) */
    public static function store(int $ticketId, int $tid, array $vals): void
    {
        $defs = self::defs($tid, false);
        foreach ($vals as $k => $v) {
            if (!isset($defs[$k])) {
                continue;
            }
            if ($v === null) {
                db()->query('DELETE FROM ticket_field_values WHERE ticket_id = ? AND field_id = ?', [$ticketId, $defs[$k]['id']]);
            } else {
                db()->query('INSERT INTO ticket_field_values (ticket_id, field_id, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$ticketId, $defs[$k]['id'], $v]);
            }
        }
    }

    /**
     * Αλλαγή τιμών σε υπάρχον ticket: ιστορικό, κανόνες «Αλλαγή ticket» (με «Άλλαξε το πεδίο» = cf:κλειδί).
     * @return array<string, array{from: ?string, to: ?string}>
     */
    public static function save(array $t, array $vals, ?int $actor = null): array
    {
        $tid = (int) $t['tenant_id'];
        $defs = self::defs($tid);
        $before = self::values((int) $t['id']);
        $changes = [];
        foreach ($vals as $k => $v) {
            if (!isset($defs[$k]) || (string) ($before[$k] ?? '') === (string) ($v ?? '')) {
                continue;
            }
            $changes[$k] = ['from' => $before[$k] ?? null, 'to' => $v];
        }
        if (!$changes) {
            return [];
        }
        self::store((int) $t['id'], $tid, array_map(static fn ($c) => $c['to'], $changes));
        foreach ($changes as $k => $c) {
            Tickets::event((int) $t['id'], 'field', $defs[$k]['label'], self::display($defs[$k], $c['from']), self::display($defs[$k], $c['to']), $actor);
        }
        db()->query('UPDATE tickets SET updated_at = ?, last_activity_at = ? WHERE id = ?', [now(), now(), $t['id']]);
        $after = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]);
        $cf = [];
        foreach ($changes as $k => $c) {
            $cf['cf:' . $k] = $c;
        }
        Rules::fire('updated', $after, ['changes' => $cf]);
        return $changes;
    }

    /** Πεδία για προβολή ticket: [ορισμός, τιμή, ορατό] για όσα ισχύουν */
    public static function forTicket(array $t, ?array $values = null): array
    {
        $values ??= self::values((int) $t['id']);
        $out = [];
        foreach (self::defs((int) $t['tenant_id']) as $k => $f) {
            if (self::applies($f, $t)) {
                $out[] = ['f' => $f, 'v' => $values[$k] ?? null, 'visible' => self::visible($f, $t, $values)];
            }
        }
        return $out;
    }

    /** Σχήμα πεδίων για το JS (ζωντανή εμφάνιση / απόκρυψη) */
    public static function clientDefs(?int $tid = null): array
    {
        $out = [];
        foreach (self::defs($tid) as $k => $f) {
            $out[$k] = ['type' => $f['type'], 'show' => $f['show'], 'depts' => $f['depts'], 'types' => $f['types']];
        }
        return $out;
    }

    // ================================================================== σύνδεση

    public static function register(): void
    {
        Tickets::$closeChecks[] = static function (array $t, array $changes): ?string {
            $after = array_merge($t, array_intersect_key($changes, $t));
            $missing = self::missing($after, self::values((int) $t['id']), 'close');
            return $missing ? 'Συμπληρώστε πριν την επίλυση: ' . implode(', ', $missing) . '.' : null;
        };
    }
}
