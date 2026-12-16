<?php
/**
 * @var array $f  @var array $pipelines  @var array $summary  @var array $byMonth  @var array $owners  @var array $bySource
 * @var array $lostReasons  @var array $forecast  @var array $fTotals  @var array $overdueClose  @var array $actByType
 * @var array $actByUser  @var int $actTotal  @var string $scopeLabel  @var string $currency
 */
use App\Controllers\Crm\ReportController;

$fmtDate = static fn (string $d): string => date('j', strtotime($d)) . ' ' . ReportController::monthLabel(substr($d, 0, 7), true);
$chart = static fn (array $cfg): string => e(json_encode($cfg + ['currency' => $currency], JSON_UNESCAPED_UNICODE));
$keep = array_filter(['pipeline' => $f['pipeline'], 'owner' => $f['owner']]);
$hbar = static fn (array $rows, bool $money, string $subKey, string $subLabel) => [
    'type'  => 'hbar',
    'money' => $money,
    'items' => array_map(static fn ($r) => [
        'label' => $r['label'],
        'value' => $money ? $r['total'] : $r['n'],
        'color' => $r['color'],
        'sub'   => $subKey === 'n' ? $r['n'] . ' ' . $subLabel : money($r['total'], $currency),
    ], $rows),
];
$sourceTotal = array_sum(array_column($bySource, 'total'));
$lostTotal = array_sum(array_column($lostReasons, 'n'));
?>
<div class="page-header">
    <div>
        <h1>Αναφορές</h1>
        <p class="subtitle">
            <span><?= icon('calendar', 14) ?> <?= e($fmtDate($f['from'])) ?> – <?= e($fmtDate($f['to'])) ?></span>
            <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span>
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost btn-icon-only" href="<?= e(url('/crm/reports/export', $f['query'])) ?>" title="Εξαγωγή CSV" aria-label="Εξαγωγή CSV"><?= icon('download', 16) ?></a>
    </div>
</div>

