<?php
/**
 * @var string $tab  @var array $counts  @var array $groups  @var array $page  @var array $filters  @var string $scopeLabel
 */
$tabs = App\Controllers\Crm\ActivityController::TABS;
$types = activity_types();
$canCreate = can('crm.activities.create');
$canEdit = can('crm.activities.edit');
$canDelete = can('crm.activities.delete');
$base = array_filter(['type' => $filters['type'], 'assignee' => $filters['assignee'] !== 'me' ? $filters['assignee'] : null, 'priority' => $filters['priority'], 'q' => $filters['q']]);
$filtersActive = $base !== [];
$returnTo = current_path() . ($_GET ? '?' . http_build_query($_GET) : '');
$tabIcons = ['today' => 'clock', 'overdue' => 'alert', 'week' => 'calendar', 'nodate' => 'list', 'done' => 'check', 'all' => 'layers'];
$emptyText = [
    'today'   => 'Τίποτα για σήμερα. Απολαύστε τον καφέ σας ☕',
    'overdue' => 'Καμία ληξιπρόθεσμη δραστηριότητα. Μπράβο!',
    'week'    => 'Δεν υπάρχουν προγραμματισμένες δραστηριότητες για τις επόμενες 7 ημέρες.',
    'nodate'  => 'Όλες οι ανοιχτές δραστηριότητες έχουν ημερομηνία.',
    'done'    => 'Δεν υπάρχουν ολοκληρωμένες δραστηριότητες.',
    'all'     => 'Δεν υπάρχουν δραστηριότητες ακόμα.',
];
$editBtn = static fn (array $a): string => '<a class="btn-icon act-edit" href="' . e(url("/crm/activities/{$a['id']}/edit", ['return' => $returnTo])) . '" title="Επεξεργασία">' . icon('edit', 14) . '</a>';
?>
<div class="page-header">
    <div>
        <h1>Δραστηριότητες</h1>
        <p class="subtitle">Κλήσεις, συναντήσεις, εργασίες και προθεσμίες · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span></p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/calendar') ?>"><?= icon('calendar', 16) ?> Ημερολόγιο</a>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary btn-icon-only" data-modal-open="#activity-modal" title="Νέα δραστηριότητα" aria-label="Νέα δραστηριότητα"><?= icon('plus', 16) ?></button>
        <?php endif; ?>
    </div>
</div>

<div class="segmented work-tabs">
    <?php foreach ($tabs as $key => $label): ?>
        <a class="<?= $tab === $key ? 'active' : '' ?><?= $key === 'overdue' && ($counts[$key] ?? 0) > 0 ? ' is-alert' : '' ?>" href="<?= e(url('/crm/activities', $base + ['tab' => $key])) ?>">
            <?= icon($tabIcons[$key], 14) ?> <?= e($label) ?> <span class="count"><?= (int) ($counts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/crm/activities') ?>">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Θέμα, επαφή, πελάτης, ευκαιρία…" data-autosubmit-delay>
        </div>
        <select class="input" name="type" data-autosubmit aria-label="Τύπος">
            <option value="">Όλοι οι τύποι</option>
            <?php foreach ($types as $k => [$l]): ?>
                <option value="<?= e($k) ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="input" name="assignee" data-autosubmit aria-label="Υπεύθυνος">
            <option value="me" <?= $filters['assignee'] === 'me' ? 'selected' : '' ?>>Δικές μου</option>
            <option value="all" <?= $filters['assignee'] === 'all' ? 'selected' : '' ?>>Όλες οι ορατές</option>
            <optgroup label="Μέλη">
                <?php foreach (tenant_members() as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $filters['assignee'] === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                <?php endforeach; ?>
            </optgroup>
        </select>
        <select class="input" name="priority" data-autosubmit aria-label="Προτεραιότητα">
            <option value="">Κάθε προτεραιότητα</option>
            <option value="high" <?= $filters['priority'] === 'high' ? 'selected' : '' ?>>Υψηλή</option>
            <option value="normal" <?= $filters['priority'] === 'normal' ? 'selected' : '' ?>>Κανονική</option>
            <option value="low" <?= $filters['priority'] === 'low' ? 'selected' : '' ?>>Χαμηλή</option>
        </select>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/crm/activities', ['tab' => $tab])) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <?php if ($groups): ?>
        <?php foreach ($groups as $g): ?>
            <section class="act-group<?= $g['overdue'] ? ' is-overdue' : '' ?>">
                <header class="act-group-head">
                    <span><?= e($g['label']) ?></span>
                    <span class="count"><?= count($g['items']) ?></span>
                </header>
                <ul class="activity-list">
                    <?php foreach ($g['items'] as $a): ?>
                        <?php
                        $html = partial('crm/partials/activity_item', ['a' => $a, 'canEdit' => $canEdit, 'canDelete' => $canDelete, 'showLinks' => true]);
                        if ($canEdit) {
                            $html = (string) preg_replace('#</li>\s*$#', $editBtn($a) . '</li>', $html);
                        }
                        echo $html;
                        ?>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="empty">
            <?= icon($tab === 'overdue' || $tab === 'today' ? 'check-square' : 'calendar', 32) ?>
            <h3><?= $filtersActive ? 'Δεν βρέθηκαν δραστηριότητες' : 'Όλα καθαρά!' ?></h3>
            <p class="muted"><?= e($filtersActive ? 'Δοκιμάστε άλλα φίλτρα ή άλλη καρτέλα.' : $emptyText[$tab]) ?></p>
            <?php if ($canCreate): ?>
                <button type="button" class="btn btn-primary" data-modal-open="#activity-modal"><?= icon('plus', 16) ?> Νέα δραστηριότητα</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?= pagination($page) ?>
</div>

<?= partial('crm/activities/_modal') ?>
