<?php
/** @var array $hook, $docs, ?array $recent */
use App\Crm\Events;

$isEdit = !empty($hook['id']);
$old = App\Core\Session::getFlash('_old', []);
$selected = $old ? (array) ($old['events'] ?? []) : $hook['events'];
$all = in_array('*', $selected, true);
$name = $old['name'] ?? $hook['name'];
$urlValue = $old['url'] ?? $hook['url'];
$active = $old ? !empty($old['active']) : (int) $hook['active'] === 1;
$entityLabels = App\Controllers\Crm\AutomationController::ENTITY_LABELS;
$grouped = [];
foreach (Events::EVENTS as $key => [$label, $entity]) {
    $grouped[$entity][$key] = $label;
}
$recent ??= [];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/webhooks') ?>"><?= icon('back', 14) ?> Webhooks</a>
        <h1><?= e($title) ?></h1>
        <?php if ($isEdit): ?>
            <p class="subtitle">
                <?= (int) $hook['active'] === 1 ? '<span class="badge badge-success"><span class="dot"></span>Ενεργό</span>' : '<span class="badge badge-muted"><span class="dot"></span>Ανενεργό</span>' ?>
                <?php if ((int) $hook['failure_count'] > 0): ?><span class="badge badge-danger"><?= (int) $hook['failure_count'] ?> συνεχόμενες αποτυχίες</span><?php endif; ?>
                · τελευταία αποστολή <?= e(time_ago($hook['last_sent_at'])) ?>
            </p>
        <?php endif; ?>
    </div>
    <?php if ($isEdit): ?>
        <div class="actions">
            <a class="btn btn-ghost" href="<?= url("/crm/webhooks/{$hook['id']}/deliveries") ?>"><?= icon('list', 16) ?> Αποστολές</a>
            <form method="post" action="<?= url("/crm/webhooks/{$hook['id']}/test") ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost"><?= icon('send', 16) ?> Αποστολή test</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php if ($isEdit && (int) $hook['active'] !== 1 && (int) $hook['failure_count'] >= 20): ?>
    <div class="alert alert-warning"><?= icon('alert', 16) ?><div>Το webhook απενεργοποιήθηκε αυτόματα μετά από <?= (int) $hook['failure_count'] ?> συνεχόμενες αποτυχίες. Διορθώστε τον παραλήπτη, στείλτε test και ενεργοποιήστε το ξανά.</div></div>
<?php endif; ?>

