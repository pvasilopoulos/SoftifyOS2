<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Auth;
use App\Core\Gate;
use App\Core\Tenant;

/**
 * Διατάξεις της αρχικής: χρήστης → ρόλος → οργανισμός → προεπιλογή εφαρμογής.
 * Ο οργανισμός ή ένας ρόλος μπορεί να «κλειδώσει» τη διάταξή του: τότε οι χρήστες δεν την αλλάζουν.
 */
final class Layouts
{
    public const DEFAULT = [
        ['today', 12], ['crm_kpis', 12], ['my_tasks', 6], ['agenda', 6], ['funnel', 6], ['closing_soon', 6],
        ['unpaid_invoices', 6], ['revenue', 6], ['quick_actions', 4], ['my_numbers', 4], ['top_customers', 4],
        ['users_stats', 12], ['login_chart', 8], ['roles', 4], ['recent_activity', 6], ['security', 6],
    ];

    public const SCOPES = ['user' => 'Μόνο για μένα', 'role' => 'Ρόλος', 'org' => 'Όλος ο οργανισμός'];

    private static function tid(): int
    {
        return (int) (Tenant::id() ?? 0);
    }

    /** Μπορεί να ορίζει διατάξεις ρόλων/οργανισμού */
    public static function canManage(): bool
    {
        return can('org.settings') || Gate::isSuper((int) Auth::id());
    }

    /** Ο ρόλος του χρήστη για τη διάταξη: ρόλος μέλους στον οργανισμό, αλλιώς ο ισχυρότερος άμεσος ρόλος */
    public static function roleId(int $uid): ?int
    {
        if ($rid = Tenant::memberRoleId($uid, Tenant::id())) {
            return $rid;
        }
        $best = null;
        foreach (Gate::resolve($uid)['roles'] as $r) {
            if (!empty($r['direct']) && ($best === null || (int) $r['role']['level'] > (int) $best['level'])) {
                $best = $r['role'];
            }
        }
        return $best ? (int) $best['id'] : null;
    }

    public static function get(string $scope, int $scopeId): ?array
    {
        $row = db()->first('SELECT * FROM dashboard_layouts WHERE tenant_id = ? AND scope = ? AND scope_id = ?', [self::tid(), $scope, $scopeId]);
        if (!$row) {
            return null;
        }
        $row['widgets'] = json_decode((string) $row['widgets'], true) ?: [];
        return $row;
    }

    /**
     * Η διάταξη που βλέπει ο χρήστης.
     * @return array{widgets: array, source: string, locked: bool, role_id: ?int, has_own: bool}
     */
    public static function resolve(int $uid): array
    {
        $rid = self::roleId($uid);
        $org = self::get('org', 0);
        $role = $rid ? self::get('role', $rid) : null;
        $own = self::get('user', $uid);
        $pick = match (true) {
            $org && $org['locked']   => [$org, 'org', true],
            $role && $role['locked'] => [$role, 'role', true],
            (bool) $own              => [$own, 'user', false],
            (bool) $role             => [$role, 'role', false],
            (bool) $org              => [$org, 'org', false],
            default                  => [null, 'default', false],
        };
        $widgets = $pick[0]['widgets'] ?? self::defaults();
        return ['widgets' => self::visible($widgets), 'source' => $pick[1], 'locked' => $pick[2], 'role_id' => $rid, 'has_own' => (bool) $own];
    }

    public static function defaults(): array
    {
        return array_map(static fn ($d) => ['key' => $d[0], 'size' => $d[1], 'settings' => []], self::DEFAULT);
    }

    /** Μόνο όσα widgets επιτρέπονται στον χρήστη */
    public static function visible(array $widgets): array
    {
        return array_values(array_filter($widgets, static fn ($w) => Widgets::allowed((string) ($w['key'] ?? ''))));
    }

    public static function sanitize(mixed $in): array
    {
        $out = [];
        foreach (array_slice(is_array($in) ? array_values($in) : [], 0, 40) as $w) {
            $key = is_array($w) ? (string) ($w['key'] ?? '') : '';
            if (!Widgets::exists($key)) {
                continue;
            }
            $size = (int) ($w['size'] ?? 6);
            $out[] = [
                'key'      => $key,
                'size'     => isset(Widgets::SIZES[$size]) ? $size : Widgets::ALL[$key][5],
                'settings' => Widgets::cleanSettings($key, $w['settings'] ?? []),
            ];
        }
        return $out;
    }

    public static function save(string $scope, int $scopeId, array $widgets, bool $locked): void
    {
        db()->query(
            'INSERT INTO dashboard_layouts (tenant_id, scope, scope_id, widgets, locked, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE widgets = VALUES(widgets), locked = VALUES(locked), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [self::tid(), $scope, $scopeId, json_encode($widgets, JSON_UNESCAPED_UNICODE), $scope === 'user' ? 0 : (int) $locked, Auth::id(), now(), now()]
        );
    }

    public static function reset(string $scope, int $scopeId): void
    {
        db()->delete('dashboard_layouts', 'tenant_id = ? AND scope = ? AND scope_id = ?', [self::tid(), $scope, $scopeId]);
    }

    /** Ποιες διατάξεις υπάρχουν (για την επιλογή «Επεξεργασία για») */
    public static function overview(): array
    {
        $rows = db()->all('SELECT scope, scope_id, locked, updated_at FROM dashboard_layouts WHERE tenant_id = ? AND scope IN (\'org\', \'role\')', [self::tid()]);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['scope'] . ':' . $r['scope_id']] = ['locked' => (bool) $r['locked'], 'updated_at' => $r['updated_at']];
        }
        return $out;
    }
}
