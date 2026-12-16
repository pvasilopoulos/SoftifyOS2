<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Gate;
use App\Core\Session;

final class RoleController extends Controller
{
    public function index(): void
    {
        $roles = db()->all(
            'SELECT r.*, p.label AS parent_label,
                (SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id = ur.user_id AND u.deleted_at IS NULL
                   WHERE ur.role_id = r.id AND (ur.expires_at IS NULL OR ur.expires_at > ?)) AS users_count,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perms_count
             FROM roles r LEFT JOIN roles p ON p.id = r.parent_id
             ORDER BY r.level DESC, r.label',
            [now()]
        );

        // Δείγμα μελών ανά ρόλο (avatars)
        $members = [];
        foreach (db()->all(
            'SELECT ur.role_id, u.name, u.email FROM user_roles ur JOIN users u ON u.id = ur.user_id
             WHERE u.deleted_at IS NULL ORDER BY u.last_login_at DESC'
        ) as $m) {
            if (count($members[(int) $m['role_id']] ?? []) < 5) {
                $members[(int) $m['role_id']][] = $m;
            }
        }

        $actor = $this->userId();
        view('roles/index', [
            'title'    => 'Ρόλοι',
            'roles'    => $roles,
            'members'  => $members,
            'editable' => fn (array $r) => Gate::canAssignRole($actor, $r),
        ]);
    }

    public function create(): void
    {
        view('roles/form', $this->formData(null, 'Νέος ρόλος'));
    }

    public function store(): void
    {
        $data = $this->validate([
            'name'        => 'required|slug|max:64|unique:roles,name',
            'label'       => 'required|max:100',
            'description' => 'nullable|max:255',
            'color'       => 'required|color',
            'level'       => 'required|between:1,99',
            'parent_id'   => 'nullable|integer',
            'scope'       => 'required|in:global,tenant',
        ]);
        $actor = $this->userId();
        if (!Gate::isSuper($actor) && (int) $data['level'] >= Gate::level($actor)) {
            Session::flash('_errors', ['level' => 'Η βαθμίδα πρέπει να είναι μικρότερη από τη δική σας (' . Gate::level($actor) . ').']);
            Session::flash('_old', $_POST);
            back();
        }
        $parent = $this->validParent($data['parent_id'] ? (int) $data['parent_id'] : null, null);

        $id = db()->transaction(function () use ($data, $parent) {
            $id = db()->insert('roles', [
                'name'        => $data['name'],
                'label'       => $data['label'],
                'description' => $data['description'],
                'color'       => $data['color'],
                'level'       => (int) $data['level'],
                'parent_id'   => $parent,
                'scope'       => $data['scope'],
                'created_at'  => now(),
            ]);
            $this->syncPermissions($id, [], $this->requestedPermissions());
            return $id;
        });

        Audit::log('role.created', "Δημιουργία ρόλου {$data['label']}", 'role', $id, ['permissions' => $this->requestedPermissionNames()]);
        Session::toast('success', 'Ο ρόλος δημιουργήθηκε.');
        redirect('/roles');
    }

    public function edit(string $id): void
    {
        $role = $this->find((int) $id);
        $data = $this->formData($role, 'Ρόλος: ' . $role['label']);
        $data['readonly'] = !can('roles.edit') || !Gate::canAssignRole($this->userId(), $role) || $role['name'] === 'super_admin';
        view('roles/form', $data);
    }

