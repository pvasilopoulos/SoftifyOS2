<h2>Σύνδεση</h2>
<p class="muted">Συνδεθείτε με το email ή το username σας.</p>

<form method="post" action="<?= url('/login') ?>" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="identifier">Email ή username</label>
        <input class="input<?= invalid('identifier') ?>" id="identifier" name="identifier" value="<?= e(old('identifier')) ?>" autocomplete="username" autofocus required>
        <?= field_error('identifier') ?>
    </div>
    <div class="field">
        <label for="password">Κωδικός</label>
        <div class="input-group">
            <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
            <button type="button" class="input-addon" data-password-toggle="password" aria-label="Εμφάνιση κωδικού"><?= icon('eye', 16) ?></button>
        </div>
    </div>
    <div class="auth-row">
        <label class="check">
            <input type="checkbox" name="remember" value="1">
            <span>Να με θυμάσαι</span>
        </label>
        <?php if (App\Mail\Mailer::enabled()): ?><a class="auth-forgot" href="<?= url('/forgot-password') ?>">Ξεχάσατε τον κωδικό;</a><?php endif; ?>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Σύνδεση</button>
</form>

<?php if (App\Integrations\Microsoft::loginEnabled()): ?>
    <div class="auth-divider"><span>ή</span></div>
    <a class="btn btn-ghost btn-block btn-microsoft" href="<?= url('/auth/microsoft') ?>">
        <svg width="18" height="18" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>
        Σύνδεση με Microsoft
    </a>
<?php endif; ?>

<?php if (setting('allow_registration') === '1'): ?>
    <p class="auth-switch">Δεν έχετε λογαριασμό; <a href="<?= url('/register') ?>">Εγγραφή</a></p>
<?php endif; ?>
