<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Session;
use App\Crm\CustomFields;
use App\Crm\Lists;
use App\Crm\Scope;
use App\Crm\Tags;

/**
 * Παραμετροποίηση CRM ανά οργανισμό: pipelines & στάδια, προσαρμοσμένα πεδία,
 * λίστες (πηγές/κλάδοι/λόγοι απώλειας), ετικέτες, ομάδες.
 *
 * Όλες οι ενέργειες υποστηρίζουν AJAX (JSON) και κλασική υποβολή φόρμας (redirect στο σωστό tab).
 */
final class CrmSettingsController extends CrmController
{
    private const KINDS = ['open' => 'Ανοιχτό', 'won' => 'Κερδισμένο', 'lost' => 'Χαμένο'];

    /** Στήλες που δείχνουν σε κάθε τύπο λίστας: table => [columns] */
    private const LIST_REFS = [
        'source'      => ['crm_contacts' => ['source_id'], 'crm_companies' => ['source_id'], 'crm_deals' => ['source_id'], 'crm_documents' => ['source_id']],
        'industry'    => ['crm_companies' => ['industry_id']],
        'lost_reason' => ['crm_deals' => ['lost_reason_id']],
        'space_type'  => ['crm_spaces' => ['type_id']],
        'region'         => ['crm_companies' => ['region_id'], 'crm_branches' => ['region_id']],
        'fee_schedule'   => ['crm_branches' => ['fee_schedule_id'], 'crm_spaces' => ['fee_schedule_id']],
        'ongoing_status' => ['crm_branches' => ['ongoing_status_id'], 'crm_spaces' => ['ongoing_status_id']],
        'drive'          => ['crm_branches' => ['drive_id'], 'crm_spaces' => ['drive_id']],
    ];

    public function index(): void
    {
        $tid = $this->tid();

        $pipelines = db()->all(
            'SELECT p.*,
                    (SELECT COUNT(*) FROM crm_deals d WHERE d.tenant_id = p.tenant_id AND d.pipeline_id = p.id AND d.deleted_at IS NULL) AS deals,
                    (SELECT COUNT(*) FROM crm_deals d WHERE d.tenant_id = p.tenant_id AND d.pipeline_id = p.id) AS deals_all
             FROM crm_pipelines p WHERE p.tenant_id = ? ORDER BY p.is_default DESC, p.position, p.id',
            [$tid]
        );
        $stages = [];
        foreach (db()->all(
            'SELECT s.*, COUNT(d.id) AS deals_all, COALESCE(SUM(d.deleted_at IS NULL), 0) AS deals
             FROM crm_stages s LEFT JOIN crm_deals d ON d.stage_id = s.id AND d.tenant_id = s.tenant_id
             WHERE s.tenant_id = ? GROUP BY s.id ORDER BY s.position, s.id',
            [$tid]
        ) as $s) {
            $stages[(int) $s['pipeline_id']][] = $s;
        }

        $fields = [];
        foreach (db()->all(
            'SELECT f.*, (SELECT COUNT(*) FROM crm_custom_values v WHERE v.field_id = f.id) AS uses
             FROM crm_custom_fields f WHERE f.tenant_id = ? ORDER BY f.position, f.id',
            [$tid]
        ) as $f) {
            $f['options'] = $f['options'] ? (json_decode($f['options'], true) ?: []) : [];
            $fields[$f['entity']][] = $f;
        }

        $lists = [];
        foreach (db()->all('SELECT * FROM crm_lists WHERE tenant_id = ? ORDER BY position, label', [$tid]) as $l) {
            $lists[$l['list']][] = $l;
        }

        $teams = db()->all('SELECT * FROM crm_teams WHERE tenant_id = ? ORDER BY name', [$tid]);
        $teamMembers = [];
        if ($teams) {
            $ids = array_column($teams, 'id');
            foreach (db()->all(
                'SELECT m.team_id, m.user_id, m.is_lead, u.name, u.email FROM crm_team_members m
                 JOIN users u ON u.id = m.user_id
                 WHERE m.team_id IN (' . Database::in($ids) . ') ORDER BY m.is_lead DESC, u.name',
                $ids
            ) as $m) {
                $teamMembers[(int) $m['team_id']][(int) $m['user_id']] = $m;
            }
        }

        view('crm/settings/index', [
            'title'       => 'Παραμετροποίηση CRM',
            'pipelines'   => $pipelines,
            'stages'      => $stages,
            'kinds'       => self::KINDS,
            'fields'      => $fields,
            'lists'       => $lists,
            'listUsage'   => $this->listUsage(),
            'tags'        => Tags::all(),
            'teams'       => $teams,
            'teamMembers' => $teamMembers,
            'members'     => tenant_members(),
        ]);
    }

