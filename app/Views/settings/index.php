<?php
/**
 * Κέντρο ρυθμίσεων: όλες οι ρυθμίσεις της εφαρμογής σε ένα σημείο, οργανωμένες σε ενότητες.
 *  - Ρυθμίσεις συστήματος (settings.view / settings.edit): αποθηκεύονται εδώ.
 *  - Κατάλογος: σύνδεσμοι προς τις ρυθμίσεις οργανισμού, CRM, πλατφόρμας και λογαριασμού (όσες επιτρέπονται).
 * Αναζήτηση σε όλα, πλοήγηση ενοτήτων, μπάρα αποθήκευσης με αναίρεση, σήμανση αλλαγμένων από την προεπιλογή.
 *
 * @var bool $system  @var array $settings  @var array $defaults  @var bool $readonly  @var array $health  @var ?array $last
 */
$defaults ??= [];
$v = static fn (string $k) => (string) old($k, $settings[$k] ?? '');
$dis = $readonly ? 'disabled' : '';
$hasTenant = (bool) App\Core\Tenant::id();

// Σήμανση «αλλαγμένο από την προεπιλογή» + επαναφορά
$mod = static function (string $k) use ($settings, $defaults, $readonly): string {
    if (!isset($defaults[$k]) || (string) ($settings[$k] ?? '') === (string) $defaults[$k]) {
        return '';
    }
    $label = in_array($defaults[$k], ['0', '1'], true) ? ($defaults[$k] === '1' ? 'Ενεργό' : 'Ανενεργό') : $defaults[$k];
    return '<span class="st-mod" title="Διαφέρει από την προεπιλογή">αλλαγμένο</span>'
        . ($readonly ? '' : '<button type="button" class="link-btn st-reset" data-st-reset="' . e($k) . '" data-default="' . e($defaults[$k]) . '">Προεπιλογή: ' . e($label) . '</button>');
};
// Γραμμή ρύθμισης: [ετικέτα, βοήθεια] + έλεγχος
$row = static function (string $key, string $label, string $help, string $control, string $keywords = '') use ($mod): string {
    return '<div class="st-row" data-st-item data-st-key="' . e($key) . '" data-keywords="' . e(mb_strtolower($label . ' ' . $help . ' ' . $keywords)) . '">'
        . '<div class="st-row-text"><label for="st-' . e($key) . '">' . e($label) . '</label>' . ($help ? '<p>' . $help . '</p>' : '') . '<div class="st-row-meta">' . $mod($key) . '</div></div>'
        . '<div class="st-row-control">' . $control . field_error($key) . '</div></div>';
};
$switch = static fn (string $k) => '<span class="switch"><input type="checkbox" id="st-' . e($k) . '" name="' . e($k) . '" value="1" ' . ($v($k) === '1' ? 'checked' : '') . ' ' . $dis . '><i></i></span>';
$number = static fn (string $k, int $min, int $max, string $unit) => '<span class="st-num"><input class="input' . invalid($k) . '" type="number" id="st-' . e($k) . '" name="' . e($k) . '" value="' . e($v($k)) . '" min="' . $min . '" max="' . $max . '" ' . $dis . '><span class="st-unit">' . e($unit) . '</span></span>';

