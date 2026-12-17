<?php
/**
 * Επεξεργαστής συνθηκών / ενεργειών / κλιμακώσεων (σχεδιάζεται από το 58-tickets.js με το σχήμα #tks-schema).
 * @var string $kind conditions|actions|escalations  @var string $name  @var array $value  @var ?string $empty
 */
$labels = ['conditions' => 'Προσθήκη συνθήκης', 'actions' => 'Προσθήκη ενέργειας', 'escalations' => 'Προσθήκη κλιμάκωσης'];
?>
<div class="tks-builder" data-tks-builder="<?= e($kind) ?>">
    <input type="hidden" name="<?= e($name) ?>" value="<?= e(json_encode(array_values($value), JSON_UNESCAPED_UNICODE)) ?>">
    <div class="tks-builder-rows"></div>
    <div class="tks-builder-empty muted small"><?= e($empty ?? '') ?></div>
    <button type="button" class="btn btn-ghost btn-sm" data-tks-add><?= icon('plus', 13) ?> <?= e($labels[$kind] ?? 'Προσθήκη') ?></button>
</div>
