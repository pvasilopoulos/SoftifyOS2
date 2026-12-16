<?php
/** @var array $a  @var bool $canEdit  @var bool $canDelete  @var bool|null $showLinks */
$types = activity_types();
$isNote = $a['type'] === 'note';
$showLinks = $showLinks ?? false;
?>
<li class="activity-item<?= $a['done_at'] && !$isNote ? ' is-done' : '' ?>">
    <?php if (!$isNote && $canEdit): ?>
        <form method="post" action="<?= url("/crm/activities/{$a['id']}/toggle") ?>" data-ajax-toggle>
            <?= csrf_field() ?>
            <button class="act-check<?= $a['done_at'] ? ' on' : '' ?>" title="<?= $a['done_at'] ? 'Άνοιγμα ξανά' : 'Ολοκλήρωση' ?>"><?= icon('check', 14) ?></button>
        </form>
    <?php else: ?>
        <?= activity_icon($a['type']) ?>
    <?php endif; ?>
    <div class="act-body">
        <div class="act-title">
            <?php if (!$isNote && $canEdit): ?><?= activity_icon($a['type'], 13) ?><?php endif; ?>
            <strong><?= e($a['subject']) ?></strong>
            <?= priority_badge($a['priority']) ?>
            <?php if (!empty($a['automation_name'])): ?><span class="badge badge-info" title="Από αυτοματισμό: <?= e($a['automation_name']) ?>"><?= icon('zap', 11) ?> auto</span><?php endif; ?>
        </div>
        <?php if ($a['body']): ?><div class="act-text"><?= nl2br(e($a['body'])) ?></div><?php endif; ?>
        <div class="act-meta">
            <?= $isNote ? '<span class="muted">' . e(time_ago($a['created_at'])) . '</span>' : due_label($a['due_at'], $a['done_at']) ?>
            <?php if (!empty($a['assigned_name'])): ?><span class="owner-chip"><?= avatar(['name' => $a['assigned_name'], 'email' => $a['assigned_email'] ?? ''], 'avatar-xs') ?><?= e($a['assigned_name']) ?></span><?php endif; ?>
            <?php if ($showLinks && !empty($a['contact_name']) && $a['contact_id']): ?><a href="<?= url("/crm/contacts/{$a['contact_id']}") ?>"><?= icon('user', 12) ?> <?= e($a['contact_name']) ?></a><?php endif; ?>
            <?php if ($showLinks && !empty($a['deal_title']) && $a['deal_id']): ?><a href="<?= url("/crm/deals/{$a['deal_id']}") ?>"><?= icon('target', 12) ?> <?= e($a['deal_title']) ?></a><?php endif; ?>
        </div>
    </div>
    <?php if ($canDelete): ?>
        <form method="post" action="<?= url("/crm/activities/{$a['id']}/delete") ?>" class="act-delete">
            <?= csrf_field() ?>
            <button class="btn-icon danger" title="Διαγραφή" data-confirm="Διαγραφή «<?= e($a['subject']) ?>»;"><?= icon('trash', 14) ?></button>
        </form>
    <?php endif; ?>
</li>
