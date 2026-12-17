<?php
/**
 * @var array $policy, array $roles, array $missing, int $minLength, string $myIp, bool $readonly
 */
use App\Core\SecurityPolicy;

$dis = $readonly ? 'disabled' : '';
$sw = static function (string $name, bool $on, string $title, string $desc) use ($dis) {
    return '<label class="switch-row sp-row"><span><strong>' . e($title) . '</strong><small>' . e($desc) . '</small></span>'
        . '<span class="switch"><input type="checkbox" name="' . e($name) . '" value="1" ' . ($on ? 'checked' : '') . ' ' . $dis . '><i></i></span></label>';
};
$dt = static fn (string $v) => $v !== '' ? date('Y-m-d\TH:i', strtotime($v)) : '';
$p = $policy;
$m = $p['maintenance'];
$b = $p['banner'];
$tfaDeadline = $p['tfa_roles'] && $p['tfa_since'] ? strtotime($p['tfa_since']) + (int) $p['tfa_grace'] * 86400 : null;
$footer = $readonly ? '' : '<div class="card-footer"><button class="btn btn-primary" type="submit">' . icon('check', 16) . ' Αποθήκευση</button></div>';
?>
<div class="page-header">
    <div>
        <h1><?= icon('shield', 22) ?> Πολιτικές ασφαλείας</h1>
        <p class="subtitle">Κανόνες κωδικών, υποχρεωτικός έλεγχος δύο βημάτων, περιορισμοί πρόσβασης, συντήρηση και ανακοινώσεις.</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="<?= url('/settings/history') ?>"><?= icon('clock', 16) ?> Ιστορικό ρυθμίσεων</a></div>
</div>

<?php if ($readonly): ?><div class="alert alert-info" style="display:block;margin-bottom:16px"><?= icon('lock', 14) ?> Μόνο ανάγνωση: χρειάζεται το δικαίωμα επεξεργασίας ρυθμίσεων.</div><?php endif; ?>

<div class="ms-grid sp-summary">
    <div class="ms-tile"><span class="ms-dot <?= $p['pw_expiry'] || $p['pw_history'] || $p['pw_symbol'] ? 'on' : '' ?>"></span><div><strong>Κωδικοί</strong><small><?= $minLength ?>+ χαρακτήρες<?= $p['pw_expiry'] ? ' · λήξη ' . (int) $p['pw_expiry'] . ' ημ.' : '' ?><?= $p['pw_history'] ? ' · ιστορικό ' . (int) $p['pw_history'] : '' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $p['tfa_roles'] ? 'on' : '' ?>"></span><div><strong>2FA</strong><small><?= $p['tfa_roles'] ? count($p['tfa_roles']) . ' ' . (count($p['tfa_roles']) === 1 ? 'ρόλος' : 'ρόλοι') : 'Προαιρετικό' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $p['access'] ? 'on' : '' ?>"></span><div><strong>Πρόσβαση</strong><small><?= $p['access'] ? count($p['access']) . ' ' . (count($p['access']) === 1 ? 'κανόνας' : 'κανόνες') : 'Χωρίς περιορισμούς' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= SecurityPolicy::maintenance() ? 'warn' : (SecurityPolicy::banner() ? 'on' : '') ?>"></span><div><strong>Συντήρηση</strong><small><?= SecurityPolicy::maintenance() ? 'Ενεργή' : (SecurityPolicy::banner() ? 'Ανακοίνωση ενεργή' : 'Ανενεργή') ?></small></div></div>
</div>

<div class="tabs" data-tabs>
    <button type="button" data-tab="passwords"><?= icon('key', 16) ?> Κωδικοί</button>
    <button type="button" data-tab="tfa"><?= icon('shield', 16) ?> Έλεγχος δύο βημάτων</button>
    <button type="button" data-tab="access"><?= icon('globe', 16) ?> Πρόσβαση</button>
    <button type="button" data-tab="maintenance"><?= icon('megaphone', 16) ?> Συντήρηση &amp; ανακοίνωση</button>
</div>

