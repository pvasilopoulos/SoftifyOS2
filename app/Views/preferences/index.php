<?php
/** @var array $prefs */
use App\Core\Preferences;

$themeIcons = ['default' => 'briefcase', 'light' => 'sun', 'dark' => 'moon', 'system' => 'monitor'];
$card = static function (string $name, string $value, string $cur, string $label, string $desc, string $ic, string $extra = '') {
    ob_start(); ?>
    <label class="pf-opt <?= $extra ?>">
        <input type="radio" name="<?= e($name) ?>" value="<?= e($value) ?>" <?= $cur === $value ? 'checked' : '' ?>>
        <span class="pf-opt-ic"><?= icon($ic, 18) ?></span>
        <span class="pf-opt-text"><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></span>
    </label>
    <?php return (string) ob_get_clean();
};
?>
<div class="page-header">
    <div>
        <h1><?= icon('user', 22) ?> Προτιμήσεις</h1>
        <p class="subtitle">Πώς βλέπετε εσείς την εφαρμογή. Οι επιλογές ισχύουν σε όλες τις συσκευές σας.</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="<?= url('/notifications/settings') ?>"><?= icon('bell', 16) ?> Ειδοποιήσεις</a></div>
</div>

<form method="post" action="<?= url('/preferences') ?>" class="stack" data-pf-form data-pf-default="<?= e(App\Core\Branding::defaultTheme()) ?>">
    <?= csrf_field() ?>
    <div class="card">
        <div class="card-header"><h3><?= icon('sun', 16) ?> Θέμα</h3></div>
        <div class="card-body">
            <div class="pf-grid pf-grid-4">
                <?php foreach (Preferences::THEMES as $k => [$l, $d]): ?>
                    <?= $card('theme', $k, $prefs['theme'], $l, $d, $themeIcons[$k], 'pf-theme-' . $k) ?>
                <?php endforeach; ?>
            </div>
            <p class="help" style="margin-top:10px">Το κουμπί ☾/☀ στην πάνω μπάρα αλλάζει επίσης το θέμα σας.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('layout', 16) ?> Εμφάνιση</h3></div>
        <div class="card-body stack">
            <div class="field">
                <label>Πυκνότητα</label>
                <div class="pf-grid pf-grid-2">
                    <?php foreach (Preferences::DENSITIES as $k => [$l, $d]): ?>
                        <?= $card('density', $k, $prefs['density'], $l, $d, $k === 'compact' ? 'list' : 'columns') ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="field">
                <label>Κίνηση</label>
                <div class="pf-grid pf-grid-2">
                    <?php foreach (Preferences::MOTION as $k => [$l, $d]): ?>
                        <?= $card('motion', $k, $prefs['motion'], $l, $d, $k === 'reduce' ? 'eye-off' : 'activity') ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('home', 16) ?> Αρχική σελίδα</h3></div>
        <div class="card-body">
            <div class="field" style="max-width:360px">
                <label for="pf_start">Μετά τη σύνδεση να ανοίγει</label>
                <select class="input" id="pf_start" name="start_page">
                    <?php foreach (Preferences::START_PAGES as $k => $l): ?>
                        <option value="<?= e($k) ?>" <?= $prefs['start_page'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="help">Αν ανοίξατε σύνδεσμο πριν συνδεθείτε, θα μεταφερθείτε σε εκείνον.</div>
            </div>
        </div>
        <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div>
    </div>
</form>
