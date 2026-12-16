<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Auth;
use App\Core\Tenant;

/**
 * Αποθηκευμένες προβολές λίστας (Saved Views).
 *
 * Μια προβολή είναι ένα πακέτο ρυθμίσεων με όνομα για μια λίστα (πελάτες, υποκαταστήματα, επαφές, ευκαιρίες,
 * προσφορές, τιμολόγια): στήλες ανά διάταξη, ορατά φίλτρα, προεπιλογές (διάταξη, ταξινόμηση, εγγραφές/σελίδα)
 * και οι τιμές των φίλτρων (το query της λίστας). Ορίζεται για τον οργανισμό, για έναν ρόλο ή προσωπικά.
 *
 * Η ενεργή προβολή ορίζεται από την παράμετρο ?sv= του URL. Οι ρυθμίσεις της μπαίνουν «πάνω» στις
 * ρυθμίσεις ευρετηρίου (ListViews::resolve) μέσα από το ListViews::forCurrentUser, άρα ισχύουν σε όλες τις λίστες.
 * Όταν ο χρήστης αλλάζει στήλες/φίλτρα σε προβολή που δεν μπορεί να επεξεργαστεί, οι αλλαγές κρατιούνται
 * ως προσωρινές («Τροποποιημένη») μέχρι να τις αποθηκεύσει ως νέα προβολή ή να τις επαναφέρει.
 */
final class SavedViews
{
    public const SCOPES = ['user' => 'Προσωπική', 'role' => 'Ρόλου', 'tenant' => 'Οργανισμού'];
    public const ICONS = ['list', 'star', 'filter', 'target', 'users', 'building', 'map-pin', 'clock', 'calendar', 'alert', 'check-square', 'dollar', 'file', 'receipt', 'layers', 'sparkles', 'flag', 'zap', 'eye', 'briefcase', 'image'];
    public const COLORS = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#ec4899', '#8b5cf6', '#14b8a6', '#64748b'];
    /** Παράμετροι URL που δεν ανήκουν στις τιμές φίλτρων μιας προβολής */
    private const SKIP_QUERY = ['page', 'sv', '_', 'export', 'layout'];
    private const MAX_PINS = 8;

    /** @var array<string, array> */
    private static array $visibleCache = [];

    // ------------------------------------------------------------------ ανάγνωση

    /** Οι προβολές που βλέπει ο τρέχων χρήστης σε μια λίστα (οργανισμού → ρόλου → προσωπικές) */
    public static function visible(string $entity): array
    {
        $uid = (int) Auth::id();
        $tid = (int) Tenant::id();
        $key = $entity . ':' . $uid . ':' . $tid;
        if (isset(self::$visibleCache[$key])) {
            return self::$visibleCache[$key];
        }
        $role = (int) (ListViews::roleOf($uid) ?? 0);
        $rows = db()->all(
            "SELECT v.*, r.label AS role_label, u.name AS owner_name, ub.name AS updated_by_name
             FROM crm_saved_views v
             LEFT JOIN roles r ON v.scope = 'role' AND r.id = v.scope_id
             LEFT JOIN users u ON u.id = v.created_by
             LEFT JOIN users ub ON ub.id = v.updated_by
             WHERE v.tenant_id = ? AND v.entity = ? AND v.deleted_at IS NULL
               AND (v.scope = 'tenant' OR (v.scope = 'role' AND v.scope_id = ?) OR (v.scope = 'user' AND v.scope_id = ?))
             ORDER BY FIELD(v.scope, 'tenant', 'role', 'user'), v.position, v.name",
            [$tid, $entity, $role, $uid]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = self::decode($r);
        }
        return self::$visibleCache[$key] = $out;
    }

    /** Όλες οι προβολές του οργανισμού για μια λίστα (σελίδα διαχείρισης) */
    public static function all(string $entity): array
    {
        $rows = db()->all(
            "SELECT v.*, r.label AS role_label, u.name AS owner_name, ub.name AS updated_by_name
             FROM crm_saved_views v
             LEFT JOIN roles r ON v.scope = 'role' AND r.id = v.scope_id
             LEFT JOIN users u ON u.id = v.created_by
             LEFT JOIN users ub ON ub.id = v.updated_by
             WHERE v.tenant_id = ? AND v.entity = ? AND v.deleted_at IS NULL
             ORDER BY FIELD(v.scope, 'tenant', 'role', 'user'), v.position, v.name",
            [(int) Tenant::id(), $entity]
        );
        return array_map([self::class, 'decode'], $rows);
    }

