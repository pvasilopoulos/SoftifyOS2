<?php
/**
 * Κοινό panel δραστηριοτήτων για επαφή / εταιρεία / ευκαιρία.
 * @var array $links     ['contact_id' => ?, 'company_id' => ?, 'deal_id' => ?]
 * @var array $timeline  App\Crm\Timeline::activities(...)
 */
$types = activity_types();
$canCreate = can('crm.activities.create');
$canEdit = can('crm.activities.edit');
$canDelete = can('crm.activities.delete');
$me = (int) auth()['id'];
?>
<?php if ($canCreate): ?>
<form class="card activity-composer" method="post" action="<?= url('/crm/activities') ?>" data-composer>
    <?= csrf_field() ?>
    <?php foreach ($links as $k => $v): ?><?php if ($v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= (int) $v ?>"><?php endif; ?><?php endforeach; ?>
    <input type="hidden" name="type" value="note" data-composer-type>
    <div class="composer-tabs">
        <?php foreach ($types as $key => [$label, $ic, $color]): ?>
            <button type="button" class="<?= $key === 'note' ? 'active' : '' ?>" data-composer-tab="<?= e($key) ?>" style="--c:<?= e($color) ?>"><?= icon($ic, 15) ?> <?= e($label) ?></button>
        <?php endforeach; ?>
    </div>
    <div class="card-body stack">
        <input class="input" name="subject" placeholder="Θέμα…" required maxlength="190" data-composer-subject>
        <textarea class="input" name="body" rows="2" placeholder="Λεπτομέρειες (προαιρετικά)…"></textarea>
        <div class="composer-row" data-composer-sched hidden>
            <label class="field-inline"><?= icon('calendar', 14) ?><input class="input input-sm" type="datetime-local" name="due_at" value="<?= e(date('Y-m-d\TH:00', strtotime('+1 day 10:00'))) ?>"></label>
            <select class="input input-sm" name="assigned_to" title="Ανάθεση σε"><?= owner_options($me, false) ?></select>
            <select class="input input-sm" name="priority" title="Προτεραιότητα">
                <option value="normal">Κανονική</option><option value="high">Υψηλή</option><option value="low">Χαμηλή</option>
            </select>
            <label class="check small"><input type="checkbox" name="done" value="1"> Ήδη ολοκληρώθηκε</label>
        </div>
        <div class="composer-actions"><button class="btn btn-primary btn-sm"><?= icon('plus', 14) ?> <span data-composer-label>Προσθήκη σημείωσης</span></button></div>
    </div>
</form>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Επόμενα βήματα <span class="count"><?= count($timeline['open']) ?></span></h3></div>
    <?php if ($timeline['open']): ?>
        <ul class="activity-list">
            <?php foreach ($timeline['open'] as $a): ?>
                <?= partial('crm/partials/activity_item', ['a' => $a, 'canEdit' => $canEdit, 'canDelete' => $canDelete]) ?>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="empty small"><?= icon('check-square', 24) ?><p class="muted">Καμία ανοιχτή δραστηριότητα. Προγραμματίστε το επόμενο βήμα!</p></div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header"><h3>Ιστορικό δραστηριοτήτων <span class="count"><?= count($timeline['done']) ?></span></h3></div>
    <?php if ($timeline['done']): ?>
        <ul class="activity-list">
            <?php foreach ($timeline['done'] as $a): ?>
                <?= partial('crm/partials/activity_item', ['a' => $a, 'canEdit' => $canEdit, 'canDelete' => $canDelete]) ?>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="empty small"><p class="muted">Δεν υπάρχει ιστορικό ακόμα.</p></div>
    <?php endif; ?>
</div>