    // ================================================================== Pipelines
    public function storePipeline(): void
    {
        $data = $this->validate(['name' => 'required|max:100', 'copy_from' => 'nullable|integer']);
        $tid = $this->tid();
        $source = $data['copy_from'] ? $this->relatedOrNull('crm_pipelines', $data['copy_from']) : null;

        $id = db()->transaction(function () use ($tid, $data, $source) {
            $hasAny = (bool) db()->value('SELECT 1 FROM crm_pipelines WHERE tenant_id = ? LIMIT 1', [$tid]);
            $id = db()->insert('crm_pipelines', [
                'tenant_id'  => $tid,
                'name'       => $data['name'],
                'is_default' => $hasAny ? 0 : 1,
                'position'   => (int) db()->value('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_pipelines WHERE tenant_id = ?', [$tid]),
                'created_at' => now(),
            ]);
            $stages = $source
                ? db()->all('SELECT name, color, probability, kind, rotting_days FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ? ORDER BY position, id', [$tid, $source])
                : [
                    ['name' => 'Νέα', 'color' => '#94a3b8', 'probability' => 10, 'kind' => 'open', 'rotting_days' => null],
                    ['name' => 'Σε εξέλιξη', 'color' => '#6366f1', 'probability' => 40, 'kind' => 'open', 'rotting_days' => null],
                    ['name' => 'Πρόταση', 'color' => '#f59e0b', 'probability' => 70, 'kind' => 'open', 'rotting_days' => null],
                    ['name' => 'Κερδισμένη', 'color' => '#10b981', 'probability' => 100, 'kind' => 'won', 'rotting_days' => null],
                    ['name' => 'Χαμένη', 'color' => '#ef4444', 'probability' => 0, 'kind' => 'lost', 'rotting_days' => null],
                ];
            foreach ($stages as $i => $s) {
                db()->insert('crm_stages', ['tenant_id' => $tid, 'pipeline_id' => $id, 'position' => $i] + $s);
            }
            return $id;
        });

        Audit::log('crm.settings_pipeline_created', "Νέο pipeline: {$data['name']}", 'pipeline', $id);
        $this->done('Το pipeline δημιουργήθηκε.', 'pipelines', ['id' => $id]);
    }

    public function updatePipeline(string $id): void
    {
        $p = $this->pipeline((int) $id);
        $data = $this->validate(['name' => 'required|max:100']);
        db()->update('crm_pipelines', ['name' => $data['name']], 'id = ? AND tenant_id = ?', [$p['id'], $this->tid()]);
        if ($data['name'] !== $p['name']) {
            Audit::log('crm.settings_pipeline_updated', "Μετονομασία pipeline «{$p['name']}» σε «{$data['name']}»", 'pipeline', $p['id']);
        }
        $this->done('Το pipeline ενημερώθηκε.', 'pipelines');
    }

    public function defaultPipeline(string $id): void
    {
        $p = $this->pipeline((int) $id);
        $tid = $this->tid();
        db()->transaction(function () use ($p, $tid) {
            db()->query('UPDATE crm_pipelines SET is_default = 0 WHERE tenant_id = ?', [$tid]);
            db()->query('UPDATE crm_pipelines SET is_default = 1 WHERE id = ? AND tenant_id = ?', [$p['id'], $tid]);
        });
        Audit::log('crm.settings_pipeline_default', "Προεπιλεγμένο pipeline: {$p['name']}", 'pipeline', $p['id']);
        $this->done("Το «{$p['name']}» είναι πλέον το προεπιλεγμένο pipeline.", 'pipelines');
    }

    public function deletePipeline(string $id): void
    {
        $p = $this->pipeline((int) $id);
        $tid = $this->tid();
        if ((int) $p['is_default'] === 1) {
            $this->fail('Δεν μπορείτε να διαγράψετε το προεπιλεγμένο pipeline. Ορίστε πρώτα άλλο ως προεπιλογή.', 'pipelines');
        }
        if ((int) db()->value('SELECT COUNT(*) FROM crm_pipelines WHERE tenant_id = ?', [$tid]) <= 1) {
            $this->fail('Πρέπει να υπάρχει τουλάχιστον ένα pipeline.', 'pipelines');
        }
        if ((int) db()->value('SELECT COUNT(*) FROM crm_deals WHERE tenant_id = ? AND pipeline_id = ?', [$tid, $p['id']]) > 0) {
            $this->fail('Το pipeline έχει ευκαιρίες (και διαγραμμένες) και δεν μπορεί να διαγραφεί.', 'pipelines');
        }
        db()->transaction(function () use ($p, $tid) {
            db()->delete('crm_stages', 'pipeline_id = ? AND tenant_id = ?', [$p['id'], $tid]);
            db()->delete('crm_pipelines', 'id = ? AND tenant_id = ?', [$p['id'], $tid]);
        });
        Audit::log('crm.settings_pipeline_deleted', "Διαγραφή pipeline: {$p['name']}", 'pipeline', $p['id']);
        $this->done('Το pipeline διαγράφηκε.', 'pipelines');
    }

