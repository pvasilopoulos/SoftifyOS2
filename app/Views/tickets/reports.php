<?php
/**
 * Αναφορές tickets.
 *
 * Σύστημα γραφημάτων: ένας άξονας ανά γράφημα, σταθερό χρώμα ανά οντότητα σε όλη τη σελίδα
 * (Νέα = --tkr-new, Επιλυμένα = --tkr-resolved, Ανοιχτά = --tkr-open, Χρόνος απάντησης = --tkr-time,
 * CSAT = --tkr-csat), tooltips στα γραφήματα και προβολή πίνακα σε κάθε γράφημα.
 *
 * @var array $f @var array $kpis @var array $trend @var array $breakdowns @var array $agents @var array $departments
 * @var array $sla @var array $breaches @var array $csat @var array $aging @var array $heatmap @var array $lists
 */
use App\Controllers\TicketReportController;
use App\Tickets\Lists;
use App\Tickets\Reports as R;

$cur = $kpis['cur'];
$prev = $kpis['prev'];
$now = $kpis['now'];
$q = $f['query'];
$keep = array_diff_key($q, ['range' => 1, 'from' => 1, 'to' => 1]);
$fmtDate = static fn (string $d): string => date('j/n/Y', strtotime($d));
$pct = static fn (?float $v): string => $v === null ? '—' : number_el($v, 1) . '%';
$num = static fn (int|float|null $v): string => $v === null ? '—' : number_el($v);
$cfg = static fn (array $c): string => e(json_encode($c, JSON_UNESCAPED_UNICODE));
$listUrl = static function (array $extra) use ($f): string {
    $base = array_filter(['department' => $f['department'] ?: null, 'priority' => $f['priority'] ?: null, 'type' => $f['type'] ?: null, 'channel' => $f['channel'] ?: null]);
    return url('/tickets', $extra + $base);
};

/** Μεταβολή έναντι του προηγούμενου διαστήματος: βέλος + κείμενο (όχι μόνο χρώμα) */
$delta = static function (?array $d): string {
    if (!$d) {
        return '';
    }
    $cls = $d['good'] === null ? 'is-flat' : ($d['good'] ? 'is-good' : 'is-bad');
    $arrow = ['up' => '▲', 'down' => '▼', 'flat' => '■'][$d['dir']];
    $word = $d['good'] === null ? '' : ($d['good'] ? 'βελτίωση' : 'χειροτέρευση');
    return '<span class="tkr-delta ' . $cls . '" title="Έναντι προηγούμενου διαστήματος' . ($word ? ' · ' . $word : '') . '"><span aria-hidden="true">' . $arrow . '</span> ' . e($d['text']) . '</span>';
};

$prevLabel = $fmtDate(substr($f['prev_start'], 0, 10)) . ' – ' . $fmtDate(date('Y-m-d', strtotime(substr($f['prev_end'], 0, 10) . ' -1 day')));

/** Κάρτα γραφήματος με εναλλαγή «Γράφημα / Πίνακας» */
$chartCard = static function (string $title, string $sub, array $chart, array $head, array $rows, array $legend = [], string $height = '', string $extra = '') use ($cfg): string {
    $id = 'tkr-' . substr(md5($title . $sub), 0, 8);
    $h = '<div class="card tkr-card" data-tkr-card><div class="card-header"><div><h3 id="' . $id . '">' . e($title) . '</h3>' . ($sub !== '' ? '<p class="muted small">' . e($sub) . '</p>' : '') . '</div><div class="tkr-head-actions">';
    if ($legend) {
        $h .= '<div class="legend">';
        foreach ($legend as [$name, $color]) {
            $h .= '<span><i style="background:' . e($color) . '"></i> ' . e($name) . '</span>';
        }
        $h .= '</div>';
    }
    $h .= '<div class="tkr-toggle" role="group" aria-label="Προβολή: ' . e($title) . '"><button type="button" class="active" aria-pressed="true" data-tkr-view="chart">Γράφημα</button><button type="button" aria-pressed="false" data-tkr-view="table">Πίνακας</button></div></div></div><div class="card-body">';
    $h .= '<div class="wchart' . ($height === '' ? ' wchart-auto' : '') . '" data-wchart="' . $cfg($chart) . '" data-tkr-chart aria-labelledby="' . $id . '"' . ($height !== '' ? ' style="--h:' . e($height) . '"' : '') . '></div>';
    $h .= '<div class="table-wrap" data-tkr-table hidden><table class="table tkr-table"><caption class="tkr-sr">' . e($title) . '</caption><thead><tr>';
    foreach ($head as $i => $th) {
        $h .= '<th' . ($i ? ' class="num"' : '') . ' scope="col">' . e($th) . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr>';
        foreach ($r as $i => $td) {
            $h .= $i ? '<td class="num">' . e((string) $td) . '</td>' : '<th scope="row">' . e((string) $td) . '</th>';
        }
        $h .= '</tr>';
    }
    if (!$rows) {
        $h .= '<tr><td colspan="' . count($head) . '" class="muted">Δεν υπάρχουν δεδομένα.</td></tr>';
    }
    return $h . '</tbody></table></div>' . $extra . '</div></div>';
};

