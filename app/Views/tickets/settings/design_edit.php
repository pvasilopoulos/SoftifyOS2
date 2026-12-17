<?php
/** @var array $layout  @var array $versions  @var array $vars  @var array $boxes  @var string $section */
use App\Tickets\EmailLayouts;

$lid = (int) $layout['id'];
$data = [
    'id' => $lid,
    'name' => $layout['name'],
    'blocks' => EmailLayouts::normalize(json_decode((string) $layout['blocks'], true) ?: []),
    'theme' => EmailLayouts::normalizeTheme(json_decode((string) $layout['theme'], true) ?: []),
    'types' => array_map(static fn ($t) => ['label' => $t[0], 'desc' => $t[1]], EmailLayouts::TYPES),
    'fonts' => array_map(static fn ($f) => $f[0], EmailLayouts::FONTS),
    'ticketRows' => EmailLayouts::TICKET_ROWS,
    'vars' => $vars,
    'urls' => [
        'save' => url('/settings/tickets/design/' . $lid),
        'preview' => url('/settings/tickets/design/preview'),
        'test' => url('/settings/tickets/design/' . $lid . '/test'),
    ],
];
$icons = ['header' => 'layout', 'content' => 'message', 'signature' => 'edit', 'text' => 'note', 'button' => 'target', 'image' => 'image', 'columns' => 'columns',
    'ticket' => 'list', 'divider' => 'menu', 'spacer' => 'drag', 'html' => 'code', 'footer' => 'info'];
?>
<div class="page-header eb-page-header">
    <div>
        <a class="back-link" href="<?= url('/settings/tickets/design') ?>"><?= icon('back', 14) ?> Σχεδίαση email</a>
        <div class="eb-title">
            <label class="sr-only" for="eb-name">Όνομα πλαισίου</label>
            <input id="eb-name" class="input eb-name" value="<?= e($layout['name']) ?>" maxlength="120" data-eb-name>
            <?php if ((int) $layout['is_default']): ?><span class="tk-badge" style="--c:#10b981">Προεπιλογή</span><?php endif; ?>
            <span class="muted small" data-eb-state>Έκδοση <?= (int) $layout['version'] ?></span>
        </div>
        <p class="subtitle">
            <?php if ((int) $layout['is_default']): ?>Χρησιμοποιείται σε όλα τα email των tickets<?= $boxes ? ' (και ρητά στα ' . e(implode(', ', array_column($boxes, 'address'))) . ')' : '' ?>.
            <?php elseif ($boxes): ?>Χρησιμοποιείται από: <?= e(implode(', ', array_column($boxes, 'address'))) ?>.
            <?php else: ?>Δεν χρησιμοποιείται ακόμα: ορίστε το ως προεπιλογή ή επιλέξτε το σε ένα mailbox.<?php endif; ?>
        </p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn-ghost" data-eb-test title="Στέλνει το πλαίσιο με δείγμα δεδομένων στο email σας"><?= icon('send', 15) ?> Δοκιμαστική αποστολή σε εμένα</button>
        <?php if (!(int) $layout['is_default']): ?>
            <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" name="action" value="default" data-confirm="Όλα τα email των tickets θα στέλνονται με αυτό το πλαίσιο (αποθηκεύστε πρώτα τις αλλαγές). Συνέχεια;"><?= icon('check', 15) ?> Ορισμός ως προεπιλογής</button>
            </form>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" data-eb-save><?= icon('check', 15) ?> Αποθήκευση</button>
    </div>
</div>

