<?php
/**
 * Χρεώσιμος χρόνος που δεν έχει τιμολογηθεί, ανά πελάτη → πρόχειρο τιμολόγιο.
 * @var array $groups  @var array $f  @var ?array $company  @var bool $canInvoice  @var string $grouping
 */
use App\Tickets\Contracts;
use App\Tickets\Invoicing;

$tid = (int) App\Core\Tenant::id();
$active = $f['company_id'] || $f['from'] || $f['to'];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/contracts') ?>"><?= icon('back', 14) ?> Συμβόλαια</a>
        <h1>Χρόνος προς τιμολόγηση</h1>
        <p class="subtitle">Χρεώσιμος χρόνος από tickets που δεν έχει τιμολογηθεί · <?= e(mb_strtolower(Invoicing::GROUPING[$grouping] ?? '')) ?> (<a href="<?= url('/settings/tickets/billing') ?>">ρυθμίσεις</a>)</p>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/contracts/billing') ?>">
        <div class="tk-bill-company"><?= lookup_field('company_id', 'companies', $company['id'] ?? null, $company['name'] ?? null, ['placeholder' => 'Όλοι οι πελάτες…']) ?></div>
        <label class="small muted" for="bl-from">Από</label><input class="input" type="date" id="bl-from" name="from" value="<?= e((string) $f['from']) ?>">
        <label class="small muted" for="bl-to">Έως</label><input class="input" type="date" id="bl-to" name="to" value="<?= e((string) $f['to']) ?>">
        <button class="btn btn-ghost btn-sm"><?= icon('filter', 14) ?> Φίλτρο</button>
        <?php if ($active): ?><a class="btn btn-ghost btn-sm" href="<?= url('/contracts/billing') ?>"><?= icon('x', 14) ?> Καθαρισμός</a><?php endif; ?>
    </form>
    <?php if (!$groups): ?>
        <div class="empty"><?= icon('check', 32) ?><p>Δεν υπάρχει ατιμολόγητος χρεώσιμος χρόνος<?= $active ? ' με αυτά τα φίλτρα' : '' ?>.</p></div>
    <?php endif; ?>
</div>

<?php foreach ($groups as $cid => $g): ?>
    <form class="card tk-bill-group" method="post" action="<?= url('/contracts/billing') ?>" data-tk-bill>
        <?= csrf_field() ?>
        <input type="hidden" name="company_id" value="<?= (int) $cid ?>">
        <div class="card-header">
            <h3><a href="<?= url('/crm/companies/' . (int) $cid) ?>"><?= e($g['name']) ?></a></h3>
            <span class="muted small"><?= e(Contracts::hm($g['minutes'])) ?> · <b data-tk-bill-total><?= e(money($g['amount'])) ?></b> χωρίς ΦΠΑ</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th class="tk-check"><input type="checkbox" checked data-tk-bill-all aria-label="Επιλογή όλων"></th>
                    <th>Ημερομηνία</th><th>Ticket</th><th>Χρήστης</th><th class="text-right">Χρόνος</th><th class="text-right">Τιμή</th><th class="text-right">Ποσό</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($g['rows'] as $e): $amount = Invoicing::amount($e, $tid); ?>
                        <tr>
                            <td class="tk-check"><input type="checkbox" name="entries[]" value="<?= (int) $e['id'] ?>" checked data-amount="<?= e((string) $amount) ?>" aria-label="Επιλογή"></td>
                            <td class="small"><?= e(format_date($e['worked_on'], 'd/m/Y')) ?></td>
                            <td><a href="<?= url('/tickets/' . (int) $e['ticket_id']) ?>"><span class="tk-number"><?= e($e['number']) ?></span> <?= e($e['subject']) ?></a>
                                <?= $e['note'] ? '<div class="muted small">' . e($e['note']) . '</div>' : '' ?>
                                <?= $e['contract_name'] ? '<div class="muted small">υπέρβαση συμβολαίου «' . e($e['contract_name']) . '»</div>' : '' ?></td>
                            <td class="small"><?= e((string) ($e['user_name'] ?? '—')) ?></td>
                            <td class="text-right tabular"><?= e(Contracts::hm((int) $e['minutes'])) ?></td>
                            <td class="text-right tabular"><?= e(money($e['rate'])) ?></td>
                            <td class="text-right tabular"><?= e(money($amount)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canInvoice): ?>
            <div class="card-body tk-bill-actions">
                <button class="btn btn-primary btn-sm"><?= icon('receipt', 14) ?> Πρόχειρο τιμολόγιο για τα επιλεγμένα</button>
            </div>
        <?php else: ?>
            <div class="card-body muted small">Χρειάζεστε δικαίωμα δημιουργίας τιμολογίων για να τιμολογήσετε.</div>
        <?php endif; ?>
    </form>
<?php endforeach; ?>
