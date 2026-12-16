<?php
declare(strict_types=1);

/*
 * Helpers για οργανισμούς (multi-tenant) και CRM.
 */

use App\Core\Tenant;

function slugify(string $text): string
{
    static $gr = [
        'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i', 'θ' => 'th', 'ι' => 'i',
        'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's',
        'ς' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o',
        'ά' => 'a', 'έ' => 'e', 'ή' => 'i', 'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ώ' => 'o', 'ϊ' => 'i', 'ϋ' => 'y', 'ΐ' => 'i', 'ΰ' => 'y',
    ];
    $text = strtr(mb_strtolower($text), $gr);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim(substr($text, 0, 70), '-');
}

/** Ο τρέχων οργανισμός (array) ή null */
function tenant(): ?array
{
    return Tenant::current();
}

function tenant_id(): ?int
{
    return Tenant::id();
}

function tenant_setting(string $key, ?string $default = null): ?string
{
    return Tenant::setting($key, $default);
}

/** Μορφοποίηση ποσού: 1.234,56 € */
function money(mixed $amount, ?string $currency = null, int $decimals = 2): string
{
    $currency ??= tenant_setting('currency', 'EUR');
    $symbols = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF', 'BGN' => 'лв', 'RON' => 'lei'];
    $formatted = number_format((float) $amount, $decimals, ',', '.');
    $sym = $symbols[$currency] ?? $currency;
    return $currency === 'USD' || $currency === 'GBP' ? $sym . $formatted : $formatted . ' ' . $sym;
}

/** Σύντομη μορφή: 12,5K € */
function money_short(mixed $amount, ?string $currency = null): string
{
    $v = (float) $amount;
    if (abs($v) >= 1_000_000) {
        return money($v / 1_000_000, $currency, 1) . 'M';
    }
    if (abs($v) >= 10_000) {
        return str_replace(' ', 'K ', money($v / 1000, $currency, 1));
    }
    return money($v, $currency, 0);
}

function number_el(mixed $n, int $decimals = 0): string
{
    return number_format((float) $n, $decimals, ',', '.');
}

/** Αριθμός από input σε ελληνική ή διεθνή μορφή (1.234,56 ή 1234.56) */
function parse_decimal(mixed $value): float
{
    $v = trim((string) $value);
    if ($v === '') {
        return 0.0;
    }
    if (str_contains($v, ',')) {
        $v = str_replace(['.', ' '], '', $v);
        $v = str_replace(',', '.', $v);
    }
    return (float) preg_replace('/[^0-9.\-]/', '', $v);
}

/** Χρώμα → badge με δικό του χρώμα */
function color_badge(string $label, ?string $color = '#64748b'): string
{
    return '<span class="cbadge" style="--c:' . e($color ?: '#64748b') . '">' . e($label) . '</span>';
}

function lifecycle_options(): array
{
    return [
        'lead'     => ['Lead', '#0ea5e9'],
        'prospect' => ['Υποψήφιος', '#8b5cf6'],
        'customer' => ['Πελάτης', '#10b981'],
        'partner'  => ['Συνεργάτης', '#f59e0b'],
        'inactive' => ['Ανενεργός', '#94a3b8'],
    ];
}

function lifecycle_badge(?string $value): string
{
    [$label, $color] = lifecycle_options()[$value ?? ''] ?? [$value ?: '—', '#94a3b8'];
    return color_badge($label, $color);
}

function activity_types(): array
{
    return [
        'call'     => ['Κλήση', 'call', '#0ea5e9'],
        'meeting'  => ['Συνάντηση', 'users', '#8b5cf6'],
        'email'    => ['Email', 'mail', '#6366f1'],
        'task'     => ['Εργασία', 'check-square', '#f59e0b'],
        'deadline' => ['Προθεσμία', 'flag', '#ef4444'],
        'note'     => ['Σημείωση', 'note', '#64748b'],
    ];
}

