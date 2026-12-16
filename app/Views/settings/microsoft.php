<?php
/** @var array $s, bool $hasSecret, bool $configured, string $redirect, bool $single, array $roles, int $linked, int $connected, bool $readonly */
$dis = $readonly ? 'disabled' : '';
$val = static fn (string $k) => (string) old($k, $s[$k]);
$check = static fn (string $k) => '<span class="switch"><input type="checkbox" id="' . e($k) . '" name="' . e($k) . '" value="1" ' . (old($k, $s[$k]) === '1' ? 'checked' : '') . " {$dis}><i></i></span>";
?>
<div class="page-header">
    <div>
        <h1>Microsoft 365</h1>
        <p class="subtitle">Σύνδεση με λογαριασμό Microsoft και connector για Email και Ημερολόγιο Outlook (Microsoft Graph).</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/m365') ?>"><?php require __DIR__ . '/../m365/_logo.php'; ?> Ο λογαριασμός μου</a>
    </div>
</div>

<div class="ms-grid" style="margin-bottom:16px">
    <div class="ms-tile"><span class="ms-dot <?= $configured ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong><?= $configured ? 'Ρυθμισμένο' : 'Δεν έχει ρυθμιστεί' ?></strong><small><?= $configured ? 'Client ID και secret αποθηκευμένα.' : 'Χρειάζονται Client ID και secret.' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $configured && $s['ms_login_enabled'] === '1' ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong>Σύνδεση με Microsoft</strong><small><?= $linked ?> χρήστες με συνδεδεμένο λογαριασμό</small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $configured && $s['ms_connector_enabled'] === '1' ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong>Email & Ημερολόγιο</strong><small><?= $connected ?> χρήστες έχουν συνδέσει Email / Ημερολόγιο</small></div></div>
</div>

