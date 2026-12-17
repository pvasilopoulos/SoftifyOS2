<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Session;

final class UserController extends Controller
{
    private const TRACKED = ['name', 'email', 'username', 'status', 'job_title', 'phone'];

    // ------------------------------------------------------------------ list
    public function index(): void
    {
        [$from, $params] = $this->filters();
        $sortable = [
            'name'          => 'u.name',
            'email'         => 'u.email',
            'status'        => 'u.status',
            'created_at'    => 'u.created_at',
            'last_login_at' => 'u.last_login_at',
        ];
        $sort = $sortable[(string) input('sort', '')] ?? 'u.created_at';
        $dir = input('dir') === 'asc' ? 'ASC' : 'DESC';

        $page = $this->paginate($from, $params, 'u.*', "{$sort} {$dir}, u.id DESC", (int) input('per_page', 15));
        $ids = array_column($page['items'], 'id');

        $counts = db()->first(
            "SELECT COUNT(*) AS `all`,
                    SUM(status = 'active') AS active,
                    SUM(status = 'pending') AS pending,
                    SUM(status = 'suspended') AS suspended
             FROM users WHERE deleted_at IS NULL"
        );
        $counts['deleted'] = (int) db()->value('SELECT COUNT(*) FROM users WHERE deleted_at IS NOT NULL');

        view('users/index', [
            'title'       => 'Χρήστες',
            'page'        => $page,
            'rolesByUser' => $this->rolesFor($ids),
            'roles'       => db()->all('SELECT id, label, color, level FROM roles ORDER BY level DESC'),
            'counts'      => $counts,
            'me'          => $this->userId(),
        ]);
    }

    public function export(): void
    {
        [$from, $params] = $this->filters();
        $users = db()->all("SELECT u.* {$from} ORDER BY u.name", $params);
        $roles = $this->rolesFor(array_column($users, 'id'));

        Audit::log('user.exported', 'Εξαγωγή ' . count($users) . ' χρηστών σε CSV', 'user');

        $rows = (static function () use ($users, $roles) {
            foreach ($users as $u) {
                yield [
                    $u['id'], $u['name'], $u['email'], $u['username'], $u['status'],
                    implode(', ', array_column($roles[$u['id']] ?? [], 'label')),
                    $u['job_title'], $u['phone'], (int) $u['totp_enabled'] ? 'Ναι' : 'Όχι',
                    $u['last_login_at'], $u['created_at'],
                ];
            }
        })();
        $this->csv('users-' . date('Ymd-His') . '.csv',
            ['ID', 'Όνομα', 'Email', 'Username', 'Κατάσταση', 'Ρόλοι', 'Θέση', 'Τηλέφωνο', '2FA', 'Τελευταία σύνδεση', 'Δημιουργία'],
            $rows
        );
    }

    // ------------------------------------------------------------------ create
    public function create(): void
    {
        view('users/form', [
            'title' => 'Νέος χρήστης',
            'user'  => null,
            'roles' => $this->assignableRoles(),
            'currentRoles' => [],
            'departments' => $this->departments(),
            'userDepartments' => [],
        ]);
    }

    public function store(): void
    {
        $data = $this->validate([
            'name'      => 'required|max:120',
            'email'     => 'required|email|max:190|unique:users,email',
            'username'  => 'nullable|alpha_dash|max:60|unique:users,username',
            'password'  => 'required|password|confirmed',
            'status'    => 'required|in:active,pending,suspended',
            'job_title' => 'nullable|max:120',
            'phone'     => 'nullable|max:40',
        ]);

        $allowed = array_column($this->assignableRoles(), 'id');
        $roleIds = array_values(array_intersect(array_map('intval', (array) ($_POST['roles'] ?? [])), $allowed));
        $mustChange = !empty($_POST['must_change_password']) ? 1 : 0;
        $actor = $this->userId();

        $id = db()->transaction(function () use ($data, $roleIds, $mustChange, $actor) {
            $id = db()->insert('users', [
                'uuid'                 => uuid4(),
                'name'                 => $data['name'],
                'email'                => mb_strtolower($data['email']),
                'username'             => $data['username'],
                'password_hash'        => password_hash((string) $_POST['password'], PASSWORD_DEFAULT),
                'status'               => $data['status'],
                'job_title'            => $data['job_title'],
                'phone'                => $data['phone'],
                'must_change_password' => $mustChange,
                'password_changed_at'  => now(),
                'created_by'           => $actor,
                'created_at'           => now(),
            ]);
            foreach ($roleIds as $rid) {
                db()->insert('user_roles', ['user_id' => $id, 'role_id' => $rid, 'granted_by' => $actor, 'created_at' => now()]);
            }
            return $id;
        });

        $depts = $this->syncDepartments((int) $id);
        Audit::log('user.created', "Δημιουργία χρήστη {$data['email']}", 'user', $id, ['roles' => $roleIds, 'status' => $data['status']] + ($depts ? ['departments' => $depts['added']] : []));
        Session::toast('success', 'Ο χρήστης δημιουργήθηκε.');
        redirect("/users/{$id}");
    }