function activity_icon(string $type, int $size = 16): string
{
    [, $ic, $color] = activity_types()[$type] ?? ['', 'note', '#64748b'];
    return '<span class="act-icon" style="--c:' . $color . '">' . icon($ic, $size) . '</span>';
}

function priority_badge(?string $p): string
{
    return match ($p) {
        'high'  => '<span class="badge badge-danger">Υψηλή</span>',
        'low'   => '<span class="badge badge-muted">Χαμηλή</span>',
        default => '',
    };
}

function document_statuses(string $type): array
{
    return $type === 'quote'
        ? [
            'draft'    => ['Πρόχειρη', 'muted'],
            'sent'     => ['Εστάλη', 'info'],
            'accepted' => ['Αποδεκτή', 'success'],
            'rejected' => ['Απορρίφθηκε', 'danger'],
            'expired'  => ['Έληξε', 'warning'],
        ]
        : [
            'draft'          => ['Πρόχειρο', 'muted'],
            'issued'         => ['Εκδόθηκε', 'info'],
            'partially_paid' => ['Μερικώς εξοφλημένο', 'warning'],
            'paid'           => ['Εξοφλημένο', 'success'],
            'overdue'        => ['Ληξιπρόθεσμο', 'danger'],
            'cancelled'      => ['Ακυρωμένο', 'muted'],
        ];
}

function document_status_badge(string $type, string $status): string
{
    [$label, $cls] = document_statuses($type)[$status] ?? [$status, 'muted'];
    return '<span class="badge badge-' . $cls . '"><span class="dot"></span>' . e($label) . '</span>';
}

/** Μέλη του τρέχοντος οργανισμού (για επιλογή υπευθύνου) */
function tenant_members(): array
{
    static $cache = [];
    $tid = tenant_id();
    if (!$tid) {
        return [];
    }
    return $cache[$tid] ??= db()->all(
        'SELECT u.id, u.name, u.email FROM tenant_users tu JOIN users u ON u.id = tu.user_id
         WHERE tu.tenant_id = ? AND u.deleted_at IS NULL AND u.status = ? ORDER BY u.name',
        [$tid, 'active']
    );
}

/** <option>s υπευθύνων */
function owner_options(?int $selected, bool $allowEmpty = true, string $emptyLabel = '— Κανένας —'): string
{
    $html = $allowEmpty ? '<option value="">' . e($emptyLabel) . '</option>' : '';
    $members = tenant_members();
    // Τρέχων υπεύθυνος που δεν είναι πια ενεργός (αναστολή / απενεργοποίηση): μένει επιλεγμένος,
    // ώστε η αποθήκευση της φόρμας να μην τον σβήνει χωρίς να το ζητήσει ο χρήστης.
    if ($selected && !in_array((int) $selected, array_map('intval', array_column($members, 'id')), true)) {
        $u = db()->first(
            'SELECT u.id, u.name, u.status, u.deleted_at FROM tenant_users tu JOIN users u ON u.id = tu.user_id WHERE tu.tenant_id = ? AND u.id = ?',
            [tenant_id(), (int) $selected]
        );
        if ($u) {
            $note = $u['deleted_at'] ? 'διαγραμμένος' : ($u['status'] === 'suspended' ? 'σε αναστολή' : 'ανενεργός');
            $html .= '<option value="' . (int) $u['id'] . '" selected>' . e($u['name']) . ' (' . $note . ')</option>';
        }
    }
    foreach ($members as $m) {
        $html .= '<option value="' . (int) $m['id'] . '"' . ((int) $selected === (int) $m['id'] ? ' selected' : '') . '>' . e($m['name']) . '</option>';
    }
    return $html;
}