<form method="post" action="<?= url('/settings/microsoft') ?>" class="stack" autocomplete="off">
    <?= csrf_field() ?>

    <div class="card">
        <div class="card-header"><h3><?= icon('key', 16) ?> Εφαρμογή Microsoft Entra</h3></div>
        <div class="card-body stack">
            <details class="alert alert-info" style="display:block" <?= $configured ? '' : 'open' ?>>
                <summary style="cursor:pointer;font-weight:600">Πώς τη δημιουργείτε (μία φορά, από διαχειριστή του Microsoft 365)</summary>
                <ol style="margin:8px 0 0 18px;padding:0;line-height:1.7">
                    <li>Στο <strong>entra.microsoft.com</strong> → Applications → App registrations → <em>New registration</em>.</li>
                    <li>Supported account types: <em>Accounts in this organizational directory only</em> (προτείνεται) ή <em>any organizational directory</em>.</li>
                    <li>Redirect URI: πλατφόρμα <strong>Web</strong> με τη διεύθυνση από κάτω.</li>
                    <li>Certificates &amp; secrets → <em>New client secret</em>: αντιγράψτε την τιμή (Value) στο πεδίο «Client secret».</li>
                    <li>API permissions → Microsoft Graph → <em>Delegated</em>: <code>openid profile email offline_access User.Read Mail.ReadWrite Mail.Send Calendars.ReadWrite</code> → <em>Grant admin consent</em>.</li>
                    <li>Αντιγράψτε από το Overview το <em>Application (client) ID</em> και το <em>Directory (tenant) ID</em>.</li>
                </ol>
            </details>
            <div class="field">
                <label>Redirect URI</label>
                <div class="input-group">
                    <input class="input mono" value="<?= e($redirect) ?>" readonly data-ms-copy-src>
                    <button type="button" class="input-addon" data-ms-copy aria-label="Αντιγραφή"><?= icon('copy', 16) ?></button>
                </div>
                <div class="help">Καταχωρίστε ακριβώς αυτή τη διεύθυνση στην εφαρμογή. Στην παραγωγή πρέπει να είναι https.</div>
            </div>
            <div class="grid grid-2" style="display:grid;gap:14px">
                <div class="field">
                    <label for="ms_client_id">Application (client) ID</label>
                    <input class="input mono<?= invalid('ms_client_id') ?>" id="ms_client_id" name="ms_client_id" value="<?= e($val('ms_client_id')) ?>" placeholder="00000000-0000-0000-0000-000000000000" <?= $dis ?>>
                    <?= field_error('ms_client_id') ?>
                </div>
                <div class="field">
                    <label for="ms_tenant">Directory (tenant) ID</label>
                    <input class="input mono<?= invalid('ms_tenant') ?>" id="ms_tenant" name="ms_tenant" value="<?= e($val('ms_tenant')) ?>" required <?= $dis ?>>
                    <?= field_error('ms_tenant') ?>
                    <div class="help">Το ID του καταλόγου σας (μόνο λογαριασμοί του οργανισμού σας) ή <code>organizations</code> για οποιονδήποτε εταιρικό λογαριασμό.</div>
                </div>
            </div>
            <div class="field">
                <label for="ms_client_secret">Client secret</label>
                <input class="input mono" type="password" id="ms_client_secret" name="ms_client_secret" value="" autocomplete="new-password"
                       placeholder="<?= $hasSecret ? '•••••••• αποθηκευμένο — συμπληρώστε μόνο για αλλαγή' : 'Η τιμή (Value) του client secret' ?>" <?= $dis ?>>
                <div class="help">Αποθηκεύεται κρυπτογραφημένο και δεν εμφανίζεται ξανά. Τα secrets λήγουν: ανανεώστε το πριν τη λήξη.</div>
                <?php if ($hasSecret && !$readonly): ?>
                    <label class="check" style="margin-top:6px"><input type="checkbox" name="ms_client_secret_clear" value="1"><span>Διαγραφή του αποθηκευμένου secret</span></label>
                <?php endif; ?>
            </div>
            <div class="field">
                <label for="ms_redirect_uri">Σταθερό Redirect URI <span class="muted">(προαιρετικό)</span></label>
                <input class="input mono<?= invalid('ms_redirect_uri') ?>" id="ms_redirect_uri" name="ms_redirect_uri" value="<?= e($val('ms_redirect_uri')) ?>" placeholder="https://app.example.gr/auth/microsoft/callback" <?= $dis ?>>
                <?= field_error('ms_redirect_uri') ?>
                <div class="help">Μόνο αν η εφαρμογή τρέχει πίσω από proxy και η αυτόματη διεύθυνση δεν είναι σωστή.</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('lock', 16) ?> Σύνδεση με Microsoft</h3></div>
        <div class="card-body stack">
            <label class="setting-row" for="ms_login_enabled" style="display:flex;gap:12px;align-items:flex-start">
                <?= $check('ms_login_enabled') ?>
                <span><strong>Κουμπί «Σύνδεση με Microsoft» στη σελίδα σύνδεσης</strong><span class="help" style="display:block">Ο έλεγχος δύο βημάτων της εφαρμογής ισχύει και εδώ, για όσους τον έχουν ενεργό.</span></span>
            </label>
            <label class="setting-row" for="ms_auto_link" style="display:flex;gap:12px;align-items:flex-start">
                <?= $check('ms_auto_link') ?>
                <span><strong>Αυτόματη αντιστοίχιση με το email</strong><span class="help" style="display:block">Ο λογαριασμός Microsoft συνδέεται με τον χρήστη που έχει το ίδιο email.</span></span>
            </label>
            <label class="setting-row" for="ms_auto_create" style="display:flex;gap:12px;align-items:flex-start">
                <?= $check('ms_auto_create') ?>
                <span><strong>Αυτόματη δημιουργία χρήστη</strong><span class="help" style="display:block">Νέος χρήστης στην πρώτη σύνδεση, με τον προεπιλεγμένο ρόλο.</span></span>
            </label>
            <?php if (!$single): ?>
                <div class="alert alert-warning"><?= icon('alert', 16) ?>
                    <span>Με <code><?= e($s['ms_tenant']) ?></code> οποιοσδήποτε κατάλογος Microsoft μπορεί να δηλώσει οποιοδήποτε email, οπότε η αντιστοίχιση με email και η αυτόματη δημιουργία <strong>δεν εφαρμόζονται</strong>. Κάθε χρήστης συνδέει πρώτα τον λογαριασμό του από το «Microsoft 365». Ορίστε το Directory (tenant) ID σας για να ενεργοποιηθούν.</span>
                </div>
            <?php endif; ?>
            <div class="grid grid-2" style="display:grid;gap:14px">
                <div class="field">
                    <label for="ms_allowed_domains">Επιτρεπόμενα domains</label>
                    <input class="input<?= invalid('ms_allowed_domains') ?>" id="ms_allowed_domains" name="ms_allowed_domains" value="<?= e($val('ms_allowed_domains')) ?>" placeholder="π.χ. softify.gr, softify.eu" <?= $dis ?>>
                    <div class="help">Κενό = όλα. Ισχύει για αντιστοίχιση και δημιουργία χρηστών.</div>
                </div>
                <div class="field">
                    <label for="ms_default_role">Ρόλος νέων χρηστών</label>
                    <select class="input<?= invalid('ms_default_role') ?>" id="ms_default_role" name="ms_default_role" <?= $dis ?>>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= e($r['name']) ?>" <?= $val('ms_default_role') === $r['name'] ? 'selected' : '' ?>><?= e($r['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('ms_default_role') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('mail', 16) ?> Connector Email & Ημερολόγιο</h3></div>
        <div class="card-body stack">
            <label class="setting-row" for="ms_connector_enabled" style="display:flex;gap:12px;align-items:flex-start">
                <?= $check('ms_connector_enabled') ?>
                <span><strong>Οι χρήστες συνδέουν το Microsoft 365 τους</strong><span class="help" style="display:block">Email (ανάγνωση, αποστολή, απάντηση) και Ημερολόγιο Outlook (προβολή, νέες συναντήσεις, Teams). Κάθε χρήστης βλέπει μόνο τον δικό του λογαριασμό· ποιος έχει πρόσβαση ορίζεται από τα δικαιώματα «Microsoft 365» των ρόλων.</span></span>
            </label>
        </div>
    </div>

    <?php if (!$readonly): ?>
        <div style="display:flex;justify-content:flex-end"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div>
    <?php endif; ?>
</form>
<script>
document.querySelector('[data-ms-copy]')?.addEventListener('click', function () {
    var src = document.querySelector('[data-ms-copy-src]');
    navigator.clipboard?.writeText(src.value).then(function () { window.APP && APP.toast ? APP.toast('success', 'Αντιγράφηκε') : null; });
});
</script>
