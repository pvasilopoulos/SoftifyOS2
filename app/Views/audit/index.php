<?php
$prefixes = array_values(array_unique(array_map(static fn ($a) => explode('.', $a)[0] . '.*', $actions)));
$hasFilters = array_filter(array_intersect_key($_GET, array_flip(['user', 'action', 'from', 'to', 'q', 'entity'])));
?>
<div class="page-header">
    <div>
        <h1>Καταγραφή ενεργειών</h1>
        <p class="subtitle">Πλήρες, αμετάβλητο ιστορικό ενεργειών (audit trail)</p>
    </div>
    <div class="actions">
        <?php if (can('audit.export')): ?>
            <a class="btn btn-ghost" href="<?= e(url('/audit/export', $_GET)) ?>"><?= icon('download', 16) ?> Εξαγωγή CSV</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/audit') ?>">
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Περιγραφή, IP…" data-autosubmit-delay>
        </div>
        <select class="input" name="user" data-autosubmit>
            <option value="">Όλοι οι χρήστες</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= (int) ($_GET['user'] ?? 0) === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="input" name="action" data-autosubmit>
            <option value="">Όλες οι ενέργειες</option>
            <optgroup label="Κατηγορίες">
                <?php foreach ($prefixes as $p): ?><option value="<?= e($p) ?>" <?= ($_GET['action'] ?? '') === $p ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
            </optgroup>
            <optgroup label="Ενέργειες">
                <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= ($_GET['action'] ?? '') === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
            </optgroup>
        </select>
        <input class="input" type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>" title="Από" data-autosubmit>
        <input class="input" type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>" title="Έως" data-autosubmit>
        <?php if (!empty($_GET['entity'])): ?>
            <input type="hidden" name="entity" value="<?= e($_GET['entity']) ?>">
            <input type="hidden" name="entity_id" value="<?= e($_GET['entity_id'] ?? '') ?>">
            <span class="badge badge-info"><?= e($_GET['entity']) ?> #<?= e($_GET['entity_id'] ?? '') ?></span>
        <?php endif; ?>
        <?php if ($hasFilters): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/audit') ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="table audit-table">
            <thead><tr><th>Χρόνος</th><th>Χρήστης</th><th>Ενέργεια</th><th>Περιγραφή</th><th>IP</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($page['items'] as $a): ?>
                <tr>
                    <td class="nowrap" title="<?= e($a['created_at']) ?>"><?= e(format_date($a['created_at'], 'd/m H:i:s')) ?><div class="muted small"><?= e(time_ago($a['created_at'])) ?></div></td>
                    <td>
                        <?php if ($a['user_name']): ?>
                            <a class="user-cell" href="<?= url('/audit', array_merge($_GET, ['user' => $a['user_id'], 'page' => null])) ?>">
                                <?= avatar(['name' => $a['user_name'], 'email' => $a['user_email']], 'avatar-sm') ?>
                                <span><strong><?= e($a['user_name']) ?></strong>
                                <?php if ($a['impersonator_name']): ?><small class="text-warning"><?= icon('eye', 11) ?> μέσω <?= e($a['impersonator_name']) ?></small><?php endif; ?></span>
                            </a>
                        <?php else: ?>
                            <span class="muted">Σύστημα / επισκέπτης</span>
                        <?php endif; ?>
                    </td>
                    <td><code class="action-tag action-<?= e(explode('.', $a['action'])[0]) ?>"><?= e($a['action']) ?></code></td>
                    <td><?= e($a['description']) ?></td>
                    <td class="muted mono small"><?= e($a['ip']) ?></td>
                    <td class="text-right">
                        <?php if ($a['meta']): ?>
                            <button class="btn-icon" data-toggle-next title="Λεπτομέρειες"><?= icon('chevron', 16) ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if ($a['meta']): ?>
                    <tr class="detail-row" hidden>
                        <td colspan="6"><pre class="json"><?= e(json_encode(json_decode($a['meta'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
                            <div class="muted small"><?= e(user_agent_label($a['user_agent'])) ?> · <?= e($a['entity_type'] ? $a['entity_type'] . ' #' . $a['entity_id'] : '') ?></div></td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$page['items']): ?>
                <tr><td colspan="6"><div class="empty"><?= icon('activity', 32) ?><p class="muted">Δεν βρέθηκαν εγγραφές.</p></div></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination($page) ?>
</div>
