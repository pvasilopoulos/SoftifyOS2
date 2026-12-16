<?php
/**
 * @var array $kpi  @var array $agenda  @var int $agendaCount  @var array|null $funnel  @var array $revenue
 * @var array $topPerformers  @var array $recentDeals  @var array $closingSoon  @var string $currency
 */
$me = auth();
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Καλημέρα' : ($hour < 18 ? 'Καλό απόγευμα' : 'Καλησπέρα');
$todayLabel = str_replace('Σήμερα · ', '', App\Controllers\Crm\ActivityController::dayLabel(date('Y-m-d')));
$canEditAct = can('crm.activities.edit');
$canDeleteAct = can('crm.activities.delete');
$canCreateAct = can('crm.activities.create');
$editBtn = static fn (array $a): string => '<a class="btn-icon act-edit" href="' . e(url("/crm/activities/{$a['id']}/edit", ['return' => '/crm'])) . '" title="Επεξεργασία">' . icon('edit', 14) . '</a>';
$quick = array_filter([
    can('crm.contacts.create') ? ['/crm/contacts/create', 'users', 'Νέα επαφή'] : null,
    can('crm.deals.create') ? ['/crm/deals/create', 'target', 'Νέα ευκαιρία'] : null,
    can('crm.quotes.create') ? ['/crm/quotes/create', 'file', 'Νέα προσφορά'] : null,
]);
$trend = static function (?float $pct): string {
    if ($pct === null) {
        return '';
    }
    $cls = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
    return '<span class="trend ' . $cls . '" title="σε σχέση με τον προηγούμενο μήνα">' . ($pct > 0 ? '▲ +' : ($pct < 0 ? '▼ ' : '')) . e(number_el($pct)) . '%</span>';
};
$dealsUrl = static fn (int $id): string => url("/crm/deals/{$id}");
?>
<div class="page-header">
    <div>
        <h1><?= e($greeting) ?>, <?= e(explode(' ', (string) $me['name'])[0]) ?> 👋</h1>
        <p class="subtitle">
            <span><?= e($todayLabel) ?></span>
            <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span>
        </p>
    </div>
    <div class="actions">
        <?php foreach ($quick as [$href, $ic, $label]): ?>
            <a class="btn btn-ghost" href="<?= url($href) ?>"><?= icon($ic, 16) ?> <?= e($label) ?></a>
        <?php endforeach; ?>
        <?php if ($canCreateAct): ?>
            <button type="button" class="btn btn-primary" data-modal-open="#activity-modal"><?= icon('plus', 16) ?> Δραστηριότητα</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($kpi): ?>
