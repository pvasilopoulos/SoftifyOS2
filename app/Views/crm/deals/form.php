<?php
$d = $deal;
$isEdit = !empty($d['id']);
$v = static fn (string $k, mixed $default = '') => old($k, $d[$k] ?? $default);
$pipelineId = (int) $v('pipeline_id');
$stageId = (int) $v('stage_id');
$stagesNow = $stageMap[$pipelineId] ?? [];
$defaultProb = null;
foreach ($stagesNow as $s) {
    if ($s['id'] === $stageId) {
        $defaultProb = $s['probability'];
    }
}
$amount = $v('amount');
if ($amount !== '' && $amount !== null && is_numeric($amount)) {
    $amount = number_el($amount, 2);
}
$currency = (string) $v('currency', tenant_setting('currency', 'EUR'));
$currencies = App\Controllers\Crm\DealController::CURRENCIES;
if (!in_array($currency, $currencies, true)) {
    $currencies[] = $currency;
}
$cfHtml = App\Crm\CustomFields::formHtml('deal', $cfValues);
$isClosed = $isEdit && ($d['status'] ?? 'open') !== 'open';
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($isEdit ? "/crm/deals/{$d['id']}" : '/crm/deals') ?>"><?= icon('back', 14) ?> <?= $isEdit ? 'Πίσω στην ευκαιρία' : 'Ευκαιρίες' ?></a>
        <h1><?= e($title) ?></h1>
    </div>
</div>

<form method="post" action="<?= url($isEdit ? "/crm/deals/{$d['id']}" : '/crm/deals') ?>" class="grid grid-3-1" data-deal-form>
    <?= csrf_field() ?>
    <script type="application/json" data-stage-map><?= json_encode($stageMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία ευκαιρίας</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="title">Τίτλος <span class="req">*</span></label>
                    <input class="input<?= invalid('title') ?>" id="title" name="title" value="<?= e($v('title')) ?>" required maxlength="190" placeholder="π.χ. Εταιρεία Α.Ε. — Ετήσια συνδρομή" autofocus>
                    <?= field_error('title') ?>
                </div>
                <div class="field">
                    <label for="amount">Ποσό</label>
                    <div class="input-group">
                        <input class="input<?= invalid('amount') ?>" id="amount" name="amount" value="<?= e((string) $amount) ?>" inputmode="decimal" placeholder="0,00" data-money>
                        <select class="input input-addon-select" name="currency" aria-label="Νόμισμα">
                            <?php foreach ($currencies as $cur): ?><option <?= $cur === $currency ? 'selected' : '' ?>><?= e($cur) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?= field_error('amount') ?><?= field_error('currency') ?>
                </div>
                <div class="field">
                    <label for="expected_close">Αναμενόμενο κλείσιμο</label>
                    <input class="input<?= invalid('expected_close') ?>" id="expected_close" type="date" name="expected_close" value="<?= e($v('expected_close')) ?>">
                    <?= field_error('expected_close') ?>
                </div>
                <div class="field">
                    <label>Πελάτης</label>
                    <?= lookup_field('company_id', 'companies', $v('company_id'), $company['name'] ?? null, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    <?= field_error('company_id') ?>
                </div>
                <div class="field">
                    <label for="branch_id">Υποκατάστημα</label>
                    <?= branch_field($branches, $branchId, !empty($company)) ?>
                    <?= field_error('branch_id') ?>
                </div>
                <div class="field span-2">
                    <label>Επαφή</label>
                    <?= lookup_field('contact_id', 'contacts', $v('contact_id'), $contact['name'] ?? null, ['placeholder' => 'Αναζήτηση επαφής…', 'filter' => ['company_id' => '#company_id']]) ?>
                    <div class="help">Με επιλεγμένο πελάτη εμφανίζονται μόνο οι επαφές της. Η επιλογή επαφής συμπληρώνει αυτόματα τον πελάτη της.</div>
                    <?= field_error('contact_id') ?>
                </div>
                <div class="field span-2">
                    <label for="description">Περιγραφή</label>
                    <textarea class="input<?= invalid('description') ?>" id="description" name="description" rows="4" placeholder="Ανάγκες πελάτη, λύση, επόμενα βήματα…"><?= e($v('description')) ?></textarea>
                    <?= field_error('description') ?>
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
            <div class="card-header"><h3>Pipeline</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="pipeline_id">Pipeline</label>
                    <select class="input<?= invalid('pipeline_id') ?>" id="pipeline_id" name="pipeline_id" data-pipeline-select>
                        <?php foreach ($pipelines as $pl): ?>
                            <option value="<?= (int) $pl['id'] ?>" <?= (int) $pl['id'] === $pipelineId ? 'selected' : '' ?>><?= e($pl['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('pipeline_id') ?>
                </div>
                <div class="field">
                    <label for="stage_id">Στάδιο <span class="req">*</span></label>
                    <select class="input<?= invalid('stage_id') ?>" id="stage_id" name="stage_id" required data-stage-select>
                        <?php foreach ($stagesNow as $s): ?>
                            <option value="<?= (int) $s['id'] ?>" data-prob="<?= (int) $s['probability'] ?>" <?= $s['id'] === $stageId ? 'selected' : '' ?>><?= e($s['name']) ?><?= $s['kind'] !== 'open' ? ' (' . ($s['kind'] === 'won' ? 'κερδισμένη' : 'χαμένη') . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('stage_id') ?>
                    <?php if ($isClosed): ?><div class="help">Η ευκαιρία είναι κλειστή· επιλέγοντας ανοιχτό στάδιο θα ανοίξει ξανά.</div><?php endif; ?>
                </div>
                <div class="field">
                    <label for="probability">Πιθανότητα %</label>
                    <input class="input<?= invalid('probability') ?>" id="probability" type="number" min="0" max="100" step="5" name="probability" value="<?= e($v('probability')) ?>" placeholder="<?= $defaultProb !== null ? 'Σταδίου: ' . (int) $defaultProb . '%' : 'Του σταδίου' ?>" data-prob-input>
                    <div class="help">Κενό = η πιθανότητα του σταδίου.</div>
                    <?= field_error('probability') ?>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Κατηγοριοποίηση</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="owner_id">Υπεύθυνος</label>
                    <select class="input" id="owner_id" name="owner_id"><?= owner_options((int) $v('owner_id')) ?></select>
                </div>
                <div class="field">
                    <label for="source_id">Πηγή</label>
                    <select class="input" id="source_id" name="source_id"><?= list_options('source', (int) $v('source_id')) ?></select>
                </div>
                <div class="field">
                    <label for="priority">Προτεραιότητα</label>
                    <select class="input" id="priority" name="priority">
                        <?php foreach (['normal' => 'Κανονική', 'high' => 'Υψηλή', 'low' => 'Χαμηλή'] as $k => $label): ?>
                            <option value="<?= $k ?>" <?= $v('priority', 'normal') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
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