<div class="eb" data-eb>
    <template data-eb-icons><?php foreach ($icons as $type => $ic): ?><span data-type="<?= e($type) ?>"><?= icon($ic, 16) ?></span><?php endforeach; ?></template>
    <script type="application/json" data-eb-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

    <aside class="card eb-side">
        <div class="eb-tabs" role="tablist">
            <button type="button" role="tab" class="active" data-eb-tab="blocks" aria-selected="true">Blocks</button>
            <button type="button" role="tab" data-eb-tab="theme" aria-selected="false">Θέμα</button>
            <button type="button" role="tab" data-eb-tab="vars" aria-selected="false">Μεταβλητές</button>
            <button type="button" role="tab" data-eb-tab="history" aria-selected="false">Ιστορικό</button>
        </div>

        <div class="eb-pane" data-eb-pane="blocks">
            <p class="muted small">Σύρετε ένα block στη λίστα ή πατήστε το για να μπει στο τέλος.</p>
            <div class="eb-palette">
                <?php foreach (EmailLayouts::TYPES as $type => [$label, $desc]): if ($type === 'content') continue; ?>
                    <button type="button" class="eb-pal" draggable="true" data-eb-add="<?= e($type) ?>" title="<?= e($desc) ?>"><?= icon($icons[$type] ?? 'plus', 16) ?><span><?= e($label) ?></span></button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="eb-pane" data-eb-pane="theme" hidden>
            <div class="eb-theme">
                <div class="field"><label>Χρώμα οργανισμού</label><div class="eb-color"><input type="color" data-eb-theme="brand"><button type="button" class="btn btn-ghost btn-sm" data-eb-theme-clear="brand" title="Χρώμα του οργανισμού (Εμφάνιση)">Αυτόματο</button></div></div>
                <div class="field"><label>Φόντο</label><input type="color" data-eb-theme="bg"></div>
                <div class="field"><label>Φόντο περιεχομένου</label><input type="color" data-eb-theme="card"></div>
                <div class="field"><label>Κείμενο</label><input type="color" data-eb-theme="text"></div>
                <div class="field"><label>Δευτερεύον κείμενο</label><input type="color" data-eb-theme="muted"></div>
                <div class="field"><label>Κείμενο κουμπιών</label><input type="color" data-eb-theme="button_text"></div>
                <div class="field span-2"><label>Γραμματοσειρά</label><select class="input" data-eb-theme="font"></select></div>
                <div class="field"><label>Μέγεθος κειμένου</label><input class="input" type="number" min="12" max="18" data-eb-theme="size"></div>
                <div class="field"><label>Γωνίες (px)</label><input class="input" type="number" min="0" max="24" data-eb-theme="radius"></div>
                <div class="field span-2"><label>Πλάτος (px)</label><input type="range" min="480" max="800" step="10" data-eb-theme="width"><span class="muted small" data-eb-width></span></div>
                <div class="field span-2"><label>Λογότυπο (https URL)</label><input class="input" data-eb-theme="logo" placeholder="Κενό: το λογότυπο του οργανισμού" data-eb-vars></div>
                <label class="check span-2"><input type="checkbox" data-eb-theme="dark"> Υποστήριξη σκούρου θέματος (Apple Mail, Outlook κ.ά.)</label>
            </div>
        </div>

        <div class="eb-pane" data-eb-pane="vars" hidden>
            <input class="input" type="search" placeholder="Αναζήτηση μεταβλητής…" data-eb-var-search aria-label="Αναζήτηση μεταβλητής">
            <p class="muted small">Πατήστε μια μεταβλητή για να μπει εκεί που γράφετε. Σε κάθε πεδίο, γράψτε <code>{{</code> για αυτόματη συμπλήρωση. Φίλτρα: <code>|date</code>, <code>|datetime</code>, <code>|money</code>, <code>|upper</code>, <code>|default:"…"</code>.</p>
            <div class="eb-vars" data-eb-var-list></div>
        </div>

        <div class="eb-pane" data-eb-pane="history" hidden>
            <p class="muted small">Κάθε αποθήκευση κρατά μια έκδοση (έως 30). Η επαναφορά αποθηκεύεται ως νέα έκδοση.</p>
            <ul class="eb-versions" data-eb-versions>
                <?php foreach ($versions as $v): ?>
                    <li>
                        <span><b>Έκδοση <?= (int) $v['version'] ?></b><span class="muted small d-block"><?= e(format_date((string) $v['created_at'])) ?><?= $v['user_name'] ? ' · ' . e($v['user_name']) : '' ?></span></span>
                        <?php if ((int) $v['version'] !== (int) $layout['version']): ?>
                            <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
                                <?= csrf_field() ?><input type="hidden" name="version_id" value="<?= (int) $v['id'] ?>">
                                <button class="btn btn-ghost btn-sm" name="action" value="restore" data-confirm="Να επανέλθει η έκδοση <?= (int) $v['version'] ?>; Οι μη αποθηκευμένες αλλαγές χάνονται."><?= icon('refresh', 13) ?> Επαναφορά</button>
                            </form>
                        <?php else: ?><span class="tk-badge" style="--c:#6366f1">Τρέχουσα</span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>" class="eb-side-actions">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" name="action" value="duplicate"><?= icon('copy', 14) ?> Αντιγραφή πλαισίου</button>
            </form>
        </div>
    </aside>

    <section class="eb-canvas" aria-label="Blocks του πλαισίου">
        <ol class="eb-blocks" data-eb-blocks></ol>
    </section>

    <section class="card eb-preview" aria-label="Προεπισκόπηση">
        <div class="eb-preview-bar">
            <div class="eb-seg" role="group" aria-label="Συσκευή">
                <button type="button" class="active" data-eb-device="desktop"><?= icon('monitor', 14) ?> Desktop</button>
                <button type="button" data-eb-device="mobile"><?= icon('phone', 14) ?> Κινητό</button>
            </div>
            <label class="check small"><input type="checkbox" data-eb-dark> Σκούρο</label>
            <span class="muted small" data-eb-preview-state></span>
        </div>
        <div class="eb-unknown" data-eb-unknown hidden></div>
        <div class="eb-frame-wrap"><iframe class="eb-frame" sandbox title="Προεπισκόπηση email" data-eb-frame></iframe></div>
        <p class="muted small eb-preview-note">Με δείγμα δεδομένων από το πιο πρόσφατο ticket σας.</p>
    </section>
</div>
