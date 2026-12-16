<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Auth;
use App\Core\Tenant;

/**
 * Ρυθμίσεις ευρετηρίων: ποιες στήλες (και με ποια σειρά), ποια φίλτρα και ποιες προεπιλογές
 * (προβολή, ταξινόμηση, εγγραφές/σελίδα) βλέπει κάθε χρήστης σε κάθε λίστα.
 *
 * Επίπεδα, από το γενικό στο ειδικό — το ειδικότερο υπερισχύει ανά ενότητα:
 *   1. προεπιλογή εφαρμογής (ορίζεται εδώ, στο DEFINITIONS)
 *   2. οργανισμός           (scope = tenant, scope_id = 0)
 *   3. ρόλος                (scope = role,   scope_id = ο ρόλος του μέλους στον οργανισμό)
 *   4. χρήστης              (scope = user,   scope_id = user id) — από διαχειριστή ή ο ίδιος ο χρήστης
 *
 * Κάθε επίπεδο αποθηκεύει μόνο όσες ενότητες παρακάμπτει (columns.<layout>, filters, defaults.<key>).
 *
 * Στήλες & φίλτρα πεδίων: εκτός από τις «υπολογισμένες» στήλες κάθε λίστας, διαθέσιμα είναι όλα τα πεδία
 * του καταλόγου (FieldCatalog: πελάτης, υποκατάστημα, χώρος — και τα δικά σας πεδία, και όσα προστεθούν
 * στο μέλλον). Νέο δικό σας πεδίο με «εμφάνιση στη λίστα» μπαίνει αυτόματα και σε ήδη αποθηκευμένες ρυθμίσεις.
 * Ο οργανισμός ή ο ρόλος μπορεί να «κλειδώσει» στήλες/φίλτρα: τότε ο χρήστης δεν αλλάζει μόνος του
 * τις δικές του ρυθμίσεις (οι ρυθμίσεις χρήστη που ορίζει διαχειριστής εξακολουθούν να ισχύουν).
 */
final class ListViews
{
    public const SCOPES = ['tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης'];
    public const PER_PAGE = [25, 50, 100];
    /** Μέγιστος αριθμός πεδίων στη γραμμή κάτω από το όνομα */
    public const SUB_MAX = 8;

    /** Πεδία που μπορούν να μπουν κάτω από το όνομα ενός επιπέδου (co/br/sp): κλειδί => ετικέτα */
    public static function subOptions(string $level): array
    {
        $out = [];
        foreach (FieldCatalog::fields($level) as $k => $f) {
            if (!in_array($f['field'], ['name', 'title'], true) && !in_array($f['type'], ['textarea', 'multiselect'], true)) {
                $out[$k] = $f['label'];
            }
        }
        return $out;
    }

    /** Η γραμμή κάτω από το όνομα: τιμές των επιλεγμένων πεδίων, χωρισμένες με « · » (κείμενο, χωρίς HTML) */
    public static function subline(array $keys, array $row, array $cfValues = []): string
    {
        return implode(' · ', array_column(self::sublineParts($keys, $row, $cfValues), 'text'));
    }

    /**
     * Η γραμμή κάτω από το όνομα ως «ετικέτες»: κάθε πεδίο ξεχωριστά, με εικονίδιο και το όνομα του πεδίου στο tooltip.
     * @param array $extra επιπλέον ετικέτες, π.χ. [['text' => 'ανενεργός', 'cls' => 'is-warn']]
     */
    public static function sublineHtml(array $keys, array $row, array $cfValues = [], array $extra = [], bool $links = false): string
    {
        $parts = [...self::sublineParts($keys, $row, $cfValues), ...$extra];
        if (!$parts) {
            return '';
        }
        $html = '';
        foreach ($parts as $p) {
            $tag = $links && !empty($p['href']) ? 'a' : 'span';
            $html .= '<' . $tag . ($tag === 'a' ? ' href="' . e(url($p['href'])) . '"' : '') . ' class="sub-item' . (!empty($p['cls']) ? ' ' . e($p['cls']) : '') . '"' . (!empty($p['label']) ? ' title="' . e($p['label']) . '"' : '') . '>'
                . (!empty($p['icon']) ? icon($p['icon'], 12) : '') . '<span>' . e($p['text']) . '</span></' . $tag . '>';
        }
        return '<span class="sub-meta">' . $html . '</span>';
    }

