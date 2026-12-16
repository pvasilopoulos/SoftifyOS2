<?php
/**
 * Modal «Νέα δραστηριότητα» → POST /crm/activities (ActivityController::store).
 * Ανοίγει με data-modal-open="#activity-modal" ή από το ημερολόγιο (JS, με προσυμπληρωμένη ημερομηνία).
 */
if (!can('crm.activities.create')) {
    return;
}
$types = activity_types();
$me = (int) auth()['id'];
$oldType = (string) old('type', 'task');
$oldType = isset($types[$oldType]) ? $oldType : 'task';
$hasErr = error_for('subject') || error_for('type') || error_for('due_at') || error_for('duration_min');
$durations = [15 => '15 λεπτά', 30 => '30 λεπτά', 45 => '45 λεπτά', 60 => '1 ώρα', 90 => '1,5 ώρα', 120 => '2 ώρες', 180 => '3 ώρες', 240 => '4 ώρες', 480 => 'Ολοήμερη'];
?>
<div class="modal" id="activity-modal" hidden>
    <form class="modal-box modal-form act-modal" method="post" action="<?= url('/crm/activities') ?>" data-activity-form>
        <?= csrf_field() ?>
        <div class="act-modal-head">
            <h3><?= icon('plus', 18) ?> Νέα δραστηριότητα</h3>
            <button type="button" class="btn-icon" data-modal-close title="Κλείσιμο"><?= icon('x', 16) ?></button>
        </div>

        <div class="type-picker" role="radiogroup" aria-label="Τύπος">
            <?php foreach ($types as $key => [$label, $ic, $color]): ?>
                <label style="--c:<?= e($color) ?>">
                    <input type="radio" name="type" value="<?= e($key) ?>" <?= $oldType === $key ? 'checked' : '' ?>>
                    <span><?= icon($ic, 15) ?> <?= e($label) ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="field">
            <label for="am_subject">Θέμα <span class="req">*</span></label>
            <input class="input<?= invalid('subject') ?>" id="am_subject" name="subject" value="<?= e(old('subject')) ?>" required maxlength="190" placeholder="π.χ. Κλήση για ανανέωση συμβολαίου" data-am-subject>
            <?= field_error('subject') ?>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="am_due">Ημερομηνία & ώρα</label>
                <input class="input<?= invalid('due_at') ?>" id="am_due" type="datetime-local" name="due_at" value="<?= e(old('due_at', date('Y-m-d\TH:00', strtotime('+1 day 10:00')))) ?>" data-am-due>
                <?= field_error('due_at') ?>
            </div>
            <div class="field">
                <label for="am_duration">Διάρκεια</label>
                <select class="input" id="am_duration" name="duration_min">
                    <option value="">—</option>
                    <?php foreach ($durations as $min => $label): ?>
                        <option value="<?= $min ?>" <?= (string) old('duration_min', '30') === (string) $min ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="am_assigned">Ανάθεση σε</label>
                <select class="input" id="am_assigned" name="assigned_to"><?= owner_options((int) old('assigned_to', $me), false) ?></select>
            </div>
            <div class="field">
                <label for="am_priority">Προτεραιότητα</label>
                <select class="input" id="am_priority" name="priority">
                    <?php foreach (['normal' => 'Κανονική', 'high' => 'Υψηλή', 'low' => 'Χαμηλή'] as $k => $l): ?>
                        <option value="<?= $k ?>" <?= old('priority', 'normal') === $k ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (can('crm.contacts.view')): ?>
                <div class="field">
                    <label>Επαφή</label>
                    <?= lookup_field('contact_id', 'contacts', null, null, ['id' => 'am_contact_id', 'placeholder' => 'Αναζήτηση επαφής…']) ?>
                </div>
            <?php endif; ?>
            <?php if (can('crm.companies.view')): ?>
                <div class="field">
                    <label>Πελάτης</label>
                    <?= lookup_field('company_id', 'companies', null, null, ['id' => 'am_company_id', 'placeholder' => 'Αναζήτηση πελάτη…']) ?>
                </div>
                <div class="field">
                    <label for="am_branch_id">Υποκατάστημα</label>
                    <?= branch_field([], null, false, '#am_company_id', 'am_branch_id') ?>
                </div>
            <?php endif; ?>
            <?php if (can('crm.deals.view')): ?>
                <div class="field span-2">
                    <label>Ευκαιρία</label>
                    <?= lookup_field('deal_id', 'deals', null, null, ['id' => 'am_deal_id', 'placeholder' => 'Αναζήτηση ευκαιρίας…']) ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="am_body">Λεπτομέρειες</label>
            <textarea class="input" id="am_body" name="body" rows="3" maxlength="5000" placeholder="Σημειώσεις, ατζέντα, σύνδεσμος συνάντησης…"><?= e(old('body')) ?></textarea>
        </div>

        <label class="check small"><input type="checkbox" name="done" value="1"> Έχει ήδη ολοκληρωθεί</label>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
        </div>
    </form>
</div>
<?php if ($hasErr): ?><span hidden data-auto-open="#activity-modal"></span><?php endif; ?>
