<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Core\Tenant;
use App\Crm\MenuBuilder;

/**
 * Menu builder: μενού ανά οργανισμό / ρόλο / χρήστη (δικαίωμα org.menu)
 * και «Το μενού μου» για κάθε χρήστη (αν δεν το έχει κλειδώσει ο διαχειριστής).
 */
final class MenuBuilderController extends CrmController
{
    /** GET /crm/menu?scope=tenant|role|user|mine&id= */
    public function index(): void
    {
        [$scope, $id] = $this->target(false);
        $mine = $scope === 'mine';
        $uid = $this->userId();
        [$nav, $icons] = MenuBuilder::defaultNav(true);

        // Τι κληρονομεί το επίπεδο και τι έχει δικό του
        $layer = $mine ? (MenuBuilder::layer('user', $uid) ?? []) : (MenuBuilder::layer($scope, $id) ?? []);
        $own = $mine ? ($layer['personal'] ?? null) : ($layer['menu'] ?? null);
        $inherited = match ($scope) {
            'tenant' => ['menu' => null, 'source' => 'default', 'locked' => false, 'lockSource' => null],
            'role'   => $this->resolveFor(0, false, -1),
            'user'   => MenuBuilder::resolve($id, false),
            'mine'   => $this->mineInherited($uid),
        };
        $state = $mine ? MenuBuilder::resolve($uid) : null;
        $base = $own ? MenuBuilder::cleanMenu($own) : $inherited['menu'];
        $applied = MenuBuilder::apply($nav, $icons, $base);
        $config = MenuBuilder::toConfig($applied, $base['hidden'] ?? []);
        // Κρυφά στοιχεία: βγαίνουν από τις ομάδες του builder
        $hidden = array_fill_keys($config['hidden'], true);

        $catalog = [];
        foreach ($nav as $section => $items) {
            foreach ($items as [$href, $ic, $label, $perm]) {
                $perms = $perm === null ? [] : (array) $perm;
                $catalog[$href] = [
                    'href' => $href, 'icon' => $ic, 'label' => $label, 'section' => $section,
                    'perm' => $perms ? implode(' ή ', $perms) : null,
                    'allowed' => !$perms || can_any($perms),
                ];
            }
        }
        // Σελίδες ρυθμίσεων (εκτός μενού από προεπιλογή): διαθέσιμες στα «Κρυμμένα» για προσθήκη
        foreach (MenuBuilder::settingsPages(true) as [$href, $ic, $label, $perm]) {
            $perms = $perm === null ? [] : (array) $perm;
            $catalog[$href] ??= [
                'href' => $href, 'icon' => $ic, 'label' => $label, 'section' => 'Ρυθμίσεις', 'extra' => true,
                'perm' => $perms ? implode(' ή ', $perms) : null,
                'allowed' => !$perms || can_any($perms),
            ];
        }

        view('crm/menu/index', [
            'title'     => $mine ? 'Το μενού μου' : 'Μενού εφαρμογής',
            'scope'     => $scope,
            'scopeId'   => $id,
            'canAdmin'  => can('org.menu'),
            'roles'     => $this->tenantRoles(),
            'members'   => tenant_members(),
            'hasOwn'    => (bool) $own,
            'locked'    => !empty($layer['lock']),
            'inherited' => $inherited,
            'state'     => $state,
            'config'    => $config,
            'hiddenSet' => $hidden,
            'catalog'   => $catalog,
            'sections'  => $icons,
            'overrides' => can('org.menu') ? MenuBuilder::overrides() : [],
        ]);
    }

    /** POST /crm/menu */
    public function save(): void
    {
        [$scope, $id] = $this->target(true);
        $menu = json_decode((string) input('menu', ''), true);
        $menu = is_array($menu) ? MenuBuilder::cleanMenu($menu) : null;
        if (!$menu) {
            Session::toast('error', 'Μη έγκυρο μενού.');
            redirect($this->back($scope, $id));
        }
        if ($scope === 'mine') {
            $uid = $this->userId();
            if (MenuBuilder::resolve($uid)['locked']) {
                Session::toast('error', 'Το μενού ορίζεται από τον διαχειριστή του οργανισμού.');
                redirect($this->back($scope, $id));
            }
            $layer = MenuBuilder::layer('user', $uid) ?? [];
            $layer['personal'] = $menu;
            MenuBuilder::save('user', $uid, $layer);
            Session::toast('success', 'Το μενού σας αποθηκεύτηκε.');
            redirect($this->back($scope, $id));
        }

        $before = MenuBuilder::layer($scope, $id) ?? [];
        $layer = $before;
        $layer['menu'] = $menu;
        if ($scope !== 'user') {
            $layer['lock'] = !empty($_POST['lock']);
        }
        MenuBuilder::save($scope, $id, $layer);
        Audit::log('crm.menu_saved', 'Μενού εφαρμογής · ' . $this->label($scope, $id), 'nav_menu', null,
            ['scope' => $scope, 'scope_id' => $id, 'before' => $before['menu'] ?? null, 'after' => $menu, 'lock' => !empty($layer['lock'])], null, $this->tid());
        Session::toast('success', 'Το μενού αποθηκεύτηκε· ισχύει άμεσα.');
        redirect($this->back($scope, $id));
    }

