<?php
/** @var ?array $account, bool $connected, bool $enabled, ?array $summary, ?string $error */
$fmt = static fn (?string $dt) => $dt ? date('d/m/Y H:i', strtotime($dt)) : '—';
?>
<div class="page-header">
    <div>
        <h1>Microsoft 365</h1>
        <p class="subtitle">Ο λογαριασμός σας Microsoft: σύνδεση, Email και Ημερολόγιο Outlook.</p>
    </div>
    <?php if (can('settings.view')): ?>
        <div class="actions"><a class="btn btn-ghost" href="<?= url('/settings/microsoft') ?>"><?= icon('settings', 16) ?> Ρυθμίσεις</a></div>
    <?php endif; ?>
</div>

<?php if ($error): ?><div class="alert alert-warning"><?= icon('alert', 16) ?> <span><?= e($error) ?></span></div><?php endif; ?>

<div class="card" style="margin-bottom:16px">
    <div class="card-body ms-status">
        <div class="ms-logo"><?php require __DIR__ . '/_logo.php'; ?></div>
        <div style="flex:1;min-width:0">
            <?php if ($account): ?>
                <strong><?= e($account['name'] ?: $account['email']) ?></strong>
                <div class="muted small"><?= e((string) $account['email']) ?></div>
                <div class="small" style="margin-top:4px">
                    <span class="ms-dot <?= $connected ? 'on' : ($account['last_error'] ? 'err' : '') ?>"></span>
                    <?= $connected ? 'Email & Ημερολόγιο συνδεδεμένα από ' . e($fmt($account['connected_at'])) : 'Συνδεδεμένος μόνο για σύνδεση (login)' ?>
                    <?php if ($account['last_login_at']): ?> · τελευταία σύνδεση με Microsoft <?= e($fmt($account['last_login_at'])) ?><?php endif; ?>
                </div>
            <?php else: ?>
                <strong>Δεν έχει συνδεθεί λογαριασμός Microsoft</strong>
                <div class="muted small">Συνδέστε τον για Email, Ημερολόγιο και για σύνδεση στην εφαρμογή με Microsoft.</div>
            <?php endif; ?>
        </div>
        <div class="actions" style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($enabled && can('m365.connect') && !$connected): ?>
                <form method="post" action="<?= url('/m365/connect') ?>"><?= csrf_field() ?>
                    <button class="btn btn-primary" type="submit"><?= icon('link', 16) ?> <?= $account ? 'Σύνδεση Email & Ημερολογίου' : 'Σύνδεση με Microsoft 365' ?></button>
                </form>
            <?php endif; ?>
            <?php if ($account && can('m365.connect')): ?>
                <form method="post" action="<?= url('/m365/disconnect') ?>" data-confirm="Αποσύνδεση του λογαριασμού Microsoft;"><?= csrf_field() ?>
                    <?php if (!$connected): ?><input type="hidden" name="unlink" value="1"><?php endif; ?>
                    <button class="btn btn-ghost" type="submit"><?= icon('x', 16) ?> Αποσύνδεση</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$enabled): ?>
    <div class="alert alert-info"><?= icon('info', 16) ?> <span>Ο connector Microsoft 365 δεν έχει ενεργοποιηθεί από τον διαχειριστή.</span></div>
<?php endif; ?>

<div class="ms-grid" style="margin-bottom:16px">
    <?php if (can('m365.mail')): ?>
        <a class="ms-tile" href="<?= url('/m365/mail') ?>">
            <?= icon('mail', 22) ?>
            <div><strong>Email</strong><small><?= $summary && $summary['unread'] !== null ? $summary['unread'] . ' μη αναγνωσμένα στα Εισερχόμενα' : 'Εισερχόμενα, αποστολή και απάντηση' ?></small></div>
        </a>
        <a class="ms-tile" href="<?= url('/m365/mail/compose') ?>">
            <?= icon('send', 22) ?>
            <div><strong>Νέο email</strong><small>Αποστολή από τον λογαριασμό σας</small></div>
        </a>
    <?php endif; ?>
    <?php if (can('m365.calendar')): ?>
        <a class="ms-tile" href="<?= url('/m365/calendar') ?>">
            <?= icon('calendar', 22) ?>
            <div><strong>Ημερολόγιο Outlook</strong><small>Εβδομάδα, νέες συναντήσεις και Teams</small></div>
        </a>
    <?php endif; ?>
</div>

<?php if ($summary && can('m365.calendar')): ?>
    <div class="card">
        <div class="card-header"><h3><?= icon('calendar', 16) ?> Επόμενες 7 ημέρες</h3><a class="small" href="<?= url('/m365/calendar') ?>">Ημερολόγιο</a></div>
        <?php if (!$summary['events']): ?>
            <div class="empty small">Καμία συνάντηση.</div>
        <?php else: ?>
            <ul class="ms-list">
                <?php foreach ($summary['events'] as $ev): ?>
                    <li><a href="<?= e((string) ($ev['webLink'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer">
                        <span class="ms-from"><?= e(date('D d/m H:i', strtotime((string) $ev['start']['dateTime']))) ?></span>
                        <span class="ms-subj"><?= e((string) ($ev['subject'] ?: '(χωρίς τίτλο)')) ?><?php if (!empty($ev['location']['displayName'])): ?> <span class="ms-prev">· <?= e($ev['location']['displayName']) ?></span><?php endif; ?></span>
                        <time><?= !empty($ev['onlineMeeting']['joinUrl']) ? 'Teams' : '' ?></time>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>
