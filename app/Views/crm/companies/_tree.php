<?php
/**
 * Ιεραρχία πελατών: Πελάτης → Υποκαταστήματα → Χώροι, με ανάπτυξη προς τα κάτω.
 * Στήλες & σειρά από τις ρυθμίσεις ευρετηρίων (layout «tree»), με μενού «Στήλες» όπως στο Advanced.
 *
 * @var array $page, $tree, $totals, $tags, $lv, $lvMeta
 */
use App\Crm\ListViews;

$items = $page['items'];
$types = App\Crm\Sites::types();
$t = $totals;
$canEdit = can('crm.companies.edit');
$dash = '<span class="muted">—</span>';
$empty = '';
$m2 = static fn ($v) => (float) $v > 0 ? e(number_el($v)) . ' <small>m²</small>' : '<span class="muted">—</span>';
$density = static fn ($area, $cap) => (float) $area > 0 && (int) $cap > 0 ? e(number_el((float) $area / (int) $cap)) : '<span class="muted">—</span>';
$pill = static fn (bool $on, string $onL = 'Ενεργό', string $offL = 'Ανενεργό') => '<span class="branch-status ' . ($on ? 'on' : 'off') . '">' . ($on ? $onL : $offL) . '</span>';

/*
 * key => [ετικέτα, ταξινόμηση, κλάση, ομάδα, κελί πελάτη, κελί υποκαταστήματος, κελί χώρου]
 * Τα κελιά δέχονται: πελάτης ($co), υποκατάστημα ($br, $bs = stats), χώρος ($sp, $ty = τύπος).
 */
$cols = [
    'location' => ['Τοποθεσία', 'city', '', 'Εγκαταστάσεις',
        static fn ($co) => $co['city'] ? e($co['city']) : $dash,
        static fn ($br, $bs) => $br['city'] ? e($br['city']) : $dash,
        static fn ($sp) => $sp['floor'] ? e($sp['floor']) : $dash],
    'branches' => ['Υποκ/τα', 'branches', 'text-right tabular', 'Εγκαταστάσεις',
        static fn ($co) => '<strong>' . (int) $co['m_branches'] . '</strong>' . ((int) $co['m_branches_active'] < (int) $co['m_branches'] ? ' <small class="muted">· ' . (int) $co['m_branches_active'] . ' ενεργά</small>' : ''),
        static fn () => $empty, static fn () => $empty],
    'spaces'   => ['Χώροι', 'spaces', 'text-right tabular', 'Εγκαταστάσεις',
        static fn ($co) => (int) $co['m_spaces'] ?: $dash,
        static fn ($br, $bs) => (int) $bs['spaces'] ?: $dash,
        static fn () => $empty],
    'area'     => ['Εμβαδόν', 'area', 'text-right tabular', 'Εγκαταστάσεις',
        static fn ($co) => $m2($co['m_area']),
        static fn ($br, $bs) => $m2($bs['area']),
        static fn ($sp) => $sp['area_m2'] !== null ? e(App\Crm\Sites::area((float) $sp['area_m2'])) : $dash],
    'capacity' => ['Άτομα', 'capacity', 'text-right tabular', 'Εγκαταστάσεις',
        static fn ($co) => (int) $co['m_capacity'] ?: $dash,
        static fn ($br, $bs) => (int) $bs['capacity'] ?: $dash,
        static fn ($sp) => $sp['capacity'] !== null ? (int) $sp['capacity'] : $dash],
    'density'  => ['m²/άτομο', null, 'text-right tabular', 'Εγκαταστάσεις',
        static fn ($co) => $density($co['m_area'], $co['m_capacity']),
        static fn ($br, $bs) => $density($bs['area'], $bs['capacity']),
        static fn ($sp) => $density($sp['area_m2'], $sp['capacity'])],
    'status'   => ['Κατάσταση', null, '', 'Εγκαταστάσεις',
        static fn ($co) => (int) $co['m_branches'] ? '<small class="muted">' . (int) $co['m_branches_active'] . '/' . (int) $co['m_branches'] . ' ενεργά</small>' : $dash,
        static fn ($br) => $pill((bool) $br['active']),
        static fn ($sp) => $pill((bool) $sp['active'], 'Ενεργός', 'Ανενεργός')],
    'code'     => ['Κωδικός', null, 'mono small', 'Εγκαταστάσεις',
        static fn ($co) => $co['vat_number'] ? 'ΑΦΜ ' . e($co['vat_number']) : $dash,
        static fn ($br) => $br['code'] ? e($br['code']) : $dash,
        static fn ($sp) => $sp['code'] ? e($sp['code']) : $dash],
    'contacts' => ['Επαφές', 'contacts', 'text-right tabular', 'Πωλήσεις',
        static fn ($co) => (int) $co['m_contacts'] ? '<span class="count">' . (int) $co['m_contacts'] . '</span>' : $dash,
        static fn () => $empty, static fn () => $empty],
    'open'     => ['Ανοιχτές ευκαιρίες', 'open', 'text-right tabular nowrap', 'Πωλήσεις',
        static fn ($co) => (int) $co['m_open_n'] ? '<strong>' . e(money_short($co['m_open_v'])) . '</strong> <small class="muted">· ' . (int) $co['m_open_n'] . '</small>' : $dash,
        static fn () => $empty, static fn () => $empty],
    'due'      => ['Ανεξόφλητα', 'due', 'text-right tabular nowrap', 'Τιμολόγηση',
        static fn ($co) => (float) $co['m_due'] > 0.004 ? '<strong>' . e(money_short($co['m_due'])) . '</strong>' . ((int) $co['m_overdue_n'] ? '<span class="adv-flag is-danger" title="Εκπρόθεσμα τιμολόγια">' . icon('alert', 11) . ' ' . (int) $co['m_overdue_n'] . '</span>' : '') : $dash,
        static fn () => $empty, static fn () => $empty],
    'owner'    => ['Υπεύθυνος / επαφή', 'owner', '', 'Βασικά',
        static fn ($co) => owner_chip($co),
        static fn ($br) => $br['contact_name'] ? icon('user', 12) . ' ' . e($br['contact_name']) : $dash,
        static fn () => $empty],
];