    /** @return array<int, array{label:string, text:string, icon:?string}> */
    public static function sublineParts(array $keys, array $row, array $cfValues = []): array
    {
        $prefix = ['vat_number' => 'ΑΦΜ ', 'tax_office' => 'ΔΟΥ ', 'postal_code' => 'ΤΚ ', 'season_months' => 'Μήνες: ', 'floor' => 'Όροφος ', 'code' => '#'];
        $suffix = ['area_m2' => ' m²', 'capacity' => ' άτ.', 'employees' => ' εργαζ.', 'probability' => '%'];
        // Σύνδεσμοι (μόνο όπου το κελί δεν είναι ήδη σύνδεσμος): πεδίο => [στήλη id, διαδρομή]
        $hrefs = ['company_name' => ['company_id', '/crm/companies/'], 'contact_name' => ['contact_id', '/crm/contacts/'], 'branch_name' => ['branch_id', '/crm/branches/']];
        $icons = [
            'address' => 'pin', 'phone' => 'phone', 'mobile' => 'phone', 'email' => 'mail', 'website' => 'globe',
            'opening_hours' => 'clock', 'hours' => 'clock', 'industry_id' => 'briefcase', 'owner_id' => 'user', 'contact_id' => 'user',
            'branch_name' => 'layers', 'contact_name' => 'user', 'pipeline_name' => 'columns', 'stage_name' => 'flag', 'status' => 'activity',
            'probability' => 'trending', 'expected_close' => 'calendar', 'priority' => 'alert', 'amount' => 'dollar', 'closed_at' => 'calendar',
            'job_title' => 'briefcase', 'company_name' => 'building', 'lifecycle' => 'activity', 'lead_score' => 'trending',
            'birthday' => 'calendar', 'last_activity_at' => 'clock',
            'area_m2' => 'grid', 'capacity' => 'users', 'employees' => 'users', 'floor' => 'layers',
            'start_year' => 'calendar', 'end_year' => 'calendar', 'season_months' => 'calendar', 'is_headquarters' => 'star',
        ];
        $typeIcons = ['user' => 'user', 'contact' => 'user', 'date' => 'calendar', 'datetime' => 'calendar', 'money' => 'dollar', 'bool' => 'check', 'list' => 'tag'];
        $parts = [];
        foreach ($keys as $k) {
            $f = FieldCatalog::get($k);
            if (!$f) {
                continue;
            }
            $raw = FieldCatalog::raw($f, $row, $cfValues);
            if ($raw === null || $raw === '' || ($f['type'] === 'bool' && !(int) $raw)) {
                continue;
            }
            $txt = $f['type'] === 'bool' ? $f['label'] : FieldCatalog::plain($f, $row, $cfValues);
            if ($f['key'] === 'ct.lifecycle') {
                $txt = lifecycle_options()[$raw][0] ?? $raw;
            } elseif ($f['key'] === 'dl.priority') {
                $txt = ['high' => 'Υψηλή προτεραιότητα', 'low' => 'Χαμηλή προτεραιότητα'][$raw] ?? '';
            } elseif ($f['key'] === 'dl.status') {
                $txt = ['open' => 'Ανοιχτή', 'won' => 'Κερδήθηκε', 'lost' => 'Χάθηκε'][$raw] ?? $raw;
            }
            if ($txt === '') {
                continue;
            }
            if ($f['type'] === 'date') {
                $txt = format_date($raw, 'd/m/Y');
            }
            if ($f['type'] === 'number' && is_numeric($raw) && !str_ends_with($f['field'], '_year')) {
                $n = (float) $raw;
                $txt = number_el($n, floor($n) == $n ? 0 : 1) . ($suffix[$f['field']] ?? '');
            } elseif ($f['type'] === 'money' && is_numeric($raw)) {
                $txt = money_short((float) $raw);
            }
            if ($txt !== '') {
                $parts[] = [
                    'label' => $f['label'],
                    'text'  => ($prefix[$f['field']] ?? '') . $txt,
                    'icon'  => $icons[$f['field']] ?? ($typeIcons[$f['type']] ?? null),
                    'href'  => isset($hrefs[$f['field']]) && !empty($row[$hrefs[$f['field']][0]]) ? $hrefs[$f['field']][1] . (int) $row[$hrefs[$f['field']][0]] : null,
                ];
            }
        }
        return $parts;
    }