/** Μικρό avatar + όνομα υπευθύνου */
function owner_chip(?array $row, string $nameKey = 'owner_name', string $emailKey = 'owner_email'): string
{
    if (!$row || empty($row[$nameKey])) {
        return '<span class="muted">—</span>';
    }
    return '<span class="owner-chip">' . avatar(['name' => $row[$nameKey], 'email' => $row[$emailKey] ?? $row[$nameKey]], 'avatar-xs') . e($row[$nameKey]) . '</span>';
}

/** Επιλογές για <select> από crm_lists */
function list_options(string $list, ?int $selected, string $emptyLabel = '—'): string
{
    $html = '<option value="">' . e($emptyLabel) . '</option>';
    foreach (App\Crm\Lists::get($list) as $item) {
        $html .= '<option value="' . (int) $item['id'] . '"' . ((int) $selected === (int) $item['id'] ? ' selected' : '') . '>' . e($item['label']) . '</option>';
    }
    return $html;
}

function due_label(?string $due, ?string $done = null): string
{
    if ($done) {
        return '<span class="due due-done">' . icon('check', 12) . ' ' . e(format_date($done, 'd/m')) . '</span>';
    }
    if (!$due) {
        return '<span class="muted small">χωρίς ημ/νία</span>';
    }
    $ts = strtotime($due);
    $today = strtotime('today');
    $cls = $ts < time() ? 'due-overdue' : ($ts < $today + 86400 ? 'due-today' : 'due-future');
    $text = match (true) {
        $ts >= $today && $ts < $today + 86400         => 'Σήμερα ' . date('H:i', $ts),
        $ts >= $today + 86400 && $ts < $today + 172800 => 'Αύριο ' . date('H:i', $ts),
        $ts >= $today - 86400 && $ts < $today         => 'Χθες ' . date('H:i', $ts),
        default                                        => date('d/m/Y H:i', $ts),
    };
    return '<span class="due ' . $cls . '">' . icon('clock', 12) . ' ' . e(str_replace(' 00:00', '', $text)) . '</span>';
}

/**
 * Combobox με αναζήτηση (AJAX) για επαφές / εταιρείες / ευκαιρίες / προϊόντα.
 *   <?= lookup_field('company_id', 'companies', $row['company_id'], $companyName) ?>
 * Επιλογές: placeholder, id, required, filter (π.χ. ['company_id' => '#company_id']), create_url
 */
function lookup_field(string $name, string $type, mixed $selectedId, ?string $selectedLabel, array $opts = []): string
{
    $id = $opts['id'] ?? str_replace(['[', ']'], '_', $name);
    $attrs = '';
    if (!empty($opts['filter'])) {
        $attrs .= ' data-lookup-filter="' . e(json_encode($opts['filter'])) . '"';
    }
    $invalid = error_for($name) ? ' is-invalid' : '';
    return '<div class="lookup" data-lookup="' . e(url('/crm/lookup/' . $type)) . '"' . $attrs . '>'
        . '<input type="hidden" name="' . e($name) . '" id="' . e($id) . '" value="' . e($selectedId ?: '') . '" data-lookup-value>'
        . '<input type="text" class="input' . $invalid . '" autocomplete="off" value="' . e($selectedLabel ?? '') . '" placeholder="' . e($opts['placeholder'] ?? 'Αναζήτηση…') . '" data-lookup-input' . (!empty($opts['required']) ? ' required' : '') . '>'
        . '<button type="button" class="lookup-clear" data-lookup-clear title="Καθαρισμός" ' . ($selectedId ? '' : 'hidden') . '>' . icon('x', 14) . '</button>'
        . '<div class="lookup-menu" data-lookup-menu hidden></div>'
        . '</div>';
}

/** Input ετικετών (comma separated) με προτάσεις */
function tags_field(array $selected, array $all = []): string
{
    $list = 'tags-list-' . substr(md5((string) mt_rand()), 0, 6);
    $html = '<input class="input" name="tags" value="' . e(implode(', ', $selected)) . '" placeholder="π.χ. VIP, Newsletter" list="' . $list . '" data-tags-input>';
    $html .= '<datalist id="' . $list . '">';
    foreach ($all as $t) {
        $html .= '<option value="' . e($t['name']) . '">';
    }
    return $html . '</datalist>';
}

