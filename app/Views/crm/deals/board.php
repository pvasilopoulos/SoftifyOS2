<?php
$canEdit = can('crm.deals.edit');
$canCreate = can('crm.deals.create');
$currency = tenant_setting('currency', 'EUR') ?: 'EUR';
$owner = (string) ($_GET['owner'] ?? '');
$filtersActive = ($_GET['q'] ?? '') !== '' || $owner !== '';
$today = date('Y-m-d');
?>
<div class="page-header">
    <div>
        <h1>Ευκαιρίες</h1>
        <p class="subtitle">Pipeline πωλήσεων<?= $pipeline ? ' · ' . e($pipeline['name']) : '' ?><?php if ($pipeline): ?> · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span><?php endif; ?></p>
    </div>
    <div class="actions">
        <div class="view-switch" role="tablist" aria-label="Προβολή">
            <a class="active" href="<?= e(url('/crm/deals', array_intersect_key($_GET, ['pipeline' => 1, 'owner' => 1, 'q' => 1]))) ?>" aria-current="page"><?= icon('columns', 15) ?> Πίνακας</a>
            <a href="<?= e(url('/crm/deals/list', ['pipeline' => $pipeline['id'] ?? null, 'status' => 'open', 'owner' => $owner !== 'all' ? $owner : null, 'q' => $_GET['q'] ?? null])) ?>"><?= icon('list', 15) ?> Λίστα</a>
        </div>
        <?php if ($canCreate && $pipeline): ?>
            <a class="btn btn-primary btn-icon-only" href="<?= url('/crm/deals/create', ['pipeline' => $pipeline['id']]) ?>" title="Νέα ευκαιρία" aria-label="Νέα ευκαιρία"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$pipeline): ?>
    <div class="card">
        <div class="empty">
            <?= icon('columns', 32) ?>
            <h3>Δεν υπάρχει pipeline</h3>
            <p class="muted">Ορίστε ένα pipeline με στάδια από τις ρυθμίσεις του CRM για να ξεκινήσετε.</p>
            <?php if (can('crm.customize')): ?><a class="btn btn-primary" href="<?= url('/crm/settings#pipelines') ?>"><?= icon('settings', 16) ?> Ρυθμίσεις CRM</a><?php endif; ?>
        </div>
    </div>
    <?php return; ?>
<?php endif; ?>