    // ================================================================== Στάδια
    public function storeStage(string $id): void
    {
        $p = $this->pipeline((int) $id);
        $tid = $this->tid();
        $data = $this->stageInput();

        $newId = db()->transaction(function () use ($p, $tid, $data) {
            if ($data['kind'] === 'open') {
                // Νέο ανοιχτό στάδιο: μετά το τελευταίο ανοιχτό (πριν από κερδισμένα/χαμένα)
                $pos = (int) db()->value("SELECT COALESCE(MAX(position), -1) + 1 FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'open'", [$tid, $p['id']]);
                db()->query('UPDATE crm_stages SET position = position + 1 WHERE tenant_id = ? AND pipeline_id = ? AND position >= ?', [$tid, $p['id'], $pos]);
            } else {
                $pos = (int) db()->value('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ?', [$tid, $p['id']]);
            }
            return db()->insert('crm_stages', ['tenant_id' => $tid, 'pipeline_id' => $p['id'], 'position' => $pos] + $data);
        });

        Audit::log('crm.settings_stage_created', "Νέο στάδιο «{$data['name']}» στο pipeline {$p['name']}", 'stage', $newId);
        $this->done('Το στάδιο προστέθηκε.', 'pipelines', ['id' => $newId]);
    }

    public function updateStage(string $id): void
    {
        $s = $this->stage((int) $id);
        $tid = $this->tid();
        $data = $this->stageInput();

        if ($data['kind'] !== $s['kind'] && ($err = $this->kindsError((int) $s['pipeline_id'], (int) $s['id'], $data['kind']))) {
            $this->fail($err, 'pipelines');
        }
        $changes = Audit::diff($s, $data, ['name', 'color', 'probability', 'kind', 'rotting_days']);
        db()->transaction(function () use ($s, $tid, $data) {
            db()->update('crm_stages', $data, 'id = ? AND tenant_id = ?', [$s['id'], $tid]);
            if ($data['kind'] !== $s['kind']) {
                // Οι ευκαιρίες του σταδίου ακολουθούν το νέο είδος (status / closed_at)
                $this->syncDealStatus((int) $s['id'], (int) $s['id'], $data['kind'], false);
            }
        });
        if ($changes) {
            Audit::log('crm.settings_stage_updated', "Ενημέρωση σταδίου «{$data['name']}»", 'stage', $s['id'], ['changes' => $changes]);
        }
        $this->done('Το στάδιο αποθηκεύτηκε.', 'pipelines');
    }

    /** JSON: {order: [stageId, ...]} */
    public function orderStages(string $id): void
    {
        $p = $this->pipeline((int) $id);
        $tid = $this->tid();
        $order = $this->idList('order');
        $valid = array_map('intval', array_column(db()->all('SELECT id FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ?', [$tid, $p['id']]), 'id'));
        $order = array_values(array_intersect($order, $valid));
        db()->transaction(function () use ($order, $tid, $p) {
            foreach ($order as $pos => $sid) {
                db()->query('UPDATE crm_stages SET position = ? WHERE id = ? AND tenant_id = ? AND pipeline_id = ?', [$pos, $sid, $tid, $p['id']]);
            }
        });
        Audit::log('crm.settings_stages_reordered', "Νέα σειρά σταδίων στο pipeline {$p['name']}", 'pipeline', $p['id'], ['order' => $order]);
        $this->done('Η σειρά αποθηκεύτηκε.', 'pipelines');
    }

    public function deleteStage(string $id): void
    {
        $s = $this->stage((int) $id);
        $tid = $this->tid();
        if ($err = $this->kindsError((int) $s['pipeline_id'], (int) $s['id'], null)) {
            $this->fail($err, 'pipelines');
        }
        $dealCount = (int) db()->value('SELECT COUNT(*) FROM crm_deals WHERE tenant_id = ? AND stage_id = ?', [$tid, $s['id']]);
        $target = null;
        if ($dealCount > 0) {
            $targetId = (int) input('target_stage_id', 0);
            $target = $targetId && $targetId !== (int) $s['id']
                ? db()->first('SELECT * FROM crm_stages WHERE id = ? AND tenant_id = ? AND pipeline_id = ?', [$targetId, $tid, $s['pipeline_id']])
                : null;
            if (!$target) {
                $this->fail("Το στάδιο έχει {$dealCount} ευκαιρίες. Επιλέξτε στάδιο προορισμού για να μεταφερθούν.", 'pipelines');
            }
        }

        db()->transaction(function () use ($s, $tid, $target) {
            if ($target) {
                $this->syncDealStatus((int) $s['id'], (int) $target['id'], (string) $target['kind'], true);
            }
            db()->delete('crm_stages', 'id = ? AND tenant_id = ?', [$s['id'], $tid]);
        });

        Audit::log('crm.settings_stage_deleted', "Διαγραφή σταδίου «{$s['name']}»" . ($target ? " · {$dealCount} ευκαιρίες → «{$target['name']}»" : ''), 'stage', $s['id']);
        $this->done($target ? "Το στάδιο διαγράφηκε και {$dealCount} ευκαιρίες μεταφέρθηκαν." : 'Το στάδιο διαγράφηκε.', 'pipelines');
    }

