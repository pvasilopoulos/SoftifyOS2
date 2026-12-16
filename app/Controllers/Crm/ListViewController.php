<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\ListViews;
use App\Crm\SavedViews;

/**
 * Ρυθμίσεις ευρετηρίων (στήλες, φίλτρα, προεπιλογές) ανά οργανισμό / ρόλο / χρήστη,
 * και οι προσωπικές στήλες κάθε χρήστη από την ίδια τη λίστα.
 */
final class ListViewController extends CrmController
{
    /** GET /crm/list-views?entity=&scope=&id= */
    public function index(): void
    {
        $entity = (string) input('entity', 'companies');
        if (!ListViews::exists($entity)) {
            $entity = 'companies';
        }
        $scope = (string) input('scope', 'tenant');
        if (!isset(ListViews::SCOPES[$scope])) {
            $scope = 'tenant';
        }
        $roles = $this->tenantRoles();
        $members = tenant_members();
        $id = (int) input('id', 0);
        if ($scope === 'role' && !isset($roles[$id])) {
            $id = (int) (array_key_first($roles) ?? 0);
        }
        if ($scope === 'user' && !in_array($id, array_map('intval', array_column($members, 'id')), true)) {
            $id = (int) ($members[0]['id'] ?? 0);
        }

        $def = ListViews::definition($entity);
        $layer = ListViews::layer($entity, $scope, $id) ?? [];
        $inherited = $this->inherited($entity, $scope, $id);
        $effective = match ($scope) {
            'tenant' => ListViews::resolve($entity, 0, false, -1),
            'role'   => ListViews::resolve($entity, 0, false, $id),
            'user'   => ListViews::resolve($entity, $id),
        };

        view('crm/list_views/index', [
            'title'     => 'Ρυθμίσεις ευρετηρίων',
            'entity'    => $entity,
            'entities'  => ListViews::entities(),
            'def'       => $def,
            'scope'     => $scope,
            'scopeId'   => $id,
            'roles'     => $roles,
            'members'   => $members,
            'layer'     => $layer,
            'inherited' => $inherited,
            'effective' => $effective,
            'overrides' => ListViews::overrides($entity),
            'targetRole' => $scope === 'user' && $id ? ListViews::roleOf($id) : null,
            'personalUsers' => $scope === 'user' ? [] : ListViews::personalUsers($entity, $scope === 'role' ? $id : null),
        ]);
    }

    /** POST /crm/list-views — αποθήκευση ενός επιπέδου */
    public function save(): void
    {
        [$entity, $scope, $id] = $this->target();
        $def = ListViews::definition($entity);
        $override = (array) ($_POST['override'] ?? []);
        $config = [];
        foreach (array_keys($def['layouts']) as $lk) {
            if (!empty($override['columns'][$lk])) {
                $config['columns'][$lk] = (array) ($_POST['columns'][$lk] ?? []);
            }
        }
        if (!empty($override['filters'])) {
            $config['filters'] = (array) ($_POST['filters'] ?? []);
        }
        foreach ((array) ($_POST['defaults'] ?? []) as $k => $v) {
            if (is_array($v)) {
                // Λίστα πεδίων (π.χ. γραμμή κάτω από το όνομα): ορίζεται μόνο αν είναι τσεκαρισμένη η «Παράκαμψη»
                if (!empty($v['_on'])) {
                    unset($v['_on']);
                    $config['defaults'][$k] = array_values($v);
                }
                continue;
            }
            if ($v !== '' && $v !== null) {
                $config['defaults'][$k] = $v;
            }
        }
        if ($scope !== 'user') {
            $config['lock'] = (array) ($_POST['lock'] ?? []);
        } elseif (!empty($_POST['clear_personal'])) {
            unset($config['personal']);
        } else {
            // οι προσωπικές επιλογές του χρήστη δεν χάνονται όταν ο διαχειριστής αποθηκεύει
            $config['personal'] = ListViews::layer($entity, 'user', $id)['personal'] ?? [];
        }
        foreach ($config['columns'] ?? [] as $lk => $keys) {
            if (!$keys) {
                Session::toast('error', 'Επιλέξτε τουλάχιστον μία στήλη για τη διάταξη «' . $def['layouts'][$lk]['label'] . '».');
                redirect($this->backUrl($entity, $scope, $id));
            }
        }

        $before = ListViews::layer($entity, $scope, $id);
        ListViews::save($entity, $scope, $id, $config);
        Audit::log('crm.list_view_saved', 'Ρυθμίσεις ευρετηρίου «' . $def['label'] . '» · ' . $this->targetLabel($scope, $id), 'list_view', null, [
            'entity' => $entity, 'scope' => $scope, 'scope_id' => $id, 'before' => $before, 'after' => ListViews::sanitize($entity, $config),
        ], null, $this->tid());
        Session::toast('success', 'Οι ρυθμίσεις αποθηκεύτηκαν.');
        redirect($this->backUrl($entity, $scope, $id));
    }

