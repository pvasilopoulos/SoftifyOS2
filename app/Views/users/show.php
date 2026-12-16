<?php
$uid = (int) $user['id'];
$deleted = $user['deleted_at'] !== null;
$locked = $user['locked_until'] && strtotime($user['locked_until']) > time();
$directIds = array_map('intval', array_column($directRoles, 'id'));
$directById = array_column($directRoles, null, 'id');
$inheritedRoles = array_filter($resolved['roles'], static fn ($r) => !$r['direct']);
$grantedCount = count(array_filter($explain, static fn ($x) => $x['granted']));
$editRoles = $canManage && can('users.assign_roles') && !$deleted;
$editPerms = $canManage && can('users.manage_permissions') && !$deleted;
$dt = static fn (?string $d) => $d ? date('Y-m-d\TH:i', strtotime($d)) : '';
$grouped = [];
foreach ($permissions as $p) {
    $grouped[$p['module']][] = $p;
}
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/users') ?>"><?= icon('back', 14) ?> Χρήστες</a>
    </div>
</div>

<div class="profile-hero card">
    <div class="profile-hero-main">
        <?= avatar($user, 'avatar-xl') ?>
        <div>
            <h1><?= e($user['name']) ?></h1>
            <p class="muted"><?= e($user['email']) ?><?= $user['username'] ? ' · @' . e($user['username']) : '' ?><?= $user['job_title'] ? ' · ' . e($user['job_title']) : '' ?></p>
            <div class="chips mt-sm">
                <?= status_badge($deleted ? 'deleted' : $user['status']) ?>
                <?php if ($user['totp_enabled']): ?><span class="badge badge-info"><?= icon('lock', 11) ?> 2FA</span><?php endif; ?>
                <?php if ($locked): ?><span class="badge badge-danger"><?= icon('lock', 11) ?> Κλειδωμένος έως <?= e(format_date($user['locked_until'], 'H:i')) ?></span><?php endif; ?>
                <?php if ($user['must_change_password']): ?><span class="badge badge-warning">Αλλαγή κωδικού</span><?php endif; ?>
                <?php foreach ($directRoles as $r): ?><?= role_chip($r, $r['expires_at']) ?><?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="profile-hero-actions">
        <?php if ($canManage && !$deleted): ?>
            <?php if (can('users.edit')): ?>
                <a class="btn btn-ghost" href="<?= url("/users/{$uid}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
            <?php endif; ?>
            <?php if (can('users.impersonate') && $user['status'] === 'active'): ?>
                <form method="post" action="<?= url("/users/{$uid}/impersonate") ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-ghost" data-confirm="Θα δείτε την εφαρμογή ακριβώς όπως ο/η <?= e($user['name']) ?>. Η ενέργεια καταγράφεται."><?= icon('eye', 16) ?> Σύνδεση ως</button>
                </form>
            <?php endif; ?>
            <div class="dropdown" data-dropdown>
                <button class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα">⋯</button>
                <div class="dropdown-menu dropdown-right">
                    <?php if ($locked && can('users.edit')): ?>
                        <form method="post" action="<?= url("/users/{$uid}/unlock") ?>"><?= csrf_field() ?><button><?= icon('unlock', 16) ?> Ξεκλείδωμα</button></form>
                    <?php endif; ?>
                    <?php if (can('sessions.manage')): ?>
                        <form method="post" action="<?= url("/users/{$uid}/sessions/revoke") ?>"><?= csrf_field() ?><button data-confirm="Να τερματιστούν όλες οι συνεδρίες του χρήστη;"><?= icon('logout', 16) ?> Τερματισμός συνεδριών</button></form>
                    <?php endif; ?>
                    <?php if (can('audit.view')): ?>
                        <a href="<?= url('/audit', ['entity' => 'user', 'entity_id' => $uid]) ?>"><?= icon('activity', 16) ?> Πλήρες ιστορικό</a>
                    <?php endif; ?>
                    <?php if (can('users.delete')): ?>
                        <hr>
                        <form method="post" action="<?= url("/users/{$uid}/delete") ?>"><?= csrf_field() ?><button class="danger" data-confirm="Ο χρήστης θα μεταφερθεί στα διαγραμμένα και θα αποσυνδεθεί. Μπορείτε να τον επαναφέρετε αργότερα."><?= icon('trash', 16) ?> Διαγραφή</button></form>
                    <?php endif; ?>
                </div>
            </div>
        <?php elseif ($deleted && $canManage && can('users.delete')): ?>
            <form method="post" action="<?= url("/users/{$uid}/restore") ?>">
                <?= csrf_field() ?>
                <button class="btn btn-primary"><?= icon('refresh', 16) ?> Επαναφορά</button>
            </form>
        <?php elseif (!$canManage): ?>
            <span class="badge badge-muted" title="Ο χρήστης είναι ίσης ή ανώτερης βαθμίδας"><?= icon('lock', 11) ?> Μόνο ανάγνωση</span>
        <?php endif; ?>
    </div>
