<?php
/** @var array $page @var array $counts @var array $stats @var array $types */
$type = (string) ($_GET['type'] ?? '');
$active = (string) ($_GET['active'] ?? '1');
$canManage = can('crm.products.manage');
$filtersActive = ($_GET['q'] ?? '') !== '' || $active !== '1';
// Από το μενού ανοίγει ανά τύπο (Προϊόντα / Υπηρεσίες / Συνδρομές)
$typeTitles = ['product' => ['Προϊόντα', 'Νέο προϊόν'], 'service' => ['Υπηρεσίες', 'Νέα υπηρεσία'], 'subscription' => ['Συνδρομές', 'Νέα συνδρομή']];
[$pageTitle, $newLabel] = $typeTitles[$type] ?? ['Προϊόντα & υπηρεσίες', 'Νέο προϊόν'];
$createUrl = url('/crm/products/create', isset($typeTitles[$type]) ? ['type' => $type] : []);
?>
<div class="page-header">
    <div>
        <h1><?= e($pageTitle) ?></h1>
        <p class="subtitle">Τιμοκατάλογος για προσφορές και τιμολόγια</p>
    </div>
    <div class="actions">
        <?php if ($canManage): ?>
            <a class="btn btn-primary btn-icon-only" href="<?= e($createUrl) ?>" title="<?= e($newLabel) ?>" aria-label="<?= e($newLabel) ?>"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="kpi-grid billing-kpis">
    <div class="stat">
        <div class="stat-icon" style="--c:#6366f1"><?= icon('package', 20) ?></div>
        <div><div class="stat-value"><?= (int) $stats['total'] ?></div><div class="stat-label">Σύνολο ειδών</div></div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="--c:#10b981"><?= icon('check', 20) ?></div>
        <div><div class="stat-value"><?= (int) $stats['active'] ?></div><div class="stat-label">Ενεργά</div></div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="--c:#f59e0b"><?= icon('trending', 20) ?></div>
        <div><div class="stat-value"><?= $stats['avg_margin'] !== null ? e(number_el($stats['avg_margin'], 1)) . '%' : '—' ?></div><div class="stat-label">Μέσο περιθώριο (ενεργά)</div></div>
    </div>
</div>

