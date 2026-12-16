<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Gate;
use App\Core\Session;

final class PermissionController extends Controller
{
    public function index(): void
    {
        $roles = db()->all('SELECT * FROM roles ORDER BY level DESC, label');
        $permissions = db()->all(
            'SELECT p.*, (SELECT COUNT(*) FROM role_permissions rp WHERE rp.permission_id = p.id) AS roles_count,
                    (SELECT COUNT(*) FROM user_permissions up WHERE up.permission_id = p.id) AS overrides_count
             FROM permissions p ORDER BY p.module, p.name'
        );

        $grid = [];
        foreach (db()->all('SELECT role_id, permission_id FROM role_permissions') as $r) {
            $grid[(int) $r['role_id']][(int) $r['permission_id']] = true;
        }

        // Κληρονομημένα (από γονικούς ρόλους) και καλυπτόμενα από wildcard
        $names = array_column($permissions, 'name', 'id');
        $effective = [];
        foreach ($roles as $role) {
            $rid = (int) $role['id'];
            foreach (Gate::roleChain($rid) as $i => $ancestor) {
                foreach (array_keys($grid[(int) $ancestor['id']] ?? []) as $grantedId) {
                    $granted = $names[$grantedId] ?? '';
                    foreach ($names as $pid => $name) {
                        if (!isset($effective[$rid][$pid]) && Gate::matches($granted, $name) && ($i > 0 || $grantedId !== $pid)) {
                            $effective[$rid][$pid] = $i > 0 ? 'Κληρονομείται από ' . $ancestor['label'] : "Μέσω {$granted}";
                        }
                    }
                }
            }
        }

        // Ομαδοποίηση: ενότητα → πόρος → δικαιώματα (το «όλα» πρώτο, μετά προβολή, δημιουργία…)
        $order = array_flip(self::MODULE_ORDER);
        $actionOrder = array_flip(array_keys(self::ACTIONS));
        $tree = [];
        foreach ($permissions as $p) {
            $p['action'] = self::actionOf($p['name']);
            $tree[$p['module']][self::resourceOf($p['name'])][] = $p;
        }
        uksort($tree, static fn ($a, $b) => [($order[$a] ?? 99), $a] <=> [($order[$b] ?? 99), $b]);
        $grouped = [];
        foreach ($tree as $module => $resources) {
            // Πόροι με ένα μόνο δικαίωμα πάνε στα «Γενικά» της ενότητας
            $merged = [];
            foreach ($resources as $res => $list) {
                $key = count($resources) > 1 && count($list) === 1 ? '_general' : $res;
                $merged[$key] = array_merge($merged[$key] ?? [], $list);
            }
            uksort($merged, static fn ($a, $b) => [$a === '_general', $a] <=> [$b === '_general', $b]);
            foreach ($merged as $res => $list) {
                usort($list, static fn ($x, $y) => [$actionOrder[$x['action']], $x['name']] <=> [$actionOrder[$y['action']], $y['name']]);
                $wild = array_values(array_filter($list, static fn ($p) => $p['action'] === 'all'));
                $label = self::RESOURCES[$res] ?? ($wild ? trim(explode(':', $wild[0]['label'])[0]) : module_label((string) $module));
                $grouped[$module][$res] = ['label' => $label, 'perms' => $list];
            }
        }

        $actor = $this->userId();
        view('permissions/index', [
            'title'     => 'Δικαιώματα',
            'roles'     => $roles,
            'grouped'   => $grouped,
            'actions'   => self::ACTIONS,
            'total'     => count($permissions),
            'overrides' => (int) db()->value('SELECT COUNT(DISTINCT user_id) FROM user_permissions'),
            'grid'      => $grid,
            'effective' => $effective,
            'canManage' => can('permissions.manage'),
            'editable'  => fn (array $role, string $perm) => can('permissions.manage')
                && $role['name'] !== 'super_admin'
                && Gate::canAssignRole($actor, $role)
                && Gate::allows($actor, $perm),
            'modules'   => array_keys($grouped),
        ]);
    }

    /** Σειρά ενοτήτων στη σελίδα */
    private const MODULE_ORDER = ['system', 'dashboard', 'crm', 'billing', 'files', 'm365', 'ai', 'org', 'users', 'roles', 'permissions', 'audit', 'settings', 'security', 'api', 'tenants'];

    /** Τύποι ενέργειας (για φίλτρο και σειρά) */
    public const ACTIONS = [
        'all'    => 'Πλήρης πρόσβαση (*)',
        'view'   => 'Προβολή',
        'create' => 'Δημιουργία',
        'edit'   => 'Επεξεργασία',
        'delete' => 'Διαγραφή',
        'export' => 'Εξαγωγή / εισαγωγή',
        'manage' => 'Διαχείριση / ρυθμίσεις',
        'other'  => 'Ειδικές ενέργειες',
    ];

