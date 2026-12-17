<?php
/** Αρχική κέντρου υποστήριξης. @var array $categories  @var array $popular  @var string $base  @var array $s  @var ?array $customer  @var bool $kbOpen  @var bool $portalOn */
?>
<section class="hc-hero">
    <h1><?= e($s['portal_title']) ?></h1>
    <?php if (trim((string) $s['portal_intro']) !== ''): ?><p><?= nl2br(e($s['portal_intro'])) ?></p><?php endif; ?>
    <?php if ($kbOpen): ?>
        <?= partial('portal/_search', ['base' => $base, 'q' => '']) ?>
    <?php endif; ?>
</section>

<?php if ($portalOn): ?>
    <div class="hc-actions">
        <?php if ($customer): ?>
            <a class="hc-action" href="<?= url($base . '/tickets') ?>"><?= icon('inbox', 22) ?><b>Τα αιτήματά μου</b><span>Δείτε την πορεία και απαντήστε.</span></a>
            <?php if ($s['portal_new_tickets'] === '1'): ?><a class="hc-action" href="<?= url($base . '/tickets/new') ?>"><?= icon('plus', 22) ?><b>Νέο αίτημα</b><span>Περιγράψτε τι χρειάζεστε.</span></a><?php endif; ?>
        <?php else: ?>
            <a class="hc-action" href="<?= url($base . '/login') ?>"><?= icon('user', 22) ?><b>Σύνδεση πελάτη</b><span>Με σύνδεσμο στο email σας, χωρίς κωδικό.</span></a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($kbOpen && $categories): ?>
    <h2 class="hc-h2">Θέματα</h2>
    <div class="hc-cats">
        <?php foreach ($categories as $c): ?>
            <a class="hc-cat" href="<?= url($base . '/c/' . (int) $c['id']) ?>">
                <span class="hc-cat-ic"><?= icon($c['icon'] ?: 'book', 20) ?></span>
                <b><?= e($c['name']) ?></b>
                <?php if ($c['description']): ?><span><?= e($c['description']) ?></span><?php endif; ?>
                <small><?= (int) $c['articles'] ?> <?= (int) $c['articles'] === 1 ? 'άρθρο' : 'άρθρα' ?></small>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($kbOpen && $popular): ?>
    <h2 class="hc-h2">Δημοφιλή άρθρα</h2>
    <?= partial('portal/_list', ['rows' => $popular, 'base' => $base]) ?>
<?php elseif ($kbOpen && !$categories): ?>
    <p class="muted hc-empty">Δεν υπάρχουν ακόμη άρθρα.</p>
<?php elseif (!$kbOpen): ?>
    <p class="muted hc-empty">Συνδεθείτε για να δείτε τη γνωσιακή βάση και τα αιτήματά σας.</p>
<?php endif; ?>
