<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Auth;
use App\Core\Tenant;

/**
 * Ρυθμίσεις πλοήγησης: καρτέλες εφαρμογής και πώς ανοίγουν οι εγγραφές.
 * Συγχώνευση ανά ρύθμιση: προεπιλογή → οργανισμός → ρόλος → χρήστης.
 * Οι επιλογές που κάνει ο ίδιος ο χρήστης (personal) ισχύουν μόνο αν η ρύθμιση δεν είναι κλειδωμένη.
 */
final class NavPrefs
{
    public const SCOPES = ['tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης'];

    /** Πού ανοίγει μια εγγραφή όταν πατάτε σύνδεσμο προς αυτήν */
    public const RECORD_OPEN = [
        'same'        => ['Στην ίδια καρτέλα', 'Η εγγραφή αντικαθιστά την τρέχουσα σελίδα.'],
        'app_tab'     => ['Σε νέα καρτέλα της εφαρμογής', 'Ανοίγει νέα καρτέλα στη γραμμή καρτελών· η λίστα μένει ανοιχτή.'],
        'browser_tab' => ['Σε νέα καρτέλα του browser', 'Ανοίγει νέα καρτέλα/παράθυρο του browser.'],
    ];

    public const MAX_TABS = [5, 8, 10, 15, 20];

    /** key => [ετικέτα, τύπος, προεπιλογή] */
    public const SETTINGS = [
        'tabs'        => ['Καρτέλες εφαρμογής', 'bool', true],
        'record_open' => ['Άνοιγμα εγγραφών', 'enum', 'same'],
        'max_tabs'    => ['Μέγιστος αριθμός καρτελών', 'int', 10],
        'restore'     => ['Διατήρηση καρτελών μετά την αποσύνδεση', 'bool', true],
    ];

    /** Ρυθμίσεις που μπορεί να αλλάξει ο ίδιος ο χρήστης (αν δεν κλειδωθούν) */
    public const PERSONAL = ['tabs', 'record_open'];

    private static array $cache = [];

    public static function defaults(): array
    {
        return array_map(static fn ($s) => $s[2], self::SETTINGS);
    }

    public static function layer(string $scope, int $scopeId, ?int $tenantId = null): ?array
    {
        $tenantId ??= Tenant::id();
        if (!$tenantId) {
            return null;
        }
        $raw = db()->value('SELECT config FROM crm_nav_prefs WHERE tenant_id = ? AND scope = ? AND scope_id = ?',
            [$tenantId, $scope, $scope === 'tenant' ? 0 : $scopeId]);
        $cfg = $raw ? json_decode((string) $raw, true) : null;
        return is_array($cfg) ? $cfg : null;
    }

    /** Κρατά μόνο έγκυρες τιμές: ['values' => …, 'lock' => …, 'personal' => …] */
    public static function sanitize(array $in): array
    {
        $out = [];
        foreach ((array) ($in['values'] ?? []) as $k => $v) {
            if (($c = self::clean($k, $v)) !== null) {
                $out['values'][$k] = $c;
            }
        }
        foreach ((array) ($in['personal'] ?? []) as $k => $v) {
            if (in_array($k, self::PERSONAL, true) && ($c = self::clean($k, $v)) !== null) {
                $out['personal'][$k] = $c;
            }
        }
        foreach (self::PERSONAL as $k) {
            if (!empty($in['lock'][$k])) {
                $out['lock'][$k] = true;
            }
        }
        return $out;
    }

    private static function clean(string $key, mixed $v): mixed
    {
        if (!isset(self::SETTINGS[$key]) || $v === '' || $v === null) {
            return null;
        }
        return match ($key) {
            'tabs', 'restore' => in_array($v, [true, 1, '1', 'true', 'on'], true),
            'record_open'     => isset(self::RECORD_OPEN[$v]) ? (string) $v : null,
            'max_tabs'        => in_array((int) $v, self::MAX_TABS, true) ? (int) $v : null,
            default           => null,
        };
    }

    public static function save(string $scope, int $scopeId, array $config): void
    {
        $tid = (int) Tenant::id();
        $scopeId = $scope === 'tenant' ? 0 : $scopeId;
        $config = self::sanitize($config);
        if (!$config) {
            self::delete($scope, $scopeId);
            return;
        }
        db()->query(
            'INSERT INTO crm_nav_prefs (tenant_id, scope, scope_id, config, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE config = VALUES(config), updated_by = VALUES(updated_by), updated_at = NOW()',
            [$tid, $scope, $scopeId, json_encode($config, JSON_UNESCAPED_UNICODE), Auth::id()]
        );
        self::$cache = [];
    }

