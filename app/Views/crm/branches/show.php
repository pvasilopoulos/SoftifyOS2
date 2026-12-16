<?php
$bid = (int) $b['id'];
$address = trim(implode(', ', array_filter([$b['address'], trim(($b['postal_code'] ?? '') . ' ' . ($b['city'] ?? '')), App\Crm\Lists::label($b['region_id'] ?? null) ?? $b['region'], $b['country']])));
$branchOps = ops_effective($b);
$hasBranchOps = (bool) array_filter($branchOps, static fn ($o) => $o['value'] !== null && $o['value'] !== '');
?>
<?= partial('crm/record_layouts/_boot', ['entity' => 'branch', 'row' => $b, 'cfValues' => $cfValues ?? []]) ?>
<div class="page-header">
    <div class="breadcrumbs">
        <a class="back-link" href="<?= url('/crm/companies') ?>"><?= icon('back', 14) ?> Πελάτες</a>
        <span class="muted">/</span>
        <a href="<?= url("/crm/companies/{$co['id']}#branches") ?>"><?= e($co['name']) ?></a>
    </div>
</div>

<div class="record-hero card">
    <div class="record-hero-main">
        <span class="company-avatar xl" style="--c:<?= e(avatar_color($co['name'])) ?>"><?= icon('building', 26) ?></span>
        <div>
            <h1>
                <?= e($b['name']) ?>
                <?= $b['is_headquarters'] ? '<span class="badge badge-warning">' . icon('star', 11) . ' Κεντρικό</span>' : '' ?>
                <?= $b['active'] ? '' : '<span class="badge badge-muted">Ανενεργό</span>' ?>
            </h1>
            <?php if (!empty($b['trade_name'])): ?><p class="trade-name">«<?= e($b['trade_name']) ?>»</p><?php endif; ?>
            <p class="muted">
                Υποκατάστημα του <a href="<?= url("/crm/companies/{$co['id']}") ?>"><strong><?= e($co['name']) ?></strong></a>
                <?= $b['code'] ? ' · <span class="mono">' . e($b['code']) . '</span>' : '' ?>
            </p>
            <div class="record-quick">
                <?php if ($address): ?><a class="btn btn-ghost btn-sm" href="https://www.google.com/maps/search/?api=1&query=<?= e(rawurlencode($address)) ?>" target="_blank" rel="noopener noreferrer"><?= icon('globe', 14) ?> <?= e($address) ?></a><?php endif; ?>
                <?php if ($b['phone']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($b['phone']) ?>"><?= icon('call', 14) ?> <?= e($b['phone']) ?></a><?php endif; ?>
                <?php if ($b['email']): ?><a class="btn btn-ghost btn-sm" href="mailto:<?= e($b['email']) ?>"><?= icon('mail', 14) ?> <?= e($b['email']) ?></a><?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($canEdit): ?>
        <div class="record-hero-actions">
            <button class="btn btn-primary btn-icon-only" data-modal-open="#space-new" title="Νέος χώρος" aria-label="Νέος χώρος"><?= icon('plus', 16) ?></button>
            <a class="btn btn-ghost" href="<?= url("/crm/branches/{$bid}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
            <form method="post" action="<?= url("/crm/branches/{$bid}/delete") ?>">
                <?= csrf_field() ?>
                <button class="btn-icon danger" title="Διαγραφή" data-confirm="Διαγραφή του υποκαταστήματος «<?= e($b['name']) ?>» μαζί με τους <?= count($spaces) ?> χώρους του;"><?= icon('trash', 16) ?></button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php
$floorBars = [];
foreach ($stats['byFloor'] as $f) {
    $floorBars[] = ['label' => $f['label'] === '—' ? 'Χωρίς όροφο' : $f['label'], 'value' => $f['area'], 'url' => null, 'sub' => $f['count'] . ' χώροι'];
}
$kpis = [
    [(string) $stats['spaces'], 'Χώροι', $stats['spaces'] ? $stats['active'] . ' ενεργοί' : null],
    [e(number_el($stats['area'])) . '<small> m²</small>', 'Συνολικό εμβαδόν', $stats['spaces'] ? 'μ.ό. ' . e(App\Crm\Sites::area($stats['area'] / $stats['spaces'])) . ' / χώρο' : null],
    [$stats['capacity'] ? (string) $stats['capacity'] : '—', 'Χωρητικότητα (άτομα)', $stats['density'] ? e(number_el($stats['density'], 1)) . ' m² / άτομο' : null],
    [(string) count($stats['byFloor']), 'Όροφοι / επίπεδα', count($stats['byType']) . ' τύποι χώρων'],
];
$floorArea = [];
foreach ($stats['byFloor'] as $f) {
    $floorArea[$f['label']] = (float) $f['area'];
}
$cols = $canEdit ? 7 : 6;
$fmtArea = static fn ($a) => $a !== null ? e(number_el($a, (float) $a == floor((float) $a) ? 0 : 2)) : '—';
?>
<div class="card site-card">
    <div class="card-header">
        <div>
            <h3><?= icon('bar-chart', 16) ?> Ανάλυση χώρων</h3>
            <p class="muted small">Χώροι, εμβαδόν, χωρητικότητα και τύποι</p>
        </div>
    </div>
    <div class="card-body">
        <?= partial('crm/branches/_analysis', ['stats' => $stats, 'kpis' => $kpis, 'bars' => count($floorBars) > 1 ? $floorBars : [], 'barsTitle' => 'Εμβαδόν ανά όροφο', 'charts' => false]) ?>
    </div>
</div>

<div class="grid grid-3-1 mt">
    <div class="stack" data-rl-zone="main" data-rl-zone-label="Κύρια στήλη">
    <div class="card" id="spaces">
        <div class="card-header">
            <h3><?= icon('layers', 16) ?> Χώροι <span class="count"><?= count($spaces) ?></span></h3>
            <div class="flex gap">
                <?php if ($spaces): ?><button type="button" class="btn btn-ghost btn-sm" data-space-expand-all aria-pressed="false"><?= icon('chevron', 14) ?> <span>Ανάπτυξη όλων</span></button><?php endif; ?>
                <?php if ($canEdit && $spaces): ?><button class="btn btn-ghost btn-sm" data-modal-open="#space-new"><?= icon('plus', 14) ?> Προσθήκη</button><?php endif; ?>
            </div>
        </div>
        <?php if ($spaces): ?>
            <div class="table-wrap">
                <table class="table space-table" <?= $canEdit ? 'data-space-sort="' . e(url("/crm/branches/{$bid}/spaces/order")) . '"' : '' ?>>
                    <thead><tr><?php if ($canEdit): ?><th style="width:28px"></th><?php endif; ?><th>Χώρος</th><th>Τύπος</th><th>Όροφος</th><th class="text-right">m²</th><th class="text-right">Άτομα</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($spaces as $s): ?>
                        <tr data-id="<?= (int) $s['id'] ?>" class="sp-row<?= $s['active'] ? '' : ' is-muted' ?>" <?= $canEdit ? 'draggable="true"' : '' ?>>
                            <?php if ($canEdit): ?><td class="drag-handle" title="Σύρετε για αλλαγή σειράς"><?= icon('drag', 14) ?></td><?php endif; ?>
                            <td class="sp-name">
                                <strong><?= e($s['name']) ?></strong><?= !empty($s['trade_name']) ? ' <span class="muted">«' . e($s['trade_name']) . '»</span>' : '' ?><?= $s['active'] ? '' : ' <span class="badge badge-muted">Ανενεργός</span>' ?>
                                <?php if ($s['code'] || $s['notes']): ?><div class="small muted"><?= $s['code'] ? '<span class="mono">' . e($s['code']) . '</span>' : '' ?><?= $s['code'] && $s['notes'] ? ' · ' : '' ?><?= e(mb_strimwidth((string) $s['notes'], 0, 90, '…')) ?></div><?php endif; ?>
                                <?php $spOps = ops_effective($s, $b); $chips = []; ?>
                                <?php foreach (['ongoing_status_id', 'season_months', 'drive_id', 'fee_schedule_id'] as $of): $o = $spOps[$of]; if ($o['value'] === null || $o['value'] === '') { continue; } ?>
                                    <?php $chips[] = $of === 'ongoing_status_id'
                                        ? App\Crm\Lists::badge($o['value'])
                                        : '<span class="ops-chip' . ($o['inherited'] ? ' is-inherited' : '') . '" title="' . e(ops_fields()[$of][0] . ($o['inherited'] ? ' (από υποκατάστημα)' : '')) . '">' . ($of === 'season_months' ? e(season_label($o['value'])) : e(App\Crm\Lists::label($o['value']) ?? '')) . '</span>'; ?>
                                <?php endforeach; ?>
                                <?php if ($chips): ?><div class="ops-chips"><?= implode('', $chips) ?></div><?php endif; ?>
                            </td>
                            <td class="sp-meta sp-type" data-label="Τύπος"><?= $s['type_id'] ? App\Crm\Lists::badge($s['type_id']) : '<span class="muted">—</span>' ?></td>
                            <td class="sp-meta" data-label="Όροφος" <?= $s['floor'] ? '' : 'data-empty' ?>><?= e($s['floor'] ?: '—') ?></td>
                            <td class="sp-meta text-right tabular" data-label="Εμβαδόν" <?= $s['area_m2'] !== null ? '' : 'data-empty' ?>><?= $fmtArea($s['area_m2']) ?><span class="show-mobile"> m²</span></td>
                            <td class="sp-meta text-right tabular" data-label="Άτομα" <?= $s['capacity'] !== null ? '' : 'data-empty' ?>><?= $s['capacity'] !== null ? (int) $s['capacity'] : '—' ?></td>
                            <td class="sp-actions text-right nowrap">
                                <button type="button" class="btn-icon sp-toggle" aria-expanded="false" aria-controls="sp-d-<?= (int) $s['id'] ?>" title="Λεπτομέρειες" aria-label="Λεπτομέρειες χώρου «<?= e($s['name']) ?>»"><?= icon('chevron', 16) ?></button>
                                <?php if ($canEdit): ?>
                                    <button class="btn-icon" title="Επεξεργασία" aria-label="Επεξεργασία" data-modal-open="#space-<?= (int) $s['id'] ?>"><?= icon('edit', 15) ?></button>
                                    <form method="post" action="<?= url("/crm/spaces/{$s['id']}/delete") ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <button class="btn-icon danger" title="Διαγραφή" aria-label="Διαγραφή" data-confirm="Διαγραφή του χώρου «<?= e($s['name']) ?>»;"><?= icon('trash', 15) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php
                        $a = $s['area_m2'] !== null ? (float) $s['area_m2'] : null;
                        $fk = trim((string) $s['floor']) ?: '—';
                        $shareBranch = $a !== null && $stats['area'] > 0 ? $a / $stats['area'] : null;
                        $shareFloor = $a !== null && ($floorArea[$fk] ?? 0) > 0 ? $a / $floorArea[$fk] : null;
                        $perPerson = $a !== null && (int) $s['capacity'] > 0 ? $a / (int) $s['capacity'] : null;
                        ?>
                        <tr class="sp-detail" id="sp-d-<?= (int) $s['id'] ?>" data-detail-for="<?= (int) $s['id'] ?>" hidden>
                            <td colspan="<?= $cols ?>">
                                <div class="sp-detail-body">
                                    <dl class="sp-facts">
                                        <div><dt>Τύπος</dt><dd><?= $s['type_id'] ? App\Crm\Lists::badge($s['type_id']) : '<span class="muted">—</span>' ?></dd></div>
                                        <div><dt>Όροφος</dt><dd><?= e($s['floor'] ?: '—') ?></dd></div>
                                        <div><dt>Εμβαδόν</dt><dd><?= $a !== null ? e(App\Crm\Sites::area($a)) : '—' ?></dd></div>
                                        <div><dt>Χωρητικότητα</dt><dd><?= $s['capacity'] !== null ? (int) $s['capacity'] . ' άτομα' : '—' ?></dd></div>
                                        <div><dt>Εμβαδόν / άτομο</dt><dd><?= $perPerson !== null ? e(number_el($perPerson, 1)) . ' m²' : '—' ?></dd></div>
                                        <div><dt>Κωδικός</dt><dd><?= $s['code'] ? '<span class="mono">' . e($s['code']) . '</span>' : '—' ?></dd></div>
                                        <div><dt>Κατάσταση</dt><dd><?= $s['active'] ? '<span class="branch-status on">Ενεργός</span>' : '<span class="branch-status off">Ανενεργός</span>' ?></dd></div>
                                        <?php foreach (ops_effective($s, $b) as $of => $o): ?>
                                            <div class="ops-kv"><dt><?= e(ops_fields()[$of][0]) ?></dt><dd><?= ops_display($of, $o['value']) ?><?= $o['inherited'] ? '<span class="inherited">από υποκατάστημα</span>' : '' ?></dd></div>
                                        <?php endforeach; ?>
                                        <div><dt>Τελ. ενημέρωση</dt><dd><?= e(format_date($s['updated_at'] ?? $s['created_at'])) ?></dd></div>
                                    </dl>
                                    <div class="sp-shares">
                                        <div class="sp-share">
                                            <div><span>Μερίδιο εμβαδού υποκαταστήματος</span><b><?= $shareBranch !== null ? e(number_el($shareBranch * 100, 1)) . '%' : '—' ?></b></div>
                                            <span class="sp-meter"><i style="width:<?= $shareBranch !== null ? round($shareBranch * 100, 2) : 0 ?>%"></i></span>
                                        </div>
                                        <div class="sp-share">
                                            <div><span>Μερίδιο εμβαδού ορόφου «<?= e($fk === '—' ? 'Χωρίς όροφο' : $fk) ?>»</span><b><?= $shareFloor !== null ? e(number_el($shareFloor * 100, 1)) . '%' : '—' ?></b></div>
                                            <span class="sp-meter"><i style="width:<?= $shareFloor !== null ? round($shareFloor * 100, 2) : 0 ?>%"></i></span>
                                        </div>
                                    </div>
                                    <div class="sp-notes">
                                        <?php if ($cfSpaceFields): ?>
                                            <dl class="kv sp-cf">
                                                <?php foreach ($cfSpaceFields as $cf): ?><dt><?= e($cf['label']) ?></dt><dd><?= App\Crm\CustomFields::display($cf, $cfSpaces[(int) $s['id']][$cf['field_key']] ?? null) ?></dd><?php endforeach; ?>
                                            </dl>
                                        <?php endif; ?>
                                        <span>Σημειώσεις</span>
                                        <?= $s['notes'] ? '<p>' . nl2br(e($s['notes'])) . '</p>' : '<p class="muted">Χωρίς σημειώσεις</p>' ?>
                                        <?php if ($canEdit): ?><button type="button" class="btn btn-ghost btn-sm" data-modal-open="#space-<?= (int) $s['id'] ?>"><?= icon('edit', 14) ?> Επεξεργασία χώρου</button><?php endif; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot class="hide-mobile"><tr><?php if ($canEdit): ?><td></td><?php endif; ?><td colspan="3"><strong>Σύνολο</strong></td><td class="text-right tabular"><strong><?= e(number_el($stats['area'])) ?></strong></td><td class="text-right tabular"><strong><?= $stats['capacity'] ?: '—' ?></strong></td><td></td></tr></tfoot>
                </table>
            </div>
        <?php else: ?>
            <div class="empty">
                <?= icon('layers', 32) ?>
                <h3>Δεν υπάρχουν χώροι</h3>
                <p class="muted">Καταγράψτε γραφεία, αίθουσες, αποθήκες και άλλους χώρους του υποκαταστήματος.</p>
                <?php if ($canEdit): ?><button class="btn btn-primary" data-modal-open="#space-new"><?= icon('plus', 16) ?> Νέος χώρος</button><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (can('files.view')): ?>
        <div class="card fb-card" id="files">
            <div class="card-header"><h3><?= icon('paperclip', 16) ?> Αρχεία</h3></div>
            <?= partial('files/_browser', ['type' => 'branch', 'id' => $bid]) ?>
        </div>
    <?php endif; ?>
    </div>

    <div class="stack" data-rl-zone="side" data-rl-zone-label="Πλαϊνή στήλη">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <dl class="kv card-body">
                <dt>Πελάτης</dt><dd><a href="<?= url("/crm/companies/{$co['id']}") ?>"><?= e($co['name']) ?></a></dd>
                <dt>Κωδικός</dt><dd><?= e($b['code'] ?: '—') ?></dd>
                <dt>Διεύθυνση</dt><dd><?= e($address ?: '—') ?></dd>
                <dt>Ωράριο</dt><dd><?= e($b['opening_hours'] ?: '—') ?></dd>
                <?php foreach (App\Crm\CustomFields::fields('branch') as $cf): ?>
                    <dt><?= e($cf['label']) ?></dt><dd><?= App\Crm\CustomFields::display($cf, $cfBranch[$cf['field_key']] ?? null) ?></dd>
                <?php endforeach; ?>
                <dt>Υπεύθυνος</dt>
                <dd>
                    <?php if ($contact): ?>
                        <a href="<?= url("/crm/contacts/{$contact['id']}") ?>"><?= e($contact['first_name'] . ' ' . $contact['last_name']) ?></a>
                        <div class="small muted"><?= e(implode(' · ', array_filter([$contact['job_title'], $contact['mobile'] ?: $contact['phone'], $contact['email']]))) ?></div>
                    <?php else: ?>—<?php endif; ?>
                </dd>
                <dt>Δημιουργήθηκε</dt><dd><?= e(format_date($b['created_at'], 'd/m/Y')) ?></dd>
            </dl>
            <?php if ($b['notes']): ?><div class="card-body small" style="white-space:pre-line;border-top:1px solid var(--border)"><?= e($b['notes']) ?></div><?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header"><h3><?= icon('calendar', 16) ?> Λειτουργία &amp; σύμβαση</h3><?php if ($canEdit): ?><a class="btn btn-ghost btn-sm" href="<?= url("/crm/branches/{$bid}/edit") ?>"><?= icon('edit', 14) ?> Αλλαγή</a><?php endif; ?></div>
            <?php if ($hasBranchOps): ?>
                <dl class="kv card-body ops-kv">
                    <?php foreach ($branchOps as $of => $o): ?><dt><?= e(ops_fields()[$of][0]) ?></dt><dd><?= ops_display($of, $o['value']) ?></dd><?php endforeach; ?>
                </dl>
            <?php else: ?>
                <div class="card-body small muted">Δεν έχουν οριστεί εποχικότητα, αμοιβολόγιο, έτη, status ή εξόρμηση. Οι χώροι παίρνουν αυτές τις τιμές από το υποκατάστημα, εκτός αν οριστούν ξεχωριστά.</div>
            <?php endif; ?>
        </div>

        <?php if (count($siblings) > 1): ?>
            <div class="card">
                <div class="card-header"><h3>Άλλα υποκαταστήματα</h3></div>
                <ul class="branch-mini card-body">
                    <?php foreach ($siblings as $sib): ?>
                        <li class="<?= (int) $sib['id'] === $bid ? 'is-current' : '' ?>">
                            <a href="<?= url("/crm/branches/{$sib['id']}") ?>"><?= icon('building', 13) ?> <?= e($sib['name']) ?></a>
                            <?= $sib['is_headquarters'] ? '<span class="badge badge-warning">Κεντρικό</span>' : '' ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canEdit): ?>
    <?= partial('crm/branches/_space_modal', ['modalId' => 'space-new', 'action' => url("/crm/branches/{$bid}/spaces"), 'space' => null, 'branch' => $b]) ?>
    <?php foreach ($spaces as $s): ?>
        <?= partial('crm/branches/_space_modal', ['modalId' => 'space-' . (int) $s['id'], 'action' => url("/crm/spaces/{$s['id']}"), 'space' => $s, 'branch' => $b, 'cfValues' => $cfSpaces[(int) $s['id']] ?? []]) ?>
    <?php endforeach; ?>
<?php endif; ?>
