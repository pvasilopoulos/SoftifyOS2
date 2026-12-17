<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Auth;
use App\Core\Tenant;

/**
 * Menu builder: διαμόρφωση του πλευρικού μενού ανά οργανισμό → ρόλο → χρήστη.
 *
 * Κάθε επίπεδο μπορεί να ορίσει ολόκληρο μενού (το ειδικότερο υπερισχύει): ομάδες με όνομα/εικονίδιο,
 * σειρά στοιχείων, μετονομασία, αλλαγή εικονιδίου, απόκρυψη και δικοί σας σύνδεσμοι (εσωτερικοί ή εξωτερικοί).
 * Ο οργανισμός ή ο ρόλος μπορεί να κλειδώσει το μενού· αλλιώς κάθε χρήστης φτιάχνει το δικό του («Το μενού μου»).
 *
 * Τα δικαιώματα ισχύουν πάντα: ένα στοιχείο εμφανίζεται μόνο αν ο χρήστης έχει πρόσβαση στη σελίδα.
 * Νέες σελίδες της εφαρμογής που δεν υπάρχουν στο αποθηκευμένο μενού μπαίνουν αυτόματα στην ομάδα τους.
 *
 * config: {menu: {groups: [{id, label, icon, items: [{key, label?, icon?} | {type: link, id, label, icon, url, blank}]}], hidden: [key…]},
 *          personal: {…ίδια μορφή…}, lock: bool}
 */
final class MenuBuilder
{
    public const SCOPES = ['tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης'];

    public const ICONS = [
        'home', 'grid', 'trending', 'bar-chart', 'activity', 'users', 'user', 'user-check', 'user-plus', 'building', 'briefcase', 'layers', 'map-pin', 'sparkles',
        'target', 'check-square', 'calendar', 'clock', 'file', 'receipt', 'dollar', 'package', 'tag', 'columns', 'list', 'filter',
        'mail', 'phone', 'call', 'send', 'note', 'flag', 'star', 'pin', 'link', 'external', 'globe', 'webhook', 'zap', 'code',
        'database', 'server', 'monitor', 'shield', 'key', 'lock', 'settings', 'info', 'printer', 'upload', 'download', 'search', 'tabs',
        'folder', 'paperclip', 'image',
    ];

    private const MAX_GROUPS = 20;
    private const MAX_ITEMS = 120;

    private static array $cache = [];

