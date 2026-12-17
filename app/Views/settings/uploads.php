<?php
/**
 * @var array $global, ?array $tenant, ?array $effective, int $used, string $tenantName, int $serverMax, string $root, bool $rootOk
 * @var bool $canGlobal, bool $canRoot, bool $canTenant, bool $seeGlobal, array $blocked
 */
use App\Files\Files;
use App\Files\UploadPolicy;

$mb = static fn (int $bytes): string => format_bytes($bytes);
$quotaParts = static function (int $quotaMb): array {
    if ($quotaMb <= 0) {
        return ['', 'GB'];
    }
    return $quotaMb % 1024 === 0 ? [(string) ($quotaMb / 1024), 'GB'] : [(string) $quotaMb, 'MB'];
};

/** Μία περιοχή (αρχεία / μηνύματα) της φόρμας. $isTenant: τα κενά σημαίνουν «όπως τα γενικά» */
$section = static function (string $ctx, array $c, bool $isTenant, bool $disabled, array $g) {
    [$label, $desc, $ic] = UploadPolicy::CONTEXTS[$ctx];
    $dis = $disabled ? 'disabled' : '';
    $n = 'p[' . $ctx . ']';
    $idp = ($isTenant ? 't' : 'g') . '_' . $ctx;
    ob_start(); ?>
    <section class="up-ctx" data-up-ctx>
        <header class="up-ctx-head">
            <span class="up-ctx-icon"><?= icon($ic, 18) ?></span>
            <div><h4><?= e($label) ?></h4><p class="muted"><?= e($desc) ?></p></div>
        </header>
        <div class="up-limits">
            <div class="field">
                <label for="<?= $idp ?>_mb">Μέγιστο μέγεθος αρχείου</label>
                <div class="up-unit"><input class="input" type="number" min="<?= $isTenant ? 0 : 1 ?>" max="<?= UploadPolicy::HARD_MAX_MB ?>" step="1" id="<?= $idp ?>_mb" name="<?= $n ?>[max_mb]"
                    value="<?= $isTenant && !$c['max_mb'] ? '' : (int) $c['max_mb'] ?>" placeholder="<?= $isTenant ? 'όπως γενικά (' . (int) $g['max_mb'] . ')' : '' ?>" <?= $dis ?>><span>MB</span></div>
                <?php if ($isTenant): ?><div class="help">Έως <?= (int) $g['max_mb'] ?> MB (γενικό όριο).</div><?php endif; ?>
            </div>
            <div class="field">
                <label for="<?= $idp ?>_files"><?= $ctx === 'messages' ? 'Αρχεία ανά μήνυμα' : 'Αρχεία ανά ανέβασμα' ?></label>
                <div class="up-unit"><input class="input" type="number" min="<?= $isTenant ? 0 : 1 ?>" max="<?= UploadPolicy::HARD_MAX_FILES ?>" step="1" id="<?= $idp ?>_files" name="<?= $n ?>[max_files]"
                    value="<?= $isTenant && !$c['max_files'] ? '' : (int) $c['max_files'] ?>" placeholder="<?= $isTenant ? 'όπως γενικά (' . (int) $g['max_files'] . ')' : '' ?>" <?= $dis ?>><span>αρχεία</span></div>
            </div>
        </div>

        <fieldset class="up-types" <?= $dis ?>>
            <legend>Επιτρεπόμενοι τύποι</legend>
            <div class="up-mode" role="radiogroup">
                <label class="up-mode-opt"><input type="radio" name="<?= $n ?>[mode]" value="all" <?= $c['mode'] !== 'only' ? 'checked' : '' ?> data-up-mode>
                    <span><strong><?= $isTenant ? 'Όπως τα γενικά' : 'Όλοι οι τύποι' ?></strong><small><?= $isTenant ? 'Ό,τι επιτρέπουν οι γενικοί κανόνες.' : 'Εκτός από τους απαγορευμένους.' ?></small></span></label>
                <label class="up-mode-opt"><input type="radio" name="<?= $n ?>[mode]" value="only" <?= $c['mode'] === 'only' ? 'checked' : '' ?> data-up-mode>
                    <span><strong>Μόνο συγκεκριμένοι</strong><small>Επιλέξτε ομάδες ή καταλήξεις.</small></span></label>
            </div>
            <div class="up-only" data-up-only <?= $c['mode'] === 'only' ? '' : 'hidden' ?>>
                <div class="up-groups">
                    <?php foreach (Files::KINDS as $k => [$gl, $exts]): ?>
                        <label class="up-group">
                            <input type="checkbox" name="<?= $n ?>[groups][]" value="<?= e($k) ?>" <?= in_array($k, $c['groups'], true) ? 'checked' : '' ?>>
                            <span><strong><?= e($gl) ?></strong><small><?= e(implode(' · ', array_slice($exts, 0, 7))) ?><?= count($exts) > 7 ? ' …' : '' ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="field">
                    <label for="<?= $idp ?>_extra">Επιπλέον καταλήξεις</label>
                    <input class="input mono" id="<?= $idp ?>_extra" name="<?= $n ?>[extra]" value="<?= e(implode(', ', $c['extra'])) ?>" placeholder="π.χ. dwg, step, xml">
                </div>
            </div>
            <div class="field">
                <label for="<?= $idp ?>_blocked">Απαγορευμένες καταλήξεις</label>
                <input class="input mono" id="<?= $idp ?>_blocked" name="<?= $n ?>[blocked]" value="<?= e(implode(', ', $c['blocked'])) ?>" placeholder="π.χ. iso, dmg, apk">
                <div class="help">Χωρίστε με κόμμα. Ισχύουν επιπλέον των τύπων που απαγορεύονται πάντα για ασφάλεια.</div>
            </div>
        </fieldset>
    </section>
    <?php return ob_get_clean();
};