    // ------------------------------------------------------------------ show
    public function show(string $id): void
    {
        $user = $this->find((int) $id, true);
        $uid = (int) $user['id'];
        $actor = $this->userId();

        $permissions = db()->all('SELECT * FROM permissions ORDER BY module, name');
        $overrides = [];
        foreach (db()->all('SELECT up.*, g.name AS granted_by_name FROM user_permissions up LEFT JOIN users g ON g.id = up.granted_by WHERE up.user_id = ?', [$uid]) as $o) {
            $overrides[(int) $o['permission_id']] = $o;
        }

        $directRoles = db()->all(
            'SELECT r.*, ur.expires_at, ur.created_at AS assigned_at, g.name AS granted_by_name
             FROM user_roles ur JOIN roles r ON r.id = ur.role_id LEFT JOIN users g ON g.id = ur.granted_by
             WHERE ur.user_id = ? ORDER BY r.level DESC',
            [$uid]
        );

        view('users/show', [
            'title'        => $user['name'],
            'user'         => $user,
            'canManage'    => Gate::canManage($actor, $uid),
            'resolved'     => Gate::resolve($uid),
            'explain'      => Gate::explain($uid, $permissions),
            'permissions'  => $permissions,
            'overrides'    => $overrides,
            'directRoles'  => $directRoles,
            'allRoles'     => db()->all('SELECT * FROM roles ORDER BY level DESC'),
            'assignable'   => array_column($this->assignableRoles(), 'id'),
            'sessions'     => db()->all('SELECT * FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL ORDER BY last_activity DESC LIMIT 20', [$uid]),
            'activity'     => db()->all(
                "SELECT a.*, u.name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                 WHERE a.user_id = ? OR (a.entity_type = 'user' AND a.entity_id = ?)
                 ORDER BY a.id DESC LIMIT 25",
                [$uid, (string) $uid]
            ),
            'tokens'       => (int) db()->value('SELECT COUNT(*) FROM api_tokens WHERE user_id = ?', [$uid]),
            'creator'      => $user['created_by'] ? db()->first('SELECT id, name FROM users WHERE id = ?', [$user['created_by']]) : null,
            'actorAllows'  => fn (string $p) => Gate::allows($actor, $p),
        ]);
    }

    // ------------------------------------------------------------------ edit
    public function edit(string $id): void
    {
        $user = $this->findManageable((int) $id);
        view('users/form', [
            'title' => 'Επεξεργασία: ' . $user['name'],
            'user'  => $user,
            'roles' => [],
            'currentRoles' => [],
            'departments' => $this->departments(),
            'userDepartments' => $this->userDepartments((int) $user['id']),
        ]);
    }

    public function update(string $id): void
    {
        $user = $this->findManageable((int) $id);
        $uid = (int) $user['id'];

        $data = $this->validate([
            'name'      => 'required|max:120',
            'email'     => "required|email|max:190|unique:users,email,{$uid}",
            'username'  => "nullable|alpha_dash|max:60|unique:users,username,{$uid}",
            'password'  => 'nullable|password|confirmed',
            'status'    => 'required|in:active,pending,suspended',
            'job_title' => 'nullable|max:120',
            'phone'     => 'nullable|max:40',
        ]);

        $update = [
            'name'                 => $data['name'],
            'email'                => mb_strtolower($data['email']),
            'username'             => $data['username'],
            'status'               => $data['status'],
            'job_title'            => $data['job_title'],
            'phone'                => $data['phone'],
            'must_change_password' => !empty($_POST['must_change_password']) ? 1 : 0,
        ];
        if ($data['password']) {
            \App\Core\SecurityPolicy::remember($uid, (string) $user['password_hash']);
            $update['password_hash'] = password_hash((string) $_POST['password'], PASSWORD_DEFAULT);
            $update['password_changed_at'] = now();
        }
        db()->update('users', $update, 'id = ?', [$uid]);

        $changes = Audit::diff($user, $update, self::TRACKED);
        if ($data['password']) {
            $changes['password'] = 'changed';
        }
        // Αν άλλαξε ο κωδικός ή απενεργοποιήθηκε, τερματίζουμε τις συνεδρίες του
        if ($data['password'] || $data['status'] !== 'active') {
            Auth::revokeAllSessions($uid);
        }

        if ($depts = $this->syncDepartments($uid)) {
            $changes['departments'] = $depts;
        }
        Audit::log('user.updated', "Ενημέρωση χρήστη {$update['email']}", 'user', $uid, $changes);
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect("/users/{$uid}");
    }

