<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Multi-tenancy: ο τρέχων οργανισμός του αιτήματος.
 *
 * Πηγή (με σειρά προτεραιότητας):
 *   1. API token δεμένο σε οργανισμό
 *   2. Header "X-Tenant: <id|slug>" (μόνο για API)
 *   3. Session (επιλογή από τον tenant switcher)
 *   4. Η πρώτη συμμετοχή του χρήστη
 *
 * Πρόσβαση: μέλος του οργανισμού, ή καθολικό δικαίωμα tenants.access_all.
 * Ανεσταλμένος οργανισμός: μόνο με tenants.access_all.
 */
final class Tenant
{
    private static ?array $current = null;
    private static bool $resolved = false;
    private static bool $resolving = false;
    private static array $settings = [];

    public static function id(): ?int
    {
        $t = self::current();
        return $t ? (int) $t['id'] : null;
    }

    public static function current(): ?array
    {
        if (self::$resolved || self::$resolving) {
            return self::$current;
        }
        self::$resolving = true;
        try {
            self::$current = self::resolve();
        } finally {
            self::$resolving = false;
            self::$resolved = true;
        }
        return self::$current;
    }

    /** Ορισμός οργανισμού χωρίς έλεγχο (CLI, jobs, tests) */
    public static function set(?array $tenant): void
    {
        self::$current = $tenant;
        self::$resolved = true;
        self::$settings = [];
        Gate::flush();
    }

    public static function reset(): void
    {
        self::$current = null;
        self::$resolved = false;
        self::$settings = [];
        Gate::flush();
    }