<div class="segmented">
    <a class="<?= $type === '' ? 'active' : '' ?>" href="<?= e(url('/crm/products', array_merge($_GET, ['type' => null, 'page' => null]))) ?>">Όλα <span class="count"><?= (int) $counts[''] ?></span></a>
    <?php foreach ($types as $key => [$label, $color]): ?>
        <a class="<?= $type === $key ? 'active' : '' ?>" href="<?= e(url('/crm/products', array_merge($_GET, ['type' => $key, 'page' => null]))) ?>">
            <span class="dot-c" style="--c:<?= e($color) ?>"></span><?= e($label) ?> <span class="count"><?= (int) ($counts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/crm/products') ?>">
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Όνομα, κωδικός, περιγραφή…" data-autosubmit-delay>
        </div>
        <select class="input" name="active" data-autosubmit>
            <option value="1" <?= $active === '1' ? 'selected' : '' ?>>Ενεργά</option>
            <option value="0" <?= $active === '0' ? 'selected' : '' ?>>Ανενεργά</option>
            <option value="all" <?= $active === 'all' ? 'selected' : '' ?>>Όλα</option>
        </select>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/products', ['type' => $type]) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="table product-table">
            <thead>
            <tr>
                <th class="hide-mobile"><?= sort_link('sku', 'Κωδικός') ?></th>
                <th><?= sort_link('name', 'Όνομα') ?></th>
                <th class="hide-mobile"><?= sort_link('type', 'Τύπος') ?></th>
                <th class="hide-mobile">Μονάδα</th>
                <th class="text-right"><?= sort_link('price', 'Τιμή') ?></th>
                <th class="text-right hide-mobile"><?= sort_link('vat', 'ΦΠΑ') ?></th>
                <th class="text-right hide-mobile"><?= sort_link('cost', 'Κόστος') ?></th>
                <th class="text-right hide-mobile"><?= sort_link('margin', 'Περιθώριο') ?></th>
                <th class="text-center">Ενεργό</th>
                <?php if ($canManage): ?><th></th><?php endif; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($page['items'] as $p): $pid = (int) $p['id']; [$tLabel, $tColor, $tIcon] = $types[$p['type']] ?? [$p['type'], '#64748b', 'package']; ?>
                <tr class="<?= $p['active'] ? '' : 'is-inactive' ?>">
                    <td class="hide-mobile"><?= $p['sku'] ? '<span class="mono sku">' . e($p['sku']) . '</span>' : '<span class="muted">—</span>' ?></td>
                    <td>
                        <div class="product-cell">
                            <span class="product-icon" style="--c:<?= e($tColor) ?>"><?= icon($tIcon, 16) ?></span>
                            <span>
                                <?php if ($canManage): ?>
                                    <a href="<?= url("/crm/products/{$pid}/edit") ?>"><strong><?= e($p['name']) ?></strong></a>
                                <?php else: ?>
                                    <strong><?= e($p['name']) ?></strong>
                                <?php endif; ?>
                                <?php if ($p['description']): ?><small class="muted clamp-1"><?= e(mb_strimwidth($p['description'], 0, 120, '…')) ?></small><?php endif; ?>
                                <?php if ((int) $p['usage_count'] > 0): ?><small class="muted"><?= (int) $p['usage_count'] ?> χρήσεις σε έγγραφα</small><?php endif; ?>
                            </span>
                        </div>
                    </td>
                    <td class="hide-mobile"><?= color_badge($tLabel, $tColor) ?></td>
                    <td class="hide-mobile muted"><?= e($p['unit']) ?></td>
                    <td class="text-right money"><strong><?= e(money($p['price'])) ?></strong></td>
                    <td class="text-right hide-mobile"><span class="vat-pill"><?= e(App\Crm\Billing::rateLabel($p['vat_rate'])) ?>%</span></td>
                    <td class="text-right hide-mobile money"><?= $p['cost'] !== null ? e(money($p['cost'])) : '<span class="muted">—</span>' ?></td>
                    <td class="text-right hide-mobile">
                        <?php if ($p['margin'] !== null): $m = (float) $p['margin']; ?>
                            <span class="margin-pill <?= $m < 0 ? 'neg' : ($m < 20 ? 'low' : 'ok') ?>"><?= e(number_el($m, 1)) ?>%</span>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if ($canManage): ?>
                            <form method="post" action="<?= url("/crm/products/{$pid}/toggle") ?>" data-product-toggle>
                                <?= csrf_field() ?>
                                <label class="switch" title="<?= $p['active'] ? 'Απενεργοποίηση' : 'Ενεργοποίηση' ?>">
                                    <input type="checkbox" <?= $p['active'] ? 'checked' : '' ?> aria-label="Ενεργό"><i></i>
                                </label>
                            </form>
                        <?php else: ?>
                            <?= $p['active'] ? '<span class="badge badge-success">Ναι</span>' : '<span class="badge badge-muted">Όχι</span>' ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($canManage): ?>
                        <td class="text-right nowrap">
                            <div class="row-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= url("/crm/products/{$pid}/edit") ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></a>
                                <form method="post" action="<?= url("/crm/products/{$pid}/delete") ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-ghost btn-sm" title="Διαγραφή" data-confirm="<?= (int) $p['usage_count'] > 0 ? 'Το «' . e($p['name']) . '» χρησιμοποιείται σε έγγραφα και θα απενεργοποιηθεί. Συνέχεια;' : 'Οριστική διαγραφή του «' . e($p['name']) . '»;' ?>"><?= icon('trash', 14) ?></button>
                                </form>
                            </div>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$page['items']): ?>
                <tr><td colspan="10">
                    <div class="empty">
                        <?= icon('package', 32) ?>
                        <h3>Δεν βρέθηκαν προϊόντα</h3>
                        <p class="muted"><?= $filtersActive || $type !== '' ? 'Δοκιμάστε άλλα φίλτρα.' : 'Δημιουργήστε τον τιμοκατάλογό σας για γρήγορη σύνταξη προσφορών και τιμολογίων.' ?></p>
                        <?php if ($canManage && !$filtersActive): ?><a class="btn btn-primary" href="<?= e($createUrl) ?>"><?= icon('plus', 16) ?> <?= e($newLabel) ?></a><?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination($page) ?>
</div>