    public static function delete(string $scope, int $scopeId): void
    {
        db()->query('DELETE FROM crm_nav_prefs WHERE tenant_id = ? AND scope = ? AND scope_id = ?',
            [(int) Tenant::id(), $scope, $scope === 'tenant' ? 0 : $scopeId]);
        self::$cache = [];
    }

    /** Επίπεδα με ρυθμίσεις, για τη λίστα «Ενεργές παρακάμψεις» */
    public static function overrides(): array
    {
        return db()->all(
            'SELECT p.scope, p.scope_id, p.updated_at, r.label AS role_label, u.name AS user_name, ub.name AS updated_by_name
             FROM crm_nav_prefs p
             LEFT JOIN roles r ON p.scope = \'role\' AND r.id = p.scope_id
             LEFT JOIN users u ON p.scope = \'user\' AND u.id = p.scope_id
             LEFT JOIN users ub ON ub.id = p.updated_by
             WHERE p.tenant_id = ?
             ORDER BY FIELD(p.scope, \'tenant\', \'role\', \'user\'), r.label, u.name',
            [(int) Tenant::id()]
        );
    }

    /**
     * Τελικές ρυθμίσεις με την προέλευση κάθε τιμής.
     * @param bool     $withUser false = τι κληρονομεί ο χρήστης (χωρίς το δικό του επίπεδο)
     * @param int|null $roleId   -1 = χωρίς ρόλο (μόνο οργανισμός)
     */
    public static function resolve(?int $userId = null, bool $withUser = true, ?int $roleId = null): array
    {
        $userId ??= (int) Auth::id();
        $tid = (int) Tenant::id();
        $roleId ??= $tid ? ListViews::roleOf($userId) : null;
        $key = "{$tid}:{$userId}:" . (int) $withUser . ':' . (int) $roleId;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $values = self::defaults();
        $source = array_fill_keys(array_keys($values), 'default');
        $lock = [];
        $lockSrc = [];
        $layers = $tid ? [
            'tenant' => self::layer('tenant', 0),
            'role'   => $roleId > 0 ? self::layer('role', $roleId) : null,
            'user'   => $withUser && $userId ? self::layer('user', $userId) : null,
        ] : [];
        foreach ($layers as $scope => $layer) {
            if (!$layer) {
                continue;
            }
            $layer = self::sanitize($layer);
            foreach ($layer['values'] ?? [] as $k => $v) {
                $values[$k] = $v;
                $source[$k] = $scope;
            }
            if ($scope === 'user') {
                foreach ($layer['personal'] ?? [] as $k => $v) {
                    if (empty($lock[$k])) {
                        $values[$k] = $v;
                        $source[$k] = 'mine';
                    }
                }
            } else {
                foreach ($layer['lock'] ?? [] as $k => $on) {
                    $lock[$k] = true;
                    $lockSrc[$k] = $scope;
                }
            }
        }
        if (!$values['tabs'] && $values['record_open'] === 'app_tab') {
            $values['record_open'] = 'same';
        }
        return self::$cache[$key] = ['values' => $values, 'source' => $source, 'lock' => $lock, 'lockSource' => $lockSrc, 'layers' => $layers];
    }

    /** Ό,τι χρειάζεται το JS των καρτελών */
    public static function forClient(): array
    {
        $r = self::resolve();
        $tid = (int) Tenant::id();
        return $r['values'] + [
            'lock'     => array_keys($r['lock']),
            'source'   => $r['source'],
            'personal' => (bool) $tid,
            'store'    => 'softify.tabs.' . (int) Auth::id() . '.' . $tid,
            'session'  => substr(sha1(session_id() ?: ''), 0, 12),
            'saveUrl'  => $tid ? url('/crm/navigation/mine') : null,
            'adminUrl' => $tid && can('crm.customize') ? url('/crm/navigation') : null,
            'home'     => url($tid && can('crm.dashboard') ? '/crm' : '/'),
        ];
    }

    public static function scopeLabel(string $s): string
    {
        return ['default' => 'Προεπιλογή εφαρμογής', 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης', 'mine' => 'Δική του επιλογή'][$s] ?? $s;
    }
}
