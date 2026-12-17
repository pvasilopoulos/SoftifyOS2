<?php
/** @var bool $enabled, string $model, bool $hasKey, bool $fake, array $usage, array $byFeature, ?array $lastError, bool $readonly */
$dis = $readonly ? 'disabled' : '';
$labels = [
    'company_summary' => 'Σύνοψη πελάτη',
    'next_actions'    => 'Επόμενες ενέργειες',
    'mail_summary'    => 'Σύνοψη email',
    'mail_draft'      => 'Προσχέδιο απάντησης',
    'search'          => 'Αναζήτηση με φυσική γλώσσα',
];
$on = $fake || ($enabled && $hasKey);
?>
<div class="page-header">
    <div>
        <h1><?= icon('sparkles', 22) ?> SoftiAI</h1>
        <p class="subtitle">Σύνοψη πελάτη, προτάσεις επόμενων ενεργειών, απαντήσεις σε email και αναζήτηση με φυσική γλώσσα, με το Claude της Anthropic.</p>
    </div>
</div>

<div class="ms-grid" style="margin-bottom:16px">
    <div class="ms-tile"><span class="ms-dot <?= $on ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong><?= $fake ? 'Δοκιμαστική λειτουργία' : ($on ? 'Ενεργός' : 'Ανενεργός') ?></strong><small><?= $fake ? 'Τοπικό περιβάλλον: ψεύτικες απαντήσεις, χωρίς κλήσεις.' : ($hasKey ? 'Κλειδί API αποθηκευμένο.' : 'Χρειάζεται κλειδί API.') ?></small></div></div>
    <div class="ms-tile"><?= icon('activity', 18) ?><div><strong><?= number_format((int) ($usage['n'] ?? 0), 0, ',', '.') ?> αιτήματα</strong><small>τις τελευταίες 30 ημέρες από <?= (int) ($usage['users'] ?? 0) ?> χρήστες<?= (int) ($usage['errors'] ?? 0) ? ' · ' . (int) $usage['errors'] . ' σφάλματα' : '' ?></small></div></div>
    <div class="ms-tile"><?= icon('database', 18) ?><div><strong><?= number_format(((int) ($usage['inp'] ?? 0) + (int) ($usage['outp'] ?? 0)) / 1000, 1, ',', '.') ?> χιλ. tokens</strong><small><?= number_format((int) ($usage['inp'] ?? 0), 0, ',', '.') ?> εισόδου · <?= number_format((int) ($usage['outp'] ?? 0), 0, ',', '.') ?> εξόδου</small></div></div>
</div>

