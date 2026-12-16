<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Crm\RecordLayouts;
use App\Crm\SavedViews;

/**
 * Διατάξεις σελίδας εγγραφής: δημιουργία / αποθήκευση από τον επεξεργαστή της σελίδας, ρυθμίσεις
 * (όνομα, κοινοποίηση, κλείδωμα, προεπιλογή, κανόνες), επιλογή χρήστη, διαγραφή, σελίδα διαχείρισης.
 */
final class RecordLayoutController extends CrmController
{
    /** GET /crm/record-layouts?entity= */
    public function index(): void
    {
        $entity = (string) input('entity', 'company');
        if (!RecordLayouts::exists($entity)) {
            $entity = 'company';
        }
        view('crm/record_layouts/index', [
            'title'   => 'Διατάξεις σελίδας',
            'entity'  => $entity,
            'layouts' => RecordLayouts::all($entity),
        ]);
    }

    /** POST /crm/record-layouts/{entity} — νέα διάταξη */
    public function store(string $entity): void
    {
        $this->guard($entity);
        $b = $this->body();
        [$scope, $scopeId] = $this->scopeFrom($b);
        $name = $this->name($b);
        $id = RecordLayouts::create($entity, [
            'name'        => $name,
            'description' => $this->str($b['description'] ?? null, 500),
            'scope'       => $scope,
            'scope_id'    => $scopeId,
            'config'      => RecordLayouts::sanitize((array) ($b['config'] ?? []), RecordLayouts::ENTITIES[$entity][1]),
            'rules'       => RecordLayouts::sanitizeRules($b['rules'] ?? null, RecordLayouts::ENTITIES[$entity][1]),
            'locked'      => $scope !== 'user' && !empty($b['locked']),
            'is_default'  => !empty($b['is_default']) && ($scope === 'user' || SavedViews::canShare()),
        ]);
        // η νέα διάταξη γίνεται η επιλογή του χρήστη, για να τη βλέπει αμέσως
        SavedViews::savePrefs($entity, ['choice' => $id], 'layout');
        Audit::log('crm.record_layout_create', 'Νέα διάταξη σελίδας «' . $name . '» (' . RecordLayouts::ENTITIES[$entity][0] . ', ' . SavedViews::SCOPES[$scope] . ')', 'record_layout', null, ['entity' => $entity, 'layout_id' => $id]);
        json(['ok' => true, 'id' => $id]);
    }

    /** POST /crm/record-layouts/{entity}/{id} — αποθήκευση διάταξης ή/και ρυθμίσεων */
    public function update(string $entity, string $id): void
    {
        $l = $this->editable($entity, (int) $id);
        $b = $this->body();
        $f = [];
        if (isset($b['config'])) {
            $f['config'] = RecordLayouts::sanitize((array) $b['config'], RecordLayouts::ENTITIES[$entity][1]);
        }
        if (isset($b['name'])) {
            $f['name'] = $this->name($b);
            $f['description'] = $this->str($b['description'] ?? null, 500);
        }
        if (isset($b['scope'])) {
            [$f['scope'], $f['scope_id']] = $this->scopeFrom($b);
        }
        if (array_key_exists('locked', $b)) {
            $f['locked'] = ($f['scope'] ?? $l['scope']) !== 'user' && !empty($b['locked']) ? 1 : 0;
        }
        if (array_key_exists('rules', $b)) {
            $f['rules'] = RecordLayouts::sanitizeRules($b['rules'], RecordLayouts::ENTITIES[$entity][1]);
        }
        if ($f) {
            RecordLayouts::update($l['id'], $f);
        }
        if (array_key_exists('is_default', $b) && (($f['scope'] ?? $l['scope']) === 'user' || SavedViews::canShare())) {
            RecordLayouts::setDefault($entity, $l['id'], !empty($b['is_default']));
        }
        Audit::log('crm.record_layout_update', (isset($f['config']) ? 'Αποθήκευση' : 'Ρυθμίσεις') . ' διάταξης σελίδας «' . ($f['name'] ?? $l['name']) . '»', 'record_layout', null, ['entity' => $entity, 'layout_id' => $l['id']]);
        json(['ok' => true]);
    }

