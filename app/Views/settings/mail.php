<?php
/** @var array $c, bool $hasPass, array $accounts, array $log, bool $readonly */
use App\Mail\Mailer;

$dis = $readonly ? 'disabled' : '';
$v = static fn (string $k) => (string) old($k, $c[$k] ?? '');
$driver = $v('mail_driver');
$kinds = ['test' => 'Δοκιμή', 'reset' => 'Επαναφορά κωδικού', 'invite' => 'Πρόσκληση', 'digest' => 'Σύνοψη', 'other' => 'Άλλο'];
?>
<div class="page-header">
    <div>
        <h1><?= icon('mail', 22) ?> Αποστολή email</h1>
        <p class="subtitle">Πώς στέλνει η εφαρμογή email: επαναφορά κωδικού, προσκλήσεις νέων μελών, ημερήσια σύνοψη ειδοποιήσεων.</p>
    </div>
</div>

<?php if ($readonly): ?><div class="alert alert-info" style="display:block;margin-bottom:16px"><?= icon('lock', 14) ?> Μόνο ανάγνωση: χρειάζεται το δικαίωμα επεξεργασίας ρυθμίσεων.</div><?php endif; ?>

<div class="ml-layout">
    <form method="post" action="<?= url('/settings/mail') ?>" class="card" data-mail-form>
        <?= csrf_field() ?>
        <div class="card-header"><h3>Τρόπος αποστολής</h3></div>
        <div class="card-body stack">
            <div class="ml-drivers">
                <?php foreach (Mailer::DRIVERS as $k => [$label, $desc]): ?>
                    <label class="ml-driver">
                        <input type="radio" name="mail_driver" value="<?= $k ?>" <?= $driver === $k ? 'checked' : '' ?> <?= $dis ?> data-mail-driver>
                        <span><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="grid grid-2" data-mail-show="smtp,log,microsoft">
                <div class="field" data-mail-show="smtp,log">
                    <label for="mail_from_address">Διεύθυνση αποστολέα</label>
                    <input class="input<?= invalid('mail_from_address') ?>" type="email" id="mail_from_address" name="mail_from_address" value="<?= e($v('mail_from_address')) ?>" placeholder="noreply@softify.gr" <?= $dis ?>>
                    <?= field_error('mail_from_address') ?>
                </div>
                <div class="field">
                    <label for="mail_from_name">Όνομα αποστολέα</label>
                    <input class="input" id="mail_from_name" name="mail_from_name" value="<?= e($v('mail_from_name')) ?>" maxlength="80" <?= $dis ?>>
                </div>
            </div>

            <fieldset class="ml-box" data-mail-show="smtp">
                <legend>Διακομιστής SMTP</legend>
                <div class="ml-smtp">
                    <div class="field">
                        <label for="smtp_host">Διακομιστής</label>
                        <input class="input<?= invalid('smtp_host') ?>" id="smtp_host" name="smtp_host" value="<?= e($v('smtp_host')) ?>" placeholder="mail.softify.gr" autocomplete="off" <?= $dis ?>>
                        <?= field_error('smtp_host') ?>
                    </div>
                    <div class="field">
                        <label for="smtp_port">Θύρα</label>
                        <input class="input" type="number" id="smtp_port" name="smtp_port" value="<?= e($v('smtp_port')) ?>" min="1" max="65535" <?= $dis ?>>
                    </div>
                    <div class="field">
                        <label for="smtp_encryption">Κρυπτογράφηση</label>
                        <select class="input" id="smtp_encryption" name="smtp_encryption" <?= $dis ?> data-mail-enc>
                            <?php foreach (Mailer::ENCRYPTIONS as $k => $label): ?>
                                <option value="<?= $k ?>" <?= $v('smtp_encryption') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="smtp_username">Όνομα χρήστη</label>
                        <input class="input" id="smtp_username" name="smtp_username" value="<?= e($v('smtp_username')) ?>" autocomplete="off" <?= $dis ?>>
                    </div>
                    <div class="field">
                        <label for="smtp_password">Κωδικός</label>
                        <input class="input" type="password" id="smtp_password" name="smtp_password" autocomplete="new-password" placeholder="<?= $hasPass ? '•••••••• (αποθηκευμένος)' : '' ?>" <?= $dis ?>>
                        <div class="help"><?= $hasPass ? 'Αφήστε κενό για να μείνει ο αποθηκευμένος.' : 'Αποθηκεύεται κρυπτογραφημένος.' ?></div>
                        <?php if ($hasPass && !$readonly): ?>
                            <label class="check"><input type="checkbox" name="smtp_password_clear" value="1"><span>Διαγραφή αποθηκευμένου κωδικού</span></label>
                        <?php endif; ?>
                    </div>
                </div>
            </fieldset>

            <fieldset class="ml-box" data-mail-show="microsoft">
                <legend>Λογαριασμός Microsoft 365</legend>
                <?php if (!$accounts): ?>
                    <p class="muted">Δεν υπάρχει συνδεδεμένος λογαριασμός Microsoft. Συνδέστε έναν από <a href="<?= url('/m365') ?>">Ο λογαριασμός μου Microsoft</a> (με δικαίωμα αποστολής email).</p>
                <?php endif; ?>
                <div class="field">
                    <label for="mail_ms_user">Αποστολή από</label>
                    <select class="input<?= invalid('mail_ms_user') ?>" id="mail_ms_user" name="mail_ms_user" <?= $dis ?>>
                        <option value="">— Επιλέξτε —</option>
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int) $a['id'] ?>" <?= $v('mail_ms_user') === (string) $a['id'] ? 'selected' : '' ?>><?= e($a['name'] . ($a['email'] ? ' · ' . $a['email'] : '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('mail_ms_user') ?>
                    <div class="help">Τα email φεύγουν από το γραμματοκιβώτιο αυτού του λογαριασμού (χωρίς αντίγραφο στα Απεσταλμένα).</div>
                </div>
            </fieldset>

            <div class="field" data-mail-show="smtp,log,microsoft">
                <label for="app_url">Διεύθυνση εφαρμογής για συνδέσμους</label>
                <input class="input<?= invalid('app_url') ?>" id="app_url" name="app_url" value="<?= e($v('app_url')) ?>" placeholder="https://app2.softify.gr" <?= $dis ?>>
                <?= field_error('app_url') ?>
                <div class="help">Χρησιμοποιείται στους συνδέσμους των email (π.χ. στη σύνοψη που στέλνει το cron). Κενό = η διεύθυνση του τρέχοντος αιτήματος.</div>
            </div>
        </div>
        <?php if (!$readonly): ?><div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div><?php endif; ?>
    </form>

    <div class="stack">
        <form method="post" action="<?= url('/settings/mail/test') ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header"><h3><?= icon('send', 16) ?> Δοκιμή αποστολής</h3></div>
            <div class="card-body stack">
                <p class="muted">Στέλνει δοκιμαστικό email με τις <strong>αποθηκευμένες</strong> ρυθμίσεις.</p>
                <div class="field">
                    <label for="test_to">Παραλήπτης</label>
                    <input class="input" type="email" id="test_to" name="to" value="<?= e((string) (App\Core\Auth::user()['email'] ?? '')) ?>" <?= $dis ?>>
                </div>
            </div>
            <?php if (!$readonly): ?><div class="card-footer"><button class="btn btn-ghost" type="submit" <?= $c['mail_driver'] === 'off' ? 'disabled title="Η αποστολή είναι απενεργοποιημένη"' : '' ?>><?= icon('send', 16) ?> Αποστολή δοκιμής</button></div><?php endif; ?>
        </form>

        <div class="card">
            <div class="card-header"><h3><?= icon('activity', 16) ?> Τελευταίες αποστολές</h3></div>
            <?php if (!$log): ?>
                <div class="empty"><p>Δεν έχει σταλεί email ακόμη.</p></div>
            <?php else: ?>
                <ul class="ml-log">
                    <?php foreach ($log as $l): ?>
                        <li>
                            <span class="ml-st <?= $l['status'] === 'sent' ? 'ok' : 'bad' ?>" title="<?= $l['status'] === 'sent' ? 'Στάλθηκε' : 'Απέτυχε' ?>"><?= icon($l['status'] === 'sent' ? 'check' : 'x', 12) ?></span>
                            <div>
                                <strong><?= e($l['subject']) ?></strong>
                                <small><?= e($l['to_address']) ?> · <?= e($kinds[$l['kind']] ?? $l['kind']) ?> · <?= e(format_date($l['created_at'], 'd/m H:i')) ?></small>
                                <?php if ($l['error']): ?><small class="ml-err"><?= e($l['error']) ?></small><?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