<div class="kpi-grid work-kpis">
    <?php if ($canDeals): ?>
        <a class="stat" href="<?= url('/crm/deals') ?>">
            <div class="stat-icon" style="--c:#6366f1"><?= icon('target', 20) ?></div>
            <div>
                <div class="stat-value money" title="<?= e(money($kpi['open_value'], $currency)) ?>"><?= e(money_short($kpi['open_value'], $currency)) ?></div>
                <div class="stat-label">Ανοιχτό pipeline · <?= (int) $kpi['open_count'] ?> ευκαιρίες</div>
            </div>
        </a>
        <div class="stat">
            <div class="stat-icon" style="--c:#8b5cf6"><?= icon('trending', 20) ?></div>
            <div>
                <div class="stat-value money" title="<?= e(money($kpi['weighted'], $currency)) ?>"><?= e(money_short($kpi['weighted'], $currency)) ?></div>
                <div class="stat-label">Σταθμισμένη πρόβλεψη</div>
            </div>
        </div>
        <div class="stat">
            <div class="stat-icon" style="--c:#10b981"><?= icon('dollar', 20) ?></div>
            <div>
                <div class="stat-value money" title="<?= e(money($kpi['won_month'], $currency)) ?>"><?= e(money_short($kpi['won_month'], $currency)) ?></div>
                <div class="stat-label">Κερδισμένα τον μήνα <?= $trend($kpi['won_change'] !== null ? (float) $kpi['won_change'] : null) ?></div>
            </div>
        </div>
        <div class="stat">
            <div class="stat-icon" style="--c:#f59e0b"><?= icon('star', 20) ?></div>
            <div>
                <div class="stat-value"><?= $kpi['win_rate'] !== null ? (int) $kpi['win_rate'] . '%' : '—' ?></div>
                <div class="stat-label">Win rate 90 ημ. · <?= (int) $kpi['win_won'] ?>/<?= (int) $kpi['win_closed'] ?></div>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($canContacts): ?>
        <a class="stat" href="<?= url('/crm/contacts', ['sort' => 'created_at', 'dir' => 'desc']) ?>">
            <div class="stat-icon" style="--c:#0ea5e9"><?= icon('users', 20) ?></div>
            <div>
                <div class="stat-value" data-count="<?= (int) $kpi['new_contacts'] ?>"><?= (int) $kpi['new_contacts'] ?></div>
                <div class="stat-label">Νέες επαφές τον μήνα <?= $kpi['new_contacts_last'] > 0 ? $trend(round(($kpi['new_contacts'] - $kpi['new_contacts_last']) / $kpi['new_contacts_last'] * 100)) : '' ?></div>
            </div>
        </a>
    <?php endif; ?>
    <?php if ($canActs): ?>
        <a class="stat<?= $kpi['overdue'] > 0 ? ' stat-alert' : '' ?>" href="<?= url('/crm/activities', ['tab' => 'overdue', 'assignee' => 'all']) ?>">
            <div class="stat-icon" style="--c:#ef4444"><?= icon('alert', 20) ?></div>
            <div>
                <div class="stat-value" data-count="<?= (int) $kpi['overdue'] ?>"><?= (int) $kpi['overdue'] ?></div>
                <div class="stat-label">Ληξιπρόθεσμες δραστηριότητες</div>
            </div>
        </a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canActs || $funnel): ?>
<div class="grid <?= $canActs && $funnel ? 'grid-3-1' : '' ?> mt">
    <?php if ($canActs): ?>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3>Η ατζέντα μου <span class="count"><?= (int) $agendaCount ?></span></h3>
                    <p class="muted small">Ληξιπρόθεσμες, σήμερα και επόμενες 7 ημέρες</p>
                </div>
                <div class="flex gap">
                    <a class="link" href="<?= url('/crm/calendar') ?>"><?= icon('calendar', 14) ?> Ημερολόγιο</a>
                    <a class="link" href="<?= url('/crm/activities') ?>">Όλες →</a>
                </div>
            </div>
            <?php if ($agenda): ?>
                <div class="agenda">
                    <?php foreach ($agenda as $key => $g): ?>
                        <section class="act-group<?= $key === 'overdue' ? ' is-overdue' : '' ?>">
                            <header class="act-group-head"><span><?= e($g['label']) ?></span><span class="count"><?= count($g['items']) ?></span></header>
                            <ul class="activity-list">
                                <?php foreach ($g['items'] as $a): ?>
                                    <?php
                                    $html = partial('crm/partials/activity_item', ['a' => $a, 'canEdit' => $canEditAct, 'canDelete' => $canDeleteAct, 'showLinks' => true]);
                                    echo $canEditAct ? (string) preg_replace('#</li>\s*$#', $editBtn($a) . '</li>', $html) : $html;
                                    ?>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty">
                    <?= icon('check-square', 32) ?>
                    <h3>Η ατζέντα σας είναι άδεια</h3>
                    <p class="muted">Δεν έχετε ανοιχτές δραστηριότητες για τις επόμενες ημέρες.</p>
                    <?php if ($canCreateAct): ?><button type="button" class="btn btn-ghost" data-modal-open="#activity-modal"><?= icon('plus', 16) ?> Προγραμματισμός</button><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($funnel): ?>
        <?php
        $maxVal = max([0.0, ...array_map('floatval', array_column($funnel['stages'], 'total'))]);
        $maxN = max([0, ...array_map('intval', array_column($funnel['stages'], 'n'))]);
        ?>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3>Pipeline</h3>
                    <p class="muted small"><?= e($funnel['pipeline']['name']) ?> · ανοιχτά στάδια</p>
                </div>
                <a class="link" href="<?= url('/crm/deals') ?>">Πίνακας →</a>
            </div>
            <div class="card-body">
                <?php if ($funnel['stages'] && $maxN > 0): ?>
                    <div class="funnel">
                        <?php foreach ($funnel['stages'] as $s):
                            $pct = $maxVal > 0 ? (float) $s['total'] / $maxVal : ($maxN ? (int) $s['n'] / $maxN : 0);
                            $w = (int) $s['n'] > 0 ? max(8, round($pct * 100)) : 2; ?>
                            <div class="funnel-row" title="<?= e($s['name']) ?>: <?= (int) $s['n'] ?> ευκαιρίες · <?= e(money($s['total'], $currency)) ?> · <?= (int) $s['probability'] ?>%">
                                <div class="funnel-meta">
                                    <span class="funnel-name"><span class="dot-c" style="--c:<?= e($s['color']) ?>"></span><?= e($s['name']) ?></span>
                                    <span class="funnel-val"><strong class="money"><?= e(money_short($s['total'], $currency)) ?></strong> <span class="muted">· <?= (int) $s['n'] ?></span></span>
                                </div>
                                <div class="funnel-track"><span style="width:<?= $w ?>%;--c:<?= e($s['color']) ?>"></span></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty small"><?= icon('target', 24) ?><p class="muted">Δεν υπάρχουν ανοιχτές ευκαιρίες σε αυτό το pipeline.</p></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($revenue || $canDeals): ?>