// Όλα τα πεδία: πελάτη (γραμμή πελάτη), υποκαταστήματος, χώρου — και τα δικά σας πεδία
foreach ($cfList ?? [] as $cf) {
    $cols['cf_' . $cf['field_key']] = [$cf['label'], null, '', 'Πελάτης',
        static fn ($co) => App\Crm\CustomFields::display($cf, $cfValues[(int) $co['id']][$cf['field_key']] ?? null),
        static fn () => $empty, static fn () => $empty];
}
foreach (array_keys(ListViews::definition('companies')['layouts']['tree']['columns']) as $ck) {
    $fd = str_contains($ck, '.') ? App\Crm\FieldCatalog::get($ck) : null;
    if (!$fd) {
        continue;
    }
    $cls = in_array($fd['type'], ['number', 'money'], true) ? 'text-right tabular' : '';
    $show = static fn ($row) => App\Crm\FieldCatalog::display($fd, $row, $row['cf'] ?? []);
    $label = $fd['level'] === 'co' ? $fd['label'] : $fd['group'] . ' · ' . $fd['label'];
    $cols[$ck] = match ($fd['level']) {
        'co' => [$label, $fd['cf'] ? null : $ck, $cls, 'Πελάτης', static fn ($co) => App\Crm\FieldCatalog::display($fd, $co, $cfValues[(int) $co['id']] ?? []), static fn () => $empty, static fn () => $empty],
        'br' => [$label, null, $cls, 'Υποκατάστημα', static fn () => $empty, static fn ($br) => $show($br), static fn () => $empty],
        default => [$label, null, $cls, 'Χώρος', static fn () => $empty, static fn () => $empty, static fn ($sp) => $show($sp)],
    };
}

