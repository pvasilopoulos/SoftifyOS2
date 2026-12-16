<?php
/** @var array $product @var array $types */
$p = $product;
$isEdit = !empty($p['id']);
$v = static fn (string $k, mixed $d = '') => old($k, $p[$k] ?? $d);
$fmt = static fn ($n) => $n === null || $n === '' ? '' : number_format((float) $n, 2, ',', '');
$rate = (float) ($p['vat_rate'] ?? 24);
$isStd = in_array($rate, [24.0, 13.0, 6.0, 0.0], true);
$vatChoice = (string) old('vat_choice', $isStd ? (string) (int) $rate : 'custom');
$priceVal = old('price', null) ?? $fmt($p['price'] ?? null);
$costVal = old('cost', null) ?? $fmt($p['cost'] ?? null);
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/products') ?>"><?= icon('back', 14) ?> Προϊόντα</a>
        <h1><?= e($title) ?></h1>
    </div>
</div>

<form method="post" action="<?= url($isEdit ? "/crm/products/{$p['id']}" : '/crm/products') ?>" class="grid grid-3-1" data-product-form data-currency="<?= e(tenant_setting('currency', 'EUR')) ?>">
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Βασικά στοιχεία</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label>Τύπος</label>
                    <div class="radio-cards product-types">
                        <?php foreach ($types as $key => [$label, $color, $ic]): ?>
                            <label class="radio-card" style="--c:<?= e($color) ?>">
                                <input type="radio" name="type" value="<?= e($key) ?>" <?= $v('type', 'service') === $key ? 'checked' : '' ?>>
                                <span><span class="product-icon" style="--c:<?= e($color) ?>"><?= icon($ic, 16) ?></span> <?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?= field_error('type') ?>
                </div>
                <div class="field">
                    <label for="name">Όνομα <span class="req">*</span></label>
                    <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($v('name')) ?>" required maxlength="190" autofocus>
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="sku">Κωδικός (SKU)</label>
                    <input class="input mono<?= invalid('sku') ?>" id="sku" name="sku" value="<?= e($v('sku')) ?>" maxlength="50" placeholder="π.χ. SRV-001">
                    <?= field_error('sku') ?>
                </div>
                <div class="field span-2">
                    <label for="description">Περιγραφή</label>
                    <textarea class="input<?= invalid('description') ?>" id="description" name="description" rows="3" maxlength="5000" placeholder="Εμφανίζεται ως βοηθητικό κείμενο στη γραμμή εγγράφου"><?= e($v('description')) ?></textarea>
                    <?= field_error('description') ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Τιμολόγηση</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="price">Τιμή μονάδας (χωρίς ΦΠΑ) <span class="req">*</span></label>
                    <div class="input-affix">
                        <input class="input text-right<?= invalid('price') ?>" id="price" name="price" value="<?= e($priceVal) ?>" inputmode="decimal" required data-money data-price-input placeholder="0,00">
                        <span><?= e(tenant_setting('currency', 'EUR') === 'EUR' ? '€' : tenant_setting('currency', 'EUR')) ?></span>
                    </div>
                    <?= field_error('price') ?>
                </div>
                <div class="field">
                    <label for="unit">Μονάδα μέτρησης</label>
                    <input class="input" id="unit" name="unit" value="<?= e($v('unit', 'τεμ.')) ?>" maxlength="20" list="unit-list">
                    <datalist id="unit-list">
                        <?php foreach (['τεμ.', 'ώρα', 'ημέρα', 'μήνας', 'έτος', 'kg', 'm', 'm²', 'λίτρο', 'πακέτο', 'άδεια', 'project'] as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="field">
                    <label for="vat_choice">Συντελεστής ΦΠΑ</label>
                    <select class="input" id="vat_choice" name="vat_choice" data-vat-choice>
                        <?php foreach (['24' => '24% (κανονικός)', '13' => '13% (μειωμένος)', '6' => '6% (υπερμειωμένος)', '0' => '0% (απαλλαγή)', 'custom' => 'Άλλος…'] as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $vatChoice === (string) $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('vat_choice') ?>
                </div>
                <div class="field" data-vat-custom <?= $vatChoice === 'custom' ? '' : 'hidden' ?>>
                    <label for="vat_custom">Άλλος συντελεστής (%)</label>
                    <input class="input text-right<?= invalid('vat_custom') ?>" id="vat_custom" name="vat_custom" value="<?= e(old('vat_custom', $isStd ? '' : App\Crm\Billing::rateLabel($rate))) ?>" inputmode="decimal" placeholder="π.χ. 17">
                    <?= field_error('vat_custom') ?>
                </div>
                <div class="field">
                    <label for="cost">Κόστος μονάδας</label>
                    <div class="input-affix">
                        <input class="input text-right<?= invalid('cost') ?>" id="cost" name="cost" value="<?= e($costVal) ?>" inputmode="decimal" data-money data-cost-input placeholder="προαιρετικό">
                        <span><?= e(tenant_setting('currency', 'EUR') === 'EUR' ? '€' : tenant_setting('currency', 'EUR')) ?></span>
                    </div>
                    <?= field_error('cost') ?>
                    <div class="help">Για τον υπολογισμό περιθωρίου κέρδους. Δεν εμφανίζεται σε έγγραφα.</div>
                </div>
                <div class="field">
                    <label>Προεπισκόπηση</label>
                    <div class="price-preview" data-price-preview>
                        <div><span>Τελική τιμή (με ΦΠΑ)</span><strong data-pv-gross>—</strong></div>
                        <div><span>Περιθώριο</span><strong data-pv-margin>—</strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Κατάσταση</h3></div>
            <div class="card-body stack">
                <label class="switch-row">
                    <span>Ενεργό<small>Τα ανενεργά δεν εμφανίζονται στην αναζήτηση εγγράφων</small></span>
                    <span class="switch"><input type="checkbox" name="active" value="1" <?= $v('active', 1) ? 'checked' : '' ?>><i></i></span>
                </label>
                <?php if ($isEdit && !empty($usage)): ?>
                    <div class="note-box small"><?= icon('file', 14) ?> Χρησιμοποιείται σε <strong><?= (int) $usage ?></strong> γραμμές εγγράφων. Οι αλλαγές τιμής δεν επηρεάζουν υπάρχοντα έγγραφα.</div>
                <?php endif; ?>
            </div>
        </div>
        <div class="card sticky-footer">
            <div class="card-body stack">
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
                <?php if (!$isEdit): ?><button class="btn btn-ghost btn-block" name="_next" value="new">Δημιουργία & νέο</button><?php endif; ?>
                <a class="btn btn-ghost btn-block" href="<?= url('/crm/products') ?>">Άκυρο</a>
            </div>
        </div>
    </div>
</form>