    private const DEFINITIONS = [
        'companies' => [
            'label'   => 'Πελάτες',
            'icon'    => 'building',
            'url'     => '/crm/companies',
            'perm'    => 'crm.companies.view',
            'cf'      => 'company',
            'first'   => 'Πελάτης',
            'layouts' => [
                'list' => [
                    'label'   => 'Λίστα',
                    'columns' => [
                        'industry' => 'Κλάδος', 'city' => 'Πόλη', 'contacts' => 'Επαφές', 'open' => 'Ανοιχτές ευκαιρίες',
                        'owner' => 'Υπεύθυνος', 'created' => 'Δημιουργία',
                    ],
                    'default' => ['industry', 'city', 'contacts', 'open', '@cf_list', 'owner', 'created'],
                    'catalog' => ['co' => ['name', 'industry_id', 'city', 'owner_id', 'created_at']],
                ],
                'advanced' => [
                    'label'   => 'Advanced',
                    'columns' => [
                        'industry' => 'Κλάδος', 'city' => 'Πόλη', 'owner' => 'Υπεύθυνος',
                        'branches' => 'Υποκαταστήματα', 'spaces' => 'Χώροι', 'area' => 'Εμβαδόν', 'capacity' => 'Άτομα',
                        'contacts' => 'Επαφές', 'open' => 'Ανοιχτές ευκαιρίες', 'weighted' => 'Σταθμισμένη αξία',
                        'won' => 'Κερδισμένα', 'winrate' => 'Win rate', 'invoiced' => 'Τιμολογημένα', 'due' => 'Ανεξόφλητα',
                        'last' => 'Τελ. δραστηριότητα', 'next' => 'Επόμενη δραστηριότητα',
                        'employees' => 'Εργαζόμενοι', 'revenue' => 'Ετήσιος τζίρος', 'created' => 'Δημιουργία',
                    ],
                    'default' => ['industry', 'city', 'owner', 'branches', 'spaces', 'area', 'contacts', 'open', 'won', 'winrate', 'invoiced', 'due', 'last'],
                    'catalog' => ['co' => ['name', 'industry_id', 'city', 'owner_id', 'created_at', 'employees', 'annual_revenue']],
                ],
                'tree' => [
                    'label'   => 'Ιεραρχία',
                    'columns' => [
                        'location' => 'Τοποθεσία / όροφος', 'branches' => 'Υποκαταστήματα', 'spaces' => 'Χώροι', 'area' => 'Εμβαδόν',
                        'capacity' => 'Άτομα', 'density' => 'm² / άτομο', 'status' => 'Κατάσταση', 'code' => 'Κωδικός',
                        'contacts' => 'Επαφές', 'open' => 'Ανοιχτές ευκαιρίες', 'due' => 'Ανεξόφλητα', 'owner' => 'Υπεύθυνος / επαφή',
                    ],
                    'default' => ['location', 'branches', 'spaces', 'area', 'capacity', 'owner'],
                    'catalog' => ['co' => ['name'], 'br' => ['name'], 'sp' => ['name']],
                ],
            ],
            'filters' => [
                'q' => 'Αναζήτηση', 'industry' => 'Κλάδος', 'owner' => 'Υπεύθυνος', 'city' => 'Πόλη', 'tag' => 'Ετικέτα', 'per_page' => 'Εγγραφές / σελίδα',
            ],
            'root'    => 'co',
            'catalogFilters' => ['co', 'br', 'sp'],
            'views' => ['list' => 'Λίστα', 'advanced' => 'Advanced', 'tree' => 'Ιεραρχία'],
            'sorts' => [
                'name' => 'Επωνυμία', 'created_at' => 'Ημ. δημιουργίας', 'city' => 'Πόλη', 'industry' => 'Κλάδος', 'owner' => 'Υπεύθυνος',
                'branches' => 'Υποκαταστήματα (Advanced/Ιεραρχία)', 'area' => 'Εμβαδόν (Advanced/Ιεραρχία)',
                'open' => 'Ανοιχτές ευκαιρίες (Advanced)', 'won' => 'Κερδισμένα (Advanced)', 'due' => 'Ανεξόφλητα (Advanced)',
            ],
            'defaults' => [
                'view' => 'list', 'sort' => 'created_at', 'dir' => 'desc', 'per_page' => 25,
                // Εμφάνιση ονόματος: εικονίδιο πελάτη και πεδία στη γραμμή κάτω από το όνομα (ανά επίπεδο)
                'avatar' => 1,
                'sub_co' => ['co.industry_id', 'co.vat_number'],
                'sub_br' => ['br.address', 'br.code'],
                'sub_sp' => ['sp.type_id', 'sp.code'],
            ],
        ],
        'branches' => [
            'label'   => 'Υποκαταστήματα',
            'icon'    => 'layers',
            'url'     => '/crm/branches',
            'perm'    => 'crm.companies.view',
            'cf'      => 'branch',
            'first'   => 'Υποκατάστημα',
            'layouts' => [
                'list' => [
                    'label'   => 'Λίστα',
                    'columns' => [
                        'company' => 'Πελάτης', 'location' => 'Διεύθυνση & πόλη', 'contact' => 'Υπεύθυνος επικοινωνίας',
                        'spaces' => 'Χώροι', 'area' => 'Εμβαδόν', 'capacity' => 'Άτομα', 'density' => 'm² / άτομο', 'status' => 'Κατάσταση',
                    ],
                    'default' => ['company', 'location', 'contact', 'spaces', 'area', '@cf_list'],
                    'catalog' => ['br' => ['name'], 'co' => ['name']],
                ],
            ],
            'filters' => [
                'q' => 'Αναζήτηση', 'city' => 'Πόλη', 'status' => 'Κατάσταση', 'per_page' => 'Εγγραφές / σελίδα',
            ],
            'root'    => 'br',
            'catalogFilters' => ['br', 'co', 'sp'],
            'views' => [],
            'sorts' => [
                'company' => 'Πελάτης', 'name' => 'Ονομασία', 'city' => 'Πόλη', 'spaces' => 'Χώροι', 'area' => 'Εμβαδόν', 'created_at' => 'Ημ. δημιουργίας',
            ],
            'defaults' => [
                'sort' => 'company', 'dir' => 'asc', 'per_page' => 25,
                'avatar' => 1,
                'sub_br' => ['br.code'],
            ],
            'avatarLabel' => 'Εικονίδιο υποκαταστήματος (κεντρικό / υποκατάστημα)',
        ],
        'contacts' => [
            'label'   => 'Επαφές',
            'icon'    => 'users',
            'url'     => '/crm/contacts',
            'perm'    => 'crm.contacts.view',
            'cf'      => 'contact',
            'first'   => 'Επαφή',
            'layouts' => [
                'list' => [
                    'label'   => 'Λίστα',
                    'columns' => [
                        'company' => 'Πελάτης', 'lifecycle' => 'Κύκλος ζωής', 'score' => 'Score', 'owner' => 'Υπεύθυνος', 'last' => 'Τελ. επαφή',
                    ],
                    'default' => ['company', 'lifecycle', 'score', '@cf_list', 'owner', 'last'],
                ],
            ],
            'filters' => [
                'lifecycle' => 'Κύκλος ζωής (καρτέλες)', 'q' => 'Αναζήτηση', 'owner' => 'Υπεύθυνος', 'source' => 'Πηγή',
                'tag' => 'Ετικέτα', 'stale' => 'Χωρίς επαφή 30+ ημ.',
            ],
            'views' => [],
            'sorts' => [
                'name' => 'Όνομα', 'created_at' => 'Ημ. δημιουργίας', 'company' => 'Πελάτης', 'lifecycle' => 'Κύκλος ζωής',
                'lead_score' => 'Score', 'last_activity' => 'Τελ. επαφή',
            ],
            'defaults' => [
                'sort' => 'created_at', 'dir' => 'desc', 'per_page' => 25,
                'avatar' => 1,
                'sub_ct' => ['ct.email', 'ct.job_title'],
            ],
            'avatarLabel' => 'Εικονίδιο επαφής (αρχικά)',
        ],
        'deals' => [
            'label'   => 'Ευκαιρίες (λίστα)',
            'icon'    => 'target',
            'url'     => '/crm/deals/list',
            'perm'    => 'crm.deals.view',
            'cf'      => 'deal',
            'first'   => 'Ευκαιρία',
            'layouts' => [
                'list' => [
                    'label'   => 'Λίστα',
                    'columns' => [
                        'stage' => 'Στάδιο', 'amount' => 'Ποσό', 'probability' => 'Πιθανότητα', 'weighted' => 'Σταθμισμένη αξία',
                        'close' => 'Αναμ. κλείσιμο', 'company' => 'Πελάτης', 'contact' => 'Επαφή', 'pipeline' => 'Pipeline',
                        'priority' => 'Προτεραιότητα', 'owner' => 'Υπεύθυνος', 'created' => 'Δημιουργία', 'closed' => 'Ημ. κλεισίματος',
                    ],
                    'default' => ['stage', 'amount', 'probability', 'close', '@cf_list', 'owner', 'created'],
                ],
            ],
            'filters' => [
                'status' => 'Κατάσταση (καρτέλες)', 'q' => 'Αναζήτηση', 'pipeline' => 'Pipeline', 'stage' => 'Στάδιο', 'owner' => 'Υπεύθυνος',
                'close' => 'Αναμ. κλείσιμο (από–έως)', 'per_page' => 'Εγγραφές / σελίδα',
            ],
            'views' => [],
            'sorts' => [
                'created_at' => 'Ημ. δημιουργίας', 'title' => 'Τίτλος', 'company' => 'Πελάτης', 'stage' => 'Στάδιο', 'amount' => 'Ποσό',
                'expected_close' => 'Αναμ. κλείσιμο', 'owner' => 'Υπεύθυνος', 'closed_at' => 'Ημ. κλεισίματος',
            ],
            'defaults' => [
                'sort' => 'created_at', 'dir' => 'desc', 'per_page' => 25,
                'avatar' => 0,
                'sub_dl' => ['dl.company_name', 'dl.contact_name', 'dl.pipeline_name'],
            ],
            'avatarLabel' => 'Εικονίδιο ευκαιρίας (στο χρώμα του σταδίου)',
        ],
        'quotes' => [
            'label'   => 'Προσφορές',
            'icon'    => 'file',
            'url'     => '/crm/quotes',
            'perm'    => 'crm.quotes.view',
            'cf'      => 'quote',
            'first'   => 'Αριθμός',
            'layouts' => [
                'list' => [
                    'label'   => 'Λίστα',
                    'columns' => [
                        'company' => 'Πελάτης', 'contact' => 'Επαφή', 'title' => 'Τίτλος', 'status' => 'Κατάσταση', 'issued' => 'Έκδοση', 'due' => 'Ισχύς έως',
                        'total' => 'Σύνολο', 'vat' => 'ΦΠΑ', 'deal' => 'Ευκαιρία', 'owner' => 'Υπεύθυνος', 'created' => 'Δημιουργία',
                    ],
                    'default' => ['company', 'status', 'issued', 'due', 'total', 'owner', '@cf_list'],
                ],
            ],
            'filters' => [
                'status' => 'Κατάσταση (καρτέλες)', 'q' => 'Αναζήτηση', 'owner' => 'Υπεύθυνος', 'dates' => 'Ημ. έκδοσης (από–έως)', 'per_page' => 'Εγγραφές / σελίδα',
            ],
            'views' => [],
            'sorts' => [
                'issued' => 'Ημ. έκδοσης', 'number' => 'Αριθμός', 'due' => 'Ισχύς έως', 'total' => 'Σύνολο', 'company' => 'Πελάτης', 'status' => 'Κατάσταση', 'created' => 'Ημ. δημιουργίας',
            ],
            'defaults' => ['sort' => 'issued', 'dir' => 'desc', 'per_page' => 25],
        ],
        'invoices' => [
            'label'   => 'Τιμολόγια',
            'icon'    => 'receipt',
            'url'     => '/crm/invoices',
            'perm'    => 'crm.invoices.view',
            'cf'      => 'invoice',
            'first'   => 'Αριθμός',
            'layouts' => [
                'list' => [
                    'label'   => 'Λίστα',
                    'columns' => [
                        'company' => 'Πελάτης', 'contact' => 'Επαφή', 'title' => 'Τίτλος', 'status' => 'Κατάσταση', 'issued' => 'Έκδοση', 'due' => 'Λήξη',
                        'total' => 'Σύνολο', 'vat' => 'ΦΠΑ', 'paid' => 'Εισπράχθηκαν', 'balance' => 'Υπόλοιπο', 'deal' => 'Ευκαιρία', 'owner' => 'Υπεύθυνος', 'created' => 'Δημιουργία',
                    ],
                    'default' => ['company', 'status', 'issued', 'due', 'total', 'balance', 'owner', '@cf_list'],
                ],
            ],
            'filters' => [
                'status' => 'Κατάσταση (καρτέλες)', 'q' => 'Αναζήτηση', 'owner' => 'Υπεύθυνος', 'dates' => 'Ημ. έκδοσης (από–έως)', 'per_page' => 'Εγγραφές / σελίδα',
            ],
            'views' => [],
            'sorts' => [
                'issued' => 'Ημ. έκδοσης', 'number' => 'Αριθμός', 'due' => 'Λήξη', 'total' => 'Σύνολο', 'company' => 'Πελάτης', 'status' => 'Κατάσταση', 'balance' => 'Υπόλοιπο', 'created' => 'Ημ. δημιουργίας',
            ],
            'defaults' => ['sort' => 'issued', 'dir' => 'desc', 'per_page' => 25],
        ],
    ];

