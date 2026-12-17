<?php /** @var string $base  @var string $q */ ?>
<form class="hc-search" method="get" action="<?= url($base . '/search') ?>" role="search">
    <?= icon('search', 18) ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Αναζητήστε μια απάντηση…" aria-label="Αναζήτηση στη γνωσιακή βάση" maxlength="120" required>
    <button class="btn btn-primary">Αναζήτηση</button>
</form>
