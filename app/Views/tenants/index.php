<?php $canManage = App\Core\Gate::allowsGlobal((int) auth()['id'], 'tenants.manage'); ?>
<div class="page-header">
    <div>
        <h1>Οργανισμοί πλατφόρμας</h1>
        <p class="subtitle">Multi-tenant: κάθε οργανισμός έχει απομονωμένα δεδομένα, μέλη και ρυθμίσεις.</p>
    </div>
    <?php if ($canManage): ?><div class="actions"><button class="btn btn-primary btn-icon-only" data-modal-open="#new-tenant" title="Νέος οργανισμός" aria-label="Νέος οργανισμός"><?= icon('plus', 16) ?></button></div><?php endif; ?>
</div>

<div class="grid grid-3">
    <div class="stat card"><div class="stat-icon tone-primary"><?= icon('globe') ?></div><div><div class="stat-value"><?= (int) $totals['total'] ?></div><div class="stat-label">Οργανισμοί</div></div></div>
    <div class="stat card"><div class="stat-icon tone-success"><?= icon('check') ?></div><div><div class="stat-value"><?= (int) $totals['active'] ?></div><div class="stat-label">Ενεργοί</div></div></div>
    <div class="stat card"><div class="stat-icon tone-danger"><?= icon('lock') ?></div><div><div class="stat-value"><?= (int) $totals['suspended'] ?></div><div class="stat-label">Σε αναστολή</div></div></div>
</div>

<div class="card mt">
    <form class="toolbar" method="get" action="<?= url('/tenants') ?>">
        <div class="search-box"><?= icon('search', 16) ?><input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Όνομα ή slug…" data-autosubmit-delay></div>
        <select class="input" name="status" data-autosubmit>
            <option value="">Όλες οι καταστάσεις</option>
            <option value="active" <?= ($_GET['status'] ?? '') === 'active' ? 'selected' : '' ?>>Ενεργοί</option>
            <option value="suspended" <?= ($_GET['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Σε αναστολή</option>
        </select>
    </form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Οργανισμός</th><th>Πακέτο</th><th>Ιδιοκτήτης</th><th class="text-right">Μέλη</th><th class="text-right hide-mobile">Επαφές</th><th class="text-right hide-mobile">Ευκαιρίες</th><th class="text-right hide-mobile">Κερδισμένα</th><th>Κατάσταση</th></tr></thead>
            <tbody>
            <?php foreach ($page['items'] as $t): ?>
                <tr>
                    <td><a class="user-cell" href="<?= url("/tenants/{$t['id']}") ?>"><span class="tenant-dot sm" style="--c:<?= e($t['color']) ?>"><?= e(mb_strtoupper(mb_substr($t['name'], 0, 1))) ?></span><span><strong><?= e($t['name']) ?></strong><small><?= e($t['slug']) ?> · <?= e(format_date($t['created_at'], 'd/m/Y')) ?></small></span></a></td>
                    <td><span class="badge badge-muted plan-badge"><?= e($t['plan']) ?></span></td>
                    <td class="small"><?= e($t['owner_name'] ?? '—') ?></td>
                    <td class="text-right"><?= (int) $t['members'] ?><?= $t['max_users'] ? '<span class="muted">/' . (int) $t['max_users'] . '</span>' : '' ?></td>
                    <td class="text-right hide-mobile"><?= (int) $t['contacts'] ?></td>
                    <td class="text-right hide-mobile"><?= (int) $t['deals'] ?></td>
                    <td class="text-right hide-mobile money"><?= e(money_short($t['won'], 'EUR')) ?></td>
                    <td><?= $t['status'] === 'active' ? '<span class="badge badge-success"><span class="dot"></span>Ενεργός</span>' : '<span class="badge badge-danger"><span class="dot"></span>Αναστολή</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$page['items']): ?><tr><td colspan="8"><div class="empty"><?= icon('globe', 32) ?><p class="muted">Δεν βρέθηκαν οργανισμοί.</p></div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination($page) ?>
</div>

<?php if ($canManage): ?>
<div class="modal" id="new-tenant" hidden <?= error_for('owner_email') || error_for('name') ? 'data-auto-open="#new-tenant"' : '' ?>>
    <form class="modal-box modal-form" method="post" action="<?= url('/tenants') ?>">
        <?= csrf_field() ?>
        <h3>Νέος οργανισμός</h3>
        <div class="field"><label>Επωνυμία</label><input class="input<?= invalid('name') ?>" name="name" value="<?= e(old('name')) ?>" required><?= field_error('name') ?></div>
        <div class="field"><label>Email ιδιοκτήτη (υπάρχων χρήστης)</label><input class="input<?= invalid('owner_email') ?>" type="email" name="owner_email" value="<?= e(old('owner_email')) ?>" placeholder="προαιρετικό"><?= field_error('owner_email') ?></div>
        <div class="form-grid">
            <div class="field"><label>Πακέτο</label><select class="input" name="plan"><?php foreach (['free', 'starter', 'pro', 'enterprise'] as $p): ?><option <?= $p === 'pro' ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Όριο μελών</label><input class="input" type="number" min="1" name="max_users" placeholder="απεριόριστο"></div>
        </div>
        <div class="field"><label>Χρώμα</label><input type="color" name="color" value="#6366f1"></div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('check', 16) ?> Δημιουργία</button>
        </div>
    </form>
</div>
<?php endif; ?>
