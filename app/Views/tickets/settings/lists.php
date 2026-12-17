<?php
/** @var string $list  @var array $rows  @var array $usage  @var string $section */
use App\Controllers\TicketSettingsController as S;
use App\Tickets\Lists;

$fields = S::LIST_DEFS[$list][1];
$has = static fn (string $f) => in_array($f, $fields, true);
$parents = $list === 'categories' ? array_filter($rows, static fn ($r) => !$r['parent_id']) : [];
$row = static function (?array $r) use ($list, $has, $parents): string {
    $id = (int) ($r['id'] ?? 0);
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/lists/' . $list . ($id ? '/' . $id : '')) ?>" class="tks-list-form">
        <?= csrf_field() ?>
        <?php if ($has('color')): ?><input class="input tks-color" type="color" name="color" value="<?= e($r['color'] ?? '#6366f1') ?>" aria-label="Χρώμα"><?php endif; ?>
        <input class="input" name="name" value="<?= e($r['name'] ?? '') ?>" required maxlength="120" placeholder="Όνομα" aria-label="Όνομα">
        <?php if ($has('category')): ?>
            <select class="input" name="category" aria-label="Κατηγορία κατάστασης" title="Πώς συμπεριφέρεται η κατάσταση (ανοιχτό, σε αναμονή, επιλυμένο…)">
                <?php foreach (Lists::STATUS_CATEGORIES as $k => [$l]): ?><option value="<?= e($k) ?>" <?= ($r['category'] ?? 'open') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <label class="check" title="Το SLA σταματά να μετρά σε αυτή την κατάσταση"><input type="checkbox" name="pauses_sla" value="1" <?= !empty($r['pauses_sla']) ? 'checked' : '' ?>> Παύση SLA</label>
        <?php endif; ?>
        <?php if ($has('weight')): ?><input class="input tks-num" type="number" name="weight" min="0" max="100" value="<?= e((string) ($r['weight'] ?? 2)) ?>" title="Βάρος (μεγαλύτερο = πιο επείγον)" aria-label="Βάρος"><?php endif; ?>
        <?php if ($has('kind')): ?>
            <select class="input" name="kind" aria-label="Είδος" title="Τα «Πρόβλημα» συνδέουν πολλές βλάβες">
                <?php foreach (Lists::TYPE_KINDS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($r['kind'] ?? 'request') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($has('parent_id')): ?>
            <select class="input" name="parent_id" aria-label="Υποκατηγορία του">
                <option value="">— Κύρια —</option>
                <?php foreach ($parents as $p): if ((int) $p['id'] === $id) continue; ?><option value="<?= (int) $p['id'] ?>" <?= (int) ($r['parent_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
            </select>
            <select class="input" name="department_id" aria-label="Τμήμα"><?= Lists::options('departments', $r['department_id'] ?? null, true, 'Όλα τα τμήματα') ?></select>
            <label class="check" title="Φαίνεται στην πύλη πελατών και στη φόρμα"><input type="checkbox" name="portal" value="1" <?= !empty($r['portal']) ? 'checked' : '' ?>> Πύλη</label>
        <?php endif; ?>
        <?php if ($has('is_default')): ?><label class="check"><input type="checkbox" name="is_default" value="1" <?= !empty($r['is_default']) ? 'checked' : '' ?>> Προεπιλογή</label><?php endif; ?>
        <label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" <?= ($r['active'] ?? 1) ? 'checked' : '' ?>> Ενεργό</label>
        <button class="btn btn-ghost btn-sm" title="Αποθήκευση"><?= icon($id ? 'check' : 'plus', 14) ?><?= $id ? '' : ' Προσθήκη' ?></button>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <div class="segmented">
            <?php foreach (S::LIST_DEFS as $k => [$label]): ?>
                <a class="<?= $list === $k ? 'active' : '' ?>" href="<?= url('/settings/tickets/lists/' . $k) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <section class="card">
            <div class="card-body">
                <?php if ($list === 'statuses'): ?>
                    <p class="muted small"><?= icon('info', 13) ?> Κάθε κατάσταση ανήκει σε μία κατηγορία: <b>Νέο</b>, <b>Ανοιχτό</b>, <b>Σε αναμονή</b> (μετρά ως ανοιχτό), <b>Επιλυμένο</b> ή <b>Κλειστό</b>. Οι αυτοματισμοί, το SLA και οι αναφορές λειτουργούν με την κατηγορία.</p>
                <?php endif; ?>
                <ul class="tks-list" data-tks-sortable="<?= e(url('/settings/tickets/lists/' . $list . '/sort')) ?>">
                    <?php foreach ($rows as $r): ?>
                        <li data-id="<?= (int) $r['id'] ?>" class="<?= $r['active'] ? '' : 'is-inactive' ?><?= $list === 'categories' && $r['parent_id'] ? ' is-child' : '' ?>">
                            <span class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 14) ?></span>
                            <?= $row($r) ?>
                            <span class="muted small tks-usage" title="Tickets με αυτή την τιμή"><?= (int) ($usage[$r['id']] ?? 0) ?></span>
                            <form method="post" action="<?= url('/settings/tickets/lists/' . $list . '/' . (int) $r['id'] . '/delete') ?>" data-confirm="Να διαγραφεί «<?= e($r['name']) ?>»; Αν χρησιμοποιείται, θα απενεργοποιηθεί."><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="tks-list-new"><?= $row(null) ?></div>
            </div>
        </section>
    </div>
</div>
