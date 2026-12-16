<?php
declare(strict_types=1);

namespace App\Crm;

use App\Actions\Registry;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Tenant;
use Throwable;

/**
 * Κουμπιά ενεργειών στις σελίδες εγγραφών (Ρυθμίσεις → Κουμπιά ενεργειών).
 *
 * Κάθε κουμπί εκτελεί ΜΙΑ προκαθορισμένη ενέργεια με ρυθμίσεις (σύνδεσμος, δραστηριότητα, πεδίο, ετικέτα,
 * webhook, αυτοματισμός) ή μια ενέργεια PHP που έγραψε προγραμματιστής στο app/Actions (μέσω Git).
 * Δεν αποθηκεύεται ούτε εκτελείται κώδικας από τη βάση: όποιος ρυθμίζει κουμπιά δεν μπορεί να τρέξει
 * δικό του JavaScript/PHP στον server ή στους λογαριασμούς άλλων χρηστών.
 */
final class ActionButtons
{
    /** ενέργεια → [ετικέτα, περιγραφή, πού εκτελείται] */
    public const ACTIONS = [
        'open_url'        => ['Άνοιγμα συνδέσμου', 'Ανοίγει σελίδα με στοιχεία της εγγραφής, π.χ. αναζήτηση ΑΦΜ, χάρτης, εσωτερική σελίδα.', 'client'],
        'copy'            => ['Αντιγραφή κειμένου', 'Αντιγράφει στο πρόχειρο κείμενο με στοιχεία της εγγραφής.', 'client'],
        'create_activity' => ['Νέα δραστηριότητα', 'Δημιουργεί εργασία, κλήση, συνάντηση κ.λπ. συνδεδεμένη με την εγγραφή.', 'server'],
        'add_note'        => ['Σημείωση', 'Προσθέτει σημείωση στο ιστορικό· μπορεί να ζητά κείμενο από τον χρήστη.', 'server'],
        'update_field'    => ['Αλλαγή πεδίου', 'Ορίζει τιμή σε πεδίο της εγγραφής (π.χ. κύκλος ζωής, προτεραιότητα).', 'server'],
        'add_tag'         => ['Ετικέτα', 'Προσθέτει ετικέτα στην εγγραφή.', 'server'],
        'automation'      => ['Εκτέλεση αυτοματισμού', 'Τρέχει έναν από τους αυτοματισμούς σας για αυτή την εγγραφή.', 'server'],
        'webhook'         => ['Webhook', 'Στέλνει τα στοιχεία της εγγραφής σε εξωτερική υπηρεσία (Zapier, n8n, Make κ.ά.).', 'server'],
        'php'             => ['Ενέργεια προγραμματιστή (PHP)', 'Εκτελεί ενέργεια γραμμένη σε PHP στο app/Actions, που ανέβηκε με Git.', 'server'],
    ];

    public const STYLES = ['ghost' => 'Απλό', 'primary' => 'Κύριο', 'danger' => 'Κόκκινο'];
    public const PLACEMENTS = ['header' => 'Κουμπί στην κεφαλίδα', 'menu' => 'Στο μενού «Ενέργειες»', 'card' => 'Μόνο σε ενότητα διάταξης'];

    /** πίνακας, στήλη υπευθύνου, URL, δικαίωμα επεξεργασίας */
    private const RECORDS = [
        'company' => ['/crm/companies/', 'crm.companies.edit'],
        'branch'  => ['/crm/branches/', 'crm.companies.edit'],
        'contact' => ['/crm/contacts/', 'crm.contacts.edit'],
        'deal'    => ['/crm/deals/', 'crm.deals.edit'],
        'quote'   => ['/crm/quotes/', 'crm.quotes.edit'],
        'invoice' => ['/crm/invoices/', 'crm.invoices.edit'],
    ];

    /** Ενέργειες που αλλάζουν την ίδια την εγγραφή: μόνο σε αυτούς τους τύπους */
    private const EDIT_ENTITIES = ['company', 'contact', 'deal'];

    // ------------------------------------------------------------------ ανάγνωση

    public static function all(?string $entity = null): array
    {
        $rows = db()->all(
            'SELECT b.*, u.name AS updated_by_name FROM crm_action_buttons b LEFT JOIN users u ON u.id = COALESCE(b.updated_by, b.created_by)
             WHERE b.tenant_id = ? AND b.deleted_at IS NULL' . ($entity ? ' AND b.entity = ?' : '') . ' ORDER BY b.entity, b.position, b.id',
            $entity ? [Tenant::id(), $entity] : [Tenant::id()]
        );
        return array_map([self::class, 'decode'], $rows);
    }

