<?php
/** @var array $roles, array $grouped, array $grid, array $effective, array $actions, int $total, int $overrides, bool $canManage, callable $editable */
$nRoles = count($roles);
$cols = $nRoles + 2;
?>
<div class="page-header">
    <div>
        <h1>Πίνακας δικαιωμάτων</h1>
        <p class="subtitle"><?= $total ?> δικαιώματα σε <?= count($grouped) ?> ενότητες · <?= $nRoles ?> ρόλοι<?= $overrides ? ' · ' . $overrides . ' ' . ($overrides === 1 ? 'χρήστης' : 'χρήστες') . ' με ατομικές εξαιρέσεις' : '' ?>. Κάντε κλικ σε ένα κελί για να δώσετε ή να αφαιρέσετε δικαίωμα. Οι αλλαγές αποθηκεύονται αμέσως.</p>
    </div>
    <?php if ($canManage): ?>
    <div class="actions">
        <button class="btn btn-primary btn-icon-only" data-modal-open="#new-permission" title="Νέο δικαίωμα" aria-label="Νέο δικαίωμα"><?= icon('plus', 16) ?></button>
    </div>
    <?php endif; ?>
</div>

<div class="card pm" data-pm>
    <div class="pm-filters">
        <div class="pm-row">
            <div class="search-box pm-search">
                <?= icon('search', 16) ?>
                <input class="input" type="search" placeholder="Αναζήτηση: όνομα, κωδικός, ενότητα…" value="<?= e($_GET['q'] ?? '') ?>" data-pm-q>
            </div>
            <label class="pm-field">
                <span>Ενέργεια</span>
                <select class="input" data-pm-action>
                    <option value="">Όλες</option>
                    <?php foreach ($actions as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="pm-field">
                <span>Κατάσταση</span>
                <select class="input" data-pm-state>
                    <option value="">Όλα</option>
                    <option value="granted">Δοσμένα σε εμφανή ρόλο</option>
                    <option value="direct">Δοσμένα άμεσα</option>
                    <option value="missing">Χωρίς κανέναν εμφανή ρόλο</option>
                    <option value="overrides">Με ατομικές εξαιρέσεις χρηστών</option>
                    <option value="custom">Προσαρμοσμένα (όχι συστήματος)</option>
                </select>
            </label>
            <div class="dropdown pm-field" data-dropdown>
                <span>Ρόλοι</span>
                <button type="button" class="input pm-roles-btn" data-dropdown-toggle><span data-pm-roles-label>Όλοι οι ρόλοι</span><?= icon('chevron', 14) ?></button>
                <div class="dropdown-menu pm-roles-menu">
                    <div class="pm-roles-quick">
                        <button type="button" class="btn btn-ghost btn-sm" data-pm-roles="all">Όλοι</button>
                        <button type="button" class="btn btn-ghost btn-sm" data-pm-roles="none">Κανένας</button>
                    </div>
                    <?php foreach ($roles as $r): ?>
                        <label class="pm-role-opt">
                            <input type="checkbox" value="<?= (int) $r['id'] ?>" checked data-pm-role>
                            <span class="role-chip" style="--rc:<?= e($r['color']) ?>"><?= e($r['label']) ?></span>
                            <small class="muted">επ. <?= (int) $r['level'] ?></small>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="pm-row pm-row-2">
            <div class="pm-mods" role="group" aria-label="Ενότητες">
                <button type="button" class="pm-mod active" data-pm-mod="">Όλες <small><?= $total ?></small></button>
                <?php foreach ($grouped as $module => $resources): ?>
                    <button type="button" class="pm-mod" data-pm-mod="<?= e($module) ?>"><?= e(module_label((string) $module)) ?> <small><?= array_sum(array_map(static fn ($g) => count($g['perms']), $resources)) ?></small></button>
                <?php endforeach; ?>
            </div>
            <div class="pm-tools">
                <span class="muted small" data-pm-count></span>
                <button type="button" class="btn btn-ghost btn-sm" data-pm-reset hidden><?= icon('x', 14) ?> Καθαρισμός</button>
                <button type="button" class="btn btn-ghost btn-sm" data-pm-fold="close" title="Σύμπτυξη όλων των ομάδων">Σύμπτυξη</button>
                <button type="button" class="btn btn-ghost btn-sm" data-pm-fold="open" title="Ανάπτυξη όλων των ομάδων">Ανάπτυξη</button>
            </div>
        </div>
        <div class="legend">
            <span><i class="cell-demo on"></i> Άμεσα</span>
            <span><i class="cell-demo inherited"></i> Κληρονομείται / μέσω «όλα»</span>
            <span><i class="cell-demo locked"></i> Κλειδωμένο</span>
            <span><b class="pm-cov-demo">3/5</b> Κάλυψη ομάδας ανά ρόλο</span>
        </div>
    </div>

    <div class="table-wrap matrix-wrap">
        <table class="table matrix pm-matrix" id="matrix" data-matrix data-url="<?= url('/permissions/toggle') ?>">
            <thead>
            <tr>
                <th class="sticky-col">Δικαίωμα</th>
                <?php foreach ($roles as $r): ?>
                    <th class="matrix-role" data-role-col="<?= (int) $r['id'] ?>">
                        <a href="<?= url('/roles/' . (int) $r['id'] . '/edit') ?>" class="role-chip" style="--rc:<?= e($r['color']) ?>" title="Επεξεργασία ρόλου"><?= e($r['label']) ?></a>
                        <small>επ. <?= (int) $r['level'] ?></small>
                    </th>
                <?php endforeach; ?>
                <th></th>
            </tr>
            </thead>
            <?php foreach ($grouped as $module => $resources):
                $multi = count($resources) > 1; ?>
                <tbody class="pm-mod-body" data-module="<?= e($module) ?>">
                <tr class="group-row pm-mod-row" data-pm-group="<?= e($module) ?>">
                    <td class="sticky-col">
                        <button type="button" class="pm-fold" data-pm-toggle aria-expanded="true"><?= icon('chevron', 14) ?><span><?= e(module_label((string) $module)) ?></span><small data-pm-n></small></button>
                    </td>
                    <?php foreach ($roles as $r): ?><td class="matrix-cell pm-cov" data-role-col="<?= (int) $r['id'] ?>" data-cov-role="<?= (int) $r['id'] ?>"></td><?php endforeach; ?>
                    <td></td>
                </tr>
                <?php foreach ($resources as $res => $g): ?>
                    <?php if ($multi): ?>
                        <tr class="pm-res-row" data-pm-res="<?= e($module . '/' . $res) ?>">
                            <td class="sticky-col"><button type="button" class="pm-fold" data-pm-toggle aria-expanded="true"><?= icon('chevron', 12) ?><span><?= e($g['label']) ?></span><small data-pm-n></small></button></td>
                            <?php foreach ($roles as $r): ?><td class="matrix-cell pm-cov" data-role-col="<?= (int) $r['id'] ?>" data-cov-role="<?= (int) $r['id'] ?>"></td><?php endforeach; ?>
                            <td></td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($g['perms'] as $p):
                        $pid = (int) $p['id']; ?>
                        <tr class="pm-perm<?= $p['action'] === 'all' ? ' pm-wild' : '' ?>" data-res="<?= e($module . '/' . $res) ?>" data-action="<?= e($p['action']) ?>"
                            data-overrides="<?= (int) $p['overrides_count'] ?>" data-system="<?= (int) $p['is_system'] ?>"
                            data-filter-text="<?= e(mb_strtolower($p['name'] . ' ' . $p['label'] . ' ' . module_label((string) $module) . ' ' . $g['label'] . ' ' . ($p['description'] ?? ''))) ?>">
                            <td class="sticky-col">
                                <div class="pm-name">
                                    <strong><?= e($p['label']) ?></strong>
                                    <span class="pm-act act-<?= e($p['action']) ?>"><?= e($actions[$p['action']] ?? '') ?></span>
                                </div>
                                <div class="pm-meta"><code class="small"><?= e($p['name']) ?></code>
                                    <?php if ((int) $p['overrides_count']): ?><span class="badge badge-warning small" title="Χρήστες με ατομική εξαίρεση σε αυτό το δικαίωμα"><?= (int) $p['overrides_count'] ?> εξαιρ.</span><?php endif; ?>
                                    <?php if (!$p['is_system']): ?><span class="badge small">προσαρμοσμένο</span><?php endif; ?>
                                </div>
                            </td>
                            <?php foreach ($roles as $r):
                                $rid = (int) $r['id'];
                                $on = isset($grid[$rid][$pid]);
                                $via = $effective[$rid][$pid] ?? null;
                                $can = $editable($r, $p['name']); ?>
                                <td class="matrix-cell" data-role-col="<?= $rid ?>">
                                    <button type="button"
                                            class="cell<?= $on ? ' on' : '' ?><?= !$on && $via ? ' inherited' : '' ?><?= $can ? '' : ' locked' ?>"
                                            data-role="<?= $rid ?>" data-perm="<?= $pid ?>"
                                            title="<?= e($r['label'] . ' · ' . $p['name'] . ($via && !$on ? ' — ' . $via : '') . ($can ? '' : ' (κλειδωμένο)')) ?>"
                                            aria-label="<?= e($p['label'] . ' για ' . $r['label']) ?>"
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
                <?php endforeach; ?>
                </tbody>
            <?php endforeach; ?>
            <tbody data-pm-empty hidden>
                <tr><td colspan="<?= $cols ?>" class="pm-empty">Κανένα δικαίωμα δεν ταιριάζει στα φίλτρα. <button type="button" class="btn btn-ghost btn-sm" data-pm-reset>Καθαρισμός φίλτρων</button></td></tr>
            </tbody>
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
