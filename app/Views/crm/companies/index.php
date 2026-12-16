<?php
/**
 * Πελάτες: Λίστα / Advanced / Ιεραρχία. Στήλες, φίλτρα και προεπιλογές έρχονται από τις
 * ρυθμίσεις ευρετηρίων ($lv) — οργανισμός → ρόλος → χρήστης.
 */
use App\Crm\ListViews;

$f = static fn (string $k) => ListViews::showFilter($lv, $k);
$filtersActive = array_filter(array_intersect_key($_GET, array_flip(['q', 'owner', 'industry', 'city', 'tag'])), static fn ($v) => $v !== '') + App\Crm\FieldCatalog::query();
$perPage = (int) ($page['perPage'] ?? 25);
?>
<div class="page-header">
    <div>
        <h1>Πελάτες</h1>
        <p class="subtitle">Οργανισμοί, πελάτες και συνεργάτες · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span></p>
    </div>
    <div class="actions">
        <?php $keepQ = array_intersect_key($_GET, array_flip(['q', 'owner', 'industry', 'city', 'tag', 'per_page'])) + App\Crm\FieldCatalog::query(); ?>
        <div class="view-switch" role="tablist" aria-label="Προβολή πελατών">
            <?php foreach (['list' => ['list', 'Λίστα'], 'advanced' => ['columns', 'Advanced'], 'tree' => ['layers', 'Ιεραρχία']] as $vk => [$vi, $vl]): ?>
                <a href="<?= e(url('/crm/companies', $keepQ + ['view' => $vk])) ?>" class="<?= $view === $vk ? 'active' : '' ?>" <?= $view === $vk ? 'aria-current="page"' : '' ?> role="tab" aria-selected="<?= $view === $vk ? 'true' : 'false' ?>"><?= icon($vi, 15) ?> <?= $vl ?></a>
            <?php endforeach; ?>
        </div>
        <?php if (can('crm.customize')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= url('/crm/list-views', ['entity' => 'companies']) ?>" title="Ρυθμίσεις ευρετηρίου" aria-label="Ρυθμίσεις ευρετηρίου"><?= icon('settings', 16) ?></a>
        <?php endif; ?>
        <?php if (can('crm.companies.edit') && App\Integrations\Registry::available()): ?>
            <a class="btn btn-ghost" href="<?= url('/crm/registry/bulk') ?>" title="Μαζική ενημέρωση πελατών από ΑΑΔΕ & ΓΕΜΗ"><?= icon('refresh', 16) ?> ΑΑΔΕ / ΓΕΜΗ</a>
        <?php endif; ?>
        <?php if (can('crm.companies.export')): ?>
            <a class="btn btn-ghost" href="<?= e(url('/crm/companies/export', $_GET)) ?>"><?= icon('download', 16) ?> Εξαγωγή</a>
        <?php endif; ?>
        <?php if (can('crm.companies.create')): ?>
            <a class="btn btn-primary" href="<?= url('/crm/companies/create') ?>"><?= icon('plus', 16) ?> Νέος πελάτης</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/crm/companies') ?>">
        <?php if ($f('q')): ?>
            <div class="search-box">
                <?= icon('search', 16) ?>
                <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Επωνυμία, ΑΦΜ, email, πόλη…" data-autosubmit-delay>
            </div>
        <?php endif; ?>
        <?php if ($f('industry')): ?>
            <select class="input" name="industry" data-autosubmit><?= list_options('industry', (int) ($_GET['industry'] ?? 0), 'Όλοι οι κλάδοι') ?></select>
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
        <?php if ($cities && $f('city')): ?>
            <select class="input" name="city" data-autosubmit>
                <option value="">Όλες οι πόλεις</option>
                <?php foreach ($cities as $city): ?>
                    <option <?= ($_GET['city'] ?? '') === $city ? 'selected' : '' ?>><?= e($city) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($allTags && $f('tag')): ?>
            <select class="input" name="tag" data-autosubmit>
                <option value="">Όλες οι ετικέτες</option>
                <?php foreach ($allTags as $t): ?>
                    <option <?= ($_GET['tag'] ?? '') === $t['name'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($f('per_page')): ?>
            <select class="input input-narrow" name="per_page" data-autosubmit title="Εγγραφές ανά σελίδα">
                <?php foreach (ListViews::PER_PAGE as $n): ?><option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?> / σελ.</option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?= partial('crm/list_views/_field_filters', ['entity' => 'companies', 'lv' => $lv]) ?>
        <?php if (!empty($_GET['view'])): ?><input type="hidden" name="view" value="<?= e($view) ?>"><?php endif; ?>
        <?php foreach (['sort', 'dir'] as $hk): ?>
            <?php if (!empty($_GET[$hk])): ?><input type="hidden" name="<?= $hk ?>" value="<?= e($_GET[$hk]) ?>"><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/companies') ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <?php if ($view === 'advanced'): ?>
        <?= partial('crm/companies/_advanced', get_defined_vars()) ?>
    <?php elseif ($view === 'tree'): ?>
        <?= partial('crm/companies/_tree', get_defined_vars()) ?>
    <?php else: ?>
        <?php
        // Στήλες της λίστας: [κεφαλίδα, κελί] — εμφανίζονται με τη σειρά των ρυθμίσεων
        $cfByKey = [];
        foreach ($cfList as $cf) {
            $cfByKey['cf_' . $cf['field_key']] = $cf;
        }
        $listCols = [
            'industry' => [sort_link('industry', 'Κλάδος'), static fn ($co, $st) => App\Crm\Lists::badge($co['industry_id']), ''],
            'city'     => [sort_link('city', 'Πόλη'), static fn ($co, $st) => e($co['city'] ?: '—'), ''],
            'contacts' => ['Επαφές', static fn ($co, $st) => '<span class="count">' . (int) $st['contacts'] . '</span>', 'text-right'],
            'open'     => ['Ανοιχτές ευκαιρίες', static fn ($co, $st) => $st['open_deals']
                ? '<strong>' . (int) $st['open_deals'] . '</strong> <span class="muted small">· ' . e(money_short($st['open_value'])) . '</span>'
                : '<span class="muted">—</span>', 'text-right nowrap'],
            'owner'    => [sort_link('owner', 'Υπεύθυνος'), static fn ($co, $st) => owner_chip($co), ''],
            'created'  => [sort_link('created_at', 'Δημιουργία'), static fn ($co, $st) => '<span title="' . e(format_date($co['created_at'])) . '">' . e(format_date($co['created_at'], 'd/m/Y')) . '</span>', 'muted'],
        ];
        // Πεδία καταλόγου (όλα τα στοιχεία του πελάτη)
        $catCols = [];
        foreach (array_keys(ListViews::definition('companies')['layouts']['list']['columns']) as $ck) {
            if (str_contains($ck, '.') && ($cf = App\Crm\FieldCatalog::get($ck))) {
                $catCols[$ck] = $cf;
            }
        }
        $visible = array_values(array_filter($lv['columns']['list'] ?? [], static fn ($k) => isset($listCols[$k]) || isset($cfByKey[$k]) || isset($catCols[$k])));
        // Όλες οι στήλες αποδίδονται (ορατές πρώτες)· το μενού «Στήλες» κρύβει/εμφανίζει χωρίς επαναφόρτωση
        $allKeys = [...array_keys($listCols), ...array_keys($cfByKey), ...array_keys($catCols)];
        $order = array_values(array_unique([...$visible, ...$allKeys]));
        $colLabel = static fn ($k) => isset($listCols[$k]) ? strip_tags($listCols[$k][0]) : ($cfByKey[$k]['label'] ?? $catCols[$k]['label']);
        $groups = [];
        foreach ($allKeys as $k) {
            $groups[isset($listCols[$k]) ? 'Βασικά' : (isset($cfByKey[$k]) ? 'Δικά σας πεδία' : 'Στοιχεία πελάτη')][$k] = $colLabel($k);
        }
        $lvMeta = ListViews::resolve('companies');
        $locked = !empty($lv['lock']['columns']);
        ?>
        <div class="adv-tools">
            <div class="adv-tools-info"><strong><?= number_el($page['total']) ?></strong> πελάτες</div>
            <div class="adv-tools-actions"><?= partial('crm/companies/_cols_menu', ['groups' => $groups, 'locked' => $locked, 'src' => $lvMeta['source']['columns.list'] ?? 'default']) ?></div>
        </div>
        <div class="table-wrap" data-adv-grid data-layout="list"
             data-config-cols="<?= e(implode(',', $visible)) ?>"
             data-order="<?= e(implode(',', $order)) ?>"
             data-save-url="<?= e(url('/crm/list-views/companies/mine')) ?>"
             <?= $locked ? 'data-locked' : '' ?>>
            <table class="table">
                <thead>
                <tr>
                    <th><?= sort_link('name', 'Πελάτης') ?></th>
                    <?php foreach ($order as $k): ?>
                        <?php if (isset($listCols[$k])): ?>
                            <th data-col="<?= e($k) ?>" class="<?= e($listCols[$k][2]) ?>"><?= $listCols[$k][0] ?></th>
                        <?php elseif (isset($catCols[$k])): ?>
                            <th data-col="<?= e($k) ?>" class="<?= in_array($catCols[$k]['type'], ['number', 'money'], true) ? 'text-right' : '' ?>"><?= $catCols[$k]['cf'] ? e($catCols[$k]['label']) : sort_link($k, $catCols[$k]['label']) ?></th>
                        <?php else: ?>
                            <th data-col="<?= e($k) ?>"><?= e($cfByKey[$k]['label']) ?></th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($page['items'] as $co): $id = (int) $co['id']; $st = $stats[$id] ?? ['contacts' => 0, 'open_deals' => 0, 'open_value' => 0]; ?>
                    <tr>
                        <td>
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
                            <?php if (isset($listCols[$k])): ?>
                                <td data-col="<?= e($k) ?>" class="<?= e($listCols[$k][2]) ?>"><?= $listCols[$k][1]($co, $st) ?></td>
                            <?php elseif (isset($catCols[$k])): ?>
                                <td data-col="<?= e($k) ?>" class="<?= in_array($catCols[$k]['type'], ['number', 'money'], true) ? 'text-right tabular' : '' ?>"><?= App\Crm\FieldCatalog::display($catCols[$k], $co, $cfValues[$id] ?? []) ?></td>
                            <?php else: ?>
                                <td data-col="<?= e($k) ?>"><?= App\Crm\CustomFields::display($cfByKey[$k], $cfValues[$id][$cfByKey[$k]['field_key']] ?? null) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$page['items']): ?>
                    <tr><td colspan="<?= 1 + count($order) ?>">
                        <div class="empty">
                            <?= icon('building', 32) ?>
                            <h3>Δεν βρέθηκαν πελάτες</h3>
                            <p class="muted"><?= $filtersActive ? 'Δοκιμάστε άλλα φίλτρα.' : 'Προσθέστε τον πρώτο σας πελάτη για να οργανώσετε επαφές και ευκαιρίες.' ?></p>
                            <?php if (!$filtersActive && can('crm.companies.create')): ?><a class="btn btn-primary" href="<?= url('/crm/companies/create') ?>"><?= icon('plus', 16) ?> Νέος πελάτης</a><?php endif; ?>
                        </div>
                    </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?= pagination($page) ?>
</div>
