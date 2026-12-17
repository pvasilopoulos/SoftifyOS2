<?php /** Επιβεβαίωση συνδέσμου σύνδεσης (το token εξαργυρώνεται μόνο με POST). @var string $token  @var bool $valid  @var string $base */ ?>
<div class="hc-narrow">
    <section class="card hc-box">
        <h1><?= icon('lock', 20) ?> Σύνδεση</h1>
        <?php if ($valid): ?>
            <p class="muted">Πατήστε «Συνέχεια» για να συνδεθείτε στην πύλη υποστήριξης.</p>
            <form method="post" action="<?= url($base . '/auth/' . rawurlencode($token)) ?>">
                <?= csrf_field() ?>
                <button class="btn btn-primary"><?= icon('check', 15) ?> Συνέχεια</button>
            </form>
        <?php else: ?>
            <div class="alert alert-warning"><?= icon('alert', 16) ?> Ο σύνδεσμος δεν ισχύει, έχει λήξει ή έχει ήδη χρησιμοποιηθεί.</div>
            <a class="btn btn-ghost" href="<?= url($base . '/login') ?>">Νέος σύνδεσμος</a>
        <?php endif; ?>
    </section>
</div>
