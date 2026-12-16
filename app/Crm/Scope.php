<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Tenant;

/**
 * Ορατότητα εγγραφών μέσα στον οργανισμό:
 *   all  (crm.scope.all)  → όλες οι εγγραφές
 *   team (crm.scope.team) → δικές μου + των μελών των ομάδων μου
 *   own  (προεπιλογή)     → μόνο δικές μου
 * Εγγραφές χωρίς υπεύθυνο (owner NULL) είναι ορατές σε όλους.
 */
final class Scope
{
    private static array $cache = [];

    public static function level(): string
    {
        if (can('crm.scope.all')) {
            return 'all';
        }
        if (can('crm.scope.team')) {
            return 'team';
        }
        return 'own';
    }

    public static function label(?string $level = null): string
    {
        return ['all' => 'Όλος ο οργανισμός', 'team' => 'Η ομάδα μου', 'own' => 'Μόνο δικές μου'][$level ?? self::level()];
    }

    /** null = χωρίς περιορισμό, αλλιώς λίστα user ids που επιτρέπονται */
    public static function userIds(): ?array
    {
        $uid = (int) Auth::id();
        $tid = (int) Tenant::id();
        $key = $uid . '|' . $tid;
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $level = self::level();
        if ($level === 'all') {
            return self::$cache[$key] = null;
        }
        $ids = [$uid];
        if ($level === 'team') {
            $rows = db()->all(
                'SELECT DISTINCT m2.user_id FROM crm_team_members m1
                 JOIN crm_teams t ON t.id = m1.team_id AND t.tenant_id = ?
                 JOIN crm_team_members m2 ON m2.team_id = m1.team_id
                 WHERE m1.user_id = ?',
                [$tid, $uid]
            );
            foreach ($rows as $r) {
                $ids[] = (int) $r['user_id'];
            }
        }
        return self::$cache[$key] = array_values(array_unique($ids));
    }

    /**
     * SQL φίλτρο ορατότητας. Π.χ. [$sql, $params] = Scope::sql('c.owner_id');
     * Για δραστηριότητες: Scope::sql('a.assigned_to', 'a.created_by')
     * @return array{0: string, 1: array}
     */
    public static function sql(string $column, ?string $altColumn = null): array
    {
        $ids = self::userIds();
        if ($ids === null) {
            return ['1=1', []];
        }
        $in = Database::in($ids);
        if ($altColumn) {
            return ["(({$column} IS NULL AND {$altColumn} IS NULL) OR {$column} IN ({$in}) OR {$altColumn} IN ({$in}))", [...$ids, ...$ids]];
        }
        return ["({$column} IS NULL OR {$column} IN ({$in}))", $ids];
    }

    public static function canSee(mixed $ownerId, mixed $altId = null): bool
    {
        $ids = self::userIds();
        if ($ids === null) {
            return true;
        }
        if (($ownerId === null || $ownerId === '') && ($altId === null || $altId === '')) {
            return true;
        }
        return in_array((int) $ownerId, $ids, true) || ($altId !== null && in_array((int) $altId, $ids, true));
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