<div class="grid <?= $revenue && $canDeals ? 'grid-3-1' : '' ?> mt">
    <?php if ($revenue): ?>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3>Έσοδα 12 μηνών</h3>
                    <p class="muted small">
                        <?php foreach ($revenue['series'] as $i => $s): ?>
                            <?= $i ? ' · ' : '' ?><?= e($s['name']) ?>: <strong class="money"><?= e(money_short($revenue['totals'][$i], $currency)) ?></strong>
                        <?php endforeach; ?>
                    </p>
                </div>
                <div class="legend">
                    <?php foreach ($revenue['series'] as $s): ?><span><i style="background:<?= e($s['color']) ?>"></i> <?= e($s['name']) ?></span><?php endforeach; ?>
                </div>
            </div>
            <div class="card-body">
                <div class="wchart" data-wchart="<?= e(json_encode($revenue + ['currency' => $currency], JSON_UNESCAPED_UNICODE)) ?>" style="--h:260px"></div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($canDeals): ?>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3>Top performers</h3>
                    <p class="muted small">Κερδισμένα έσοδα τριμήνου</p>
                </div>
            </div>
            <?php if ($topPerformers): $topMax = max(1.0, (float) $topPerformers[0]['total']); ?>
                <ol class="leaderboard">
                    <?php foreach ($topPerformers as $i => $p): $name = $p['name'] ?? 'Χωρίς υπεύθυνο'; ?>
                        <li>
                            <span class="rank rank-<?= $i + 1 ?>"><?= $i + 1 ?></span>
                            <?= avatar(['name' => $name, 'email' => $p['email'] ?? $name], 'avatar-sm') ?>
                            <div class="lb-body">
                                <div class="lb-top"><strong><?= e($name) ?></strong><span class="money"><?= e(money_short($p['total'], $currency)) ?></span></div>
                                <div class="progress"><span style="width:<?= round((float) $p['total'] / $topMax * 100) ?>%"></span></div>
                                <small class="muted"><?= (int) $p['n'] ?> κερδισμένες</small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php else: ?>
                <div class="empty small"><?= icon('star', 24) ?><p class="muted">Καμία κερδισμένη ευκαιρία αυτό το τρίμηνο ακόμα.</p></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canDeals): ?>
