<?php
/**
 * @var string $type @var string $base @var array $doc @var array $items @var array $productNames
 * @var ?array $company @var ?array $contact @var ?array $deal @var ?string $nextNumber
 * @var array $vatRates @var array $units @var string $defaultUnit @var ?float $maxDiscount @var bool $requireCompany @var string $cfHtml
 */
use App\Crm\Billing;

$isQuote = $type === 'quote';
$isEdit = !empty($doc['id']);
$v = static fn (string $k, mixed $d = '') => old($k, $doc[$k] ?? $d);
$currency = (string) $v('currency', tenant_setting('currency', 'EUR'));
$defaultVat = App\Crm\BillingSettings::get('default_vat');
$vatRates ??= App\Crm\BillingSettings::vatRates();
$defaultUnit ??= 'τεμ.';

/** Αριθμός για input: ελληνική υποδιαστολή, χωρίς διαχωριστικό χιλιάδων, χωρίς περιττά μηδενικά */
$numIn = static function (mixed $n, int $maxDec): string {
    if ($n === null || $n === '') {
        return '';
    }
    if (is_string($n) && preg_match('/,/', $n)) {
        return $n; // ήδη σε μορφή χρήστη (old input)
    }
    $s = number_format((float) $n, $maxDec, ',', '');
    return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
};
$priceIn = static function (mixed $n) use ($numIn): string {
    if ($n === null || $n === '') {
        return '';
    }
    return is_string($n) && str_contains($n, ',') ? $n : number_format((float) $n, 2, ',', '');
};

$renderRow = static function (string $key, array $it) use ($productNames, $numIn, $priceIn, $defaultVat, $vatRates, $defaultUnit, $maxDiscount): string {
    $pid = (int) ($it['product_id'] ?? 0) ?: null;
    $vat = (string) ($it['vat_rate'] ?? $defaultVat);
    $vatF = (float) str_replace(',', '.', $vat);
    $opts = '';
    $std = $vatRates;
    foreach ($std as $r) {
        $opts .= '<option value="' . e($r) . '"' . ((float) $r === $vatF ? ' selected' : '') . '>' . e(Billing::rateLabel($r)) . '%</option>';
    }
    if (!in_array($vatF, array_map('floatval', $std), true)) {
        $opts .= '<option value="' . e(Billing::fix($vatF, 2)) . '" selected>' . e(Billing::rateLabel($vatF)) . '%</option>';
    }
    $n = 'items[' . $key . ']';
    ob_start(); ?>
    <div class="li-row" data-item-row data-key="<?= e($key) ?>">
        <div class="li-handle" draggable="true" data-drag-handle title="Σύρετε για αλλαγή σειράς"><?= icon('drag', 16) ?></div>
        <div class="li-desc">
            <?= lookup_field($n . '[product_id]', 'products', $pid, $pid ? ($productNames[$pid] ?? null) : null, ['placeholder' => 'Από τιμοκατάλογο (προαιρετικό)…']) ?>
            <textarea class="input li-description" name="<?= e($n) ?>[description]" rows="1" maxlength="500" placeholder="Περιγραφή γραμμής *" data-li="description" data-autogrow><?= e($it['description'] ?? '') ?></textarea>
        </div>
        <label class="li-cell li-qty"><span class="li-label">Ποσότητα</span>
            <input class="input text-right" name="<?= e($n) ?>[quantity]" value="<?= e($numIn($it['quantity'] ?? '1', 3)) ?>" inputmode="decimal" autocomplete="off" data-li="quantity" data-dec="3"></label>
        <label class="li-cell li-unit"><span class="li-label">Μονάδα</span>
            <input class="input" name="<?= e($n) ?>[unit]" value="<?= e($it['unit'] ?? $defaultUnit) ?>" maxlength="20" data-li="unit" list="doc-units"></label>
        <label class="li-cell li-price"><span class="li-label">Τιμή μον.</span>
            <input class="input text-right" name="<?= e($n) ?>[unit_price]" value="<?= e($priceIn($it['unit_price'] ?? '')) ?>" inputmode="decimal" autocomplete="off" placeholder="0,00" data-li="unit_price" data-dec="2"></label>
        <label class="li-cell li-disc"><span class="li-label">Έκπτ. %</span>
            <input class="input text-right" name="<?= e($n) ?>[discount_pct]" value="<?= e($numIn($it['discount_pct'] ?? '0', 2)) ?>" inputmode="decimal" autocomplete="off" data-li="discount_pct" data-dec="2"<?= $maxDiscount !== null ? ' data-max="' . e((string) $maxDiscount) . '" title="Μέγιστη έκπτωση ' . e(Billing::rateLabel($maxDiscount)) . '%"' : '' ?>></label>
        <label class="li-cell li-vat"><span class="li-label">ΦΠΑ</span>
            <select class="input" name="<?= e($n) ?>[vat_rate]" data-li="vat_rate"><?= $opts ?></select></label>
        <div class="li-cell li-total"><span class="li-label">Σύνολο</span>
            <strong class="money" data-li-total>—</strong><small class="muted money" data-li-net></small></div>
        <div class="li-actions">
            <button type="button" class="li-btn" data-li-up title="Μετακίνηση πάνω" aria-label="Μετακίνηση πάνω"><?= icon('chevron', 14) ?></button>
            <button type="button" class="li-btn li-down" data-li-down title="Μετακίνηση κάτω" aria-label="Μετακίνηση κάτω"><?= icon('chevron', 14) ?></button>
            <button type="button" class="li-btn li-remove" data-li-remove title="Αφαίρεση γραμμής" aria-label="Αφαίρεση γραμμής"><?= icon('trash', 14) ?></button>
        </div>
    </div>
    <?php return (string) ob_get_clean();
};