<!-- ============================================================ Κωδικοί -->
<div data-panel="passwords" hidden>
    <form method="post" action="<?= url('/settings/security-policy/passwords') ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header"><h3><?= icon('key', 16) ?> Κανόνες κωδικών</h3></div>
        <div class="card-body stack">
            <div class="sp-fields">
                <div class="field">
                    <label for="sp_min">Ελάχιστο μήκος</label>
                    <div class="up-unit"><input class="input" type="number" id="sp_min" name="password_min_length" min="6" max="64" value="<?= (int) old('password_min_length', $minLength) ?>" <?= $dis ?>><span>χαρακτήρες</span></div>
                    <?= field_error('password_min_length') ?>
                </div>
                <div class="field">
                    <label for="sp_exp">Λήξη κωδικού</label>
                    <div class="up-unit"><input class="input" type="number" id="sp_exp" name="pw_expiry" min="0" max="730" value="<?= (int) $p['pw_expiry'] ?>" <?= $dis ?>><span>ημέρες</span></div>
                    <div class="help">0 = δεν λήγει. Με τη λήξη, ο χρήστης αλλάζει κωδικό στην επόμενη σύνδεση.</div>
                </div>
                <div class="field">
                    <label for="sp_hist">Όχι επαναχρησιμοποίηση</label>
                    <div class="up-unit"><input class="input" type="number" id="sp_hist" name="pw_history" min="0" max="24" value="<?= (int) $p['pw_history'] ?>" <?= $dis ?>><span>τελευταίων κωδικών</span></div>
                    <div class="help">0 = ελέγχεται μόνο ο τρέχων κωδικός.</div>
                </div>
            </div>
            <div class="sp-rows">
                <?= $sw('pw_upper', (bool) $p['pw_upper'], 'Κεφαλαίο γράμμα', 'Τουλάχιστον ένα κεφαλαίο (Α–Ω, A–Z).') ?>
                <?= $sw('pw_lower', (bool) $p['pw_lower'], 'Πεζό γράμμα', 'Τουλάχιστον ένα πεζό (α–ω, a–z).') ?>
                <?= $sw('pw_symbol', (bool) $p['pw_symbol'], 'Σύμβολο', 'Τουλάχιστον ένα σύμβολο, π.χ. ! ? # @ €.') ?>
                <?= $sw('pw_common', (bool) $p['pw_common'], 'Απόρριψη συνηθισμένων κωδικών', 'Π.χ. password1, qwerty123, abc12345.') ?>
            </div>
            <div class="alert alert-info" style="display:block"><?= icon('info', 14) ?> Γράμματα και αριθμοί απαιτούνται πάντα. Οι νέοι κανόνες ισχύουν στην επόμενη αλλαγή κωδικού· οι υπάρχοντες κωδικοί δεν ακυρώνονται.</div>
        </div>
        <?= $footer ?>
    </form>
</div>

<!-- ============================================================ 2FA -->
<div data-panel="tfa" hidden>
    <form method="post" action="<?= url('/settings/security-policy/tfa') ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header"><h3><?= icon('shield', 16) ?> Υποχρεωτικός έλεγχος δύο βημάτων</h3></div>
        <div class="card-body stack">
            <p class="muted" style="margin:0">Οι χρήστες των ρόλων που επιλέγετε πρέπει να ενεργοποιήσουν 2FA (εφαρμογή authenticator). Μέχρι το τέλος της περιόδου χάριτος βλέπουν υπενθύμιση· μετά, η εφαρμογή ανοίγει μόνο τη σελίδα «Ασφάλεια» του προφίλ τους.</p>
            <div class="sp-roles">
                <?php foreach ($roles as $r): $on = in_array($r['name'], $p['tfa_roles'], true); ?>
                    <label class="sp-role">
                        <input type="checkbox" name="tfa_roles[]" value="<?= e($r['name']) ?>" <?= $on ? 'checked' : '' ?> <?= $dis ?>>
                        <span class="sp-role-dot" style="--c:<?= e($r['color']) ?>"></span>
                        <span class="sp-role-text"><strong><?= e($r['label']) ?></strong>
                            <small><?= $r['scope'] === 'tenant' ? 'Ρόλος οργανισμού' : 'Ρόλος πλατφόρμας' ?><?php if ($missing[$r['name']] ?? 0): ?> · <span class="<?= $on ? 'sp-warn' : '' ?>"><?= (int) $missing[$r['name']] ?> χωρίς 2FA</span><?php endif; ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="field" style="max-width:280px">
                <label for="sp_grace">Περίοδος χάριτος</label>
                <div class="up-unit"><input class="input" type="number" id="sp_grace" name="tfa_grace" min="0" max="90" value="<?= (int) $p['tfa_grace'] ?>" <?= $dis ?>><span>ημέρες</span></div>
                <div class="help">Για νέους χρήστες μετρά από τη δημιουργία του λογαριασμού τους.</div>
            </div>
            <?php if ($tfaDeadline): ?>
                <div class="alert <?= $tfaDeadline < time() ? 'alert-warning' : 'alert-info' ?>" style="display:block"><?= icon('clock', 14) ?>
                    Η απαίτηση ισχύει από <?= e(format_date($p['tfa_since'], 'd/m/Y H:i')) ?>· η περίοδος χάριτος <?= $tfaDeadline < time() ? 'έληξε' : 'λήγει' ?> <?= e(format_date(date('Y-m-d H:i:s', $tfaDeadline), 'd/m/Y H:i')) ?>.</div>
            <?php endif; ?>
        </div>
        <?= $footer ?>
    </form>
