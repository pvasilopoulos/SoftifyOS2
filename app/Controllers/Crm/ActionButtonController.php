<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Actions\Registry;
use App\Core\Audit;
use App\Core\Session;
use App\Crm\ActionButtons;
use App\Crm\Automations;
use App\Crm\FieldCatalog;
use App\Crm\RecordLayouts;

/**
 * Ρυθμίσεις → Κουμπιά ενεργειών: λίστα ανά τύπο εγγραφής, δημιουργία/επεξεργασία, ενεργό/ανενεργό,
 * σειρά, αντίγραφο, διαγραφή. Και η εκτέλεση ενός κουμπιού από τη σελίδα εγγραφής (JSON).
 */
final class ActionButtonController extends CrmController
{
    /** GET /crm/action-buttons?entity= */
    public function index(): void
    {
        $entity = (string) input('entity', '');
        $all = ActionButtons::all();
        $counts = array_count_values(array_column($all, 'entity'));
        view('crm/action_buttons/index', [
            'title'   => 'Κουμπιά ενεργειών',
            'entity'  => RecordLayouts::exists($entity) ? $entity : '',
            'buttons' => RecordLayouts::exists($entity) ? array_values(array_filter($all, static fn ($b) => $b['entity'] === $entity)) : $all,
            'counts'  => $counts,
            'roles'   => $this->roles(),
        ]);
    }

    /** GET /crm/action-buttons/create?entity= */
    public function create(): void
    {
        $entity = (string) input('entity', 'company');
        $b = [
            'id' => 0, 'entity' => RecordLayouts::exists($entity) ? $entity : 'company', 'name' => '', 'description' => '', 'icon' => 'zap',
            'style' => 'ghost', 'placement' => 'header', 'action' => (string) input('action', 'open_url'), 'config' => [], 'roles' => [],
            'conditions' => [], 'confirm_text' => '', 'active' => 1,
        ];
        $this->form($b, 'Νέο κουμπί ενέργειας');
    }

    /** GET /crm/action-buttons/{id}/edit */
    public function edit(string $id): void
    {
        $this->form($this->find((int) $id), 'Επεξεργασία κουμπιού');
    }

    public function store(): void
    {
        $data = $this->validated();
        $id = ActionButtons::save(null, $data);
        Audit::log('crm.action_button_created', "Νέο κουμπί ενέργειας «{$data['name']}»", null, null, ['id' => $id, 'action' => $data['action']]);
        Session::toast('success', 'Το κουμπί δημιουργήθηκε.');
        redirect('/crm/action-buttons?entity=' . $data['entity']);
    }

    public function update(string $id): void
    {
        $b = $this->find((int) $id);
        $data = $this->validated();
        ActionButtons::save($b['id'], $data);
        Audit::log('crm.action_button_updated', "Ενημέρωση κουμπιού ενέργειας «{$data['name']}»", null, null, ['id' => $b['id'], 'action' => $data['action']]);
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect('/crm/action-buttons?entity=' . $data['entity']);
    }

    /** POST /crm/action-buttons/{id}/toggle */
    public function toggle(string $id): void
    {
        $b = $this->find((int) $id);
        db()->update('crm_action_buttons', ['active' => $b['active'] ? 0 : 1, 'updated_by' => $this->userId(), 'updated_at' => now()], 'id = ? AND tenant_id = ?', [$b['id'], $this->tid()]);
        Session::toast('success', $b['active'] ? 'Το κουμπί απενεργοποιήθηκε.' : 'Το κουμπί ενεργοποιήθηκε.');
        back();
    }

    /** POST /crm/action-buttons/{id}/duplicate */
    public function duplicate(string $id): void
    {
        $b = $this->find((int) $id);
        $copy = array_intersect_key($b, array_flip(['entity', 'name', 'description', 'icon', 'style', 'placement', 'action', 'config', 'roles', 'conditions', 'confirm_text']));
        $copy['name'] = mb_substr($b['name'] . ' (αντίγραφο)', 0, 80);
        $copy['active'] = 0;
        $newId = ActionButtons::save(null, $copy);
        Session::toast('success', 'Δημιουργήθηκε ανενεργό αντίγραφο.');
        redirect("/crm/action-buttons/{$newId}/edit");
    }