</div>

<div class="tabs" data-tabs>
    <button data-tab="overview" class="active">Επισκόπηση</button>
    <button data-tab="roles">Ρόλοι <span class="count"><?= count($directRoles) ?></span></button>
    <button data-tab="permissions">Δικαιώματα <span class="count"><?= $grantedCount ?></span></button>
    <button data-tab="sessions">Συνεδρίες <span class="count"><?= count($sessions) ?></span></button>
    <button data-tab="activity">Δραστηριότητα</button>
</div>

<!-- Overview -->
<section data-panel="overview">
    <div class="grid grid-2">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία λογαριασμού</h3></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>ID / UUID</dt><dd><code>#<?= $uid ?></code> <code class="small"><?= e($user['uuid']) ?></code></dd>
                    <dt>Τηλέφωνο</dt><dd><?= e($user['phone'] ?: '—') ?></dd>
                    <dt>Δημιουργήθηκε</dt><dd><?= e(format_date($user['created_at'])) ?><?= $creator ? ' από <a href="' . url("/users/{$creator['id']}") . '">' . e($creator['name']) . '</a>' : '' ?></dd>
                    <dt>Τελευταία σύνδεση</dt><dd><?= e(format_date($user['last_login_at'])) ?> <?= $user['last_login_ip'] ? '<span class="muted">(' . e($user['last_login_ip']) . ')</span>' : '' ?></dd>
                    <dt>Αλλαγή κωδικού</dt><dd><?= e(time_ago($user['password_changed_at'])) ?></dd>
                    <dt>Αποτυχημένες συνδέσεις</dt><dd><?= (int) $user['failed_logins'] ?></dd>
                    <dt>API tokens</dt><dd><?= $tokens ?></dd>
                </dl>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Σύνοψη πρόσβασης</h3></div>
            <div class="card-body">
                <div class="mini-stats">
                    <div><strong><?= count($resolved['roles']) ?></strong><span>Ρόλοι (με κληρονομιά)</span></div>
                    <div><strong><?= $grantedCount ?></strong><span>Ενεργά δικαιώματα</span></div>
                    <div><strong><?= count($overrides) ?></strong><span>Εξαιρέσεις</span></div>
                </div>
                <h4 class="mt">Ιεραρχία ρόλων</h4>
                <ul class="role-tree">
                    <?php foreach ($resolved['roles'] as $r): ?>
                        <li>
                            <?= role_chip($r['role']) ?>
                            <span class="muted small"><?= $r['direct'] ? 'άμεσα' : 'κληρονομείται: ' . e(implode(' → ', $r['via'])) ?> · βαθμ. <?= (int) $r['role']['level'] ?></span>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$resolved['roles']): ?><li class="muted">Κανένας ρόλος</li><?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</section>

<!-- Roles -->
<section data-panel="roles" hidden>
    <form method="post" action="<?= url("/users/{$uid}/roles") ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header">
            <div>
                <h3>Ανάθεση ρόλων</h3>
                <p class="muted small">Ορίστε προαιρετικά ημερομηνία λήξης για προσωρινή πρόσβαση.</p>
            </div>
            <?php if ($editRoles): ?><button class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Αποθήκευση</button><?php endif; ?>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th style="width:40px"></th><th>Ρόλος</th><th>Βαθμίδα</th><th>Κληρονομεί από</th><th>Λήξη</th><th>Ανάθεση</th></tr></thead>
                <tbody>
                <?php foreach ($allRoles as $r): ?>
                    <?php
                    $rid = (int) $r['id'];
                    $has = in_array($rid, $directIds, true);
                    $can = $editRoles && in_array($rid, $assignable, true);
                    $d = $directById[$rid] ?? null;
                    $expired = $d && $d['expires_at'] && strtotime($d['expires_at']) < time();
                    $parent = $r['parent_id'] ? array_values(array_filter($allRoles, static fn ($x) => (int) $x['id'] === (int) $r['parent_id']))[0] ?? null : null;
                    ?>
                    <tr class="<?= $has ? 'row-selected' : '' ?>">
                        <td><input type="checkbox" name="roles[]" value="<?= $rid ?>" <?= $has ? 'checked' : '' ?> <?= $can ? '' : 'disabled' ?>></td>
                        <td><?= role_chip($r) ?> <?= $expired ? '<span class="badge badge-danger">έληξε</span>' : '' ?><div class="muted small"><?= e($r['description']) ?></div></td>
                        <td><span class="level"><?= (int) $r['level'] ?></span></td>
                        <td class="muted"><?= $parent ? e($parent['label']) : '—' ?></td>
                        <td><input class="input input-sm" type="datetime-local" name="expires[<?= $rid ?>]" value="<?= e($dt($d['expires_at'] ?? null)) ?>" <?= $can ? '' : 'disabled' ?>></td>
                        <td class="muted small"><?= $d ? e(time_ago($d['assigned_at'])) . ($d['granted_by_name'] ? '<br>από ' . e($d['granted_by_name']) : '') : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$editRoles): ?><div class="card-footer muted small"><?= icon('lock', 12) ?> Δεν μπορείτε να αλλάξετε ρόλους σε αυτόν τον χρήστη.</div><?php endif; ?>
    </form>
