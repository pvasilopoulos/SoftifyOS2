<?php
/**
 * Λίστα συμβολαίων υποστήριξης με την κατανάλωση της τράπεζας ωρών.
 * @var array $rows  @var array $f  @var ?array $company
 */
use App\Tickets\Contracts;

$active = $f['q'] !== '' || $f['status'] !== '' || $f['company_id'];
?>
<div class="page-header">
    <div>
        <h1>Συμβόλαια</h1>
        <p class="subtitle">Συμβόλαια υποστήριξης, τράπεζες ωρών και τιμές<?= $company ? ' · <strong>' . e($company['name']) . '</strong>' : '' ?></p>
    </div>
    <div class="actions">
        <?php if (can('tickets.billing')): ?><a class="btn btn-ghost" href="<?= url('/contracts/billing') ?>"><?= icon('receipt', 16) ?> Χρόνος προς τιμολόγηση</a><?php endif; ?>
        <?php if (can('tickets.contracts')): ?><a class="btn btn-primary" href="<?= url('/contracts/create' . ($company ? '?company_id=' . (int) $company['id'] : '')) ?>"><?= icon('plus', 16) ?> Νέο συμβόλαιο</a><?php endif; ?>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/contracts') ?>">
        <div class="search-box"><?= icon('search', 16) ?><input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Συμβόλαιο ή πελάτης…" data-autosubmit-delay></div>
        <select class="input" name="status" data-autosubmit aria-label="Κατάσταση">
            <option value="">Κάθε κατάσταση</option>
            <?php foreach (Contracts::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <?php if ($f['company_id']): ?><input type="hidden" name="company_id" value="<?= (int) $f['company_id'] ?>"><?php endif; ?>
        <?php if ($active): ?><a class="btn btn-ghost btn-sm" href="<?= url('/contracts') ?>"><?= icon('x', 14) ?> Καθαρισμός</a><?php endif; ?>
    </form>
    <?php if ($rows): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Συμβόλαιο</th><th>Πελάτης</th><th>Ισχύς</th><th>Τράπεζα ωρών</th><th class="text-right">Tickets</th><th>Κατάσταση</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $r): $u = $r['usage']; ?>
                        <tr>
                            <td><a href="<?= url('/contracts/' . (int) $r['id']) ?>"><b><?= e($r['name']) ?></b></a></td>
                            <td><?= $r['company_name'] ? '<a href="' . url('/crm/companies/' . (int) $r['company_id']) . '">' . e($r['company_name']) . '</a>' : '—' ?></td>
                            <td class="small"><?= $r['starts_on'] ? e(format_date($r['starts_on'], 'd/m/Y')) : '…' ?> – <?= $r['ends_on'] ? e(format_date($r['ends_on'], 'd/m/Y')) : 'αόριστη' ?></td>
                            <td class="tk-ct-usage-cell">
                                <?php if ($u['included']): ?>
                                    <?= partial('tickets/contracts/_usage', ['u' => $u, 'c' => $r, 'compact' => true]) ?>
                                <?php else: ?>
                                    <span class="muted small">Χωρίς τράπεζα · <?= e(money(Contracts::rate($r, (int) $r['tenant_id']))) ?>/ώρα</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right tabular"><?= (int) $r['tickets'] ?></td>
                            <td><span class="tk-ct-status is-<?= e(Contracts::isActive($r) ? 'active' : $r['status']) ?>"><?= e(Contracts::isActive($r) ? 'Ενεργό' : ($r['status'] === 'active' ? 'Εκτός ισχύος' : Contracts::STATUSES[$r['status']] ?? $r['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty">
            <?= icon('file', 32) ?>
            <p><?= $active ? 'Κανένα συμβόλαιο με αυτά τα φίλτρα.' : 'Δεν υπάρχουν ακόμη συμβόλαια. Ένα συμβόλαιο ορίζει τράπεζα ωρών, τιμές και SLA για έναν πελάτη.' ?></p>
        </div>
    <?php endif; ?>
</div>