[$gq, $gu] = $quotaParts((int) $global['quota_mb']);
?>
<div class="page-header">
    <div>
        <h1><?= icon('folder', 22) ?> Αρχεία &amp; ανεβάσματα</h1>
        <p class="subtitle">Μέγεθος, πλήθος και τύποι αρχείων που ανεβάζουν οι χρήστες στις εγγραφές και στα μηνύματα, χώρος ανά οργανισμό και φάκελος αποθήκευσης.</p>
    </div>
</div>

<div class="ms-grid up-summary">
    <div class="ms-tile"><?= icon('server', 18) ?><div><strong>Όριο διακομιστή: <?= e($mb($serverMax)) ?></strong><small>Από το PHP (upload_max_filesize / post_max_size). Κανένα όριο εδώ δεν το ξεπερνά· για μεγαλύτερα αρχεία αλλάξτε το στο Plesk → PHP Settings.</small></div></div>
    <?php if ($effective): ?>
        <div class="ms-tile"><?= icon('folder', 18) ?><div><strong>Εγγραφές: έως <?= e($mb($effective['files']['max_bytes'])) ?></strong><small><?= $effective['files']['allowed'] === null ? 'Όλοι οι τύποι' : count($effective['files']['allowed']) . ' επιτρεπόμενοι τύποι' ?> · έως <?= (int) $effective['files']['max_files'] ?> αρχεία τη φορά</small></div></div>
        <div class="ms-tile"><?= icon('message', 18) ?><div><strong>Μηνύματα: έως <?= e($mb($effective['messages']['max_bytes'])) ?></strong><small><?= $effective['messages']['allowed'] === null ? 'Όλοι οι τύποι' : count($effective['messages']['allowed']) . ' επιτρεπόμενοι τύποι' ?> · έως <?= (int) $effective['messages']['max_files'] ?> αρχεία ανά μήνυμα</small></div></div>
        <?php $q = (int) $effective['files']['quota']; $pct = $q > 0 ? min(100, (int) round($used * 100 / $q)) : 0; ?>
        <div class="ms-tile"><?= icon('database', 18) ?><div class="up-usage"><strong>Χώρος: <?= e($mb($used)) ?><?= $q > 0 ? ' από ' . e($mb($q)) : '' ?></strong>
            <?php if ($q > 0): ?><span class="up-bar<?= $pct >= 90 ? ' danger' : ($pct >= 75 ? ' warn' : '') ?>"><i style="width:<?= $pct ?>%"></i></span><?php endif; ?>
            <small><?= $q > 0 ? $pct . '% του ορίου του οργανισμού' : 'Χωρίς όριο χώρου' ?> · μαζί με παλιές εκδόσεις, συνημμένα και κάδο</small></div></div>
    <?php endif; ?>
</div>

<div class="tabs" data-tabs>
    <?php if ($canTenant || $tenant !== null): ?><button type="button" data-tab="org"><?= icon('briefcase', 16) ?> Οργανισμός<?= $tenantName !== '' ? ': ' . e($tenantName) : '' ?></button><?php endif; ?>
    <?php if ($seeGlobal): ?><button type="button" data-tab="global"><?= icon('globe', 16) ?> Γενικοί κανόνες πλατφόρμας</button><?php endif; ?>
</div>

