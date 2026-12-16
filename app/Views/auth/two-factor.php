<div class="auth-icon"><?= icon('lock', 26) ?></div>
<h2>Έλεγχος δύο βημάτων</h2>
<p class="muted">Πληκτρολογήστε τον 6ψήφιο κωδικό από την εφαρμογή authenticator.</p>

<form method="post" action="<?= url('/two-factor') ?>" class="stack">
    <?= csrf_field() ?>
    <input class="input otp-input" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="000000" autofocus required>
    <button class="btn btn-primary btn-block" type="submit">Επαλήθευση</button>
</form>
<p class="auth-switch"><a href="<?= url('/login') ?>">← Πίσω στη σύνδεση</a></p>
