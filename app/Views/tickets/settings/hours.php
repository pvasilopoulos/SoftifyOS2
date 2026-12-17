<?php
/**
 * Ωράρια εργασίας και πολιτικές SLA.
 * @var array $hours  @var array $policies  @var array $usage  @var array $schema  @var string $section
 */
use App\Controllers\TicketAutomationController as TA;
use App\Tickets\Hours;
use App\Tickets\Lists;
use App\Tickets\Rules;
use App\Tickets\Sla;

$priorities = Lists::get('priorities');
$opts = $schema['options'];

$hoursForm = static function (?array $h): string {
    $id = (int) ($h['id'] ?? 0);
    $sched = $h ? (json_decode((string) $h['schedule'], true) ?: []) : Hours::DEFAULT_SCHEDULE;
    $hol = $h ? (json_decode((string) $h['holidays'], true) ?: []) : [];
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/hours' . ($id ? '/' . $id : '')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <div class="field"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= e((string) ($h['name'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Ωράριο γραφείου"></div>
        <div class="field">
            <label>Ζώνη ώρας</label>
            <select class="input" name="timezone">
                <?php foreach (TA::TIMEZONES as $k => $l): ?><option value="<?= e($k) ?>" <?= ($h['timezone'] ?? 'Europe/Athens') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2">
            <label>Ώρες εργασίας <small class="muted">(δεύτερο διάστημα για διάλειμμα ή απογευματινή βάρδια· «24:00» = ως τα μεσάνυχτα)</small></label>
            <div class="tks-week">
                <?php foreach (Hours::DAYS as $d => $dl): $w = $sched[(string) $d] ?? []; ?>
                    <div class="tks-day">
                        <b><?= e($dl) ?></b>
                        <?php for ($i = 0; $i < 2; $i++): ?>
                            <span class="tks-win">
                                <input class="input input-sm" type="text" name="day[<?= $d ?>][<?= $i ?>][from]" value="<?= e((string) ($w[$i][0] ?? '')) ?>" placeholder="ΩΩ:ΛΛ" pattern="([01]\d|2[0-3]):[0-5]\d" maxlength="5" aria-label="<?= e($dl) ?> από">
                                <span class="muted">–</span>
                                <input class="input input-sm" type="text" name="day[<?= $d ?>][<?= $i ?>][to]" value="<?= e((string) ($w[$i][1] ?? '')) ?>" placeholder="ΩΩ:ΛΛ" pattern="([01]\d|2[0-4]):[0-5]\d" maxlength="5" aria-label="<?= e($dl) ?> έως">
                            </span>
                        <?php endfor; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?= field_error('day') ?>
        </div>
        <label class="check span-2"><input type="checkbox" name="greek_holidays" value="1" <?= ($h['greek_holidays'] ?? 1) ? 'checked' : '' ?>> Ελληνικές επίσημες αργίες (με τις κινητές του Πάσχα) ως μη εργάσιμες</label>
        <div class="field span-2">
            <label>Επιπλέον αργίες</label>
            <textarea class="input" name="holidays" rows="3" placeholder="Μία ανά γραμμή: 2026-12-24 (μία φορά) ή 08-14 (κάθε χρόνο). Ό,τι ακολουθεί την ημερομηνία είναι σχόλιο."><?= e(implode("\n", $hol)) ?></textarea>
        </div>
        <label class="check"><input type="checkbox" name="is_default" value="1" <?= !empty($h['is_default']) ? 'checked' : '' ?>> Προεπιλογή του οργανισμού</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};

