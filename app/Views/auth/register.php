<h2>Δημιουργία λογαριασμού</h2>
<p class="muted">Συμπληρώστε τα στοιχεία σας.</p>

<form method="post" action="<?= url('/register') ?>" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="name">Ονοματεπώνυμο</label>
        <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e(old('name')) ?>" required>
        <?= field_error('name') ?>
    </div>
    <div class="field">
        <label for="email">Email</label>
        <input class="input<?= invalid('email') ?>" type="email" id="email" name="email" value="<?= e(old('email')) ?>" required>
        <?= field_error('email') ?>
    </div>
    <div class="field">
        <label for="password">Κωδικός</label>
        <input class="input<?= invalid('password') ?>" type="password" id="password" name="password" data-strength required>
        <div class="strength"><span></span></div>
        <div class="help"><?= e(App\Core\SecurityPolicy::passwordHint()) ?></div>
        <?= field_error('password') ?>
    </div>
    <div class="field">
        <label for="password_confirmation">Επιβεβαίωση κωδικού</label>
        <input class="input" type="password" id="password_confirmation" name="password_confirmation" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Εγγραφή</button>
</form>
<p class="auth-switch">Έχετε ήδη λογαριασμό; <a href="<?= url('/login') ?>">Σύνδεση</a></p>