    public static function find(int $id): ?array
    {
        $r = db()->first('SELECT * FROM crm_action_buttons WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, Tenant::id()]);
        return $r ? self::decode($r) : null;
    }

    private static function decode(array $r): array
    {
        foreach (['config', 'roles', 'conditions'] as $k) {
            $r[$k] = is_array($r[$k] ?? null) ? $r[$k] : (json_decode((string) ($r[$k] ?? ''), true) ?: []);
        }
        $r['id'] = (int) $r['id'];
        $r['active'] = (int) $r['active'];
        return $r;
    }

    public static function runs(int $buttonId, int $limit = 20): array
    {
        return db()->all(
            'SELECT r.*, u.name AS user_name FROM crm_action_runs r LEFT JOIN users u ON u.id = r.user_id
             WHERE r.tenant_id = ? AND r.button_id = ? ORDER BY r.id DESC LIMIT ' . max(1, min(100, $limit)),
            [Tenant::id(), $buttonId]
        );
    }

    // ------------------------------------------------------------------ αποθήκευση

    /** Καθαρίζει ό,τι έρχεται από τη φόρμα· επιστρέφει [data, errors] */
    public static function sanitize(array $in): array
    {
        $errors = [];
        $entity = (string) ($in['entity'] ?? '');
        if (!RecordLayouts::exists($entity)) {
            $errors['entity'] = 'Διαλέξτε τύπο εγγραφής.';
        }
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Δώστε όνομα στο κουμπί.';
        }
        $action = (string) ($in['action'] ?? '');
        if (!isset(self::ACTIONS[$action])) {
            $errors['action'] = 'Διαλέξτε ενέργεια.';
        }
        $c = is_array($in['config'] ?? null) ? $in['config'] : [];
        $cfg = [];
        $str = static fn (string $k, int $max) => mb_substr(trim((string) ($c[$k] ?? '')), 0, $max);

        switch ($action) {
            case 'open_url':
                $cfg['url'] = $str('url', 1000);
                $cfg['new_tab'] = !empty($c['new_tab']);
                if (!self::urlTemplateOk($cfg['url'])) {
                    $errors['config.url'] = 'Ο σύνδεσμος πρέπει να ξεκινά με https://, http://, /, mailto: ή tel:.';
                }
                break;
            case 'copy':
                $cfg['text'] = $str('text', 2000);
                if ($cfg['text'] === '') {
                    $errors['config.text'] = 'Γράψτε το κείμενο που θα αντιγράφεται.';
                }
                break;
            case 'create_activity':
                $cfg['activity_type'] = array_key_exists((string) ($c['activity_type'] ?? ''), activity_types()) ? (string) $c['activity_type'] : 'task';
                $cfg['subject'] = $str('subject', 190) ?: 'Εργασία για {{name}}';
                $cfg['body'] = $str('body', 2000);
                $cfg['days'] = max(-365, min(365, (int) ($c['days'] ?? 1)));
                $cfg['time'] = preg_match('/^\d{2}:\d{2}$/', (string) ($c['time'] ?? '')) ? (string) $c['time'] : '10:00';
                $cfg['priority'] = in_array($c['priority'] ?? '', ['low', 'normal', 'high'], true) ? $c['priority'] : 'normal';
                $cfg['assign'] = in_array($c['assign'] ?? '', ['me', 'owner'], true) ? $c['assign'] : 'me';
                $cfg['ask'] = $str('ask', 120);
                break;
            case 'add_note':
                $cfg['subject'] = $str('subject', 190) ?: 'Σημείωση';
                $cfg['body'] = $str('body', 4000);
                $cfg['ask'] = $str('ask', 120);
                if ($cfg['body'] === '' && $cfg['ask'] === '') {
                    $errors['config.body'] = 'Γράψτε κείμενο σημείωσης ή ζητήστε το από τον χρήστη.';
                }
                break;
            case 'update_field':
                $cfg['field'] = (string) ($c['field'] ?? '');
                $cfg['value'] = mb_substr((string) ($c['value'] ?? ''), 0, 1000);
                $cfg['ask'] = $str('ask', 120);
                if (!isset(FieldWriter::targets($entity)[$cfg['field']])) {
                    $errors['config.field'] = 'Το πεδίο δεν μπορεί να αλλάξει από κουμπί σε αυτόν τον τύπο εγγραφής.';
                } elseif ($e = Formula::syntaxError($cfg['value'])) {
                    $errors['config.value'] = 'Τύπος: ' . $e;
                } elseif (!Formula::isFormula($cfg['value']) && !str_contains($cfg['value'], '{')) {
                    try {
                        FieldWriter::preview($entity, $cfg['field'], $cfg['value']);
                    } catch (\RuntimeException $ex) {
                        $errors['config.value'] = $ex->getMessage();
                    }
                }
                break;
            case 'add_tag':
                $cfg['tag'] = $str('tag', 60);
                if ($cfg['tag'] === '') {
                    $errors['config.tag'] = 'Γράψτε την ετικέτα.';
                }
                break;
            case 'automation':
                $cfg['automation_id'] = (int) ($c['automation_id'] ?? 0);
                if (!db()->value('SELECT id FROM crm_automations WHERE id = ? AND tenant_id = ?', [$cfg['automation_id'], Tenant::id()])) {
                    $errors['config.automation_id'] = 'Διαλέξτε αυτοματισμό.';
                }
                break;
            case 'webhook':
                $cfg['url'] = $str('url', 1000);
                if (!preg_match('~^https?://~i', $cfg['url'])) {
                    $errors['config.url'] = 'Το webhook χρειάζεται διεύθυνση https:// ή http://.';
                }
                break;
            case 'php':
                $cfg['key'] = (string) ($c['key'] ?? '');
                if (!($act = Registry::get($cfg['key']))) {
                    $errors['config.key'] = 'Διαλέξτε ενέργεια προγραμματιστή.';
                    break;
                }
                $cfg['map'] = [];
                $outs = \App\Actions\Context::outputs($act);
                foreach ((array) ($c['map'] ?? []) as $ok => $fk) {
                    if ((string) $fk !== '' && isset($outs[$ok]) && isset(FieldWriter::targets($entity)[(string) $fk])) {
                        $cfg['map'][(string) $ok] = (string) $fk;
                    }
                }
                break;
        }
        if ($action === 'add_tag' && !in_array($entity, self::EDIT_ENTITIES, true)) {
            $errors['action'] = 'Η ενέργεια υπάρχει μόνο για πελάτες, επαφές και ευκαιρίες.';
        }
        if ($action === 'update_field' && !FieldWriter::supports($entity)) {
            $errors['action'] = 'Η αλλαγή πεδίου υπάρχει για πελάτες, υποκαταστήματα, επαφές και ευκαιρίες.';
        }
        if ($action === 'php' && ($a = Registry::get($cfg['key'] ?? '')) && !in_array($entity, $a->entities(), true)) {
            $errors['config.key'] = 'Η ενέργεια δεν υποστηρίζει αυτόν τον τύπο εγγραφής.';
        }

        $roleIds = array_map('intval', array_column(db()->all("SELECT id FROM roles WHERE scope = 'tenant'"), 'id'));
        $roles = array_values(array_unique(array_filter(array_map('intval', (array) ($in['roles'] ?? [])), static fn ($r) => in_array($r, $roleIds, true))));

        $data = [
            'entity'       => $entity,
            'name'         => mb_substr($name, 0, 80),
            'description'  => mb_substr(trim((string) ($in['description'] ?? '')), 0, 255) ?: null,
            'icon'         => in_array($in['icon'] ?? '', RecordLayouts::TAB_ICONS, true) ? $in['icon'] : 'zap',
            'style'        => isset(self::STYLES[$in['style'] ?? '']) ? $in['style'] : 'ghost',
            'placement'    => isset(self::PLACEMENTS[$in['placement'] ?? '']) ? $in['placement'] : 'header',
            'action'       => $action,
            'config'       => $cfg,
            'roles'        => $roles,
            'conditions'   => RecordLayouts::sanitizeRules($in['conditions'] ?? null, RecordLayouts::ENTITIES[$entity][1] ?? null),
            'confirm_text' => mb_substr(trim((string) ($in['confirm_text'] ?? '')), 0, 255) ?: null,
            'active'       => !empty($in['active']) ? 1 : 0,
        ];
        return [$data, $errors];
    }