    // ------------------------------------------------------------------ τμήματα (tickets)

    /** Τα τμήματα του τρέχοντος οργανισμού, όταν είναι ενεργό το module των tickets και ο χρήστης μπορεί να τα αλλάξει */
    private function departments(): array
    {
        $tid = (int) \App\Core\Tenant::id();
        if (!$tid || !\App\Core\Modules::enabled('tickets', $tid) || !can_any(['tickets.settings', 'users.edit'])) {
            return [];
        }
        return db()->all('SELECT id, name, color, active FROM ticket_departments WHERE tenant_id = ? ORDER BY sort, name', [$tid]);
    }

    private function userDepartments(int $uid): array
    {
        $tid = (int) \App\Core\Tenant::id();
        if (!$tid) {
            return [];
        }
        $rows = db()->all('SELECT m.department_id FROM ticket_department_members m JOIN ticket_departments d ON d.id = m.department_id WHERE d.tenant_id = ? AND m.user_id = ?', [$tid, $uid]);
        return array_map('intval', array_column($rows, 'department_id'));
    }

    /** Ορίζει σε ποια τμήματα του οργανισμού ανήκει ο χρήστης· κρατά τον ρόλο (υπεύθυνος) όσων ήδη ανήκει. Επιστρέφει τις αλλαγές για το audit. */
    private function syncDepartments(int $uid): ?array
    {
        $all = $this->departments();
        if (!$all || !isset($_POST['departments_present'])) {
            return null;
        }
        $names = array_column($all, 'name', 'id');
        $wanted = array_values(array_intersect(array_map('intval', (array) ($_POST['departments'] ?? [])), array_map('intval', array_keys($names))));
        $current = $this->userDepartments($uid);
        $add = array_diff($wanted, $current);
        $remove = array_diff($current, $wanted);
        foreach ($remove as $d) {
            db()->query('DELETE FROM ticket_department_members WHERE department_id = ? AND user_id = ?', [$d, $uid]);
        }
        foreach ($add as $d) {
            db()->insert('ticket_department_members', ['department_id' => $d, 'user_id' => $uid, 'role' => 'agent', 'created_at' => now()]);
        }
        if (!$add && !$remove) {
            return null;
        }
        $label = static fn (array $ids) => array_values(array_map(static fn ($d) => $names[$d] ?? (string) $d, $ids));
        return ['added' => $label($add), 'removed' => $label($remove)];
    }

    // ------------------------------------------------------------------ delete / restore
    public function destroy(string $id): void
    {
        $user = $this->findManageable((int) $id);
        $this->softDelete($user);
        Session::toast('success', 'Ο χρήστης μεταφέρθηκε στα διαγραμμένα.');
        redirect('/users');
    }

    public function restore(string $id): void
    {
        $user = $this->findManageable((int) $id, true);
        db()->update('users', ['deleted_at' => null], 'id = ?', [$user['id']]);
        Audit::log('user.restored', "Επαναφορά χρήστη {$user['email']}", 'user', $user['id']);
        Session::toast('success', 'Ο χρήστης επαναφέρθηκε.');
        redirect("/users/{$user['id']}");
    }

    public function unlock(string $id): void
    {
        $user = $this->findManageable((int) $id);
        db()->update('users', ['failed_logins' => 0, 'locked_until' => null], 'id = ?', [$user['id']]);
        Audit::log('user.unlocked', "Ξεκλείδωμα λογαριασμού {$user['email']}", 'user', $user['id']);
        Session::toast('success', 'Ο λογαριασμός ξεκλειδώθηκε.');
        back();
    }

