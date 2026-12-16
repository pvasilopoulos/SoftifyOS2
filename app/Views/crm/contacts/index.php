<?php
use App\Crm\ListViews;

$f = static fn (string $k) => ListViews::showFilter($lv, $k);
$lc = $f('lifecycle') ? (string) ($_GET['lifecycle'] ?? '') : '';
$canBulk = can_any(['crm.contacts.edit', 'crm.contacts.delete']);
$filtersActive = array_filter(array_intersect_key($_GET, array_flip(['q', 'owner', 'source', 'tag', 'company', 'stale'])), static fn ($v) => $v !== '');
?>
<div class="page-header">
    <div>
        <h1>Επαφές</h1>
        <p class="subtitle">Πελάτες, leads και συνεργάτες · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span></p>
    </div>
    <div class="actions">
        <?php if (can('crm.customize')): ?>
            <a class="btn btn-ghost" href="<?= url('/crm/list-views', ['entity' => 'contacts']) ?>" title="Ρυθμίσεις ευρετηρίου" aria-label="Ρυθμίσεις ευρετηρίου"><?= icon('settings', 16) ?></a>
        <?php endif; ?>
        <?php if (can('crm.contacts.import')): ?>
            <a class="btn btn-ghost" href="<?= url('/crm/contacts/import') ?>"><?= icon('upload', 16) ?> Εισαγωγή</a>
        <?php endif; ?>
        <?php if (can('crm.contacts.export')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= e(url('/crm/contacts/export', $_GET)) ?>" title="Εξαγωγή" aria-label="Εξαγωγή"><?= icon('download', 16) ?></a>
        <?php endif; ?>
        <?php if (can('crm.contacts.create')): ?>
            <a class="btn btn-primary btn-icon-only" href="<?= url('/crm/contacts/create') ?>" title="Νέα επαφή" aria-label="Νέα επαφή"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($f('lifecycle')): ?>
<div class="segmented">
    <a class="<?= $lc === '' ? 'active' : '' ?>" href="<?= e(url('/crm/contacts', array_merge($_GET, ['lifecycle' => null, 'page' => null]))) ?>">Όλες <span class="count"><?= (int) $counts[''] ?></span></a>
    <?php foreach (lifecycle_options() as $key => [$label, $color]): ?>
        <a class="<?= $lc === $key ? 'active' : '' ?>" href="<?= e(url('/crm/contacts', array_merge($_GET, ['lifecycle' => $key, 'page' => null]))) ?>">
            <span class="dot-c" style="--c:<?= e($color) ?>"></span><?= e($label) ?> <span class="count"><?= (int) ($counts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
    <?= partial('crm/saved_views/_bar', ['entity' => 'contacts']) ?>
    <form class="toolbar" method="get" action="<?= url('/crm/contacts') ?>">
        <?php if ($f('lifecycle')): ?><input type="hidden" name="lifecycle" value="<?= e($lc) ?>"><?php endif; ?>
        <?php if ($f('q')): ?>
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Όνομα, email, τηλέφωνο, πελάτης…" data-autosubmit-delay>
        </div>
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
        <?php if ($f('source')): ?>
        <select class="input" name="source" data-autosubmit><?= list_options('source', (int) ($_GET['source'] ?? 0), 'Όλες οι πηγές') ?></select>
        <?php endif; ?>
        <?php if ($allTags && $f('tag')): ?>
            <select class="input" name="tag" data-autosubmit>
                <option value="">Όλες οι ετικέτες</option>
                <?php foreach ($allTags as $t): ?>
                    <option <?= ($_GET['tag'] ?? '') === $t['name'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($f('stale')): ?><label class="check small"><input type="checkbox" name="stale" value="1" data-autosubmit <?= ($_GET['stale'] ?? '') === '1' ? 'checked' : '' ?>> Χωρίς επαφή 30+ ημ.</label><?php endif; ?>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/contacts', ['lifecycle' => $lc]) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <form method="post" action="<?= url('/crm/contacts/bulk') ?>">
        <?= csrf_field() ?>
        <?php if ($canBulk): ?>
            <div class="bulk-bar" data-bulk-bar hidden>
                <span><strong data-bulk-count>0</strong> επιλεγμένες</span>
                <select class="input input-sm" name="action" data-bulk-switch>
                    <option value="">Ενέργεια…</option>
                    <?php if (can('crm.contacts.edit')): ?>
                        <option value="owner">Αλλαγή υπευθύνου</option>
                        <option value="lifecycle">Αλλαγή κύκλου ζωής</option>
                        <option value="tag">Προσθήκη ετικέτας</option>
                    <?php endif; ?>
                    <?php if (can('crm.contacts.delete')): ?><option value="delete">Διαγραφή</option><?php endif; ?>
                </select>
                <select class="input input-sm" name="owner_id" data-bulk-when="owner" hidden><?= owner_options(null, true, '— Χωρίς υπεύθυνο —') ?></select>
                <select class="input input-sm" name="lifecycle" data-bulk-when="lifecycle" hidden>
                    <?php foreach (lifecycle_options() as $k => [$l]): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <input class="input input-sm" name="tag" placeholder="Ετικέτα" data-bulk-when="tag" hidden>
                <button class="btn btn-primary btn-sm" data-confirm="Να εφαρμοστεί η ενέργεια στις επιλεγμένες επαφές;">Εφαρμογή</button>
            </div>
        <?php endif; ?>

        <?php
        // Στήλες από τις ρυθμίσεις ευρετηρίων, με τη σειρά τους
        $cfByKey = [];
        foreach ($cfList as $cf) {
            $cfByKey['cf_' . $cf['field_key']] = $cf;
        }
        $listCols = [
            'company'   => [sort_link('company', 'Πελάτης'), static fn ($c) => $c['company_name'] ? '<a href="' . url("/crm/companies/{$c['company_id']}") . '">' . e($c['company_name']) . '</a>' : '<span class="muted">—</span>', ''],
            'lifecycle' => [sort_link('lifecycle', 'Κύκλος ζωής'), static fn ($c) => lifecycle_badge($c['lifecycle']), ''],
            'score'     => [sort_link('lead_score', 'Score'), static fn ($c) => '<span class="score-pill" style="--p:' . (int) $c['lead_score'] . '">' . (int) $c['lead_score'] . '</span>', ''],
            'owner'     => ['Υπεύθυνος', static fn ($c) => owner_chip($c), ''],
            'last'      => [sort_link('last_activity', 'Τελ. επαφή'), static fn ($c) => '<span title="' . e(format_date($c['last_activity_at'])) . '">' . e(time_ago($c['last_activity_at'])) . '</span>', 'muted'],
        ];
        $visible = array_values(array_filter($lv['columns']['list'] ?? [], static fn ($k) => isset($listCols[$k]) || isset($cfByKey[$k])));
        ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <?php if ($canBulk): ?><th class="col-check"><input type="checkbox" data-check-all></th><?php endif; ?>
                    <th><?= sort_link('name', 'Επαφή') ?></th>
                    <?php foreach ($visible as $k): ?>
                        <th class="<?= e($listCols[$k][2] ?? '') ?>"><?= isset($listCols[$k]) ? $listCols[$k][0] : e($cfByKey[$k]['label']) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($page['items'] as $c): $cid = (int) $c['id']; $name = trim($c['first_name'] . ' ' . $c['last_name']); ?>
                    <tr>
                        <?php if ($canBulk): ?><td class="col-check"><input type="checkbox" name="ids[]" value="<?= $cid ?>" data-check-item></td><?php endif; ?>
                        <td>
                            <a class="user-cell" href="<?= url("/crm/contacts/{$cid}") ?>">
                                <?php if (!empty($lv['defaults']['avatar'])): ?><?= avatar(['name' => $name, 'email' => $c['email'] ?: $name]) ?><?php endif; ?>
                                <span>
                                    <strong><?= e($name) ?><?= $c['do_not_contact'] ? ' <span class="badge badge-danger" title="Να μην γίνεται επικοινωνία">DNC</span>' : '' ?></strong>
                                    <?= App\Crm\ListViews::sublineHtml((array) ($lv['defaults']['sub_ct'] ?? []), $c, $cfValues[$cid] ?? []) ?>
                                </span>
                            </a>
                            <?= App\Crm\Tags::chips($tags[$cid] ?? []) ?>
                        </td>
                        <?php foreach ($visible as $k): ?>
                            <?php if (isset($listCols[$k])): ?>
                                <td class="<?= e($listCols[$k][2]) ?>"><?= $listCols[$k][1]($c) ?></td>
                            <?php else: ?>
                                <td><?= App\Crm\CustomFields::display($cfByKey[$k], $cfValues[$cid][$cfByKey[$k]['field_key']] ?? null) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$page['items']): ?>
                    <tr><td colspan="<?= 2 + count($visible) ?>">
                        <div class="empty">
                            <?= icon('users', 32) ?>
                            <h3>Δεν βρέθηκαν επαφές</h3>
                            <p class="muted"><?= $filtersActive ? 'Δοκιμάστε άλλα φίλτρα.' : 'Ξεκινήστε προσθέτοντας την πρώτη σας επαφή ή εισάγετε από CSV.' ?></p>
                            <?php if (!$filtersActive && can('crm.contacts.create')): ?><a class="btn btn-primary" href="<?= url('/crm/contacts/create') ?>"><?= icon('plus', 16) ?> Νέα επαφή</a><?php endif; ?>
                        </div>
                    </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>
    <?= pagination($page) ?>
</div>
