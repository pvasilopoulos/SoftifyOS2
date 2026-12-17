<?php
/** @var array $prefs, array $settings */
use App\Notifications\Notifier;
?>
<div class="page-header">
    <div>
        <h1><?= icon('bell', 22) ?> Ρυθμίσεις ειδοποιήσεων</h1>
        <p class="subtitle">Τι θέλετε να βλέπετε στο κουδούνι, τι να εμφανίζεται και ως ειδοποίηση του browser, και πότε να μη σας ενοχλεί.</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="<?= url('/notifications') ?>"><?= icon('inbox', 16) ?> Οι ειδοποιήσεις μου</a></div>
</div>

<form method="post" action="<?= url('/notifications/settings') ?>" class="stack" data-ntf-settings>
    <?= csrf_field() ?>

    <div class="card ntfs-browser" data-ntf-perm-card>
        <div class="card-body ntfs-browser-body">
            <span class="ntfs-browser-ic"><?= icon('bell', 20) ?></span>
            <div class="ntfs-browser-text">
                <strong>Ειδοποιήσεις browser</strong>
                <span class="muted" data-ntf-perm-text>Ελέγχεται…</span>
            </div>
            <div class="ntfs-browser-acts">
                <button type="button" class="btn btn-primary btn-sm" data-ntf-perm-ask hidden><?= icon('bell', 15) ?> Ενεργοποίηση</button>
                <button type="button" class="btn btn-ghost btn-sm" data-ntf-test><?= icon('zap', 15) ?> Δοκιμή</button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('inbox', 16) ?> Κατηγορίες</h3></div>
        <div class="ntfs-table" role="table">
            <div class="ntfs-row ntfs-headrow" role="row">
                <span role="columnheader">Κατηγορία</span>
                <span role="columnheader" class="ntfs-c">Στην εφαρμογή</span>
                <span role="columnheader" class="ntfs-c">Στον browser</span>
            </div>
            <?php foreach (Notifier::CATEGORIES as $k => [$label, $desc, $ic]): $p = $prefs[$k]; ?>
                <div class="ntfs-row" role="row">
                    <span class="ntfs-cat" role="cell">
                        <span class="ntfp-cat-ic ntf-c-<?= e($k) ?>"><?= icon($ic, 16) ?></span>
                        <span><strong><?= e($label) ?></strong>
                            <?php if ($p['locked']): ?><span class="ntfs-lock" title="Ο οργανισμός την έχει ορίσει υποχρεωτική"><?= icon('lock', 12) ?> υποχρεωτική</span><?php endif; ?>
                            <small class="muted"><?= e($desc) ?></small></span>
                    </span>
                    <span class="ntfs-c" role="cell">
                        <label class="switch" title="<?= $p['locked'] ? 'Υποχρεωτική από τον οργανισμό' : 'Στο κουδούνι και στη σελίδα ειδοποιήσεων' ?>">
                            <input type="checkbox" name="p[<?= e($k) ?>][in_app]" value="1" <?= $p['in_app'] ? 'checked' : '' ?> <?= $p['locked'] ? 'disabled' : '' ?> data-ntf-inapp aria-label="<?= e($label) ?>: στην εφαρμογή"><i></i>
                        </label>
                        <?php if ($p['locked']): ?><input type="hidden" name="p[<?= e($k) ?>][in_app]" value="1"><?php endif; ?>
                    </span>
                    <span class="ntfs-c" role="cell">
                        <label class="switch" title="Αναδυόμενη ειδοποίηση του browser, και όταν η καρτέλα είναι στο παρασκήνιο">
                            <input type="checkbox" name="p[<?= e($k) ?>][browser]" value="1" <?= $p['browser'] ? 'checked' : '' ?> data-ntf-browser aria-label="<?= e($label) ?>: στον browser"><i></i>
                        </label>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('clock', 16) ?> Ώρες ησυχίας &amp; ήχος</h3></div>
        <div class="card-body stack">
            <div class="ntfs-quiet">
                <div class="field"><label for="quiet_from">Από</label><input class="input" type="time" id="quiet_from" name="quiet_from" value="<?= e($settings['quiet_from']) ?>"></div>
                <div class="field"><label for="quiet_to">Έως</label><input class="input" type="time" id="quiet_to" name="quiet_to" value="<?= e($settings['quiet_to']) ?>"></div>
                <p class="help">Στις ώρες ησυχίας δεν εμφανίζονται ειδοποιήσεις browser ούτε ακούγεται ήχος· οι ειδοποιήσεις μένουν στο κουδούνι. Αφήστε κενό για καμία.</p>
            </div>
            <fieldset class="ntfs-sounds" data-ntf-sounds>
                <legend>Ήχος σε νέα ειδοποίηση <span class="help">Ακούγεται όταν φτάνει νέα ειδοποίηση και η εφαρμογή είναι ανοιχτή. Επιλέξτε για να τον ακούσετε.</span></legend>
                <div class="ntfs-sound-grid">
                    <?php foreach ([0 => ['Χωρίς ήχο', 'Μόνο ο μετρητής']] + Notifier::SOUNDS as $k => [$sl, $sd]): ?>
                        <label class="ntfs-sound">
                            <input type="radio" name="sound" value="<?= $k ?>" <?= $settings['sound'] === $k ? 'checked' : '' ?> data-ntf-sound>
                            <span class="ntfs-sound-ic"><?= icon($k ? 'bell' : 'bell-off', 16) ?></span>
                            <span class="ntfs-sound-text"><strong><?= e($sl) ?></strong><small><?= e($sd) ?></small></span>
                            <?php if ($k): ?><button type="button" class="btn-icon btn-icon-sm" data-ntf-play="<?= $k ?>" title="Ακρόαση" aria-label="Ακρόαση: <?= e($sl) ?>"><?= icon('play', 14) ?></button><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="ntfs-volume">
                    <label for="ntf_volume">Ένταση</label>
                    <input type="range" id="ntf_volume" min="10" max="100" step="5" value="70" data-ntf-volume>
                    <output data-ntf-volume-out>70%</output>
                    <span class="help">Αποθηκεύεται σε αυτή τη συσκευή.</span>
                </div>
            </fieldset>
            <?php if (App\Mail\Mailer::enabled()): ?>
                <label class="check">
                    <input type="checkbox" name="email_digest" value="1" <?= App\Mail\Digest::enabledFor((int) App\Core\Auth::id()) ? 'checked' : '' ?>>
                    <span><strong>Ημερήσια σύνοψη με email</strong> <span class="help">Κάθε πρωί (μετά τις 0<?= App\Mail\Digest::HOUR ?>:00) οι αδιάβαστες ειδοποιήσεις του τελευταίου 24ώρου, αν υπάρχουν.</span></span>
                </label>
            <?php endif; ?>
        </div>
        <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div>
    </div>
</form>