    /**
     * Προεπιλεγμένο μενού: ενότητα => [[href, icon, ετικέτα, δικαίωμα(α)], …] και εικονίδιο ανά ενότητα.
     * Νέες σελίδες της εφαρμογής προστίθενται εδώ· εμφανίζονται αυτόματα και σε προσαρμοσμένα μενού.
     * @return array{0: array, 1: array}
     */
    public static function defaultNav(bool $crm): array
    {
        $nav = [
            'Γενικά' => [
                ['/', 'home', 'Πίνακας ελέγχου', null],
                ...(\App\Core\Tenant::id() ? [['/messages', 'message', 'Μηνύματα', 'org.messages.use']] : []),
                // Microsoft 365 (όταν ο connector είναι ενεργός)
                ...(\App\Integrations\Microsoft::connectorEnabled() ? [
                    ['/m365/mail', 'mail', 'Email', 'm365.mail'],
                    ['/m365/calendar', 'calendar', 'Ημερολόγιο Outlook', 'm365.calendar'],
                ] : []),
            ],
            'CRM' => $crm ? [
                ['/crm', 'trending', 'Επισκόπηση', 'crm.dashboard'],
                ['/crm/contacts', 'users', 'Επαφές', 'crm.contacts.view'],
                ['/crm/deals', 'target', 'Ευκαιρίες', 'crm.deals.view'],
                ['/crm/activities', 'check-square', 'Δραστηριότητες', 'crm.activities.view'],
                ['/crm/calendar', 'calendar', 'Ημερολόγιο', 'crm.activities.view'],
                ['/crm/visits', 'map-pin', 'Επισκέψεις', ['crm.visits', 'crm.activities.view']],
                ['/files', 'folder', 'Αρχεία', 'files.view'],
            ] : [],
            'Πελάτες' => $crm ? [
                ['/crm/companies', 'building', 'Πελάτες', 'crm.companies.view'],
                ['/crm/branches', 'layers', 'Υποκαταστήματα', 'crm.companies.view'],
            ] : [],
            'Παραστατικά' => $crm ? [
                ['/crm/quotes', 'file', 'Προσφορές', 'crm.quotes.view'],
                ['/crm/invoices', 'receipt', 'Τιμολόγια', 'crm.invoices.view'],
            ] : [],
            // Ένα στοιχείο μενού ανά τύπο προϊόντος (η λίστα φιλτράρεται με ?type=)
            'Προϊόντα' => $crm ? [
                ['/crm/products?type=product', 'package', 'Προϊόντα', 'crm.products.view'],
                ['/crm/products?type=service', 'briefcase', 'Υπηρεσίες', 'crm.products.view'],
                ['/crm/products?type=subscription', 'refresh', 'Συνδρομές', 'crm.products.view'],
            ] : [],
            'Αναφορές' => $crm ? [
                ['/crm/reports', 'bar-chart', 'Αναφορές', 'crm.reports.view'],
            ] : [],
            // Υποστήριξη πελατών (tickets)
            'Υποστήριξη' => \App\Core\Tenant::id() ? [
                ['/tickets', 'inbox', 'Tickets', 'tickets.view'],
                ['/tickets/reports', 'bar-chart', 'Αναφορές tickets', 'tickets.reports'],
                ['/contracts', 'file', 'Συμβόλαια', 'tickets.contracts'],
                ['/equipment', 'package', 'Εξοπλισμός', 'tickets.view'],
                ['/kb', 'book', 'Γνωσιακή βάση', 'tickets.view'],
            ] : [],
            // Μαζικές εργασίες στο παρασκήνιο
            'Εργασίες' => $crm && \App\Integrations\Registry::available() ? [
                ...(\App\Core\Modules::enabled('registry') ? [['/crm/registry/bulk', 'refresh', 'Ενημέρωση ΑΑΔΕ / ΓΕΜΗ', 'crm.companies.edit']] : []),
            ] : [],
            // Οι ρυθμίσεις οργανισμού / CRM / τιμολόγησης ανοίγουν από το κέντρο ρυθμίσεων (/settings) — βλ. settingsPages()
            'Σύστημα' => [
                ['/tenants', 'globe', 'Οργανισμοί', 'tenants.view'],
                ['/users', 'user', 'Χρήστες', 'users.view'],
                ['/roles', 'shield', 'Ρόλοι', 'roles.view'],
                ['/permissions', 'key', 'Δικαιώματα', 'permissions.view'],
                ['/audit', 'activity', 'Καταγραφή ενεργειών', 'audit.view'],
                ['/settings', 'settings', 'Ρυθμίσεις', null],
            ],
        ];
        $navGroupIcons = ['Γενικά' => 'home', 'CRM' => 'trending', 'Πελάτες' => 'building', 'Παραστατικά' => 'receipt', 'Προϊόντα' => 'package', 'Αναφορές' => 'bar-chart', 'Υποστήριξη' => 'inbox', 'Εργασίες' => 'zap', 'Οργανισμός' => 'briefcase', 'Σύστημα' => 'settings'];
        return [$nav, $navGroupIcons];
    }

    /**
     * Σελίδες ρυθμίσεων που δεν είναι στο πλαϊνό μενού: ανοίγουν από το /settings και βρίσκονται στο command palette.
     * @return list<array{0: string, 1: string, 2: string, 3: mixed}>
     */
    public static function settingsPages(bool $crm): array
    {
        return array_merge($crm ? [
            ['/organization', 'briefcase', 'Στοιχεία & μέλη', ['org.settings', 'org.members']],
            ['/crm/settings', 'layers', 'Παραμετροποίηση CRM', 'crm.customize'],
            ['/crm/list-views', 'columns', 'Ευρετήρια & φίλτρα', 'crm.customize'],
            ['/crm/search-settings', 'search', 'Αναζήτηση πελάτη', 'crm.customize'],
            ['/crm/navigation', 'external', 'Πλοήγηση & καρτέλες', 'crm.customize'],
            ['/crm/menu', 'menu', 'Μενού εφαρμογής', 'org.menu'],
            ['/crm/billing/settings', 'receipt', 'Ρυθμίσεις τιμολόγησης', 'crm.billing.customize'],
            ['/crm/automations', 'zap', 'Αυτοματισμοί', 'crm.automations.manage'],
            ['/crm/webhooks', 'webhook', 'Webhooks & API', 'crm.webhooks.manage'],
            ['/settings/tickets', 'inbox', 'Ρυθμίσεις tickets', 'tickets.settings'],
        ] : [], [
            ['/settings/microsoft', 'key', 'Microsoft 365 (σύνδεση & connector)', 'settings.view'],
            ['/settings/ai', 'sparkles', 'SoftiAI', 'settings.view'],
            ['/m365', 'link', 'Ο λογαριασμός μου Microsoft', ['m365.connect', 'm365.mail', 'm365.calendar']],
        ]);
    }