/**
 * Πεδίο «Υποκατάστημα» του πελάτη μιας φόρμας. Φορτώνει τα υποκαταστήματα όταν αλλάζει ο πελάτης
 * και επιλέγεται αυτόματα όταν στην αναζήτηση πελάτη διαλέξετε υποκατάστημα ή χώρο (21-branch-field.js).
 *   <?= branch_field($branches, $branchId, !empty($company), '#company_id') ?>
 */
function branch_field(array $branches, ?int $selected, bool $hasCompany, string $companySelector = '#company_id', string $id = 'branch_id'): string
{
    $first = !$hasCompany ? 'Επιλέξτε πρώτα πελάτη' : ($branches ? '— Χωρίς υποκατάστημα —' : 'Ο πελάτης δεν έχει υποκαταστήματα');
    $html = '<select class="input" id="' . e($id) . '" name="branch_id" data-branch-select data-company-input="' . e($companySelector) . '"'
        . ' data-branches-url="' . e(url('/crm/companies/__ID__/branches')) . '"' . ($branches ? '' : ' disabled') . '>'
        . '<option value="">' . e($first) . '</option>';
    foreach ($branches as $br) {
        $label = $br['name'] . (!empty($br['trade_name']) ? ' «' . $br['trade_name'] . '»' : '') . (!empty($br['city']) ? ' · ' . $br['city'] : '')
            . (!empty($br['is_headquarters']) ? ' (κεντρικό)' : '') . (isset($br['active']) && !$br['active'] ? ' (ανενεργό)' : '');
        $html .= '<option value="' . (int) $br['id'] . '"' . ((int) $br['id'] === (int) $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
}

/** Πεδία «Λειτουργία & σύμβαση» (υποκατάστημα / χώρος): πεδίο => [ετικέτα, λίστα ή null] */
function ops_fields(): array
{
    return [
        'season_months'     => ['Εποχικότητα', null],
        'fee_schedule_id'   => ['Αμοιβολόγιο', 'fee_schedule'],
        'start_year'        => ['Έτος έναρξης', null],
        'end_year'          => ['Έτος λήξης', null],
        'ongoing_status_id' => ['Status on going', 'ongoing_status'],
        'drive_id'          => ['Εξόρμηση', 'drive'],
    ];
}

/** «7 μήνες», «Όλο το χρόνο» */
function season_label(mixed $months): string
{
    $m = (int) $months;
    return $m >= 12 ? 'Όλο το χρόνο (12 μήνες)' : ($m === 1 ? '1 μήνας' : "{$m} μήνες");
}

/**
 * Πραγματικές τιμές «Λειτουργία & σύμβαση» ενός χώρου: κενό πεδίο χώρου = τιμή υποκαταστήματος.
 * @return array<string, array{value: mixed, inherited: bool}>
 */
function ops_effective(array $row, ?array $parent = null): array
{
    $out = [];
    foreach (array_keys(ops_fields()) as $f) {
        $own = $row[$f] ?? null;
        $inh = ($own === null || $own === '') && $parent && ($parent[$f] ?? null) !== null;
        $out[$f] = ['value' => $inh ? $parent[$f] : $own, 'inherited' => $inh];
    }
    return $out;
}

/** Εμφάνιση μίας τιμής «Λειτουργία & σύμβαση» (HTML) */
function ops_display(string $field, mixed $value): string
{
    if ($value === null || $value === '') {
        return '<span class="muted">—</span>';
    }
    $list = ops_fields()[$field][1] ?? null;
    if ($list) {
        return App\Crm\Lists::badge($value);
    }
    return $field === 'season_months' ? e(season_label($value)) : e((string) $value);
}