    /** POST /crm/list-views/reset — διαγραφή επιπέδου (επιστροφή στην κληρονομιά) */
    public function reset(): void
    {
        [$entity, $scope, $id] = $this->target();
        ListViews::delete($entity, $scope, $id);
        Audit::log('crm.list_view_reset', 'Επαναφορά ρυθμίσεων ευρετηρίου «' . ListViews::definition($entity)['label'] . '» · ' . $this->targetLabel($scope, $id),
            'list_view', null, ['entity' => $entity, 'scope' => $scope, 'scope_id' => $id], null, $this->tid());
        Session::toast('success', 'Έγινε επαναφορά· ισχύουν οι ρυθμίσεις του προηγούμενου επιπέδου.');
        redirect($this->backUrl($entity, $scope, $id));
    }

    /** POST /crm/list-views/clear-personal — σβήνει τις προσωπικές επιλογές των χρηστών του επιπέδου (οργανισμός: όλοι, ρόλος: τα μέλη του) */
    public function clearPersonal(): void
    {
        [$entity, $scope, $id] = $this->target();
        if ($scope === 'user') {
            abort(422);
        }
        $users = ListViews::personalUsers($entity, $scope === 'role' ? $id : null);
        foreach ($users as $u) {
            ListViews::clearPersonal($entity, $u['id']);
        }
        Audit::log('crm.list_view_personal_cleared', 'Διαγραφή προσωπικών επιλογών ευρετηρίου «' . ListViews::definition($entity)['label'] . '» · ' . count($users) . ' χρήστες',
            'list_view', null, ['entity' => $entity, 'scope' => $scope, 'scope_id' => $id, 'users' => array_column($users, 'id')], null, $this->tid());
        Session::toast('success', count($users) === 1 ? 'Σβήστηκαν οι προσωπικές επιλογές 1 χρήστη.' : 'Σβήστηκαν οι προσωπικές επιλογές ' . count($users) . ' χρηστών.');
        redirect($this->backUrl($entity, $scope, $id));
    }

