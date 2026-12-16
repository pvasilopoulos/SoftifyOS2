<?php
$status = (string) ($_GET['status'] ?? '');
$tabs = [
    ''          => ['Όλοι', $counts['all']],
    'active'    => ['Ενεργοί', $counts['active']],
    'pending'   => ['Σε αναμονή', $counts['pending']],
    'suspended' => ['Σε αναστολή', $counts['suspended']],
    'deleted'   => ['Διαγραμμένοι', $counts['deleted']],
];
$canBulk = can_any(['users.edit', 'users.delete', 'users.assign_roles']);
?>
<div class="page-header">
    <div>
        <h1>Χρήστες</h1>
        <p class="subtitle">Διαχείριση λογαριασμών, ρόλων και πρόσβασης</p>
    </div>
    <div class="actions">
        <?php if (can('users.export')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= e(url('/users/export', $_GET)) ?>" title="Εξαγωγή CSV" aria-label="Εξαγωγή CSV"><?= icon('download', 16) ?></a>
        <?php endif; ?>
        <?php if (can('users.create')): ?>
            <a class="btn btn-primary btn-icon-only" href="<?= url('/users/create') ?>" title="Νέος χρήστης" aria-label="Νέος χρήστης"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="segmented">
    <?php foreach ($tabs as $key => [$label, $count]): ?>
        <a class="<?= $status === $key ? 'active' : '' ?>" href="<?= e(url('/users', array_merge($_GET, ['status' => $key, 'page' => null]))) ?>">
            <?= e($label) ?> <span class="count"><?= (int) $count ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/users') ?>">
        <input type="hidden" name="status" value="<?= e($status) ?>">
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Όνομα, email, username, θέση…" data-autosubmit-delay>
        </div>
        <select class="input" name="role" data-autosubmit>
            <option value="">Όλοι οι ρόλοι</option>
            <?php foreach ($roles as $r): ?>
                <option value="<?= (int) $r['id'] ?>" <?= (int) ($_GET['role'] ?? 0) === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="input" name="twofa" data-autosubmit>
            <option value="">2FA: όλοι</option>
            <option value="1" <?= ($_GET['twofa'] ?? '') === '1' ? 'selected' : '' ?>>Με 2FA</option>
            <option value="0" <?= ($_GET['twofa'] ?? '') === '0' ? 'selected' : '' ?>>Χωρίς 2FA</option>
        </select>
        <select class="input" name="per_page" data-autosubmit>
            <?php foreach ([15, 30, 50, 100] as $n): ?>
                <option value="<?= $n ?>" <?= (int) ($_GET['per_page'] ?? 15) === $n ? 'selected' : '' ?>><?= $n ?> / σελίδα</option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($_GET['q']) || !empty($_GET['role']) || isset($_GET['twofa']) && $_GET['twofa'] !== ''): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/users', ['status' => $status]) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <form method="post" action="<?= url('/users/bulk') ?>" id="bulk-form">
        <?= csrf_field() ?>
        <?php if ($canBulk && $status !== 'deleted'): ?>
        <div class="bulk-bar" data-bulk-bar hidden>
            <span><strong data-bulk-count>0</strong> επιλεγμένοι</span>
            <select class="input input-sm" name="action" data-bulk-action>
                <option value="">Ενέργεια…</option>
                <?php if (can('users.edit')): ?>
                    <option value="activate">Ενεργοποίηση</option>
                    <option value="suspend">Αναστολή</option>
                <?php endif; ?>
                <?php if (can('users.assign_roles')): ?>
                    <option value="assign_role">Ανάθεση ρόλου</option>
                    <option value="remove_role">Αφαίρεση ρόλου</option>
                <?php endif; ?>
                <?php if (can('users.delete')): ?>
                    <option value="delete">Διαγραφή</option>
                <?php endif; ?>
            </select>
            <select class="input input-sm" name="role_id" data-bulk-role hidden>
                <?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['label']) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-primary btn-sm" type="submit" data-confirm="Να εφαρμοστεί η ενέργεια στους επιλεγμένους χρήστες;">Εφαρμογή</button>
        </div>
        <?php endif; ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <?php if ($canBulk && $status !== 'deleted'): ?><th class="col-check"><input type="checkbox" data-check-all></th><?php endif; ?>
                    <th><?= sort_link('name', 'Χρήστης') ?></th>
                    <th>Ρόλοι</th>
                    <th><?= sort_link('status', 'Κατάσταση') ?></th>
                    <th><?= sort_link('last_login_at', 'Τελ. σύνδεση') ?></th>
                    <th><?= sort_link('created_at', 'Εγγραφή') ?></th>
                    <th class="text-right"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($page['items'] as $u): ?>
                    <?php $uid = (int) $u['id']; ?>
                    <tr>
                        <?php if ($canBulk && $status !== 'deleted'): ?>
                            <td class="col-check"><?php if ($uid !== $me): ?><input type="checkbox" name="ids[]" value="<?= $uid ?>" data-check-item><?php endif; ?></td>
                        <?php endif; ?>
                        <td>
                            <a class="user-cell" href="<?= url("/users/{$uid}") ?>">
                                <?= avatar($u) ?>
                                <span>
                                    <strong><?= e($u['name']) ?><?= $uid === $me ? ' <span class="badge badge-muted">εσείς</span>' : '' ?></strong>
                                    <small><?= e($u['email']) ?><?= $u['job_title'] ? ' · ' . e($u['job_title']) : '' ?></small>
                                </span>
                            </a>
                        </td>
                        <td>
                            <div class="chips">
                                <?php foreach ($rolesByUser[$uid] ?? [] as $r): ?><?= role_chip($r, $r['expires_at']) ?><?php endforeach; ?>
                                <?php if (empty($rolesByUser[$uid])): ?><span class="muted small">—</span><?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?= status_badge($u['deleted_at'] ? 'deleted' : $u['status']) ?>
                            <?php if ($u['totp_enabled']): ?><span class="badge badge-info" title="2FA ενεργό"><?= icon('lock', 11) ?> 2FA</span><?php endif; ?>
                            <?php if ($u['locked_until'] && strtotime($u['locked_until']) > time()): ?><span class="badge badge-danger" title="Κλειδωμένος"><?= icon('lock', 11) ?></span><?php endif; ?>
                        </td>
                        <td class="muted" title="<?= e(format_date($u['last_login_at'])) ?>"><?= e(time_ago($u['last_login_at'])) ?></td>
                        <td class="muted"><?= e(format_date($u['created_at'], 'd/m/Y')) ?></td>
                        <td class="text-right">
                            <div class="row-actions">
                                <a class="btn-icon" href="<?= url("/users/{$uid}") ?>" title="Προβολή"><?= icon('eye', 16) ?></a>
                                <?php if (can('users.edit') && App\Core\Gate::canManage($me, $uid) && !$u['deleted_at']): ?>
                                    <a class="btn-icon" href="<?= url("/users/{$uid}/edit") ?>" title="Επεξεργασία"><?= icon('edit', 16) ?></a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$page['items']): ?>
                    <tr><td colspan="7"><div class="empty"><?= icon('users', 32) ?><p class="muted">Δεν βρέθηκαν χρήστες με αυτά τα κριτήρια.</p></div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>
    <?= pagination($page) ?>
</div>