<div class="card board-toolbar">
    <form class="toolbar" method="get" action="<?= url('/crm/deals') ?>">
        <?php if (count($pipelines) > 1): ?>
            <select class="input" name="pipeline" data-autosubmit title="Pipeline">
                <?php foreach ($pipelines as $pl): ?>
                    <option value="<?= (int) $pl['id'] ?>" <?= (int) $pl['id'] === (int) $pipeline['id'] ? 'selected' : '' ?>><?= e($pl['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="hidden" name="pipeline" value="<?= (int) $pipeline['id'] ?>">
        <?php endif; ?>
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Τίτλος, πελάτης, επαφή…" data-autosubmit-delay>
        </div>
        <select class="input" name="owner" data-autosubmit>
            <option value="">Όλοι οι υπεύθυνοι</option>
            <option value="me" <?= $owner === 'me' ? 'selected' : '' ?>>Δικές μου</option>
            <option value="none" <?= $owner === 'none' ? 'selected' : '' ?>>Χωρίς υπεύθυνο</option>
            <?php foreach (tenant_members() as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= $owner === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/deals', ['pipeline' => $pipeline['id']]) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>
    <div class="board-totals" data-board-totals>
        <div><span>Ανοιχτές</span><strong data-total-count><?= (int) $totals['count'] ?></strong></div>
        <div><span>Αξία pipeline</span><strong class="money" data-total-amount><?= e(money($totals['total'], $currency, 0)) ?></strong></div>
        <div><span>Σταθμισμένη πρόβλεψη</span><strong class="money" data-total-weighted><?= e(money($totals['weighted'], $currency, 0)) ?></strong></div>
        <div><span>Κερδισμένα μήνα</span><strong class="money text-success"><?= e(money($wonMonth, $currency, 0)) ?></strong></div>
    </div>
</div>

<?php if (!$columns): ?>
    <div class="card">
        <div class="empty">
            <?= icon('columns', 32) ?>
            <h3>Το pipeline δεν έχει ανοιχτά στάδια</h3>
            <p class="muted">Προσθέστε στάδια από τις ρυθμίσεις του CRM.</p>
        </div>
    </div>
<?php else: ?>
<div class="kanban" data-kanban
     data-base="<?= e(url('/crm/deals')) ?>"
     data-currency="<?= e($currency) ?>"
     data-can-edit="<?= $canEdit ? '1' : '0' ?>"
     aria-label="Πίνακας ευκαιριών">
    <?php foreach ($columns as $sid => $col): $st = $col['stage']; ?>
        <section class="kanban-col" style="--c:<?= e($st['color']) ?>" data-stage-col data-stage-id="<?= (int) $sid ?>" data-stage-name="<?= e($st['name']) ?>" data-prob="<?= (int) $st['probability'] ?>" aria-label="<?= e($st['name']) ?>">
            <header class="kanban-col-head">
                <div class="kanban-col-title">
                    <span class="dot-c"></span>
                    <strong title="<?= e($st['name']) ?>"><?= e($st['name']) ?></strong>
                    <span class="count" data-col-count><?= (int) $col['count'] ?></span>
                    <span class="kanban-col-prob" title="Πιθανότητα σταδίου"><?= (int) $st['probability'] ?>%</span>
                </div>
                <div class="kanban-col-sums">
                    <span class="money" data-col-total title="Σύνολο"><?= e(money($col['total'], $currency, 0)) ?></span>
                    <span class="muted money" title="Σταθμισμένη αξία"><?= icon('trending', 12) ?> <span data-col-weighted><?= e(money($col['weighted'], $currency, 0)) ?></span></span>
                </div>
            </header>
            <div class="kanban-list<?= $col['deals'] ? '' : ' is-empty' ?>" data-stage-list>
                <?php foreach ($col['deals'] as $d):
                    $did = (int) $d['id'];
                    $overdue = $d['expected_close'] && $d['expected_close'] < $today;
                    ?>
                    <article class="deal-card<?= $d['rotting_days'] ? ' is-rotting' : '' ?>"
                             data-deal-id="<?= $did ?>"
                             data-amount="<?= e((string) (float) $d['amount']) ?>"
                             data-prob="<?= $d['probability'] !== null ? (int) $d['probability'] : '' ?>"
                             data-title="<?= e($d['title']) ?>"
                             <?= $canEdit ? 'draggable="true"' : '' ?>>
                        <div class="deal-card-top">
                            <a class="deal-card-title" href="<?= url("/crm/deals/{$did}") ?>" draggable="false"><?= e($d['title']) ?></a>
                            <?php if ($canEdit): ?>
                                <button type="button" class="deal-card-menu" data-move-menu aria-haspopup="menu" aria-label="Μετακίνηση της ευκαιρίας «<?= e($d['title']) ?>»" title="Μετακίνηση"><?= icon('more', 16) ?></button>
                            <?php endif; ?>
                        </div>
                        <?php if ($d['company_name'] || $d['contact_name']): ?>
                            <div class="deal-card-sub">
                                <?php if ($d['company_name']): ?><span><?= icon('building', 12) ?> <?= e($d['company_name']) ?></span><?php endif; ?>
                                <?php if ($d['contact_name']): ?><span><?= icon('user', 12) ?> <?= e($d['contact_name']) ?></span><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="deal-card-amount">
                            <strong class="money"><?= e(money($d['amount'], $d['currency'])) ?></strong>
                            <span class="muted small"><?= (int) $d['effective_probability'] ?>%</span>
                        </div>
                        <?php if ($d['tags']): ?><?= App\Crm\Tags::chips($d['tags']) ?><?php endif; ?>
                        <div class="deal-card-foot">
                            <div class="deal-card-meta">
                                <?php if ($d['expected_close']): ?>
                                    <span class="deal-close<?= $overdue ? ' is-overdue' : '' ?>" title="Αναμενόμενο κλείσιμο<?= $overdue ? ' (έχει παρέλθει)' : '' ?>"><?= icon('calendar', 12) ?> <?= e(format_date($d['expected_close'], 'd/m/y')) ?></span>
                                <?php endif; ?>
                                <?= priority_badge($d['priority']) ?>
                                <?php if ($d['rotting_days']): ?>
                                    <span class="rot-badge" title="Χωρίς αλλαγή σταδίου για <?= (int) $d['rotting_days'] ?> ημέρες"><?= icon('clock', 11) ?> <?= (int) $d['rotting_days'] ?> ημ.</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($d['owner_name']): ?>
                                <?= avatar(['name' => $d['owner_name'], 'email' => $d['owner_email'] ?: $d['owner_name']], 'avatar-xs') ?>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if ($canCreate): ?>
                <a class="kanban-add" href="<?= url('/crm/deals/create', ['pipeline' => $pipeline['id'], 'stage' => $sid]) ?>"><?= icon('plus', 14) ?> Προσθήκη</a>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>

<?php if ($canEdit): ?>
    <?php if ($wonStage || $lostStage): ?>
    <div class="kanban-dropzones" data-dropzones aria-hidden="true">
        <?php if ($wonStage): ?>
            <div class="kanban-drop is-won" data-drop-kind="won" data-stage-id="<?= (int) $wonStage['id'] ?>"><?= icon('check', 18) ?> <?= e($wonStage['name'] ?: 'Κερδισμένη') ?></div>
        <?php endif; ?>
        <?php if ($lostStage): ?>
            <div class="kanban-drop is-lost" data-drop-kind="lost" data-stage-id="<?= (int) $lostStage['id'] ?>"><?= icon('x', 18) ?> <?= e($lostStage['name'] ?: 'Χαμένη') ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="kanban-menu" data-kanban-menu role="menu" hidden>
        <div class="kanban-menu-head">Μετακίνηση σε</div>
        <?php foreach ($columns as $sid => $col): ?>
            <button type="button" role="menuitem" data-menu-stage="<?= (int) $sid ?>"><span class="dot-c" style="--c:<?= e($col['stage']['color']) ?>"></span><?= e($col['stage']['name']) ?></button>
        <?php endforeach; ?>
        <?php if ($wonStage || $lostStage): ?><hr><?php endif; ?>
        <?php if ($wonStage): ?><button type="button" role="menuitem" class="is-won" data-menu-kind="won" data-menu-stage="<?= (int) $wonStage['id'] ?>"><?= icon('check', 14) ?> Κερδισμένη</button><?php endif; ?>
        <?php if ($lostStage): ?><button type="button" role="menuitem" class="is-lost" data-menu-kind="lost" data-menu-stage="<?= (int) $lostStage['id'] ?>"><?= icon('x', 14) ?> Χαμένη</button><?php endif; ?>
    </div>
    <?php if ($lostStage): ?><?= partial('crm/deals/_lost_modal', ['lostReasons' => $lostReasons, 'action' => '']) ?><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
