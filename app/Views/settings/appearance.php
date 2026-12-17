<?php
/**
 * @var array $platform, ?array $org, string $tenantName, string $configTz
 * @var bool $canGlobal, bool $seeGlobal, bool $canTenant
 */
use App\Core\Branding;
use App\Core\Locale;

$img = static fn (string $f) => $f !== '' ? url('/branding/' . $f) : '';

/** Λογότυπο / favicon με προεπισκόπηση, ανέβασμα και αφαίρεση */
$imageField = static function (string $kind, string $file, string $label, string $help, bool $dis, string $fallback) use ($img) {
    $id = 'ap_' . $kind . '_' . substr(md5($label), 0, 4);
    ob_start(); ?>
    <div class="ap-image" data-ap-image>
        <div class="ap-image-preview <?= $kind === 'favicon' ? 'is-favicon' : '' ?>" data-ap-preview>
            <?php if ($file !== ''): ?><img src="<?= e($img($file)) ?>" alt=""><?php else: ?><span class="ap-image-empty"><?= e($fallback) ?></span><?php endif; ?>
        </div>
        <div class="ap-image-body">
            <label for="<?= $id ?>"><strong><?= e($label) ?></strong></label>
            <span class="help"><?= e($help) ?></span>
            <?= field_error($kind) ?>
            <div class="ap-image-acts">
                <label class="btn btn-ghost btn-sm <?= $dis ? 'disabled' : '' ?>"><?= icon('upload', 15) ?> <?= $file !== '' ? 'Αλλαγή' : 'Ανέβασμα' ?>
                    <input type="file" id="<?= $id ?>" name="<?= $kind ?>" accept="<?= $kind === 'favicon' ? '.ico,.png,.jpg,.jpeg,.webp,.gif' : '.png,.jpg,.jpeg,.webp,.gif' ?>" hidden <?= $dis ? 'disabled' : '' ?> data-ap-file></label>
                <?php if ($file !== ''): ?>
                    <label class="check ap-remove"><input type="checkbox" name="remove_<?= $kind ?>" value="1" <?= $dis ? 'disabled' : '' ?> data-ap-remove> Αφαίρεση</label>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php return (string) ob_get_clean();
};

/** Επιλογή χρώματος με έτοιμες αποχρώσεις */
$colorField = static function (string $value, string $inherit, bool $dis) {
    $cur = $value !== '' ? $value : '';
    ob_start(); ?>
    <div class="field ap-color" data-ap-color>
        <label>Βασικό χρώμα</label>
        <div class="ap-swatches" role="radiogroup" aria-label="Βασικό χρώμα">
            <label class="ap-swatch ap-swatch-inherit" title="<?= e($inherit) ?>" aria-label="<?= e($inherit) ?>">
                <input type="radio" name="brand_color" value="" <?= $cur === '' ? 'checked' : '' ?> <?= $dis ? 'disabled' : '' ?>><span><?= icon('refresh', 14) ?></span>
            </label>
            <?php foreach (Branding::PRESETS as $c): ?>
                <label class="ap-swatch" title="<?= e($c) ?>" style="--sw:<?= e($c) ?>">
                    <input type="radio" name="brand_color" value="<?= e($c) ?>" <?= $cur === $c ? 'checked' : '' ?> <?= $dis ? 'disabled' : '' ?>><span></span>
                </label>
            <?php endforeach; ?>
            <label class="ap-swatch ap-swatch-custom" title="Δικό σας χρώμα">
                <input type="radio" name="brand_color" value="<?= e($cur !== '' && !in_array($cur, Branding::PRESETS, true) ? $cur : '#0f766e') ?>" <?= $cur !== '' && !in_array($cur, Branding::PRESETS, true) ? 'checked' : '' ?> <?= $dis ? 'disabled' : '' ?> data-ap-custom-radio>
                <span><input type="color" value="<?= e($cur !== '' && !in_array($cur, Branding::PRESETS, true) ? $cur : '#0f766e') ?>" aria-label="Δικό σας χρώμα" <?= $dis ? 'disabled' : '' ?> data-ap-custom></span>
            </label>
        </div>
        <div class="help">Το ↺ σημαίνει: <?= e(mb_strtolower($inherit)) ?>. Πολύ ανοιχτά χρώματα δεν γίνονται δεκτά, για να διαβάζεται το κείμενο στα κουμπιά.</div>
        <?= field_error('brand_color') ?>
    </div>
    <?php return (string) ob_get_clean();
};

