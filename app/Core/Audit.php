<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Καταγραφή ενεργειών (audit trail).
 *
 * Κάθε εγγραφή κρατά ποιος, τι, πότε, σε ποια εγγραφή, από πού (IP, συσκευή, μέθοδος, URL),
 * σε ποιο αίτημα (request_id) και ποια συνεδρία (session_hash), με σοβαρότητα.
 *
 * Επιπλέον η Database ενημερώνει την Audit για κάθε insert / update / delete σε πίνακες δεδομένων:
 *  - οι αλλαγές πεδίων (πριν → μετά) προστίθενται αυτόματα στην ενέργεια του controller για την ίδια εγγραφή,
 *  - όσες δεν «ανήκουν» σε κάποια ενέργεια καταγράφονται στο τέλος του αιτήματος ως data.created / updated / deleted.
 */
final class Audit
{
    /** Τύπος οντότητας → πίνακας */
    public const ENTITIES = [
        'company'  => 'crm_companies',
        'contact'  => 'crm_contacts',
        'deal'     => 'crm_deals',
        'activity' => 'crm_activities',
        'branch'   => 'crm_branches',
        'product'  => 'crm_products',
        'document' => 'crm_documents',
        'visit'    => 'crm_visits',
        'space'    => 'crm_spaces',
        'webhook'  => 'crm_webhooks',
        'automation' => 'crm_automations',
        'pipeline' => 'crm_pipelines',
        'stage'    => 'crm_stages',
        'list'     => 'crm_lists',
        'tag'      => 'crm_tags',
        'team'     => 'crm_teams',
        'field'    => 'crm_custom_fields',
        'user'     => 'users',
        'role'     => 'roles',
        'tenant'   => 'tenants',
    ];

    /** Πίνακες χωρίς αυτόματη καταγραφή (θόρυβος, εσωτερική λειτουργία) */
    private const SKIP_TABLES = [
        'audit_logs', 'ai_requests', 'sessions', 'user_sessions', 'settings', 'oauth_accounts', 'api_tokens', 'password_resets', 'login_attempts',
        'crm_registry_jobs', 'crm_registry_job_items', 'crm_webhook_deliveries', 'crm_nav_prefs', 'crm_list_views', 'crm_recent', 'crm_search_index',
    ];

    /** Πεδία που δεν θεωρούνται αλλαγή */
    private const NOISE = ['updated_at', 'last_activity_at', 'last_login_at', 'last_seen_at', 'last_used_at', 'stage_changed_at', 'registry_synced_at', 'remember_token'];

    private const SECRET = '/pass(word)?|secret|token|api_?key|totp|recovery|signature_path|_hash$/i';

    private static ?string $requestId = null;
    /** @var array<string, array{op: string, table: string, id: string, label: ?string, changes: array}> */
    private static array $pending = [];
    private static bool $booted = false;
    private static bool $writing = false;

    /**
     * Καταγραφή ενέργειας. Δεν πετάει ποτέ exception ώστε να μη σπάει τη ροή.
     * $actorId: για περιπτώσεις χωρίς συνδεδεμένο χρήστη (π.χ. αποτυχημένη σύνδεση)
     */
    public static function log(
        string $action,
        string $description = '',
        ?string $entityType = null,
        int|string|null $entityId = null,
        array $meta = [],
        ?int $actorId = null,
        ?int $tenantId = null,
        ?string $severity = null
    ): void {
        try {
            $label = null;
            // Αλλαγές πεδίων της ίδιας εγγραφής που έγιναν σε αυτό το αίτημα
            if ($entityType !== null && $entityId !== null && isset(self::ENTITIES[$entityType])) {
                $key = self::ENTITIES[$entityType] . '#' . $entityId;
                if (isset(self::$pending[$key])) {
                    $p = self::$pending[$key];
                    unset(self::$pending[$key]);
                    $label = $p['label'];
                    if ($p['changes'] && !isset($meta['changes']) && !isset($meta['fields'])) {
                        $meta[$p['op'] === 'update' ? 'changes' : 'fields'] = $p['changes'];
                    }
                }
                $label ??= self::labelFor(self::ENTITIES[$entityType], (string) $entityId);
            }
            self::write($action, $description, $entityType, $entityId, $label, $meta, $actorId, $tenantId, $severity);
        } catch (Throwable) {
            // σιωπηλά
        }
    }

