<?php
/**
 * Καρτέλα «Tickets» στις σελίδες πελάτη / επαφής.
 * @var string $col company_id | contact_id  @var int $id  @var array $tickets
 */
use App\Tickets\Lists;
?>
<div class="card tk-customer-tab">
    <div class="card-header">
        <h3><?= icon('inbox', 16) ?> Tickets</h3>
        <div class="actions">
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/tickets', ['queue' => 'all', $col => $id])) ?>">Όλα</a>
            <?php if (can('tickets.create')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/tickets/create', [$col => $id])) ?>"><?= icon('plus', 14) ?> Νέο ticket</a><?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <?php if ($tickets): ?>
            <ul class="tk-mini-list">
                <?php foreach ($tickets as $t): ?>
                    <li>
                        <a href="<?= url('/tickets/' . (int) $t['id']) ?>"><span class="tk-number"><?= e($t['number']) ?></span> <?= e($t['subject']) ?></a>
                        <?= Lists::badge('statuses', $t['status_id']) ?> <?= Lists::badge('priorities', $t['priority_id']) ?>
                        <span class="muted small"><?= e($t['assignee_name'] ?: 'χωρίς υπεύθυνο') ?> · <?= e(time_ago($t['last_activity_at'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted">Δεν υπάρχουν tickets.</p>
        <?php endif; ?>
    </div>
</div>
