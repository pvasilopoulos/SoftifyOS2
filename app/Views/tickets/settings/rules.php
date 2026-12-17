<?php
/**
 * Κανόνες δρομολόγησης.
 * @var array $rules  @var array $schema  @var string $section
 */
use App\Tickets\Rules;

$opts = $schema['options'];
$form = static function (?array $r): string {
    $id = (int) ($r['id'] ?? 0);
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/rules' . ($id ? '/' . $id : '')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <div class="field"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= e((string) ($r['name'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Τιμολόγια στο λογιστήριο"></div>
        <div class="field">
            <label>Πότε τρέχει</label>
            <select class="input" name="event">
                <?php foreach (Rules::EVENTS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($r['event'] ?? 'created') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2">
            <label>Συνθήκες
                <select class="input input-sm tks-inline-select" name="match_all" aria-label="Τρόπος συνδυασμού">
                    <option value="1" <?= ($r['match_all'] ?? 1) ? 'selected' : '' ?>>όλες ισχύουν</option>
                    <option value="0" <?= isset($r['match_all']) && !$r['match_all'] ? 'selected' : '' ?>>αρκεί μία</option>
                </select>
            </label>
            <?= partial('tickets/settings/_builder', ['kind' => 'conditions', 'name' => 'conditions', 'value' => json_decode((string) ($r['conditions'] ?? '[]'), true) ?: [], 'empty' => 'Χωρίς συνθήκες: εφαρμόζεται σε όλα.']) ?>
            <small class="muted">Στα πεδία κειμένου μπορείτε να γράψετε πολλές τιμές χωρισμένες με κόμμα (αρκεί μία).</small>
            <?= field_error('conditions') ?>
        </div>
        <div class="field span-2">
            <label>Ενέργειες <span class="req">*</span></label>
            <?= partial('tickets/settings/_builder', ['kind' => 'actions', 'name' => 'actions', 'value' => json_decode((string) ($r['actions'] ?? '[]'), true) ?: [], 'empty' => '']) ?>
            <?= field_error('actions') ?>
        </div>
        <label class="check"><input type="checkbox" name="stop" value="1" <?= !empty($r['stop']) ? 'checked' : '' ?>> Να μην εκτελεστούν οι επόμενοι κανόνες</label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($r['active'] ?? 1) ? 'checked' : '' ?>> Ενεργός</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
$byEvent = [];
foreach ($rules as $r) {
    $byEvent[$r['event']][] = $r;
}
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<button type="button" class="btn btn-primary" data-tks-toggle="#tks-new-rule">' . icon('plus', 16) . ' Νέος κανόνας</button>']) ?>
<script type="application/json" id="tks-schema"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card" id="tks-new-rule" hidden>
            <div class="card-header"><h3>Νέος κανόνας</h3></div>
            <div class="card-body"><?= $form(null) ?></div>
        </section>
        <?php if (!$rules): ?>
            <section class="card"><div class="card-body">
                <p class="muted">Δεν υπάρχουν κανόνες. Παραδείγματα:</p>
                <ul class="muted small">
                    <li>Θέμα περιέχει «τιμολόγιο, πληρωμή» → Μεταφορά σε τμήμα Λογιστήριο</li>
                    <li>Domain αποστολέα είναι «σημαντικός-πελάτης.gr» → Προτεραιότητα Υψηλή, ειδοποίηση επικεφαλής</li>
                    <li>Εκτός ωραρίου: όχι, και Προτεραιότητα είναι Επείγουσα → Ειδοποίηση όλου του τμήματος</li>
                </ul>
            </div></section>
        <?php endif; ?>
        <?php foreach (Rules::EVENTS as $ev => $evLabel): if (empty($byEvent[$ev])) continue; ?>
            <section class="card">
                <div class="card-header"><h3><?= e($evLabel) ?></h3><span class="muted small">Εκτελούνται με τη σειρά</span></div>
                <div class="table-wrap">
                    <table class="table" data-tks-sortable="<?= e(url('/settings/tickets/rules/sort')) ?>">
                        <thead><tr><th></th><th>Κανόνας</th><th>Εκτελέσεις</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($byEvent[$ev] as $r): $rid = (int) $r['id']; [$c, $a] = Rules::describe(json_decode((string) $r['conditions'], true) ?: [], json_decode((string) $r['actions'], true) ?: [], (bool) $r['match_all'], $opts); ?>
                                <tr data-id="<?= $rid ?>" class="<?= $r['active'] ? '' : 'muted' ?>">
                                    <td class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 14) ?></td>
                                    <td>
                                        <b><?= e($r['name']) ?></b><?= $r['active'] ? '' : ' <span class="badge">Ανενεργός</span>' ?><?= $r['stop'] ? ' <span class="badge" title="Σταματά τους επόμενους κανόνες">τέλος</span>' : '' ?>
                                        <div class="small"><span class="muted">Αν:</span> <?= e($c) ?></div>
                                        <div class="small"><span class="muted">Τότε:</span> <?= e($a) ?></div>
                                    </td>
                                    <td class="small"><?= (int) $r['run_count'] ?><?= $r['last_run_at'] ? '<div class="muted">' . e(time_ago($r['last_run_at'])) . '</div>' : '' ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-rule-<?= $rid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <form method="post" action="<?= url('/settings/tickets/rules/' . $rid . '/delete') ?>" data-confirm="Να διαγραφεί ο κανόνας «<?= e($r['name']) ?>»;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-rule-<?= $rid ?>" hidden class="tks-edit-row"><td colspan="4"><?= $form($r) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endforeach; ?>
        <p class="muted small"><?= icon('info', 13) ?> Οι κανόνες «Δημιουργία ticket» τρέχουν πριν από το SLA και την αυτόματη ανάθεση, οπότε η προτεραιότητα και το τμήμα που ορίζουν μετρούν. Κάθε εφαρμογή καταγράφεται στο ιστορικό του ticket.</p>
    </div>
</div>