$hbar = static fn (array $items, string $color, string $unit = 'tickets'): array => [
    'type' => 'hbar', 'money' => false,
    'items' => array_map(static fn ($r) => ['label' => $r['label'], 'value' => $r['value'], 'color' => $color, 'sub' => $r['sub'] ?? null], $items),
];
$share = static function (array $items): array {
    $total = array_sum(array_column($items, 'value'));
    return array_map(static fn ($r) => [$r['label'], number_el($r['value']), $total ? number_el(100 * $r['value'] / $total, 1) . '%' : '—'], $items);
};

$agentCount = count($agents['rows']);
$maxHeat = max(1, ...array_map('max', $heatmap));
$heatTotal = array_sum(array_map('array_sum', $heatmap));
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/tickets') ?>"><?= icon('back', 14) ?> Tickets</a>
        <h1>Αναφορές tickets</h1>
        <p class="subtitle">
            <span><?= icon('calendar', 14) ?> <?= e($fmtDate($f['from'])) ?> – <?= e($fmtDate($f['to'])) ?></span>
            <span class="muted">· σύγκριση με <?= e($prevLabel) ?></span>
        </p>
    </div>
    <div class="actions">
        <div class="dropdown tkr-export" data-dropdown>
            <button type="button" class="btn btn-ghost" data-dropdown-toggle aria-haspopup="true"><?= icon('download', 16) ?> CSV</button>
            <div class="dropdown-menu dropdown-menu-right">
                <?php foreach (TicketReportController::EXPORTS as $k => $label): ?>
                    <a href="<?= e(url('/tickets/reports/export', $q + ['section' => $k])) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="segmented report-presets">
    <?php foreach (R::PERIODS as $key => $label): ?>
        <a class="<?= $f['range'] === $key ? 'active' : '' ?>" href="<?= e(url('/tickets/reports', $keep + ['range' => $key])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<form class="card toolbar report-filters" method="get" action="<?= url('/tickets/reports') ?>" data-report-filters>
    <input type="hidden" name="range" value="<?= e($f['range']) ?>" data-report-range>
    <label class="field-inline"><?= icon('calendar', 14) ?> Από <input class="input input-sm" type="date" name="from" value="<?= e($f['from']) ?>" data-report-date></label>
    <label class="field-inline">Έως <input class="input input-sm" type="date" name="to" value="<?= e($f['to']) ?>" data-report-date></label>
    <select class="input input-sm" name="department" data-autosubmit aria-label="Τμήμα">
        <option value="">Όλα τα τμήματα</option>
        <?php foreach ($lists['departments'] as $d): ?>
            <option value="<?= (int) $d['id'] ?>" <?= $f['department'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="input input-sm" name="agent" data-autosubmit aria-label="Υπεύθυνος">
        <option value="">Όλοι οι υπεύθυνοι</option>
        <?php foreach (tenant_members() as $m): ?>
            <option value="<?= (int) $m['id'] ?>" <?= $f['agent'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="input input-sm" name="channel" data-autosubmit aria-label="Κανάλι">
        <option value="">Όλα τα κανάλια</option>
        <?php foreach (Lists::CHANNELS as $k => [$label]): ?>
            <option value="<?= e($k) ?>" <?= $f['channel'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="input input-sm" name="priority" data-autosubmit aria-label="Προτεραιότητα">
        <option value="">Όλες οι προτεραιότητες</option>
        <?php foreach ($lists['priorities'] as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $f['priority'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select class="input input-sm" name="type" data-autosubmit aria-label="Τύπος">
        <option value="">Όλοι οι τύποι</option>
        <?php foreach ($lists['types'] as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= $f['type'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-primary btn-sm"><?= icon('filter', 14) ?> Εφαρμογή</button>
    <?php if ($keep || $f['range'] !== '30d'): ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('/tickets/reports') ?>"><?= icon('x', 14) ?> Επαναφορά</a>
    <?php endif; ?>
</form>

<!-- Τώρα -->
<div class="tkr-now mt" aria-label="Κατάσταση τώρα">
    <a class="tkr-now-item" href="<?= e($listUrl(['queue' => 'open'])) ?>"><strong><?= $num($now['open_now'] ?? 0) ?></strong><span>Ανοιχτά τώρα</span></a>
    <a class="tkr-now-item" href="<?= e($listUrl(['queue' => 'unassigned'])) ?>"><strong><?= $num($now['unassigned'] ?? 0) ?></strong><span>Χωρίς υπεύθυνο</span></a>
    <a class="tkr-now-item<?= ($now['overdue'] ?? 0) ? ' is-alert' : '' ?>" href="<?= e($listUrl(['queue' => 'overdue'])) ?>"><strong><?php if ($now['overdue'] ?? 0): ?><?= icon('alert', 15) ?> <?php endif; ?><?= $num($now['overdue'] ?? 0) ?></strong><span>Εκπρόθεσμα / εκτός SLA</span></a>
    <a class="tkr-now-item" href="<?= e($listUrl(['queue' => 'pending'])) ?>"><strong><?= $num($now['pending'] ?? 0) ?></strong><span>Σε αναμονή</span></a>
</div>

<!-- Δείκτες διαστήματος -->
<div class="kpi-grid tkr-kpis mt">
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-new)"><?= icon('inbox', 20) ?></div><div>
        <div class="stat-value"><?= $num($cur['created']) ?> <?= $delta(R::delta($cur['created'], $prev['created'], true)) ?></div>
        <div class="stat-label">Νέα tickets · προηγ. <?= $num($prev['created']) ?></div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-resolved)"><?= icon('check', 20) ?></div><div>
        <div class="stat-value"><?= $num($cur['resolved']) ?> <?= $delta(R::delta($cur['resolved'], $prev['resolved'], true)) ?></div>
        <div class="stat-label">Επιλυμένα · προηγ. <?= $num($prev['resolved']) ?></div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-time)"><?= icon('clock', 20) ?></div><div>
        <div class="stat-value"><?= e(R::duration($cur['frt_median'])) ?> <?= $delta(R::delta($cur['frt_median'], $prev['frt_median'], false)) ?></div>
        <div class="stat-label" title="Διάμεσος: οι μισές πρώτες απαντήσεις ήταν πιο γρήγορες">Διάμεσος πρώτης απάντησης · Μ.Ο. <?= e(R::duration($cur['frt_avg'])) ?></div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-time)"><?= icon('target', 20) ?></div><div>
        <div class="stat-value"><?= e(R::duration($cur['res_median'])) ?> <?= $delta(R::delta($cur['res_median'], $prev['res_median'], false)) ?></div>
        <div class="stat-label">Διάμεσος επίλυσης · Μ.Ο. <?= e(R::duration($cur['res_avg'])) ?></div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-open)"><?= icon('shield', 20) ?></div><div>
        <div class="stat-value"><?= $pct($cur['sla_pct']) ?> <?= $delta(R::delta($cur['sla_pct'], $prev['sla_pct'], true, true)) ?></div>
        <div class="stat-label">Τήρηση SLA · <?= $num($cur['sla_breached']) ?> παραβιάσεις σε <?= $num($cur['sla_total']) ?></div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-csat)"><?= icon('star', 20) ?></div><div>
        <div class="stat-value"><?= $cur['csat_avg'] !== null ? e(number_el($cur['csat_avg'], 2)) . '<small class="muted">/5</small>' : '—' ?> <?= $delta(R::delta($cur['csat_avg'], $prev['csat_avg'], true, true)) ?></div>
        <div class="stat-label">CSAT · <?= $pct($cur['csat_pct']) ?> ικανοποιημένοι · <?= $num($cur['csat_n']) ?> απαντήσεις<?= $cur['csat_rate'] !== null ? ' (' . $pct($cur['csat_rate']) . ')' : '' ?></div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-resolved)"><?= icon('zap', 20) ?></div><div>
        <div class="stat-value"><?= $pct($cur['fcr_pct']) ?> <?= $delta(R::delta($cur['fcr_pct'], $prev['fcr_pct'], true, true)) ?></div>
        <div class="stat-label" title="Επιλυμένα με μία μόνο απάντηση και χωρίς επαναφορά">Επίλυση με την 1η απάντηση</div></div></div>
    <div class="stat"><div class="stat-icon" style="--c:var(--tkr-open)"><?= icon('refresh', 20) ?></div><div>
        <div class="stat-value"><?= $pct($cur['reopen_pct']) ?> <?= $delta(R::delta($cur['reopen_pct'], $prev['reopen_pct'], false, true)) ?></div>
        <div class="stat-label">Επανάνοιξαν (από τα επιλυμένα)</div></div></div>
