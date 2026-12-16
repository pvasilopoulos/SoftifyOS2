<?php
/** @var array $rule, $meta */
$isEdit = !empty($rule['id']);
$errors = App\Core\Session::getFlash('_errors', []);
$grouped = [];
foreach ($meta['events'] as $key => $ev) {
    $grouped[$ev['entity']][$key] = $ev['label'];
}
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/automations') ?>"><?= icon('back', 14) ?> Αυτοματισμοί</a>
        <h1><?= e($title) ?></h1>
    </div>
    <?php if ($isEdit): ?>
        <div class="actions">
            <a class="btn btn-ghost" href="<?= url("/crm/automations/{$rule['id']}/logs") ?>"><?= icon('clock', 16) ?> Ιστορικό</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?= icon('alert', 16) ?>
        <div><strong>Ο αυτοματισμός δεν αποθηκεύτηκε:</strong>
            <ul class="adm-error-list"><?php foreach ($errors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= url($isEdit ? "/crm/automations/{$rule['id']}" : '/crm/automations') ?>" class="grid grid-3-1" data-automation-builder>
    <?= csrf_field() ?>
    <input type="hidden" name="conditions_json" data-conditions-json>
    <input type="hidden" name="actions_json" data-actions-json>
    <script type="application/json" data-builder-meta><?= json_encode($meta, $jsonFlags) ?></script>
    <script type="application/json" data-builder-initial><?= json_encode(['conditions' => array_values($rule['conditions']), 'actions' => array_values($rule['actions'])], $jsonFlags) ?></script>

    <div class="stack">
        <div class="card">
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="au-name">Όνομα <span class="req">*</span></label>
                    <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" id="au-name" name="name" value="<?= e($rule['name']) ?>" maxlength="150" required placeholder="π.χ. Νέο lead → κλήση την επόμενη μέρα">
                </div>
                <div class="field span-2">
                    <label for="au-desc">Περιγραφή</label>
                    <input class="input" id="au-desc" name="description" value="<?= e($rule['description']) ?>" maxlength="255" placeholder="Τι κάνει ο κανόνας και γιατί">
                </div>
            </div>
        </div>

        <div class="card adm-step">
            <div class="card-header"><h3><span class="adm-step-no">1</span> Όταν</h3><span class="muted small">Το συμβάν που ενεργοποιεί τον κανόνα</span></div>
            <div class="card-body">
                <select class="input" name="trigger_event" data-trigger>
                    <?php foreach ($grouped as $entity => $events): ?>
                        <optgroup label="<?= e($meta['entityLabels'][$entity] ?? $entity) ?>">
                            <?php foreach ($events as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= $rule['trigger_event'] === $key ? 'selected' : '' ?>><?= e($label) ?> · <?= e($key) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="card adm-step">
            <div class="card-header"><h3><span class="adm-step-no">2</span> Αν</h3><span class="muted small">Όλες οι συνθήκες πρέπει να ισχύουν (ΚΑΙ)</span></div>
            <div class="card-body stack">
                <div class="adm-rows" data-conditions></div>
                <p class="muted small" data-conditions-empty>Χωρίς συνθήκες — ο κανόνας εκτελείται σε κάθε συμβάν.</p>
                <div><button type="button" class="btn btn-ghost btn-sm" data-add-condition><?= icon('plus', 14) ?> Προσθήκη συνθήκης</button></div>
            </div>
        </div>

        <div class="card adm-step">
            <div class="card-header"><h3><span class="adm-step-no">3</span> Τότε</h3><span class="muted small">Οι ενέργειες εκτελούνται με τη σειρά</span></div>
            <div class="card-body stack">
                <div class="adm-rows" data-actions></div>
                <div class="adm-add-action">
                    <select class="input input-sm" data-action-type></select>
                    <button type="button" class="btn btn-ghost btn-sm" data-add-action><?= icon('plus', 14) ?> Προσθήκη ενέργειας</button>
                </div>
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card sticky-footer">
            <div class="card-body stack">
                <label class="switch-row">
                    <span><strong>Ενεργός</strong><small>Εκτελείται αυτόματα στα νέα συμβάντα</small></span>
                    <span class="switch"><input type="checkbox" name="active" value="1" <?= !empty($rule['active']) ? 'checked' : '' ?>><i></i></span>
                </label>
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
                <a class="btn btn-ghost btn-block" href="<?= url('/crm/automations') ?>">Άκυρο</a>
                <?php if ($isEdit): ?>
                    <dl class="kv adm-kv">
                        <dt>Εκτελέσεις</dt><dd><?= number_el($rule['run_count'] ?? 0) ?></dd>
                        <dt>Τελευταία</dt><dd><?= e(time_ago($rule['last_run_at'] ?? null)) ?></dd>
                        <dt>Δημιουργία</dt><dd><?= e(format_date($rule['created_at'] ?? null)) ?></dd>
                    </dl>
                <?php endif; ?>
            </div>
        </div>
        <div class="card au-vars" data-au-vars>
            <div class="card-header"><h3><?= icon('code', 16) ?> Μεταβλητές</h3><span class="muted small" data-au-vars-entity></span></div>
            <div class="card-body small stack">
                <p class="muted">Κλικ σε μεταβλητή: μπαίνει στο πεδίο κειμένου που επεξεργάζεστε (αλλιώς αντιγράφεται). Δουλεύουν σε θέματα, κείμενα, τιμές πεδίων και τύπους.</p>
                <input type="search" class="input input-sm" placeholder="Αναζήτηση μεταβλητής…" data-au-vars-q>
                <div class="au-vars-groups" data-au-vars-list></div>
                <details class="au-vars-help">
                    <summary><?= icon('zap', 14) ?> Τύποι (ξεκινούν με =)</summary>
                    <p class="muted">Παραδείγματα:</p>
                    <ul class="adm-placeholders">
                        <li><code>=round({amount} * 1.24, 2)</code></li>
                        <li><code>=add_days(today(), 30)</code></li>
                        <li><code>=if({amount} &gt; 1000, "VIP", "Κανονικός")</code></li>
                        <li><code>={name} &amp; " – " &amp; format_date(today())</code></li>
                    </ul>
                    <div data-au-funcs></div>
                </details>
            </div>
        </div>
    </div>
</form>
