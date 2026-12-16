<?php
/**
 * Λίστα υποκαταστημάτων. Στήλες, φίλτρα και προεπιλογές από τις ρυθμίσεις ευρετηρίων («Υποκαταστήματα»):
 * ειδικές στήλες + όλα τα πεδία υποκαταστήματος και πελάτη (και δικά σας πεδία, και μελλοντικά).
 *
 * @var array $page, $lv, $lvMeta, $companies, $cfList, $cfBranch, $cfCompany, $cities
 * @var string $status
 */
use App\Crm\CustomFields;
use App\Crm\FieldCatalog;
use App\Crm\ListViews;

$f = static fn (string $k) => ListViews::showFilter($lv, $k);
$dash = '<span class="muted">—</span>';
$perPage = (int) ($page['perPage'] ?? 25);
$m2 = static fn ($v) => (float) $v > 0 ? e(number_el($v)) . ' <small>m²</small>' : '<span class="muted">—</span>';

// key => [ετικέτα, ταξινόμηση, κλάση, ομάδα, κελί(branch)]
$cols = [
    'company'  => ['Πελάτης', 'company', '', 'Βασικά', static fn ($b) => '<a href="' . url("/crm/companies/{$b['company_id']}") . '">' . e($b['company_name']) . '</a>'],
    'location' => ['Διεύθυνση', 'city', 'small', 'Βασικά', static fn ($b) => e(trim(implode(', ', array_filter([$b['address'], $b['city']]))) ?: '—')],
    'contact'  => ['Υπεύθυνος', null, 'small', 'Βασικά', static fn ($b) => $b['contact_name'] ? '<a href="' . url("/crm/contacts/{$b['contact_id']}") . '">' . e($b['contact_name']) . '</a>' : $dash],
    'spaces'   => ['Χώροι', 'spaces', 'text-right tabular', 'Εγκαταστάσεις', static fn ($b) => (int) $b['spaces'] ?: $dash],
    'area'     => ['Εμβαδόν', 'area', 'text-right tabular', 'Εγκαταστάσεις', static fn ($b) => $m2($b['area'])],
    'capacity' => ['Άτομα', 'capacity', 'text-right tabular', 'Εγκαταστάσεις', static fn ($b) => (int) $b['capacity'] ?: $dash],
    'density'  => ['m²/άτομο', null, 'text-right tabular', 'Εγκαταστάσεις', static fn ($b) => (float) $b['area'] > 0 && (int) $b['capacity'] > 0 ? e(number_el((float) $b['area'] / (int) $b['capacity'])) : $dash],
    'status'   => ['Κατάσταση', null, '', 'Εγκαταστάσεις', static fn ($b) => '<span class="branch-status ' . ($b['active'] ? 'on' : 'off') . '">' . ($b['active'] ? 'Ενεργό' : 'Ανενεργό') . '</span>'],
];
foreach ($cfList as $cf) {
    $cols['cf_' . $cf['field_key']] = [$cf['label'], null, '', 'Δικά σας πεδία',
        static fn ($b) => CustomFields::display($cf, $cfBranch[(int) $b['id']][$cf['field_key']] ?? null)];
}
foreach (array_keys(ListViews::definition('branches')['layouts']['list']['columns']) as $ck) {
    $fd = str_contains($ck, '.') ? FieldCatalog::get($ck) : null;
    if (!$fd) {
        continue;
    }
    $cls = in_array($fd['type'], ['number', 'money'], true) ? 'text-right tabular' : '';
    if ($fd['level'] === 'br') {
        $cols[$ck] = [$fd['label'], $fd['cf'] ? null : $ck, $cls, 'Υποκατάστημα', static fn ($b) => FieldCatalog::display($fd, $b, $cfBranch[(int) $b['id']] ?? [])];
    } else {
        $cols[$ck] = ['Πελάτης · ' . $fd['label'], $fd['cf'] ? null : $ck, $cls, 'Πελάτης',
            static fn ($b) => FieldCatalog::display($fd, $companies[(int) $b['company_id']] ?? [], $cfCompany[(int) $b['company_id']] ?? [])];
    }
}

