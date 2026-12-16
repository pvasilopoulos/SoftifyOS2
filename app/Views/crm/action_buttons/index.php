<?php
/**
 * Ρυθμίσεις → Κουμπιά ενεργειών (λίστα).
 *
 * @var string $entity
 * @var array  $buttons
 * @var array  $counts
 * @var array  $roles
 */
use App\Crm\ActionButtons;
use App\Crm\RecordLayouts;

$entityIcons = ['company' => 'building', 'branch' => 'map-pin', 'contact' => 'user', 'deal' => 'target', 'quote' => 'file', 'invoice' => 'receipt'];
$byEntity = [];
foreach ($buttons as $b) {
    $byEntity[$b['entity']][] = $b;
}
$order = $entity ? [$entity] : array_keys(RecordLayouts::ENTITIES);
?>
<div class="page-header">
    <div>
        <h1>Κουμπιά ενεργειών</h1>
        <p class="subtitle">Δικά σας κουμπιά στη σελίδα κάθε εγγραφής: άνοιγμα συνδέσμων, νέες εργασίες, αλλαγή πεδίων, webhooks, αυτοματισμοί, ενέργειες PHP</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/record-layouts', $entity ? ['entity' => $entity] : []) ?>"><?= icon('layout', 16) ?> Διατάξεις σελίδας</a>
        <a class="btn btn-primary" href="<?= url('/crm/action-buttons/create', ['entity' => $entity ?: 'company']) ?>"><?= icon('plus', 16) ?> Νέο κουμπί</a>
    </div>
</div>

