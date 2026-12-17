<?php
/**
 * «Ποιο πρότυπο φεύγει»: σειρά επιπέδων, προεπιλογή, πίνακας ανάθεσης (γραμμές × γεγονότα), σετ και δοκιμή σε ticket.
 * @var array $map  @var array $order  @var array $sets  @var array $boxes  @var ?array $test  @var string $q  @var array $recent  @var string $section
 */
use App\Tickets\Lists;
use App\Tickets\Mailboxes;
use App\Tickets\Setup;
use App\Tickets\TemplateMap;
use App\Tickets\Templates;

$tid = (int) App\Core\Tenant::id();
$events = TemplateMap::TICKET_EVENTS;
$choices = [];
foreach (array_keys(Templates::DEFAULTS) as $ev) {
    $choices[$ev] = TemplateMap::choices($ev, $tid);
}
$cellVal = static function (string $row, string $ev) use ($map): string {
    if (!isset($map[$row]) || !array_key_exists($ev, $map[$row])) {
        return '';
    }
    return $map[$row][$ev] === null ? 'none' : (string) $map[$row][$ev];
};
$select = static function (string $row, string $ev, bool $inherit = true, string $label = '') use ($choices, $cellVal): string {
    $cur = $cellVal($row, $ev);
    $cls = $cur === '' ? 'is-inherit' : ($cur === 'none' ? 'is-none' : 'is-set');
    $h = '<select class="input input-sm tkt-cell ' . $cls . '" name="cells[' . e($row) . '][' . e($ev) . ']" aria-label="' . e($label) . '" data-tkt-cell>';
    if ($inherit) {
        $h .= '<option value="">↳ Συνέχεια</option>';
    }
    foreach ($choices[$ev] as $id => $name) {
        $h .= '<option value="' . (int) $id . '"' . ($cur === (string) $id ? ' selected' : '') . '>' . e($name) . '</option>';
    }
    if ($cur !== '' && $cur !== 'none' && !isset($choices[$ev][(int) $cur])) {
        $h .= '<option value="' . e($cur) . '" selected>(πρότυπο #' . e($cur) . ')</option>';
    }
    return $h . '<option value="none"' . ($cur === 'none' ? ' selected' : '') . '>Κανένα email</option></select>';
};

// γραμμές ανά scope, με τη σειρά των ρυθμίσεων
$groups = [];
foreach ($order as $scope) {
    $items = match ($scope) {
        'type' => array_map(static fn ($r) => [(string) $r['id'], $r['name'], !(int) ($r['active'] ?? 1)], Lists::get('types')),
        'category' => array_map(static fn ($r) => [(string) $r['id'], ($r['parent_id'] ? '↳ ' : '') . $r['name'], !(int) ($r['active'] ?? 1)], Lists::get('categories')),
        'priority' => array_map(static fn ($r) => [(string) $r['id'], $r['name'], !(int) ($r['active'] ?? 1)], Lists::get('priorities')),
        'channel' => array_map(static fn ($k, $c) => [(string) $k, $c[0], false], array_keys(Lists::CHANNELS), Lists::CHANNELS),
        'department' => array_map(static fn ($r) => [(string) $r['id'], ($r['parent_id'] ? '↳ ' : '') . $r['name'], !(int) ($r['active'] ?? 1)], Lists::get('departments')),
        'mailbox' => array_map(static fn ($b) => [(string) $b['id'], $b['address'], false], $boxes),
    };
    $groups[$scope] = array_values($items);
}
$setRows = array_map(static fn ($id, $n) => [(string) $id, $n, false], array_keys($sets), $sets);
$countSet = static fn (string $scope, array $items) => count(array_filter($items, static fn ($i) => isset($map[$scope . '|' . $i[0]])));