    // ------------------------------------------------------------------ αποθήκευση

    /** Έκδοση της δομής του προεπιλεγμένου μενού· τα αποθηκευμένα μενού παλαιότερης έκδοσης αναβαθμίζονται στο upgradeMenu() */
    public const LAYOUT = 3;

    /** Τα στοιχεία ανά τύπο προϊόντος που αντικατέστησαν το ενιαίο «/crm/products» */
    private const PRODUCT_KEYS = ['/crm/products?type=product', '/crm/products?type=service', '/crm/products?type=subscription'];

    /**
     * Φέρνει ένα αποθηκευμένο μενού στη δομή LAYOUT 3: Πελάτες / Υποκαταστήματα, Προσφορές / Τιμολόγια, Προϊόντα και Αναφορές
     * σε δικές τους ομάδες (μόνο όσα βρίσκονται ακόμη στην ομάδα «CRM»), προϊόντα ανά τύπο, «Πλατφόρμα» μέσα στο «Σύστημα».
     */
    public static function upgradeMenu(array $m): array
    {
        if ((int) ($m['v'] ?? 1) >= self::LAYOUT || !is_array($m['groups'] ?? null)) {
            return $m;
        }
        $groups = array_values(array_filter($m['groups'], 'is_array'));
        $find = static function (string $label) use (&$groups): ?int {
            foreach ($groups as $i => $g) {
                if (($g['label'] ?? '') === $label) {
                    return $i;
                }
            }
            return null;
        };
        $crm = $find('CRM');
        if ($crm !== null) {
            $new = [];
            foreach (['Πελάτες' => ['building', ['/crm/companies', '/crm/branches']], 'Παραστατικά' => ['receipt', ['/crm/quotes', '/crm/invoices']], 'Προϊόντα' => ['package', ['/crm/products']], 'Αναφορές' => ['bar-chart', ['/crm/reports']]] as $label => [$icon, $keys]) {
                $taken = [];
                $groups[$crm]['items'] = array_values(array_filter((array) ($groups[$crm]['items'] ?? []), static function ($it) use ($keys, &$taken) {
                    if (is_array($it) && in_array($it['key'] ?? null, $keys, true)) {
                        $taken[] = $it;
                        return false;
                    }
                    return true;
                }));
                if ($taken && $find($label) === null) {
                    $new[] = ['id' => substr(md5($label), 0, 8), 'label' => $label, 'icon' => $icon, 'items' => $taken];
                } elseif ($taken) {
                    $groups[$find($label)]['items'] = array_merge($taken, (array) $groups[$find($label)]['items']);
                }
            }
            array_splice($groups, $crm + 1, 0, $new);
        }
        // Το ενιαίο «Προϊόντα» γίνεται ένα στοιχείο ανά τύπο, στη θέση του
        foreach ($groups as $i => $g) {
            $items = [];
            foreach ((array) ($g['items'] ?? []) as $it) {
                if (is_array($it) && ($it['key'] ?? null) === '/crm/products') {
                    foreach (self::PRODUCT_KEYS as $k) {
                        $items[] = ['key' => $k];
                    }
                } else {
                    $items[] = $it;
                }
            }
            $groups[$i]['items'] = $items;
        }
        $platform = $find('Πλατφόρμα');
        $system = $find('Σύστημα');
        if ($platform !== null && $system !== null) {
            $groups[$system]['items'] = array_merge((array) $groups[$platform]['items'], (array) $groups[$system]['items']);
            unset($groups[$platform]);
        } elseif ($platform !== null) {
            $groups[$platform]['label'] = 'Σύστημα';
        }
        $hidden = [];
        foreach ((array) ($m['hidden'] ?? []) as $k) {
            array_push($hidden, ...($k === '/crm/products' ? self::PRODUCT_KEYS : [$k]));
        }
        $m['groups'] = array_values($groups);
        $m['hidden'] = $hidden;
        $m['v'] = self::LAYOUT;
        return $m;
    }

