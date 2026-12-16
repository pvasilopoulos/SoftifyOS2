<?php
/**
 * Advanced view πελατών: πυκνό data grid με μετρικές ανά πελάτη, ταξινόμηση σε κάθε μετρική και γραμμή
 * συνόλων για όλο το φιλτραρισμένο σύνολο. Στήλες & σειρά από τις ρυθμίσεις ευρετηρίων (layout «advanced»).
 *
 * @var array $page, $totals, $tags, $cfList, $cfValues, $lv, $lvMeta
 */
use App\Crm\ListViews;

$items = $page['items'];
$t = $totals;
$dash = '<span class="muted">—</span>';
$maxWon = max(1.0, ...array_map(static fn ($r) => (float) $r['m_won_v'], $items ?: [['m_won_v' => 0]]));
$maxArea = max(1.0, ...array_map(static fn ($r) => (float) $r['m_area'], $items ?: [['m_area' => 0]]));
$money = static fn ($v) => e(money_short($v ?? 0));

// key => [ετικέτα, ταξινόμηση, ομάδα, κλάση, κελί(row), σύνολο]
$cols = [
    'industry' => ['Κλάδος', 'industry', 'Βασικά', '', static fn ($co) => $co['industry_id'] ? App\Crm\Lists::badge($co['industry_id']) : $dash, ''],
    'city'     => ['Πόλη', 'city', 'Βασικά', '', static fn ($co) => $co['city'] ? e($co['city']) : $dash, ''],
    'owner'    => ['Υπεύθυνος', 'owner', 'Βασικά', '', static fn ($co) => owner_chip($co), ''],
    'branches' => ['Υποκ/τα', 'branches', 'Εγκαταστάσεις', 'text-right tabular', static function ($co) use ($dash) {
        if (!(int) $co['m_branches']) {
            return $dash;
        }
        $h = '<a href="' . url("/crm/companies/{$co['id']}") . '#branches"><strong>' . (int) $co['m_branches'] . '</strong></a>';
        return $h . ((int) $co['m_branches_active'] < (int) $co['m_branches'] ? '<small class="muted"> · ' . (int) $co['m_branches_active'] . ' ενεργά</small>' : '');
    }, number_el((int) $t['m_branches'])],
    'spaces'   => ['Χώροι', 'spaces', 'Εγκαταστάσεις', 'text-right tabular', static fn ($co) => (int) $co['m_spaces'] ?: $dash, number_el((int) $t['m_spaces'])],
    'area'     => ['Εμβαδόν', 'area', 'Εγκαταστάσεις', 'text-right tabular', static fn ($co) => (float) $co['m_area'] > 0
        ? '<span class="adv-val">' . e(number_el($co['m_area'])) . ' <small>m²</small></span><span class="adv-bar" aria-hidden="true"><i style="width:' . round((float) $co['m_area'] / $maxArea * 100, 1) . '%"></i></span>'
        : $dash, e(number_el($t['m_area'] ?? 0)) . ' <small>m²</small>'],
    'capacity' => ['Άτομα', 'capacity', 'Εγκαταστάσεις', 'text-right tabular', static fn ($co) => (int) $co['m_capacity'] ?: $dash, number_el((int) $t['m_capacity'])],
    'contacts' => ['Επαφές', 'contacts', 'Πωλήσεις', 'text-right tabular', static fn ($co) => (int) $co['m_contacts'] ? '<span class="count">' . (int) $co['m_contacts'] . '</span>' : $dash, number_el((int) $t['m_contacts'])],
    'open'     => ['Ανοιχτές ευκαιρίες', 'open', 'Πωλήσεις', 'text-right tabular nowrap', static fn ($co) => (int) $co['m_open_n']
        ? '<strong>' . $money($co['m_open_v']) . '</strong> <small class="muted">· ' . (int) $co['m_open_n'] . '</small>' : $dash,
        $money($t['m_open_v']) . ' <small class="muted">· ' . (int) $t['m_open_n'] . '</small>'],
    'weighted' => ['Σταθμισμένη', 'weighted', 'Πωλήσεις', 'text-right tabular', static fn ($co) => (float) $co['m_weighted'] > 0 ? $money($co['m_weighted']) : $dash, $money($t['m_weighted'])],
    'won'      => ['Κερδισμένα', 'won', 'Πωλήσεις', 'text-right tabular', static fn ($co) => (float) $co['m_won_v'] > 0
        ? '<span class="adv-val">' . $money($co['m_won_v']) . ' <small class="muted">· ' . (int) $co['m_won_n'] . '</small></span><span class="adv-bar is-won" aria-hidden="true"><i style="width:' . round((float) $co['m_won_v'] / $maxWon * 100, 1) . '%"></i></span>'
        : $dash, $money($t['m_won_v']) . ' <small class="muted">· ' . (int) $t['m_won_n'] . '</small>'],
    'winrate'  => ['Win rate', 'winrate', 'Πωλήσεις', 'text-right tabular', static function ($co) use ($dash) {
        $decided = (int) $co['m_won_n'] + (int) $co['m_lost_n'];
        return $co['m_winrate'] !== null
            ? '<span title="' . (int) $co['m_won_n'] . ' κερδισμένες από ' . $decided . ' κλεισμένες">' . e(number_el((float) $co['m_winrate'] * 100)) . '%</span>' : $dash;
    }, ((int) $t['m_won_n'] + (int) $t['m_lost_n']) ? e(number_el($t['m_won_n'] / ($t['m_won_n'] + $t['m_lost_n']) * 100)) . '%' : '—'],
    'invoiced' => ['Τιμολογημένα', 'invoiced', 'Τιμολόγηση', 'text-right tabular', static fn ($co) => (float) $co['m_invoiced'] > 0 ? $money($co['m_invoiced']) : $dash, $money($t['m_invoiced'])],
    'due'      => ['Ανεξόφλητα', 'due', 'Τιμολόγηση', 'text-right tabular nowrap', static fn ($co) => (float) $co['m_due'] > 0.004
        ? '<strong>' . $money($co['m_due']) . '</strong>' . ((int) $co['m_overdue_n'] ? '<span class="adv-flag is-danger" title="Εκπρόθεσμα τιμολόγια">' . icon('alert', 11) . ' ' . (int) $co['m_overdue_n'] . ' εκπρόθ.</span>' : '')
        : $dash, $money($t['m_due']) . ((int) $t['m_overdue_n'] ? ' <span class="adv-flag is-danger">' . icon('alert', 11) . ' ' . (int) $t['m_overdue_n'] . '</span>' : '')],
    'last'     => ['Τελ. δραστηριότητα', 'last', 'Δραστηριότητα', 'nowrap', static fn ($co) => $co['m_last_done']
        ? '<span title="' . e(format_date($co['m_last_done'])) . '">' . e(time_ago($co['m_last_done'])) . '</span>' : '<span class="muted">Ποτέ</span>', ''],
    'next'     => ['Επόμενη', 'next', 'Δραστηριότητα', 'nowrap', static fn ($co) => ($co['m_next_due'] ? e(format_date($co['m_next_due'], 'd/m/Y')) : $dash)
        . ((int) $co['m_late'] ? '<span class="adv-flag is-warning" title="Εκπρόθεσμες δραστηριότητες">' . icon('clock', 11) . ' ' . (int) $co['m_late'] . '</span>' : ''), ''],
    'employees' => ['Εργαζόμενοι', 'employees', 'Εταιρικά', 'text-right tabular', static fn ($co) => $co['employees'] !== null ? e(number_el($co['employees'])) : $dash,
        $t['employees'] !== null ? e(number_el($t['employees'])) : '—'],
    'revenue'  => ['Ετήσιος τζίρος', 'revenue', 'Εταιρικά', 'text-right tabular', static fn ($co) => $co['annual_revenue'] !== null ? $money($co['annual_revenue']) : $dash,
        $t['annual_revenue'] !== null ? $money($t['annual_revenue']) : '—'],
    'created'  => ['Δημιουργία', 'created_at', 'Εταιρικά', 'muted nowrap', static fn ($co) => e(format_date($co['created_at'], 'd/m/Y')), ''],
];
// Όλα τα υπόλοιπα στοιχεία του πελάτη (κατάλογος πεδίων)
foreach (array_keys(ListViews::definition('companies')['layouts']['advanced']['columns']) as $ck) {
    $fd = str_contains($ck, '.') ? App\Crm\FieldCatalog::get($ck) : null;
    if (!$fd) {
        continue;
    }
    $num = in_array($fd['type'], ['number', 'money'], true);
    $cols[$ck] = [$fd['label'], $fd['cf'] ? null : $ck, 'Στοιχεία πελάτη', $num ? 'text-right tabular' : '',
        static fn ($co) => App\Crm\FieldCatalog::display($fd, $co, $cfValues[(int) $co['id']] ?? []), ''];
}
foreach ($cfList as $cf) {
    $cols['cf_' . $cf['field_key']] = [$cf['label'], null, 'Δικά σας πεδία', '', static fn ($co) => App\Crm\CustomFields::display($cf, $cfValues[(int) $co['id']][$cf['field_key']] ?? null), ''];
}

