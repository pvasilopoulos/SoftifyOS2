<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Crm\ListViews;
use App\Crm\SavedViews;

/**
 * Αποθηκευμένες προβολές λίστας: δημιουργία από την τρέχουσα κατάσταση της λίστας, αποθήκευση αλλαγών,
 * μετονομασία / κοινοποίηση / κλείδωμα / προεπιλογή, αντιγραφή, διαγραφή, σειρά, καρφίτσωμα (JSON).
 */
final class SavedViewController extends CrmController
{
    /** GET /crm/saved-views?entity= — διαχείριση όλων των προβολών του οργανισμού */
    public function index(): void
    {
        $entity = (string) input('entity', 'companies');
        if (!ListViews::exists($entity)) {
            $entity = 'companies';
        }
        $def = ListViews::definition($entity);
        view('crm/saved_views/index', [
            'title'    => 'Προβολές λίστας',
            'entity'   => $entity,
            'def'      => $def,
            'entities' => ListViews::entities(),
            'views'    => SavedViews::all($entity),
            'roles'    => $this->roles(),
        ]);
    }

    /** POST /crm/saved-views/{entity} — νέα προβολή από την τρέχουσα κατάσταση */
    public function store(string $entity): void
    {
        $this->guard($entity);
        $b = $this->body();
        [$scope, $scopeId] = $this->scopeFrom($b);
        $name = $this->name($b);
        $current = $this->effective($entity, (int) ($b['sv'] ?? 0));
        $query = SavedViews::parseQuery((string) ($b['qs'] ?? ''));
        if (!empty($b['relative'])) {
            $query = SavedViews::relativize($query);
        }
        $id = SavedViews::create($entity, [
            'name'        => $name,
            'description' => $this->str($b['description'] ?? null, 500),
            'icon'        => in_array($b['icon'] ?? '', SavedViews::ICONS, true) ? $b['icon'] : null,
            'color'       => in_array($b['color'] ?? '', SavedViews::COLORS, true) ? $b['color'] : null,
            'scope'       => $scope,
            'scope_id'    => $scopeId,
            'config'      => SavedViews::snapshot($entity, $current),
            'query'       => $query,
            'locked'      => $scope !== 'user' && !empty($b['locked']) ? 1 : 0,
            'is_default'  => !empty($b['is_default']) && ($scope === 'user' || SavedViews::canShare()),
        ]);
        // η προσωρινή κατάσταση της προβολής από την οποία ξεκίνησε δεν χρειάζεται πια
        if (!empty($b['sv'])) {
            SavedViews::setDraft($entity, (int) $b['sv'], null);
        }
        if (!isset($b['pin']) || !empty($b['pin'])) {
            $pins = SavedViews::pinned($entity);
            if (!in_array($id, $pins, true)) {
                SavedViews::togglePin($entity, $id);
            }
        }
        Audit::log('crm.saved_view_create', 'Νέα προβολή λίστας «' . $name . '» (' . ListViews::entities()[$entity]['label'] . ', ' . SavedViews::SCOPES[$scope] . ')', 'list_view', null, ['entity' => $entity, 'view_id' => $id]);
        $v = SavedViews::find($entity, $id);
        json(['ok' => true, 'id' => $id, 'url' => SavedViews::url($v, ListViews::entities()[$entity]['url'])]);
    }

    /** POST /crm/saved-views/{entity}/{id} — όνομα, εικονίδιο, κοινοποίηση, κλείδωμα, προεπιλογή */
    public function update(string $entity, string $id): void
    {
        $v = $this->editable($entity, (int) $id);
        $b = $this->body();
        $f = [
            'name'        => $this->name($b),
            'description' => $this->str($b['description'] ?? null, 500),
            'icon'        => in_array($b['icon'] ?? '', SavedViews::ICONS, true) ? $b['icon'] : null,
            'color'       => in_array($b['color'] ?? '', SavedViews::COLORS, true) ? $b['color'] : null,
        ];
        if (isset($b['scope'])) {
            [$f['scope'], $f['scope_id']] = $this->scopeFrom($b);
        }
        $scope = $f['scope'] ?? $v['scope'];
        $f['locked'] = $scope !== 'user' && !empty($b['locked']) ? 1 : 0;
        if (!empty($b['relative'])) {
            $f['query'] = SavedViews::relativize($v['query']);
        }
        SavedViews::update($v['id'], $f);
        if (array_key_exists('is_default', $b) && ($scope === 'user' || SavedViews::canShare())) {
            SavedViews::setScopeDefault($entity, $v['id'], !empty($b['is_default']));
        }
        Audit::log('crm.saved_view_update', 'Αλλαγή προβολής λίστας «' . $f['name'] . '»', 'list_view', null, ['entity' => $entity, 'view_id' => $v['id']]);
        json(['ok' => true]);
    }