<?php if ($tenant !== null): [$tq, $tu] = $quotaParts((int) $tenant['quota_mb']); $tdis = !$canTenant; ?>
<div data-panel="org" hidden>
    <form method="post" action="<?= url('/settings/uploads/organization') ?>" class="stack" data-up-form>
        <?= csrf_field() ?>
        <div class="alert alert-info" style="display:block">
            Οι κανόνες του οργανισμού μπορούν μόνο να <strong>περιορίσουν</strong> τους γενικούς: μικρότερο μέγεθος, λιγότερους τύπους, περισσότερους απαγορευμένους, μικρότερο χώρο.
            Τα κενά πεδία ακολουθούν τους γενικούς κανόνες.
        </div>
        <div class="card">
            <div class="card-body up-ctx-list">
                <?php foreach (UploadPolicy::CONTEXTS as $ctx => $_) { echo $section($ctx, $tenant[$ctx], true, $tdis, $global[$ctx]); } ?>
                <section class="up-ctx">
                    <header class="up-ctx-head"><span class="up-ctx-icon"><?= icon('database', 18) ?></span><div><h4>Αποθηκευτικός χώρος</h4><p class="muted">Μέγιστος συνολικός χώρος για τα αρχεία του οργανισμού.</p></div></header>
                    <div class="field up-quota">
                        <label for="t_quota">Όριο χώρου</label>
                        <div class="up-unit"><input class="input" type="number" min="0" step="any" id="t_quota" name="quota_value" value="<?= e($tq) ?>" placeholder="<?= (int) $global['quota_mb'] ? 'όπως γενικά' : 'χωρίς όριο' ?>" <?= $tdis ? 'disabled' : '' ?>>
                            <select class="input" name="quota_unit" <?= $tdis ? 'disabled' : '' ?>><option <?= $tu === 'GB' ? 'selected' : '' ?>>GB</option><option <?= $tu === 'MB' ? 'selected' : '' ?>>MB</option></select></div>
                        <?php if ((int) $global['quota_mb']): ?><div class="help">Έως <?= e($mb((int) $global['quota_mb'] << 20)) ?> (γενικό όριο).</div><?php endif; ?>
                    </div>
                </section>
            </div>
            <?php if ($canTenant): ?><div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση για τον οργανισμό</button></div><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if ($seeGlobal): $gdis = !$canGlobal; ?>
<div data-panel="global" hidden>
    <form method="post" action="<?= url('/settings/uploads') ?>" class="stack" data-up-form>
        <?= csrf_field() ?>
        <div class="card">
            <div class="card-body up-ctx-list">
                <?php foreach (UploadPolicy::CONTEXTS as $ctx => $_) { echo $section($ctx, $global[$ctx], false, $gdis, $global[$ctx]); } ?>
                <section class="up-ctx">
                    <header class="up-ctx-head"><span class="up-ctx-icon"><?= icon('database', 18) ?></span><div><h4>Αποθηκευτικός χώρος</h4><p class="muted">Μέγιστος χώρος για κάθε οργανισμό. Κενό = χωρίς όριο.</p></div></header>
                    <div class="field up-quota">
                        <label for="g_quota">Όριο χώρου ανά οργανισμό</label>
                        <div class="up-unit"><input class="input" type="number" min="0" step="any" id="g_quota" name="quota_value" value="<?= e($gq) ?>" placeholder="χωρίς όριο" <?= $gdis ? 'disabled' : '' ?>>
                            <select class="input" name="quota_unit" <?= $gdis ? 'disabled' : '' ?>><option <?= $gu === 'GB' ? 'selected' : '' ?>>GB</option><option <?= $gu === 'MB' ? 'selected' : '' ?>>MB</option></select></div>
                    </div>
                </section>
                <section class="up-ctx">
                    <header class="up-ctx-head"><span class="up-ctx-icon"><?= icon('server', 18) ?></span><div><h4>Φάκελος αποθήκευσης</h4><p class="muted">Πού γράφονται τα νέα αρχεία στον διακομιστή.</p></div></header>
                    <div class="field">
                        <label for="storage_root">Διαδρομή φακέλου</label>
                        <input class="input mono<?= invalid('storage_root') ?>" id="storage_root" name="storage_root" value="<?= e(old('storage_root', $root)) ?>"
                               placeholder="<?= e(UploadPolicy::defaultRoot()) ?> (προεπιλογή)" <?= $canRoot ? '' : 'disabled' ?> autocomplete="off" spellcheck="false">
                        <?= field_error('storage_root') ?>
                        <div class="help">
                            Κενό = προεπιλογή (<code>storage/</code> της εφαρμογής). Ο φάκελος πρέπει να υπάρχει, να γράφεται από την εφαρμογή και να είναι <strong>εκτός</strong> του δημόσιου φακέλου του site.
                            Τα υπάρχοντα αρχεία δεν μετακινούνται: συνεχίζουν να ανοίγουν από τον αρχικό φάκελο.
                            <?php if (!$canRoot): ?><br>Αλλάζει μόνο από τον διαχειριστή συστήματος.<?php endif; ?>
                        </div>
                        <?php if (!$rootOk): ?><div class="alert alert-warning" style="display:block;margin-top:8px">Ο ρυθμισμένος φάκελος δεν είναι διαθέσιμος· τα νέα αρχεία γράφονται στον προεπιλεγμένο.</div><?php endif; ?>
                    </div>
                </section>
                <details class="up-always">
                    <summary><?= icon('shield', 14) ?> Τύποι που απαγορεύονται πάντα (<?= count($blocked) ?>)</summary>
                    <p class="muted mono"><?= e(implode(' · ', $blocked)) ?></p>
                    <p class="muted">Εκτελέσιμα και σενάρια δεν γίνονται δεκτά σε καμία περίπτωση, για να μη μπορεί κανείς να ανεβάσει κώδικα στον διακομιστή.</p>
                </details>
            </div>
            <?php if ($canGlobal): ?><div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση γενικών κανόνων</button></div><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>