    /** POST /crm/record-layouts/{entity}/{id}/delete */
    public function destroy(string $entity, string $id): void
    {
        $this->guard($entity);
        $l = RecordLayouts::findAny($entity, (int) $id) ?? json(['error' => 'Η διάταξη δεν βρέθηκε.'], 404);
        if (!RecordLayouts::canEdit($l) && !SavedViews::canShare()) {
            json(['error' => 'Μόνο ο διαχειριστής διαγράφει κοινές διατάξεις.'], 403);
        }
        RecordLayouts::delete($l['id']);
        $p = SavedViews::prefs($entity, 'layout');
        if ((int) ($p['choice'] ?? -1) === $l['id']) {
            SavedViews::savePrefs($entity, ['choice' => 'auto'], 'layout');
        }
        Audit::log('crm.record_layout_delete', 'Διαγραφή διάταξης σελίδας «' . $l['name'] . '»', 'record_layout', null, ['entity' => $entity, 'layout_id' => $l['id']]);
        json(['ok' => true]);
    }

    /** POST /crm/record-layouts/{entity}/select — ποια διάταξη βλέπω (id, 0 = βασική, auto = κανόνες/προεπιλογή) */
    public function select(string $entity): void
    {
        $this->guard($entity);
        $c = $this->body()['choice'] ?? 'auto';
        if ($c !== 'auto') {
            $c = (int) $c;
            if ($c && !RecordLayouts::find($entity, $c)) {
                json(['error' => 'Η διάταξη δεν βρέθηκε.'], 404);
            }
        }
        SavedViews::savePrefs($entity, ['choice' => $c], 'layout');
        json(['ok' => true]);
    }

    /** POST /crm/record-layouts/{entity}/{id}/default — προεπιλογή στο επίπεδό της (σελίδα διαχείρισης) */
    public function toggleDefault(string $entity, string $id): void
    {
        $l = $this->editable($entity, (int) $id);
        RecordLayouts::setDefault($entity, $l['id'], !$l['is_default']);
        json(['ok' => true, 'default' => !$l['is_default']]);
    }

    /** GET /crm/record-layouts/{entity}/related?id=&rel=&filter=&limit= — γραμμές για ενότητα «Σχετικές εγγραφές» */
    public function related(string $entity): void
    {
        $this->guard($entity);
        $id = (int) input('id');
        if (!$id || !\App\Crm\RecordRelated::canSeeRecord($entity, $id)) {
            json(['error' => 'Η εγγραφή δεν βρέθηκε.'], 404);
        }
        json(\App\Crm\RecordRelated::rows($entity, $id, (string) input('rel'), (string) input('filter', 'all'), (int) input('limit', 10)));
    }

    // ------------------------------------------------------------------ βοηθητικά

    private function guard(string $entity): void
    {
        if (!RecordLayouts::canView($entity)) {
            json(['error' => 'Δεν επιτρέπεται.'], 403);
        }
    }

    private function editable(string $entity, int $id): array
    {
        $this->guard($entity);
        $l = RecordLayouts::findAny($entity, $id) ?? json(['error' => 'Η διάταξη δεν βρέθηκε.'], 404);
        if (!RecordLayouts::canEdit($l)) {
            json(['error' => 'Αυτή η διάταξη είναι κοινή· αποθηκεύστε τις αλλαγές ως νέα διάταξη.'], 403);
        }
        return $l;
    }

    private function body(): array
    {
        return json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    }

    private function scopeFrom(array $b): array
    {
        $scope = (string) ($b['scope'] ?? 'user');
        if (!isset(SavedViews::SCOPES[$scope])) {
            $scope = 'user';
        }
        if ($scope !== 'user' && !SavedViews::canShare()) {
            json(['error' => 'Μόνο ο διαχειριστής δημιουργεί διατάξεις για ρόλους ή για όλο τον οργανισμό.'], 403);
        }
        if ($scope === 'role') {
            $rid = (int) ($b['role_id'] ?? 0);
            if (!db()->value("SELECT 1 FROM roles WHERE id = ? AND scope = 'tenant'", [$rid])) {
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
            json(['error' => 'Δώστε όνομα στη διάταξη.'], 422);
        }
        return mb_substr($n, 0, 120);
    }

    private function str(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
