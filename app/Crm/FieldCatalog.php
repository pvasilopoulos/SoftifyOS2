<?php
declare(strict_types=1);

namespace App\Crm;

/**
 * Κατάλογος πεδίων για Πελάτες → Υποκαταστήματα → Χώρους: τα ενσωματωμένα πεδία κάθε πίνακα και
 * τα «δικά σας» πεδία του οργανισμού (CustomFields). Ό,τι προστεθεί στο μέλλον στα δικά σας πεδία
 * εμφανίζεται αυτόματα ως διαθέσιμη στήλη και φίλτρο, χωρίς αλλαγή κώδικα.
 *
 * Κλειδιά: «<επίπεδο>.<πεδίο>», π.χ. co.vat_number, br.region, sp.type_id, br.cf_<field_key>.
 *
 * Φίλτρα (URL: ff[<κλειδί>]): κείμενο = «περιέχει», αριθμός/ποσό = από–έως, ημερομηνία = από–έως,
 * λίστα/επιλογή/χρήστης = ισότητα, ναι/όχι. Σε λίστα πελατών, τα φίλτρα υποκαταστήματος/χώρου
 * σημαίνουν «έχει τουλάχιστον ένα υποκατάστημα/χώρο που ταιριάζει».
 */
final class FieldCatalog
{
    /** επίπεδο => [οντότητα δικών σας πεδίων, ετικέτα ομάδας] */
    public const LEVELS = [
        'co' => ['company', 'Πελάτης'],
        'br' => ['branch', 'Υποκατάστημα'],
        'sp' => ['space', 'Χώρος'],
        'ct' => ['contact', 'Επαφή'],
        'dl' => ['deal', 'Ευκαιρία'],
    ];

