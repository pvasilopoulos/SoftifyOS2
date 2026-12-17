<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Gate;
use App\Core\Session;
use App\Core\Tenant;

/**
 * Ο οργανισμός του χρήστη: επιλογή / εναλλαγή / δημιουργία, στοιχεία, μέλη & ρόλοι μελών.
 */
final class OrganizationController extends Controller
{
    /** Ρυθμίσεις οργανισμού που επεξεργάζεται ο χρήστης με org.settings */
    private const SETTINGS = [
        'company_name' => 'nullable|max:190', 'company_vat' => 'nullable|max:30', 'company_tax_office' => 'nullable|max:100',
        'company_address' => 'nullable|max:255', 'company_phone' => 'nullable|max:40', 'company_email' => 'nullable|email|max:190',
        'company_website' => 'nullable|max:190', 'company_iban' => 'nullable|max:40',
        'currency' => 'required|in:EUR,USD,GBP,CHF,BGN,RON',
        'deal_rotting_days' => 'required|between:1,365',
        // Αρίθμηση, ΦΠΑ, όροι κ.λπ.: App\Crm\BillingSettings (/crm/billing/settings)
    ];

    public function select(): void
    {
        $uid = $this->userId();
        $orgs = db()->all(
            'SELECT t.*, tu.is_owner, r.label AS role_label, r.color AS role_color,
                    (SELECT COUNT(*) FROM tenant_users x WHERE x.tenant_id = t.id) AS members,
                    (SELECT COUNT(*) FROM crm_contacts c WHERE c.tenant_id = t.id AND c.deleted_at IS NULL) AS contacts
             FROM tenant_users tu JOIN tenants t ON t.id = tu.tenant_id LEFT JOIN roles r ON r.id = tu.role_id
             WHERE tu.user_id = ? AND t.deleted_at IS NULL ORDER BY t.name',
            [$uid]
        );
        view('organizations/select', [
            'title'     => 'Οι οργανισμοί μου',
            'orgs'      => $orgs,
            'current'   => Tenant::id(),
            'canCreate' => $this->canCreate(),
        ]);
    }

    public function switch(): void
    {
        $id = (int) input('tenant_id', 0);
        if (!Tenant::switchTo($id)) {
            Session::toast('error', 'Δεν έχετε πρόσβαση σε αυτόν τον οργανισμό ή είναι σε αναστολή.');
            back();
        }
        Audit::log('tenant.switched', 'Εναλλαγή σε οργανισμό: ' . Tenant::current()['name'], 'tenant', $id);
        Session::toast('success', 'Εργάζεστε τώρα στον οργανισμό «' . Tenant::current()['name'] . '».');
        redirect(can('crm.dashboard') ? '/crm' : '/');
    }

    public function create(): void
    {
        if (!$this->canCreate()) {
            abort(403, 'Η δημιουργία οργανισμών δεν επιτρέπεται.');
        }
        $data = $this->validate(['name' => 'required|min:2|max:150', 'color' => 'nullable|color']);
        $id = db()->transaction(fn () => Tenant::create($data['name'], $this->userId(), ['color' => $data['color'] ?? '#6366f1']));
        Audit::log('tenant.created', "Νέος οργανισμός: {$data['name']}", 'tenant', $id, [], null, $id);
        Tenant::switchTo($id);
        Session::toast('success', "Ο οργανισμός «{$data['name']}» δημιουργήθηκε. Είστε ο ιδιοκτήτης του.");
        redirect('/organization');
    }

    public function show(): void
    {
        $t = Tenant::current();
        $settings = [];
        foreach (array_keys(self::SETTINGS) as $k) {
            $settings[$k] = Tenant::setting($k);
        }
        view('organizations/show', [
            'title'     => $t['name'],
            'tenant'    => $t,
            'settings'  => $settings,
            'members'   => $this->members((int) $t['id']),
            'roles'     => $this->assignableRoles(),
            'stats'     => [
                'members'   => (int) db()->value('SELECT COUNT(*) FROM tenant_users WHERE tenant_id = ?', [$t['id']]),
                'contacts'  => (int) db()->value('SELECT COUNT(*) FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL', [$t['id']]),
                'companies' => (int) db()->value('SELECT COUNT(*) FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL', [$t['id']]),
                'deals'     => (int) db()->value('SELECT COUNT(*) FROM crm_deals WHERE tenant_id = ? AND deleted_at IS NULL', [$t['id']]),
            ],
            'newUser'   => Session::getFlash('new_member_password'),
        ]);
    }

