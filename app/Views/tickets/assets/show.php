<?php
/**
 * Εξοπλισμός: στοιχεία, εγγύηση, ιστορικό tickets.
 * @var array $a  @var array $tickets
 */
use App\Tickets\Assets;
use App\Tickets\Contracts;
use App\Tickets\Lists;

$tid = (int) $a['tenant_id'];
$w = Assets::warranty($a, $tid);
$facts = [
    'Είδος' => Assets::kindLabel($a['kind'], $tid),
    'Κατασκευαστής / μοντέλο' => trim($a['vendor'] . ' ' . $a['model']),
    'Σειριακός αριθμός' => $a['serial'],
    'Κωδικός' => $a['asset_tag'],
    'Θέση' => $a['location'],
    'Θέσεις άδειας' => $a['license_seats'] !== null ? (string) $a['license_seats'] : '',
    'Αγορά' => $a['purchased_on'] ? format_date($a['purchased_on'], 'd/m/Y') : '',
    'Κατάσταση' => Assets::STATUSES[$a['status']] ?? $a['status'],
];
$time = array_sum(array_column($tickets, 'time_spent_min'));
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/equipment') ?>"><?= icon('back', 14) ?> Εξοπλισμός</a>
        <h1><?= e($a['name']) ?></h1>
        <p class="subtitle">
            <?= $a['company_name'] ? '<a href="' . url('/crm/companies/' . (int) $a['company_id']) . '">' . e($a['company_name']) . '</a>' : 'Χωρίς πελάτη' ?>
            <?= $a['contact_name'] ? ' · ' . e($a['contact_name']) : '' ?>
            <?php if ($w): ?> · <span class="tk-wr is-<?= e($w[0]) ?>"><?= e($w[1]) ?> (<?= e(format_date($a['warranty_until'], 'd/m/Y')) ?>)</span><?php endif; ?>
        </p>
    </div>
    <div class="actions">
        <?php if (can('tickets.create')): ?><a class="btn btn-ghost" href="<?= url('/tickets/create?asset_id=' . (int) $a['id'] . ($a['company_id'] ? '&company_id=' . (int) $a['company_id'] : '')) ?>"><?= icon('plus', 16) ?> Νέο ticket</a><?php endif; ?>
        <?php if (can('tickets.assets')): ?>
            <a class="btn btn-ghost" href="<?= url('/equipment/' . (int) $a['id'] . '/edit') ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
            <form method="post" action="<?= url('/equipment/' . (int) $a['id'] . '/delete') ?>" data-confirm="Να διαγραφεί ο εξοπλισμός «<?= e($a['name']) ?>»; Τα tickets του κρατούν το ιστορικό τους.">
                <?= csrf_field() ?><button class="btn btn-ghost danger"><?= icon('trash', 16) ?> Διαγραφή</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-3-1">
    <section class="card">
        <div class="card-header"><h3><?= icon('inbox', 16) ?> Ιστορικό tickets</h3><span class="muted small"><?= count($tickets) ?> tickets · <?= e(Contracts::hm((int) $time)) ?> εργασία</span></div>
        <?php if ($tickets): ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Ticket</th><th>Άνοιξε</th><th class="text-right">Χρόνος</th><th>Κατάσταση</th></tr></thead>
                    <tbody>
                        <?php foreach ($tickets as $t): ?>
                            <tr>
                                <td><a href="<?= url('/tickets/' . (int) $t['id']) ?>"><span class="tk-number"><?= e($t['number']) ?></span> <?= e($t['subject']) ?></a></td>
                                <td class="small"><?= e(format_date($t['created_at'], 'd/m/Y')) ?></td>
                                <td class="text-right tabular"><?= (int) $t['time_spent_min'] ? e(Contracts::hm((int) $t['time_spent_min'])) : '—' ?></td>
                                <td><?= Lists::badge('statuses', $t['status_id']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="card-body muted">Δεν έχουν ανοίξει tickets για αυτόν τον εξοπλισμό.</div>
        <?php endif; ?>
    </section>
    <aside class="stack">
        <section class="card">
            <div class="card-body tk-ct-facts small">
                <?php foreach ($facts as $l => $val): if ((string) $val === '') continue; ?>
                    <div><span class="muted"><?= e($l) ?></span> <b><?= e((string) $val) ?></b></div>
                <?php endforeach; ?>
                <?php if ($a['contract_id']): ?><div><span class="muted">Συμβόλαιο</span> <b><?= can('tickets.contracts') ? '<a href="' . url('/contracts/' . (int) $a['contract_id']) . '">' . e((string) $a['contract_name']) . '</a>' : e((string) $a['contract_name']) ?></b></div><?php endif; ?>
            </div>
        </section>
        <?php if ($a['notes']): ?>
            <section class="card"><div class="card-body"><h4><?= icon('message', 14) ?> Σημειώσεις</h4><p class="small"><?= nl2br(e($a['notes'])) ?></p></div></section>
        <?php endif; ?>
    </aside>
</div>
