<?php /** @var array $cat  @var array $articles  @var string $base */ ?>
<nav class="hc-crumbs"><a href="<?= url($base) ?>">Αρχική</a> <span>›</span> <?= e($cat['name']) ?></nav>
<div class="hc-head">
    <h1><?= e($cat['name']) ?></h1>
    <?php if ($cat['description']): ?><p class="muted"><?= e($cat['description']) ?></p><?php endif; ?>
</div>
<?php if ($articles): ?>
    <?= partial('portal/_list', ['rows' => $articles, 'base' => $base]) ?>
<?php else: ?>
    <p class="muted hc-empty">Δεν υπάρχουν άρθρα σε αυτή την κατηγορία.</p>
<?php endif; ?>
