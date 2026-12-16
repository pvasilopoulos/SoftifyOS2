<?php
$co = $company;
$isEdit = !empty($co['id']);
$v = static fn (string $k, mixed $d = '') => old($k, $co[$k] ?? $d);
$revenue = $v('annual_revenue');
if ($revenue !== '' && $revenue !== null && is_numeric($revenue)) {
    $revenue = number_el($revenue, 2);
}
$cfHtml = App\Crm\CustomFields::formHtml('company', $cfValues);
$regSources = (can('crm.companies.create') || can('crm.companies.edit')) ? App\Integrations\Registry::available() : [];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($isEdit ? "/crm/companies/{$co['id']}" : '/crm/companies') ?>"><?= icon('back', 14) ?> <?= $isEdit ? 'Πίσω στον πελάτη' : 'Πελάτες' ?></a>
        <h1><?= e($title) ?></h1>
    </div>
</div>

<form method="post" action="<?= url($isEdit ? "/crm/companies/{$co['id']}" : '/crm/companies') ?>" class="grid grid-3-1">
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία πελάτη</h3></div>
            <?php if ($regSources): ?>
                <div class="card-body reg-fetch" data-registry-fetch data-url="<?= url('/crm/registry/lookup') ?>">
                    <div class="reg-fetch-bar">
                        <span class="small muted"><?= icon('database', 14) ?> Συμπληρώστε τον ΑΦΜ και αντλήστε τα στοιχεία από:</span>
                        <?php if (isset($regSources['aade'])): ?><button type="button" class="btn btn-ghost btn-sm" data-registry-src="aade">ΑΑΔΕ</button><?php endif; ?>
                        <?php if (isset($regSources['gemi'])): ?><button type="button" class="btn btn-ghost btn-sm" data-registry-src="gemi">ΓΕΜΗ</button><?php endif; ?>
                        <?php if (count($regSources) > 1): ?><button type="button" class="btn btn-ghost btn-sm" data-registry-src="both">ΑΑΔΕ + ΓΕΜΗ</button><?php endif; ?>
                    </div>
                    <div data-registry-out hidden></div>
                </div>
            <?php endif; ?>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="name">Επωνυμία <span class="req">*</span></label>
                    <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($v('name')) ?>" required maxlength="190" autofocus>
                    <?= field_error('name') ?>
                </div>
                <div class="field span-2">
                    <label for="trade_name">Διακριτικός τίτλος</label>
                    <input class="input<?= invalid('trade_name') ?>" id="trade_name" name="trade_name" value="<?= e($v('trade_name')) ?>" maxlength="190" placeholder="Το εμπορικό όνομα, αν διαφέρει από την επωνυμία">
                    <?= field_error('trade_name') ?>
                </div>
                <div class="field">
                    <label for="vat_number">ΑΦΜ</label>
                    <input class="input mono<?= invalid('vat_number') ?>" id="vat_number" name="vat_number" value="<?= e($v('vat_number')) ?>" maxlength="30" inputmode="numeric" placeholder="π.χ. 099999999">
                    <?= field_error('vat_number') ?>
                </div>
                <div class="field">
                    <label for="tax_office">ΔΟΥ</label>
                    <input class="input<?= invalid('tax_office') ?>" id="tax_office" name="tax_office" value="<?= e($v('tax_office')) ?>" maxlength="100" placeholder="π.χ. ΦΑΕ Αθηνών">
                    <?= field_error('tax_office') ?>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input<?= invalid('email') ?>" id="email" type="email" name="email" value="<?= e($v('email')) ?>" maxlength="190">
                    <?= field_error('email') ?>
                </div>
                <div class="field">
                    <label for="phone">Τηλέφωνο</label>
                    <input class="input<?= invalid('phone') ?>" id="phone" type="tel" name="phone" value="<?= e($v('phone')) ?>" maxlength="40">
                    <?= field_error('phone') ?>
                </div>
                <div class="field">
                    <label for="mobile">Κινητό</label>
                    <input class="input<?= invalid('mobile') ?>" id="mobile" type="tel" name="mobile" value="<?= e($v('mobile')) ?>" maxlength="40" placeholder="π.χ. 69xxxxxxxx">
                    <?= field_error('mobile') ?>
                </div>
                <div class="field">
                    <label for="website">Website</label>
                    <input class="input<?= invalid('website') ?>" id="website" name="website" value="<?= e($v('website')) ?>" maxlength="190" placeholder="https://www.example.gr" inputmode="url">
                    <?= field_error('website') ?>
                </div>
                <div class="field span-2">
                    <label for="address">Διεύθυνση</label>
                    <input class="input<?= invalid('address') ?>" id="address" name="address" value="<?= e($v('address')) ?>" maxlength="190" placeholder="Οδός και αριθμός">
                    <?= field_error('address') ?>
                </div>
                <div class="field">
                    <label for="city">Πόλη</label>
                    <input class="input<?= invalid('city') ?>" id="city" name="city" value="<?= e($v('city')) ?>" maxlength="100">
                    <?= field_error('city') ?>
                </div>
                <div class="field">
                    <label for="region_id">Νομός</label>
                    <select class="input" id="region_id" name="region_id"><?= list_options('region', (int) $v('region_id')) ?></select>
                </div>
                <div class="field">
                    <label for="postal_code">Ταχ. κώδικας</label>
                    <input class="input<?= invalid('postal_code') ?>" id="postal_code" name="postal_code" value="<?= e($v('postal_code')) ?>" maxlength="20">
                    <?= field_error('postal_code') ?>
                </div>
                <div class="field">
                    <label for="country">Χώρα</label>
                    <input class="input<?= invalid('country') ?>" id="country" name="country" value="<?= e($v('country')) ?>" maxlength="80">
                    <?= field_error('country') ?>
                </div>
                <div class="field">
                    <label for="employees">Εργαζόμενοι</label>
                    <input class="input<?= invalid('employees') ?>" id="employees" type="number" min="0" step="1" name="employees" value="<?= e($v('employees')) ?>">
                    <?= field_error('employees') ?>
                </div>
                <div class="field">
                    <label for="annual_revenue">Ετήσιος τζίρος</label>
                    <input class="input<?= invalid('annual_revenue') ?>" id="annual_revenue" name="annual_revenue" value="<?= e((string) $revenue) ?>" inputmode="decimal" placeholder="0,00" data-money>
                    <?= field_error('annual_revenue') ?>
                </div>
                <div class="field span-2">
                    <label for="description">Περιγραφή</label>
                    <textarea class="input<?= invalid('description') ?>" id="description" name="description" rows="4" placeholder="Δραστηριότητα, σημειώσεις, ιδιαιτερότητες…"><?= e($v('description')) ?></textarea>
                    <?= field_error('description') ?>
                </div>
            </div>
        </div>

        <details class="card reg-card" <?= ($v('gemi_number') || $v('legal_form') || $v('kad_code')) ? 'open' : '' ?>>
            <summary class="card-header"><h3><?= icon('database', 16) ?> Στοιχεία μητρώου</h3><span class="small muted">ΓΕΜΗ, νομική μορφή, ΚΑΔ</span></summary>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="gemi_number">Αρ. ΓΕΜΗ</label>
                    <input class="input mono<?= invalid('gemi_number') ?>" id="gemi_number" name="gemi_number" value="<?= e($v('gemi_number')) ?>" maxlength="20" inputmode="numeric">
                    <?= field_error('gemi_number') ?>
                </div>
                <div class="field">
                    <label for="legal_form">Νομική μορφή</label>
                    <input class="input<?= invalid('legal_form') ?>" id="legal_form" name="legal_form" value="<?= e($v('legal_form')) ?>" maxlength="150" placeholder="π.χ. ΑΕ, ΙΚΕ, Ατομική">
                    <?= field_error('legal_form') ?>
                </div>
                <div class="field">
                    <label for="kad_code">Κύριος ΚΑΔ</label>
                    <input class="input mono<?= invalid('kad_code') ?>" id="kad_code" name="kad_code" value="<?= e($v('kad_code')) ?>" maxlength="20" placeholder="π.χ. 62.01.00.00">
                    <?= field_error('kad_code') ?>
                </div>
                <div class="field">
                    <label for="kad_descr">Περιγραφή ΚΑΔ</label>
                    <input class="input<?= invalid('kad_descr') ?>" id="kad_descr" name="kad_descr" value="<?= e($v('kad_descr')) ?>" maxlength="255">
                    <?= field_error('kad_descr') ?>
                </div>
                <?php if ($isEdit && !empty($co['registry_synced_at'])): ?>
                    <p class="span-2 small muted" style="margin:0">Κατάσταση μητρώου: <strong><?= e($co['registry_status'] ?: '—') ?></strong> · τελευταίος έλεγχος <?= e(format_date($co['registry_synced_at'])) ?></p>
                <?php endif; ?>
            </div>
        </details>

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
                    <label for="industry_id">Κλάδος</label>
                    <select class="input" id="industry_id" name="industry_id"><?= list_options('industry', (int) $v('industry_id')) ?></select>
                </div>
                <div class="field">
                    <label for="source_id">Πηγή</label>
                    <select class="input" id="source_id" name="source_id"><?= list_options('source', (int) $v('source_id')) ?></select>
                </div>
                <div class="field">
                    <label for="owner_id">Υπεύθυνος</label>
                    <select class="input" id="owner_id" name="owner_id"><?= owner_options((int) $v('owner_id')) ?></select>
                </div>
                <div class="field">
                    <label>Ετικέτες</label>
                    <?= tags_field(old('tags', null) !== null ? array_map('trim', explode(',', (string) old('tags'))) : $tagNames, App\Crm\Tags::all()) ?>
                    <div class="help">Χωρίστε με κόμμα.</div>
                </div>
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
