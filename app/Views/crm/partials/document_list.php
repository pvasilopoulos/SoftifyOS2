<?php
/** @var array $documents  rows: id, type, number, status, total, currency, issue_date */
?>
<div class="card">
    <div class="card-header"><h3>Προσφορές & τιμολόγια</h3></div>
    <?php if ($documents): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Αριθμός</th><th>Τύπος</th><th>Κατάσταση</th><th>Ημ/νία</th><th class="text-right">Σύνολο</th></tr></thead>
                <tbody>
                <?php foreach ($documents as $d): ?>
                    <tr>
                        <td><a href="<?= url("/crm/{$d['type']}s/{$d['id']}") ?>"><strong class="mono"><?= e($d['number']) ?></strong></a></td>
                        <td><?= $d['type'] === 'quote' ? icon('file', 14) . ' Προσφορά' : icon('receipt', 14) . ' Τιμολόγιο' ?></td>
                        <td><?= document_status_badge($d['type'], $d['status']) ?></td>
                        <td class="muted"><?= e(format_date($d['issue_date'], 'd/m/Y')) ?></td>
                        <td class="text-right nowrap"><strong><?= e(money($d['total'], $d['currency'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty small"><?= icon('file', 24) ?><p class="muted">Δεν υπάρχουν έγγραφα.</p></div>
    <?php endif; ?>
</div>
