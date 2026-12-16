<?php
$me = auth();
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Καλημέρα' : ($hour < 18 ? 'Καλό απόγευμα' : 'Καλησπέρα');
$myRoles = array_filter($resolved['roles'], static fn ($r) => $r['direct']);
?>
<div class="page-header">
    <div>
        <h1><?= e($greeting) ?>, <?= e(explode(' ', $me['name'])[0]) ?> 👋</h1>
        <p class="subtitle">
            <?php foreach ($myRoles as $r): ?><?= role_chip($r['role']) ?> <?php endforeach; ?>
            <span class="muted">· <?= App\Core\Gate::isSuper((int) $me['id']) ? 'Πλήρης πρόσβαση' : count(array_diff_key($resolved['allow'], $resolved['deny'])) . ' ενεργά δικαιώματα' ?></span>
        </p>
    </div>
    <div class="actions">
        <?php if (can('users.create')): ?>
            <a class="btn btn-primary btn-icon-only" href="<?= url('/users/create') ?>" title="Νέος χρήστης" aria-label="Νέος χρήστης"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($stats): ?>
<div class="grid grid-4">
    <a class="stat" href="<?= can('users.view') ? url('/users') : '#' ?>">
        <div class="stat-icon" style="--c:#6366f1"><?= icon('users', 20) ?></div>
        <div>
            <div class="stat-value" data-count="<?= (int) $stats['total'] ?>"><?= (int) $stats['total'] ?></div>
            <div class="stat-label">Χρήστες <span class="trend up">+<?= (int) $stats['new_month'] ?> / 30ημ.</span></div>
        </div>
    </a>
    <a class="stat" href="<?= can('users.view') ? url('/users', ['status' => 'active']) : '#' ?>">
        <div class="stat-icon" style="--c:#10b981"><?= icon('user-check', 20) ?></div>
        <div>
            <div class="stat-value" data-count="<?= (int) $stats['active'] ?>"><?= (int) $stats['active'] ?></div>
            <div class="stat-label">Ενεργοί · <span class="online-dot"></span> <?= (int) $stats['online'] ?> online</div>
        </div>
    </a>
    <a class="stat" href="<?= can('users.view') ? url('/users', ['status' => 'pending']) : '#' ?>">
        <div class="stat-icon" style="--c:#f59e0b"><?= icon('clock', 20) ?></div>
        <div>
            <div class="stat-value" data-count="<?= (int) $stats['pending'] ?>"><?= (int) $stats['pending'] ?></div>
            <div class="stat-label">Σε αναμονή έγκρισης</div>
        </div>
    </a>
    <a class="stat" href="<?= can('audit.view') ? url('/audit', ['action' => 'auth.failed']) : '#' ?>">
        <div class="stat-icon" style="--c:#ef4444"><?= icon('alert', 20) ?></div>
        <div>
            <div class="stat-value" data-count="<?= (int) $stats['failed_24h'] ?>"><?= (int) $stats['failed_24h'] ?></div>
            <div class="stat-label">Αποτυχημένες συνδέσεις 24ώρου</div>
        </div>
    </a>
</div>

<div class="grid grid-3-1 mt">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Δραστηριότητα συνδέσεων</h3>
                <p class="muted small">Τελευταίες 14 ημέρες</p>
            </div>
            <div class="legend">
                <span><i style="background:var(--primary)"></i> Επιτυχείς</span>
                <span><i style="background:var(--danger)"></i> Αποτυχημένες</span>
            </div>
        </div>
        <div class="card-body">
            <div class="chart" data-chart='<?= e(json_encode($chart, JSON_UNESCAPED_UNICODE)) ?>'></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Κατανομή ρόλων</h3></div>
        <div class="card-body">
            <?php $maxRole = max([1, ...array_map('intval', array_column($roles, 'total'))]); ?>
            <div class="bars">
                <?php foreach ($roles as $r): ?>
                    <div class="bar-row">
                        <div class="bar-label"><span class="swatch" style="background:<?= e($r['color']) ?>"></span><?= e($r['label']) ?></div>
                        <div class="bar-track"><div class="bar-fill" style="width:<?= round($r['total'] / $maxRole * 100) ?>%;background:<?= e($r['color']) ?>"></div></div>
                        <div class="bar-value"><?= (int) $r['total'] ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mini-stats">
                <div><strong><?= (int) $stats['roles'] ?></strong><span>Ρόλοι</span></div>
                <div><strong><?= (int) $stats['permissions'] ?></strong><span>Δικαιώματα</span></div>
                <div><strong><?= (int) $stats['suspended'] ?></strong><span>Σε αναστολή</span></div>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="card-body empty">
        <?= icon('shield', 36) ?>
        <h3>Καλώς ήρθατε</h3>
        <p class="muted">Ο λογαριασμός σας δεν έχει πρόσβαση στα στατιστικά. Επικοινωνήστε με τον διαχειριστή αν χρειάζεστε περισσότερα δικαιώματα.</p>
        <a class="btn btn-ghost" href="<?= url('/profile#permissions') ?>">Δείτε τα δικαιώματά σας</a>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-2 mt">
    <div class="card">
        <div class="card-header">
            <h3><?= can('audit.view') ? 'Πρόσφατη δραστηριότητα' : 'Η δραστηριότητά μου' ?></h3>
            <?php if (can('audit.view')): ?><a class="link" href="<?= url('/audit') ?>">Όλη η καταγραφή →</a><?php endif; ?>
        </div>
        <div class="card-body">
            <?= partial('partials/timeline', ['items' => $recent, 'showUser' => can('audit.view')]) ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Ασφάλεια λογαριασμού</h3></div>
        <div class="card-body">
            <?php
            $checks = [
                ['Έλεγχος δύο βημάτων', (bool) $me['totp_enabled'], $me['totp_enabled'] ? 'Ενεργός' : 'Συνιστάται η ενεργοποίηση'],
                ['Κωδικός πρόσβασης', !$me['must_change_password'], $me['password_changed_at'] ? 'Αλλαγή ' . time_ago($me['password_changed_at']) : 'Δεν έχει αλλάξει ποτέ'],
                ['Τελευταία σύνδεση', true, format_date($me['last_login_at']) . ' · ' . ($me['last_login_ip'] ?? '')],
            ];
            $score = (int) round(count(array_filter(array_column($checks, 1))) / count($checks) * 100);
            ?>
            <div class="score">
                <div class="score-ring" style="--p:<?= $score ?>"><span><?= $score ?>%</span></div>
                <div>
                    <strong>Βαθμός ασφάλειας</strong>
                    <p class="muted small">Βελτιώστε τον ενεργοποιώντας όλα τα μέτρα προστασίας.</p>
                </div>
            </div>
            <ul class="checklist">
                <?php foreach ($checks as [$label, $ok, $hint]): ?>
                    <li class="<?= $ok ? 'ok' : 'warn' ?>">
                        <span class="check-icon"><?= icon($ok ? 'check' : 'alert', 14) ?></span>
                        <div><strong><?= e($label) ?></strong><small><?= e($hint) ?></small></div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="btn btn-ghost btn-block" href="<?= url('/profile#security') ?>"><?= icon('lock', 16) ?> Ρυθμίσεις ασφαλείας</a>
        </div>
    </div>
</div>
