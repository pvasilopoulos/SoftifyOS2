<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Μηχανή δικαιωμάτων (RBAC + ABAC-style overrides)
 *
 *  - Πολλαπλοί ρόλοι ανά χρήστη, με προαιρετική ημερομηνία λήξης
 *  - Κληρονομιά ρόλων (parent_id): ο ρόλος παίρνει όλα τα δικαιώματα των "γονέων" του
 *  - Wildcards: "users.*" καλύπτει κάθε users.xxx, "*" καλύπτει τα πάντα
 *  - Ατομικές εξαιρέσεις ανά χρήστη: allow / deny, με λήξη. Το deny υπερισχύει πάντα.
 *  - Ιεραρχία (level): διαχειρίζεσαι μόνο χρήστες/ρόλους χαμηλότερης βαθμίδας
 *  - Anti-escalation: δεν μπορείς να δώσεις δικαίωμα που δεν έχεις
 */
final class Gate
{
    private static array $cache = [];
    private static ?array $roles = null;

    public static function flush(?int $userId = null): void
    {
        if ($userId === null) {
            self::$cache = [];
            self::$roles = null;
        } else {
            foreach (array_keys(self::$cache) as $k) {
                if (str_starts_with((string) $k, $userId . '|')) {
                    unset(self::$cache[$k]);
                }
            }
        }
    }

    /** Όλοι οι ρόλοι, indexed by id */
    public static function allRoles(): array
    {
        if (self::$roles === null) {
            self::$roles = [];
            foreach (db()->all('SELECT id, name, label, color, level, parent_id, scope FROM roles') as $r) {
                self::$roles[(int) $r['id']] = $r;
            }
        }
        return self::$roles;
    }

    /** Αλυσίδα κληρονομιάς ενός ρόλου: [self, parent, grandparent, ...] */
    public static function roleChain(int $roleId): array
    {
        $all = self::allRoles();
        $chain = [];
        $seen = [];
        while ($roleId && isset($all[$roleId]) && !isset($seen[$roleId])) {
            $seen[$roleId] = true;
            $chain[] = $all[$roleId];
            $roleId = (int) ($all[$roleId]['parent_id'] ?? 0);
        }
        return $chain;
    }

    /**
     * Πλήρης ανάλυση δικαιωμάτων ενός χρήστη.
     * @return array{roles: array, allow: array<string, string[]>, deny: array<string, string[]>, level: int}
     */
    public static function resolve(int $userId): array
    {
        return self::resolveFor($userId, Tenant::id());
    }

    /**
     * Ανάλυση για συγκεκριμένο οργανισμό. tenantId = null → μόνο καθολικοί ρόλοι
     * (χρησιμοποιείται για δικαιώματα πλατφόρμας όπως tenants.*).
     */
    public static function resolveFor(int $userId, ?int $tenantId): array
    {
        $key = $userId . '|' . ($tenantId ?? 0);
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $direct = db()->all(
            'SELECT role_id, 0 AS via_tenant FROM user_roles WHERE user_id = ? AND (expires_at IS NULL OR expires_at > ?)',
            [$userId, now()]
        );
        // Ρόλος μέλους μέσα στον τρέχοντα οργανισμό
        if ($tenantId && ($memberRole = Tenant::memberRoleId($userId, $tenantId))) {
            $direct[] = ['role_id' => $memberRole, 'via_tenant' => 1];
        }

        $roles = [];
        $level = 0;
        foreach ($direct as $d) {
            $chain = self::roleChain((int) $d['role_id']);
            if (!$chain) {
                continue;
            }
            $level = max($level, (int) $chain[0]['level']);
            $path = [];
            foreach ($chain as $i => $role) {
                $path[] = $role['label'];
                $id = (int) $role['id'];
                if (!isset($roles[$id]) || $i === 0) {
                    $roles[$id] = ['role' => $role, 'direct' => $i === 0, 'via' => $path, 'tenant' => (bool) $d['via_tenant']];
                }
            }
        }

        $allow = [];
        $deny = [];
        if ($roles) {
            $ids = array_keys($roles);
            $rows = db()->all(
                'SELECT rp.role_id, p.name FROM role_permissions rp
                 JOIN permissions p ON p.id = rp.permission_id
                 WHERE rp.role_id IN (' . Database::in($ids) . ')',
                $ids
            );
            foreach ($rows as $r) {
                $info = $roles[(int) $r['role_id']];
                // Ασφάλεια: ρόλος που ήρθε από συμμετοχή σε οργανισμό δεν δίνει δικαιώματα πλατφόρμας
                if ($info['tenant'] && !self::isTenantPermission($r['name'])) {
                    continue;
                }
                $prefix = $info['tenant'] ? 'Οργανισμός · ' : '';
                $allow[$r['name']][] = $prefix . ($info['direct']
                    ? 'Ρόλος: ' . $info['role']['label']
                    : 'Κληρονομιά: ' . implode(' → ', $info['via']));
            }
        }

        $overrides = db()->all(
            'SELECT p.name, up.effect FROM user_permissions up
             JOIN permissions p ON p.id = up.permission_id
             WHERE up.user_id = ? AND (up.expires_at IS NULL OR up.expires_at > ?)',
            [$userId, now()]
        );
        foreach ($overrides as $o) {
            if ($o['effect'] === 'deny') {
                $deny[$o['name']][] = 'Ατομική άρνηση';
            } else {
                $allow[$o['name']][] = 'Ατομική παραχώρηση';
            }
        }

        foreach (Modules::deniedPermissions($tenantId) as $p) {
            $deny[$p][] = 'Η ενότητα είναι απενεργοποιημένη στον οργανισμό';
        }

        return self::$cache[$key] = compact('roles', 'allow', 'deny', 'level');
    }

