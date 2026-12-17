<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;

/** Λίστες tickets του οργανισμού (με cache ανά αίτημα): τμήματα, καταστάσεις, προτεραιότητες, τύποι, κατηγορίες, αιτίες */
final class Lists
{
    public const TABLES = [
        'statuses'    => 'ticket_statuses',
        'priorities'  => 'ticket_priorities',
        'types'       => 'ticket_types',
        'categories'  => 'ticket_categories',
        'resolutions' => 'ticket_resolutions',
        'departments' => 'ticket_departments',
    ];

    /** Κατηγορίες κατάστασης: κλειδί => [ετικέτα, ανοιχτό;] */
    public const STATUS_CATEGORIES = [
        'new'     => ['Νέο', true],
        'open'    => ['Ανοιχτό', true],
        'pending' => ['Σε αναμονή', true],
        'solved'  => ['Επιλυμένο', false],
        'closed'  => ['Κλειστό', false],
    ];

    public const TYPE_KINDS = ['request' => 'Αίτημα', 'incident' => 'Βλάβη', 'question' => 'Ερώτηση', 'problem' => 'Πρόβλημα', 'change' => 'Αλλαγή'];

    public const CHANNELS = [
        'internal' => ['Εσωτερικό', 'user'], 'email' => ['Email', 'mail'], 'phone' => ['Τηλέφωνο', 'phone'],
        'portal' => ['Πύλη πελατών', 'globe'], 'web' => ['Φόρμα site', 'external'], 'chat' => ['Μηνύματα', 'message'],
    ];

    private static array $cache = [];

    /** @return array<int, array> id => γραμμή */
    public static function get(string $list, bool $activeOnly = false): array
    {
        $tid = (int) Tenant::id();
        $key = $tid . $list;
        if (!isset(self::$cache[$key])) {
            Setup::ensure($tid);
            $rows = db()->all('SELECT * FROM ' . self::TABLES[$list] . ' WHERE tenant_id = ? ORDER BY sort, id', [$tid]);
            self::$cache[$key] = array_column($rows, null, 'id');
        }
        return $activeOnly ? array_filter(self::$cache[$key], static fn ($r) => (int) $r['active'] === 1) : self::$cache[$key];
    }

    public static function one(string $list, mixed $id): ?array
    {
        return $id ? (self::get($list)[(int) $id] ?? null) : null;
    }

    public static function name(string $list, mixed $id, string $fallback = '—'): string
    {
        return (string) (self::one($list, $id)['name'] ?? $fallback);
    }

    public static function defaultId(string $list): ?int
    {
        foreach (self::get($list, true) as $r) {
            if (!empty($r['is_default'])) {
                return (int) $r['id'];
            }
        }
        $first = array_key_first(self::get($list, true));
        return $first ? (int) $first : null;
    }

    /** Πρώτη ενεργή κατάσταση μιας κατηγορίας (new / open / pending / solved / closed) */
    public static function statusFor(string $category): ?int
    {
        $rows = array_filter(self::get('statuses', true), static fn ($r) => $r['category'] === $category);
        foreach ($rows as $r) {
            if (!empty($r['is_default'])) {
                return (int) $r['id'];
            }
        }
        return $rows ? (int) array_key_first($rows) : null;
    }

    public static function isOpenCategory(string $c): bool
    {
        return self::STATUS_CATEGORIES[$c][1] ?? false;
    }

    /** Σήμα (badge) για κατάσταση / προτεραιότητα / τμήμα */
    public static function badge(string $list, mixed $id): string
    {
        $r = self::one($list, $id);
        if (!$r) {
            return '<span class="tk-badge">—</span>';
        }
        $c = preg_match('/^#[0-9a-f]{3,8}$/i', (string) $r['color']) ? $r['color'] : '#64748b';
        return '<span class="tk-badge" style="--c:' . e($c) . '">' . e($r['name']) . '</span>';
    }

    /** <option>s για μια λίστα */
    public static function options(string $list, mixed $selected = null, bool $empty = true, string $emptyLabel = '—'): string
    {
        $html = $empty ? '<option value="">' . e($emptyLabel) . '</option>' : '';
        foreach (self::get($list) as $id => $r) {
            if (!(int) $r['active'] && (int) $selected !== $id) {
                continue;
            }
            $label = $list === 'categories' && $r['parent_id'] ? '— ' . $r['name'] : $r['name'];
            $html .= '<option value="' . $id . '"' . ((int) $selected === $id ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        return $html;
    }

    /** Κατηγορίες σε σειρά δέντρου (γονικές και μετά τα παιδιά τους) */
    public static function categoryTree(?int $department = null): array
    {
        $all = array_filter(self::get('categories', true), static fn ($c) => $department === null || !$c['department_id'] || (int) $c['department_id'] === $department);
        $out = [];
        foreach ($all as $c) {
            if (!$c['parent_id']) {
                $out[] = $c + ['depth' => 0];
                foreach ($all as $ch) {
                    if ((int) $ch['parent_id'] === (int) $c['id']) {
                        $out[] = $ch + ['depth' => 1];
                    }
                }
            }
        }
        return $out;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
