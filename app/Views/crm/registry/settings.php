<?php
/** @var string $aadeUser, $callerAfm; bool $hasAadePass, $hasGemiKey, $testMode */
$aadeOn = $aadeUser !== '' && $hasAadePass;
?>
<div class="page-header">
    <div>
        <h1>ΑΑΔΕ &amp; ΓΕΜΗ</h1>
        <p class="subtitle">Άντληση στοιχείων πελατών από το μητρώο της ΑΑΔΕ και το Γενικό Εμπορικό Μητρώο, για τον οργανισμό σας.</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/registry/bulk') ?>"><?= icon('refresh', 16) ?> Μαζική ενημέρωση</a>
    </div>
</div>

<?php if ($testMode): ?>
    <div class="alert alert-warning" style="margin-bottom:16px"><?= icon('alert', 16) ?> <span><strong>Δοκιμαστική λειτουργία ενεργή:</strong>&nbsp;δεν γίνεται καμία κλήση σε ΑΑΔΕ ή ΓΕΜΗ· επιστρέφονται ψεύτικα στοιχεία («ΔΟΚΙΜΑΣΤΙΚΗ ΕΠΙΧΕΙΡΗΣΗ…»). Απενεργοποιήστε την πριν από πραγματική χρήση.</span></div>
<?php endif; ?>

<div class="ms-grid" style="margin-bottom:16px">
    <div class="ms-tile"><span class="ms-dot <?= $aadeOn || $testMode ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong>ΑΑΔΕ</strong><small><?= $aadeOn ? 'Κωδικοί ειδικής χρήσης αποθηκευμένοι.' : 'Χρειάζονται κωδικοί ειδικής χρήσης.' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $hasGemiKey || $testMode ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong>ΓΕΜΗ</strong><small><?= $hasGemiKey ? 'Το api_key είναι αποθηκευμένο.' : 'Χρειάζεται api_key.' ?></small></div></div>
</div>