// Σειρά: πρώτα οι ορατές με τη σειρά των ρυθμίσεων, μετά οι υπόλοιπες (κρυφές)
$visible = array_values(array_filter($lv['columns']['advanced'] ?? [], static fn ($k) => isset($cols[$k])));
$order = array_values(array_unique([...$visible, ...array_keys($cols)]));
$groups = [];
foreach ($cols as $k => $c) {
    $groups[$c[2]][$k] = $c[0];
}
$locked = !empty($lv['lock']['columns']);
$src = $lvMeta['source']['columns.advanced'] ?? 'default';
?>
<div class="adv-tools">
    <div class="adv-tools-info">
        <strong><?= number_el($page['total']) ?></strong> πελάτες ·
        <?= number_el((int) $t['m_branches']) ?> υποκαταστήματα · <?= number_el((int) $t['m_spaces']) ?> χώροι ·
        ανοιχτό pipeline <strong><?= e(money_short($t['m_open_v'] ?? 0)) ?></strong>
    </div>
    <div class="adv-tools-actions">
        <button type="button" class="btn btn-ghost btn-sm" data-adv-density aria-pressed="false" title="Συμπαγής προβολή"><?= icon('list', 14) ?> <span>Συμπαγής</span></button>
        <?= partial('crm/companies/_cols_menu', ['groups' => $groups, 'locked' => $locked, 'src' => $src]) ?>
    </div>