$visible = array_values(array_filter($lv['columns']['tree'] ?? [], static fn ($k) => isset($cols[$k])));
$order = array_values(array_unique([...$visible, ...array_keys($cols)]));
$groups = [];
foreach ($cols as $k => $c) {
    $groups[$c[3]][$k] = $c[0];
}
$locked = !empty($lv['lock']['columns']);
$src = $lvMeta['source']['columns.tree'] ?? 'default';
$span = 1 + count($cols);
?>
<div class="adv-tools">
    <div class="adv-tools-info">
        <strong><?= number_el($page['total']) ?></strong> πελάτες ·
        <?= number_el((int) $t['m_branches']) ?> υποκαταστήματα · <?= number_el((int) $t['m_spaces']) ?> χώροι ·
        <?= e(number_el($t['m_area'] ?? 0)) ?> m²
        <?php if (!empty($treeFiltered)): ?><span class="badge badge-info" title="Εμφανίζονται μόνο υποκαταστήματα/χώροι που ταιριάζουν στα φίλτρα πεδίων"><?= icon('filter', 11) ?> φιλτραρισμένα υποκ./χώροι</span><?php endif; ?>
    </div>
    <div class="adv-tools-actions">
        <button type="button" class="btn btn-ghost btn-sm" data-tree-expand="1"><?= icon('chevron', 14) ?> Υποκαταστήματα</button>
        <button type="button" class="btn btn-ghost btn-sm" data-tree-expand="2"><?= icon('layers', 14) ?> Μέχρι χώρους</button>
        <button type="button" class="btn btn-ghost btn-sm" data-tree-expand="0"><?= icon('x', 14) ?> Σύμπτυξη</button>
        <span class="tt-cols-picker"><?= partial('crm/companies/_cols_menu', ['groups' => $groups, 'locked' => $locked, 'src' => $src]) ?></span>
    </div>
</div>