    /** POST /crm/menu/reset — διαγραφή του μενού του επιπέδου (κληρονομεί από το προηγούμενο) */
    public function reset(): void
    {
        [$scope, $id] = $this->target(true);
        if ($scope === 'mine') {
            $uid = $this->userId();
            $layer = MenuBuilder::layer('user', $uid) ?? [];
            unset($layer['personal']);
            MenuBuilder::save('user', $uid, $layer);
            Session::toast('success', 'Επαναφέρθηκε το μενού του οργανισμού.');
            redirect($this->back($scope, $id));
        }
        $layer = MenuBuilder::layer($scope, $id) ?? [];
        unset($layer['menu'], $layer['lock']);
        MenuBuilder::save($scope, $id, $layer);
        Audit::log('crm.menu_reset', 'Επαναφορά μενού · ' . $this->label($scope, $id), 'nav_menu', null, ['scope' => $scope, 'scope_id' => $id], null, $this->tid());
        Session::toast('success', 'Έγινε επαναφορά· ισχύει το μενού του προηγούμενου επιπέδου.');
        redirect($this->back($scope, $id));
    }

    // ------------------------------------------------------------------ βοηθητικά

    /** Μενού που ισχύει πάνω από τον ρόλο (μόνο οργανισμός) */
    private function resolveFor(int $userId, bool $withUser, int $roleId): array
    {
        return MenuBuilder::resolve($userId, $withUser, $roleId);
    }

    /** Τι θα έβλεπε ο χρήστης χωρίς το προσωπικό του μενού (οργανισμός → ρόλος → μενού χρήστη από διαχειριστή) */
    private function mineInherited(int $uid): array
    {
        $r = MenuBuilder::resolve($uid, false);
        $adminUser = MenuBuilder::layer('user', $uid)['menu'] ?? null;
        if ($adminUser && ($m = MenuBuilder::cleanMenu($adminUser))) {
            $r['menu'] = $m;
            $r['source'] = 'user';
        }
        return $r;
    }

    private function tenantRoles(): array
    {
        $out = [];
        foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
            $out[(int) $r['id']] = $r['label'];
        }
        return $out;
    }

    /** [scope, id] — χωρίς org.menu επιτρέπεται μόνο «mine» */
    private function target(bool $strict): array
    {
        $scope = (string) input('scope', can('org.menu') ? 'tenant' : 'mine');
        $id = (int) input('id', 0);
        if ($scope !== 'mine' && !isset(MenuBuilder::SCOPES[$scope])) {
            $strict ? abort(422) : $scope = 'tenant';
        }
        if ($scope !== 'mine' && !can('org.menu')) {
            $strict ? abort(403) : $scope = 'mine';
        }
        if ($scope === 'role') {
            $roles = $this->tenantRoles();
            if (!isset($roles[$id])) {
                $strict ? abort(422) : $id = (int) (array_key_first($roles) ?? 0);
            }
        }
        if ($scope === 'user') {
            $memberIds = array_map('intval', array_column(tenant_members(), 'id'));
            if (!in_array($id, $memberIds, true)) {
                $strict ? abort(422) : $id = (int) ($memberIds[0] ?? 0);
            }
        }
        return [$scope, in_array($scope, ['tenant', 'mine'], true) ? 0 : $id];
    }

    private function label(string $scope, int $id): string
    {
        return match ($scope) {
            'tenant' => 'Οργανισμός',
            'role'   => 'Ρόλος: ' . ($this->tenantRoles()[$id] ?? $id),
            'user'   => 'Χρήστης: ' . (db()->value('SELECT name FROM users WHERE id = ?', [$id]) ?: $id),
            default  => 'Προσωπικό',
        };
    }

    private function back(string $scope, int $id): string
    {
        return '/crm/menu' . ($scope === 'tenant' ? '' : '?' . http_build_query(array_filter(['scope' => $scope, 'id' => $id ?: null])));
    }
}
