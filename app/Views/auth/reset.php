<?php /** @var array $row, string $token */ ?>
<div class="auth-icon"><?= icon('lock', 26) ?></div>
<h2><?= $row['purpose'] === 'invite' ? 'Καλώς ήρθατε!' : 'Νέος κωδικός' ?></h2>
<p class="muted"><?= $row['purpose'] === 'invite' ? 'Ορίστε τον κωδικό για τον λογαριασμό' : 'Ορίστε νέο κωδικό για τον λογαριασμό' ?> <strong><?= e($row['email']) ?></strong>.</p>

<form method="post" action="<?= url('/reset-password/' . $token) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="password">Νέος κωδικός</label>
        <div class="input-group">
            <input class="input<?= invalid('password') ?>" type="password" id="password" name="password" autocomplete="new-password" data-strength autofocus required>
            <button type="button" class="input-addon" data-password-toggle="password" aria-label="Εμφάνιση κωδικού"><?= icon('eye', 16) ?></button>
        </div>
        <div class="strength"><span></span></div>
        <div class="help"><?= e(App\Core\SecurityPolicy::passwordHint()) ?></div>
        <?= field_error('password') ?>
    </div>
    <div class="field">
        <label for="password_confirmation">Επιβεβαίωση κωδικού</label>
        <input class="input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit"><?= $row['purpose'] === 'invite' ? 'Ορισμός κωδικού' : 'Αλλαγή κωδικού' ?></button>
</form>
<p class="auth-switch"><a href="<?= url('/login') ?>">← Πίσω στη σύνδεση</a></p>