    public function update(): void
    {
        $t = Tenant::current();
        $rules = ['name' => 'required|min:2|max:150', 'color' => 'required|color'] + self::SETTINGS;
        $data = $this->validate($rules);

        $before = ['name' => $t['name'], 'color' => $t['color']];
        db()->update('tenants', ['name' => $data['name'], 'color' => $data['color']], 'id = ?', [$t['id']]);
        $changes = Audit::diff($before, $data, ['name', 'color']);
        foreach (array_keys(self::SETTINGS) as $k) {
            $new = $data[$k] === null ? '' : (string) $data[$k];
            if ((string) Tenant::setting($k) !== $new) {
                $changes[$k] = ['from' => Tenant::setting($k), 'to' => $new];
                Tenant::setSetting($k, $new);
            }
        }
        if ($changes) {
            Audit::log('tenant.updated', 'Ενημέρωση στοιχείων οργανισμού', 'tenant', $t['id'], ['changes' => $changes]);
        }
        Session::toast('success', 'Οι ρυθμίσεις του οργανισμού αποθηκεύτηκαν.');
        redirect('/organization#settings');
    }

    // ------------------------------------------------------------------ Μέλη
    public function addMember(): void
    {
        $t = Tenant::current();
        $tid = (int) $t['id'];
        $data = $this->validate([
            'email'   => 'required|email|max:190',
            'name'    => 'nullable|min:2|max:100',
            'role_id' => 'required|integer',
        ]);
        $role = $this->checkAssignable((int) $data['role_id']);

        if ($t['max_users'] && (int) db()->value('SELECT COUNT(*) FROM tenant_users WHERE tenant_id = ?', [$tid]) >= (int) $t['max_users']) {
            Session::toast('error', "Ο οργανισμός έχει φτάσει το όριο των {$t['max_users']} μελών.");
            back();
        }

        $email = mb_strtolower($data['email']);
        $user = db()->first('SELECT id, name, email, status, deleted_at FROM users WHERE email = ?', [$email]);
        if ($user && $user['deleted_at']) {
            Session::toast('error', 'Ο λογαριασμός με αυτό το email είναι διαγραμμένος.');
            back();
        }

        if (!$user) {
            if (!$data['name']) {
                Session::flash('_errors', ['name' => 'Δεν υπάρχει λογαριασμός με αυτό το email — συμπληρώστε όνομα για να δημιουργηθεί.']);
                Session::flash('_old', $_POST);
                back();
            }
            $password = $this->tempPassword();
            $username = $this->uniqueUsername($email);
            $uid = db()->insert('users', [
                'uuid' => uuid4(), 'name' => $data['name'], 'email' => $email, 'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active',
                'must_change_password' => 1, 'created_by' => $this->userId(), 'created_at' => now(),
            ]);
            $defaultRole = db()->value('SELECT id FROM roles WHERE name = ?', [setting('default_role', 'user')]);
            if ($defaultRole) {
                db()->insert('user_roles', ['user_id' => $uid, 'role_id' => $defaultRole, 'granted_by' => $this->userId()]);
            }
            Audit::log('user.created', "Νέος χρήστης από οργανισμό: {$email}", 'user', $uid);
            $user = ['id' => $uid, 'name' => $data['name'], 'email' => $email];
            $mailError = \App\Mail\Mailer::enabled()
                ? \App\Mail\PasswordReset::sendLink($user, 'invite', (string) (\App\Core\Auth::user()['name'] ?? ''), (string) (Tenant::current()['name'] ?? ''))
                : 'off';
            if ($mailError === null) {
                Session::toast('success', "Στάλθηκε πρόσκληση στο {$email} για να ορίσει κωδικό.");
            } else {
                // Χωρίς email: ο προσωρινός κωδικός εμφανίζεται μία φορά στον διαχειριστή
                Session::flash('new_member_password', ['email' => $email, 'password' => $password]);
            }
        }

        if (Tenant::isMember((int) $user['id'], $tid)) {
            Session::toast('warning', "Ο/Η {$user['name']} είναι ήδη μέλος.");
            back();
        }
        db()->insert('tenant_users', [
            'tenant_id' => $tid, 'user_id' => $user['id'], 'role_id' => $role['id'],
            'invited_by' => $this->userId(), 'joined_at' => now(),
        ]);
        Audit::log('tenant.member_added', "Νέο μέλος: {$user['email']} ως {$role['label']}", 'user', $user['id']);
        Session::toast('success', "Ο/Η {$user['name']} προστέθηκε ως {$role['label']}.");
        redirect('/organization#members');
    }

    public function updateMember(string $id): void
    {
        $tid = (int) Tenant::id();
        $member = $this->manageableMember((int) $id);
        $role = $this->checkAssignable((int) input('role_id', 0));
        db()->update('tenant_users', ['role_id' => $role['id']], 'tenant_id = ? AND user_id = ?', [$tid, $member['user_id']]);
        Gate::flush((int) $member['user_id']);
        Audit::log('tenant.member_role', "Ρόλος μέλους {$member['email']}: " . ($member['role_label'] ?? '—') . " → {$role['label']}", 'user', $member['user_id']);
        Session::toast('success', 'Ο ρόλος ενημερώθηκε.');
        redirect('/organization#members');
    }

