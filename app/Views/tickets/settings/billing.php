<?php
/**
 * Χρόνος & χρέωση: καταγραφή χρόνου, τιμή ώρας, συμβόλαια, τιμολόγηση χρόνου, εξοπλισμός.
 * @var array $values  @var array $products  @var array $stats  @var string $section
 */
use App\Crm\BillingSettings;
use App\Tickets\Invoicing;

$v = static fn (string $k) => (string) old($k, $values[$k] ?? '');
$sw = static fn (string $k, string $label, string $help = '') => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b>' . ($help ? '<small>' . e($help) . '</small>' : '') . '</span>'
    . '<span class="switch"><input type="checkbox" name="' . e($k) . '" value="1" ' . ($v($k) === '1' ? 'checked' : '') . '><i></i></span></label>';
$num = static fn (string $k, string $label, string $help, string $unit, int $max, int $min = 0) => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b><small>' . e($help) . '</small></span>'
    . '<span class="st-num"><input class="input' . invalid($k) . '" type="number" name="' . e($k) . '" value="' . e($v($k)) . '" min="' . $min . '" max="' . $max . '"><span class="st-unit">' . e($unit) . '</span></span></label>' . field_error($k);
$sel = static function (string $k, string $label, string $help, array $opts) use ($v): string {
    $o = '';
    foreach ($opts as $val => $l) {
        $o .= '<option value="' . e((string) $val) . '"' . ($v($k) === (string) $val ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b><small>' . e($help) . '</small></span><select class="input" name="' . e($k) . '">' . $o . '</select></label>';
};
$productOpts = ['' => '— Χωρίς σύνδεση με υπηρεσία —'];
foreach ($products as $p) {
    $productOpts[(string) $p['id']] = $p['name'] . ($p['sku'] ? " ({$p['sku']})" : '');
}
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <form method="post" action="<?= url('/settings/tickets/billing') ?>" class="tks-main stack">
        <?= csrf_field() ?>
        <div class="tk-billing-links">
            <a class="card tk-billing-link" href="<?= url('/contracts') ?>"><?= icon('file', 18) ?><span><b>Συμβόλαια</b><small><?= (int) $stats['contracts'] ?> ενεργά</small></span></a>
            <a class="card tk-billing-link" href="<?= url('/contracts/billing') ?>"><?= icon('receipt', 18) ?><span><b>Χρόνος προς τιμολόγηση</b><small><?= (int) $stats['unbilled'] ?> καταγραφές</small></span></a>
            <a class="card tk-billing-link" href="<?= url('/equipment') ?>"><?= icon('package', 18) ?><span><b>Εξοπλισμός</b><small><?= (int) $stats['assets'] ?> εγγραφές</small></span></a>
        </div>

        <section class="card">
            <div class="card-header"><h3>Καταγραφή χρόνου</h3></div>
            <div class="card-body tks-rows">
                <?= $sel('time_tracking', 'Καταγραφή χρόνου στις απαντήσεις', 'Πεδίο χρόνου δίπλα στο κουμπί αποστολής.', ['optional' => 'Προαιρετική', 'required' => 'Υποχρεωτική στις απαντήσεις', 'off' => 'Απενεργοποιημένη']) ?>
                <?= $num('time_unit', 'Ελάχιστη μονάδα', 'Βήμα του πεδίου λεπτών (π.χ. 15 για τέταρτα).', 'λεπτά', 60, 1) ?>
                <?= $sw('billable_default', 'Χρεώσιμος χρόνος από προεπιλογή', 'Για tickets χωρίς συμβόλαιο. Σε tickets με συμβόλαιο ο χρόνος πάει πρώτα στην τράπεζα ωρών.') ?>
                <label class="tks-row">
                    <span class="tks-row-text"><b>Τιμή ώρας</b><small>Για χρεώσεις χωρίς συμβόλαιο ή συμβόλαια χωρίς δική τους τιμή.</small></span>
                    <span class="st-num"><input class="input<?= invalid('hourly_rate') ?>" name="hourly_rate" value="<?= e($v('hourly_rate')) ?>" inputmode="decimal"><span class="st-unit">€</span></span>
                </label>
                <?= field_error('hourly_rate') ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Συμβόλαια & εξοπλισμός</h3></div>
            <div class="card-body tks-rows">
                <?= $sw('contract_auto', 'Αυτόματη σύνδεση συμβολαίου', 'Νέο ticket πελάτη με ένα ενεργό συμβόλαιο συνδέεται σε αυτό (και παίρνει το SLA του).') ?>
                <?= $num('warranty_alert_days', 'Σήμανση λήξης εγγύησης', 'Ο εξοπλισμός εμφανίζεται ως «λήγει σύντομα» τόσες ημέρες πριν.', 'ημέρες', 365) ?>
                <label class="tks-row tks-row-top">
                    <span class="tks-row-text"><b>Επιπλέον είδη εξοπλισμού</b><small>Ένα ανά γραμμή, εκτός από τα βασικά (υπολογιστής, εκτυπωτής, άδεια λογισμικού…).</small></span>
                    <textarea class="input<?= invalid('asset_kinds') ?>" name="asset_kinds" rows="3" maxlength="2000" placeholder="π.χ. Ταμειακή μηχανή&#10;POS"><?= e($v('asset_kinds')) ?></textarea>
                </label>
                <?= field_error('asset_kinds') ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Τιμολόγηση χρόνου</h3></div>
            <div class="card-body tks-rows">
                <?= $sel('invoice_grouping', 'Γραμμές τιμολογίου', 'Πώς γίνονται γραμμές οι καταγραφές χρόνου στο πρόχειρο τιμολόγιο.', Invoicing::GROUPING) ?>
                <?= $num('invoice_round', 'Στρογγυλοποίηση προς τα πάνω', 'Κάθε καταγραφή τιμολογείται σε πολλαπλάσια αυτής της μονάδας (1 = χωρίς στρογγυλοποίηση, 15 = τέταρτα).', 'λεπτά', 60, 1) ?>
                <label class="tks-row">
                    <span class="tks-row-text"><b>ΦΠΑ γραμμών</b><small>Κενό = ο προεπιλεγμένος συντελεστής τιμολόγησης (<?= e(BillingSettings::get('default_vat')) ?>%).</small></span>
                    <span class="st-num"><input class="input<?= invalid('invoice_vat') ?>" name="invoice_vat" value="<?= e($v('invoice_vat')) ?>" inputmode="decimal" placeholder="<?= e(BillingSettings::get('default_vat')) ?>"><span class="st-unit">%</span></span>
                </label>
                <?= field_error('invoice_vat') ?>
                <?= $sel('invoice_product_id', 'Υπηρεσία', 'Οι γραμμές συνδέονται με αυτή την υπηρεσία του καταλόγου (για αναφορές πωλήσεων).', $productOpts) ?>
            </div>
        </section>

        <div class="tks-savebar">
            <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
        </div>
    </form>
</div>