$evLabel = static fn (string $ev) => Templates::DEFAULTS[$ev][0];
$stepVal = static fn ($v) => match (true) { $v === null => 'συνέχεια', $v === 0 => 'Κανένα email', $v === -1 => 'ενσωματωμένο κείμενο', default => '«' . (TemplateMap::templates($tid)[$v]['name'] ?? '#' . $v) . '»' };
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<a class="btn btn-ghost" href="' . url('/settings/tickets/templates') . '">' . icon('file', 15) . ' Πρότυπα email</a>']) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">

        <section class="card" id="order">
            <div class="card-header"><h3>Σειρά επιλογής</h3>
                <form method="post" action="<?= url('/settings/tickets/template-map/order') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" name="reset" value="1"><?= icon('refresh', 13) ?> Αρχική σειρά</button></form>
            </div>
            <div class="card-body">
                <p class="muted small">Για κάθε email ελέγχονται τα επίπεδα με αυτή τη σειρά. <b>Κερδίζει το πρώτο που ορίζει πρότυπο ή «Κανένα email»</b>· τα κελιά «↳ Συνέχεια» περνούν στο επόμενο. Υποκατηγορίες και υπο-τμήματα χωρίς δική τους τιμή ακολουθούν τον γονέα τους.</p>
                <ol class="tkt-order">
                    <li class="is-fixed"><span class="tkt-order-n">1</span> <b>Επιλογή στο ticket</b> <span class="muted small">από συνεργάτη ή αυτοματισμό</span></li>
                    <li class="is-fixed"><span class="tkt-order-n">2</span> <b>Σετ του ticket</b> <span class="muted small">αν έχει οριστεί σετ</span></li>
                    <?php foreach ($order as $i => $scope): ?>
                        <li>
                            <span class="tkt-order-n"><?= $i + 3 ?></span> <b><?= e(TemplateMap::SCOPES[$scope][0]) ?></b>
                            <form method="post" action="<?= url('/settings/tickets/template-map/order') ?>" class="tkt-order-move"><?= csrf_field() ?>
                                <input type="hidden" name="move" value="<?= e($scope) ?>">
                                <button class="btn btn-ghost btn-sm tkt-mini" name="dir" value="up" <?= $i === 0 ? 'disabled' : '' ?> aria-label="<?= e(TemplateMap::SCOPES[$scope][0]) ?> πιο ψηλά" title="Πιο ψηλά">▲</button>
                                <button class="btn btn-ghost btn-sm tkt-mini" name="dir" value="down" <?= $i === count($order) - 1 ? 'disabled' : '' ?> aria-label="<?= e(TemplateMap::SCOPES[$scope][0]) ?> πιο χαμηλά" title="Πιο χαμηλά">▼</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                    <li class="is-fixed"><span class="tkt-order-n"><?= count($order) + 3 ?></span> <b>Προεπιλογή</b> <span class="muted small">όταν δεν ταιριάζει τίποτα</span></li>
                </ol>
                <p class="muted small"><?= icon('info', 12) ?> Ισχύουν και οι γενικοί διακόπτες: η «Απάντηση παραλαβής» / «εκτός ωραρίου» στους <a href="<?= url('/settings/tickets/email') ?>">κανόνες email</a>, το «Όχι από αυτό το mailbox» ανά mailbox και η αξιολόγηση στην <a href="<?= url('/settings/tickets/portal') ?>">Πύλη & CSAT</a>.</p>
            </div>
        </section>

        <section class="card" id="test">
            <div class="card-header"><h3>Δοκιμή σε ticket</h3></div>
            <div class="card-body">
                <form method="get" action="<?= url('/settings/tickets/template-map') ?>#test" class="tkt-test-form">
                    <label for="tkt-test" class="sr-only tkr-sr">Αριθμός ticket</label>
                    <input class="input" id="tkt-test" name="test" value="<?= e($q) ?>" placeholder="Αριθμός ticket, π.χ. T-0042" list="tkt-recent" required>
                    <datalist id="tkt-recent"><?php foreach ($recent as $r): ?><option value="<?= e($r['number']) ?>"><?= e(mb_strimwidth((string) $r['subject'], 0, 60, '…')) ?></option><?php endforeach; ?></datalist>
                    <button class="btn btn-primary"><?= icon('play', 14) ?> Δοκιμή</button>
                </form>
                <?php if ($test && isset($test['missing'])): ?>
                    <p class="tk-late small"><?= icon('alert', 12) ?> Δεν βρέθηκε ticket «<?= e($test['missing']) ?>».</p>
                <?php elseif ($test): $t = $test['ticket']; ?>
                    <p class="small">Ticket <a href="<?= url('/tickets/' . (int) $t['id']) ?>"><b><?= e($t['number']) ?></b></a> · <?= e($t['subject']) ?>
                        <span class="muted">· <?= e(Lists::name('types', $t['type_id'], '—')) ?> · <?= e(Lists::name('categories', $t['category_id'], '—')) ?> · <?= e(Lists::name('departments', $t['department_id'], '—')) ?> · <?= e(strtoupper((string) ($t['language'] ?: 'el'))) ?></span></p>
                    <?php
                    $notes = [
                        'ack' => Mailboxes::setting('ack_enabled', $tid) !== '1' ? 'Η απάντηση παραλαβής είναι ανενεργή στους κανόνες email.' : null,
                        'out_of_hours' => Mailboxes::setting('hours_reply', $tid) !== '1' ? 'Η απάντηση εκτός ωραρίου είναι ανενεργή στους κανόνες email (στέλνεται η παραλαβή).' : null,
                        'csat' => Setup::get('csat_enabled', $tid) !== '1' ? 'Η αξιολόγηση μετά την επίλυση είναι ανενεργή.' : null,
                    ];
                    if (!empty($t['mailbox_id']) && db()->value("SELECT 1 FROM ticket_mailboxes WHERE id = ? AND auto_reply = 'off'", [$t['mailbox_id']])) {
                        $notes['ack'] = $notes['out_of_hours'] = 'Το mailbox του ticket δεν στέλνει απάντηση παραλαβής.';
                    }
                    ?>
                    <div class="table-wrap">
                        <table class="table tkt-test">
                            <thead><tr><th>Email</th><th>Πρότυπο που φεύγει</th><th>Πλαίσιο</th><th>Από</th></tr></thead>
                            <tbody>
                            <?php foreach ($test['events'] as $ev => $c): ?>
                                <tr>
                                    <th scope="row"><?= e($evLabel($ev)) ?></th>
                                    <td><?= $c['send'] ? '<b>' . e((string) ($c['template']['name'] ?? 'Ενσωματωμένο κείμενο')) . '</b>' . (isset($c['template']['language']) && $c['template']['language'] !== 'el' ? ' <span class="tk-pill">' . e(strtoupper($c['template']['language'])) . '</span>' : '') : '<span class="tkt-none">Κανένα email</span>' ?>
                                        <?php if (!empty($notes[$ev])): ?><div class="muted small"><?= icon('info', 11) ?> <?= e($notes[$ev]) ?></div><?php endif; ?></td>
                                    <td class="small"><?= $c['send'] ? e((string) ($c['layout']['name'] ?? 'Χωρίς πλαίσιο')) . (!empty($c['template']['layout_id']) ? ' <span class="muted">(του προτύπου)</span>' : ' <span class="muted">(του mailbox / προεπιλογή)</span>') : '—' ?></td>
                                    <td class="small"><b><?= e((string) $c['label']) ?></b>
                                        <details class="tkt-why"><summary class="muted">Πώς επιλέχθηκε</summary>
                                            <ol><?php foreach ($c['steps'] as $i => [$sc, $ref, $lbl, $val]): ?><li class="<?= $i === count($c['steps']) - 1 ? 'is-win' : '' ?>"><?= e($lbl) ?>: <?= e($stepVal($val)) ?></li><?php endforeach; ?></ol>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="tkt-previews">
                        <?php foreach ($test['events'] as $ev => $c): if (!$c['send']) continue; ?>
                            <details class="tkt-preview">
                                <summary><?= icon('eye', 13) ?> Προεπισκόπηση: <?= e($evLabel($ev)) ?> <span class="muted small">· <?= e((string) $c['subject']) ?></span></summary>
                                <?php $doc = (string) $c['full']; $doc = str_starts_with(ltrim($doc), '<!') ? $doc : '<!doctype html><meta charset="utf-8"><body style="margin:16px;background:#fff">' . $doc . '</body>'; ?>
                                <iframe sandbox title="Προεπισκόπηση email: <?= e($evLabel($ev)) ?>" srcdoc="<?= e($doc) ?>"></iframe>
                                <a class="small" href="<?= url('/tickets/' . (int) $t['id'] . '/email-preview/' . $ev) ?>" target="_blank" rel="noopener"><?= icon('external', 12) ?> Άνοιγμα σε νέα καρτέλα</a>
                            </details>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <form method="post" action="<?= url('/settings/tickets/template-map') ?>" class="stack" id="matrix" data-tkt-matrix>
            <?= csrf_field() ?>
            <?php if ($q !== ''): ?><input type="hidden" name="test" value="<?= e($q) ?>"><?php endif; ?>
            <section class="card" id="defaults">
                <div class="card-header"><h3>Προεπιλογή</h3><span class="muted small">Όταν κανένα επίπεδο δεν ορίζει πρότυπο</span></div>
                <div class="card-body tkt-defaults">
                    <?php foreach (array_keys(Templates::DEFAULTS) as $ev): ?>
                        <label class="field"><span><?= e($evLabel($ev)) ?></span><?= $select('default|', $ev, false, 'Προεπιλογή: ' . $evLabel($ev)) ?></label>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h3>Ανάθεση ανά γραμμή</h3>
                    <label class="check small"><input type="checkbox" data-tkt-only-set> Μόνο γραμμές με ανάθεση</label>
                </div>
                <div class="table-wrap">
                    <table class="table tkt-matrix" data-no-cards>
                        <thead><tr><th scope="col">Γραμμή</th><?php foreach ($events as $ev): ?><th scope="col"><?= e($evLabel($ev)) ?></th><?php endforeach; ?><th scope="col"><?= e($evLabel('portal_link')) ?></th></tr></thead>
                        <?php foreach (array_merge(['set' => $setRows], $groups) as $scope => $items): $n = $countSet($scope, $items); ?>
                            <tbody data-tkt-group>
                                <tr class="tkt-group"><th colspan="<?= count($events) + 2 ?>" scope="colgroup">
                                    <?= e($scope === 'set' ? 'Σετ προτύπων' : TemplateMap::SCOPES[$scope][0]) ?>
                                    <span class="muted small">· <?= $scope === 'set' ? '2' : array_search($scope, $order, true) + 3 ?>ο επίπεδο · <?= $n ?> με ανάθεση</span>
                                </th></tr>
                                <?php if (!$items): ?>
                                    <tr><td colspan="<?= count($events) + 2 ?>" class="muted small"><?= $scope === 'set' ? 'Δεν υπάρχουν σετ ακόμα· δημιουργήστε ένα πιο κάτω.' : 'Δεν υπάρχουν εγγραφές.' ?></td></tr>
                                <?php endif; ?>
                                <?php foreach ($items as [$ref, $name, $inactive]): $row = $scope . '|' . $ref; ?>
                                    <tr class="<?= isset($map[$row]) ? 'has-set' : 'is-empty' ?>" <?= $scope === 'set' ? 'id="set-' . e($ref) . '"' : '' ?>>
                                        <th scope="row"><?= e($name) ?><?= $inactive ? ' <span class="muted small">(ανενεργό)</span>' : '' ?></th>
                                        <?php foreach ($events as $ev): ?><td data-label="<?= e($evLabel($ev)) ?>"><?= $select($row, $ev, true, $name . ': ' . $evLabel($ev)) ?></td><?php endforeach; ?>
                                        <td<?= $scope === 'department' ? ' data-label="' . e($evLabel('portal_link')) . '"' : ' class="tkt-na"' ?>><?= $scope === 'department' ? $select($row, 'portal_link', true, $name . ': ' . $evLabel('portal_link')) : '<span class="muted" aria-hidden="true">—</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        <?php endforeach; ?>
                    </table>
                </div>
                <div class="card-footer tkt-matrix-foot">
                    <span class="muted small"><span class="tkt-key is-set"></span> πρότυπο · <span class="tkt-key is-none"></span> κανένα email · <span class="tkt-key is-inherit"></span> συνέχεια στο επόμενο επίπεδο</span>
                    <span class="spacer"></span>
                    <button class="btn btn-primary"><?= icon('check', 14) ?> Αποθήκευση</button>
                </div>
            </section>
        </form>

        <section class="card" id="sets">
            <div class="card-header"><h3>Σετ προτύπων</h3></div>
            <div class="card-body">
                <p class="muted small">Ένα σετ (π.χ. «Λογιστήριο») ομαδοποιεί πρότυπα για όλα τα γεγονότα. Ορίζεται στο ticket από συνεργάτη ή με αυτοματισμό («Ορισμός σετ προτύπων email») και υπερισχύει όλων των γραμμών εκτός από την επιλογή στο ticket.</p>
                <?php foreach ($sets as $id => $name): $desc = (string) db()->value('SELECT description FROM ticket_template_sets WHERE id = ?', [$id]); ?>
                    <div class="tkt-set">
                        <form method="post" action="<?= url('/settings/tickets/template-map/sets') ?>" class="tkt-set-form"><?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $id ?>">
                            <input class="input input-sm" name="name" value="<?= e($name) ?>" maxlength="120" required aria-label="Όνομα σετ">
                            <input class="input input-sm" name="description" value="<?= e($desc) ?>" maxlength="255" placeholder="Περιγραφή (προαιρετικά)" aria-label="Περιγραφή σετ">
                            <button class="btn btn-ghost btn-sm"><?= icon('check', 13) ?> Αποθήκευση</button>
                        </form>
                        <a class="btn btn-ghost btn-sm" href="#set-<?= (int) $id ?>"><?= icon('swap', 13) ?> Πρότυπα</a>
                        <form method="post" action="<?= url('/settings/tickets/template-map/sets/' . (int) $id . '/delete') ?>" data-confirm="Να διαγραφεί το σετ «<?= e($name) ?>»; Θα αφαιρεθεί και από τα tickets που το έχουν."><?= csrf_field() ?><button class="btn btn-ghost btn-sm tkt-danger"><?= icon('trash', 13) ?></button></form>
                    </div>
                <?php endforeach; ?>
                <form method="post" action="<?= url('/settings/tickets/template-map/sets') ?>" class="tkt-set-form tkt-set-new"><?= csrf_field() ?>
                    <input class="input input-sm" name="name" maxlength="120" required placeholder="Νέο σετ, π.χ. Λογιστήριο" aria-label="Όνομα νέου σετ">
                    <input class="input input-sm" name="description" maxlength="255" placeholder="Περιγραφή (προαιρετικά)" aria-label="Περιγραφή νέου σετ">
                    <button class="btn btn-primary btn-sm"><?= icon('plus', 13) ?> Δημιουργία σετ</button>
                </form>
            </div>
        </section>
    </div>
</div>
