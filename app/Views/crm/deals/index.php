<?php
use App\Crm\ListViews;

$f = static fn (string $k) => ListViews::showFilter($lv, $k);
$status = $f('status') ? (string) ($_GET['status'] ?? '') : '';
$filtersActive = array_filter(array_intersect_key($_GET, array_flip(['q', 'owner', 'pipeline', 'stage', 'close_from', 'close_to'])), static fn ($v) => $v !== '');
$perPage = (int) ($page['perPage'] ?? 25);
$today = date('Y-m-d');
$statusTabs = ['' => ['Όλες', null], 'open' => ['Ανοιχτές', '#6366f1'], 'won' => ['Κερδισμένες', '#10b981'], 'lost' => ['Χαμένες', '#ef4444']];
$pipelineNames = array_column($pipelines, 'name', 'id');
?>
<div class="page-header">
    <div>
        <h1>Ευκαιρίες</h1>
        <p class="subtitle">Όλες οι ευκαιρίες σε λίστα · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span></p>
    </div>
    <div class="actions">
        <div class="view-switch" role="tablist" aria-label="Προβολή">
            <a href="<?= e(url('/crm/deals', ['pipeline' => $_GET['pipeline'] ?? null, 'owner' => $_GET['owner'] ?? null, 'q' => $_GET['q'] ?? null])) ?>"><?= icon('columns', 15) ?> Πίνακας</a>
            <a class="active" href="<?= e(url('/crm/deals/list')) ?>" aria-current="page"><?= icon('list', 15) ?> Λίστα</a>
        </div>
        <?php if (can('crm.customize')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= url('/crm/list-views', ['entity' => 'deals']) ?>" title="Ρυθμίσεις ευρετηρίου" aria-label="Ρυθμίσεις ευρετηρίου"><?= icon('settings', 16) ?></a>
        <?php endif; ?>
        <?php if (can('crm.deals.export')): ?>
            <a class="btn btn-ghost" href="<?= e(url('/crm/deals/export', $_GET)) ?>"><?= icon('download', 16) ?> Εξαγωγή</a>
        <?php endif; ?>
        <?php if (can('crm.deals.create')): ?>
            <a class="btn btn-primary" href="<?= url('/crm/deals/create') ?>"><?= icon('plus', 16) ?> Νέα ευκαιρία</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($f('status')): ?>
<div class="segmented">
    <?php foreach ($statusTabs as $key => [$label, $color]): ?>
        <a class="<?= $status === $key ? 'active' : '' ?>" href="<?= e(url('/crm/deals/list', array_merge($_GET, ['status' => $key ?: null, 'page' => null]))) ?>">
            <?php if ($color): ?><span class="dot-c" style="--c:<?= e($color) ?>"></span><?php endif; ?><?= e($label) ?>
            <span class="count"><?= (int) $counts[$key]['n'] ?></span>
            <span class="seg-sum"><?= e(money_short($counts[$key]['v'])) ?></span>
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/crm/deals/list') ?>">
        <?php if ($f('status')): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <?php if ($f('q')): ?>
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Τίτλος, πελάτης, επαφή…" data-autosubmit-delay>
        </div>
        <?php endif; ?>
        <?php if (count($pipelines) > 1 && $f('pipeline')): ?>
            <select class="input" name="pipeline" data-autosubmit>
                <option value="">Όλα τα pipelines</option>
                <?php foreach ($pipelines as $pl): ?>
                    <option value="<?= (int) $pl['id'] ?>" <?= (string) ($_GET['pipeline'] ?? '') === (string) $pl['id'] ? 'selected' : '' ?>><?= e($pl['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($f('stage')): ?>
        <select class="input" name="stage" data-autosubmit>
            <option value="">Όλα τα στάδια</option>
            <?php $group = null; foreach ($stages as $st):
                if (!empty($_GET['pipeline']) && (string) $_GET['pipeline'] !== (string) $st['pipeline_id']) {
                    continue;
                }
                if (count($pipelines) > 1 && $group !== $st['pipeline_id']):
                    echo $group !== null ? '</optgroup>' : '';
                    $group = $st['pipeline_id']; ?>
                    <optgroup label="<?= e($pipelineNames[$st['pipeline_id']] ?? '') ?>">
                <?php endif; ?>
                <option value="<?= (int) $st['id'] ?>" <?= (string) ($_GET['stage'] ?? '') === (string) $st['id'] ? 'selected' : '' ?>><?= e($st['name']) ?></option>
            <?php endforeach; ?>
            <?= $group !== null ? '</optgroup>' : '' ?>
        </select>
        <?php endif; ?>
        <?php if ($f('owner')): ?>
        <select class="input" name="owner" data-autosubmit>
            <option value="">Όλοι οι υπεύθυνοι</option>
            <option value="me" <?= ($_GET['owner'] ?? '') === 'me' ? 'selected' : '' ?>>Δικές μου</option>
            <option value="none" <?= ($_GET['owner'] ?? '') === 'none' ? 'selected' : '' ?>>Χωρίς υπεύθυνο</option>
            <?php foreach (tenant_members() as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= (string) ($_GET['owner'] ?? '') === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?php if ($f('close')): ?>
        <label class="field-inline date-range" title="Αναμενόμενο κλείσιμο">
            <?= icon('calendar', 14) ?>
            <input class="input input-sm" type="date" name="close_from" value="<?= e($_GET['close_from'] ?? '') ?>" aria-label="Κλείσιμο από" data-autosubmit>
            <span class="muted">–</span>
            <input class="input input-sm" type="date" name="close_to" value="<?= e($_GET['close_to'] ?? '') ?>" aria-label="Κλείσιμο έως" data-autosubmit>
        </label>
        <?php endif; ?>
        <?php if ($f('per_page')): ?>
        <select class="input input-narrow" name="per_page" data-autosubmit title="Εγγραφές ανά σελίδα">
            <?php foreach (ListViews::PER_PAGE as $n): ?><option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?> / σελ.</option><?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?php foreach (['sort', 'dir'] as $keep): ?>
            <?php if (!empty($_GET[$keep])): ?><input type="hidden" name="<?= $keep ?>" value="<?= e($_GET[$keep]) ?>"><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/deals/list', ['status' => $status]) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <?php
    // Στήλες από τις ρυθμίσεις ευρετηρίων: key => [κεφαλίδα, κελί(row), κλάση]
    $cfByKey = [];
    foreach ($cfList as $cf) {
        $cfByKey['cf_' . $cf['field_key']] = $cf;
    }
    $dash = '<span class="muted">—</span>';
    $listCols = [
        'stage'       => [sort_link('stage', 'Στάδιο'), static fn ($d) => $d['status'] === 'won' ? '<span class="badge badge-success">' . icon('check', 11) . ' Κερδισμένη</span>'
            : ($d['status'] === 'lost' ? '<span class="badge badge-danger">Χαμένη</span>' : color_badge($d['stage_name'], $d['stage_color'])), ''],
        'amount'      => [sort_link('amount', 'Ποσό'), static fn ($d) => '<strong class="money">' . e(money($d['amount'], $d['currency'])) . '</strong>', 'text-right nowrap'],
        'probability' => ['Πιθ.', static fn ($d) => (int) $d['effective_probability'] . '%', 'text-right muted'],
        'weighted'    => ['Σταθμισμένη', static fn ($d) => $d['status'] === 'open' ? e(money((float) $d['amount'] * (int) $d['effective_probability'] / 100, $d['currency'])) : $dash, 'text-right nowrap money'],
        'close'       => [sort_link('expected_close', 'Αναμ. κλείσιμο'), static fn ($d) => '<span class="' . ($d['status'] === 'open' && $d['expected_close'] && $d['expected_close'] < $today ? 'text-danger' : 'muted') . '">' . e(format_date($d['expected_close'], 'd/m/Y')) . '</span>', 'nowrap'],
        'company'     => [sort_link('company', 'Πελάτης'), static fn ($d) => $d['company_name'] ? '<a href="' . url("/crm/companies/{$d['company_id']}") . '">' . e($d['company_name']) . '</a>' : $dash, ''],
        'contact'     => ['Επαφή', static fn ($d) => $d['contact_name'] ? '<a href="' . url("/crm/contacts/{$d['contact_id']}") . '">' . e($d['contact_name']) . '</a>' : $dash, ''],
        'pipeline'    => ['Pipeline', static fn ($d) => e($d['pipeline_name']), 'muted'],
        'priority'    => ['Προτεραιότητα', static fn ($d) => priority_badge($d['priority']) ?: $dash, ''],
        'owner'       => [sort_link('owner', 'Υπεύθυνος'), static fn ($d) => owner_chip($d), ''],
        'created'     => [sort_link('created_at', 'Δημιουργία'), static fn ($d) => '<span title="' . e(format_date($d['created_at'])) . '">' . e(format_date($d['created_at'], 'd/m/Y')) . '</span>', 'muted'],
        'closed'      => [sort_link('closed_at', 'Κλείσιμο'), static fn ($d) => $d['closed_at'] ? e(format_date($d['closed_at'], 'd/m/Y')) : $dash, 'muted nowrap'],
    ];
    $visible = array_values(array_filter($lv['columns']['list'] ?? [], static fn ($k) => isset($listCols[$k]) || isset($cfByKey[$k])));
    ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= sort_link('title', 'Ευκαιρία') ?></th>
                <?php foreach ($visible as $k): ?>
                    <th class="<?= e($listCols[$k][2] ?? '') ?>"><?= isset($listCols[$k]) ? $listCols[$k][0] : e($cfByKey[$k]['label']) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($page['items'] as $d): $did = (int) $d['id']; $overdue = $d['status'] === 'open' && $d['expected_close'] && $d['expected_close'] < $today; ?>
                <tr>
                    <td>
                        <a href="<?= url("/crm/deals/{$did}") ?>"><strong><?= e($d['title']) ?></strong></a>
                        <?= in_array('priority', $visible, true) ? '' : priority_badge($d['priority']) ?>
                        <?php if ($d['rotting']): ?><span class="rot-badge" title="Χωρίς αλλαγή σταδίου για <?= (int) $d['rotting'] ?> ημέρες"><?= icon('clock', 11) ?> <?= (int) $d['rotting'] ?> ημ.</span><?php endif; ?>
                        <div class="deal-row-sub">
                            <?php if ($d['company_name'] && !in_array('company', $visible, true)): ?><a href="<?= url("/crm/companies/{$d['company_id']}") ?>"><?= icon('building', 12) ?> <?= e($d['company_name']) ?></a><?php endif; ?>
                            <?php if ($d['contact_name'] && !in_array('contact', $visible, true)): ?><a href="<?= url("/crm/contacts/{$d['contact_id']}") ?>"><?= icon('user', 12) ?> <?= e($d['contact_name']) ?></a><?php endif; ?>
                            <?php if (count($pipelines) > 1 && !in_array('pipeline', $visible, true)): ?><span class="muted"><?= icon('columns', 12) ?> <?= e($d['pipeline_name']) ?></span><?php endif; ?>
                        </div>
                        <?= App\Crm\Tags::chips($tags[$did] ?? []) ?>
                    </td>
                    <?php foreach ($visible as $k): ?>
                        <?php if (isset($listCols[$k])): ?>
                            <td class="<?= e($listCols[$k][2]) ?>"><?= $listCols[$k][1]($d) ?></td>
                        <?php else: ?>
                            <td><?= App\Crm\CustomFields::display($cfByKey[$k], $cfValues[$did][$cfByKey[$k]['field_key']] ?? null) ?></td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$page['items']): ?>
                <tr><td colspan="<?= 1 + count($visible) ?>">
                    <div class="empty">
                        <?= icon('target', 32) ?>
                        <h3>Δεν βρέθηκαν ευκαιρίες</h3>
                        <p class="muted"><?= $filtersActive || $status !== '' ? 'Δοκιμάστε άλλα φίλτρα.' : 'Δημιουργήστε την πρώτη σας ευκαιρία πώλησης.' ?></p>
                        <?php if (!$filtersActive && can('crm.deals.create')): ?><a class="btn btn-primary" href="<?= url('/crm/deals/create') ?>"><?= icon('plus', 16) ?> Νέα ευκαιρία</a><?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination($page) ?>
</div>
