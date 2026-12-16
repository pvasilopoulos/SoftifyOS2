<?php
use App\Integrations\Registry;

/** @var array $job, $items */
$jid = (int) $job['id'];
$active = in_array($job['status'], ['queued', 'running'], true);
$pct = $job['total'] ? (int) floor($job['processed'] * 100 / $job['total']) : 0;
$itemLabel = ['updated' => ['Ενημερώθηκε', 'badge-success'], 'unchanged' => ['Χωρίς αλλαγές', 'badge-muted'], 'failed' => ['Σφάλμα', 'badge-danger']];
$statusText = ['queued' => 'Σε αναμονή', 'running' => 'Σε εξέλιξη', 'done' => 'Ολοκληρώθηκε', 'cancelled' => 'Ακυρώθηκε'];
?>
<div class="page-header">
    <div>
        <h1>Εργασία ενημέρωσης #<?= $jid ?></h1>
        <p class="subtitle">
            <?= e(implode(', ', array_map(static fn ($s) => Registry::SOURCES[$s] ?? $s, explode(',', (string) $job['sources'])))) ?> ·
            <?= $job['mode'] === 'overwrite' ? 'αντικατάσταση τιμών' : 'μόνο κενά πεδία' ?> ·
            πεδία: <?= e(implode(', ', array_map(static fn ($f) => Registry::FIELDS[$f] ?? $f, (array) json_decode((string) $job['fields'], true)))) ?>
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/registry/bulk') ?>"><?= icon('list', 16) ?> Όλες οι εργασίες</a>
        <?php if ($active): ?>
            <form method="post" action="<?= url("/crm/registry/jobs/{$jid}/cancel") ?>" data-confirm="Να σταματήσει η εργασία; Όσοι πελάτες ενημερώθηκαν ήδη, μένουν ενημερωμένοι.">
                <?= csrf_field() ?><button class="btn btn-ghost" type="submit"><?= icon('x', 16) ?> Ακύρωση</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card reg-job" data-registry-job="<?= $jid ?>" data-active="<?= $active ? '1' : '0' ?>" data-step-url="<?= url("/crm/registry/jobs/{$jid}/step") ?>">
    <div class="card-body stack">
        <div class="reg-job-head">
            <strong data-job-status><?= e($statusText[$job['status']] ?? $job['status']) ?></strong>
            <span class="tabular"><span data-job-processed><?= (int) $job['processed'] ?></span> / <?= (int) $job['total'] ?> πελάτες · <span data-job-pct><?= $pct ?></span>%</span>
        </div>
        <div class="reg-progress"><span data-job-bar style="width:<?= $pct ?>%"></span></div>
        <div class="reg-job-stats">
            <span class="reg-stat ok"><?= icon('check', 14) ?> <strong data-job-updated><?= (int) $job['updated'] ?></strong> ενημερώθηκαν</span>
            <span class="reg-stat"><?= icon('more', 14) ?> <strong data-job-unchanged><?= max(0, (int) $job['processed'] - (int) $job['updated'] - (int) $job['failed']) ?></strong> χωρίς αλλαγές</span>
            <span class="reg-stat bad"><?= icon('alert', 14) ?> <strong data-job-failed><?= (int) $job['failed'] ?></strong> σφάλματα</span>
        </div>
        <?php if ($active): ?>
            <p class="small muted" data-job-hint style="margin:0">Μην κλείσετε αυτή τη σελίδα όσο τρέχει η εργασία. Αν την κλείσετε, συνεχίζει από εκεί που σταμάτησε όταν την ξανανοίξετε.</p>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <div class="card-header"><h3><?= icon('list', 16) ?> Αποτελέσματα</h3><span class="count" data-job-count><?= count($items) ?></span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Πελάτης</th><th>ΑΦΜ</th><th>Αποτέλεσμα</th><th>Αλλαγές / μήνυμα</th></tr></thead>
            <tbody data-job-items>
            <?php foreach ($items as $it): [$l, $c] = $itemLabel[$it['status']] ?? [$it['status'], 'badge-muted']; $ch = (array) json_decode((string) $it['changes'], true); ?>
                <tr>
                    <td><a href="<?= url('/crm/companies/' . (int) $it['company_id']) ?>"><?= e($it['company_name']) ?></a></td>
                    <td class="mono small"><?= e($it['vat_number'] ?: '—') ?></td>
                    <td><span class="badge <?= e($c) ?>"><?= e($l) ?></span></td>
                    <td class="small">
                        <?php foreach ($ch as $f => $v): ?>
                            <div><strong><?= e(Registry::FIELDS[$f] ?? $f) ?>:</strong> <span class="muted"><?= e(Registry::show($f, $v['from'] ?? null)) ?></span> → <?= e(Registry::show($f, $v['to'] ?? null)) ?></div>
                        <?php endforeach; ?>
                        <?php if ($it['message']): ?><div class="<?= $it['status'] === 'failed' ? 'text-danger' : 'muted' ?>"><?= e($it['message']) ?></div><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$items): ?><div class="card-body small muted" data-job-empty>Δεν έχει γίνει ακόμα επεξεργασία πελατών.</div><?php endif; ?>
</div>
