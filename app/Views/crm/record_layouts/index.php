<?php
/**
 * Διαχείριση διατάξεων σελίδας εγγραφής (όλες του οργανισμού, ανά τύπο εγγραφής).
 *
 * @var string $entity
 * @var array  $layouts
 */
use App\Crm\FieldCatalog;
use App\Crm\RecordLayouts;

$byScope = ['tenant' => [], 'role' => [], 'user' => []];
foreach ($layouts as $l) {
    $byScope[$l['scope']][] = $l;
}
$titles = ['tenant' => ['Οργανισμού', 'Τις βλέπουν όλοι στον οργανισμό'], 'role' => ['Ρόλων', 'Τις βλέπουν όσοι έχουν τον ρόλο'], 'user' => ['Προσωπικές', 'Διατάξεις που έφτιαξαν οι χρήστες για τον εαυτό τους']];
$entityIcons = ['company' => 'building', 'branch' => 'map-pin', 'contact' => 'user', 'deal' => 'target', 'quote' => 'file', 'invoice' => 'receipt'];
$ruleText = static function (array $rules): string {
    $parts = [];
    foreach ($rules['conditions'] ?? [] as $c) {
        $f = FieldCatalog::get($c['field']);
        $parts[] = ($f['label'] ?? $c['field']) . ' ' . (RecordLayouts::OPS[$c['op']] ?? $c['op']) . (in_array($c['op'], ['empty', 'filled'], true) ? '' : ' «' . $c['value'] . '»');
    }
    return implode(($rules['match'] ?? 'any') === 'all' ? ' και ' : ' ή ', $parts);
};
?>
<div class="page-header">
    <div>
        <h1>Διατάξεις σελίδας</h1>
        <p class="subtitle">Πώς φαίνεται η σελίδα κάθε εγγραφής: καρτέλες, ενότητες, πεδία — ανά οργανισμό, ρόλο και χρήστη</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/saved-views') ?>"><?= icon('layers', 16) ?> Προβολές λίστας</a>
    </div>
</div>

<div class="lv-layout">
    <aside class="lv-side">
        <div class="card">
            <div class="card-header"><h3>Τύπος εγγραφής</h3></div>
            <nav class="lv-entities">
                <?php foreach (RecordLayouts::ENTITIES as $ek => $en): ?>
                    <a class="<?= $ek === $entity ? 'active' : '' ?>" href="<?= url('/crm/record-layouts', ['entity' => $ek]) ?>"><?= icon($entityIcons[$ek] ?? 'file', 16) ?> <?= e($en[0]) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="card">
            <div class="card-body small muted sv-admin-help">
                <p><strong>Πώς φτιάχνεται μια διάταξη:</strong> ανοίξτε μια εγγραφή, πατήστε το κουμπί διάταξης δίπλα στις ενέργειες και «Προσαρμογή διάταξης». Σύρετε ενότητες και καρτέλες, προσθέστε πεδία ή σημειώσεις και αποθηκεύστε.</p>
                <p><strong>Σειρά επιλογής:</strong> κλειδωμένη προεπιλογή → επιλογή του χρήστη → κανόνες → προεπιλογή (χρήστη → ρόλου → οργανισμού) → βασική.</p>
                <p><strong>Κανόνες:</strong> η διάταξη ανοίγει αυτόματα για εγγραφές που ταιριάζουν (π.χ. κλάδος, πόλη, υπεύθυνος).</p>
            </div>
        </div>
    </aside>

    <div class="stack" data-rl-admin data-base="<?= e(url('/crm/record-layouts/' . $entity)) ?>">
        <?php foreach ($byScope as $sk => $list): ?>
            <div class="card">
                <div class="card-header"><h3><?= e($titles[$sk][0]) ?> <span class="count"><?= count($list) ?></span></h3><span class="muted small"><?= e($titles[$sk][1]) ?></span></div>
                <?php if (!$list): ?>
                    <div class="card-body muted small">Καμία διάταξη.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Διάταξη</th><th><?= $sk === 'user' ? 'Χρήστης' : ($sk === 'role' ? 'Ρόλος' : 'Ορατότητα') ?></th><th>Ιδιότητες</th><th>Τελευταία αλλαγή</th><th class="text-right">Ενέργειες</th></tr></thead>
                            <tbody>
                            <?php foreach ($list as $l): $c = $l['config']; ?>
                                <tr>
                                    <td>
                                        <div class="sv-admin-name">
                                            <span class="sv-ico" style="--c:#6366f1"><?= icon('layout', 14) ?></span>
                                            <div><strong><?= e($l['name']) ?></strong>
                                                <small class="muted"><?= count(array_filter($c['tabs'] ?? [], static fn ($t) => !empty($t['custom']))) ?> δικές καρτέλες · <?= count(array_filter($c['cards'] ?? [], static fn ($x) => !empty($x['type']))) ?> δικές ενότητες · <?= count(array_filter($c['cards'] ?? [], static fn ($x) => !empty($x['hidden']))) ?> κρυφές<?= $l['description'] ? ' · ' . e($l['description']) : '' ?></small></div>
                                        </div>
                                    </td>
                                    <td><?= $sk === 'user' ? e($l['owner_name'] ?? '—') : ($sk === 'role' ? e($l['role_label'] ?? '—') : 'Όλοι') ?></td>
                                    <td>
                                        <?php if ($l['is_default']): ?><span class="badge badge-primary"><?= icon('star', 11) ?> Προεπιλογή</span><?php endif; ?>
                                        <?php if ($l['locked']): ?><span class="badge"><?= icon('lock', 11) ?> Κλειδωμένη</span><?php endif; ?>
                                        <?php if ($l['rules']): ?><span class="badge" title="<?= e($ruleText($l['rules'])) ?>"><?= icon('zap', 11) ?> <?= e(mb_strimwidth($ruleText($l['rules']), 0, 48, '…')) ?></span><?php endif; ?>
                                    </td>
                                    <td class="small muted"><?= e(date('d/m/Y H:i', strtotime((string) ($l['updated_at'] ?? $l['created_at'])))) ?><?= $l['updated_by_name'] ? ' · ' . e($l['updated_by_name']) : '' ?></td>
                                    <td class="text-right nowrap">
                                        <?php if ($sk !== 'user'): ?>
                                            <button type="button" class="btn btn-ghost btn-sm btn-icon" data-rl-admin-default="<?= $l['id'] ?>" title="<?= $l['is_default'] ? 'Κατάργηση προεπιλογής' : 'Ορισμός ως προεπιλογή' ?>"><?= icon('star', 14) ?></button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-ghost btn-sm btn-icon" data-rl-admin-delete="<?= $l['id'] ?>" data-name="<?= e($l['name']) ?>" title="Διαγραφή"><?= icon('trash', 14) ?></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
