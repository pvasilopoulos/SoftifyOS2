<?php
$c = $contact;
$isEdit = !empty($c['id']);
$v = static fn (string $k, mixed $d = '') => old($k, $c[$k] ?? $d);
$cfHtml = App\Crm\CustomFields::formHtml('contact', $cfValues);
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($isEdit ? "/crm/contacts/{$c['id']}" : '/crm/contacts') ?>"><?= icon('back', 14) ?> <?= $isEdit ? 'Πίσω στην επαφή' : 'Επαφές' ?></a>
        <h1><?= e($title) ?></h1>
    </div>
</div>

<form method="post" action="<?= url($isEdit ? "/crm/contacts/{$c['id']}" : '/crm/contacts') ?>" class="grid grid-3-1">
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία επαφής</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="first_name">Όνομα <span class="req">*</span></label>
                    <input class="input<?= invalid('first_name') ?>" id="first_name" name="first_name" value="<?= e($v('first_name')) ?>" required maxlength="100" autofocus>
                    <?= field_error('first_name') ?>
                </div>
                <div class="field">
                    <label for="last_name">Επώνυμο</label>
                    <input class="input<?= invalid('last_name') ?>" id="last_name" name="last_name" value="<?= e($v('last_name')) ?>" maxlength="100">
                    <?= field_error('last_name') ?>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input<?= invalid('email') ?>" id="email" type="email" name="email" value="<?= e($v('email')) ?>" maxlength="190">
                    <?= field_error('email') ?>
                </div>
                <div class="field">
                    <label for="job_title">Θέση</label>
                    <input class="input" id="job_title" name="job_title" value="<?= e($v('job_title')) ?>" maxlength="100" placeholder="π.χ. Διευθυντής Πωλήσεων">
                </div>
                <div class="field">
                    <label for="phone">Τηλέφωνο</label>
                    <input class="input" id="phone" type="tel" name="phone" value="<?= e($v('phone')) ?>" maxlength="40">
                </div>
                <div class="field">
                    <label for="mobile">Κινητό</label>
                    <input class="input" id="mobile" type="tel" name="mobile" value="<?= e($v('mobile')) ?>" maxlength="40">
                </div>
                <div class="field span-2">
                    <label>Πελάτης</label>
                    <?= lookup_field('company_id', 'companies', $v('company_id'), $company['name'] ?? null, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    <?= field_error('company_id') ?>
                </div>
                <div class="field">
                    <label for="address">Διεύθυνση</label>
                    <input class="input" id="address" name="address" value="<?= e($v('address')) ?>" maxlength="190">
                </div>
                <div class="field">
                    <label for="city">Πόλη</label>
                    <input class="input" id="city" name="city" value="<?= e($v('city')) ?>" maxlength="100">
                </div>
                <div class="field">
                    <label for="birthday">Γενέθλια</label>
                    <input class="input<?= invalid('birthday') ?>" id="birthday" type="date" name="birthday" value="<?= e($v('birthday')) ?>">
                    <?= field_error('birthday') ?>
                </div>
                <div class="field span-2">
                    <label for="notes">Σημειώσεις</label>
                    <textarea class="input" id="notes" name="notes" rows="4"><?= e($v('notes')) ?></textarea>
                </div>
            </div>
        </div>

        <?php if ($cfHtml): ?>
            <div class="card">
                <div class="card-header"><h3>Επιπλέον πεδία</h3><?php if (can('crm.customize')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/settings#fields') ?>"><?= icon('settings', 14) ?> Διαχείριση</a><?php endif; ?></div>
                <div class="card-body form-grid"><?= $cfHtml ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Κατηγοριοποίηση</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="lifecycle">Κύκλος ζωής</label>
                    <select class="input" id="lifecycle" name="lifecycle">
                        <?php foreach (lifecycle_options() as $k => [$label]): ?>
                            <option value="<?= e($k) ?>" <?= $v('lifecycle', 'lead') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="owner_id">Υπεύθυνος</label>
                    <select class="input" id="owner_id" name="owner_id"><?= owner_options((int) $v('owner_id')) ?></select>
                </div>
                <div class="field">
                    <label for="source_id">Πηγή</label>
                    <select class="input" id="source_id" name="source_id"><?= list_options('source', (int) $v('source_id')) ?></select>
                </div>
                <div class="field">
                    <label for="lead_score">Lead score <span class="muted small" data-range-out="lead_score"><?= (int) $v('lead_score', 0) ?></span></label>
                    <input type="range" id="lead_score" name="lead_score" min="0" max="100" step="5" value="<?= (int) $v('lead_score', 0) ?>" data-range>
                </div>
                <div class="field">
                    <label>Ετικέτες</label>
                    <?= tags_field(old('tags', null) !== null ? array_map('trim', explode(',', (string) old('tags'))) : $tagNames, App\Crm\Tags::all()) ?>
                    <div class="help">Χωρίστε με κόμμα.</div>
                </div>
                <label class="switch-row">
                    <span>Να μην γίνεται επικοινωνία<small>GDPR / opt-out</small></span>
                    <span class="switch"><input type="checkbox" name="do_not_contact" value="1" <?= $v('do_not_contact') ? 'checked' : '' ?>><i></i></span>
                </label>
            </div>
        </div>
        <div class="card sticky-footer">
            <div class="card-body stack">
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
                <?php if (!$isEdit): ?><button class="btn btn-ghost btn-block" name="_next" value="new">Δημιουργία & νέα</button><?php endif; ?>
            </div>
        </div>
    </div>
</form>