    /** POST /crm/saved-views/{entity}/{id}/save — αποθήκευση της τρέχουσας κατάστασης στην προβολή */
    public function saveCurrent(string $entity, string $id): void
    {
        $v = $this->editable($entity, (int) $id);
        $b = $this->body();
        $current = $this->effective($entity, $v['id']);
        $query = SavedViews::parseQuery((string) ($b['qs'] ?? ''));
        if (!empty($b['relative']) || $this->hasTokens($v['query'])) {
            $query = SavedViews::relativize($query);
        }
        SavedViews::update($v['id'], ['config' => SavedViews::snapshot($entity, $current), 'query' => $query]);
        SavedViews::setDraft($entity, $v['id'], null);
        Audit::log('crm.saved_view_update', 'Αποθήκευση αλλαγών στην προβολή «' . $v['name'] . '»', 'list_view', null, ['entity' => $entity, 'view_id' => $v['id']]);
        json(['ok' => true, 'url' => SavedViews::url(SavedViews::find($entity, $v['id']) ?? $v, ListViews::entities()[$entity]['url'])]);
    }

    /** POST /crm/saved-views/{entity}/{id}/reset — επαναφορά (σβήνει τις προσωρινές αλλαγές) */
    public function reset(string $entity, string $id): void
    {
        $this->guard($entity);
        $v = SavedViews::find($entity, (int) $id) ?? json(['error' => 'Η προβολή δεν βρέθηκε.'], 404);
        SavedViews::setDraft($entity, $v['id'], null);
        json(['ok' => true, 'url' => SavedViews::url($v, ListViews::entities()[$entity]['url'])]);
    }

    /** POST /crm/saved-views/{entity}/{id}/duplicate — αντίγραφο ως προσωπική προβολή */
    public function duplicate(string $entity, string $id): void
    {
        $this->guard($entity);
        $v = SavedViews::find($entity, (int) $id) ?? json(['error' => 'Η προβολή δεν βρέθηκε.'], 404);
        $nid = SavedViews::create($entity, [
            'name' => mb_substr($v['name'] . ' (αντίγραφο)', 0, 120), 'description' => $v['description'], 'icon' => $v['icon'], 'color' => $v['color'],
            'scope' => 'user', 'scope_id' => $this->userId(), 'config' => $v['config'], 'query' => $v['query'],
        ]);
        SavedViews::togglePin($entity, $nid);
        Audit::log('crm.saved_view_create', 'Αντιγραφή προβολής λίστας «' . $v['name'] . '»', 'list_view', null, ['entity' => $entity, 'view_id' => $nid]);
        json(['ok' => true, 'id' => $nid, 'url' => SavedViews::url(SavedViews::find($entity, $nid), ListViews::entities()[$entity]['url'])]);
    }

    /** POST /crm/saved-views/{entity}/{id}/delete */
    public function destroy(string $entity, string $id): void
    {
        $v = $this->editable($entity, (int) $id, true);
        SavedViews::delete($v['id']);
        SavedViews::setDraft($entity, $v['id'], null);
        Audit::log('crm.saved_view_delete', 'Διαγραφή προβολής λίστας «' . $v['name'] . '»', 'list_view', null, ['entity' => $entity, 'view_id' => $v['id']]);
        json(['ok' => true, 'url' => url(ListViews::entities()[$entity]['url'], ['sv' => 0])]);
    }

    /** POST /crm/saved-views/{entity}/{id}/pin — καρτέλα πάνω από τη λίστα */
    public function pin(string $entity, string $id): void
    {
        $this->guard($entity);
        SavedViews::find($entity, (int) $id) ?? json(['error' => 'Η προβολή δεν βρέθηκε.'], 404);
        json(['ok' => true, 'pinned' => SavedViews::togglePin($entity, (int) $id)]);
    }

    /** POST /crm/saved-views/{entity}/{id}/default — προσωπική προεπιλογή (ανοίγει όταν μπαίνω στη λίστα) */
    public function makeDefault(string $entity, string $id): void
    {
        $this->guard($entity);
        $p = SavedViews::prefs($entity);
        $id = (int) $id;
        if ($id && !SavedViews::find($entity, $id)) {
            json(['error' => 'Η προβολή δεν βρέθηκε.'], 404);
        }
        $on = ($p['default'] ?? null) !== $id;
        if ($on) {
            $p['default'] = $id;
        } else {
            unset($p['default']);
        }
        unset($p['last']);
        SavedViews::savePrefs($entity, $p);
        json(['ok' => true, 'default' => $on]);
    }