    // ------------------------------------------------------------------ bulk
    public function bulk(): void
    {
        $action = (string) input('action', '');
        $ids = array_unique(array_map('intval', (array) ($_POST['ids'] ?? [])));
        $required = [
            'activate'    => 'users.edit',
            'suspend'     => 'users.edit',
            'delete'      => 'users.delete',
            'assign_role' => 'users.assign_roles',
            'remove_role' => 'users.assign_roles',
        ];
        if (!isset($required[$action]) || !$ids) {
            Session::toast('warning', 'Επιλέξτε χρήστες και ενέργεια.');
            back();
        }
        $this->authorize($required[$action]);

        $role = null;
        if (in_array($action, ['assign_role', 'remove_role'], true)) {
            $role = db()->first('SELECT * FROM roles WHERE id = ?', [(int) input('role_id')]);
            if (!$role || !Gate::canAssignRole($this->userId(), $role)) {
                Session::toast('error', 'Δεν μπορείτε να διαχειριστείτε αυτόν τον ρόλο.');
                back();
            }
        }

        $done = 0;
        $skipped = 0;
        $actor = $this->userId();
        foreach ($ids as $uid) {
            $user = db()->first('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$uid]);
            if (!$user || !Gate::canManage($actor, $uid)) {
                $skipped++;
                continue;
            }
            switch ($action) {
                case 'activate':
                case 'suspend':
                    $status = $action === 'activate' ? 'active' : 'suspended';
                    db()->update('users', ['status' => $status], 'id = ?', [$uid]);
                    if ($status === 'suspended') {
                        Auth::revokeAllSessions($uid);
                    }
                    Audit::log('user.updated', "Μαζική αλλαγή κατάστασης σε {$status}: {$user['email']}", 'user', $uid, ['status' => ['from' => $user['status'], 'to' => $status]]);
                    break;
                case 'delete':
                    $this->softDelete($user);
                    break;
                case 'assign_role':
                    db()->query('INSERT IGNORE INTO user_roles (user_id, role_id, granted_by, created_at) VALUES (?, ?, ?, ?)', [$uid, $role['id'], $actor, now()]);
                    Audit::log('user.roles_updated', "Ανάθεση ρόλου {$role['label']} σε {$user['email']}", 'user', $uid, ['added' => [$role['name']]]);
                    break;
                case 'remove_role':
                    db()->delete('user_roles', 'user_id = ? AND role_id = ?', [$uid, $role['id']]);
                    Audit::log('user.roles_updated', "Αφαίρεση ρόλου {$role['label']} από {$user['email']}", 'user', $uid, ['removed' => [$role['name']]]);
                    break;
            }
            $done++;
        }
        Gate::flush();
        Session::toast($done ? 'success' : 'warning', "Ολοκληρώθηκε για {$done} χρήστες" . ($skipped ? ", παραλείφθηκαν {$skipped} (χωρίς δικαίωμα)." : '.'));
        back();
    }

    // ------------------------------------------------------------------ roles
    public function updateRoles(string $id): void
    {
        $user = $this->findManageable((int) $id);
        $uid = (int) $user['id'];
        $actor = $this->userId();

        $assignable = array_column($this->assignableRoles(), null, 'id');
        $requested = array_map('intval', (array) ($_POST['roles'] ?? []));
        $expires = (array) ($_POST['expires'] ?? []);

        $current = [];
        foreach (db()->all('SELECT ur.*, r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?', [$uid]) as $r) {
            $current[(int) $r['role_id']] = $r;
        }

        $added = [];
        $removed = [];
        db()->transaction(function () use ($assignable, $requested, $expires, $current, $uid, $actor, &$added, &$removed) {
            foreach ($assignable as $rid => $role) {
                $want = in_array($rid, $requested, true);
                $exp = trim((string) ($expires[$rid] ?? ''));
                $exp = $exp !== '' && strtotime($exp) ? date('Y-m-d H:i:s', strtotime($exp)) : null;

                if ($want && !isset($current[$rid])) {
                    db()->insert('user_roles', ['user_id' => $uid, 'role_id' => $rid, 'granted_by' => $actor, 'expires_at' => $exp, 'created_at' => now()]);
                    $added[] = $role['name'] . ($exp ? " (έως {$exp})" : '');
                } elseif ($want && ($current[$rid]['expires_at'] ?? null) !== $exp) {
                    db()->update('user_roles', ['expires_at' => $exp], 'user_id = ? AND role_id = ?', [$uid, $rid]);
                    $added[] = $role['name'] . ' (νέα λήξη: ' . ($exp ?? 'χωρίς') . ')';
                } elseif (!$want && isset($current[$rid])) {
                    db()->delete('user_roles', 'user_id = ? AND role_id = ?', [$uid, $rid]);
                    $removed[] = $role['name'];
                }
            }
        });

        Gate::flush($uid);
        if ($added || $removed) {
            Audit::log('user.roles_updated', "Αλλαγή ρόλων του {$user['email']}", 'user', $uid, compact('added', 'removed'));
        }
        Session::toast('success', 'Οι ρόλοι ενημερώθηκαν.');
        redirect("/users/{$uid}#roles");
    }

    // ------------------------------------------------------------------ permission overrides
    public function updatePermissions(string $id): void
    {
        $user = $this->findManageable((int) $id);
        $uid = (int) $user['id'];
        $actor = $this->userId();

        $effects = (array) ($_POST['effect'] ?? []);
        $expires = (array) ($_POST['expires'] ?? []);
        $reasons = (array) ($_POST['reason'] ?? []);
        $permissions = array_column(db()->all('SELECT id, name FROM permissions'), 'name', 'id');
        $current = array_column(db()->all('SELECT * FROM user_permissions WHERE user_id = ?', [$uid]), null, 'permission_id');

        $changes = [];
        $blocked = [];
        foreach ($effects as $pid => $effect) {
            $pid = (int) $pid;
            if (!isset($permissions[$pid]) || !in_array($effect, ['inherit', 'allow', 'deny'], true)) {
                continue;
            }
            $name = $permissions[$pid];
            $existing = $current[$pid] ?? null;
            $exp = trim((string) ($expires[$pid] ?? ''));
            $exp = $exp !== '' && strtotime($exp) ? date('Y-m-d H:i:s', strtotime($exp)) : null;
            $reason = mb_substr(trim((string) ($reasons[$pid] ?? '')), 0, 255) ?: null;

            // Anti-escalation: δίνεις μόνο ό,τι έχεις
            if ($effect === 'allow' && !Gate::allows($actor, $name)) {
                if (($existing['effect'] ?? null) !== 'allow') {
                    $blocked[] = $name;
                }
                continue;
            }

            if ($effect === 'inherit') {
                if ($existing) {
                    db()->delete('user_permissions', 'user_id = ? AND permission_id = ?', [$uid, $pid]);
                    $changes[$name] = ['from' => $existing['effect'], 'to' => 'inherit'];
                }
                continue;
            }

            if (!$existing) {
                db()->insert('user_permissions', [
                    'user_id' => $uid, 'permission_id' => $pid, 'effect' => $effect,
                    'reason' => $reason, 'granted_by' => $actor, 'expires_at' => $exp, 'created_at' => now(),
                ]);
                $changes[$name] = ['from' => 'inherit', 'to' => $effect];
            } elseif ($existing['effect'] !== $effect || $existing['expires_at'] !== $exp || $existing['reason'] !== $reason) {
                db()->update('user_permissions', ['effect' => $effect, 'reason' => $reason, 'expires_at' => $exp, 'granted_by' => $actor],
                    'user_id = ? AND permission_id = ?', [$uid, $pid]);
                $changes[$name] = ['from' => $existing['effect'], 'to' => $effect];
            }
        }

        Gate::flush($uid);
        if ($changes) {
            Audit::log('user.permissions_updated', "Ατομικά δικαιώματα του {$user['email']}", 'user', $uid, $changes);
        }
        if ($blocked) {
            Session::toast('warning', 'Δεν μπορείτε να παραχωρήσετε δικαιώματα που δεν έχετε: ' . implode(', ', $blocked));
        }
        Session::toast('success', $changes ? 'Τα δικαιώματα ενημερώθηκαν (' . count($changes) . ' αλλαγές).' : 'Καμία αλλαγή.');
        redirect("/users/{$uid}#permissions");
    }

    // ------------------------------------------------------------------ sessions / impersonation
    public function revokeSessions(string $id): void
    {
        $user = $this->findManageable((int) $id);
        $n = Auth::revokeAllSessions((int) $user['id']);
        Audit::log('user.sessions_revoked', "Τερματισμός {$n} συνεδριών του {$user['email']}", 'user', $user['id']);
        Session::toast('success', "Τερματίστηκαν {$n} συνεδρίες.");
        redirect("/users/{$user['id']}#sessions");
    }

    public function impersonate(string $id): void
    {
        if (Session::get('impersonator_id')) {
            Session::toast('warning', 'Είστε ήδη συνδεδεμένος ως άλλος χρήστης.');
            back();
        }
        $user = $this->findManageable((int) $id);
        if ($user['status'] !== 'active') {
            Session::toast('error', 'Μόνο ενεργοί χρήστες.');
            back();
        }
        Auth::impersonate($user);
        Session::toast('info', "Βλέπετε την εφαρμογή ως {$user['name']}.");
        redirect('/');
    }

    public function stopImpersonating(): void
    {
        $target = Auth::user();
        Auth::stopImpersonating();
        Session::toast('success', 'Επιστρέψατε στον λογαριασμό σας.');
        redirect($target ? "/users/{$target['id']}" : '/');
    }

    // ------------------------------------------------------------------ helpers
    /** @return array{0: string, 1: array} */
    private function filters(): array
    {
        $where = [];
        $params = [];
        $status = (string) input('status', '');
        if ($status === 'deleted') {
            $where[] = 'u.deleted_at IS NOT NULL';
        } else {
            $where[] = 'u.deleted_at IS NULL';
            if (in_array($status, ['active', 'pending', 'suspended'], true)) {
                $where[] = 'u.status = ?';
                $params[] = $status;
            }
        }
        $q = trim((string) input('q', ''));
        if ($q !== '') {
            $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR u.job_title LIKE ?)';
            $like = '%' . addcslashes($q, '%_') . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($role = (int) input('role', 0)) {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles ur WHERE ur.user_id = u.id AND ur.role_id = ?)';
            $params[] = $role;
        }
        if (input('twofa') === '1') {
            $where[] = 'u.totp_enabled = 1';
        } elseif (input('twofa') === '0') {
            $where[] = 'u.totp_enabled = 0';
        }
        return ['FROM users u WHERE ' . implode(' AND ', $where), $params];
    }