    // ================================================================== Προσαρμοσμένα πεδία
    public function storeField(): void
    {
        $data = $this->fieldInput(null);
        $tid = $this->tid();
        $data['position'] = (int) db()->value('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_custom_fields WHERE tenant_id = ? AND entity = ?', [$tid, $data['entity']]);
        $data['tenant_id'] = $tid;
        $data['created_at'] = now();
        $id = db()->insert('crm_custom_fields', $data);
        $this->flushCaches();
        Audit::log('crm.settings_field_created', "Νέο πεδίο «{$data['label']}» ({$data['entity']})", 'custom_field', $id, ['key' => $data['field_key'], 'type' => $data['type']]);
        $this->done('Το πεδίο δημιουργήθηκε.', 'fields-' . $data['entity'], ['id' => $id]);
    }

    public function updateField(string $id): void
    {
        $f = $this->field((int) $id);
        $data = $this->fieldInput($f);
        $changes = Audit::diff($f, $data, ['label', 'type', 'options', 'required', 'show_in_list', 'help', 'active']);
        db()->update('crm_custom_fields', $data, 'id = ? AND tenant_id = ?', [$f['id'], $this->tid()]);
        $this->flushCaches();
        if ($changes) {
            Audit::log('crm.settings_field_updated', "Ενημέρωση πεδίου «{$data['label']}»", 'custom_field', $f['id'], ['changes' => $changes]);
        }
        $this->done('Το πεδίο αποθηκεύτηκε.', 'fields-' . $f['entity']);
    }

    /** JSON: {entity, order: [ids]} */
    public function orderFields(): void
    {
        $entity = (string) input('entity', '');
        if (!isset(CustomFields::ENTITIES[$entity])) {
            $this->fail('Μη έγκυρη οντότητα.', 'fields');
        }
        $tid = $this->tid();
        $order = $this->idList('order');
        db()->transaction(function () use ($order, $tid, $entity) {
            foreach ($order as $pos => $fid) {
                db()->query('UPDATE crm_custom_fields SET position = ? WHERE id = ? AND tenant_id = ? AND entity = ?', [$pos, $fid, $tid, $entity]);
            }
        });
        $this->flushCaches();
        Audit::log('crm.settings_fields_reordered', 'Νέα σειρά προσαρμοσμένων πεδίων (' . CustomFields::ENTITIES[$entity] . ')', 'custom_field', null, ['order' => $order]);
        $this->done('Η σειρά αποθηκεύτηκε.', 'fields-' . $entity);
    }

    public function deleteField(string $id): void
    {
        $f = $this->field((int) $id);
        $tid = $this->tid();
        $uses = (int) db()->value('SELECT COUNT(*) FROM crm_custom_values WHERE field_id = ?', [$f['id']]);
        db()->transaction(function () use ($f, $tid) {
            db()->delete('crm_custom_values', 'field_id = ?', [$f['id']]);
            db()->delete('crm_custom_fields', 'id = ? AND tenant_id = ?', [$f['id'], $tid]);
        });
        $this->flushCaches();
        Audit::log('crm.settings_field_deleted', "Διαγραφή πεδίου «{$f['label']}» ({$uses} τιμές)", 'custom_field', $f['id'], ['key' => $f['field_key']]);
        $this->done('Το πεδίο και οι τιμές του διαγράφηκαν.', 'fields-' . $f['entity']);
    }

    // ================================================================== Λίστες
    public function storeListItem(): void
    {
        $data = $this->validate([
            'list'  => 'required|in:' . implode(',', array_keys(Lists::TYPES)),
            'label' => 'required|max:100',
            'color' => 'nullable|color',
        ]);
        $tid = $this->tid();
        if ($this->listLabelTaken($data['list'], $data['label'], null)) {
            $this->fail("Υπάρχει ήδη η τιμή «{$data['label']}».", 'lists');
        }
        $id = db()->insert('crm_lists', [
            'tenant_id' => $tid,
            'list'      => $data['list'],
            'label'     => $data['label'],
            'color'     => $data['color'] ?? '#64748b',
            'position'  => (int) db()->value('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_lists WHERE tenant_id = ? AND list = ?', [$tid, $data['list']]),
        ]);
        $this->flushCaches();
        Audit::log('crm.settings_list_created', Lists::TYPES[$data['list']] . ": νέα τιμή «{$data['label']}»", 'list', $id);
        $this->done('Η τιμή προστέθηκε.', 'lists', ['id' => $id]);
    }

