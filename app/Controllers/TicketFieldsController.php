<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Tickets\Checklist;
use App\Tickets\Fields;
use App\Tickets\Lists;
use App\Tickets\Rules;
use App\Tickets\Setup;
use App\Tickets\Workflow;
use RuntimeException;

/**
 * Ρυθμίσεις tickets, φάση 4: πρόσθετα πεδία (με συνθήκες εμφάνισης), ροές καταστάσεων με εγκρίσεις, πρότυπα checklist.
 */
final class TicketFieldsController extends CrmController
{
    private function guard(): void
    {
        $this->authorize('tickets.settings');
        Setup::ensure($this->tid());
    }

    public function index(): void
    {
        $this->guard();
        $tid = $this->tid();
        $fields = Fields::defs($tid, false);
        $schemaFields = [];
        foreach (Fields::SHOW_FIELDS as $k => [$l, $t, $s]) {
            $schemaFields[] = ['k' => $k, 'l' => $l, 't' => $t, 's' => $s];
        }
        foreach ($fields as $k => $f) {
            $schemaFields[] = ['k' => 'cf:' . $k, 'l' => $f['label'] . ' (πεδίο)', 't' => Fields::condType($f), 's' => $f['opts'] ? 'cf:' . $k : null];
        }
        view('tickets/settings/fields', [
            'section' => 'fields', 'title' => 'Πεδία & ροές', 'fields' => $fields,
            'transitions' => db()->all('SELECT * FROM ticket_transitions WHERE tenant_id = ? ORDER BY department_id IS NOT NULL, department_id, type_id IS NOT NULL, type_id, from_status_id IS NOT NULL, from_status_id, to_status_id', [$tid]),
            'templates' => Checklist::templates($tid, false),
            'schema' => ['fields' => $schemaFields, 'ops' => Rules::OPS, 'actions' => [], 'options' => Rules::options($tid)],
        ]);
    }

    // ================================================================== πεδία

