<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\NavPrefs;

/** Ρυθμίσεις «Πλοήγηση & καρτέλες» ανά οργανισμό / ρόλο / χρήστη, και η προσωπική επιλογή του χρήστη. */
final class NavPrefsController extends CrmController
{
    /** GET /crm/navigation?scope=&id= */
    public function index(): void
    {
        [$scope, $id] = $this->target(false);
        $roles = $this->tenantRoles();
        $members = tenant_members();

        $inherited = match ($scope) {
            'tenant' => ['values' => NavPrefs::defaults(), 'source' => array_fill_keys(array_keys(NavPrefs::SETTINGS), 'default'), 'lock' => []],
            'role'   => NavPrefs::resolve(0, false, -1),
            'user'   => NavPrefs::resolve($id, false),
        };
        $effective = match ($scope) {
            'tenant' => NavPrefs::resolve(0, false, -1),
            'role'   => NavPrefs::resolve(0, false, $id),
            'user'   => NavPrefs::resolve($id),
        };

        view('crm/navigation/index', [
            'title'     => 'Πλοήγηση & καρτέλες',
            'scope'     => $scope,
            'scopeId'   => $id,
            'roles'     => $roles,
            'members'   => $members,
            'layer'     => NavPrefs::layer($scope, $id) ?? [],
            'inherited' => $inherited,
            'effective' => $effective,
            'overrides' => NavPrefs::overrides(),
        ]);
    }

    /** POST /crm/navigation */
    public function save(): void
    {
        [$scope, $id] = $this->target(true);
        $before = NavPrefs::layer($scope, $id);
        $config = ['values' => []];
        foreach (array_keys(NavPrefs::SETTINGS) as $k) {
            $v = $_POST['values'][$k] ?? '';
            if ($v !== '') {
                $config['values'][$k] = $v;
            }
        }
        if ($scope !== 'user') {
            $config['lock'] = (array) ($_POST['lock'] ?? []);
        } elseif (empty($_POST['clear_personal'])) {
            $config['personal'] = $before['personal'] ?? [];
        }
        NavPrefs::save($scope, $id, $config);
        Audit::log('crm.nav_prefs_saved', 'Ρυθμίσεις πλοήγησης · ' . $this->label($scope, $id), 'nav_prefs', null,
            ['scope' => $scope, 'scope_id' => $id, 'before' => $before, 'after' => NavPrefs::sanitize($config)], null, $this->tid());
        Session::toast('success', 'Οι ρυθμίσεις πλοήγησης αποθηκεύτηκαν.');
        redirect($this->back($scope, $id));
    }

    /** POST /crm/navigation/reset */
    public function reset(): void
    {
        [$scope, $id] = $this->target(true);
        NavPrefs::delete($scope, $id);
        Audit::log('crm.nav_prefs_reset', 'Επαναφορά ρυθμίσεων πλοήγησης · ' . $this->label($scope, $id), 'nav_prefs', null,
            ['scope' => $scope, 'scope_id' => $id], null, $this->tid());
        Session::toast('success', 'Έγινε επαναφορά· ισχύουν οι ρυθμίσεις του προηγούμενου επιπέδου.');
        redirect($this->back($scope, $id));
    }

    /** POST /crm/navigation/mine — προσωπική επιλογή (JSON {key: value} ή {reset: true}) */
    public function mine(): void
    {
        $body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
        $uid = $this->userId();
        $r = NavPrefs::resolve();
        $layer = NavPrefs::layer('user', $uid) ?? [];
        if (!empty($body['reset'])) {
            unset($layer['personal']);
        } else {
            foreach (NavPrefs::PERSONAL as $k) {
                if (!array_key_exists($k, $body)) {
                    continue;
                }
                if (!empty($r['lock'][$k])) {
                    json(['error' => 'Η ρύθμιση «' . NavPrefs::SETTINGS[$k][0] . '» ορίζεται από τον διαχειριστή.'], 403);
                }
                $layer['personal'][$k] = $body[$k];
            }
        }
        NavPrefs::save('user', $uid, $layer);
        json(['ok' => true, 'prefs' => NavPrefs::forClient()]);
    }

    // ------------------------------------------------------------------ βοηθητικά

    private function tenantRoles(): array
    {
        $out = [];
        foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
            $out[(int) $r['id']] = $r['label'];
        }
        return $out;
    }

    /** [scope, id]· σε POST απορρίπτει άκυρο στόχο, σε GET πέφτει στον πρώτο διαθέσιμο */
    private function target(bool $strict): array
    {
        $scope = (string) input('scope', 'tenant');
        $id = (int) input('id', 0);
        if (!isset(NavPrefs::SCOPES[$scope])) {
            $strict ? abort(422) : $scope = 'tenant';
        }
        $roles = $this->tenantRoles();
        $memberIds = array_map('intval', array_column(tenant_members(), 'id'));
        if ($scope === 'role' && !isset($roles[$id])) {
            $strict ? abort(422) : $id = (int) (array_key_first($roles) ?? 0);
        }
        if ($scope === 'user' && !in_array($id, $memberIds, true)) {
            $strict ? abort(422) : $id = (int) ($memberIds[0] ?? 0);
        }
        return [$scope, $scope === 'tenant' ? 0 : $id];
    }

    private function label(string $scope, int $id): string
    {
        return match ($scope) {
            'tenant' => 'Οργανισμός',
            'role'   => 'Ρόλος: ' . ($this->tenantRoles()[$id] ?? $id),
            'user'   => 'Χρήστης: ' . (db()->value('SELECT name FROM users WHERE id = ?', [$id]) ?: $id),
        };
    }

    private function back(string $scope, int $id): string
    {
        return '/crm/navigation' . ($scope === 'tenant' ? '' : '?' . http_build_query(['scope' => $scope, 'id' => $id]));
    }
}
