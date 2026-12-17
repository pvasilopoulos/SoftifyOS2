<?php
use App\Core\Auth;
use App\Core\Session;

$me = Auth::user();
$impersonator = Auth::impersonator();
$appName = setting('app_name', 'SoftifyOS');

$tenant = App\Core\Tenant::current();
$memberships = App\Core\Tenant::memberships((int) $me['id']);
$crm = $tenant !== null;
$navPrefs = App\Crm\NavPrefs::forClient();

// Προεπιλεγμένο μενού της εφαρμογής (ορίζεται στο MenuBuilder)
[$nav, $navGroupIcons] = App\Crm\MenuBuilder::defaultNav($crm);
$navAllowed = static fn ($perm) => !$perm || (is_array($perm) ? can_any($perm) : can($perm));
// Οι σελίδες ρυθμίσεων (εκτός μενού) φωτίζουν το «Ρυθμίσεις»
$onSettingsPage = (bool) array_filter(App\Crm\MenuBuilder::settingsPages($crm), static fn ($p) => is_active($p[0]));
$navActive = static function (string $href) use ($onSettingsPage): bool {
    if (!str_starts_with($href, '/')) {
        return false;
    }
    if ($href === '/crm') {
        return current_path() === '/crm';
    }
    // Οι αναφορές tickets έχουν δικό τους στοιχείο μενού
    if ($href === '/tickets' && is_active('/tickets/reports')) {
        return false;
    }
    // Στοιχεία με query (π.χ. /crm/products?type=service): ενεργά μόνο όταν ταιριάζουν και οι παράμετροι
    if (str_contains($href, '?')) {
        parse_str((string) parse_url($href, PHP_URL_QUERY), $q);
        return current_path() === strtok($href, '?') && array_intersect_assoc(array_map('strval', $q), array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', array_intersect_key($_GET, $q))) === $q;
    }
    return is_active($href) || ($href === '/settings' && $onSettingsPage);
};
$navHref = static fn (string $href) => str_starts_with($href, '/') ? url($href) : $href;
// Μενού από το menu builder (οργανισμός → ρόλος → χρήστης)· τα δικαιώματα ισχύουν πάντα
$menuState = $crm ? App\Crm\MenuBuilder::resolve() : ['menu' => null, 'source' => 'default', 'locked' => false];
$navGroups = App\Crm\MenuBuilder::apply($nav, $navGroupIcons, $menuState['menu']);
// Για το command palette
$paletteNav = [];
foreach ($nav as $section => $items) {
    foreach ($items as [$href, $ic, $label, $perm]) {
        if ($navAllowed($perm)) {
            $paletteNav[] = ['title' => $label, 'subtitle' => $section, 'url' => url($href), 'type' => 'Σελίδα'];
        }
    }
}
foreach (App\Crm\MenuBuilder::settingsPages($crm) as [$href, $ic, $label, $perm]) {
    if ($navAllowed($perm)) {
        $paletteNav[] = ['title' => $label, 'subtitle' => 'Ρυθμίσεις', 'url' => url($href), 'type' => 'Σελίδα'];
    }
}
$paletteNav[] = ['title' => 'Το προφίλ μου', 'subtitle' => 'Λογαριασμός', 'url' => url('/profile'), 'type' => 'Σελίδα'];
if (can('users.create')) {
    $paletteNav[] = ['title' => 'Νέος χρήστης', 'subtitle' => 'Ενέργεια', 'url' => url('/users/create'), 'type' => 'Ενέργεια'];
}
if (can('roles.create')) {
    $paletteNav[] = ['title' => 'Νέος ρόλος', 'subtitle' => 'Ενέργεια', 'url' => url('/roles/create'), 'type' => 'Ενέργεια'];
}
foreach ([
    ['crm.contacts.create', 'Νέα επαφή', '/crm/contacts/create'],
    ['crm.companies.create', 'Νέος πελάτης', '/crm/companies/create'],
    ['crm.deals.create', 'Νέα ευκαιρία', '/crm/deals/create'],
    ['crm.quotes.create', 'Νέα προσφορά', '/crm/quotes/create'],
    ['crm.invoices.create', 'Νέο τιμολόγιο', '/crm/invoices/create'],
] as [$__p, $__t, $__u]) {
    if ($crm && can($__p)) {
        $paletteNav[] = ['title' => $__t, 'subtitle' => 'Ενέργεια CRM', 'url' => url($__u), 'type' => 'Ενέργεια'];
    }
}
$toasts = Session::getFlash('_toasts', []);
?>
<!DOCTYPE html>
<?php $__htmlClass = trim(($navPrefs['tabs'] ? 'has-app-tabs ' : '') . App\Core\Preferences::htmlClasses()); $__themeMode = App\Core\Preferences::themeMode(); ?>
<html lang="el"<?= $__htmlClass !== '' ? ' class="' . e($__htmlClass) . '"' : '' ?> data-theme-mode="<?= e($__themeMode) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(($title ?? '') ? $title . ' · ' : '') ?><?= e($appName) ?></title>
    <script>(function (d) { var m = d.dataset.themeMode; d.dataset.theme = m === 'light' || m === 'dark' ? m : (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); try { localStorage.setItem('theme', d.dataset.theme); } catch (e) {} })(document.documentElement);
    (function (d, w) { var v = w <= 640 ? 'mobile' : (w < 1280 ? 'tablet' : 'desktop'); d.dataset.view = v; if (v === 'desktop' && localStorage.getItem('navRail') === '1') d.classList.add('nav-rail'); })(document.documentElement, window.innerWidth);</script>
<?php if ($__fav = App\Core\Branding::faviconUrl()): ?>
    <link rel="icon" href="<?= e($__fav) ?>">
<?php else: ?>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='<?= rawurlencode(App\Core\Branding::color()) ?>'/><text x='50%' y='56%' text-anchor='middle' dominant-baseline='middle' font-family='Arial' font-weight='700' font-size='18' fill='white'><?= e(mb_strtoupper(mb_substr($appName, 0, 1))) ?></text></svg>">
<?php endif; ?>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php foreach (glob(BASE_PATH . '/public/assets/css/modules/*.css') ?: [] as $__css): ?>
    <link rel="stylesheet" href="<?= asset('css/modules/' . basename($__css)) ?>">
<?php endforeach; ?>
<?php if ($__brandCss = App\Core\Branding::css()): ?>
    <style id="brand-css"><?= $__brandCss ?></style>
<?php endif; ?>
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= url('/') ?>">
            <?php if ($__logo = App\Core\Branding::logoUrl()): ?><span class="brand-logo has-img"><img src="<?= e($__logo) ?>" alt=""></span><?php else: ?><span class="brand-logo"><?= e(mb_strtoupper(mb_substr($appName, 0, 1))) ?></span><?php endif; ?>
            <span class="brand-name"><?= e($appName) ?></span>
                </a>
        <?php if ($memberships || can('tenants.view')): ?>
        <div class="dropdown tenant-switcher" data-dropdown>
            <button class="tenant-button" data-dropdown-toggle>
                <span class="tenant-dot" style="--c:<?= e($tenant['color'] ?? '#94a3b8') ?>"><?= e(mb_strtoupper(mb_substr($tenant['name'] ?? '?', 0, 1))) ?></span>
                <span class="tenant-name"><small>Οργανισμός</small><strong><?= e($tenant['name'] ?? 'Επιλέξτε οργανισμό') ?></strong></span>
                <?= icon('chevron', 14) ?>
            </button>
            <div class="dropdown-menu">
                <div class="dropdown-header"><small>Οι οργανισμοί μου</small></div>
                <?php foreach ($memberships as $m): ?>
                    <form method="post" action="<?= url('/organizations/switch') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="tenant_id" value="<?= (int) $m['id'] ?>">
                        <button type="submit" class="<?= $tenant && (int) $tenant['id'] === (int) $m['id'] ? 'current' : '' ?>">
                            <span class="tenant-dot sm" style="--c:<?= e($m['color']) ?>"><?= e(mb_strtoupper(mb_substr($m['name'], 0, 1))) ?></span>
                            <span><?= e($m['name']) ?><?= $m['status'] !== 'active' ? ' <span class="badge badge-danger">αναστολή</span>' : '' ?><small class="muted"><?= e($m['role_label'] ?? 'Μέλος') ?></small></span>
                            <?php if ($tenant && (int) $tenant['id'] === (int) $m['id']): ?><?= icon('check', 14) ?><?php endif; ?>
                        </button>
                    </form>
                <?php endforeach; ?>
                <hr>
                <a href="<?= url('/organizations') ?>"><?= icon('grid', 16) ?> Όλοι οι οργανισμοί μου</a>
                <?php if (can('tenants.view')): ?><a href="<?= url('/tenants') ?>"><?= icon('globe', 16) ?> Διαχείριση πλατφόρμας</a><?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <nav class="nav" data-nav aria-label="Κύριο μενού">
            <?php foreach ($navGroups as $grp): ?>
                <?php $visible = array_filter($grp['items'], static fn ($i) => $navAllowed($i['perm'])); ?>
                <?php if (!$visible) continue; ?>
                <?php
                $section = $grp['label'];
                $gKey = $grp['id'];
                $gActive = (bool) array_filter($visible, static fn ($i) => $navActive($i['href']));
                ?>
                <div class="nav-group<?= $gActive ? ' has-active' : '' ?>" data-nav-group="<?= $gKey ?>">
                    <button type="button" class="nav-section" data-nav-group-toggle aria-expanded="true" aria-controls="nav-g-<?= $gKey ?>" data-nav-label="<?= e($section) ?>" title="<?= e($section) ?>">
                        <span class="nav-group-icon"><?= icon($grp['icon'], 18) ?></span>
                        <span class="nav-section-label"><?= e($section) ?></span>
                        <span class="nav-group-count"><?= count($visible) ?></span>
                        <span class="nav-chevron"><?= icon('chevron', 12) ?></span>
                    </button>
                    <div class="nav-group-items" id="nav-g-<?= $gKey ?>">
                        <?php foreach ($visible as $it): $href = $it['href']; $label = $it['label']; ?>
                            <a class="nav-link<?= $navActive($href) ? ' active' : '' ?>" href="<?= e($navHref($href)) ?>" title="<?= e($label) ?>" data-nav-label="<?= e($label) ?>"<?= $navActive($href) ? ' aria-current="page"' : '' ?><?= $it['blank'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                                <?= icon($it['icon']) ?><span><?= e($label) ?></span><?= $it['blank'] ? '<small class="nav-ext" aria-label="(νέα καρτέλα)">' . icon('external', 11) . '</small>' : '' ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <a class="sidebar-user" href="<?= url('/profile') ?>">
                <?= avatar($me) ?>
                <span class="sidebar-user-info">
                    <strong><?= e($me['name']) ?></strong>
                    <small><?= e($me['email']) ?></small>
                </span>
            </a>
        </div>
    </aside>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <div class="main">
        <header class="topbar">
            <button class="btn-icon nav-toggle" data-nav-toggle aria-label="Μενού" title="Μενού"><?= icon('menu') ?></button>
            <button class="search-trigger" data-palette-open>
                <?= icon('search', 16) ?>
                <span>Αναζήτηση ή εντολή…</span>
                <kbd>Ctrl K</kbd>
            </button>
            <div class="topbar-actions">
                <?php $__copilot = App\Integrations\Claude::available() && App\Core\Tenant::id(); ?>
                <?php if ($__copilot): ?>
                <button class="cp-trigger" data-copilot-open title="Ρώτα το SoftiAI (Ctrl J)" aria-label="Ρώτα το SoftiAI">
                    <?= icon('sparkles', 16) ?><span>SoftiAI</span>
                </button>
                <?php endif; ?>
                <?php if (App\Core\Tenant::id() && can('org.messages.use')): ?>
                <a class="btn-icon msg-trigger" href="<?= url('/messages') ?>" data-msg-badge title="Μηνύματα" aria-label="Μηνύματα"><?= icon('message') ?></a>
                <?php endif; ?>
                <div class="ntf" data-ntf data-ntf-user="<?= (int) $me['id'] ?>">
                    <button type="button" class="btn-icon ntf-trigger" data-ntf-toggle title="Ειδοποιήσεις" aria-label="Ειδοποιήσεις" aria-haspopup="dialog" aria-expanded="false">
                        <?= icon('bell') ?><span class="ntf-badge" data-ntf-badge hidden></span>
                    </button>
                    <div class="ntf-panel" data-ntf-panel role="dialog" aria-label="Ειδοποιήσεις" hidden>
                        <header class="ntf-panel-head">
                            <strong>Ειδοποιήσεις</strong>
                            <div class="ntf-panel-tools">
                                <button type="button" class="btn-icon btn-icon-sm" data-ntf-readall title="Σήμανση όλων ως αναγνωσμένων" aria-label="Σήμανση όλων ως αναγνωσμένων"><?= icon('check', 16) ?></button>
                                <a class="btn-icon btn-icon-sm" href="<?= url('/notifications/settings') ?>" title="Ρυθμίσεις ειδοποιήσεων" aria-label="Ρυθμίσεις ειδοποιήσεων"><?= icon('settings', 16) ?></a>
                            </div>
                        </header>
                        <div class="ntf-seg" role="tablist">
                            <button type="button" class="active" data-ntf-view="inbox" role="tab">Όλες</button>
                            <button type="button" data-ntf-view="unread" role="tab">Αδιάβαστες <span data-ntf-unread-n></span></button>
                        </div>
                        <div class="ntf-list" data-ntf-list aria-live="polite"></div>
                        <a class="ntf-panel-foot" href="<?= url('/notifications') ?>">Όλες οι ειδοποιήσεις ›</a>
                    </div>
                    <div data-ntf-icons hidden><?php foreach (['bell', 'user-check', 'clock', 'target', 'receipt', 'message', 'zap', 'megaphone', 'shield', 'check-square', 'alert', 'archive', 'check', 'eye', 'inbox', 'trash', 'refresh', 'bell-off'] as $__i): ?><span data-i="<?= $__i ?>"><?= icon($__i, 16) ?></span><?php endforeach; ?></div>
                </div>
                <button class="btn-icon" data-theme-toggle title="Εναλλαγή θέματος" aria-label="Εναλλαγή θέματος">
                    <span class="theme-light"><?= icon('moon') ?></span>
                    <span class="theme-dark"><?= icon('sun') ?></span>
                </button>
                <div class="dropdown" data-dropdown>
                    <button class="user-button" data-dropdown-toggle>
                        <?= avatar($me, 'avatar-sm') ?>
                        <span class="hide-mobile"><?= e(explode(' ', $me['name'])[0]) ?></span>
                        <?= icon('chevron', 14) ?>
                    </button>
                    <div class="dropdown-menu">
                        <div class="dropdown-header">
                            <strong><?= e($me['name']) ?></strong>
                            <small><?= e($me['email']) ?></small>
                        </div>
                        <a href="<?= url('/profile') ?>"><?= icon('user', 16) ?> Το προφίλ μου</a>
                        <?php if ($crm): ?><a href="<?= url('/crm/menu', ['scope' => 'mine']) ?>"><?= icon('menu', 16) ?> Το μενού μου</a><?php endif; ?>
                        <a href="<?= url('/profile#security') ?>"><?= icon('lock', 16) ?> Ασφάλεια</a>
                        <a href="<?= url('/preferences') ?>"><?= icon('sun', 16) ?> Προτιμήσεις</a>
                        <a href="<?= url('/notifications/settings') ?>"><?= icon('bell', 16) ?> Ειδοποιήσεις</a>
                        <?php if (can('api.access')): ?><a href="<?= url('/profile#api') ?>"><?= icon('code', 16) ?> API tokens</a><?php endif; ?>
                        <button type="button" data-app-tabs-toggle hidden><?= icon('tabs', 16) ?> <span data-label>Καρτέλες εφαρμογής</span></button>
                        <hr>
                        <form method="post" action="<?= url('/logout') ?>">
                            <?= csrf_field() ?>
                            <button type="submit"><?= icon('logout', 16) ?> Αποσύνδεση</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>
        <div class="app-tabs" id="app-tabs" data-app-tabs<?= $navPrefs['tabs'] ? '' : ' hidden' ?>></div>

        <?php if ($impersonator): ?>
            <div class="impersonation-bar">
                <?= icon('eye', 16) ?>
                <span>Βλέπετε την εφαρμογή ως <strong><?= e($me['name']) ?></strong> (συνδεδεμένος ως <?= e($impersonator['name']) ?>)</span>
                <form method="post" action="<?= url('/impersonate/stop') ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-sm btn-light">Επιστροφή στον λογαριασμό μου</button>
                </form>
            </div>
        <?php endif; ?>
        <?php
        $__banner = App\Core\SecurityPolicy::banner();
        $__maint = App\Core\SecurityPolicy::maintenance();
        $__tfa = $impersonator ? null : App\Core\SecurityPolicy::twoFactorDeadline($me);
        ?>
        <?php if ($__maint): ?>
            <div class="app-banner app-banner-danger"><?= icon('alert', 15) ?><span><strong>Λειτουργία συντήρησης ενεργή.</strong> Οι υπόλοιποι χρήστες δεν μπορούν να συνδεθούν<?= $__maint['until'] ? ' έως ' . e(format_date($__maint['until'], 'd/m/Y H:i')) : '' ?>.</span><?php if (can('settings.view')): ?><a href="<?= url('/settings/security-policy#maintenance') ?>">Ρυθμίσεις</a><?php endif; ?></div>
        <?php endif; ?>
        <?php if ($__banner): ?>
            <div class="app-banner app-banner-<?= e($__banner['level']) ?>" data-app-banner="<?= e($__banner['id']) ?>" hidden><?= icon('megaphone', 15) ?><span><?= e($__banner['text']) ?></span><?php if ($__banner['link'] !== ''): ?><a href="<?= e(str_starts_with($__banner['link'], '/') ? url($__banner['link']) : $__banner['link']) ?>"<?= str_starts_with($__banner['link'], '/') ? '' : ' target="_blank" rel="noopener noreferrer"' ?>>Περισσότερα</a><?php endif; ?><button type="button" class="app-banner-close" aria-label="Απόκρυψη ανακοίνωσης" data-app-banner-close>&times;</button></div>
        <?php endif; ?>
        <?php if ($__tfa !== null): ?>
            <div class="app-banner app-banner-warning"><?= icon('shield', 15) ?><span>Ο ρόλος σας απαιτεί <strong>έλεγχο δύο βημάτων (2FA)</strong>. <?= $__tfa <= time() ? 'Μέχρι να τον ενεργοποιήσετε, είναι διαθέσιμη μόνο η σελίδα του προφίλ σας.' : 'Ενεργοποιήστε τον έως ' . e(format_date(date('Y-m-d H:i:s', $__tfa), 'd/m/Y H:i')) . '· μετά η πρόσβαση θα περιοριστεί.' ?></span><a href="<?= url('/profile#security') ?>">Ενεργοποίηση</a></div>
        <?php endif; ?>

        <main class="content">
            <?= $content ?>
        </main>
        <?php
        // [href, icon, label, δικαίωμα, μόνο σε tablet]
        $bottomNav = $tenant ? array_values(array_filter([
            ['/crm', 'trending', 'Επισκόπηση', 'crm.dashboard', false],
            ['/crm/contacts', 'users', 'Επαφές', 'crm.contacts.view', true],
            ['/crm/companies', 'building', 'Πελάτες', 'crm.companies.view', false],
            ['/crm/deals', 'target', 'Ευκαιρίες', 'crm.deals.view', false],
            ['+', 'plus', 'Νέο', null, false],
            ['/crm/activities', 'check-square', 'Εργασίες', 'crm.activities.view', false],
            ['/crm/calendar', 'calendar', 'Ημερολόγιο', 'crm.activities.view', true],
            ['/crm/invoices', 'receipt', 'Τιμολόγια', 'crm.invoices.view', true],
        ], static fn ($i) => $navAllowed($i[3]))) : [['/', 'grid', 'Αρχική', null, false], ['+', 'plus', 'Νέο', null, false]];
        $createActions = array_values(array_filter($paletteNav, static fn ($i) => $i['type'] === 'Ενέργεια'));
        // πρώτα οι ενέργειες CRM (καθημερινή χρήση), μετά της πλατφόρμας
        usort($createActions, static fn ($a, $b) => ($b['subtitle'] === 'Ενέργεια CRM') <=> ($a['subtitle'] === 'Ενέργεια CRM'));
        if (!$createActions) {
            $bottomNav = array_values(array_filter($bottomNav, static fn ($i) => $i[0] !== '+'));
        }
        $createIcons = ['Νέα επαφή' => 'users', 'Νέος πελάτης' => 'building', 'Νέα ευκαιρία' => 'target', 'Νέα προσφορά' => 'file', 'Νέο τιμολόγιο' => 'receipt', 'Νέος χρήστης' => 'user', 'Νέος ρόλος' => 'shield'];
        ?>
        <nav class="bottom-nav" aria-label="Κύρια πλοήγηση">
            <?php foreach ($bottomNav as [$href, $ic, $label, , $tabletOnly]): ?>
                <?php if ($href === '+'): ?>
                    <button type="button" class="bn-create" data-quick-create aria-haspopup="dialog" aria-expanded="false" aria-controls="quick-create"><span class="bn-plus"><?= icon('plus', 22) ?></span><span><?= e($label) ?></span></button>
                <?php else: ?>
                    <a href="<?= url($href) ?>" class="<?= $navActive($href) ? 'active' : '' ?><?= $tabletOnly ? ' bn-tablet' : '' ?>"<?= $navActive($href) ? ' aria-current="page"' : '' ?>><?= icon($ic, 20) ?><span><?= e($label) ?></span></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <button type="button" data-nav-toggle><?= icon('menu', 20) ?><span>Μενού</span></button>
        </nav>
        <?php if ($createActions): ?>
            <div class="quick-create" id="quick-create" role="dialog" aria-label="Γρήγορη δημιουργία" hidden>
                <div class="quick-create-head"><strong>Δημιουργία</strong><button type="button" class="btn-icon" data-quick-create-close aria-label="Κλείσιμο"><?= icon('x', 18) ?></button></div>
                <div class="quick-create-grid">
                    <?php foreach ($createActions as $ca): ?>
                        <a href="<?= e($ca['url']) ?>"><span class="quick-create-icon"><?= icon($createIcons[$ca['title']] ?? 'plus', 20) ?></span><span><?= e($ca['title']) ?></span></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Command palette -->
<div class="palette" id="palette" hidden>
    <div class="palette-box" role="dialog" aria-label="Αναζήτηση">
        <div class="palette-input">
            <?= icon('search') ?>
            <input type="text" placeholder="Αναζήτηση χρηστών, ρόλων, σελίδων…" autocomplete="off" data-palette-input>
            <kbd>Esc</kbd>
        </div>
        <div class="palette-results" data-palette-results></div>
    </div>
</div>

<!-- Confirm modal -->
<div class="modal" id="confirm-modal" hidden>
    <div class="modal-box">
        <div class="modal-icon"><?= icon('alert', 22) ?></div>
        <h3 data-confirm-title>Επιβεβαίωση</h3>
        <p data-confirm-text></p>
        <div class="modal-actions">
            <button class="btn btn-ghost" data-confirm-cancel>Άκυρο</button>
            <button class="btn btn-danger" data-confirm-ok>Συνέχεια</button>
        </div>
    </div>
</div>

<div class="toasts" id="toasts"></div>

<?php if (!empty($__copilot)) { require BASE_PATH . '/app/Views/partials/copilot.php'; } ?>

<script>
    window.APP = <?= json_encode([
        'base'   => App\Core\App::$basePath,
        'csrf'   => csrf_token(),
        'nav'    => $paletteNav,
        'toasts' => $toasts,
        'navPrefs' => $navPrefs,
        'locale' => App\Core\Locale::client(),
        'themeMode' => $__themeMode,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="<?= asset('js/app.js') ?>"></script>
<?php foreach (glob(BASE_PATH . '/public/assets/js/modules/*.js') ?: [] as $__js): ?>
<script src="<?= asset('js/modules/' . basename($__js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