    /** Δικαιώματα που μπορεί να δώσει ένας ρόλος οργανισμού */
    public static function isTenantPermission(string $name): bool
    {
        return $name === 'ai.use'
            || str_starts_with($name, 'crm.') || str_starts_with($name, 'org.') || str_starts_with($name, 'tickets.');
    }

    /** Ταιριάζει ένα (πιθανώς wildcard) δικαίωμα με το ζητούμενο; */
    public static function matches(string $pattern, string $permission): bool
    {
        if ($pattern === '*' || $pattern === $permission) {
            return true;
        }
        if (str_ends_with($pattern, '.*')) {
            return str_starts_with($permission, substr($pattern, 0, -1));
        }
        return false;
    }

    /** Έλεγχος μόνο με καθολικούς ρόλους (χωρίς ρόλο οργανισμού) */
    public static function allowsGlobal(int $userId, string $permission): bool
    {
        return self::check(self::resolveFor($userId, null), $permission);
    }

    public static function allows(int $userId, string $permission): bool
    {
        return self::check(self::resolve($userId), $permission);
    }

    private static function check(array $r, string $permission): bool
    {
        foreach ($r['deny'] as $p => $_) {
            if (self::matches($p, $permission)) {
                return false;
            }
        }
        foreach ($r['allow'] as $p => $_) {
            if (self::matches($p, $permission)) {
                return true;
            }
        }
        return false;
    }

    public static function any(int $userId, array $permissions): bool
    {
        foreach ($permissions as $p) {
            if (self::allows($userId, $p)) {
                return true;
            }
        }
        return false;
    }

    public static function isSuper(int $userId): bool
    {
        $r = self::resolve($userId);
        return isset($r['allow']['*']) && !isset($r['deny']['*']);
    }

    public static function level(int $userId): int
    {
        return self::isSuper($userId) ? PHP_INT_MAX : self::resolve($userId)['level'];
    }

    /** Μπορεί ο actor να διαχειριστεί τον target; (όχι τον εαυτό του, μόνο χαμηλότερη βαθμίδα) */
    public static function canManage(int $actorId, int $targetId): bool
    {
        if ($actorId === $targetId) {
            return false;
        }
        if (self::isSuper($actorId)) {
            return true;
        }
        return !self::isSuper($targetId) && self::level($actorId) > self::level($targetId);
    }

    /** Μπορεί ο actor να αναθέσει / επεξεργαστεί αυτόν τον ρόλο; */
    public static function canAssignRole(int $actorId, array $role): bool
    {
        return self::isSuper($actorId) || (int) $role['level'] < self::level($actorId);
    }

    /**
     * Εξήγηση για κάθε δικαίωμα: αν δίνεται και από πού.
     * @param array $permissions rows από τον πίνακα permissions
     */
    public static function explain(int $userId, array $permissions): array
    {
        $r = self::resolve($userId);
        $out = [];
        foreach ($permissions as $perm) {
            $name = $perm['name'];
            $sources = [];
            $deniedBy = [];
            foreach ($r['allow'] as $p => $src) {
                if (self::matches($p, $name)) {
                    foreach ($src as $s) {
                        $sources[] = $p === $name ? $s : "{$s} ({$p})";
                    }
                }
            }
            foreach ($r['deny'] as $p => $src) {
                if (self::matches($p, $name)) {
                    foreach ($src as $s) {
                        $deniedBy[] = $p === $name ? $s : "{$s} ({$p})";
                    }
                }
            }
            $out[$name] = [
                'granted'   => $sources && !$deniedBy,
                'sources'   => array_values(array_unique($sources)),
                'denied_by' => array_values(array_unique($deniedBy)),
            ];
        }
        return $out;
    }
}