/** Μορφές ημερομηνίας / ώρας / αριθμών. $inherit: κείμενο για την κενή επιλογή */
$formatFields = static function (array $v, string $inherit, bool $dis) {
    $sel = static function (string $name, string $label, array $opts, string $cur) use ($inherit, $dis) {
        ob_start(); ?>
        <div class="field">
            <label for="ap_<?= $name ?>_<?= $inherit === '' ? 'p' : 'o' ?>"><?= e($label) ?></label>
            <select class="input" id="ap_<?= $name ?>_<?= $inherit === '' ? 'p' : 'o' ?>" name="<?= $name ?>" <?= $dis ? 'disabled' : '' ?> data-ap-fmt="<?= $name ?>">
                <option value=""><?= e($inherit !== '' ? $inherit : 'Προεπιλογή') ?></option>
                <?php foreach ($opts as $k => $ex): ?><option value="<?= e($k) ?>" <?= $cur === $k ? 'selected' : '' ?>><?= e(is_array($ex) ? $ex[2] : $ex) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php return (string) ob_get_clean();
    };
    return '<div class="ap-formats">'
        . $sel('date_format', 'Ημερομηνία', Locale::DATE_FORMATS, $v['date_format'])
        . $sel('time_format', 'Ώρα', Locale::TIME_FORMATS, $v['time_format'])
        . $sel('number_format', 'Αριθμοί & ποσά', Locale::NUMBER_FORMATS, $v['number_format'])
        . '</div>';
};
$preview = '<div class="ap-preview" data-ap-preview-box aria-hidden="true"><span class="ap-preview-label">Προεπισκόπηση</span>'
    . '<div class="ap-preview-row"><button type="button" class="btn btn-primary btn-sm" tabindex="-1">Αποθήκευση</button><span class="badge" data-ap-sample-badge>Νέο</span><a href="#" tabindex="-1" onclick="return false">Σύνδεσμος</a></div>'
    . '<div class="ap-preview-row muted"><span data-ap-sample-date></span> · <span data-ap-sample-money></span></div></div>';
?>
<div class="page-header">
    <div>
        <h1><?= icon('sun', 22) ?> Εμφάνιση &amp; περιοχή</h1>
        <p class="subtitle">Λογότυπο, χρώμα και θέμα της εφαρμογής, και πώς εμφανίζονται ημερομηνίες, ώρες και ποσά.</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="<?= url('/preferences') ?>"><?= icon('user', 16) ?> Οι προτιμήσεις μου</a></div>
</div>

<div class="tabs" data-tabs>
    <?php if ($org !== null): ?><button type="button" data-tab="org"><?= icon('briefcase', 16) ?> Οργανισμός<?= $tenantName !== '' ? ': ' . e($tenantName) : '' ?></button><?php endif; ?>
    <?php if ($seeGlobal): ?><button type="button" data-tab="platform"><?= icon('globe', 16) ?> Πλατφόρμα</button><?php endif; ?>
</div>

<?php if ($org !== null): $dis = !$canTenant; ?>
<div data-panel="org" hidden>
    <form method="post" action="<?= url('/settings/appearance/organization') ?>" enctype="multipart/form-data" class="stack" data-ap-form>
        <?= csrf_field() ?>
        <?php if ($dis): ?><div class="alert alert-info" style="display:block"><?= icon('lock', 14) ?> Μόνο ανάγνωση: χρειάζεται το δικαίωμα ρυθμίσεων οργανισμού.</div><?php endif; ?>
        <div class="card">
            <div class="card-header"><h3><?= icon('image', 16) ?> Ταυτότητα οργανισμού</h3></div>
            <div class="card-body stack">
                <?= $imageField('logo', $org['brand_logo'], 'Λογότυπο οργανισμού', 'Στο μενού της εφαρμογής και στις προσφορές/τιμολόγια. PNG, JPG ή WEBP, έως 2 MB· ιδανικά τετράγωνο ή οριζόντιο με διάφανο φόντο.', $dis, mb_strtoupper(mb_substr($tenantName ?: 'S', 0, 1))) ?>
                <?= $colorField($org['brand_color'], 'Όπως η πλατφόρμα', $dis) ?>
                <?= $preview ?>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('globe', 16) ?> Μορφές</h3></div>
            <div class="card-body stack">
                <?= $formatFields($org, 'Όπως η πλατφόρμα', $dis) ?>
                <p class="help">Ισχύουν για όλα τα μέλη του οργανισμού, σε λίστες, εγγραφές, προσφορές και τιμολόγια.</p>
            </div>
            <?php if (!$dis): ?><div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if ($seeGlobal): $dis = !$canGlobal; ?>
