<?php /** @var bool $sent  @var string $base */ ?>
<div class="hc-narrow">
    <section class="card hc-box">
        <h1><?= icon('user', 20) ?> Σύνδεση πελάτη</h1>
        <?php if ($sent): ?>
            <div class="alert alert-info"><?= icon('mail', 16) ?> Αν το email είναι καταχωρισμένο, θα λάβετε σε λίγο σύνδεσμο σύνδεσης. Ισχύει 30 λεπτά και μία φορά.</div>
        <?php endif; ?>
        <p class="muted">Γράψτε το email με το οποίο επικοινωνείτε μαζί μας· θα σας στείλουμε σύνδεσμο σύνδεσης. Δεν χρειάζεται κωδικός.</p>
        <form method="post" action="<?= url($base . '/login') ?>" class="stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="hc-email">Email</label>
                <input class="input<?= invalid('email') ?>" type="email" id="hc-email" name="email" value="<?= e((string) old('email', '')) ?>" autocomplete="email" required maxlength="190">
                <?= field_error('email') ?>
            </div>
            <button class="btn btn-primary"><?= icon('send', 15) ?> Αποστολή συνδέσμου</button>
        </form>
    </section>
</div>
