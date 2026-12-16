<?php
/**
 * Πεδία «Λειτουργία & σύμβαση» μέσα σε .form-grid (modal υποκαταστήματος / χώρου).
 * @var array $vals    τρέχουσες τιμές της εγγραφής
 * @var array|null $parent  τιμές υποκαταστήματος (μόνο για χώρο): κενό = «από υποκατάστημα»
 */
$parent ??= null;
$useOld ??= false; // μόνο σε σελίδα φόρμας: τιμές της αποτυχημένης υποβολής
$val = static fn (string $k) => $useOld ? old($k, $vals[$k] ?? '') : ($vals[$k] ?? '');
$heading ??= true;
$empty = static function (string $k) use ($parent): string {
    if (!$parent) {
        return '—';
    }
    $p = $parent[$k] ?? null;
    if ($p === null || $p === '') {
        return '— Από υποκατάστημα (κενό) —';
    }
    $list = ops_fields()[$k][1];
    $shown = $list ? (App\Crm\Lists::label($p) ?? '—') : ($k === 'season_months' ? season_label($p) : (string) $p);
    return '— Από υποκατάστημα: ' . $shown . ' —';
};
?>
<?php if ($heading): ?>
<div class="form-subhead span-2"><?= icon('calendar', 15) ?> Λειτουργία &amp; σύμβαση
    <?php if ($parent): ?><span class="muted small">· όσα μείνουν κενά παίρνουν την τιμή του υποκαταστήματος</span><?php endif; ?>
</div>
<?php endif; ?>
<div class="field">
    <label>Εποχικότητα</label>
    <select class="input" name="season_months">
        <option value=""><?= e($empty('season_months')) ?></option>
        <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= (int) $val('season_months') === $m ? 'selected' : '' ?>><?= e(season_label($m)) ?></option>
        <?php endfor; ?>
    </select>
    <div class="help">Μήνες λειτουργίας τον χρόνο.</div>
</div>
<div class="field">
    <label>Αμοιβολόγιο</label>
    <select class="input" name="fee_schedule_id"><?= list_options('fee_schedule', (int) $val('fee_schedule_id'), $empty('fee_schedule_id')) ?></select>
</div>
<div class="field">
    <label>Έτος έναρξης</label>
    <input class="input" type="number" name="start_year" min="1900" max="2100" step="1" inputmode="numeric" value="<?= e($val('start_year')) ?>" placeholder="<?= $parent && !empty($parent['start_year']) ? e($parent['start_year']) . ' (υποκατάστημα)' : 'π.χ. ' . date('Y') ?>">
</div>
<div class="field">
    <label>Έτος λήξης</label>
    <input class="input<?= invalid('end_year') ?>" type="number" name="end_year" min="1900" max="2100" step="1" inputmode="numeric" value="<?= e($val('end_year')) ?>" placeholder="<?= $parent && !empty($parent['end_year']) ? e($parent['end_year']) . ' (υποκατάστημα)' : 'κενό = αόριστη' ?>">
    <?= field_error('end_year') ?>
</div>
<div class="field">
    <label>Status on going</label>
    <select class="input" name="ongoing_status_id"><?= list_options('ongoing_status', (int) $val('ongoing_status_id'), $empty('ongoing_status_id')) ?></select>
</div>
<div class="field">
    <label>Εξόρμηση</label>
    <select class="input" name="drive_id"><?= list_options('drive', (int) $val('drive_id'), $empty('drive_id')) ?></select>
</div>
<?php if (can('crm.customize') && (!App\Crm\Lists::get('fee_schedule') || !App\Crm\Lists::get('ongoing_status') || !App\Crm\Lists::get('drive'))): ?>
    <div class="help span-2"><?= icon('info', 13) ?> Οι επιλογές των λιστών ορίζονται στις <a href="<?= url('/crm/settings#lists') ?>">Ρυθμίσεις → Λίστες τιμών</a>.</div>
<?php endif; ?>