    public function update(string $id): void
    {
        $role = $this->find((int) $id);
        $rid = (int) $role['id'];
        $actor = $this->userId();
        if (!Gate::canAssignRole($actor, $role)) {
            abort(403, 'Ο ρόλος είναι ίσης ή ανώτερης βαθμίδας από τη δική σας.');
        }

        $data = $this->validate([
            'name'        => "required|slug|max:64|unique:roles,name,{$rid}",
            'label'       => 'required|max:100',
            'description' => 'nullable|max:255',
            'color'       => 'required|color',
            'level'       => 'required|between:1,' . ($role['name'] === 'super_admin' ? 100 : 99),
            'parent_id'   => 'nullable|integer',
            'scope'       => 'required|in:global,tenant',
        ]);
        if (!Gate::isSuper($actor) && (int) $data['level'] >= Gate::level($actor)) {
            Session::flash('_errors', ['level' => 'Η βαθμίδα πρέπει να είναι μικρότερη από τη δική σας.']);
            back();
        }
        $parent = $this->validParent($data['parent_id'] ? (int) $data['parent_id'] : null, $rid);

        $before = $role;
        $after = [
            'name'        => $role['is_system'] ? $role['name'] : $data['name'],
            'label'       => $data['label'],
            'description' => $data['description'],
            'color'       => $data['color'],
            'level'       => (int) $data['level'],
            'parent_id'   => $parent,
            'scope'       => $role['name'] === 'super_admin' ? 'global' : $data['scope'],
        ];
        $permChanges = [];
        db()->transaction(function () use ($rid, $after, $role, &$permChanges) {
            db()->update('roles', $after, 'id = ?', [$rid]);
            if ($role['name'] !== 'super_admin') {
                $current = array_map('intval', array_column(db()->all('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$rid]), 'permission_id'));
                $permChanges = $this->syncPermissions($rid, $current, $this->requestedPermissions());
            }
        });

        Gate::flush();
        Audit::log('role.updated', "Ενημέρωση ρόλου {$data['label']}", 'role', $rid,
            array_filter(['fields' => Audit::diff($before, $after, array_keys($after)), 'permissions' => $permChanges]));
        Session::toast('success', 'Ο ρόλος ενημερώθηκε.');
        redirect("/roles/{$rid}/edit");
    }

    public function destroy(string $id): void
    {
        $role = $this->find((int) $id);
        if ($role['is_system']) {
            Session::toast('error', 'Οι ρόλοι συστήματος δεν διαγράφονται.');
            back();
        }
        if (!Gate::canAssignRole($this->userId(), $role)) {
            abort(403);
        }
        $users = (int) db()->value('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$role['id']]);
        if ($users > 0 && empty($_POST['force'])) {
            Session::toast('error', "Ο ρόλος έχει {$users} χρήστες. Αφαιρέστε τους πρώτα.");
            back();
        }
        db()->delete('roles', 'id = ?', [$role['id']]);
        Gate::flush();
        Audit::log('role.deleted', "Διαγραφή ρόλου {$role['label']}", 'role', $role['id']);
        Session::toast('success', 'Ο ρόλος διαγράφηκε.');
        redirect('/roles');
    }

    public function duplicate(string $id): void
    {
        $role = $this->find((int) $id);
        $actor = $this->userId();
        if (!Gate::canAssignRole($actor, $role)) {
            abort(403);
        }
        $name = $role['name'] . '_copy';
        $i = 2;
        while (db()->value('SELECT COUNT(*) FROM roles WHERE name = ?', [$name])) {
            $name = $role['name'] . '_copy' . $i++;
        }
        $newId = db()->transaction(function () use ($role, $name) {
            $newId = db()->insert('roles', [
                'name'        => $name,
                'label'       => $role['label'] . ' (αντίγραφο)',
                'description' => $role['description'],
                'color'       => $role['color'],
                'level'       => min(99, (int) $role['level']),
                'parent_id'   => $role['parent_id'],
                'scope'       => $role['scope'],
                'created_at'  => now(),
            ]);
            db()->query('INSERT INTO role_permissions (role_id, permission_id) SELECT ?, permission_id FROM role_permissions WHERE role_id = ?', [$newId, $role['id']]);
            return $newId;
        });
        Audit::log('role.created', "Αντιγραφή ρόλου {$role['label']}", 'role', $newId, ['from' => $role['name']]);
        Session::toast('success', 'Ο ρόλος αντιγράφηκε.');
        redirect("/roles/{$newId}/edit");
    }

    // ------------------------------------------------------------------ helpers
    private function formData(?array $role, string $title): array
    {
        $actor = $this->userId();
        $permissions = db()->all('SELECT * FROM permissions ORDER BY module, name');
        $grouped = [];
        foreach ($permissions as $p) {
            $grouped[$p['module']][] = $p;
        }
        $assigned = $role
            ? array_map('intval', array_column(db()->all('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$role['id']]), 'permission_id'))
            : [];

        // Δικαιώματα που κληρονομεί από τους γονείς
        $inherited = [];
        if ($role && $role['parent_id']) {
            foreach (array_slice(Gate::roleChain((int) $role['id']), 1) as $ancestor) {
                foreach (db()->all('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$ancestor['id']]) as $r) {
                    $inherited[(int) $r['permission_id']] = $ancestor['label'];
                }
            }
        }

        $users = $role ? db()->all(
            'SELECT u.id, u.name, u.email, ur.expires_at FROM user_roles ur JOIN users u ON u.id = ur.user_id
             WHERE ur.role_id = ? AND u.deleted_at IS NULL ORDER BY u.name LIMIT 50',
            [$role['id']]
        ) : [];

        return [
            'title'     => $title,
            'role'      => $role,
            'grouped'   => $grouped,
            'assigned'  => $assigned,
            'inherited' => $inherited,
            'parents'   => array_filter(db()->all('SELECT id, label, level FROM roles ORDER BY level DESC'), static fn ($r) => !$role || (int) $r['id'] !== (int) $role['id']),
            'users'     => $users,
            'readonly'  => false,
            'actorCan'  => fn (string $p) => Gate::allows($actor, $p),
            'maxLevel'  => Gate::isSuper($actor) ? 99 : Gate::level($actor) - 1,
        ];
    }

    private function requestedPermissions(): array
    {
        return array_values(array_unique(array_map('intval', (array) ($_POST['permissions'] ?? []))));
    }

    private function requestedPermissionNames(): array
    {
        $ids = $this->requestedPermissions();
        return $ids ? array_column(db()->all('SELECT name FROM permissions WHERE id IN (' . \App\Core\Database::in($ids) . ')', $ids), 'name') : [];
    }

    /**
     * Συγχρονισμός δικαιωμάτων ρόλου, μόνο για δικαιώματα που κατέχει ο actor (anti-escalation).
     * Όσα δεν κατέχει μένουν ανέγγιχτα.
     */
    private function syncPermissions(int $roleId, array $current, array $requested): array
    {
        $actor = $this->userId();
        $all = array_column(db()->all('SELECT id, name FROM permissions'), 'name', 'id');
        $added = [];
        $removed = [];
        foreach ($all as $pid => $name) {
            if (!Gate::allows($actor, $name)) {
                continue;
            }
            $has = in_array($pid, $current, true);
            $want = in_array($pid, $requested, true);
            if ($want && !$has) {
                db()->insert('role_permissions', ['role_id' => $roleId, 'permission_id' => $pid]);
                $added[] = $name;
            } elseif (!$want && $has) {
                db()->delete('role_permissions', 'role_id = ? AND permission_id = ?', [$roleId, $pid]);
                $removed[] = $name;
            }
        }
        return array_filter(compact('added', 'removed'));
    }

    /** Αποτρέπει κύκλους στην ιεραρχία */
    private function validParent(?int $parentId, ?int $roleId): ?int
    {
        if (!$parentId) {
            return null;
        }
        if ($roleId !== null) {
            foreach (Gate::roleChain($parentId) as $ancestor) {
                if ((int) $ancestor['id'] === $roleId) {
                    Session::flash('_errors', ['parent_id' => 'Ο γονικός ρόλος δημιουργεί κυκλική κληρονομιά.']);
                    Session::flash('_old', $_POST);
                    back();
                }
            }
        }
        return db()->value('SELECT id FROM roles WHERE id = ?', [$parentId]) ? $parentId : null;
    }

    private function find(int $id): array
    {
        return db()->first('SELECT * FROM roles WHERE id = ?', [$id]) ?? abort(404);
    }
}