<div class="table-wrap tree-wrap" data-adv-grid data-layout="tree"
     data-config-cols="<?= e(implode(',', $visible)) ?>"
     data-order="<?= e(implode(',', $order)) ?>"
     data-save-url="<?= e(url('/crm/list-views/companies/mine')) ?>"
     <?= $locked ? 'data-locked' : '' ?>>
    <table class="table tree-table" data-no-cards data-tree>
        <thead>
        <tr>
            <th><?= sort_link('name', 'Πελάτης / υποκατάστημα / χώρος') ?></th>
            <?php foreach ($order as $k): $c = $cols[$k]; ?>
                <th class="tt-col<?= str_contains($c[2], 'text-right') ? ' text-right' : '' ?>" data-col="<?= e($k) ?>"><?= $c[1] ? sort_link($c[1], $c[0]) : e($c[0]) ?></th>
            <?php endforeach; ?>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $co):
            $id = (int) $co['id'];
            $branches = $tree[$id] ?? [];
            $cNode = 'c' . $id;
        ?>
            <!-- Πελάτης -->
            <tr class="tt-row tt-l1" data-node="<?= $cNode ?>" data-level="1">
                <td class="tt-name">
                    <div class="tt-cell">
                        <button type="button" class="tt-toggle" aria-expanded="false" data-tree-toggle="<?= $cNode ?>"
                                aria-label="Υποκαταστήματα του «<?= e($co['name']) ?>»"><?= icon('chevron', 14) ?></button>
                        <a class="user-cell" href="<?= url("/crm/companies/{$id}") ?>">
                            <?php if (!empty($lv['defaults']['avatar'])): ?><span class="company-avatar" style="--c:<?= e(avatar_color($co['name'])) ?>"><?= e(initials($co['name'])) ?></span><?php endif; ?>
                            <span>
                                <strong><?= e($co['name']) ?></strong>
                                <?= App\Crm\ListViews::sublineHtml((array) ($lv['defaults']['sub_co'] ?? []), $co, $cfValues[$id] ?? []) ?>
                            </span>
                        </a>
                    </div>
                    <div class="tt-mobile"><?= (int) $co['m_branches'] ?> υποκ. · <?= (int) $co['m_spaces'] ?> χώροι · <?= e(number_el($co['m_area'])) ?> m²</div>
                </td>
                <?php foreach ($order as $k): ?><td class="tt-col <?= e($cols[$k][2]) ?>" data-col="<?= e($k) ?>"><?= $cols[$k][4]($co) ?></td><?php endforeach; ?>
            </tr>

            <?php if (!$branches): ?>
                <tr class="tt-row tt-l2 tt-empty" data-parent="<?= $cNode ?>" data-level="2" hidden>
                    <td colspan="<?= $span ?>">
                        <div class="tt-cell">
                            <span class="tt-spacer"></span>
                            <span class="muted">Χωρίς υποκαταστήματα</span>
                            <?php if ($canEdit): ?><a class="btn btn-ghost btn-sm" href="<?= url("/crm/companies/{$id}") ?>#branches"><?= icon('plus', 14) ?> Προσθήκη</a><?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>

            <?php foreach ($branches as $br):
                $bid = (int) $br['id'];
                $bs = $br['stats'];
                $bNode = 'b' . $bid;
            ?>
                <!-- Υποκατάστημα -->
                <tr class="tt-row tt-l2<?= $br['active'] ? '' : ' is-muted' ?>" data-node="<?= $bNode ?>" data-parent="<?= $cNode ?>" data-level="2" hidden>
                    <td class="tt-name">
                        <div class="tt-cell">
                            <?php if ($br['spaces']): ?>
                                <button type="button" class="tt-toggle" aria-expanded="false" data-tree-toggle="<?= $bNode ?>" aria-label="Χώροι του «<?= e($br['name']) ?>»"><?= icon('chevron', 14) ?></button>
                            <?php else: ?><span class="tt-spacer"></span><?php endif; ?>
                            <span class="tt-icon<?= $br['is_headquarters'] ? ' is-hq' : '' ?>"><?= icon($br['is_headquarters'] ? 'star' : 'building', 14) ?></span>
                            <span class="tt-text">
                                <a href="<?= url("/crm/branches/{$bid}") ?>"><strong><?= e($br['name']) ?></strong></a>
                                <?= App\Crm\ListViews::sublineHtml((array) ($lv['defaults']['sub_br'] ?? []), $br, $br['cf'] ?? []) ?>
                            </span>
                            <?php if (!in_array('status', $visible, true)): ?><?= $pill((bool) $br['active']) ?><?php endif; ?>
                        </div>
                        <div class="tt-mobile"><?= e($br['city'] ?: '') ?><?= $br['city'] ? ' · ' : '' ?><?= (int) $bs['spaces'] ?> χώροι · <?= e(number_el($bs['area'])) ?> m²</div>
                    </td>
                    <?php foreach ($order as $k): ?><td class="tt-col <?= e($cols[$k][2]) ?>" data-col="<?= e($k) ?>"><?= $cols[$k][5]($br, $bs) ?></td><?php endforeach; ?>
                </tr>

                <?php foreach ($br['spaces'] as $sp):
                    $ty = $types[(int) $sp['type_id']] ?? null;
                ?>
                    <!-- Χώρος -->
                    <tr class="tt-row tt-l3<?= $sp['active'] ? '' : ' is-muted' ?>" data-parent="<?= $bNode ?>" data-level="3" hidden>
                        <td class="tt-name">
                            <div class="tt-cell">
                                <span class="tt-spacer"></span>
                                <i class="bs-dot" style="--c:<?= e($ty['color'] ?? '#94a3b8') ?>"></i>
                                <span class="tt-text">
                                    <a href="<?= url("/crm/branches/{$bid}") ?>#space-<?= (int) $sp['id'] ?>"><?= e($sp['name']) ?></a>
                                    <?= App\Crm\ListViews::sublineHtml((array) ($lv['defaults']['sub_sp'] ?? []), $sp, $sp['cf'] ?? [], $sp['active'] ? [] : [['text' => 'ανενεργός', 'cls' => 'is-warn']]) ?>
                                </span>
                            </div>
                            <div class="tt-mobile"><?= e($sp['floor'] ?: '') ?><?= $sp['floor'] ? ' · ' : '' ?><?= $sp['area_m2'] !== null ? e(App\Crm\Sites::area((float) $sp['area_m2'])) : '—' ?><?= $sp['capacity'] ? ' · ' . (int) $sp['capacity'] . ' άτ.' : '' ?></div>
                        </td>
                        <?php foreach ($order as $k): ?><td class="tt-col <?= e($cols[$k][2]) ?>" data-col="<?= e($k) ?>"><?= $cols[$k][6]($sp, $ty) ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php if (!$items): ?>
            <tr><td colspan="<?= $span ?>"><div class="empty"><?= icon('building', 32) ?><h3>Δεν βρέθηκαν πελάτες</h3><p class="muted">Δοκιμάστε άλλα φίλτρα.</p></div></td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