$visible = array_values(array_filter($lv['columns']['list'] ?? [], static fn ($k) => isset($cols[$k])));
$order = array_values(array_unique([...$visible, ...array_keys($cols)]));
$groups = [];
foreach ($cols as $k => $c) {
    $groups[$c[3]][$k] = $c[0];
}
$locked = !empty($lv['lock']['columns']);
$filtersActive = array_filter(array_intersect_key($_GET, array_flip(['q', 'city'])), static fn ($v) => $v !== '') + FieldCatalog::query();
?>
<div class="page-header">
    <div>
        <h1>Υποκαταστήματα</h1>
        <p class="subtitle">Όλες οι εγκαταστάσεις των πελατών σας<?= $company ? ' · <strong>' . e($company['name']) . '</strong>' : '' ?> · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e(App\Crm\Scope::label()) ?></span></p>
    </div>
    <div class="actions">
        <?php if (can('crm.customize')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= url('/crm/list-views', ['entity' => 'branches']) ?>" title="Ρυθμίσεις ευρετηρίου" aria-label="Ρυθμίσεις ευρετηρίου"><?= icon('settings', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <?= partial('crm/saved_views/_bar', ['entity' => 'branches']) ?>
    <form class="toolbar" method="get" action="<?= url('/crm/branches') ?>">
        <?php if ($f('q')): ?>
            <div class="search-box"><?= icon('search', 16) ?><input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Υποκατάστημα, κωδικός, διεύθυνση, πελάτης…" data-autosubmit-delay></div>
        <?php endif; ?>
        <?php if ($f('city') && $cities): ?>
            <select class="input" name="city" data-autosubmit>
                <option value="">Όλες οι πόλεις</option>
                <?php foreach ($cities as $c): ?><option value="<?= e($c['city']) ?>" <?= ($_GET['city'] ?? '') === $c['city'] ? 'selected' : '' ?>><?= e($c['city']) ?> (<?= (int) $c['c'] ?>)</option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($f('status')): ?>
            <select class="input" name="status" data-autosubmit>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Ενεργά</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Ανενεργά</option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Όλα</option>
            </select>
        <?php endif; ?>
        <?php if ($f('per_page')): ?>
            <select class="input input-narrow" name="per_page" data-autosubmit title="Εγγραφές ανά σελίδα">
                <?php foreach (ListViews::PER_PAGE as $n): ?><option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?> / σελ.</option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($company): ?><input type="hidden" name="company" value="<?= (int) $company['id'] ?>"><a class="btn btn-ghost btn-sm" href="<?= url('/crm/branches') ?>"><?= icon('x', 14) ?> <?= e($company['name']) ?></a><?php endif; ?>
        <?php foreach (['sort', 'dir'] as $hk): ?>
            <?php if (!empty($_GET[$hk])): ?><input type="hidden" name="<?= $hk ?>" value="<?= e($_GET[$hk]) ?>"><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/branches', $company ? ['company' => $company['id']] : []) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
        <?= partial('crm/list_views/_field_filters', ['entity' => 'branches', 'lv' => $lv]) ?>
    </form>

    <div class="adv-tools">
        <div class="adv-tools-info"><strong><?= number_el($page['total']) ?></strong> υποκαταστήματα</div>
        <div class="adv-tools-actions"><?= partial('crm/companies/_cols_menu', ['groups' => $groups, 'locked' => $locked, 'src' => $lvMeta['source']['columns.list'] ?? 'default', 'entity' => 'branches']) ?></div>
    </div>

    <div class="table-wrap" data-adv-grid data-layout="list"
         data-config-cols="<?= e(implode(',', $visible)) ?>"
         data-order="<?= e(implode(',', $order)) ?>"
         data-save-url="<?= e(url('/crm/list-views/branches/mine')) ?>"
         <?= $locked ? 'data-locked' : '' ?>>
        <table class="table">
            <thead>
            <tr>
                <th><?= sort_link('name', 'Υποκατάστημα') ?></th>
                <?php foreach ($order as $k): $c = $cols[$k]; ?>
                    <th data-col="<?= e($k) ?>" class="<?= str_contains($c[2], 'text-right') ? 'text-right' : '' ?>"><?= $c[1] ? sort_link($c[1], $c[0]) : e($c[0]) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($page['items'] as $b): ?>
                <tr class="<?= $b['active'] ? '' : 'is-muted' ?>">
                    <td>
                        <div class="br-name-cell">
                            <?php if (!empty($lv['defaults']['avatar'])): ?><span class="tt-icon<?= $b['is_headquarters'] ? ' is-hq' : '' ?>"><?= icon($b['is_headquarters'] ? 'star' : 'building', 14) ?></span><?php endif; ?>
                            <div class="br-name-text">
                                <a href="<?= url("/crm/branches/{$b['id']}") ?>"><strong><?= e($b['name']) ?></strong></a>
                                <?= $b['is_headquarters'] ? ' <span class="badge badge-warning">Κεντρικό</span>' : '' ?>
                                <?= App\Crm\ListViews::sublineHtml((array) ($lv['defaults']['sub_br'] ?? []), $b, $cfBranch[(int) $b['id']] ?? []) ?>
                            </div>
                        </div>
                    </td>
                    <?php foreach ($order as $k): ?>
                        <td data-col="<?= e($k) ?>" class="<?= e($cols[$k][2]) ?>"><?= $cols[$k][4]($b) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$page['items']): ?>
                <tr><td colspan="<?= 1 + count($order) ?>"><div class="empty"><?= icon('building', 32) ?><p class="muted"><?= $filtersActive ? 'Δεν βρέθηκαν υποκαταστήματα με αυτά τα φίλτρα.' : 'Δεν βρέθηκαν υποκαταστήματα. Προσθέστε από τη σελίδα κάθε πελάτη.' ?></p></div></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination($page) ?>
</div>