if (!$items) {
    $items = [['quantity' => '1', 'unit' => $defaultUnit, 'discount_pct' => '0', 'vat_rate' => $defaultVat]];
}
// Αρχικά σύνολα από τον server (χωρίς JS)· η JS τα ξαναϋπολογίζει ζωντανά
$calc = Billing::calculate(array_map(static fn ($i) => [
    'quantity' => $i['quantity'] ?? 1, 'unit_price' => $i['unit_price'] ?? 0, 'discount_pct' => $i['discount_pct'] ?? 0, 'vat_rate' => $i['vat_rate'] ?? 0,
], $items));
$action = $isEdit ? "{$base}/{$doc['id']}" : $base;
$back = $isEdit ? "{$base}/{$doc['id']}" : $base;
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($back) ?>"><?= icon('back', 14) ?> <?= $isEdit ? ($isQuote ? 'Πίσω στην προσφορά' : 'Πίσω στο τιμολόγιο') : ($isQuote ? 'Προσφορές' : 'Τιμολόγια') ?></a>
        <h1><?= e($title) ?></h1>
        <?php if ($isEdit && ($doc['status'] ?? '') === 'sent'): ?>
            <p class="subtitle"><span class="badge badge-warning"><?= icon('alert', 12) ?> Η προσφορά έχει σταλεί· με την αποθήκευση θα επανέλθει σε «Πρόχειρη».</span></p>
        <?php endif; ?>
    </div>
</div>

