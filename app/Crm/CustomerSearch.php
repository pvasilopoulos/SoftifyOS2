<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Προηγμένη αναζήτηση πελάτη σε τρία επίπεδα: πελάτες, υποκαταστήματα, χώροι (και προαιρετικά επαφές).
 *
 * - Χωρίς τόνους / κεφαλαία: η collation utf8mb4_unicode_ci θεωρεί ίδια τα «Αθήνα», «ΑΘΗΝΑ», «αθηνα».
 * - Greeklish: λέξη με λατινικούς χαρακτήρες ψάχνεται και μεταγραμμένη στα ελληνικά («asteras» → «αστερας»).
 * - Πολλές λέξεις: κάθε λέξη πρέπει να ταιριάζει κάπου στην εγγραφή ή στους «γονείς» της («αστερας πατρα»).
 * - Αριθμοί: 9 ψηφία → ακριβής ΑΦΜ πρώτα· τηλέφωνα χωρίς κενά / παύλες.
 * - Κατάταξη: ακριβές ταίριασμα → αρχίζει με → περιέχει.
 *
 * Ρυθμίσεις ανά οργανισμό (tenant_settings.customer_search, JSON) — βλ. DEFAULTS και τη σελίδα /crm/search-settings.
 */
final class CustomerSearch
{
    public const LEVELS = [
        'company' => 'Πελάτες',
        'branch'  => 'Υποκαταστήματα',
        'space'   => 'Χώροι',
        'contact' => 'Επαφές',
    ];

    /** Πεδία αναζήτησης ανά επίπεδο: κλειδί => [ετικέτα, στήλη SQL, είδος] */
    public const FIELDS = [
        'company' => [
            'name'        => ['Επωνυμία', 'co.name', 'text'],
            'trade_name'  => ['Διακριτικός τίτλος', 'co.trade_name', 'text'],
            'vat_number'  => ['ΑΦΜ', 'co.vat_number', 'code'],
            'email'       => ['Email', 'co.email', 'text'],
            'phone'       => ['Τηλέφωνο', 'co.phone', 'phone'],
            'mobile'      => ['Κινητό', 'co.mobile', 'phone'],
            'city'        => ['Πόλη', 'co.city', 'text'],
            'address'     => ['Διεύθυνση', 'co.address', 'text'],
            'postal_code' => ['ΤΚ', 'co.postal_code', 'code'],
            'tax_office'  => ['ΔΟΥ', 'co.tax_office', 'text'],
            'website'     => ['Website', 'co.website', 'text'],
        ],
        'branch' => [
            'name'        => ['Ονομασία', 'b.name', 'text'],
            'trade_name'  => ['Διακριτικός τίτλος', 'b.trade_name', 'text'],
            'code'        => ['Κωδικός', 'b.code', 'code'],
            'address'     => ['Διεύθυνση', 'b.address', 'text'],
            'city'        => ['Πόλη', 'b.city', 'text'],
            'region'      => ['Περιοχή / Νομός', 'b.region', 'text'],
            'postal_code' => ['ΤΚ', 'b.postal_code', 'code'],
            'phone'       => ['Τηλέφωνο', 'b.phone', 'phone'],
            'email'       => ['Email', 'b.email', 'text'],
        ],
        'space' => [
            'name'       => ['Ονομασία', 's.name', 'text'],
            'trade_name' => ['Διακριτικός τίτλος', 's.trade_name', 'text'],
            'code'       => ['Κωδικός', 's.code', 'code'],
            'floor'      => ['Όροφος', 's.floor', 'text'],
            'type'       => ['Τύπος χώρου', 'st.label', 'text'],
        ],
        'contact' => [
            'name'  => ['Ονοματεπώνυμο', "CONCAT_WS(' ', c.first_name, c.last_name)", 'text'],
            'email' => ['Email', 'c.email', 'text'],
            'phone' => ['Τηλέφωνο', 'c.phone', 'phone'],
            'mobile' => ['Κινητό', 'c.mobile', 'phone'],
        ],
    ];