    /** Ρόλοι ανά χρήστη για λίστες */
    private function rolesFor(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        $rows = db()->all(
            'SELECT ur.user_id, ur.expires_at, r.id, r.label, r.color, r.level FROM user_roles ur
             JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id IN (' . Database::in($ids) . ') AND (ur.expires_at IS NULL OR ur.expires_at > ?)
             ORDER BY r.level DESC',
            [...$ids, now()]
        );
        foreach ($rows as $r) {
            $out[(int) $r['user_id']][] = $r;
        }
        return $out;
    }

    private function assignableRoles(): array
    {
        $actor = $this->userId();
        return array_values(array_filter(
            db()->all('SELECT * FROM roles ORDER BY level DESC'),
            static fn ($r) => Gate::canAssignRole($actor, $r)
        ));
    }

    private function find(int $id, bool $withTrashed = false): array
    {
        $user = db()->first('SELECT * FROM users WHERE id = ?' . ($withTrashed ? '' : ' AND deleted_at IS NULL'), [$id]);
        return $user ?? abort(404);
    }

    /** Βρίσκει χρήστη και ελέγχει την ιεραρχία (δεν διαχειρίζεσαι τον εαυτό σου ή ανώτερους) */
    private function findManageable(int $id, bool $withTrashed = false): array
    {
        $user = $this->find($id, $withTrashed);
        if ((int) $user['id'] === $this->userId()) {
            Session::toast('info', 'Για τον δικό σας λογαριασμό χρησιμοποιήστε το προφίλ.');
            redirect('/profile');
        }
        if (!Gate::canManage($this->userId(), (int) $user['id'])) {
            abort(403, 'Ο χρήστης ανήκει σε ίση ή ανώτερη βαθμίδα από εσάς.');
        }
        return $user;
    }

    private function softDelete(array $user): void
    {
        db()->update('users', ['deleted_at' => now(), 'status' => 'suspended'], 'id = ?', [$user['id']]);
        Auth::revokeAllSessions((int) $user['id']);
        db()->delete('api_tokens', 'user_id = ?', [$user['id']]);
        Audit::log('user.deleted', "Διαγραφή χρήστη {$user['email']}", 'user', $user['id']);
    }
}
