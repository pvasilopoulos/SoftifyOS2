<?php
/** Μπάρα κατανάλωσης τράπεζας ωρών. @var array $u (Contracts::usage)  @var array $c  @var bool $compact */
use App\Tickets\Contracts;

$pct = min(100, $u['percent']);
$level = $u['percent'] >= 100 ? 'over' : ($u['percent'] >= (int) $c['alert_percent'] && (int) $c['alert_percent'] > 0 ? 'warn' : 'ok');
?>
<div class="tk-ct-usage is-<?= e($level) ?>">
    <div class="tk-ct-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $pct ?>" aria-label="Κατανάλωση ωρών"><i style="width: <?= (int) $pct ?>%"></i></div>
    <span class="small">
        <b><?= e(Contracts::hm($u['used'] + $u['overage'])) ?></b> από <?= e(Contracts::hm($u['included'])) ?>
        <?php if (empty($compact)): ?> · απομένουν <?= e(Contracts::hm($u['left'])) ?><?php endif; ?>
        <?php if ($u['overage']): ?> · <span class="tk-late">υπέρβαση <?= e(Contracts::hm($u['overage'])) ?></span><?php endif; ?>
        <?php if (($c['period'] ?? 'total') !== 'total'): ?><span class="muted"> · <?= e(mb_strtolower(Contracts::PERIODS[$c['period']])) ?></span><?php endif; ?>
    </span>
</div>
