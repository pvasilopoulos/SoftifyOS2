<?php /** @var string $q  @var array $results  @var string $base  @var bool $portalOn  @var ?array $customer  @var array $s */ ?>
<nav class="hc-crumbs"><a href="<?= url($base) ?>">Αρχική</a> <span>›</span> Αναζήτηση</nav>
<?= partial('portal/_search', ['base' => $base, 'q' => $q]) ?>
<?php if ($q !== ''): ?>
    <h2 class="hc-h2"><?= count($results) ?> <?= count($results) === 1 ? 'αποτέλεσμα' : 'αποτελέσματα' ?> για «<?= e($q) ?>»</h2>
    <?php if ($results): ?>
        <?= partial('portal/_list', ['rows' => $results, 'base' => $base]) ?>
    <?php else: ?>
        <p class="muted hc-empty">Δεν βρέθηκε κάτι σχετικό. Δοκιμάστε άλλες λέξεις.</p>
    <?php endif; ?>
    <?= partial('portal/_contact', ['base' => $base, 'portalOn' => $portalOn, 'customer' => $customer, 's' => $s]) ?>
<?php endif; ?>
