<div class="page-header">
    <div>
        <h1>Ρόλοι</h1>
        <p class="subtitle">Ιεραρχικοί ρόλοι με κληρονομιά δικαιωμάτων. Υψηλότερη βαθμίδα = περισσότερη εξουσία.</p>
    </div>
    <div class="actions">
        <?php if (can('permissions.view')): ?>
            <a class="btn btn-ghost" href="<?= url('/permissions') ?>"><?= icon('grid', 16) ?> Πίνακας δικαιωμάτων</a>
        <?php endif; ?>
        <?php if (can('roles.create')): ?>
            <a class="btn btn-primary btn-icon-only" href="<?= url('/roles/create') ?>" title="Νέος ρόλος" aria-label="Νέος ρόλος"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-3">
    <?php foreach ($roles as $r): ?>
        <?php $canEdit = $editable($r); ?>
        <div class="card role-card" style="--rc:<?= e($r['color']) ?>">
            <div class="role-card-top">
                <div class="role-badge"><?= icon('shield', 20) ?></div>
                <div class="role-card-title">
                    <h3><?= e($r['label']) ?></h3>
                    <code class="small"><?= e($r['name']) ?></code>
                </div>
                <span class="level" title="Βαθμίδα"><?= (int) $r['level'] ?></span>
            </div>
            <p class="muted role-desc"><?= e($r['description'] ?: 'Χωρίς περιγραφή') ?></p>
            <div class="role-meta">
                <span><?= icon('users', 14) ?> <?= (int) $r['users_count'] ?> χρήστες</span>
                <span><?= icon('key', 14) ?> <?= $r['name'] === 'super_admin' ? 'Όλα' : (int) $r['perms_count'] ?> δικαιώματα</span>
                <?php if ($r['parent_label']): ?><span title="Κληρονομεί από"><?= icon('layers', 14) ?> <?= e($r['parent_label']) ?></span><?php endif; ?>
            </div>
            <div class="role-card-footer">
                <div class="avatar-stack">
                    <?php foreach ($members[(int) $r['id']] ?? [] as $m): ?><?= avatar($m, 'avatar-sm') ?><?php endforeach; ?>
                    <?php if ((int) $r['users_count'] > 5): ?><span class="avatar avatar-sm avatar-more">+<?= (int) $r['users_count'] - 5 ?></span><?php endif; ?>
                </div>
                <div class="row-actions">
                    <?php if ($r['is_system']): ?><span class="badge badge-muted" title="Ρόλος συστήματος"><?= icon('lock', 11) ?> Σύστημα</span><?php endif; ?>
                    <?php if (can('roles.create') && $canEdit): ?>
                        <form method="post" action="<?= url("/roles/{$r['id']}/clone") ?>"><?= csrf_field() ?><button class="btn-icon" title="Αντιγραφή"><?= icon('copy', 16) ?></button></form>
                    <?php endif; ?>
                    <a class="btn-icon" href="<?= url("/roles/{$r['id']}/edit") ?>" title="<?= $canEdit && can('roles.edit') ? 'Επεξεργασία' : 'Προβολή' ?>"><?= icon($canEdit && can('roles.edit') ? 'edit' : 'eye', 16) ?></a>
                    <?php if (can('roles.delete') && $canEdit && !$r['is_system']): ?>
                        <form method="post" action="<?= url("/roles/{$r['id']}/delete") ?>"><?= csrf_field() ?><button class="btn-icon danger" title="Διαγραφή" data-confirm="Διαγραφή του ρόλου «<?= e($r['label']) ?>»;"><?= icon('trash', 16) ?></button></form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
