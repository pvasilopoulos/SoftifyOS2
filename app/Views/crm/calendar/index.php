<?php
/** @var string $assignee  @var string $scopeLabel */
$types = activity_types();
$canCreate = can('crm.activities.create');
$canEdit = can('crm.activities.edit');
?>
<div class="page-header">
    <div>
        <h1>Ημερολόγιο</h1>
        <p class="subtitle">Οι δραστηριότητές σας ανά ημέρα · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span></p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/activities') ?>"><?= icon('list', 16) ?> Λίστα</a>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary btn-icon-only" data-cal-new title="Νέα δραστηριότητα" aria-label="Νέα δραστηριότητα"><?= icon('plus', 16) ?></button>
        <?php endif; ?>
    </div>
</div>

<div class="card cal" data-calendar
     data-feed="<?= e(url('/crm/calendar/feed')) ?>"
     data-can-create="<?= $canCreate ? '1' : '0' ?>"
     data-can-edit="<?= $canEdit ? '1' : '0' ?>">
    <div class="cal-toolbar">
        <div class="cal-nav">
            <button type="button" class="btn btn-ghost btn-sm btn-icon-only" data-cal-prev title="Προηγούμενο" aria-label="Προηγούμενο">‹</button>
            <button type="button" class="btn btn-ghost btn-sm" data-cal-today>Σήμερα</button>
            <button type="button" class="btn btn-ghost btn-sm btn-icon-only" data-cal-next title="Επόμενο" aria-label="Επόμενο">›</button>
            <h2 class="cal-title" data-cal-title aria-live="polite"></h2>
            <span class="cal-spinner" data-cal-loading hidden></span>
        </div>
        <div class="cal-tools">
            <select class="input input-sm" data-cal-assignee aria-label="Υπεύθυνος">
                <option value="all" <?= $assignee === 'all' ? 'selected' : '' ?>>Όλες οι ορατές</option>
                <option value="me" <?= $assignee === 'me' ? 'selected' : '' ?>>Δικές μου</option>
                <optgroup label="Μέλη">
                    <?php foreach (tenant_members() as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= $assignee === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            </select>
            <div class="seg-btns" role="group" aria-label="Προβολή">
                <button type="button" data-cal-view="month" class="active">Μήνας</button>
                <button type="button" data-cal-view="week">Εβδομάδα</button>
            </div>
        </div>
    </div>
    <div class="cal-legend">
        <?php foreach ($types as $k => [$label, , $color]): ?>
            <?php if ($k !== 'note'): ?><span><i style="background:<?= e($color) ?>"></i><?= e($label) ?></span><?php endif; ?>
        <?php endforeach; ?>
        <?php if ($canEdit): ?><span class="muted cal-hint"><?= icon('drag', 12) ?> Σύρετε μια δραστηριότητα σε άλλη ημέρα για μεταφορά</span><?php endif; ?>
    </div>
    <div class="cal-body" data-cal-grid></div>
</div>

<div class="cal-pop" data-cal-pop hidden role="dialog" aria-modal="false"></div>

<?= partial('crm/activities/_modal') ?>