    public function updateListItem(string $id): void
    {
        $item = $this->listItem((int) $id);
        $data = $this->validate(['label' => 'required|max:100', 'color' => 'required|color']);
        if ($this->listLabelTaken($item['list'], $data['label'], (int) $item['id'])) {
            $this->fail("Υπάρχει ήδη η τιμή «{$data['label']}».", 'lists');
        }
        $changes = Audit::diff($item, $data, ['label', 'color']);
        db()->update('crm_lists', $data, 'id = ? AND tenant_id = ?', [$item['id'], $this->tid()]);
        $this->flushCaches();
        if ($changes) {
            Audit::log('crm.settings_list_updated', Lists::TYPES[$item['list']] . ": «{$data['label']}»", 'list', $item['id'], ['changes' => $changes]);
        }
        $this->done('Αποθηκεύτηκε.', 'lists');
    }

    /** JSON: {list, order: [ids]} */
    public function orderList(): void
    {
        $list = (string) input('list', '');
        if (!isset(Lists::TYPES[$list])) {
            $this->fail('Μη έγκυρη λίστα.', 'lists');
        }
        $tid = $this->tid();
        $order = $this->idList('order');
        db()->transaction(function () use ($order, $tid, $list) {
            foreach ($order as $pos => $lid) {
                db()->query('UPDATE crm_lists SET position = ? WHERE id = ? AND tenant_id = ? AND list = ?', [$pos, $lid, $tid, $list]);
            }
        });
        $this->flushCaches();
        Audit::log('crm.settings_list_reordered', 'Νέα σειρά: ' . Lists::TYPES[$list], 'list', null, ['order' => $order]);
        $this->done('Η σειρά αποθηκεύτηκε.', 'lists');
    }

    public function deleteListItem(string $id): void
    {
        $item = $this->listItem((int) $id);
        $tid = $this->tid();
        $affected = 0;
        db()->transaction(function () use ($item, $tid, &$affected) {
            // Μηδενισμός αναφορών πριν τη διαγραφή
            foreach (self::LIST_REFS[$item['list']] ?? [] as $table => $columns) {
                if (!self::tableExists($table)) {
                    continue;
                }
                foreach ($columns as $col) {
                    $affected += db()->query("UPDATE `{$table}` SET `{$col}` = NULL WHERE tenant_id = ? AND `{$col}` = ?", [$tid, $item['id']])->rowCount();
                }
            }
            db()->delete('crm_lists', 'id = ? AND tenant_id = ?', [$item['id'], $tid]);
        });
        $this->flushCaches();
        Audit::log('crm.settings_list_deleted', Lists::TYPES[$item['list']] . ": διαγραφή «{$item['label']}» ({$affected} αναφορές μηδενίστηκαν)", 'list', $item['id']);
        $this->done('Η τιμή διαγράφηκε.', 'lists');
    }

    // ================================================================== Ετικέτες
    public function storeTag(): void
    {
        $data = $this->validate(['name' => 'required|max:50', 'color' => 'nullable|color']);
        if ($this->tagByName($data['name'])) {
            $this->fail("Υπάρχει ήδη η ετικέτα «{$data['name']}».", 'tags');
        }
        $id = Tags::ensure($data['name']);
        if ($data['color']) {
            db()->update('crm_tags', ['color' => $data['color']], 'id = ? AND tenant_id = ?', [$id, $this->tid()]);
        }
        Audit::log('crm.settings_tag_created', "Νέα ετικέτα «{$data['name']}»", 'tag', $id);
        $this->done('Η ετικέτα δημιουργήθηκε.', 'tags', ['id' => $id]);
    }

    public function updateTag(string $id): void
    {
        $tag = $this->tag((int) $id);
        $data = $this->validate(['name' => 'required|max:50', 'color' => 'required|color']);
        $other = $this->tagByName($data['name']);
        if ($other && (int) $other['id'] !== (int) $tag['id']) {
            $this->fail("Υπάρχει ήδη ετικέτα «{$data['name']}». Χρησιμοποιήστε τη «Συγχώνευση».", 'tags');
        }
        $changes = Audit::diff($tag, $data, ['name', 'color']);
        db()->update('crm_tags', $data, 'id = ? AND tenant_id = ?', [$tag['id'], $this->tid()]);
        if ($changes) {
            Audit::log('crm.settings_tag_updated', "Ετικέτα «{$data['name']}»", 'tag', $tag['id'], ['changes' => $changes]);
        }
        $this->done('Η ετικέτα αποθηκεύτηκε.', 'tags');
    }

