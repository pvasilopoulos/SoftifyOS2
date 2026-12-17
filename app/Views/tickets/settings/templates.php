<?php
/**
 * Πρότυπα email προς πελάτες: πολλά ονομασμένα ανά γεγονός, με θέμα, κείμενο, γλώσσα και πλαίσιο.
 * @var array $rows  @var array $usage  @var array $defaults  @var array $layouts  @var int $edit  @var string $section
 */
use App\Tickets\Templates;

$byKey = [];
foreach ($rows as $r) {
    $byKey[$r['key']][] = $r;
}
$layoutNames = array_column($layouts, 'name', 'id');
$old = \App\Core\Session::getFlash('_old') ?: [];
$form = static function (array $c, string $key) use ($layouts, $old): string {
    $id = (int) ($c['id'] ?? 0);
    $o = ($old && (int) ($old['id'] ?? 0) === $id && ($old['key'] ?? '') === $key) ? $old : [];
    $v = static fn (string $f) => (string) ($o[$f] ?? $c[$f] ?? '');
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/templates') ?>" class="form-grid tks-tpl-form">
        <?= csrf_field() ?>
        <input type="hidden" name="key" value="<?= e($key) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="field"><label for="tn-<?= e($key . $id) ?>">Όνομα</label><input class="input" id="tn-<?= e($key . $id) ?>" name="name" value="<?= e($v('name')) ?>" maxlength="120" required placeholder="π.χ. Παραλαβή – Λογιστήριο"></div>
        <div class="field"><label for="tl-<?= e($key . $id) ?>">Γλώσσα</label>
            <select class="input" id="tl-<?= e($key . $id) ?>" name="language">
                <option value="el" <?= $v('language') !== 'en' ? 'selected' : '' ?>>Ελληνικά</option>
                <option value="en" <?= $v('language') === 'en' ? 'selected' : '' ?>>English</option>
            </select>
        </div>
        <div class="field span-2"><label for="tf-<?= e($key . $id) ?>">Πλαίσιο email</label>
            <select class="input" id="tf-<?= e($key . $id) ?>" name="layout_id">
                <option value="">Του mailbox (ή το προεπιλεγμένο πλαίσιο)</option>
                <?php foreach ($layouts as $l): if (!empty($l['archived_at']) && (int) $v('layout_id') !== (int) $l['id']) { continue; } ?><option value="<?= (int) $l['id'] ?>" <?= (int) $v('layout_id') === (int) $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?><?= $l['is_default'] ? ' · προεπιλογή' : '' ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2"><label for="ts-<?= e($key . $id) ?>">Θέμα</label><input class="input" id="ts-<?= e($key . $id) ?>" name="subject" value="<?= e($v('subject')) ?>" maxlength="255" required data-tk-vars></div>
        <div class="field span-2"><label for="tb-<?= e($key . $id) ?>">Κείμενο</label><textarea class="input" id="tb-<?= e($key . $id) ?>" name="body" rows="8" maxlength="20000" required data-tk-vars><?= e($v('body')) ?></textarea></div>
        <div class="tks-form-actions span-2">
            <button class="btn btn-primary btn-sm"><?= icon('check', 14) ?> <?= $id ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
        </div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<a class="btn btn-ghost" href="' . url('/settings/tickets/template-map') . '">' . icon('swap', 15) . ' Ποιο πρότυπο φεύγει</a>']) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card">
            <div class="card-body tkt-intro">
                <p>Κάθε αυτόματο email μπορεί να έχει <b>πολλά πρότυπα</b> (π.χ. «Παραλαβή – Τεχνική», «Παραλαβή – Λογιστήριο»). Ποιο στέλνεται ορίζεται στο
                    <a href="<?= url('/settings/tickets/template-map') ?>">Ποιο πρότυπο φεύγει</a> (ανά τύπο, κατηγορία, τμήμα, mailbox…), στο ίδιο το ticket ή με αυτοματισμό.</p>
                <p class="muted small">Μετάφραση: πρότυπο με <b>ίδιο όνομα</b> σε άλλη γλώσσα στέλνεται στα tickets εκείνης της γλώσσας. Γράψτε <code>{{</code> για μεταβλητές. Το πλαίσιο (λογότυπο, χρώματα) φτιάχνεται στη <a href="<?= url('/settings/tickets/design') ?>">Σχεδίαση email</a>.</p>
            </div>
        </section>

        <?php foreach (Templates::DEFAULTS as $key => [$label, $desc, $subject, $body]): $list = $byKey[$key] ?? []; $defId = array_key_exists($key, $defaults) ? $defaults[$key] : false; ?>
            <section class="card" id="ev-<?= e($key) ?>">
                <div class="card-header">
                    <h3><?= e($label) ?> <span class="muted small">· <?= count($list) ?> πρότυπα</span></h3>
                    <span class="muted small">Προεπιλογή: <b><?= $defId === null ? 'Κανένα email' : e((string) ($defId ? ($rows[$defId]['name'] ?? '—') : '—')) ?></b></span>
                </div>
                <div class="card-body">
                    <p class="muted small"><?= e($desc) ?><?= $key === 'portal_link' ? ' Ορίζεται στην προεπιλογή ή ανά τμήμα.' : '' ?></p>
                    <?php foreach ($list as $c): $id = (int) $c['id']; $n = $usage[$id] ?? 0; ?>
                        <details class="tks-tpl tkt-item" id="tpl-<?= $id ?>" <?= $edit === $id ? 'open' : '' ?>>
                            <summary>
                                <b><?= e($c['name']) ?></b>
                                <span class="tk-pill"><?= e(strtoupper($c['language'])) ?></span>
                                <?php if ($defId === $id): ?><span class="tk-badge" style="--c:#6366f1">Προεπιλογή</span><?php endif; ?>
                                <span class="muted small">· <?= e($c['layout_id'] ? ($layoutNames[$c['layout_id']] ?? 'πλαίσιο #' . $c['layout_id']) : 'πλαίσιο του mailbox') ?></span>
                                <span class="muted small">· <?= $n ? $n . ($n === 1 ? ' ανάθεση' : ' αναθέσεις') : 'χωρίς ανάθεση' ?></span>
                                <span class="tkt-subj muted small"><?= e(mb_strimwidth((string) $c['subject'], 0, 80, '…')) ?></span>
                            </summary>
                            <?= $form($c, $key) ?>
                            <div class="tkt-item-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= url('/settings/tickets/templates/' . $id . '/preview') ?>" target="_blank" rel="noopener"><?= icon('eye', 13) ?> Προεπισκόπηση</a>
                                <form method="post" action="<?= url('/settings/tickets/templates/' . $id . '/duplicate') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm"><?= icon('copy', 13) ?> Αντίγραφο</button></form>
                                <form method="post" action="<?= url('/settings/tickets/templates/' . $id . '/delete') ?>" data-confirm="Να διαγραφεί το πρότυπο «<?= e($c['name']) ?>»;<?= $n ? ' Οι ' . $n . ' αναθέσεις του θα ακολουθούν το επόμενο επίπεδο.' : '' ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm tkt-danger"><?= icon('trash', 13) ?> Διαγραφή</button></form>
                            </div>
                        </details>
                    <?php endforeach; ?>
                    <details class="tks-tpl tkt-new" <?= ($old && ($old['key'] ?? '') === $key && empty($old['id'])) ? 'open' : '' ?>>
                        <summary><?= icon('plus', 14) ?> Νέο πρότυπο «<?= e($label) ?>»</summary>
                        <?= $form(['id' => 0, 'name' => '', 'language' => 'el', 'subject' => $subject, 'body' => $body, 'layout_id' => null], $key) ?>
                    </details>
                </div>
            </section>
        <?php endforeach; ?>

        <?= partial('tickets/settings/_vars') ?>

        <p class="muted small"><?= icon('info', 13) ?> Οι έτοιμες απαντήσεις των συνεργατών είναι στα <a href="<?= url('/settings/tickets/macros') ?>">Macros</a>.</p>
    </div>
</div>