    /** Προβολή εγγραφής (μία φορά ανά χρήστη / εγγραφή / 30 λεπτά) */
    public static function view(string $entityType, int|string $entityId, string $label): void
    {
        $key = 'audit_viewed.' . $entityType . '.' . $entityId;
        $last = (int) Session::get($key, 0);
        if ($last > time() - 1800) {
            return;
        }
        Session::set($key, time());
        self::log("view.{$entityType}", 'Προβολή: ' . $label, $entityType, $entityId);
    }

    /** Διαφορές πριν/μετά για τα δοσμένα πεδία */
    public static function diff(array $before, array $after, array $keys): array
    {
        $changes = [];
        foreach ($keys as $k) {
            $old = $before[$k] ?? null;
            $new = $after[$k] ?? null;
            if ((string) $old !== (string) $new) {
                $changes[$k] = ['from' => $old, 'to' => $new];
            }
        }
        return $changes;
    }

    public static function severity(string $action): string
    {
        return match (true) {
            in_array($action, ['profile.2fa_disabled', 'user.impersonate', 'settings.purged', 'user.deleted', 'role.deleted', 'tenant.deleted', 'permission.deleted'], true) => 'critical',
            str_contains($action, 'failed'), str_contains($action, 'deleted'), str_starts_with($action, 'security.') => 'warning',
            (bool) preg_match('/^(permission|role|settings|user|tenant|profile)\./', $action), str_contains($action, 'exported'), str_contains($action, 'download') => 'notice',
            default => 'info',
        };
    }

    public static function requestId(): string
    {
        return self::$requestId ??= bin2hex(random_bytes(8));
    }

    // ------------------------------------------------------------------ αυτόματη σύλληψη αλλαγών (από τη Database)

    public static function watches(string $table): bool
    {
        if (self::$writing || PHP_SAPI === 'cli' || in_array($table, self::SKIP_TABLES, true)) {
            return false;
        }
        return str_starts_with($table, 'crm_') || in_array($table, ['users', 'roles', 'tenants', 'tenant_users', 'user_roles', 'user_permissions', 'role_permissions', 'permissions'], true);
    }