    public function mergeTag(string $id): void
    {
        $tag = $this->tag((int) $id);
        $targetId = (int) input('target_id', 0);
        $target = $targetId !== (int) $tag['id'] ? db()->first('SELECT * FROM crm_tags WHERE id = ? AND tenant_id = ?', [$targetId, $this->tid()]) : null;
        if (!$target) {
            $this->fail('Επιλέξτε άλλη ετικέτα για συγχώνευση.', 'tags');
        }
        $moved = 0;
        db()->transaction(function () use ($tag, $target, &$moved) {
            $moved = db()->query(
                'INSERT IGNORE INTO crm_taggables (tag_id, entity_type, entity_id) SELECT ?, entity_type, entity_id FROM crm_taggables WHERE tag_id = ?',
                [$target['id'], $tag['id']]
            )->rowCount();
            db()->delete('crm_taggables', 'tag_id = ?', [$tag['id']]);
            db()->delete('crm_tags', 'id = ? AND tenant_id = ?', [$tag['id'], $this->tid()]);
        });
        Audit::log('crm.settings_tag_merged', "Συγχώνευση ετικέτας «{$tag['name']}» → «{$target['name']}»", 'tag', $target['id'], ['from' => $tag['id'], 'moved' => $moved]);
        $this->done("Η «{$tag['name']}» συγχωνεύτηκε στην «{$target['name']}».", 'tags');
    }

    public function deleteTag(string $id): void
    {
        $tag = $this->tag((int) $id);
        db()->transaction(function () use ($tag) {
            db()->delete('crm_taggables', 'tag_id = ?', [$tag['id']]);
            db()->delete('crm_tags', 'id = ? AND tenant_id = ?', [$tag['id'], $this->tid()]);
        });
        Audit::log('crm.settings_tag_deleted', "Διαγραφή ετικέτας «{$tag['name']}»", 'tag', $tag['id']);
        $this->done('Η ετικέτα διαγράφηκε.', 'tags');
    }

    // ================================================================== Ομάδες
    public function storeTeam(): void
    {
        $data = $this->validate(['name' => 'required|max:100', 'color' => 'nullable|color']);
        $id = db()->insert('crm_teams', [
            'tenant_id'  => $this->tid(),
            'name'       => $data['name'],
            'color'      => $data['color'] ?? '#6366f1',
            'created_at' => now(),
        ]);
        Audit::log('crm.settings_team_created', "Νέα ομάδα «{$data['name']}»", 'team', $id);
        $this->done('Η ομάδα δημιουργήθηκε. Προσθέστε μέλη.', 'teams', ['id' => $id]);
    }

    public function updateTeam(string $id): void
    {
        $team = $this->team((int) $id);
        $data = $this->validate(['name' => 'required|max:100', 'color' => 'required|color']);
        $changes = Audit::diff($team, $data, ['name', 'color']);
        db()->update('crm_teams', $data, 'id = ? AND tenant_id = ?', [$team['id'], $this->tid()]);
        if ($changes) {
            Audit::log('crm.settings_team_updated', "Ομάδα «{$data['name']}»", 'team', $team['id'], ['changes' => $changes]);
        }
        $this->done('Η ομάδα αποθηκεύτηκε.', 'teams');
    }

    /** members[] = user ids, leads[] = user ids (υποσύνολο των members) */
    public function teamMembers(string $id): void
    {
        $team = $this->team((int) $id);
        $allowed = array_map('intval', array_column(tenant_members(), 'id'));
        $members = array_values(array_intersect(array_unique(array_map('intval', (array) ($_POST['members'] ?? []))), $allowed));
        $leads = array_values(array_intersect(array_map('intval', (array) ($_POST['leads'] ?? [])), $members));
        $before = array_map('intval', array_column(db()->all('SELECT user_id FROM crm_team_members WHERE team_id = ?', [$team['id']]), 'user_id'));

        db()->transaction(function () use ($team, $members, $leads) {
            db()->delete('crm_team_members', 'team_id = ?', [$team['id']]);
            foreach ($members as $uid) {
                db()->insert('crm_team_members', ['team_id' => $team['id'], 'user_id' => $uid, 'is_lead' => in_array($uid, $leads, true) ? 1 : 0]);
            }
        });
        Scope::flush();
        Audit::log('crm.settings_team_members', "Μέλη ομάδας «{$team['name']}»: " . count($members), 'team', $team['id'], [
            'added'   => array_values(array_diff($members, $before)),
            'removed' => array_values(array_diff($before, $members)),
            'leads'   => $leads,
        ]);
        $this->done('Τα μέλη της ομάδας αποθηκεύτηκαν.', 'teams');
    }

