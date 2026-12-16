<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Gate;
use App\Core\Session;
use App\Core\Tenant;

/**
 * Διαχείριση πλατφόρμας: όλοι οι οργανισμοί (tenants).
 * Τα δικαιώματα tenants.* ελέγχονται ΜΟΝΟ από καθολικούς ρόλους.
 */
final class TenantController extends Controller
{
    public function index(): void
    {
        $this->global('tenants.view');
        $where = ['t.deleted_at IS NULL'];
        $params = [];
        if (($q = trim((string) input('q', ''))) !== '') {
            $where[] = '(t.name LIKE ? OR t.slug LIKE ?)';
            $like = '%' . addcslashes($q, '%_') . '%';
            array_push($params, $like, $like);
        }
        if (in_array($st = (string) input('status', ''), ['active', 'suspended'], true)) {
            $where[] = 't.status = ?';
            $params[] = $st;
        }
        $page = $this->paginate(
            'FROM tenants t LEFT JOIN users o ON o.id = t.owner_id WHERE ' . implode(' AND ', $where),
            $params,
            't.*, o.name AS owner_name, o.email AS owner_email,
             (SELECT COUNT(*) FROM tenant_users x WHERE x.tenant_id = t.id) AS members,
             (SELECT COUNT(*) FROM crm_contacts c WHERE c.tenant_id = t.id AND c.deleted_at IS NULL) AS contacts,
             (SELECT COUNT(*) FROM crm_deals d WHERE d.tenant_id = t.id AND d.deleted_at IS NULL) AS deals,
             (SELECT COALESCE(SUM(d.amount),0) FROM crm_deals d WHERE d.tenant_id = t.id AND d.status = \'won\' AND d.deleted_at IS NULL) AS won',
            't.created_at DESC',
            (int) input('per_page', 25)
        );
        view('tenants/index', [
            'title'  => 'Οργανισμοί',
            'page'   => $page,
            'totals' => db()->first("SELECT COUNT(*) total, SUM(status = 'active') active, SUM(status = 'suspended') suspended FROM tenants WHERE deleted_at IS NULL"),
        ]);
    }

    public function store(): void
    {
        $this->global('tenants.manage');
        $data = $this->validate([
            'name'        => 'required|min:2|max:150',
            'owner_email' => 'nullable|email',
            'plan'        => 'required|in:free,starter,pro,enterprise',
            'max_users'   => 'nullable|between:1,100000',
            'color'       => 'required|color',
        ]);
        $ownerId = null;
        if ($data['owner_email']) {
            $ownerId = (int) db()->value('SELECT id FROM users WHERE email = ? AND deleted_at IS NULL', [mb_strtolower($data['owner_email'])]);
            if (!$ownerId) {
                Session::flash('_errors', ['owner_email' => 'Δεν βρέθηκε χρήστης με αυτό το email.']);
                Session::flash('_old', $_POST);
                back();
            }
        }
        $id = db()->transaction(fn () => Tenant::create($data['name'], $ownerId ?: null, [
            'plan' => $data['plan'], 'max_users' => $data['max_users'] ? (int) $data['max_users'] : null, 'color' => $data['color'],
        ]));
        Audit::log('tenant.created', "Νέος οργανισμός: {$data['name']}", 'tenant', $id, ['owner' => $data['owner_email']], null, $id);
        Session::toast('success', "Ο οργανισμός «{$data['name']}» δημιουργήθηκε.");
        redirect("/tenants/{$id}");
    }

    public function show(string $id): void
    {
        $this->global('tenants.view');
        $t = $this->find((int) $id);
        view('tenants/show', [
            'title'   => $t['name'],
            't'       => $t,
            'members' => db()->all(
                'SELECT tu.*, u.name, u.email, u.status, u.last_login_at, r.label AS role_label, r.color AS role_color
                 FROM tenant_users tu JOIN users u ON u.id = tu.user_id LEFT JOIN roles r ON r.id = tu.role_id
                 WHERE tu.tenant_id = ? ORDER BY tu.is_owner DESC, u.name',
                [$t['id']]
            ),
            'roles'   => db()->all("SELECT id, label, name FROM roles WHERE scope = 'tenant' ORDER BY level DESC"),
            'stats'   => db()->first(
                "SELECT (SELECT COUNT(*) FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL) contacts,
                        (SELECT COUNT(*) FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL) companies,
                        (SELECT COUNT(*) FROM crm_deals WHERE tenant_id = ? AND deleted_at IS NULL) deals,
                        (SELECT COUNT(*) FROM crm_documents WHERE tenant_id = ? AND deleted_at IS NULL) documents,
                        (SELECT COUNT(*) FROM crm_activities WHERE tenant_id = ?) activities",
                [$t['id'], $t['id'], $t['id'], $t['id'], $t['id']]
            ),
            'audit'   => db()->all(
                'SELECT l.*, u.name AS user_name FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id WHERE l.tenant_id = ? ORDER BY l.id DESC LIMIT 15',
                [$t['id']]
            ),
        ]);
    }

    public function update(string $id): void
    {
        $this->global('tenants.manage');
        $t = $this->find((int) $id);
        $data = $this->validate([
            'name'      => 'required|min:2|max:150',
            'slug'      => 'required|max:80',
            'plan'      => 'required|in:free,starter,pro,enterprise',
            'max_users' => 'nullable|between:1,100000',
            'color'     => 'required|color',
        ]);
        $slug = slugify($data['slug']);
        if ($slug === '' || db()->value('SELECT 1 FROM tenants WHERE slug = ? AND id <> ?', [$slug, $t['id']])) {
            Session::flash('_errors', ['slug' => 'Το slug χρησιμοποιείται ήδη ή δεν είναι έγκυρο.']);
            back();
        }
        $after = ['name' => $data['name'], 'slug' => $slug, 'plan' => $data['plan'], 'max_users' => $data['max_users'] ? (int) $data['max_users'] : null, 'color' => $data['color']];
        db()->update('tenants', $after, 'id = ?', [$t['id']]);
        Audit::log('tenant.updated', "Ενημέρωση οργανισμού {$t['name']}", 'tenant', $t['id'], ['changes' => Audit::diff($t, $after, array_keys($after))], null, (int) $t['id']);
        Session::toast('success', 'Αποθηκεύτηκε.');
        redirect("/tenants/{$t['id']}");
    }

    public function toggleStatus(string $id): void
    {
        $this->global('tenants.manage');
        $t = $this->find((int) $id);
        $status = $t['status'] === 'active' ? 'suspended' : 'active';
        db()->update('tenants', ['status' => $status], 'id = ?', [$t['id']]);
        Audit::log('tenant.' . ($status === 'active' ? 'activated' : 'suspended'), ($status === 'active' ? 'Ενεργοποίηση' : 'Αναστολή') . " οργανισμού {$t['name']}", 'tenant', $t['id'], [], null, (int) $t['id']);
        Session::toast('success', $status === 'active' ? 'Ο οργανισμός ενεργοποιήθηκε.' : 'Ο οργανισμός τέθηκε σε αναστολή — τα μέλη του δεν έχουν πρόσβαση.');
        back();
    }

    public function destroy(string $id): void
    {
        $this->global('tenants.manage');
        $t = $this->find((int) $id);
        if (trim((string) input('confirm_slug', '')) !== $t['slug']) {
            Session::toast('error', 'Πληκτρολογήστε σωστά το slug για επιβεβαίωση.');
            back();
        }
        db()->update('tenants', ['deleted_at' => now(), 'status' => 'suspended', 'slug' => $t['slug'] . '-deleted-' . $t['id']], 'id = ?', [$t['id']]);
        db()->query('UPDATE api_tokens SET expires_at = ? WHERE tenant_id = ?', [now(), $t['id']]);
        Audit::log('tenant.deleted', "Διαγραφή οργανισμού {$t['name']}", 'tenant', $t['id'], [], null, (int) $t['id']);
        if ((int) Tenant::id() === (int) $t['id']) {
            Session::forget('tenant_id');
        }
        Session::toast('success', "Ο οργανισμός «{$t['name']}» διαγράφηκε.");
        redirect('/tenants');
    }

    public function addMember(string $id): void
    {
        $this->global('tenants.manage');
        $t = $this->find((int) $id);
        $data = $this->validate(['email' => 'required|email', 'role_id' => 'required|integer', 'is_owner' => 'nullable|in:1']);
        $user = db()->first('SELECT id, email FROM users WHERE email = ? AND deleted_at IS NULL', [mb_strtolower($data['email'])]);
        $role = db()->first("SELECT id, label FROM roles WHERE id = ? AND scope = 'tenant'", [(int) $data['role_id']]);
        if (!$user || !$role) {
            Session::toast('error', !$user ? 'Δεν βρέθηκε χρήστης με αυτό το email.' : 'Μη έγκυρος ρόλος.');
            back();
        }
        db()->query(
            'INSERT INTO tenant_users (tenant_id, user_id, role_id, is_owner, invited_by, joined_at) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), is_owner = VALUES(is_owner)',
            [$t['id'], $user['id'], $role['id'], $data['is_owner'] ? 1 : 0, $this->userId(), now()]
        );
        if ($data['is_owner']) {
            db()->update('tenants', ['owner_id' => $user['id']], 'id = ?', [$t['id']]);
        }
        Gate::flush((int) $user['id']);
        Audit::log('tenant.member_added', "Μέλος {$user['email']} ως {$role['label']}", 'user', $user['id'], [], null, (int) $t['id']);
        Session::toast('success', 'Το μέλος αποθηκεύτηκε.');
        redirect("/tenants/{$t['id']}");
    }

    public function removeMember(string $id, string $uid): void
    {
        $this->global('tenants.manage');
        $t = $this->find((int) $id);
        db()->delete('tenant_users', 'tenant_id = ? AND user_id = ?', [$t['id'], (int) $uid]);
        Audit::log('tenant.member_removed', "Αφαίρεση μέλους #{$uid}", 'user', (int) $uid, [], null, (int) $t['id']);
        Session::toast('success', 'Το μέλος αφαιρέθηκε.');
        back();
    }

    /** Είσοδος σε οργανισμό χωρίς συμμετοχή (υποστήριξη) */
    public function enter(string $id): void
    {
        $this->global('tenants.access_all');
        $t = $this->find((int) $id);
        if (!Tenant::switchTo((int) $t['id'])) {
            abort(403);
        }
        Audit::log('tenant.entered', "Είσοδος (υποστήριξη) στον οργανισμό {$t['name']}", 'tenant', $t['id'], [], null, (int) $t['id']);
        Session::toast('info', "Βλέπετε τον οργανισμό «{$t['name']}» ως διαχειριστής πλατφόρμας.");
        redirect(can('crm.dashboard') ? '/crm' : '/');
    }

    // ------------------------------------------------------------------
    private function find(int $id): array
    {
        return db()->first('SELECT * FROM tenants WHERE id = ? AND deleted_at IS NULL', [$id]) ?? abort(404);
    }

    /** Δικαιώματα πλατφόρμας: μόνο από καθολικούς ρόλους (όχι από ρόλο οργανισμού) */
    private function global(string $permission): void
    {
        if (!Gate::allowsGlobal($this->userId(), $permission)) {
            abort(403);
        }
    }
}
