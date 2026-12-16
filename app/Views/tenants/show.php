<?php
$uid = (int) auth()['id'];
$canManage = App\Core\Gate::allowsGlobal($uid, 'tenants.manage');
$canEnter = App\Core\Gate::allowsGlobal($uid, 'tenants.access_all');
?>
<div class="page-header"><div><a class="back-link" href="<?= url('/tenants') ?>"><?= icon('back', 14) ?> Οργανισμοί</a></div></div>

<div class="record-hero card">
    <div class="record-hero-main">
        <span class="tenant-dot" style="--c:<?= e($t['color']) ?>;width:56px;height:56px;font-size:24px;border-radius:14px"><?= e(mb_strtoupper(mb_substr($t['name'], 0, 1))) ?></span>
        <div>
            <h1><?= e($t['name']) ?> <?= $t['status'] === 'active' ? '<span class="badge badge-success">Ενεργός</span>' : '<span class="badge badge-danger">Σε αναστολή</span>' ?></h1>
            <p class="muted"><code><?= e($t['slug']) ?></code> · <span class="plan-badge"><?= e($t['plan']) ?></span> · από <?= e(format_date($t['created_at'], 'd/m/Y')) ?> · UUID <code class="small"><?= e($t['uuid']) ?></code></p>
        </div>
    </div>
    <div class="record-hero-actions">
        <?php if ($canEnter && $t['status'] === 'active'): ?>
            <form method="post" action="<?= url("/tenants/{$t['id']}/enter") ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= icon('eye', 16) ?> Είσοδος στον οργανισμό</button></form>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <form method="post" action="<?= url("/tenants/{$t['id']}/status") ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" data-confirm="<?= $t['status'] === 'active' ? 'Αναστολή του οργανισμού; Τα μέλη του χάνουν την πρόσβαση.' : 'Ενεργοποίηση του οργανισμού;' ?>"><?= icon($t['status'] === 'active' ? 'lock' : 'unlock', 16) ?> <?= $t['status'] === 'active' ? 'Αναστολή' : 'Ενεργοποίηση' ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="mini-stats card">
    <div><strong><?= count($members) ?></strong><span>Μέλη</span></div>
    <div><strong><?= (int) $stats['contacts'] ?></strong><span>Επαφές</span></div>
    <div><strong><?= (int) $stats['companies'] ?></strong><span>Πελάτες</span></div>
    <div><strong><?= (int) $stats['deals'] ?></strong><span>Ευκαιρίες</span></div>
    <div><strong><?= (int) $stats['documents'] ?></strong><span>Παραστατικά</span></div>
    <div><strong><?= (int) $stats['activities'] ?></strong><span>Δραστηριότητες</span></div>
</div>

<div class="grid grid-3-1">
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Μέλη</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Χρήστης</th><th>Ρόλος</th><th>Τελ. σύνδεση</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($members as $m): ?>
                        <tr>
                            <td><a class="user-cell" href="<?= url("/users/{$m['user_id']}") ?>"><?= avatar($m) ?><span><strong><?= e($m['name']) ?><?= $m['is_owner'] ? ' <span class="badge badge-warning">Ιδιοκτήτης</span>' : '' ?></strong><small><?= e($m['email']) ?></small></span></a></td>
                            <td><?= $m['role_label'] ? '<span class="role-chip" style="--rc:' . e($m['role_color']) . '">' . e($m['role_label']) . '</span>' : '—' ?></td>
                            <td class="muted"><?= e(time_ago($m['last_login_at'])) ?></td>
                            <td class="text-right">
                                <?php if ($canManage): ?>
                                    <form method="post" action="<?= url("/tenants/{$t['id']}/members/{$m['user_id']}/remove") ?>"><?= csrf_field() ?><button class="btn-icon danger" data-confirm="Αφαίρεση του/της <?= e($m['name']) ?>;" title="Αφαίρεση"><?= icon('user-x', 16) ?></button></form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$members): ?><tr><td colspan="4"><div class="empty small"><p class="muted">Χωρίς μέλη.</p></div></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($canManage): ?>
                <form class="card-footer toolbar" method="post" action="<?= url("/tenants/{$t['id']}/members") ?>">
                    <?= csrf_field() ?>
                    <input class="input" type="email" name="email" placeholder="email υπάρχοντος χρήστη" required>
                    <select class="input" name="role_id"><?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['label']) ?></option><?php endforeach; ?></select>
                    <label class="check small"><input type="checkbox" name="is_owner" value="1"> Ιδιοκτήτης</label>
                    <button class="btn btn-primary btn-sm"><?= icon('plus', 14) ?> Προσθήκη / ενημέρωση</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header"><h3>Πρόσφατη δραστηριότητα</h3><?php if (can('audit.view')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/audit') ?>">Όλη η καταγραφή</a><?php endif; ?></div>
            <?php if ($audit): ?>
                <ul class="timeline card-body">
                    <?php foreach ($audit as $a): ?>
                        <li><span class="tl-icon tone-primary"><?= icon('activity', 14) ?></span><div class="tl-body"><div><strong><?= e($a['user_name'] ?? 'Σύστημα') ?></strong> · <?= e($a['description']) ?></div><small class="muted"><?= e(time_ago($a['created_at'])) ?> · <code><?= e($a['action']) ?></code></small></div></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?><div class="empty small"><p class="muted">Καμία καταγραφή.</p></div><?php endif; ?>
        </div>
    </div>

    <div class="stack">
        <?php if ($canManage): ?>
            <form class="card" method="post" action="<?= url("/tenants/{$t['id']}") ?>">
                <?= csrf_field() ?>
                <div class="card-header"><h3>Ρυθμίσεις</h3></div>
                <div class="card-body stack">
                    <div class="field"><label>Επωνυμία</label><input class="input" name="name" value="<?= e($t['name']) ?>" required></div>
                    <div class="field"><label>Slug (για X-Tenant header)</label><input class="input mono<?= invalid('slug') ?>" name="slug" value="<?= e($t['slug']) ?>" required><?= field_error('slug') ?></div>
                    <div class="field"><label>Πακέτο</label><select class="input" name="plan"><?php foreach (['free', 'starter', 'pro', 'enterprise'] as $p): ?><option <?= $t['plan'] === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></div>
                    <div class="field"><label>Όριο μελών</label><input class="input" type="number" min="1" name="max_users" value="<?= e($t['max_users']) ?>" placeholder="απεριόριστο"></div>
                    <div class="field"><label>Χρώμα</label><input type="color" name="color" value="<?= e($t['color']) ?>"></div>
                </div>
                <div class="card-footer"><button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button></div>
            </form>

            <form class="card" method="post" action="<?= url("/tenants/{$t['id']}/delete") ?>">
                <?= csrf_field() ?>
                <div class="card-header"><h3 class="text-danger">Διαγραφή οργανισμού</h3></div>
                <div class="card-body stack">
                    <p class="small muted">Ο οργανισμός απενεργοποιείται οριστικά και τα API tokens του ανακαλούνται. Πληκτρολογήστε <code><?= e($t['slug']) ?></code> για επιβεβαίωση.</p>
                    <input class="input mono" name="confirm_slug" autocomplete="off" required>
                    <button class="btn btn-danger" data-confirm="Οριστική διαγραφή του οργανισμού «<?= e($t['name']) ?>»;"><?= icon('trash', 16) ?> Διαγραφή</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