    /** πεδίο => [ετικέτα, τύπος, λίστα (για τύπο list)] */
    private const BUILTIN = [
        // Ευκαιρίες: για τη γραμμή κάτω από τον τίτλο στη λίστα ευκαιριών
        'dl' => [
            'title'          => ['Τίτλος', 'text'],
            'company_name'   => ['Πελάτης', 'text'],
            'branch_name'    => ['Υποκατάστημα', 'text'],
            'contact_name'   => ['Επαφή', 'text'],
            'pipeline_name'  => ['Pipeline', 'text'],
            'stage_name'     => ['Στάδιο', 'text'],
            'status'         => ['Κατάσταση', 'text'],
            'amount'         => ['Ποσό', 'money'],
            'probability'    => ['Πιθανότητα', 'number'],
            'expected_close' => ['Αναμ. κλείσιμο', 'date'],
            'priority'       => ['Προτεραιότητα', 'text'],
            'source_id'      => ['Πηγή', 'list', 'source'],
            'owner_id'       => ['Υπεύθυνος', 'user'],
            'created_at'     => ['Ημ. δημιουργίας', 'date'],
            'closed_at'      => ['Ημ. κλεισίματος', 'date'],
        ],
        // Επαφές: για τη γραμμή κάτω από το όνομα στη λίστα επαφών
        'ct' => [
            'name'             => ['Όνομα', 'text'],
            'job_title'        => ['Θέση', 'text'],
            'company_name'     => ['Πελάτης', 'text'],
            'email'            => ['Email', 'email'],
            'mobile'           => ['Κινητό', 'phone'],
            'phone'            => ['Τηλέφωνο', 'phone'],
            'lifecycle'        => ['Κύκλος ζωής', 'text'],
            'lead_score'       => ['Score', 'number'],
            'source_id'        => ['Πηγή', 'list', 'source'],
            'address'          => ['Διεύθυνση', 'text'],
            'city'             => ['Πόλη', 'text'],
            'birthday'         => ['Γενέθλια', 'date'],
            'owner_id'         => ['Υπεύθυνος', 'user'],
            'last_activity_at' => ['Τελ. επαφή', 'date'],
            'created_at'       => ['Ημ. δημιουργίας', 'date'],
        ],
        'co' => [
            'name'           => ['Επωνυμία', 'text'],
            'trade_name'     => ['Διακριτικός τίτλος', 'text'],
            'vat_number'     => ['ΑΦΜ', 'text'],
            'tax_office'     => ['ΔΟΥ', 'text'],
            'gemi_number'    => ['Αρ. ΓΕΜΗ', 'text'],
            'legal_form'     => ['Νομική μορφή', 'text'],
            'kad_code'       => ['Κύριος ΚΑΔ', 'text'],
            'kad_descr'      => ['Περιγραφή ΚΑΔ', 'text'],
            'registry_status' => ['Κατάσταση μητρώου', 'text'],
            'registry_active' => ['Ενεργή στο μητρώο', 'bool'],
            'start_date'     => ['Ημ. έναρξης / σύστασης', 'date'],
            'stop_date'      => ['Ημ. διακοπής', 'date'],
            'registry_synced_at' => ['Τελ. έλεγχος μητρώου', 'date'],
            'industry_id'    => ['Κλάδος', 'list', 'industry'],
            'source_id'      => ['Πηγή', 'list', 'source'],
            'email'          => ['Email', 'email'],
            'phone'          => ['Τηλέφωνο', 'phone'],
            'mobile'         => ['Κινητό', 'phone'],
            'website'        => ['Website', 'url'],
            'address'        => ['Διεύθυνση', 'text'],
            'city'           => ['Πόλη', 'text'],
            'region_id'      => ['Νομός', 'list', 'region'],
            'postal_code'    => ['ΤΚ', 'text'],
            'country'        => ['Χώρα', 'text'],
            'employees'      => ['Εργαζόμενοι', 'number'],
            'annual_revenue' => ['Ετήσιος τζίρος', 'money'],
            'description'    => ['Περιγραφή', 'textarea'],
            'owner_id'       => ['Υπεύθυνος', 'user'],
            'created_at'     => ['Ημ. δημιουργίας', 'date'],
            'updated_at'     => ['Τελ. αλλαγή', 'date'],
        ],
        'br' => [
            'name'            => ['Ονομασία', 'text'],
            'trade_name'      => ['Διακριτικός τίτλος', 'text'],
            'code'            => ['Κωδικός', 'text'],
            'is_headquarters' => ['Κεντρικό / έδρα', 'bool'],
            'address'         => ['Διεύθυνση', 'text'],
            'city'            => ['Πόλη', 'text'],
            'postal_code'     => ['ΤΚ', 'text'],
            'region_id'       => ['Νομός', 'list', 'region'],
            'country'         => ['Χώρα', 'text'],
            'phone'           => ['Τηλέφωνο', 'phone'],
            'email'           => ['Email', 'email'],
            'contact_id'      => ['Υπεύθυνος επικοινωνίας', 'contact'],
            'opening_hours'   => ['Ωράριο', 'text'],
            'notes'           => ['Σημειώσεις', 'textarea'],
            'active'          => ['Ενεργό', 'bool'],
            'season_months'     => ['Εποχικότητα (μήνες)', 'number'],
            'fee_schedule_id'   => ['Αμοιβολόγιο', 'list', 'fee_schedule'],
            'start_year'        => ['Έτος έναρξης', 'number'],
            'end_year'          => ['Έτος λήξης', 'number'],
            'ongoing_status_id' => ['Status on going', 'list', 'ongoing_status'],
            'drive_id'          => ['Εξόρμηση', 'list', 'drive'],
            'created_at'      => ['Ημ. δημιουργίας', 'date'],
        ],
        'sp' => [
            'name'       => ['Ονομασία', 'text'],
            'trade_name' => ['Διακριτικός τίτλος', 'text'],
            'code'       => ['Κωδικός', 'text'],
            'type_id'    => ['Τύπος χώρου', 'list', 'space_type'],
            'floor'      => ['Όροφος', 'text'],
            'area_m2'    => ['Εμβαδόν (m²)', 'number'],
            'capacity'   => ['Χωρητικότητα (άτομα)', 'number'],
            'notes'      => ['Σημειώσεις', 'textarea'],
            'active'     => ['Ενεργός', 'bool'],
            'season_months'     => ['Εποχικότητα (μήνες)', 'number'],
            'fee_schedule_id'   => ['Αμοιβολόγιο', 'list', 'fee_schedule'],
            'start_year'        => ['Έτος έναρξης', 'number'],
            'end_year'          => ['Έτος λήξης', 'number'],
            'ongoing_status_id' => ['Status on going', 'list', 'ongoing_status'],
            'drive_id'          => ['Εξόρμηση', 'list', 'drive'],
            'created_at' => ['Ημ. δημιουργίας', 'date'],
        ],
    ];

    /** Πεδία χώρου που, όταν είναι κενά, παίρνουν την τιμή του υποκαταστήματος */
    public const SPACE_INHERITS = ['season_months', 'fee_schedule_id', 'start_year', 'end_year', 'ongoing_status_id', 'drive_id'];

