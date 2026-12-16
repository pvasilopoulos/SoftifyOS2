<?php
/** Πάνελ του AI βοηθού (ανοίγει από την πάνω μπάρα ή με Ctrl J) */
$__cpName = explode(' ', (string) (App\Core\Auth::user()['name'] ?? ''))[0];
?>
<div class="cp-backdrop" data-copilot-close hidden></div>
<aside class="cp" id="copilot" data-copilot hidden aria-label="AI βοηθός"
       data-url="<?= url('/ai/copilot') ?>" data-base="<?= e(App\Core\App::$basePath) ?>">
    <header class="cp-head">
        <span class="cp-logo"><?= icon('sparkles', 16) ?></span>
        <div class="cp-title">
            <strong>AI βοηθός</strong>
            <small data-cp-context>Γενικά</small>
        </div>
        <div class="dropdown" data-dropdown>
            <button type="button" class="btn-icon" data-dropdown-toggle data-cp-history-btn title="Προηγούμενες συνομιλίες" aria-label="Προηγούμενες συνομιλίες"><?= icon('clock', 16) ?></button>
            <div class="dropdown-menu cp-history" data-cp-history><div class="muted small cp-history-empty">Φόρτωση…</div></div>
        </div>
        <button type="button" class="btn-icon" data-cp-new title="Νέα συνομιλία" aria-label="Νέα συνομιλία"><?= icon('plus', 16) ?></button>
        <button type="button" class="btn-icon" data-copilot-close title="Κλείσιμο (Esc)" aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
    </header>

    <div class="cp-body" data-cp-body>
        <div class="cp-welcome" data-cp-welcome>
            <div class="cp-hello"><?= icon('sparkles', 22) ?></div>
            <h3>Γεια σου<?= $__cpName !== '' ? ', ' . e($__cpName) : '' ?>!</h3>
            <p class="muted">Ρώτα οτιδήποτε για πελάτες, ευκαιρίες, εργασίες, τιμολόγια ή την καταγραφή ενεργειών. Ψάχνω στα δεδομένα με τα δικά σου δικαιώματα.</p>
            <div class="cp-suggest" data-cp-suggest></div>
        </div>
    </div>

    <form class="cp-input" data-cp-form>
        <textarea rows="1" maxlength="4000" placeholder="Ρώτα κάτι… (Enter για αποστολή)" data-cp-text aria-label="Μήνυμα προς τον AI βοηθό"></textarea>
        <button type="submit" class="cp-send" data-cp-send aria-label="Αποστολή"><?= icon('send', 16) ?></button>
    </form>
    <p class="cp-foot">Το AI μπορεί να κάνει λάθη. Δεν αλλάζει δεδομένα χωρίς τη δική σου επιβεβαίωση.</p>
</aside>