    /** POST /crm/saved-views/{entity}/{id}/scope-default — προεπιλογή ρόλου / οργανισμού (διαχειριστής) */
    public function scopeDefault(string $entity, string $id): void
    {
        $v = $this->editable($entity, (int) $id);
        $on = !$v['is_default'];
        SavedViews::setScopeDefault($entity, $v['id'], $on);
        Audit::log('crm.saved_view_update', ($on ? 'Ορισμός' : 'Κατάργηση') . ' προεπιλεγμένης προβολής «' . $v['name'] . '» (' . SavedViews::scopeLabel($v) . ')', 'list_view', null, ['entity' => $entity, 'view_id' => $v['id']]);
        json(['ok' => true, 'default' => $on]);
    }

    /** POST /crm/saved-views/{entity}/order — σειρά καρτελών (προσωπική) και, για διαχειριστή, κοινή σειρά */
    public function order(string $entity): void
    {
        $this->guard($entity);
        $ids = array_values(array_filter(array_map('intval', (array) ($this->body()['ids'] ?? []))));
        $vis = SavedViews::visible($entity);
        $ids = array_values(array_filter($ids, static fn ($i) => isset($vis[$i])));
        $p = SavedViews::prefs($entity);
        $p['pins'] = array_slice($ids, 0, 8);
        SavedViews::savePrefs($entity, $p);
        json(['ok' => true]);
    }

    // ------------------------------------------------------------------ βοηθητικά

    private function guard(string $entity): void
    {
        if (!ListViews::exists($entity) || !can(ListViews::entities()[$entity]['perm'])) {
            json(['error' => 'Δεν επιτρέπεται.'], 403);
        }
    }

    private function editable(string $entity, int $id, bool $delete = false): array
    {
        $this->guard($entity);
        $v = SavedViews::find($entity, $id);
        // ο διαχειριστής διαγράφει και προσωπικές προβολές άλλων χρηστών (σελίδα διαχείρισης)
        if (!$v && $delete && SavedViews::canShare()) {
            foreach (SavedViews::all($entity) as $row) {
                if ($row['id'] === $id) {
                    return $row;
                }
            }
        }
        $v ??= json(['error' => 'Η προβολή δεν βρέθηκε.'], 404);
        if (!SavedViews::canEdit($v)) {
            json(['error' => $delete ? 'Μόνο ο διαχειριστής διαγράφει κοινές προβολές.' : 'Αυτή η προβολή είναι κοινή· αποθηκεύστε τις αλλαγές ως νέα προβολή.'], 403);
        }
        return $v;
    }

    private function body(): array
    {
        return json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    }

    /** Οι ενεργές ρυθμίσεις της λίστας όπως τις βλέπει τώρα ο χρήστης (με την προβολή και τις προσωρινές αλλαγές) */
    private function effective(string $entity, int $sv): array
    {
        $_GET['sv'] = $sv;
        return SavedViews::apply($entity, ListViews::resolve($entity)['config']);
    }

    private function scopeFrom(array $b): array
    {
        $scope = (string) ($b['scope'] ?? 'user');
        if (!isset(SavedViews::SCOPES[$scope])) {
            $scope = 'user';
        }
        if ($scope !== 'user' && !SavedViews::canShare()) {
            json(['error' => 'Μόνο ο διαχειριστής δημιουργεί προβολές για ρόλους ή για όλο τον οργανισμό.'], 403);
        }
        if ($scope === 'role') {
            $rid = (int) ($b['role_id'] ?? 0);
            if (!isset($this->roles()[$rid])) {
                json(['error' => 'Επιλέξτε ρόλο.'], 422);
            }
            return ['role', $rid];
        }
        return [$scope, $scope === 'user' ? $this->userId() : 0];
    }

    private function name(array $b): string
    {
        $n = trim((string) ($b['name'] ?? ''));
        if ($n === '') {
            json(['error' => 'Δώστε όνομα στην προβολή.'], 422);
        }
        return mb_substr($n, 0, 120);
    }

    private function str(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private function hasTokens(array $q): bool
    {
        $found = false;
        array_walk_recursive($q, static function ($v) use (&$found): void {
            $found = $found || (is_string($v) && str_starts_with($v, '@'));
        });
        return $found;
    }

    /** Ρόλοι οργανισμού: id => label */
    private function roles(): array
    {
        $out = [];
        foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
            $out[(int) $r['id']] = $r['label'];
        }
        return $out;
    }
}
