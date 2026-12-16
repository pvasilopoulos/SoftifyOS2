<?php
/** @var array $rows, $photos; string $from, $to; int $user */
$total = count($rows);
$mins = static fn (array $r) => $r['check_out_at'] ? (int) round((strtotime($r['check_out_at']) - strtotime($r['check_in_at'])) / 60) : null;
$done = array_filter($rows, static fn ($r) => $r['status'] === 'done');
$avg = $done ? (int) round(array_sum(array_map($mins, $done)) / count($done)) : 0;
$far = count(array_filter($rows, static fn ($r) => $r['check_in_dist'] !== null && (int) $r['check_in_dist'] > 300));
$dur = static fn (?int $m) => $m === null ? '—' : ($m < 60 ? $m . '′' : intdiv($m, 60) . 'ω ' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) . '′');
?>
<div class="page-header">
    <div>
        <h1>Επισκέψεις</h1>
        <p class="subtitle">Check-in / check-out από την εφαρμογή επισκέψεων, με θέση, φωτογραφίες και υπογραφές.</p>
    </div>
    <div class="actions">
        <?php if (can('crm.visits')): ?><a class="btn btn-primary" href="<?= url('/field') ?>"><?= icon('map-pin', 16) ?> Άνοιγμα εφαρμογής</a><?php endif; ?>
    </div>
</div>

<form class="card vx-filters" method="get">
    <div class="card-body">
        <div class="field"><label for="vx-from">Από</label><input class="input" type="date" id="vx-from" name="from" value="<?= e($from) ?>"></div>
        <div class="field"><label for="vx-to">Έως</label><input class="input" type="date" id="vx-to" name="to" value="<?= e($to) ?>"></div>
        <div class="field"><label for="vx-user">Χρήστης</label>
            <select class="input" id="vx-user" name="user">
                <option value="">Όλοι</option>
                <?php foreach (tenant_members() as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $user === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-ghost" type="submit"><?= icon('filter', 15) ?> Εφαρμογή</button>
    </div>
</form>

<div class="vx-kpis">
    <div class="card"><span>Επισκέψεις</span><b><?= $total ?></b></div>
    <div class="card"><span>Ολοκληρωμένες</span><b><?= count($done) ?></b></div>
    <div class="card"><span>Μέση διάρκεια</span><b><?= e($dur($avg ?: null)) ?></b></div>
    <div class="card"><span>Check-in &gt; 300 μ. από το σημείο</span><b class="<?= $far ? 'vx-warn' : '' ?>"><?= $far ?></b></div>
</div>

<div class="card">
    <?php if (!$rows): ?>
        <div class="empty">Δεν υπάρχουν επισκέψεις σε αυτό το διάστημα.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table vx-table">
                <thead><tr><th>Ημερομηνία</th><th>Χρήστης</th><th>Πελάτης / σημείο</th><th>Διάρκεια</th><th>Θέση</th><th>Τεκμήρια</th><th>Σημειώσεις</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="nowrap"><b><?= e(date('d/m', strtotime($r['check_in_at']))) ?></b> <span class="muted"><?= e(date('H:i', strtotime($r['check_in_at']))) ?><?= $r['check_out_at'] ? '–' . e(date('H:i', strtotime($r['check_out_at']))) : '' ?></span>
                            <?php if ($r['status'] !== 'done'): ?><span class="badge badge-success">σε εξέλιξη</span><?php endif; ?></td>
                        <td><?= e($r['user_name']) ?></td>
                        <td>
                            <?php if ($r['company_id'] && can('crm.companies.view')): ?><a href="<?= url('/crm/companies/' . (int) $r['company_id']) ?>"><?= e((string) $r['company_name']) ?></a><?php else: ?><?= e((string) ($r['company_name'] ?? '—')) ?><?php endif; ?>
                            <?php if ($r['branch_name']): ?><div class="muted small"><?= e($r['branch_name']) ?><?= $r['branch_city'] ? ' · ' . e($r['branch_city']) : '' ?></div><?php endif; ?>
                            <?php if ($r['activity_subject']): ?><div class="small"><?= icon('check-square', 12) ?> <?= e($r['activity_subject']) ?></div><?php else: ?><div class="small muted">Εκτός προγράμματος</div><?php endif; ?>
                        </td>
                        <td class="nowrap"><?= e($dur($mins($r))) ?></td>
                        <td class="nowrap">
                            <?php if ($r['check_in_lat'] !== null): ?>
                                <a href="https://www.google.com/maps?q=<?= e($r['check_in_lat'] . ',' . $r['check_in_lng']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('map-pin', 13) ?> Χάρτης</a>
                                <?php if ($r['check_in_dist'] !== null): ?><div class="small <?= (int) $r['check_in_dist'] > 300 ? 'vx-warn' : 'muted' ?>"><?= (int) $r['check_in_dist'] < 1000 ? (int) $r['check_in_dist'] . ' μ.' : number_el($r['check_in_dist'] / 1000, 1) . ' χλμ.' ?> από το σημείο</div><?php endif; ?>
                                <?php if ($r['check_in_acc'] !== null): ?><div class="small muted">ακρίβεια ±<?= (int) $r['check_in_acc'] ?> μ.</div><?php endif; ?>
                            <?php else: ?><span class="muted small">χωρίς GPS</span><?php endif; ?>
                        </td>
                        <td>
                            <div class="vx-thumbs">
                                <?php foreach (array_slice($photos[(int) $r['id']] ?? [], 0, 4) as $ph): ?>
                                    <a href="<?= url('/field/photo/' . (int) $ph['id']) ?>" target="_blank" rel="noopener" data-no-tab><img src="<?= url('/field/photo/' . (int) $ph['id']) ?>" alt="Φωτογραφία" loading="lazy"></a>
                                <?php endforeach; ?>
                                <?php if ((int) $r['photos'] > 4): ?><span class="muted small">+<?= (int) $r['photos'] - 4 ?></span><?php endif; ?>
                            </div>
                            <?php if ($r['signature_path']): ?><a class="small" href="<?= url('/field/signature/' . (int) $r['id']) ?>" target="_blank" rel="noopener" data-no-tab><?= icon('edit', 12) ?> Υπογραφή<?= $r['signer_name'] ? ': ' . e($r['signer_name']) : '' ?></a><?php endif; ?>
                        </td>
                        <td class="vx-notes"><?= nl2br(e(mb_strimwidth((string) $r['notes'], 0, 220, '…'))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