    public function deleteTeam(string $id): void
    {
        $team = $this->team((int) $id);
        db()->transaction(function () use ($team) {
            db()->delete('crm_team_members', 'team_id = ?', [$team['id']]);
            db()->delete('crm_teams', 'id = ? AND tenant_id = ?', [$team['id'], $this->tid()]);
        });
        Scope::flush();
        Audit::log('crm.settings_team_deleted', "Διαγραφή ομάδας «{$team['name']}»", 'team', $team['id']);
        $this->done('Η ομάδα διαγράφηκε.', 'teams');
    }

    // ================================================================== Βοηθητικά
    private function stageInput(): array
    {
        $data = $this->validate([
            'name'         => 'required|max:100',
            'color'        => 'required|color',
            'probability'  => 'required|between:0,100',
            'kind'         => 'required|in:open,won,lost',
            'rotting_days' => 'nullable|between:1,365',
        ]);
        $data['probability'] = (int) $data['probability'];
        $data['rotting_days'] = $data['rotting_days'] !== null ? (int) $data['rotting_days'] : null;
        return $data;
    }

    /** Έλεγχος ότι μετά την αλλαγή το pipeline έχει ≥1 ανοιχτό, ≥1 κερδισμένο και ≥1 χαμένο στάδιο */
    private function kindsError(int $pipelineId, ?int $exceptId, ?string $addKind): ?string
    {
        $kinds = array_column(db()->all(
            'SELECT kind FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ? AND id <> ?',
            [$this->tid(), $pipelineId, (int) $exceptId]
        ), 'kind');
        if ($addKind !== null) {
            $kinds[] = $addKind;
        }
        $n = array_count_values($kinds);
        return match (true) {
            empty($n['open']) => 'Κάθε pipeline πρέπει να έχει τουλάχιστον ένα ανοιχτό στάδιο.',
            empty($n['won'])  => 'Κάθε pipeline πρέπει να έχει τουλάχιστον ένα στάδιο «Κερδισμένο».',
            empty($n['lost']) => 'Κάθε pipeline πρέπει να έχει τουλάχιστον ένα στάδιο «Χαμένο».',
            default           => null,
        };
    }

    /** Μεταφορά/συγχρονισμός ευκαιριών: status = είδος σταδίου, closed_at όταν κλείνει */
    private function syncDealStatus(int $fromStage, int $toStage, string $kind, bool $moved): void
    {
        $now = now();
        db()->query(
            'UPDATE crm_deals SET stage_id = ?, status = ?,
                    closed_at = CASE WHEN ? = \'open\' THEN NULL ELSE COALESCE(closed_at, ?) END'
            . ($moved ? ', stage_changed_at = ?' : '') . '
             WHERE tenant_id = ? AND stage_id = ?',
            $moved
                ? [$toStage, $kind, $kind, $now, $now, $this->tid(), $fromStage]
                : [$toStage, $kind, $kind, $now, $this->tid(), $fromStage]
        );
    }

