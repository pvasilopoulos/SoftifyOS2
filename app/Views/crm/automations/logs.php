<?php
/** @var array $rule, $logs, $counts */
$statusBadge = [
    'success' => ['badge-success', 'Επιτυχία'],
    'skipped' => ['badge-muted', 'Παραλείφθηκε'],
    'failed'  => ['badge-danger', 'Αποτυχία'],
];
$entityUrls = ['contact' => '/crm/contacts/', 'company' => '/crm/companies/', 'deal' => '/crm/deals/', 'quote' => '/crm/quotes/', 'invoice' => '/crm/invoices/'];
$entityNames = ['contact' => 'Επαφή', 'company' => 'Πελάτης', 'deal' => 'Ευκαιρία', 'activity' => 'Δραστηριότητα', 'quote' => 'Προσφορά', 'invoice' => 'Τιμολόγιο'];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/automations') ?>"><?= icon('back', 14) ?> Αυτοματισμοί</a>
        <h1><?= e($rule['name']) ?></h1>
        <p class="subtitle">
            <?= (int) $rule['active'] === 1 ? '<span class="badge badge-success"><span class="dot"></span>Ενεργός</span>' : '<span class="badge badge-muted"><span class="dot"></span>Ανενεργός</span>' ?>
            · <?= e(App\Crm\Events::label($rule['trigger_event'])) ?> · <?= number_el($rule['run_count']) ?> εκτελέσεις · τελευταία <?= e(time_ago($rule['last_run_at'])) ?>
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-primary" href="<?= url("/crm/automations/{$rule['id']}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
    </div>
</div>

<div class="adm-kpis">
    <div class="adm-kpi" style="--c:var(--success)"><span><?= icon('check', 18) ?></span><div><strong><?= (int) $counts['success'] ?></strong><small>Επιτυχίες</small></div></div>
    <div class="adm-kpi" style="--c:var(--muted)"><span><?= icon('filter', 18) ?></span><div><strong><?= (int) $counts['skipped'] ?></strong><small>Δεν ίσχυαν οι συνθήκες</small></div></div>
    <div class="adm-kpi" style="--c:var(--danger)"><span><?= icon('alert', 18) ?></span><div><strong><?= (int) $counts['failed'] ?></strong><small>Αποτυχίες</small></div></div>
</div>

<div class="card">
    <div class="card-header"><h3>Τελευταίες 100 εκτελέσεις</h3></div>
    <div class="table-wrap">
        <table class="table adm-table">
            <thead>
            <tr>
                <th>Χρόνος</th>
                <th>Συμβάν</th>
                <th>Εγγραφή</th>
                <th>Αποτέλεσμα</th>
                <th>Λεπτομέρειες</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $l): [$cls, $label] = $statusBadge[$l['status']] ?? ['badge-muted', $l['status']]; ?>
                <tr>
                    <td class="nowrap" title="<?= e(format_date($l['created_at'], 'd/m/Y H:i:s')) ?>"><?= e(time_ago($l['created_at'])) ?></td>
                    <td><?= e(App\Crm\Events::label($l['event'])) ?><div class="small muted mono"><?= e($l['event']) ?></div></td>
                    <td class="nowrap">
                        <?php if ($l['entity_id'] && isset($entityUrls[$l['entity_type']])): ?>
                            <a href="<?= url($entityUrls[$l['entity_type']] . (int) $l['entity_id']) ?>"><?= e($entityNames[$l['entity_type']] ?? $l['entity_type']) ?> #<?= (int) $l['entity_id'] ?></a>
                        <?php elseif ($l['entity_id']): ?>
                            <?= e($entityNames[$l['entity_type']] ?? $l['entity_type']) ?> #<?= (int) $l['entity_id'] ?>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td><span class="badge <?= $cls ?>"><span class="dot"></span><?= e($label) ?></span></td>
                    <td class="small adm-log-msg"><?= e($l['message']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$logs): ?>
        <div class="empty"><?= icon('clock', 32) ?><h3>Καμία εκτέλεση ακόμη</h3><p>Οι εκτελέσεις καταγράφονται όταν συμβεί το «<?= e(App\Crm\Events::label($rule['trigger_event'])) ?>».</p></div>
    <?php endif; ?>
</div>