    /** POST /crm/list-views/{entity}/mine — προσωπικές στήλες από τη λίστα (JSON) */
    public function mine(string $entity): void
    {
        if (!ListViews::exists($entity) || !can(ListViews::entities()[$entity]['perm'])) {
            json(['error' => 'Δεν επιτρέπεται.'], 403);
        }
        $body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
        $resolved = ListViews::resolve($entity);
        $uid = (int) $this->userId();

        // Ενεργή αποθηκευμένη προβολή: οι αλλαγές πάνε στην προβολή (αν επιτρέπεται) ή κρατιούνται ως προσωρινές
        $svId = (int) ($body['sv'] ?? $this->refererSv());
        $view = $svId ? SavedViews::find($entity, $svId) : null;
        if ($view) {
            $this->mineInView($entity, $view, $body, $resolved);
        }

        // Προσωπικά φίλτρα πεδίων (κουμπί «Φίλτρα πεδίων» της λίστας)
        if (array_key_exists('filters', $body) || !empty($body['reset_filters'])) {
            if (!empty($resolved['config']['lock']['filters'])) {
                json(['error' => 'Τα φίλτρα αυτής της λίστας ορίζονται από τον διαχειριστή.'], 403);
            }
            $layer = ListViews::layer($entity, 'user', $uid) ?? [];
            if (!empty($body['reset_filters'])) {
                unset($layer['personal']['filters']);
            } else {
                // τα βασικά φίλτρα μένουν όπως ορίζονται· ο χρήστης επιλέγει μόνο φίλτρα πεδίων
                $base = array_values(array_filter($resolved['config']['filters'], static fn ($k) => !str_starts_with($k, 'ff:')));
                $mine = array_values(array_filter((array) $body['filters'], static fn ($k) => is_string($k) && str_starts_with($k, 'ff:')));
                $layer['personal']['filters'] = [...$base, ...$mine];
            }
            ListViews::save($entity, 'user', $uid, $layer);
            $now = ListViews::resolve($entity);
            json(['ok' => true, 'filters' => $now['config']['filters'], 'source' => $now['source']['filters']]);
        }

        if (!empty($resolved['config']['lock']['columns'])) {
            json(['error' => 'Οι στήλες αυτής της λίστας ορίζονται από τον διαχειριστή.'], 403);
        }
        $layout = (string) ($body['layout'] ?? '');
        $def = ListViews::definition($entity);
        if (!isset($def['layouts'][$layout])) {
            json(['error' => 'Άγνωστη διάταξη.'], 422);
        }
        $layer = ListViews::layer($entity, 'user', $uid) ?? [];
        if (!empty($body['reset'])) {
            unset($layer['personal']['columns'][$layout]);
        } else {
            $cols = array_values(array_filter((array) ($body['columns'] ?? []), 'is_string'));
            if (!$cols) {
                json(['error' => 'Επιλέξτε τουλάχιστον μία στήλη.'], 422);
            }
            $layer['personal']['columns'][$layout] = $cols;
        }
        ListViews::save($entity, 'user', $uid, $layer);
        $now = ListViews::resolve($entity);
        json(['ok' => true, 'columns' => $now['config']['columns'][$layout], 'source' => $now['source']['columns.' . $layout]]);
    }