    /** @var array<string, array> */
    private static array $cache = [];

    // ------------------------------------------------------------------ ορισμοί

    public static function entities(): array
    {
        return array_map(static fn ($d) => ['label' => $d['label'], 'icon' => $d['icon'], 'url' => $d['url'], 'perm' => $d['perm']], self::DEFINITIONS);
    }

    /** Ορισμός οντότητας με τις στήλες των δικών σας πεδίων */
    public static function definition(string $entity): array
    {
        $d = self::DEFINITIONS[$entity] ?? throw new \InvalidArgumentException("Άγνωστη λίστα: {$entity}");
        $fields = $d['cf'] ? CustomFields::fields($d['cf']) : [];
        $listKeys = $d['cf'] ? array_map(static fn ($f) => 'cf_' . $f['field_key'], CustomFields::listFields($d['cf'])) : [];
        foreach ($d['layouts'] as $lk => &$layout) {
            foreach ($fields as $f) {
                $layout['columns']['cf_' . $f['field_key']] = $f['label'];
            }
            $def = [];
            foreach ($layout['default'] as $k) {
                if ($k === '@cf_list') {
                    array_push($def, ...$listKeys);
                } else {
                    $def[] = $k;
                }
            }
            $layout['default'] = $def;
        }
        unset($layout);
        $d['customFields'] = $fields;

        // Πεδία καταλόγου (πελάτης / υποκατάστημα / χώρος, μαζί με τα δικά σας πεδία)
        $root = $d['root'] ?? null;
        $cfEntity = $d['cf'];
        $colLabel = static fn (array $f) => $f['level'] === $root ? $f['label'] : $f['group'] . ' · ' . $f['label'];
        foreach ($d['layouts'] as $lk => &$layout) {
            foreach ($layout['catalog'] ?? [] as $level => $skip) {
                foreach (FieldCatalog::fields($level) as $k => $f) {
                    if (in_array($f['field'], $skip, true) || ($f['cf'] && $f['cf']['entity'] === $cfEntity)) {
                        continue; // ήδη υπάρχει ως ειδική στήλη ή ως cf_
                    }
                    $layout['columns'][$k] = $colLabel($f);
                    $layout['groups'][$k] = $f['group'];
                }
            }
        }
        unset($layout);
        $d['defaultFilters'] = array_keys($d['filters']);
        $d['filterGroups'] = [];
        foreach ($d['catalogFilters'] ?? [] as $level) {
            foreach (FieldCatalog::fields($level) as $k => $f) {
                $d['filters']['ff:' . $k] = $f['group'] . ' · ' . $f['label'];
                $d['filterGroups'][$f['group']]['ff:' . $k] = $f['label'];
            }
        }
        return $d;
    }

