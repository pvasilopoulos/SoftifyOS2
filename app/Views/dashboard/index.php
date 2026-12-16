<?php
use App\Core\Gate;
use App\Dashboard\Widgets;

$me = auth();
$hour = (int) date('G');
$greeting = $hour < 5 ? 'Καλό βράδυ' : ($hour < 12 ? 'Καλημέρα' : ($hour < 18 ? 'Καλό απόγευμα' : 'Καλησπέρα'));
$myRoles = array_filter($resolved['roles'], static fn ($r) => $r['direct']);
$roleLabel = static function (?int $id) use ($roles): string {
    foreach ($roles as $r) {
        if ($r['id'] === $id) {
            return $r['label'];
        }
    }
    return (string) (Gate::allRoles()[$id]['label'] ?? '');
};
$sourceLabel = match ($current['source']) {
    'user' => 'Η δική σας διάταξη',
    'role' => 'Διάταξη ρόλου «' . $roleLabel($current['role_id']) . '»',
    'org'  => 'Διάταξη οργανισμού',
    default => 'Προεπιλεγμένη διάταξη',
};
$editLabel = $edit ? match ($edit['scope']) {
    'user' => 'Η δική μου αρχική',
    'role' => 'Ρόλος «' . $roleLabel($edit['id']) . '»',
    default => 'Όλος ο οργανισμός',
} : '';
?>
<div class="page-header dw-header">
    <div>
        <h1><?= e($greeting) ?>, <?= e(explode(' ', $me['name'])[0]) ?> 👋</h1>
        <p class="subtitle">
            <?php foreach ($myRoles as $r): ?><?= role_chip($r['role']) ?> <?php endforeach; ?>
            <span class="muted">· <?= Gate::isSuper((int) $me['id']) ? 'Πλήρης πρόσβαση' : count(array_diff_key($resolved['allow'], $resolved['deny'])) . ' ενεργά δικαιώματα' ?></span>
            <?php if (!$edit): ?>
                <span class="dw-source" title="Ποια διάταξη βλέπετε"><?= icon($current['locked'] ? 'lock' : 'layout', 12) ?> <?= e($sourceLabel) ?><?= $current['locked'] ? ' · κλειδωμένη' : '' ?></span>
            <?php endif; ?>
        </p>
    </div>
    <?php if (!$edit): ?>
    <div class="actions">
        <details class="dw-menu" data-dw-menu>
            <summary class="btn btn-ghost"><?= icon('settings', 16) ?> Προσαρμογή</summary>
            <div class="dw-menu-pop card">
                <?php if ($current['locked']): ?>
                    <p class="muted small dw-menu-note"><?= icon('lock', 12) ?> Ο διαχειριστής έχει κλειδώσει την αρχική για <?= $current['source'] === 'org' ? 'όλο τον οργανισμό' : 'τον ρόλο σας' ?>.</p>
                <?php else: ?>
                    <a href="<?= e(url('/', ['edit' => 'user'])) ?>"><?= icon('user', 15) ?><span><strong>Η αρχική μου</strong><small><?= $current['has_own'] ? 'Επεξεργασία της δικής σας διάταξης' : 'Φτιάξτε τη δική σας διάταξη' ?></small></span></a>
                <?php endif; ?>
                <?php if ($manage): ?>
                    <div class="dw-menu-sep">Για άλλους</div>
                    <a href="<?= e(url('/', ['edit' => 'org'])) ?>"><?= icon('building', 15) ?><span><strong>Όλος ο οργανισμός</strong><small><?= isset($overview['org:0']) ? 'Ορισμένη' . ($overview['org:0']['locked'] ? ' · 🔒 κλειδωμένη' : '') : 'Προεπιλογή εφαρμογής' ?></small></span></a>
                    <div class="dw-menu-roles">
                        <?php foreach ($roles as $r): $o = $overview['role:' . $r['id']] ?? null; ?>
                            <a href="<?= e(url('/', ['edit' => 'role:' . $r['id']])) ?>"><?= icon('shield', 14) ?><span><strong><?= e($r['label']) ?></strong><small><?= $o ? 'Δική του διάταξη' . ($o['locked'] ? ' · 🔒' : '') : 'Κληρονομεί από οργανισμό' ?></small></span></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </details>
    </div>
    <?php endif; ?>
