<?php
$iconFor = static function (string $action): array {
    return match (true) {
        str_starts_with($action, 'auth.failed'), str_ends_with($action, '_failed') => ['alert', 'danger'],
        str_starts_with($action, 'auth.')        => ['logout', 'info'],
        str_contains($action, 'deleted')         => ['trash', 'danger'],
        str_contains($action, 'created')         => ['plus', 'success'],
        str_contains($action, 'permission')      => ['key', 'warning'],
        str_contains($action, 'role')            => ['shield', 'primary'],
        str_contains($action, 'impersonate')     => ['eye', 'warning'],
        str_contains($action, '2fa'), str_contains($action, 'password') => ['lock', 'success'],
        default                                  => ['activity', 'muted'],
    };
};
?>
<?php if (!$items): ?>
    <div class="empty small"><p class="muted">Δεν υπάρχει δραστηριότητα ακόμα.</p></div>
<?php else: ?>
<ul class="timeline">
    <?php foreach ($items as $a): [$ic, $tone] = $iconFor($a['action']); ?>
        <li>
            <span class="tl-icon tone-<?= $tone ?>"><?= icon($ic, 14) ?></span>
            <div class="tl-body">
                <div>
                    <?php if (!empty($showUser) && !empty($a['user_name'])): ?><strong><?= e($a['user_name']) ?></strong> · <?php endif; ?>
                    <?= e($a['description'] ?: $a['action']) ?>
                </div>
                <small class="muted"><code><?= e($a['action']) ?></code> · <?= e(time_ago($a['created_at'])) ?> · <?= e($a['ip']) ?></small>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