<div class="grid grid-2 mt">
    <div class="card">
        <div class="card-header">
            <h3>Πρόσφατες ευκαιρίες</h3>
            <a class="link" href="<?= url('/crm/deals') ?>">Όλες →</a>
        </div>
        <?php if ($recentDeals): ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Ευκαιρία</th><th>Στάδιο</th><th class="text-right">Ποσό</th><th class="hide-mobile">Υπεύθυνος</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentDeals as $d): ?>
                        <tr>
                            <td>
                                <a href="<?= $dealsUrl((int) $d['id']) ?>"><strong><?= e($d['title']) ?></strong></a>
                                <small class="muted block"><?= e($d['company_name'] ?: '—') ?> · <?= e(time_ago($d['created_at'])) ?></small>
                            </td>
                            <td>
                                <?php if ($d['status'] === 'won'): ?><span class="badge badge-success"><?= icon('check', 11) ?> Κερδισμένη</span>
                                <?php elseif ($d['status'] === 'lost'): ?><span class="badge badge-danger">Χαμένη</span>
                                <?php else: ?><?= color_badge($d['stage_name'], $d['stage_color']) ?><?php endif; ?>
                            </td>
                            <td class="text-right nowrap"><strong class="money"><?= e(money($d['amount'], $d['currency'])) ?></strong></td>
                            <td class="hide-mobile"><?= owner_chip($d) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty small"><?= icon('target', 24) ?><p class="muted">Δεν υπάρχουν ευκαιρίες ακόμα.</p></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3>Κλείνουν τις επόμενες 30 ημέρες</h3>
                <p class="muted small"><?= count($closingSoon) ?> ευκαιρίες · <span class="money"><?= e(money_short(array_sum(array_column($closingSoon, 'amount')), $currency)) ?></span></p>
            </div>
        </div>
        <?php if ($closingSoon): ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Ευκαιρία</th><th>Κλείσιμο</th><th class="text-right">Ποσό</th><th class="text-right hide-mobile">Πιθ.</th></tr></thead>
                    <tbody>
                    <?php foreach ($closingSoon as $d):
                        $days = (int) round((strtotime((string) $d['expected_close']) - strtotime('today')) / 86400); ?>
                        <tr>
                            <td>
                                <a href="<?= $dealsUrl((int) $d['id']) ?>"><strong><?= e($d['title']) ?></strong></a>
                                <small class="muted block"><?= color_badge($d['stage_name'], $d['stage_color']) ?> <?= e($d['company_name'] ?: '') ?></small>
                            </td>
                            <td class="nowrap">
                                <?= e(format_date($d['expected_close'], 'd/m')) ?>
                                <small class="<?= $days <= 3 ? 'text-warning' : 'muted' ?> block"><?= $days === 0 ? 'σήμερα' : ($days === 1 ? 'αύριο' : 'σε ' . $days . ' ημ.') ?></small>
                            </td>
                            <td class="text-right nowrap"><strong class="money"><?= e(money($d['amount'], $d['currency'])) ?></strong></td>
                            <td class="text-right hide-mobile"><span class="prob-pill" style="--p:<?= (int) $d['prob'] ?>"><?= (int) $d['prob'] ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty small"><?= icon('calendar', 24) ?><p class="muted">Καμία ευκαιρία με αναμενόμενο κλείσιμο στις επόμενες 30 ημέρες.</p></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if (!$canDeals && !$canActs && !$canContacts && !$revenue): ?>
    <div class="card"><div class="empty"><?= icon('shield', 32) ?><h3>Καλώς ήρθατε στο CRM</h3><p class="muted">Δεν έχετε ακόμα δικαιώματα για επαφές, ευκαιρίες ή δραστηριότητες. Επικοινωνήστε με τον διαχειριστή του οργανισμού.</p></div></div>
<?php endif; ?>

<?= partial('crm/activities/_modal') ?>
