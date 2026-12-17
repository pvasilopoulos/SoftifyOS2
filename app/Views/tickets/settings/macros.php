<?php
/**
 * Macros: έτοιμες απαντήσεις και ενέργειες.
 * @var array $macros  @var array $schema  @var string $section
 */
use App\Tickets\Lists;
use App\Tickets\Macros;
use App\Tickets\Rules;
use App\Tickets\Templates;

$opts = $schema['options'];
$users = tenant_members();
$form = static function (?array $m) use ($users): string {
    $id = (int) ($m['id'] ?? 0);
    $scope = (string) ($m['scope'] ?? 'global');
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/macros' . ($id ? '/' . $id : '')) ?>" class="form-grid" data-tks-macro-form>
        <?= csrf_field() ?>
        <div class="field"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= e((string) ($m['name'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Ζητάμε στιγμιότυπο οθόνης"></div>
        <div class="field">
            <label>Διαθέσιμο σε</label>
            <select class="input" name="scope" data-tks-scope>
                <?php foreach (Macros::SCOPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $scope === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field" data-tks-scope-dept <?= $scope === 'department' ? '' : 'hidden' ?>>
            <label>Τμήμα</label>
            <select class="input" name="department_id"><?= Lists::options('departments', $m['department_id'] ?? null) ?></select>
            <?= field_error('department_id') ?>
        </div>
        <div class="field" data-tks-scope-owner <?= $scope === 'personal' ? '' : 'hidden' ?>>
            <label>Χρήστης</label>
            <select class="input" name="owner_id">
                <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) ($m['owner_id'] ?? App\Core\Auth::id()) === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2">
            <label>Κείμενο <small class="muted">(μπαίνει στον συνθέτη· κενή γραμμή = νέα παράγραφος)</small></label>
            <textarea class="input" name="body" rows="6" maxlength="20000" placeholder="Καλησπέρα {customer.name},&#10;&#10;…&#10;&#10;{agent.name}"><?= e((string) ($m['body'] ?? '')) ?></textarea>
            <?= field_error('body') ?>
        </div>
        <div class="field span-2">
            <label>Ενέργειες κατά την εφαρμογή</label>
            <?= partial('tickets/settings/_builder', ['kind' => 'actions', 'name' => 'actions', 'value' => json_decode((string) ($m['actions'] ?? '[]'), true) ?: [], 'empty' => 'Χωρίς ενέργειες: μόνο κείμενο.']) ?>
        </div>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($m['active'] ?? 1) ? 'checked' : '' ?>> Ενεργό</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<button type="button" class="btn btn-primary" data-tks-toggle="#tks-new-macro">' . icon('plus', 16) . ' Νέο macro</button>']) ?>
<script type="application/json" id="tks-schema"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card" id="tks-new-macro" hidden>
            <div class="card-header"><h3>Νέο macro</h3></div>
            <div class="card-body"><?= $form(null) ?></div>
        </section>
        <section class="card">
            <?php if ($macros): ?>
                <div class="table-wrap">
                    <table class="table" data-tks-sortable="<?= e(url('/settings/tickets/macros/sort')) ?>">
                        <thead><tr><th></th><th>Macro</th><th>Διαθέσιμο σε</th><th>Χρήσεις</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($macros as $m): $mid = (int) $m['id']; [, $a] = Rules::describe([], json_decode((string) $m['actions'], true) ?: [], true, $opts); ?>
                                <tr data-id="<?= $mid ?>" class="<?= $m['active'] ? '' : 'muted' ?>">
                                    <td class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 14) ?></td>
                                    <td>
                                        <b><?= e($m['name']) ?></b><?= $m['active'] ? '' : ' <span class="badge">Ανενεργό</span>' ?>
                                        <?php if ($m['body']): ?><div class="muted small tks-clip"><?= e(mb_substr((string) $m['body'], 0, 140)) ?></div><?php endif; ?>
                                        <?php if ($a): ?><div class="small"><?= icon('zap', 11) ?> <?= e($a) ?></div><?php endif; ?>
                                    </td>
                                    <td class="small"><?= e(Macros::SCOPES[$m['scope']] ?? $m['scope']) ?><?= $m['scope'] === 'department' ? ': ' . e(Lists::name('departments', $m['department_id'])) : ($m['scope'] === 'personal' ? ': ' . e((string) $m['owner_name']) : '') ?></td>
                                    <td><?= (int) $m['uses'] ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-macro-<?= $mid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <form method="post" action="<?= url('/settings/tickets/macros/' . $mid . '/delete') ?>" data-confirm="Να διαγραφεί το macro «<?= e($m['name']) ?>»;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-macro-<?= $mid ?>" hidden class="tks-edit-row"><td colspan="5"><?= $form($m) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν macros. Στη σελίδα του ticket εμφανίζονται στη λίστα «Macro…» δίπλα στα Αρχεία.</p></div>
            <?php endif; ?>
        </section>
        <section class="card">
            <div class="card-header"><h3>Μεταβλητές</h3></div>
            <div class="card-body small">
                <?php foreach (Templates::VARS as $k => $l): if (in_array($k, ['{portal.link}', '{survey.link}'], true)) continue; ?><code title="<?= e($l) ?>"><?= e($k) ?></code> <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>
