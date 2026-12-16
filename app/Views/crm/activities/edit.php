<?php
/**
 * @var array $a  @var array|null $contact  @var array|null $company  @var array|null $deal  @var array|null $creator  @var string $return
 */
$types = activity_types();
$v = static fn (string $k, mixed $d = '') => old($k, $a[$k] ?? $d);
$type = (string) $v('type', 'task');
$due = $v('due_at');
$dueValue = $due ? date('Y-m-d\TH:i', strtotime((string) $due)) : '';
$durations = [15 => '15 λεπτά', 30 => '30 λεπτά', 45 => '45 λεπτά', 60 => '1 ώρα', 90 => '1,5 ώρα', 120 => '2 ώρες', 180 => '3 ώρες', 240 => '4 ώρες', 480 => 'Ολοήμερη'];
$curDuration = (string) $v('duration_min');
if ($curDuration !== '' && !isset($durations[(int) $curDuration])) {
    $durations[(int) $curDuration] = $curDuration . ' λεπτά';
    ksort($durations);
}
$backUrl = $return !== '' ? $return : '/crm/activities';
$isDone = old('subject', null) !== null ? !empty(old('done')) : (bool) $a['done_at'];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= e(url($backUrl)) ?>"><?= icon('back', 14) ?> Πίσω</a>
        <h1><?= e($title) ?></h1>
        <p class="subtitle">
            <?= activity_icon($a['type'], 13) ?> <?= e($types[$a['type']][0] ?? $a['type']) ?>
            · Δημιουργήθηκε <?= e(time_ago($a['created_at'])) ?><?= $creator ? ' από ' . e($creator['name']) : '' ?>
            <?php if ($a['done_at'] && $a['type'] !== 'note'): ?> · <span class="badge badge-success"><?= icon('check', 11) ?> Ολοκληρώθηκε <?= e(format_date($a['done_at'], 'd/m/Y H:i')) ?></span><?php endif; ?>
        </p>
    </div>
</div>

<form method="post" action="<?= url("/crm/activities/{$a['id']}") ?>" class="grid grid-3-1">
    <?= csrf_field() ?>
    <input type="hidden" name="return" value="<?= e($return) ?>">
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Δραστηριότητα</h3></div>
            <div class="card-body stack">
                <div class="type-picker" role="radiogroup" aria-label="Τύπος">
                    <?php foreach ($types as $key => [$label, $ic, $color]): ?>
                        <label style="--c:<?= e($color) ?>">
                            <input type="radio" name="type" value="<?= e($key) ?>" <?= $type === $key ? 'checked' : '' ?>>
                            <span><?= icon($ic, 15) ?> <?= e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?= field_error('type') ?>
                <div class="field">
                    <label for="subject">Θέμα <span class="req">*</span></label>
                    <input class="input<?= invalid('subject') ?>" id="subject" name="subject" value="<?= e($v('subject')) ?>" required maxlength="190" autofocus>
                    <?= field_error('subject') ?>
                </div>
                <div class="field">
                    <label for="body">Λεπτομέρειες</label>
                    <textarea class="input<?= invalid('body') ?>" id="body" name="body" rows="5" maxlength="5000"><?= e($v('body')) ?></textarea>
                    <?= field_error('body') ?>
                </div>
                <div class="field">
                    <label for="outcome">Αποτέλεσμα</label>
                    <input class="input<?= invalid('outcome') ?>" id="outcome" name="outcome" value="<?= e($v('outcome')) ?>" maxlength="190" placeholder="π.χ. Συμφωνήσαμε νέα συνάντηση την Τρίτη">
                    <?= field_error('outcome') ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Συσχετίσεις</h3></div>
            <div class="card-body form-grid">
                <?php if (can('crm.contacts.view')): ?>
                    <div class="field">
                        <label>Επαφή</label>
                        <?= lookup_field('contact_id', 'contacts', $v('contact_id'), $contact['name'] ?? null, ['placeholder' => 'Αναζήτηση επαφής…']) ?>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="contact_id" value="<?= e($a['contact_id']) ?>">
                <?php endif; ?>
                <?php if (can('crm.companies.view')): ?>
                    <div class="field">
                        <label>Πελάτης</label>
                        <?= lookup_field('company_id', 'companies', $v('company_id'), $company['name'] ?? null, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    </div>
                    <div class="field span-2">
                        <label for="branch_id">Υποκατάστημα</label>
                        <?= branch_field($branches, $branchId, !empty($company)) ?>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="company_id" value="<?= e($a['company_id']) ?>">
                    <input type="hidden" name="branch_id" value="<?= e($a['branch_id'] ?? '') ?>">
                <?php endif; ?>
                <?php if (can('crm.deals.view')): ?>
                    <div class="field span-2">
                        <label>Ευκαιρία</label>
                        <?= lookup_field('deal_id', 'deals', $v('deal_id'), $deal['name'] ?? null, ['placeholder' => 'Αναζήτηση ευκαιρίας…']) ?>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="deal_id" value="<?= e($a['deal_id']) ?>">
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Προγραμματισμός</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="due_at">Ημερομηνία & ώρα</label>
                    <input class="input<?= invalid('due_at') ?>" id="due_at" type="datetime-local" name="due_at" value="<?= e($dueValue) ?>">
                    <?= field_error('due_at') ?>
                </div>
                <div class="field">
                    <label for="duration_min">Διάρκεια</label>
                    <select class="input" id="duration_min" name="duration_min">
                        <option value="">—</option>
                        <?php foreach ($durations as $min => $label): ?>
                            <option value="<?= (int) $min ?>" <?= $curDuration === (string) $min ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="assigned_to">Ανάθεση σε</label>
                    <select class="input" id="assigned_to" name="assigned_to"><?= owner_options($v('assigned_to') !== '' && $v('assigned_to') !== null ? (int) $v('assigned_to') : null, true, '— Χωρίς ανάθεση —') ?></select>
                </div>
                <div class="field">
                    <label for="priority">Προτεραιότητα</label>
                    <select class="input" id="priority" name="priority">
                        <?php foreach (['normal' => 'Κανονική', 'high' => 'Υψηλή', 'low' => 'Χαμηλή'] as $k => $l): ?>
                            <option value="<?= $k ?>" <?= $v('priority', 'normal') === $k ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="switch-row">
                    <span><strong>Ολοκληρώθηκε</strong><small>Οι σημειώσεις θεωρούνται πάντα ολοκληρωμένες</small></span>
                    <span class="switch"><input type="checkbox" name="done" value="1" <?= $isDone ? 'checked' : '' ?>><i></i></span>
                </label>
            </div>
            <div class="card-footer">
                <a class="btn btn-ghost" href="<?= e(url($backUrl)) ?>">Άκυρο</a>
                <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
            </div>
        </div>
    </div>
</form>
