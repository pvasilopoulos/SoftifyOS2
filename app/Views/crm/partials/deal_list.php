<?php
/** @var array $deals  rows με stage_name, stage_color, owner_name  @var array $createParams */
?>
<div class="card">
    <div class="card-header">
        <h3>Ευκαιρίες</h3>
        <?php if (can('crm.deals.create')): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/deals/create', $createParams ?? []) ?>"><?= icon('plus', 14) ?> Νέα</a>
        <?php endif; ?>
    </div>
    <?php if ($deals): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Ευκαιρία</th><th>Στάδιο</th><th class="text-right">Ποσό</th><th class="hide-mobile">Κλείσιμο</th><th class="hide-mobile">Υπεύθυνος</th></tr></thead>
                <tbody>
                <?php foreach ($deals as $d): ?>
                    <tr>
                        <td><a href="<?= url("/crm/deals/{$d['id']}") ?>"><strong><?= e($d['title']) ?></strong></a></td>
                        <td>
                            <?php if ($d['status'] === 'won'): ?><span class="badge badge-success"><?= icon('check', 11) ?> Κερδισμένη</span>
                            <?php elseif ($d['status'] === 'lost'): ?><span class="badge badge-danger">Χαμένη</span>
                            <?php else: ?><?= color_badge($d['stage_name'], $d['stage_color']) ?><?php endif; ?>
                        </td>
                        <td class="text-right nowrap"><strong><?= e(money($d['amount'], $d['currency'])) ?></strong></td>
                        <td class="hide-mobile muted"><?= e(format_date($d['expected_close'], 'd/m/Y')) ?></td>
                        <td class="hide-mobile"><?= owner_chip($d) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty small"><?= icon('target', 24) ?><p class="muted">Δεν υπάρχουν ευκαιρίες.</p></div>
    <?php endif; ?>
</div>