    public static function exists(string $entity): bool
    {
        return isset(self::DEFINITIONS[$entity]);
    }

    /** Το ρυθμισμένο σύνολο της εφαρμογής (επίπεδο 1) */
    public static function base(string $entity): array
    {
        $d = self::definition($entity);
        $cols = [];
        foreach ($d['layouts'] as $lk => $l) {
            $cols[$lk] = $l['default'];
        }
        return [
            'columns'  => $cols,
            'filters'  => $d['defaultFilters'],
            'defaults' => $d['defaults'],
            'lock'     => ['columns' => false, 'filters' => false],
        ];
    }

    // ------------------------------------------------------------------ αποθήκευση

    /**
     * Μέλη με δικές τους επιλογές στηλών/φίλτρων από τη λίστα (υπερισχύουν οργανισμού/ρόλου όσο δεν υπάρχει κλείδωμα).
     * @param ?int $roleId μόνο τα μέλη αυτού του ρόλου
     * @return array<int, array{id:int, name:string, what:array<int,string>}>
     */
    public static function personalUsers(string $entity, ?int $roleId = null): array
    {
        $d = self::definition($entity);
        $out = [];
        foreach (tenant_members() as $m) {
            $uid = (int) $m['id'];
            if ($roleId !== null && self::roleOf($uid) !== $roleId) {
                continue;
            }
            $p = self::layer($entity, 'user', $uid)['personal'] ?? [];
            $what = array_map(static fn ($k) => 'στήλες ' . ($d['layouts'][$k]['label'] ?? $k), array_keys(array_filter((array) ($p['columns'] ?? []))));
            if (!empty($p['filters'])) {
                $what[] = 'φίλτρα';
            }
            if ($what) {
                $out[] = ['id' => $uid, 'name' => (string) $m['name'], 'what' => $what];
            }
        }
        return $out;
    }

