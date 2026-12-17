<?php
/**
 * Φόρμα εξοπλισμού.
 * @var array $a  @var array $kinds  @var array $contracts
 */
use App\Tickets\Assets;
use App\Tickets\Contracts;

$id = (int) ($a['id'] ?? 0);
$v = static fn (string $k) => (string) old($k, $a[$k] ?? '');
$tid = (int) App\Core\Tenant::id();
$companyId = (int) old('company_id', $a['company_id'] ?? 0);
$companyName = $companyId === (int) ($a['company_id'] ?? 0) ? ($a['company_name'] ?? null) : ($companyId ? (string) db()->value('SELECT name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$companyId, $tid]) : null);
$contactId = (int) old('contact_id', $a['contact_id'] ?? 0);
$contactName = $contactId ? (string) db()->value("SELECT TRIM(CONCAT_WS(' ', first_name, last_name)) FROM crm_contacts WHERE id = ? AND tenant_id = ?", [$contactId, $tid]) : null;
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($id ? '/equipment/' . $id : '/equipment') ?>"><?= icon('back', 14) ?> <?= $id ? e($a['name']) : 'Εξοπλισμός' ?></a>
        <h1><?= $id ? 'Επεξεργασία εξοπλισμού' : 'Νέος εξοπλισμός' ?></h1>
    </div>
</div>

<form method="post" action="<?= url($id ? '/equipment/' . $id : '/equipment') ?>" class="grid grid-3-1">
    <?= csrf_field() ?>
    <div class="stack">
        <section class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="as-name">Όνομα <span class="req">*</span></label>
                    <input class="input<?= invalid('name') ?>" id="as-name" name="name" value="<?= e($v('name')) ?>" required maxlength="190" placeholder="π.χ. Εκτυπωτής λογιστηρίου">
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="as-kind">Είδος</label>
                    <select class="input<?= invalid('kind') ?>" id="as-kind" name="kind">
                        <?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('kind') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        <?php if ($v('kind') !== '' && !isset($kinds[$v('kind')])): ?><option value="<?= e($v('kind')) ?>" selected><?= e(Assets::kindLabel($v('kind'), $tid)) ?></option><?php endif; ?>
                    </select>
                    <?= field_error('kind') ?>
                </div>
                <div class="field"><label for="as-vendor">Κατασκευαστής</label><input class="input" id="as-vendor" name="vendor" value="<?= e($v('vendor')) ?>" maxlength="120"></div>
                <div class="field"><label for="as-model">Μοντέλο</label><input class="input" id="as-model" name="model" value="<?= e($v('model')) ?>" maxlength="120"></div>
                <div class="field"><label for="as-serial">Σειριακός αριθμός</label><input class="input" id="as-serial" name="serial" value="<?= e($v('serial')) ?>" maxlength="120"></div>
                <div class="field"><label for="as-tag">Κωδικός εξοπλισμού</label><input class="input" id="as-tag" name="asset_tag" value="<?= e($v('asset_tag')) ?>" maxlength="60" placeholder="π.χ. PC-014"></div>
                <div class="field"><label for="as-loc">Θέση</label><input class="input" id="as-loc" name="location" value="<?= e($v('location')) ?>" maxlength="190" placeholder="π.χ. 2ος όροφος, λογιστήριο"></div>
                <div class="field"><label for="as-seats">Θέσεις άδειας</label><input class="input<?= invalid('license_seats') ?>" type="number" id="as-seats" name="license_seats" value="<?= e($v('license_seats')) ?>" min="0" placeholder="μόνο για άδειες"><?= field_error('license_seats') ?></div>
                <div class="field"><label for="as-bought">Αγορά</label><input class="input<?= invalid('purchased_on') ?>" type="date" id="as-bought" name="purchased_on" value="<?= e($v('purchased_on')) ?>"></div>
                <div class="field"><label for="as-wr">Εγγύηση / λήξη έως</label><input class="input<?= invalid('warranty_until') ?>" type="date" id="as-wr" name="warranty_until" value="<?= e($v('warranty_until')) ?>"></div>
                <div class="field span-2"><label for="as-notes">Σημειώσεις</label><textarea class="input" id="as-notes" name="notes" rows="3" maxlength="5000" placeholder="Ρυθμίσεις, παρατηρήσεις (όχι κωδικοί πρόσβασης)"><?= e($v('notes')) ?></textarea></div>
            </div>
        </section>
    </div>
    <div class="stack">
        <section class="card">
            <div class="card-body stack">
                <div class="field">
                    <label>Πελάτης</label>
                    <?= lookup_field('company_id', 'companies', $companyId ?: null, $companyName, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    <?= field_error('company_id') ?>
                </div>
                <div class="field">
                    <label>Χρήστης / υπεύθυνος</label>
                    <?= lookup_field('contact_id', 'contacts', $contactId ?: null, $contactName, ['placeholder' => 'Αναζήτηση επαφής…', 'filter' => ['company_id' => '#company_id']]) ?>
                </div>
                <div class="field">
                    <label for="as-contract">Καλύπτεται από συμβόλαιο</label>
                    <select class="input<?= invalid('contract_id') ?>" id="as-contract" name="contract_id">
                        <option value="">— Κανένα —</option>
                        <?php foreach ($contracts as $c): ?><option value="<?= (int) $c['id'] ?>" data-company="<?= (int) $c['company_id'] ?>" <?= $v('contract_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e(Contracts::label($c)) ?></option><?php endforeach; ?>
                    </select>
                    <?= field_error('contract_id') ?>
                </div>
                <div class="field">
                    <label for="as-status">Κατάσταση</label>
                    <select class="input" id="as-status" name="status">
                        <?php foreach (Assets::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('status') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
            </div>
        </section>
    </div>
</form>
