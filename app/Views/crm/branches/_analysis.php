<?php
/**
 * Ανάλυση χώρων (κοινό για πελάτη και υποκατάστημα).
 * @var array $stats   App\Crm\Sites::summarize()
 * @var array $bars    [['label','value','url','sub'], ...] — οριζόντιες μπάρες εμβαδού (ανά υποκατάστημα ή όροφο)
 * @var string $barsTitle
 * @var array $kpis    [[τιμή, ετικέτα, υπότιτλος|null], ...]
 * @var bool  $charts  false = μόνο οι δείκτες, χωρίς τα γραφήματα κατανομής
 */
use App\Crm\Sites;

$byType = $stats['byType'];
$useArea = $stats['area'] > 0;
$total = $useArea ? $stats['area'] : max(1, $stats['spaces']);
$maxBar = max(1, ...array_map(static fn ($b) => (float) $b['value'], $bars ?: [['value' => 1]]));
?>
<div class="site-kpis">
    <?php foreach ($kpis as [$value, $label, $sub]): ?>
        <div class="site-kpi">
            <span class="site-kpi-label"><?= e($label) ?></span>
            <strong><?= $value ?></strong>
            <?php if ($sub): ?><span class="site-kpi-sub"><?= $sub ?></span><?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php if (($charts ?? true) && $stats['spaces'] > 0): ?>
<div class="site-analysis">
    <section class="site-panel">
        <header>
            <h4>Κατανομή ανά τύπο χώρου</h4>
            <span class="muted small"><?= $useArea ? 'με βάση το εμβαδόν' : 'με βάση το πλήθος' ?></span>
        </header>
        <div class="stackbar" role="img" aria-label="Κατανομή χώρων ανά τύπο">
            <?php foreach ($byType as $t):
                $part = $useArea ? $t['area'] : $t['count'];
                if ($part <= 0) {
                    continue;
                }
                $pct = $part / $total * 100;
            ?>
                <span class="stackbar-seg" style="--c:<?= e($t['color']) ?>;flex-grow:<?= round($pct, 3) ?>"
                      data-tip="<?= e($t['label']) ?>" data-tip-lines="<?= e($t['count'] . ' χώροι · ' . Sites::area($t['area']) . ' · ' . number_el($pct, 1) . '%') ?>"></span>
            <?php endforeach; ?>
        </div>
        <table class="site-legend">
            <thead><tr><th>Τύπος</th><th class="text-right">Χώροι</th><th class="text-right">Εμβαδόν</th><th class="text-right hide-mobile">Μερίδιο</th><th class="text-right hide-mobile">Άτομα</th></tr></thead>
            <tbody>
            <?php foreach ($byType as $t): ?>
                <tr>
                    <td><span class="legend-dot" style="--c:<?= e($t['color']) ?>"></span><?= e($t['label']) ?></td>
                    <td class="text-right tabular"><?= (int) $t['count'] ?></td>
                    <td class="text-right tabular"><?= e(Sites::area($t['area'])) ?></td>
                    <td class="text-right tabular hide-mobile"><?= $useArea ? e(number_el($t['share'] * 100, 1)) . '%' : '—' ?></td>
                    <td class="text-right tabular hide-mobile"><?= $t['capacity'] ?: '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <?php if ($bars): ?>
    <section class="site-panel">
        <header><h4><?= e($barsTitle) ?></h4><span class="muted small">m²</span></header>
        <ul class="hbars">
            <?php foreach ($bars as $b): $w = (float) $b['value'] / $maxBar * 100; ?>
                <li>
                    <?php if (!empty($b['url'])): ?><a class="hbar-label" href="<?= e($b['url']) ?>"><?= e($b['label']) ?></a><?php else: ?><span class="hbar-label"><?= e($b['label']) ?></span><?php endif; ?>
                    <span class="hbar-track" data-tip="<?= e($b['label']) ?>" data-tip-lines="<?= e(Sites::area((float) $b['value']) . ($b['sub'] ? ' · ' . $b['sub'] : '')) ?>">
                        <span class="hbar-fill" style="width:<?= max(1.5, round($w, 2)) ?>%"></span>
                    </span>
                    <span class="hbar-value tabular"><?= e(number_el($b['value'])) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>