    public static function save(?int $id, array $data): int
    {
        $row = $data;
        foreach (['config', 'roles', 'conditions'] as $k) {
            $row[$k] = json_encode($data[$k], JSON_UNESCAPED_UNICODE);
        }
        $row['updated_by'] = Auth::id();
        $row['updated_at'] = now();
        if ($id) {
            db()->update('crm_action_buttons', $row, 'id = ? AND tenant_id = ?', [$id, Tenant::id()]);
            return $id;
        }
        $row['tenant_id'] = Tenant::id();
        $row['created_by'] = Auth::id();
        $row['created_at'] = now();
        $row['position'] = (int) db()->value('SELECT COALESCE(MAX(position), 0) + 1 FROM crm_action_buttons WHERE tenant_id = ? AND entity = ?', [Tenant::id(), $data['entity']]);
        return db()->insert('crm_action_buttons', $row);
    }

    // ------------------------------------------------------------------ σελίδα εγγραφής

    /** Τα κουμπιά που βλέπει ο χρήστης σε αυτή την εγγραφή (για το boot της σελίδας) */
    public static function forRecord(string $entity, array $row, array $cfValues = []): array
    {
        if (!Tenant::id() || !isset(self::RECORDS[$entity])) {
            return [];
        }
        try {
            $buttons = db()->all(
                'SELECT * FROM crm_action_buttons WHERE tenant_id = ? AND entity = ? AND active = 1 AND deleted_at IS NULL ORDER BY position, id',
                [Tenant::id(), $entity]
            );
        } catch (Throwable) {
            return []; // πριν τρέξει το migration
        }
        $vars = null;
        $out = [];
        foreach ($buttons as $b) {
            $b = self::decode($b);
            if (!self::allowed($b, $entity, $row, $cfValues)) {
                continue;
            }
            $vars ??= self::vars($entity, $row, $cfValues);
            $item = [
                'id' => $b['id'], 'name' => $b['name'], 'icon' => $b['icon'], 'style' => $b['style'], 'placement' => $b['placement'],
                'description' => $b['description'], 'confirm' => $b['confirm_text'], 'ask' => $b['config']['ask'] ?? '', 'kind' => self::ACTIONS[$b['action']][2],
            ];
            if ($b['action'] === 'open_url') {
                $url = self::fill((string) $b['config']['url'], $vars, true);
                if (!self::urlOk($url)) {
                    continue;
                }
                $item['url'] = $url;
                $item['new_tab'] = !empty($b['config']['new_tab']);
            } elseif ($b['action'] === 'copy') {
                $item['text'] = self::fill((string) $b['config']['text'], $vars, false);
            }
            $out[] = $item;
        }
        return $out;
    }

