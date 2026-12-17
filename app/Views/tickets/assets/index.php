<?php
/**
 * Λίστα εξοπλισμού πελατών.
 * @var array $rows  @var array $f  @var array $kinds  @var ?array $company
 */
use App\Tickets\Assets;

$tid = (int) App\Core\Tenant::id();
$active = $f['q'] !== '' || $f['kind'] !== '' || $f['status'] !== '' || $f['warranty'] !== '' || $f['company_id'];
?>
<div class="page-header">
    <div>
        <h1>Εξοπλισμός</h1>
        <p class="subtitle">Συσκευές, άδειες και υπηρεσίες πελατών με το ιστορικό tickets τους<?= $company ? ' · <strong>' . e($company['name']) . '</strong>' : '' ?></p>
    </div>
    <?php if (can('tickets.assets')): ?>
        <div class="actions"><a class="btn btn-primary" href="<?= url('/equipment/create' . ($company ? '?company_id=' . (int) $company['id'] : '')) ?>"><?= icon('plus', 16) ?> Νέος εξοπλισμός</a></div>
    <?php endif; ?>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= url('/equipment') ?>">
        <div class="search-box"><?= icon('search', 16) ?><input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Όνομα, σειριακός, κωδικός, μοντέλο, πελάτης…" data-autosubmit-delay></div>
        <select class="input" name="kind" data-autosubmit aria-label="Είδος">
            <option value="">Κάθε είδος</option>
            <?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <select class="input" name="status" data-autosubmit aria-label="Κατάσταση">
            <option value="">Κάθε κατάσταση</option>
            <?php foreach (Assets::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <select class="input" name="warranty" data-autosubmit aria-label="Εγγύηση">
            <option value="">Κάθε εγγύηση</option>
            <option value="soon" <?= $f['warranty'] === 'soon' ? 'selected' : '' ?>>Λήγει σύντομα</option>
            <option value="expired" <?= $f['warranty'] === 'expired' ? 'selected' : '' ?>>Έληξε</option>
        </select>
        <?php if ($f['company_id']): ?><input type="hidden" name="company_id" value="<?= (int) $f['company_id'] ?>"><?php endif; ?>
        <?php if ($active): ?><a class="btn btn-ghost btn-sm" href="<?= url('/equipment') ?>"><?= icon('x', 14) ?> Καθαρισμός</a><?php endif; ?>
    </form>
    <?php if ($rows): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Εξοπλισμός</th><th>Είδος</th><th>Πελάτης</th><th>Σειριακός / κωδικός</th><th>Εγγύηση</th><th class="text-right">Tickets</th><th>Κατάσταση</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $a): $w = Assets::warranty($a, $tid); ?>
                        <tr>
                            <td><a href="<?= url('/equipment/' . (int) $a['id']) ?>"><b><?= e($a['name']) ?></b></a><?php if ($a['vendor'] || $a['model']): ?><div class="muted small"><?= e(trim($a['vendor'] . ' ' . $a['model'])) ?></div><?php endif; ?></td>
                            <td class="small"><?= e(Assets::kindLabel($a['kind'], $tid)) ?></td>
                            <td><?= $a['company_name'] ? '<a href="' . url('/crm/companies/' . (int) $a['company_id']) . '">' . e($a['company_name']) . '</a>' : '<span class="muted">—</span>' ?></td>
                            <td class="small"><?= e(implode(' · ', array_filter([$a['serial'], $a['asset_tag']])) ?: '—') ?></td>
                            <td class="small"><?php if ($w): ?><span class="tk-wr is-<?= e($w[0]) ?>" title="<?= e($w[1]) ?>"><?= e(format_date($a['warranty_until'], 'd/m/Y')) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                            <td class="text-right tabular"><?= (int) $a['tickets'] ?><?= (int) $a['open_tickets'] ? ' <span class="tk-pill is-warn" title="Ανοιχτά">' . (int) $a['open_tickets'] . '</span>' : '' ?></td>
                            <td class="small"><?= e(Assets::STATUSES[$a['status']] ?? $a['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty"><?= icon('package', 32) ?><p><?= $active ? 'Κανένας εξοπλισμός με αυτά τα φίλτρα.' : 'Δεν έχει καταχωριστεί εξοπλισμός. Καταχωρίστε συσκευές και άδειες πελατών για να τις συνδέετε με tickets.' ?></p></div>
    <?php endif; ?>
</div>