    public static function layer(string $scope, int $scopeId, ?int $tenantId = null): ?array
    {
        $tenantId ??= (int) Tenant::id();
        if (!$tenantId) {
            return null;
        }
        $raw = db()->value(
            'SELECT config FROM crm_nav_menus WHERE tenant_id = ? AND scope = ? AND scope_id = ?',
            [$tenantId, $scope, $scope === 'tenant' ? 0 : $scopeId]
        );
        $cfg = $raw ? json_decode((string) $raw, true) : null;
        if (!is_array($cfg)) {
            return null;
        }
        foreach (['menu', 'personal'] as $k) {
            if (isset($cfg[$k]) && is_array($cfg[$k])) {
                $cfg[$k] = self::upgradeMenu($cfg[$k]);
            }
        }
        return $cfg;
    }

    public static function save(string $scope, int $scopeId, array $config): void
    {
        $config = self::clean($config);
        if (!$config) {
            self::delete($scope, $scopeId);
            return;
        }
        db()->query(
            'INSERT INTO crm_nav_menus (tenant_id, scope, scope_id, config, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE config = VALUES(config), updated_by = VALUES(updated_by), updated_at = NOW()',
            [(int) Tenant::id(), $scope, $scope === 'tenant' ? 0 : $scopeId, json_encode($config, JSON_UNESCAPED_UNICODE), Auth::id()]
        );
        self::$cache = [];
    }

    public static function delete(string $scope, int $scopeId): void
    {
        db()->query('DELETE FROM crm_nav_menus WHERE tenant_id = ? AND scope = ? AND scope_id = ?', [(int) Tenant::id(), $scope, $scope === 'tenant' ? 0 : $scopeId]);
        self::$cache = [];
    }

    /** Ποια επίπεδα έχουν δικό τους μενού (για την οθόνη ρυθμίσεων) */
    public static function overrides(): array
    {
        return db()->all(
            "SELECT m.scope, m.scope_id, m.updated_at, m.config, r.label AS role_label, u.name AS user_name, ub.name AS updated_by_name
             FROM crm_nav_menus m
             LEFT JOIN roles r ON m.scope = 'role' AND r.id = m.scope_id
             LEFT JOIN users u ON m.scope = 'user' AND u.id = m.scope_id
             LEFT JOIN users ub ON ub.id = m.updated_by
             WHERE m.tenant_id = ? ORDER BY FIELD(m.scope, 'tenant', 'role', 'user'), r.label, u.name",
            [(int) Tenant::id()]
        );
    }

    /** Κρατά μόνο έγκυρη δομή */
    public static function clean(array $in): array
    {
        $out = [];
        foreach (['menu', 'personal'] as $k) {
            if (isset($in[$k]) && is_array($in[$k]) && ($m = self::cleanMenu($in[$k]))) {
                $out[$k] = $m;
            }
        }
        if (!empty($in['lock'])) {
            $out['lock'] = true;
        }
        return $out;
    }