</div>

<!-- Τάση -->
<div class="grid grid-2 tkr-grid mt">
    <?= $chartCard(
        'Νέα και επιλυμένα', ['day' => 'Ανά ημέρα', 'week' => 'Ανά εβδομάδα (από Δευτέρα)', 'month' => 'Ανά μήνα'][$f['bucket']],
        ['type' => 'bar', 'integer' => true, 'labels' => $trend['labels'], 'series' => [
            ['name' => 'Νέα', 'color' => 'var(--tkr-new)', 'values' => $trend['created']],
            ['name' => 'Επιλυμένα', 'color' => 'var(--tkr-resolved)', 'values' => $trend['resolved']],
        ]],
        ['Διάστημα', 'Νέα', 'Επιλυμένα'],
        array_map(null, $trend['labels'], array_map($num, $trend['created']), array_map($num, $trend['resolved'])),
        [['Νέα', 'var(--tkr-new)'], ['Επιλυμένα', 'var(--tkr-resolved)']], '240px'
    ) ?>
    <?= $chartCard(
        'Μέσος χρόνος πρώτης απάντησης', 'Σε ώρες, για τα tickets που άνοιξαν σε κάθε διάστημα',
        ['type' => 'bar', 'decimals' => 1, 'suffix' => ' ώ', 'labels' => $trend['labels'], 'series' => [
            ['name' => 'Μ.Ο. πρώτης απάντησης', 'color' => 'var(--tkr-time)', 'values' => $trend['frt_hours']],
        ], 'extra' => ['name' => 'Απαντημένα tickets', 'values' => $trend['frt_n']]],
        ['Διάστημα', 'Ώρες', 'Απαντημένα tickets'],
        array_map(null, $trend['labels'], array_map(static fn ($v) => $v === null ? '—' : number_el($v, 1), $trend['frt_hours']), array_map($num, $trend['frt_n'])),
        [], '240px'
    ) ?>