<div class="grid grid-3-1">
    <form id="webhook-form" method="post" action="<?= url($isEdit ? "/crm/webhooks/{$hook['id']}" : '/crm/webhooks') ?>" class="stack">
        <?= csrf_field() ?>
        <div class="card">
            <div class="card-header"><h3>Παραλήπτης</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="wh-name">Όνομα <span class="req">*</span></label>
                    <input class="input<?= invalid('name') ?>" id="wh-name" name="name" value="<?= e($name) ?>" maxlength="100" required placeholder="π.χ. ERP sync">
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="wh-url">URL <span class="req">*</span></label>
                    <input class="input mono<?= invalid('url') ?>" id="wh-url" type="url" name="url" value="<?= e($urlValue) ?>" maxlength="500" required placeholder="https://example.com/webhooks/softify">
                    <?= field_error('url') ?>
                    <div class="help">Μόνο δημόσιες διευθύνσεις http/https. Προτείνεται https.</div>
                </div>
            </div>
        </div>

        <div class="card" data-events-picker>
            <div class="card-header">
                <h3>Συμβάντα</h3>
                <span class="muted small" data-events-count></span>
            </div>
            <div class="card-body stack">
                <label class="switch-row adm-all-events">
                    <span><strong>Όλα τα συμβάντα</strong><small>Περιλαμβάνει και όσα προστεθούν στο μέλλον (<code>*</code>)</small></span>
                    <span class="switch"><input type="checkbox" name="events[]" value="*" <?= $all ? 'checked' : '' ?> data-events-all><i></i></span>
                </label>
                <?= field_error('events') ?>
                <div class="adm-event-groups">
                    <?php foreach ($grouped as $entity => $events): ?>
                        <fieldset class="adm-event-group" data-events-group>
                            <legend>
                                <label class="check"><input type="checkbox" data-events-group-toggle> <strong><?= e($entityLabels[$entity] ?? $entity) ?></strong></label>
                            </legend>
                            <?php foreach ($events as $key => $label): ?>
                                <label class="check">
                                    <input type="checkbox" name="events[]" value="<?= e($key) ?>" <?= !$all && in_array($key, $selected, true) ? 'checked' : '' ?> data-event>
                                    <span><?= e($label) ?> <code class="small muted"><?= e($key) ?></code></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="stack">
        <div class="card sticky-footer">
            <div class="card-body stack">
                <label class="switch-row">
                    <span><strong>Ενεργό</strong><small>Αποστολή σε κάθε συμβάν</small></span>
                    <span class="switch"><input type="checkbox" name="active" value="1" form="webhook-form" <?= $active ? 'checked' : '' ?>><i></i></span>
                </label>
                <button class="btn btn-primary btn-block" form="webhook-form"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
                <a class="btn btn-ghost btn-block" href="<?= url('/crm/webhooks') ?>">Άκυρο</a>
            </div>
        </div>

        <?php if ($isEdit): ?>
            <div class="card">
                <div class="card-header"><h3><?= icon('key', 16) ?> Secret υπογραφής</h3></div>
                <div class="card-body stack">
                    <div class="secret-box">
                        <input class="adm-secret mono" type="password" value="<?= e($hook['secret']) ?>" readonly data-secret aria-label="Secret">
                        <button type="button" class="btn-icon" data-reveal title="Εμφάνιση / απόκρυψη"><?= icon('eye', 15) ?></button>
                        <button type="button" class="btn-icon" data-copy="<?= e($hook['secret']) ?>" title="Αντιγραφή"><?= icon('copy', 15) ?></button>
                    </div>
                    <p class="small muted">Χρησιμοποιήστε το για επαλήθευση του <code>X-Softify-Signature</code>. Κρατήστε το μυστικό.</p>
                    <form method="post" action="<?= url("/crm/webhooks/{$hook['id']}/secret") ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn-ghost btn-sm btn-block" data-confirm="Δημιουργία νέου secret; Το παλιό παύει να ισχύει αμέσως και ο παραλήπτης θα απορρίπτει τις υπογραφές μέχρι να ενημερωθεί."><?= icon('refresh', 14) ?> Νέο secret</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3>Πρόσφατες αποστολές</h3><a class="small" href="<?= url("/crm/webhooks/{$hook['id']}/deliveries") ?>">Όλες</a></div>
                <?php if ($recent): ?>
                    <ul class="adm-recent">
                        <?php foreach ($recent as $d): $ok = $d['status_code'] >= 200 && $d['status_code'] < 300; ?>
                            <li>
                                <span class="badge <?= $ok ? 'badge-success' : 'badge-danger' ?> mono"><?= $d['status_code'] ? (int) $d['status_code'] : 'ERR' ?></span>
                                <span class="mono small"><?= e($d['event']) ?></span>
                                <span class="muted small" title="<?= e(format_date($d['created_at'], 'd/m/Y H:i:s')) ?>"><?= e(time_ago($d['created_at'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="empty small"><p>Καμία αποστολή ακόμη. Δοκιμάστε «Αποστολή test».</p></div>
                <?php endif; ?>
            </div>

            <div class="card adm-danger-zone">
                <div class="card-body">
                    <form method="post" action="<?= url("/crm/webhooks/{$hook['id']}/delete") ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn-danger btn-block" data-confirm="Να διαγραφεί οριστικά το webhook και το ιστορικό αποστολών του;"><?= icon('trash', 16) ?> Διαγραφή webhook</button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-body small muted">
                    <?= icon('key', 14) ?> Μετά τη δημιουργία θα δημιουργηθεί αυτόματα secret (<code>whsec_…</code>) για την υπογραφή των αποστολών.
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<details class="adm-docs-details">
    <summary><?= icon('code', 15) ?> Τεκμηρίωση: επαλήθευση υπογραφής</summary>
    <?php $docsPart = 'signatures'; include __DIR__ . '/_docs.php'; ?>
</details>
