<?php
/** @var string $reason disabled|connect|error, ?string $message */
?>
<div class="page-header">
    <div>
        <h1>Microsoft 365</h1>
        <p class="subtitle">Email και ημερολόγιο Outlook μέσα από την εφαρμογή.</p>
    </div>
</div>
<div class="card">
    <div class="empty">
        <?php require __DIR__ . '/_logo.php'; ?>
        <?php if ($reason === 'disabled'): ?>
            <h3>Ο connector Microsoft 365 δεν είναι ενεργός</h3>
            <p>Ο διαχειριστής πρέπει να ρυθμίσει την εφαρμογή Microsoft και να ενεργοποιήσει τον connector.</p>
            <?php if (can('settings.view')): ?>
                <a class="btn btn-primary" href="<?= url('/settings/microsoft') ?>"><?= icon('settings', 16) ?> Ρυθμίσεις Microsoft 365</a>
            <?php endif; ?>
        <?php elseif ($reason === 'error'): ?>
            <h3>Δεν ήταν δυνατή η επικοινωνία με το Microsoft 365</h3>
            <p><?= e((string) $message) ?></p>
            <a class="btn btn-ghost" href="<?= e($_SERVER['REQUEST_URI'] ?? url('/m365')) ?>"><?= icon('refresh', 16) ?> Δοκιμή ξανά</a>
        <?php else: ?>
            <h3>Συνδέστε τον λογαριασμό σας Microsoft</h3>
            <p><?= e($message ?: 'Για να βλέπετε και να στέλνετε email και να διαχειρίζεστε το ημερολόγιο Outlook, συνδέστε τον λογαριασμό σας Microsoft 365.') ?></p>
            <?php if (can('m365.connect')): ?>
                <form method="post" action="<?= url('/m365/connect') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="<?= e(strtok($_SERVER['REQUEST_URI'] ?? '', '#')) ?>">
                    <button class="btn btn-primary btn-microsoft" type="submit"><?php require __DIR__ . '/_logo.php'; ?> Σύνδεση με Microsoft 365</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