</div>

<?php if ($edit): ?>
<div class="dw-editbar card" data-dw-editbar
     data-scope="<?= e($edit['scope']) ?>" data-scope-id="<?= (int) $edit['id'] ?>" data-exists="<?= $edit['exists'] ? 1 : 0 ?>">
    <div class="dw-editbar-info">
        <span class="dw-editbar-icon"><?= icon('layout', 18) ?></span>
        <div>
            <strong>Επεξεργασία αρχικής · <?= e($editLabel) ?></strong>
            <small class="muted">
                <?php if ($edit['scope'] === 'user'): ?>
                    Σύρετε για αλλαγή σειράς, αλλάξτε μέγεθος, ρυθμίσεις ή αφαιρέστε widgets. Ισχύει μόνο για εσάς.
                <?php else: ?>
                    Οι χρήστες βλέπουν μόνο τα widgets που επιτρέπουν τα δικαιώματά τους. Η προεπισκόπηση δείχνει τα δικά σας δεδομένα.
                    <?= $edit['exists'] ? '' : '<br>Δεν έχει οριστεί ακόμη: ξεκινάτε από ' . ($edit['scope'] === 'role' ? 'τη διάταξη οργανισμού' : 'την προεπιλογή') . '.' ?>
                <?php endif; ?>
            </small>
        </div>
    </div>
    <div class="dw-editbar-actions">
        <?php if ($edit['scope'] !== 'user'): ?>
            <label class="dw-lock" title="Οι χρήστες δεν μπορούν να φτιάξουν δική τους διάταξη">
                <input type="checkbox" data-dw-locked <?= !empty($edit['locked']) ? 'checked' : '' ?>> <?= icon('lock', 14) ?> Κλείδωμα
            </label>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost" data-dw-add><?= icon('plus', 16) ?> Widget</button>
        <?php if ($edit['exists']): ?>
            <button type="button" class="btn btn-ghost" data-dw-reset title="Διαγραφή αυτής της διάταξης"><?= icon('refresh', 16) ?> Επαναφορά</button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('/')) ?>">Άκυρο</a>
        <button type="button" class="btn btn-primary" data-dw-save><?= icon('check', 16) ?> Αποθήκευση</button>
    </div>
</div>
<script type="application/json" data-dw-library><?= json_encode(['widgets' => $library, 'categories' => Widgets::CATEGORIES, 'sizes' => Widgets::SIZES], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>

<div class="dw-grid<?= $edit ? ' is-editing' : '' ?>" data-dw-grid>
    <?php foreach ($widgets as $w): $key = (string) $w['key']; if (!Widgets::exists($key)) { continue; } ?>
        <?= partial('dashboard/widget', ['w' => $w + ['settings' => []], 'edit' => (bool) $edit]) ?>
    <?php endforeach; ?>
    <?php if (!$widgets): ?>
        <div class="card dw-blank" style="--span:12">
            <div class="card-body empty">
                <?= icon('layout', 36) ?>
                <h3>Η αρχική είναι άδεια</h3>
                <p class="muted"><?= $edit ? 'Προσθέστε widgets με το κουμπί «Widget».' : 'Δεν υπάρχουν widgets που να επιτρέπουν τα δικαιώματά σας.' ?></p>
                <?php if (!$edit && !$current['locked']): ?><a class="btn btn-ghost" href="<?= e(url('/', ['edit' => 'user'])) ?>"><?= icon('settings', 16) ?> Προσαρμογή</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