    /** Τύποι δικών σας πεδίων → τύπος καταλόγου */
    private const CF_TYPES = [
        'text' => 'text', 'textarea' => 'textarea', 'number' => 'number', 'date' => 'date', 'select' => 'select',
        'multiselect' => 'multiselect', 'checkbox' => 'bool', 'email' => 'email', 'url' => 'url', 'phone' => 'phone',
    ];

    private static array $contactNames = [];

    /**
     * Πεδία ενός επιπέδου.
     * @return array<string, array{key: string, level: string, field: string, label: string, group: string, type: string, list?: string, cf?: array}>
     */
    public static function fields(string $level): array
    {
        [$entity, $group] = self::LEVELS[$level] ?? throw new \InvalidArgumentException("Άγνωστο επίπεδο: {$level}");
        $out = [];
        foreach (self::BUILTIN[$level] as $field => $def) {
            $out["{$level}.{$field}"] = [
                'key' => "{$level}.{$field}", 'level' => $level, 'field' => $field, 'label' => $def[0],
                'group' => $group, 'type' => $def[1], 'list' => $def[2] ?? null, 'cf' => null,
            ];
        }
        foreach (CustomFields::fields($entity) as $cf) {
            $k = "{$level}.cf_{$cf['field_key']}";
            $out[$k] = [
                'key' => $k, 'level' => $level, 'field' => 'cf_' . $cf['field_key'], 'label' => $cf['label'],
                'group' => $group, 'type' => self::CF_TYPES[$cf['type']] ?? 'text', 'list' => null, 'cf' => $cf,
            ];
        }
        return $out;
    }

    /** Όλα τα πεδία των επιπέδων που δίνονται */
    public static function all(array $levels = ['co', 'br', 'sp']): array
    {
        $out = [];
        foreach ($levels as $l) {
            $out += self::fields($l);
        }
        return $out;
    }

    public static function get(string $key): ?array
    {
        $level = substr($key, 0, 2);
        return isset(self::LEVELS[$level]) ? (self::fields($level)[$key] ?? null) : null;
    }

    // ------------------------------------------------------------------ εμφάνιση

    /** Η ακατέργαστη τιμή από τη γραμμή ή από τις τιμές των δικών σας πεδίων */
    public static function raw(array $f, array $row, array $cfValues = []): ?string
    {
        if ($f['cf']) {
            $v = $cfValues[$f['cf']['field_key']] ?? null;
        } else {
            $v = $row[$f['field']] ?? null;
        }
        return $v === null ? null : (string) $v;
    }

    /** HTML για κελί πίνακα */
    public static function display(array $f, array $row, array $cfValues = []): string
    {
        $v = self::raw($f, $row, $cfValues);
        $dash = '<span class="muted">—</span>';
        if ($f['cf']) {
            return CustomFields::display($f['cf'], $v);
        }
        if ($f['type'] === 'bool') {
            return (int) $v === 1 ? '<span class="badge badge-success">Ναι</span>' : '<span class="badge badge-muted">Όχι</span>';
        }
        if ($v === null || $v === '') {
            return $dash;
        }
        return match ($f['type']) {
            'list'     => Lists::badge($v),
            'user'     => e(self::memberName((int) $v) ?? '—'),
            'contact'  => ($n = $row['contact_name'] ?? self::contactName((int) $v)) ? '<a href="' . url('/crm/contacts/' . (int) $v) . '">' . e($n) . '</a>' : $dash,
            'email'    => '<a href="mailto:' . e($v) . '">' . e($v) . '</a>',
            'phone'    => '<a href="tel:' . e($v) . '">' . e($v) . '</a>',
            'url'      => '<a href="' . e(preg_match('#^https?://#i', $v) ? $v : 'https://' . $v) . '" target="_blank" rel="noopener noreferrer">' . e(preg_replace('#^https?://#i', '', $v)) . '</a>',
            'number'   => e(number_el($v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2)),
            'money'    => e(money_short($v)),
            'date'     => '<span title="' . e(format_date($v)) . '">' . e(format_date($v, 'd/m/Y')) . '</span>',
            'textarea' => '<span title="' . e($v) . '">' . e(mb_strimwidth($v, 0, 80, '…')) . '</span>',
            default    => e($v),
        };
    }

