<?php
/**
 * Menu builder: ομάδες, σειρά, ονόματα, εικονίδια, απόκρυψη και δικοί σας σύνδεσμοι — ανά οργανισμό / ρόλο / χρήστη ή προσωπικά.
 *
 * @var string $scope  tenant|role|user|mine
 * @var int    $scopeId
 * @var bool   $canAdmin, $hasOwn, $locked
 * @var array  $roles, $members, $inherited, $config, $hiddenSet, $catalog, $sections, $overrides
 * @var ?array $state
 */
use App\Crm\MenuBuilder;

$mine = $scope === 'mine';
$memberNames = array_column($members, 'name', 'id');
$targetName = match ($scope) {
    'tenant' => 'Όλος ο οργανισμός',
    'role'   => 'Ρόλος «' . ($roles[$scopeId] ?? '—') . '»',
    'user'   => 'Χρήστης «' . ($memberNames[$scopeId] ?? '—') . '»',
    'mine'   => 'Το μενού μου',
};
$link = static fn (array $q) => url('/crm/menu', array_filter($q));
$src = static fn (string $s) => '<span class="lv-src lv-src-' . e($s === 'mine' ? 'user' : $s) . '">' . e(MenuBuilder::scopeLabel($s)) . '</span>';
$lockedForMe = $mine && $state && $state['locked'];
$boot = [
    'config'   => $config,
    'catalog'  => $catalog,
    'sections' => $sections,
    'icons'    => MenuBuilder::ICONS,
    'readonly' => $lockedForMe,
];
?>
<div class="page-header">
    <div>
        <h1><?= $mine ? 'Το μενού μου' : 'Μενού εφαρμογής' ?></h1>
        <p class="subtitle"><?= $mine
            ? 'Οργανώστε το πλευρικό μενού όπως σας βολεύει: σειρά, ομάδες, ονόματα, συντομεύσεις'
            : 'Menu builder — ομάδες, σειρά, ονόματα, εικονίδια και σύνδεσμοι ανά οργανισμό, ρόλο και χρήστη' ?></p>
    </div>
    <div class="actions">
        <?php if ($canAdmin && !$mine): ?>
            <a class="btn btn-ghost" href="<?= $link(['scope' => 'mine']) ?>"><?= icon('user', 16) ?> Το μενού μου</a>
        <?php elseif ($canAdmin): ?>
            <a class="btn btn-ghost" href="<?= $link([]) ?>"><?= icon('settings', 16) ?> Μενού οργανισμού</a>
        <?php endif; ?>
        <?php if (can('crm.customize')): ?>
            <a class="btn btn-ghost" href="<?= url('/crm/navigation') ?>"><?= icon('external', 16) ?> Πλοήγηση & καρτέλες</a>
        <?php endif; ?>
    </div>
</div>