    private const RESOURCES = [
        '_general'   => 'Γενικά',
        'companies'  => 'Πελάτες (εταιρείες)',
        'contacts'   => 'Επαφές',
        'deals'      => 'Ευκαιρίες',
        'activities' => 'Δραστηριότητες',
        'products'   => 'Προϊόντα',
        'quotes'     => 'Προσφορές',
        'invoices'   => 'Τιμολόγια',
        'billing'    => 'Τιμολόγηση (γενικά)',
        'scope'      => 'Ορατότητα δεδομένων',
    ];

    private static function resourceOf(string $name): string
    {
        $parts = explode('.', $name);
        return $parts[0] === 'crm' && count($parts) >= 3 ? $parts[1] : $parts[0];
    }

    private static function actionOf(string $name): string
    {
        $last = substr(strrchr('.' . $name, '.'), 1);
        return match (true) {
            $last === '*'                                         => 'all',
            in_array($last, ['view', 'dashboard'], true)          => 'view',
            $last === 'create'                                    => 'create',
            in_array($last, ['edit', 'assign_roles'], true)       => 'edit',
            in_array($last, ['delete', 'cancel'], true)           => 'delete',
            in_array($last, ['export', 'import'], true)           => 'export',
            in_array($last, ['manage', 'customize', 'settings', 'manage_permissions', 'menu', 'members'], true) => 'manage',
            default                                               => 'other',
        };
    }

    /** AJAX: εναλλαγή δικαιώματος σε ρόλο */
    public function toggle(): void
    {
        $role = db()->first('SELECT * FROM roles WHERE id = ?', [(int) input('role_id')]);
        $perm = db()->first('SELECT * FROM permissions WHERE id = ?', [(int) input('permission_id')]);
        $grant = filter_var(input('granted'), FILTER_VALIDATE_BOOLEAN);
        $actor = $this->userId();

        if (!$role || !$perm) {
            json(['error' => 'Δεν βρέθηκε'], 404);
        }
        if ($role['name'] === 'super_admin') {
            json(['error' => 'Ο Super Admin έχει πάντα πλήρη πρόσβαση.'], 422);
        }
        if (!Gate::canAssignRole($actor, $role)) {
            json(['error' => 'Ο ρόλος είναι ίσης ή ανώτερης βαθμίδας από τη δική σας.'], 403);
        }
        if (!Gate::allows($actor, $perm['name'])) {
            json(['error' => 'Δεν μπορείτε να διαχειριστείτε δικαίωμα που δεν έχετε.'], 403);
        }

        if ($grant) {
            db()->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$role['id'], $perm['id']]);
        } else {
            db()->delete('role_permissions', 'role_id = ? AND permission_id = ?', [$role['id'], $perm['id']]);
        }
        Gate::flush();
        Audit::log(
            $grant ? 'permission.granted' : 'permission.revoked',
            ($grant ? 'Παραχώρηση ' : 'Αφαίρεση ') . "{$perm['name']} " . ($grant ? 'στον' : 'από τον') . " ρόλο {$role['label']}",
            'role',
            $role['id'],
            ['permission' => $perm['name']]
        );
        json(['ok' => true, 'message' => ($grant ? 'Δόθηκε: ' : 'Αφαιρέθηκε: ') . $perm['label'] . ' → ' . $role['label']]);
    }

    public function store(): void
    {
        $data = $this->validate([
            'name'        => 'required|permission|max:100|unique:permissions,name',
            'label'       => 'required|max:150',
            'module'      => 'required|slug|max:50',
            'description' => 'nullable|max:255',
        ]);
        $id = db()->insert('permissions', [
            'name'        => $data['name'],
            'label'       => $data['label'],
            'module'      => $data['module'],
            'description' => $data['description'],
            'created_at'  => now(),
        ]);
        Audit::log('permission.created', "Νέο δικαίωμα {$data['name']}", 'permission', $id);
        Session::toast('success', 'Το δικαίωμα δημιουργήθηκε.');
        redirect('/permissions');
    }

    public function destroy(string $id): void
    {
        $perm = db()->first('SELECT * FROM permissions WHERE id = ?', [(int) $id]) ?? abort(404);
        if ($perm['is_system']) {
            Session::toast('error', 'Τα δικαιώματα συστήματος δεν διαγράφονται.');
            back();
        }
        db()->delete('permissions', 'id = ?', [$perm['id']]);
        Gate::flush();
        Audit::log('permission.deleted', "Διαγραφή δικαιώματος {$perm['name']}", 'permission', $perm['id']);
        Session::toast('success', 'Το δικαίωμα διαγράφηκε.');
        redirect('/permissions');
    }
}
