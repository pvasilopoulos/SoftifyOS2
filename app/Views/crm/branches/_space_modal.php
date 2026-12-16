<?php
/**
 * Modal δημιουργίας/επεξεργασίας χώρου.
 * @var string $modalId  @var string $action  @var array|null $space  @var array $cfValues (δικά σας πεδία)
 * @var array|null $branch  το υποκατάστημα (για τις τιμές «από υποκατάστημα»)
 */
$sp = $space ?? null;
$sv = static fn (string $k, mixed $d = '') => $sp[$k] ?? $d;
$types = App\Crm\Lists::get('space_type');
?>
<div class="modal" id="<?= e($modalId) ?>" hidden>
    <form class="modal-box modal-form" method="post" action="<?= e($action) ?>">
        <?= csrf_field() ?>
        <h3><?= icon('layers', 18) ?> <?= $sp ? 'Επεξεργασία χώρου' : 'Νέος χώρος' ?></h3>
        <div class="form-grid">
            <div class="field span-2"><label>Ονομασία</label><input class="input" name="name" value="<?= e($sv('name')) ?>" required maxlength="150" placeholder="π.χ. Αίθουσα συσκέψεων Α"></div>
            <div class="field span-2"><label>Διακριτικός τίτλος</label><input class="input" name="trade_name" value="<?= e($sv('trade_name')) ?>" maxlength="150" placeholder="π.χ. Meeting Room A"></div>
            <div class="field">
                <label>Τύπος</label>
                <select class="input" name="type_id">
                    <option value="">—</option>
                    <?php foreach ($types as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= (int) $sv('type_id', 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Κωδικός</label><input class="input mono" name="code" value="<?= e($sv('code')) ?>" maxlength="40"></div>
            <div class="field"><label>Όροφος</label><input class="input" name="floor" value="<?= e($sv('floor')) ?>" maxlength="20" placeholder="π.χ. 2ος, Ισόγειο"></div>
            <div class="field"><label>Εμβαδόν (m²)</label><input class="input" name="area_m2" inputmode="decimal" value="<?= $sv('area_m2') !== '' && $sv('area_m2') !== null ? e(number_el($sv('area_m2'), 2)) : '' ?>"></div>
            <div class="field"><label>Χωρητικότητα (άτομα)</label><input class="input" type="number" min="0" name="capacity" value="<?= e($sv('capacity')) ?>"></div>
            <div class="field span-2"><label>Σημειώσεις</label><textarea class="input" name="notes" rows="2"><?= e($sv('notes')) ?></textarea></div>
            <?= partial('crm/branches/_ops_fields', ['vals' => $sp ?? [], 'parent' => $branch ?? []]) ?>
            <?= App\Crm\CustomFields::formHtml('space', $cfValues ?? [], 'cf_' . $modalId . '_') ?>
            <label class="check"><input type="checkbox" name="active" value="1" <?= $sv('active', 1) ? 'checked' : '' ?>> Ενεργός</label>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
        </div>
    </form>
</div>