</div>

<!-- Κατανομές -->
<div class="card tkr-card mt" data-tkr-card data-tkr-tabs>
    <div class="card-header">
        <div>
            <h3 id="tkr-breakdown">Κατανομή νέων tickets</h3>
            <p class="muted small"><?= $num($cur['created']) ?> tickets του διαστήματος</p>
        </div>
        <div class="tkr-head-actions">
            <div class="tkr-toggle" role="group" aria-label="Προβολή: κατανομή"><button type="button" class="active" aria-pressed="true" data-tkr-view="chart">Γράφημα</button><button type="button" aria-pressed="false" data-tkr-view="table">Πίνακας</button></div>
        </div>
    </div>
    <div class="card-body">
        <div class="tkr-tabs" role="tablist" aria-label="Διάσταση">
            <?php $first = true; foreach (R::BREAKDOWNS as $dim => $label): ?>
                <button type="button" role="tab" id="tkr-tab-<?= e($dim) ?>" aria-controls="tkr-pane-<?= e($dim) ?>" aria-selected="<?= $first ? 'true' : 'false' ?>" tabindex="<?= $first ? '0' : '-1' ?>" data-tkr-tab="<?= e($dim) ?>"<?= $first ? ' class="active"' : '' ?>><?= e($label) ?></button>
            <?php $first = false; endforeach; ?>
        </div>
        <?php $first = true; foreach (R::BREAKDOWNS as $dim => $label): $items = $breakdowns[$dim]; ?>
            <div class="tkr-pane" role="tabpanel" id="tkr-pane-<?= e($dim) ?>" aria-labelledby="tkr-tab-<?= e($dim) ?>" data-tkr-pane="<?= e($dim) ?>"<?= $first ? '' : ' hidden' ?>>
                <?php if (!$items): ?>
                    <div class="empty small"><p class="muted">Δεν υπάρχουν tickets στο διάστημα<?= $dim === 'tag' ? ' με ετικέτες' : '' ?>.</p></div>
                <?php else: ?>
                    <div class="wchart wchart-auto" data-wchart="<?= $cfg($hbar($items, 'var(--tkr-new)')) ?>" data-tkr-chart aria-label="<?= e('Νέα tickets ανά ' . mb_strtolower($label)) ?>"></div>
                    <div class="table-wrap" data-tkr-table hidden>
                        <table class="table tkr-table">
                            <caption class="tkr-sr"><?= e('Νέα tickets ανά ' . mb_strtolower($label)) ?></caption>
                            <thead><tr><th scope="col"><?= e($label) ?></th><th scope="col" class="num">Tickets</th><th scope="col" class="num">Μερίδιο</th></tr></thead>
                            <tbody>
                            <?php foreach ($share($items) as $r): ?>
                                <tr><th scope="row"><?= e($r[0]) ?></th><td class="num"><?= e($r[1]) ?></td><td class="num"><?= e($r[2]) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php $first = false; endforeach; ?>
    </div>
