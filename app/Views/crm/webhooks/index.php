<?php
/** @var array $hooks, $docs */
$statusBadge = static function (?int $code): string {
    if ($code === null) {
        return '<span class="badge badge-muted">—</span>';
    }
    if ($code === 0) {
        return '<span class="badge badge-danger">Σφάλμα</span>';
    }
    $cls = $code >= 200 && $code < 300 ? 'badge-success' : ($code < 500 ? 'badge-warning' : 'badge-danger');
    return '<span class="badge ' . $cls . ' mono">' . $code . '</span>';
};
?>
<div class="page-header">
    <div>
        <h1>Webhooks & API</h1>
        <p class="subtitle">Ειδοποιήστε εξωτερικά συστήματα σε πραγματικό χρόνο για ό,τι συμβαίνει στο CRM, ή συνδεθείτε μέσω REST API.</p>
    </div>
    <div class="actions">
        <a class="btn btn-primary btn-icon-only" href="<?= url('/crm/webhooks/create') ?>" title="Νέο webhook" aria-label="Νέο webhook"><?= icon('plus', 16) ?></a>
    </div>
</div>

<div class="tabs" data-tabs>
    <button data-tab="webhooks"><?= icon('webhook', 15) ?> Webhooks <span class="count"><?= count($hooks) ?></span></button>
    <button data-tab="signatures"><?= icon('shield', 15) ?> Υπογραφές</button>
    <button data-tab="api"><?= icon('code', 15) ?> REST API</button>
</div>

<div data-panel="webhooks">
    <div class="card">
        <div class="table-wrap">
            <table class="table adm-table">
                <thead>
                <tr>
                    <th>Webhook</th>
                    <th class="hide-mobile">Συμβάντα</th>
                    <th>Ενεργό</th>
                    <th>Τελευταία</th>
                    <th class="hide-mobile text-right">Αποτυχίες</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($hooks as $h): $hid = (int) $h['id']; ?>
                    <tr class="<?= (int) $h['active'] === 1 ? '' : 'adm-inactive' ?>">
                        <td>
                            <a href="<?= url("/crm/webhooks/{$hid}/edit") ?>"><strong><?= e($h['name']) ?></strong></a>
                            <div class="small muted mono adm-ellipsis adm-url" title="<?= e($h['url']) ?>"><?= e($h['url']) ?></div>
                        </td>
                        <td class="hide-mobile">
                            <?php if (in_array('*', $h['events'], true)): ?>
                                <span class="badge badge-info">Όλα τα συμβάντα</span>
                            <?php else: ?>
                                <span class="badge badge-muted" title="<?= e(implode(', ', $h['events'])) ?>"><?= count($h['events']) ?> συμβάντα</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="<?= url("/crm/webhooks/{$hid}/toggle") ?>" data-ajax-switch>
                                <?= csrf_field() ?>
                                <label class="switch" title="Ενεργοποίηση / απενεργοποίηση">
                                    <input type="checkbox" <?= (int) $h['active'] === 1 ? 'checked' : '' ?> aria-label="Ενεργό"><i></i>
                                </label>
                                <noscript><button class="btn btn-sm">Εναλλαγή</button></noscript>
                            </form>
                        </td>
                        <td class="nowrap">
                            <?= $statusBadge($h['last_status'] !== null ? (int) $h['last_status'] : null) ?>
                            <div class="small muted" title="<?= e(format_date($h['last_sent_at'])) ?>"><?= e(time_ago($h['last_sent_at'])) ?></div>
                        </td>
                        <td class="hide-mobile text-right">
                            <?= (int) $h['failure_count'] > 0 ? '<span class="badge badge-danger">' . (int) $h['failure_count'] . '</span>' : '<span class="muted">0</span>' ?>
                        </td>
                        <td class="text-right">
                            <div class="dropdown" data-dropdown>
                                <button type="button" class="btn-icon" data-dropdown-toggle aria-label="Ενέργειες"><?= icon('more', 18) ?></button>
                                <div class="dropdown-menu">
                                    <a href="<?= url("/crm/webhooks/{$hid}/edit") ?>"><?= icon('edit', 15) ?> Επεξεργασία</a>
                                    <a href="<?= url("/crm/webhooks/{$hid}/deliveries") ?>"><?= icon('list', 15) ?> Αποστολές <span class="count"><?= (int) $h['deliveries'] ?></span></a>
                                    <form method="post" action="<?= url("/crm/webhooks/{$hid}/test") ?>">
                                        <?= csrf_field() ?>
                                        <button><?= icon('send', 15) ?> Αποστολή test</button>
                                    </form>
                                    <form method="post" action="<?= url("/crm/webhooks/{$hid}/delete") ?>">
                                        <?= csrf_field() ?>
                                        <button class="danger" data-confirm="Να διαγραφεί το webhook «<?= e($h['name']) ?>» και το ιστορικό αποστολών του;"><?= icon('trash', 15) ?> Διαγραφή</button>
                                    </form>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$hooks): ?>
            <div class="empty">
                <?= icon('webhook', 32) ?>
                <h3>Δεν υπάρχουν webhooks</h3>
                <p>Στείλτε συμβάντα (π.χ. «Ευκαιρία κερδήθηκε») σε Zapier, Make, n8n ή στο δικό σας σύστημα.</p>
                <a class="btn btn-primary" href="<?= url('/crm/webhooks/create') ?>"><?= icon('plus', 16) ?> Νέο webhook</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<div data-panel="signatures" hidden>
    <?php $docsPart = 'signatures'; include __DIR__ . '/_docs.php'; ?>
</div>
<div data-panel="api" hidden>
    <?php $docsPart = 'api'; include __DIR__ . '/_docs.php'; ?>
</div>