</div>

<!-- ============================================================ Πρόσβαση -->
<div data-panel="access" hidden>
    <form method="post" action="<?= url('/settings/security-policy/access') ?>" class="stack" data-sp-access>
        <?= csrf_field() ?>
        <div class="alert alert-info" style="display:block"><?= icon('info', 14) ?> Περιορίστε από πού και πότε συνδέονται οι χρήστες κάθε ρόλου. Αν κάποιος έχει πολλούς ρόλους, πρέπει να ικανοποιεί όλους τους κανόνες. Ο <strong>Super Admin</strong> εξαιρείται πάντα, για να μη μείνει ποτέ κανείς έξω. Η διεύθυνσή σας τώρα: <code><?= e($myIp) ?></code>.</div>
        <?= field_error('access') ?>
        <?php foreach ($roles as $r): if ($r['name'] === 'super_admin') continue;
            $rule = $p['access'][$r['name']] ?? null; $on = $rule !== null; $hours = !empty($rule['days']);
            $n = 'access[' . e($r['name']) . ']'; ?>
            <section class="card sp-access <?= $on ? 'is-on' : '' ?>" data-sp-rule>
                <label class="card-header sp-access-head">
                    <span class="sp-role-dot" style="--c:<?= e($r['color']) ?>"></span>
                    <span class="sp-role-text"><strong><?= e($r['label']) ?></strong><small><?= $on ? e(trim(($rule['ips'] ? count($rule['ips']) . ' διευθύνσεις' : '') . ($rule['ips'] && $hours ? ' · ' : '') . ($hours ? SecurityPolicy::hoursLabel($rule) : ''))) : 'Χωρίς περιορισμούς' ?></small></span>
                    <span class="switch"><input type="checkbox" name="<?= $n ?>[on]" value="1" <?= $on ? 'checked' : '' ?> <?= $dis ?> data-sp-toggle><i></i></span>
                </label>
                <div class="card-body sp-access-body" <?= $on ? '' : 'hidden' ?>>
                    <div class="field">
                        <label>Επιτρεπόμενες διευθύνσεις</label>
                        <textarea class="input" name="<?= $n ?>[ips]" rows="2" placeholder="π.χ. 85.72.10.4 ή 85.72.10.0/24 (μία ανά γραμμή)" <?= $dis ?>><?= e(implode("\n", $rule['ips'] ?? [])) ?></textarea>
                        <div class="help">Κενό = από παντού. Δέχεται IPv4, IPv6 και δίκτυα CIDR.</div>
                    </div>
                    <label class="check"><input type="checkbox" name="<?= $n ?>[hours_on]" value="1" <?= $hours ? 'checked' : '' ?> <?= $dis ?> data-sp-hours> Μόνο σε συγκεκριμένες ημέρες και ώρες</label>
                    <div class="sp-hours" <?= $hours ? '' : 'hidden' ?>>
                        <div class="sp-days">
                            <?php foreach (SecurityPolicy::DAYS as $d => $dl): ?>
                                <label class="sp-day"><input type="checkbox" name="<?= $n ?>[days][]" value="<?= $d ?>" <?= in_array($d, array_map('intval', $rule['days'] ?? [1, 2, 3, 4, 5]), true) ? 'checked' : '' ?> <?= $dis ?>><span><?= e($dl) ?></span></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="sp-time">
                            <input class="input" type="time" name="<?= $n ?>[from]" value="<?= e($rule['from'] ?? '08:00') ?>" aria-label="Από" <?= $dis ?>>
                            <span>έως</span>
                            <input class="input" type="time" name="<?= $n ?>[to]" value="<?= e($rule['to'] ?? '18:00') ?>" aria-label="Έως" <?= $dis ?>>
                        </div>
                        <div class="help">Ώρα πλατφόρμας (<?= e(date_default_timezone_get()) ?>). Οι ενεργές συνεδρίες τερματίζονται εκτός ωραρίου.</div>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
        <?php if (!$readonly): ?><div><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση κανόνων</button></div><?php endif; ?>
    </form>