    public static function cleanMenu(array $m): ?array
    {
        $str = static fn ($v, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $max);
        $ico = static fn ($v) => in_array((string) $v, self::ICONS, true) ? (string) $v : null;
        $groups = [];
        $count = 0;
        $seen = [];
        foreach (array_slice((array) ($m['groups'] ?? []), 0, self::MAX_GROUPS) as $g) {
            if (!is_array($g)) {
                continue;
            }
            $items = [];
            foreach ((array) ($g['items'] ?? []) as $it) {
                if (!is_array($it) || $count >= self::MAX_ITEMS) {
                    continue;
                }
                if (($it['type'] ?? '') === 'link') {
                    $url = self::safeUrl((string) ($it['url'] ?? ''));
                    $label = $str($it['label'] ?? '', 60);
                    if (!$url || $label === '') {
                        continue;
                    }
                    $items[] = array_filter([
                        'type' => 'link', 'id' => preg_replace('/[^a-z0-9]/', '', (string) ($it['id'] ?? '')) ?: bin2hex(random_bytes(4)),
                        'label' => $label, 'icon' => $ico($it['icon'] ?? '') ?? 'link', 'url' => $url, 'blank' => !empty($it['blank']),
                    ], static fn ($v) => $v !== false);
                } else {
                    $key = (string) ($it['key'] ?? '');
                    if (!self::validKey($key) || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $items[] = array_filter(['key' => $key, 'label' => $str($it['label'] ?? '', 60), 'icon' => $ico($it['icon'] ?? '')], static fn ($v) => $v !== '' && $v !== null);
                }
                $count++;
            }
            $groups[] = [
                'id'    => preg_replace('/[^a-z0-9]/', '', (string) ($g['id'] ?? '')) ?: bin2hex(random_bytes(4)),
                'label' => $str($g['label'] ?? '', 40) ?: 'Ομάδα',
                'icon'  => $ico($g['icon'] ?? '') ?? 'grid',
                'items' => $items,
            ];
        }
        $hidden = array_values(array_unique(array_filter(array_map('strval', (array) ($m['hidden'] ?? [])), static fn ($k) => self::validKey($k))));
        return $groups || $hidden ? ['groups' => $groups, 'hidden' => $hidden, 'v' => self::LAYOUT] : null;
    }

    /** Κλειδί σελίδας της εφαρμογής: διαδρομή, προαιρετικά με ένα φίλτρο (π.χ. /crm/products?type=service) */
    private static function validKey(string $k): bool
    {
        return (bool) preg_match('#^/[a-z0-9/_-]*(\?[a-z0-9_]+=[a-z0-9_-]+)?$#', $k);
    }

    /** Εσωτερική διαδρομή (/…) ή http(s) URL — τίποτε άλλο (π.χ. javascript:) */
    public static function safeUrl(string $u): ?string
    {
        $u = trim($u);
        if ($u === '' || mb_strlen($u) > 500 || preg_match('/[\s<>"\']/', $u)) {
            return null;
        }
        if (str_starts_with($u, '/') && !str_starts_with($u, '//')) {
            return $u;
        }
        return preg_match('#^https?://[^/\s]+#i', $u) ? $u : null;
    }

    // ------------------------------------------------------------------ εφαρμογή

    /**
     * Ποιο μενού ισχύει για τον χρήστη.
     * @param bool $withUser false = χωρίς το επίπεδο χρήστη (τι κληρονομεί)
     * @return array{menu: ?array, source: string, locked: bool, lockSource: ?string}
     */
    public static function resolve(?int $userId = null, bool $withUser = true, ?int $roleId = null): array
    {
        $tid = (int) Tenant::id();
        $userId ??= (int) Auth::id();
        if ($roleId === null) {
            $roleId = $tid && $userId ? (int) (Tenant::memberRoleId($userId, $tid) ?? 0) : 0;
        }
        $key = "{$tid}:{$userId}:" . (int) $withUser . ":{$roleId}";
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $out = ['menu' => null, 'source' => 'default', 'locked' => false, 'lockSource' => null];
        if (!$tid) {
            return self::$cache[$key] = $out;
        }
        $layers = [
            'tenant' => self::layer('tenant', 0),
            'role'   => $roleId > 0 ? self::layer('role', $roleId) : null,
            'user'   => $withUser && $userId ? self::layer('user', $userId) : null,
        ];
        foreach ($layers as $scope => $l) {
            if (!$l) {
                continue;
            }
            $l = self::clean($l);
            if (!empty($l['menu'])) {
                $out['menu'] = $l['menu'];
                $out['source'] = $scope;
            }
            if ($scope !== 'user' && !empty($l['lock'])) {
                $out['locked'] = true;
                $out['lockSource'] = $scope;
            }
            if ($scope === 'user' && !$out['locked'] && !empty($l['personal'])) {
                $out['menu'] = $l['personal'];
                $out['source'] = 'mine';
            }
        }
        return self::$cache[$key] = $out;
    }

    /**
     * Εφαρμόζει ένα μενού στο προεπιλεγμένο μενού της εφαρμογής.
     * @param array $nav    ενότητα => [[href, icon, label, perm], …] (όλα τα στοιχεία, χωρίς έλεγχο δικαιωμάτων)
     * @param array $icons  ενότητα => εικονίδιο
     * @return list<array{id: string, label: string, icon: string, items: list<array{href: string, icon: string, label: string, perm: mixed, blank: bool, custom: bool, default: string}>}>
     */
    public static function apply(array $nav, array $icons, ?array $menu): array
    {
        $catalog = [];
        foreach ($nav as $section => $items) {
            foreach ($items as [$href, $ic, $label, $perm]) {
                $catalog[$href] = ['href' => $href, 'icon' => $ic, 'label' => $label, 'perm' => $perm, 'blank' => false, 'custom' => false, 'default' => $label, 'section' => $section];
            }
        }
        // Σελίδες ρυθμίσεων: εκτός μενού από προεπιλογή, μπαίνουν μόνο αν τις προσθέσει κάποιος στο builder
        foreach (self::settingsPages(Tenant::id() !== null) as [$href, $ic, $label, $perm]) {
            $catalog[$href] ??= ['href' => $href, 'icon' => $ic, 'label' => $label, 'perm' => $perm, 'blank' => false, 'custom' => false, 'default' => $label, 'section' => 'Ρυθμίσεις', 'extra' => true];
        }
        $defaultGroups = static function () use ($nav, $icons, $catalog): array {
            $out = [];
            foreach ($nav as $section => $items) {
                $out[] = ['id' => substr(md5($section), 0, 8), 'label' => $section, 'icon' => $icons[$section] ?? 'grid',
                    'items' => array_map(static fn ($i) => $catalog[$i[0]], $items)];
            }
            return $out;
        };
        if (!$menu) {
            return $defaultGroups();
        }
        $used = array_fill_keys($menu['hidden'] ?? [], true);
        $groups = [];
        foreach ($menu['groups'] ?? [] as $g) {
            $items = [];
            foreach ($g['items'] as $it) {
                if (($it['type'] ?? '') === 'link') {
                    $items[] = ['href' => $it['url'], 'icon' => $it['icon'] ?? 'link', 'label' => $it['label'], 'perm' => null,
                        'blank' => !empty($it['blank']), 'custom' => true, 'default' => $it['label'], 'id' => $it['id']];
                    continue;
                }
                $c = $catalog[$it['key']] ?? null;
                if (!$c || isset($used[$it['key']])) {
                    continue; // σελίδα που δεν υπάρχει πια ή διπλή
                }
                $used[$it['key']] = true;
                $items[] = ['label' => ($it['label'] ?? '') !== '' ? $it['label'] : $c['label'], 'icon' => $it['icon'] ?? $c['icon']] + $c;
            }
            $groups[] = ['id' => $g['id'], 'label' => $g['label'], 'icon' => $g['icon'], 'items' => $items];
        }
        // Σελίδες που δεν τοποθετήθηκαν (π.χ. νέες στην εφαρμογή): στην ομάδα με το ίδιο όνομα ή σε νέα ομάδα
        foreach ($catalog as $href => $c) {
            if (isset($used[$href]) || !empty($c['extra'])) {
                continue;
            }
            $idx = null;
            foreach ($groups as $i => $g) {
                if ($g['label'] === $c['section']) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === null) {
                $groups[] = ['id' => substr(md5($c['section']), 0, 8), 'label' => $c['section'], 'icon' => $icons[$c['section']] ?? 'grid', 'items' => []];
                $idx = array_key_last($groups);
            }
            $groups[$idx]['items'][] = $c;
        }
        return $groups;
    }

    /** Το μενού (δομή builder) από ένα εφαρμοσμένο μενού — για να ξεκινά ο builder από ό,τι ισχύει */
    public static function toConfig(array $applied, array $hidden = []): array
    {
        return [
            'groups' => array_map(static fn ($g) => [
                'id' => $g['id'], 'label' => $g['label'], 'icon' => $g['icon'],
                'items' => array_map(static fn ($i) => $i['custom']
                    ? ['type' => 'link', 'id' => $i['id'] ?? bin2hex(random_bytes(4)), 'label' => $i['label'], 'icon' => $i['icon'], 'url' => $i['href'], 'blank' => $i['blank']]
                    : array_filter(['key' => $i['href'], 'label' => $i['label'] !== $i['default'] ? $i['label'] : '', 'icon' => $i['icon']]),
                    $g['items']),
            ], $applied),
            'hidden' => array_values($hidden),
        ];
    }

    public static function scopeLabel(string $scope): string
    {
        return ['default' => 'Προεπιλογή εφαρμογής', 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης', 'mine' => 'Δικό μου μενού'][$scope] ?? $scope;
    }
}