</div>

<div class="table-wrap adv-wrap" data-adv-grid
     data-config-cols="<?= e(implode(',', $visible)) ?>"
     data-order="<?= e(implode(',', $order)) ?>"
     data-save-url="<?= e(url('/crm/list-views/companies/mine')) ?>"
     <?= $locked ? 'data-locked' : '' ?>>
    <table class="table adv-grid" data-cards="mobile">
        <thead>
        <tr>
            <th class="adv-sticky"><?= sort_link('name', 'Πελάτης') ?></th>
            <?php foreach ($order as $k): $c = $cols[$k]; ?>
                <th data-col="<?= e($k) ?>" class="<?= str_contains($c[3], 'text-right') ? 'text-right' : '' ?>"><?= $c[1] ? sort_link($c[1], $c[0]) : e($c[0]) ?></th>
            <?php endforeach; ?>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $co): $id = (int) $co['id']; ?>
            <tr>
                <td class="adv-sticky">
                    <a class="user-cell" href="<?= url("/crm/companies/{$id}") ?>">
                        <?php if (!empty($lv['defaults']['avatar'])): ?><span class="company-avatar" style="--c:<?= e(avatar_color($co['name'])) ?>"><?= e(initials($co['name'])) ?></span><?php endif; ?>
                        <span>
                            <strong><?= e($co['name']) ?></strong>
                            <?= App\Crm\ListViews::sublineHtml((array) ($lv['defaults']['sub_co'] ?? []), $co, $cfValues[$id] ?? []) ?>
                        </span>
                    </a>
                    <?= App\Crm\Tags::chips($tags[$id] ?? []) ?>
                </td>
                <?php foreach ($order as $k): ?>
                    <td data-col="<?= e($k) ?>" class="<?= e($cols[$k][3]) ?>"><?= $cols[$k][4]($co) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?>
            <tr><td colspan="<?= count($cols) + 1 ?>"><div class="empty"><?= icon('building', 32) ?><h3>Δεν βρέθηκαν πελάτες</h3><p class="muted">Δοκιμάστε άλλα φίλτρα.</p></div></td></tr>
        <?php endif; ?>
        </tbody>
        <?php if ($items): ?>
        <tfoot>
        <tr>
            <td class="adv-sticky"><strong>Σύνολο</strong> <small class="muted">· <?= number_el((int) $t['customers']) ?> πελάτες</small></td>
            <?php foreach ($order as $k): ?>
                <td data-col="<?= e($k) ?>" class="<?= e($cols[$k][3]) ?>"><?= $cols[$k][5] ?></td>
            <?php endforeach; ?>
        </tr>
        </tfoot>
        <?php endif; ?>
    </table>
</div>