    /** POST /crm/action-buttons/{id}/move  (dir=up|down) */
    public function move(string $id): void
    {
        $b = $this->find((int) $id);
        $list = array_values(array_filter(ActionButtons::all($b['entity']), static fn ($x) => true));
        $ids = array_column($list, 'id');
        $i = array_search($b['id'], $ids, true);
        $j = input('dir') === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $pos => $bid) {
                db()->update('crm_action_buttons', ['position' => $pos + 1], 'id = ? AND tenant_id = ?', [$bid, $this->tid()]);
            }
        }
        back();
    }

    /** POST /crm/action-buttons/{id}/delete */
    public function destroy(string $id): void
    {
        $b = $this->find((int) $id);
        db()->update('crm_action_buttons', ['deleted_at' => now(), 'active' => 0, 'updated_by' => $this->userId()], 'id = ? AND tenant_id = ?', [$b['id'], $this->tid()]);
        Audit::log('crm.action_button_deleted', "Διαγραφή κουμπιού ενέργειας «{$b['name']}»", null, null, ['id' => $b['id']]);
        Session::toast('success', 'Το κουμπί διαγράφηκε.');
        redirect('/crm/action-buttons?entity=' . $b['entity']);
    }

    /** POST /crm/action-buttons/{id}/run  {entity, record_id, input} — από τη σελίδα εγγραφής */
    public function run(string $id): void
    {
        $b = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
        $res = ActionButtons::run((int) $id, (string) ($b['entity'] ?? ''), (int) ($b['record_id'] ?? 0), (string) ($b['input'] ?? ''));
        json($res['ok'] ? $res : $res + ['error' => $res['message']], $res['ok'] ? 200 : 422);
    }

    // ------------------------------------------------------------------

    private function form(array $b, string $title): void
    {
        $old = Session::getFlash('_old', null);
        if (is_array($old)) {
            $b = array_merge($b, array_intersect_key($old, $b));
            $b['config'] = is_array($old['config'] ?? null) ? $old['config'] : $b['config'];
            $b['roles'] = array_map('intval', (array) ($old['roles'] ?? []));
            $b['active'] = !empty($old['active']);
        }
        $fields = [];
        $updatable = [];
        foreach (RecordLayouts::ENTITIES as $ek => $en) {
            $fields[$ek] = $en[1] ? array_map(static fn ($f) => $f['label'], FieldCatalog::fields($en[1])) : [];
            foreach (\App\Crm\FieldWriter::targets($ek) as $f => $t) {
                $updatable[$ek][$f] = $t['label'] . (!empty($t['custom']) ? ' ★' : '');
            }
        }
        $php = [];
        foreach (Registry::all() as $k => $a) {
            $php[$k] = ['label' => $a->label(), 'description' => $a->description(), 'entities' => $a->entities(), 'outputs' => \App\Actions\Context::outputs($a)];
        }
        view('crm/action_buttons/form', [
            'title'       => $title,
            'b'           => $b,
            'roles'       => $this->roles(),
            'fields'      => $fields,
            'vars'        => array_map(static fn ($e) => ActionButtons::varList($e), array_combine(array_keys(RecordLayouts::ENTITIES), array_keys(RecordLayouts::ENTITIES))),
            'updatable'   => $updatable,
            'automations' => db()->all('SELECT id, name, active FROM crm_automations WHERE tenant_id = ? ORDER BY name', [$this->tid()]),
            'php'         => $php,
            'runs'        => $b['id'] ? ActionButtons::runs($b['id']) : [],
        ]);
    }

    private function validated(): array
    {
        $in = $_POST;
        $in['conditions'] = json_decode((string) ($_POST['conditions_json'] ?? ''), true) ?: [];
        [$data, $errors] = ActionButtons::sanitize($in);
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', reset($errors));
            back();
        }
        return $data;
    }

    private function find(int $id): array
    {
        $b = ActionButtons::find($id);
        if (!$b) {
            abort(404, 'Το κουμπί δεν βρέθηκε.');
        }
        return $b;
    }

    private function roles(): array
    {
        $out = [];
        foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
            $out[(int) $r['id']] = $r['label'];
        }
        return $out;
    }
}
