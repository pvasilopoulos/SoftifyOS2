<?php
/**
 * Φίλτρα πεδίων (μέσα στη φόρμα GET της λίστας): τα ενεργά φίλτρα πεδίων + κουμπί «Φίλτρα πεδίων»
 * για να διαλέξει ο χρήστης ποια πεδία (πελάτη, υποκαταστήματος, χώρου, δικά σας — και μελλοντικά) θέλει.
 *
 * @var string $entity  λίστα του ListViews (companies, branches)
 * @var array  $lv      ενεργές ρυθμίσεις (ListViews::forCurrentUser)
 */
use App\Crm\FieldCatalog;
use App\Crm\ListViews;

$def = ListViews::definition($entity);
if (!$def['filterGroups']) {
    return;
}
$enabled = array_values(array_filter($lv['filters'] ?? [], static fn ($k) => str_starts_with($k, 'ff:') && isset($def['filters'][$k])));
$fields = array_filter(array_map(static fn ($k) => FieldCatalog::get(substr($k, 3)), $enabled));
$lockedF = !empty($lv['lock']['filters']);
$srcF = ListViews::resolve($entity)['source']['filters'] ?? 'default';
$activeN = count(array_filter($fields, static fn ($f) => FieldCatalog::active(FieldCatalog::input($f['key']))));
$menuId = 'ff-menu-' . $entity;
?>
<div class="ff-bar" data-ff-bar data-ff-save-url="<?= e(url("/crm/list-views/{$entity}/mine")) ?>" <?= $lockedF ? 'data-ff-locked' : '' ?>>
    <?php foreach ($fields as $f): ?>
        <?= FieldCatalog::filterHtml($f) ?>
    <?php endforeach; ?>
    <div class="ff-pick">
        <button type="button" class="btn btn-ghost btn-sm" data-ff-toggle aria-expanded="false" aria-controls="<?= e($menuId) ?>">
            <?= icon($lockedF ? 'lock' : 'filter', 14) ?> Φίλτρα πεδίων<?php if ($fields): ?> <span class="count"><?= $activeN ? $activeN . '/' : '' ?><?= count($fields) ?></span><?php endif; ?>
        </button>
        <div class="ff-menu" id="<?= e($menuId) ?>" role="dialog" aria-label="Φίλτρα πεδίων" hidden>
            <div class="ff-menu-head">
                <strong>Φίλτρα πεδίων</strong>
                <?php if (!$lockedF && $srcF === 'mine'): ?><button type="button" class="link-btn" data-ff-reset>Επαναφορά</button><?php endif; ?>
            </div>
            <p class="adv-cols-note">Πηγή: <span class="lv-src lv-src-<?= e($srcF) ?>"><?= e(ListViews::scopeLabel($srcF)) ?></span> · διαθέσιμα όλα τα πεδία, και όσα προσθέσετε στο μέλλον</p>
            <?php if ($lockedF): ?><p class="adv-cols-locked"><?= icon('lock', 12) ?> Τα φίλτρα ορίζονται από τον διαχειριστή.</p><?php endif; ?>
            <input class="input ff-search" type="search" placeholder="Αναζήτηση πεδίου…" aria-label="Αναζήτηση πεδίου" data-ff-search form="ff-none">
            <div class="ff-menu-body">
                <?php foreach ($def['filterGroups'] as $gl => $gf): ?>
                    <fieldset <?= $lockedF ? 'disabled' : '' ?>>
                        <legend><?= e($gl) ?></legend>
                        <?php foreach ($gf as $fk => $fl): ?>
                            <label class="check" data-ff-item><input type="checkbox" value="<?= e($fk) ?>" data-ff-key form="ff-none" <?= in_array($fk, $enabled, true) ? 'checked' : '' ?>> <span><?= e($fl) ?></span></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
                <p class="muted small" data-ff-empty hidden>Δεν βρέθηκε πεδίο.</p>
            </div>
            <div class="ff-menu-foot">
                <?php if (can('crm.customize')): ?><a class="small" href="<?= url('/crm/list-views', ['entity' => $entity]) ?>">Για οργανισμό / ρόλους →</a><?php endif; ?>
                <?php if (!$lockedF): ?><button type="button" class="btn btn-primary btn-sm" data-ff-apply><?= icon('check', 14) ?> Εφαρμογή</button><?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($activeN): ?>
        <button type="button" class="link-btn ff-clear" data-ff-clear><?= icon('x', 12) ?> Καθαρισμός φίλτρων πεδίων</button>
    <?php endif; ?>
</div>