    public function saveField(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $f = (int) $id ? (db()->first('SELECT * FROM ticket_fields WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate([
            'label'    => 'required|max:120',
            'type'     => 'required|in:' . implode(',', array_keys(Fields::TYPES)),
            'required' => 'required|in:' . implode(',', array_keys(Fields::REQUIRED)),
            'help'     => 'nullable|max:255',
            'options'  => 'nullable|max:20000',
        ]);
        $opts = Fields::parseOptions((string) ($data['options'] ?? ''));
        if (in_array($data['type'], ['select', 'multi'], true) && count($opts) < 2) {
            $this->failWith('options', 'Γράψτε τουλάχιστον δύο επιλογές, μία ανά γραμμή.');
        }
        $key = $f['key'] ?? null;
        if (!$key) {
            $base = Fields::slug((string) (input('key') ?: $data['label']));
            $key = $base;
            for ($i = 2; db()->value('SELECT 1 FROM ticket_fields WHERE tenant_id = ? AND `key` = ?', [$tid, $key]); $i++) {
                $key = mb_substr($base, 0, 45) . '_' . $i;
            }
        }
        $show = array_values(array_filter(Rules::cleanConditions((string) input('show_if', '[]')), static fn ($c) => $c['f'] !== 'cf:' . $key));
        $show = array_values(array_filter($show, static fn ($c) => isset(Fields::SHOW_FIELDS[$c['f']]) || str_starts_with($c['f'], 'cf:')));
        $ids = static fn (string $name, string $list) => implode(',', array_filter(array_map('intval', (array) input($name, [])), static fn ($v) => Lists::one($list, $v) !== null));
        $row = [
            'label' => $data['label'], 'type' => $data['type'], 'required' => $data['required'], 'help' => $data['help'] ?: null,
            'options' => in_array($data['type'], ['select', 'multi'], true) ? implode("\n", $opts) : null,
            'department_ids' => $ids('department_ids', 'departments') ?: null, 'type_ids' => $ids('type_ids', 'types') ?: null,
            'show_if' => $show ? json_encode($show, JSON_UNESCAPED_UNICODE) : null,
            'portal' => input('portal') === '1' ? 1 : 0, 'active' => input('active') === '1' ? 1 : 0,
        ];
        if ($f) {
            db()->update('ticket_fields', $row, 'id = ?', [$f['id']]);
        } else {
            db()->insert('ticket_fields', $row + ['tenant_id' => $tid, 'key' => $key, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_fields WHERE tenant_id = ?', [$tid]), 'created_at' => now()]);
        }
        Fields::flush();
        Audit::log($f ? 'tickets.field_updated' : 'tickets.field_created', ($f ? 'Αλλαγή' : 'Νέο') . " πεδίο tickets «{$row['label']}»");
        Session::toast('success', 'Το πεδίο αποθηκεύτηκε.');
        redirect('/settings/tickets/fields');
    }

    public function deleteField(string $id): void
    {
        $this->guard();
        $f = db()->first('SELECT * FROM ticket_fields WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]) ?? abort(404);
        db()->query('DELETE FROM ticket_field_values WHERE field_id = ?', [$f['id']]);
        db()->query('DELETE FROM ticket_fields WHERE id = ?', [$f['id']]);
        Fields::flush();
        Audit::log('tickets.field_deleted', "Διαγραφή πεδίου tickets «{$f['label']}»");
        Session::toast('success', 'Το πεδίο διαγράφηκε.');
        redirect('/settings/tickets/fields');
    }

    public function sortFields(): void
    {
        $this->guard();
        $i = 0;
        foreach (array_map('intval', (array) input('ids', [])) as $rid) {
            db()->query('UPDATE ticket_fields SET sort = ? WHERE id = ? AND tenant_id = ?', [++$i, $rid, $this->tid()]);
        }
        json(['ok' => true]);
    }

    // ================================================================== ροές

    public function saveTransition(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $tr = (int) $id ? (db()->first('SELECT * FROM ticket_transitions WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate([
            'department_id'  => 'nullable|integer', 'type_id' => 'nullable|integer',
            'from_status_id' => 'nullable|integer', 'to_status_id' => 'required|integer',
            'permission'     => 'nullable|in:' . implode(',', array_filter(array_keys(Workflow::PERMISSIONS))),
            'approval'       => 'nullable|in:' . implode(',', array_filter(array_keys(Workflow::APPROVALS))),
            'approver_id'    => 'nullable|integer',
        ]);
        $one = static fn (string $list, mixed $v) => $v && Lists::one($list, (int) $v) ? (int) $v : null;
        $row = [
            'department_id' => $one('departments', $data['department_id'] ?? null), 'type_id' => $one('types', $data['type_id'] ?? null),
            'from_status_id' => $one('statuses', $data['from_status_id'] ?? null), 'to_status_id' => (int) $data['to_status_id'],
            'permission' => ($data['permission'] ?? '') ?: null, 'approval' => ($data['approval'] ?? '') ?: null,
            'approver_id' => ($data['approval'] ?? '') === 'user' && !empty($data['approver_id']) && in_array((int) $data['approver_id'], array_map('intval', array_column(tenant_members(), 'id')), true) ? (int) $data['approver_id'] : null,
        ];
        try {
            Workflow::validate($row);
        } catch (RuntimeException $e) {
            $this->failWith('to_status_id', $e->getMessage());
        }
        $dup = db()->value('SELECT id FROM ticket_transitions WHERE tenant_id = ? AND department_id <=> ? AND type_id <=> ? AND from_status_id <=> ? AND to_status_id = ? AND id <> ?',
            [$tid, $row['department_id'], $row['type_id'], $row['from_status_id'], $row['to_status_id'], (int) ($tr['id'] ?? 0)]);
        if ($dup) {
            $this->failWith('to_status_id', 'Υπάρχει ήδη η ίδια μετάβαση για αυτό το τμήμα / τύπο.');
        }
        if ($tr) {
            db()->update('ticket_transitions', $row, 'id = ?', [$tr['id']]);
        } else {
            db()->insert('ticket_transitions', $row + ['tenant_id' => $tid, 'created_at' => now()]);
        }
        Audit::log('tickets.transition_saved', 'Μετάβαση tickets: ' . Workflow::describe($row));
        Session::toast('success', 'Η μετάβαση αποθηκεύτηκε.');
        redirect('/settings/tickets/fields#workflow');
    }

    public function deleteTransition(string $id): void
    {
        $this->guard();
        $tr = db()->first('SELECT * FROM ticket_transitions WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]) ?? abort(404);
        db()->query('DELETE FROM ticket_transitions WHERE id = ?', [$tr['id']]);
        Audit::log('tickets.transition_deleted', 'Διαγραφή μετάβασης tickets: ' . Workflow::describe($tr));
        Session::toast('success', 'Η μετάβαση διαγράφηκε.');
        redirect('/settings/tickets/fields#workflow');
    }

    // ================================================================== πρότυπα checklist

    public function saveTemplate(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $p = (int) $id ? (db()->first('SELECT * FROM ticket_checklist_templates WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate(['name' => 'required|max:120', 'items' => 'required|max:20000', 'type_id' => 'nullable|integer', 'category_id' => 'nullable|integer']);
        $items = array_slice(Fields::parseOptions((string) $data['items']), 0, Checklist::MAX_ITEMS);
        if (!$items) {
            $this->failWith('items', 'Γράψτε τουλάχιστον ένα βήμα, ένα ανά γραμμή.');
        }
        $row = [
            'name' => $data['name'], 'items' => implode("\n", $items),
            'type_id' => !empty($data['type_id']) && Lists::one('types', (int) $data['type_id']) ? (int) $data['type_id'] : null,
            'category_id' => !empty($data['category_id']) && Lists::one('categories', (int) $data['category_id']) ? (int) $data['category_id'] : null,
            'active' => input('active') === '1' ? 1 : 0,
        ];
        if ($p) {
            db()->update('ticket_checklist_templates', $row, 'id = ?', [$p['id']]);
        } else {
            db()->insert('ticket_checklist_templates', $row + ['tenant_id' => $tid, 'created_at' => now()]);
        }
        Audit::log('tickets.checklist_template_saved', "Πρότυπο checklist «{$row['name']}»");
        Session::toast('success', 'Το πρότυπο αποθηκεύτηκε.');
        redirect('/settings/tickets/fields#checklists');
    }

    public function deleteTemplate(string $id): void
    {
        $this->guard();
        $p = db()->first('SELECT * FROM ticket_checklist_templates WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]) ?? abort(404);
        db()->query('DELETE FROM ticket_checklist_templates WHERE id = ?', [$p['id']]);
        Audit::log('tickets.checklist_template_deleted', "Διαγραφή προτύπου checklist «{$p['name']}»");
        Session::toast('success', 'Το πρότυπο διαγράφηκε.');
        redirect('/settings/tickets/fields#checklists');
    }

    private function failWith(string $field, string $message): never
    {
        Session::flash('_errors', [$field => $message]);
        Session::flash('_old', $_POST);
        Session::toast('error', strip_tags($message));
        back();
        exit;
    }
}