</div>

<!-- Ομάδα -->
<div class="card mt">
    <div class="card-header">
        <div>
            <h3>Απόδοση ανά συνεργάτη</h3>
            <p class="muted small">Κάθε υπεύθυνος μετρά: ένα ticket με δύο υπευθύνους μετρά και στους δύο. Η γραμμή «Σύνολο ομάδας» μετρά κάθε ticket μία φορά. Απαντήσεις και χρόνος: ανά συντάκτη.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/tickets/reports/export', $q + ['section' => 'agents'])) ?>"><?= icon('download', 14) ?> CSV</a>
    </div>
    <div class="table-wrap">
        <table class="table tkr-table tkr-perf">
            <thead><tr>
                <th scope="col">Συνεργάτης</th><th scope="col" class="num">Ανοιχτά τώρα</th><th scope="col" class="num">Νέα</th><th scope="col" class="num">Επιλυμένα</th>
                <th scope="col" class="num">Μ.Ο. 1ης απάντησης</th><th scope="col" class="num">Μ.Ο. επίλυσης</th><th scope="col" class="num">Τήρηση SLA</th><th scope="col" class="num">CSAT</th>
                <th scope="col" class="num">Απαντήσεις</th><th scope="col" class="num">Χρόνος</th>
            </tr></thead>
            <tbody>
            <?php foreach ($agents['rows'] as $r): ?>
                <tr>
                    <th scope="row"><span class="tkr-person"><?= avatar(['name' => $r['name']], 'avatar-sm') ?> <?= e($r['name']) ?></span></th>
                    <td class="num"><a href="<?= e($listUrl(['queue' => 'open', 'assignee' => $r['user_id']])) ?>"><?= $num($r['open_now']) ?></a></td>
                    <td class="num"><?= $num($r['created']) ?></td>
                    <td class="num"><?= $num($r['resolved']) ?></td>
                    <td class="num"><?= e(R::duration($r['frt'])) ?></td>
                    <td class="num"><?= e(R::duration($r['res'])) ?></td>
                    <td class="num"><?= $pct($r['sla_pct']) ?><?= $r['sla_breached'] ? ' <small class="muted">(' . $num($r['sla_breached']) . ' παρ.)</small>' : '' ?></td>
                    <td class="num"><?= $r['csat_avg'] !== null ? e(number_el($r['csat_avg'], 2)) . ' <small class="muted">(' . $num($r['csat_n']) . ')</small>' : '—' ?></td>
                    <td class="num"><?= $num($r['replies']) ?></td>
                    <td class="num"><?= $r['minutes'] ? e(R::duration((float) $r['minutes'])) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$agents['rows']): ?>
                <tr><td colspan="10" class="muted">Δεν υπάρχουν tickets με υπεύθυνο για τα φίλτρα.</td></tr>
            <?php endif; ?>
            </tbody>
            <?php if ($agents['rows']): $t = $agents['team']; ?>
                <tfoot><tr>
                    <th scope="row">Σύνολο ομάδας <small class="muted">(κάθε ticket μία φορά)</small></th>
                    <td class="num"><?= $num($t['open_now']) ?></td><td class="num"><?= $num($t['created']) ?></td><td class="num"><?= $num($t['resolved']) ?></td>
                    <td class="num"><?= e(R::duration($t['frt'])) ?></td><td class="num"><?= e(R::duration($t['res'])) ?></td><td class="num"><?= $pct($t['sla_pct']) ?></td>
                    <td class="num"><?= $t['csat_avg'] !== null ? e(number_el($t['csat_avg'], 2)) . ' <small class="muted">(' . $num($t['csat_n']) . ')</small>' : '—' ?></td>
                    <td class="num"><?= $num($t['replies']) ?></td><td class="num"><?= $t['minutes'] ? e(R::duration((float) $t['minutes'])) : '—' ?></td>
                </tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- Τμήματα -->
