<?php
/** Τα αιτήματα του πελάτη. @var array $rows  @var string $filter  @var string $base  @var array $customer  @var array $s */
use App\Tickets\Lists;
?>
<div class="hc-head hc-head-row">
    <div>
        <h1>Τα αιτήματά μου</h1>
        <p class="muted small"><?= e($customer['email']) ?></p>
    </div>
    <?php if ($s['portal_new_tickets'] === '1'): ?><a class="btn btn-primary" href="<?= url($base . '/tickets/new') ?>"><?= icon('plus', 15) ?> Νέο αίτημα</a><?php endif; ?>
</div>
<div class="tabs hc-tabs">
    <a class="tab<?= $filter === 'open' ? ' active' : '' ?>" href="<?= url($base . '/tickets') ?>">Ανοιχτά</a>
    <a class="tab<?= $filter === 'closed' ? ' active' : '' ?>" href="<?= url($base . '/tickets', ['f' => 'closed']) ?>">Επιλυμένα</a>
</div>
<?php if ($rows): ?>
    <div class="card hc-tickets">
        <?php foreach ($rows as $r): $st = Lists::one('statuses', $r['status_id']); ?>
            <a class="hc-ticket" href="<?= url($base . '/tickets/' . rawurlencode((string) $r['number'])) ?>">
                <span class="hc-ticket-main"><b><?= e($r['subject']) ?></b><small><?= e($r['number']) ?> · Άνοιξε <?= e(format_date((string) $r['created_at'])) ?></small></span>
                <span class="hc-status hc-status-<?= e($r['status_category']) ?>"><?= e($st['name'] ?? '') ?></span>
                <small class="muted"><?= e(time_ago((string) ($r['last_activity_at'] ?: $r['created_at']))) ?></small>
            </a>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p class="muted hc-empty"><?= $filter === 'open' ? 'Δεν έχετε ανοιχτά αιτήματα.' : 'Δεν υπάρχουν επιλυμένα αιτήματα.' ?></p>
<?php endif; ?>