    private static function resolve(): ?array
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }
        $uid = (int) $user['id'];

        $candidates = [];
        if (($tokenTenant = Auth::tokenTenantId()) !== null) {
            $candidates[] = $tokenTenant;
        } elseif (Auth::viaToken() || str_starts_with(current_path(), '/api/')) {
            $hdr = trim((string) ($_SERVER['HTTP_X_TENANT'] ?? ''));
            if ($hdr !== '') {
                $id = ctype_digit($hdr) ? (int) $hdr : (int) db()->value('SELECT id FROM tenants WHERE slug = ?', [$hdr]);
                $candidates[] = $id;
            }
        }
        if (PHP_SAPI !== 'cli' && ($sid = Session::get('tenant_id'))) {
            $candidates[] = (int) $sid;
        }

        foreach ($candidates as $id) {
            if ($t = self::accessible($uid, (int) $id)) {
                return $t;
            }
        }

        // Πρώτη ενεργή συμμετοχή
        $first = db()->first(
            'SELECT t.* FROM tenant_users tu JOIN tenants t ON t.id = tu.tenant_id
             WHERE tu.user_id = ? AND t.deleted_at IS NULL AND t.status = ?
             ORDER BY tu.joined_at, t.id LIMIT 1',
            [$uid, 'active']
        );
        if ($first && PHP_SAPI !== 'cli' && !Auth::viaToken()) {
            Session::set('tenant_id', (int) $first['id']);
        }
        return $first;
    }

    /** Ο οργανισμός αν ο χρήστης έχει πρόσβαση, αλλιώς null */
    public static function accessible(int $userId, int $tenantId): ?array
    {
        if ($tenantId <= 0) {
            return null;
        }
        $t = db()->first('SELECT * FROM tenants WHERE id = ? AND deleted_at IS NULL', [$tenantId]);
        if (!$t) {
            return null;
        }
        $global = Gate::allowsGlobal($userId, 'tenants.access_all');
        if ($t['status'] !== 'active' && !$global) {
            return null;
        }
        if ($global || self::isMember($userId, $tenantId)) {
            return $t;
        }
        return null;
    }

    public static function isMember(int $userId, int $tenantId): bool
    {
        return (bool) db()->value('SELECT 1 FROM tenant_users WHERE tenant_id = ? AND user_id = ?', [$tenantId, $userId]);
    }

    /** Ο ρόλος του χρήστη μέσα στον οργανισμό (role_id) */
    public static function memberRoleId(int $userId, ?int $tenantId): ?int
    {
        if (!$tenantId) {
            return null;
        }
        $v = db()->value('SELECT role_id FROM tenant_users WHERE tenant_id = ? AND user_id = ?', [$tenantId, $userId]);
        return $v ? (int) $v : null;
    }

    /** Οργανισμοί στους οποίους ανήκει ο χρήστης */
    public static function memberships(int $userId): array
    {
        return db()->all(
            'SELECT t.id, t.name, t.slug, t.color, t.status, tu.is_owner, r.label AS role_label
             FROM tenant_users tu
             JOIN tenants t ON t.id = tu.tenant_id
             LEFT JOIN roles r ON r.id = tu.role_id
             WHERE tu.user_id = ? AND t.deleted_at IS NULL
             ORDER BY t.name',
            [$userId]
        );
    }

    public static function switchTo(int $tenantId): bool
    {
        $uid = Auth::id();
        if (!$uid || !($t = self::accessible($uid, $tenantId))) {
            return false;
        }
        Session::set('tenant_id', (int) $t['id']);
        self::set($t);
        return true;
    }

    // ------------------------------------------------------------------
    // Ρυθμίσεις ανά οργανισμό
    // ------------------------------------------------------------------
    public const DEFAULTS = [
        'currency'             => 'EUR',
        'default_vat'          => '24',
        'quote_prefix'         => 'ΠΡΦ-{Y}-',
        'invoice_prefix'       => 'ΤΙΜ-{Y}-',
        'number_padding'       => '4',
        'quote_validity_days'  => '30',
        'invoice_due_days'     => '30',
        'company_name'         => '',
        'company_vat'          => '',
        'company_tax_office'   => '',
        'company_address'      => '',
        'company_phone'        => '',
        'company_email'        => '',
        'company_website'      => '',
        'company_iban'         => '',
        'document_terms'       => '',
        'document_footer'      => '',
        'deal_rotting_days'    => '14',
        'default_visibility'   => 'own',
    ];

    public static function setting(string $key, ?string $default = null, ?int $tenantId = null): ?string
    {
        $tid = $tenantId ?? self::id();
        if (!$tid) {
            return $default ?? (self::DEFAULTS[$key] ?? null);
        }
        if (!isset(self::$settings[$tid])) {
            self::$settings[$tid] = [];
            foreach (db()->all('SELECT `key`, value FROM tenant_settings WHERE tenant_id = ?', [$tid]) as $r) {
                self::$settings[$tid][$r['key']] = $r['value'];
            }
        }
        return self::$settings[$tid][$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function setSetting(string $key, ?string $value, ?int $tenantId = null): void
    {
        $tid = $tenantId ?? self::id();
        $old = db()->value('SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = ?', [$tid, $key]);
        Audit::setting('tenant_settings', $key, $old === null || $old === false ? null : (string) $old, $value);
        db()->query(
            'INSERT INTO tenant_settings (tenant_id, `key`, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$tid, $key, $value]
        );
        unset(self::$settings[$tid]);
    }

    // ------------------------------------------------------------------
    // Δημιουργία οργανισμού με προεπιλεγμένα δεδομένα
    // ------------------------------------------------------------------
    public static function create(string $name, ?int $ownerId, array $extra = []): int
    {
        $slug = self::uniqueSlug($extra['slug'] ?? $name);
        $id = db()->insert('tenants', [
            'uuid'       => uuid4(),
            'name'       => $name,
            'slug'       => $slug,
            'status'     => $extra['status'] ?? 'active',
            'plan'       => $extra['plan'] ?? 'pro',
            'color'      => $extra['color'] ?? '#6366f1',
            'max_users'  => $extra['max_users'] ?? null,
            'owner_id'   => $ownerId,
            'created_by' => Auth::id() ?? $ownerId,
            'created_at' => now(),
        ]);
        if ($ownerId) {
            $roleId = db()->value('SELECT id FROM roles WHERE name = ?', ['org_owner']);
            db()->insert('tenant_users', [
                'tenant_id' => $id, 'user_id' => $ownerId, 'role_id' => $roleId ?: null,
                'is_owner' => 1, 'joined_at' => now(),
            ]);
        }
        self::provision($id, $name);
        return $id;
    }

    public static function uniqueSlug(string $text): string
    {
        $base = slugify($text) ?: 'org';
        $slug = $base;
        $i = 2;
        while (db()->value('SELECT 1 FROM tenants WHERE slug = ?', [$slug])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /** Προεπιλεγμένο pipeline, λίστες, ρυθμίσεις και αυτοματισμοί για νέο οργανισμό */
    public static function provision(int $tenantId, string $companyName = ''): void
    {
        $pid = db()->insert('crm_pipelines', ['tenant_id' => $tenantId, 'name' => 'Πωλήσεις', 'is_default' => 1, 'position' => 0]);
        $stages = [
            ['Νέο lead', '#94a3b8', 10, 'open'],
            ['Επικοινωνία', '#0ea5e9', 20, 'open'],
            ['Ανάλυση αναγκών', '#6366f1', 40, 'open'],
            ['Πρόταση', '#8b5cf6', 60, 'open'],
            ['Διαπραγμάτευση', '#f59e0b', 80, 'open'],
            ['Κερδισμένη', '#10b981', 100, 'won'],
            ['Χαμένη', '#ef4444', 0, 'lost'],
        ];
        foreach ($stages as $i => [$n, $c, $p, $k]) {
            db()->insert('crm_stages', [
                'tenant_id' => $tenantId, 'pipeline_id' => $pid, 'name' => $n, 'color' => $c,
                'probability' => $p, 'kind' => $k, 'position' => $i,
            ]);
        }

        $lists = [
            'source'      => [['Website', '#6366f1'], ['Σύσταση', '#10b981'], ['LinkedIn', '#0ea5e9'], ['Google Ads', '#f59e0b'], ['Έκθεση', '#8b5cf6'], ['Cold call', '#64748b']],
            'industry'    => [['Λογισμικό', '#6366f1'], ['Λιανική', '#f97316'], ['Κατασκευές', '#a16207'], ['Υγεία', '#10b981'], ['Τουρισμός', '#0ea5e9'], ['Βιομηχανία', '#64748b'], ['Υπηρεσίες', '#8b5cf6']],
            'lost_reason' => [['Τιμή', '#ef4444'], ['Ανταγωνισμός', '#f97316'], ['Χρονισμός', '#f59e0b'], ['Χωρίς απάντηση', '#64748b'], ['Δεν ταιριάζει', '#94a3b8']],
            'space_type'  => [['Γραφείο', '#257de0'], ['Αίθουσα συσκέψεων', '#f47230'], ['Αποθήκη', '#00b894'], ['Κατάστημα', '#f2a600'], ['Παραγωγή', '#ee7fac'], ['Server room', '#008a17'], ['Κουζίνα', '#6a4ce2'], ['Υποδοχή', '#ec4647']],
        ];
        $lists['region'] = array_map(static fn ($r) => [$r, '#64748b'], \App\Crm\Lists::REGIONS);
        foreach ($lists as $list => $items) {
            foreach ($items as $i => [$label, $color]) {
                db()->insert('crm_lists', ['tenant_id' => $tenantId, 'list' => $list, 'label' => $label, 'color' => $color, 'position' => $i]);
            }
        }

        if ($companyName !== '') {
            self::setSetting('company_name', $companyName, $tenantId);
        }

        db()->insert('crm_automations', [
            'tenant_id'     => $tenantId,
            'name'          => 'Καλωσόρισμα νέου πελάτη',
            'description'   => 'Όταν κερδίζεται μια ευκαιρία, δημιουργείται εργασία onboarding για τον υπεύθυνο.',
            'trigger_event' => 'deal.won',
            'conditions'    => json_encode([]),
            'actions'       => json_encode([
                ['type' => 'create_task', 'subject' => 'Onboarding: {title}', 'days' => 1, 'assign' => 'owner', 'priority' => 'high'],
                ['type' => 'update_contact', 'field' => 'lifecycle', 'value' => 'customer'],
            ], JSON_UNESCAPED_UNICODE),
            'active'        => 1,
            'created_at'    => now(),
        ]);
        db()->insert('crm_automations', [
            'tenant_id'     => $tenantId,
            'name'          => 'Πρώτη επικοινωνία με νέο lead',
            'description'   => 'Κάθε νέα επαφή τύπου lead παίρνει εργασία κλήσης για την επόμενη μέρα.',
            'trigger_event' => 'contact.created',
            'conditions'    => json_encode([['field' => 'lifecycle', 'op' => 'eq', 'value' => 'lead']]),
            'actions'       => json_encode([
                ['type' => 'create_task', 'subject' => 'Κλήση γνωριμίας: {name}', 'days' => 1, 'assign' => 'owner', 'activity_type' => 'call'],
            ], JSON_UNESCAPED_UNICODE),
            'active'        => 1,
            'created_at'    => now(),
        ]);
    }
}