    /** Στήλες / φίλτρα πεδίων όταν είναι ενεργή μια αποθηκευμένη προβολή */
    private function mineInView(string $entity, array $view, array $body, array $resolved): never
    {
        $_GET['sv'] = $view['id'];
        $editable = SavedViews::canEdit($view);
        $effective = SavedViews::apply($entity, $resolved['config']);
        $isFilters = array_key_exists('filters', $body) || !empty($body['reset_filters']);
        $section = $isFilters ? 'filters' : 'columns';
        if (!$editable && $view['locked']) {
            json(['error' => 'Η προβολή «' . $view['name'] . '» είναι κλειδωμένη. Αντιγράψτε την ως προσωπική (Προβολές → ⋯) για να την αλλάξετε.'], 403);
        }
        if (!$editable && !empty($resolved['config']['lock'][$section])) {
            json(['error' => $isFilters ? 'Τα φίλτρα αυτής της λίστας ορίζονται από τον διαχειριστή.' : 'Οι στήλες αυτής της λίστας ορίζονται από τον διαχειριστή.'], 403);
        }
        $draft = SavedViews::draft($entity, $view['id']) ?? [];
        $config = $view['config'];
        if ($isFilters) {
            if (!empty($body['reset_filters'])) {
                unset($draft['filters']);
                $value = null;
            } else {
                $base = array_values(array_filter($effective['filters'], static fn ($k) => !str_starts_with($k, 'ff:')));
                $mine = array_values(array_filter((array) $body['filters'], static fn ($k) => is_string($k) && str_starts_with($k, 'ff:')));
                $value = [...$base, ...$mine];
            }
            if ($editable) {
                if ($value === null) {
                    unset($config['filters']);
                } else {
                    $config['filters'] = $value;
                }
            } elseif ($value !== null) {
                $draft['filters'] = $value;
            }
        } else {
            $layout = (string) ($body['layout'] ?? '');
            if (!isset(ListViews::definition($entity)['layouts'][$layout])) {
                json(['error' => 'Άγνωστη διάταξη.'], 422);
            }
            $cols = array_values(array_filter((array) ($body['columns'] ?? []), 'is_string'));
            if (empty($body['reset']) && !$cols) {
                json(['error' => 'Επιλέξτε τουλάχιστον μία στήλη.'], 422);
            }
            if (!empty($body['reset'])) {
                unset($draft['columns'][$layout]);
                if (empty($draft['columns'])) {
                    unset($draft['columns']);
                }
            } elseif ($editable) {
                $config['columns'][$layout] = $cols;
            } else {
                $draft['columns'][$layout] = $cols;
            }
        }
        if ($editable) {
            SavedViews::update($view['id'], ['config' => ListViews::sanitize($entity, $config)]);
            if (!empty($body['reset']) || !empty($body['reset_filters'])) {
                SavedViews::setDraft($entity, $view['id'], $draft ?: null);
            }
        } else {
            SavedViews::setDraft($entity, $view['id'], $draft ?: null);
        }
        SavedViews::flush();
        $now = SavedViews::apply($entity, ListViews::resolve($entity)['config']);
        $out = ['ok' => true, 'view' => $view['id'], 'saved_to' => $editable ? 'view' : 'draft', 'source' => $editable ? 'view' : 'mine'];
        if ($isFilters) {
            $out['filters'] = $now['filters'];
        } else {
            $out['columns'] = $now['columns'][(string) $body['layout']] ?? [];
        }
        json($out);
    }

    private function refererSv(): int
    {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        parse_str((string) parse_url($ref, PHP_URL_QUERY), $q);
        return isset($q['sv']) && is_scalar($q['sv']) ? (int) $q['sv'] : 0;
    }

    // ------------------------------------------------------------------ βοηθητικά

    /** Ρόλοι που ανατίθενται σε μέλη οργανισμού: id => label */
    private function tenantRoles(): array
    {
        $out = [];
        foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
            $out[(int) $r['id']] = $r['label'];
        }
        return $out;
    }

    /** Τι κληρονομεί το επίπεδο που επεξεργαζόμαστε (χωρίς το ίδιο) */
    private function inherited(string $entity, string $scope, int $id): array
    {
        return match ($scope) {
            'tenant' => ['config' => ListViews::base($entity), 'source' => []],
            'role'   => ListViews::resolve($entity, 0, false, -1),
            'user'   => ListViews::resolve($entity, $id, false),
        };
    }

    private function target(): array
    {
        $entity = (string) input('entity', '');
        $scope = (string) input('scope', '');
        $id = (int) input('id', 0);
        if (!ListViews::exists($entity) || !isset(ListViews::SCOPES[$scope])) {
            abort(422);
        }
        if ($scope === 'role' && !isset($this->tenantRoles()[$id])) {
            abort(422);
        }
        if ($scope === 'user' && !in_array($id, array_map('intval', array_column(tenant_members(), 'id')), true)) {
            abort(422);
        }
        return [$entity, $scope, $scope === 'tenant' ? 0 : $id];
    }

    private function targetLabel(string $scope, int $id): string
    {
        return match ($scope) {
            'tenant' => 'Οργανισμός',
            'role'   => 'Ρόλος: ' . ($this->tenantRoles()[$id] ?? $id),
            'user'   => 'Χρήστης: ' . (db()->value('SELECT name FROM users WHERE id = ?', [$id]) ?: $id),
        };
    }

    private function backUrl(string $entity, string $scope, int $id): string
    {
        return '/crm/list-views?' . http_build_query(array_filter(['entity' => $entity, 'scope' => $scope, 'id' => $scope === 'tenant' ? null : $id]));
    }
}