    /** Ρόλος, συνθήκες, δικαιώματα της ενέργειας */
    private static function allowed(array $b, string $entity, array $row, array $cfValues): bool
    {
        if ($b['roles'] && !in_array((int) (ListViews::roleOf((int) Auth::id()) ?? 0), $b['roles'], true)) {
            return false;
        }
        $level = RecordLayouts::ENTITIES[$entity][1] ?? null;
        if ($b['conditions'] && $level && !RecordLayouts::matches($b['conditions'], $level, $row, $cfValues)) {
            return false;
        }
        return match ($b['action']) {
            'create_activity', 'add_note' => can('crm.activities.create'),
            'add_tag'                     => in_array($entity, self::EDIT_ENTITIES, true) && can(self::RECORDS[$entity][1]),
            'update_field'                => FieldWriter::supports($entity) && can(self::RECORDS[$entity][1]),
            'php'                         => ($a = Registry::get((string) ($b['config']['key'] ?? ''))) !== null
                                              && in_array($entity, $a->entities(), true) && (!$a->permission() || can($a->permission())),
            default                       => true,
        };
    }

    // ------------------------------------------------------------------ εκτέλεση

    /** @return array{ok: bool, message: string, reload?: bool, url?: string} */
    public static function run(int $id, string $entity, int $recordId, string $input): array
    {
        $b = self::find($id);
        if (!$b || !$b['active'] || $b['entity'] !== $entity) {
            return ['ok' => false, 'message' => 'Το κουμπί δεν είναι διαθέσιμο.'];
        }
        $row = self::record($entity, $recordId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Η εγγραφή δεν βρέθηκε ή δεν έχετε πρόσβαση.'];
        }
        $level = RecordLayouts::ENTITIES[$entity][1] ?? null;
        $cfEntity = ['co' => 'company', 'br' => 'branch', 'ct' => 'contact', 'dl' => 'deal'][$level] ?? null;
        $cfValues = $cfEntity ? (CustomFields::valuesFor($cfEntity, [$recordId])[$recordId] ?? []) : [];
        if (!self::allowed($b, $entity, $row, $cfValues)) {
            return ['ok' => false, 'message' => 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'];
        }
        if (self::ACTIONS[$b['action']][2] !== 'server') {
            return ['ok' => false, 'message' => 'Η ενέργεια εκτελείται στη σελίδα.'];
        }
        $input = mb_substr(trim($input), 0, 4000);
        if (($b['config']['ask'] ?? '') !== '' && $input === '') {
            return ['ok' => false, 'message' => 'Συμπληρώστε «' . $b['config']['ask'] . '».'];
        }

        $start = microtime(true);
        try {
            $res = self::execute($b, $entity, $recordId, $row, $cfValues, $input);
            $status = $res['ok'] ? 'success' : 'failed';
        } catch (Throwable $e) {
            $res = ['ok' => false, 'message' => 'Σφάλμα: ' . $e->getMessage()];
            $status = 'failed';
        }
        db()->insert('crm_action_runs', [
            'tenant_id' => Tenant::id(), 'button_id' => $id, 'entity' => $entity, 'record_id' => $recordId, 'user_id' => Auth::id(),
            'status' => $status, 'message' => mb_substr($res['message'], 0, 500), 'ms' => (int) ((microtime(true) - $start) * 1000), 'created_at' => now(),
        ]);
        db()->query('UPDATE crm_action_buttons SET run_count = run_count + 1, last_run_at = ? WHERE id = ?', [now(), $id]);
        Audit::log('crm.action_button', "Κουμπί «{$b['name']}»: " . $res['message'], in_array($entity, ['company', 'contact', 'deal'], true) ? $entity : null, $recordId, ['button' => $id, 'status' => $status]);
        return $res;
    }

    private static function execute(array $b, string $entity, int $id, array $row, array $cfValues, string $input): array
    {
        $c = $b['config'];
        $tid = Tenant::id();
        $vars = self::vars($entity, $row, $cfValues) + ['input' => $input];
        $links = self::links($entity, $id, $row);

        switch ($b['action']) {
            case 'create_activity':
                $days = (int) $c['days'];
                $due = date('Y-m-d', strtotime(($days >= 0 ? '+' : '') . $days . ' days')) . ' ' . $c['time'] . ':00';
                $body = trim(self::fill((string) $c['body'], $vars, false) . ($input !== '' && !str_contains((string) $c['body'], '{{input}}') ? "\n" . $input : ''));
                $aid = db()->insert('crm_activities', [
                    'tenant_id' => $tid, 'type' => $c['activity_type'], 'subject' => mb_substr(self::fill((string) $c['subject'], $vars, false), 0, 190) ?: 'Εργασία',
                    'body' => $body !== '' ? $body : null, 'due_at' => $due, 'priority' => $c['priority'],
                    'assigned_to' => $c['assign'] === 'owner' && !empty($row['owner_id']) ? (int) $row['owner_id'] : Auth::id(),
                    'created_by' => Auth::id(), 'created_at' => now(),
                ] + $links);
                return ['ok' => true, 'message' => 'Δημιουργήθηκε δραστηριότητα για ' . format_date($due), 'reload' => true, 'activity_id' => $aid];

            case 'add_note':
                $body = trim(self::fill((string) $c['body'], $vars, false) . ($input !== '' && !str_contains((string) $c['body'], '{{input}}') ? "\n" . $input : ''));
                db()->insert('crm_activities', [
                    'tenant_id' => $tid, 'type' => 'note', 'subject' => mb_substr(self::fill((string) $c['subject'], $vars, false), 0, 190) ?: 'Σημείωση',
                    'body' => $body, 'done_at' => now(), 'created_by' => Auth::id(), 'created_at' => now(),
                ] + $links);
                return ['ok' => true, 'message' => 'Προστέθηκε σημείωση', 'reload' => true];

            case 'update_field':
                $r = self::writeField($entity, $id, (string) $c['field'], Formula::value((string) $c['value'], self::formulaVars($vars, $row)));
                return ['ok' => true, 'message' => $r['changed'] ? "{$r['label']}: «" . mb_substr((string) $r['to'], 0, 60) . '»' : "{$r['label']}: χωρίς αλλαγή", 'reload' => $r['changed']];

            case 'add_tag':
                Tags::attach($entity, $id, (string) $c['tag']);
                return ['ok' => true, 'message' => "Προστέθηκε η ετικέτα «{$c['tag']}»", 'reload' => true];

            case 'automation':
                $rule = db()->first('SELECT * FROM crm_automations WHERE id = ? AND tenant_id = ?', [(int) $c['automation_id'], $tid]);
                if (!$rule) {
                    return ['ok' => false, 'message' => 'Ο αυτοματισμός δεν υπάρχει πια.'];
                }
                $r = Automations::run($rule, 'manual', $entity, $id, $row);
                return ['ok' => $r['status'] !== 'failed', 'message' => "Αυτοματισμός «{$rule['name']}»: " . implode(' · ', $r['messages']), 'reload' => $r['status'] === 'success'];

            case 'webhook':
                $res = Webhooks::post(self::fill((string) $c['url'], $vars, true), [
                    'button' => $b['name'], 'entity_type' => $entity, 'entity_id' => $id, 'input' => $input,
                    'user' => ['id' => Auth::id(), 'name' => Auth::user()['name'] ?? null], 'data' => $row,
                ]);
                $ok = $res['status'] >= 200 && $res['status'] < 300;
                return ['ok' => $ok, 'message' => $ok ? 'Στάλθηκε (HTTP ' . $res['status'] . ')' : 'Το webhook απέτυχε: ' . ($res['error'] ?: 'HTTP ' . $res['status'])];

            case 'php':
                $a = Registry::get((string) $c['key']);
                \App\Actions\Context::push('button', (string) $b['name']);
                try {
                    $r = $a->run($row, $entity, $input);
                } finally {
                    \App\Actions\Context::pop();
                }
                $saved = [];
                if (($r['ok'] ?? true) !== false && FieldWriter::supports($entity)) {
                    foreach ((array) ($c['map'] ?? []) as $ok => $fk) {
                        $v = $r['values'][$ok] ?? null;
                        if ($v !== null && is_scalar($v)) {
                            try {
                                $w = self::writeField($entity, $id, (string) $fk, (string) $v);
                                $saved[] = $w['label'];
                            } catch (\RuntimeException $e) {
                                $saved[] = $e->getMessage();
                            }
                        }
                    }
                }
                return ['ok' => (bool) ($r['ok'] ?? true), 'message' => (string) ($r['message'] ?? 'Ολοκληρώθηκε') . ($saved ? ' · Αποθηκεύτηκε: ' . implode(', ', $saved) : ''), 'reload' => !empty($r['reload']) || $saved]
                    + (isset($r['url']) && self::urlOk((string) $r['url']) ? ['url' => (string) $r['url']] : []);
        }
        return ['ok' => false, 'message' => 'Άγνωστη ενέργεια'];
    }

    /** Μεταβλητές για τύπους: ίδιες με του κειμένου, συν ακατέργαστες τιμές της εγγραφής */
    private static function formulaVars(array $vars, array $row): array
    {
        $vars['today_iso'] = date('Y-m-d');
        return $vars;
    }

    /** Γράφει πεδίο και ενημερώνει τους αυτοματισμούς της εγγραφής */
    private static function writeField(string $entity, int $id, string $field, string $value): array
    {
        $r = FieldWriter::write($entity, $id, $field, $value);
        if ($r['changed']) {
            Events::emit("{$entity}.updated", $entity, $id, FieldWriter::row($entity, $id) ?? [], [$field => ['from' => $r['from'], 'to' => $r['to']]]);
        }
        return $r;
    }

    /** Η εγγραφή, μόνο αν ο χρήστης τη βλέπει */
    public static function record(string $entity, int $id): ?array
    {
        $tid = Tenant::id();
        $row = match ($entity) {
            'company' => db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $tid]),
            'contact' => db()->first("SELECT c.*, CONCAT_WS(' ', c.first_name, c.last_name) AS name FROM crm_contacts c WHERE c.id = ? AND c.tenant_id = ? AND c.deleted_at IS NULL", [$id, $tid]),
            'deal'    => db()->first('SELECT * FROM crm_deals WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $tid]),
            'branch'  => db()->first('SELECT b.*, co.owner_id FROM crm_branches b JOIN crm_companies co ON co.id = b.company_id AND co.tenant_id = b.tenant_id WHERE b.id = ? AND b.tenant_id = ? AND b.deleted_at IS NULL', [$id, $tid]),
            'quote', 'invoice' => db()->first('SELECT * FROM crm_documents WHERE id = ? AND tenant_id = ? AND type = ? AND deleted_at IS NULL', [$id, $tid, $entity]),
            default   => null,
        };
        if (!$row || !can(RecordLayouts::ENTITIES[$entity][2]) || !Scope::canSee($row['owner_id'] ?? null)) {
            return null;
        }
        return $row;
    }