    /** Τι εμφανίζεται κάτω από το όνομα κάθε αποτελέσματος */
    public const SUBTITLES = [
        'company' => ['trade_name' => 'Διακριτικός τίτλος', 'city' => 'Πόλη', 'vat_number' => 'ΑΦΜ', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό', 'email' => 'Email', 'owner' => 'Υπεύθυνος', 'industry' => 'Κλάδος'],
        'branch'  => ['trade_name' => 'Διακριτικός τίτλος', 'code' => 'Κωδικός', 'address' => 'Διεύθυνση', 'city' => 'Πόλη', 'phone' => 'Τηλέφωνο'],
        'space'   => ['trade_name' => 'Διακριτικός τίτλος', 'code' => 'Κωδικός', 'type' => 'Τύπος', 'floor' => 'Όροφος', 'area' => 'Εμβαδόν'],
        'contact' => ['email' => 'Email', 'phone' => 'Τηλέφωνο', 'job_title' => 'Θέση'],
    ];

    public const DEFAULTS = [
        'levels'     => ['company' => true, 'branch' => true, 'space' => true, 'contact' => false],
        'order'      => ['company', 'branch', 'space', 'contact'],
        'fields'     => [
            'company' => ['name', 'trade_name', 'vat_number', 'email', 'phone', 'mobile', 'city'],
            'branch'  => ['name', 'trade_name', 'code', 'address', 'city'],
            'space'   => ['name', 'trade_name', 'code'],
            'contact' => ['name', 'email', 'phone'],
        ],
        'subtitle'   => [
            'company' => ['trade_name', 'city', 'vat_number'],
            'branch'  => ['trade_name', 'address', 'city'],
            'space'   => ['trade_name', 'type', 'floor'],
            'contact' => ['email'],
        ],
        'match'      => 'contains',   // contains | starts
        'parents'    => true,         // υποκατάστημα / χώρος βρίσκεται και με το όνομα του πελάτη
        'greeklish'  => true,
        'active'     => true,         // μόνο ενεργά υποκαταστήματα / χώροι
        'mine'       => false,        // μόνο πελάτες όπου είμαι υπεύθυνος
        'per_group'  => 6,
        'min_chars'  => 2,
        'create'     => true,         // «Νέος πελάτης» στο τέλος
    ];

    // ------------------------------------------------------------------ ρυθμίσεις

    public static function config(?int $tenantId = null): array
    {
        $saved = json_decode((string) Tenant::setting('customer_search', '', $tenantId), true);
        return self::normalize(is_array($saved) ? $saved : []);
    }

    /** Καθαρίζει / συμπληρώνει ρυθμίσεις (από βάση ή φόρμα) */
    public static function normalize(array $in): array
    {
        $d = self::DEFAULTS;
        $out = $d;
        foreach (self::LEVELS as $lv => $_) {
            $out['levels'][$lv] = (bool) ($in['levels'][$lv] ?? $d['levels'][$lv]);
            $fields = isset($in['fields'][$lv]) && is_array($in['fields'][$lv]) ? $in['fields'][$lv] : $d['fields'][$lv];
            $out['fields'][$lv] = array_values(array_intersect($fields, array_keys(self::fieldOptions($lv))));
            if (!$out['fields'][$lv]) {
                $out['fields'][$lv] = ['name'];
            }
            $sub = isset($in['subtitle'][$lv]) && is_array($in['subtitle'][$lv]) ? $in['subtitle'][$lv] : $d['subtitle'][$lv];
            $out['subtitle'][$lv] = array_values(array_slice(array_intersect($sub, array_keys(self::SUBTITLES[$lv])), 0, 4));
        }
        $order = isset($in['order']) && is_array($in['order']) ? array_values(array_intersect($in['order'], array_keys(self::LEVELS))) : [];
        $out['order'] = array_values(array_unique([...$order, ...$d['order']]));
        $out['match'] = in_array($in['match'] ?? '', ['contains', 'starts'], true) ? $in['match'] : $d['match'];
        foreach (['parents', 'greeklish', 'active', 'mine', 'create'] as $flag) {
            $out[$flag] = (bool) ($in[$flag] ?? $d[$flag]);
        }
        $out['per_group'] = max(1, min(20, (int) ($in['per_group'] ?? $d['per_group'])));
        $out['min_chars'] = max(1, min(5, (int) ($in['min_chars'] ?? $d['min_chars'])));
        return $out;
    }

    /** Επιλογές πεδίων ενός επιπέδου, μαζί με τα δικά σας πεδία κειμένου (cf_*) */
    public static function fieldOptions(string $level): array
    {
        $out = array_map(static fn ($f) => $f[0], self::FIELDS[$level]);
        foreach (CustomFields::fields($level) as $f) {
            if (in_array($f['type'], ['text', 'textarea', 'email', 'phone', 'url', 'number', 'select'], true)) {
                $out['cf_' . $f['field_key']] = $f['label'] . ' (δικό σας πεδίο)';
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ αναζήτηση

    /**
     * @param callable(string): array{0: string, 1: array} $scope  ορατότητα πελατών (Scope::sql για co.owner_id)
     * @return list<array{level: string, label: string, items: list<array>}>
     */
    public static function search(int $tid, string $q, callable $scope, ?int $uid = null, ?array $cfg = null): array
    {
        $cfg ??= self::config($tid);
        $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
        if (mb_strlen($q) < $cfg['min_chars']) {
            return [];
        }
        $terms = array_slice(array_values(array_filter(explode(' ', $q), static fn ($t) => $t !== '')), 0, 6);
        $groups = [];
        foreach ($cfg['order'] as $level) {
            if (empty($cfg['levels'][$level])) {
                continue;
            }
            if ($level === 'contact' && !can('crm.contacts.view')) {
                continue;
            }
            $items = self::searchLevel($level, $tid, $q, $terms, $cfg, $scope, $uid);
            if ($items) {
                $groups[] = ['level' => $level, 'label' => self::LEVELS[$level], 'items' => $items];
            }
        }
        return $groups;
    }

    private static function searchLevel(string $level, int $tid, string $q, array $terms, array $cfg, callable $scope, ?int $uid): array
    {
        [$from, $nameCol, $tradeCol, $select, $parentCols] = match ($level) {
            'company' => [
                'crm_companies co LEFT JOIN crm_lists ind ON ind.id = co.industry_id LEFT JOIN users ou ON ou.id = co.owner_id',
                'co.name', 'co.trade_name',
                "co.id AS company_id, co.name AS company, co.trade_name, co.city, co.vat_number, co.phone, co.mobile, co.email, ou.name AS owner, ind.label AS industry",
                [],
            ],
            'branch' => [
                'crm_branches b JOIN crm_companies co ON co.id = b.company_id AND co.deleted_at IS NULL',
                'b.name', 'b.trade_name',
                'b.id AS branch_id, b.name AS branch, b.trade_name, b.code, b.address, b.city, b.phone, co.id AS company_id, co.name AS company',
                ['co.name', 'co.trade_name'],
            ],
            'space' => [
                'crm_spaces s JOIN crm_branches b ON b.id = s.branch_id AND b.deleted_at IS NULL
                 JOIN crm_companies co ON co.id = b.company_id AND co.deleted_at IS NULL
                 LEFT JOIN crm_lists st ON st.id = s.type_id',
                's.name', 's.trade_name',
                's.id AS space_id, s.name AS space, s.trade_name, s.code, s.floor, s.area_m2, st.label AS type,
                 b.id AS branch_id, b.name AS branch, co.id AS company_id, co.name AS company',
                ['b.name', 'b.trade_name', 'co.name', 'co.trade_name'],
            ],
            'contact' => [
                'crm_contacts c LEFT JOIN crm_companies co ON co.id = c.company_id AND co.deleted_at IS NULL',
                "CONCAT_WS(' ', c.first_name, c.last_name)", null,
                "c.id AS contact_id, CONCAT_WS(' ', c.first_name, c.last_name) AS contact, c.email, c.phone, c.job_title, co.id AS company_id, co.name AS company",
                ['co.name'],
            ],
        };
        $alias = ['company' => 'co', 'branch' => 'b', 'space' => 's', 'contact' => 'c'][$level];

        $where = ["{$alias}.tenant_id = ?", "{$alias}.deleted_at IS NULL"];
        $params = [$tid];
        // Ορατότητα: ό,τι ισχύει για τον πελάτη (στις επαφές: υπεύθυνος της επαφής)
        [$s, $p] = $scope($level === 'contact' ? 'c.owner_id' : 'co.owner_id');
        $where[] = $s;
        array_push($params, ...$p);
        if ($cfg['mine'] && $uid && $level !== 'contact') {
            $where[] = 'co.owner_id = ?';
            $params[] = $uid;
        }
        if ($level === 'contact') {
            $where[] = 'co.id IS NOT NULL';
        }
        if ($cfg['active'] && $level === 'branch') {
            $where[] = 'b.active = 1';
        }
        if ($cfg['active'] && $level === 'space') {
            $where[] = 's.active = 1 AND b.active = 1';
        }

        // Στήλες αναζήτησης
        $cols = [];
        foreach ($cfg['fields'][$level] as $key) {
            if (str_starts_with($key, 'cf_')) {
                $fid = self::cfId($level, substr($key, 3));
                if ($fid) {
                    $cols[] = ["(SELECT cv.value FROM crm_custom_values cv WHERE cv.field_id = {$fid} AND cv.entity_id = {$alias}.id)", 'text'];
                }
                continue;
            }
            if (isset(self::FIELDS[$level][$key])) {
                $cols[] = [self::FIELDS[$level][$key][1], self::FIELDS[$level][$key][2]];
            }
        }
        if ($cfg['parents']) {
            foreach ($parentCols as $pc) {
                $cols[] = [$pc, 'text'];
            }
        }

        // Κάθε λέξη πρέπει να ταιριάζει σε μία τουλάχιστον στήλη
        foreach ($terms as $i => $term) {
            $or = [];
            // «Αρχίζει με» για την πρώτη λέξη, «περιέχει» για τις υπόλοιπες (αλλιώς το «αστερας πατρα» δεν θα έβρισκε τίποτα)
            $starts = $cfg['match'] === 'starts' && $i === 0;
            foreach (self::variants($term, $cfg['greeklish']) as $variant) {
                $like = ($starts ? '' : '%') . addcslashes($variant, '%_\\') . '%';
                $digits = preg_replace('/\D/', '', $variant);
                foreach ($cols as [$col, $kind]) {
                    if ($kind === 'phone') {
                        if (strlen($digits) >= 3) {
                            $or[] = "REPLACE(REPLACE(REPLACE(REPLACE({$col}, ' ', ''), '-', ''), '.', ''), '+', '') LIKE ?";
                            $params[] = ($starts ? '' : '%') . $digits . '%';
                        }
                        continue;
                    }
                    if ($kind === 'code') {
                        $or[] = "REPLACE({$col}, ' ', '') LIKE ?";
                        $params[] = ($starts ? '' : '%') . addcslashes(str_replace(' ', '', $variant), '%_\\') . '%';
                        continue;
                    }
                    $or[] = "{$col} LIKE ?";
                    $params[] = $like;
                }
            }
            if (!$or) {
                return [];
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }

        // Κατάταξη: ακριβές → αρχίζει με → περιέχει (στο όνομα / διακριτικό τίτλο / ΑΦΜ)
        $rankCols = array_filter([$nameCol, $tradeCol, $level === 'company' ? 'co.vat_number' : null, $level === 'branch' || $level === 'space' ? "{$alias}.code" : null]);
        $exact = implode(' OR ', array_map(static fn ($c) => "{$c} = ?", $rankCols));
        $prefix = implode(' OR ', array_map(static fn ($c) => "{$c} LIKE ?", $rankCols));
        // … και όσα ταιριάζουν στο δικό τους όνομα / διακριτικό τίτλο πριν από όσα ταιριάζουν μόνο μέσω του πελάτη
        $ownCols = array_values(array_filter([$nameCol, $tradeCol]));
        $own = implode(' OR ', array_map(static fn ($c) => "{$c} LIKE ?", $ownCols));
        $order = "CASE WHEN {$exact} THEN 0 WHEN {$prefix} THEN 1 WHEN {$own} THEN 2 ELSE 3 END";
        $orderParams = [
            ...array_fill(0, count($rankCols), $q),
            ...array_fill(0, count($rankCols), addcslashes($q, '%_\\') . '%'),
            ...array_fill(0, count($ownCols), '%' . addcslashes($terms[0], '%_\\') . '%'),
        ];

        $rows = db()->all(
            "SELECT {$select}, {$order} AS _rank FROM {$from} WHERE " . implode(' AND ', $where)
            . " ORDER BY _rank, {$nameCol} LIMIT " . (int) $cfg['per_group'],
            [...$orderParams, ...$params]
        );
        return array_map(static fn ($r) => self::item($level, $r, $cfg), $rows);
    }

    /** Παραλλαγές λέξης: η ίδια + Greeklish → ελληνικά */
    public static function variants(string $term, bool $greeklish): array
    {
        $out = [$term];
        if ($greeklish && preg_match('/[a-z]/i', $term) && !preg_match('/^[\d\W]+$/u', $term)) {
            // Τα «i» / «o» / «e» της Greeklish αντιστοιχούν σε πολλά ελληνικά: ι/η/υ, ο/ω, ε/αι (έως 12 παραλλαγές)
            $alts = ['ι' => ['ι', 'η', 'υ'], 'ο' => ['ο', 'ω'], 'ε' => ['ε', 'αι']];
            $forms = [''];
            $chars = preg_split('//u', self::toGreek($term), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($chars as $ch) {
                $opts = $alts[$ch] ?? [$ch];
                $next = [];
                foreach ($forms as $f) {
                    foreach ($opts as $o) {
                        $next[] = $f . $o;
                    }
                }
                $forms = count($next) <= 12 ? $next : array_map(static fn ($f) => $f . $opts[0], $forms);
            }
            foreach ($forms as $f) {
                if ($f !== $term) {
                    $out[] = $f;
                }
            }
        }
        return array_values(array_unique($out));
    }

    /** Απλή μεταγραφή Greeklish → ελληνικά (πεζά, χωρίς τόνους· η collation αγνοεί τόνους/κεφαλαία) */
    public static function toGreek(string $s): string
    {
        $s = mb_strtolower($s);
        $pairs = [
            'th' => 'θ', 'ch' => 'χ', 'ps' => 'ψ', 'ks' => 'ξ', 'mp' => 'μπ', 'nt' => 'ντ', 'gk' => 'γκ', 'ou' => 'ου',
            'a' => 'α', 'b' => 'β', 'c' => 'κ', 'd' => 'δ', 'e' => 'ε', 'f' => 'φ', 'g' => 'γ', 'h' => 'η', 'i' => 'ι',
            'j' => 'τζ', 'k' => 'κ', 'l' => 'λ', 'm' => 'μ', 'n' => 'ν', 'o' => 'ο', 'p' => 'π', 'q' => 'κ', 'r' => 'ρ',
            's' => 'σ', 't' => 'τ', 'u' => 'υ', 'v' => 'β', 'w' => 'ω', 'x' => 'χ', 'y' => 'υ', 'z' => 'ζ',
        ];
        $g = strtr($s, $pairs);
        // Τελικό σίγμα
        return preg_replace('/σ(?=$|[^\p{L}])/u', 'ς', $g) ?? $g;
    }

    private static function item(string $level, array $r, array $cfg): array
    {
        $sub = [];
        foreach ($cfg['subtitle'][$level] as $k) {
            $v = match ($k) {
                'vat_number' => $r['vat_number'] ? 'ΑΦΜ ' . $r['vat_number'] : null,
                'trade_name' => $r['trade_name'] ? '«' . $r['trade_name'] . '»' : null,
                'area'       => $r['area_m2'] !== null ? rtrim(rtrim(number_format((float) $r['area_m2'], 2, ',', '.'), '0'), ',') . ' m²' : null,
                'floor'      => $r['floor'] ? 'Όροφος ' . $r['floor'] : null,
                default      => $r[$k] ?? null,
            };
            if ($v !== null && $v !== '') {
                $sub[] = (string) $v;
            }
        }
        $base = ['level' => $level, 'id' => (int) $r['company_id'] ?: null, 'company_id' => $r['company_id'] ? (int) $r['company_id'] : null, 'company' => $r['company'], 'sub' => implode(' · ', $sub)];
        $base['display'] = match ($level) {
            'company' => $r['company'],
            'branch'  => $r['company'] . ' › ' . $r['branch'],
            'space'   => $r['company'] . ' › ' . $r['branch'] . ' › ' . $r['space'],
            'contact' => $r['company'],
        };
        return match ($level) {
            'company' => $base + ['label' => $r['company'], 'path' => '', 'url' => url('/crm/companies/' . $r['company_id'])],
            'branch'  => $base + ['label' => $r['branch'], 'branch_id' => (int) $r['branch_id'], 'branch' => $r['branch'], 'path' => $r['company'], 'url' => url('/crm/branches/' . $r['branch_id'])],
            'space'   => $base + ['label' => $r['space'], 'space_id' => (int) $r['space_id'], 'space' => $r['space'], 'branch_id' => (int) $r['branch_id'], 'branch' => $r['branch'], 'path' => $r['company'] . ' › ' . $r['branch'], 'url' => url('/crm/branches/' . $r['branch_id'] . '#space-' . $r['space_id'])],
            'contact' => $base + ['label' => $r['contact'], 'contact_id' => (int) $r['contact_id'], 'path' => (string) ($r['company'] ?? ''), 'url' => url('/crm/contacts/' . $r['contact_id'])],
        };
    }

    private static function cfId(string $level, string $key): ?int
    {
        static $cache = [];
        $k = "{$level}.{$key}";
        if (!array_key_exists($k, $cache)) {
            $cache[$k] = null;
            foreach (CustomFields::fields($level) as $f) {
                if ($f['field_key'] === $key) {
                    $cache[$k] = (int) $f['id'];
                }
            }
        }
        return $cache[$k];
    }
}