<div class="card mt">
    <div class="card-header">
        <div>
            <h3>Απόδοση ανά τμήμα</h3>
            <p class="muted small">Κάθε ticket ανήκει σε ένα τμήμα και μετρά μία φορά.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/tickets/reports/export', $q + ['section' => 'departments'])) ?>"><?= icon('download', 14) ?> CSV</a>
    </div>
    <div class="table-wrap">
        <table class="table tkr-table tkr-perf">
            <thead><tr>
                <th scope="col">Τμήμα</th><th scope="col" class="num">Ανοιχτά τώρα</th><th scope="col" class="num">Νέα</th><th scope="col" class="num">Επιλυμένα</th>
                <th scope="col" class="num">Μ.Ο. 1ης απάντησης</th><th scope="col" class="num">Μ.Ο. επίλυσης</th><th scope="col" class="num">Τήρηση SLA</th><th scope="col" class="num">CSAT</th>
            </tr></thead>
            <tbody>
            <?php foreach ($departments['rows'] as $r): ?>
                <tr>
                    <th scope="row"><?= e($r['name']) ?></th>
                    <td class="num"><?php if ($r['id']): ?><a href="<?= e(url('/tickets', ['queue' => 'open', 'department' => $r['id']])) ?>"><?= $num($r['open_now']) ?></a><?php else: ?><?= $num($r['open_now']) ?><?php endif; ?></td>
                    <td class="num"><?= $num($r['created']) ?></td><td class="num"><?= $num($r['resolved']) ?></td>
                    <td class="num"><?= e(R::duration($r['frt'])) ?></td><td class="num"><?= e(R::duration($r['res'])) ?></td>
                    <td class="num"><?= $pct($r['sla_pct']) ?></td>
                    <td class="num"><?= $r['csat_avg'] !== null ? e(number_el($r['csat_avg'], 2)) . ' <small class="muted">(' . $num($r['csat_n']) . ')</small>' : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$departments['rows']): ?>
                <tr><td colspan="8" class="muted">Δεν υπάρχουν tickets για τα φίλτρα.</td></tr>
            <?php endif; ?>
            </tbody>
            <?php if ($departments['rows']): $t = $departments['total']; ?>
                <tfoot><tr>
                    <th scope="row">Σύνολο</th>
                    <td class="num"><?= $num($t['open_now']) ?></td><td class="num"><?= $num($t['created']) ?></td><td class="num"><?= $num($t['resolved']) ?></td>
                    <td class="num"><?= e(R::duration($t['frt'])) ?></td><td class="num"><?= e(R::duration($t['res'])) ?></td><td class="num"><?= $pct($t['sla_pct']) ?></td>
                    <td class="num"><?= $t['csat_avg'] !== null ? e(number_el($t['csat_avg'], 2)) . ' <small class="muted">(' . $num($t['csat_n']) . ')</small>' : '—' ?></td>
                </tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- SLA -->
