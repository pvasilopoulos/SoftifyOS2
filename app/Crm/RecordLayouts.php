<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Auth;
use App\Core\Tenant;

/**
 * Διατάξεις σελίδας εγγραφής (Record Layouts).
 *
 * Μια διάταξη περιγράφει πώς φαίνεται η σελίδα μιας εγγραφής: σειρά / ονόματα / εικονίδια / ορατότητα καρτελών,
 * προεπιλεγμένη καρτέλα, δικές της καρτέλες (1 ή 2 στήλες), σε ποια ζώνη και με ποια σειρά μπαίνει κάθε ενότητα,
 * τίτλος / κρυφή / κλειστή ενότητα, δικές της ενότητες (πεδία από τον κατάλογο, κείμενο), KPI της κεφαλίδας.
 *
 * Ορίζεται για τον οργανισμό, για ρόλο ή προσωπικά· μπορεί να είναι κλειδωμένη, προεπιλογή του επιπέδου της,
 * ή να επιλέγεται αυτόματα με κανόνες (π.χ. κλάδος = Υγεία). Η εφαρμογή γίνεται στον browser
 * (public/assets/js/modules/35-record-layouts.js) πάνω στη σελίδα που ήδη αποδίδεται, άρα κάθε σελίδα
 * εγγραφής αποκτά διατάξεις χωρίς να ξαναγραφτεί.
 */
final class RecordLayouts
{
    /** entity => [ετικέτα, επίπεδο καταλόγου πεδίων, δικαίωμα προβολής, τύπος δικών σας πεδίων] */
    public const ENTITIES = [
        'company' => ['Πελάτης', 'co', 'crm.companies.view', 'company'],
        'branch'  => ['Υποκατάστημα', 'br', 'crm.companies.view', 'branch'],
        'contact' => ['Επαφή', 'ct', 'crm.contacts.view', 'contact'],
        'deal'    => ['Ευκαιρία', 'dl', 'crm.deals.view', 'deal'],
        'quote'   => ['Προσφορά', null, 'crm.quotes.view', null],
        'invoice' => ['Τιμολόγιο', null, 'crm.invoices.view', null],
    ];
    public const SCOPES = SavedViews::SCOPES;
    public const OPS = ['eq' => '=', 'ne' => '≠', 'contains' => 'περιέχει', 'empty' => 'είναι κενό', 'filled' => 'δεν είναι κενό', 'gt' => '>', 'lt' => '<'];
    public const RATIOS = [2 => ['1-1', '2-1', '1-2', '3-1', '1-3'], 3 => ['1-1-1', '2-1-1', '1-2-1', '1-1-2']];
    public const ACCENTS = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#ec4899', '#8b5cf6', '#64748b'];
    public const TAB_ICONS = ['grid', 'list', 'star', 'building', 'users', 'user', 'target', 'check-square', 'file', 'receipt', 'paperclip', 'clock', 'map-pin', 'calendar', 'dollar', 'layers', 'sparkles', 'flag', 'zap', 'eye', 'briefcase', 'activity', 'settings', 'image', 'mail', 'call', 'note', 'pin', 'link', 'alert', 'code'];

    private static array $cache = [];

    public static function exists(string $entity): bool
    {
        return isset(self::ENTITIES[$entity]);
    }

    public static function canView(string $entity): bool
    {
        return self::exists($entity) && can(self::ENTITIES[$entity][2]);
    }

    // ------------------------------------------------------------------ ανάγνωση

    public static function visible(string $entity): array
    {
        $uid = (int) Auth::id();
        $key = $entity . ':' . $uid;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $role = (int) (ListViews::roleOf($uid) ?? 0);
        $rows = db()->all(
            "SELECT l.*, r.label AS role_label, u.name AS owner_name, ub.name AS updated_by_name
             FROM crm_record_layouts l
             LEFT JOIN roles r ON l.scope = 'role' AND r.id = l.scope_id
             LEFT JOIN users u ON u.id = l.created_by
             LEFT JOIN users ub ON ub.id = l.updated_by
             WHERE l.tenant_id = ? AND l.entity = ? AND l.deleted_at IS NULL
               AND (l.scope = 'tenant' OR (l.scope = 'role' AND l.scope_id = ?) OR (l.scope = 'user' AND l.scope_id = ?))
             ORDER BY FIELD(l.scope, 'user', 'role', 'tenant'), l.position, l.name",
            [(int) Tenant::id(), $entity, $role, $uid]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = self::decode($r);
        }
        return self::$cache[$key] = $out;
    }