    public static function find(string $entity, int $id): ?array
    {
        return self::visible($entity)[$id] ?? null;
    }

    private static function decode(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['scope_id'] = (int) $r['scope_id'];
        $r['locked'] = (int) $r['locked'];
        $r['is_default'] = (int) $r['is_default'];
        $r['config'] = json_decode((string) $r['config'], true) ?: [];
        $r['query'] = json_decode((string) $r['query'], true) ?: [];
        return $r;
    }

    /** Μπορεί ο χρήστης να αλλάξει αυτή την προβολή; (προσωπικές: ο ιδιοκτήτης· κοινές: crm.customize) */
    public static function canEdit(array $v): bool
    {
        if ($v['scope'] === 'user') {
            return $v['scope_id'] === (int) Auth::id();
        }
        return can('crm.customize');
    }

    public static function canShare(): bool
    {
        return can('crm.customize');
    }

    public static function scopeLabel(array $v): string
    {
        return match ($v['scope']) {
            'tenant' => 'Οργανισμού',
            'role'   => 'Ρόλου' . (!empty($v['role_label']) ? ': ' . $v['role_label'] : ''),
            default  => 'Προσωπική',
        };
    }

    // ------------------------------------------------------------------ προσωπικές επιλογές

    public static function prefs(string $entity, string $kind = 'views'): array
    {
        $row = db()->value(
            'SELECT data FROM crm_view_prefs WHERE tenant_id = ? AND user_id = ? AND kind = ? AND entity = ?',
            [(int) Tenant::id(), (int) Auth::id(), $kind, $entity]
        );
        return $row ? (json_decode((string) $row, true) ?: []) : [];
    }

    public static function savePrefs(string $entity, array $data, string $kind = 'views'): void
    {
        db()->query(
            'INSERT INTO crm_view_prefs (tenant_id, user_id, kind, entity, data, updated_at) VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()',
            [(int) Tenant::id(), (int) Auth::id(), $kind, $entity, json_encode($data, JSON_UNESCAPED_UNICODE)]
        );
    }

    /** Καρφιτσωμένες προβολές (καρτέλες πάνω από τη λίστα): ρύθμιση χρήστη ή, αν δεν υπάρχει, οι πρώτες ορατές */
    public static function pinned(string $entity): array
    {
        $vis = self::visible($entity);
        $p = self::prefs($entity);
        if (isset($p['pins']) && is_array($p['pins'])) {
            $ids = array_values(array_filter(array_map('intval', $p['pins']), static fn ($id) => isset($vis[$id])));
        } else {
            $ids = array_slice(array_keys($vis), 0, 5);
        }
        return array_slice($ids, 0, self::MAX_PINS);
    }

    public static function togglePin(string $entity, int $id): bool
    {
        $p = self::prefs($entity);
        $pins = self::pinned($entity);
        $on = !in_array($id, $pins, true);
        $pins = $on ? [...$pins, $id] : array_values(array_diff($pins, [$id]));
        $p['pins'] = array_slice($pins, 0, self::MAX_PINS);
        self::savePrefs($entity, $p);
        return $on;
    }

    // ------------------------------------------------------------------ ενεργή προβολή

    /** Ο αριθμός της ενεργής προβολής από το URL (0 = «Όλα» / χωρίς προβολή, null = δεν ορίστηκε) */
    public static function requestedId(): ?int
    {
        return isset($_GET['sv']) && is_scalar($_GET['sv']) ? max(0, (int) $_GET['sv']) : null;
    }

    public static function active(string $entity): ?array
    {
        $id = self::requestedId();
        return $id ? self::find($entity, $id) : null;
    }

    /** Η προεπιλεγμένη προβολή του χρήστη: δική του επιλογή → προσωπική προεπιλογή → ρόλου → οργανισμού */
    public static function defaultView(string $entity): ?array
    {
        $vis = self::visible($entity);
        $p = self::prefs($entity);
        if (!empty($p['default']) && isset($vis[(int) $p['default']])) {
            return $vis[(int) $p['default']];
        }
        foreach (['user', 'role', 'tenant'] as $scope) {
            foreach ($vis as $v) {
                if ($v['scope'] === $scope && $v['is_default']) {
                    return $v;
                }
            }
        }
        return null;
    }