<div class="grid grid-2 tkr-grid mt">
    <div class="card">
        <div class="card-header"><div><h3>Τήρηση SLA ανά προτεραιότητα</h3><p class="muted small">Tickets του διαστήματος με πολιτική SLA</p></div></div>
        <div class="table-wrap">
            <table class="table tkr-table">
                <thead><tr><th scope="col">Προτεραιότητα</th><th scope="col" class="num">Tickets</th><th scope="col" class="num">Παραβιάσεις</th><th scope="col">Τήρηση</th><th scope="col" class="num">1η απάντηση εντός</th></tr></thead>
                <tbody>
                <?php foreach ($sla as $r): ?>
                    <tr>
                        <th scope="row"><?= e($r['name']) ?></th>
                        <td class="num"><?= $num($r['total']) ?></td>
                        <td class="num"><?= $num($r['breached']) ?></td>
                        <td><span class="tkr-meter" role="img" aria-label="<?= e($pct($r['pct'])) ?>"><i style="width:<?= (float) ($r['pct'] ?? 0) ?>%"></i></span> <span class="tkr-meter-v"><?= $pct($r['pct']) ?></span></td>
                        <td class="num"><?= $pct($r['fr_pct']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$sla): ?>
                    <tr><td colspan="5" class="muted">Κανένα ticket του διαστήματος δεν είχε πολιτική SLA.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><div><h3>Πρόσφατες παραβιάσεις SLA</h3><p class="muted small">Tickets του διαστήματος</p></div>
            <?php if ($breaches): ?><a class="btn btn-ghost btn-sm" href="<?= e($listUrl(['queue' => 'overdue'])) ?>">Εκπρόθεσμα <?= icon('chevron', 14) ?></a><?php endif; ?></div>
        <?php if ($breaches): ?>
            <ul class="tkr-list">
                <?php foreach ($breaches as $b): ?>
                    <li>
                        <a href="<?= url('/tickets/' . (int) $b['id']) ?>"><strong><?= e($b['number']) ?></strong> <?= e($b['subject']) ?></a>
                        <small class="muted"><?= e(Lists::name('priorities', $b['priority_id'], '')) ?><?= $b['assignee_name'] ? ' · ' . e($b['assignee_name']) : ' · χωρίς υπεύθυνο' ?> · <?= e(time_ago($b['created_at'])) ?><?= in_array($b['status_category'], ['solved', 'closed'], true) ? ' · επιλύθηκε' : '' ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="card-body"><div class="empty small"><?= icon('check', 24) ?><p class="muted">Καμία παραβίαση στο διάστημα.</p></div></div>
        <?php endif; ?>
    </div>
</div>