    /** Απλό κείμενο (CSV) */
    public static function plain(array $f, array $row, array $cfValues = []): string
    {
        $v = self::raw($f, $row, $cfValues);
        if ($f['cf']) {
            return CustomFields::plain($f['cf'], $v);
        }
        return match ($f['type']) {
            'bool'    => (int) $v === 1 ? 'Ναι' : 'Όχι',
            'list'    => (string) Lists::label($v),
            'user'    => $v ? (string) self::memberName((int) $v) : '',
            'contact' => $v ? (string) ($row['contact_name'] ?? self::contactName((int) $v)) : '',
            default   => (string) $v,
        };
    }

    private static function memberName(int $id): ?string
    {
        static $map = null;
        // Όλα τα μέλη του οργανισμού, και όσα είναι σε αναστολή (ο υπεύθυνος δεν «εξαφανίζεται» από τις στήλες)
        $map ??= array_column(db()->all(
            'SELECT u.id, u.name FROM tenant_users tu JOIN users u ON u.id = tu.user_id WHERE tu.tenant_id = ?',
            [tenant_id()]
        ), 'name', 'id');
        return $map[$id] ?? null;
    }

    private static function contactName(int $id): ?string
    {
        if (!$id) {
            return null;
        }
        if (!array_key_exists($id, self::$contactNames)) {
            $n = db()->value("SELECT TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) FROM crm_contacts WHERE id = ? AND tenant_id = ?", [$id, \App\Core\Tenant::id()]);
            self::$contactNames[$id] = $n !== null && $n !== false ? (string) $n : null;
        }
        return self::$contactNames[$id];
    }

    // ------------------------------------------------------------------ φίλτρα

    /** Τιμή φίλτρου από το URL (ff[κλειδί]) */
    public static function input(string $key): mixed
    {
        $ff = $_GET['ff'] ?? [];
        return is_array($ff) ? ($ff[$key] ?? null) : null;
    }

    /** Έχει τιμή το φίλτρο; */
    public static function active(mixed $in): bool
    {
        if (is_array($in)) {
            foreach ($in as $v) {
                if (is_scalar($v) && trim((string) $v) !== '') {
                    return true;
                }
            }
            return false;
        }
        return is_scalar($in) && trim((string) $in) !== '';
    }

    /**
     * Συνθήκη SQL για ένα πεδίο πάνω στο alias του πίνακά του.
     * @return array{0: string, 1: array}|null
     */
    public static function condition(array $f, mixed $in, string $alias): ?array
    {
        if (!self::active($in)) {
            return null;
        }
        $col = $alias . '.' . $f['field'];
        $cf = $f['cf'];
        if ($f['level'] === 'sp' && !$cf && in_array($f['field'], self::SPACE_INHERITS, true)) {
            // Κενό στον χώρο = τιμή του υποκαταστήματος
            $col = "COALESCE({$col}, (SELECT ib.{$f['field']} FROM crm_branches ib WHERE ib.id = {$alias}.branch_id))";
        }
        if ($cf) {
            // Τιμή του δικού σας πεδίου μέσω υποερώτησης
            $col = 'cfv.value';
        }
        $wrap = static function (string $sql, array $p) use ($cf, $alias): array {
            if (!$cf) {
                return [$sql, $p];
            }
            return ["EXISTS (SELECT 1 FROM crm_custom_values cfv WHERE cfv.field_id = ? AND cfv.entity_id = {$alias}.id AND {$sql})", [(int) $cf['id'], ...$p]];
        };
        $s = is_array($in) ? '' : trim((string) $in);

        switch ($f['type']) {
            case 'number':
            case 'money':
            case 'date':
                $isDate = $f['type'] === 'date';
                $min = is_array($in) ? trim((string) ($in['min'] ?? '')) : '';
                $max = is_array($in) ? trim((string) ($in['max'] ?? '')) : '';
                $expr = $cf ? ($isDate ? 'cfv.value' : 'CAST(cfv.value AS DECIMAL(20,4))') : ($isDate ? "DATE({$col})" : $col);
                $parts = [];
                $p = [];
                if ($min !== '' && ($isDate ? self::isDate($min) : is_numeric($min = str_replace(',', '.', $min)))) {
                    $parts[] = "{$expr} >= ?";
                    $p[] = $isDate ? $min : (float) $min;
                }
                if ($max !== '' && ($isDate ? self::isDate($max) : is_numeric($max = str_replace(',', '.', $max)))) {
                    $parts[] = "{$expr} <= ?";
                    $p[] = $isDate ? $max : (float) $max;
                }
                return $parts ? $wrap(implode(' AND ', $parts), $p) : null;
            case 'bool':
                if (!in_array($s, ['0', '1'], true)) {
                    return null;
                }
                if ($cf) {
                    $sql = "EXISTS (SELECT 1 FROM crm_custom_values cfv WHERE cfv.field_id = ? AND cfv.entity_id = {$alias}.id AND cfv.value = '1')";
                    return [$s === '1' ? $sql : "NOT {$sql}", [(int) $cf['id']]];
                }
                return ["{$col} = ?", [(int) $s]];
            case 'list':
                return ["{$col} = ?", [(int) $s]];
            case 'user':
                if ($s === 'none') {
                    return ["{$col} IS NULL", []];
                }
                if ($s === 'me') {
                    return ["{$col} = ?", [(int) \App\Core\Auth::id()]];
                }
                return ["{$col} = ?", [(int) $s]];
            case 'contact':
                return [
                    "EXISTS (SELECT 1 FROM crm_contacts fct WHERE fct.id = {$col} AND CONCAT_WS(' ', fct.first_name, fct.last_name) LIKE ?)",
                    ['%' . addcslashes($s, '%_') . '%'],
                ];
            case 'select':
                return $wrap("{$col} = ?", [$s]);
            case 'multiselect':
                return $wrap("FIND_IN_SET(?, {$col}) > 0", [$s]);
            default:
                if ($s === '-') { // «κενό»
                    return $cf
                        ? ["NOT EXISTS (SELECT 1 FROM crm_custom_values cfv WHERE cfv.field_id = ? AND cfv.entity_id = {$alias}.id AND cfv.value <> '')", [(int) $cf['id']]]
                        : ["({$col} IS NULL OR {$col} = '')", []];
                }
                return $wrap("{$col} LIKE ?", ['%' . addcslashes($s, '%_') . '%']);
        }
    }