    public static function all(string $entity): array
    {
        $rows = db()->all(
            "SELECT l.*, r.label AS role_label, u.name AS owner_name, ub.name AS updated_by_name
             FROM crm_record_layouts l
             LEFT JOIN roles r ON l.scope = 'role' AND r.id = l.scope_id
             LEFT JOIN users u ON u.id = l.created_by
             LEFT JOIN users ub ON ub.id = l.updated_by
             WHERE l.tenant_id = ? AND l.entity = ? AND l.deleted_at IS NULL
             ORDER BY FIELD(l.scope, 'tenant', 'role', 'user'), l.position, l.name",
            [(int) Tenant::id(), $entity]
        );
        return array_map([self::class, 'decode'], $rows);
    }

    public static function find(string $entity, int $id): ?array
    {
        return self::visible($entity)[$id] ?? null;
    }

    /** Και προσωπικές διατάξεις άλλων χρηστών (μόνο για διαχειριστή) */
    public static function findAny(string $entity, int $id): ?array
    {
        if ($v = self::find($entity, $id)) {
            return $v;
        }
        if (!SavedViews::canShare()) {
            return null;
        }
        foreach (self::all($entity) as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        return null;
    }

    private static function decode(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['scope_id'] = (int) $r['scope_id'];
        $r['locked'] = (int) $r['locked'];
        $r['is_default'] = (int) $r['is_default'];
        $r['config'] = json_decode((string) $r['config'], true) ?: [];
        $r['rules'] = json_decode((string) ($r['rules'] ?? ''), true) ?: [];
        return $r;
    }

    public static function canEdit(array $l): bool
    {
        return $l['scope'] === 'user' ? $l['scope_id'] === (int) Auth::id() : SavedViews::canShare();
    }

    public static function scopeLabel(array $l): string
    {
        return match ($l['scope']) {
            'tenant' => 'Οργανισμού',
            'role'   => 'Ρόλου' . (!empty($l['role_label']) ? ': ' . $l['role_label'] : ''),
            default  => 'Προσωπική',
        };
    }

    // ------------------------------------------------------------------ ενεργή διάταξη

    /** Κλειδωμένη κοινή διάταξη (ρόλου πριν από οργανισμού) που επιβάλλεται σε όσους δεν διαχειρίζονται διατάξεις */
    public static function enforced(string $entity): ?array
    {
        if (SavedViews::canShare()) {
            return null;
        }
        foreach (['role', 'tenant'] as $scope) {
            foreach (self::visible($entity) as $l) {
                if ($l['scope'] === $scope && $l['locked'] && $l['is_default']) {
                    return $l;
                }
            }
        }
        return null;
    }

    /**
     * Η διάταξη που ισχύει για μια εγγραφή και γιατί:
     * κλειδωμένη → προεπισκόπηση (?rl=) → επιλογή χρήστη → κανόνες → προεπιλογή (χρήστη → ρόλου → οργανισμού).
     * @return array{0: ?array, 1: string}
     */
    public static function resolve(string $entity, array $row, array $cfValues = []): array
    {
        if ($l = self::enforced($entity)) {
            return [$l, 'locked'];
        }
        $vis = self::visible($entity);
        if (isset($_GET['rl']) && is_scalar($_GET['rl'])) {
            $id = (int) $_GET['rl'];
            if ($id === 0) {
                return [null, 'preview'];
            }
            if (isset($vis[$id])) {
                return [$vis[$id], 'preview'];
            }
        }
        $p = SavedViews::prefs($entity, 'layout');
        if (array_key_exists('choice', $p) && $p['choice'] !== 'auto') {
            $id = (int) $p['choice'];
            if ($id === 0) {
                return [null, 'choice'];
            }
            if (isset($vis[$id])) {
                return [$vis[$id], 'choice'];
            }
        }
        $level = self::ENTITIES[$entity][1];
        foreach ($vis as $l) {
            if ($l['rules'] && $level && self::matches($l['rules'], $level, $row, $cfValues)) {
                return [$l, 'rule'];
            }
        }
        foreach (['user', 'role', 'tenant'] as $scope) {
            foreach ($vis as $l) {
                if ($l['scope'] === $scope && $l['is_default']) {
                    return [$l, 'default'];
                }
            }
        }
        return [null, 'builtin'];
    }

    /** Ταιριάζει η εγγραφή σε κάποιον από τους κανόνες; (αρκεί ένας — ή όλοι, με match = all) */
    public static function matches(array $rules, string $level, array $row, array $cfValues): bool
    {
        $conds = $rules['conditions'] ?? [];
        if (!$conds) {
            return false;
        }
        $all = ($rules['match'] ?? 'any') === 'all';
        foreach ($conds as $c) {
            $f = FieldCatalog::get((string) ($c['field'] ?? ''));
            $ok = $f && $f['level'] === $level && self::test($c, FieldCatalog::raw($f, $row, $cfValues));
            if ($ok && !$all) {
                return true;
            }
            if (!$ok && $all) {
                return false;
            }
        }
        return $all;
    }

    private static function test(array $c, ?string $v): bool
    {
        $want = trim((string) ($c['value'] ?? ''));
        $v = $v === null ? '' : trim($v);
        return match ($c['op'] ?? 'eq') {
            'empty'    => $v === '',
            'filled'   => $v !== '',
            'ne'       => mb_strtolower($v) !== mb_strtolower($want),
            'contains' => $want !== '' && mb_stripos($v, $want) !== false,
            'gt'       => is_numeric($v) && is_numeric($want) ? (float) $v > (float) $want : strcmp($v, $want) > 0,
            'lt'       => is_numeric($v) && is_numeric($want) ? (float) $v < (float) $want : strcmp($v, $want) < 0,
            default    => mb_strtolower($v) === mb_strtolower($want),
        };
    }

    // ------------------------------------------------------------------ δεδομένα για τη σελίδα

    /**
     * Ό,τι χρειάζεται η σελίδα για να εφαρμόσει τη διάταξη και για τον επεξεργαστή:
     * ενεργή διάταξη, διαθέσιμες, κατάλογος πεδίων με τις τιμές της εγγραφής (για ενότητες πεδίων).
     */
    public static function boot(string $entity, array $row, array $cfValues = []): array
    {
        [$active, $reason] = self::resolve($entity, $row, $cfValues);
        $level = self::ENTITIES[$entity][1];
        $fields = [];
        $values = [];
        $raw = [];
        $texts = [];
        if ($level) {
            foreach (FieldCatalog::fields($level) as $k => $f) {
                $fields[] = ['key' => $k, 'label' => $f['label'], 'cf' => $f['cf'] !== null];
                $values[$k] = FieldCatalog::display($f, $row, $cfValues);
                $raw[$k] = FieldCatalog::raw($f, $row, $cfValues);
                $texts[$k] = $values[$k] === '<span class="muted">—</span>' ? '' : trim(html_entity_decode(strip_tags($values[$k]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        $choice = SavedViews::prefs($entity, 'layout')['choice'] ?? 'auto';
        $list = [];
        foreach (self::visible($entity) as $l) {
            $list[] = [
                'id' => $l['id'], 'name' => $l['name'], 'scope' => $l['scope'], 'scope_id' => $l['scope_id'], 'scope_label' => self::scopeLabel($l),
                'locked' => $l['locked'], 'is_default' => $l['is_default'], 'can_edit' => self::canEdit($l),
                'rules' => $l['rules'], 'description' => $l['description'], 'config' => $l['config'],
            ];
        }
        $roles = [];
        if (SavedViews::canShare()) {
            foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
                $roles[] = ['id' => (int) $r['id'], 'label' => $r['label']];
            }
        }
        return [
            'entity'    => $entity,
            'id'        => (int) ($row['id'] ?? 0),
            'rels'      => RecordRelated::available($entity),
            'ratios'    => self::RATIOS,
            'label'     => self::ENTITIES[$entity][0],
            'base'      => url('/crm/record-layouts/' . $entity),
            'active'    => $active ? ['id' => $active['id'], 'name' => $active['name'], 'config' => $active['config'], 'can_edit' => self::canEdit($active), 'scope_label' => self::scopeLabel($active)] : null,
            'reason'    => $reason,
            'choice'    => $choice,
            'locked'    => $reason === 'locked',
            'layouts'   => $list,
            'can_share' => SavedViews::canShare(),
            'roles'     => $roles,
            'fields'    => $fields,
            'values'    => $values,
            'raw'       => $raw,
            'texts'     => $texts,
            'vars'      => ['user.name' => (string) (\App\Core\Auth::user()['name'] ?? ''), 'today' => date('d/m/Y'), 'record.url' => (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?')],
            'actions'   => ActionButtons::forRecord($entity, $row, $cfValues),
            'accents'   => self::ACCENTS,
            'icons'     => self::TAB_ICONS,
            'ops'       => self::OPS,
        ];
    }

    /** SVG των εικονιδίων καρτελών (για τον επεξεργαστή) */
    public static function iconSprites(): string
    {
        $out = '';
        foreach (self::TAB_ICONS as $ic) {
            $out .= '<span data-icon="' . e($ic) . '">' . icon($ic, 15) . '</span>';
        }
        return $out;
    }

    // ------------------------------------------------------------------ αποθήκευση

    /** Μόνο γνωστά κλειδιά, περιορισμένα μήκη — η διάταξη αποθηκεύεται όπως την περιγράφει ο browser */
    public static function sanitize(array $in, ?string $level = null): array
    {
        $key = static fn ($v) => mb_substr(preg_replace('/[^\p{L}\p{N}_.:\/#\- &]/u', '', (string) $v), 0, 80);
        $str = static fn ($v, int $n) => mb_substr(trim((string) $v), 0, $n);
        $out = ['v' => 1];

        $tabs = [];
        foreach (array_slice((array) ($in['tabs'] ?? []), 0, 40) as $t) {
            if (!is_array($t) || ($k = $key($t['key'] ?? '')) === '') {
                continue;
            }
            $tab = ['key' => $k];
            if (!empty($t['label'])) {
                $tab['label'] = $str($t['label'], 60);
            }
            if (!empty($t['icon']) && in_array($t['icon'], self::TAB_ICONS, true)) {
                $tab['icon'] = $t['icon'];
            }
            if (!empty($t['hidden'])) {
                $tab['hidden'] = true;
            }
            if (!empty($t['removed'])) {
                $tab['removed'] = true;
            }
            if (!empty($t['custom'])) {
                $tab['custom'] = true;
                $tab['columns'] = in_array((int) ($t['columns'] ?? 1), [1, 2, 3], true) ? (int) $t['columns'] : 1;
                if (in_array($t['ratio'] ?? '', self::RATIOS[$tab['columns']] ?? [], true)) {
                    $tab['ratio'] = $t['ratio'];
                }
                // περιοχές (γραμμές) της καρτέλας, η καθεμία με δικές της στήλες
                $rows = [];
                $seenRows = [];
                foreach (array_slice((array) ($t['rows'] ?? []), 0, 12) as $r) {
                    if (!is_array($r)) {
                        continue;
                    }
                    $rid = (string) ($r['id'] ?? '');
                    if (($rid !== '' && !preg_match('/^r[a-z0-9]{1,12}$/', $rid)) || isset($seenRows[$rid])) {
                        continue;
                    }
                    $seenRows[$rid] = true;
                    $cols = in_array((int) ($r['columns'] ?? 1), [1, 2, 3, 4], true) ? (int) $r['columns'] : 1;
                    $row = ['id' => $rid, 'columns' => $cols];
                    if (in_array($r['ratio'] ?? '', self::RATIOS[$cols] ?? [], true)) {
                        $row['ratio'] = $r['ratio'];
                    }
                    if (!empty($r['title'])) {
                        $row['title'] = $str($r['title'], 80);
                    }
                    $rows[] = $row;
                }
                if ($rows) {
                    $tab['rows'] = $rows;
                }
            }
            if (!empty($t['when']) && ($w = self::sanitizeRules($t['when'], $level))) {
                $tab['when'] = $w;
            }
            $tabs[] = $tab;
        }
        $out['tabs'] = $tabs;
        if (!empty($in['default_tab'])) {
            $out['default_tab'] = $key($in['default_tab']);
        }

        $zones = [];
        foreach ((array) ($in['zones'] ?? []) as $z => $cards) {
            $zk = $key($z);
            if ($zk !== '' && is_array($cards)) {
                $zones[$zk] = array_values(array_unique(array_filter(array_map($key, array_slice($cards, 0, 80)))));
            }
        }
        $out['zones'] = $zones;

        $cards = [];
        foreach (array_slice((array) ($in['cards'] ?? []), 0, 120, true) as $ck => $c) {
            $ck = $key($ck);
            if ($ck === '' || !is_array($c)) {
                continue;
            }
            $card = [];
            if (!empty($c['title'])) {
                $card['title'] = $str($c['title'], 80);
            }
            foreach (['hidden', 'collapsed', 'removed'] as $flag) {
                if (!empty($c[$flag])) {
                    $card[$flag] = true;
                }
            }
            if (!empty($c['accent']) && in_array($c['accent'], self::ACCENTS, true)) {
                $card['accent'] = $c['accent'];
            }
            if (!empty($c['when']) && ($w = self::sanitizeRules($c['when'], $level))) {
                $card['when'] = $w;
            }
            if (isset($c['type']) && in_array($c['type'], ['fields', 'text', 'links', 'related', 'html', 'actions'], true)) {
                $card['type'] = $c['type'];
                if ($c['type'] === 'fields') {
                    $card['fields'] = array_values(array_unique(array_filter(array_map(static fn ($f) => is_string($f) && FieldCatalog::get($f) ? $f : null, array_slice((array) ($c['fields'] ?? []), 0, 60)))));
                    $card['columns'] = in_array((int) ($c['columns'] ?? 2), [1, 2, 3, 4], true) ? (int) $c['columns'] : 2;
                    $card['style'] = in_array($c['style'] ?? '', ['grid', 'list', 'highlight'], true) ? $c['style'] : 'grid';
                    if (!empty($c['hide_empty'])) {
                        $card['hide_empty'] = true;
                    }
                } elseif ($c['type'] === 'related') {
                    $rel = RecordRelated::RELS[$c['rel'] ?? ''] ?? null;
                    if (!$rel) {
                        continue;
                    }
                    $card['rel'] = $c['rel'];
                    $card['filter'] = isset($rel[2][$c['filter'] ?? '']) ? $c['filter'] : array_key_first($rel[2]);
                    $card['limit'] = max(3, min(50, (int) ($c['limit'] ?? 10)));
                } elseif ($c['type'] === 'html') {
                    $card['html'] = HtmlSanitizer::clean((string) ($c['html'] ?? ''));
                    if (!empty($c['bare'])) {
                        $card['bare'] = true;
                    }
                } elseif ($c['type'] === 'actions') {
                    $card['buttons'] = array_values(array_unique(array_filter(array_map('intval', array_slice((array) ($c['buttons'] ?? []), 0, 30)))));
                    $card['layout'] = ($c['layout'] ?? '') === 'stack' ? 'stack' : 'row';
                } elseif ($c['type'] === 'links') {
                    $links = [];
                    foreach (array_slice((array) ($c['links'] ?? []), 0, 20) as $ln) {
                        $u = is_array($ln) ? trim((string) ($ln['url'] ?? '')) : '';
                        // μόνο http(s) ή εσωτερικές διαδρομές
                        if ($u === '' || !preg_match('~^(https?://[^\s<>"]+|/(?!/)[^\s<>"]*)$~i', $u)) {
                            continue;
                        }
                        $links[] = ['label' => $str($ln['label'] ?? '', 80) ?: mb_substr($u, 0, 80), 'url' => mb_substr($u, 0, 500)];
                    }
                    $card['links'] = $links;
                } else {
                    $card['text'] = $str($c['text'] ?? '', 4000);
                    $card['tone'] = in_array($c['tone'] ?? '', ['plain', 'info', 'success', 'warning', 'danger'], true) ? $c['tone'] : 'plain';
                }
                if (!empty($c['icon']) && in_array($c['icon'], self::TAB_ICONS, true)) {
                    $card['icon'] = $c['icon'];
                }
            }
            if ($card) {
                $cards[$ck] = $card;
            }
        }
        $out['cards'] = $cards;

        if (isset($in['kpis']) && is_array($in['kpis'])) {
            $out['kpis'] = [
                'order'  => array_values(array_filter(array_map($key, array_slice((array) ($in['kpis']['order'] ?? []), 0, 20)))),
                'hidden' => array_values(array_filter(array_map($key, array_slice((array) ($in['kpis']['hidden'] ?? []), 0, 20)))),
            ];
        }
        $out['density'] = in_array($in['density'] ?? '', ['compact', 'comfortable'], true) ? $in['density'] : 'comfortable';
        return $out;
    }

    public static function sanitizeRules(mixed $in, ?string $level): array
    {
        if (!$level || !is_array($in)) {
            return [];
        }
        $conds = [];
        foreach (array_slice((array) ($in['conditions'] ?? []), 0, 10) as $c) {
            $f = is_array($c) ? FieldCatalog::get((string) ($c['field'] ?? '')) : null;
            $op = (string) ($c['op'] ?? 'eq');
            if (!$f || $f['level'] !== $level || !isset(self::OPS[$op])) {
                continue;
            }
            $conds[] = ['field' => $f['key'], 'op' => $op, 'value' => mb_substr(trim((string) ($c['value'] ?? '')), 0, 190)];
        }
        return $conds ? ['match' => ($in['match'] ?? 'any') === 'all' ? 'all' : 'any', 'conditions' => $conds] : [];
    }

    public static function create(string $entity, array $d): int
    {
        $tid = (int) Tenant::id();
        $pos = (int) db()->value('SELECT COALESCE(MAX(position), 0) + 1 FROM crm_record_layouts WHERE tenant_id = ? AND entity = ?', [$tid, $entity]);
        $id = (int) db()->insert('crm_record_layouts', [
            'tenant_id' => $tid, 'entity' => $entity, 'name' => $d['name'], 'description' => $d['description'] ?? null,
            'scope' => $d['scope'], 'scope_id' => $d['scope_id'],
            'config' => json_encode($d['config'], JSON_UNESCAPED_UNICODE),
            'rules' => $d['rules'] ? json_encode($d['rules'], JSON_UNESCAPED_UNICODE) : null,
            'locked' => (int) ($d['locked'] ?? 0), 'is_default' => 0, 'position' => $pos,
            'created_by' => Auth::id(), 'updated_by' => Auth::id(),
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if (!empty($d['is_default'])) {
            self::setDefault($entity, $id, true);
        }
        self::$cache = [];
        return $id;
    }

    public static function update(int $id, array $f): void
    {
        if (array_key_exists('config', $f)) {
            $f['config'] = json_encode($f['config'], JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('rules', $f)) {
            $f['rules'] = $f['rules'] ? json_encode($f['rules'], JSON_UNESCAPED_UNICODE) : null;
        }
        $f['updated_by'] = Auth::id();
        $f['updated_at'] = date('Y-m-d H:i:s');
        db()->update('crm_record_layouts', $f, 'id = ? AND tenant_id = ?', [$id, (int) Tenant::id()]);
        self::$cache = [];
    }

    public static function setDefault(string $entity, int $id, bool $on): void
    {
        $l = db()->first('SELECT scope, scope_id FROM crm_record_layouts WHERE id = ? AND tenant_id = ?', [$id, (int) Tenant::id()]);
        if (!$l) {
            return;
        }
        if ($on) {
            db()->query(
                'UPDATE crm_record_layouts SET is_default = 0 WHERE tenant_id = ? AND entity = ? AND scope = ? AND scope_id = ? AND id <> ?',
                [(int) Tenant::id(), $entity, $l['scope'], $l['scope_id'], $id]
            );
        }
        db()->query('UPDATE crm_record_layouts SET is_default = ? WHERE id = ? AND tenant_id = ?', [$on ? 1 : 0, $id, (int) Tenant::id()]);
        self::$cache = [];
    }

    public static function delete(int $id): void
    {
        db()->query('UPDATE crm_record_layouts SET deleted_at = NOW(), updated_by = ? WHERE id = ? AND tenant_id = ?', [Auth::id(), $id, (int) Tenant::id()]);
        self::$cache = [];
    }
}
