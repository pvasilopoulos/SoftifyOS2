<?php
$editing = $role !== null;
$isSuper = $editing && $role['name'] === 'super_admin';
$val = static fn (string $k, mixed $d = '') => old($k, $editing ? ($role[$k] ?? $d) : $d);
$oldPerms = array_map('intval', (array) old('permissions', $assigned));
$dis = $readonly ? 'disabled' : '';
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/roles') ?>"><?= icon('back', 14) ?> Ρόλοι</a>
        <h1><?= $editing ? e($role['label']) : 'Νέος ρόλος' ?></h1>
        <?php if ($readonly): ?><p class="subtitle"><span class="badge badge-muted"><?= icon('lock', 11) ?> Μόνο ανάγνωση</span></p><?php endif; ?>
    </div>
</div>

<form method="post" action="<?= url($editing ? "/roles/{$role['id']}" : '/roles') ?>" class="grid grid-1-2">
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Βασικά στοιχεία</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="label">Όνομα εμφάνισης *</label>
                    <input class="input<?= invalid('label') ?>" id="label" name="label" value="<?= e($val('label')) ?>" required <?= $dis ?> data-slug-source>
                    <?= field_error('label') ?>
                </div>
                <div class="field">
                    <label for="name">Κωδικό όνομα (slug) *</label>
                    <input class="input mono<?= invalid('name') ?>" id="name" name="name" value="<?= e($val('name')) ?>" required <?= $dis ?> <?= $editing && $role['is_system'] ? 'readonly' : '' ?> <?= $editing ? '' : 'data-slug-target' ?>>
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="description">Περιγραφή</label>
                    <textarea class="input" id="description" name="description" rows="2" <?= $dis ?>><?= e($val('description')) ?></textarea>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="color">Χρώμα</label>
                        <div class="color-field">
                            <input type="color" id="color" name="color" value="<?= e($val('color', '#6366f1')) ?>" <?= $dis ?>>
                            <div class="color-presets" data-color-presets="#color">
                                <?php foreach (['#6366f1', '#8b5cf6', '#ec4899', '#ef4444', '#f97316', '#eab308', '#10b981', '#0ea5e9'] as $c): ?>
                                    <button type="button" style="background:<?= $c ?>" data-color="<?= $c ?>" <?= $dis ?>></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="field">
                        <label for="level">Βαθμίδα (1–<?= $isSuper ? 100 : $maxLevel ?>)</label>
                        <input class="input<?= invalid('level') ?>" type="number" id="level" name="level" min="1" max="<?= $isSuper ? 100 : max(1, $maxLevel) ?>" value="<?= e($val('level', 10)) ?>" required <?= $dis ?>>
                        <?= field_error('level') ?>
                    </div>
                </div>
                <div class="field">
                    <label for="scope">Εμβέλεια</label>
                    <select class="input" id="scope" name="scope" <?= $dis ?>>
                        <option value="global" <?= $val('scope', 'global') === 'global' ? 'selected' : '' ?>>Πλατφόρμα — ανατίθεται σε χρήστες, ισχύει παντού</option>
                        <option value="tenant" <?= $val('scope', 'global') === 'tenant' ? 'selected' : '' ?>>Οργανισμός — ανατίθεται σε μέλη οργανισμού (μόνο crm.* / org.*)</option>
                    </select>
                    <div class="help">Οι ρόλοι οργανισμού δίνουν μόνο δικαιώματα CRM και οργανισμού, ακόμα κι αν περιέχουν άλλα.</div>
                </div>
                <div class="field">
                    <label for="parent_id">Κληρονομεί από</label>
                    <select class="input<?= invalid('parent_id') ?>" id="parent_id" name="parent_id" <?= $dis ?>>
                        <option value="">— Κανένας —</option>
                        <?php foreach ($parents as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (int) $val('parent_id', 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['label']) ?> (βαθμ. <?= (int) $p['level'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('parent_id') ?>
                    <p class="help">Ο ρόλος αποκτά αυτόματα όλα τα δικαιώματα του γονικού (και των προγόνων του).</p>
                </div>
            </div>
        </div>

        <?php if ($editing): ?>
        <div class="card">
            <div class="card-header"><h3>Μέλη <span class="count"><?= count($users) ?></span></h3></div>
            <?php if ($users): ?>
                <ul class="member-list">
                    <?php foreach ($users as $u): ?>
                        <li>
                            <a class="user-cell" href="<?= url("/users/{$u['id']}") ?>"><?= avatar($u, 'avatar-sm') ?><span><strong><?= e($u['name']) ?></strong><small><?= e($u['email']) ?></small></span></a>
                            <?php if ($u['expires_at']): ?><span class="badge badge-warning" title="Λήξη"><?= icon('clock', 11) ?> <?= e(format_date($u['expires_at'], 'd/m/Y')) ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="card-body"><p class="muted small">Δεν υπάρχουν μέλη.</p></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3>Δικαιώματα</h3>
                <p class="muted small" data-perm-counter></p>
            </div>
            <input class="input input-sm" type="search" placeholder="Αναζήτηση δικαιώματος…" data-filter-list=".perm-item">
        </div>
        <div class="card-body">
            <?php if ($isSuper): ?>
                <div class="alert alert-info"><?= icon('zap', 16) ?> Ο Super Admin έχει το δικαίωμα <code>*</code> και επομένως πλήρη πρόσβαση. Τα δικαιώματά του δεν τροποποιούνται.</div>
            <?php endif; ?>
            <div class="perm-groups" data-perm-groups>
                <?php foreach ($grouped as $module => $perms): ?>
                    <fieldset class="perm-group" <?= $isSuper ? 'disabled' : '' ?>>
                        <legend>
                            <label class="check">
                                <input type="checkbox" data-group-toggle <?= $dis ?>>
                                <strong><?= e(module_label($module)) ?></strong>
                            </label>
                        </legend>
                        <?php foreach ($perms as $p): ?>
                            <?php
                            $pid = (int) $p['id'];
                            $locked = $readonly || !$actorCan($p['name']);
                            $checked = in_array($pid, $oldPerms, true);
                            ?>
                            <label class="perm-item<?= isset($inherited[$pid]) ? ' inherited' : '' ?><?= str_contains($p['name'], '*') ? ' wildcard' : '' ?>" data-filter-text="<?= e($p['name'] . ' ' . $p['label']) ?>">
                                <input type="checkbox" name="permissions[]" value="<?= $pid ?>" <?= $checked ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
                                <?php if ($locked && $checked): ?><input type="hidden" name="permissions[]" value="<?= $pid ?>"><?php endif; ?>
                                <span>
                                    <strong><?= e($p['label']) ?></strong>
                                    <code><?= e($p['name']) ?></code>
                                    <?php if (isset($inherited[$pid])): ?><em class="inherit-note"><?= icon('layers', 11) ?> από <?= e($inherited[$pid]) ?></em><?php endif; ?>
                                    <?php if ($locked && !$readonly): ?><em class="inherit-note"><?= icon('lock', 11) ?> δεν το κατέχετε</em><?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if (!$readonly): ?>
            <div class="card-footer sticky-footer">
                <a class="btn btn-ghost" href="<?= url('/roles') ?>">Άκυρο</a>
                <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> <?= $editing ? 'Αποθήκευση' : 'Δημιουργία ρόλου' ?></button>
            </div>
        <?php endif; ?>
    </div>
</form>
