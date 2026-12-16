<?php
/**
 * Γραμμή αποθηκευμένων προβολών πάνω από μια λίστα: αναπτυσσόμενη επιλογή προβολής (αγαπημένες πρώτες, αναζήτηση),
 * ένδειξη «Τροποποιημένη» με Αποθήκευση / Αποθήκευση ως νέα / Επαναφορά.
 *
 * @var string $entity
 */
use App\Crm\ListViews;
use App\Crm\SavedViews;

$listUrl = ListViews::entities()[$entity]['url'];
$views = SavedViews::visible($entity);
$pinned = SavedViews::pinned($entity);
$reqId = SavedViews::requestedId();
$active = $reqId ? ($views[$reqId] ?? null) : null;
$dirty = $active ? SavedViews::isDirty($entity, $active) : false;
$hasQuery = !$active && SavedViews::currentQuery() !== [];
$prefs = SavedViews::prefs($entity);
$myDefault = (int) ($prefs['default'] ?? 0);
$canShare = SavedViews::canShare();
$roles = [];
if ($canShare) {
    foreach (db()->all("SELECT id, label FROM roles WHERE scope = 'tenant' ORDER BY level DESC, label") as $r) {
        $roles[] = ['id' => (int) $r['id'], 'label' => $r['label']];
    }
}
$data = [];
foreach ($views as $v) {
    $data[] = [
        'id' => $v['id'], 'name' => $v['name'], 'description' => $v['description'], 'icon' => $v['icon'], 'color' => $v['color'],
        'scope' => $v['scope'], 'scope_id' => $v['scope_id'], 'scope_label' => SavedViews::scopeLabel($v),
        'locked' => $v['locked'], 'is_default' => $v['is_default'], 'my_default' => $v['id'] === $myDefault,
        'pinned' => in_array($v['id'], $pinned, true), 'can_edit' => SavedViews::canEdit($v),
        'relative' => str_contains(json_encode($v['query']), '"@'),
        'url' => SavedViews::url($v, $listUrl), 'owner' => $v['owner_name'], 'updated_at' => $v['updated_at'],
    ];
}
$viewIcon = static fn (?array $v, int $size = 14) => '<span class="sv-ico" style="--c:' . e($v['color'] ?? '#64748b') . '">' . icon($v['icon'] ?? 'list', $size) . '</span>';
$groups = ['tenant' => 'Οργανισμού', 'role' => 'Ρόλου', 'user' => 'Προσωπικές'];
?>
<div class="sv-bar" data-sv data-entity="<?= e($entity) ?>" data-base="<?= e(url('/crm/saved-views/' . $entity)) ?>"
     data-list-url="<?= e(url($listUrl)) ?>" data-active="<?= (int) ($active['id'] ?? 0) ?>" data-can-share="<?= $canShare ? '1' : '' ?>">
    <script type="application/json" data-sv-data><?= json_encode(['views' => $data, 'roles' => $roles, 'icons' => SavedViews::ICONS, 'colors' => SavedViews::COLORS], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <template data-sv-icons><?php foreach (SavedViews::ICONS as $ic): ?><span data-icon="<?= e($ic) ?>"><?= icon($ic, 16) ?></span><?php endforeach; ?></template>
    <div class="sv-more">
            <button type="button" class="sv-pick<?= $active ? ' has-view' : '' ?>" data-sv-menu aria-haspopup="true" aria-expanded="false" title="Επιλογή προβολής λίστας">
                <?= $active ? $viewIcon($active) : '<span class="sv-ico" style="--c:#64748b">' . icon('list', 14) . '</span>' ?>
                <span class="sv-pick-text"><small>Προβολή</small><span class="sv-name"><?= e($active['name'] ?? 'Όλα') ?></span></span>
                <?php if ($active && $active['locked']): ?><span class="sv-flag" title="Κλειδωμένη"><?= icon('lock', 11) ?></span><?php endif; ?>
                <?php if ($dirty): ?><span class="sv-dot" title="Τροποποιημένη"></span><?php endif; ?>
                <?php if ($views): ?><span class="sv-count" title="Αποθηκευμένες προβολές"><?= count($views) ?></span><?php endif; ?>
                <span class="sv-caret"><?= icon('chevron', 14) ?></span>
            </button>
            <div class="sv-menu" data-sv-pop hidden>
                <div class="sv-menu-search"><?= icon('search', 14) ?><input type="text" placeholder="Αναζήτηση προβολής…" data-sv-q aria-label="Αναζήτηση προβολής"></div>
                <div class="sv-menu-body">
                    <div class="sv-group" data-sv-group>
                        <div class="sv-row<?= !$active ? ' is-active' : '' ?>" data-sv-row="0" data-search="όλα όλες εγγραφές">
                            <a href="<?= e(url($listUrl, ['sv' => 0])) ?>" class="sv-row-main">
                                <span class="sv-ico" style="--c:#64748b"><?= icon('list', 15) ?></span>
                                <span class="sv-row-text"><strong>Όλα</strong><small>Όλες οι εγγραφές, χωρίς αποθηκευμένη προβολή</small></span>
                            </a>
                            <?php if (!$active): ?><span class="sv-check"><?= icon('check', 15) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <?php if (!$views): ?>
                        <div class="sv-empty"><?= icon('layers', 22) ?><p><strong>Δεν υπάρχουν αποθηκευμένες προβολές.</strong><br>Ρυθμίστε φίλτρα και στήλες και αποθηκεύστε τα ως προβολή για να τα ξαναβρίσκετε με ένα κλικ.</p></div>
                    <?php endif; ?>
                    <?php
                    $fav = array_values(array_filter(array_map(static fn ($id) => $views[$id] ?? null, $pinned)));
                    $sections = ['fav' => ['Αγαπημένες', $fav]];
                    foreach ($groups as $gk => $gl) {
                        $sections[$gk] = [$gl, array_filter($views, static fn ($v) => $v['scope'] === $gk && !in_array($v['id'], $pinned, true))];
                    }
                    foreach ($sections as $gk => [$gl, $gv]): if (!$gv) { continue; } ?>
                        <div class="sv-group" data-sv-group>
                            <div class="sv-group-head"><?= $gk === 'fav' ? icon('star', 11) . ' ' : '' ?><?= e($gl) ?> <span><?= count($gv) ?></span></div>
                            <?php foreach ($gv as $v): $isFav = in_array($v['id'], $pinned, true); $isAct = $active && $active['id'] === $v['id']; ?>
                                <div class="sv-row<?= $isAct ? ' is-active' : '' ?>" data-sv-row="<?= $v['id'] ?>" data-search="<?= e(mb_strtolower($v['name'] . ' ' . ($v['description'] ?? '') . ' ' . SavedViews::scopeLabel($v))) ?>">
                                    <a href="<?= e(SavedViews::url($v, $listUrl)) ?>" class="sv-row-main">
                                        <?= $viewIcon($v, 15) ?>
                                        <span class="sv-row-text">
                                            <strong><?= e($v['name']) ?><?php if ($isAct && $dirty): ?> <span class="sv-dot" title="Τροποποιημένη"></span><?php endif; ?></strong>
                                            <small><?= e(SavedViews::scopeLabel($v)) ?><?= $v['locked'] ? ' · κλειδωμένη' : '' ?><?= $v['is_default'] ? ' · προεπιλογή' : '' ?><?= $v['id'] === $myDefault ? ' · η προεπιλογή μου' : '' ?><?= $v['description'] ? ' · ' . e($v['description']) : '' ?></small>
                                        </span>
                                    </a>
                                    <?php if ($isAct): ?><span class="sv-check"><?= icon('check', 15) ?></span><?php endif; ?>
                                    <button type="button" class="sv-icon-btn<?= $isFav ? ' is-on' : '' ?>" data-sv-pin="<?= $v['id'] ?>" title="<?= $isFav ? 'Αφαίρεση από τις αγαπημένες' : 'Προσθήκη στις αγαπημένες' ?>"><?= icon('star', 14) ?></button>
                                    <button type="button" class="sv-icon-btn" data-sv-actions="<?= $v['id'] ?>" title="Ενέργειες"><?= icon('more', 14) ?></button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                    <p class="sv-none" data-sv-none hidden>Δεν βρέθηκε προβολή.</p>
                </div>
                <div class="sv-menu-foot">
                    <button type="button" class="btn btn-primary btn-sm" data-sv-new><?= icon('plus', 14) ?> Νέα προβολή από την τρέχουσα</button>
                    <?php if ($canShare): ?><a class="link-btn" href="<?= e(url('/crm/saved-views', ['entity' => $entity])) ?>"><?= icon('settings', 13) ?> Διαχείριση</a><?php endif; ?>
                </div>
            </div>
    </div>
    <div class="sv-state">
        <?php if ($active && $dirty): ?>
            <span class="sv-dirty"><span class="sv-dot"></span> Τροποποιημένη</span>
            <?php if (SavedViews::canEdit($active)): ?><button type="button" class="btn btn-primary btn-sm" data-sv-save="<?= $active['id'] ?>"><?= icon('check', 14) ?> Αποθήκευση</button><?php endif; ?>
            <button type="button" class="btn btn-ghost btn-sm" data-sv-new><?= icon('copy', 14) ?> <span>Αποθήκευση ως νέα</span></button>
            <button type="button" class="btn btn-ghost btn-sm" data-sv-reset="<?= $active['id'] ?>" title="Επαναφορά στην αποθηκευμένη προβολή"><?= icon('refresh', 14) ?> <span>Επαναφορά</span></button>
        <?php elseif ($hasQuery): ?>
            <button type="button" class="btn btn-ghost btn-sm" data-sv-new><?= icon('plus', 14) ?> <span>Αποθήκευση ως προβολή</span></button>
        <?php elseif ($active): ?>
            <?php if (SavedViews::canEdit($active)): ?><button type="button" class="btn btn-ghost btn-sm btn-icon" data-sv-edit="<?= $active['id'] ?>" title="Ρυθμίσεις προβολής"><?= icon('settings', 14) ?></button><?php endif; ?>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost btn-sm btn-icon" data-sv-link title="Αντιγραφή συνδέσμου της προβολής"><?= icon('link', 14) ?></button>
    </div>
</div>