    /**
     * Όλες οι συνθήκες για μια λίστα.
     * @param string $root   'co' (λίστα πελατών) ή 'br' (λίστα υποκαταστημάτων)
     * @param array  $alias  επίπεδο => alias στο κύριο ερώτημα (π.χ. ['co' => 'co'] ή ['co' => 'co', 'br' => 'b'])
     * @param array  $keys   ενεργά φίλτρα πεδίων (κλειδιά καταλόγου)
     * @return array{0: string[], 1: array, 2: array<string, array>} [where, params, συνθήκες ανά επίπεδο για υποκαταστήματα/χώρους]
     */
    public static function where(string $root, array $alias, array $keys): array
    {
        $byLevel = ['co' => [], 'br' => [], 'sp' => []];
        foreach ($keys as $k) {
            $f = self::get($k);
            if ($f && self::active($in = self::input($k))) {
                $byLevel[$f['level']][] = [$f, $in];
            }
        }
        $build = static function (string $level, string $a) use ($byLevel): array {
            $w = [];
            $p = [];
            foreach ($byLevel[$level] as [$f, $in]) {
                if ($c = self::condition($f, $in, $a)) {
                    $w[] = $c[0];
                    array_push($p, ...$c[1]);
                }
            }
            return [$w, $p];
        };

        $where = [];
        $params = [];
        // Πεδία του ίδιου του πίνακα (και των γονέων που είναι ήδη JOIN)
        foreach ($alias as $level => $a) {
            [$w, $p] = $build($level, $a);
            array_push($where, ...$w);
            array_push($params, ...$p);
        }
        [$bw, $bp] = $build('br', 'fb');
        [$sw, $sp] = $build('sp', 'fs');
        [$sbw, $sbp] = $build('br', 'fsb');

        if ($root === 'co') {
            if ($bw && !$sw) {
                $where[] = "EXISTS (SELECT 1 FROM crm_branches fb WHERE fb.company_id = {$alias['co']}.id AND fb.tenant_id = {$alias['co']}.tenant_id AND fb.deleted_at IS NULL AND " . implode(' AND ', $bw) . ')';
                array_push($params, ...$bp);
            }
            if ($sw) {
                // Χώρος που ταιριάζει, μέσα σε υποκατάστημα που ταιριάζει (αν υπάρχουν και φίλτρα υποκαταστήματος)
                $where[] = "EXISTS (SELECT 1 FROM crm_spaces fs JOIN crm_branches fsb ON fsb.id = fs.branch_id AND fsb.deleted_at IS NULL
                    WHERE fsb.company_id = {$alias['co']}.id AND fs.tenant_id = {$alias['co']}.tenant_id AND fs.deleted_at IS NULL AND "
                    . implode(' AND ', [...$sw, ...$sbw]) . ')';
                array_push($params, ...$sp, ...$sbp);
            }
        } elseif ($root === 'br' && $sw) {
            $where[] = "EXISTS (SELECT 1 FROM crm_spaces fs WHERE fs.branch_id = {$alias['br']}.id AND fs.deleted_at IS NULL AND " . implode(' AND ', $sw) . ')';
            array_push($params, ...$sp);
        }
        return [$where, $params, $byLevel];
    }