<div data-panel="platform" hidden>
    <form method="post" action="<?= url('/settings/appearance') ?>" enctype="multipart/form-data" class="stack" data-ap-form>
        <?= csrf_field() ?>
        <?php if ($dis): ?><div class="alert alert-info" style="display:block"><?= icon('lock', 14) ?> Μόνο ανάγνωση: χρειάζεται το δικαίωμα επεξεργασίας ρυθμίσεων.</div><?php endif; ?>
        <div class="card">
            <div class="card-header"><h3><?= icon('image', 16) ?> Ταυτότητα εφαρμογής</h3></div>
            <div class="card-body stack">
                <div class="ap-images">
                    <?= $imageField('logo', $platform['brand_logo'], 'Λογότυπο', 'Στη σελίδα σύνδεσης και σε όσους οργανισμούς δεν έχουν δικό τους. PNG, JPG ή WEBP, έως 2 MB.', $dis, mb_strtoupper(mb_substr((string) setting('app_name', 'S'), 0, 1))) ?>
                    <?= $imageField('favicon', $platform['brand_favicon'], 'Εικονίδιο καρτέλας (favicon)', 'Τετράγωνη εικόνα ICO ή PNG, ιδανικά 64×64, έως 512 KB.', $dis, 'S') ?>
                </div>
                <?= $colorField($platform['brand_color'], 'Το αρχικό χρώμα (μωβ)', $dis) ?>
                <div class="field">
                    <label>Προεπιλεγμένο θέμα</label>
                    <div class="up-mode ap-theme">
                        <?php foreach (Branding::THEMES as $k => $l): ?>
                            <label class="up-mode-opt"><input type="radio" name="brand_theme" value="<?= $k ?>" <?= $platform['brand_theme'] === $k ? 'checked' : '' ?> <?= $dis ? 'disabled' : '' ?>><span><strong><?= e($l) ?></strong></span></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="help">Για όσους δεν έχουν διαλέξει θέμα στις προτιμήσεις τους.</div>
                </div>
                <?= $preview ?>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('lock', 16) ?> Σελίδα σύνδεσης</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="ap_lt">Τίτλος</label>
                    <input class="input" id="ap_lt" name="brand_login_title" maxlength="120" value="<?= e(old('brand_login_title', $platform['brand_login_title'])) ?>" placeholder="Πελάτες, ομάδα και δεδομένα, μαζί και με ασφάλεια." <?= $dis ? 'disabled' : '' ?>>
                </div>
                <div class="field">
                    <label for="ap_ls">Υπότιτλος</label>
                    <input class="input" id="ap_ls" name="brand_login_subtitle" maxlength="240" value="<?= e(old('brand_login_subtitle', $platform['brand_login_subtitle'])) ?>" placeholder="Πωλήσεις, δραστηριότητες, τιμολόγηση και επικοινωνία της ομάδας, με τη βοήθεια του SoftiAI." <?= $dis ? 'disabled' : '' ?>>
                    <div class="help">Αφήστε κενό για τα προεπιλεγμένα κείμενα.</div>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('globe', 16) ?> Περιοχή</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="ap_tz">Ζώνη ώρας</label>
                    <select class="input" id="ap_tz" name="timezone" <?= $dis ? 'disabled' : '' ?>>
                        <option value="">Όπως το config.php (<?= e($configTz) ?>)</option>
                        <?php foreach (Locale::timezones() as $group => $zones): ?>
                            <optgroup label="<?= e($group) ?>">
                                <?php foreach ($zones as $z): ?><option value="<?= e($z) ?>" <?= $platform['timezone'] === $z ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $z)) ?></option><?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <div class="help">Ώρα τώρα: <strong><?= e(date('H:i')) ?></strong> (<?= e(date_default_timezone_get()) ?>). Η αλλαγή δεν μετατρέπει ώρες που έχουν ήδη αποθηκευτεί· ορίστε τη στην αρχή της χρήσης.</div>
                    <?= field_error('timezone') ?>
                </div>
                <?= $formatFields($platform, '', $dis) ?>
                <p class="help">Κάθε οργανισμός μπορεί να ορίσει δικές του μορφές.</p>
            </div>
            <?php if (!$dis): ?><div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>
