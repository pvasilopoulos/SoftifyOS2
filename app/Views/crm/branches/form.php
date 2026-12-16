<?php
/**
 * Σελίδα δημιουργίας / επεξεργασίας υποκαταστήματος.
 * @var string $heading  @var array $branch  @var array $co  @var array $contacts  @var array $cfValues
 */
$br = $branch;
$isEdit = !empty($br['id']);
$hasOld = (bool) App\Core\Session::getFlash('_old', []);
$v = static fn (string $k, mixed $d = '') => old($k, $br[$k] ?? $d);
// Checkbox: μετά από αποτυχημένη υποβολή μετράει ό,τι στάλθηκε
$checked = static fn (string $k, int $d) => ($hasOld ? old($k, '') !== '' : (bool) ($br[$k] ?? $d)) ? 'checked' : '';
$action = $isEdit ? "/crm/branches/{$br['id']}" : "/crm/companies/{$co['id']}/branches";
$back = $isEdit ? "/crm/branches/{$br['id']}" : "/crm/companies/{$co['id']}#branches";
$cfHtml = App\Crm\CustomFields::formHtml('branch', $cfValues);
$selContact = (int) $v('contact_id', 0);
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($back) ?>"><?= icon('back', 14) ?> <?= $isEdit ? 'Πίσω στο υποκατάστημα' : e($co['name']) ?></a>
        <h1><?= e($heading) ?></h1>
        <p class="muted">Πελάτης: <a href="<?= url("/crm/companies/{$co['id']}") ?>"><?= e($co['name']) ?></a></p>
    </div>
</div>

<form method="post" action="<?= url($action) ?>" class="grid grid-3-1">
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3><?= icon('building', 16) ?> Στοιχεία υποκαταστήματος</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="name">Ονομασία <span class="req">*</span></label>
                    <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($v('name')) ?>" required maxlength="150" placeholder="π.χ. Κατάστημα Γλυφάδας" <?= $isEdit ? '' : 'autofocus' ?>>
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="trade_name">Διακριτικός τίτλος</label>
                    <input class="input<?= invalid('trade_name') ?>" id="trade_name" name="trade_name" value="<?= e($v('trade_name')) ?>" maxlength="150" placeholder="π.χ. Glyfada Store">
                    <?= field_error('trade_name') ?>
                </div>
                <div class="field">
                    <label for="code">Κωδικός</label>
                    <input class="input mono<?= invalid('code') ?>" id="code" name="code" value="<?= e($v('code')) ?>" maxlength="40" placeholder="π.χ. ΥΠ-02">
                    <?= field_error('code') ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3><?= icon('globe', 16) ?> Διεύθυνση &amp; επικοινωνία</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="address">Διεύθυνση</label>
                    <input class="input<?= invalid('address') ?>" id="address" name="address" value="<?= e($v('address')) ?>" maxlength="190" placeholder="Οδός και αριθμός">
                    <?= field_error('address') ?>
                </div>
                <div class="field">
                    <label for="city">Πόλη</label>
                    <input class="input<?= invalid('city') ?>" id="city" name="city" value="<?= e($v('city')) ?>" maxlength="100">
                </div>
                <div class="field">
                    <label for="postal_code">ΤΚ</label>
                    <input class="input<?= invalid('postal_code') ?>" id="postal_code" name="postal_code" value="<?= e($v('postal_code')) ?>" maxlength="20">
                </div>
                <div class="field">
                    <label for="region_id">Νομός</label>
                    <select class="input" id="region_id" name="region_id"><?= list_options('region', (int) $v('region_id', 0)) ?></select>
                </div>
                <div class="field">
                    <label for="country">Χώρα</label>
                    <input class="input" id="country" name="country" value="<?= e($v('country', 'Ελλάδα')) ?>" maxlength="80">
                </div>
                <div class="field">
                    <label for="phone">Τηλέφωνο</label>
                    <input class="input<?= invalid('phone') ?>" id="phone" type="tel" name="phone" value="<?= e($v('phone')) ?>" maxlength="40">
                    <?= field_error('phone') ?>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input<?= invalid('email') ?>" id="email" type="email" name="email" value="<?= e($v('email')) ?>" maxlength="190">
                    <?= field_error('email') ?>
                </div>
                <div class="field span-2">
                    <label for="opening_hours">Ωράριο</label>
                    <input class="input" id="opening_hours" name="opening_hours" value="<?= e($v('opening_hours')) ?>" maxlength="190" placeholder="π.χ. Δε–Πα 09:00–17:00">
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><?= icon('calendar', 16) ?> Λειτουργία &amp; σύμβαση</h3>
                <span class="muted small">Οι χώροι παίρνουν αυτές τις τιμές, εκτός αν οριστούν ξεχωριστά</span>
            </div>
            <div class="card-body form-grid">
                <?= partial('crm/branches/_ops_fields', ['vals' => $br, 'parent' => null, 'heading' => false, 'useOld' => true]) ?>
            </div>
        </div>

        <?php if ($cfHtml): ?>
            <div class="card">
                <div class="card-header"><h3>Επιπλέον πεδία</h3><?php if (can('crm.customize')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/settings#fields') ?>"><?= icon('settings', 14) ?> Διαχείριση</a><?php endif; ?></div>
                <div class="card-body form-grid"><?= $cfHtml ?></div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><h3><?= icon('note', 16) ?> Σημειώσεις</h3></div>
            <div class="card-body">
                <textarea class="input" id="notes" name="notes" rows="4" aria-label="Σημειώσεις"><?= e($v('notes')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Ρυθμίσεις</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="contact_id">Υπεύθυνος επικοινωνίας</label>
                    <select class="input" id="contact_id" name="contact_id">
                        <option value="">— Κανένας —</option>
                        <?php foreach ($contacts as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $selContact === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?><?= $c['job_title'] ? ' · ' . e($c['job_title']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$contacts): ?><div class="help">Ο πελάτης δεν έχει ακόμα επαφές.</div><?php endif; ?>
                </div>
                <label class="check"><input type="checkbox" name="is_headquarters" value="1" <?= $checked('is_headquarters', 0) ?>> Κεντρικό / έδρα</label>
                <label class="check"><input type="checkbox" name="active" value="1" <?= $checked('active', 1) ?>> Ενεργό</label>
            </div>
        </div>
        <div class="card sticky-footer">
            <div class="card-body stack">
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
                <a class="btn btn-ghost btn-block" href="<?= url($back) ?>">Άκυρο</a>
            </div>
        </div>
    </div>
</form>
