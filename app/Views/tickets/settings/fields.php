<?php
/**
 * Πεδία & ροές: πρόσθετα πεδία, επιτρεπτές μεταβάσεις καταστάσεων με εγκρίσεις, πρότυπα checklist.
 * @var array $fields  @var array $transitions  @var array $templates  @var array $schema  @var string $section
 */
use App\Tickets\Fields;
use App\Tickets\Lists;
use App\Tickets\Rules;
use App\Tickets\Workflow;

$opts = $schema['options'];
$members = tenant_members();
$checks = static function (string $name, string $list, array $selected): string {
    $h = '<div class="tks-checks">';
    foreach (Lists::get($list) as $r) {
        $h .= '<label class="check"><input type="checkbox" name="' . e($name) . '[]" value="' . (int) $r['id'] . '"' . (in_array((int) $r['id'], $selected, true) ? ' checked' : '') . '> ' . e($r['name']) . '</label>';
    }
    return $h . '</div>';
};

$fieldForm = static function (?array $f) use ($checks): string {
    $id = (int) ($f['id'] ?? 0);
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/fields' . ($id ? '/' . $id : '')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <div class="field"><label>Ετικέτα <span class="req">*</span></label><input class="input" name="label" value="<?= e((string) ($f['label'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Σειριακός αριθμός"></div>
        <div class="field">
            <label>Τύπος</label>
            <select class="input" name="type" data-tks-field-type>
                <?php foreach (Fields::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= ($f['type'] ?? 'text') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2" data-tks-field-options<?= in_array($f['type'] ?? 'text', ['select', 'multi'], true) ? '' : ' hidden' ?>>
            <label>Επιλογές <span class="muted small">(μία ανά γραμμή)</span></label>
            <textarea class="input" name="options" rows="4" maxlength="20000"><?= e((string) ($f['options'] ?? '')) ?></textarea>
            <?= field_error('options') ?>
        </div>
        <div class="field">
            <label>Υποχρεωτικό</label>
            <select class="input" name="required">
                <?php foreach (Fields::REQUIRED as $k => $l): ?><option value="<?= e($k) ?>" <?= ($f['required'] ?? 'none') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label>Βοήθεια</label>
            <input class="input" name="help" value="<?= e((string) ($f['help'] ?? '')) ?>" maxlength="255" placeholder="Σύντομη οδηγία κάτω από το πεδίο">
        </div>
        <?php if (!$id): ?>
            <div class="field">
                <label>Κλειδί <span class="muted small">(προαιρετικό)</span></label>
                <input class="input" name="key" maxlength="50" pattern="[a-z0-9_]+" placeholder="π.χ. serial_number">
                <small class="muted">Για μεταβλητές και API· δημιουργείται από την ετικέτα αν μείνει κενό.</small>
            </div>
        <?php endif; ?>
        <div class="field span-2">
            <label>Μόνο για τμήματα <span class="muted small">(κανένα = όλα)</span></label>
            <?= $checks('department_ids', 'departments', $f['depts'] ?? []) ?>
        </div>
        <div class="field span-2">
            <label>Μόνο για τύπους <span class="muted small">(κανένας = όλοι)</span></label>
            <?= $checks('type_ids', 'types', $f['types'] ?? []) ?>
        </div>
        <div class="field span-2">
            <label>Εμφάνιση μόνο όταν <span class="muted small">(όλες οι συνθήκες)</span></label>
            <?= partial('tickets/settings/_builder', ['kind' => 'conditions', 'name' => 'show_if', 'value' => $f['show'] ?? [], 'empty' => 'Εμφανίζεται πάντα.']) ?>
        </div>
        <label class="check"><input type="checkbox" name="portal" value="1" <?= !empty($f['portal']) ? 'checked' : '' ?>> Εμφάνιση και στην πύλη πελατών</label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($f['active'] ?? 1) ? 'checked' : '' ?>> Ενεργό</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};

$trForm = static function (?array $r) use ($members): string {
    $id = (int) ($r['id'] ?? 0);
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/fields/transitions' . ($id ? '/' . $id : '')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <div class="field"><label>Τμήμα</label><select class="input" name="department_id"><?= Lists::options('departments', $r['department_id'] ?? null, true, 'Όλα') ?></select></div>
        <div class="field"><label>Τύπος</label><select class="input" name="type_id"><?= Lists::options('types', $r['type_id'] ?? null, true, 'Όλοι') ?></select></div>
        <div class="field"><label>Από κατάσταση</label><select class="input" name="from_status_id"><?= Lists::options('statuses', $r['from_status_id'] ?? null, true, 'Οποιαδήποτε') ?></select></div>
        <div class="field"><label>Σε κατάσταση <span class="req">*</span></label><select class="input" name="to_status_id" required><?= Lists::options('statuses', $r['to_status_id'] ?? null, true, '—') ?></select><?= field_error('to_status_id') ?></div>
        <div class="field">
            <label>Ποιος μπορεί</label>
            <select class="input" name="permission">
                <?php foreach (Workflow::PERMISSIONS as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) ($r['permission'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label>Έγκριση</label>
            <select class="input" name="approval" data-tks-approval>
                <?php foreach (Workflow::APPROVALS as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) ($r['approval'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field" data-tks-approver<?= ($r['approval'] ?? '') === 'user' ? '' : ' hidden' ?>>
            <label>Εγκρίνων</label>
            <select class="input" name="approver_id">
                <option value="">—</option>
                <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) ($r['approver_id'] ?? 0) === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};

$tplForm = static function (?array $p): string {
    $id = (int) ($p['id'] ?? 0);
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/fields/checklists' . ($id ? '/' . $id : '')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <div class="field span-2"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= e((string) ($p['name'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Εγκατάσταση εκτυπωτή"></div>
        <div class="field span-2">
            <label>Βήματα <span class="req">*</span> <span class="muted small">(ένα ανά γραμμή)</span></label>
            <textarea class="input" name="items" rows="5" maxlength="20000" required><?= e((string) ($p['items'] ?? '')) ?></textarea>
            <?= field_error('items') ?>
        </div>
        <div class="field"><label>Αυτόματα σε τύπο</label><select class="input" name="type_id"><?= Lists::options('types', $p['type_id'] ?? null, true, 'Οποιονδήποτε') ?></select></div>
        <div class="field"><label>και κατηγορία</label><select class="input" name="category_id"><?= Lists::options('categories', $p['category_id'] ?? null, true, 'Οποιαδήποτε') ?></select></div>
        <p class="span-2 muted small">Χωρίς τύπο και κατηγορία το πρότυπο εφαρμόζεται μόνο χειροκίνητα από το ticket.</p>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($p['active'] ?? 1) ? 'checked' : '' ?>> Ενεργό</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};

// μεταβάσεις ανά εμβέλεια
$groups = [];
foreach ($transitions as $r) {
    $scope = trim(($r['department_id'] ? Lists::name('departments', $r['department_id']) : '') . ($r['department_id'] && $r['type_id'] ? ' · ' : '') . ($r['type_id'] ? Lists::name('types', $r['type_id']) : ''));
    $groups[$scope !== '' ? $scope : 'Όλα τα tickets'][] = $r;
}
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<button type="button" class="btn btn-primary" data-tks-toggle="#tks-new-field">' . icon('plus', 16) . ' Νέο πεδίο</button>']) ?>
<script type="application/json" id="tks-schema"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card" id="tks-new-field" hidden>
            <div class="card-header"><h3>Νέο πεδίο</h3></div>
            <div class="card-body"><?= $fieldForm(null) ?></div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Πρόσθετα πεδία</h3><span class="muted small">Εμφανίζονται στη φόρμα νέου ticket και στο ticket</span></div>
            <?php if (!$fields): ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν πρόσθετα πεδία. Π.χ. «Σειριακός αριθμός» μόνο για τον τύπο «Βλάβη», ή «Κωδικός παραγγελίας» υποχρεωτικός πριν την επίλυση.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table" data-tks-sortable="<?= e(url('/settings/tickets/fields/sort')) ?>">
                        <thead><tr><th></th><th>Πεδίο</th><th>Τύπος</th><th>Υποχρεωτικό</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($fields as $f): $fid = (int) $f['id'];
                                $scope = array_merge(array_map(static fn ($d) => Lists::name('departments', $d), $f['depts']), array_map(static fn ($t) => Lists::name('types', $t), $f['types']));
                                [$cond] = Rules::describe($f['show'], [], true, $opts);
                                ?>
                                <tr data-id="<?= $fid ?>" class="<?= $f['active'] ? '' : 'muted' ?>">
                                    <td class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 14) ?></td>
                                    <td>
                                        <b><?= e($f['label']) ?></b> <code class="small"><?= e($f['key']) ?></code><?= $f['active'] ? '' : ' <span class="badge">Ανενεργό</span>' ?>
                                        <?php if ($scope): ?><div class="small muted">Για: <?= e(implode(', ', $scope)) ?></div><?php endif; ?>
                                        <?php if ($f['show']): ?><div class="small"><span class="muted">Όταν:</span> <?= e($cond) ?></div><?php endif; ?>
                                    </td>
                                    <td class="small"><?= e(Fields::TYPES[$f['type']] ?? $f['type']) ?><?= $f['opts'] ? '<div class="muted tks-clip">' . e(implode(', ', $f['opts'])) . '</div>' : '' ?></td>
                                    <td class="small"><?= e(Fields::REQUIRED[$f['required']] ?? '') ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-field-<?= $fid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <form method="post" action="<?= url('/settings/tickets/fields/' . $fid . '/delete') ?>" data-confirm="Να διαγραφεί το πεδίο «<?= e($f['label']) ?>» και οι τιμές του σε όλα τα tickets;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-field-<?= $fid ?>" hidden class="tks-edit-row"><td colspan="5"><?= $fieldForm($f) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card" id="workflow">
            <div class="card-header">
                <h3>Ροές καταστάσεων</h3>
                <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-new-tr"><?= icon('plus', 14) ?> Νέα μετάβαση</button>
            </div>
            <div class="card-body" id="tks-new-tr" hidden><?= $trForm(null) ?></div>
            <?php if (!$transitions): ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν κανόνες: επιτρέπεται κάθε αλλαγή κατάστασης. Μόλις προσθέσετε μεταβάσεις για ένα τμήμα / τύπο, επιτρέπονται μόνο αυτές (π.χ. «Σε εξέλιξη → Επιλύθηκε» με έγκριση του υπευθύνου τμήματος).</p></div>
            <?php else: ?>
                <?php foreach ($groups as $scope => $rows): ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th><?= e($scope) ?></th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($rows as $r): $rid = (int) $r['id']; ?>
                                    <tr>
                                        <td><?= e(Workflow::describe($r)) ?></td>
                                        <td class="tks-actions">
                                            <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-tr-<?= $rid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                            <form method="post" action="<?= url('/settings/tickets/fields/transitions/' . $rid . '/delete') ?>" data-confirm="Να διαγραφεί η μετάβαση;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                        </td>
                                    </tr>
                                    <tr id="tks-tr-<?= $rid ?>" hidden class="tks-edit-row"><td colspan="2"><?= $trForm($r) ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
                <div class="card-body"><p class="muted small"><?= icon('info', 13) ?> Ισχύουν οι κανόνες της πιο ειδικής εμβέλειας (τμήμα + τύπος → τμήμα → τύπος → όλα). Οι αυτόματες αλλαγές (απάντηση, κανόνες, SLA, αυτόματο κλείσιμο) δεν περιορίζονται.</p></div>
            <?php endif; ?>
        </section>

        <section class="card" id="checklists">
            <div class="card-header">
                <h3>Πρότυπα checklist</h3>
                <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-new-tpl"><?= icon('plus', 14) ?> Νέο πρότυπο</button>
            </div>
            <div class="card-body" id="tks-new-tpl" hidden><?= $tplForm(null) ?></div>
            <?php if (!$templates): ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν πρότυπα. Π.χ. «Νέος υπάλληλος»: λογαριασμός email, φορητός, πρόσβαση VPN.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Πρότυπο</th><th>Αυτόματα σε</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($templates as $p): $pid = (int) $p['id']; $items = App\Tickets\Checklist::templateItems($p); ?>
                                <tr class="<?= $p['active'] ? '' : 'muted' ?>">
                                    <td><b><?= e($p['name']) ?></b><?= $p['active'] ? '' : ' <span class="badge">Ανενεργό</span>' ?><div class="small muted tks-clip"><?= count($items) ?> βήματα: <?= e(implode(' · ', $items)) ?></div></td>
                                    <td class="small"><?= $p['type_id'] || $p['category_id'] ? e(implode(' · ', array_filter([$p['type_id'] ? Lists::name('types', $p['type_id']) : null, $p['category_id'] ? Lists::name('categories', $p['category_id']) : null]))) : '<span class="muted">Χειροκίνητα</span>' ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-tpl-<?= $pid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <form method="post" action="<?= url('/settings/tickets/fields/checklists/' . $pid . '/delete') ?>" data-confirm="Να διαγραφεί το πρότυπο «<?= e($p['name']) ?>»;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-tpl-<?= $pid ?>" hidden class="tks-edit-row"><td colspan="3"><?= $tplForm($p) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <p class="muted small"><?= icon('info', 13) ?> Τα πρόσθετα πεδία μπορούν να χρησιμοποιηθούν και ως συνθήκες στους <a href="<?= url('/settings/tickets/rules') ?>">κανόνες δρομολόγησης</a>. Το «Όχι κλείσιμο με ανοιχτό checklist» ρυθμίζεται στα <a href="<?= url('/settings/tickets') ?>">Γενικά</a>.</p>
    </div>
</div>
