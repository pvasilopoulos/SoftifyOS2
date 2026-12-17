<?php
/**
 * Πρότυπα email του ticket: ποιο πρότυπο θα φύγει ανά γεγονός (και από πού) και, με tickets.manage, σετ / επιλογή ανά γεγονός.
 * @var array $t  @var bool $canManage
 */
use App\Tickets\TemplateMap;
use App\Tickets\Templates;

$tid = (int) $t['tenant_id'];
$ov = TemplateMap::overrides($t);
$sets = TemplateMap::sets($tid);
$res = [];
foreach (TemplateMap::TICKET_EVENTS as $ev) {
    $res[$ev] = TemplateMap::resolve($ev, $t, $tid);
}
$custom = $ov || !empty($t['email_set_id']);
?>
<section class="card tkt-side" id="tk-email-tpl">
    <details class="card-body" <?= $custom ? 'open' : '' ?>>
        <summary><h4><?= icon('mail', 14) ?> Πρότυπα email<?php if ($custom): ?> <span class="tk-pill"><?= !empty($t['email_set_id']) ? 'Σετ «' . e($sets[(int) $t['email_set_id']] ?? '—') . '»' : 'Δική του επιλογή' ?></span><?php endif; ?></h4></summary>
        <ul class="tkt-side-list">
            <?php foreach ($res as $ev => $r): ?>
                <li>
                    <span class="muted small"><?= e(Templates::DEFAULTS[$ev][0]) ?></span>
                    <span><?= $r['send'] ? '<b>' . e((string) ($r['template']['name'] ?? 'Ενσωματωμένο κείμενο')) . '</b>' : '<span class="tkt-none">Κανένα email</span>' ?>
                        <a class="tkt-side-eye" href="<?= url('/tickets/' . (int) $t['id'] . '/email-preview/' . $ev) ?>" target="_blank" rel="noopener" title="Προεπισκόπηση" aria-label="Προεπισκόπηση: <?= e(Templates::DEFAULTS[$ev][0]) ?>"><?= icon('eye', 12) ?></a></span>
                    <span class="muted small">από <?= e((string) $r['label']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($canManage): ?>
            <form method="post" action="<?= url('/tickets/' . (int) $t['id'] . '/email-templates') ?>" class="form-grid form-grid-1 tkt-side-form">
                <?= csrf_field() ?>
                <label>Σετ προτύπων
                    <select class="input input-sm" name="email_set_id">
                        <option value="">— Κανένα —</option>
                        <?php foreach ($sets as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) ($t['email_set_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <?php foreach (TemplateMap::TICKET_EVENTS as $ev): $cur = array_key_exists($ev, $ov) ? ($ov[$ev] === 0 ? 'none' : (string) $ov[$ev]) : ''; ?>
                    <label><?= e(Templates::DEFAULTS[$ev][0]) ?>
                        <select class="input input-sm" name="tpl[<?= e($ev) ?>]">
                            <option value="">Αυτόματα (από ρυθμίσεις / σετ)</option>
                            <?php foreach (TemplateMap::choices($ev, $tid) as $id => $name): ?><option value="<?= (int) $id ?>" <?= $cur === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                            <option value="none" <?= $cur === 'none' ? 'selected' : '' ?>>Κανένα email</option>
                        </select>
                    </label>
                <?php endforeach; ?>
                <button class="btn btn-ghost btn-sm"><?= icon('check', 13) ?> Αποθήκευση</button>
                <p class="muted small">Η επιλογή εδώ υπερισχύει του <?= can('tickets.settings') ? '<a href="' . url('/settings/tickets/template-map') . '">Ποιο πρότυπο φεύγει</a>' : '«Ποιο πρότυπο φεύγει»' ?>.</p>
            </form>
        <?php endif; ?>
    </details>
</section>
