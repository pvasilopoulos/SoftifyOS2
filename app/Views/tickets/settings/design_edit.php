<?php
/** @var array $layout  @var array $versions  @var array $vars  @var array $usage  @var array $kit  @var array $snippets  @var array $images  @var array $categories  @var string $section */
use App\Tickets\EmailLayouts;

$lid = (int) $layout['id'];
$arch = !empty($layout['archived_at']);
$data = [
    'id' => $lid,
    'name' => $layout['name'],
    'description' => (string) ($layout['description'] ?? ''),
    'category' => (string) ($layout['category'] ?? ''),
    'version' => (int) $layout['version'],
    'blocks' => EmailLayouts::normalize(json_decode((string) $layout['blocks'], true) ?: []),
    'theme' => EmailLayouts::normalizeTheme(json_decode((string) $layout['theme'], true) ?: []),
    'types' => array_map(static fn ($t) => ['label' => $t[0], 'desc' => $t[1]], EmailLayouts::TYPES),
    'fonts' => array_map(static fn ($f) => $f[0], EmailLayouts::FONTS),
    'social' => array_map(static fn ($s) => $s[0], EmailLayouts::SOCIAL),
    'condOps' => EmailLayouts::COND_OPS,
    'ticketRows' => EmailLayouts::TICKET_ROWS,
    'kit' => $kit,
    'snippets' => $snippets,
    'images' => $images,
    'versions' => $versions,
    'vars' => $vars,
    'urls' => [
        'save' => url('/settings/tickets/design/' . $lid),
        'preview' => url('/settings/tickets/design/preview'),
        'test' => url('/settings/tickets/design/' . $lid . '/test'),
        'action' => url('/settings/tickets/design/' . $lid . '/action'),
        'version' => url('/settings/tickets/design/' . $lid . '/versions/'),
        'check' => url('/settings/tickets/design/name-check'),
        'snippets' => url('/settings/tickets/design/snippets'),
        'tickets' => url('/tickets/lookup'),
    ],
];
$icons = ['header' => 'layout', 'content' => 'message', 'signature' => 'edit', 'text' => 'note', 'button' => 'target', 'buttons' => 'columns', 'image' => 'image', 'columns' => 'columns',
    'ticket' => 'list', 'social' => 'globe', 'csat' => 'star', 'divider' => 'menu', 'spacer' => 'drag', 'html' => 'code', 'footer' => 'info'];