    /** Σβήνει τις προσωπικές επιλογές ενός χρήστη (κρατά ό,τι έχει ορίσει ο διαχειριστής για αυτόν) */
    public static function clearPersonal(string $entity, int $userId): void
    {
        $layer = self::layer($entity, 'user', $userId);
        if (!$layer || !isset($layer['personal'])) {
            return;
        }
        unset($layer['personal']);
        if ($layer) {
            self::save($entity, 'user', $userId, $layer);
        } else {
            self::delete($entity, 'user', $userId);
        }
    }

    public static function layer(string $entity, string $scope, int $scopeId, ?int $tenantId = null): ?array
    {
        $tenantId ??= (int) Tenant::id();
        $row = db()->first(
            'SELECT config, updated_at FROM crm_list_views WHERE tenant_id = ? AND entity = ? AND scope = ? AND scope_id = ?',
            [$tenantId, $entity, $scope, $scope === 'tenant' ? 0 : $scopeId]
        );
        if (!$row) {
            return null;
        }
        $cfg = json_decode((string) $row['config'], true);
        if (!is_array($cfg)) {
            return null;
        }
        // Μελλοντικά πεδία: όσα δημιουργήθηκαν μετά την αποθήκευση και είναι «στη λίστα» προστίθενται στο τέλος
        $d = self::DEFINITIONS[$entity];
        if ($d['cf'] && $row['updated_at']) {
            $new = [];
            foreach (CustomFields::listFields($d['cf']) as $f) {
                if ((string) $f['created_at'] > (string) $row['updated_at']) {
                    $new[] = 'cf_' . $f['field_key'];
                }
            }
            if ($new) {
                foreach ($d['layouts'] as $lk => $l) {
                    if (!in_array('@cf_list', $l['default'], true)) {
                        continue;
                    }
                    foreach ([&$cfg['columns'], &$cfg['personal']['columns']] as &$set) {
                        if (isset($set[$lk]) && is_array($set[$lk])) {
                            $set[$lk] = array_values(array_unique([...$set[$lk], ...$new]));
                        }
                    }
                    unset($set);
                }
                if (isset($cfg['personal']) && $cfg['personal'] === ['columns' => null]) {
                    unset($cfg['personal']);
                }
            }
        }
        return $cfg;
    }