    private static function links(string $entity, int $id, array $row): array
    {
        $n = static fn ($v) => $v ? (int) $v : null;
        return [
            'company_id' => $entity === 'company' ? $id : $n($row['company_id'] ?? null),
            'contact_id' => $entity === 'contact' ? $id : $n($row['contact_id'] ?? null),
            'deal_id'    => $entity === 'deal' ? $id : $n($row['deal_id'] ?? null),
            'branch_id'  => $entity === 'branch' ? $id : $n($row['branch_id'] ?? null),
        ];
    }

    private static function cast(string $field, string $value): mixed
    {
        if ($value === '') {
            return null;
        }
        if (in_array($field, ['lead_score', 'probability', 'source_id', 'industry_id', 'do_not_contact'], true)) {
            return (int) $value;
        }
        if ($field === 'lifecycle' && !array_key_exists($value, lifecycle_options())) {
            throw new \RuntimeException('Μη έγκυρος κύκλος ζωής');
        }
        if ($field === 'priority' && !in_array($value, ['low', 'normal', 'high'], true)) {
            throw new \RuntimeException('Μη έγκυρη προτεραιότητα');
        }
        return $value;
    }

    // ------------------------------------------------------------------ μεταβλητές {{…}}

    /** Τιμές για {{μεταβλητές}}: πεδία του καταλόγου (co.name …), στήλες της εγγραφής (name, vat_number …) και γενικές */
    public static function vars(string $entity, array $row, array $cfValues = []): array
    {
        $vars = [];
        foreach ($row as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $vars[(string) $k] = (string) $v;
            }
        }
        $level = RecordLayouts::ENTITIES[$entity][1] ?? null;
        if ($level) {
            foreach (FieldCatalog::fields($level) as $k => $f) {
                $vars[$k] = (string) FieldCatalog::raw($f, $row, $cfValues);
            }
        }
        $vars['user.name'] = (string) (Auth::user()['name'] ?? '');
        $vars['user.email'] = (string) (Auth::user()['email'] ?? '');
        $vars['today'] = date('d/m/Y');
        $vars['record.id'] = (string) ($row['id'] ?? '');
        $vars['record.url'] = url(self::RECORDS[$entity][0] . ($row['id'] ?? ''));
        return $vars;
    }

    /** Λίστα μεταβλητών για τη φόρμα ρυθμίσεων */
    public static function varList(string $entity): array
    {
        $out = ['record.id' => 'Κωδικός εγγραφής', 'record.url' => 'Σύνδεσμος εγγραφής', 'user.name' => 'Όνομα χρήστη', 'user.email' => 'Email χρήστη', 'today' => 'Σημερινή ημερομηνία'];
        $level = RecordLayouts::ENTITIES[$entity][1] ?? null;
        if ($level) {
            foreach (FieldCatalog::fields($level) as $k => $f) {
                $out[$k] = $f['label'];
            }
        }
        return $out + ['input' => 'Κείμενο που έγραψε ο χρήστης'];
    }

    public static function fill(string $text, array $vars, bool $url): string
    {
        return (string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/u', static function ($m) use ($vars, $url) {
            $v = $vars[$m[1]] ?? '';
            return $url ? rawurlencode($v) : $v;
        }, $text);
    }

    private static function urlTemplateOk(string $u): bool
    {
        return (bool) preg_match('~^(https?://[^\s{}]|/(?!/)|mailto:|tel:)~i', $u);
    }

    /** Επιτρεπτός τελικός σύνδεσμος (όχι javascript:, data:, //host) */
    public static function urlOk(string $u): bool
    {
        return (bool) preg_match('~^(https?://[^\s/]|/(?![/\\\\])|mailto:|tel:)~i', $u) && !preg_match('/[\x00-\x1f]/', $u);
    }
}
