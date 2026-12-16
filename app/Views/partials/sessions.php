<?php if (!$sessions): ?>
    <div class="card-body"><div class="empty small"><p class="muted">Καμία ενεργή συνεδρία.</p></div></div>
<?php else: ?>
<ul class="session-list">
    <?php foreach ($sessions as $s): ?>
        <?php
        $current = $currentKey !== null && hash_equals($currentKey, $s['id']);
        $ua = (string) $s['user_agent'];
        $mobile = (bool) preg_match('/Mobile|Android|iPhone/i', $ua);
        ?>
        <li>
            <span class="session-icon"><?= icon($mobile ? 'phone' : 'monitor', 20) ?></span>
            <div class="session-info">
                <strong><?= e(user_agent_label($ua)) ?> <?= $current ? '<span class="badge badge-success">Αυτή η συσκευή</span>' : '' ?></strong>
                <small class="muted"><?= e($s['ip']) ?> · ενεργή <?= e(time_ago($s['last_activity'])) ?> · σύνδεση <?= e(format_date($s['created_at'])) ?></small>
            </div>
            <?php if ($revokeUrl && !$current): ?>
                <form method="post" action="<?= e(str_replace('{id}', $s['id'], $revokeUrl)) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-ghost btn-sm">Τερματισμός</button>
                </form>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