</section>

<!-- Permissions -->
<section data-panel="permissions" hidden>
    <form method="post" action="<?= url("/users/{$uid}/permissions") ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header">
            <div>
                <h3>Αποτελεσματικά δικαιώματα & εξαιρέσεις</h3>
                <p class="muted small">Σειρά προτεραιότητας: <strong>Ατομικό Deny</strong> → Ατομικό Allow → Ρόλοι (με κληρονομιά & wildcards)</p>
            </div>
            <div class="flex gap">
                <input class="input input-sm" type="search" placeholder="Φίλτρο…" data-filter-rows="#perm-table">
                <?php if ($editPerms): ?><button class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Αποθήκευση</button><?php endif; ?>
            </div>
        </div>
        <div class="table-wrap">
            <table class="table perm-table" id="perm-table">
                <thead><tr><th>Δικαίωμα</th><th>Αποτέλεσμα</th><th>Πηγή</th><th style="width:150px">Εξαίρεση</th><th style="width:190px">Λήξη εξαίρεσης</th><th>Αιτιολογία</th></tr></thead>
                <?php foreach ($grouped as $module => $perms): ?>
                    <tbody>
                    <tr class="group-row"><td colspan="6"><?= e(module_label($module)) ?></td></tr>
                    <?php foreach ($perms as $p): ?>
                        <?php
                        $pid = (int) $p['id'];
                        $x = $explain[$p['name']];
                        $o = $overrides[$pid] ?? null;
                        $effect = $o['effect'] ?? 'inherit';
                        $canAllow = $actorAllows($p['name']);
                        ?>
                        <tr data-filter-text="<?= e($p['name'] . ' ' . $p['label']) ?>">
                            <td><strong><?= e($p['label']) ?></strong><div><code class="small"><?= e($p['name']) ?></code></div></td>
                            <td>
                                <?php if ($x['denied_by']): ?>
                                    <span class="badge badge-danger"><?= icon('x', 11) ?> Άρνηση</span>
                                <?php elseif ($x['granted']): ?>
                                    <span class="badge badge-success"><?= icon('check', 11) ?> Επιτρέπεται</span>
                                <?php else: ?>
                                    <span class="badge badge-muted">Όχι</span>
                                <?php endif; ?>
                            </td>
                            <td class="small muted">
                                <?php foreach (array_merge($x['denied_by'], $x['sources']) as $s): ?><div><?= e($s) ?></div><?php endforeach; ?>
                            </td>
                            <td>
                                <select class="input input-sm effect-select effect-<?= $effect ?>" name="effect[<?= $pid ?>]" <?= $editPerms ? '' : 'disabled' ?> data-effect-select>
                                    <option value="inherit" <?= $effect === 'inherit' ? 'selected' : '' ?>>Από ρόλους</option>
                                    <option value="allow" <?= $effect === 'allow' ? 'selected' : '' ?> <?= $canAllow || $effect === 'allow' ? '' : 'disabled' ?>>Allow</option>
                                    <option value="deny" <?= $effect === 'deny' ? 'selected' : '' ?>>Deny</option>
                                </select>
                            </td>
                            <td><input class="input input-sm" type="datetime-local" name="expires[<?= $pid ?>]" value="<?= e($dt($o['expires_at'] ?? null)) ?>" <?= $editPerms ? '' : 'disabled' ?>></td>
                            <td><input class="input input-sm" name="reason[<?= $pid ?>]" value="<?= e($o['reason'] ?? '') ?>" placeholder="π.χ. Ticket #123" <?= $editPerms ? '' : 'disabled' ?>></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    </form>
</section>

<!-- Sessions -->
<section data-panel="sessions" hidden>
    <div class="card">
        <div class="card-header">
            <h3>Ενεργές συνεδρίες</h3>
            <?php if ($canManage && can('sessions.manage') && $sessions): ?>
                <form method="post" action="<?= url("/users/{$uid}/sessions/revoke") ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-danger btn-sm" data-confirm="Να τερματιστούν όλες οι συνεδρίες;"><?= icon('logout', 14) ?> Τερματισμός όλων</button>
                </form>
            <?php endif; ?>
        </div>
        <?= partial('partials/sessions', ['sessions' => $sessions, 'currentKey' => null, 'revokeUrl' => null]) ?>
    </div>
</section>

<!-- Activity -->
<section data-panel="activity" hidden>
    <div class="card">
        <div class="card-header"><h3>Πρόσφατη δραστηριότητα</h3></div>
        <div class="card-body"><?= partial('partials/timeline', ['items' => $activity, 'showUser' => true]) ?></div>
    </div>
</section>
