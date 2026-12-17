<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Actions\Context;
use App\Actions\Registry;
use App\Crm\Automations;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\FieldWriter;
use App\Crm\Formula;
use App\Crm\Lists;
use App\Crm\Webhooks;

/**
 * Αυτοματισμοί: ΟΤΑΝ <event> ΚΑΙ <συνθήκες> ΤΟΤΕ <ενέργειες>.
 * Οι συνθήκες/ενέργειες αποθηκεύονται ως JSON και επικυρώνονται αυστηρά στον server.
 */
final class AutomationController extends CrmController
{
    /** Τύπος τιμής για τα πεδία της ενέργειας update_field / update_contact */
    public const UPDATABLE_TYPES = [
        'lifecycle'      => ['Κύκλος ζωής', 'lifecycle'],
        'lead_score'     => ['Lead score', 'number'],
        'source_id'      => ['Πηγή', 'list:source'],
        'do_not_contact' => ['Να μην γίνεται επικοινωνία', 'bool'],
        'industry_id'    => ['Κλάδος', 'list:industry'],
        'priority'       => ['Προτεραιότητα', 'priority'],
        'probability'    => ['Πιθανότητα (%)', 'number'],
    ];

    /** Τελεστές ανά τύπο πεδίου */
    public const TYPE_OPERATORS = [
        'number'  => ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty', 'changed'],
        'text'    => ['eq', 'neq', 'contains', 'empty', 'not_empty', 'changed'],
        '*'       => ['eq', 'neq', 'empty', 'not_empty', 'changed'],
    ];

    /** Ενέργειες που υποστηρίζονται ανά οντότητα του trigger */
    public const ENTITY_ACTIONS = [
        'contact'  => ['create_task', 'notify', 'set_field', 'assign_owner', 'add_tag', 'add_note', 'php', 'webhook', 'update_field', 'update_contact'],
        'company'  => ['create_task', 'notify', 'set_field', 'assign_owner', 'add_tag', 'add_note', 'php', 'webhook', 'update_field'],
        'branch'   => ['create_task', 'notify', 'set_field', 'add_note', 'php', 'webhook'],
        'deal'     => ['create_task', 'notify', 'set_field', 'assign_owner', 'add_tag', 'add_note', 'php', 'webhook', 'update_field', 'update_contact'],
        'activity' => ['create_task', 'notify', 'set_field', 'add_note', 'php', 'webhook', 'update_contact'],
        'quote'    => ['create_task', 'notify', 'set_field', 'add_note', 'php', 'webhook', 'update_contact'],
        'invoice'  => ['create_task', 'notify', 'set_field', 'add_note', 'php', 'webhook', 'update_contact'],
    ];

    public const ENTITY_LABELS = [
        'contact' => 'Επαφές', 'company' => 'Πελάτες', 'branch' => 'Υποκαταστήματα', 'deal' => 'Ευκαιρίες',
        'activity' => 'Δραστηριότητες', 'quote' => 'Προσφορές', 'invoice' => 'Τιμολόγια',
    ];