    /** @param array<int, array> $before γραμμές πριν την αλλαγή */
    public static function captured(string $op, string $table, array $before, array $data = [], ?int $insertId = null): void
    {
        try {
            self::boot();
            if (count(self::$pending) >= 300) {
                return; // μαζικές αλλαγές: αρκεί η ενέργεια του controller
            }
            if ($op === 'insert') {
                $id = (string) ($insertId ?: ($data['id'] ?? ''));
                $fields = [];
                foreach ($data as $k => $v) {
                    if ($v !== null && $v !== '' && !in_array($k, ['tenant_id', 'created_at', 'updated_at', 'created_by'], true)) {
                        $fields[$k] = self::clean($k, $v);
                    }
                }
                self::$pending["{$table}#{$id}"] = ['op' => 'insert', 'table' => $table, 'id' => $id, 'label' => self::rowLabel($data), 'changes' => $fields];
                return;
            }
            foreach ($before as $row) {
                $id = (string) ($row['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $key = "{$table}#{$id}";
                if ($op === 'delete') {
                    $snap = [];
                    foreach ($row as $k => $v) {
                        if ($v !== null && $v !== '' && !in_array($k, ['tenant_id', 'updated_at'], true)) {
                            $snap[$k] = self::clean($k, $v);
                        }
                    }
                    self::$pending[$key] = ['op' => 'delete', 'table' => $table, 'id' => $id, 'label' => self::rowLabel($row), 'changes' => $snap];
                    continue;
                }
                $changes = [];
                foreach ($data as $k => $v) {
                    if (in_array($k, self::NOISE, true) || !array_key_exists($k, $row)) {
                        continue;
                    }
                    if ((string) $row[$k] !== (string) $v && !(is_numeric($row[$k]) && is_numeric($v) && (float) $row[$k] === (float) $v)) {
                        $changes[$k] = ['from' => self::clean($k, $row[$k]), 'to' => self::clean($k, $v)];
                    }
                }
                if (!$changes) {
                    continue;
                }
                // Πολλές ενημερώσεις της ίδιας εγγραφής στο ίδιο αίτημα: κρατάμε την αρχική τιμή «από»
                if (isset(self::$pending[$key]) && self::$pending[$key]['op'] === 'update') {
                    foreach ($changes as $k => $c) {
                        $changes[$k]['from'] = self::$pending[$key]['changes'][$k]['from'] ?? $c['from'];
                    }
                    $changes += self::$pending[$key]['changes'];
                } elseif (isset(self::$pending[$key])) {
                    continue; // εισαγωγή και ενημέρωση στο ίδιο αίτημα: φτάνει η εισαγωγή
                }
                self::$pending[$key] = ['op' => 'update', 'table' => $table, 'id' => $id, 'label' => self::rowLabel($data + $row), 'changes' => $changes];
            }
        } catch (Throwable) {
            // σιωπηλά
        }
    }

    public static function snapshot(): array
    {
        return self::$pending;
    }

    public static function restore(array $snapshot): void
    {
        self::$pending = $snapshot;
    }

    /** Στο τέλος του αιτήματος: ό,τι δεν συνδέθηκε με ενέργεια καταγράφεται ως αλλαγή δεδομένων */
    public static function flush(): void
    {
        $pending = self::$pending;
        self::$pending = [];
        $types = array_flip(self::ENTITIES);
        $verbs = ['insert' => ['data.created', 'Νέα εγγραφή'], 'update' => ['data.updated', 'Αλλαγή'], 'delete' => ['data.deleted', 'Διαγραφή']];
        foreach (array_slice($pending, 0, 100) as $p) {
            if ($p['op'] === 'update' && !$p['changes']) {
                continue;
            }
            $type = $types[$p['table']] ?? $p['table'];
            [$action, $verb] = $verbs[$p['op']];
            $meta = [$p['op'] === 'update' ? 'changes' : 'fields' => $p['changes'], 'table' => $p['table']];
            try {
                self::write($action, "{$verb}: " . ($p['label'] ?? "{$p['table']} #{$p['id']}"), $type, $p['id'], $p['label'], $meta, null, null, null);
            } catch (Throwable) {
            }
        }
    }

    private static function boot(): void
    {
        if (!self::$booted) {
            self::$booted = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    // ------------------------------------------------------------------

    private static function write(string $action, string $description, ?string $entityType, int|string|null $entityId, ?string $label, array $meta, ?int $actorId, ?int $tenantId, ?string $severity): void
    {
        $actorId ??= Auth::id();
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $uri = preg_replace('/([?&])(_token|token|code|state|password)=[^&]*/i', '$1$2=•', $uri);
        $sid = session_status() === PHP_SESSION_ACTIVE ? session_id() : '';
        self::$writing = true;
        try {
            db()->insert('audit_logs', [
                'user_id'         => $actorId,
                'tenant_id'       => $tenantId ?? ($actorId ? Tenant::id() : null),
                'impersonator_id' => Session::get('impersonator_id'),
                'action'          => $action,
                'severity'        => $severity ?? self::severity($action),
                'entity_type'     => $entityType,
                'entity_id'       => $entityId !== null ? (string) $entityId : null,
                'entity_label'    => $label !== null ? mb_substr($label, 0, 190) : null,
                'description'     => mb_substr($description, 0, 500),
                'meta'            => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
                'ip'              => request_ip(),
                'user_agent'      => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255),
                'method'          => PHP_SAPI === 'cli' ? 'CLI' : substr((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 0, 8),
                'url'             => $uri !== '' ? mb_substr($uri, 0, 500) : null,
                'request_id'      => self::requestId(),
                'session_hash'    => $sid !== '' ? substr(hash('sha256', $sid), 0, 16) : null,
                'created_at'      => now(),
            ]);
        } finally {
            self::$writing = false;
        }
    }

    private static function clean(string $key, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (preg_match(self::SECRET, $key) || (is_string($value) && str_starts_with($value, 'v1:'))) {
            return '••••';
        }
        if (is_string($value) && mb_strlen($value) > 400) {
            return mb_substr($value, 0, 400) . '…';
        }
        return $value;
    }

    private static function rowLabel(array $row): ?string
    {
        foreach (['name', 'title', 'subject', 'label', 'number', 'email'] as $k) {
            if (!empty($row[$k]) && is_scalar($row[$k])) {
                return mb_substr((string) $row[$k], 0, 190);
            }
        }
        if (!empty($row['first_name']) || !empty($row['last_name'])) {
            return trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        }
        return null;
    }

    private static function labelFor(string $table, string $id): ?string
    {
        if (!ctype_digit($id)) {
            return null;
        }
        try {
            self::$writing = true;
            $row = db()->first("SELECT * FROM `{$table}` WHERE id = ?", [(int) $id]);
            return $row ? self::rowLabel($row) : null;
        } catch (Throwable) {
            return null;
        } finally {
            self::$writing = false;
        }
    }
}