<form method="post" action="<?= url('/settings/ai') ?>" class="stack" autocomplete="off">
    <?= csrf_field() ?>
    <div class="card">
        <div class="card-header"><h3><?= icon('key', 16) ?> Σύνδεση με Anthropic</h3></div>
        <div class="card-body stack">
            <details class="alert alert-info" style="display:block" <?= $hasKey ? '' : 'open' ?>>
                <summary style="cursor:pointer;font-weight:600">Πώς παίρνετε κλειδί API</summary>
                <ol style="margin:8px 0 0 18px;padding:0;line-height:1.7">
                    <li>Συνδεθείτε ή δημιουργήστε λογαριασμό στο <strong>platform.claude.com</strong> (Claude Console — διαφορετικός από το claude.ai).</li>
                    <li>Στο Billing προσθέστε πίστωση. Η χρέωση γίνεται ανά χρήση, στον λογαριασμό σας στην Anthropic.</li>
                    <li>Στο API keys → <em>Create key</em>, αντιγράψτε το κλειδί (ξεκινά με <code>sk-ant-</code>) στο πεδίο από κάτω.</li>
                </ol>
            </details>
            <div class="field">
                <label for="ai_api_key">Κλειδί API</label>
                <input class="input mono<?= invalid('ai_api_key') ?>" type="password" id="ai_api_key" name="ai_api_key" value="" autocomplete="new-password"
                       placeholder="<?= $hasKey ? '•••••••• αποθηκευμένο — συμπληρώστε μόνο για αλλαγή' : 'sk-ant-…' ?>" <?= $dis ?>>
                <?= field_error('ai_api_key') ?>
                <div class="help">Αποθηκεύεται κρυπτογραφημένο και δεν εμφανίζεται ξανά.</div>
                <?php if ($hasKey && !$readonly): ?>
                    <label class="check" style="margin-top:6px"><input type="checkbox" name="ai_api_key_clear" value="1"><span>Διαγραφή του αποθηκευμένου κλειδιού</span></label>
                <?php endif; ?>
            </div>
            <div class="field">
                <label for="ai_model">Μοντέλο</label>
                <select class="input" id="ai_model" name="ai_model" <?= $dis ?>>
                    <?php foreach (App\Integrations\Claude::MODELS as $id => $label): ?>
                        <option value="<?= e($id) ?>" <?= $id === $model ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="setting-row" for="ai_enabled" style="display:flex;gap:12px;align-items:flex-start">
                <span class="switch"><input type="checkbox" id="ai_enabled" name="ai_enabled" value="1" <?= $enabled ? 'checked' : '' ?> <?= $dis ?>><i></i></span>
                <span><strong>Ενεργό SoftiAI</strong><span class="help" style="display:block">Εμφανίζεται σε όσους ρόλους έχουν το δικαίωμα «SoftiAI» (Ρόλοι → Δικαιώματα).</span></span>
            </label>
            <label class="setting-row" for="ai_web_search" style="display:flex;gap:12px;align-items:flex-start">
                <span class="switch"><input type="checkbox" id="ai_web_search" name="ai_web_search" value="1" <?= $web ? 'checked' : '' ?> <?= $dis ?>><i></i></span>
                <span><strong>Αναζήτηση στο διαδίκτυο</strong><span class="help" style="display:block">Ο βοηθός ψάχνει και διαβάζει σελίδες για δημόσιες πληροφορίες (νέα εταιρειών, νομοθεσία, τιμές) και δείχνει τις πηγές.
                    Έως 5 αναζητήσεις και 5 σελίδες ανά ερώτηση· κάθε αναζήτηση χρεώνεται επιπλέον από την Anthropic. Πρέπει να είναι ενεργή και στο Claude Console (Settings → Privacy).</span></span>
            </label>
            <div class="alert alert-warning" style="display:block">
                <strong>Προστασία δεδομένων.</strong> Όταν ένας χρήστης πατά κουμπί του AI, στέλνονται στην Anthropic μόνο τα στοιχεία που χρειάζονται για τη συγκεκριμένη ενέργεια
                (π.χ. το ιστορικό του πελάτη ή το email στο οποίο απαντά). Δεν στέλνεται τίποτα αυτόματα. Ενημερώστε τη σύμβαση επεξεργασίας δεδομένων (GDPR) του οργανισμού σας πριν το ενεργοποιήσετε.
            </div>
        </div>
        <?php if (!$readonly): ?>
            <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div>
        <?php endif; ?>
    </div>
</form>

<?php if ($byFeature || $lastError): ?>
    <div class="card" style="margin-top:16px">
        <div class="card-header"><h3><?= icon('activity', 16) ?> Χρήση ανά λειτουργία (30 ημέρες)</h3></div>
        <div class="card-body">
            <?php if ($byFeature): ?>
                <table class="table">
                    <thead><tr><th>Λειτουργία</th><th class="num">Αιτήματα</th><th class="num">Σφάλματα</th><th class="num">Μέσος χρόνος</th></tr></thead>
                    <tbody>
                    <?php foreach ($byFeature as $r): ?>
                        <tr><td><?= e($labels[$r['feature']] ?? $r['feature']) ?></td><td class="num"><?= (int) $r['n'] ?></td><td class="num"><?= (int) $r['errors'] ?></td><td class="num"><?= number_format((int) $r['ms'] / 1000, 1, ',', '.') ?> δλ.</td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?php if ($lastError): ?>
                <p class="muted" style="margin-top:10px">Τελευταίο σφάλμα (<?= e(date('d/m/Y H:i', strtotime((string) $lastError['created_at']))) ?>): <?= e((string) $lastError['error']) ?></p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