<div class="lv-layout">
    <aside class="lv-side">
        <div class="card">
            <div class="card-header"><h3>Τύπος εγγραφής</h3></div>
            <nav class="lv-entities">
                <a class="<?= $entity === '' ? 'active' : '' ?>" href="<?= url('/crm/action-buttons') ?>"><?= icon('grid', 16) ?> Όλα <span class="count"><?= array_sum($counts) ?></span></a>
                <?php foreach (RecordLayouts::ENTITIES as $ek => $en): ?>
                    <a class="<?= $ek === $entity ? 'active' : '' ?>" href="<?= url('/crm/action-buttons', ['entity' => $ek]) ?>"><?= icon($entityIcons[$ek] ?? 'file', 16) ?> <?= e($en[0]) ?><?php if (!empty($counts[$ek])): ?> <span class="count"><?= (int) $counts[$ek] ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="card">
            <div class="card-body small muted sv-admin-help">
                <p><strong>Χωρίς κώδικα:</strong> οι περισσότερες ενέργειες ρυθμίζονται εδώ, με <code>{{μεταβλητές}}</code> από την εγγραφή (π.χ. <code>{{vat_number}}</code>).</p>
                <p><strong>Ενέργειες PHP:</strong> για δική σας λογική, ο προγραμματιστής προσθέτει αρχείο στο <code>app/Actions</code> (δείτε το <code>CompanySummaryAction.php</code>) και το ανεβάζει με Git. Μετά εμφανίζεται στην επιλογή «Ενέργεια προγραμματιστή».</p>
                <p><strong>Γιατί όχι ελεύθερο JavaScript/PHP εδώ;</strong> Κώδικας που γράφεται από τη σελίδα θα έτρεχε στον server ή στους λογαριασμούς των άλλων χρηστών. Έτσι κάθε κώδικας περνά από το repository.</p>
                <p><strong>Ιστορικό:</strong> κάθε εκτέλεση καταγράφεται (ποιος, πότε, σε ποια εγγραφή, αποτέλεσμα).</p>
            </div>
        </div>
    </aside>

    <div class="stack">
        <?php foreach ($order as $ek): $list = $byEntity[$ek] ?? []; if (!$entity && !$list) { continue; } ?>
            <div class="card">
                <div class="card-header">
                    <h3><?= icon($entityIcons[$ek] ?? 'file', 16) ?> <?= e(RecordLayouts::ENTITIES[$ek][0]) ?> <span class="count"><?= count($list) ?></span></h3>
                    <a class="btn btn-ghost btn-sm" href="<?= url('/crm/action-buttons/create', ['entity' => $ek]) ?>"><?= icon('plus', 14) ?> Κουμπί</a>
                </div>
                <?php if (!$list): ?>
                    <div class="card-body muted small">Κανένα κουμπί για αυτόν τον τύπο εγγραφής.</div>
                <?php else: ?>
                    <ul class="ab-list">
                        <?php foreach ($list as $i => $b): $act = ActionButtons::ACTIONS[$b['action']] ?? ['?', '', '']; ?>
                            <li class="ab-item<?= $b['active'] ? '' : ' is-off' ?>">
                                <span class="btn btn-<?= e($b['style']) ?> btn-sm ab-preview" aria-hidden="true"><?= icon($b['icon'] ?: 'zap', 14) ?> <?= e($b['name']) ?></span>
                                <div class="ab-item-main">
                                    <a class="ab-item-name" href="<?= url("/crm/action-buttons/{$b['id']}/edit") ?>"><?= e($act[0]) ?></a>
                                    <span class="muted small">
                                        <?= e(ActionButtons::PLACEMENTS[$b['placement']] ?? '') ?>
                                        · <?= $b['roles'] ? e(implode(', ', array_map(static fn ($r) => $roles[$r] ?? '#' . $r, $b['roles']))) : 'όλοι οι ρόλοι' ?>
                                        <?= $b['conditions'] ? ' · με συνθήκες' : '' ?>
                                        <?= $b['confirm_text'] ? ' · ζητά επιβεβαίωση' : '' ?>
                                        <?php if ($b['run_count']): ?> · <?= number_el($b['run_count']) ?> εκτελέσεις, τελευταία <?= e(time_ago($b['last_run_at'])) ?><?php endif; ?>
                                    </span>
                                    <?php if (!$b['active']): ?><span class="badge">Ανενεργό</span><?php endif; ?>
                                </div>
                                <div class="ab-item-actions">
                                    <form method="post" action="<?= url("/crm/action-buttons/{$b['id']}/move") ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="up"><button class="btn btn-ghost btn-sm btn-icon" title="Πάνω" <?= $i === 0 ? 'disabled' : '' ?>>↑</button></form>
                                    <form method="post" action="<?= url("/crm/action-buttons/{$b['id']}/move") ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="down"><button class="btn btn-ghost btn-sm btn-icon" title="Κάτω" <?= $i === count($list) - 1 ? 'disabled' : '' ?>>↓</button></form>
                                    <form method="post" action="<?= url("/crm/action-buttons/{$b['id']}/toggle") ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="<?= $b['active'] ? 'Απενεργοποίηση' : 'Ενεργοποίηση' ?>"><?= $b['active'] ? 'Απενεργοποίηση' : 'Ενεργοποίηση' ?></button></form>
                                    <a class="btn btn-ghost btn-sm" href="<?= url("/crm/action-buttons/{$b['id']}/edit") ?>"><?= icon('edit', 14) ?> Επεξεργασία</a>
                                    <form method="post" action="<?= url("/crm/action-buttons/{$b['id']}/duplicate") ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon" title="Αντίγραφο"><?= icon('copy', 14) ?></button></form>
                                    <form method="post" action="<?= url("/crm/action-buttons/{$b['id']}/delete") ?>" data-confirm="Να διαγραφεί το κουμπί «<?= e($b['name']) ?>»;"><?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!$entity && !$buttons): ?>
            <div class="card"><div class="card-body empty-state">
                <?= icon('zap', 32) ?>
                <h3>Δεν υπάρχουν ακόμη κουμπιά</h3>
                <p class="muted">Φτιάξτε το πρώτο, π.χ. «Αναζήτηση ΑΦΜ», «Κλήση follow-up σε 3 μέρες» ή «Αποστολή στο n8n».</p>
                <a class="btn btn-primary" href="<?= url('/crm/action-buttons/create') ?>"><?= icon('plus', 16) ?> Νέο κουμπί</a>
            </div></div>
        <?php endif; ?>
    </div>
</div>
