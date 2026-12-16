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

        $grouped = [];
        foreach ($permissions as $p) {
            $grouped[$p['module']][] = $p;
        }

        $actor = $this->userId();
        view('permissions/index', [
            'title'     => 'Δικαιώματα',
            'roles'     => $roles,
            'grouped'   => $grouped,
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