    /**
     * Είσοδος στη λίστα χωρίς παραμέτρους → η τελευταία προβολή του χρήστη (ή η προεπιλεγμένη).
     * Με ?sv= στο URL απομνημονεύεται ως «τελευταία».
     */
    public static function entry(string $entity, string $listUrl): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || is_ajax() || current_path() !== $listUrl || !Auth::id()) {
            return;
        }
        $req = self::requestedId();
        if ($req !== null) {
            $p = self::prefs($entity);
            if (($p['last'] ?? null) !== $req && ($req === 0 || self::find($entity, $req))) {
                $p['last'] = $req;
                self::savePrefs($entity, $p);
            }
            return;
        }
        if ($_GET) {
            return; // φίλτρα χωρίς προβολή (π.χ. σύνδεσμος από άλλη σελίδα)
        }
        $p = self::prefs($entity);
        $target = null;
        if (array_key_exists('last', $p)) {
            $last = (int) $p['last'];
            $target = $last === 0 ? null : self::find($entity, $last);
            if ($last === 0) {
                return;
            }
        }
        $target ??= self::defaultView($entity);
        if ($target) {
            redirect(self::url($target, $listUrl));
        }
    }

    /** Σύνδεσμος για άνοιγμα μιας προβολής (με τις τιμές φίλτρων της) */
    public static function url(?array $v, string $listUrl): string
    {
        if (!$v) {
            return url($listUrl, ['sv' => 0]);
        }
        return url($listUrl, ['sv' => $v['id']] + self::resolveQuery($v['query']));
    }

    /**
     * Ρυθμίσεις λίστας με την ενεργή προβολή από πάνω (και τις προσωρινές αλλαγές του χρήστη σε αυτήν).
     * Οι προσωπικές προβολές δεν παρακάμπτουν κλειδωμένες από τον διαχειριστή ενότητες.
     */
    public static function apply(string $entity, array $cfg): array
    {
        $v = self::active($entity);
        if (!$v) {
            return $cfg;
        }
        $layers = [ListViews::sanitize($entity, $v['config'])];
        $draft = self::draft($entity, $v['id']);
        if ($draft) {
            $layers[] = ListViews::sanitize($entity, $draft);
        }
        foreach ($layers as $i => $layer) {
            $personal = $v['scope'] === 'user' || $i > 0;
            if (!($personal && !empty($cfg['lock']['columns']))) {
                foreach ($layer['columns'] ?? [] as $lk => $keys) {
                    if ($keys) {
                        $cfg['columns'][$lk] = $keys;
                    }
                }
            }
            if (!($personal && !empty($cfg['lock']['filters'])) && isset($layer['filters'])) {
                $cfg['filters'] = $layer['filters'];
            }
            foreach ($layer['defaults'] ?? [] as $k => $val) {
                $cfg['defaults'][$k] = $val;
            }
        }
        $cfg['view'] = ['id' => $v['id'], 'name' => $v['name']];
        return $cfg;
    }

    // ------------------------------------------------------------------ προσωρινές αλλαγές («Τροποποιημένη»)

    public static function draft(string $entity, int $id): ?array
    {
        $p = self::prefs($entity);
        $d = $p['drafts'][(string) $id] ?? null;
        return is_array($d) && $d ? $d : null;
    }

    public static function setDraft(string $entity, int $id, ?array $draft): void
    {
        $p = self::prefs($entity);
        if ($draft) {
            $p['drafts'][(string) $id] = $draft;
        } else {
            unset($p['drafts'][(string) $id]);
            if (empty($p['drafts'])) {
                unset($p['drafts']);
            }
        }
        self::savePrefs($entity, $p);
    }

    /** Διαφέρει η τρέχουσα κατάσταση της λίστας από την αποθηκευμένη προβολή; */
    public static function isDirty(string $entity, array $v): bool
    {
        if (self::draft($entity, $v['id'])) {
            return true;
        }
        $cur = self::currentQuery();
        $saved = self::normalize(self::resolveQuery($v['query']));
        // «Ανά σελίδα» ίσο με αυτό της προβολής (ή την προεπιλογή) δεν είναι αλλαγή
        $pp = (string) ($saved['per_page'] ?? $v['config']['defaults']['per_page'] ?? ListViews::PER_PAGE[0]);
        if (isset($cur['per_page']) && (string) $cur['per_page'] === $pp) {
            unset($cur['per_page'], $saved['per_page']);
        }
        return $cur !== $saved;
    }

    // ------------------------------------------------------------------ τιμές φίλτρων (query)

    /** Οι τιμές φίλτρων της τρέχουσας σελίδας (χωρίς σελίδα / sv) */
    public static function currentQuery(): array
    {
        return self::cleanQuery($_GET);
    }

    /** Από query string (π.χ. location.search του browser) */
    public static function parseQuery(string $qs): array
    {
        parse_str(ltrim($qs, '?'), $q);
        return self::cleanQuery($q);
    }

    private static function cleanQuery(array $q): array
    {
        foreach (self::SKIP_QUERY as $k) {
            unset($q[$k]);
        }
        return self::normalize($q);
    }

    /** Χωρίς κενές τιμές, ταξινομημένα κλειδιά — για σύγκριση και αποθήκευση */
    public static function normalize(array $q): array
    {
        $out = [];
        foreach ($q as $k => $v) {
            if (is_array($v)) {
                $v = self::normalize($v);
                if ($v === []) {
                    continue;
                }
            } else {
                $v = trim((string) $v);
                if ($v === '') {
                    continue;
                }
            }
            $out[(string) $k] = $v;
        }
        ksort($out);
        return $out;
    }

    /**
     * Σχετικές ημερομηνίες: «@d:-30» = πριν 30 ημέρες, «@ms:0» = αρχή τρέχοντος μήνα, «@me:0» = τέλος μήνα,
     * «@ys:0» / «@ye:0» = αρχή / τέλος έτους. Μετατρέπονται σε πραγματικές ημερομηνίες όταν ανοίγει η προβολή.
     */
    public static function resolveQuery(array $q): array
    {
        array_walk_recursive($q, static function (&$v): void {
            if (is_string($v) && preg_match('/^@(d|ms|me|ys|ye):(-?\d{1,4})$/', $v, $m)) {
                $n = (int) $m[2];
                $d = new \DateTimeImmutable('today');
                $v = (match ($m[1]) {
                    'd'  => $d->modify(($n >= 0 ? '+' : '') . $n . ' days'),
                    'ms' => $d->modify('first day of this month')->modify(($n >= 0 ? '+' : '') . $n . ' months'),
                    'me' => $d->modify('first day of this month')->modify(($n >= 0 ? '+' : '') . $n . ' months')->modify('last day of this month'),
                    'ys' => $d->setDate((int) $d->format('Y') + $n, 1, 1),
                    'ye' => $d->setDate((int) $d->format('Y') + $n, 12, 31),
                })->format('Y-m-d');
            }
        });
        return $q;
    }

    /** Ημερομηνίες του query → σχετικές με τη σημερινή (για «κυλιόμενες» προβολές) */
    public static function relativize(array $q): array
    {
        $today = new \DateTimeImmutable('today');
        array_walk_recursive($q, static function (&$v) use ($today): void {
            if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v))) {
                if ($d->format('Y-m-d') === $today->modify('first day of this month')->format('Y-m-d')) {
                    $v = '@ms:0';
                } elseif ($d->format('Y-m-d') === $today->modify('last day of this month')->format('Y-m-d')) {
                    $v = '@me:0';
                } else {
                    $days = (int) $today->diff($d)->format('%r%a');
                    $v = '@d:' . $days;
                }
            }
        });
        return $q;
    }

    /** Περιγραφή μιας σχετικής τιμής για εμφάνιση */
    public static function describeToken(string $v): ?string
    {
        if (!preg_match('/^@(d|ms|me|ys|ye):(-?\d+)$/', $v, $m)) {
            return null;
        }
        $n = (int) $m[2];
        return match ($m[1]) {
            'd'  => $n === 0 ? 'σήμερα' : ($n < 0 ? 'πριν ' . -$n . ' ημ.' : 'σε ' . $n . ' ημ.'),
            'ms' => $n === 0 ? 'αρχή μήνα' : 'αρχή μήνα ' . ($n > 0 ? '+' : '') . $n,
            'me' => $n === 0 ? 'τέλος μήνα' : 'τέλος μήνα ' . ($n > 0 ? '+' : '') . $n,
            'ys' => $n === 0 ? 'αρχή έτους' : 'αρχή έτους ' . ($n > 0 ? '+' : '') . $n,
            'ye' => $n === 0 ? 'τέλος έτους' : 'τέλος έτους ' . ($n > 0 ? '+' : '') . $n,
        };
    }

    // ------------------------------------------------------------------ αποθήκευση

    /** Οι ρυθμίσεις που κρατά μια προβολή, από τις τρέχουσες ενεργές της λίστας */
    public static function snapshot(string $entity, array $effective): array
    {
        return ListViews::sanitize($entity, [
            'columns'  => $effective['columns'] ?? [],
            'filters'  => $effective['filters'] ?? [],
            'defaults' => $effective['defaults'] ?? [],
        ]);
    }

    public static function create(string $entity, array $data): int
    {
        $tid = (int) Tenant::id();
        $pos = (int) db()->value('SELECT COALESCE(MAX(position), 0) + 1 FROM crm_saved_views WHERE tenant_id = ? AND entity = ?', [$tid, $entity]);
        $id = (int) db()->insert('crm_saved_views', [
            'tenant_id'   => $tid,
            'entity'      => $entity,
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'icon'        => $data['icon'] ?? null,
            'color'       => $data['color'] ?? null,
            'scope'       => $data['scope'],
            'scope_id'    => $data['scope_id'],
            'config'      => json_encode($data['config'] ?: new \stdClass(), JSON_UNESCAPED_UNICODE),
            'query'       => json_encode($data['query'] ?: new \stdClass(), JSON_UNESCAPED_UNICODE),
            'locked'      => (int) ($data['locked'] ?? 0),
            'is_default'  => 0,
            'position'    => $pos,
            'created_by'  => Auth::id(),
            'updated_by'  => Auth::id(),
            'created_at'  => date('Y-m-d H:i:s'),
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);
        if (!empty($data['is_default'])) {
            self::setScopeDefault($entity, $id, true);
        }
        self::$visibleCache = [];
        return $id;
    }

    public static function update(int $id, array $fields): void
    {
        foreach (['config', 'query'] as $k) {
            if (array_key_exists($k, $fields)) {
                $fields[$k] = json_encode($fields[$k] ?: new \stdClass(), JSON_UNESCAPED_UNICODE);
            }
        }
        $fields['updated_by'] = Auth::id();
        $fields['updated_at'] = date('Y-m-d H:i:s');
        db()->update('crm_saved_views', $fields, 'id = ? AND tenant_id = ?', [$id, (int) Tenant::id()]);
        self::$visibleCache = [];
    }

    /** Προεπιλογή στο επίπεδό της (μία ανά οργανισμό / ρόλο / χρήστη) */
    public static function setScopeDefault(string $entity, int $id, bool $on): void
    {
        $v = db()->first('SELECT scope, scope_id FROM crm_saved_views WHERE id = ? AND tenant_id = ?', [$id, (int) Tenant::id()]);
        if (!$v) {
            return;
        }
        if ($on) {
            db()->query(
                'UPDATE crm_saved_views SET is_default = 0 WHERE tenant_id = ? AND entity = ? AND scope = ? AND scope_id = ? AND id <> ?',
                [(int) Tenant::id(), $entity, $v['scope'], $v['scope_id'], $id]
            );
        }
        db()->query('UPDATE crm_saved_views SET is_default = ? WHERE id = ? AND tenant_id = ?', [$on ? 1 : 0, $id, (int) Tenant::id()]);
        self::$visibleCache = [];
    }

    public static function delete(int $id): void
    {
        db()->query('UPDATE crm_saved_views SET deleted_at = NOW(), updated_by = ? WHERE id = ? AND tenant_id = ?', [Auth::id(), $id, (int) Tenant::id()]);
        self::$visibleCache = [];
    }

    public static function reorder(string $entity, array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            db()->query('UPDATE crm_saved_views SET position = ? WHERE id = ? AND tenant_id = ? AND entity = ?', [$i + 1, (int) $id, (int) Tenant::id(), $entity]);
        }
        self::$visibleCache = [];
    }

    public static function flush(): void
    {
        self::$visibleCache = [];
    }
}