// Κατάλογος όλων των υπόλοιπων ρυθμίσεων: ομάδα => [href, icon, τίτλος, περιγραφή, δικαίωμα(α), λέξεις-κλειδιά]
$directory = [
    'Οργανισμός' => $hasTenant ? [
        ['/organization#members', 'users', 'Μέλη & ρόλοι', 'Προσκλήσεις, ρόλοι και πρόσβαση των μελών του οργανισμού.', 'org.members', 'χρήστες ομάδα πρόσκληση'],
        ['/organization#settings', 'briefcase', 'Στοιχεία εταιρείας', 'Επωνυμία, ΑΦΜ, ΔΟΥ, διεύθυνση, IBAN και νόμισμα.', 'org.settings', 'αφμ λογότυπο iban νόμισμα παραστατικά'],
        ['/settings/notifications', 'megaphone', 'Ειδοποιήσεις & ανακοινώσεις', 'Προεπιλογές ειδοποιήσεων, υποχρεωτικές κατηγορίες και ανακοινώσεις προς τα μέλη.', 'org.notifications.manage', 'ειδοποιήσεις notifications ανακοινώσεις announcements κουδούνι υπενθυμίσεις'],
        ['/settings/modules', 'layers', 'Ενότητες εφαρμογής', 'Ενεργοποίηση ή απόκρυψη ενοτήτων: Τιμολόγηση, Μηνύματα, SoftiAI, ΑΑΔΕ / ΓΕΜΗ.', 'org.settings', 'ενότητες modules τιμολόγηση μηνύματα chat softiai ai αααδε γεμη απενεργοποίηση'],
        ['/settings/history?scope=org', 'clock', 'Ιστορικό ρυθμίσεων οργανισμού', 'Αλλαγές στις ρυθμίσεις του οργανισμού, με επαναφορά.', 'org.settings', 'ιστορικό αλλαγές επαναφορά restore ρυθμίσεις'],
        ['/settings/appearance#org', 'sun', 'Εμφάνιση & περιοχή', 'Λογότυπο και χρώμα του οργανισμού, μορφή ημερομηνίας, ώρας και ποσών.', 'org.settings', 'εμφάνιση λογότυπο logo χρώμα brand μορφή ημερομηνία ώρα αριθμοί ποσά νόμισμα'],
        ['/settings/uploads#org', 'folder', 'Αρχεία & ανεβάσματα', 'Μέγεθος, πλήθος και τύποι αρχείων στις εγγραφές και στο chat, και χώρος του οργανισμού.', 'org.settings', 'αρχεία ανέβασμα upload μέγεθος τύποι καταλήξεις συνημμένα chat χώρος quota'],
    ] : [],
    'Τιμολόγηση' => $hasTenant ? [
        ['/crm/billing/settings#numbering', 'list', 'Αρίθμηση', 'Προθέματα και ψηφία προσφορών/τιμολογίων, με προεπισκόπηση.', 'crm.billing.customize', 'σειρά αριθμός πρόθεμα'],
        ['/crm/billing/settings#defaults', 'settings', 'Προεπιλογές', 'ΦΠΑ, μονάδα, ισχύς προσφοράς, προθεσμία πληρωμής, IBAN.', 'crm.billing.customize', 'φπα λήξη ισχύς'],
        ['/crm/billing/settings#texts', 'file', 'Σημειώσεις & όροι', 'Κείμενα ανά τύπο εγγράφου και υποσέλιδο.', 'crm.billing.customize', 'όροι υποσέλιδο σημειώσεις'],
        ['/crm/billing/settings#vat', 'filter', 'ΦΠΑ & μονάδες', 'Συντελεστές ΦΠΑ και μονάδες μέτρησης.', 'crm.billing.customize', 'φπα συντελεστές μονάδες'],
        ['/crm/billing/settings#payments', 'dollar', 'Τρόποι πληρωμής', 'Επιλογές στην καταχώριση πληρωμής.', 'crm.billing.customize', 'πληρωμή είσπραξη κατάθεση'],
        ['/crm/billing/settings#rules', 'shield', 'Κανόνες', 'Υποχρεωτικός πελάτης, μέγιστη έκπτωση, λήξη προσφορών κ.ά.', 'crm.billing.customize', 'έκπτωση λήξη κανόνες'],
        ['/crm/billing/settings#fields', 'columns', 'Πεδία προσφορών & τιμολογίων', 'Δικά σας πεδία στα έγγραφα.', 'crm.billing.customize', 'custom fields πεδία'],
        ['/crm/billing/settings#permissions', 'key', 'Δικαιώματα τιμολόγησης', 'Τι μπορεί να κάνει κάθε ρόλος σε προσφορές και τιμολόγια.', 'crm.billing.customize', 'ρόλοι δικαιώματα έκδοση ακύρωση'],
    ] : [],
    // Designer: ό,τι αλλάζει την εμφάνιση και τη συμπεριφορά των σελίδων
    'Designer' => $hasTenant ? [
        ['/crm/settings#fields', 'list', 'Δικά σας πεδία', 'Επιπλέον πεδία για πελάτες, υποκαταστήματα, χώρους, επαφές και ευκαιρίες.', 'crm.customize', 'custom fields πεδία φόρμες'],
        ['/crm/record-layouts', 'layout', 'Διατάξεις σελίδας', 'Καρτέλες, ενότητες και πεδία της σελίδας κάθε εγγραφής ανά οργανισμό, ρόλο, χρήστη· κανόνες αυτόματης επιλογής.', 'crm.customize', 'layouts διάταξη καρτέλες tabs ενότητες σελίδα εγγραφής πελάτη'],
        ['/crm/action-buttons', 'zap', 'Κουμπιά ενεργειών', 'Δικά σας κουμπιά στις εγγραφές: σύνδεσμοι, εργασίες, αλλαγή πεδίων, webhooks, αυτοματισμοί, ενέργειες PHP από το repository.', 'crm.customize', 'buttons κουμπιά ενέργειες actions webhook php javascript custom'],
        ['/crm/saved-views', 'layers', 'Προβολές λίστας', 'Αποθηκευμένες προβολές (στήλες, φίλτρα, ταξινόμηση) ανά οργανισμό, ρόλο, χρήστη· κλείδωμα και προεπιλογές.', 'crm.customize', 'saved views προβολές λίστες φίλτρα κοινές'],
        ['/crm/navigation', 'external', 'Πλοήγηση & καρτέλες', 'Καρτέλες εφαρμογής και πώς ανοίγουν οι εγγραφές.', 'crm.customize', 'tabs νέα καρτέλα σύνδεσμοι'],
    ] : [],
    'CRM' => $hasTenant ? [
        ['/crm/settings#pipelines', 'columns', 'Pipelines & στάδια', 'Στάδια πωλήσεων, πιθανότητες και προεπιλεγμένο pipeline.', 'crm.customize', 'ευκαιρίες πωλήσεις kanban'],
        ['/crm/settings#lists', 'filter', 'Λίστες τιμών', 'Πηγές, κλάδοι, λόγοι απώλειας, τύποι χώρων, νομοί, αμοιβολόγια, status on going και εξορμήσεις.', 'crm.customize', 'dropdown επιλογές κλάδος πηγή νομός αμοιβολόγιο status εξόρμηση'],
        ['/crm/settings#tags', 'tag', 'Ετικέτες', 'Χρώματα, μετονομασία και συγχώνευση ετικετών.', 'crm.customize', 'tags'],
        ['/crm/settings#teams', 'users', 'Ομάδες πωλήσεων', 'Ομάδες και μέλη για ορατότητα και αναφορές.', 'crm.customize', 'teams'],
        ['/crm/search-settings', 'search', 'Αναζήτηση πελάτη', 'Πού και πώς ψάχνει το πεδίο «Πελάτης»: πελάτες, υποκαταστήματα, χώροι, πεδία, Greeklish.', 'crm.customize', 'αναζήτηση lookup διακριτικός τίτλος υποκατάστημα χώρος greeklish'],
        ['/crm/automations', 'zap', 'Αυτοματισμοί', 'Κανόνες που εκτελούνται σε γεγονότα του CRM.', 'crm.automations.manage', 'workflow κανόνες'],
    ] : [],
    'Tickets υποστήριξης' => $hasTenant && App\Core\Modules::enabled('tickets') ? array_values(array_filter(array_map(
        static fn ($k, $s) => in_array($k, App\Controllers\TicketSettingsController::READY, true)
            ? ['/settings/tickets' . ($k !== '' ? '/' . $k : ''), $s[0], $s[1], $s[2], 'tickets.settings', 'tickets helpdesk υποστήριξη αιτήματα ' . $k]
            : null,
        array_keys(App\Controllers\TicketSettingsController::SECTIONS),
        App\Controllers\TicketSettingsController::SECTIONS
    ))) : [],
    // Ευρετήρια & φίλτρα: δικό τους μενού, μία σελίδα ανά λίστα
    'Ευρετήρια & φίλτρα' => $hasTenant && can('crm.customize') ? array_values(array_map(
        static fn ($k, $d) => ['/crm/list-views?entity=' . $k, $d['icon'], $d['label'], 'Στήλες, φίλτρα, ταξινόμηση και προεπιλογές της λίστας «' . $d['label'] . '» ανά οργανισμό, ρόλο, χρήστη.', 'crm.customize', 'ευρετήριο στήλες φίλτρα λίστες προβολές ' . $k],
        array_keys(\App\Crm\ListViews::entities()),
        \App\Crm\ListViews::entities()
    )) : [],
    'Πλατφόρμα' => array_merge([
        ['/tenants', 'globe', 'Οργανισμοί', 'Όλοι οι οργανισμοί της πλατφόρμας (multi-tenant).', 'tenants.view', 'tenants'],
        ['/users', 'user', 'Χρήστες', 'Λογαριασμοί, κατάσταση, επαναφορά κωδικού.', 'users.view', 'accounts'],
        ['/settings/security-policy', 'shield', 'Πολιτικές ασφαλείας', 'Κανόνες κωδικών, υποχρεωτικό 2FA ανά ρόλο, πρόσβαση με IP και ωράριο, συντήρηση και ανακοινώσεις.', 'settings.view', 'ασφάλεια κωδικός password λήξη ιστορικό 2fa δύο βημάτων ip ωράριο πρόσβαση συντήρηση maintenance ανακοίνωση banner'],
        ['/settings/history', 'clock', 'Ιστορικό ρυθμίσεων', 'Ποιος άλλαξε ποια ρύθμιση και πότε, με επαναφορά της προηγούμενης τιμής.', 'settings.view', 'ιστορικό αλλαγές επαναφορά restore audit ρυθμίσεις'],
        ['/settings/mail', 'mail', 'Αποστολή email', 'SMTP ή Microsoft 365, δοκιμαστικό email· για επαναφορά κωδικού, προσκλήσεις και σύνοψη ειδοποιήσεων.', 'settings.view', 'email smtp mail microsoft 365 αποστολή δοκιμή επαναφορά κωδικού πρόσκληση σύνοψη digest'],
        ['/settings/status', 'activity', 'Κατάσταση συστήματος', 'Cron, μέγεθος βάσης και αρχείων, PHP και πρόσφατα σφάλματα.', 'settings.view', 'κατάσταση status cron βάση μέγεθος χώρος δίσκος php σφάλματα errors log υγεία'],
        ['/settings/import', 'upload', 'Εισαγωγή ρυθμίσεων', 'Φόρτωση αρχείου εξαγωγής με προεπισκόπηση των αλλαγών.', 'settings.edit', 'εισαγωγή import εξαγωγή export json μεταφορά'],
        ['/settings/appearance#platform', 'sun', 'Εμφάνιση & περιοχή (γενικά)', 'Λογότυπο, favicon, χρώμα, προεπιλεγμένο θέμα, σελίδα σύνδεσης, ζώνη ώρας και μορφές.', 'settings.view', 'εμφάνιση λογότυπο logo favicon χρώμα brand θέμα dark σκούρο σύνδεση login ζώνη ώρας timezone μορφή ημερομηνία'],
        ['/settings/uploads#global', 'folder', 'Αρχεία & ανεβάσματα (γενικά)', 'Γενικά όρια αρχείων, χώρος ανά οργανισμό και φάκελος αποθήκευσης στον διακομιστή.', 'settings.view', 'αρχεία ανέβασμα upload μέγεθος τύποι φάκελος αποθήκευσης storage path quota'],
        ['/roles', 'shield', 'Ρόλοι', 'Ρόλοι και επίπεδα πρόσβασης.', 'roles.view', 'roles'],
        ['/permissions', 'key', 'Δικαιώματα', 'Πίνακας δικαιωμάτων ανά ρόλο.', 'permissions.view', 'permissions matrix'],
        ['/audit', 'activity', 'Καταγραφή ενεργειών', 'Ποιος έκανε τι και πότε.', 'audit.view', 'audit log ιστορικό'],
    ], $hasTenant ? [
        ['/crm/menu', 'menu', 'Μενού εφαρμογής', 'Ομάδες, σειρά, ονόματα και κρυφές σελίδες του μενού ανά οργανισμό, ρόλο, χρήστη.', 'org.menu', 'menu builder πλαϊνό μενού sidebar'],
    ] : []),
    'Ενσωματώσεις' => array_merge([
        ['/settings/microsoft', 'key', 'Microsoft 365', 'Σύνδεση με Microsoft, εφαρμογή Entra και connector Email / Ημερολογίου Outlook.', 'settings.view', 'microsoft outlook office 365 entra azure sso login email calendar'],
        ['/m365', 'link', 'Ο λογαριασμός μου Microsoft', 'Συνδέστε το δικό σας Microsoft 365 για Email και Ημερολόγιο.', ['m365.connect', 'm365.mail', 'm365.calendar'], 'microsoft outlook email ημερολόγιο σύνδεση'],
        ['/settings/ai', 'sparkles', 'SoftiAI', 'Κλειδί API της Anthropic, μοντέλο Claude και χρήση του SoftiAI.', 'settings.view', 'ai claude anthropic τεχνητή νοημοσύνη βοηθός σύνοψη api key'],
    ], $hasTenant ? [
        ...(App\Core\Modules::enabled('registry') ? [
        ['/crm/registry/settings', 'database', 'ΑΑΔΕ & ΓΕΜΗ', 'Άντληση στοιχείων πελατών από το μητρώο της ΑΑΔΕ και το ΓΕΜΗ με βάση τον ΑΦΜ.', 'crm.customize', 'aade gemi αφμ μητρώο taxisnet wsdl γεμη ααδε κωδικοί ειδικής χρήσης api_key'],
        ['/crm/registry/bulk', 'refresh', 'Μαζική ενημέρωση πελατών', 'Ενημέρωση πολλών πελατών μαζί από ΑΑΔΕ και ΓΕΜΗ, με πρόοδο και αποτελέσματα.', 'crm.companies.edit', 'aade gemi μαζική ενημέρωση αφμ μητρώο συγχρονισμός'],
        ] : []),
        ['/crm/webhooks', 'webhook', 'Webhooks & API', 'Ειδοποιήσεις προς εξωτερικά συστήματα.', 'crm.webhooks.manage', 'integration ενσωμάτωση webhooks api'],
    ] : []),
    'Ο λογαριασμός μου' => [
        ['/profile#account', 'user', 'Προσωπικά στοιχεία', 'Όνομα, email, φωτογραφία.', null, 'προφίλ'],
        ['/profile#security', 'lock', 'Κωδικός & 2FA', 'Αλλαγή κωδικού και έλεγχος δύο βημάτων.', null, 'password authenticator ασφάλεια'],
        ['/preferences', 'user', 'Οι προτιμήσεις μου', 'Θέμα, πυκνότητα, κίνηση και σελίδα που ανοίγει μετά τη σύνδεση.', null, 'προτιμήσεις θέμα dark σκούρο φωτεινό πυκνότητα συμπαγής κίνηση αρχική σελίδα'],
        ['/notifications/settings', 'bell', 'Ειδοποιήσεις', 'Τι ειδοποιήσεις λαμβάνετε, ειδοποιήσεις browser, ήχος και ώρες ησυχίας.', null, 'ειδοποιήσεις notifications browser ήχος ησυχία κουδούνι'],
        ['/profile#sessions', 'server', 'Συνδεδεμένες συσκευές', 'Ενεργές συνεδρίες και αποσύνδεση συσκευών.', null, 'sessions'],
        ['/profile#permissions', 'key', 'Τα δικαιώματά μου', 'Τι μπορείτε να κάνετε και γιατί.', null, ''],
        ['/profile#api', 'key', 'API tokens', 'Προσωπικά tokens για το REST API.', 'api.access', 'token'],
    ],
];
$dirIcons = ['Οργανισμός' => 'briefcase', 'Τιμολόγηση' => 'receipt', 'Designer' => 'layout', 'CRM' => 'trending', 'Ευρετήρια & φίλτρα' => 'columns', 'Πλατφόρμα' => 'globe', 'Ενσωματώσεις' => 'link', 'Ο λογαριασμός μου' => 'user'];
$allowed = static fn ($perm) => !$perm || (is_array($perm) ? can_any($perm) : can($perm));
foreach ($directory as $g => $items) {
    $directory[$g] = array_values(array_filter($items, static fn ($i) => $allowed($i[4])));
}
$directory = array_filter($directory);
$slug = static fn (string $g) => 'dir-' . substr(md5($g), 0, 6);