$slaForm = static function (?array $p) use ($priorities, $hours): string {
    $id = (int) ($p['id'] ?? 0);
    $targets = $p ? (json_decode((string) $p['targets'], true) ?: []) : ['*' => ['first' => 240, 'resolve' => 2880]];
    $escalations = [];
    foreach ($p ? (json_decode((string) $p['escalations'], true) ?: []) : [] as $x) {
        $m = (int) ($x['minutes'] ?? 0);
        $escalations[] = ['target' => $x['target'] ?? 'first', 'when' => $m < 0 ? 'before' : 'after', 'after' => TA::formatDuration(abs($m)) ?: '0', 'actions' => $x['actions'] ?? []];
    }
    $rowsT = ['*' => 'Όλες (προεπιλογή)'];
    foreach ($priorities as $pr) {
        $rowsT[(string) $pr['id']] = $pr['name'];
    }
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/hours/sla' . ($id ? '/' . $id : '')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <div class="field"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= e((string) ($p['name'] ?? '')) ?>" required maxlength="120" placeholder="π.χ. Πελάτες με συμβόλαιο"></div>
        <div class="field"><label>Περιγραφή</label><input class="input" name="description" value="<?= e((string) ($p['description'] ?? '')) ?>" maxlength="500"></div>
        <div class="field span-2">
            <label>Ισχύει όταν <small class="muted">(όλες οι συνθήκες· χωρίς συνθήκες = όλα τα tickets)</small></label>
            <?= partial('tickets/settings/_builder', ['kind' => 'conditions', 'name' => 'conditions', 'value' => json_decode((string) ($p['conditions'] ?? '[]'), true) ?: [], 'empty' => 'Όλα τα tickets.']) ?>
        </div>
        <div class="field span-2">
            <label>Στόχοι χρόνου <small class="muted">(π.χ. 30m, 4h, 1d 4h· ό,τι μείνει κενό σε μια προτεραιότητα παίρνει την τιμή της προεπιλογής)</small></label>
            <div class="table-wrap">
                <table class="table tks-sla-targets">
                    <thead><tr><th>Προτεραιότητα</th><?php foreach (Sla::TARGETS as $l): ?><th><?= e($l) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach ($rowsT as $k => $l): ?>
                            <tr>
                                <td><?= $k === '*' ? '<b>' . e($l) . '</b>' : Lists::badge('priorities', $k) ?></td>
                                <?php foreach (array_keys(Sla::TARGETS) as $tk): ?>
                                    <td><input class="input input-sm" name="targets[<?= e((string) $k) ?>][<?= $tk ?>]" value="<?= e(TA::formatDuration((int) ($targets[$k][$tk] ?? 0))) ?>" placeholder="—" maxlength="20" data-tks-dur></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= field_error('targets') ?>
        </div>
        <label class="check"><input type="checkbox" name="business_hours" value="1" <?= ($p['business_hours'] ?? 1) ? 'checked' : '' ?>> Μέτρηση μόνο σε εργάσιμες ώρες</label>
        <div class="field">
            <select class="input" name="hours_id" aria-label="Ωράριο">
                <option value="">Ωράριο του τμήματος (ή το προεπιλεγμένο)</option>
                <?php foreach ($hours as $h): ?><option value="<?= (int) $h['id'] ?>" <?= (int) ($p['hours_id'] ?? 0) === (int) $h['id'] ? 'selected' : '' ?>><?= e($h['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2">
            <label>Κλιμακώσεις & ειδοποιήσεις</label>
            <?= partial('tickets/settings/_builder', ['kind' => 'escalations', 'name' => 'escalations', 'value' => $escalations, 'empty' => 'Χωρίς κλιμακώσεις: στην παραβίαση ειδοποιείται μόνο ο υπεύθυνος.']) ?>
        </div>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($p['active'] ?? 1) ? 'checked' : '' ?>> Ενεργή</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<script type="application/json" id="tks-schema"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card">
            <div class="card-header"><h3>Ωράρια εργασίας</h3><button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-new-hours"><?= icon('plus', 14) ?> Νέο ωράριο</button></div>
            <div class="card-body" id="tks-new-hours" hidden><?= $hoursForm(null) ?></div>
            <?php if ($hours): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Ωράριο</th><th>Ημέρες & ώρες</th><th>Αργίες</th><th>Τώρα</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($hours as $h): $hid = (int) $h['id']; $s = json_decode((string) $h['schedule'], true) ?: []; ?>
                                <tr>
                                    <td><b><?= e($h['name']) ?></b><?= $h['is_default'] ? ' <span class="badge">Προεπιλογή</span>' : '' ?><div class="muted small"><?= e($h['timezone']) ?></div></td>
                                    <td class="small">
                                        <?php foreach (Hours::DAYS as $d => $dl): if (empty($s[(string) $d])) continue; ?>
                                            <div><?= e(mb_substr($dl, 0, 3)) ?> <?= e(implode(', ', array_map(static fn ($w) => $w[0] . '–' . $w[1], $s[(string) $d]))) ?></div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="small"><?= $h['greek_holidays'] ? 'Ελληνικές' : '—' ?><?= ($n = count(json_decode((string) $h['holidays'], true) ?: [])) ? " + {$n}" : '' ?></td>
                                    <td><?= Hours::isOpen($h) ? '<span class="tk-pill tk-pill-ok">Ανοιχτά</span>' : '<span class="tk-pill">Κλειστά</span>' ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-hours-<?= $hid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <form method="post" action="<?= url('/settings/tickets/hours/' . $hid . '/delete') ?>" data-confirm="Να διαγραφεί το ωράριο «<?= e($h['name']) ?>»;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-hours-<?= $hid ?>" hidden class="tks-edit-row"><td colspan="5"><?= $hoursForm($h) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body"><p class="muted">Δεν υπάρχει ωράριο: τα SLA μετρούν συνεχή χρόνο (24/7) και το μήνυμα «εκτός ωραρίου» δεν στέλνεται.</p></div>
            <?php endif; ?>
        </section>

        <section class="card" id="sla">
            <div class="card-header"><h3>Πολιτικές SLA</h3><button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-new-sla"><?= icon('plus', 14) ?> Νέα πολιτική</button></div>
            <div class="card-body" id="tks-new-sla" hidden><?= $slaForm(null) ?></div>
            <?php if ($policies): ?>
                <div class="table-wrap">
                    <table class="table" data-tks-sortable="<?= e(url('/settings/tickets/hours/sla/sort')) ?>">
                        <thead><tr><th></th><th>Πολιτική</th><th>Στόχοι (προεπιλογή)</th><th>Κλιμακώσεις</th><th>Ανοιχτά</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($policies as $p): $pid = (int) $p['id']; $tg = json_decode((string) $p['targets'], true) ?: []; $def = $tg['*'] ?? (reset($tg) ?: []); [$cond] = Rules::describe(json_decode((string) $p['conditions'], true) ?: [], [], true, $opts); ?>
                                <tr data-id="<?= $pid ?>" class="<?= $p['active'] ? '' : 'muted' ?>">
                                    <td class="tks-drag" title="Σύρετε: η πρώτη που ταιριάζει εφαρμόζεται"><?= icon('drag', 14) ?></td>
                                    <td>
                                        <b><?= e($p['name']) ?></b><?= $p['active'] ? '' : ' <span class="badge">Ανενεργή</span>' ?>
                                        <div class="muted small">Όταν: <?= e($cond) ?> · <?= $p['business_hours'] ? 'εργάσιμες ώρες' : 'συνεχής χρόνος' ?></div>
                                    </td>
                                    <td class="small">
                                        <?php foreach (Sla::TARGETS as $k => $l): if (empty($def[$k])) continue; ?><div><?= e($l) ?>: <b><?= e(Sla::span((int) $def[$k])) ?></b></div><?php endforeach; ?>
                                        <?= count($tg) > 1 ? '<div class="muted">+ ανά προτεραιότητα</div>' : '' ?>
                                    </td>
                                    <td><?= count(json_decode((string) $p['escalations'], true) ?: []) ?: '—' ?></td>
                                    <td><?php [$n, $b] = $usage[$pid] ?? [0, 0]; ?><?= $n ?><?= $b ? ' <span class="tk-late small">(' . $b . ' εκπρόθεσμα)</span>' : '' ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-sla-<?= $pid ?>" title="Επεξεργασία"><?= icon('edit', 14) ?></button>
                                        <form method="post" action="<?= url('/settings/tickets/hours/sla/' . $pid . '/delete') ?>" data-confirm="Να διαγραφεί η πολιτική «<?= e($p['name']) ?>»; (Αν χρησιμοποιείται, θα απενεργοποιηθεί.)"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                    </td>
                                </tr>
                                <tr id="tks-sla-<?= $pid ?>" hidden class="tks-edit-row"><td colspan="6"><?= $slaForm($p) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν πολιτικές SLA. Χωρίς πολιτική τα tickets δεν έχουν προθεσμίες απάντησης (μόνο τη χειροκίνητη προθεσμία).</p></div>
            <?php endif; ?>
        </section>
        <p class="muted small"><?= icon('info', 13) ?> Εφαρμόζεται η πρώτη ενεργή πολιτική που ταιριάζει (σύρετε για σειρά). Οι καταστάσεις με «Παύση SLA» σταματούν το ρολόι· ο χρόνος παύσης προστίθεται στις προθεσμίες. Ο έλεγχος παραβιάσεων και κλιμακώσεων τρέχει με το cron.</p>
    </div>
</div>