<div class="segmented report-presets">
    <?php foreach (ReportController::PRESETS as $key => $label): ?>
        <?php if ($key !== 'custom'): ?>
            <a class="<?= $f['range'] === $key ? 'active' : '' ?>" href="<?= e(url('/crm/reports', $keep + ['range' => $key])) ?>"><?= e($label) ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<form class="card toolbar report-filters" method="get" action="<?= url('/crm/reports') ?>" data-report-filters>
    <input type="hidden" name="range" value="<?= e($f['range']) ?>" data-report-range>
    <label class="field-inline"><?= icon('calendar', 14) ?> Από <input class="input input-sm" type="date" name="from" value="<?= e($f['from']) ?>" data-report-date></label>
    <label class="field-inline">Έως <input class="input input-sm" type="date" name="to" value="<?= e($f['to']) ?>" data-report-date></label>
    <?php if (count($pipelines) > 1): ?>
        <select class="input input-sm" name="pipeline" data-autosubmit aria-label="Pipeline">
            <option value="">Όλα τα pipelines</option>
            <?php foreach ($pipelines as $p): ?>
                <option value="<?= (int) $p['id'] ?>" <?= (int) $f['pipeline'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
    <select class="input input-sm" name="owner" data-autosubmit aria-label="Υπεύθυνος">
        <option value="">Όλοι οι υπεύθυνοι</option>
        <?php foreach (tenant_members() as $m): ?>
            <option value="<?= (int) $m['id'] ?>" <?= (int) $f['owner'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-primary btn-sm"><?= icon('filter', 14) ?> Εφαρμογή</button>
    <?php if ($keep || $f['range'] !== 'this_month'): ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('/crm/reports') ?>"><?= icon('x', 14) ?> Επαναφορά</a>
    <?php endif; ?>
</form>

<div class="kpi-grid work-kpis mt">
    <div class="stat">
        <div class="stat-icon" style="--c:#10b981"><?= icon('dollar', 20) ?></div>
        <div>
            <div class="stat-value money" title="<?= e(money($summary['won_total'], $currency)) ?>"><?= e(money_short($summary['won_total'], $currency)) ?></div>
            <div class="stat-label">Κερδισμένα έσοδα · <?= (int) $summary['won_n'] ?> ευκαιρίες</div>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="--c:#f59e0b"><?= icon('star', 20) ?></div>
        <div>
            <div class="stat-value"><?= $summary['win_rate'] !== null ? e(number_el($summary['win_rate'], 1)) . '%' : '—' ?></div>
            <div class="stat-label">Win rate · <?= (int) $summary['won_n'] ?> κέρδη / <?= (int) $summary['lost_n'] ?> απώλειες</div>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="--c:#6366f1"><?= icon('target', 20) ?></div>
        <div>
            <div class="stat-value money"><?= $summary['avg_deal'] !== null ? e(money_short($summary['avg_deal'], $currency)) : '—' ?></div>
            <div class="stat-label">Μέσο μέγεθος κερδισμένης</div>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="--c:#0ea5e9"><?= icon('clock', 20) ?></div>
        <div>
            <div class="stat-value"><?= $summary['cycle'] !== null ? e(number_el($summary['cycle'], 0)) : '—' ?> <small class="muted">ημ.</small></div>
            <div class="stat-label">Μέσος κύκλος πώλησης</div>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="--c:#8b5cf6"><?= icon('trending', 20) ?></div>
        <div>
            <div class="stat-value money" title="<?= e(money($summary['open_total'], $currency)) ?>"><?= e(money_short($summary['open_total'], $currency)) ?></div>
            <div class="stat-label">Ανοιχτό pipeline · σταθμ. <?= e(money_short($summary['weighted'], $currency)) ?></div>
        </div>
    </div>
</div>

<div class="card mt">
    <div class="card-header">
        <div>
            <h3>Κερδισμένα έσοδα ανά μήνα</h3>
            <p class="muted small">Βάσει ημερομηνίας κλεισίματος</p>
        </div>
        <div class="legend"><span><i style="background:var(--primary)"></i> Κερδισμένα έσοδα</span></div>
    </div>
    <div class="card-body">
        <?php if ($summary['won_n'] > 0): ?>
            <div class="wchart" data-wchart="<?= $chart($byMonth) ?>" style="--h:260px"></div>
        <?php else: ?>
            <div class="empty small"><?= icon('bar-chart', 28) ?><p class="muted">Καμία κερδισμένη ευκαιρία στο διάστημα.</p></div>
        <?php endif; ?>
    </div>
</div>

<div class="card mt">
    <div class="card-header">
        <div>
            <h3>Απόδοση ανά υπεύθυνο</h3>
            <p class="muted small">Κλεισμένες στο διάστημα · ανοιχτό pipeline σήμερα · ολοκληρωμένες δραστηριότητες στο διάστημα</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/crm/reports/export', $f['query'])) ?>"><?= icon('download', 14) ?> CSV</a>
    </div>
    <?php if ($owners): ?>
        <div class="table-wrap">
            <table class="table report-table">
                <thead>
                <tr>
                    <th>Υπεύθυνος</th>
                    <th class="text-right">Κερδ.</th>
                    <th class="text-right">Έσοδα</th>
                    <th class="text-right">Χαμ.</th>
                    <th>Win rate</th>
                    <th class="text-right hide-mobile">Μέσο μέγεθος</th>
                    <th class="text-right hide-mobile">Κύκλος</th>
                    <th class="text-right">Ανοιχτό pipeline</th>
                    <th class="text-right hide-mobile">Δραστ.</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($owners as $o): ?>
                    <tr>
                        <td>
                            <?php if ($o['owner_id']): ?>
                                <span class="owner-chip"><?= avatar(['name' => $o['name'], 'email' => $o['email'] ?: $o['name']], 'avatar-sm') ?> <strong><?= e($o['name']) ?></strong></span>
                            <?php else: ?>
                                <span class="muted"><?= e($o['name']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right"><?= (int) $o['won_n'] ?></td>
                        <td class="text-right nowrap"><strong class="money"><?= e(money($o['won_total'], $currency, 0)) ?></strong></td>
                        <td class="text-right"><?= (int) $o['lost_n'] ?></td>
                        <td class="nowrap">
                            <?php if ($o['win_rate'] !== null): ?>
                                <div class="rate"><div class="progress"><span style="width:<?= (float) $o['win_rate'] ?>%;--c:var(--success)"></span></div><span><?= e(number_el($o['win_rate'], 0)) ?>%</span></div>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="text-right nowrap hide-mobile"><?= $o['avg_deal'] !== null ? e(money($o['avg_deal'], $currency, 0)) : '<span class="muted">—</span>' ?></td>
                        <td class="text-right nowrap hide-mobile"><?= $o['cycle'] !== null ? e(number_el($o['cycle'], 0)) . ' ημ.' : '<span class="muted">—</span>' ?></td>
                        <td class="text-right nowrap"><span class="money"><?= e(money($o['open_total'], $currency, 0)) ?></span> <small class="muted">(<?= (int) $o['open_n'] ?>)</small></td>
                        <td class="text-right hide-mobile"><?= (int) $o['acts'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (count($owners) > 1):
                    $tw = array_sum(array_column($owners, 'won_n'));
                    $tl = array_sum(array_column($owners, 'lost_n')); ?>
                    <tfoot>
                    <tr>
                        <th>Σύνολο</th>
                        <th class="text-right"><?= (int) $tw ?></th>
                        <th class="text-right nowrap money"><?= e(money(array_sum(array_column($owners, 'won_total')), $currency, 0)) ?></th>
                        <th class="text-right"><?= (int) $tl ?></th>
                        <th><?= $tw + $tl ? e(number_el($tw / ($tw + $tl) * 100, 0)) . '%' : '—' ?></th>
                        <th class="text-right hide-mobile nowrap"><?= $summary['avg_deal'] !== null ? e(money($summary['avg_deal'], $currency, 0)) : '—' ?></th>
                        <th class="text-right hide-mobile"><?= $summary['cycle'] !== null ? e(number_el($summary['cycle'], 0)) . ' ημ.' : '—' ?></th>
                        <th class="text-right nowrap money"><?= e(money(array_sum(array_column($owners, 'open_total')), $currency, 0)) ?></th>
                        <th class="text-right hide-mobile"><?= (int) array_sum(array_column($owners, 'acts')) ?></th>
                    </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    <?php else: ?>
        <div class="empty small"><?= icon('users', 24) ?><p class="muted">Δεν υπάρχουν δεδομένα για το διάστημα.</p></div>
    <?php endif; ?>
</div>

<div class="grid grid-2 mt">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Έσοδα ανά πηγή</h3>
                <p class="muted small">Κερδισμένες ευκαιρίες · <span class="money"><?= e(money_short($sourceTotal, $currency)) ?></span></p>
            </div>
        </div>
        <div class="card-body">
            <?php if ($bySource): ?>
                <div class="wchart wchart-auto" data-wchart="<?= $chart($hbar($bySource, true, 'n', 'ευκαιρίες')) ?>"></div>
            <?php else: ?>
                <div class="empty small"><p class="muted">Δεν υπάρχουν κερδισμένες ευκαιρίες στο διάστημα.</p></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Λόγοι απώλειας</h3>
                <p class="muted small"><?= (int) $lostTotal ?> χαμένες ευκαιρίες · <span class="money"><?= e(money_short($summary['lost_total'], $currency)) ?></span></p>
            </div>
        </div>
        <div class="card-body">
            <?php if ($lostReasons): ?>
                <div class="wchart wchart-auto" data-wchart="<?= $chart($hbar($lostReasons, false, 'total', '')) ?>"></div>
            <?php else: ?>
                <div class="empty small"><p class="muted">Καμία χαμένη ευκαιρία στο διάστημα. 🎉</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mt">
    <div class="card-header">
        <div>
            <h3>Σταθμισμένη πρόβλεψη</h3>
            <p class="muted small">Ανοιχτές ευκαιρίες ανά αναμενόμενο μήνα κλεισίματος · επόμενοι 6 μήνες</p>
        </div>
        <div class="legend">
            <span><i style="background:color-mix(in srgb, var(--primary) 35%, transparent)"></i> Συνολική αξία <strong class="money"><?= e(money_short($fTotals['total'], $currency)) ?></strong></span>
            <span><i style="background:var(--primary)"></i> Σταθμισμένη <strong class="money"><?= e(money_short($fTotals['weighted'], $currency)) ?></strong></span>
        </div>
    </div>
    <div class="card-body">
        <?php if ($overdueClose['n'] > 0): ?>
            <div class="alert alert-warning"><?= icon('alert', 16) ?><div><strong><?= (int) $overdueClose['n'] ?> ανοιχτές ευκαιρίες</strong> (<?= e(money($overdueClose['total'], $currency, 0)) ?>) έχουν αναμενόμενο κλείσιμο που έχει παρέλθει — ενημερώστε τις ημερομηνίες για ακριβέστερη πρόβλεψη.</div></div>
        <?php endif; ?>
        <div class="wchart" data-wchart="<?= $chart($forecast) ?>" style="--h:240px"></div>
    </div>
</div>

<div class="grid grid-2 mt">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Δραστηριότητες ανά τύπο</h3>
                <p class="muted small"><?= (int) $actTotal ?> ολοκληρωμένες στο διάστημα</p>
            </div>
        </div>
        <div class="card-body">
            <?php if ($actByType): ?>
                <div class="wchart wchart-auto" data-wchart="<?= $chart(['type' => 'hbar', 'money' => false, 'items' => $actByType]) ?>"></div>
            <?php else: ?>
                <div class="empty small"><p class="muted">Καμία ολοκληρωμένη δραστηριότητα στο διάστημα.</p></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Δραστηριότητες ανά χρήστη</h3>
                <p class="muted small">Ολοκληρωμένες στο διάστημα</p>
            </div>
        </div>
        <div class="card-body">
            <?php if ($actByUser): ?>
                <div class="wchart wchart-auto" data-wchart="<?= $chart(['type' => 'hbar', 'money' => false, 'items' => $actByUser]) ?>"></div>
            <?php else: ?>
                <div class="empty small"><p class="muted">Καμία ολοκληρωμένη δραστηριότητα στο διάστημα.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>