// Ενότητες συστήματος
$sections = $system ? [
    'overview'     => ['activity', 'Επισκόπηση'],
    'general'      => ['settings', 'Γενικά'],
    'registration' => ['user-plus', 'Εγγραφές & λογαριασμοί'],
    'security'     => ['shield', 'Ασφάλεια'],
    'integrations' => ['webhook', 'Ενσωματώσεις'],
    'data'         => ['database', 'Δεδομένα & συντήρηση'],
    'system'       => ['server', 'Περιβάλλον'],
] : [];
$score = $health ? (int) round(array_sum(array_map(static fn ($h) => ['ok' => 1, 'warn' => .5, 'bad' => 0][$h[0]], $health)) / count($health) * 100) : 0;
$modCount = count(array_filter(array_keys($defaults), static fn ($k) => (string) ($settings[$k] ?? '') !== (string) $defaults[$k]));
?>
<div class="page-header st-header">
    <div>
        <h1>Ρυθμίσεις</h1>
        <p class="subtitle">Όλες οι ρυθμίσεις της εφαρμογής σε ένα σημείο<?= $readonly && $system ? ' · <span class="badge badge-muted">' . icon('lock', 11) . ' μόνο ανάγνωση</span>' : '' ?></p>
    </div>
    <div class="actions">
        <div class="search-box st-search">
            <?= icon('search', 16) ?>
            <input class="input" type="search" placeholder="Αναζήτηση ρύθμισης…" data-st-search aria-label="Αναζήτηση ρυθμίσεων" autocomplete="off">
            <kbd class="st-kbd">/</kbd>
        </div>
        <?php if ($system): ?>
            <a class="btn btn-ghost" href="<?= url('/settings/export') ?>" title="Λήψη των ρυθμίσεων συστήματος ως JSON"><?= icon('download', 16) ?> <span class="hide-mobile">Εξαγωγή</span></a>
            <?php if (can('settings.edit')): ?><a class="btn btn-ghost" href="<?= url('/settings/import') ?>" title="Εισαγωγή ρυθμίσεων από αρχείο JSON"><?= icon('upload', 16) ?> <span class="hide-mobile">Εισαγωγή</span></a><?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="st-layout">
    <nav class="st-nav" aria-label="Ενότητες ρυθμίσεων" data-st-nav>
        <div class="st-nav-tools" data-st-navtools>
            <div class="st-nav-filter"><?= icon('filter', 14) ?><input type="search" placeholder="Φίλτρο μενού…" aria-label="Φίλτρο μενού" data-st-navq autocomplete="off"></div>
            <button type="button" class="st-nav-tool" data-st-all="collapse" title="Σύμπτυξη όλων"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m7 20 5-5 5 5M7 4l5 5 5-5"/></svg></button>
            <button type="button" class="st-nav-tool" data-st-all="expand" title="Ανάπτυξη όλων"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m7 15 5 5 5-5M7 9l5-5 5 5"/></svg></button>
        </div>
        <div class="st-nav-group st-nav-extra" data-st-favs hidden>
            <span class="st-nav-title"><?= icon('star', 12) ?> Αγαπημένα</span>
            <div class="st-nav-subs" data-st-favlist></div>
        </div>
        <div class="st-nav-group st-nav-extra" data-st-recent hidden>
            <span class="st-nav-title"><?= icon('clock', 12) ?> Πρόσφατα</span>
            <div class="st-nav-subs" data-st-recentlist></div>
        </div>
        <?php foreach ($directory as $g => $items): ?>
            <div class="st-nav-group" data-st-group="<?= $slug($g) ?>">
                <div class="st-nav-row">
                    <a href="#<?= $slug($g) ?>" class="st-nav-head" data-st-link="<?= $slug($g) ?>"><?= icon($dirIcons[$g] ?? 'grid', 16) ?><span><?= e($g) ?></span><b class="st-nav-count"><?= count($items) ?></b></a>
                    <button type="button" class="st-nav-tog" data-st-tog aria-expanded="true" aria-label="Σύμπτυξη/ανάπτυξη «<?= e($g) ?>»"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg></button>
                </div>
                <div class="st-nav-subs" data-st-subs>
                    <?php foreach ($items as [$href, $ic, $t]): ?>
                        <a href="<?= url($href) ?>" class="st-nav-sub" data-st-page data-st-key="<?= e($href) ?>" data-st-icon="<?= e($ic) ?>" title="<?= e($t) ?>"><span class="st-nav-ic"><?= icon($ic, 14) ?></span><span><?= e($t) ?></span><span class="st-nav-star" data-st-star role="button" title="Αγαπημένο"><?= icon('star', 13) ?></span></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($sections): ?>
            <div class="st-nav-group" data-st-group="system">
                <div class="st-nav-row">
                    <span class="st-nav-title">Σύστημα</span>
                    <button type="button" class="st-nav-tog" data-st-tog aria-expanded="true" aria-label="Σύμπτυξη/ανάπτυξη «Σύστημα»"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg></button>
                </div>
                <div class="st-nav-subs" data-st-subs>
                <?php foreach ($sections as $id => [$ic, $label]): ?>
                    <a href="#<?= $id ?>" data-st-link="<?= $id ?>"><?= icon($ic, 16) ?><span><?= e($label) ?></span><?php if ($id === 'overview'): ?><b class="st-nav-score st-score-<?= $score >= 85 ? 'ok' : ($score >= 60 ? 'warn' : 'bad') ?>"><?= $score ?></b><?php endif; ?></a>
                <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </nav>

    <div class="st-main">
        <div class="st-empty card" data-st-empty hidden>
            <?= icon('search', 28) ?>
            <h3>Δεν βρέθηκε ρύθμιση</h3>
            <p class="muted">Δοκιμάστε άλλη λέξη, π.χ. «κωδικός», «τιμολόγια», «στήλες».</p>
        </div>

        <!-- Ρυθμίσεις εφαρμογής (πρώτες, πριν τις ρυθμίσεις συστήματος) -->
        <?php foreach ($directory as $g => $items): ?>
            <section class="st-section st-dir" id="<?= $slug($g) ?>" data-st-section>
                <div class="st-section-head is-plain"><span class="st-section-icon"><?= icon($dirIcons[$g] ?? 'grid', 18) ?></span><div><h2><?= e($g) ?></h2></div></div>
                <div class="st-dir-grid">
                    <?php foreach ($items as [$href, $ic, $t, $d, , $kw]): ?>
                        <a class="card st-dir-item" href="<?= url($href) ?>" data-st-item data-keywords="<?= e(mb_strtolower($g . ' ' . $t . ' ' . $d . ' ' . $kw)) ?>">
                            <span class="st-dir-icon"><?= icon($ic, 18) ?></span>
                            <span class="st-dir-text"><strong><?= e($t) ?></strong><small><?= e($d) ?></small></span>
                            <span class="st-dir-go"><?= icon('chevron', 14) ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if ($g === 'Ο λογαριασμός μου'): ?>
                        <button type="button" class="card st-dir-item" data-theme-toggle data-st-item data-keywords="θέμα σκούρο φωτεινό dark light εμφάνιση">
                            <span class="st-dir-icon"><span class="theme-light"><?= icon('moon', 18) ?></span><span class="theme-dark"><?= icon('sun', 18) ?></span></span>
                            <span class="st-dir-text"><strong>Θέμα εμφάνισης</strong><small>Εναλλαγή φωτεινού / σκούρου θέματος σε αυτή τη συσκευή.</small></span>
                        </button>
                    <?php endif; ?>
                </div>
            </section>
        <?php endforeach; ?>

        <?php if ($system): ?>
        <!-- Επισκόπηση -->
        <section class="st-section" id="overview" data-st-section>
            <div class="st-overview">
                <div class="card st-health">
                    <div class="st-health-score st-score-<?= $score >= 85 ? 'ok' : ($score >= 60 ? 'warn' : 'bad') ?>" style="--p:<?= $score ?>">
                        <svg viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="15.9" class="trk"/><circle cx="18" cy="18" r="15.9" class="val" pathLength="100" stroke-dasharray="<?= $score ?> 100"/></svg>
                        <div><strong><?= $score ?></strong><small>/100</small></div>
                    </div>
                    <div class="st-health-body">
                        <h3>Έλεγχος ασφαλείας</h3>
                        <ul class="st-checks">
                            <?php foreach ($health as [$st, $t, $d, $sec]): ?>
                                <li class="st-check is-<?= $st ?>" data-st-item data-keywords="<?= e(mb_strtolower($t . ' ' . $d . ' ασφάλεια έλεγχος')) ?>">
                                    <span class="st-check-dot"><?= icon($st === 'ok' ? 'check' : 'alert', 12) ?></span>
                                    <span><strong><?= e($t) ?></strong> <span class="muted"><?= e($d) ?></span></span>
                                    <?php if ($st !== 'ok'): ?><a href="#<?= e($sec) ?>" class="link-btn">Διόρθωση</a><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <div class="st-kpis">
                    <div class="card st-kpi"><span>Αλλαγμένες ρυθμίσεις</span><strong><?= $modCount ?> <small>/ <?= count($defaults) ?></small></strong><small class="muted">σε σχέση με την προεπιλογή</small></div>
                    <div class="card st-kpi"><span>Τελευταία αλλαγή</span>
                        <?php if ($last): ?><strong title="<?= e(format_date($last['created_at'])) ?>"><?= e(time_ago($last['created_at'])) ?></strong><small class="muted">από <?= e($last['name'] ?: 'σύστημα') ?></small>
                        <?php else: ?><strong>—</strong><small class="muted">καμία καταγεγραμμένη</small><?php endif; ?>
                    </div>
                    <div class="card st-kpi"><span>Καταγραφές ενεργειών</span><strong><?= number_el((int) $stats['audit']) ?></strong><small class="muted">διατήρηση <?= (int) $settings['audit_retention_days'] ?> ημέρες</small></div>
                </div>
            </div>
        </section>

        <form method="post" action="<?= url('/settings') ?>" id="st-form" data-st-form novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="_section" value="" data-st-current>

            <section class="card st-section" id="general" data-st-section>
                <div class="st-section-head"><span class="st-section-icon"><?= icon('settings', 18) ?></span><div><h2>Γενικά</h2><p>Ταυτότητα της εφαρμογής.</p></div></div>
                <?= $row('app_name', 'Όνομα εφαρμογής', 'Εμφανίζεται στην κεφαλίδα, στον τίτλο του browser και στα email.',
                    '<input class="input' . invalid('app_name') . '" id="st-app_name" name="app_name" maxlength="60" value="' . e($v('app_name')) . '" ' . $dis . '>', 'brand τίτλος') ?>
            </section>

            <section class="card st-section" id="registration" data-st-section>
                <div class="st-section-head"><span class="st-section-icon"><?= icon('user-plus', 18) ?></span><div><h2>Εγγραφές & λογαριασμοί</h2><p>Ποιος μπορεί να αποκτήσει πρόσβαση και με ποιον ρόλο.</p></div></div>
                <?= $row('allow_registration', 'Δημόσια εγγραφή', 'Οι επισκέπτες μπορούν να δημιουργήσουν λογαριασμό από τη σελίδα σύνδεσης.', $switch('allow_registration'), 'signup register') ?>
                <?= $row('registration_approval', 'Απαιτείται έγκριση', 'Οι νέοι λογαριασμοί ξεκινούν «σε αναμονή» μέχρι να τους εγκρίνει διαχειριστής.', $switch('registration_approval'), 'pending') ?>
                <?= $row('allow_tenant_signup', 'Οι χρήστες δημιουργούν οργανισμούς', 'Κάθε χρήστης μπορεί να ανοίξει δικό του οργανισμό CRM και γίνεται ιδιοκτήτης του.', $switch('allow_tenant_signup'), 'tenant multi-tenant') ?>
                <?php
                $roleSel = '<select class="input' . invalid('default_role') . '" id="st-default_role" name="default_role" ' . $dis . '>';
                foreach ($roles as $r) {
                    $roleSel .= '<option value="' . e($r['name']) . '"' . ($v('default_role') === $r['name'] ? ' selected' : '') . '>' . e($r['label']) . '</option>';
                }
                $roleSel .= '</select>';
                ?>
                <?= $row('default_role', 'Ρόλος νέων χρηστών', 'Ο ρόλος πλατφόρμας που παίρνει αυτόματα κάθε νέος λογαριασμός.', $roleSel, 'default role') ?>
            </section>

            <section class="card st-section" id="security" data-st-section>
                <div class="st-section-head"><span class="st-section-icon"><?= icon('shield', 18) ?></span><div><h2>Ασφάλεια</h2><p>Κωδικοί, συνεδρίες και προστασία από επιθέσεις.</p></div></div>
                <?= $row('password_min_length', 'Ελάχιστο μήκος κωδικού', 'Ισχύει σε νέους κωδικούς και αλλαγές. Προτείνονται 10+ χαρακτήρες. <span class="st-pw" data-st-pw></span>', $number('password_min_length', 6, 64, 'χαρακτ.'), 'password κωδικός') ?>
                <?= $row('session_idle_minutes', 'Λήξη συνεδρίας λόγω αδράνειας', 'Αποσύνδεση μετά από τόσα λεπτά χωρίς δραστηριότητα. 0 = χωρίς όριο.', $number('session_idle_minutes', 0, 1440, 'λεπτά'), 'session timeout αποσύνδεση') ?>
                <?= $row('login_max_attempts', 'Μέγιστες αποτυχημένες προσπάθειες', 'Μετά από τόσες λανθασμένες συνδέσεις ο λογαριασμός κλειδώνει προσωρινά.', $number('login_max_attempts', 1, 50, 'φορές'), 'brute force login') ?>
                <?= $row('lockout_minutes', 'Διάρκεια κλειδώματος', 'Πόσο μένει κλειδωμένος ο λογαριασμός μετά τις αποτυχίες.', $number('lockout_minutes', 1, 1440, 'λεπτά'), 'lockout') ?>
            </section>

            <section class="card st-section" id="integrations" data-st-section>
                <div class="st-section-head"><span class="st-section-icon"><?= icon('webhook', 18) ?></span><div><h2>Ενσωματώσεις</h2><p>Επικοινωνία με εξωτερικά συστήματα.</p></div></div>
                <?= $row('webhooks_allow_private', 'Webhooks προς ιδιωτικό δίκτυο', 'Επιτρέπει διευθύνσεις localhost / 10.x / 192.168.x. <strong>Μόνο για τοπική ανάπτυξη</strong> — ανοίγει κίνδυνο SSRF.', $switch('webhooks_allow_private'), 'ssrf localhost api') ?>
            </section>

            <section class="card st-section" id="data" data-st-section>
                <div class="st-section-head"><span class="st-section-icon"><?= icon('database', 18) ?></span><div><h2>Δεδομένα & συντήρηση</h2><p>Πόσο κρατάμε το ιστορικό και καθαρισμός παλιών δεδομένων.</p></div></div>
                <?= $row('audit_retention_days', 'Διατήρηση καταγραφής ενεργειών', 'Καταγραφές παλαιότερες από αυτό διαγράφονται στον καθαρισμό.', $number('audit_retention_days', 7, 3650, 'ημέρες'), 'audit log ιστορικό') ?>
                <div class="st-row" data-st-item data-keywords="καθαρισμός συντήρηση purge διαγραφή παλιά δεδομένα συνεδρίες">
                    <div class="st-row-text">
                        <label>Καθαρισμός παλιών δεδομένων</label>
                        <p>Διαγράφει οριστικά καταγραφές εκτός περιόδου διατήρησης, προσπάθειες σύνδεσης &gt; 30 ημερών και ανενεργές συνεδρίες.</p>
                        <div class="st-row-meta"><span class="muted small"><?= number_el((int) $stats['attempts']) ?> προσπάθειες σύνδεσης · <?= number_el((int) $stats['dead_sessions']) ?> ανενεργές συνεδρίες</span></div>
                    </div>
                    <div class="st-row-control">
                        <?php if (!$readonly): ?><button type="submit" form="st-purge" class="btn btn-ghost" data-confirm="Να διαγραφούν οριστικά τα παλιά δεδομένα;"><?= icon('trash', 16) ?> Καθαρισμός</button><?php else: ?><span class="muted small">Μόνο διαχειριστές</span><?php endif; ?>
                    </div>
                </div>
            </section>

            <?php if (!$readonly): ?>
                <div class="st-savebar" data-st-savebar hidden role="region" aria-label="Μη αποθηκευμένες αλλαγές">
                    <span class="st-savebar-text"><?= icon('alert', 16) ?> <span data-st-dirty-text>Μη αποθηκευμένες αλλαγές</span></span>
                    <div class="st-savebar-actions">
                        <button type="button" class="btn btn-ghost" data-st-discard>Αναίρεση</button>
                        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
                    </div>
                </div>
            <?php endif; ?>
        </form>
        <?php if (!$readonly): ?><form method="post" action="<?= url('/settings/purge') ?>" id="st-purge" hidden><?= csrf_field() ?></form><?php endif; ?>

        <section class="card st-section" id="system" data-st-section>
            <div class="st-section-head"><span class="st-section-icon"><?= icon('server', 18) ?></span><div><h2>Περιβάλλον</h2><p>Πληροφορίες εγκατάστασης (μόνο ανάγνωση).</p></div></div>
            <div class="st-env" data-st-item data-keywords="php mysql mariadb έκδοση ζώνη ώρας https περιβάλλον server">
                <?php foreach ($env as $k => $val): ?>
                    <div class="st-env-item"><span><?= e($k) ?></span><strong><?= e($val) ?></strong></div>
                <?php endforeach; ?>
                <div class="st-env-item"><span>Εγγραφές καταγραφής</span><strong><?= number_el((int) $stats['audit']) ?></strong></div>
            </div>
        </section>
        <?php endif; ?>

    </div>
</div>