$useCount = count($usage['mailboxes']) + count($usage['templates']);
?>
<div class="eb-page" data-eb-page>
<header class="eb-top">
    <a class="btn-icon eb-back" href="<?= url('/settings/tickets/design') ?>" title="Πίσω στα πλαίσια" aria-label="Πίσω στα πλαίσια"><?= icon('back', 18) ?></a>
    <div class="eb-ident">
        <div class="eb-title">
            <label class="sr-only" for="eb-name">Όνομα πλαισίου</label>
            <input id="eb-name" class="input eb-name" value="<?= e($layout['name']) ?>" maxlength="120" required data-eb-name autocomplete="off" aria-describedby="eb-name-err">
            <?php if ((int) $layout['is_default']): ?><span class="tk-badge" style="--c:#10b981"><?= icon('check', 12) ?> Προεπιλογή</span><?php endif; ?>
            <?php if ($arch): ?><span class="tk-badge" style="--c:#64748b"><?= icon('archive', 12) ?> Αρχειοθετημένο</span><?php endif; ?>
            <span class="eb-state muted small" data-eb-state aria-live="polite">Έκδοση <?= (int) $layout['version'] ?></span>
        </div>
        <span class="eb-name-err small" id="eb-name-err" role="alert" data-eb-name-err></span>
        <details class="eb-meta">
            <summary class="muted small">
                <span data-eb-meta-summary><?= e(trim(($layout['category'] ? $layout['category'] . ' · ' : '') . ($layout['description'] ?: 'Προσθήκη περιγραφής και κατηγορίας'))) ?></span>
                · <?php if ((int) $layout['is_default']): ?>όλα τα email<?php elseif ($useCount): ?>χρήση σε <?= $useCount ?><?php else: ?>δεν χρησιμοποιείται<?php endif; ?>
            </summary>
            <div class="eb-meta-body">
                <div class="field"><label for="eb-desc">Περιγραφή</label><input class="input" id="eb-desc" maxlength="500" value="<?= e((string) ($layout['description'] ?? '')) ?>" placeholder="Πού και πότε χρησιμοποιείται" data-eb-meta="description"></div>
                <div class="field"><label for="eb-cat">Κατηγορία</label><input class="input" id="eb-cat" maxlength="60" list="eb-cats" value="<?= e((string) ($layout['category'] ?? '')) ?>" placeholder="π.χ. Υποστήριξη" data-eb-meta="category"></div>
                <datalist id="eb-cats"><?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
                <div class="eb-usage">
                    <b class="small">Χρησιμοποιείται σε</b>
                    <?php if (!$usage['default'] && !$useCount): ?><span class="muted small">πουθενά ακόμα — ορίστε το ως προεπιλογή, σε ένα mailbox ή σε πρότυπο email.</span><?php endif; ?>
                    <?php if ($usage['default']): ?><span class="ebl-use"><?= icon('mail', 12) ?> όλα τα email (προεπιλογή)</span><?php endif; ?>
                    <?php foreach ($usage['mailboxes'] as $m): ?><a class="ebl-use" href="<?= url('/settings/tickets/email') ?>"><?= icon('inbox', 12) ?> <?= e($m['address']) ?></a><?php endforeach; ?>
                    <?php foreach ($usage['templates'] as $t): ?><a class="ebl-use" href="<?= url('/settings/tickets/templates?edit=' . $t['id']) ?>"><?= icon('file', 12) ?> <?= e($t['name']) ?></a><?php endforeach; ?>
                </div>
            </div>
        </details>
    </div>
    <div class="eb-top-actions">
        <div class="eb-seg" role="group" aria-label="Αναίρεση">
            <button type="button" data-eb-undo title="Αναίρεση (Ctrl+Z)" aria-label="Αναίρεση" disabled>↶</button>
            <button type="button" data-eb-redo title="Επανάληψη (Ctrl+Shift+Z)" aria-label="Επανάληψη" disabled>↷</button>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" data-eb-test title="Στέλνει το πλαίσιο με δείγμα δεδομένων στο email σας"><?= icon('send', 14) ?><span class="eb-hide-sm"> Δοκιμή σε εμένα</span></button>
        <div class="dropdown" data-dropdown>
            <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 16) ?></button>
            <div class="dropdown-menu">
                <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
                    <?= csrf_field() ?>
                    <?php if (!(int) $layout['is_default'] && !$arch): ?>
                        <button name="action" value="default" data-confirm="Όλα τα email των tickets θα στέλνονται με αυτό το πλαίσιο (αποθηκεύστε πρώτα τις αλλαγές). Συνέχεια;"><?= icon('check', 15) ?> Ορισμός ως προεπιλογής</button>
                    <?php endif; ?>
                    <button name="action" value="duplicate"><?= icon('copy', 15) ?> Αντίγραφο</button>
                    <?php if (!(int) $layout['is_default']): ?>
                        <button name="action" value="<?= $arch ? 'unarchive' : 'archive' ?>"><?= icon($arch ? 'refresh' : 'archive', 15) ?> <?= $arch ? 'Επαναφορά από το αρχείο' : 'Αρχειοθέτηση' ?></button>
                    <?php endif; ?>
                </form>
                <a href="<?= url('/settings/tickets/design/' . $lid . '/export') ?>" download><?= icon('download', 15) ?> Εξαγωγή (JSON)</a>
            </div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-eb-save><?= icon('check', 14) ?> Αποθήκευση</button>
    </div>
</header>