<form method="post" action="<?= url('/crm/registry/settings') ?>" class="stack" autocomplete="off">
    <?= csrf_field() ?>

    <div class="card">
        <div class="card-header"><h3><?= icon('shield', 16) ?> ΑΑΔΕ — Αναζήτηση βασικών στοιχείων μητρώου</h3></div>
        <div class="card-body stack">
            <details class="alert alert-info" style="display:block" <?= $aadeOn ? '' : 'open' ?>>
                <summary style="cursor:pointer;font-weight:600">Πώς παίρνετε κωδικούς (μία φορά, με τους κωδικούς Taxisnet της επιχείρησης)</summary>
                <ol style="margin:8px 0 0 18px;padding:0;line-height:1.7">
                    <li>Εγγραφή στην υπηρεσία «Αναζήτηση βασικών στοιχείων μητρώου επιχειρήσεων» της ΑΑΔΕ (www1.aade.gr → wspublicreg).</li>
                    <li>Δημιουργία <strong>κωδικών ειδικής χρήσης</strong> από την εφαρμογή «Διαχείριση ειδικών κωδικών» (www1.aade.gr → tokenservices).</li>
                    <li>Συμπληρώστε εδώ το όνομα χρήστη και τον κωδικό ειδικής χρήσης. <strong>Όχι</strong> τους κωδικούς Taxisnet.</li>
                </ol>
            </details>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
                <div class="field">
                    <label for="registry_aade_user">Όνομα χρήστη (ειδικής χρήσης)</label>
                    <input class="input mono<?= invalid('registry_aade_user') ?>" id="registry_aade_user" name="registry_aade_user" value="<?= e((string) old('registry_aade_user', $aadeUser)) ?>" autocomplete="off">
                    <?= field_error('registry_aade_user') ?>
                </div>
                <div class="field">
                    <label for="registry_aade_pass">Κωδικός (ειδικής χρήσης)</label>
                    <input class="input mono" type="password" id="registry_aade_pass" name="registry_aade_pass" value="" autocomplete="new-password" placeholder="<?= $hasAadePass ? '•••••••• (αποθηκευμένος — αφήστε κενό για να μείνει)' : '' ?>">
                    <?php if ($hasAadePass): ?><label class="check small" style="margin-top:6px"><input type="checkbox" name="clear_registry_aade_pass" value="1"> Διαγραφή αποθηκευμένου κωδικού</label><?php endif; ?>
                </div>
                <div class="field">
                    <label for="registry_aade_caller_afm">ΑΦΜ καλούντος (προαιρετικό)</label>
                    <input class="input mono<?= invalid('registry_aade_caller_afm') ?>" id="registry_aade_caller_afm" name="registry_aade_caller_afm" value="<?= e((string) old('registry_aade_caller_afm', $callerAfm)) ?>" inputmode="numeric" maxlength="12">
                    <?= field_error('registry_aade_caller_afm') ?>
                    <div class="help">Αν μείνει κενό, χρησιμοποιείται ο ΑΦΜ στον οποίο ανήκουν οι κωδικοί.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('building', 16) ?> ΓΕΜΗ — Open Data API</h3></div>
        <div class="card-body stack">
            <details class="alert alert-info" style="display:block" <?= $hasGemiKey ? '' : 'open' ?>>
                <summary style="cursor:pointer;font-weight:600">Πώς παίρνετε api_key</summary>
                <ol style="margin:8px 0 0 18px;padding:0;line-height:1.7">
                    <li>Αίτηση πρόσβασης στο <strong>opendata.businessportal.gr</strong> → «Εγγραφή».</li>
                    <li>Μόλις εγκριθεί, λαμβάνετε το προσωπικό <code>api_key</code>. Συμπληρώστε το εδώ.</li>
                </ol>
            </details>
            <div class="field" style="max-width:520px">
                <label for="registry_gemi_key">api_key</label>
                <input class="input mono" type="password" id="registry_gemi_key" name="registry_gemi_key" value="" autocomplete="new-password" placeholder="<?= $hasGemiKey ? '•••••••• (αποθηκευμένο — αφήστε κενό για να μείνει)' : '' ?>">
                <?php if ($hasGemiKey): ?><label class="check small" style="margin-top:6px"><input type="checkbox" name="clear_registry_gemi_key" value="1"> Διαγραφή αποθηκευμένου api_key</label><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('settings', 16) ?> Λειτουργία</h3></div>
        <div class="card-body stack">
            <label class="switch-row">
                <span><strong>Δοκιμαστική λειτουργία</strong><small class="muted">Ψεύτικα στοιχεία χωρίς κλήσεις σε ΑΑΔΕ/ΓΕΜΗ, για να δοκιμάσετε τη ροή πριν έχετε κωδικούς.</small></span>
                <span class="switch"><input type="checkbox" name="registry_test_mode" value="1" <?= $testMode ? 'checked' : '' ?>><i></i></span>
            </label>
            <p class="small muted">Οι κωδικοί αποθηκεύονται κρυπτογραφημένοι και δεν εμφανίζονται ξανά. Κάθε άντληση και κάθε ενημέρωση καταγράφεται στην Καταγραφή ενεργειών.</p>
        </div>
    </div>

    <div class="sticky-footer">
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
    </div>
</form>

<div class="card" style="margin-top:16px" data-registry-test>
    <div class="card-header"><h3><?= icon('zap', 16) ?> Δοκιμή σύνδεσης</h3></div>
    <div class="card-body">
        <div class="flex gap" style="flex-wrap:wrap;align-items:flex-end">
            <div class="field" style="margin:0"><label for="rt_afm">ΑΦΜ για δοκιμή</label><input class="input mono" id="rt_afm" inputmode="numeric" maxlength="12" placeholder="π.χ. ο ΑΦΜ σας"></div>
            <button type="button" class="btn btn-ghost" data-registry-test-btn="aade">Δοκιμή ΑΑΔΕ</button>
            <button type="button" class="btn btn-ghost" data-registry-test-btn="gemi">Δοκιμή ΓΕΜΗ</button>
        </div>
        <p class="small" data-registry-test-out style="margin:10px 0 0"></p>
        <p class="small muted" style="margin:6px 0 0">Η δοκιμή χρησιμοποιεί τις <strong>αποθηκευμένες</strong> ρυθμίσεις· αποθηκεύστε πρώτα.</p>
    </div>
</div>
