<div class="page-header">
    <div>
        <h1>Πίνακας δικαιωμάτων</h1>
        <p class="subtitle">Κάντε κλικ σε ένα κελί για να δώσετε ή να αφαιρέσετε δικαίωμα από έναν ρόλο. Οι αλλαγές αποθηκεύονται αμέσως.</p>
    </div>
    <?php if ($canManage): ?>
    <div class="actions">
        <button class="btn btn-primary" data-modal-open="#new-permission"><?= icon('plus', 16) ?> Νέο δικαίωμα</button>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="toolbar">
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" placeholder="Φίλτρο δικαιωμάτων…" value="<?= e($_GET['q'] ?? '') ?>" data-filter-rows="#matrix">
        </div>
        <div class="legend">
            <span><i class="cell-demo on"></i> Άμεσα</span>
            <span><i class="cell-demo inherited"></i> Κληρονομείται / wildcard</span>
            <span><i class="cell-demo locked"></i> Κλειδωμένο</span>
        </div>
    </div>
    <div class="table-wrap matrix-wrap">
        <table class="table matrix" id="matrix" data-matrix data-url="<?= url('/permissions/toggle') ?>">
            <thead>
            <tr>
                <th class="sticky-col">Δικαίωμα</th>
                <?php foreach ($roles as $r): ?>
                    <th class="matrix-role"><span class="role-chip" style="--rc:<?= e($r['color']) ?>"><?= e($r['label']) ?></span><small><?= (int) $r['level'] ?></small></th>
                <?php endforeach; ?>
                <th></th>
            </tr>
            </thead>
            <?php foreach ($grouped as $module => $perms): ?>
                <tbody>
                <tr class="group-row"><td class="sticky-col" colspan="<?= count($roles) + 2 ?>"><?= e(module_label($module)) ?></td></tr>
                <?php foreach ($perms as $p): ?>
                    <?php $pid = (int) $p['id']; ?>
                    <tr data-filter-text="<?= e($p['name'] . ' ' . $p['label'] . ' ' . $module) ?>">
                        <td class="sticky-col">
                            <strong><?= e($p['label']) ?></strong>
                            <div><code class="small"><?= e($p['name']) ?></code>
                                <?php if ((int) $p['overrides_count']): ?><span class="badge badge-warning small" title="Χρήστες με ατομική εξαίρεση"><?= (int) $p['overrides_count'] ?> εξαιρ.</span><?php endif; ?>
                            </div>
                        </td>
                        <?php foreach ($roles as $r): ?>
                            <?php
                            $rid = (int) $r['id'];
                            $on = isset($grid[$rid][$pid]);
                            $via = $effective[$rid][$pid] ?? null;
                            $can = $editable($r, $p['name']);
                            ?>
                            <td class="matrix-cell">
                                <button type="button"
                                        class="cell<?= $on ? ' on' : '' ?><?= !$on && $via ? ' inherited' : '' ?><?= $can ? '' : ' locked' ?>"
                                        data-role="<?= $rid ?>" data-perm="<?= $pid ?>"
                                        title="<?= e($r['label'] . ' · ' . $p['name'] . ($via && !$on ? ' — ' . $via : '') . ($can ? '' : ' (κλειδωμένο)')) ?>"
                                        <?= $can ? '' : 'disabled' ?>>
                                    <?= icon('check', 14) ?>
                                </button>
                            </td>
                        <?php endforeach; ?>
                        <td class="text-right">
                            <?php if ($canManage && !$p['is_system']): ?>
                                <form method="post" action="<?= url("/permissions/{$pid}/delete") ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn-icon danger" title="Διαγραφή" data-confirm="Διαγραφή του δικαιώματος «<?= e($p['name']) ?>»; Θα αφαιρεθεί από όλους τους ρόλους και χρήστες."><?= icon('trash', 14) ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal" id="new-permission" hidden>
    <form class="modal-box modal-form" method="post" action="<?= url('/permissions') ?>">
        <?= csrf_field() ?>
        <h3>Νέο δικαίωμα</h3>
        <p class="muted small">Χρησιμοποιήστε τη μορφή <code>module.action</code>. Για wildcard: <code>module.*</code></p>
        <div class="field">
            <label>Κωδικό όνομα *</label>
            <input class="input mono<?= invalid('name') ?>" name="name" value="<?= e(old('name')) ?>" placeholder="reports.view" required>
            <?= field_error('name') ?>
        </div>
        <div class="field">
            <label>Περιγραφή εμφάνισης *</label>
            <input class="input<?= invalid('label') ?>" name="label" value="<?= e(old('label')) ?>" placeholder="Προβολή αναφορών" required>
            <?= field_error('label') ?>
        </div>
        <div class="field">
            <label>Ενότητα *</label>
            <input class="input mono<?= invalid('module') ?>" name="module" value="<?= e(old('module')) ?>" list="modules" placeholder="reports" required>
            <datalist id="modules"><?php foreach ($modules as $m): ?><option value="<?= e($m) ?>"><?php endforeach; ?></datalist>
            <?= field_error('module') ?>
        </div>
        <div class="field">
            <label>Σημειώσεις</label>
            <input class="input" name="description" value="<?= e(old('description')) ?>">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary">Δημιουργία</button>
        </div>
    </form>
</div>
<?php if (error_for('name') || error_for('label') || error_for('module')): ?>
    <span data-auto-open="#new-permission" hidden></span>
<?php endif; ?>
<?php endif; ?>
