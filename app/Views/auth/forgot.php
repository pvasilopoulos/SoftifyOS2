<div class="auth-icon"><?= icon('key', 26) ?></div>
<h2>Ξεχάσατε τον κωδικό;</h2>
<p class="muted">Γράψτε το email του λογαριασμού σας και θα σας στείλουμε σύνδεσμο για νέο κωδικό.</p>

<form method="post" action="<?= url('/forgot-password') ?>" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="email">Email</label>
        <input class="input<?= invalid('email') ?>" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" autofocus required>
        <?= field_error('email') ?>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Αποστολή συνδέσμου</button>
</form>
<p class="auth-switch"><a href="<?= url('/login') ?>">← Πίσω στη σύνδεση</a></p>