<div class="lv-layout mb-layout">
    <?php if (!$mine): ?>
    <aside class="lv-side">
        <div class="card">
            <div class="card-header"><h3>Επίπεδο</h3></div>
            <div class="card-body lv-scope">
                <div class="segmented lv-seg">
                    <?php foreach (MenuBuilder::SCOPES as $sk => $sl): ?>
                        <a class="<?= $scope === $sk ? 'active' : '' ?>" href="<?= $link(['scope' => $sk === 'tenant' ? null : $sk]) ?>"><?= e($sl) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($scope !== 'tenant'): ?>
                    <form method="get" action="<?= url('/crm/menu') ?>">
                        <input type="hidden" name="scope" value="<?= e($scope) ?>">
                        <label class="field"><span><?= $scope === 'role' ? 'Ρόλος' : 'Χρήστης' ?></span>
                            <select class="input" name="id" data-autosubmit>
                                <?php foreach ($scope === 'role' ? $roles : $memberNames as $oid => $ol): ?>
                                    <option value="<?= (int) $oid ?>" <?= (int) $oid === $scopeId ? 'selected' : '' ?>><?= e($ol) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </form>
                <?php endif; ?>
                <p class="small muted">Ισχύει το ειδικότερο: <strong>Χρήστης</strong> → <strong>Ρόλος</strong> → <strong>Οργανισμός</strong> → προεπιλογή. Τα δικαιώματα ισχύουν πάντα — κάθε χρήστης βλέπει μόνο ό,τι επιτρέπεται.</p>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Προσαρμοσμένα μενού</h3><span class="count"><?= count($overrides) ?></span></div>
            <?php if ($overrides): ?>
                <ul class="lv-overrides">
                    <?php foreach ($overrides as $o):
                        $oid = (int) $o['scope_id'];
                        $cfg = json_decode((string) $o['config'], true) ?: [];
                        $name = match ($o['scope']) { 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος · ' . ($o['role_label'] ?? $oid), default => 'Χρήστης · ' . ($o['user_name'] ?? $oid) };
                        $tags = array_filter([!empty($cfg['menu']) ? 'μενού' : null, !empty($cfg['personal']) ? 'προσωπικό' : null, !empty($cfg['lock']) ? 'κλειδωμένο' : null]);
                        $isCur = $o['scope'] === $scope && ($scope === 'tenant' || $oid === $scopeId);
                    ?>
                        <li class="<?= $isCur ? 'is-current' : '' ?>">
                            <a href="<?= $link(['scope' => $o['scope'] === 'tenant' ? null : $o['scope'], 'id' => $o['scope'] === 'tenant' ? null : $oid]) ?>"><?= e($name) ?></a>
                            <small class="muted"><?= e(implode(' · ', $tags)) ?> · <?= e(time_ago($o['updated_at'] ?? $o['created_at'] ?? null)) ?><?= $o['updated_by_name'] ? ' · ' . e($o['updated_by_name']) : '' ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="card-body small muted">Κανένα· όλοι βλέπουν το προεπιλεγμένο μενού της εφαρμογής.</div>
            <?php endif; ?>
        </div>
    </aside>
    <?php endif; ?>

    <form class="lv-main mb-main" method="post" action="<?= url('/crm/menu') ?>" data-menu-builder>
        <?= csrf_field() ?>
        <input type="hidden" name="scope" value="<?= e($scope) ?>">
        <input type="hidden" name="id" value="<?= (int) $scopeId ?>">
        <input type="hidden" name="menu" value="" data-mb-output>

        <div class="lv-target card">
            <div>
                <span class="lv-target-kicker">Μενού · <?= e($mine ? 'Προσωπικό' : MenuBuilder::SCOPES[$scope]) ?></span>
                <h2><?= e($targetName) ?></h2>
                <p class="small muted mb-0">
                    <?php if ($lockedForMe): ?>
                        <?= icon('lock', 13) ?> Το μενού ορίζεται από τον διαχειριστή (<?= e(MenuBuilder::scopeLabel((string) $state['lockSource'])) ?>) και δεν αλλάζει προσωπικά.
                    <?php elseif ($hasOwn): ?>
                        Αυτό το επίπεδο έχει δικό του μενού. <?= $scope !== 'tenant' ? 'Χωρίς αυτό θα ίσχυε: ' . $src($inherited['source']) : '' ?>
                    <?php else: ?>
                        Κληρονομεί από: <?= $src($inherited['source']) ?> — οι αλλαγές θα δημιουργήσουν δικό του μενού.
                    <?php endif; ?>
                </p>
            </div>
            <div class="mb-target-actions">
                <?php if ($hasOwn && !$lockedForMe): ?>
                    <button type="submit" class="btn btn-ghost" formaction="<?= url('/crm/menu/reset') ?>" data-confirm="Να διαγραφεί το μενού αυτού του επιπέδου; Θα ισχύει το μενού του προηγούμενου επιπέδου."><?= icon('refresh', 16) ?> Επαναφορά</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="mb-grid">
            <section class="mb-editor" aria-label="Επεξεργασία μενού">
                <div class="mb-toolbar">
                    <div class="mb-search"><?= icon('search', 15) ?><input class="input" type="search" placeholder="Εύρεση στοιχείου…" data-mb-search aria-label="Εύρεση στοιχείου μενού"></div>
                    <?php if (!$lockedForMe): ?>
                        <button type="button" class="btn btn-ghost btn-sm" data-mb-add-group><?= icon('plus', 14) ?> Ομάδα</button>
                        <button type="button" class="btn btn-ghost btn-sm" data-mb-add-link><?= icon('link', 14) ?> Σύνδεσμος</button>
                        <button type="button" class="btn btn-ghost btn-sm" data-mb-collapse title="Σύμπτυξη / ανάπτυξη όλων"><?= icon('columns', 14) ?></button>
                        <button type="button" class="btn btn-ghost btn-sm" data-mb-default title="Φόρτωση του προεπιλεγμένου μενού της εφαρμογής"><?= icon('refresh', 14) ?> Προεπιλογή</button>
                    <?php endif; ?>
                </div>
                <div class="mb-groups" data-mb-groups></div>
                <p class="small muted mt-sm"><?= icon('info', 13) ?> Σύρετε <span class="mb-kbd"><?= icon('drag', 12) ?></span> για αλλαγή σειράς ή μεταφορά σε άλλη ομάδα (ή χρησιμοποιήστε τα βελάκια / Alt+↑↓). Νέες σελίδες της εφαρμογής εμφανίζονται αυτόματα στην ομάδα τους.</p>
            </section>

            <aside class="mb-aside">
                <div class="card mb-preview-card">
                    <div class="card-header"><h3><?= icon('eye', 15) ?> Προεπισκόπηση</h3>
                        <?php if (!$mine): ?><label class="mb-perm-toggle small" title="Απόκρυψη σελίδων χωρίς δικαίωμα για τον τρέχοντα χρήστη"><input type="checkbox" data-mb-perm-preview> ως εγώ</label><?php endif; ?>
                    </div>
                    <div class="card-body"><nav class="mb-preview" data-mb-preview aria-label="Προεπισκόπηση μενού"></nav></div>
                </div>
                <div class="card">
                    <div class="card-header"><h3><?= icon('eye', 15) ?> Κρυμμένα</h3><span class="count" data-mb-hidden-count>0</span></div>
                    <div class="card-body"><ul class="mb-hidden" data-mb-hidden></ul></div>
                </div>
                <?php if (!$mine && $scope !== 'user'): ?>
                    <div class="card">
                        <div class="card-body">
                            <label class="switch-row">
                                <span><strong>Κλείδωμα μενού</strong><small>Οι χρήστες <?= $scope === 'role' ? 'του ρόλου' : 'του οργανισμού' ?> δεν μπορούν να φτιάξουν προσωπικό μενού.</small></span>
                                <span class="switch"><input type="checkbox" name="lock" value="1" <?= $locked ? 'checked' : '' ?> data-mb-lock><i></i></span>
                            </label>
                        </div>
                    </div>
                <?php endif; ?>
            </aside>
        </div>

        <?php if (!$lockedForMe): ?>
            <div class="mb-savebar" data-mb-savebar>
                <span class="mb-dirty" data-mb-dirty hidden><?= icon('alert', 14) ?> Μη αποθηκευμένες αλλαγές</span>
                <button type="button" class="btn btn-ghost" data-mb-undo disabled><?= icon('back', 14) ?> Αναίρεση</button>
                <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση μενού</button>
            </div>
        <?php endif; ?>
    </form>
</div>

<template id="mb-icon-set"><?php foreach (MenuBuilder::ICONS as $ic): ?><span data-icon="<?= e($ic) ?>"><?= icon($ic, 16) ?></span><?php endforeach; ?><span data-icon="drag"><?= icon('drag', 14) ?></span><span data-icon="chevron"><?= icon('chevron', 12) ?></span><span data-icon="eye"><?= icon('eye', 14) ?></span><span data-icon="trash"><?= icon('trash', 14) ?></span><span data-icon="plus"><?= icon('plus', 14) ?></span><span data-icon="external"><?= icon('external', 11) ?></span><span data-icon="lock"><?= icon('lock', 12) ?></span><span data-icon="menu"><?= icon('menu', 16) ?></span></template>
<script type="application/json" id="mb-boot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