    private function fieldInput(?array $existing): array
    {
        $rules = [
            'label'   => 'required|max:100',
            'type'    => 'required|in:' . implode(',', array_keys(CustomFields::TYPES)),
            'options' => 'nullable|max:5000',
            'help'    => 'nullable|max:190',
        ];
        if (!$existing) {
            $rules['entity'] = 'required|in:' . implode(',', array_keys(CustomFields::ENTITIES));
            $rules['field_key'] = 'nullable|max:50';
        }
        $data = $this->validate($rules);
        $errors = [];

        $options = [];
        if (in_array($data['type'], ['select', 'multiselect'], true)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $data['options']) ?: [] as $line) {
                // Το κόμμα χρησιμοποιείται ως διαχωριστικό στις πολλαπλές τιμές
                $o = mb_substr(trim((string) preg_replace('/\s+/u', ' ', str_replace(',', ' ', $line))), 0, 100);
                if ($o !== '' && !in_array($o, $options, true)) {
                    $options[] = $o;
                }
            }
            if (!$options) {
                $errors['options'] = 'Προσθέστε τουλάχιστον μία επιλογή (μία ανά γραμμή).';
            }
        }

        $out = [
            'label'        => $data['label'],
            'type'         => $data['type'],
            'options'      => $options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
            'required'     => empty($_POST['required']) ? 0 : 1,
            'show_in_list' => empty($_POST['show_in_list']) ? 0 : 1,
            'help'         => $data['help'],
            'active'       => array_key_exists('active', $_POST) ? (empty($_POST['active']) ? 0 : 1) : ($existing ? (int) $existing['active'] : 1),
        ];

        if (!$existing) {
            $tid = $this->tid();
            $auto = $data['field_key'] === null;
            $key = $auto ? self::keyFrom($data['label']) : strtolower((string) $data['field_key']);
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $key) || strlen($key) > 50) {
                $errors['field_key'] = 'Μόνο πεζά λατινικά, αριθμοί και _ και να ξεκινά με γράμμα (π.χ. contract_end).';
            } else {
                $taken = static fn (string $k) => (bool) db()->value('SELECT 1 FROM crm_custom_fields WHERE tenant_id = ? AND entity = ? AND field_key = ?', [$tid, $data['entity'], $k]);
                if ($auto) {
                    $base = substr($key, 0, 45);
                    for ($i = 2; $taken($key); $i++) {
                        $key = $base . '_' . $i;
                    }
                } elseif ($taken($key)) {
                    $errors['field_key'] = 'Το κλειδί χρησιμοποιείται ήδη σε άλλο πεδίο.';
                }
            }
            $out['entity'] = $data['entity'];
            $out['field_key'] = $key;
        }

        if ($errors) {
            if (is_ajax()) {
                json(['errors' => $errors], 422);
            }
            $this->fail(reset($errors), 'fields');
        }
        return $out;
    }

    private static function keyFrom(string $label): string
    {
        $key = str_replace('-', '_', slugify($label));
        if ($key === '') {
            $key = 'field';
        }
        if (!preg_match('/^[a-z]/', $key)) {
            $key = 'f_' . $key;
        }
        return substr($key, 0, 50);
    }

    private function listUsage(): array
    {
        $tid = $this->tid();
        $parts = [];
        $params = [];
        foreach (self::LIST_REFS as $tables) {
            foreach ($tables as $table => $cols) {
                if (!self::tableExists($table)) {
                    continue;
                }
                foreach ($cols as $col) {
                    $parts[] = "SELECT `{$col}` AS ref FROM `{$table}` WHERE tenant_id = ? AND deleted_at IS NULL AND `{$col}` IS NOT NULL";
                    $params[] = $tid;
                }
            }
        }
        $out = [];
        if (!$parts) {
            return $out;
        }
        foreach (db()->all('SELECT ref, COUNT(*) AS n FROM (' . implode(' UNION ALL ', $parts) . ') x GROUP BY ref', $params) as $r) {
            $out[(int) $r['ref']] = (int) $r['n'];
        }
        return $out;
    }

    /** Ορισμένοι πίνακες (π.χ. crm_spaces) ανήκουν σε προαιρετικές ενότητες */
    private static function tableExists(string $table): bool
    {
        static $cache = [];
        return $cache[$table] ??= (bool) db()->value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
    }

    private function listLabelTaken(string $list, string $label, ?int $exceptId): bool
    {
        return (bool) db()->value(
            'SELECT 1 FROM crm_lists WHERE tenant_id = ? AND list = ? AND label = ? AND id <> ?',
            [$this->tid(), $list, $label, (int) $exceptId]
        );
    }

    private function tagByName(string $name): ?array
    {
        return db()->first('SELECT * FROM crm_tags WHERE tenant_id = ? AND name = ?', [$this->tid(), $name]);
    }

    /** @return int[] από JSON/φόρμα */
    private function idList(string $key): array
    {
        $raw = $_POST[$key] ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: explode(',', $raw);
        }
        return array_values(array_unique(array_filter(array_map('intval', (array) $raw), static fn ($v) => $v > 0)));
    }

    private function pipeline(int $id): array
    {
        return db()->first('SELECT * FROM crm_pipelines WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private function stage(int $id): array
    {
        return db()->first('SELECT * FROM crm_stages WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private function field(int $id): array
    {
        return db()->first('SELECT * FROM crm_custom_fields WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private function listItem(int $id): array
    {
        return db()->first('SELECT * FROM crm_lists WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private function tag(int $id): array
    {
        return db()->first('SELECT * FROM crm_tags WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private function team(int $id): array
    {
        return db()->first('SELECT * FROM crm_teams WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private function flushCaches(): void
    {
        Lists::flush();
        CustomFields::flush();
    }

    private function done(string $message, string $hash, array $extra = []): never
    {
        if (is_ajax()) {
            json(['ok' => true, 'message' => $message] + $extra);
        }
        Session::toast('success', $message);
        redirect('/crm/settings#' . $hash);
    }

    private function fail(string $message, string $hash, int $status = 422): never
    {
        if (is_ajax()) {
            json(['error' => $message], $status);
        }
        Session::toast('error', $message);
        redirect('/crm/settings#' . $hash);
    }
}