    public function index(): void
    {
        $rules = db()->all(
            'SELECT a.*, u.name AS creator_name,
                    (SELECT COUNT(*) FROM crm_automation_logs l WHERE l.automation_id = a.id AND l.status = \'failed\' AND l.created_at >= ?) AS recent_failures
             FROM crm_automations a LEFT JOIN users u ON u.id = a.created_by
             WHERE a.tenant_id = ? ORDER BY a.active DESC, a.name',
            [date('Y-m-d H:i:s', strtotime('-7 days')), $this->tid()]
        );
        foreach ($rules as &$r) {
            $r['conditions'] = json_decode((string) $r['conditions'], true) ?: [];
            $r['actions'] = json_decode((string) $r['actions'], true) ?: [];
        }
        unset($r);

        $tid = $this->tid();
        view('crm/automations/index', [
            'title'     => 'Αυτοματισμοί',
            'rules'     => $rules,
            'templates' => $this->templates(),
            'labels'    => [
                'stage'    => array_column(db()->all('SELECT id, name FROM crm_stages WHERE tenant_id = ?', [$tid]), 'name', 'id'),
                'pipeline' => array_column(db()->all('SELECT id, name FROM crm_pipelines WHERE tenant_id = ?', [$tid]), 'name', 'id'),
                'team'     => array_column(db()->all('SELECT id, name FROM crm_teams WHERE tenant_id = ?', [$tid]), 'name', 'id'),
                'user'     => array_column(tenant_members(), 'name', 'id'),
            ],
            'stats'     => [
                'active' => count(array_filter($rules, static fn ($r) => (int) $r['active'] === 1)),
                'runs'   => array_sum(array_map(static fn ($r) => (int) $r['run_count'], $rules)),
                'failed' => array_sum(array_map(static fn ($r) => (int) $r['recent_failures'], $rules)),
            ],
        ]);
    }

    public function create(): void
    {
        $rule = ['name' => '', 'description' => '', 'trigger_event' => 'deal.created', 'conditions' => [], 'actions' => [], 'active' => 1];
        $tpl = (string) input('template', '');
        if ($tpl !== '' && isset($this->templates()[$tpl])) {
            $t = $this->templates()[$tpl];
            $rule = array_merge($rule, array_intersect_key($t, $rule));
        }
        $this->form($rule, 'Νέος αυτοματισμός');
    }

    public function store(): void
    {
        $data = $this->validated();
        $data['tenant_id'] = $this->tid();
        $data['created_by'] = $this->userId();
        $data['created_at'] = now();
        $id = db()->insert('crm_automations', $data);
        Audit::log('crm.automation_created', "Νέος αυτοματισμός «{$data['name']}»", 'automation', $id, ['trigger' => $data['trigger_event']]);
        Session::toast('success', 'Ο αυτοματισμός δημιουργήθηκε.');
        redirect('/crm/automations');
    }

    public function edit(string $id): void
    {
        $rule = $this->find((int) $id);
        $rule['conditions'] = json_decode((string) $rule['conditions'], true) ?: [];
        $rule['actions'] = json_decode((string) $rule['actions'], true) ?: [];
        $this->form($rule, 'Επεξεργασία αυτοματισμού');
    }

    public function update(string $id): void
    {
        $rule = $this->find((int) $id);
        $data = $this->validated();
        $changes = Audit::diff($rule, $data, ['name', 'description', 'trigger_event', 'conditions', 'actions', 'active']);
        db()->update('crm_automations', $data, 'id = ? AND tenant_id = ?', [$rule['id'], $this->tid()]);
        if ($changes) {
            Audit::log('crm.automation_updated', "Ενημέρωση αυτοματισμού «{$data['name']}»", 'automation', $rule['id'], ['fields' => array_keys($changes)]);
        }
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect('/crm/automations');
    }

    public function toggle(string $id): void
    {
        $rule = $this->find((int) $id);
        $active = (int) $rule['active'] === 1 ? 0 : 1;
        db()->update('crm_automations', ['active' => $active], 'id = ? AND tenant_id = ?', [$rule['id'], $this->tid()]);
        Audit::log('crm.automation_toggled', ($active ? 'Ενεργοποίηση' : 'Απενεργοποίηση') . " αυτοματισμού «{$rule['name']}»", 'automation', $rule['id']);
        $msg = $active ? 'Ο αυτοματισμός ενεργοποιήθηκε.' : 'Ο αυτοματισμός απενεργοποιήθηκε.';
        if (is_ajax()) {
            json(['ok' => true, 'active' => (bool) $active, 'message' => $msg]);
        }
        Session::toast('success', $msg);
        back();
    }

    public function duplicate(string $id): void
    {
        $rule = $this->find((int) $id);
        $newId = db()->insert('crm_automations', [
            'tenant_id'     => $this->tid(),
            'name'          => mb_substr($rule['name'] . ' (αντίγραφο)', 0, 150),
            'description'   => $rule['description'],
            'trigger_event' => $rule['trigger_event'],
            'conditions'    => $rule['conditions'],
            'actions'       => $rule['actions'],
            'active'        => 0,
            'created_by'    => $this->userId(),
            'created_at'    => now(),
        ]);
        Audit::log('crm.automation_duplicated', "Αντίγραφο αυτοματισμού «{$rule['name']}»", 'automation', $newId, ['from' => $rule['id']]);
        Session::toast('success', 'Δημιουργήθηκε ανενεργό αντίγραφο.');
        redirect("/crm/automations/{$newId}/edit");
    }

    public function destroy(string $id): void
    {
        $rule = $this->find((int) $id);
        db()->transaction(function () use ($rule) {
            db()->delete('crm_automation_logs', 'automation_id = ? AND tenant_id = ?', [$rule['id'], $this->tid()]);
            db()->delete('crm_automations', 'id = ? AND tenant_id = ?', [$rule['id'], $this->tid()]);
        });
        Audit::log('crm.automation_deleted', "Διαγραφή αυτοματισμού «{$rule['name']}»", 'automation', $rule['id']);
        Session::toast('success', 'Ο αυτοματισμός διαγράφηκε.');
        redirect('/crm/automations');
    }

    public function logs(string $id): void
    {
        $rule = $this->find((int) $id);
        $logs = db()->all(
            'SELECT * FROM crm_automation_logs WHERE automation_id = ? AND tenant_id = ? ORDER BY id DESC LIMIT 100',
            [$rule['id'], $this->tid()]
        );
        $counts = ['success' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($logs as $l) {
            $counts[$l['status']] = ($counts[$l['status']] ?? 0) + 1;
        }
        view('crm/automations/logs', [
            'title'  => 'Ιστορικό: ' . $rule['name'],
            'rule'   => $rule,
            'logs'   => $logs,
            'counts' => $counts,
        ]);
    }

    // ------------------------------------------------------------------
    private function form(array $rule, string $title): void
    {
        // Επαναφορά μετά από σφάλμα επικύρωσης
        $old = Session::getFlash('_old', []);
        if ($old) {
            $rule['name'] = $old['name'] ?? $rule['name'];
            $rule['description'] = $old['description'] ?? $rule['description'];
            $rule['trigger_event'] = $old['trigger_event'] ?? $rule['trigger_event'];
            $rule['active'] = !empty($old['active']) ? 1 : 0;
            $rule['conditions'] = json_decode((string) ($old['conditions_json'] ?? ''), true) ?? $rule['conditions'];
            $rule['actions'] = json_decode((string) ($old['actions_json'] ?? ''), true) ?? $rule['actions'];
        }

        view('crm/automations/form', [
            'title' => $title,
            'rule'  => $rule,
            'meta'  => $this->builderMeta(),
        ]);
    }

    /** Όλα τα δεδομένα που χρειάζεται ο builder (JS) */
    private function builderMeta(): array
    {
        $tid = $this->tid();
        $events = [];
        foreach (Events::EVENTS as $key => [$label, $entity]) {
            $events[$key] = ['label' => $label, 'entity' => $entity];
        }
        $pipelines = db()->all('SELECT id, name FROM crm_pipelines WHERE tenant_id = ? ORDER BY is_default DESC, position, id', [$tid]);
        $pNames = array_column($pipelines, 'name', 'id');
        $stages = array_map(static fn ($s) => [
            'id' => (int) $s['id'], 'label' => $s['name'], 'group' => $pNames[$s['pipeline_id']] ?? '', 'kind' => $s['kind'],
        ], db()->all('SELECT id, pipeline_id, name, kind FROM crm_stages WHERE tenant_id = ? ORDER BY pipeline_id, position, id', [$tid]));

        $opt = static fn (array $rows, string $label = 'label') => array_map(static fn ($r) => ['id' => (string) $r['id'], 'label' => $r[$label]], $rows);

        // πεδία συνθηκών (με τα δικά σας), στόχοι set_field, ενέργειες PHP, μεταβλητές
        $fields = $vars = $setTargets = $cfOptions = [];
        foreach (array_keys(self::ENTITY_LABELS) as $ent) {
            $fields[$ent] = Automations::fields($ent);
            $vars[$ent] = Automations::varGroups($ent);
            foreach (Automations::SET_TARGETS[$ent] ?? [] as $tgt => $_) {
                $te = $tgt === 'self' ? $ent : $tgt;
                $list = [];
                foreach (FieldWriter::targets($te) as $k => $t) {
                    $list[] = ['id' => $k, 'label' => $t['label'], 'type' => $t['type'], 'options' => $t['options'] ?? null, 'group' => !empty($t['custom']) ? 'Δικά σας πεδία' : 'Πεδία'];
                }
                $setTargets[$ent][$tgt] = ['label' => ($tgt === 'self' ? 'Η ίδια εγγραφή' : 'Συνδεδεμένος/η ' . mb_strtolower(FieldWriter::ENTITY_LABELS[$te])) . ' (' . FieldWriter::ENTITY_LABELS[$te] . ')', 'fields' => $list];
            }
            if (isset(CustomFields::ENTITIES[$ent])) {
                foreach (CustomFields::fields($ent) as $f) {
                    if (in_array($f['type'], ['select', 'multiselect'], true)) {
                        $cfOptions['cf:' . $ent . '.' . $f['field_key']] = array_map(static fn ($o) => ['id' => (string) $o, 'label' => (string) $o], $f['options']);
                    }
                }
            }
        }
        $php = [];
        foreach (Registry::all() as $key => $act) {
            $php[$key] = ['label' => $act->label(), 'description' => $act->description(), 'entities' => $act->entities(), 'outputs' => Context::outputs($act)];
        }

        return [
            'events'          => $events,
            'entityLabels'    => self::ENTITY_LABELS,
            'fields'          => $fields,
            'setTargets'      => $setTargets,
            'php'             => $php,
            'vars'            => $vars,
            'funcs'           => Formula::FUNCS,
            'legacyActions'   => ['update_field', 'update_contact'],
            'operators'       => Automations::OPERATORS,
            'typeOperators'   => self::TYPE_OPERATORS,
            'actions'         => Automations::ACTIONS,
            'entityActions'   => self::ENTITY_ACTIONS,
            'updatable'       => Automations::UPDATABLE,
            'updatableTypes'  => self::UPDATABLE_TYPES,
            'options'         => [
                'user'          => array_map(static fn ($m) => ['id' => (string) $m['id'], 'label' => $m['name']], tenant_members()),
                'list:source'   => $opt(Lists::get('source')),
                'list:industry' => $opt(Lists::get('industry')),
                'pipeline'      => $opt($pipelines, 'name'),
                'stage'         => array_map(static fn ($s) => ['id' => (string) $s['id'], 'label' => $s['label'], 'group' => $s['group']], $stages),
                'lifecycle'     => array_map(static fn ($k, $v) => ['id' => $k, 'label' => $v[0]], array_keys(lifecycle_options()), lifecycle_options()),
                'priority'      => [['id' => 'low', 'label' => 'Χαμηλή'], ['id' => 'normal', 'label' => 'Κανονική'], ['id' => 'high', 'label' => 'Υψηλή']],
                'activity_type' => array_map(static fn ($k, $v) => ['id' => $k, 'label' => $v[0]], array_keys(activity_types()), activity_types()),
                'bool'          => [['id' => '1', 'label' => 'Ναι'], ['id' => '0', 'label' => 'Όχι']],
                'team'          => $opt(db()->all('SELECT id, name FROM crm_teams WHERE tenant_id = ? ORDER BY name', [$tid]), 'name'),
            ] + $cfOptions,
        ];
    }

    private function validated(): array
    {
        $data = $this->validate([
            'name'          => 'required|max:150',
            'description'   => 'nullable|max:255',
            'trigger_event' => 'required|in:' . implode(',', array_keys(Events::EVENTS)),
        ]);
        $entity = Events::EVENTS[$data['trigger_event']][1];
        $errors = [];

        $rawConditions = json_decode((string) ($_POST['conditions_json'] ?? '[]'), true);
        $rawActions = json_decode((string) ($_POST['actions_json'] ?? '[]'), true);
        if (!is_array($rawConditions) || !is_array($rawActions)) {
            $errors['builder'] = 'Μη έγκυρα δεδομένα builder.';
            $rawConditions = $rawActions = [];
        }
        $conditions = $this->cleanConditions($entity, $rawConditions, $errors);
        $actions = $this->cleanActions($entity, $rawActions, $errors);
        if (!$actions && !isset($errors['actions'])) {
            $errors['actions'] = 'Προσθέστε τουλάχιστον μία ενέργεια.';
        }

        if ($errors) {
            if (is_ajax()) {
                json(['errors' => $errors], 422);
            }
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', reset($errors));
            back();
        }

        return [
            'name'          => $data['name'],
            'description'   => $data['description'],
            'trigger_event' => $data['trigger_event'],
            'conditions'    => json_encode($conditions, JSON_UNESCAPED_UNICODE),
            'actions'       => json_encode($actions, JSON_UNESCAPED_UNICODE),
            'active'        => empty($_POST['active']) ? 0 : 1,
        ];
    }

    private function cleanConditions(string $entity, array $raw, array &$errors): array
    {
        $fields = Automations::fields($entity);
        $out = [];
        foreach (array_slice(array_values($raw), 0, 20) as $i => $c) {
            $n = $i + 1;
            if (!is_array($c)) {
                continue;
            }
            $field = (string) ($c['field'] ?? '');
            $op = (string) ($c['op'] ?? '');
            if (!isset($fields[$field])) {
                $errors["conditions.{$i}"] = "Συνθήκη {$n}: μη διαθέσιμο πεδίο για αυτό το συμβάν.";
                continue;
            }
            $type = $fields[$field][1];
            $allowed = self::TYPE_OPERATORS[$type] ?? self::TYPE_OPERATORS['*'];
            if (!in_array($op, $allowed, true)) {
                $errors["conditions.{$i}"] = "Συνθήκη {$n}: μη έγκυρος τελεστής.";
                continue;
            }
            $value = '';
            if (!in_array($op, ['empty', 'not_empty', 'changed'], true)) {
                $value = $this->cleanValue($type, $c['value'] ?? '');
                if ($value === null) {
                    $errors["conditions.{$i}"] = "Συνθήκη {$n} («{$fields[$field][0]}»): μη έγκυρη τιμή.";
                    continue;
                }
            }
            $out[] = ['field' => $field, 'op' => $op, 'value' => $value];
        }
        return $out;
    }

    private function cleanActions(string $entity, array $raw, array &$errors): array
    {
        $allowedTypes = self::ENTITY_ACTIONS[$entity] ?? ['create_task', 'add_note', 'webhook'];
        $out = [];
        foreach (array_slice(array_values($raw), 0, 15) as $i => $a) {
            $n = $i + 1;
            $type = is_array($a) ? (string) ($a['type'] ?? '') : '';
            $err = static function (string $msg) use (&$errors, $i, $n) {
                $errors["actions.{$i}"] = "Ενέργεια {$n}: {$msg}";
            };
            if (!isset(Automations::ACTIONS[$type]) || !in_array($type, $allowedTypes, true)) {
                $err('μη υποστηριζόμενη ενέργεια για αυτό το συμβάν.');
                continue;
            }
            $str = static fn (string $k, int $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);

            switch ($type) {
                case 'create_task':
                    $subject = $str('subject', 190);
                    $days = filter_var($a['days'] ?? 0, FILTER_VALIDATE_INT);
                    $time = $str('time', 5);
                    $assign = $str('assign', 20) ?: 'owner';
                    if ($subject === '') {
                        $err('απαιτείται θέμα.');
                        continue 2;
                    }
                    if ($days === false || $days < -365 || $days > 365) {
                        $err('οι ημέρες πρέπει να είναι από -365 έως 365.');
                        continue 2;
                    }
                    if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                        $err('μη έγκυρη ώρα (ΩΩ:ΛΛ).');
                        continue 2;
                    }
                    if (!in_array($assign, ['owner', 'creator'], true)) {
                        if (!str_starts_with($assign, 'user:') || !$this->memberOrNull(substr($assign, 5))) {
                            $err('μη έγκυρος χρήστης ανάθεσης.');
                            continue 2;
                        }
                        $assign = 'user:' . (int) substr($assign, 5);
                    }
                    $row = ['type' => $type, 'subject' => $subject, 'days' => (int) $days];
                    if ($time !== '') {
                        $row['time'] = $time;
                    }
                    $row['assign'] = $assign;
                    $row['priority'] = in_array($a['priority'] ?? '', ['low', 'normal', 'high'], true) ? $a['priority'] : 'normal';
                    $row['activity_type'] = array_key_exists((string) ($a['activity_type'] ?? ''), activity_types()) && ($a['activity_type'] ?? '') !== 'note' ? $a['activity_type'] : 'task';
                    if (($body = $str('body', 2000)) !== '') {
                        $row['body'] = $body;
                    }
                    $out[] = $row;
                    break;

                case 'assign_owner':
                    $mode = ($a['mode'] ?? 'user') === 'round_robin' ? 'round_robin' : 'user';
                    if ($mode === 'user') {
                        $uid = $this->memberOrNull($a['user_id'] ?? 0);
                        if (!$uid) {
                            $err('επιλέξτε έγκυρο μέλος του οργανισμού.');
                            continue 2;
                        }
                        $out[] = ['type' => $type, 'mode' => 'user', 'user_id' => $uid];
                    } else {
                        $teamId = (int) ($a['team_id'] ?? 0);
                        if ($teamId && !$this->relatedOrNull('crm_teams', $teamId)) {
                            $err('μη έγκυρη ομάδα.');
                            continue 2;
                        }
                        $out[] = ['type' => $type, 'mode' => 'round_robin', 'team_id' => $teamId];
                    }
                    break;

                case 'add_tag':
                    $tag = $str('tag', 50);
                    if ($tag === '' || str_contains($tag, ',')) {
                        $err('δώστε μία ετικέτα (χωρίς κόμμα).');
                        continue 2;
                    }
                    $out[] = ['type' => $type, 'tag' => $tag];
                    break;

                case 'update_field':
                case 'update_contact':
                    $target = $type === 'update_contact' ? 'contact' : $entity;
                    $field = (string) ($a['field'] ?? '');
                    if (!in_array($field, Automations::UPDATABLE[$target] ?? [], true)) {
                        $err('μη επιτρεπτό πεδίο.');
                        continue 2;
                    }
                    $value = $this->cleanValue(self::UPDATABLE_TYPES[$field][1] ?? 'text', $a['value'] ?? '', true);
                    if ($value === null) {
                        $err('μη έγκυρη τιμή για «' . (self::UPDATABLE_TYPES[$field][0] ?? $field) . '».');
                        continue 2;
                    }
                    $out[] = ['type' => $type, 'field' => $field, 'value' => $value];
                    break;

                case 'notify':
                    $title = $str('title', 200);
                    if ($title === '') {
                        $err('απαιτείται τίτλος ειδοποίησης.');
                        continue 2;
                    }
                    $to = [];
                    foreach (array_slice((array) ($a['to'] ?? []), 0, 30) as $who) {
                        $who = (string) $who;
                        if (in_array($who, ['owner', 'creator', 'all'], true)) {
                            $to[] = $who;
                        } elseif (str_starts_with($who, 'user:') && $this->memberOrNull(substr($who, 5))) {
                            $to[] = 'user:' . (int) substr($who, 5);
                        } elseif (str_starts_with($who, 'team:') && $this->relatedOrNull('crm_teams', (int) substr($who, 5))) {
                            $to[] = 'team:' . (int) substr($who, 5);
                        }
                    }
                    $to = array_values(array_unique($to));
                    if (!$to) {
                        $err('επιλέξτε τουλάχιστον έναν παραλήπτη.');
                        continue 2;
                    }
                    $out[] = ['type' => $type, 'to' => $to, 'title' => $title, 'body' => $str('body', 600), 'priority' => ($a['priority'] ?? '') === 'high' ? 'high' : 'normal'];
                    break;

                case 'add_note':
                    $subject = $str('subject', 190);
                    $body = $str('body', 5000);
                    if ($subject === '' && $body === '') {
                        $err('συμπληρώστε θέμα ή κείμενο σημείωσης.');
                        continue 2;
                    }
                    $out[] = ['type' => $type, 'subject' => $subject ?: 'Σημείωση αυτοματισμού', 'body' => $body];
                    break;

                case 'set_field':
                    $target = (string) ($a['target'] ?? 'self');
                    if (!array_key_exists($target, Automations::SET_TARGETS[$entity] ?? [])) {
                        $err('μη επιτρεπτή εγγραφή-στόχος.');
                        continue 2;
                    }
                    $te = $target === 'self' ? $entity : $target;
                    $field = (string) ($a['field'] ?? '');
                    if (!isset(FieldWriter::targets($te)[$field])) {
                        $err('διαλέξτε πεδίο.');
                        continue 2;
                    }
                    $value = mb_substr((string) ($a['value'] ?? ''), 0, 1000);
                    if ($e = Formula::syntaxError($value)) {
                        $err('τύπος: ' . $e);
                        continue 2;
                    }
                    if (!Formula::isFormula($value) && !preg_match('/\{/', $value)) {
                        try {
                            FieldWriter::preview($te, $field, $value);
                        } catch (\RuntimeException $ex) {
                            $err($ex->getMessage());
                            continue 2;
                        }
                    }
                    $out[] = ['type' => $type, 'target' => $target, 'field' => $field, 'value' => $value];
                    break;

                case 'php':
                    $key = (string) ($a['key'] ?? '');
                    $act = Registry::get($key);
                    if (!$act || !in_array($entity, $act->entities(), true)) {
                        $err('διαλέξτε ενέργεια PHP που υποστηρίζει αυτό το συμβάν.');
                        continue 2;
                    }
                    $input = mb_substr((string) ($a['input'] ?? ''), 0, 1000);
                    if ($e = Formula::syntaxError($input)) {
                        $err('τύπος: ' . $e);
                        continue 2;
                    }
                    $map = [];
                    $outputs = Context::outputs($act);
                    foreach ((array) ($a['map'] ?? []) as $ok => $dest) {
                        $dest = (string) $dest;
                        if ($dest === '' || !isset($outputs[$ok]) || !str_contains($dest, '|')) {
                            continue;
                        }
                        [$tg, $fk] = explode('|', $dest, 2);
                        if (!array_key_exists($tg, Automations::SET_TARGETS[$entity] ?? []) || !isset(FieldWriter::targets($tg === 'self' ? $entity : $tg)[$fk])) {
                            $err('μη έγκυρο πεδίο για την τιμή «' . $outputs[$ok] . '».');
                            continue 3;
                        }
                        $map[(string) $ok] = $dest;
                    }
                    $out[] = ['type' => $type, 'key' => $key, 'input' => $input, 'map' => (object) $map];
                    break;

                case 'webhook':
                    $url = $str('url', 500);
                    $urlError = $url === '' ? 'απαιτείται.' : Webhooks::urlError($url);
                    if ($urlError !== null) {
                        $err('URL: ' . $urlError);
                        continue 2;
                    }
                    $out[] = ['type' => $type, 'url' => $url];
                    break;
            }
        }
        return $out;
    }

    /**
     * Καθαρισμός τιμής ανά τύπο. Επιστρέφει null αν δεν είναι έγκυρη.
     * $forUpdate: για update_field/update_contact (αριθμοί 0–100, κενή λίστα = μηδενισμός)
     */
    private function cleanValue(string $type, mixed $raw, bool $forUpdate = false): ?string
    {
        if (!is_scalar($raw)) {
            return null;
        }
        $v = trim((string) $raw);
        $tid = $this->tid();
        return match (true) {
            $type === 'user'          => $this->memberOrNull($v) ? (string) (int) $v : null,
            $type === 'list:source'   => Lists::valid('source', $v) ? (string) (int) $v : ($forUpdate && $v === '' ? '' : null),
            $type === 'list:industry' => Lists::valid('industry', $v) ? (string) (int) $v : ($forUpdate && $v === '' ? '' : null),
            $type === 'stage'         => db()->value('SELECT 1 FROM crm_stages WHERE id = ? AND tenant_id = ?', [(int) $v, $tid]) ? (string) (int) $v : null,
            $type === 'pipeline'      => db()->value('SELECT 1 FROM crm_pipelines WHERE id = ? AND tenant_id = ?', [(int) $v, $tid]) ? (string) (int) $v : null,
            $type === 'lifecycle'     => array_key_exists($v, lifecycle_options()) ? $v : null,
            $type === 'priority'      => in_array($v, ['low', 'normal', 'high'], true) ? $v : null,
            $type === 'activity_type' => array_key_exists($v, activity_types()) ? $v : null,
            $type === 'bool'          => in_array($v, ['0', '1'], true) ? $v : null,
            str_starts_with($type, 'cf:') => $v !== '' && mb_strlen($v) <= 190 ? $v : null,
            $type === 'number'        => $this->number($v, $forUpdate),
            default                   => $v !== '' && mb_strlen($v) <= 190 ? $v : null,
        };
    }

    private function number(string $v, bool $percent): ?string
    {
        $n = str_replace(',', '.', $v);
        if ($v === '' || !is_numeric($n)) {
            return null;
        }
        if ($percent && ((float) $n < 0 || (float) $n > 100 || (float) $n != (int) $n)) {
            return null;
        }
        return (string) ($percent ? (int) $n : (float) $n);
    }

    private function find(int $id): array
    {
        return db()->first('SELECT * FROM crm_automations WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    /** Έτοιμες συνταγές */
    private function templates(): array
    {
        $tid = $this->tid();
        $source = Lists::get('source')[0]['id'] ?? null;
        $team = db()->value('SELECT id FROM crm_teams WHERE tenant_id = ? ORDER BY id LIMIT 1', [$tid]);
        return [
            'high_value' => [
                'icon'          => 'dollar',
                'color'         => '#10b981',
                'name'          => 'Μεγάλη ευκαιρία → εργασία για τον υπεύθυνο πωλήσεων',
                'description'   => 'Όταν δημιουργείται ευκαιρία άνω των 10.000 €, δημιουργείται εργασία υψηλής προτεραιότητας για τον manager.',
                'trigger_event' => 'deal.created',
                'conditions'    => [['field' => 'amount', 'op' => 'gte', 'value' => '10000']],
                'actions'       => [
                    ['type' => 'create_task', 'subject' => 'Έλεγχος μεγάλης ευκαιρίας: {title} ({amount})', 'days' => 0, 'time' => '10:00', 'assign' => 'user:' . $this->userId(), 'priority' => 'high', 'activity_type' => 'task'],
                    ['type' => 'add_tag', 'tag' => 'Μεγάλη ευκαιρία'],
                ],
            ],
            'lost_followup' => [
                'icon'          => 'refresh',
                'color'         => '#f59e0b',
                'name'          => 'Χαμένη ευκαιρία → επανεπικοινωνία σε 90 ημέρες',
                'description'   => 'Όταν χάνεται μια ευκαιρία, προγραμματίζεται κλήση επανεπικοινωνίας μετά από 3 μήνες.',
                'trigger_event' => 'deal.lost',
                'conditions'    => [],
                'actions'       => [
                    ['type' => 'create_task', 'subject' => 'Επανεπικοινωνία: {title}', 'days' => 90, 'time' => '10:00', 'assign' => 'owner', 'priority' => 'normal', 'activity_type' => 'call'],
                    ['type' => 'add_tag', 'tag' => 'Win-back'],
                ],
            ],
            'lead_round_robin' => [
                'icon'          => 'users',
                'color'         => '#6366f1',
                'name'          => 'Νέο lead από πηγή → κυκλική ανάθεση',
                'description'   => 'Κάθε νέα επαφή από συγκεκριμένη πηγή ανατίθεται εκ περιτροπής στα μέλη της ομάδας.',
                'trigger_event' => 'contact.created',
                'conditions'    => $source ? [['field' => 'source_id', 'op' => 'eq', 'value' => (string) $source]] : [],
                'actions'       => [
                    ['type' => 'assign_owner', 'mode' => 'round_robin', 'team_id' => (int) $team],
                    ['type' => 'create_task', 'subject' => 'Πρώτη επαφή με {name}', 'days' => 1, 'time' => '09:30', 'assign' => 'owner', 'priority' => 'normal', 'activity_type' => 'call'],
                ],
            ],
            'won_customer' => [
                'icon'          => 'star',
                'color'         => '#8b5cf6',
                'name'          => 'Κερδισμένη ευκαιρία → πελάτης & αξιολόγηση',
                'description'   => 'Η επαφή γίνεται «Πελάτης» και σε 30 ημέρες ζητείται αξιολόγηση/σύσταση.',
                'trigger_event' => 'deal.won',
                'conditions'    => [],
                'actions'       => [
                    ['type' => 'update_contact', 'field' => 'lifecycle', 'value' => 'customer'],
                    ['type' => 'create_task', 'subject' => 'Αίτημα αξιολόγησης: {title}', 'days' => 30, 'time' => '11:00', 'assign' => 'owner', 'priority' => 'low', 'activity_type' => 'email'],
                ],
            ],
        ];
    }
}
