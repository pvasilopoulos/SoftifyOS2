<?php
/** @var array $layouts  @var array $presets  @var array $kit  @var array $fonts  @var string $section */
$default = null;
$cats = [];
$people = [];
foreach ($layouts as $l) {
    if ((int) $l['is_default']) {
        $default = $l;
    }
    if (($l['category'] ?? '') !== '' && $l['category'] !== null) {
        $cats[$l['category']] = true;
    }
    if ($l['created_by_name'] ?? null) {
        $people[$l['created_by_name']] = true;
    }
}
ksort($cats);
ksort($people);
$archivedCount = count(array_filter($layouts, static fn ($l) => !empty($l['archived_at'])));
$typeLabels = array_map(static fn ($t) => $t[0], \App\Tickets\EmailLayouts::TYPES);
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack ebl" data-ebl>
        <div class="alert <?= $default ? 'alert-success' : 'alert-info' ?>">
            <?= icon($default ? 'check' : 'info', 15) ?>
            <div>
                <?php if ($default): ?>
                    Όλα τα email των tickets (απαντήσεις, προωθήσεις, αυτόματα email) στέλνονται με το πλαίσιο <b><?= e($default['name']) ?></b>,
                    εκτός από τα mailbox και τα πρότυπα email που έχουν δικό τους.
                <?php else: ?>
                    Δεν έχει οριστεί προεπιλεγμένο πλαίσιο: τα email στέλνονται απλά, με το κείμενο και την υπογραφή.
                    Φτιάξτε ένα πλαίσιο και πατήστε «Ορισμός ως προεπιλογής» όταν είναι έτοιμο.
                <?php endif; ?>
            </div>
        </div>

        <div class="ebl-head">
            <div>
                <h2 class="ebl-title">Πλαίσια email</h2>
                <p class="muted small">Το «περιτύλιγμα» των email: λογότυπο, χρώματα, κουμπιά, υποσέλιδο. Το κείμενο κάθε απάντησης μπαίνει στο block «Μήνυμα».</p>
            </div>
            <div class="ebl-head-actions">
                <button type="button" class="btn btn-ghost btn-sm" data-ebl-open="kit"><?= icon('star', 14) ?> Brand kit</button>
                <button type="button" class="btn btn-ghost btn-sm" data-ebl-open="import"><?= icon('upload', 14) ?> Εισαγωγή</button>
                <button type="button" class="btn btn-primary btn-sm" data-ebl-open="new"><?= icon('plus', 14) ?> Νέο πλαίσιο</button>
            </div>
        </div>

        <?php if ($layouts): ?>
            <div class="ebl-bar card" role="search">
                <label class="ebl-search">
                    <?= icon('search', 15) ?>
                    <span class="sr-only">Αναζήτηση πλαισίων</span>
                    <input type="search" class="input" placeholder="Αναζήτηση σε όνομα, περιγραφή, mailbox, πρότυπο…" data-ebl-q>
                </label>
                <label class="ebl-filter"><span class="sr-only">Κατάσταση</span>
                    <select class="input" data-ebl-f="state">
                        <option value="active">Ενεργά</option>
                        <option value="used">Σε χρήση</option>
                        <option value="unused">Χωρίς χρήση</option>
                        <option value="default">Προεπιλογή</option>
                        <option value="archived">Αρχειοθετημένα<?= $archivedCount ? " ({$archivedCount})" : '' ?></option>
                        <option value="all">Όλα</option>
                    </select>
                </label>
                <?php if ($cats): ?>
                    <label class="ebl-filter"><span class="sr-only">Κατηγορία</span>
                        <select class="input" data-ebl-f="cat">
                            <option value="">Όλες οι κατηγορίες</option>
                            <?php foreach (array_keys($cats) as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                            <option value="-">Χωρίς κατηγορία</option>
                        </select>
                    </label>
                <?php endif; ?>
                <?php if (count($people) > 1): ?>
                    <label class="ebl-filter"><span class="sr-only">Δημιουργός</span>
                        <select class="input" data-ebl-f="by">
                            <option value="">Όλοι οι δημιουργοί</option>
                            <?php foreach (array_keys($people) as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label class="ebl-filter"><span class="sr-only">Ταξινόμηση</span>
                    <select class="input" data-ebl-sort>
                        <option value="default">Προεπιλογή πρώτα</option>
                        <option value="name">Όνομα (Α-Ω)</option>
                        <option value="updated">Πιο πρόσφατη αλλαγή</option>
                        <option value="created">Νεότερα</option>
                        <option value="usage">Περισσότερη χρήση</option>
                    </select>
                </label>
                <div class="eb-seg ebl-view" role="group" aria-label="Προβολή">
                    <button type="button" data-ebl-view="grid" aria-pressed="true" title="Κάρτες"><?= icon('grid', 15) ?><span class="sr-only">Κάρτες</span></button>
                    <button type="button" data-ebl-view="list" aria-pressed="false" title="Λίστα"><?= icon('list', 15) ?><span class="sr-only">Λίστα</span></button>
                </div>
            </div>
            <p class="muted small ebl-count" aria-live="polite" data-ebl-count></p>

            <div class="ebl-grid" data-ebl-grid>
                <?php foreach ($layouts as $l):
                    $lid = (int) $l['id'];
                    $u = $l['_usage'];
                    $th = $l['_theme'];
                    $nUse = count($u['mailboxes']) + count($u['templates']) + ($u['default'] ? 1 : 0);
                    $arch = !empty($l['archived_at']);
                    $search = mb_strtolower(implode(' ', [$l['name'], $l['description'] ?? '', $l['category'] ?? '', ...array_column($u['mailboxes'], 'address'), ...array_column($u['templates'], 'name')]));
                    $brand = $th['brand'] ?: ($kit['brand'] ?: 'var(--primary)');
                    ?>
                    <article class="ebl-card<?= (int) $l['is_default'] ? ' is-default' : '' ?><?= $arch ? ' is-archived' : '' ?>" data-ebl-item
                             data-id="<?= $lid ?>" data-name="<?= e(mb_strtolower($l['name'])) ?>" data-search="<?= e($search) ?>"
                             data-cat="<?= e((string) ($l['category'] ?? '')) ?>" data-by="<?= e((string) ($l['created_by_name'] ?? '')) ?>"
                             data-default="<?= (int) $l['is_default'] ?>" data-archived="<?= $arch ? 1 : 0 ?>" data-use="<?= $nUse ?>"
                             data-updated="<?= e((string) ($l['updated_at'] ?? $l['created_at'])) ?>" data-created="<?= e((string) $l['created_at']) ?>">
                        <a class="ebl-thumb" href="<?= url('/settings/tickets/design/' . $lid) ?>" tabindex="-1" aria-hidden="true"
                           style="--t-bg:<?= e($th['bg']) ?>;--t-card:<?= e($th['card']) ?>;--t-brand:<?= e($brand) ?>;--t-radius:<?= (int) $th['radius'] ?>px">
                            <span class="ebl-thumb-card">
                                <?php foreach (array_slice($l['_blocks'], 0, 9) as $t): ?><i class="eb-pa eb-pa-<?= e($t) ?>" title="<?= e($typeLabels[$t] ?? $t) ?>"></i><?php endforeach; ?>
                            </span>
                        </a>
                        <div class="ebl-body">
                            <div class="ebl-name-row">
                                <h3 class="ebl-name"><a href="<?= url('/settings/tickets/design/' . $lid) ?>" data-ebl-name-text><?= e($l['name']) ?></a></h3>
                                <button type="button" class="btn-icon ebl-rename" data-ebl-rename title="Μετονομασία" aria-label="Μετονομασία του «<?= e($l['name']) ?>»"><?= icon('edit', 14) ?></button>
                            </div>
                            <form class="ebl-rename-form" data-ebl-rename-form hidden>
                                <label class="sr-only" for="ebl-n-<?= $lid ?>">Νέο όνομα</label>
                                <input class="input" id="ebl-n-<?= $lid ?>" name="name" value="<?= e($l['name']) ?>" maxlength="120" required>
                                <button class="btn btn-primary btn-sm">Αποθήκευση</button>
                                <button type="button" class="btn btn-ghost btn-sm" data-ebl-rename-cancel>Άκυρο</button>
                                <span class="ebl-rename-err small" role="alert" data-ebl-rename-err></span>
                            </form>
                            <div class="ebl-badges">
                                <?php if ((int) $l['is_default']): ?><span class="tk-badge" style="--c:#10b981"><?= icon('check', 12) ?> Προεπιλογή</span><?php endif; ?>
                                <?php if ($arch): ?><span class="tk-badge" style="--c:#64748b"><?= icon('archive', 12) ?> Αρχειοθετημένο</span><?php endif; ?>
                                <?php if (!$nUse && !$arch): ?><span class="tk-badge" style="--c:#f59e0b">Χωρίς χρήση</span><?php endif; ?>
                                <?php if ($l['category'] ?? null): ?><span class="tk-badge ebl-cat" style="--c:#6366f1"><?= icon('tag', 12) ?> <?= e($l['category']) ?></span><?php endif; ?>
                            </div>
                            <?php if ($l['description'] ?? null): ?><p class="ebl-desc"><?= e($l['description']) ?></p><?php endif; ?>
                            <?php if ($nUse): ?>
                                <div class="ebl-usage">
                                    <span class="muted small">Χρησιμοποιείται σε:</span>
                                    <?php if ($u['default']): ?><span class="ebl-use"><?= icon('mail', 12) ?> όλα τα email</span><?php endif; ?>
                                    <?php foreach ($u['mailboxes'] as $m): ?><a class="ebl-use" href="<?= url('/settings/tickets/email') ?>"><?= icon('inbox', 12) ?> <?= e($m['address']) ?></a><?php endforeach; ?>
                                    <?php foreach (array_slice($u['templates'], 0, 4) as $t): ?><a class="ebl-use" href="<?= url('/settings/tickets/templates?edit=' . $t['id']) ?>"><?= icon('file', 12) ?> <?= e($t['name']) ?></a><?php endforeach; ?>
                                    <?php if (count($u['templates']) > 4): ?><span class="ebl-use">+<?= count($u['templates']) - 4 ?> πρότυπα</span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <p class="ebl-meta muted small">
                                Έκδοση <?= (int) $l['version'] ?> · <time datetime="<?= e((string) ($l['updated_at'] ?? $l['created_at'])) ?>" title="<?= e(format_date((string) ($l['updated_at'] ?? $l['created_at']))) ?>"><?= e(time_ago((string) ($l['updated_at'] ?? $l['created_at']))) ?></time><?= $l['updated_by_name'] ? ' · ' . e($l['updated_by_name']) : '' ?>
                            </p>
                        </div>
                        <div class="ebl-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= url('/settings/tickets/design/' . $lid) ?>"><?= icon('edit', 14) ?> Επεξεργασία</a>
                            <div class="dropdown" data-dropdown>
                                <button type="button" class="btn-icon" data-dropdown-toggle aria-label="Ενέργειες για «<?= e($l['name']) ?>»"><?= icon('more', 18) ?></button>
                                <div class="dropdown-menu">
                                    <button type="button" data-ebl-rename><?= icon('edit', 15) ?> Μετονομασία</button>
                                    <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
                                        <?= csrf_field() ?>
                                        <button name="action" value="duplicate"><?= icon('copy', 15) ?> Αντίγραφο</button>
                                        <?php if (!$arch): ?>
                                            <?php if ((int) $l['is_default']): ?>
                                                <button name="action" value="undefault" data-confirm="Να σταλούν τα email χωρίς πλαίσιο (εκτός από τα mailbox και τα πρότυπα με δικό τους);"><?= icon('x', 15) ?> Κατάργηση προεπιλογής</button>
                                            <?php else: ?>
                                                <button name="action" value="default" data-confirm="Όλα τα email των tickets θα στέλνονται με το «<?= e($l['name']) ?>». Συνέχεια;"><?= icon('check', 15) ?> Ορισμός ως προεπιλογής</button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </form>
                                    <a href="<?= url('/settings/tickets/design/' . $lid . '/export') ?>" download><?= icon('download', 15) ?> Εξαγωγή (JSON)</a>
                                    <?php if (!(int) $l['is_default']): ?>
                                        <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
                                            <?= csrf_field() ?>
                                            <?php if ($arch): ?>
                                                <button name="action" value="unarchive"><?= icon('refresh', 15) ?> Επαναφορά από το αρχείο</button>
                                            <?php else: ?>
                                                <button name="action" value="archive"><?= icon('archive', 15) ?> Αρχειοθέτηση</button>
                                            <?php endif; ?>
                                            <?php if (!$u['mailboxes'] && !$u['templates']): ?>
                                                <button class="danger" name="action" value="delete" data-confirm="Να διαγραφεί οριστικά το πλαίσιο «<?= e($l['name']) ?>» και το ιστορικό του; Δεν αναιρείται."><?= icon('trash', 15) ?> Διαγραφή</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="card ebl-empty" data-ebl-empty hidden>
                <div class="card-body"><p class="muted">Κανένα πλαίσιο δεν ταιριάζει στα φίλτρα. <button type="button" class="btn btn-ghost btn-sm" data-ebl-reset>Καθαρισμός φίλτρων</button></p></div>
            </div>
        <?php else: ?>
            <div class="card"><div class="card-body"><p class="muted">Δεν υπάρχουν πλαίσια ακόμα. Ξεκινήστε από ένα έτοιμο.</p></div></div>
        <?php endif; ?>

        <!-- Νέο πλαίσιο -->
        <dialog class="eb-dialog ebl-new" data-ebl-dialog="new" aria-labelledby="ebl-new-title">
            <form method="post" action="<?= url('/settings/tickets/design') ?>" data-ebl-new-form>
                <?= csrf_field() ?>
                <header>
                    <h2 id="ebl-new-title">Νέο πλαίσιο email</h2>
                    <button type="button" class="btn-icon" data-ebl-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
                </header>
                <div class="eb-dialog-body">
                    <div class="form-grid">
                        <div class="field span-2">
                            <label for="ebl-new-name">Όνομα</label>
                            <input class="input" id="ebl-new-name" name="name" maxlength="120" required placeholder="π.χ. Υποστήριξη – επίσημο" data-ebl-new-name autocomplete="off">
                            <span class="small ebl-rename-err" role="alert" data-ebl-new-err></span>
                        </div>
                        <div class="field">
                            <label for="ebl-new-cat">Κατηγορία <span class="muted">(προαιρετικά)</span></label>
                            <input class="input" id="ebl-new-cat" name="category" maxlength="60" list="ebl-cats" placeholder="π.χ. Υποστήριξη">
                        </div>
                        <div class="field">
                            <label for="ebl-new-desc">Περιγραφή <span class="muted">(προαιρετικά)</span></label>
                            <input class="input" id="ebl-new-desc" name="description" maxlength="500" placeholder="Πού και πότε χρησιμοποιείται">
                        </div>
                    </div>
                    <fieldset class="ebl-presets">
                        <legend>Ξεκινήστε από</legend>
                        <?php $first = true; foreach ($presets as $key => [$name, $desc, $blocks]): ?>
                            <label class="eb-preset">
                                <input type="radio" name="preset" value="<?= e($key) ?>" <?= $first ? 'checked' : '' ?> data-ebl-preset="<?= e($name) ?>">
                                <span class="eb-preset-art eb-preset-<?= e($key) ?>" aria-hidden="true">
                                    <?php foreach ($blocks as $b): ?><i class="eb-pa eb-pa-<?= e($b['type']) ?><?= ($b['style'] ?? '') === 'brand' ? ' is-brand' : '' ?>"></i><?php endforeach; ?>
                                </span>
                                <b><?= e($name) ?></b>
                                <span class="muted small"><?= e($desc) ?></span>
                            </label>
                        <?php $first = false; endforeach; ?>
                    </fieldset>
                </div>
                <footer>
                    <button type="button" class="btn btn-ghost" data-ebl-close>Άκυρο</button>
                    <button class="btn btn-primary"><?= icon('plus', 14) ?> Δημιουργία</button>
                </footer>
            </form>
        </dialog>
        <datalist id="ebl-cats"><?php foreach (array_keys($cats) as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>

        <!-- Εισαγωγή -->
        <dialog class="eb-dialog" data-ebl-dialog="import" aria-labelledby="ebl-imp-title">
            <form method="post" action="<?= url('/settings/tickets/design/import') ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <header>
                    <h2 id="ebl-imp-title">Εισαγωγή πλαισίου</h2>
                    <button type="button" class="btn-icon" data-ebl-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
                </header>
                <div class="eb-dialog-body">
                    <p class="muted small">Αρχείο JSON από «Εξαγωγή» (εδώ ή σε άλλο SoftifyOS). Εισάγονται μόνο τα blocks και το θέμα· το HTML καθαρίζεται και οι μη έγκυροι σύνδεσμοι αφαιρούνται.</p>
                    <div class="field"><label for="ebl-imp-file">Αρχείο (.json, έως 500 KB)</label><input class="input" type="file" id="ebl-imp-file" name="file" accept="application/json,.json" required></div>
                </div>
                <footer>
                    <button type="button" class="btn btn-ghost" data-ebl-close>Άκυρο</button>
                    <button class="btn btn-primary"><?= icon('upload', 14) ?> Εισαγωγή</button>
                </footer>
            </form>
        </dialog>

        <!-- Brand kit -->
        <dialog class="eb-dialog" data-ebl-dialog="kit" aria-labelledby="ebl-kit-title">
            <form method="post" action="<?= url('/settings/tickets/design/kit') ?>">
                <?= csrf_field() ?>
                <header>
                    <h2 id="ebl-kit-title">Brand kit</h2>
                    <button type="button" class="btn-icon" data-ebl-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
                </header>
                <div class="eb-dialog-body">
                    <p class="muted small">Ισχύει σε όλα τα πλαίσια που δεν ορίζουν δικό τους χρώμα, λογότυπο ή γραμματοσειρά (Θέμα → «Του brand kit»). Αλλάζετε εδώ μία φορά, ενημερώνονται όλα.</p>
                    <div class="form-grid">
                        <div class="field">
                            <label for="ebl-kit-brand">Χρώμα</label>
                            <div class="eb-color">
                                <input type="color" id="ebl-kit-brand" value="<?= e($kit['brand'] ?: '#4f46e5') ?>" data-ebl-kit-color>
                                <input class="input" name="brand" value="<?= e($kit['brand']) ?>" placeholder="του οργανισμού" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="Κωδικός χρώματος" data-ebl-kit-hex>
                            </div>
                        </div>
                        <div class="field">
                            <label for="ebl-kit-font">Γραμματοσειρά</label>
                            <select class="input" id="ebl-kit-font" name="font">
                                <?php foreach ($fonts as $k => [$label]): if ($k === 'kit') { continue; } ?><option value="<?= e($k) ?>" <?= $kit['font'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field span-2">
                            <label for="ebl-kit-logo">Λογότυπο (https URL· κενό: του οργανισμού)</label>
                            <input class="input" id="ebl-kit-logo" name="logo" value="<?= e($kit['logo']) ?>" placeholder="https://…/logo.png" maxlength="1000">
                        </div>
                    </div>
                </div>
                <footer>
                    <button type="button" class="btn btn-ghost" data-ebl-close>Άκυρο</button>
                    <button class="btn btn-primary"><?= icon('check', 14) ?> Αποθήκευση</button>
                </footer>
            </form>
        </dialog>
    </div>
</div>
<script type="application/json" data-ebl-data><?= json_encode(['check' => url('/settings/tickets/design/name-check'), 'rename' => url('/settings/tickets/design/{id}/rename')], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