    public function removeMember(string $id): void
    {
        $tid = (int) Tenant::id();
        $member = $this->manageableMember((int) $id);
        db()->delete('tenant_users', 'tenant_id = ? AND user_id = ?', [$tid, $member['user_id']]);
        db()->query('DELETE m FROM crm_team_members m JOIN crm_teams t ON t.id = m.team_id WHERE t.tenant_id = ? AND m.user_id = ?', [$tid, $member['user_id']]);
        Audit::log('tenant.member_removed', "Αφαίρεση μέλους: {$member['email']}", 'user', $member['user_id']);
        Session::toast('success', "Ο/Η {$member['name']} αφαιρέθηκε από τον οργανισμό. Οι εγγραφές του παραμένουν.");
        redirect('/organization#members');
    }

    // ------------------------------------------------------------------
    private function canCreate(): bool
    {
        $uid = $this->userId();
        return setting('allow_tenant_signup', '0') === '1' || Gate::allowsGlobal($uid, 'tenants.manage');
    }

    private function members(int $tid): array
    {
        return db()->all(
            'SELECT tu.*, u.name, u.email, u.status, u.last_login_at, r.label AS role_label, r.color AS role_color, r.level AS role_level,
                    (SELECT COUNT(*) FROM crm_deals d WHERE d.tenant_id = tu.tenant_id AND d.owner_id = u.id AND d.status = \'open\' AND d.deleted_at IS NULL) AS open_deals,
                    (SELECT GROUP_CONCAT(t.name SEPARATOR \', \') FROM crm_team_members m JOIN crm_teams t ON t.id = m.team_id WHERE t.tenant_id = tu.tenant_id AND m.user_id = u.id) AS teams
             FROM tenant_users tu JOIN users u ON u.id = tu.user_id LEFT JOIN roles r ON r.id = tu.role_id
             WHERE tu.tenant_id = ? AND u.deleted_at IS NULL ORDER BY tu.is_owner DESC, r.level DESC, u.name',
            [$tid]
        );
    }

    /** Ρόλοι οργανισμού που μπορεί να αναθέσει ο χρήστης (εμβέλεια tenant, χαμηλότερη βαθμίδα) */
    private function assignableRoles(): array
    {
        $uid = $this->userId();
        return array_values(array_filter(
            db()->all("SELECT id, name, label, color, level, description FROM roles WHERE scope = 'tenant' ORDER BY level DESC"),
            static fn ($r) => Gate::canAssignRole($uid, $r)
        ));
    }

    private function checkAssignable(int $roleId): array
    {
        foreach ($this->assignableRoles() as $r) {
            if ((int) $r['id'] === $roleId) {
                return $r;
            }
        }
        abort(403, 'Δεν μπορείτε να αναθέσετε αυτόν τον ρόλο.');
    }

    /** Μέλος που μπορεί να διαχειριστεί ο χρήστης: όχι ο εαυτός του, όχι ο ιδιοκτήτης, όχι ίση/ανώτερη βαθμίδα */
    private function manageableMember(int $userId): array
    {
        $tid = (int) Tenant::id();
        $m = db()->first(
            'SELECT tu.*, u.name, u.email, r.label AS role_label, r.level AS role_level FROM tenant_users tu
             JOIN users u ON u.id = tu.user_id LEFT JOIN roles r ON r.id = tu.role_id WHERE tu.tenant_id = ? AND tu.user_id = ?',
            [$tid, $userId]
        ) ?? abort(404);
        $me = $this->userId();
        if ((int) $m['user_id'] === $me) {
            abort(403, 'Δεν μπορείτε να αλλάξετε τη δική σας συμμετοχή.');
        }
        if ((int) $m['is_owner'] === 1 && !Gate::isSuper($me)) {
            abort(403, 'Ο ιδιοκτήτης του οργανισμού δεν μπορεί να τροποποιηθεί.');
        }
        if (!Gate::isSuper($me) && (int) ($m['role_level'] ?? 0) >= Gate::level($me)) {
            abort(403, 'Το μέλος έχει ίση ή ανώτερη βαθμίδα από εσάς.');
        }
        return $m;
    }

    private function tempPassword(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $pw = '';
        for ($i = 0; $i < 10; $i++) {
            $pw .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $pw . random_int(10, 99) . '!';
    }

    private function uniqueUsername(string $email): string
    {
        $base = preg_replace('/[^a-z0-9_.\-]/', '', strtolower(strstr($email, '@', true) ?: 'user')) ?: 'user';
        $name = $base;
        $i = 2;
        while (db()->value('SELECT 1 FROM users WHERE username = ?', [$name])) {
            $name = $base . $i++;
        }
        return $name;
    }
}