<form method="post" action="<?= url($action) ?>" class="grid grid-3-1 doc-form" data-doc-form data-currency="<?= e($currency) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3><?= icon('building', 16) ?> Πελάτης</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label>Πελάτης<?= !empty($requireCompany) ? ' <span class="req">*</span>' : '' ?></label>
                    <?= lookup_field('company_id', 'companies', $company['id'] ?? null, $company['name'] ?? null, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    <?= field_error('company_id') ?>
                </div>
                <div class="field">
                    <label for="branch_id">Υποκατάστημα</label>
                    <?= branch_field($branches, $branchId, !empty($company)) ?>
                    <?= field_error('branch_id') ?>
                </div>
                <div class="field">
                    <label>Επαφή</label>
                    <?= lookup_field('contact_id', 'contacts', $contact['id'] ?? null, $contact['name'] ?? null, ['placeholder' => 'Αναζήτηση επαφής…', 'filter' => ['company_id' => '#company_id']]) ?>
                    <?= field_error('contact_id') ?>
                </div>
                <div class="field">
                    <label>Ευκαιρία</label>
                    <?= lookup_field('deal_id', 'deals', $deal['id'] ?? null, $deal['name'] ?? null, ['placeholder' => 'Σύνδεση με ευκαιρία…']) ?>
                    <?= field_error('deal_id') ?>
                </div>
                <div class="field span-2">
                    <label for="title">Τίτλος / θέμα</label>
                    <input class="input<?= invalid('title') ?>" id="title" name="title" value="<?= e($v('title')) ?>" maxlength="190" placeholder="<?= $isQuote ? 'π.χ. Ανάπτυξη e-shop' : 'π.χ. Υπηρεσίες Ιανουαρίου' ?>">
                    <?= field_error('title') ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><?= icon('list', 16) ?> Γραμμές</h3>
                <span class="muted small">Τιμές χωρίς ΦΠΑ · τα σύνολα υπολογίζονται ξανά κατά την αποθήκευση</span>
            </div>
            <?php if ($err = error_for('items')): ?><div class="alert alert-danger li-alert"><?= icon('alert', 16) ?> <?= e($err) ?></div><?php endif; ?>
            <div class="li-editor" data-items>
                <div class="li-head" aria-hidden="true">
                    <span></span><span>Περιγραφή</span><span class="text-right">Ποσότητα</span><span>Μονάδα</span><span class="text-right">Τιμή μον.</span><span class="text-right">Έκπτ. %</span><span>ΦΠΑ</span><span class="text-right">Σύνολο</span><span></span>
                </div>
                <div class="li-body" data-items-body>
                    <?php $i = 0; foreach ($items as $it): ?>
                        <?= $renderRow('r' . $i++, $it) ?>
                    <?php endforeach; ?>
                </div>
                <div class="li-footer">
                    <button type="button" class="btn btn-ghost btn-sm" data-li-add><?= icon('plus', 14) ?> Προσθήκη γραμμής</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-li-add-product><?= icon('package', 14) ?> Από τιμοκατάλογο</button>
                </div>
            </div>
            <template id="li-template"><?= $renderRow('__KEY__', ['quantity' => '1', 'unit' => $defaultUnit, 'discount_pct' => '0', 'vat_rate' => $defaultVat]) ?></template>
            <?php if ($maxDiscount !== null): ?><p class="muted small">Μέγιστη έκπτωση ανά γραμμή: <?= e(Billing::rateLabel($maxDiscount)) ?>%</p><?php endif; ?>
            <datalist id="doc-units">
                <?php foreach ($units ?? App\Crm\BillingSettings::units() as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?>
            </datalist>

            <div class="doc-totals-wrap">
                <dl class="doc-totals" data-totals>
                    <dt>Υποσύνολο</dt><dd class="money" data-t="subtotal"><?= e(money($calc['subtotal'], $currency)) ?></dd>
                    <dt>Έκπτωση</dt><dd class="money" data-t="discount">−<?= e(money($calc['discount_total'], $currency)) ?></dd>
                    <dt>Καθαρή αξία</dt><dd class="money" data-t="net"><?= e(money($calc['net_total'], $currency)) ?></dd>
                    <div class="doc-vat-rows" data-t="vat-rows">
                        <?php foreach ($calc['vat_breakdown'] as $b): ?>
                            <dt>ΦΠΑ <?= e(Billing::rateLabel($b['rate'])) ?>% <small class="muted">επί <?= e(money($b['net'], $currency)) ?></small></dt><dd class="money"><?= e(money($b['vat'], $currency)) ?></dd>
                        <?php endforeach; ?>
                    </div>
                    <dt class="grand">Γενικό σύνολο</dt><dd class="grand money" data-t="total"><?= e(money($calc['total'], $currency)) ?></dd>
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3><?= icon('note', 16) ?> Σημειώσεις & όροι</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="notes">Σημειώσεις προς τον πελάτη</label>
                    <textarea class="input<?= invalid('notes') ?>" id="notes" name="notes" rows="3" maxlength="10000" placeholder="Εμφανίζονται στο έγγραφο"><?= e($v('notes')) ?></textarea>
                    <?= field_error('notes') ?>
                </div>
                <div class="field span-2">
                    <label for="terms">Όροι</label>
                    <textarea class="input<?= invalid('terms') ?>" id="terms" name="terms" rows="4" maxlength="10000" placeholder="π.χ. Τρόπος πληρωμής, χρόνος παράδοσης, εγγύηση"><?= e($v('terms')) ?></textarea>
                    <?= field_error('terms') ?>
                </div>
            </div>
        </div>

        <?php if (!empty($cfHtml)): ?>
            <div class="card">
                <div class="card-header"><h3><?= icon('list', 16) ?> Επιπλέον πεδία</h3></div>
                <div class="card-body form-grid"><?= $cfHtml ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="stack doc-form-side">
        <div class="card">
            <div class="card-header"><h3><?= icon($isQuote ? 'file' : 'receipt', 16) ?> <?= $isQuote ? 'Προσφορά' : 'Τιμολόγιο' ?></h3>
                <span class="mono doc-number-chip" title="<?= $isEdit ? 'Αριθμός' : 'Ο αριθμός δεσμεύεται κατά την αποθήκευση' ?>"><?= e($isEdit ? $doc['number'] : ($nextNumber ?? '')) ?></span>
            </div>
            <div class="card-body stack">
                <div class="field">
                    <label for="issue_date">Ημερομηνία έκδοσης <span class="req">*</span></label>
                    <input class="input<?= invalid('issue_date') ?>" type="date" id="issue_date" name="issue_date" value="<?= e($v('issue_date', date('Y-m-d'))) ?>" required>
                    <?= field_error('issue_date') ?>
                </div>
                <div class="field">
                    <label for="due_date"><?= $isQuote ? 'Ισχύει έως' : 'Ημερομηνία λήξης' ?></label>
                    <input class="input<?= invalid('due_date') ?>" type="date" id="due_date" name="due_date" value="<?= e($v('due_date')) ?>">
                    <div class="quick-days" data-quick-days>
                        <?php foreach ([0 => 'Σήμερα', 15 => '15 ημ.', 30 => '30 ημ.', 60 => '60 ημ.'] as $days => $label): ?>
                            <button type="button" class="chip-btn" data-days="<?= $days ?>"><?= e($label) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <?= field_error('due_date') ?>
                </div>
                <div class="field">
                    <label for="currency">Νόμισμα</label>
                    <select class="input" id="currency" name="currency" data-currency-select>
                        <?php foreach (Billing::CURRENCIES as $code => $label): ?>
                            <option value="<?= e($code) ?>" <?= $currency === $code ? 'selected' : '' ?>><?= e($code . ' · ' . $label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="owner_id">Υπεύθυνος</label>
                    <select class="input" id="owner_id" name="owner_id"><?= owner_options((int) $v('owner_id')) ?></select>
                </div>
            </div>
        </div>

        <div class="card sticky-footer doc-summary-card">
            <div class="card-body stack">
                <div class="doc-summary">
                    <span>Σύνολο</span>
                    <strong class="money" data-t="total"><?= e(money($calc['total'], $currency)) ?></strong>
                    <small class="muted"><span data-t="count"><?= count($calc['items']) ?></span> γραμμές · ΦΠΑ <span class="money" data-t="vat"><?= e(money($calc['vat_total'], $currency)) ?></span></small>
                </div>
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : ($isQuote ? 'Δημιουργία προσφοράς' : 'Δημιουργία τιμολογίου') ?></button>
                <a class="btn btn-ghost btn-block" href="<?= url($back) ?>">Άκυρο</a>
                <?php if (!$isEdit): ?><p class="muted small text-center">Θα αποθηκευτεί ως πρόχειρο.</p><?php endif; ?>
            </div>
        </div>
    </div>
</form>