    /** Συνθήκες ενός επιπέδου πάνω σε δοσμένο alias (για φιλτράρισμα των παιδιών στην ιεραρχία) */
    public static function levelWhere(array $byLevel, string $level, string $alias): array
    {
        $w = [];
        $p = [];
        foreach ($byLevel[$level] ?? [] as [$f, $in]) {
            if ($c = self::condition($f, $in, $alias)) {
                $w[] = $c[0];
                array_push($p, ...$c[1]);
            }
        }
        return [$w, $p];
    }

    /** Πεδίο φόρμας φίλτρου */
    public static function filterHtml(array $f): string
    {
        $in = self::input($f['key']);
        $name = 'ff[' . e($f['key']) . ']';
        $label = e($f['group'] . ' · ' . $f['label']);
        $s = is_array($in) ? '' : (string) $in;
        $sel = static fn (string $v) => $s === $v ? ' selected' : '';
        $control = match ($f['type']) {
            'number', 'money', 'date' => (function () use ($f, $in, $name) {
                $t = $f['type'] === 'date' ? 'date' : 'text';
                $mode = $f['type'] === 'date' ? '' : ' inputmode="decimal"';
                $min = is_array($in) ? (string) ($in['min'] ?? '') : '';
                $max = is_array($in) ? (string) ($in['max'] ?? '') : '';
                return '<span class="ff-range"><input class="input" data-autosubmit type="' . $t . '"' . $mode . ' name="' . $name . '[min]" value="' . e($min) . '" placeholder="από" aria-label="από">'
                    . '<span class="muted">–</span><input class="input" data-autosubmit type="' . $t . '"' . $mode . ' name="' . $name . '[max]" value="' . e($max) . '" placeholder="έως" aria-label="έως"></span>';
            })(),
            'bool' => '<select class="input" data-autosubmit name="' . $name . '"><option value="">Όλα</option><option value="1"' . $sel('1') . '>Ναι</option><option value="0"' . $sel('0') . '>Όχι</option></select>',
            'list' => '<select class="input" data-autosubmit name="' . $name . '"><option value="">Όλα</option>' . implode('', array_map(
                static fn ($r) => '<option value="' . (int) $r['id'] . '"' . $sel((string) $r['id']) . '>' . e($r['label']) . '</option>', Lists::get((string) $f['list'])
            )) . '</select>',
            'user' => '<select class="input" data-autosubmit name="' . $name . '"><option value="">Όλοι</option><option value="me"' . $sel('me') . '>Εγώ</option><option value="none"' . $sel('none') . '>Χωρίς</option>'
                . implode('', array_map(static fn ($m) => '<option value="' . (int) $m['id'] . '"' . $sel((string) $m['id']) . '>' . e($m['name']) . '</option>', tenant_members())) . '</select>',
            'select', 'multiselect' => '<select class="input" data-autosubmit name="' . $name . '"><option value="">Όλα</option>' . implode('', array_map(
                static fn ($o) => '<option' . $sel((string) $o) . '>' . e($o) . '</option>', $f['cf']['options'] ?? []
            )) . '</select>',
            default => '<input class="input" type="search" name="' . $name . '" value="' . e($s) . '" title="Περιέχει… (γράψτε «-» για κενό)">',
        };
        return '<label class="ff-field' . (self::active($in) ? ' is-active' : '') . '" data-ff="' . e($f['key']) . '"><span class="ff-label">' . $label . '</span>' . $control . '</label>';
    }

    private static function isDate(string $v): bool
    {
        return (bool) \DateTime::createFromFormat('Y-m-d', $v);
    }

    /** Τιμές «ff» για διατήρηση σε συνδέσμους (π.χ. αλλαγή προβολής) */
    public static function query(): array
    {
        $ff = $_GET['ff'] ?? [];
        return is_array($ff) && $ff ? ['ff' => array_filter($ff, [self::class, 'active'])] : [];
    }

}