<!-- CSAT και ηλικία -->
<?php
$csatItems = [];
foreach ([5, 4, 3, 2, 1] as $s) {
    $csatItems[] = ['label' => str_repeat('★', $s) . ' (' . $s . ')', 'value' => $csat['dist'][$s]];
}
$csatComments = '';
if ($csat['comments']) {
    $csatComments = '<h4 class="tkr-sub">Σχόλια πελατών</h4><ul class="tkr-list tkr-comments">';
    foreach ($csat['comments'] as $c) {
        $csatComments .= '<li><span class="tkr-score" aria-label="Βαθμός ' . (int) $c['score'] . ' από 5">' . (int) $c['score'] . '/5</span><div><p>' . e(mb_strimwidth((string) $c['comment'], 0, 220, '…')) . '</p><small class="muted"><a href="' . e(url('/tickets/' . (int) $c['ticket_id'])) . '">' . e($c['number']) . '</a> · ' . e(time_ago($c['answered_at'])) . '</small></div></li>';
    }
    $csatComments .= '</ul>';
}
?>
<div class="grid grid-2 tkr-grid mt">
    <?= $chartCard(
        'Βαθμολογίες CSAT', $cur['csat_n'] ? $num($cur['csat_n']) . ' απαντήσεις · Μ.Ο. ' . number_el((float) $cur['csat_avg'], 2) . '/5' : 'Καμία απάντηση στο διάστημα',
        $hbar(array_map(static fn ($r) => $r + ['sub' => null], $csatItems), 'var(--tkr-csat)'),
        ['Βαθμός', 'Απαντήσεις', 'Μερίδιο'], $share($csatItems), [], '', $csatComments
    ) ?>
    <?= $chartCard(
        'Ηλικία ανοιχτών tickets', $num($now['open_now'] ?? 0) . ' ανοιχτά τώρα (από τη δημιουργία)',
        $hbar($aging, 'var(--tkr-open)'), ['Ηλικία', 'Tickets', 'Μερίδιο'], $share($aging)
    ) ?>
</div>

<!-- Ώρες αιχμής -->
<div class="card mt">
    <div class="card-header">
        <div>
            <h3 id="tkr-heat-title">Πότε έρχονται τα tickets</h3>
            <p class="muted small">Νέα tickets ανά ημέρα και ώρα · <?= $num($heatTotal) ?> στο διάστημα · πιο σκούρο = περισσότερα</p>
        </div>
        <div class="tkr-heat-legend" aria-hidden="true"><span>0</span><?php for ($i = 1; $i <= 5; $i++): ?><i class="tkr-h<?= $i ?>"></i><?php endfor; ?><span><?= $num($maxHeat) ?></span></div>
    </div>
    <div class="table-wrap">
        <table class="tkr-heat" aria-labelledby="tkr-heat-title" data-no-cards>
            <thead><tr><th scope="col"><span class="tkr-sr">Ημέρα</span></th><?php for ($h = 0; $h < 24; $h++): ?><th scope="col"><?= $h % 3 === 0 ? sprintf('%02d', $h) : '<span class="tkr-sr">' . sprintf('%02d', $h) . '</span>' ?></th><?php endfor; ?><th scope="col" class="num">Σύνολο</th></tr></thead>
            <tbody>
            <?php foreach ($heatmap as $d => $hours): ?>
                <tr>
                    <th scope="row"><?= e(R::WEEKDAYS[$d]) ?></th>
                    <?php foreach ($hours as $h => $n): $lvl = $n ? max(1, (int) ceil(5 * $n / $maxHeat)) : 0; ?>
                        <td class="tkr-h<?= $lvl ?>" title="<?= e(R::WEEKDAYS[$d] . ' ' . sprintf('%02d:00–%02d:59', $h, $h) . ': ' . $n . ' tickets') ?>"><span><?= $n ?: '' ?></span></td>
                    <?php endforeach; ?>
                    <td class="num"><?= $num(array_sum($hours)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<p class="muted small mt tkr-foot"><?= icon('info', 13) ?> Μετρούν μόνο τα tickets που βλέπετε, χωρίς διαγραμμένα και συγχωνευμένα. Οι χρόνοι είναι ημερολογιακοί (όχι εργάσιμες ώρες). Νέα = δημιουργία στο διάστημα· επιλυμένα = επίλυση στο διάστημα· SLA = tickets του διαστήματος με πολιτική· CSAT = απαντήσεις ερευνών στο διάστημα.</p>