</div>

<!-- ============================================================ Συντήρηση & ανακοίνωση -->
<div data-panel="maintenance" hidden>
    <form method="post" action="<?= url('/settings/security-policy/maintenance') ?>" class="stack">
        <?= csrf_field() ?>
        <div class="card">
            <div class="card-header"><h3><?= icon('alert', 16) ?> Λειτουργία συντήρησης</h3></div>
            <div class="card-body stack">
                <?= $sw('maintenance_on', !empty($m['on']), 'Ενεργή συντήρηση', 'Οι χρήστες αποσυνδέονται και η σύνδεση κλείνει. Εσείς και όσοι επεξεργάζονται ρυθμίσεις συνεχίζετε κανονικά.') ?>
                <div class="field">
                    <label for="sp_mmsg">Μήνυμα στη σελίδα σύνδεσης</label>
                    <input class="input" id="sp_mmsg" name="maintenance_message" maxlength="300" value="<?= e($m['message']) ?>" placeholder="π.χ. Αναβάθμιση συστήματος· επιστρέφουμε στις 22:00." <?= $dis ?>>
                </div>
                <div class="sp-fields">
                    <div class="field">
                        <label for="sp_muntil">Αυτόματη λήξη</label>
                        <input class="input" type="datetime-local" id="sp_muntil" name="maintenance_until" value="<?= e($dt((string) $m['until'])) ?>" <?= $dis ?>>
                        <div class="help">Κενό = μέχρι να την απενεργοποιήσετε.</div>
                    </div>
                    <div class="field">
                        <label for="sp_mips">Επιτρεπόμενες διευθύνσεις</label>
                        <textarea class="input" id="sp_mips" name="maintenance_ips" rows="2" placeholder="προαιρετικά, π.χ. το γραφείο" <?= $dis ?>><?= e(implode("\n", (array) $m['ips'])) ?></textarea>
                        <?= field_error('maintenance_ips') ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('megaphone', 16) ?> Μπάρα ανακοίνωσης</h3></div>
            <div class="card-body stack">
                <?= $sw('banner_on', !empty($b['on']), 'Εμφάνιση ανακοίνωσης', 'Μια λωρίδα στο πάνω μέρος της εφαρμογής, για όλους τους χρήστες.') ?>
                <div class="field">
                    <label for="sp_btext">Κείμενο</label>
                    <input class="input" id="sp_btext" name="banner_text" maxlength="240" value="<?= e($b['text']) ?>" placeholder="π.χ. Το Σάββατο 10:00–12:00 θα γίνει προγραμματισμένη συντήρηση." <?= $dis ?> data-sp-btext>
                </div>
                <div class="sp-fields">
                    <div class="field">
                        <label for="sp_blevel">Τύπος</label>
                        <select class="input" id="sp_blevel" name="banner_level" <?= $dis ?> data-sp-blevel>
                            <?php foreach (SecurityPolicy::LEVELS as $k => $l): ?><option value="<?= $k ?>" <?= $b['level'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="sp_blink">Σύνδεσμος «Περισσότερα»</label>
                        <input class="input" id="sp_blink" name="banner_link" value="<?= e($b['link']) ?>" placeholder="https://… ή /σελίδα" <?= $dis ?>>
                        <?= field_error('banner_link') ?>
                    </div>
                    <div class="field">
                        <label for="sp_buntil">Εμφάνιση έως</label>
                        <input class="input" type="datetime-local" id="sp_buntil" name="banner_until" value="<?= e($dt((string) $b['until'])) ?>" <?= $dis ?>>
                    </div>
                </div>
                <div class="sp-banner-preview" data-sp-bprev>
                    <div class="app-banner app-banner-<?= e($b['level']) ?>"><?= icon('megaphone', 15) ?><span data-sp-bprev-text><?= e($b['text'] ?: 'Προεπισκόπηση ανακοίνωσης') ?></span></div>
                </div>
            </div>
        </div>
        <?php if (!$readonly): ?><div><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div><?php endif; ?>
    </form>
</div>