    public static function save(string $entity, string $scope, int $scopeId, array $config): void
    {
        $tid = (int) Tenant::id();
        $scopeId = $scope === 'tenant' ? 0 : $scopeId;
        $config = self::sanitize($entity, $config);
        if (!$config) {
            self::delete($entity, $scope, $scopeId);
            return;
        }
        $json = json_encode($config, JSON_UNESCAPED_UNICODE);
        db()->query(
            'INSERT INTO crm_list_views (tenant_id, entity, scope, scope_id, config, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE config = VALUES(config), updated_by = VALUES(updated_by), updated_at = NOW()',
            [$tid, $entity, $scope, $scopeId, $json, Auth::id()]
        );
        self::$cache = [];
    }

    public static function delete(string $entity, string $scope, int $scopeId): void
    {
        db()->query(
            'DELETE FROM crm_list_views WHERE tenant_id = ? AND entity = ? AND scope = ? AND scope_id = ?',
            [(int) Tenant::id(), $entity, $scope, $scope === 'tenant' ? 0 : $scopeId]
        );
        self::$cache = [];
    }

    /** Όλα τα επίπεδα του οργανισμού για μια λίστα (για την οθόνη ρυθμίσεων) */
    public static function overrides(string $entity): array
    {
        return db()->all(
            "SELECT lv.scope, lv.scope_id, lv.updated_at, r.label AS role_label, u.name AS user_name, ub.name AS updated_by_name
             FROM crm_list_views lv
             LEFT JOIN roles r ON lv.scope = 'role' AND r.id = lv.scope_id
             LEFT JOIN users u ON lv.scope = 'user' AND u.id = lv.scope_id
             LEFT JOIN users ub ON ub.id = lv.updated_by
             WHERE lv.tenant_id = ? AND lv.entity = ?
             ORDER BY FIELD(lv.scope, 'tenant', 'role', 'user'), r.label, u.name",
            [(int) Tenant::id(), $entity]
        );
    }

