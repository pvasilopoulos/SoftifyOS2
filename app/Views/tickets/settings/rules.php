<?php
/**
 * Αυτοματισμοί: κανόνες «Πότε / Αν / Τότε» (ο επεξεργαστής σχεδιάζεται από το 61-automation.js με το σχήμα #tka-schema).
 * @var array $rules  @var array $runs24  @var array $schema  @var array $templates  @var int $openId  @var string $section
 */
use App\Tickets\Automation;
use App\Tickets\Rules;

$opts = $schema['options'];
$when = static function (array $r) use ($opts): string {
    $o = Automation::opts($r);
    $label = Rules::EVENTS[$r['event']] ?? $r['event'];
    if ($r['event'] === 'field_changed') {
        $f = $o['field'] ?? '';
        $name = Rules::CHANGED[$f] ?? (Rules::fieldDef($f)[0] ?? $f);
        $src = ['status_id' => 'statuses', 'priority_id' => 'priorities', 'department_id' => 'departments', 'type_id' => 'types', 'category_id' => 'categories', 'assignee_id' => 'users', 'company_id' => 'companies'][$f] ?? (str_starts_with($f, 'cf:') ? $f : null);
        $show = static function (string $v) use ($src, $opts): string {
            if ($v === '__empty') {
                return 'κενό';
            }
            foreach ($opts[$src] ?? [] as [$k, $l]) {
                if ((string) $k === $v) {
                    return $l;
                }
            }
            return $v;
        };
        return "Αλλάζει «{$name}»" . (($o['from'] ?? '') !== '' ? ' από «' . $show($o['from']) . '»' : '') . (($o['to'] ?? '') !== '' ? ' σε «' . $show($o['to']) . '»' : '');
    }
    foreach (Rules::TRIGGER_OPTS[$r['event']] ?? [] as $k => [, , , $def]) {
        $n = (string) ($o[$k] ?? $def);
        $label = str_contains($label, ' Χ ') ? str_replace(' Χ ', " {$n} ", $label) : "{$label} ({$n} λεπτά πριν)";
    }
    return $label;
};
$form = static function (?array $r) use ($opts): string {
    $id = (int) ($r['id'] ?? 0);
    $tree = Rules::cleanTree((string) ($r['conditions'] ?? '{}'), (bool) ($r['match_all'] ?? 1));
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/rules' . ($id ? '/' . $id : '')) ?>" class="tka-form" data-tka-form>
        <?= csrf_field() ?>
        <input type="hidden" name="trigger_opts" value="<?= e((string) ($r['trigger_opts'] ?? '{}')) ?>" data-tka-opts>
        <input type="hidden" name="conditions" value="<?= e(json_encode($tree, JSON_UNESCAPED_UNICODE)) ?>" data-tka-tree>
        <input type="hidden" name="actions" value="<?= e((string) ($r['actions'] ?? '[]')) ?>" data-tka-actions>
        <div class="form-grid">
            <div class="field"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= e((string) ($r['name'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Τιμολόγια στο λογιστήριο"></div>
            <div class="field"><label>Περιγραφή</label><input class="input" name="description" value="<?= e((string) ($r['description'] ?? '')) ?>" maxlength="255" placeholder="Τι κάνει και γιατί (προαιρετικά)"></div>
        </div>
        <section class="tka-step">
            <header><span class="tka-badge tka-when">Πότε</span><small class="muted">Το γεγονός που ξεκινά τον έλεγχο</small></header>
            <div class="tka-when-row">
                <select class="input" name="event" data-tka-event aria-label="Πότε τρέχει">
                    <?php foreach (Rules::EVENTS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($r['event'] ?? 'created') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <span class="tka-when-opts" data-tka-when-opts></span>
            </div>
            <small class="muted" data-tka-when-hint></small>
            <?= field_error('event') ?>
        </section>
        <section class="tka-step">
            <header><span class="tka-badge tka-if">Αν</span><small class="muted">Χωρίς συνθήκες εφαρμόζεται σε όλα τα tickets του γεγονότος</small></header>
            <div data-tka-groups></div>
            <small class="muted">Στα πεδία κειμένου μπορείτε να γράψετε πολλές τιμές χωρισμένες με κόμμα (αρκεί μία). Το regex ελέγχεται με όρια χρόνου και χωρίς διάκριση πεζών/κεφαλαίων.</small>
            <?= field_error('conditions') ?>
        </section>
        <section class="tka-step">
            <header><span class="tka-badge tka-then">Τότε</span><small class="muted">Με τη σειρά που εμφανίζονται· σε κείμενα δεκτές μεταβλητές, π.χ. {{ticket.number}}, {{ticket.requester_name}}</small></header>
            <div class="tka-acts" data-tka-acts></div>
            <button type="button" class="btn btn-ghost btn-sm" data-tka-add-act><?= icon('plus', 13) ?> Ενέργεια</button>
            <?= field_error('actions') ?>
        </section>
        <div class="tka-flags">
            <label class="check"><input type="checkbox" name="stop" value="1" <?= !empty($r['stop']) ? 'checked' : '' ?>> Σταμάτα τους επόμενους κανόνες του ίδιου γεγονότος</label>
            <label class="check"><input type="checkbox" name="active" value="1" <?= ($r['active'] ?? 0) ? 'checked' : '' ?>> Ενεργός</label>
        </div>
        <div class="tka-test" data-tka-test>
            <div class="tka-test-row">
                <input class="input input-sm" data-tka-test-ticket placeholder="Αριθμός ticket, π.χ. T-0012" aria-label="Ticket για δοκιμή" maxlength="40">
                <button type="button" class="btn btn-ghost btn-sm" data-tka-test-run><?= icon('play', 13) ?> Δοκιμή χωρίς αλλαγές</button>
            </div>
            <div class="tka-test-out" data-tka-test-out hidden></div>
        </div>
        <div class="tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
$head = '<a class="btn btn-ghost" href="' . e(url('/settings/tickets/rules/history')) . '">' . icon('clock', 16) . ' Ιστορικό</a>'
    . ' <button type="button" class="btn btn-ghost" data-tks-toggle="#tka-templates">' . icon('copy', 16) . ' Πρότυπα</button>'
    . ' <button type="button" class="btn btn-primary" data-tks-toggle="#tks-new-rule">' . icon('plus', 16) . ' Νέος αυτοματισμός</button>';
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => $head]) ?>
<script type="application/json" id="tka-schema"><?= json_encode($schema + ['changed' => Rules::CHANGED, 'test_url' => url('/settings/tickets/rules/test')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card" id="tka-templates" hidden>
            <div class="card-header"><h3>Έτοιμα πρότυπα</h3><span class="muted small">Δημιουργούνται ανενεργά, για να τα ελέγξετε πρώτα</span></div>
            <div class="card-body tka-tpls">
                <?php foreach ($templates as $k => $tpl): [$c, $a] = Rules::describe(Rules::cleanTree($tpl['conditions']), Rules::cleanActions($tpl['actions']), true, $opts); ?>
                    <form method="post" action="<?= url('/settings/tickets/rules/template') ?>" class="tka-tpl">
                        <?= csrf_field() ?><input type="hidden" name="template" value="<?= e($k) ?>">
                        <b><?= e($tpl['name']) ?></b>
                        <small><span class="tka-badge tka-when">Πότε</span> <?= e($when(['event' => $tpl['event'], 'trigger_opts' => json_encode($tpl['trigger_opts'] ?? [])])) ?></small>
                        <small><span class="tka-badge tka-if">Αν</span> <?= e($c) ?></small>
                        <small><span class="tka-badge tka-then">Τότε</span> <?= e($a) ?></small>
                        <button class="btn btn-ghost btn-sm"><?= icon('plus', 13) ?> Χρήση</button>
                    </form>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="card" id="tks-new-rule" hidden>
            <div class="card-header"><h3>Νέος αυτοματισμός</h3></div>
            <div class="card-body"><?= $form(null) ?></div>
        </section>
        <?php if (!$rules): ?>
            <section class="card"><div class="card-body">
                <p class="muted">Δεν υπάρχουν αυτοματισμοί. Ξεκινήστε από ένα <button type="button" class="btn-link" data-tks-toggle="#tka-templates">έτοιμο πρότυπο</button> ή φτιάξτε νέο: <b>Πότε</b> (π.χ. νέο email, 4 ώρες χωρίς απάντηση) → <b>Αν</b> (συνθήκες, σε ομάδες «και / ή») → <b>Τότε</b> (ενέργειες).</p>
            </div></section>
        <?php else: ?>
            <section class="card">
                <div class="card-header"><h3>Αυτοματισμοί</h3><span class="muted small">Ανά γεγονός εκτελούνται με τη σειρά της λίστας· σύρετε για αλλαγή σειράς</span></div>
                <div class="table-wrap">
                    <table class="table tka-table" data-tks-sortable="<?= e(url('/settings/tickets/rules/sort')) ?>">
                        <thead><tr><th></th><th>Ενεργός</th><th>Αυτοματισμός</th><th>Εκτελέσεις</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($rules as $r): $rid = (int) $r['id']; [$c, $a] = Rules::describe(Rules::cleanTree((string) $r['conditions'], (bool) $r['match_all']), json_decode((string) $r['actions'], true) ?: [], true, $opts); [$n24, $e24] = $runs24[$rid] ?? [0, 0]; ?>
                                <tr data-id="<?= $rid ?>" class="<?= $r['active'] ? '' : 'is-off' ?>">
                                    <td class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 14) ?></td>
                                    <td><label class="switch"><input type="checkbox" data-tka-toggle="<?= e(url('/settings/tickets/rules/' . $rid . '/toggle')) ?>" <?= $r['active'] ? 'checked' : '' ?> aria-label="Ενεργός: <?= e($r['name']) ?>"><i></i></label></td>
                                    <td class="tka-sum">
                                        <b><?= e($r['name']) ?></b><?= $r['stop'] ? ' <span class="badge" title="Σταματά τους επόμενους κανόνες">τέλος</span>' : '' ?>
                                        <?php if ($r['description']): ?><div class="muted small"><?= e($r['description']) ?></div><?php endif; ?>
                                        <div class="small"><span class="tka-badge tka-when">Πότε</span> <?= e($when($r)) ?></div>
                                        <div class="small"><span class="tka-badge tka-if">Αν</span> <?= e($c) ?></div>
                                        <div class="small"><span class="tka-badge tka-then">Τότε</span> <?= e($a) ?></div>
                                    </td>
                                    <td class="small tka-count">
                                        <b><?= number_format((int) $r['run_count'], 0, ',', '.') ?></b>
                                        <?= $r['last_run_at'] ? '<div class="muted">τελευταία ' . e(time_ago($r['last_run_at'])) . '</div>' : '<div class="muted">καμία ακόμα</div>' ?>
                                        <?= $n24 ? '<div class="muted">' . $n24 . ' σε 24 ώρες</div>' : '' ?>
                                        <?php if ((int) $r['error_count']): ?><a class="tka-err" href="<?= e(url('/settings/tickets/rules/history?rule=' . $rid . '&status=error')) ?>" title="<?= e((string) $r['last_error']) ?>"><?= (int) $r['error_count'] ?> με σφάλματα</a><?php endif; ?>
                                    </td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-rule-<?= $rid ?>" title="Επεξεργασία" aria-label="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <a class="btn btn-ghost btn-sm" href="<?= e(url('/settings/tickets/rules/history?rule=' . $rid)) ?>" title="Ιστορικό εκτελέσεων" aria-label="Ιστορικό"><?= icon('clock', 14) ?></a>
                                        <form method="post" action="<?= url('/settings/tickets/rules/' . $rid . '/duplicate') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Αντίγραφο" aria-label="Αντίγραφο"><?= icon('copy', 14) ?></button></form>
                                        <form method="post" action="<?= url('/settings/tickets/rules/' . $rid . '/delete') ?>" data-confirm="Να διαγραφεί ο αυτοματισμός «<?= e($r['name']) ?>»;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή" aria-label="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-rule-<?= $rid ?>" <?= $openId === $rid ? '' : 'hidden' ?> class="tks-edit-row"><td colspan="5"><?= $form($r) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
        <p class="muted small"><?= icon('info', 13) ?> Οι αυτοματισμοί «Δημιουργία ticket» τρέχουν πριν από το SLA και την αυτόματη ανάθεση. Οι χρονικοί ελέγχονται από το cron και τρέχουν μία φορά ανά ticket μέχρι να «ξαναρχίσει» ο χρόνος (π.χ. νέο μήνυμα). Κάθε εκτέλεση γράφεται ως «Αυτοματισμός: όνομα» στο ιστορικό του ticket και στο audit. Προστασία από loops: έως <?= Automation::MAX_DEPTH ?> αυτοματισμοί σε αλυσίδα, ο ίδιος όχι δύο φορές, έως <?= Automation::PER_MINUTE ?> εκτελέσεις ανά ticket το λεπτό.</p>
    </div>
</div>