<div class="eb" data-eb>
    <template data-eb-icons><?php foreach ($icons as $type => $ic): ?><span data-type="<?= e($type) ?>"><?= icon($ic, 16) ?></span><?php endforeach; ?></template>
    <template data-eb-ui-icons><span data-i="copy"><?= icon('copy', 14) ?></span><span data-i="trash"><?= icon('trash', 14) ?></span><span data-i="eye-off"><?= icon('eye-off', 13) ?></span><span data-i="filter"><?= icon('filter', 13) ?></span><span data-i="phone"><?= icon('phone', 13) ?></span><span data-i="image"><?= icon('image', 14) ?></span><span data-i="x"><?= icon('x', 14) ?></span><span data-i="alert"><?= icon('alert', 14) ?></span><span data-i="info"><?= icon('info', 14) ?></span><span data-i="folder-plus"><?= icon('folder-plus', 14) ?></span></template>
    <script type="application/json" data-eb-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

    <!-- αριστερά: δομή / θέμα / μεταβλητές / ιστορικό -->
    <aside class="card eb-side" aria-label="Εργαλεία">
        <div class="eb-tabs" role="tablist">
            <button type="button" role="tab" id="eb-t-blocks" aria-controls="eb-p-blocks" class="active" data-eb-tab="blocks" aria-selected="true">Δομή</button>
            <button type="button" role="tab" id="eb-t-theme" aria-controls="eb-p-theme" data-eb-tab="theme" aria-selected="false" tabindex="-1">Θέμα</button>
            <button type="button" role="tab" id="eb-t-vars" aria-controls="eb-p-vars" data-eb-tab="vars" aria-selected="false" tabindex="-1">Μεταβλητές</button>
            <button type="button" role="tab" id="eb-t-history" aria-controls="eb-p-history" data-eb-tab="history" aria-selected="false" tabindex="-1">Ιστορικό</button>
        </div>

        <div class="eb-pane" id="eb-p-blocks" role="tabpanel" aria-labelledby="eb-t-blocks" data-eb-pane="blocks">
            <ol class="eb-blocks" data-eb-blocks aria-label="Blocks του πλαισίου (βέλη: επιλογή, Alt+βέλη: μετακίνηση, Ctrl+D: αντίγραφο, Delete: διαγραφή, Ctrl+C / Ctrl+V)"></ol>
            <div class="eb-sel-bar" data-eb-sel-bar hidden>
                <span class="small" data-eb-sel-count></span>
                <button type="button" class="btn btn-ghost btn-sm" data-eb-snip-save><?= icon('folder-plus', 14) ?> Αποθήκευση ως τμήμα</button>
                <button type="button" class="btn btn-ghost btn-sm" data-eb-sel-clear>Αποεπιλογή</button>
                <div class="eb-snip-slot" data-eb-snip-slot></div>
            </div>
            <details class="eb-add" open>
                <summary><?= icon('plus', 14) ?> Προσθήκη block</summary>
                <p class="muted small">Σύρετε στη δομή ή πατήστε: μπαίνει κάτω από το επιλεγμένο.</p>
                <div class="eb-palette">
                    <?php foreach (EmailLayouts::TYPES as $type => [$label, $desc]): if ($type === 'content') continue; ?>
                        <button type="button" class="eb-pal" draggable="true" data-eb-add="<?= e($type) ?>" title="<?= e($desc) ?>"><?= icon($icons[$type] ?? 'plus', 16) ?><span><?= e($label) ?></span></button>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="eb-add" data-eb-snippets-box <?= $snippets ? 'open' : '' ?>>
                <summary><?= icon('folder', 14) ?> Αποθηκευμένα τμήματα <span class="muted small" data-eb-snip-count><?= count($snippets) ?: '' ?></span></summary>
                <p class="muted small">Ομάδες blocks για επαναχρησιμοποίηση σε όλα τα πλαίσια. Επιλέξτε blocks στη δομή (Shift / Ctrl + κλικ) και «Αποθήκευση ως τμήμα».</p>
                <ul class="eb-snippets" data-eb-snippets></ul>
            </details>
        </div>

        <div class="eb-pane" id="eb-p-theme" role="tabpanel" aria-labelledby="eb-t-theme" data-eb-pane="theme" hidden>
            <div class="eb-kit-note small">
                <?= icon('star', 13) ?>
                <span>Brand kit: <span class="eb-swatch" style="background:<?= e($kit['brand'] ?: 'var(--primary)') ?>"></span> <?= e($kit['brand'] ?: 'χρώμα οργανισμού') ?> · <?= e(EmailLayouts::FONTS[$kit['font']][0] ?? '') ?>. Τα κενά πεδία το ακολουθούν.</span>
            </div>
            <div class="eb-theme">
                <div class="field span-2"><label for="eb-th-brand">Κύριο χρώμα</label><div class="eb-color"><input type="color" id="eb-th-brand" data-eb-theme="brand"><button type="button" class="btn btn-ghost btn-sm" data-eb-theme-clear="brand" title="Χρώμα του brand kit / οργανισμού">Του brand kit</button></div></div>
                <div class="field"><label for="eb-th-bg">Φόντο</label><input type="color" id="eb-th-bg" data-eb-theme="bg"></div>
                <div class="field"><label for="eb-th-card">Φόντο περιεχομένου</label><input type="color" id="eb-th-card" data-eb-theme="card"></div>
                <div class="field"><label for="eb-th-text">Κείμενο</label><input type="color" id="eb-th-text" data-eb-theme="text"></div>
                <div class="field"><label for="eb-th-muted">Δευτερεύον κείμενο</label><input type="color" id="eb-th-muted" data-eb-theme="muted"></div>
                <div class="field span-2"><label for="eb-th-btn">Κείμενο κουμπιών</label><input type="color" id="eb-th-btn" data-eb-theme="button_text"></div>
                <div class="field span-2"><label for="eb-th-font">Γραμματοσειρά</label><select class="input" id="eb-th-font" data-eb-theme="font"></select></div>
                <div class="field"><label for="eb-th-size">Μέγεθος κειμένου</label><input class="input" id="eb-th-size" type="number" min="12" max="18" data-eb-theme="size"></div>
                <div class="field"><label for="eb-th-radius">Γωνίες (px)</label><input class="input" id="eb-th-radius" type="number" min="0" max="24" data-eb-theme="radius"></div>
                <div class="field span-2"><label for="eb-th-width">Πλάτος email <span class="muted" data-eb-width></span></label><input type="range" id="eb-th-width" min="480" max="800" step="10" data-eb-theme="width"></div>
                <div class="field span-2"><label for="eb-th-logo">Λογότυπο (https URL)</label>
                    <div class="eb-inline"><input class="input" id="eb-th-logo" data-eb-theme="logo" placeholder="Κενό: του brand kit / οργανισμού" data-eb-vars><button type="button" class="btn btn-ghost btn-sm" data-eb-lib="theme-logo" title="Βιβλιοθήκη εικόνων"><?= icon('image', 14) ?><span class="sr-only">Βιβλιοθήκη εικόνων</span></button></div>
                </div>
                <label class="check span-2"><input type="checkbox" data-eb-theme="dark"> Υποστήριξη σκούρου θέματος (Apple Mail, Outlook κ.ά.)</label>
            </div>
        </div>

        <div class="eb-pane" id="eb-p-vars" role="tabpanel" aria-labelledby="eb-t-vars" data-eb-pane="vars" hidden>
            <input class="input" type="search" placeholder="Αναζήτηση μεταβλητής…" data-eb-var-search aria-label="Αναζήτηση μεταβλητής">
            <p class="muted small">Πατήστε μια μεταβλητή για να μπει εκεί που γράφετε. Σε κάθε πεδίο, γράψτε <code>{{</code> για αυτόματη συμπλήρωση. Φίλτρα: <code>|date</code>, <code>|datetime</code>, <code>|money</code>, <code>|upper</code>, <code>|default:"…"</code>.</p>
            <div class="eb-vars" data-eb-var-list></div>
        </div>

        <div class="eb-pane" id="eb-p-history" role="tabpanel" aria-labelledby="eb-t-history" data-eb-pane="history" hidden>
            <p class="muted small">Κάθε αποθήκευση κρατά μια έκδοση (έως 30). Δώστε όνομα σε μια έκδοση για να τη βρίσκετε· συγκρίνετε με την τρέχουσα πριν την επαναφορά.</p>
            <ul class="eb-versions" data-eb-versions></ul>
        </div>
    </aside>

    <!-- κέντρο: προεπισκόπηση (κλικ σε ένα σημείο επιλέγει το block) -->
    <section class="card eb-preview" aria-label="Προεπισκόπηση">
        <div class="eb-preview-bar">
            <div class="eb-seg" role="group" aria-label="Συσκευή">
                <button type="button" class="active" aria-pressed="true" data-eb-device="desktop" title="Desktop"><?= icon('monitor', 14) ?><span class="eb-hide-sm"> Desktop</span></button>
                <button type="button" aria-pressed="false" data-eb-device="mobile" title="Κινητό (375px)"><?= icon('phone', 14) ?><span class="eb-hide-sm"> Κινητό</span></button>
            </div>
            <label class="eb-zoom small"><span class="sr-only">Μεγέθυνση</span>
                <select class="input" data-eb-zoom>
                    <option value="0.5">50%</option><option value="0.75">75%</option><option value="1" selected>100%</option><option value="1.25">125%</option>
                </select>
            </label>
            <label class="check small"><input type="checkbox" data-eb-dark> Σκούρο</label>
            <div class="eb-ticket-pick" data-eb-ticket>
                <label class="sr-only" for="eb-ticket-q">Προεπισκόπηση με ticket</label>
                <input class="input" id="eb-ticket-q" type="search" placeholder="Δείγμα: πιο πρόσφατο ticket — αναζήτηση…" autocomplete="off" data-eb-ticket-q role="combobox" aria-expanded="false" aria-controls="eb-ticket-list">
                <ul class="eb-ticket-list" id="eb-ticket-list" role="listbox" data-eb-ticket-list hidden></ul>
            </div>
            <button type="button" class="eb-issues-btn" data-eb-issues-btn aria-expanded="false" aria-controls="eb-issues"><span data-eb-issues-label>Έλεγχοι…</span></button>
            <span class="muted small eb-pv-state" data-eb-preview-state aria-live="polite"></span>
        </div>
        <div class="eb-issues" id="eb-issues" data-eb-issues hidden></div>
        <div class="eb-frame-wrap" data-eb-frame-wrap><iframe class="eb-frame" sandbox="allow-same-origin" title="Προεπισκόπηση email (πατήστε ένα σημείο για να επιλέξετε το block)" data-eb-frame></iframe></div>
    </section>

    <!-- δεξιά: ρυθμίσεις του επιλεγμένου block -->
    <aside class="card eb-props" aria-label="Ρυθμίσεις block" data-eb-props>
        <div class="eb-props-head">
            <h2 class="eb-props-title" data-eb-props-title>Ρυθμίσεις</h2>
            <button type="button" class="btn-icon eb-props-close" data-eb-props-close aria-label="Κλείσιμο ρυθμίσεων"><?= icon('x', 16) ?></button>
        </div>
        <div class="eb-props-body" data-eb-props-body></div>
    </aside>
</div>

<!-- σύγκριση εκδόσεων -->
<dialog class="eb-dialog eb-compare" data-eb-compare aria-labelledby="eb-cmp-title">
    <header>
        <h2 id="eb-cmp-title" data-eb-cmp-title>Σύγκριση</h2>
        <button type="button" class="btn-icon" data-eb-dialog-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
    </header>
    <div class="eb-dialog-body">
        <ul class="eb-diff" data-eb-diff></ul>
        <div class="eb-cmp-frames">
            <figure><figcaption data-eb-cmp-old-label>Έκδοση</figcaption><iframe sandbox title="Παλιά έκδοση" data-eb-cmp-old></iframe></figure>
            <figure><figcaption>Τρέχον σχέδιο (με τις μη αποθηκευμένες αλλαγές)</figcaption><iframe sandbox title="Τρέχον σχέδιο" data-eb-cmp-new></iframe></figure>
        </div>
    </div>
    <footer>
        <button type="button" class="btn btn-ghost" data-eb-dialog-close>Κλείσιμο</button>
        <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
            <?= csrf_field() ?><input type="hidden" name="version_id" data-eb-cmp-vid>
            <button class="btn btn-primary" name="action" value="restore" data-confirm="Να επανέλθει αυτή η έκδοση; Οι μη αποθηκευμένες αλλαγές χάνονται."><?= icon('refresh', 14) ?> Επαναφορά αυτής της έκδοσης</button>
        </form>
    </footer>
</dialog>

<!-- βιβλιοθήκη εικόνων -->
<dialog class="eb-dialog" data-eb-library aria-labelledby="eb-lib-title">
    <header>
        <h2 id="eb-lib-title">Βιβλιοθήκη εικόνων</h2>
        <button type="button" class="btn-icon" data-eb-dialog-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
    </header>
    <div class="eb-dialog-body">
        <p class="muted small">Οι εικόνες που χρησιμοποιούνται ήδη στα πλαίσια και στο brand kit. Για νέα εικόνα, επικολλήστε τη διεύθυνσή της (https) στο πεδίο.</p>
        <div class="eb-lib" data-eb-lib-grid></div>
    </div>
</dialog>
</div>