    /**
     * Κρατά μόνο έγκυρα κλειδιά. Μορφή:
     * ['columns' => [layout => [keys…]], 'filters' => [keys…], 'defaults' => [view, sort, dir, per_page], 'lock' => [columns, filters]]
     */
    public static function sanitize(string $entity, array $in): array
    {
        $d = self::definition($entity);
        $out = [];
        $cols = static function (array $in) use ($d): array {
            $o = [];
            foreach ($in as $lk => $keys) {
                if (!isset($d['layouts'][$lk]) || !is_array($keys)) {
                    continue;
                }
                $allowed = $d['layouts'][$lk]['columns'];
                $o[$lk] = array_values(array_unique(array_filter(array_map('strval', $keys), static fn ($k) => isset($allowed[$k]))));
            }
            return $o;
        };
        if ($c = $cols((array) ($in['columns'] ?? []))) {
            $out['columns'] = $c;
        }
        // Επιλογές που έκανε ο ίδιος ο χρήστης από τη λίστα (ισχύουν μόνο όσο δεν υπάρχει κλείδωμα)
        if ($c = array_filter($cols((array) ($in['personal']['columns'] ?? [])))) {
            $out['personal']['columns'] = $c;
        }
        if (isset($in['personal']['filters']) && is_array($in['personal']['filters'])) {
            $out['personal']['filters'] = array_values(array_unique(array_filter(array_map('strval', $in['personal']['filters']), static fn ($k) => isset($d['filters'][$k]))));
        }
        if (array_key_exists('filters', $in) && is_array($in['filters'])) {
            $out['filters'] = array_values(array_unique(array_filter(array_map('strval', $in['filters']), static fn ($k) => isset($d['filters'][$k]))));
        }
        $def = (array) ($in['defaults'] ?? []);
        if (isset($def['view']) && isset($d['views'][$def['view']])) {
            $out['defaults']['view'] = $def['view'];
        }
        if (isset($def['sort']) && isset($d['sorts'][$def['sort']])) {
            $out['defaults']['sort'] = $def['sort'];
        }
        if (isset($def['dir']) && in_array($def['dir'], ['asc', 'desc'], true)) {
            $out['defaults']['dir'] = $def['dir'];
        }
        if (isset($def['per_page']) && in_array((int) $def['per_page'], self::PER_PAGE, true)) {
            $out['defaults']['per_page'] = (int) $def['per_page'];
        }
        if (array_key_exists('avatar', $d['defaults'])) {
            if (isset($def['avatar']) && in_array((string) $def['avatar'], ['0', '1'], true)) {
                $out['defaults']['avatar'] = (int) $def['avatar'];
            }
            foreach (['co', 'br', 'sp', 'ct', 'dl'] as $lvl) {
                if (array_key_exists('sub_' . $lvl, $d['defaults']) && isset($def['sub_' . $lvl]) && is_array($def['sub_' . $lvl])) {
                    $allowed = self::subOptions($lvl);
                    $out['defaults']['sub_' . $lvl] = array_slice(array_values(array_unique(array_filter(
                        array_map('strval', $def['sub_' . $lvl]), static fn ($k) => isset($allowed[$k])
                    ))), 0, self::SUB_MAX);
                }
            }
        }
        foreach (['columns', 'filters'] as $lk) {
            if (!empty($in['lock'][$lk])) {
                $out['lock'][$lk] = true;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ εφαρμογή

    /** Ο ρόλος του μέλους στον οργανισμό */
    public static function roleOf(int $userId): ?int
    {
        return Tenant::memberRoleId($userId, Tenant::id());
    }

    /**
     * Οι ενεργές ρυθμίσεις για έναν χρήστη, με την προέλευση κάθε ενότητας.
     * @param bool $withUser false = χωρίς το επίπεδο χρήστη (τι κληρονομεί ο χρήστης)
     * @return array{config: array, source: array<string, string>, layers: array<string, ?array>}
     */
    public static function resolve(string $entity, ?int $userId = null, bool $withUser = true, ?int $roleId = null): array
    {
        $userId ??= (int) Auth::id();
        $roleId ??= self::roleOf($userId);
        $key = $entity . ':' . $userId . ':' . (int) $withUser . ':' . (int) $roleId . ':' . (int) Tenant::id();
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $cfg = self::base($entity);
        $source = [];
        foreach (array_keys($cfg['columns']) as $lk) {
            $source['columns.' . $lk] = 'default';
        }
        $source['filters'] = 'default';
        foreach (array_keys($cfg['defaults']) as $k) {
            $source['defaults.' . $k] = 'default';
        }
        $layers = [
            'tenant' => self::layer($entity, 'tenant', 0),
            'role'   => $roleId ? self::layer($entity, 'role', $roleId) : null,
            'user'   => $withUser && $userId ? self::layer($entity, 'user', $userId) : null,
        ];
        foreach ($layers as $scope => $layer) {
            if (!$layer) {
                continue;
            }
            $layer = self::sanitize($entity, $layer);
            foreach ($layer['columns'] ?? [] as $lk => $keys) {
                $cfg['columns'][$lk] = $keys;
                $source['columns.' . $lk] = $scope;
            }
            if ($scope === 'user' && empty($cfg['lock']['columns'])) {
                foreach ($layer['personal']['columns'] ?? [] as $lk => $keys) {
                    $cfg['columns'][$lk] = $keys;
                    $source['columns.' . $lk] = 'mine';
                }
            }
            if (array_key_exists('filters', $layer)) {
                $cfg['filters'] = $layer['filters'];
                $source['filters'] = $scope;
            }
            if ($scope === 'user' && empty($cfg['lock']['filters']) && isset($layer['personal']['filters'])) {
                $cfg['filters'] = $layer['personal']['filters'];
                $source['filters'] = 'mine';
            }
            foreach ($layer['defaults'] ?? [] as $k => $v) {
                $cfg['defaults'][$k] = $v;
                $source['defaults.' . $k] = $scope;
            }
            if ($scope !== 'user') {
                foreach ($layer['lock'] ?? [] as $lk => $on) {
                    if ($on) {
                        $cfg['lock'][$lk] = true;
                        $source['lock.' . $lk] = $scope;
                    }
                }
            }
        }
        return self::$cache[$key] = ['config' => $cfg, 'source' => $source, 'layers' => $layers];
    }

    /** Σύντομος βοηθός για τα views: ['cols' => [layout => keys], 'filters' => keys, 'defaults' => …, 'lock' => …] */
    public static function forCurrentUser(string $entity): array
    {
        // Αποθηκευμένες προβολές: είσοδος χωρίς φίλτρα → τελευταία/προεπιλεγμένη προβολή, και ρυθμίσεις της ενεργής
        SavedViews::entry($entity, self::DEFINITIONS[$entity]['url']);
        return SavedViews::apply($entity, self::resolve($entity)['config']);
    }

    /** Ορατή στήλη; */
    public static function showColumn(array $cfg, string $layout, string $key): bool
    {
        return in_array($key, $cfg['columns'][$layout] ?? [], true);
    }

    public static function showFilter(array $cfg, string $key): bool
    {
        return in_array($key, $cfg['filters'] ?? [], true);
    }

    public static function scopeLabel(string $scope): string
    {
        return ['default' => 'Προεπιλογή εφαρμογής', 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης', 'mine' => 'Δικές μου επιλογές'][$scope] ?? $scope;
    }
}
